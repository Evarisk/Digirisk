<?php
/* Copyright (C) 2021-2023 EVARISK <technique@evarisk.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file        class/riskanalysis/risk.class.php
 * \ingroup     digiriskdolibarr
 * \brief       This file is a CRUD class file for Risk (Create/Read/Update/Delete)
 */

require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php';

require_once __DIR__ . '/../../lib/digiriskdolibarr_function.lib.php';
require_once __DIR__ . '/../digiriskelement.class.php';
dol_include_once('/saturne/class/task/saturnetask.class.php');
require_once __DIR__ . '/riskassessment.class.php';
require_once __DIR__ . '/rpsanswer.class.php';
require_once __DIR__ . '/rpsscope.class.php';

// Load Saturne libraries
dol_include_once('/saturne/class/saturneobject.class.php');

/**
 * Class for Risk
 */
class Risk extends SaturneObject
{
	/**
	 * @var string Module name
	 */
	public $module = 'digiriskdolibarr';

	/**
	 * @var string Element type of object
	 */
	public $element = 'risk';

	/**
	 * @var string Name of table without prefix where object is stored. This is also the key used for extrafields management
	 */
	public $table_element = 'digiriskdolibarr_risk';

	/**
	 * @var int Does this object support multicompany module ?
	 * 0 = No test on entity, 1 = Test with field entity, 'field@table' = Test with link by field@table
	 */
	public $ismultientitymanaged = 1;

    public const STATUS_DELETED   = -1;
    public const STATUS_DRAFT     = 0;
    public const STATUS_VALIDATED = 1;
    public const STATUS_LOCKED    = 2;
    public const STATUS_ARCHIVED  = 3;

    /**
     * @var int Pseudo level of the cotation scale gathering the risks without any validated assessment.
     *          Negative so it never collides with a real level, -1 being the empty value of the list filter.
     */
    public const COTATION_NOT_ASSESSED = -2;

    /**
     * @var array<string, string> Name of the field filtering on danger categories the list of the risks, of the
     *                            inherited risks and of the shared risks
     */
    public const DANGER_CATEGORY_FILTERS = ['risklist' => 'search_category', 'inheritedrisk' => 'search_category_inheritedrisk', 'sharedrisk' => 'search_category_sharedrisk'];

    /**
     * @var string Review of the assessments: risks whose last assessment is older than the review delay
     */
    public const REVIEW_OUTDATED = 'outdated';

    /**
     * @var string Review of the assessments: risks with an action done since their last assessment
     */
    public const REVIEW_ACTION_DONE = 'actiondone';

    /**
     * @var int Review delay, in months, when the setting is missing
     */
    public const DEFAULT_REVIEW_DELAY = 12;

    /**
     * @var int Position of the psychosocial danger category, the only one carrying sub-categories.
     */
    public const PSYCHOSOCIAL_CATEGORY_POSITION = 17;

    /**
     * Position of the thermal environment category (js/json/dangerCategories.json).
     */
    public const THERMAL_CATEGORY_POSITION = 12;

    /**
     * @var int Pseudo position of the psychosocial risks filed without any factor.
     *          Negative so it never collides with a real sub-category position, which starts at 0.
     */
    public const SUB_CATEGORY_NOT_SPECIFIED = -1;

    /**
     * @var array Cotation written for each level of the psychosocial scale (1 Weak to 4 Extreme): the lowest
     *            cotation of the matching level of Risk::$cotations, so that the level reads back unchanged.
     */
    public const PSYCHOSOCIAL_SCALE_COTATIONS = [1 => 0, 2 => 48, 3 => 51, 4 => 100];

	/**
	 * @var string String with name of icon for risk. Must be the part after the 'object_' into object_risk.png
	 */
	public string $picto = 'fontawesome_fa-exclamation-triangle_fas_#d35968';

	/**
	 * @var array  Array with all fields and their property. Do not use it as a static var. It may be modified by constructor
	 */
    public $fields = [
        'rowid'         => ['type' => 'integer',      'label' => 'TechnicalID',      'enabled' => 1, 'position' => 1, 'notnull' => 1,  'visible' => 0, 'noteditable' => 1, 'index' => 1, 'comment' => "Id"],
        'ref'           => ['type' => 'varchar(128)', 'label' => 'Ref',              'enabled' => 1, 'position' => 10, 'notnull' => 1,  'visible' => 4, 'noteditable' => 1, 'index' => 1, 'searchall' => 1, 'showoncombobox' => 1, 'comment' => "Reference of object"],
        'ref_ext'       => ['type' => 'varchar(128)', 'label' => 'RefExt',           'enabled' => 1, 'position' => 20, 'notnull' => 0,  'visible' => -2],
        'entity'        => ['type' => 'integer',      'label' => 'Entity',           'enabled' => 1, 'position' => 30,  'notnull' => 1,  'visible' => -2],
        'date_creation' => ['type' => 'datetime',     'label' => 'DateCreation',     'enabled' => 1, 'position' => 40, 'notnull' => 1,  'visible' => -2],
        'tms'           => ['type' => 'timestamp',    'label' => 'DateModification', 'enabled' => 1, 'position' => 50, 'notnull' => 0,  'visible' => -2],
        'import_key'    => ['type' => 'varchar(14)',  'label' => 'ImportId',         'enabled' => 1, 'position' => 60, 'notnull' => -1, 'visible' => -2],
        'status'        => ['type' => 'smallint',     'label' => 'Status',           'enabled' => 1, 'position' => 70, 'notnull' => 0,  'visible' => -2],
        'category'      => ['type' => 'integer',      'label' => 'RiskCategory',     'enabled' => 1, 'position' => 80, 'notnull' => 0,  'visible' => 1, 'csslist' => 'risk-category'],
        'sub_category'  => ['type' => 'integer',      'label' => 'SubCategory',      'enabled' => 1, 'position' => 85, 'notnull' => 0, 'visible' => 0],
        'description'   => ['type' => 'text',         'label' => 'Description',      'enabled' => 'getDolGlobalInt("DIGIRISKDOLIBARR_RISK_DESCRIPTION")', 'position' => 90, 'notnull' => 0, 'visible' => '$conf->global->DIGIRISKDOLIBARR_RISK_DESCRIPTION', 'csslist' => 'risk-description'],
        'type'          => ['type' => 'varchar(255)', 'label' => 'Type',             'enabled' => 1, 'position' => 100, 'notnull' => 1,  'visible' => 0, 'default' => '(PROV)'],
        'fk_user_creat' => ['type' => 'integer:User:user/class/user.class.php',                                   'label' => 'UserAuthor',    'enabled' => 1, 'position' => 110, 'notnull' => 1,  'visible' => -2, 'foreignkey' => 'user.rowid'],
        'fk_user_modif' => ['type' => 'integer:User:user/class/user.class.php',                                   'label' => 'UserModif',     'enabled' => 1, 'position' => 120, 'notnull' => -1, 'visible' => -2, 'foreignkey' => 'user.rowid'],
        'fk_element'    => ['type' => 'integer:DigiriskElement:digiriskdolibarr/class/digiriskelement.class.php', 'label' => 'ParentElement', 'enabled' => 1, 'position' => 130,   'notnull' => 1,  'visible' => 1, 'csslist' => 'minwidth150 maxwidth300'],
        'fk_projet'     => ['type' => 'integer:Project:projet/class/project.class.php',                           'label' => 'Projet',        'enabled' => 1, 'position' => 140, 'notnull' => 1,  'visible' => -2, 'foreignkey' => 'projet.rowid'],
    ];


	public $rowid;

	public $ref;
	public $ref_ext;
	public $entity;
	public $date_creation;
	public $tms;
	public $import_key;
	public $status;
	public $category;
    public $sub_category;
	public $description;
    public $type = 'risk';
	public $fk_user_creat;
	public $fk_user_modif;
	public $fk_element;
	public $fk_projet;
	public $lastEvaluation;
	public $appliedOn;
	public $riskAssessmentRef;
	public $riskAssessmentDateCreation;
	public $riskAssessmentCotation;
	public $riskAssessmentDate;

    /**
     * @var string|null Method of the risk assessment loaded with the risk (standard, advanced, rps)
     */
    public $riskAssessmentMethod;

    private $cotations = [];

    /**
     * @var string Type of risk the dashboard is filtered on, read by the graphs to link to the matching list
     */
    protected string $dashboardRiskType = 'risk';

    /**
     * @var array|null Filters added to the risk list the graphs link to, null when the graphs must not link at all
     */
    protected ?array $dashboardListFilters = [];

	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct(DoliDB $db)
	{
        global $langs;

        $this->cotations = [
            1 => [
                'label' => $langs->transnoentities('GreyRisk'),
                'color' => '#ececec',
                'start' => 0,
                'end'   => 47
            ],
            2 => [
                'label' => $langs->transnoentities('OrangeRisk'),
                'color' => '#e9ad4f',
                'start' => 48,
                'end'   => 50
            ],
            3 => [
                'label' => $langs->transnoentities('RedRisk'),
                'color' => '#e05353',
                'start' => 51,
                'end'   => 79
            ],
            4 => [
                'label' => $langs->transnoentities('BlackRisk'),
                'color' => '#2b2b2b',
                'start' => 80,
                'end'   => 100
            ]
        ];

        $riskType = GETPOST('risk_type');
        if ($riskType == 'riskenvironmental') {
            $this->type  = 'riskenvironmental';
            $this->picto = 'fontawesome_fa-leaf_fas_#d35968';
        }

		parent::__construct($db, $this->module, $this->element);
	}

    /**
     * @var int Number of actions created by the last createFromClone()
     */
    public int $nbClonedTasks = 0;

    /**
     * Copy a risk onto an element (#4583), with its current assessment dated now
     *
     * The history of the assessments stays on the source: the copied risk starts its own. With the option tasks, each
     * action of the source risk is created again for the copy, to be done (see cloneTask()); an action the source risk
     * shares with others (see linkTask()) is followed once, the copy is linked to it.
     *
     * @param  User                 $user    User that creates
     * @param  int                  $fromID  ID of the risk to copy
     * @param  array<string, mixed> $options Options: fk_element (element receiving the copy), tasks (copy the actions)
     * @return int                           ID of the copy if OK, < 0 if KO
     * @throws Exception
     */
    public function createFromClone(User $user, int $fromID, array $options): int
    {
        global $langs;

        dol_syslog(__METHOD__, LOG_DEBUG);

        $this->nbClonedTasks = 0;

        $source = new self($this->db);
        if ($source->fetch($fromID) <= 0) {
            $langs->load('errors');
            $this->errors[] = $langs->trans('ErrorRecordNotFound');
            return -1;
        }

        $riskAssessment      = new RiskAssessment($this->db);
        $numberingModuleName = [
            'riskanalysis/' . $this->element           => getDolGlobalString('DIGIRISKDOLIBARR_RISK_ADDON'),
            'riskanalysis/' . $riskAssessment->element => getDolGlobalString('DIGIRISKDOLIBARR_RISKASSESSMENT_ADDON'),
        ];
        list($refRiskMod, $refRiskAssessmentMod) = saturne_require_objects_mod($numberingModuleName, 'digiriskdolibarr');

        $clone                             = new self($this->db);
        $clone->ref                        = $refRiskMod->getNextValue($clone);
        $clone->type                       = $source->type;
        $clone->category                   = $source->category;
        $clone->sub_category               = $source->sub_category;
        $clone->description                = $source->description;
        $clone->fk_element                 = (int) $options['fk_element'];
        $clone->fk_projet                  = $source->type == 'riskenvironmental' ? getDolGlobalInt('DIGIRISKDOLIBARR_ENVIRONMENT_PROJECT') : getDolGlobalInt('DIGIRISKDOLIBARR_DU_PROJECT');
        $clone->status                     = self::STATUS_VALIDATED;
        $clone->array_options              = digiriskdolibarr_get_cloneable_extrafields($source);
        $clone->context['createfromclone'] = $source->ref;

        $this->db->begin();

        if ($clone->create($user) <= 0) {
            $this->error  = $clone->error;
            $this->errors = $clone->errors;
            $this->db->rollback();
            return -2;
        }

        if (isModEnabled('categorie') && getDolGlobalInt('DIGIRISKDOLIBARR_CATEGORY_ON_RISK') > 0) {
            $categories = $source->getCategoriesCommon($source->element);
            if (is_array($categories) && !empty($categories)) {
                $clone->setCategories($categories);
            }
        }

        $riskAssessments = $riskAssessment->fetchAll('DESC', 'rowid', 1, 0, ['customsql' => 'fk_risk = ' . ((int) $source->id) . ' AND status = ' . RiskAssessment::STATUS_VALIDATED]);
        if (is_array($riskAssessments) && !empty($riskAssessments)) {
            $riskAssessment = reset($riskAssessments);
            if ($riskAssessment->copyToRisk($user, $refRiskAssessmentMod->getNextValue($riskAssessment), (int) $clone->id, ['createfromclone' => $riskAssessment->ref]) <= 0) {
                $this->error  = $riskAssessment->error;
                $this->errors = $riskAssessment->errors;
                $this->db->rollback();
                return -3;
            }
        }

        if (!empty($options['tasks'])) {
            $tasks = $source->getRelatedTasks($source);
            foreach (is_array($tasks) ? $tasks : [] as $task) {
                if ($clone->cloneTask($user, $task) <= 0) {
                    $this->error  = $clone->error;
                    $this->errors = $clone->errors;
                    $this->db->rollback();
                    return -4;
                }
                $this->nbClonedTasks++;
            }

            $linkedTaskIds = self::getLinkedTaskIdsByRisk($this->db, [(int) $source->id]);
            foreach ($linkedTaskIds[(int) $source->id] ?? [] as $linkedTaskId) {
                if ($clone->linkTask($user, $linkedTaskId) < 0) {
                    $this->error  = $clone->error;
                    $this->errors = $clone->errors;
                    $this->db->rollback();
                    return -5;
                }
            }
        }

        $this->db->commit();

        return (int) $clone->id;
    }

    /**
     * Create again, for this risk, the action of another one
     *
     * The action is to be done: it starts now, at 0 %, without the time spent nor the files of the original. Its deadline
     * is kept while it is still ahead, the copy would be late from the start otherwise. It goes to the same people, to
     * the user copying when there is none left.
     *
     * @param  User $user   User that creates
     * @param  Task $source Action to create again
     * @return int          ID of the new action if OK, < 0 if KO
     * @throws Exception
     */
    protected function cloneTask(User $user, Task $source): int
    {
        list($refTaskMod) = saturne_require_objects_mod(['project/task' => getDolGlobalString('PROJECT_TASK_ADDON')], 'digiriskdolibarr');

        $task                                   = new SaturneTask($this->db);
        $task->ref                              = $refTaskMod->getNextValue('', $task);
        $task->label                            = $source->label;
        $task->description                      = $source->description;
        $task->fk_project                       = $this->fk_projet;
        $task->date_c                           = dol_now();
        $task->date_start                       = dol_now();
        $task->date_end                         = $source->date_end > dol_now() ? $source->date_end : '';
        $task->planned_workload                 = $source->planned_workload;
        $task->budget_amount                    = $source->budget_amount;
        $task->priority                         = $source->priority;
        $task->progress                         = 0;
        $task->array_options                    = digiriskdolibarr_get_cloneable_extrafields($source);
        $task->array_options['options_fk_risk'] = $this->id;
        $task->context['createfromclone']       = $source->ref;

        if ($task->create($user, 1) <= 0) {
            $this->error  = $task->error;
            $this->errors = $task->errors;
            return -1;
        }

        if (getDolGlobalInt('DIGIRISKDOLIBARR_MAIN_AGENDA_ACTIONAUTO_TASK_CREATE') > 0) {
            $task->call_trigger('TASK_CREATE', $user);
        }

        $nbContacts = 0;
        foreach (['internal', 'external'] as $contactSource) {
            $contacts = $source->liste_contact(-1, $contactSource, 0, '', 1);
            foreach (is_array($contacts) ? $contacts : [] as $contact) {
                $nbContacts += $task->add_contact($contact['id'], $contact['code'], $contactSource) > 0 ? 1 : 0;
            }
        }
        if ($nbContacts == 0) {
            $task->add_contact($user->id, getDolGlobalString('DIGIRISKDOLIBARR_DEFAULT_TASK_CONTACT_TYPE'), 'internal');
        }

        return (int) $task->id;
    }

	/**
	 * Load object in memory from the database
	 *
	 * @param int $parent_id Id parent object
	 * @return array|int         <0 if KO, 0 if not found, >0 if OK
	 * @throws Exception
	 */
	public function fetchFromParent(int $parent_id)
	{
		$filter = array('customsql' => 'fk_element=' . $this->db->escape($parent_id));
		return $this->fetchAll('', '', 0, 0, $filter, 'AND');
	}


