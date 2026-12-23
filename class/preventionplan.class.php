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
 * \file        class/preventionplan.class.php
 * \ingroup     digiriskdolibarr
 * \brief       This file is a class file for PreventionPlan
 */

require_once DOL_DOCUMENT_ROOT . '/user/class/user.class.php';
require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';
require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';

// Load Saturne libraries.
dol_include_once('/saturne/class/saturneobject.class.php');
dol_include_once('/saturne/class/saturneschedules.class.php');
dol_include_once('/saturne/lib/dolibarr.lib.php');

/**
 * Class for PreventionPlan
 */
class PreventionPlan extends SaturneObject
{
	/**
	 * @var string Module name.
	 */
	public $module = 'digiriskdolibarr';

	/**
	 * @var string Element type of object.
	 */
	public $element = 'preventionplan';

	/**
	 * @var string Name of table without prefix where object is stored. This is also the key used for extrafields management.
	 */
	public $table_element = 'digiriskdolibarr_preventionplan';

	/**
	 * @var int Does this object support multicompany module ?
	 * 0 = No test on entity, 1 = Test with field entity, 'field@table' = Test with link by field@table.
	 */
	public $ismultientitymanaged = 1;

	/**
	 * @var string String with name of icon for digiriskelement. Must be the part after the 'object_' into object_digiriskelement.png
	 */
	public string $picto = 'fontawesome_fa-clipboard-check_fas_#d35968';

	/**
	 * @var PreventionPlanLine[]     Array of subtable lines
	 */
	public $lines = [];

    const STATUS_DELETED   = -1;
	const STATUS_DRAFT     = 1;
	const STATUS_VALIDATED = 2;
	const STATUS_LOCKED    = 3;
	const STATUS_ARCHIVED  = 4;