    /**
     * Load risk infos
     *
     * filterRiskDate replaces the generic filter when the caller needs a condition on the
     * riskassessment table too: the shared filter only knows the "t" alias, and a risk
     * re-evaluated over the period never has its own date_creation nor tms touched — issue #4459
     *
     * @param  array     $moreParam More param (tmparray/filterRisk/filterRiskDate)
     * @return array     $array     Array of risks (current and shared)
     * @throws Exception
     */
    public function loadRiskInfos(array $moreParam): array
    {
        global $conf, $mc;

        $array = [];

        $riskAssessment = new RiskAssessment($this->db);

        $select       = ', ra.ref AS riskAssessmentRef, ra.date_creation AS riskAssessmentDateCreation, ra.cotation AS riskAssessmentCotation, ra.method AS riskAssessmentMethod, ra.date_riskassessment AS riskAssessmentDate, ra.comment AS riskAssessmentComment, ra.photo AS riskAssessmentPhoto';
        $sharedSelect = $select . ', ee.fk_target AS fk_target';

        $moreSelects       = ['riskAssessmentRef', 'riskAssessmentDateCreation', 'riskAssessmentCotation', 'riskAssessmentMethod', 'riskAssessmentDate', 'riskAssessmentComment', 'riskAssessmentPhoto'];
        $sharedMoreSelects = array_merge($moreSelects, ['fk_target']);

        $join  = ' INNER JOIN ' . $this->db->prefix() . $this->module . '_digiriskelement AS d ON d.rowid = t.fk_element';
        $join .= ' INNER JOIN ' . $this->db->prefix() . $this->module . '_riskassessment AS ra ON t.rowid = ra.fk_risk';

        $sharedJoin  = ' INNER JOIN ' . $this->db->prefix() . 'element_element AS ee ON (ee.fk_source = t.rowid AND ee.sourcetype = \'' . $this->module . '_risk\' AND ee.targettype = \'' . $this->module . '_digiriskelement\')';
        $sharedJoin .= ' INNER JOIN ' . $this->db->prefix() . $this->module . '_digiriskelement AS d ON (d.rowid = ee.fk_target AND d.entity = ' . $conf->entity . ')';
        $sharedJoin .= ' INNER JOIN ' . $this->db->prefix() . $this->module . '_riskassessment AS ra ON t.rowid = ra.fk_risk';

        $dateFilter    = $moreParam['filterRiskDate'] ?? ($moreParam['filter'] ?? '');
        $filter        = 't.status = ' . Risk::STATUS_VALIDATED . ' AND d.status = ' . DigiriskElement::STATUS_VALIDATED . ' AND ra.status = ' . RiskAssessment::STATUS_VALIDATED .  $dateFilter . (!empty($moreParam['filterRisk']) ? $moreParam['filterRisk'] : ' AND t.type = \'risk\'');
        $currentFilter = $filter . ' AND t.entity = ' . $conf->entity;

        // Each breakdown below is only filled for the risks that feed it: riskBySubCategories and
        // psychosocialRisksByGPUT describe the psychosocial category alone, so an entity holding
        // risks but not a single psychosocial one left those two keys undeclared, and the document
        // models read them without a guard. Declare the whole shape once instead.
        $array['riskByEntities'] = [];
        foreach (['current', 'shared'] as $scope) {
            $array[$scope] = [
                'risks'                         => [],
                'riskByRiskAssessmentCotations' => [],
                'riskByRiskAssessmentLevels'    => [],
                'riskByCategories'              => [],
                'riskBySubCategories'           => [],
                'psychosocialRisksByGPUT'       => [],
                'riskTasks'                     => [],
                'totalRisks'                    => 0,
            ];
        }
        $array['shared']['projectEntities'] = [];

        // Cotations of the psychosocial table, cell by cell, before they are merged
        $psychosocialCells = [];

        $currentRisks = saturne_fetch_all_object_type('Risk', 'DESC', 'riskAssessmentCotation', 0, 0, ['customsql' => $currentFilter], 'AND', false, false, false, $join, [], $select, $moreSelects);
        if (is_array($currentRisks)) {
            $array['current']['risks'] = $currentRisks;
        }

        // ShowInheritedRisksInDocuments promises "Activez cette option pour les afficher dans les
        // documents", and the element template says its risk table holds, depending on the
        // settings, the risks of the unit, the inherited ones and the shared ones. The setting lost
        // its last reader when this collection was standardised on loadRiskInfos() - issue #5120.
        // Only for a document scoped on one element: the risk assessment document passes no element
        // filter and already lists every risk of the entity. The models with tables of their own for
        // inherited and shared risks (includeInheritedAndShared) printed them twice - issue #5739
        $array['inheritedDigiriskElements'] = [];
        if (getDolGlobalInt('DIGIRISKDOLIBARR_SHOW_INHERITED_RISKS_IN_DOCUMENTS') && ($moreParam['object'] ?? null) instanceof DigiriskElement && empty($moreParam['includeInheritedAndShared'])) {
            $inherited = $this->fetchInheritedRisks($moreParam, $join, $select, $moreSelects);
            if (!empty($inherited['risks'])) {
                // Both sides are keyed by risk id, so a risk reachable twice is kept once. The
                // template states the table is sorted by descending cotation, which the union of
                // two already sorted fetches would break
                $array['current']['risks'] += $inherited['risks'];
                uasort($array['current']['risks'], fn($first, $second) => $second->riskAssessmentCotation <=> $first->riskAssessmentCotation);
                $array['inheritedDigiriskElements'] = $inherited['digiriskElements'];
            }
        }

        // ShowSharedRisksDescription promises "Afficher les risques partagés dans les documents". A
        // GP/UT sheet printed the risks shared to its element in its own table until the ODT rework
        // standardised the collection on loadRiskInfos(), since then only the risk assessment
        // document printed them - issue #5736. Same scope as the inherited risks above, and left to
        // the models printing shared risks in tables of their own (includeInheritedAndShared). They
        // come from another entity: $sharedOnElementIDs keeps them, their counters and their tasks
        // with the risks of the element instead of the "shared" scope of the risk assessment document
        $array['sharedDigiriskElements'] = [];
        $sharedOnElementIDs              = [];
        if (getDolGlobalInt('DIGIRISKDOLIBARR_SHOW_SHARED_RISKS') && ($moreParam['object'] ?? null) instanceof DigiriskElement && empty($moreParam['includeInheritedAndShared'])) {
            $sharedOnElement = $this->fetchSharedRisksOfElement($moreParam, $sharedJoin, $sharedSelect, $sharedMoreSelects);
            if (!empty($sharedOnElement['risks'])) {
                $array['current']['risks'] += $sharedOnElement['risks'];
                uasort($array['current']['risks'], fn($first, $second) => $second->riskAssessmentCotation <=> $first->riskAssessmentCotation);
                $array['sharedDigiriskElements'] = $sharedOnElement['digiriskElements'];
                $sharedOnElementIDs              = array_fill_keys(array_keys($sharedOnElement['risks']), true);
            }
        }

        if (!empty($moreParam['tmparray']['showSharedRisk_nocheck'])) {
            $sharedRisks = saturne_fetch_all_object_type('Risk', 'DESC', 'riskAssessmentCotation', 0, 0, ['customsql' => $filter], 'AND', false, true, false, $sharedJoin, [], $sharedSelect, $sharedMoreSelects);
            if (is_array($sharedRisks)) {
                $array['shared']['risks'] = $sharedRisks;
            }
        }

        $array['risks'] = array_merge($array['current']['risks'], $array['shared']['risks']);
        $nbTotalRisks = ['current' => 0,'shared' => 0];

        // A consolidated psychosocial risk carries one line per unit and keeps its factors in
        // rpsanswer, so it reaches the two tables below with no sub-category of its own. Read
        // its factors back here: without this, a unit assessed with the consolidated grid is
        // absent from the RPS tables of the document while it does hold an assessment.
        $psychosocialFactors = static::getConsolidatedPsychosocialFactors($array['risks']);

        foreach ($array['risks'] as $risk) {
            $riskAssessment->cotation = $risk->riskAssessmentCotation;
            $entity                   = ($risk->entity == $conf->entity || isset($sharedOnElementIDs[$risk->id]) || (!isModEnabled('multicompany') && empty($risk->entity))) ? 'current' : 'shared';

            $scale     = $riskAssessment->getEvaluationScale();
            $fkElement = $risk->fk_element;

            $array[$entity]['riskByRiskAssessmentLevels'][$scale]
                = $array[$entity]['riskByRiskAssessmentLevels'][$scale] ?? [];

            $array[$entity]['riskByRiskAssessmentCotations'][$fkElement]['totalRiskAssessmentCotations']
                = $array[$entity]['riskByRiskAssessmentCotations'][$fkElement]['totalRiskAssessmentCotations'] ?? 0;

            $array[$entity]['riskByRiskAssessmentCotations'][$fkElement][$scale]
                = $array[$entity]['riskByRiskAssessmentCotations'][$fkElement][$scale] ?? 0;

            $array[$entity]['riskByCategories'][$risk->category ?? ''][$scale]
                = $array[$entity]['riskByCategories'][$risk->category ?? ''][$scale] ?? 0;

            $array['riskByEntities'][$risk->entity ?? '']['nbTotalRisks']
                = $array['riskByEntities'][$risk->entity ?? '']['nbTotalRisks'] ?? 0;

            $array['riskByEntities'][$risk->entity ?? ''][$scale]
                = $array['riskByEntities'][$risk->entity ?? ''][$scale] ?? 0;

            $nbTotalRisks[$entity] = $nbTotalRisks[$entity] ?? 0;

            $array[$entity]['riskByRiskAssessmentLevels'][$scale][] = $risk;
            $array[$entity]['riskByRiskAssessmentCotations'][$fkElement]['totalRiskAssessmentCotations'] += $risk->riskAssessmentCotation;
            $array[$entity]['riskByRiskAssessmentCotations'][$fkElement][$scale]++;
            $array[$entity]['riskByCategories'][$risk->category ?? ''][$scale]++;
            // Both sub-category breakdowns only describe the psychosocial category, the single one
            // carrying sub-categories, and the risk assessment document is their only reader.
            // sub_category is NULL on every other risk and null >= 0 was true, so every risk of the
            // entity used to land in the RPS table, one line per element - issue #4724
            if ($risk->category == self::PSYCHOSOCIAL_CATEGORY_POSITION) {
                // A psychosocial risk can be filed without any factor: give it a key of its own rather
                // than dropping it, the category table leaves the psychosocial category to these tables
                $subCategory = is_numeric($risk->sub_category) ? (int) $risk->sub_category : self::SUB_CATEGORY_NOT_SPECIFIED;

                // One risk per unit, factors in rpsanswer: the risk feeds the tables through its
                // factors rather than through its own line, which carries no sub-category
                $riskFactors = $psychosocialFactors[$risk->id] ?? [];

                if ($subCategory == self::SUB_CATEGORY_NOT_SPECIFIED && !empty($riskFactors)) {
                    foreach ($riskFactors as $factorPosition => $factorCotation) {
                        $riskAssessment->cotation = $factorCotation;
                        $factorScale              = $riskAssessment->getEvaluationScale();

                        $array[$entity]['riskBySubCategories'][$factorPosition][$factorScale] = ($array[$entity]['riskBySubCategories'][$factorPosition][$factorScale] ?? 0) + 1;

                        $psychosocialCells[$entity][$fkElement][$factorPosition][$risk->riskAssessmentDate][] = (int) $factorCotation;
                    }

                    // Restore the cotation of the risk itself for the counters that follow
                    $riskAssessment->cotation = $risk->riskAssessmentCotation;
                } else {
                    $array[$entity]['riskBySubCategories'][$subCategory][$scale] = ($array[$entity]['riskBySubCategories'][$subCategory][$scale] ?? 0) + 1;

                    if ($subCategory != self::SUB_CATEGORY_NOT_SPECIFIED) {
                        $psychosocialCells[$entity][$fkElement][$subCategory][$risk->riskAssessmentDate][] = (int) $riskAssessment->cotation;
                    }
                }
            }
            $array['riskByEntities'][$risk->entity]['nbTotalRisks']++;
            $array['riskByEntities'][$risk->entity][$scale]++;
            $nbTotalRisks[$entity]++;
        }

        // The table holds one cell per element and sub-category: when a session assesses several factors
        // of the same family on the same date, as the RPS-DU grid does, the cell reports their average or
        // the highest of them, as the setup asks, rather than the last one read
        $scaleToCotation = [1 => 0, 2 => 48, 3 => 51, 4 => 100];
        foreach ($psychosocialCells as $entity => $cellElements) {
            foreach ($cellElements as $fkElement => $cellFactors) {
                foreach ($cellFactors as $subCategory => $cellDates) {
                    foreach ($cellDates as $assessmentDate => $cotations) {
                        if (count($cotations) == 1 || self::isPsychosocialRatingWorst()) {
                            $cellCotation = max($cotations);
                        } else {
                            $levels = [];
                            foreach ($cotations as $cotation) {
                                $riskAssessment->cotation = $cotation;
                                $levels[]                 = $riskAssessment->getEvaluationScale();
                            }
                            $cellCotation = $scaleToCotation[self::getPsychosocialRatingLevel($levels)];
                        }
                        $array[$entity]['psychosocialRisksByGPUT'][$fkElement][$subCategory][$assessmentDate] = $cellCotation;
                    }
                }
            }
        }

        $array['current']['totalRisks'] = $nbTotalRisks['current'];
        $array['shared']['totalRisks']  = $nbTotalRisks['shared'];

        if (is_object($mc) && isModEnabled('multicompany')) {
            $filter = 't.entity IN (' . $mc->getEntity('project') . ')';
        } else {
            $filter = 't.entity = ' . $conf->entity;
        }
        $filter        .= ' AND eft.fk_risk > 0';
        $array['tasks'] = saturne_fetch_all_object_type('saturneTask', '', '', 0, 0, ['customsql' => $filter], 'AND', true, false);
        if (!is_array($array['tasks'])) {
            $array['tasks'] = [];
        }

        foreach ($array['tasks'] as $task) {
            $entity = ($task->entity == $conf->entity || isset($sharedOnElementIDs[$task->array_options['options_fk_risk']])) ? 'current' : 'shared';

            $array[$entity]['riskTasks'][$task->array_options['options_fk_risk']][] = $task;
            if ($task->entity != $conf->entity) {
                $array['shared']['projectEntities'][$task->entity] = '';
            }
        }

        // Actions linked to a risk besides their own fk_risk (#5878): the documents list them under that risk too
        $tasksById = [];
        foreach ($array['tasks'] as $task) {
            $tasksById[(int) $task->id] = $task;
        }
        foreach (self::getLinkedTaskIdsByRisk($this->db) as $riskId => $taskIds) {
            foreach ($taskIds as $taskId) {
                if (!isset($tasksById[$taskId])) {
                    $linkedTask = new SaturneTask($this->db);
                    if ($linkedTask->fetch($taskId) <= 0) {
                        continue;
                    }
                    $tasksById[$taskId] = $linkedTask;
                }
                $array['current']['riskTasks'][$riskId][] = $tasksById[$taskId];
            }
        }

        return $array;
    }

    /**
     * Fetch the risks every ancestor of an element carries
     *
     * "Inherited" is what the element card shows under ShowInheritedRisksInListings: declared
     * higher in the tree and applying downwards.
     *
     * @param  array  $moreParam   More param (object/filterRisk/filterRiskDate)
     * @param  string $join        Join on the owning element and the risk assessment
     * @param  string $select      Extra columns the risk segments read
     * @param  array  $moreSelects Names of those extra columns
     * @return array               ['risks' => risks keyed by id, 'digiriskElements' => the ancestors they belong to]
     * @throws Exception
     */
    private function fetchInheritedRisks(array $moreParam, string $join, string $select, array $moreSelects): array
    {
        global $conf;

        $ancestorIds = $moreParam['object']->getAncestorIds();
        if (empty($ancestorIds)) {
            return ['risks' => [], 'digiriskElements' => []];
        }

        // The caller filter carries the element condition this fetch replaces. A date condition is
        // passed apart, in filterRiskDate, and still applies
        $filter = 't.status = ' . self::STATUS_VALIDATED
            . ' AND d.status = ' . DigiriskElement::STATUS_VALIDATED
            . ' AND ra.status = ' . RiskAssessment::STATUS_VALIDATED
            . ($moreParam['filterRiskDate'] ?? '')
            . (!empty($moreParam['filterRisk']) ? $moreParam['filterRisk'] : ' AND t.type = \'risk\'')
            . ' AND t.entity = ' . $conf->entity
            . ' AND t.fk_element IN (' . implode(',', $ancestorIds) . ')';

        $risks = saturne_fetch_all_object_type('Risk', 'DESC', 'riskAssessmentCotation', 0, 0, ['customsql' => $filter], 'AND', false, false, false, $join, [], $select, $moreSelects);

        // The row renderer names a risk's element from moreParam['digiriskElements']; a document
        // scoped on one element only knows that one, and would skip every inherited row
        $digiriskElement  = new DigiriskElement($this->db);
        $digiriskElements = $digiriskElement->getActiveDigiriskElements('all');
        $ancestorElements = [];
        foreach ($ancestorIds as $ancestorId) {
            if (isset($digiriskElements[$ancestorId])) {
                $ancestorElements[$ancestorId] = ['object' => $digiriskElements[$ancestorId], 'depth' => 0];
            }
        }

        return ['risks' => is_array($risks) ? $risks : [], 'digiriskElements' => $ancestorElements];
    }

    /**
     * Fetch the risks other entities share to an element
     *
     * A shared risk stays attached to its element in its own entity and is linked to the receiving
     * element through element_element (fk_target). Only the risks whose element the current entity
     * can see are kept, as the element card does: the row renderer names the line after that element
     * and would skip it otherwise - issue #5736
     *
     * @param  array  $moreParam         More param (object/filterRisk/filterRiskDate)
     * @param  string $sharedJoin        Join on element_element, the receiving element and the risk assessment
     * @param  string $sharedSelect      Extra columns the risk segments read
     * @param  array  $sharedMoreSelects Names of those extra columns
     * @return array                     ['risks' => risks keyed by id, 'digiriskElements' => the elements they belong to]
     * @throws Exception
     */
    private function fetchSharedRisksOfElement(array $moreParam, string $sharedJoin, string $sharedSelect, array $sharedMoreSelects): array
    {
        // The caller filter carries the element condition, which names the receiving element and not
        // the one the risk belongs to. A date condition is passed apart, in filterRiskDate, and still applies
        $filter = 't.status = ' . self::STATUS_VALIDATED
            . ' AND d.status = ' . DigiriskElement::STATUS_VALIDATED
            . ' AND ra.status = ' . RiskAssessment::STATUS_VALIDATED
            . ($moreParam['filterRiskDate'] ?? '')
            . (!empty($moreParam['filterRisk']) ? $moreParam['filterRisk'] : ' AND t.type = \'risk\'')
            . ' AND ee.fk_target = ' . ((int) $moreParam['object']->id);

        $risks = saturne_fetch_all_object_type('Risk', 'DESC', 'riskAssessmentCotation', 0, 0, ['customsql' => $filter], 'AND', false, true, false, $sharedJoin, [], $sharedSelect, $sharedMoreSelects);
        if (!is_array($risks) || empty($risks)) {
            return ['risks' => [], 'digiriskElements' => []];
        }

        $digiriskElement = new DigiriskElement($this->db);
        $sharedElements  = $digiriskElement->getActiveDigiriskElements('shared');
        if (!is_array($sharedElements)) {
            $sharedElements = [];
        }

        $sourceElements = [];
        foreach ($risks as $riskID => $risk) {
            if (!isset($sharedElements[$risk->fk_element])) {
                unset($risks[$riskID]);
                continue;
            }
            $sourceElements[$risk->fk_element] = ['object' => $sharedElements[$risk->fk_element], 'depth' => 0];
        }

        return ['risks' => $risks, 'digiriskElements' => $sourceElements];
    }

    /**
     * Load the cotation each risk had before a given date — issue #4459
     *
     * Feeds the "risk going up or down" column of the audit report: comparing the cotation shown
     * for the period with the one that stood just before it is the only way to tell an aggravation
     * from an improvement. Everything is read in one query, a report walks hundreds of risks.
     *
     * date_riskassessment is optional in database, date_creation stands in when it is missing.
     * Superseded assessments (status 0) are kept, they are precisely the history being looked up.
     *
     * @param  DoliDB $db         Database handler
     * @param  array  $riskIds    Ids of the risks to look up
     * @param  int    $beforeDate Timestamp the cotation is read before
     * @return array              Cotation and method indexed by risk id, risks assessed for the first time are absent
     */
    public static function loadPreviousRiskAssessmentCotations(DoliDB $db, array $riskIds, int $beforeDate): array
    {
        $riskIds = array_filter(array_map('intval', $riskIds));
        if (empty($riskIds) || empty($beforeDate)) {
            return [];
        }

        $dateField = 'COALESCE(t.date_riskassessment, t.date_creation)';

        $sql  = 'SELECT t.fk_risk, t.cotation, t.method FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_riskassessment AS t';
        $sql .= ' WHERE t.fk_risk IN (' . $db->sanitize(implode(',', $riskIds)) . ')';
        $sql .= ' AND t.status >= 0 AND t.cotation IS NOT NULL';
        $sql .= ' AND ' . $dateField . " < '" . $db->idate($beforeDate) . "'";
        // The last row read for a risk wins, so the assessment closest to the date is the one kept
        $sql .= ' ORDER BY t.fk_risk ASC, ' . $dateField . ' ASC, t.rowid ASC';

        $resql = $db->query($sql);
        if (!$resql) {
            dol_syslog(__METHOD__ . ' ' . $db->lasterror(), LOG_ERR);
            return [];
        }

        $previousCotations = [];
        while ($obj = $db->fetch_object($resql)) {
            $previousCotations[(int) $obj->fk_risk] = ['cotation' => (int) $obj->cotation, 'method' => $obj->method];
        }
        $db->free($resql);

        return $previousCotations;
    }

    /**
	 * Load object in memory from the database
	 *
	 * @param int $parent_id Id parent object
	 * @param bool $get_children_data Get children risks data
	 * @param bool $get_parents_data Get parents risks data
	 * @param bool $get_shared_data Get parents risks data
     * @param  array     $moreParams More params(Object/user/etc)
	 * @return array|int         <0 if KO, 0 if not found, >0 if OK
	 * @throws Exception
	 */
	public function fetchRisksOrderedByCotation($parent_id, $get_children_data = false, $get_parents_data = false, $get_shared_data = false, $moreParams = [])
	{
		$object         = new DigiriskElement($this->db);
		$risk           = new Risk($this->db);
        $riskAssessment = new RiskAssessment($this->db);

		$objects = $object->getActiveDigiriskElements();

        if ($get_shared_data) {
            $activeDigiriskElements               = $object->getActiveDigiriskElements('shared');
            $risk->ismultientitymanaged           = 0;
            $riskAssessment->ismultientitymanaged = 0;
        }
		$riskList           = $risk->fetchAll('', '', 0, 0, ['customsql' => 'status = ' . self::STATUS_VALIDATED . ($moreParams['filterRisk'] ?? '')]);
        $riskAssessmentList = $riskAssessment->fetchAll('', '', 0, 0, ['customsql' => 'status = ' . RiskAssessment::STATUS_VALIDATED . ($moreParams['filterRiskAssessment'] ?? '')]);

		if (is_array($riskAssessmentList) && !empty($riskAssessmentList)) {
			foreach ($riskAssessmentList as $riskAssessmentSingle) {
				$riskAssessmentsOrderedByRisk[$riskAssessmentSingle->fk_risk] = $riskAssessmentSingle;
			}
		}

		$risksOrderedByDigiriskElement = [];

		// Entity management is disabled above when shared risks are requested, so $riskList holds the risks of every entity of the database
		// Only the risks carried by a digirisk element visible from the current entity belong to this listing
		$visibleDigiriskElements = is_array($objects) ? $objects : [];
		if ($get_shared_data && is_array($activeDigiriskElements)) {
			$visibleDigiriskElements += $activeDigiriskElements;
		}

		if (is_array($riskList) && !empty($riskList)) {
			foreach ($riskList as $riskSingle) {
				$riskSingle->lastEvaluation = $riskAssessmentsOrderedByRisk[$riskSingle->id] ?? null;
				$riskSingle->appliedOn      = $riskSingle->fk_element;
				if (isset($visibleDigiriskElements[$riskSingle->fk_element])) {
					$risksOrderedByDigiriskElement[$riskSingle->fk_element][] = $riskSingle;
				}
			}
		}
		$risks = [];

		//For groupment & workunit documents with given id
		if ($parent_id > 0) {
			$risksOfDigiriskElement = $risksOrderedByDigiriskElement[$parent_id];
			// RISKS de l'élément parent.
			if (is_array($risksOfDigiriskElement) && !empty($risksOfDigiriskElement)) {
				foreach ($risksOfDigiriskElement as $riskOfDigiriskElement) {
					$riskOfDigiriskElement->appliedOn = $parent_id;
					$risks[] = $riskOfDigiriskElement;
				}
			}
		}

		//For risks listing of risk assessment document & risks listings
		if ( $get_children_data ) {
			if (is_array($objects) && !empty($objects)) {
				$elementsChildren = recurse_tree($parent_id, 0, $objects);
			} else {
				return -1;
			}


            if ( is_array($elementsChildren) && ! empty($elementsChildren) ) {
                // Ids of every element below, each one before its children. A RecursiveArrayIterator walked the
                // objects of the tree as well: deprecated since PHP 8.5, their null properties used as array offsets
                $children_ids = [];
                $collectIds   = function (array $branch) use (&$collectIds, &$children_ids) {
                    foreach ($branch as $node) {
                        $children_ids[$node['id']] = $node['id'];
                        $collectIds($node['children']);
                    }
                };
                $collectIds($elementsChildren);

				// RISKS parent children.
				if ( !empty($children_ids)) {
					foreach ($children_ids as $child_id) {
						// The entity scope is already applied when $risksOrderedByDigiriskElement is built
						// Filtering again on $risk->entity dropped every children risk on a mono entity install, where the entity field is unset from $fields
						if (!empty($risksOrderedByDigiriskElement[$child_id]) && is_array($risksOrderedByDigiriskElement[$child_id])) {
							$risks = array_merge($risks, $risksOrderedByDigiriskElement[$child_id]);
						}
					}
				}
			}
		}

//		for groupment & workunit document & risk assessment document if get inherited risks conf is activated
		if ( $get_parents_data ) {
			if ($parent_id > 0) {
				$parent_element_id = $objects[$parent_id]->fk_parent;
				while ($parent_element_id > 0) {
					if (is_array($risksOrderedByDigiriskElement[$parent_element_id]) && !empty($risksOrderedByDigiriskElement[$parent_element_id])) {
						foreach($risksOrderedByDigiriskElement[$parent_element_id] as $riskOfParentDigiriskElement) {
							$riskOfParentDigiriskElement->appliedOn = $parent_id;
							$risks[] = $riskOfParentDigiriskElement;
						}
					}
					$parent_element_id = $objects[$parent_element_id]->fk_parent;
				}
			} else {
				//For inherited risks in risk assessment document
				if (is_array($objects) && !empty($objects)) {
					foreach ($objects as $digiriskElement) {
                        $parent_element_id = $digiriskElement->fk_parent;
                        while ($parent_element_id > 0) {
							if (is_array($risksOrderedByDigiriskElement[$parent_element_id]) && !empty($risksOrderedByDigiriskElement[$parent_element_id])) {
								foreach($risksOrderedByDigiriskElement[$parent_element_id] as $riskOfParentDigiriskElement) {
									$tempRiskOfParentDigiriskElement = new Risk($this->db);
									$tempRiskOfParentDigiriskElement->setVarsFromFetchObj($riskOfParentDigiriskElement);

									$tempRiskOfParentDigiriskElement->lastEvaluation = $riskOfParentDigiriskElement->lastEvaluation;
									$tempRiskOfParentDigiriskElement->appliedOn = $digiriskElement->id;
									$tempRiskOfParentDigiriskElement->id = $riskOfParentDigiriskElement->id;

									$appliedOnIds[$riskOfParentDigiriskElement->id][] = $digiriskElement->id;

									$risks[] = $tempRiskOfParentDigiriskElement;
								}
							}
							$parentDigiriskElement = $objects[$parent_element_id];
							$parent_element_id = $parentDigiriskElement->fk_parent;
						}
					}
				}
			}
		}

        //For all documents
		if ( $get_shared_data ) {
            $inserted = [];
			if ($parent_id == 0) {
				$digiriskElementsOfEntity = $objects;
				if (is_array($digiriskElementsOfEntity) && !empty($digiriskElementsOfEntity)) {
					foreach ($digiriskElementsOfEntity as $digiriskElementOfEntity) {
						$digiriskElementOfEntity->fetchObjectLinked(null, '', $digiriskElementOfEntity->id, 'digiriskdolibarr_digiriskelement', 'AND', 1, 'sourcetype', 0);
						if (!empty($digiriskElementOfEntity->linkedObjectsIds['digiriskdolibarr_risk'])) {
							foreach ($digiriskElementOfEntity->linkedObjectsIds['digiriskdolibarr_risk'] as $sharedRiskId) {
                                $sharedRisk         = $riskList[$sharedRiskId];
                                $sharedParentActive = array_search($sharedRisk->fk_element, array_column($activeDigiriskElements, 'id'));
								if (is_object($sharedRisk) && $sharedParentActive !== false && !in_array($sharedRisk->id, $inserted)) {
                                    $clonedRisk              = clone $sharedRisk;
                                    $clonedRisk->appliedOn   = $digiriskElementOfEntity->id;
                                    $clonedRisk->origin_type = 'shared';
                                    $risks[]                 = $clonedRisk;
                                    $inserted[]              = $sharedRisk->id;
                                }
							}
						}
					}
				}
			} else {
				if (array_key_exists($parent_id, $objects)) {
					$parentElement = $objects[$parent_id];
					$parentElement->fetchObjectLinked(null, '', $parent_id, 'digiriskdolibarr_digiriskelement', 'AND', 1, 'sourcetype', 0);
					if (!empty($parentElement->linkedObjectsIds['digiriskdolibarr_risk'])) {
						foreach ($parentElement->linkedObjectsIds['digiriskdolibarr_risk'] as $sharedRiskId) {
							$sharedRisk         = $riskList[$sharedRiskId];
                            $sharedParentActive = array_search($sharedRisk->fk_element, array_column($activeDigiriskElements, 'id'));
                            if (is_object($sharedRisk)  && $sharedParentActive !== false && !in_array($sharedRisk->id, $inserted)) {
                                $clonedRisk              = clone $sharedRisk;
                                $clonedRisk->appliedOn   = $parent_id;
                                $clonedRisk->origin_type = 'shared';
                                $risks[]                 = $clonedRisk;
                                $inserted[]              = $sharedRisk->id;
							}
						}
					}
				}
			}
		}


		if ( ! empty($risks) && is_array($risks)) {
			usort($risks, function ($first, $second) {
				// Highest cotation first: a comparison function returning a boolean is deprecated since PHP 8.0
				return $second->lastEvaluation->cotation <=> $first->lastEvaluation->cotation;
			});
			return $risks;
		} else {
			return -1;
		}
	}

    /**
     * Build risk levels (1 to 4) for an element, split in two buckets:
     *  - 'inherited': inherited (parent tree) + children (descendants) risks of the same entity;
     *  - 'shared':    shared (multi-entity linked) risks from other entities.
     * Own risks are excluded: they are already handled by loadRiskInfos() with the element filter.
     *
     * @param  array     $moreParam More param (object)
     * @return array                ['inherited' => ['riskByRiskAssessmentLevels' => array, 'digiriskElements' => array],
     *                                'shared'    => ['riskByRiskAssessmentLevels' => array, 'digiriskElements' => array]]
     * @throws Exception
     */
    public function getInheritedAndSharedRiskLevels(array $moreParam): array
    {
        $result = [
            'inherited' => ['riskByRiskAssessmentLevels' => [], 'digiriskElements' => []],
            'shared'    => ['riskByRiskAssessmentLevels' => [], 'digiriskElements' => []],
        ];

        $object = $moreParam['object'] ?? null;
        if (!is_object($object) || $object->id <= 0) {
            return $result;
        }

        // Own + children (descendants) + inherited (ancestors) + shared (multi-entity linked) risks for this element.
        $fetchParam = ['filterRisk' => '', 'filterRiskAssessment' => ''];
        $risks      = $this->fetchRisksOrderedByCotation($object->id, true, true, true, $fetchParam);
        if (!is_array($risks) || empty($risks)) {
            return $result;
        }

        $digiriskElement = new DigiriskElement($this->db);
        $riskAssessment  = new RiskAssessment($this->db);

        $currentElements = $digiriskElement->getActiveDigiriskElements();
        $sharedElements  = $digiriskElement->getActiveDigiriskElements('shared');
        $allElements     = (is_array($currentElements) ? $currentElements : []) + (is_array($sharedElements) ? $sharedElements : []);

        foreach ($risks as $riskSingle) {
            $isShared = (isset($riskSingle->origin_type) && $riskSingle->origin_type === 'shared');

            // Skip own risks: they are already rendered by the base "current" segment.
            if (!$isShared && $riskSingle->fk_element == $object->id) {
                continue;
            }

            $lastEvaluation = $riskSingle->lastEvaluation;
            if (!is_object($lastEvaluation)) {
                continue;
            }

            // Flatten the risk assessment fields expected by setRiskByRiskAssessmentLevelsSegment().
            $riskSingle->riskAssessmentRef          = $lastEvaluation->ref;
            $riskSingle->riskAssessmentCotation     = $lastEvaluation->cotation;
            $riskSingle->riskAssessmentMethod       = $lastEvaluation->method;
            $riskSingle->riskAssessmentDate         = $lastEvaluation->date_riskassessment;
            $riskSingle->riskAssessmentDateCreation = $lastEvaluation->date_creation;
            $riskSingle->riskAssessmentComment      = $lastEvaluation->comment;
            $riskSingle->riskAssessmentPhoto        = $lastEvaluation->photo;

            $riskAssessment->cotation = $lastEvaluation->cotation;
            $scale                    = $riskAssessment->getEvaluationScale();

            $bucket = $isShared ? 'shared' : 'inherited';

            $result[$bucket]['riskByRiskAssessmentLevels'][$scale][] = $riskSingle;

            $fkElement = $riskSingle->fk_element;
            if (!isset($result[$bucket]['digiriskElements'][$fkElement]) && isset($allElements[$fkElement])) {
                $result[$bucket]['digiriskElements'][$fkElement] = ['object' => $allElements[$fkElement], 'depth' => 0];
            }
        }

        return $result;
    }

    /**
     * Get risk categories from the JSON file
     *
     * @param string $riskType Type of risk ('risk', 'riskenvironmental', etc.)
     * @return array           Array of risk categories, or empty array on failure
     */
    public static function getDangerCategories(string $riskType = 'risk'): array
    {
        $filePath = dol_buildpath('/digiriskdolibarr/js/json/dangerCategories.json', 0);

        if (!file_exists($filePath)) {
            return [];
        }

        $jsonContent    = file_get_contents($filePath);
        $riskCategories = json_decode($jsonContent, true);

        if (!isset($riskCategories[0]) || !is_array($riskCategories[0]) || !isset($riskCategories[0][$riskType])) {
            return [];
        }

        return $riskCategories[0][$riskType];
    }

    /**
     * Get the names of the danger categories, in the order of the INRS reference list (#4347)
     *
     * Read once: the accidents have their list among their fields, whatever the number of them a page loads.
     *
     * @param  string             $riskType Type of risk ('risk', 'riskenvironmental', etc.)
     * @return array<int, string>           Names by position, the first position being 0
     */
    public static function getDangerCategoryNames(string $riskType = 'risk'): array
    {
        static $names = [];

        if (!isset($names[$riskType])) {
            $names[$riskType] = array_column(self::getDangerCategories($riskType), 'name', 'position');
            ksort($names[$riskType]);
        }

        return $names[$riskType];
    }

    /**
     * Get the danger families to explain in the legend of a document, in the order of the INRS reference list - issue #4316
     *
     * The legend is of no use when the name of the family is already printed under each pictogram
     *
     * @param  string $riskType Type of risk ('risk', 'riskenvironmental', etc.)
     * @return array            List of ['name' => string, 'picto' => string (full path)], empty when there is nothing to explain
     */
    public static function getDangerCategoriesLegend(string $riskType = 'risk'): array
    {
        if (getDolGlobalInt('DIGIRISKDOLIBARR_DOCUMENT_SHOW_PICTO_NAME')) {
            return [];
        }

        $dangerCategories = self::getDangerCategories($riskType);
        usort($dangerCategories, static fn (array $first, array $second): int => (int) $first['position'] <=> (int) $second['position']);

        return array_map(static fn (array $dangerCategory): array => [
            'name'  => (string) $dangerCategory['name'],
            'picto' => dol_buildpath('/digiriskdolibarr/img/categorieDangers/' . $dangerCategory['thumbnail_name'] . '.png', 0)
        ], $dangerCategories);
    }

    /**
     * Get the danger categories a risk list is filtered on, read from the request
     *
     * The field of the lists posts several of them (see getDangerCategoryFilter()), the links of the dashboards only one,
     * and the links of the list itself (sort, pages) the value returned here.
     *
     * @return string Positions of the danger categories separated by "|", the "or" of natural_search(), empty without filter
     */
    public static function getSearchedDangerCategories(): string
    {
        $searchedCategories = [];
        foreach (self::DANGER_CATEGORY_FILTERS as $htmlName) {
            $searchedCategories = array_merge($searchedCategories, GETPOSTISARRAY($htmlName) ? GETPOST($htmlName, 'array:int') : explode('|', (string) GETPOST($htmlName, 'alphanohtml')));
        }

        // The category 0 is one of the scale
        return implode('|', array_unique(array_filter($searchedCategories, static fn ($category): bool => ctype_digit((string) $category))));
    }

    /**
     * Get the field filtering a risk list on several danger categories, as the one filtering it on tags
     *
     * @param  string $htmlName           Name of the field, one of DANGER_CATEGORY_FILTERS: a name of its own for each list
     *                                    of the page, the multiple selection being set up on the id
     * @param  string $searchedCategories Danger categories the list is filtered on, see getSearchedDangerCategories()
     * @param  string $riskType           Type of risk (risk or riskenvironmental)
     * @return string                     HTML field
     */
    public function getDangerCategoryFilter(string $htmlName, string $searchedCategories, string $riskType = 'risk'): string
    {
        global $langs;

        $categories = array_column(self::getDangerCategories($riskType), 'name', 'position');

        $out  = '<div class="divsearchfield">';
        $out .= img_picto($langs->trans('DangerCategories'), $this->picto, 'class="pictofixedwidth"');
        $out .= Form::multiselectarray($htmlName, $categories, explode('|', $searchedCategories), 0, 0, 'minwidth300imp widthcentpercentminusx', 0, 0, '', '', $langs->transnoentities('DangerCategories'));
        $out .= '</div>';

        return $out;
    }


    /**
     * Get risk sub categories from the JSON file
     *
     * @param string $riskType Subtype of risk
     * @return array           Array of risk sub categories, or empty array on failure
     */
    public static function getDangerSubCategories(): array
    {
        $filePath = dol_buildpath('/digiriskdolibarr/js/json/dangerSubCategories.json', 0);

        if (!file_exists($filePath)) {
            return [];
        }

        $jsonContent    = file_get_contents($filePath);
        $riskSubCategories = json_decode($jsonContent, true);

        if (!isset($riskSubCategories[0]) || !is_array($riskSubCategories[0])) {
            return [];
        }
        return $riskSubCategories[0];
    }

    /**
     * Whether the psychosocial levels take the highest level rather than the average
     *
     * The setting applies at each step: the criteria of a factor, the factors of a work unit, and the
     * work units of a groupment or of the company. By default each step takes the average of its levels;
     * with DIGIRISKDOLIBARR_RPS_RATING_WORST it takes the highest of them, so that a red factor is not
     * hidden behind green ones.
     *
     * @return bool True for the highest level, false for the average
     */
    public static function isPsychosocialRatingWorst(): bool
    {
        return getDolGlobalInt('DIGIRISKDOLIBARR_RPS_RATING_WORST') > 0;
    }

    /**
     * Whether a groupment carries its own psychosocial assessment (#6146)
     *
     * Off by default: only the work units are assessed. On, a groupment is qualified and assessed like a
     * work unit, and the elements below it without an assessment of their own take its assessment, as they
     * inherit its other risks. A work unit assessed on its own, or declared not concerned, keeps its own.
     *
     * @return bool True when the groupments are assessed
     */
    public static function isPsychosocialGroupmentAssessment(): bool
    {
        return getDolGlobalInt('DIGIRISKDOLIBARR_RPS_GROUPMENT_ASSESSMENT') > 0;
    }

    /**
     * Nearest groupment above an element that carries a psychosocial assessment of its own (#6146)
     *
     * @param  int   $elementId Work unit or groupment
     * @param  array $parents   Parent id of each element, by element id
     * @param  array $assessed  Groupments assessed on their own, as keys
     * @return int              Groupment id, 0 when no groupment above the element is assessed
     */
    public static function getPsychosocialCoveringGroupment(int $elementId, array $parents, array $assessed): int
    {
        $parentId = (int) ($parents[$elementId] ?? 0);
        $guard    = 0;
        while ($parentId > 0 && $guard++ < 50) {
            if (!empty($assessed[$parentId])) {
                return $parentId;
            }
            $parentId = (int) ($parents[$parentId] ?? 0);
        }

        return 0;
    }

    /**
     * Value of psychosocial levels, from 1 to 4: their average, or the highest of them when the setup
     * asks for it (isPsychosocialRatingWorst())
     *
     * @param  array      $levels Levels from 1 to 4, any other value is left out
     * @return float|null         Average or highest level, null without any level
     */
    public static function getPsychosocialRatingValue(array $levels): ?float
    {
        $levels = array_values(array_filter(array_map('floatval', $levels), function ($level) {
            return $level >= 1 && $level <= 4;
        }));

        if (empty($levels)) {
            return null;
        }

        return self::isPsychosocialRatingWorst() ? max($levels) : array_sum($levels) / count($levels);
    }

    /**
     * Level from 1 to 4 of a psychosocial value: the levels change at .5
     *
     * @param  float $value Average or level from 1 to 4
     * @return int          Level from 1 to 4
     */
    public static function getPsychosocialScaleOfValue(float $value): int
    {
        if ($value >= 3.5) {
            return 4;
        }
        if ($value >= 2.5) {
            return 3;
        }
        if ($value >= 1.5) {
            return 2;
        }
        return 1;
    }

    /**
     * Level of the psychosocial scale (1 to 4) of a Digirisk cotation (0 to 100), with the bounds of Risk::$cotations.
     *
     * @param  int $cotation Cotation of an assessment
     * @return int           Level from 1 to 4
     */
    public static function getPsychosocialScaleOfCotation(int $cotation): int
    {
        if ($cotation >= 80) {
            return 4;
        }
        if ($cotation >= 51) {
            return 3;
        }
        if ($cotation >= 48) {
            return 2;
        }
        return 1;
    }

    /**
     * Level from 1 to 4 of psychosocial levels, read with the setup: the level of their average or the
     * highest of them
     *
     * @param  array $levels Levels from 1 to 4
     * @return int           Level from 1 to 4, 0 without any level
     */
    public static function getPsychosocialRatingLevel(array $levels): int
    {
        $value = self::getPsychosocialRatingValue($levels);

        return $value === null ? 0 : self::getPsychosocialScaleOfValue($value);
    }

    /**
     * Translation key of a text that names or explains the psychosocial rating: the key itself for the
     * average, the key followed by "Worst" for the highest level
     *
     * @param  string $key Translation key of the average
     * @return string      Translation key matching the setup
     */
    public static function getPsychosocialRatingLangKey(string $key): string
    {
        return self::isPsychosocialRatingWorst() ? $key . 'Worst' : $key;
    }

    /**
     * Rate again the current consolidated psychosocial assessments of the entity from their answers, once
     * the rating method changed
     *
     * The blocks compute the levels from the answers, while the risk list, the statistics and the single
     * document read the cotation recorded on the assessment: without this, they would keep the previous
     * method until the next assessment of each work unit. Only the current assessment of each risk is
     * rated again, the history keeps the cotation it was recorded with.
     *
     * @param  DoliDB $db Database handler
     * @return int        Number of assessments whose cotation changed, -1 on error
     */
    public static function rateConsolidatedPsychosocialAssessments(DoliDB $db): int
    {
        global $conf;

        $sql  = 'SELECT ra.rowid, ra.cotation, a.sub_category, a.scale';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_riskassessment ra';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'digiriskdolibarr_risk r ON r.rowid = ra.fk_risk';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpsanswer a ON a.fk_riskassessment = ra.rowid';
        $sql .= ' WHERE r.category = ' . self::PSYCHOSOCIAL_CATEGORY_POSITION . ' AND r.status > 0';
        $sql .= ' AND r.entity = ' . (int) $conf->entity . " AND ra.status > 0 AND ra.method = 'rps'";
        $sql .= ' AND ra.rowid = (SELECT MAX(ra_last.rowid) FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_riskassessment ra_last';
        $sql .= '   WHERE ra_last.fk_risk = ra.fk_risk AND ra_last.status > 0)';

        $resql = $db->query($sql);
        if (!$resql) {
            return -1;
        }

        $assessments = [];
        while ($obj = $db->fetch_object($resql)) {
            $assessmentId = (int) $obj->rowid;
            $subCategory  = (int) $obj->sub_category;

            $assessments[$assessmentId]['cotation'] = (int) $obj->cotation;
            // Positions 6 and 7 describe the prevention context and the impact, not an exposure
            if ($subCategory >= 0 && $subCategory <= 5) {
                $assessments[$assessmentId]['criteria'][$subCategory][] = (int) $obj->scale;
            }
        }

        $scaleToCotation = [1 => 0, 2 => 48, 3 => 51, 4 => 100];
        $changed         = 0;
        foreach ($assessments as $assessmentId => $assessment) {
            $factors = [];
            foreach ($assessment['criteria'] ?? [] as $subCategory => $criteria) {
                $factors[$subCategory] = self::getPsychosocialRatingLevel($criteria);
            }

            $level = self::getPsychosocialRatingLevel($factors);
            if ($level == 0 || $scaleToCotation[$level] == $assessment['cotation']) {
                continue;
            }

            $sql = 'UPDATE ' . MAIN_DB_PREFIX . 'digiriskdolibarr_riskassessment SET cotation = ' . $scaleToCotation[$level];
            $sql .= ' WHERE rowid = ' . $assessmentId;
            if (!$db->query($sql)) {
                return -1;
            }
            $changed++;
        }

        return $changed;
    }

    /**
     * SQL condition true when a psychosocial risk is the consolidated risk of its work unit
     *
     * Before the consolidated block, a psychosocial risk was a risk like any other: several per
     * work unit, each one with its own description and assessed with the standard or advanced
     * cotation. Such a risk is never the consolidated risk of its unit, which is only a risk whose
     * latest assessment uses the "rps" method, or a risk not assessed yet. Without this condition
     * the oldest of those risks was taken for the consolidated one: hidden from the risk list with
     * all its siblings, and overwritten by the next assessment of the block.
     *
     * Only meaningful on a psychosocial risk without factor (sub_category empty or -1).
     *
     * @param  string $alias Alias of the risk table in the query
     * @return string        SQL condition
     */
    public static function getConsolidatedPsychosocialSqlCondition(string $alias = 'r'): string
    {
        return "COALESCE((SELECT ra_last.method FROM " . MAIN_DB_PREFIX . "digiriskdolibarr_riskassessment ra_last"
            . " WHERE ra_last.fk_risk = " . $alias . ".rowid AND ra_last.status > 0"
            . " ORDER BY ra_last.rowid DESC LIMIT 1), 'rps') = 'rps'";
    }

    /**
     * Psychosocial factor of a risk filed without any sub-category, read on its description (#5884).
     *
     * Such a risk comes from the first versions of the module. Its factor is recognised by the translated label
     * of the psychosocial sub-categories, then by the keywords of each factor (PsychosocialFactorKeywords<position>
     * of the language files), in French, in the language of the entity and in the one of the user: a base filled
     * in English recognises its factors as well as a French one. Case and accents are ignored.
     *
     * @param  string   $description Description of the risk
     * @return int|null              Position of the sub-category (0 to 7), null when none is recognised
     */
    public static function guessPsychosocialFactor(string $description): ?int
    {
        global $conf, $langs;

        static $candidates = null;

        if ($candidates === null) {
            $candidates = ['labels' => [], 'keywords' => []];

            $languages = ['fr_FR'];
            $entityLanguage = getDolGlobalString('MAIN_LANG_DEFAULT');
            if ($entityLanguage !== '' && $entityLanguage !== 'auto') {
                $languages[] = $entityLanguage;
            }
            if (is_object($langs) && !empty($langs->defaultlang)) {
                $languages[] = $langs->defaultlang;
            }

            $subCategories = self::getDangerSubCategories()[self::PSYCHOSOCIAL_CATEGORY_POSITION] ?? [];
            foreach ($subCategories as $subCategory) {
                $candidates['labels'][] = [(int) $subCategory['position'], (string) $subCategory['name']];
            }

            foreach (array_unique($languages) as $language) {
                $outputLangs = new Translate('', $conf);
                $outputLangs->setDefaultLang($language);
                $outputLangs->load('digiriskdolibarr@digiriskdolibarr');

                foreach ($subCategories as $subCategory) {
                    $position = (int) $subCategory['position'];
                    $label    = $outputLangs->transnoentities($subCategory['label']);
                    if ($label !== $subCategory['label']) {
                        $candidates['labels'][] = [$position, $label];
                    }

                    $keywordsKey = 'PsychosocialFactorKeywords' . $position;
                    $keywords    = $outputLangs->transnoentities($keywordsKey);
                    if ($keywords !== $keywordsKey) {
                        foreach (explode('|', $keywords) as $keyword) {
                            $candidates['keywords'][] = [$position, $keyword];
                        }
                    }
                }
            }

            foreach ($candidates as $kind => $list) {
                foreach ($list as $index => $candidate) {
                    $candidates[$kind][$index][1] = dol_string_unaccent(mb_strtolower(trim($candidate[1])));
                }
                $candidates[$kind] = array_values(array_filter($candidates[$kind], fn($candidate) => $candidate[1] !== ''));
            }
        }

        $text = dol_string_unaccent(mb_strtolower(trim($description)));
        if ($text === '') {
            return null;
        }

        // A label first: a keyword of a factor may appear in the label of another one
        foreach (['labels', 'keywords'] as $kind) {
            foreach ($candidates[$kind] as $candidate) {
                if (mb_strpos($text, $candidate[1]) !== false) {
                    return $candidate[0];
                }
            }
        }

        return null;
    }