    /**
     * @var array Array with all fields and their property. Do not use it as a static var. It may be modified by constructor
     */
    public $fields = [
        'rowid'                => ['type' => 'integer',      'label' => 'TechnicalID',       'enabled' => 1, 'position' => 1,   'notnull' => 1, 'visible' => 0, 'noteditable' => 1, 'index' => 1, 'comment' => 'Id'],
        'ref'                  => ['type' => 'varchar(128)', 'label' => 'Ref',               'enabled' => 1, 'position' => 10,  'notnull' => 1, 'visible' => 4, 'noteditable' => 1, 'default' => '(PROV)', 'index' =>1, 'searchall' => 1, 'showoncombobox' => 1, 'validate' => 1, 'comment' => 'Reference of object'],
        'ref_ext'              => ['type' => 'varchar(128)', 'label' => 'RefExt',            'enabled' => 1, 'position' => 20,  'notnull' => 0, 'visible' => 0],
        'entity'               => ['type' => 'integer',      'label' => 'Entity',            'enabled' => 1, 'position' => 30,  'notnull' => 1, 'visible' => 0, 'index' => 1],
        'date_creation'        => ['type' => 'datetime',     'label' => 'DateCreation',      'enabled' => 1, 'position' => 40,  'notnull' => 1, 'visible' => 0],
        'tms'                  => ['type' => 'timestamp',    'label' => 'DateModification',  'enabled' => 1, 'position' => 50,  'notnull' => 0, 'visible' => 0],
        'status'               => ['type' => 'smallint',     'label' => 'Status',            'enabled' => 1, 'position' => 180, 'notnull' => 1, 'visible' => 2, 'default' => 0, 'index' => 1, 'arrayofkeyval' => [1 => 'InProgress', 2 => 'ValidatePendingSignature', 3 => 'Locked', 4 => 'Archived']],
        'label'                => ['type' => 'varchar(255)', 'label' => 'Label',             'enabled' => 1, 'position' => 60,  'notnull' => 1, 'visible' => 1, 'searchall' => 1, 'css' => 'minwidth300', 'cssview' => 'wordbreak', 'showoncombobox' => 2, 'validate' => 1, 'autofocusoncreate' => 1],
        'date_start'           => ['type' => 'date',         'label' => 'DateStart',         'enabled' => 1, 'position' => 70,  'notnull' => 0, 'visible' => 1],
        'date_end'             => ['type' => 'date',         'label' => 'DateEnd',           'enabled' => 1, 'position' => 80,  'notnull' => 0, 'visible' => 1],
        'prior_visit_bool'     => ['type' => 'boolean',      'label' => 'PriorVisit',        'enabled' => 1, 'position' => 90,  'notnull' => 0, 'visible' => 3],
        'prior_visit_text'     => ['type' => 'html',         'label' => 'PriorVisitText',    'enabled' => 1, 'position' => 100, 'notnull' => 0, 'visible' => 3],
        'prior_visit_date'     => ['type' => 'datetime',     'label' => 'PriorVisitDate',    'enabled' => 1, 'position' => 110, 'notnull' => 0, 'visible' => 3],
        'cssct_intervention'   => ['type' => 'boolean',      'label' => 'CSSCTIntervention', 'enabled' => 1, 'position' => 120, 'notnull' => 0, 'visible' => 3],
        'note_public'          => ['type' => 'html',         'label' => 'NotePublic',        'enabled' => 1, 'position' => 130, 'notnull' => 0, 'visible' => 0],
        'note_private'         => ['type' => 'html',         'label' => 'NotePrivate',       'enabled' => 1, 'position' => 135, 'notnull' => 0, 'visible' => 0],
        'fk_user_creat'        => ['type' => 'integer:User:user/class/user.class.php',           'label' => 'UserAuthor', 'picto' => 'user',    'enabled' => 1,                         'position' => 140, 'notnull' => 1, 'visible' => 0, 'foreignkey' => 'user.rowid'],
        'fk_user_modif'        => ['type' => 'integer:User:user/class/user.class.php',           'label' => 'UserModif',  'picto' => 'user',    'enabled' => 1,                         'position' => 150, 'notnull' => 0, 'visible' => 0, 'foreignkey' => 'user.rowid'],
        'fk_project'           => ['type' => 'integer:Project:projet/class/project.class.php:1', 'label' => 'Project',    'picto' => 'project', 'enabled' => '$conf->project->enabled', 'position' => 85,  'notnull' => 1, 'visible' => 1, 'index' => 1, 'css' => 'maxwidth500 widthcentpercentminusxx', 'validate' => 1, 'foreignkey' => 'projet.rowid'],
    ];

	public $rowid;
	public $ref;
	public $ref_ext;
	public $entity;
	public $date_creation;
	public $tms;
	public $status;
	public $label;
	public $date_start;
	public $date_end;
	public $prior_visit_bool;
	public $prior_visit_text;
	public $prior_visit_date;
	public $cssct_intervention;
	public $fk_project;
	public $fk_user_creat;
	public $fk_user_modif;

    /**
     * @var string Name of subtable line
     */
    public $table_element_line = 'digiriskdolibarr_preventionplandet';

	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct(DoliDB $db)
	{
		parent::__construct($db, $this->module, $this->element);
	}

    /**
     * Can the object be modified?
     *
     * Only a draft can, as on the card: a cell changed from the list would otherwise alter what is being signed.
     *
     * @return bool True if the object can be modified
     */
    public function isModifiable(): bool
    {
        return (int) $this->status === self::STATUS_DRAFT;
    }

    /**
     * Clone an object into another one.
     *
     * @param  User      $user    User that creates
     * @param  int       $fromID  ID of object to clone
     * @param  array     $options Options array
     * @return int                New object created, <0 if KO
     * @throws Exception
     */
    public function createFromClone(User $user, int $fromID, array $options): int
    {
        global $conf, $moduleNameLowerCase;

        dol_syslog(__METHOD__, LOG_DEBUG);

        $object            = new self($this->db);
        $signatory         = new SaturneSignature($this->db, $this->module, $this->element);
        $digiriskResources = new DigiriskResources($this->db);

        $this->db->begin();

        // Load source object
        $object->fetch($fromID);
        $preventionplandets = $object->lines;

        // Load signatory and ressources form source object
        $signatories = $signatory->fetchSignatory('', $fromID, $object->element);
        $resources   = $digiriskResources->fetchAllResourcesFromObject($object);

        if (!empty($signatories) && $signatories > 0) {
            foreach ($signatories as $arrayRole) {
                foreach ($arrayRole as $signatoryRole) {
                    $signatoriesID[$signatoryRole->role] = $signatoryRole->id;
                    if ($signatoryRole->role == 'ExtSocietyAttendant') {
                        $extIntervenantsIds[] = $signatoryRole->id;
                    }
                }
            }
        }

        // Load numbering modules
        $numberingModules = [
            'digiriskelement/preventionplan'    => $conf->global->DIGIRISKDOLIBARR_PREVENTIONPLAN_ADDON,
            'digiriskelement/preventionplandet' => $conf->global->DIGIRISKDOLIBARR_PREVENTIONPLANDET_ADDON,
        ];

        list($refPreventionPlanMod, $refPreventionPlanDetMod) = saturne_require_objects_mod($numberingModules, $moduleNameLowerCase);

        // Reset some properties
        unset($object->id);
        unset($object->fk_user_creat);
        unset($object->import_key);

        // Clear fields
        // Date creation must be set before ref: numbering modules build the YYMM part of the ref from it
        $object->date_creation = dol_now();
        $object->ref           = $refPreventionPlanMod->getNextValue($object);
        $object->label         = $options['clone_label'];
        $object->status        = self::STATUS_DRAFT;

        // Create clone
        $object->context['createfromclone'] = 'createfromclone';
        $preventionPlanID                   = $object->create($user);

        if ($preventionPlanID > 0) {
            // Only the resources actually linked to the source are copied:
            // a plan created from the PWA only links its exterior company
            $resourceTypes = [
                'ExtSociety'              => 'societe',
                'LabourInspector'         => 'societe',
                'LabourInspectorAssigned' => 'socpeople',
            ];
            foreach ($resourceTypes as $resourceRef => $resourceType) {
                if (empty($resources[$resourceRef])) {
                    continue;
                }
                $digiriskResources->setDigiriskResources(
                    $this->db,
                    $user->id,
                    $resourceRef,
                    $resourceType,
                    [reset($resources[$resourceRef])->id],
                    $conf->entity,
                    'preventionplan',
                    $preventionPlanID,
                    1
                );
            }
            if (!empty($signatoriesID)) {
                $signatory->createFromClone($user, $signatoriesID['MasterWorker'], $preventionPlanID);
                $signatory->createFromClone($user, $signatoriesID['ExtSocietyResponsible'], $preventionPlanID);
            }

            if (!empty($options['schedule'])) {
                $saturneSchedules = new SaturneSchedules($this->db);

                // Load openinghours form source object
                $moreWhere  = ' AND element_id = ' . $fromID;
                $moreWhere .= ' AND element_type = ' . "'" . $object->element . "'";
                $moreWhere .= ' AND status = 1';

                $saturneSchedules->fetch(0, '', $moreWhere);
                if (!empty($saturneSchedules)) {
                    $saturneSchedules->element_type = 'preventionplan';
                    $saturneSchedules->element_id   = $preventionPlanID;
                    $saturneSchedules->create($user);
                }
            }

            if (!empty($options['attendants'])) {
                if (!empty($extIntervenantsIds) && $extIntervenantsIds > 0) {
                    foreach ($extIntervenantsIds as $extIntervenantID) {
                        $signatory->createFromClone($user, $extIntervenantID, $preventionPlanID);
                    }
                }
            }

            if (!empty($options['preventionplan_risk'])) {
                if (is_array($preventionplandets) && !empty($preventionplandets)) {
                    foreach ($preventionplandets as $line) {
                        // Date creation must be reset before ref: it is kept from the cloned line otherwise
                        $line->date_creation     = dol_now();
                        $line->ref               = $refPreventionPlanDetMod->getNextValue($line);
                        $line->fk_preventionplan = $preventionPlanID;
                        $line->create($user, 1);
                    }
                }
            }

            if (!empty($options['categories'])) {
                $cat        = new Categorie($this->db);
                $categories = $cat->containing($fromID, 'preventionplan');
                if (is_array($categories) && !empty($categories)) {
                    $categoryIds = [];
                    foreach ($categories as $cat) {
                        $categoryIds[] = $cat->id;
                    }
                    $object->setCategories($categoryIds);
                }
            }
        } else {
            $this->error  = $object->error;
            $this->errors = $object->errors;
        }

        // End
        if (!$this->error) {
            $this->db->commit();
            return $preventionPlanID;
        } else {
            $this->db->rollback();
            return -1;
        }
    }