    /**
     * Psychosocial risks of the former method on a work unit, one per factor, that a consolidation replaces (#5883).
     *
     * The consolidated risk of the unit - without factor, its latest assessment coming from the block - is kept.
     * A risk without factor assessed with its own cotation, entered before the block, is a risk like any other:
     * it stays. A risk filed before sub_category existed has its factor read on its description (#5884).
     *
     * @param  int   $elementId Work unit
     * @return array|int        sources (risks of a factor 0 to 5: rowid, sub, scale, criterion, label), extraIds
     *                          (prevention context and impact, 6 and 7, archived with them), keepRiskId and
     *                          latestDate; -1 if KO
     */
    public function getPsychosocialConsolidationSources(int $elementId)
    {
        // The RPS-DU grid only exists in French (choice of 03/11): a criterion is found by its name, without
        // case nor accents
        $byName = [];
        foreach (self::getPsychosocialRiskGrid() as $criterion) {
            $byName[dol_string_unaccent(mb_strtolower(trim($criterion['name'])))] = $criterion;
        }

        $sql  = 'SELECT r.rowid, r.sub_category, r.description,';
        $sql .= ' (SELECT ra.cotation FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_riskassessment ra';
        $sql .= '   WHERE ra.fk_risk = r.rowid AND ra.status > 0 ORDER BY ra.rowid DESC LIMIT 1) AS cotation,';
        $sql .= ' (SELECT ra.date_riskassessment FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_riskassessment ra';
        $sql .= '   WHERE ra.fk_risk = r.rowid AND ra.status > 0 ORDER BY ra.rowid DESC LIMIT 1) AS dt,';
        $sql .= ' CASE WHEN ' . self::getConsolidatedPsychosocialSqlCondition('r') . ' THEN 1 ELSE 0 END AS consolidated';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_risk r';
        $sql .= ' WHERE r.fk_element = ' . $elementId;
        $sql .= ' AND r.category = ' . (int) self::PSYCHOSOCIAL_CATEGORY_POSITION;
        $sql .= ' AND r.status NOT IN (' . self::STATUS_DELETED . ', ' . self::STATUS_ARCHIVED . ')';
        $sql .= ' AND r.entity IN (' . getEntity('digiriskelement') . ')';
        $sql .= ' ORDER BY r.rowid ASC';

        $resql = $this->db->query($sql);
        if (!$resql) {
            $this->error = $this->db->lasterror();
            return -1;
        }

        $result = ['sources' => [], 'extraIds' => [], 'keepRiskId' => 0, 'latestDate' => ''];
        while ($obj = $this->db->fetch_object($resql)) {
            $sub = ($obj->sub_category === null || $obj->sub_category === '') ? null : (int) $obj->sub_category;

            if (($sub === null || $sub < 0) && !empty($obj->consolidated) && $result['keepRiskId'] <= 0) {
                $result['keepRiskId'] = (int) $obj->rowid;
                continue;
            }

            if ($sub === null) {
                $sub = self::guessPsychosocialFactor((string) $obj->description);
            }

            // The positions 6 and 7 describe the prevention context and the impact: no exposure factor, but they
            // come from the same batch of risks and have nothing to do in the list once the unit is consolidated
            if ($sub === 6 || $sub === 7) {
                $result['extraIds'][] = (int) $obj->rowid;
                continue;
            }

            if ($sub === null || $sub < 0 || $sub > 5) {
                continue;
            }

            $matched = $byName[dol_string_unaccent(mb_strtolower(trim((string) $obj->description)))] ?? null;

            $result['sources'][] = [
                'rowid'     => (int) $obj->rowid,
                'sub'       => $sub,
                'scale'     => self::getPsychosocialScaleOfCotation((int) $obj->cotation),
                'criterion' => $matched ? (int) $matched['position'] : 0,
                'label'     => (string) $obj->description,
            ];

            if (!empty($obj->dt)) {
                $result['latestDate'] = max($result['latestDate'], (string) $obj->dt);
            }
        }

        return $result;
    }

    /**
     * Consolidate the psychosocial risks of the former method of a work unit, in a transaction of its own.
     *
     * They become one assessment of the consolidated risk of the unit, created when missing, rated as a grid entered
     * in the block: the average of the factors, or the highest of them as the setup asks (getPsychosocialRatingLevel()),
     * the level of each factor being kept in its answers. The original risks go to the archives: out of the active
     * list, not destroyed.
     *
     * @param  User  $user      User consolidating
     * @param  int   $elementId Work unit
     * @return array            result (1 consolidated, 0 nothing to consolidate, -1 KO), consolidated (number of
     *                          factor risks), archived (number of risks archived), fk_risk, cotation and error
     */
    public function consolidatePsychosocialRisks(User $user, int $elementId): array
    {
        global $langs;

        require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';

        $report  = ['result' => 0, 'consolidated' => 0, 'archived' => 0, 'fk_risk' => 0, 'cotation' => 0, 'error' => ''];
        $sources = $this->getPsychosocialConsolidationSources($elementId);
        if (!is_array($sources)) {
            return array_merge($report, ['result' => -1, 'error' => $this->error]);
        }
        if (empty($sources['sources'])) {
            return $report;
        }

        $fail = function (string $error) use ($report): array {
            $this->db->rollback();
            return array_merge($report, ['result' => -1, 'error' => $error]);
        };

        $this->db->begin();

        $riskAssessment      = new RiskAssessment($this->db);
        $numberingModuleName = [
            'riskanalysis/' . $this->element           => getDolGlobalString('DIGIRISKDOLIBARR_RISK_ADDON'),
            'riskanalysis/' . $riskAssessment->element => getDolGlobalString('DIGIRISKDOLIBARR_RISKASSESSMENT_ADDON'),
        ];
        list($refRiskMod, $refEvaluationMod) = saturne_require_objects_mod($numberingModuleName, 'digiriskdolibarr');

        $keepRiskId = $sources['keepRiskId'];
        if ($keepRiskId <= 0) {
            $risk               = new self($this->db);
            $risk->fk_element   = $elementId;
            $risk->ref          = $refRiskMod->getNextValue($risk);
            $risk->category     = self::PSYCHOSOCIAL_CATEGORY_POSITION;
            $risk->sub_category = self::SUB_CATEGORY_NOT_SPECIFIED;
            $risk->description  = $langs->transnoentities('PsychosocialRisks');
            $risk->status       = self::STATUS_VALIDATED;
            $risk->fk_projet    = getDolGlobalInt('DIGIRISKDOLIBARR_DU_PROJECT');

            if ($risk->create($user) <= 0) {
                return $fail($risk->errorsToString() ?: $risk->error);
            }
            $keepRiskId = $risk->id;
        }

        // A factor carried by several risks, then the unit, are rated as a grid entered in the block
        $factorCriteria = [];
        foreach ($sources['sources'] as $source) {
            $factorCriteria[$source['sub']][] = $source['scale'];
        }
        $factors = [];
        foreach ($factorCriteria as $factor => $criteria) {
            $factors[$factor] = self::getPsychosocialRatingLevel($criteria);
        }

        $evaluation                      = new RiskAssessment($this->db);
        $evaluation->fk_risk             = $keepRiskId;
        $evaluation->ref                 = $refEvaluationMod->getNextValue($evaluation);
        $evaluation->cotation            = self::PSYCHOSOCIAL_SCALE_COTATIONS[self::getPsychosocialRatingLevel($factors)];
        $evaluation->status              = RiskAssessment::STATUS_VALIDATED;
        $evaluation->method              = 'rps';
        $evaluation->comment             = $langs->transnoentities('PsychosocialConsolidationComment', count($sources['sources']));
        $evaluation->date_riskassessment = $sources['latestDate'] ? $this->db->jdate($sources['latestDate']) : dol_now();

        if ($evaluation->create($user) <= 0) {
            return $fail($evaluation->errorsToString() ?: $evaluation->error);
        }

        $seen = [];
        foreach ($sources['sources'] as $source) {
            // The unique key is (assessment, criterion): a criterion seen twice must not make the whole
            // consolidation fail
            $criterion = $source['criterion'];
            while (isset($seen[$criterion])) {
                $criterion += 1000;
            }
            $seen[$criterion] = true;

            $rpsAnswer = new RpsAnswer($this->db);
            if ($rpsAnswer->createAnswer($user, (int) $evaluation->id, (int) $criterion, $source['label'], (int) $source['sub'], (int) $source['scale']) <= 0) {
                return $fail($rpsAnswer->errorsToString() ?: $rpsAnswer->error);
            }
        }

        $archivedIds = array_merge($sources['extraIds'], array_column($sources['sources'], 'rowid'));
        $sql         = 'UPDATE ' . MAIN_DB_PREFIX . $this->table_element . ' SET status = ' . self::STATUS_ARCHIVED;
        $sql        .= ' WHERE rowid IN (' . implode(',', array_map('intval', $archivedIds)) . ')';
        if (!$this->db->query($sql)) {
            return $fail($this->db->lasterror());
        }

        $this->db->commit();

        return array_merge($report, [
            'result'       => 1,
            'consolidated' => count($sources['sources']),
            'archived'     => count($archivedIds),
            'fk_risk'      => (int) $keepRiskId,
            'cotation'     => (int) $evaluation->cotation,
        ]);
    }

    /**
     * Get the factors of the consolidated psychosocial assessments, by risk
     *
     * A psychosocial risk assessed with the consolidated methods holds one assessment for the
     * whole unit and keeps the level of each factor in llx_digiriskdolibarr_rpsanswer. Both
     * psychosocial tables of the risk assessment document are built on sub-categories, so they
     * need those factors rather than the single line of the risk.
     *
     * Only the latest assessment of each risk is read, and a factor assessed by several criteria
     * takes their average or the highest of them, as the setup asks (getPsychosocialRatingLevel()).
     *
     * @param  array $risks Risks the document is built on
     * @return array        Cotation of each factor, by risk id then sub-category position
     */
    public static function getConsolidatedPsychosocialFactors(array $risks): array
    {
        global $db;

        $riskIds = [];
        foreach ($risks as $risk) {
            if ($risk->category == self::PSYCHOSOCIAL_CATEGORY_POSITION) {
                $riskIds[] = (int) $risk->id;
            }
        }

        return RpsAnswer::fetchFactorCotationsByRisk($db, $riskIds);
    }

    /**
     * Get the INRS psychosocial risk assessment grid (RPS-DU tool, brochure ED 6403)
     *
     * Each criterion carries the family heading it is printed under in the official grid, the
     * question asked during the interview and the sub-category of the psychosocial danger
     * category it is filed under, so a criterion assessed here feeds the same tables of the
     * risk assessment document as a factor entered with the "Faire le point" method.
     *
     * "reversed" tells which way the four colours run: on a criterion describing a constraint
     * ("Les salariés sont-ils soumis à des contraintes de rythmes élevés ?") answering "Jamais"
     * is the green answer, while on a criterion describing a resource ("Les objectifs des
     * salariés sont-ils clairement définis ?") answering "Jamais" is the red one.
     *
     * @return array Array of criteria, or empty array on failure
     */
    public static function getPsychosocialRiskGrid(): array
    {
        $filePath = dol_buildpath('/digiriskdolibarr/js/json/psychosocialRiskGrid.json', 0);

        if (!file_exists($filePath)) {
            return [];
        }

        $criteria = json_decode(file_get_contents($filePath), true);

        if (!is_array($criteria)) {
            return [];
        }

        return $criteria;
    }


    /**
	 * Get danger category picto path
	 *
	 * @param         $object
     * @param  string $riskType                   Type of risk ('risk', 'riskenvironmental', etc.)
	 * @return string $category['thumbnail_name'] Path to danger category picto, -1 if don't exist
	 */
	public function getDangerCategory($object, string $riskType = 'risk')
	{
		$risk_categories = static::getDangerCategories($riskType);
		foreach ($risk_categories as $category) {
			if ($category['position'] == $object->category) {
				return $category['thumbnail_name'];
			}
		}

		return -1;
	}

	/**
	 * Formate le libellé enrichi d'une catégorie de danger, destiné aux infobulles
	 *
	 * Les catégories de pénibilité portent un bloc réglementaire qui n'a de sens qu'au
	 * survol : il ne doit jamais atterrir dans un PDF, un ODT, un export ou une description.
	 *
	 * @param  array  $category Danger category as defined in dangerCategories.json
	 * @return string           Category name, suffixed by its regulatory block when it has one
	 */
	public function formatDangerCategoryTooltip(array $category)
	{
		global $langs;

		$tooltip = $category['name'];
		if (!empty($category['reference'])) {
			$tooltip .= '&#10;' . $langs->transnoentities('DangerCategoryReference') . ' : ' . $category['reference'];
			$tooltip .= '&#10;' . $langs->transnoentities('DangerCategoryC2P') . ' : ' . $category['c2p'];
			$tooltip .= '&#10;' . $langs->transnoentities('DangerCategoryExposureCriteria') . ' : ' . $category['criteres'];
			$tooltip .= '&#10;' . $langs->transnoentities('DangerCategoryRegulatoryThreshold') . ' : ' . $category['seuil'];
		}

		return $tooltip;
	}

	/**
	 * Get danger category name
	 *
	 * @param         $object
	 * @param  string $riskType         Type of risk ('risk', 'riskenvironmental', etc.)
	 * @return string $category['name'] Name of the danger category, -1 if don't exist
	 */
	public function getDangerCategoryName($object, string $riskType = 'risk')
	{
		$risk_categories = static::getDangerCategories($riskType);
		foreach ($risk_categories as $category) {
			if ($category['position'] == $object->category) {
				return $category['name'];
			}
		}

		return -1;
	}

	/**
	 * Get danger category tooltip
	 *
	 * Réservé à la construction d'un aria-label : le retour contient le bloc
	 * réglementaire des catégories de pénibilité, contrairement à getDangerCategoryName().
	 *
	 * @param         $object
	 * @param  string $riskType Type of risk ('risk', 'riskenvironmental', etc.)
	 * @return string           Tooltip of the danger category, -1 if don't exist
	 */
	public function getDangerCategoryTooltip($object, string $riskType = 'risk')
	{
		$risk_categories = static::getDangerCategories($riskType);
		foreach ($risk_categories as $category) {
			if ($category['position'] == $object->category) {
				return $this->formatDangerCategoryTooltip($category);
			}
		}

		return -1;
	}

    /**
     * Get danger sub category name
     *
     * @param  int    $position
     *
     */
    public function getDangerSubCategoryName($mainCategory, $position) {
        $subCategories = static::getDangerSubCategories();
        if (!isset($subCategories[$mainCategory]) || !is_array($subCategories[$mainCategory])) {
            return -1;
        }
        foreach ($subCategories[$mainCategory] as $subCategory) {
            if ($subCategory['position'] == $position) {
                return $subCategory['label'];
            }
        }

        return -1;
    }

    /**
     * Get danger sub category scale label
     *
     * @param  int            $scale       Cotation
     * @param  Translate|null $outputLangs Language of the document being generated, the user language when null
     * @return mixed
     */
    public function getDangerSubCategoryScaleLabel($scale, $outputLangs = null) {
        global $langs;

        // A generated document carries its own language: the user one printed "Weak" or
        // "Moderate" in a French risk assessment document generated by an English user
        $labelLangs = $outputLangs ?? $langs;
        if ($scale < 48) {
            return $labelLangs->trans('Weak');
        } elseif ($scale < 51) {
            return $labelLangs->trans('Moderate');
        } elseif ($scale < 80) {
            return $labelLangs->trans('High');
        } else {
            // The cotation scale has a fourth level, which getEvaluationScale() already knows:
            // an unacceptable factor used to be printed as a dash in the risk assessment document
            return $labelLangs->trans('Extreme');
        }
    }

	/**
	 * Get danger category picto name
	 *
	 * @param  string $name
     * @param  string $riskType         Type of risk ('risk', 'riskenvironmental', etc.)
	 * @return string $category['name'] Name to danger category picto, -1 if don't exist
	 */
	public function getDangerCategoryPositionByName($name, string $riskType = 'risk')
	{
		$risk_categories = static::getDangerCategories($riskType);
		foreach ($risk_categories as $category) {
			// Only a few categories carry the label used by Digirisk WordPress
			if ($category['name'] == $name || (isset($category['nameDigiriskWordPress']) && $category['nameDigiriskWordPress'] == $name)) {
				return $category['position'];
			}
		}

		return -1;
	}

	/**
	 * Get danger category picto path
	 *
	 * @param  int    $position
     * @param  string $riskType                   Type of risk ('risk', 'riskenvironmental', etc.)
	 * @return string $category['thumbnail_name'] Path to danger category picto, -1 if don't exist
	 */
	public function getDangerCategoryByPosition($position, string $riskType = 'risk')
	{
		$risk_categories = static::getDangerCategories($riskType);
		foreach ($risk_categories as $category) {
			if ($category['position'] == $position) {
				return $category['thumbnail_name'];
			}
		}

		return -1;
	}

	/**
	 * Get danger category name by position
	 *
	 * @param  int    $position
	 * @param  string $riskType         Type of risk ('risk', 'riskenvironmental', etc.)
	 * @return string $category['name'] Name of the danger category, -1 if don't exist
	 */
	public function getDangerCategoryNameByPosition($position, string $riskType = 'risk')
	{
		$risk_categories = static::getDangerCategories($riskType);
		foreach ($risk_categories as $category) {
			if ($category['position'] == $position) {
				return $category['name'];
			}
		}

		return -1;
	}

	/**
	 * Get fire permit risk categories json in /digiriskdolibarr/js/json/
	 *
	 * @return	array $risk_categories
	 */
	public function getFirePermitDangerCategories()
	{
		$json_categories = file_get_contents(dol_buildpath('/digiriskdolibarr/js/json/firePermitDangerCategories.json', 0));
		return json_decode($json_categories, true);
	}

	/**
	 * Get fire permit danger category picto path
	 *
	 * @param $object
	 * @return    string $category['thumbnail_name']     path to fire permit danger category picto, -1 if don't exist
	 */
	public function getFirePermitDangerCategory($object)
	{
		$risk_categories = $this->getFirePermitDangerCategories();
		foreach ($risk_categories as $category) {
			if ($category['position'] == $object->category) {
				return $category['thumbnail_name'];
			}
		}

		return -1;
	}

	/**
	 * Get fire permit danger category picto name
	 *
	 * @param $object
	 * @return    string $category['name']     name to fire permit danger category picto, -1 if don't exist
	 */
	public function getFirePermitDangerCategoryName($object)
	{
		$risk_categories = $this->getFirePermitDangerCategories();
		foreach ($risk_categories as $category) {
			if ($category['position'] == $object->category) {
				return $category['name'];
			}
		}

		return -1;
	}

    /**
     * check if risk not exists for a digirisk element
     *
     * @param  int       $limit Limit
     * @return array|int        Int <0 if KO, array of pages if OK
     * @throws Exception
     */
    public function checkNotExistsDigiriskElementForRisk(int $limit = 0)
    {
        dol_syslog(__METHOD__, LOG_DEBUG);

        $digiriskElement = new DigiriskElement($this->db);

        $sql  = 'SELECT ';
        $sql .= $this->getFieldList('t');
        $sql .= ' FROM ' . MAIN_DB_PREFIX . $this->table_element . ' as t';
        $sql .= ' WHERE !EXISTS';
        $sql .= ' ( SELECT ';
        $sql .= $digiriskElement->getFieldList('d');
        $sql .= ' FROM ' . MAIN_DB_PREFIX . $digiriskElement->table_element . ' as d';
        $sql .= ' WHERE d.rowid = t.fk_element )';

        $records = [];
        $resql   = $this->db->query($sql);
        if ($resql) {
            $num = $this->db->num_rows($resql);
            $i = 0;
            while ($i < ($limit ? min($limit, $num) : $num)) {
                $obj = $this->db->fetch_object($resql);

                $record = new $this($this->db);
                $record->setVarsFromFetchObj($obj);

                $records[$record->id] = $record;

                $i++;
            }
            $this->db->free($resql);

            return $records;
        } else {
            $this->errors[] = 'Error ' . $this->db->lasterror();
            dol_syslog(__METHOD__ . ' ' . join(',', $this->errors), LOG_ERR);
            return -1;
        }
    }

    /**
     * check if risk assessment not exists for a risk
     *
     * @param  int       $limit Limit
     * @return array|int        Int <0 if KO, array of pages if OK
     * @throws Exception
     */
    public function checkNotExistsRiskAssessmentForRisk(int $limit = 0)
    {
        dol_syslog(__METHOD__, LOG_DEBUG);

        $riskAssessment = new RiskAssessment($this->db);

        $sql  = 'SELECT ';
        $sql .= $this->getFieldList('t');
        $sql .= ' FROM ' . MAIN_DB_PREFIX . $this->table_element . ' as t';
        $sql .= ' WHERE !EXISTS';
        $sql .= ' (SELECT ';
        $sql .= $riskAssessment->getFieldList('ra');
        $sql .= ' FROM ' . MAIN_DB_PREFIX . $riskAssessment->table_element . ' as ra';
        $sql .= ' WHERE ra.fk_risk = t.rowid)';

        $records = [];
        $resql   = $this->db->query($sql);
        if ($resql) {
            $num = $this->db->num_rows($resql);
            $i = 0;
            while ($i < ($limit ? min($limit, $num) : $num)) {
                $obj = $this->db->fetch_object($resql);

                $record = new $this($this->db);
                $record->setVarsFromFetchObj($obj);

                $records[$record->id] = $record;

                $i++;
            }
            $this->db->free($resql);

            return $records;
        } else {
            $this->errors[] = 'Error ' . $this->db->lasterror();
            dol_syslog(__METHOD__ . ' ' . join(',', $this->errors), LOG_ERR);
            return -1;
        }
    }

	/**
	 * Get children tasks
	 *
	 * @param $risk
	 * @return array|int $records or -1 if error
	 * @throws Exception
	 */
	public function getRelatedTasks($risk)
	{
		$sql = "SELECT * FROM " . MAIN_DB_PREFIX . 'projet_task_extrafields' . ' WHERE fk_risk =' . $risk->id;

		$resql = $this->db->query($sql);

		if ($resql) {
			$num = $this->db->num_rows($resql);
			$i   = 0;
			$records = array();
			while ($i < $num) {
				$obj = $this->db->fetch_object($resql);
				$record = new SaturneTask($this->db);
				$record->fetch($obj->fk_object);
				$records[$record->id] = $record;
				$i++;
			}
			$this->db->free($resql);

			return $records;
		} else {
			$this->errors[] = 'Error ' . $this->db->lasterror();
			dol_syslog(__METHOD__ . ' ' . join(',', $this->errors), LOG_ERR);

			return -1;
		}
	}

    /**
     * @var string Source type, in llx_element_element, of a task linked to a risk other than the one of its fk_risk
     */
    public const LINKED_TASK_SOURCETYPE = 'project_task';

    /**
     * Consolidated psychosocial risk of a work unit: the oldest risk without factor whose latest assessment comes
     * from the psychosocial block, or which has none yet.
     *
     * @param  DoliDB $db        Database handler
     * @param  int    $elementId Work unit
     * @return int               Risk id, 0 when the unit has none yet
     */
    public static function getConsolidatedPsychosocialRiskId(DoliDB $db, int $elementId): int
    {
        $sql  = 'SELECT r.rowid FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_risk as r';
        $sql .= ' WHERE r.fk_element = ' . $elementId;
        $sql .= ' AND r.category = ' . (int) self::PSYCHOSOCIAL_CATEGORY_POSITION;
        $sql .= ' AND r.status > 0 AND (r.sub_category IS NULL OR r.sub_category = ' . self::SUB_CATEGORY_NOT_SPECIFIED . ')';
        $sql .= ' AND ' . self::getConsolidatedPsychosocialSqlCondition('r');
        $sql .= ' AND r.entity IN (' . getEntity('digiriskelement') . ')';
        $sql .= ' ORDER BY r.rowid ASC LIMIT 1';

        $resql = $db->query($sql);
        $obj   = $resql ? $db->fetch_object($resql) : null;

        return $obj ? (int) $obj->rowid : 0;
    }

    /**
     * Psychosocial risks the risk list leaves out, so its pagination, its total and the tiles of its dashboard only
     * count the rows it shows (#6102)
     *
     * - A risk with a factor - one per criterion with the RPS-DU grid, one per factor with "Faire le point" - is the
     *   detail of an assessment: it is read in the psychosocial block.
     * - The consolidated risk of an element is only listed when the element is declared concerned, and only once:
     *   the duplicates born of repeated clicks do not clutter the list. The oldest one is kept, the one the
     *   psychosocial block takes up at each assessment.
     * - A psychosocial risk entered before the consolidated block, with its own description and its standard or
     *   advanced cotation, is a risk like any other: it stays listed.
     *
     * @param  string $riskType     Type of risk ('risk' or 'riskenvironmental')
     * @param  array  $stateByUnit  Psychosocial state of each work unit, and of each groupment the setup assesses, by
     *                              element id ($rpsStateByUnit of digiriskdolibarr_rps_scope_data.tpl.php). An element
     *                              missing from it is not filtered on its state
     * @param  int    $elementId    Element the list shows the risks of, 0 for every element
     * @param  bool   $withArchived Whether the list shows the archived risks, when its status filter asks for them
     * @return int[]                Risk ids
     */
    public function getPsychosocialRiskIdsHiddenFromList(string $riskType, array $stateByUnit, int $elementId = 0, bool $withArchived = false): array
    {
        $sql  = 'SELECT r.rowid, r.fk_element, r.sub_category,';
        $sql .= ' CASE WHEN ' . self::getConsolidatedPsychosocialSqlCondition('r') . ' THEN 1 ELSE 0 END AS consolidated';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . $this->table_element . ' as r';
        $sql .= ' WHERE r.entity IN (' . getEntity($this->element) . ')';
        $sql .= ' AND r.category = ' . (int) self::PSYCHOSOCIAL_CATEGORY_POSITION;
        $sql .= " AND r.type = '" . $this->db->escape($riskType) . "'";
        $sql .= ' AND r.status <> ' . self::STATUS_DELETED;
        if (!$withArchived) {
            $sql .= ' AND r.status <> ' . self::STATUS_ARCHIVED;
        }
        if ($elementId > 0) {
            $sql .= ' AND r.fk_element = ' . $elementId;
        }
        $sql .= ' ORDER BY r.rowid ASC';

        $resql = $this->db->query($sql);
        if (!$resql) {
            dol_syslog(__METHOD__ . ' ' . $this->db->lasterror(), LOG_ERR);
            return [];
        }

        $hiddenRiskIds = [];
        $rowShownFor   = [];
        while ($obj = $this->db->fetch_object($resql)) {
            $riskElementId = (int) $obj->fk_element;
            $subCategory   = ($obj->sub_category === null || $obj->sub_category === '') ? self::SUB_CATEGORY_NOT_SPECIFIED : (int) $obj->sub_category;

            if ($subCategory < 0 && empty($obj->consolidated)) {
                continue;
            }

            // Only the work units, and the groupments the setup assesses, have a state: another element is not filtered
            if ($subCategory >= 0 || (isset($stateByUnit[$riskElementId]) && $stateByUnit[$riskElementId] !== 1) || !empty($rowShownFor[$riskElementId])) {
                $hiddenRiskIds[] = (int) $obj->rowid;
                continue;
            }
            $rowShownFor[$riskElementId] = 1;
        }
        $this->db->free($resql);

        return $hiddenRiskIds;
    }

    /**
     * Actions of the project of the risk assessment document that could be linked to this risk: matching the search
     * on their reference or label, neither created for this risk nor already linked to it (#5878).
     *
     * @param  string $search Text searched in the reference and the label, every action when empty
     * @param  int    $limit  Maximum number of actions
     * @return array          Actions: id, ref, label, and the reference of the GP/UT of their own risk
     */
    public function searchLinkableTasks(string $search, int $limit = 20): array
    {
        $projectId = getDolGlobalInt('DIGIRISKDOLIBARR_DU_PROJECT');
        if ($projectId <= 0) {
            return [];
        }

        $excluded = self::getLinkedTaskIdsByRisk($this->db, [(int) $this->id])[(int) $this->id] ?? [];

        $sql  = 'SELECT t.rowid, t.ref, t.label, d.ref AS element_ref';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . 'projet_task t';
        $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'projet_task_extrafields te ON te.fk_object = t.rowid';
        $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'digiriskdolibarr_risk r ON r.rowid = te.fk_risk';
        $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'digiriskdolibarr_digiriskelement d ON d.rowid = r.fk_element';
        $sql .= ' WHERE t.fk_projet = ' . $projectId;
        $sql .= ' AND (te.fk_risk IS NULL OR te.fk_risk <> ' . (int) $this->id . ')';
        if (!empty($excluded)) {
            $sql .= ' AND t.rowid NOT IN (' . implode(',', array_map('intval', $excluded)) . ')';
        }
        if (trim($search) !== '') {
            $sql .= natural_search(['t.ref', 't.label'], trim($search));
        }
        $sql .= ' ORDER BY t.rowid DESC';
        $sql .= $this->db->plimit($limit);

        $tasks = [];
        $resql = $this->db->query($sql);
        if ($resql) {
            while ($obj = $this->db->fetch_object($resql)) {
                $tasks[] = ['id' => (int) $obj->rowid, 'ref' => (string) $obj->ref, 'label' => (string) $obj->label, 'element' => (string) $obj->element_ref];
            }
        }

        return $tasks;
    }

    /**
     * Link an existing action to this risk, without changing the risk it was created for (#5878).
     *
     * An action shared by several work units - training of the managers, listening cell... - is followed once: the
     * link lives in llx_element_element (task -> risk), the extrafield fk_risk of the task keeps its original risk.
     *
     * @param  User $user   User linking
     * @param  int  $taskId Task of the project of the risk assessment document
     * @return int          1 if linked, 0 if it already was (or already belongs to this risk), < 0 if KO
     */
    public function linkTask(User $user, int $taskId): int
    {
        $linkedTaskIds = self::getLinkedTaskIdsByRisk($this->db, [(int) $this->id]);
        if (in_array($taskId, $linkedTaskIds[(int) $this->id] ?? [], true)) {
            return 0;
        }

        $sql   = 'SELECT fk_risk FROM ' . MAIN_DB_PREFIX . 'projet_task_extrafields WHERE fk_object = ' . $taskId;
        $resql = $this->db->query($sql);
        $obj   = $resql ? $this->db->fetch_object($resql) : null;
        if ($obj && (int) $obj->fk_risk === (int) $this->id) {
            return 0;
        }

        return $this->add_object_linked(self::LINKED_TASK_SOURCETYPE, $taskId, $user) > 0 ? 1 : -1;
    }

    /**
     * Unlink an action linked to this risk: the action itself stays, with its original risk.
     *
     * @param  User $user   User unlinking
     * @param  int  $taskId Linked task
     * @return int          > 0 if OK, < 0 if KO
     */
    public function unlinkTask(User $user, int $taskId): int
    {
        return $this->deleteObjectLinked($taskId, self::LINKED_TASK_SOURCETYPE, (int) $this->id, $this->getElementType(), 0, $user);
    }

    /**
     * Actions linked to risks besides their own fk_risk, by risk.
     *
     * @param  DoliDB $db      Database handler
     * @param  int[]  $riskIds Risks, every risk when empty
     * @return array           Task ids by risk id
     */
    public static function getLinkedTaskIdsByRisk(DoliDB $db, array $riskIds = []): array
    {
        $links = [];

        $sql  = 'SELECT fk_source, fk_target FROM ' . MAIN_DB_PREFIX . 'element_element';
        $sql .= " WHERE sourcetype = '" . $db->escape(self::LINKED_TASK_SOURCETYPE) . "'";
        $sql .= " AND targettype = 'digiriskdolibarr_risk'";
        if (!empty($riskIds)) {
            $sql .= ' AND fk_target IN (' . implode(',', array_map('intval', $riskIds)) . ')';
        }
        $sql .= ' ORDER BY rowid ASC';

        $resql = $db->query($sql);
        if (!$resql) {
            return $links;
        }

        while ($obj = $db->fetch_object($resql)) {
            $links[(int) $obj->fk_target][] = (int) $obj->fk_source;
        }

        return $links;
    }

	/**
	 * Get children tasks
	 *
	 * @param $risk
	 * @return array|int $records or -1 if error
	 * @throws Exception
	 */
	public function getTasksWithFkRisk()
	{
		$sql = "SELECT * FROM " . MAIN_DB_PREFIX . 'projet_task_extrafields' . ' WHERE fk_risk > 0 ORDER BY fk_object ASC';
		$tasksList = saturne_fetch_all_object_type('SaturneTask', '', '', 0, 0, [], 'AND', false, false);

		$resql = $this->db->query($sql);

		if ($resql) {
			$num = $this->db->num_rows($resql);
			$i   = 0;
			$records = array();
			while ($i < $num) {
				$obj = $this->db->fetch_object($resql);
				$records[$obj->fk_risk][$obj->rowid] = $tasksList[$obj->fk_object] ?? null;
				$i++;
			}
			$this->db->free($resql);

            // Actions linked to a risk besides their own (#5878): the list of the risk shows them as well
            foreach (self::getLinkedTaskIdsByRisk($this->db) as $riskId => $taskIds) {
                foreach ($taskIds as $taskId) {
                    if (isset($tasksList[$taskId])) {
                        $records[$riskId]['linked' . $taskId] = $tasksList[$taskId];
                    }
                }
            }

			return $records;
		} else {
			$this->errors[] = 'Error ' . $this->db->lasterror();
			dol_syslog(__METHOD__ . ' ' . join(',', $this->errors), LOG_ERR);

			return -1;
		}
	}

    /**
     * Load dashboard info risk
     *
     * @return array
     * @throws Exception
     */
    public function load_dashboard(): array
    {
        global $langs;

        $confName        = dol_strtoupper($this->module) . '_DASHBOARD_CONFIG';
        $dashboardConfig = json_decode(getDolUserString($confName));
        $array = ['graphs' => [], 'lists' => [], 'disabledGraphs' => []];

        $riskType = !empty($dashboardConfig->filters->riskType) ? $dashboardConfig->filters->riskType : 'risk';

        // Kept for the graphs: the lists they open show the type of risk the dashboard is filtered on
        $this->dashboardRiskType = $riskType;

        $dangerCategories                         = static::getDangerCategories($riskType);
        $riskByDangerCategoriesAndRiskAssessments = $this->getRiskByDangerCategoriesAndRiskAssessments($dangerCategories, $riskType);

        $lastRisksWidgetData = $this->getLastRisksForDashboard($riskType, 3);
        $riskReviewCounts    = $this->getRiskReviewCounts($riskType);
        $reviewDelay         = self::getReviewDelay();
        $lastRisksByCotation = $this->getLastRisksByCotationForDashboard($riskType, $riskByDangerCategoriesAndRiskAssessments['nbRiskByCotations'] ?? []);
        $array['widgets']    = [
            'lastrisks' => [
                'title'      => $langs->transnoentities('LastRisksAdded'),
                'picto'      => 'fas fa-exclamation-triangle',
                'pictoColor' => '#D35968',
                'label'      => $lastRisksWidgetData['labels'],
                'content'    => $lastRisksWidgetData['contents'],
                'widgetName' => $langs->transnoentities('LastRisksAdded'),
            ],
            'lastrisksbycotation' => [
                'title'      => $langs->transnoentities('LastRisksByCotation'),
                'picto'      => 'fas fa-exclamation-triangle',
                'pictoColor' => '#D35968',
                'label'      => $lastRisksByCotation['labels'],
                'content'    => $lastRisksByCotation['contents'],
                'widgetName' => $langs->transnoentities('LastRisksByCotation'),
            ],
            'riskreview' => [
                'title'      => $langs->transnoentities('RiskReview'),
                'picto'      => 'fas fa-history',
                'pictoColor' => '#D35968',
                'label'      => [
                    $langs->transnoentities('RisksToReassessActionDone'),
                    $langs->transnoentities('RisksNotReassessedForMonths', $reviewDelay),
                    $langs->transnoentities('RisksNotReassessedShare', $reviewDelay),
                ],
                'content'    => [
                    $this->getReviewCountHtml($riskReviewCounts[self::REVIEW_ACTION_DONE], self::REVIEW_ACTION_DONE),
                    $this->getReviewCountHtml($riskReviewCounts[self::REVIEW_OUTDATED], self::REVIEW_OUTDATED),
                    ($riskReviewCounts['total'] > 0 ? round($riskReviewCounts[self::REVIEW_OUTDATED] * 100 / $riskReviewCounts['total']) : 0) . ' %',
                ],
                'widgetName' => $langs->transnoentities('RiskReview'),
            ],
        ];

        $array['graphsFilters'] = [
            'riskType' => [
                'title'        => $langs->transnoentities('ShowSelectedRiskTypes'),
                'type'         => 'selectarray',
                'filter'       => 'riskType',
                'values'       => ['risk' => $langs->transnoentities('Risk'), 'riskenvironmental' => $langs->transnoentities('Riskenvironmental')],
                'currentValue' => $riskType
        ]];

        if (empty($dashboardConfig->graphs->RisksRepartitionByDangerCategoriesAndCriticality->hide)) {
            $array['graphs'][] = $this->getRisksByDangerCategoriesAndCriticality($dangerCategories, $riskByDangerCategoriesAndRiskAssessments);
        } else {
            $array['disabledGraphs']['RisksRepartitionByDangerCategoriesAndCriticality'] = $langs->transnoentities('RisksRepartitionByDangerCategoriesAndCriticality');
        }
        if (empty($dashboardConfig->graphs->RisksRepartitionByDangerCategories->hide)) {
            $array['graphs'][] = $this->getRisksByDangerCategories($dangerCategories, $riskByDangerCategoriesAndRiskAssessments);
        } else {
            $array['disabledGraphs']['RisksRepartitionByDangerCategories'] = $langs->transnoentities('RisksRepartitionByDangerCategories');
        }
        if (empty($dashboardConfig->graphs->RisksRepartitionByCotation->hide)) {
            $array['graphs'][] = $this->getRisksByCotation($riskByDangerCategoriesAndRiskAssessments);
        } else {
            $array['disabledGraphs']['RisksRepartitionByCotation'] = $langs->transnoentities('RisksRepartitionByCotation');
        }
        if (empty($dashboardConfig->graphs->RiskListsByDangerCategories->hide)) {
            $array['lists'][] = $this->getRiskListsByDangerCategories($dangerCategories, $riskByDangerCategoriesAndRiskAssessments, '', $riskType);
        } else {
            $array['disabledGraphs']['RiskListsByDangerCategories'] = $langs->transnoentities('RiskListsByDangerCategories');
        }

        return $array;
    }

    /**
     * Load the risk dashboard of the information tab of a GP/UT
     *
     * A groupment counts the risks of everything it contains, a work unit only its own. The graphs of a
     * work unit open the risk list filtered on it; that list filters on one element only and would not
     * match the counts of a groupment, whose graphs do not link.
     *
     * @param  DigiriskElement $digiriskElement GP/UT of the tab
     * @param  array           $descendants     Elements it contains, as DigiriskElement::fetchDigiriskElementFlat() returns them
     * @return array                            Widgets, graphs and filters, in the format of load_dashboard()
     * @throws Exception
     */
    public function loadDigiriskElementDashboard(DigiriskElement $digiriskElement, array $descendants = []): array
    {
        global $langs;

        $confName        = dol_strtoupper($this->module) . '_DASHBOARD_CONFIG';
        $dashboardConfig = json_decode(getDolUserString($confName));
        $array           = ['widgets' => [], 'graphs' => [], 'disabledGraphs' => []];

        $riskType                   = !empty($dashboardConfig->filters->riskType) ? $dashboardConfig->filters->riskType : 'risk';
        $this->dashboardRiskType    = $riskType;
        $this->dashboardListFilters = ($digiriskElement->element_type == 'groupment' ? null : ['search_fk_element=' . ((int) $digiriskElement->id)]);

        $fkElements                               = array_merge([(int) $digiriskElement->id], array_map('intval', array_keys($descendants)));
        $dangerCategories                         = static::getDangerCategories($riskType);
        $riskByDangerCategoriesAndRiskAssessments = $this->getRiskByDangerCategoriesAndRiskAssessments($dangerCategories, $riskType, ['fkElements' => $fkElements]);
        $assessmentDates                          = $this->getRiskAssessmentDatesForDashboard($fkElements, $riskType);

        $elementRisksUrl = dol_buildpath('/' . $this->module . '/view/digiriskelement/digiriskelement_risk.php', 1) . '?id=' . ((int) $digiriskElement->id) . '&risk_type=' . urlencode($riskType);
        $labels          = [$langs->transnoentities('NumberOfRisks')];
        $contents        = ['<a href="' . $elementRisksUrl . '">' . ((int) ($riskByDangerCategoriesAndRiskAssessments['totalRisks'] ?? 0)) . '</a>'];
        foreach ($this->cotations as $cotationLevel => $cotation) {
            $labels[]   = '<span class="fas fa-square paddingright" style="color: ' . $cotation['color'] . ';"></span>' . $cotation['label'] . ' (' . $cotation['start'] . '-' . $cotation['end'] . ')';
            $contents[] = (int) ($riskByDangerCategoriesAndRiskAssessments['nbRiskByCotations'][$cotationLevel] ?? 0);
        }
        $labels[]   = $langs->transnoentities('LastRiskAssessmentDate');
        $contents[] = $assessmentDates['lastAssessment'] > 0 ? dol_print_date($assessmentDates['lastAssessment'], 'day') : '-';
        $labels[]   = $langs->transnoentities('RisksNotReassessedForMonths', self::getReviewDelay());
        $contents[] = $this->getReviewCountHtml($assessmentDates['notReassessed'], self::REVIEW_OUTDATED);
        $labels[]   = $langs->transnoentities('RisksToReassessActionDone');
        $contents[] = $this->getReviewCountHtml($assessmentDates['actionDone'], self::REVIEW_ACTION_DONE);

        $lastRisksWidgetData = $this->getLastRisksForDashboard($riskType, 3, $fkElements);
        // Keys of their own: the widgets closed on the home dashboard stay shown here, and the other way round
        $array['widgets'] = [
            'digiriskelementriskkeyfigures' => [
                'title'      => $langs->transnoentities('DigiriskElementRiskKeyFigures'),
                'picto'      => 'fas fa-exclamation-triangle',
                'pictoColor' => '#D35968',
                'label'      => $labels,
                'content'    => $contents,
                'widgetName' => $langs->transnoentities('DigiriskElementRiskKeyFigures'),
            ],
            'digiriskelementlastrisks' => [
                'title'      => $langs->transnoentities('LastRisksAdded'),
                'picto'      => 'fas fa-exclamation-triangle',
                'pictoColor' => '#D35968',
                'label'      => $lastRisksWidgetData['labels'],
                'content'    => $lastRisksWidgetData['contents'],
                'widgetName' => $langs->transnoentities('LastRisksAdded'),
            ],
        ];

        $array['graphsFilters'] = [
            'riskType' => [
                'title'        => $langs->transnoentities('ShowSelectedRiskTypes'),
                'type'         => 'selectarray',
                'filter'       => 'riskType',
                'values'       => ['risk' => $langs->transnoentities('Risk'), 'riskenvironmental' => $langs->transnoentities('Riskenvironmental')],
                'currentValue' => $riskType
        ]];

        if (empty($dashboardConfig->graphs->RisksRepartitionByCotation->hide)) {
            $array['graphs'][] = $this->getRisksByCotation($riskByDangerCategoriesAndRiskAssessments);
        } else {
            $array['disabledGraphs']['RisksRepartitionByCotation'] = $langs->transnoentities('RisksRepartitionByCotation');
        }
        if (empty($dashboardConfig->graphs->RisksRepartitionByDangerCategories->hide)) {
            $array['graphs'][] = $this->getRisksByDangerCategories($dangerCategories, $riskByDangerCategoriesAndRiskAssessments);
        } else {
            $array['disabledGraphs']['RisksRepartitionByDangerCategories'] = $langs->transnoentities('RisksRepartitionByDangerCategories');
        }

        return $array;
    }

    /**
     * Get the date of the last assessment of a set of risks and how many of them are due for a review
     *
     * The date read is the one the risk lists show: the assessment date when DIGIRISKDOLIBARR_SHOW_RISKASSESSMENT_DATE
     * is on, the creation date of the assessment otherwise.
     *
     * @param  int[]  $fkElements GP/UT the risks belong to
     * @param  string $riskType   Risk type ('risk' or 'riskenvironmental')
     * @return array{lastAssessment: int, notReassessed: int, actionDone: int} Timestamp of the last assessment (0 without
     *                                                                       any), number of risks last assessed before the
     *                                                                       review delay and with an action done since
     */
    public function getRiskAssessmentDatesForDashboard(array $fkElements, string $riskType = 'risk'): array
    {
        global $conf;

        $result = ['lastAssessment' => 0, 'notReassessed' => 0, 'actionDone' => 0];
        if (empty($fkElements)) {
            return $result;
        }

        $sql  = 'SELECT MAX(' . $this->getRiskAssessmentDateSqlField('lastra') . ') as last_assessment,';
        $sql .= ' SUM(CASE WHEN ' . $this->getReviewSqlCondition(self::REVIEW_OUTDATED) . ' THEN 1 ELSE 0 END) as not_reassessed,';
        $sql .= ' SUM(CASE WHEN ' . $this->getReviewSqlCondition(self::REVIEW_ACTION_DONE) . ' THEN 1 ELSE 0 END) as action_done';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . $this->table_element . ' as r';
        $sql .= ' INNER JOIN ' . $this->getLastRiskAssessmentSqlTable() . ' as lastid ON lastid.fk_risk = r.rowid';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . (new RiskAssessment($this->db))->table_element . ' as lastra ON lastra.rowid = lastid.rowid';
        $sql .= ' LEFT JOIN ' . $this->getLastDoneTaskSqlTable() . ' as lastdone ON lastdone.fk_risk = r.rowid';
        $sql .= ' WHERE r.entity = ' . ((int) $conf->entity);
        $sql .= ' AND r.status = ' . self::STATUS_VALIDATED;
        $sql .= " AND r.type = '" . $this->db->escape($riskType) . "'";
        $sql .= ' AND r.fk_element IN (' . implode(',', array_map('intval', $fkElements)) . ')';

        $resql = $this->db->query($sql);
        if (!$resql) {
            dol_syslog(__METHOD__ . ' ' . $this->db->lasterror(), LOG_ERR);
            return $result;
        }

        $obj = $this->db->fetch_object($resql);
        if ($obj) {
            $result['lastAssessment'] = !empty($obj->last_assessment) ? (int) $this->db->jdate($obj->last_assessment) : 0;
            $result['notReassessed']  = (int) $obj->not_reassessed;
            $result['actionDone']     = (int) $obj->action_done;
        }

        return $result;
    }