	/**
	 * 	Set in progress status
	 *
	 * 	@param User $user Object user that modify
	 * 	@param int $notrigger 1=Does not execute triggers, 0=Execute triggers
	 * 	@return    int                        <0 if KO, >0 if OK
	 * 	@throws Exception
	 */
	public function setInProgress($user, $notrigger = 0)
	{
		$signatory = new SaturneSignature($this->db, $this->module, $this->element);
		$signatory->deleteSignatoriesSignatures($this->id, $this->element);
		return parent::setDraft($user, $notrigger);
	}
	/**
	 * 	Set pending signature status
	 *
	 *	@param	User	$user			Object user that modify
	 *  @param	int		$notrigger		1=Does not execute triggers, 0=Execute triggers
	 *	@return	int						<0 if KO, >0 if OK
	 */
	public function setPendingSignature($user, $notrigger = 0)
	{
		return $this->setStatusCommon($user, self::STATUS_VALIDATED, $notrigger, 'PREVENTIONPLAN_PENDINGSIGNATURE');
	}

    /**
     * Return the status
     *
     * @param  int    $status ID status
     * @param  int    $mode   0 = long label, 1 = short label, 2 = Picto + short label, 3 = Picto, 4 = Picto + long label, 5 = Short label + Picto, 6 = Long label + Picto
     * @return string         Label of status
     */
    public function LibStatut(int $status, int $mode = 0): string
	{
		if (empty($this->labelStatus) || empty($this->labelStatusShort)) {
			global $langs;
			$langs->load("digiriskdolibarr@digiriskdolibarr");

            $this->labelStatus[self::STATUS_DELETED]   = $langs->transnoentitiesnoconv('Deleted');
            $this->labelStatus[self::STATUS_DRAFT]     = $langs->trans('InProgress');
			$this->labelStatus[self::STATUS_VALIDATED] = $langs->trans('ValidatePendingSignature');
			$this->labelStatus[self::STATUS_LOCKED]    = $langs->trans('Locked');
			$this->labelStatus[self::STATUS_ARCHIVED]  = $langs->trans('Archived');

            $this->labelStatusShort[self::STATUS_DELETED]   = $langs->transnoentitiesnoconv('Deleted');
            $this->labelStatusShort[self::STATUS_DRAFT] = $langs->transnoentitiesnoconv('Draft');
            $this->labelStatusShort[self::STATUS_VALIDATED] = $langs->transnoentitiesnoconv('Enabled');
            $this->labelStatusShort[self::STATUS_LOCKED] = $langs->transnoentitiesnoconv('Locked');
            $this->labelStatusShort[self::STATUS_ARCHIVED] = $langs->transnoentitiesnoconv('Archived');
		}

		$statusType                                        = 'status' . $status;
        if ($status == self::STATUS_DELETED) $statusType   = 'status9';
        if ($status == self::STATUS_VALIDATED) $statusType = 'status3';
		if ($status == self::STATUS_LOCKED) $statusType    = 'status8';
		if ($status == self::STATUS_ARCHIVED) $statusType  = 'status8';

		return dolGetStatus($this->labelStatus[$status], $this->labelStatusShort[$status], '', $statusType, $mode);
	}