    /**
     * Get the number of risks due for a review, for the dashboards
     *
     * Counts the same risks as getRiskCountsByCotationLevel(): the ones of the current entity attached to an active
     * element, outside the bin and the archives. Each count matches the number of rows of the risk list filtered on
     * that review with getReviewSqlFilter().
     *
     * @param  string $riskType        Type of risk ('risk' or 'riskenvironmental')
     * @param  int[]  $excludedRiskIds Risks left out of the counts: the psychosocial ones the risk list does not show,
     *                                 see getPsychosocialRiskIdsHiddenFromList()
     * @return array{total: int, outdated: int, actiondone: int} Number of risks, of risks last assessed before the review
     *                                                           delay and of risks with an action done since
     */
    public function getRiskReviewCounts(string $riskType = 'risk', array $excludedRiskIds = []): array
    {
        global $conf;

        $counts = ['total' => 0, self::REVIEW_OUTDATED => 0, self::REVIEW_ACTION_DONE => 0];

        $digiriskElement = new DigiriskElement($this->db);
        $activeElements  = $digiriskElement->getActiveDigiriskElements();
        if (!is_array($activeElements) || empty($activeElements)) {
            return $counts;
        }

        $sql  = 'SELECT COUNT(r.rowid) as total,';
        $sql .= ' SUM(CASE WHEN ' . $this->getReviewSqlCondition(self::REVIEW_OUTDATED) . ' THEN 1 ELSE 0 END) as outdated,';
        $sql .= ' SUM(CASE WHEN ' . $this->getReviewSqlCondition(self::REVIEW_ACTION_DONE) . ' THEN 1 ELSE 0 END) as action_done';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . $this->table_element . ' as r';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . $digiriskElement->table_element . ' as e ON e.rowid = r.fk_element';
        $sql .= ' AND e.rowid IN (' . implode(',', array_map('intval', array_keys($activeElements))) . ') AND e.entity = ' . (int) $conf->entity;
        $sql .= ' LEFT JOIN ' . $this->getLastRiskAssessmentSqlTable() . ' as lastid ON lastid.fk_risk = r.rowid';
        $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . (new RiskAssessment($this->db))->table_element . ' as lastra ON lastra.rowid = lastid.rowid';
        $sql .= ' LEFT JOIN ' . $this->getLastDoneTaskSqlTable() . ' as lastdone ON lastdone.fk_risk = r.rowid';
        $sql .= ' WHERE r.entity IN (' . getEntity($this->element) . ')';
        $sql .= " AND r.type = '" . $this->db->escape($riskType) . "'";
        $sql .= ' AND r.status NOT IN (' . self::STATUS_DELETED . ', ' . self::STATUS_ARCHIVED . ')';
        if (!empty($excludedRiskIds)) {
            $sql .= ' AND r.rowid NOT IN (' . implode(',', array_map('intval', $excludedRiskIds)) . ')';
        }

        $resql = $this->db->query($sql);
        if (!$resql) {
            $this->errors[] = 'Error ' . $this->db->lasterror();
            dol_syslog(__METHOD__ . ' ' . implode(',', $this->errors), LOG_ERR);

            return $counts;
        }

        $obj = $this->db->fetch_object($resql);
        if ($obj) {
            $counts['total']                  = (int) $obj->total;
            $counts[self::REVIEW_OUTDATED]    = (int) $obj->outdated;
            $counts[self::REVIEW_ACTION_DONE] = (int) $obj->action_done;
        }
        $this->db->free($resql);

        return $counts;
    }

    /**
     * Get the ids of the risks whose last assessment is due for a review
     *
     * The risk list offers in their row to assess again a risk with an action done since its last assessment, as it
     * does in the row of a task just done (#5644), and to confirm an outdated assessment still holds (#6063).
     *
     * @param  string $review REVIEW_ACTION_DONE or REVIEW_OUTDATED
     * @return int[]          Risk ids
     */
    public function getRiskIdsForReview(string $review): array
    {
        $riskIds = [];

        $sql = $this->getReviewSqlSubquery($review);
        if ($sql === '') {
            return $riskIds;
        }

        $resql = $this->db->query($sql);
        if (!$resql) {
            dol_syslog(__METHOD__ . ' ' . $this->db->lasterror(), LOG_ERR);
            return $riskIds;
        }

        while ($obj = $this->db->fetch_object($resql)) {
            $riskIds[] = (int) $obj->fk_risk;
        }
        $this->db->free($resql);

        return $riskIds;
    }

    /**
     * Get the count of risks due for a review, linked to the risk list filtered on that review when the dashboard has one
     *
     * @param  int    $count  Number of risks
     * @param  string $review REVIEW_OUTDATED or REVIEW_ACTION_DONE
     * @return string         HTML of the count
     */
    protected function getReviewCountHtml(int $count, string $review): string
    {
        $url = $count > 0 ? $this->getRiskListUrl(['search_review=' . $review]) : '';

        return $url !== '' ? '<a href="' . $url . '">' . $count . '</a>' : (string) $count;
    }

    /**
     * Get the last added validated risks (outside trash) for the dashboard widget.
     *
     * @param  string   $riskType      Risk type ('risk' or 'riskenvironmental')
     * @param  int      $limit         Maximum number of risks to return
     * @param  int[]    $fkElements    GP/UT to restrict the risks to, every active one when empty
     * @param  int|null $cotationLevel Level of the cotation scale the last assessment of the risks is at, null for every risk
     * @return array{labels: array<int, string>, contents: array<int, string>}
     * @throws Exception
     */
    public function getLastRisksForDashboard(string $riskType = 'risk', int $limit = 3, array $fkElements = [], ?int $cotationLevel = null): array
    {
        global $conf, $langs;

        require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
        require_once DOL_DOCUMENT_ROOT . '/core/lib/images.lib.php';

        $digiriskElement = new DigiriskElement($this->db);
        $activeElements  = $digiriskElement->getActiveDigiriskElements('current');
        if (is_array($activeElements) && !empty($fkElements)) {
            $activeElements = array_intersect_key($activeElements, array_flip(array_map('intval', $fkElements)));
        }
        if (!is_array($activeElements) || empty($activeElements)) {
            return [
                'labels'   => [$langs->transnoentities('NoData')],
                'contents' => ['N/A'],
            ];
        }

        $riskAssessmentTable = MAIN_DB_PREFIX . (new RiskAssessment($this->db))->table_element;
        $sql                 = 'SELECT r.rowid, r.ref, r.date_creation, r.category, r.description, r.fk_element, r.type,';
        $sql                .= ' lastra.ref as ra_ref, lastra.date_creation as ra_date_creation, lastra.date_riskassessment as date_riskassessment,';
        $sql                .= ' lastra.cotation as cotation, lastra.method as ra_method, lastra.photo as ra_photo, lastra.comment as ra_comment';
        $sql                .= ' FROM ' . MAIN_DB_PREFIX . $this->table_element . ' as r';
        $sql                .= ' LEFT JOIN ' . $this->getLastRiskAssessmentSqlTable() . ' as lastid ON lastid.fk_risk = r.rowid';
        $sql                .= ' LEFT JOIN ' . $riskAssessmentTable . ' as lastra ON lastra.rowid = lastid.rowid';
        $sql                .= ' WHERE r.entity = ' . ((int) $conf->entity);
        $sql                .= ' AND r.status = ' . self::STATUS_VALIDATED;
        $sql                .= " AND r.type = '" . $this->db->escape($riskType) . "'";
        $sql                .= ' AND r.fk_element IN (' . implode(',', array_map('intval', array_keys($activeElements))) . ')';
        // A psychosocial risk carrying a factor is the detail of an assessment: the risk list and the charts leave it out
        $sql                .= ' AND NOT (r.category = ' . (int) self::PSYCHOSOCIAL_CATEGORY_POSITION . ' AND r.sub_category IS NOT NULL AND r.sub_category >= 0)';
        $sql                .= $cotationLevel !== null ? $this->getCotationBoundsSql($cotationLevel) : '';
        $sql                .= ' ORDER BY r.date_creation DESC, r.rowid DESC';
        $sql                .= $this->db->plimit($limit);

        $resql = $this->db->query($sql);
        if (!$resql) {
            dol_syslog(__METHOD__ . ' ' . $this->db->lasterror(), LOG_ERR);
            return [
                'labels'   => [$langs->transnoentities('NoData')],
                'contents' => ['N/A'],
            ];
        }

        $defaultCotation = [0 => '0-47', 48 => '48-50', 51 => '51-79', 100 => '80-100'];
        $baseOutputDir   = $conf->digiriskdolibarr->multidir_output[$conf->entity] ?? (DOL_DATA_ROOT . '/digiriskdolibarr');

        $labels   = [];
        $contents = [];
        while ($obj = $this->db->fetch_object($resql)) {
            $elementObj = $activeElements[(int) $obj->fk_element] ?? null;

            // 1. Danger category pictogram
            $categoryThumb = (string) $this->getDangerCategoryByPosition((int) $obj->category, $riskType);
            $categoryName  = (string) $this->getDangerCategoryNameByPosition((int) $obj->category, $riskType);
            if ($categoryName === '-1') {
                $categoryName = '';
            }
            $categoryPictoUrl = ($categoryThumb !== '-1' && $categoryThumb !== '')
                ? dol_buildpath('/digiriskdolibarr/img/categorieDangers/' . rawurlencode($categoryThumb) . '.png', 1)
                : DOL_URL_ROOT . '/public/theme/common/nophoto.png';

            // 2. Risk assessment photo (or default nophoto placeholder when the assessment has no photo)
            $photoUrl = $this->resolveDashboardRiskPhotoUrl(
                (string) $baseOutputDir,
                (string) ($obj->ra_ref ?? ''),
                (string) ($obj->ra_photo ?? '')
            );

            // 3. Text lines:
            // - Line 1: RKxx (UTx - Label) - dd/mm/yyyy
            // - Line 2: Custom risk description (only if different from the danger category name)
            // - Line 3: RAxx : <assessment comment> (if present)
            $riskUrl     = dol_buildpath('/' . $this->module . '/view/risk/risk_card.php', 1) . '?id=' . ((int) $obj->rowid);
            $elementHtml = '';
            if ($elementObj instanceof DigiriskElement) {
                $elementUrl   = dol_buildpath('/' . $this->module . '/view/digiriskelement/digiriskelement_risk.php', 1) . '?id=' . ((int) $elementObj->id) . '&risk_type=' . urlencode($riskType);
                $elementTitle = trim($elementObj->ref . ' - ' . $elementObj->label);
                $elementHtml  = ' (<a href="' . $elementUrl . '" style="color:inherit; text-decoration:none;" title="' . dol_escape_htmltag($elementTitle) . '">' . dol_escape_htmltag(dol_trunc($elementTitle, 32)) . '</a>)';
            }

            $dateRaw = (getDolGlobalInt('DIGIRISKDOLIBARR_SHOW_RISKASSESSMENT_DATE') && !empty($obj->date_riskassessment))
                ? $obj->date_riskassessment
                : (!empty($obj->ra_date_creation) ? $obj->ra_date_creation : $obj->date_creation);
            $dateTimestamp = $this->db->jdate($dateRaw);
            $dateHtml      = $dateTimestamp > 0 ? ' - ' . dol_print_date($dateTimestamp, 'day') : '';

            $cleanDesc    = trim(html_entity_decode(dol_string_nohtmltag((string) $obj->description), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $cleanComment = trim(html_entity_decode(dol_string_nohtmltag((string) ($obj->ra_comment ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $cleanCatName = trim(html_entity_decode($categoryName, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            $rowHtml  = '<span style="display:flex; align-items:center; gap:12px;">';
            $rowHtml .= '<img src="' . $categoryPictoUrl . '" alt="' . dol_escape_htmltag($cleanCatName) . '" title="' . dol_escape_htmltag($cleanCatName) . '" style="width:52px; height:52px; min-width:52px; border-radius:10px; object-fit:cover; flex-shrink:0;">';
            $rowHtml .= '<img src="' . $photoUrl . '" alt="" title="' . dol_escape_htmltag(!empty($obj->ra_photo) ? (string) $obj->ra_photo : $langs->transnoentities('NoPhotoYet')) . '" style="width:52px; height:52px; min-width:52px; border-radius:10px; object-fit:cover; background:#f1f5f9; flex-shrink:0;">';
            $rowHtml .= '<span style="display:flex; flex-direction:column; gap:2px; min-width:0; line-height:1.35;">';
            $rowHtml .= '<span style="font-weight:700; font-size:14px; color:#0f172a;"><a href="' . $riskUrl . '" style="color:inherit; text-decoration:none;">' . dol_escape_htmltag((string) $obj->ref) . '</a>' . $elementHtml . dol_escape_htmltag($dateHtml) . '</span>';
            if ($cleanDesc !== '' && $cleanDesc !== $cleanCatName) {
                $rowHtml .= '<span style="font-size:13px; color:#475569;" title="' . dol_escape_htmltag($cleanDesc) . '">' . dol_escape_htmltag(dol_trunc($cleanDesc, 80)) . '</span>';
            }
            if ($cleanComment !== '') {
                $raPrefix = !empty($obj->ra_ref) ? dol_escape_htmltag((string) $obj->ra_ref) . ' : ' : '';
                $rowHtml .= '<span style="font-size:13px; color:#64748b;" title="' . dol_escape_htmltag($cleanComment) . '">' . $raPrefix . dol_escape_htmltag(dol_trunc($cleanComment, 80)) . '</span>';
            }
            $rowHtml .= '</span>';
            $rowHtml .= '</span>';

            $labels[] = $rowHtml;

            if ($obj->cotation !== null) {
                $cotationVal     = (int) $obj->cotation;
                $level           = $this->getCotationLevel((float) $cotationVal);
                $bgColor         = $this->cotations[$level]['color'] ?? '#ececec';
                $textColor       = $level === 1 ? '#2b2b2b' : '#ffffff';
                $cotationDisplay = (($obj->ra_method ?? '') === 'standard' && isset($defaultCotation[$cotationVal]))
                    ? $defaultCotation[$cotationVal]
                    : (string) $cotationVal;
                $contents[]      = '<span class="risk-evaluation-cotation" data-scale="' . $level . '" style="display:inline-flex; align-items:center; justify-content:center; min-width:56px; height:46px; margin:-2px -10px; padding:0 10px; border-radius:10px; background:' . $bgColor . '; color:' . $textColor . '; font-size:14px; font-weight:700; box-shadow:inset 0 -2px 0 rgba(0,0,0,0.12);">' . dol_escape_htmltag($cotationDisplay) . '</span>';
            } else {
                $contents[] = 'N/A';
            }
        }
        $this->db->free($resql);

        if (empty($labels)) {
            $labels[]   = $langs->transnoentities('NoData');
            $contents[] = 'N/A';
        }

        return [
            'labels'   => $labels,
            'contents' => $contents,
        ];
    }

    /**
     * Get the last risk added at each level of the cotation scale for the dashboard widget, the worst level first (#4329).
     *
     * Each level is headed by its name and the number of its risks, which opens their list.
     *
     * @param  string          $riskType          Risk type ('risk' or 'riskenvironmental')
     * @param  array<int, int> $nbRiskByCotations Number of risks of each level, those of getRiskByDangerCategoriesAndRiskAssessments()
     * @return array{labels: array<int, string>, contents: array<int, string>}
     * @throws Exception
     */
    public function getLastRisksByCotationForDashboard(string $riskType, array $nbRiskByCotations): array
    {
        global $langs;

        $labels   = [];
        $contents = [];
        foreach (array_reverse($this->cotations, true) as $cotationLevel => $cotation) {
            $nbRisks  = (int) ($nbRiskByCotations[$cotationLevel] ?? 0);
            $lastRisk = $nbRisks > 0 ? $this->getLastRisksForDashboard($riskType, 1, [], $cotationLevel) : null;

            $header  = '<span style="display:flex; align-items:center; gap:6px; margin-bottom:6px; font-size:13px; font-weight:600;">';
            $header .= '<span class="fas fa-square" style="color:' . $cotation['color'] . ';"></span>';
            $header .= '<span>' . $cotation['label'] . ' (' . ($nbRisks > 0 ? '<a href="' . $this->getRiskListUrl(['search_cotation=' . $cotationLevel]) . '">' . $nbRisks . '</a>' : 0) . ')</span>';
            $header .= '</span>';

            $labels[]   = $header . ($lastRisk['labels'][0] ?? '');
            $contents[] = $lastRisk['contents'][0] ?? '-';
        }

        return [
            'labels'   => $labels,
            'contents' => $contents,
        ];
    }

    /**
     * Resolve the thumbnail URL of a risk assessment photo, or return the default nophoto placeholder.
     *
     * The URL is served without login (saturne/utils/viewimage.php): the public overview of the risks
     * shows it as well.
     *
     * @param  string $baseOutputDir   Module multidir_output for current entity
     * @param  string $raRef           RiskAssessment reference
     * @param  string $raPhoto         RiskAssessment favorite photo filename
     * @param  bool   $withPlaceholder False to get an empty string for an assessment without photo
     * @return string                  URL to serve the image
     */
    public function resolveDashboardRiskPhotoUrl(string $baseOutputDir, string $raRef, string $raPhoto, bool $withPlaceholder = true): string
    {
        global $conf;

        require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
        require_once DOL_DOCUMENT_ROOT . '/core/lib/images.lib.php';

        if ($raRef !== '') {
            $raSubDir = 'riskassessment/' . $raRef;
            $fileName = $raPhoto;
            if ($fileName === '') {
                $files = dol_dir_list($baseOutputDir . '/' . $raSubDir, 'files', 0, '\.(jpg|jpeg|png|gif|webp)$', '(\.meta|_preview.*\.png)$', 'date', SORT_DESC, 1);
                if (!empty($files[0]['name'])) {
                    $fileName = (string) $files[0]['name'];
                }
            }

            if ($fileName !== '') {
                $fullPath = $baseOutputDir . '/' . $raSubDir . '/' . $fileName;
                if (dol_is_file($fullPath)) {
                    $thumbName = basename(getImageFileNameForSize($fullPath, '_small'));
                    $thumbPath = $baseOutputDir . '/' . $raSubDir . '/thumbs/' . $thumbName;
                    $relFile   = dol_is_file($thumbPath)
                        ? $raSubDir . '/thumbs/' . $thumbName
                        : $raSubDir . '/' . $fileName;

                    return dol_buildpath('/saturne/utils/viewimage.php', 1) . '?modulepart=digiriskdolibarr&entity=' . ((int) $conf->entity) . '&file=' . urlencode($relFile);
                }
            }
        }

        return $withPlaceholder ? DOL_URL_ROOT . '/public/theme/common/nophoto.png' : '';
    }

    /**
     * Get the levels of the cotation scale
     *
     * @return array Label, color and bounds of each level, indexed by level
     */
    public function getCotations(): array
    {
        return $this->cotations;
    }

    /**
     * Get the risk list URL a graph part links to
     *
     * The graphs count the validated risks only, so the list they open leaves the other ones out.
     *
     * @param  array  $filters Criteria of the risk list, each one already url encoded
     * @return string          Risk list URL
     */
    protected function getRiskListUrl(array $filters = []): string
    {
        if ($this->dashboardListFilters === null) {
            return '';
        }

        $filters   = array_merge($filters, $this->dashboardListFilters);
        $filters[] = 'risk_type=' . $this->dashboardRiskType;
        $filters[] = 'search_status=' . self::STATUS_VALIDATED;

        return dol_buildpath('/digiriskdolibarr/view/digiriskelement/risk_list.php', 1) . '?' . implode('&', array_filter($filters));
    }

    /**
     * Get the SQL criteria restricting a risk list to the risks assessed at a given level of the cotation scale
     *
     * A risk is assessed as many times as it is reviewed, and only its last validated assessment tells where it
     * stands today: that is the one the dashboard graph counts, so the criteria reads the same one.
     *
     * @param  int    $cotationLevel Level of the cotation scale, from 1 (grey) to 4 (black),
     *                               or COTATION_NOT_ASSESSED for the risks still to assess
     * @param  string $riskField     SQL field holding the id of the risk in the list
     * @return string                SQL criteria, empty when the level is not one of the scale
     */
    public function getCotationSqlFilter(int $cotationLevel, string $riskField = 'r.rowid'): string
    {
        if ($cotationLevel != self::COTATION_NOT_ASSESSED && empty($this->cotations[$cotationLevel])) {
            return '';
        }

        $riskAssessmentTable = MAIN_DB_PREFIX . (new RiskAssessment($this->db))->table_element;

        if ($cotationLevel == self::COTATION_NOT_ASSESSED) {
            // A risk still to assess is one the levels of the scale leave out: its last validated assessment
            // is missing, or carries no cotation at all
            $operator       = 'NOT IN';
            $cotationFilter = ' AND lastra.cotation IS NOT NULL';
        } else {
            $operator       = 'IN';
            $cotationFilter = $this->getCotationBoundsSql($cotationLevel);
        }

        // The last validated assessment of a risk is the one no later validated assessment follows. No GROUP BY
        // here, even in a subquery: to count its records, the native task list cuts its request at the first one
        return ' AND ' . $riskField . ' ' . $operator . ' (SELECT lastra.fk_risk'
             . ' FROM ' . $riskAssessmentTable . ' as lastra'
             . ' LEFT JOIN ' . $riskAssessmentTable . ' as laterra ON laterra.fk_risk = lastra.fk_risk'
             . ' AND laterra.status = ' . RiskAssessment::STATUS_VALIDATED . ' AND laterra.rowid > lastra.rowid'
             . ' WHERE lastra.status = ' . RiskAssessment::STATUS_VALIDATED . ' AND laterra.rowid IS NULL'
             . $cotationFilter . ')';
    }

    /**
     * Get the SQL criteria keeping the assessments, read from the table aliased "lastra", at a level of the cotation scale
     *
     * @param  int    $cotationLevel Level of the cotation scale, from 1 (grey) to 4 (black)
     * @return string                SQL criteria
     */
    private function getCotationBoundsSql(int $cotationLevel): string
    {
        $cotationFilter = ' AND lastra.cotation >= ' . (int) $this->cotations[$cotationLevel]['start'];

        // The highest level has no upper bound, a cotation computed with the advanced method can exceed its end
        if (isset($this->cotations[$cotationLevel + 1])) {
            $cotationFilter .= ' AND lastra.cotation <= ' . (int) $this->cotations[$cotationLevel]['end'];
        }

        return $cotationFilter;
    }

    /**
     * Get the SQL expression reading a field of the last validated assessment of a risk, for the select list of a query
     *
     * @param  string $field     Field of the risk assessment
     * @param  string $riskField SQL field holding the id of the risk in the query
     * @return string            SQL expression
     */
    public function getLastRiskAssessmentSqlField(string $field, string $riskField): string
    {
        return '(SELECT lastra.' . $field . ' FROM ' . MAIN_DB_PREFIX . (new RiskAssessment($this->db))->table_element . ' as lastra'
             . ' WHERE lastra.fk_risk = ' . $riskField . ' AND lastra.status = ' . RiskAssessment::STATUS_VALIDATED
             . $this->db->order('lastra.rowid', 'DESC') . $this->db->plimit(1) . ')';
    }

    /**
     * Get the SQL criteria of the "search in all" of a risk list
     *
     * The refs of the assessments (RA...) are looked up as well: an assessment has no list of its own, so a
     * search made on its ref has to bring back the risk it belongs to instead of nothing.
     *
     * @param  array  $fieldsToSearchAll Fields to search into, keyed by their name prefixed with their table alias,
     *                                   "ra." standing for the assessments of the risk
     * @param  string $searchAll         Searched value
     * @return string                    SQL criteria, empty when there is nothing to search into
     */
    public function getSearchAllSqlFilter(array $fieldsToSearchAll, string $searchAll): string
    {
        $riskFields       = [];
        $assessmentFields = [];
        foreach (array_keys($fieldsToSearchAll) as $field) {
            if (strpos($field, 'ra.') === 0) {
                $assessmentFields[] = $field;
            } else {
                $riskFields[] = $field;
            }
        }

        $criterias = [];
        if (!empty($riskFields)) {
            $criterias[] = natural_search($riskFields, $searchAll, 0, 1);
        }
        if (!empty($assessmentFields)) {
            $riskAssessmentTable = MAIN_DB_PREFIX . (new RiskAssessment($this->db))->table_element;

            $criterias[] = 'r.rowid IN (SELECT ra.fk_risk FROM ' . $riskAssessmentTable . ' as ra'
                         . ' WHERE ' . natural_search($assessmentFields, $searchAll, 0, 1) . ')';
        }

        return empty($criterias) ? '' : ' AND (' . implode(' OR ', $criterias) . ')';
    }

    /**
     * Get the SQL criteria of the list of the shared risks, the risks of the other entities imported in this one
     *
     * The risk is read from the table aliased "r", its element from "e" and the link of the import from "el".
     *
     * @param  string $riskType  Type of risk (risk, riskenvironmental)
     * @param  int    $elementId Element the risks are imported in, 0 for every element of the entity
     * @param  array  $search    Values of the search fields of the list, keyed by field
     * @return string            SQL criteria
     */
    public function getSharedRisksSqlFilter(string $riskType, int $elementId = 0, array $search = []): string
    {
        $digiriskElement = new DigiriskElement($this->db);
        $sharedElements  = $digiriskElement->getActiveDigiriskElements('shared');
        // No element shared with the entity: no shared risk either, "IN ()" would be a SQL error
        $sharedElementIds = is_array($sharedElements) && !empty($sharedElements) ? array_map('intval', array_keys($sharedElements)) : [0];

        $sql = " AND el.sourcetype = 'digiriskdolibarr_risk'";
        if ($elementId > 0) {
            $sql .= ' AND el.fk_target = ' . $elementId;
        } else {
            $elementsOfEntity = $digiriskElement->getActiveDigiriskElements();
            if (is_array($elementsOfEntity) && !empty($elementsOfEntity)) {
                $sql .= ' AND el.fk_target IN (' . implode(',', array_map('intval', array_keys($elementsOfEntity))) . ')';
            }
        }
        $sql .= " AND r.type = '" . $this->db->escape($riskType) . "'";
        $sql .= ' AND e.rowid IN (' . implode(',', $sharedElementIds) . ')';
        // Deleting a risk is a soft delete (SaturneObject::delete()): the row stays with STATUS_DELETED
        $sql .= ' AND r.status <> ' . self::STATUS_DELETED;
        // Archived risks live in the archive tab of their element, out of this list as out of the main one
        // unless the status filter explicitly asks for them
        if (($search['status'] ?? '') === '' || $search['status'] == -1) {
            $sql .= ' AND r.status <> ' . self::STATUS_ARCHIVED;
        }

        foreach ($search as $key => $value) {
            if ($value == '' || $value == '-1') {
                continue;
            }

            if ($key == 'ref') {
                $sql .= " AND r.ref = '" . $this->db->escape($value) . "'";
            } elseif ($key == 'fk_element') {
                if ($value > 0) {
                    $sql .= ' AND e.rowid = ' . (int) $value;
                }
            } elseif ($key == 'entity') {
                $sql .= ' AND e.entity = ' . (int) $value;
            } else {
                $searchMode = ($this->isInt($this->fields[$key]) || $this->isFloat($this->fields[$key])) ? 1 : 0;
                if ($key == 'category') {
                    $searchMode = 1;
                } elseif ($key == 'status' || strpos($this->fields[$key]['type'], 'integer:') === 0) {
                    $searchMode = 2;
                }
                $sql .= natural_search('r.' . $key, $value, $searchMode);
            }
        }

        return $sql;
    }

    /**
     * Count the risks of the list of the shared risks
     *
     * @param  string $sqlFilter SQL criteria of the list, see getSharedRisksSqlFilter()
     * @return int               Number of shared risks, -1 on error
     */
    public function countSharedRisks(string $sqlFilter): int
    {
        // A risk imported in several elements has one link for each
        $sql  = 'SELECT COUNT(DISTINCT r.rowid) as nb';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . $this->table_element . ' as r';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . (new DigiriskElement($this->db))->table_element . ' as e ON e.rowid = r.fk_element';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'element_element as el ON el.fk_source = r.rowid';
        $sql .= ' WHERE 1 = 1' . $sqlFilter;

        $resql = $this->db->query($sql);
        if (!$resql) {
            $this->errors[] = 'Error ' . $this->db->lasterror();
            dol_syslog(__METHOD__ . ' ' . implode(',', $this->errors), LOG_ERR);

            return -1;
        }

        $obj = $this->db->fetch_object($resql);

        return $obj ? (int) $obj->nb : -1;
    }

    /**
     * Get the delay past which the last assessment of a risk is due for a review
     *
     * @return int Delay in months, DEFAULT_REVIEW_DELAY when the setting is missing or not a positive number
     */
    public static function getReviewDelay(): int
    {
        $reviewDelay = getDolGlobalInt('DIGIRISKDOLIBARR_RISKASSESSMENT_REVIEW_DELAY', self::DEFAULT_REVIEW_DELAY);

        return $reviewDelay > 0 ? $reviewDelay : self::DEFAULT_REVIEW_DELAY;
    }

    /**
     * Tell whether the risk lists offer the current user to assess a risk again once one of its tasks is done
     *
     * The setting of the entity stops the offer for everyone (#6110), the one of a user under the same name for this
     * user only (#6137)
     *
     * @return bool True when the offer is shown
     */
    public static function isReassessProposalEnabled(): bool
    {
        return !getDolGlobalInt('DIGIRISKDOLIBARR_RISKASSESSMENT_NO_REASSESS_PROPOSAL') && !getDolUserInt('DIGIRISKDOLIBARR_RISKASSESSMENT_NO_REASSESS_PROPOSAL');
    }

    /**
     * Get the SQL expression of the date of an assessment, the one the risk lists show
     *
     * The assessment date when DIGIRISKDOLIBARR_SHOW_RISKASSESSMENT_DATE is on, the creation date of the assessment
     * otherwise.
     *
     * @param  string $alias Alias of the assessment table
     * @return string        SQL expression
     */
    public function getRiskAssessmentDateSqlField(string $alias): string
    {
        if (getDolGlobalInt('DIGIRISKDOLIBARR_SHOW_RISKASSESSMENT_DATE')) {
            return 'COALESCE(' . $alias . '.date_riskassessment, ' . $alias . '.date_creation)';
        }

        return $alias . '.date_creation';
    }

    /**
     * Get the SQL derived table giving when the last action of every risk was done
     *
     * Its columns are fk_risk and last_done. An action is done once its progress reaches 100 %; the task keeps no
     * date of completion, so the date of its last change stands for it. The actions of the risk count, and the ones
     * linked to it as well (#5878).
     *
     * @return string SQL derived table, between parentheses and without alias
     */
    public function getLastDoneTaskSqlTable(): string
    {
        $doneTasks  = 'SELECT pte.fk_risk as fk_risk, t.tms as tms';
        $doneTasks .= ' FROM ' . MAIN_DB_PREFIX . 'projet_task_extrafields as pte';
        $doneTasks .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet_task as t ON t.rowid = pte.fk_object';
        $doneTasks .= ' WHERE pte.fk_risk > 0 AND t.progress >= 100';
        $doneTasks .= ' UNION ALL';
        $doneTasks .= ' SELECT ee.fk_target as fk_risk, t.tms as tms';
        $doneTasks .= ' FROM ' . MAIN_DB_PREFIX . 'element_element as ee';
        $doneTasks .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet_task as t ON t.rowid = ee.fk_source';
        $doneTasks .= " WHERE ee.sourcetype = '" . $this->db->escape(self::LINKED_TASK_SOURCETYPE) . "'";
        $doneTasks .= " AND ee.targettype = 'digiriskdolibarr_risk' AND t.progress >= 100";

        return '(SELECT donetask.fk_risk as fk_risk, MAX(donetask.tms) as last_done FROM (' . $doneTasks . ') as donetask GROUP BY donetask.fk_risk)';
    }

    /**
     * Get the SQL condition a risk is due for a review on
     *
     * Reads the last validated assessment of the risk under the alias "lastra", and for REVIEW_ACTION_DONE the
     * derived table of getLastDoneTaskSqlTable() under the alias "lastdone".
     *
     * @param  string $review REVIEW_OUTDATED or REVIEW_ACTION_DONE
     * @return string         SQL condition, empty for any other review
     */
    public function getReviewSqlCondition(string $review): string
    {
        require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';

        if ($review == self::REVIEW_OUTDATED) {
            return $this->getRiskAssessmentDateSqlField('lastra') . " < '" . $this->db->idate(dol_time_plus_duree(dol_now(), -self::getReviewDelay(), 'm')) . "'";
        }
        if ($review == self::REVIEW_ACTION_DONE) {
            // Both sides are timestamp columns, read in the same time zone: date_creation is written in the one of
            // PHP and a server set to another one would keep showing a risk assessed again as still to assess.
            // An assessment changed after the action counts as its review, as one added after it.
            return 'lastdone.last_done > lastra.tms';
        }

        return '';
    }

    /**
     * Get the SQL query giving the ids, under the fk_risk column, of the risks due for a review
     *
     * @param  string $review REVIEW_OUTDATED or REVIEW_ACTION_DONE
     * @return string         SQL query, empty for any other review
     */
    public function getReviewSqlSubquery(string $review): string
    {
        $reviewCondition = $this->getReviewSqlCondition($review);
        if ($reviewCondition === '') {
            return '';
        }

        $sql  = 'SELECT lastid.fk_risk FROM ' . $this->getLastRiskAssessmentSqlTable() . ' as lastid';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . (new RiskAssessment($this->db))->table_element . ' as lastra ON lastra.rowid = lastid.rowid';
        if ($review == self::REVIEW_ACTION_DONE) {
            $sql .= ' INNER JOIN ' . $this->getLastDoneTaskSqlTable() . ' as lastdone ON lastdone.fk_risk = lastid.fk_risk';
        }
        $sql .= ' WHERE ' . $reviewCondition;

        return $sql;
    }

    /**
     * Get the SQL criteria restricting a risk list, whose risks are read from the table aliased "r", to the risks
     * due for a review
     *
     * A risk without any validated assessment is never due for one: it is still to assess, see getCotationSqlFilter().
     *
     * @param  string $review REVIEW_OUTDATED or REVIEW_ACTION_DONE, any other value for no criteria
     * @return string         SQL criteria
     */
    public function getReviewSqlFilter(string $review): string
    {
        $reviewSubquery = $this->getReviewSqlSubquery($review);

        return $reviewSubquery === '' ? '' : ' AND r.rowid IN (' . $reviewSubquery . ')';
    }

    /**
     * Get the SQL derived table giving the last validated assessment of every risk
     *
     * Its columns are fk_risk and rowid, the id of that assessment. The assessments are read in one pass:
     * correlating a subquery to each risk costs a full scan of the assessments per risk, seconds long on a
     * base of a few thousand risks.
     *
     * @return string SQL derived table, between parentheses and without alias
     */
    public function getLastRiskAssessmentSqlTable(): string
    {
        return '(SELECT ra.fk_risk as fk_risk, MAX(ra.rowid) as rowid'
             . ' FROM ' . MAIN_DB_PREFIX . (new RiskAssessment($this->db))->table_element . ' as ra'
             . ' WHERE ra.status = ' . RiskAssessment::STATUS_VALIDATED . ' GROUP BY ra.fk_risk)';
    }

    /**
     * Get the SQL parts sorting a risk list, whose risks are read from the table aliased "r"
     *
     * A sort on a field of the assessments ("evaluation." prefixed) reads the last validated assessment of each
     * risk, joined to the risk under the alias "evaluation": a list read from the assessments instead had no row
     * for a risk still to assess, so the sort alone took it out. Such a risk has no value to sort on and comes
     * last in a descending sort. The sort on the tasks reads the last task of the risk, one row per risk.
     *
     * @param  string $sortField Sort field of the list
     * @param  string $sortOrder Sort order of the list
     * @return array{select: string, join: string, order: string} Column to add to the select list (with its
     *                                                             trailing comma), joins and ORDER BY clause;
     *                                                             select and join are empty for a field of the risk
     */
    public function getListSortSql(string $sortField, string $sortOrder): array
    {
        if (!preg_match('/^evaluation\./', $sortField)) {
            return ['select' => '', 'join' => '', 'order' => $this->db->order($sortField, $sortOrder)];
        }

        $join = ' LEFT JOIN ' . $this->getLastRiskAssessmentSqlTable() . ' as lastevaluation ON lastevaluation.fk_risk = r.rowid'
              . ' LEFT JOIN ' . MAIN_DB_PREFIX . (new RiskAssessment($this->db))->table_element . ' as evaluation ON evaluation.rowid = lastevaluation.rowid';
        if ($sortField == 'evaluation.has_tasks') {
            $sortColumn = 'taskextrafields.fk_object';
            $join      .= ' LEFT JOIN (SELECT pte.fk_risk as fk_risk, MAX(pte.fk_object) as fk_object FROM ' . MAIN_DB_PREFIX . 'projet_task_extrafields as pte'
                        . ' WHERE pte.fk_risk > 0 GROUP BY pte.fk_risk) as taskextrafields ON taskextrafields.fk_risk = r.rowid';
        } else {
            $sortColumn = preg_replace('/[^0-9a-z_\.]/i', '', $sortField);
        }

        return [
            // A DISTINCT query can only be sorted on a column it selects
            'select' => $sortColumn . ' as sortvalue, ',
            'join'   => $join,
            // Many risks share a cotation: the id breaks the ties, or a risk could show on two pages and another on none
            'order'  => $this->db->order($sortColumn . ',r.rowid', $sortOrder . ',' . $sortOrder),
        ];
    }

    /**
     * Get the level of the cotation scale a cotation falls in
     *
     * @param  float $cotation Cotation of a risk assessment
     * @return int             Level of the scale, from 1 (grey) to 4 (black)
     */
    public function getCotationLevel(float $cotation): int
    {
        $level = (int) array_key_first($this->cotations);
        foreach ($this->cotations as $cotationLevel => $cotationScale) {
            if ($cotation >= $cotationScale['start']) {
                $level = $cotationLevel;
            }
        }

        return $level;
    }

    /**
     * Get the cotation of a risk assessment as the documents print it
     *
     * The standard method and the psychosocial assessment record the level picked through a single cotation, 0 for the
     * "0-47" one: printed as it is, the risk reads as rated zero. The documents print the bounds of the level instead,
     * those of the scale they explain. The advanced method computes a cotation of its own, printed as it is.
     *
     * @param  int|string|null $cotation Cotation of a risk assessment
     * @param  string|null     $method   Method of the risk assessment (standard, advanced, rps)
     * @return string                    Bounds of the level, or the cotation itself
     */
    public function getCotationLabel($cotation, ?string $method): string
    {
        if (!is_numeric($cotation) || !in_array($method, ['standard', 'rps'], true)) {
            return (string) (int) $cotation;
        }

        $cotationScale = $this->cotations[$this->getCotationLevel((float) $cotation)];

        return $cotationScale['start'] . '-' . $cotationScale['end'];
    }

    /**
     * Get the cotation of a risk assessment as a badge in the colour of its level, for the native lists
     *
     * The stylesheet of the module is not loaded on the native pages: the badge is the Dolibarr one.
     *
     * @param  int|string  $cotation Cotation of a risk assessment
     * @param  string|null $method   Method of the risk assessment (standard, advanced, rps)
     * @return string                HTML badge
     */
    public function getCotationBadge($cotation, ?string $method): string
    {
        $cotationLevel = $this->getCotationLevel((float) $cotation);
        $cotationScale = $this->cotations[$cotationLevel];

        return '<span class="badge classfortooltip" style="background: ' . $cotationScale['color'] . '; color: ' . ($cotationLevel == 1 ? '#333' : '#fff') . ';" title="' . dol_escape_htmltag($cotationScale['label']) . '">'
            . dol_escape_htmltag($this->getCotationLabel($cotation, $method)) . '</span>';
    }

    /**
     * Get the number of risks by level of the cotation scale, for the dashboard of the risk list
     *
     * Counts the risks the list shows when no filter is set: the ones of the current entity attached to an
     * active element. A risk is placed on the level of its last validated assessment, the one
     * getCotationSqlFilter() reads, so each count matches the number of rows the list shows once filtered
     * on that level.
     *
     * @param  string $riskType        Type of risk ('risk' or 'riskenvironmental')
     * @param  int[]  $excludedRiskIds Risks left out of the counts: the psychosocial ones the risk list does not show,
     *                                 see getPsychosocialRiskIdsHiddenFromList()
     * @return array                   Number of risks, by level of the scale plus 'total' and COTATION_NOT_ASSESSED
     */
    public function getRiskCountsByCotationLevel(string $riskType = 'risk', array $excludedRiskIds = []): array
    {
        global $conf;

        $counts = ['total' => 0, self::COTATION_NOT_ASSESSED => 0];
        foreach (array_keys($this->cotations) as $cotationLevel) {
            $counts[$cotationLevel] = 0;
        }

        // The same elements as the list: the status of the element alone kept counting the work units of a
        // groupment put in the bin, whose descendants stay validated
        $digiriskElement = new DigiriskElement($this->db);
        $activeElements  = $digiriskElement->getActiveDigiriskElements();
        if (!is_array($activeElements) || empty($activeElements)) {
            return $counts;
        }

        $riskAssessmentTable = MAIN_DB_PREFIX . (new RiskAssessment($this->db))->table_element;
        $elementTable        = MAIN_DB_PREFIX . $digiriskElement->table_element;

        $sql  = 'SELECT lastra.cotation as cotation, COUNT(r.rowid) as nb';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . $this->table_element . ' as r';
        $sql .= ' INNER JOIN ' . $elementTable . ' as e ON e.rowid = r.fk_element';
        $sql .= ' AND e.rowid IN (' . implode(',', array_map('intval', array_keys($activeElements))) . ') AND e.entity = ' . (int) $conf->entity;
        // The last assessment of every risk is picked in one pass: correlating that subquery to each risk
        // costs a full scan of the assessments per risk, seconds long on a document unique of a few thousand
        $sql .= ' LEFT JOIN ' . $this->getLastRiskAssessmentSqlTable() . ' as lastid ON lastid.fk_risk = r.rowid';
        $sql .= ' LEFT JOIN ' . $riskAssessmentTable . ' as lastra ON lastra.rowid = lastid.rowid';
        $sql .= ' WHERE r.entity IN (' . getEntity($this->element) . ')';
        $sql .= " AND r.type = '" . $this->db->escape($riskType) . "'";
        // Deleted risks (soft delete) are never listed, archived ones only when the status filter asks for them
        $sql .= ' AND r.status NOT IN (' . self::STATUS_DELETED . ', ' . self::STATUS_ARCHIVED . ')';
        if (!empty($excludedRiskIds)) {
            $sql .= ' AND r.rowid NOT IN (' . implode(',', array_map('intval', $excludedRiskIds)) . ')';
        }
        $sql .= ' GROUP BY lastra.cotation';

        $resql = $this->db->query($sql);
        if (!$resql) {
            $this->errors[] = 'Error ' . $this->db->lasterror();
            dol_syslog(__METHOD__ . ' ' . implode(',', $this->errors), LOG_ERR);

            return $counts;
        }

        while ($obj = $this->db->fetch_object($resql)) {
            $cotationLevel = isset($obj->cotation) ? $this->getCotationLevel((float) $obj->cotation) : self::COTATION_NOT_ASSESSED;

            $counts[$cotationLevel] += (int) $obj->nb;
            $counts['total']        += (int) $obj->nb;
        }
        $this->db->free($resql);

        return $counts;
    }

    /**
     * Get risks by cotation
     *
     * @param array $riskByDangerCategoriesAndRiskAssessments Risk by danger categories and risk assessments
     * @return array
     * @throws Exception
     */
    public function getRisksByCotation(array $riskByDangerCategoriesAndRiskAssessments): array
    {
        global $conf, $langs;

        // Graph Title parameters
        $array['title'] = $langs->transnoentities('RisksRepartition');
        $array['name']  = 'RisksRepartition';
        $array['picto'] = $this->picto;

        // Graph parameters
        $array['width']      = '100%';
        $array['height']     = 400;
        $array['type']       = 'pie';
        // No layout without a User-Agent, which an API client may not send
        $array['showlegend'] = ($conf->browser->layout ?? '') == 'phone' ? 1 : 2;
        $array['dataset']    = 1;
        $array['labels']     = $this->cotations;

        // In the order of the labels: the colours follow it, the levels came in the order the risks were met
        // and the legend showed the orange and the red the wrong way round
        $array['data'] = [];
        foreach (array_keys($this->cotations) as $cotationLevel) {
            $array['data'][$cotationLevel] = $riskByDangerCategoriesAndRiskAssessments['nbRiskByCotations'][$cotationLevel] ?? 0;
        }

        $links = [];
        foreach (array_keys($array['data']) as $cotationLevel) {
            $links[] = $this->getRiskListUrl(['search_cotation=' . $cotationLevel]);
        }

        $array['morehtmlright'] = SaturneDashboard::getGraphOptionsInput(['links' => array_filter($links)]);

        return $array;
    }

    /**
     * Get risks by danger categories and criticality
     *
     * @param  array $dangerCategories                         Danger categories datas
     * @param  array $riskByDangerCategoriesAndRiskAssessments Risk by danger categories and risk assessments
     * @return array
     */
    public function getRisksByDangerCategoriesAndCriticality(array $dangerCategories, array $riskByDangerCategoriesAndRiskAssessments): array
    {
        global $langs;

        // Graph Title parameters
        $array['title'] = $langs->transnoentities('RisksRepartitionByDangerCategoriesAndCriticality');
        $array['name']  = 'RisksRepartitionByDangerCategoriesAndCriticality';
        $array['picto'] = $this->picto;

        // Graph parameters
        $array['width']      = '100%';
        $array['height']     = 600;
        $array['type']       = 'bar';
        $array['showlegend'] = 1;
        $array['dataset']    = 4;
        $array['moreCSS']    = 'grid-2';
        $array['labels']     = $this->cotations;

        // One series per level of the cotation scale, so each series carries the links of its own level
        $datasetLinks = [];
        foreach ($dangerCategories as $dangerCategory) {
            $array['data'][$dangerCategory['position']][0] = $dangerCategory['name'];
            for ($i = 1; $i <= 4; $i++) {
                $array['data'][$dangerCategory['position']]['y_combined_' . $array['labels'][$i]['label']] = !empty($riskByDangerCategoriesAndRiskAssessments[$dangerCategory['name']]['risk']) ? $riskByDangerCategoriesAndRiskAssessments[$dangerCategory['name']]['riskAssessments'][$i] / $riskByDangerCategoriesAndRiskAssessments[$dangerCategory['name']]['risk'] : 0;
                $datasetLinks[$i - 1][] = $this->getRiskListUrl(['search_category=' . $dangerCategory['position'], 'search_cotation=' . $i]);
            }
        }

        $array['morehtmlright'] = SaturneDashboard::getGraphOptionsInput(['datasetLinks' => $datasetLinks]);

        return $array;
    }

    /**
     * Get risks by danger categories
     *
     * @param array  $dangerCategories                         Danger categories datas
     * @param array  $riskByDangerCategoriesAndRiskAssessments Risk by danger categories and risk assessments
 *
     * @return array
     * @throws Exception
     */
    public function getRisksByDangerCategories(array $dangerCategories, array $riskByDangerCategoriesAndRiskAssessments): array
    {
        global $langs;

        // Graph Title parameters
        $array['title'] = $langs->transnoentities('RisksRepartitionByDangerCategories');
        $array['name']  = 'RisksRepartitionByDangerCategories';
        $array['picto'] = $this->picto;

        // Graph parameters
        $array['width']      = '100%';
        $array['height']     = 600;
        $array['type']       = 'bar';
        $array['showlegend'] = 1;
        $array['dataset']    = 2;
        $array['moreCSS']    = 'grid-2';

        $array['labels'] = [
            0 => [
                'label' => $langs->transnoentities('NumberOfRisks'),
                'color' => '#A1467E'
            ]
        ];

        $links = [];
        foreach ($dangerCategories as $dangerCategory) {
            $array['data'][$dangerCategory['position']][] = $dangerCategory['name'];
            $array['data'][$dangerCategory['position']][] = $riskByDangerCategoriesAndRiskAssessments[$dangerCategory['name']]['risk'] ?? 0;
            $links[]                                     = $this->getRiskListUrl(['search_category=' . $dangerCategory['position']]);
        }

        $array['morehtmlright'] = SaturneDashboard::getGraphOptionsInput(['links' => array_filter($links)]);

        return $array;
    }

    /**
     * Get list of risks by danger categories
     *
     * @param array  $dangerCategories                         Danger categories datas
     * @param array  $riskByDangerCategoriesAndRiskAssessments Risk by danger categories and risk assessments
     * @param string $filter                                   SQL Filter
     * @param string $type                                     Risk type (risk, riskenvironmental or ...)
     *
     * @return array
     * @throws Exception
     */
    public function getRiskListsByDangerCategories(array $dangerCategories, array $riskByDangerCategoriesAndRiskAssessments) : array
    {
        global $langs;

        // Graph Title parameters
        $array['title'] = $langs->transnoentities('RiskListsByDangerCategories');
        $array['name']  = 'RiskListsByDangerCategories';
        $array['picto'] = $this->picto;

        // Graph parameters
        $array['width'] = '100%';
        $array['type']  = 'list';

        $array['labels']['Ref']           = $langs->transnoentities('DangerCategories');
        $array['labels']['numberOfRisks'] = $langs->transnoentities('NumberOfRisks');

        if (empty($riskByDangerCategoriesAndRiskAssessments['totalRisks'])){
            return $array;
        }

        $totalNbRiskAssessments         = [1 => 0,  2 => 0, 3 => 0, 4 => 0];
        $totalPercentagesRiskAssessment = [1 => 0,  2 => 0, 3 => 0, 4 => 0];
        $totalPercentages               = 0;
        $arrayRiskLists                 = [];
        foreach ($dangerCategories as $dangerCategory) {

            $percentage        = price2num(($riskByDangerCategoriesAndRiskAssessments[$dangerCategory['name']]['risk'] / $riskByDangerCategoriesAndRiskAssessments['totalRisks']) * 100, 1);
            $totalPercentages += $percentage;

            $arrayRiskLists[$dangerCategory['position']]['numberOfRisks']['value']    = $riskByDangerCategoriesAndRiskAssessments[$dangerCategory['name']]['risk'];
            $arrayRiskLists[$dangerCategory['position']]['numberOfRisks']['value']   .= ($percentage > 0 ? ' (' . $percentage . ' %)' : '');
            $arrayRiskLists[$dangerCategory['position']]['numberOfRisks']['morecss']  = 'risk-evaluation-cotation';
            $arrayRiskLists[$dangerCategory['position']]['numberOfRisks']['moreAttr'] = 'style="line-height: normal; height: auto; border-radius: 0; background-color: #A1467EAA; color: #FFF;"';

            // Le conteneur flex est un div interne : un td en display: flex sort du flux table-cell et son contenu déborde sur les lignes voisines quand il passe sur plusieurs lignes (mobile)
            $arrayRiskLists[$dangerCategory['position']]['Ref']['value']  = '<div style="display: flex; align-items: center; max-width: 100%; gap: 5px;">';
            $arrayRiskLists[$dangerCategory['position']]['Ref']['value'] .= '<img src="' . dol_buildpath('digiriskdolibarr/img/categorieDangers/' . $dangerCategory['thumbnail_name'] . '.png', 1) . '" class="photo" alt="' . $dangerCategory['name'] . '" title="' . $dangerCategory['name'] . '" loading="lazy" width="24px" height="24px" />';
            $arrayRiskLists[$dangerCategory['position']]['Ref']['value'] .= '<span>' . $dangerCategory['name'] . '</span>';
            $arrayRiskLists[$dangerCategory['position']]['Ref']['value'] .= '</div>';

            for ($i = 1; $i <= 4; $i++) {
                $array['labels'][$i] = $this->cotations[$i]['label'];

                $percentage                         = price2num(($riskByDangerCategoriesAndRiskAssessments[$dangerCategory['name']]['riskAssessments'][$i] / $riskByDangerCategoriesAndRiskAssessments['totalRisks']) * 100, 1);
                $totalPercentagesRiskAssessment[$i] += $percentage;

                $arrayRiskLists[$dangerCategory['position']][$i]['value']    = $riskByDangerCategoriesAndRiskAssessments[$dangerCategory['name']]['riskAssessments'][$i];
                $totalNbRiskAssessments[$i]                                 += $riskByDangerCategoriesAndRiskAssessments[$dangerCategory['name']]['riskAssessments'][$i];
                $arrayRiskLists[$dangerCategory['position']][$i]['value']   .= ($percentage > 0 ? ' (' . $percentage . ' %)' : '');
                $arrayRiskLists[$dangerCategory['position']][$i]['morecss']  = 'risk-evaluation-cotation';
                $arrayRiskLists[$dangerCategory['position']][$i]['moreAttr'] = 'data-scale = ' . $i . ' style="line-height: normal; height: auto; border-radius: 0;"';
            }
        }

        $arrayRiskLists[999]['numberOfRisks']['value']    = '<span class="badge badge-info">' . $riskByDangerCategoriesAndRiskAssessments['totalRisks'] . '</span>';
        $arrayRiskLists[999]['numberOfRisks']['morecss']  = 'risk-evaluation-cotation';
        $arrayRiskLists[999]['numberOfRisks']['moreAttr'] = 'style="line-height: normal; height: auto; border-radius: 0; background-color: #A1467EAA; color: #FFF;"';
        $arrayRiskLists[999]['numberOfRisks']['value']   .= ' (' . round($totalPercentages) . ' %)';

        $arrayRiskLists[999]['Ref']['value']              = $langs->transnoentities('Total');
        $arrayRiskLists[999]['Ref']['morecss']            = 'left';

        for ($i = 1; $i <= 4; $i++) {
            $arrayRiskLists[999][$i]['value']    = $totalNbRiskAssessments[$i] . ' (' . round($totalPercentagesRiskAssessment[$i]) . ' %)';
            $arrayRiskLists[999][$i]['morecss']  = 'risk-evaluation-cotation';
            $arrayRiskLists[999][$i]['moreAttr'] = 'data-scale = ' . $i . ' style="line-height: normal; height: auto; border-radius: 0;"';
        }

        $array['data'] = $arrayRiskLists;

        return $array;
    }

    /**
     * Get risk by danger categories and risk assessments
     *
     * @param array  $dangerCategories Danger categories datas
     * @param string $type             Risk type (risk, riskenvironmental or ...)
     * @param array  $moreParam        More param (filter)
     *
     * @return array
     * @throws Exception
     */
    public function getRiskByDangerCategoriesAndRiskAssessments(array $dangerCategories, string $type = 'risk', array $moreParam = []) : array
    {
        global $conf;

        $array = [];

        $riskAssessment  = new RiskAssessment($this->db);

        $select      = ', ra.cotation';
        $moreSelects = ['cotation'];
        $join        = ' INNER JOIN ' . MAIN_DB_PREFIX . $this->module . '_digiriskelement AS d ON d.rowid = t.fk_element';
        $join       .= ' LEFT JOIN ' . MAIN_DB_PREFIX . $this->module . '_riskassessment AS ra ON t.rowid = ra.fk_risk';
        // fkElements: the GP/UT to count, a groupment with everything it contains; otherwise the element of the page
        if (!empty($moreParam['fkElements'])) {
            $elementFilter = ' AND t.fk_element IN (' . implode(',', array_map('intval', $moreParam['fkElements'])) . ')';
        } elseif (GETPOSTISSET('id')) {
            $elementFilter = ' AND t.fk_element = ' . GETPOSTINT('id');
        } else {
            // The whole company: the elements of the active tree only, as the pie by GP/UT and the document unique count
            // them. The GP/UT under a groupment put in the bin keep their status, and their risks were counted here (#4082)
            $digiriskElement = new DigiriskElement($this->db);
            $reachableIds    = $digiriskElement->getReachableDigiriskElementIds();
            $elementFilter   = is_array($reachableIds) ? ' AND t.fk_element IN (' . (implode(',', array_map('intval', $reachableIds)) ?: '0') . ')' : '';
        }
        $filter      = 't.status = ' . self::STATUS_VALIDATED . ($moreParam['filterEntity'] ?? ' AND t.entity = ' . $conf->entity) . $elementFilter . ' AND t.type = \'' . $this->db->escape($type) . '\' AND d.status = ' . DigiriskElement::STATUS_VALIDATED . ' AND ra.status = ' . RiskAssessment::STATUS_VALIDATED;
        // A psychosocial risk carrying a factor is the detail of an assessment of the former method, one per factor:
        // the risk list hides it, the charts must not count it either ("2 assessments but 20 risks", #5248 / #5883)
        $filter     .= ' AND NOT (t.category = ' . (int) self::PSYCHOSOCIAL_CATEGORY_POSITION . ' AND t.sub_category IS NOT NULL AND t.sub_category >= 0)';
        // An assessment saved without its cotation leaves its risk still to assess, as in the risk list the charts open
        $filter     .= ' AND ra.cotation IS NOT NULL';
        $risks       = saturne_fetch_all_object_type('Risk', '', '', 0, 0, ['customsql' => $filter], 'AND', false, false, false, $join, [], $select, $moreSelects);
        if (!is_array($risks) || empty($risks)) {
            return $array;
        }

        $array['totalRisks'] = count($risks);

        $nbRiskByCotations          = [];
        $nbRiskByCategories         = [];
        $array['nbRiskByCotations'] = [];
        foreach ($risks as $risk) {
            if (!isset($nbRiskByCategories[$risk->category])) {
                $nbRiskByCategories[$risk->category] = 0;
            }
            $nbRiskByCategories[$risk->category]++;

            $riskAssessment->cotation = $risk->cotation;

            $scale = $riskAssessment->getEvaluationScale();
            if (!isset($array['nbRiskByCotations'][$scale])) {
                $array['nbRiskByCotations'][$scale] = 0;
            }
            $array['nbRiskByCotations'][$scale]++;

            $category = $risk->category;
            if (!isset($nbRiskByCotations[$category])) {
                $nbRiskByCotations[$category] = [];
            }

            if (!isset($nbRiskByCotations[$category][$scale])) {
                $nbRiskByCotations[$category][$scale] = 0;
            }
            $nbRiskByCotations[$category][$scale]++;
        }

        foreach ($dangerCategories as $dangerCategory) {
            $array[$dangerCategory['name']]['risk'] = !empty($nbRiskByCategories[$dangerCategory['position']]) ? $nbRiskByCategories[$dangerCategory['position']] : 0;
            for ($i = 1; $i <= 4; $i++) {
                $array[$dangerCategory['name']]['riskAssessments'][$i] = !empty($nbRiskByCotations[$dangerCategory['position']][$i]) ? $nbRiskByCotations[$dangerCategory['position']][$i] : 0;
            }
        }

        return $array;
    }

    /**
     * Get the label of a field outside of its column, for the agenda event telling what a modification changed (#4235)
     *
     * @param  string $field Name of the field
     * @return string        Translated label
     */
    protected function getReadableFieldLabel(string $field): string
    {
        global $langs;

        // The column of the list reads "Cat."
        return $field == 'category' ? $langs->transnoentities('DangerCategory') : parent::getReadableFieldLabel($field);
    }

    /**
     * Get the value of a field as a user reads it, for the agenda event telling what a modification changed (#4235)
     *
     * @param  string $field  Name of the field
     * @param  mixed  $value  Value of the field
     * @param  object $source Object the value comes from: this one, or the one of oldcopy
     * @return string         Readable value
     * @throws Exception
     */
    protected function getReadableFieldValue(string $field, $value, object $source): string
    {
        $categoryName = $field == 'category' ? $this->getDangerCategoryNameByPosition($value, !empty($source->type) ? $source->type : 'risk') : -1;

        return is_string($categoryName) ? $categoryName : parent::getReadableFieldValue($field, $value, $source);
    }

    /**
     * Write information of trigger description
     *
     * @return string Description to display in actioncomm->note_private
     */
    public function getTriggerDescription(): string
    {
        global $conf, $langs;

        $ret = parent::getTriggerDescription();

        $digiriskelement = new DigiriskElement($this->db);
        $digiriskelement->fetch($this->fk_element);

        $ret .= $langs->trans('ParentElement') . ' : ' . $digiriskelement->ref . " - " . $digiriskelement->label . '<br>';
        $ret .= $langs->trans('RiskCategory') . ' : ' . $this->getDangerCategoryName($this, $this->type) . '<br>';

        if (dol_strlen($this->applied_on) > 0) {
            $digiriskelement->fetch($this->applied_on);
            $ret .= $langs->trans('RiskSharedWithEntityRefLabel', $this->ref) . ' S' . $conf->entity . ' ' . $digiriskelement->ref . " - " . $digiriskelement->label . '<br>';
        }

        return $ret;
    }

    /**
     * Return the data of the card shown when hovering a risk link (#4221)
     *
     * A task list shows the risk of each task by its reference only: the card tells which danger it is, in which
     * group or work unit, and how serious it stands today, from its current assessment.
     *
     * @param  array<string,mixed>  $params Params to construct tooltip data
     * @return array<string,string>         Data to show in tooltip
     */
    public function getTooltipContentArray($params): array
    {
        global $langs;

        // The tooltip may be fetched by core/ajax/ajaxtooltip.php, which loads no module language file
        $langs->loadLangs(['digiriskdolibarr@digiriskdolibarr']);

        if (getDolGlobalInt('MAIN_OPTIMIZEFORTEXTBROWSER')) {
            return ['optimize' => $langs->trans('Show' . ucfirst($this->element))];
        }

        $datas          = [];
        $datas['picto'] = img_picto('', $this->picto) . ' <u>' . $langs->trans(ucfirst($this->element)) . '</u>';
        $datas['ref']   = '<br><b>' . $langs->trans('Ref') . ' : </b> ' . dol_escape_htmltag($this->ref);

        $dangerCategory = $this->getDangerCategoryName($this, $this->type ?: 'risk');
        if ($dangerCategory != -1) {
            $datas['category'] = '<br><b>' . $langs->trans('DangerCategory') . ' : </b> ' . dol_escape_htmltag($dangerCategory);
        }

        $datas['cotation'] = '<br><b>' . $langs->trans('Evaluation') . ' : </b> ' . $this->getTooltipCotation();

        if ($this->fk_element > 0) {
            $sql   = 'SELECT e.ref, e.label FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_digiriskelement AS e WHERE e.rowid = ' . ((int) $this->fk_element);
            $resql = $this->db->query($sql);
            $obj   = $resql ? $this->db->fetch_object($resql) : null;
            if ($obj) {
                $datas['element'] = '<br><b>' . $langs->trans('ParentElement') . ' : </b> ' . dol_escape_htmltag($obj->ref . ' - ' . $obj->label);
            }
        }

        if (dol_strlen($this->description)) {
            $datas['description'] = '<br><b>' . $langs->trans('Description') . ' : </b> ' . dol_escape_htmltag(dol_trunc(dol_string_nohtmltag($this->description), 200));
        }

        return $datas;
    }

    /**
     * Return the cotation of the current assessment of the risk, as a chip of the colour of its level
     *
     * @return string HTML of the cotation, or the "not assessed" mention for a risk without a current assessment
     */
    private function getTooltipCotation(): string
    {
        global $langs;

        $sql  = 'SELECT ra.cotation FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_riskassessment AS ra';
        $sql .= ' WHERE ra.fk_risk = ' . ((int) $this->id) . ' AND ra.status = ' . RiskAssessment::STATUS_VALIDATED;
        $sql .= ' ORDER BY ra.rowid DESC' . $this->db->plimit(1);

        $resql = $this->db->query($sql);
        $obj   = $resql ? $this->db->fetch_object($resql) : null;
        if (!$obj || $obj->cotation === null || $obj->cotation === '') {
            return '<span class="opacitymedium">' . $langs->trans('RiskNotAssessed') . '</span>';
        }

        $riskAssessment           = new RiskAssessment($this->db);
        $riskAssessment->cotation = (int) $obj->cotation;

        // Colours of the cotation chips of the risk lists, whose stylesheet the pages of other modules do not load
        $colors = [1 => ['#ececec', '#333'], 2 => ['#e9ad4f', '#fff'], 3 => ['#e05353', '#fff'], 4 => ['#2b2b2b', '#fff']];
        $color  = $colors[$riskAssessment->getEvaluationScale()] ?? $colors[1];

        return '<span style="display: inline-block; min-width: 2em; padding: 0 6px; border-radius: 4px; text-align: center; font-weight: 600; background: ' . $color[0] . '; color: ' . $color[1] . ';">' . ((int) $obj->cotation) . '</span>';
    }

    /**
     *  Return a link to the object card (with optionaly the picto)
     *
     *  @param  int     $withpicto              Include picto in link (0 = No picto, 1 = Include picto into link, 2 = Only picto)
     *  @param  string  $option                 On what the link point to ('nolink', ...)
     *  @param  int     $notooltip              1 = Disable tooltip
     *  @param  string  $morecss                Add more css on link
     *  @param  int     $save_lastsearch_value -1 = Auto, 0 = No save of lastsearch_values when clicking, 1 = Save lastsearch_values whenclicking
     * 	@param	int     $addLabel               0 = Default, 1 = Add label into string, >1 = Add first chars into string
     *  @return	string                          String with URL
     */
    public function getNomUrl(int $withpicto = 0, string $option = '', int $notooltip = 0, string $morecss = '', int $save_lastsearch_value = -1, int $addLabel = 0): string
    {
        global $action, $conf, $hookmanager, $langs;

        if (!empty($conf->dol_no_mouse_hover)) {
            $notooltip = 1; // Force disable tooltips
        }

        $result = '';

        // The card reads the current assessment and the group or work unit of the risk: with the ajax tooltips of
        // Dolibarr, it is only built when hovered, not for each risk of a list (objecttype: see getElementProperties)
        $classForTooltip = 'classfortooltip';
        $dataParams      = '';
        $label           = '';
        if (empty($notooltip) && getDolGlobalInt('MAIN_ENABLE_AJAX_TOOLTIP')) {
            $classForTooltip = 'classforajaxtooltip';
            $dataParams      = ' data-params="' . dol_escape_htmltag(json_encode(['id' => $this->id, 'objecttype' => 'digiriskrisk', 'option' => $option])) . '"';
        } elseif (empty($notooltip)) {
            $label = implode($this->getTooltipContentArray(['id' => $this->id, 'option' => $option]));
        }

        $url = dol_buildpath('/' . $this->module . '/view/risk/risk_card.php', 1) . '?id=' . $this->id;

        if ($option != 'nolink') {
            // Add param to save lastsearch_values or not
            $add_save_lastsearch_values = ($save_lastsearch_value == 1 ? 1 : 0);
            if ($save_lastsearch_value == -1 && preg_match('/list\.php/', $_SERVER['PHP_SELF'])) {
                $add_save_lastsearch_values = 1;
            }
            if ($add_save_lastsearch_values) {
                $url .= '&save_lastsearch_values=1';
            }
        }

        $linkclose = '';
        if (empty($notooltip)) {
            if (!empty($conf->global->MAIN_OPTIMIZEFORTEXTBROWSER)) {
                $label = $langs->trans('Show' . ucfirst($this->element));
                $linkclose .= ' alt="' . dol_escape_htmltag($label, 1) . '"';
            }
            $linkclose .= ($label ? ' title="' . dol_escape_htmltag($label, 1) . '"' : ' title="tocomplete"');
            $linkclose .= $dataParams . ' class="' . $classForTooltip . ($morecss ? ' ' . $morecss : '') . '"';
        } else {
            $linkclose = ($morecss ? ' class="' . $morecss . '"' : '');
        }

        if ($option == 'nolink') {
            $linkstart = '<span';
        } else {
            $linkstart = '<a href="' . $url . '"';
        }
        if ($option == 'blank') {
            $linkstart .= ' target="_blank"';
        }
        $linkstart .= $linkclose . '>';
        if ($option == 'nolink' || empty($url)) {
            $linkend = '</span>';
        } else {
            $linkend = '</a>';
        }

        $result .= $linkstart;

        if ($withpicto > 0) {
            $result .= img_picto('', $this->picto) . ' ';
        }

        if ($withpicto != 2) {
            $result .= $this->ref;
        }

        $result .= $linkend;

        if ($withpicto != 2) {
            if ($withpicto == 3) {
                $addLabel = 1;
            }
            $result .= (($addLabel && property_exists($this, 'label')) ? '<span class="opacitymedium">' . ' - ' . dol_trunc($this->label, ($addLabel > 1 ? $addLabel : 0)) . '</span>' : '');
        }

        $hookmanager->initHooks([$this->element . 'dao']);
        $parameters = ['id' => $this->id, 'getnomurl' => $result];
        $reshook = $hookmanager->executeHooks('getNomUrl', $parameters, $this, $action); // Note that $action and $object may have been modified by some hooks.
        if ($reshook > 0) {
            $result = $hookmanager->resPrint;
        } else {
            $result .= $hookmanager->resPrint;
        }

        return $result;
    }
}