	/**
	 *  Output html form to select a third party.
	 *  Note, you must use the select_company to get the component to select a third party. This function must only be called by select_company.
	 *
	 * @param string|int $selected Preselected type
	 * @param string $htmlname Name of field in form
	 * @param string $filter Optional filters criteras (example: 's.rowid <> x', 's.client in (1,3)')
	 * @param string $showempty Add an empty field (Can be '1' or text to use on empty line like 'SelectThirdParty')
	 * @param int $forcecombo Force to use standard HTML select component without beautification
	 * @param array $events Event options. Example: array(array('method'=>'getContacts', 'url'=>dol_buildpath('/core/ajax/contacts.php',1), 'htmlname'=>'contactid', 'params'=>array('add-customer-contact'=>'disabled')))
	 * @param int $outputmode 0=HTML select string, 1=Array
	 * @param int $limit Limit number of answers
	 * @param string $morecss Add more css styles to the SELECT component
	 * @param string $moreparam Add more parameters onto the select tag. For example 'style="width: 95%"' to avoid select2 component to go over parent container
	 * @param bool $multiple add [] in the name of element and add 'multiple' attribut
	 * @return array|string
	 * @throws Exception
	 */
	public function select_preventionplan_list($selected = '', $htmlname = 'fk_preventionplan', $filter = [], $showempty = '1', $forcecombo = 0, $events = [], $outputmode = 0, $limit = 0, $morecss = 'minwidth100', $moreparam = '', $multiple = false)
	{
		global $form;

		if (dol_strlen($filter['customsql'] ?? '')) {
			$filter['customsql'] .= ' AND t.rowid != ' . ($this->id ?? 0);
		}
		$objectList = saturne_fetch_all_object_type('preventionplan', '', '', $limit, 0, $filter);
		$preventionPlansData  = [];
		if (is_array($objectList) && !empty($objectList)) {
			foreach ($objectList as $preventionPlan) {
				$preventionPlansData[$preventionPlan->id] = $preventionPlan->ref . ' - ' . $preventionPlan->label;
			}
		}

		return $form::selectarray($htmlname, $preventionPlansData, $selected, $showempty, 0, 0, '', 0, 0, 0, '', $morecss);

	}

    /**
     * Load dashboard info: the prevention plans by state of their signatures
     *
     * @return array     Widgets
     * @throws Exception
     */
    public function load_dashboard(): array
    {
        require_once __DIR__ . '/../lib/digiriskdolibarr_signature.lib.php';

        $widget = digiriskGetSignatureWidget($this);

        return empty($widget) ? [] : ['widgets' => [$this->element => $widget]];
    }

    /**
     * Write information of trigger description
     *
     * @return string Description to display in actioncomm->note_private
     */
    public function getTriggerDescription(): string
    {
        global $langs;

        require_once __DIR__ . '/digiriskresources.class.php';
        dol_include_once('/saturne/class/saturnesignature.class.php');

        $digiriskResources = new DigiriskResources($this->db);
        $saturneSignature  = new SaturneSignature($this->db, $this->module, $this->element);
        $societies         = $digiriskResources->fetchAllResourcesFromObject($this);
        $signatories       = $saturneSignature->fetchSignatories($this->id, $this->element);

        $ret  = parent::getTriggerDescription();

        $ret .= (dol_strlen($this->date_start) > 0 ? $langs->transnoentities('StartDate') . ' : ' . dol_print_date($this->date_start, 'dayhoursec') . '<br>' : '');
        $ret .= (dol_strlen($this->date_end) > 0 ? $langs->transnoentities('EndDate') . ' : ' . dol_print_date($this->date_end, 'dayhoursec') . '<br>' : '');
        if (is_array($signatories) && !empty($signatories)) {
            foreach($signatories as $signatory) {
                $ret .= $langs->transnoentities($signatory->role) . ' : ' . $signatory->firstname . ' ' . $signatory->lastname . '<br>';
            }
        }
        if (!empty($societies)) {
            foreach ($societies as $societename => $key) {
                $ret .= $langs->transnoentities($societename) . ' : ';
                foreach ($key as $societe) {
                    if ($societename == 'LabourInspectorAssigned') {
                        $ret .= $societe->firstname . ' ' . $societe->lastname . '<br>';
                    } else {
                        $ret .= $societe->name . '<br>';
                    }
                    if ($societename == 'ExtSociety') {
                        $ret .= (dol_strlen($societe->address) > 0 ? $langs->transnoentities('Address') . ' : ' . $societe->address . '<br>' : '');
                        $ret .= (dol_strlen($societe->idprof2) > 0 ? $langs->transnoentities('SIRET') . ' : ' . $societe->idprof2 . '<br>' : '');
                    }
                }
            }
        }
        $ret .= $langs->transnoentities('CSSCTIntervention') . ' : ' . ($this->cssct_intervention ? $langs->transnoentities("Yes") : $langs->transnoentities("No")) . '<br>';
        $ret .= $langs->transnoentities('PriorVisit') . ' : ' . ($this->prior_visit_bool ? $langs->transnoentities("Yes") : $langs->transnoentities("No")) . '<br>';
        if ($this->prior_visit_bool) {
            $ret .= $langs->transnoentities('PriorVisitText') . ' : ' . (!empty($this->prior_visit_text) ? dol_nl2br(saturne_flatten_wysiwyg_blocks($this->prior_visit_text, true)) : 'N/A') . '<br>';
            $ret .= (dol_strlen($this->prior_visit_date) > 0 ? $langs->transnoentities('PriorVisitDate') . ' : ' . dol_print_date($this->prior_visit_date, 'dayhoursec') . '<br>' : '');
        }

        return $ret;
    }

    /**
     * Opening sentence of the joint prior inspection in the prevention plan document. It states the inspection
     * only when the box is ticked: the card keeps the former date and note once the box is unticked, and an
     * unticked box printed "carried out a prior joint inspection on N/A" (#2623)
     *
     * @param  Translate $outputLangs Lang object to use for output
     * @param  string    $dateFormat  Format of the inspection date (see dol_print_date)
     * @param  string    $tzOutput    Time zone of the inspection date (see dol_print_date): each document keeps its own
     * @return string                 Sentence followed by the introduction of the points to present
     */
    public function getPriorVisitIntro(Translate $outputLangs, string $dateFormat = 'day', string $tzOutput = 'auto'): string
    {
        if (empty($this->prior_visit_bool)) {
            return $outputLangs->transnoentities('PriorVisitIntroNotDone');
        }
        if (empty($this->prior_visit_date)) {
            return $outputLangs->transnoentities('PriorVisitIntroNoDate');
        }

        return $outputLangs->transnoentities('PriorVisitIntro', dol_print_date($this->prior_visit_date, $dateFormat, $tzOutput, $outputLangs));
    }
}

/**
 *	Class to manage invoice lines.
 *  Saved into database table llx_preventionplandet
 */
class PreventionPlanLine extends SaturneObject
{
	/**
	 * @var string Module name.
	 */
	public $module = 'digiriskdolibarr';

	/**
	 * @var DoliDB Database handler.
	 */
	public $db;

	/**
	 * @var string Error string
	 */
	public $error;

	/**
	 * @var int The object identifier
	 */
	public $id;

	/**
	 * @var string ID to identify managed object
	 */
	public $element = 'preventionplandet';

	/**
	 * @var string Name of table without prefix where object is stored
	 */
	public $table_element = 'digiriskdolibarr_preventionplandet';

    const STATUS_DELETED   = -1;
    const STATUS_VALIDATED = 1;

	/**
	 * @var array  Array with all fields and their property. Do not use it as a static var. It may be modified by constructor.
	 */
	public $fields = [
        'rowid'             => ['type' => 'integer',      'label' => 'TechnicalID',       'enabled' => 1, 'position' => 1,   'notnull' => 1, 'visible' => 0, 'noteditable' => 1, 'index' => 1, 'comment' => 'Id'],
        'ref'               => ['type' => 'varchar(128)', 'label' => 'Ref',               'enabled' => 1, 'position' => 10,  'notnull' => 1, 'visible' => 4, 'noteditable' => 1, 'default' => '(PROV)', 'index' =>1, 'searchall' => 1, 'showoncombobox' => 1, 'validate' => 1, 'comment' => 'Reference of object'],
        'ref_ext'           => ['type' => 'varchar(128)', 'label' => 'RefExt',            'enabled' => 1, 'position' => 20,  'notnull' => 0, 'visible' => 0],
        'entity'            => ['type' => 'integer',      'label' => 'Entity',            'enabled' => 1, 'position' => 30,  'notnull' => 1, 'visible' => 0, 'index' => 1],
        'date_creation'     => ['type' => 'datetime',     'label' => 'DateCreation',      'enabled' => 1, 'position' => 40,  'notnull' => 1, 'visible' => 0],
        'tms'               => ['type' => 'timestamp',    'label' => 'DateModification',  'enabled' => 1, 'position' => 50,  'notnull' => 0, 'visible' => 0],
        'status'            => ['type' => 'smallint',     'label' => 'Status',            'enabled' => 1, 'position' => 110, 'notnull' => 1, 'visible' => 0, 'default' => 0, 'index' => 1],
        'category'          => ['type' => 'integer', 'label' => 'INRSRisk', 'enabled' => '1', 'position' => 60, 'notnull' => -1, 'visible' => -1,],
        'description'       => ['type' => 'text', 'label' => 'Description', 'enabled' => '1', 'position' => 70, 'notnull' => -1, 'visible' => -1,],
        'prevention_method' => ['type' => 'text', 'label' => 'PreventionMethod', 'enabled' => '1', 'position' => 80, 'notnull' => -1, 'visible' => -1,],
        'fk_preventionplan' => ['type' => 'integer', 'label' => 'FkPreventionPlan', 'enabled' => '1', 'position' => 90, 'notnull' => 1, 'visible' => 0,],
        'fk_element'        => ['type' => 'integer', 'label' => 'FkElement', 'enabled' => '1', 'position' => 100, 'notnull' => 1, 'visible' => 0,],
    ];

	public $rowid;
	public $ref;
	public $ref_ext;
	public $date_creation;
	public $tms;
    public $status;
	public $category;
	public $description;

	/**
	 * @var string|null Measures taken against the risk
	 */
	public $prevention_method;

	/**
	 * @var int|string|null Prevention plan of the line
	 */
	public $fk_preventionplan;

	public $fk_element;

	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct(DoliDB $db)
	{
		parent::__construct($db, $this->module, $this->element);
	}

    /**
     * Write information of trigger description
     *
     * @return string Description to display in actioncomm->note_private
     */
    public function getTriggerDescription(): string
    {
        global $langs;

        require_once __DIR__ . '/digiriskelement.class.php';
        require_once __DIR__ . '/riskanalysis/risk.class.php';

        $ret = parent::getTriggerDescription();

        $risk            = new Risk($this->db);
        $digiriskelement = new DigiriskElement($this->db);
        $digiriskelement->fetch($this->fk_element);

        $ret .= $langs->trans('ParentElement') . ' : ' . $digiriskelement->ref . " - " . $digiriskelement->label . '<br>';
        $ret .= $langs->trans('INRSRisk') . ' : ' .  $risk->getDangerCategoryName($this) . '<br>';
        $ret .= $langs->trans('PreventionMethod') . ' : ' . (!empty($this->prevention_method) ? $this->prevention_method : 'N/A') . '<br>';

        return $ret;
    }
}
