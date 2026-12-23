<?php

/* Copyright (C) 2021-2026 EVARISK <technique@evarisk.com>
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
 * \file    class/accident.class.php
 * \ingroup digiriskdolibarr
 * \brief   This file is a class file for Accident
 */

require_once DOL_DOCUMENT_ROOT . '/user/class/user.class.php';
require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';
require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';

dol_include_once('/saturne/class/saturneobject.class.php');
dol_include_once('/saturne/class/saturnesignature.class.php');

require_once __DIR__ . '/riskanalysis/risk.class.php';

require_once __DIR__ . '/../lib/digiriskdolibarr_function.lib.php';
require_once __DIR__ . '/digiriskdocuments.class.php';
require_once __DIR__ . '/digiriskdolibarrdashboard.class.php';
require_once __DIR__ . '/evaluator.class.php';
require_once __DIR__ . '/../core/modules/digiriskdolibarr/digiriskelement/accidentlesion/mod_accidentlesion_standard.php';

/**
 * Class for Accident
 */
class Accident extends SaturneObject
{
    /**
     * @var string Module name
     */
    public $module = 'digiriskdolibarr';

    /**
     * @var string Element type of object
     */
    public $element = 'accident';

    /**
     * @var string Name of table without prefix where object is stored. This is also the key used for extrafields management
     */
    public $table_element = 'digiriskdolibarr_accident';

    /**
     * @var string Name of table without prefix where object is stored. This is also the key used for extrafields management
     */
    public $table_element_line = 'digiriskdolibarr_accidentdet';

    /**
     * @var string Name of icon for accident
     * Must be a 'fa-xxx' fontawesome code (or 'fa-xxx_fa_color_size')
     * or 'accident@digiriskdolibarr' if picto is file 'img/object_accident.png'
     */
    public string $picto = 'fontawesome_fa-user-injured_fas_#d35968';

	const STATUS_DELETED   = -1;
	const STATUS_DRAFT     = 0;
	const STATUS_VALIDATED = 1;
	const STATUS_LOCKED    = 2;
	const STATUS_ARCHIVED  = 3;

    /**
     * @var array Upper bound in days, excluded, of each work stop duration bucket, 0 for the open ended one.
     *            The dashboard graph and the accident list read the same bounds, so a pie slice and the list
     *            it opens hold the same work stops
     */
    public const WORK_STOP_DURATION_LIMITS = [
        'upTo4Days'       => 4,
        'upTo21Days'      => 21,
        'upTo3Months'     => 90,
        'upTo6Months'     => 180,
        'moreThan6Months' => 0
    ];

    /**
     * @var string Criteria of the accident list matching the accidents without any work stop
     */
    public const NO_WORK_STOP_FILTER = 'none';

    /**
     * @var string Criteria of the accident list matching the accidents with at least one work stop
     */
    public const ANY_WORK_STOP_FILTER = 'any';

    /**
     * @var string Criteria of the accident list matching the accidents without work stop that needed first aid only
     */
    public const FIRST_AID_FILTER = 'firstaid';

    /**
     * @var string Criteria of the accident list matching the accidents without work stop that needed more than first aid
     */
    public const WITHOUT_FIRST_AID_FILTER = 'nofirstaid';

    /**
     * @var int Value of the field accident_type of a commuting accident, the others being accidents at work
     */
    public const TYPE_COMMUTING = 1;

    /**
     * @var string Criteria of the accident list matching the accidents declared from a register
     */
    public const WITH_REGISTER_FILTER = 'with';

    /**
     * @var string Criteria of the accident list matching the accidents declared outside a register
     */
    public const WITHOUT_REGISTER_FILTER = 'without';

    /**
     * @var string Criteria of the accident list matching the accidents with an investigation, even in draft
     */
    public const WITH_INVESTIGATION_FILTER = 'with';

    /**
     * @var string Criteria of the accident list matching the accidents no investigation was opened for
     */
    public const WITHOUT_INVESTIGATION_FILTER = 'without';

    /**
     * @var int Timestamp of the first day the dashboard covers, 0 when it covers every year
     */
    protected int $dashboardDateStart = 0;

    /**
     * @var int Timestamp of the last day the dashboard covers, 0 when it covers every year
     */
    protected int $dashboardDateEnd = 0;

	/**
	 * 'type' field format:
	 *      'integer', 'integer:ObjectClass:PathToClass[:AddCreateButtonOrNot[:Filter[:Sortfield]]]',
	 *      'select' (list of values are in 'options'),
	 *      'sellist:TableName:LabelFieldName[:KeyFieldName[:KeyFieldParent[:Filter[:Sortfield]]]]',
	 *      'chkbxlst:...',
	 *      'varchar(x)',
	 *      'text', 'text:none', 'html',
	 *      'double(24,8)', 'real', 'price',
	 *      'date', 'datetime', 'timestamp', 'duration',
	 *      'boolean', 'checkbox', 'radio', 'array',
	 *      'mail', 'phone', 'url', 'password', 'ip'
	 *      Note: Filter can be a string like "(t.ref:like:'SO-%') or (t.date_creation:<:'20160101') or (t.nature:is:NULL)"
	 * 'label' the translation key.
	 * 'picto' is code of a picto to show before value in forms
	 * 'enabled' is a condition when the field must be managed (Example: 1 or '$conf->global->MY_SETUP_PARAM' or '!empty($conf->multicurrency->enabled)' ...)
	 * 'position' is the sort order of field.
	 * 'notnull' is set to 1 if not null in database. Set to -1 if we must set data to null if empty '' or 0.
	 * 'visible' says if field is visible in list (Examples: 0=Not visible, 1=Visible on list and create/update/view forms, 2=Visible on list only, 3=Visible on create/update/view form only (not list), 4=Visible on list and update/view form only (not create). 5=Visible on list and view only (not create/not update). Using a negative value means field is not shown by default on list but can be selected for viewing)
	 * 'noteditable' says if field is not editable (1 or 0)
	 * 'default' is a default value for creation (can still be overwroted by the Setup of Default Values if field is editable in creation form). Note: If default is set to '(PROV)' and field is 'ref', the default value will be set to '(PROVid)' where id is rowid when a new record is created.
	 * 'index' if we want an index in database.
	 * 'foreignkey'=>'tablename.field' if the field is a foreign key (it is recommanded to name the field fk_...).
	 * 'searchall' is 1 if we want to search in this field when making a search from the quick search button.
	 * 'isameasure' must be set to 1 or 2 if field can be used for measure. Field type must be summable like integer or double(24,8). Use 1 in most cases, or 2 if you don't want to see the column total into list (for example for percentage)
	 * 'css' and 'cssview' and 'csslist' is the CSS style to use on field. 'css' is used in creation and update. 'cssview' is used in view mode. 'csslist' is used for columns in lists. For example: 'css'=>'minwidth300 maxwidth500 widthcentpercentminusx', 'cssview'=>'wordbreak', 'csslist'=>'tdoverflowmax200'
	 * 'help' is a 'TranslationString' to use to show a tooltip on field. You can also use 'TranslationString:keyfortooltiponlick' for a tooltip on click.
	 * 'showoncombobox' if value of the field must be visible into the label of the combobox that list record
	 * 'disabled' is 1 if we want to have the field locked by a 'disabled' attribute. In most cases, this is never set into the definition of $fields into class, but is set dynamically by some part of code.
	 * 'arrayofkeyval' to set a list of values if type is a list of predefined values. For example: array("0"=>"Draft","1"=>"Active","-1"=>"Cancel"). Note that type can be 'integer' or 'varchar'
	 * 'autofocusoncreate' to have field having the focus on a create form. Only 1 field should have this property set to 1.
	 * 'comment' is not used. You can store here any text of your choice. It is not used by application.
	 * 'validate' is 1 if you need to validate with $this->validateField()
	 * 'copytoclipboard' is 1 or 2 to allow to add a picto to copy value into clipboard (1=picto after label, 2=picto after value)
	 * 'size' limit the length of a fields
	 *
	 * Note: To have value dynamic, you can set value to 0 in definition and edit the value on the fly into the constructor.
	 */

	/**
	 * @var array  Array with all fields and their property. Do not use it as a static var. It may be modified by constructor.
	 */
	public $fields = [
		'rowid'             => ['type' => 'integer',      'label' => 'TechnicalID',      'enabled' => '1', 'position' => 1,  'notnull' => 1, 'visible' => 0, 'noteditable' => '1', 'index' => 1, 'comment' => "Id"],
		'ref'               => ['type' => 'varchar(128)', 'label' => 'Ref',              'enabled' => '1', 'position' => 10, 'notnull' => 1, 'visible' => 1, 'noteditable' => '1', 'index' => 1, 'searchall' => 1, 'showoncombobox' => '1', 'comment' => "Reference of object"],
		'ref_ext'           => ['type' => 'varchar(128)', 'label' => 'RefExt',           'enabled' => '1', 'position' => 20, 'notnull' => 0, 'visible' => 0,],
		'entity'            => ['type' => 'integer',      'label' => 'Entity',           'enabled' => '1', 'position' => 30, 'notnull' => 1, 'visible' => 0,],
		'date_creation'     => ['type' => 'datetime',     'label' => 'DateCreation',     'enabled' => '1', 'position' => 40, 'notnull' => 1, 'visible' => 2,],
		'tms'               => ['type' => 'timestamp',    'label' => 'DateModification', 'enabled' => '1', 'position' => 50, 'notnull' => 0, 'visible' => 0,],
		'status'            => ['type' => 'smallint',     'label' => 'Status',           'enabled' => '1', 'position' => 70, 'notnull' => 1, 'visible' => 2, 'index' => 0, 'arrayofkeyval' => [0 => 'StatusDraft', 1 => 'Validated', 2 => 'Locked', 3 => 'Archived']],
		'label'             => ['type' => 'varchar(255)', 'label' => 'Label',            'enabled' => '1', 'position' => 80, 'notnull' => 0, 'visible' => 1, 'searchall' => 1, 'css' => 'minwidth200', 'help' => "Help text", 'showoncombobox' => '1',],
		'fk_user_employer'  => ['type' => 'integer:User:user/class/user.class.php', 'label' => 'UserEmployer', 'enabled' => '1', 'position' => 82, 'notnull' => -1, 'visible' => 1,],
		'accident_type'     => ['type' => 'text',         'label' => 'AccidentType',     'enabled' => '1', 'position' => 90, 'notnull' => -1, 'visible' => 1,  'css' => 'minwidth150', 'arrayofkeyval' => [0 => 'WorkAccidentStatement', 1 => 'CommutingAccident']],
		'fk_element'        => ['type' => 'integer',      'label' => 'AccidentLocation', 'enabled' => '1', 'position' => 91, 'notnull' => -1, 'visible' => 1,  'css' => 'minwidth150',],
		'fk_standard'       => ['type' => 'integer',      'label' => 'AccidentLocation', 'enabled' => '1', 'position' => 94, 'notnull' => -1, 'visible' => 0,  'css' => 'minwidth150',],
		'fk_soc'            => ['type' => 'integer',      'label' => 'ExtSociety',       'enabled' => '1', 'position' => 95, 'notnull' => -1, 'visible' => 3,],
		'accident_location' => ['type' => 'html',         'label' => 'AccidentLocation', 'enabled' => '1', 'position' => 96, 'notnull' => -1, 'visible' => 3,  'css' => 'minwidth150',],
		'accident_date'     => ['type' => 'datetime',     'label' => 'AccidentDate',     'enabled' => '1', 'position' => 100, 'notnull' => -1, 'visible' => 1, 'css' => 'minwidth150',],
		'danger_category'   => ['type' => 'integer',      'label' => 'AccidentDangerCategory', 'enabled' => '1', 'position' => 105, 'notnull' => 0, 'visible' => 1, 'help' => 'AccidentDangerCategoryHelp', 'css' => 'minwidth150 maxwidth300', 'csslist' => 'minwidth200'],
		'description'       => ['type' => 'html',         'label' => 'Description',      'enabled' => '1', 'position' => 110, 'notnull' => -1, 'visible' => 1,],
		'incapacity_rate'   => ['type' => 'double(5,2)',  'label' => 'IncapacityRate',   'enabled' => '1', 'position' => 115, 'notnull' => 0, 'visible' => -1, 'help' => 'IncapacityRateHelp', 'csslist' => 'right'],
		'photo'             => ['type' => 'text',         'label' => 'Photo',            'enabled' => '1', 'position' => 120, 'notnull' => -1, 'visible' => 3,],
		'external_accident' => ['type' => 'smallint',     'label' => 'ExternalAccident', 'enabled' => '1', 'position' => 130, 'notnull' => -1, 'visible' => 3, 'arrayofkeyval' => ['1' => 'No', '2' => 'Yes', '3' => 'Other'],],
		'fk_project'        => ['type' => 'integer',      'label' => 'FKProject',        'enabled' => '1', 'position' => 140, 'notnull' => 1, 'visible' => 0,],
        'fk_ticket'         => ['type' => 'integer:Ticket:ticket/class/ticket.class.php', 'label' => 'FkTicket',  'enabled' => '1', 'position' => 145, 'notnull' => -1, 'visible' => 1,],
        'fk_user_creat'     => ['type' => 'integer:User:user/class/user.class.php', 'label' => 'UserAuthor', 'enabled' => '1', 'position' => 150, 'notnull' => 1,  'visible' => 0, 'foreignkey' => 'user.rowid',],
        'fk_user_modif'     => ['type' => 'integer:User:user/class/user.class.php', 'label' => 'UserModif',  'enabled' => '1', 'position' => 160, 'notnull' => -1, 'visible' => 0,],
	];

	public $label;
	public $accident_date;

	/**
	 * @var int|string|null Position of the danger category the accident comes from, 0 being the first one, null when it is not told
	 */
	public $danger_category;
	public $description;

	/**
	 * @var float|string|null Rate of permanent incapacity of the victim, in percent, null as long as it is not notified
	 */
	public $incapacity_rate;
	public $photo;
	public $accident_type;
	public $external_accident;
	public $accident_location;
	public $fk_user_creat;
	public $fk_user_modif;
	public $fk_element;
    public $fk_standard;
    public $fk_ticket;
	public $fk_soc;
	public $fk_user_employer;

    /**
     * Constructor
     *
     * @param DoliDB $db Database handler
     */
    public function __construct(DoliDB $db)
    {
        //Transform fk_user_victim into victim signatory for every accidents (backward compatibility)
        if (!getDolGlobalInt('DIGIRISKDOLIBARR_ACCIDENT_REMOVE_FK_USER_VICTIM')) {
            $this->fields['fk_user_victim'] = ['type' => 'integer:User:user/class/user.class.php', 'label' => 'UserVictim',   'enabled' => '1', 'position' => 81, 'notnull' => -1, 'visible' => 1,];
        }

        // Same reference list as the risks of the risk assessment document (#4347)
        $this->fields['danger_category']['arrayofkeyval'] = Risk::getDangerCategoryNames();

        return parent::__construct($db, $this->module, $this->element);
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
	 * @param  int       $fromID  ID of object to clone.
     * @param  array     $options Options array.
	 * @return int                New object created, <0 if KO.
	 * @throws Exception
	 */
	public function createFromClone(User $user, int $fromID, array $options): int
	{
		dol_syslog(__METHOD__, LOG_DEBUG);

		global $conf, $langs;

		$error  = 0;
		$object = new self($this->db);
		$this->db->begin();

		// Load source object.
		$object->fetchCommon($fromID);
        $objectRef = $object->ref;
        $objectId  = $object->id;

		// Reset some properties.
		unset($object->id);
		unset($object->fk_user_creat);
		unset($object->import_key);

		// Clear fields.
		if (property_exists($object, 'ref')) {
            $object->ref = $object->getNextNumRef();
        }
        if (!empty($options['label'])) {
            if (property_exists($object, 'label')) {
                $object->label = $options['label'];
            }
        } else {
            $object->label = $langs->trans('CloneFrom') . ' ' . $objectRef;
        }
		if (property_exists($object, 'ref_ext')) {
			$object->ref_ext = '';
		}
		if (property_exists($object, 'date_creation')) {
			$object->date_creation = dol_now();
		}
		if (property_exists($object, 'status')) {
			$object->status = self::STATUS_DRAFT;
		}
        if (empty($options['photos'])) {
            $object->photo = '';
        }

        // Create clone
        $object->context['createfromclone'] = 'createfromclone';
		$accidentId      = $object->create($user);

		if ($accidentId > 0) {
            // Add Photos.
            if (!empty($options['photos'])) {
                $dir  = $conf->digiriskdolibarr->multidir_output[$conf->entity] . '/accident';
                $path = $dir . '/' . $objectRef . '/photos';
                dol_mkdir($dir . '/' . $object->ref . '/photos');
                dolCopyDir($path,$dir . '/' . $object->ref . '/photos', 0, 1);
            }
            if (!empty($options['workstop'])) {
                $accidentWorkstop = new AccidentWorkStop($this->db);
                $workstops        = $accidentWorkstop->fetchFromParent($objectId);

                if (is_array($workstops) && !empty($workstops)) {
                    foreach($workstops as $workstop) {
                        $workstop->fk_accident = $accidentId;
                        $workstop->ref         = $accidentWorkstop->getNextNumRef();
                        $workstop->context['createfromclone'] = 'createfromclone';
                        $workstop->create($user);
                    }
                }
            }
            if (!empty($options['lesion'])) {
                $accidentLesion = new AccidentLesion($this->db);
                $lesions        = $accidentLesion->fetchAll('', '', 0, 0, ['customsql' => 't.fk_accident = ' . $objectId]);

                if (is_array($lesions) && !empty($lesions)) {
                    foreach($lesions as $lesion) {
                        $lesion->fk_accident = $accidentId;
                        $lesion->ref         = $lesion->getNextNumRef();
                        $lesion->context['createfromclone'] = 'createfromclone';
                        $lesion->create($user);
                    }
                }
            }
            if (!empty($options['metadata'])) {
                $accidentMetadata = new AccidentMetaData($this->db);
                $accidentMetadata->fetch(0, '', ' AND t.fk_accident =' . $objectId . ' AND t.status = 1');
                $accidentMetadata->fk_accident = $accidentId;
                $accidentMetadata->context['createfromclone'] = 'createfromclone';
                $accidentMetadata->create($user);
            }
            if (!empty($options['categories'])) {
                $cat        = new Categorie($this->db);
                $categories = $cat->containing($objectId, 'accident');
                if (is_array($categories) && !empty($categories)) {
                    $categoryIds = [];
                    foreach ($categories as $cat) {
                        $categoryIds[] = $cat->id;
                    }
                    $object->setCategories($categoryIds);
                }
            }
            if (!empty($options['attendants'])) {
                // Load signatory from source object.
                $signatory   = new SaturneSignature($this->db, $this->module, $this->element);
                $signatories = $signatory->fetchSignatory('', $fromID, $this->element);
                if (is_array($signatories) && !empty($signatories)) {
                    foreach ($signatories as $arrayRole) {
                        foreach ($arrayRole as $signatoryRole) {
                            $signatory->createFromClone($user, $signatoryRole->id, $accidentId);
                        }
                    }
                }
            }
		} else {
			$error++;
			$this->error  = $object->error;
			$this->errors = $object->errors;
		}

		unset($object->context['createfromclone']);

		// End.
		if (!$error) {
			$this->db->commit();
			return $accidentId;
		} else {
			$this->db->rollback();
			return -1;
		}
	}

	/**
	 * Load object in memory from the database
	 *
	 * @param  int $parent_id Id parent object
	 * @return array|int         <0 if KO, 0 if not found, >0 if OK
	 * @throws Exception
	 */
	public function fetchFromParent(int $parent_id)
	{
		$filter = ['customsql' => 'fk_element=' . $this->db->escape($parent_id)];

		return $this->fetchAll('', '', 0, 0, $filter);
	}

    /**
     * Load accident infos
     *
     * @param  array     $moreParam More param (filter)
     * @return array     $array     Array of accidents
     * @throws Exception
     */
    public function loadAccidentInfos(array $moreParam = []): array
    {
        $array = [];

        $select             = ', SUM(aw.workstop_days) AS nbAccidentWorkStop';
        $moreSelects        = ['nbAccidentWorkStop'];
        $join               = ' INNER JOIN ' . MAIN_DB_PREFIX . 'digiriskdolibarr_accident_workstop AS aw ON t.rowid = aw.fk_accident AND aw.status > ' . AccidentWorkStop::STATUS_DRAFT;
        $filter             = 't.status = ' . self::STATUS_VALIDATED . ($moreParam['filter'] ?? '');
        $groupBy            = ' GROUP BY ' . $this->getFieldList('t');
        $array['accidents'] = saturne_fetch_all_object_type('Accident', '', '', 0, 0, ['customsql' => $filter], 'AND', false, true, false, $join, [], $select, $moreSelects, $groupBy);
        if (!is_array($array['accidents'] ) || empty($array['accidents'] )) {
            $array['accidents'] = [];
        }

        $array['nbAccidents'] = count($array['accidents']);

        return $array;
    }

    /**
     * Get the accidents and the work stops the dashboard counts
     *
     * The accidents past the draft status and the work stops that started between two dates, or all of them when
     * no range is given. Every count of the dashboard is made on them, the API routes included.
     *
     * A work stop deleted from the card keeps its line with a negative status: it is left out, as is the work stop
     * of an accident the counts leave out (#6260).
     *
     * The frequency and gravity indicators measure the accidents at work: they are made on the same accidents without
     * the commuting ones (#6268), given apart so that the other counts still hold every accident.
     *
     * @param  int   $startDate Start of the range, included (0 for no range)
     * @param  int   $endDate   End of the range, excluded (0 for no range)
     * @return array            Accidents ('accidents'), the same ones by type ('accidentsByType', see
     *                          getAccidentsByType()) and work stops of accidents ('accidentsWithWorkStops'); then the
     *                          three of them without the commuting accidents ('workAccidents', 'workAccidentsByType',
     *                          'workAccidentsWithWorkStops')
     * @throws Exception
     */
    public function getDashboardAccidents(int $startDate = 0, int $endDate = 0): array
    {
        $workStopFilter = ' t.status > ' . AccidentWorkStop::STATUS_DRAFT . ' AND a.status > ' . self::STATUS_DRAFT;
        $accidentFilter = ' t.status > ' . self::STATUS_DRAFT;
        if ($startDate > 0 && $endDate > 0) {
            $workStopFilter .= ' AND t.date_start_workstop >= \'' . dol_print_date($startDate, '%Y/%m/%d') . '\' AND t.date_start_workstop < \'' . dol_print_date($endDate, '%Y/%m/%d') . '\'';
            $accidentFilter .= ' AND t.accident_date >= \'' . dol_print_date($startDate, '%Y/%m/%d') . '\' AND t.accident_date < \'' . dol_print_date($endDate, '%Y/%m/%d') . '\'';
        }

        $join                   = ' LEFT JOIN ' . MAIN_DB_PREFIX . $this->table_element . ' as a ON a.rowid = t.fk_accident';
        $accidentsWithWorkStops = saturne_fetch_all_object_type('AccidentWorkStop', 'DESC', 't.rowid', 0, 0, ['customsql' => $workStopFilter], 'AND', false, true, false, $join);
        $accidents              = $this->fetchAll('', '', 0, 0, ['customsql' => $accidentFilter]);

        // A failed fetch returns -1, which the counts can not take
        $accidents              = is_array($accidents) ? $accidents : [];
        $accidentsWithWorkStops = is_array($accidentsWithWorkStops) ? $accidentsWithWorkStops : [];
        $accidentsByType        = $this->getAccidentsByType($accidents);

        // Read from the table and not from the accidents above: a work stop of the range may be the one of an older accident
        $commutingAccidentIds = $this->getFilteredAccidentIds(' AND t.accident_type = \'' . self::TYPE_COMMUTING . '\'');
        $isWorkAccident       = static function (SaturneObject $accident) use ($commutingAccidentIds): bool {
            return !isset($commutingAccidentIds[$accident->id]);
        };

        return [
            'accidents'                  => $accidents,
            'accidentsByType'            => $accidentsByType,
            'accidentsWithWorkStops'     => $accidentsWithWorkStops,
            'workAccidents'              => array_filter($accidents, $isWorkAccident),
            'workAccidentsByType'        => array_map(static function (array $accidentsOfType) use ($isWorkAccident): array {
                return array_filter($accidentsOfType, $isWorkAccident);
            }, $accidentsByType),
            'workAccidentsWithWorkStops' => array_filter($accidentsWithWorkStops, static function (AccidentWorkStop $workStop) use ($commutingAccidentIds): bool {
                return !isset($commutingAccidentIds[$workStop->fk_accident]);
            }),
        ];
    }

    /**
     * Sort accidents by the type the frequency rates are made on (#4346)
     *
     * With a work stop, whatever the day it starts; without work stop but entered in the register of minor accidents,
     * on the CERFA tab, which holds the accidents that needed first aid only; without work stop otherwise. The types
     * are read with the criteria of the accident list, so a figure and the list it opens hold the same accidents.
     *
     * @param  array $accidents Array of accidents
     * @return array            Accidents of each type ('withWorkStop', 'withoutWorkStop', 'firstAid')
     */
    public function getAccidentsByType(array $accidents): array
    {
        $accidentsByType = ['withWorkStop' => [], 'withoutWorkStop' => [], 'firstAid' => []];
        if (empty($accidents)) {
            return $accidentsByType;
        }

        $withWorkStop = $this->getFilteredAccidentIds($this->getWorkStopSqlFilter(self::ANY_WORK_STOP_FILTER));
        $firstAid     = $this->getFilteredAccidentIds($this->getWorkStopSqlFilter(self::FIRST_AID_FILTER));
        foreach ($accidents as $key => $accident) {
            if (isset($withWorkStop[$accident->id])) {
                $type = 'withWorkStop';
            } else {
                $type = isset($firstAid[$accident->id]) ? 'firstAid' : 'withoutWorkStop';
            }
            $accidentsByType[$type][$key] = $accident;
        }

        return $accidentsByType;
    }

    /**
     * Get the ids of the accidents matching a criteria of the accident list
     *
     * @param  string $sqlFilter SQL criteria, starting with AND, on the accident table aliased "t"
     * @return array             Ids of the accidents, as keys and values
     */
    protected function getFilteredAccidentIds(string $sqlFilter): array
    {
        $accidentIds = [];

        $sql   = 'SELECT t.rowid FROM ' . MAIN_DB_PREFIX . $this->table_element . ' as t';
        $sql  .= ' WHERE t.entity IN (' . getEntity($this->element) . ')' . $sqlFilter;
        $resql = $this->db->query($sql);
        if (!$resql) {
            dol_syslog(__METHOD__ . ' ' . $this->db->lasterror(), LOG_ERR);
            return $accidentIds;
        }
        while ($obj = $this->db->fetch_object($resql)) {
            $accidentIds[(int) $obj->rowid] = (int) $obj->rowid;
        }
        $this->db->free($resql);

        return $accidentIds;
    }

    /**
     * Load dashboard info accident
     *
     * @return array
     * @throws Exception
     */
    public function load_dashboard(): array
    {
        global $langs, $conf, $db;

        // echo '<pre>'; print_r(getDolGlobalInt('SOCIETE_FISCAL_MONTH_START')); echo '</pre>'; exit;

        $confName        = dol_strtoupper($this->module) . '_DASHBOARD_CONFIG';
        $dashboardConfig = json_decode(getDolUserString($confName));
        $array = ['graphs' => [], 'lists' => [], 'disabledGraphs' => []];

        $yearType = !empty($dashboardConfig->filters->yearType) ? $dashboardConfig->filters->yearType : 'calendar';
        $year     = !empty($dashboardConfig->filters->year) ? $dashboardConfig->filters->year : -1;

        $now       = dol_now('tzuserrel');
        $date      = dol_getdate($now);
        $startDate = dol_mktime(-1, -1, -1, $yearType == 'calendar' ? 1 : getDolGlobalInt('SOCIETE_FISCAL_MONTH_START'), 1, $year == -1 ? $date['year'] : $year);
        if ($startDate > $now) {
            $startDate = dol_time_plus_duree($startDate, -1, 'y');
        }
        $endDate = dol_time_plus_duree($startDate, 1, 'y');

        // The graphs only count the accidents of the selected year, so the lists they open filter on the same range
        $this->dashboardDateStart = $year == -1 ? 0 : $startDate;
        $this->dashboardDateEnd   = $year == -1 ? 0 : dol_time_plus_duree($endDate, -1, 'd');

        $dashboardAccidents     = $year == -1 ? $this->getDashboardAccidents() : $this->getDashboardAccidents($startDate, $endDate);
        $accidents              = $dashboardAccidents['accidents'];
        $accidentsWithWorkStops = $dashboardAccidents['accidentsWithWorkStops'];
        $accidentsByType        = $dashboardAccidents['accidentsByType'];
        $digiriskElement        = new DigiriskElement($db);
        $digiriskElements       = $digiriskElement->fetchDigiriskElementFlat(0);

        $arrayNbDaysWithoutAccident = $this->getNbDaysWithoutAccident($accidents);
        $arrayNbWorkstopDays        = $this->getNbWorkstopDays($accidentsWithWorkStops);

        $arrayNbPresquAccidents        = $this->getNbPresquAccidents();
        $arrayNbAccidentInvestigations = $this->getNbAccidentInvestigations();
        $nbAccidentsToInvestigate      = $this->getNbAccidentsWithoutInvestigation($accidents)['nbaccidentswithoutinvestigation'];
        $accidentsToInvestigateLink    = '<a href="' . dol_escape_htmltag($this->getAccidentListUrl(['search_investigation=' . self::WITHOUT_INVESTIGATION_FILTER])) . '">' . $nbAccidentsToInvestigate . '</a>';

        $evaluator                   = new Evaluator($this->db);
        $employees                   = $evaluator->getNbEmployees();
        $arrayNbAccidentsByEmployees = $this->getNbAccidentsByEmployees($accidents, $employees);
        $workAccidentsByType         = $dashboardAccidents['workAccidentsByType'];
        $arrayFrequencyIndex         = $this->getFrequencyIndex($workAccidentsByType['withWorkStop'], $employees);
        $arrayFrequencyRate          = $this->getFrequencyRate($workAccidentsByType['withWorkStop']);
        $arrayFrequencyRateTF2       = $this->getFrequencyRate($workAccidentsByType['withWorkStop'] + $workAccidentsByType['withoutWorkStop']);
        $arrayFrequencyRateTF3       = $this->getFrequencyRate($dashboardAccidents['workAccidents']);
        $arrayGravityRate            = $this->getGravityRate($dashboardAccidents['workAccidentsWithWorkStops']);
        $arrayGravityIndex           = $this->getGravityIndex($dashboardAccidents['workAccidents']);

        $commutingTooltip   = '<br>' . $langs->transnoentities('CommutingAccidentsExcluded');
        $workedHoursTooltip = $commutingTooltip . (($conf->global->DIGIRISKDOLIBARR_NB_WORKED_HOURS > 0 && $conf->global->DIGIRISKDOLIBARR_MANUAL_INPUT_NB_WORKED_HOURS) ? '<br>' . $langs->transnoentities('NbWorkedHoursTooltip') : '');

        // dol_time_plus_duree

        $currentYear = (int) dol_print_date(dol_now('tzuserrel'), '%Y');
        $years = range($currentYear, $currentYear - 10);


        $array['graphsFilters'] = [
            'yearType' => [
                'title'        => $langs->transnoentities('YearType'),
                'type'         => 'selectarray',
                'filter'       => 'yearType',
                'values'       => ['calendar' => $langs->transnoentities('CalendarYear'), 'fiscal' => $langs->transnoentities('FiscalYear')],
                'currentValue' => $yearType
            ],
            'year' => [
                'title'        => $langs->transnoentities('Year'),
                'type'         => 'selectarray',
                'filter'       => 'year',
                'values'       => array_combine(array_merge([-1], $years), array_merge([$langs->transnoentities('AllYears')], array_map('strval', $years))),
                'currentValue' => $year
            ]
    ];

        $array['widgets'] = [
            'accident' => [
                'title'      => $langs->transnoentities('Accidents'),
                'picto'      => 'fas fa-user-injured',
                'pictoColor' => '#F39B1F',
                'label'      => [$langs->transnoentities('DayWithoutAccident') ?? '', $langs->transnoentities('WorkStopDays') ?? '', $langs->transnoentities('NbAccidentsByEmployees') ?? '', $langs->transnoentities('NbPresquAccidents') ?? '', $langs->transnoentities('NbAccidentInvestigations') ?? '', $langs->transnoentities('NbAccidentsWithoutInvestigation')],
                'content'    => [$arrayNbDaysWithoutAccident['daywithoutaccident'] ?? 0, $arrayNbWorkstopDays['nbworkstopdays'] ?? 0, $arrayNbAccidentsByEmployees['nbaccidentsbyemployees'] ?? 0, $arrayNbPresquAccidents['nbpresquaccidents'] ?? 0, $arrayNbAccidentInvestigations['nbaccidentinvestigations'] ?? 0, $accidentsToInvestigateLink],
                'widgetName' => $langs->transnoentities('Accident')
            ],
            'accidentrateindicator' => [
                'title'      => $langs->transnoentities('Frequency'),
                'picto'      => 'fas fa-chart-bar',
                'pictoColor' => '#9735FF',
                'label'      => [
                    $langs->transnoentities('FrequencyIndex'), $langs->transnoentities('FrequencyRate'), $langs->transnoentities('FrequencyRateTF2'),
                    $langs->transnoentities('FrequencyRateTF3'), $langs->transnoentities('GravityRate'), $langs->transnoentities('GravityIndex')
                ],
                'content'    => [
                    $arrayFrequencyIndex['frequencyindex'], $arrayFrequencyRate['frequencyrate'], $arrayFrequencyRateTF2['frequencyrate'],
                    $arrayFrequencyRateTF3['frequencyrate'], $arrayGravityRate['gravityrate'], $arrayGravityIndex['gravityindex']
                ],
                'tooltip'    => [
                    (($conf->global->DIGIRISKDOLIBARR_NB_EMPLOYEES > 0 && $conf->global->DIGIRISKDOLIBARR_MANUAL_INPUT_NB_EMPLOYEES) ? $langs->transnoentities('FrequencyIndexTooltip') . $commutingTooltip . '<br>' . $langs->transnoentities('NbEmployeesConfTooltip') : $langs->transnoentities('FrequencyIndexTooltip') . $commutingTooltip),
                    $langs->transnoentities('FrequencyRateTooltip') . $workedHoursTooltip,
                    $langs->transnoentities('FrequencyRateTF2Tooltip') . $workedHoursTooltip,
                    $langs->transnoentities('FrequencyRateTF3Tooltip') . $workedHoursTooltip,
                    $langs->transnoentities('GravityRateTooltip') . $workedHoursTooltip,
                    $langs->transnoentities('GravityIndexTooltip') . $workedHoursTooltip
                ],
                'widgetName' => $langs->transnoentities('AccidentRateIndicator')
            ],
        ];

        if (empty($dashboardConfig->graphs->AccidentRepartition->hide)) {
            $array['graphs'][] = $this->getNbAccidents($accidentsByType);
        } else {
            $array['disabledGraphs']['AccidentRepartition'] = $langs->transnoentities('AccidentRepartition');
        }
        if ($year == -1) {
            if (empty($dashboardConfig->graphs->AccidentByYear->hide)) {
                $array['graphs'][] = $this->getNbAccidentsLast3years($accidents);
            } else {
                $array['disabledGraphs']['AccidentByYear'] = $langs->transnoentities('AccidentByYear');
            }
        }
        if (empty($dashboardConfig->graphs->AccidentRegister->hide)) {
            $array['graphs'][] = $this->getAccidentRegister($accidents);
        } else {
            $array['disabledGraphs']['AccidentRegister'] = $langs->transnoentities('AccidentRegister');
        }
        if (empty($dashboardConfig->graphs->AccidentsByDangerCategory->hide)) {
            $array['graphs'][] = $this->getNbAccidentsByDangerCategory($accidents);
        } else {
            $array['disabledGraphs']['AccidentsByDangerCategory'] = $langs->transnoentities('AccidentsByDangerCategory');
        }
        if (empty($dashboardConfig->graphs->AccidentsByWorkStops->hide)) {
            $array['graphs'][] = $this->getNbAccidentsByWorkStops($accidents, $accidentsWithWorkStops);
        } else {
            $array['disabledGraphs']['AccidentsByWorkStops'] = $langs->transnoentities('AccidentsByWorkStops');
        }
        if (empty($dashboardConfig->graphs->AccidentsWorkStopByDigiriskElem->hide)) {
            $array['graphs'][] = $this->getAccidentsWorkStopByDigiriskElem($accidents, $accidentsWithWorkStops, $digiriskElements);
        } else {
            $array['disabledGraphs']['AccidentsWorkStopByDigiriskElem'] = $langs->transnoentities('AccidentsWorkStopByDigiriskElem');
        }

        return $array;
    }

    /**
     * Get number days without accident
     *
     * @param  array $accidents Array of accidents
     * @return array
     */
    public function getNbDaysWithoutAccident(array $accidents = []): array
    {
        // The accidents come unsorted: the last one recorded may be an old one entered afterwards
        $accidentDates = array_filter(array_column($accidents, 'accident_date'));
        if (!empty($accidentDates)) {
            $lastTimeAccident            = dol_now() - max($accidentDates);
            $array['daywithoutaccident'] = abs(round($lastTimeAccident / 86400));
        } else {
            $array['daywithoutaccident'] = 'N/A';
        }
        return $array;
    }

    /**
     * Get number accidents by type: with a work stop, without one, first aid only
     *
     * @param  array $accidentsByType Accidents of each type, as getAccidentsByType() sorts them
     * @return array
     */
    public function getNbAccidents(array $accidentsByType): array
    {
        global $conf, $langs;

        // Graph Title parameters
        $array['title'] = $langs->transnoentities('AccidentRepartition');
        $array['name']  = 'AccidentRepartition';
        $array['picto'] = $this->picto;

        // Graph parameters
        $array['width']      = '100%';
        $array['height']     = 400;
        $array['type']       = 'pie';
        $array['showlegend'] = ($conf->browser->layout ?? '') == 'phone' ? 1 : 2;
        $array['dataset']    = 1;

        $array['labels'] = [
            'accidents' => [
                'label' => $langs->transnoentities('AccidentTypeWithWorkStop'),
                'color' => '#e05353'
            ],
            'accidentswithoutDIAT' => [
                'label' => $langs->transnoentities('AccidentTypeWithoutWorkStop'),
                'color' => '#e9ad4f'
            ],
            'firstaid' => [
                'label' => $langs->transnoentities('AccidentTypeFirstAid'),
                'color' => '#4caf50'
            ],
        ];

        $array['data']['accidents']            = count($accidentsByType['withWorkStop']);
        $array['data']['accidentswithoutDIAT'] = count($accidentsByType['withoutWorkStop']);
        $array['data']['firstaid']             = count($accidentsByType['firstAid']);

        $array['morehtmlright'] = SaturneDashboard::getGraphOptionsInput(['links' => [
            $this->getAccidentListUrl(['search_workstop=' . self::ANY_WORK_STOP_FILTER]),
            $this->getAccidentListUrl(['search_workstop=' . self::WITHOUT_FIRST_AID_FILTER]),
            $this->getAccidentListUrl(['search_workstop=' . self::FIRST_AID_FILTER])
        ]]);

        return $array;
    }

    /**
     * Get number accidents for last 3 years
     *
     * @param  array $accidents Array of accidents
     * @return array
     */
    public function getNbAccidentsLast3years(array $accidents = []): array
    {
        global $langs;

        // Graph Title parameters
        $array['title'] = $langs->transnoentities('AccidentByYear');
        $array['name']  = 'AccidentByYear';
        $array['picto'] = $this->picto;

        // Graph parameters
        $array['width']      = '100%';
        $array['height']     = 400;
        $array['type']       = 'bar';
        $array['showlegend'] = 1;
        $array['dataset']    = 3;

        $array['labels'] = [
            'pastlastyear' => [
                'label' => date('Y', strtotime('-2 year')),
                'color' => '#9567aa'
            ],
            'lastyear' => [
                'label' => date('Y', strtotime('-1 year')),
                'color' => '#4f9ebe'
            ],
            'currentyear' => [
                'label' => date('Y'),
                'color' => '#fac461'
            ],
        ];

        $accidentsByYear = [];
        $accidentsArray  = [];
        if (is_array($accidents) && !empty($accidents)) {
            foreach($accidents as $accident) {
                $accidentDate = dol_getdate($accident->accident_date);
                $yearKey      = $accidentDate['year'];
                $monthKey     = $accidentDate['mon'];
                if (!isset($accidentsByYear[$yearKey][$monthKey - 1])) {
                    $accidentsByYear[$yearKey][$monthKey - 1] = 0;
                }
                $accidentsByYear[$yearKey][$monthKey - 1] += 1;
            }

            for ($i = 1; $i < 13; $i++) {
                $month = $langs->transnoentitiesnoconv('MonthShort'.sprintf('%02d', $i));
                $accidentsArray[$i - 1] = [$month];
                for ($j = 0; $j < 3; $j++) {
                    $accidentsArray[$i - 1][date('Y') - 2 + $j] = 0;
                }
            }

            foreach($accidentsByYear as $year => $accidentByYear) {
                foreach($accidentByYear as $month => $accidentByMonth) {
                    if (isset($accidentsArray[$month][$year])) {
                        $accidentsArray[$month][$year] = $accidentByMonth;
                    }
                }
            }

            foreach($accidentsArray as $accidentArray) {
                $array['data'][] = array_values($accidentArray);
            }
        }

        // One series per year and one bar per month, so each series carries the links of its own year
        $datasetLinks = [];
        for ($j = 0; $j < 3; $j++) {
            $year = (int) date('Y') - 2 + $j;
            for ($i = 1; $i < 13; $i++) {
                $datasetLinks[$j][] = $this->getAccidentListUrl([], dol_get_first_day($year, $i), dol_get_last_day($year, $i));
            }
        }

        $array['morehtmlright'] = SaturneDashboard::getGraphOptionsInput(['datasetLinks' => $datasetLinks]);

        return $array;
    }

    /**
     * Get number workstop days
     *
     * @param  array $accidentsWithWorkStops Array of accidents with work stops
     * @return array
     */
    public function getNbWorkstopDays(array $accidentsWithWorkStops = []): array
    {
        $nbWorkStopDays = 0;
        if (!empty($accidentsWithWorkStops)) {
            foreach ($accidentsWithWorkStops as $accidentsWithWorkStop) {
                $nbWorkStopDays += $accidentsWithWorkStop->workstop_days;
            }
        }
        $array['nbworkstopdays'] = $nbWorkStopDays;

        return $array;
    }

    /**
     * Get number accidents by employees
     *
     * @param  array $accidents Array of accidents
     * @param  array $employees Array of employees
     * @return array
     */
    public function getNbAccidentsByEmployees(array $accidents = [], array $employees = []): array
    {
        if ($employees['nbemployees'] > 0 && count($accidents) > 0) {
            $array['nbaccidentsbyemployees'] = price2Num(count($accidents) / $employees['nbemployees'], 2);
        } else {
            $array['nbaccidentsbyemployees'] = 'N/A';
        }
        return $array;
    }

    /**
     * Get number presqu'accidents
     *
     * @return array
     * @throws Exception
     */
    public function getNbPresquAccidents(): array
    {
        global $conf, $langs;

        $array['nbpresquaccidents'] = 'N/A';

        $category = new Categorie($this->db);

        $result = $category->fetch(0, $langs->transnoentities('PresquAccident'));
        if ($result <= 0) {
            return $array;
        }

        $filter  = 't.fk_statut > 0 AND t.entity = ' . $conf->entity . ' AND cp.fk_categorie IN (' . $category->id  . ')';
        $tickets = saturne_fetch_all_object_type('Ticket', '', '', 0, 0, ['customsql' => $filter], 'AND', false, false, true);
        if (!is_array($tickets) || empty($tickets)) {
            return $array;
        }

        $array['nbpresquaccidents'] = count($tickets);

        return $array;
    }

    /**
     * Get number accident investigations
     *
     * @param  array    $moreParam More param (Object/user/etc)
     * @return array
     * @throws Exception
     */
    public function getNbAccidentInvestigations(array $moreParam = []): array
    {
        require_once __DIR__ . '/accidentinvestigation.class.php';

        $accidentInvestigation = new AccidentInvestigation($this->db);
        if (isset($moreParam['filter']) && strpos($moreParam['filter'], 't.entity') !== false) {
            $accidentInvestigation->ismultientitymanaged = 0;
        }
        $accidentInvestigations = $accidentInvestigation->fetchAll('', '', 0, 0, ['customsql' => ' t.status > ' . AccidentInvestigation::STATUS_DRAFT . ($moreParam['filter'] ?? '')]);
        if (!empty($accidentInvestigations) && is_array($accidentInvestigations)) {
            $array['nbaccidentinvestigations'] = count($accidentInvestigations);
        } else {
            $array['nbaccidentinvestigations'] = 'N/A';
        }
        return $array;
    }

    /**
     * Get number accidents without investigation
     *
     * @param  array $accidents Array of accidents
     * @return array
     */
    public function getNbAccidentsWithoutInvestigation(array $accidents = []): array
    {
        $accidentIds = $this->getFilteredAccidentIds($this->getInvestigationSqlFilter(self::WITHOUT_INVESTIGATION_FILTER));

        return ['nbaccidentswithoutinvestigation' => count(array_intersect(array_column($accidents, 'id'), $accidentIds))];
    }

    /**
     * Get frequency index (number accidents with DIAT by employees) x 1000
     *
     * @param  array $accidentsWithWorkStop Array of accidents with a work stop, one line per accident and not per work
     *                                      stop: an accident extended by a second work stop is still one accident
     * @param  array $employees             Array of employees
     * @return array
     */
    public function getFrequencyIndex(array $accidentsWithWorkStop = [], array $employees = []): array
    {
        if ($employees['nbemployees'] > 0) {
            $frequencyIndex = (count($accidentsWithWorkStop) / $employees['nbemployees']) * 1000;
            if ($frequencyIndex > 0) {
                $array['frequencyindex'] = price2Num($frequencyIndex, 2);
            } else {
                $array['frequencyindex'] = 'N/A';
            }
        } else {
            $array['frequencyindex'] = 'N/A';
        }
        return $array;
    }

    /**
     * Get frequency rate (number accidents by working hours) x 1 000 000
     *
     * TF1 counts the accidents with a work stop, TF2 the ones without work stop as well, TF3 the first aid ones as well
     *
     * @param  array $accidents Array of accidents the rate counts, one line per accident and not per work stop
     * @return array
     */
    public function getFrequencyRate(array $accidents = []): array
    {
        $workHours = getWorkedHours();
        if ($workHours > 0) {
            $frequencyRate = (count($accidents) / $workHours) * 1000000;
            if ($frequencyRate > 0) {
                $array['frequencyrate'] = price2Num($frequencyRate, 2);
            } else {
                $array['frequencyrate'] = 'N/A';
            }
        } else {
            $array['frequencyrate'] = 'N/A';
        }
        return $array;
    }

    /**
     * Get gravity rate (number workstop days by working hours) x 1 000
     *
     * @param  array $accidentsWithWorkStops Array of accidents with work stops
     * @return array
     */
    public function getGravityRate(array $accidentsWithWorkStops = []): array
    {
        $arrayNbWorkstopDays = $this->getNbWorkstopDays($accidentsWithWorkStops);
        $workHours           = getWorkedHours();
        if ($workHours > 0) {
            $gravityRate = ($arrayNbWorkstopDays['nbworkstopdays'] / $workHours) * 1000;
            if ($gravityRate > 0) {
                $array['gravityrate'] = price2Num($gravityRate, 5);
            } else {
                $array['gravityrate'] = 'N/A';
            }
        } else {
            $array['gravityrate'] = 'N/A';
        }
        return $array;
    }

    /**
     * Get gravity index (sum of the rates of permanent incapacity by working hours) x 1 000 000
     *
     * @param  array $accidents Array of accidents
     * @return array
     */
    public function getGravityIndex(array $accidents = []): array
    {
        $workHours      = getWorkedHours();
        $incapacityRate = array_sum(array_map('floatval', array_column($accidents, 'incapacity_rate')));

        return ['gravityindex' => $workHours > 0 && $incapacityRate > 0 ? price2num($incapacityRate / $workHours * 1000000, 2) : 'N/A'];
    }

    /**
     * Get graph of AccidentRegister
     *
     * @param  array $accident Array of accidents
     * @return array
     */
    public function getAccidentRegister(array $accident = []): array
    {
        global $langs;

        // An accident created outside a ticket carries null, 0 or the -1 of an empty select, none of them a register
        $accidentWithoutRegister = count(array_filter($accident, function($elem) {
            return (int) $elem->fk_ticket <= 0;
        }));
        $array = [];

        $array['title'] = $langs->transnoentities('AccidentRegister');
        $array['name']  = 'AccidentRegister';
        $array['picto'] = $this->picto;

        // Graph parameters
        $array['width']      = '100%';
        $array['height']     = 400;
        $array['type']       = 'pie';
        $array['showlegend'] = 2;
        $array['dataset']    = 1;

        $array['labels'] = [
            [
                'label' => $langs->transnoentities('AccidentWithoutRegister'),
                'color' => '#9567aa'
            ],
            [
                'label' => $langs->transnoentities('AccidentWithRegister'),
                'color' => '#4f9ebe'
            ],
        ];

        $array['data'] = [$accidentWithoutRegister, count($accident) - $accidentWithoutRegister];

        $array['morehtmlright'] = SaturneDashboard::getGraphOptionsInput(['links' => [
            $this->getAccidentListUrl(['search_register=' . self::WITHOUT_REGISTER_FILTER]),
            $this->getAccidentListUrl(['search_register=' . self::WITH_REGISTER_FILTER])
        ]]);

        return $array;
    }

    /**
     * Get the graph of the accidents by danger category (#4347)
     *
     * Only the categories holding accidents are drawn. The accidents without category have no part: the list can not be
     * filtered on them.
     *
     * @param  Accident[] $accidents Accidents
     * @return array<string, mixed>  Graph
     */
    public function getNbAccidentsByDangerCategory(array $accidents = []): array
    {
        global $langs;

        $array['title'] = $langs->transnoentities('AccidentsByDangerCategory');
        $array['name']  = 'AccidentsByDangerCategory';
        $array['picto'] = $this->picto;

        // Graph parameters
        $array['width']      = '100%';
        $array['height']     = 400;
        $array['type']       = 'pie';
        $array['showlegend'] = 2;
        $array['dataset']    = 1;
        $array['labels']     = [];
        $array['data']       = [];

        // A category of 0 is the first one, not an empty one
        $filledCategories = array_filter(array_column($accidents, 'danger_category'), static fn ($dangerCategory): bool => dol_strlen((string) $dangerCategory) > 0);
        $nbAccidents      = array_count_values(array_map('intval', $filledCategories));
        arsort($nbAccidents);

        $links         = [];
        $categoryNames = Risk::getDangerCategoryNames();
        foreach ($nbAccidents as $dangerCategory => $nb) {
            $array['labels'][$dangerCategory] = [
                'label' => $langs->transnoentities($categoryNames[$dangerCategory] ?? (string) $dangerCategory),
                'color' => SaturneDashboard::getColorRange(count($links))
            ];
            $array['data'][$dangerCategory] = $nb;
            $links[]                        = $this->getAccidentListUrl(['search_danger_category=' . $dangerCategory]);
        }

        $array['morehtmlright'] = SaturneDashboard::getGraphOptionsInput(['links' => $links]);

        return $array;
    }

    /**
     * Get graph of NbAccidentsByWorkStops
     *
     * @param  array $accidents             Array of accidents
     * @param  array $accidentsWithWorkStop Array of work stops
     * @return array
     */
    public function getNbAccidentsByWorkStops(array $accidents = [], array $accidentsWithWorkStop = []): array
    {
        global $langs;

        $array['title'] = $langs->transnoentities('WorkStopDurationDistribution');
        $array['name']  = 'WorkStopDurationDistribution';
        $array['picto'] = $this->picto;

        // Graph parameters
        $array['width']      = '100%';
        $array['height']     = 400;
        $array['type']       = 'pie';
        $array['showlegend'] = 2;
        $array['dataset']    = 1;

        $array['labels'] = [
            'noAbsence' => [
                'label' => $langs->transnoentities('NoAbsence'),
                'color' => '#4caf50'
            ],
            'upTo4Days' => [
                'label' => $langs->transnoentities('UpTo4Days'),
                'color' => '#8bc34a'
            ],
            'upTo21Days' => [
                'label' => $langs->transnoentities('UpTo21Days'),
                'color' => '#ffc107'
            ],
            'upTo3Months' => [
                'label' => $langs->transnoentities('UpTo3Months'),
                'color' => '#ff9800'
            ],
            'upTo6Months' => [
                'label' => $langs->transnoentities('UpTo6Months'),
                'color' => '#ff5722'
            ],
            'moreThan6Months' => [
                'label' => $langs->transnoentities('MoreThan6Months'),
                'color' => '#f44336'
            ],
        ];
        $array['data'] = [
            'noAbsence'       => 0,
            'upTo4Days'       => 0,
            'upTo21Days'      => 0,
            'upTo3Months'     => 0,
            'upTo6Months'     => 0,
            'moreThan6Months' => 0,
        ];

        $links = [$this->getAccidentListUrl(['search_workstop=' . self::NO_WORK_STOP_FILTER])];

        $nbAccidensWithWorkStop = [];
        foreach ($accidentsWithWorkStop as $workstop) {
            $days = $this->getWorkStopDuration($workstop);

            $array['data'][$this->getWorkStopDurationBucket($days)]++;
            $nbAccidensWithWorkStop[$workstop->fk_accident] = $workstop->fk_accident;
        }
        foreach ($accidents as $accident) {
            if (!in_array($accident->id, $nbAccidensWithWorkStop)) {
                $array['data']['noAbsence']++;
            }
        }

        foreach (array_keys(self::WORK_STOP_DURATION_LIMITS) as $bucket) {
            $links[] = $this->getAccidentListUrl(['search_workstop=' . $bucket]);
        }

        $array['morehtmlright'] = SaturneDashboard::getGraphOptionsInput(['links' => $links]);

        return $array;
    }

    /**
     * Get the accident list URL a graph part links to
     *
     * The drafts are left out and the date range of the dashboard is carried over, so the list holds the same
     * accidents as the graph.
     *
     * @param  array  $filters   Criteria of the accident list, each one already url encoded
     * @param  int    $dateStart Timestamp of the first day of the range, 0 for the one of the dashboard
     * @param  int    $dateEnd   Timestamp of the last day of the range, 0 for the one of the dashboard
     * @return string            Accident list URL
     */
    protected function getAccidentListUrl(array $filters = [], int $dateStart = 0, int $dateEnd = 0): string
    {
        $filters[] = 'search_status=' . implode(',', [self::STATUS_VALIDATED, self::STATUS_LOCKED, self::STATUS_ARCHIVED]);
        $filters[] = digirisk_get_date_range_filter(
            'search_accident_date',
            empty($dateStart) ? $this->dashboardDateStart : $dateStart,
            empty($dateEnd) ? $this->dashboardDateEnd : $dateEnd,
            '_dt'
        );

        return dol_buildpath('/digiriskdolibarr/view/accident/accident_list.php', 1) . '?' . implode('&', array_filter($filters));
    }

    /**
     * Get the duration of a work stop, in days
     *
     * Its dates give it. The end date only exists since 2022: the work stops recorded before have none, and their
     * declared number of days stands in for it, the same way getWorkStopSqlFilter() does for the lists
     *
     * @param  object $workStop Work stop
     * @return float            Duration of the work stop, in days
     */
    public function getWorkStopDuration(object $workStop): float
    {
        if (empty($workStop->date_start_workstop) || empty($workStop->date_end_workstop)) {
            return (float) $workStop->workstop_days;
        }

        return abs($workStop->date_end_workstop - $workStop->date_start_workstop) / 86400;
    }

    /**
     * Get the work stop duration bucket a duration falls in
     *
     * @param  float  $nbDays Duration of the work stop, in days
     * @return string         Key of the bucket, the open ended one when the duration is over every bound
     */
    public function getWorkStopDurationBucket(float $nbDays): string
    {
        foreach (self::WORK_STOP_DURATION_LIMITS as $bucket => $limit) {
            if (empty($limit) || $nbDays < $limit) {
                return $bucket;
            }
        }

        return (string) array_key_last(self::WORK_STOP_DURATION_LIMITS);
    }

    /**
     * Get the SQL criteria restricting an accident list to the accidents of a work stop bucket
     *
     * The duration is counted in days, as the dashboard graph does, so a pie slice and the list it opens hold
     * the same accidents. An accident stopping work twice inside the same bucket counts once here and twice in
     * the graph, which counts work stops.
     *
     * @param  string $bucket Key of a bucket of WORK_STOP_DURATION_LIMITS, or one of the none / any / first aid criteria
     * @return string         SQL criteria, empty when the bucket is unknown
     */
    public function getWorkStopSqlFilter(string $bucket): string
    {
        // Two parts of the accidents without work stop, told apart by the register of minor accidents. Until #3197 the
        // CERFA tab kept the line of each save, only the last one is active
        if (in_array($bucket, [self::FIRST_AID_FILTER, self::WITHOUT_FIRST_AID_FILTER])) {
            return $this->getWorkStopSqlFilter(self::NO_WORK_STOP_FILTER)
                 . ' AND t.rowid ' . ($bucket == self::FIRST_AID_FILTER ? 'IN' : 'NOT IN')
                 . ' (SELECT md.fk_accident FROM ' . MAIN_DB_PREFIX . (new AccidentMetaData($this->db))->table_element . ' as md'
                 . ' WHERE md.fk_accident > 0 AND md.status = ' . AccidentMetaData::STATUS_VALIDATED . ' AND md.registered_in_accident_register = 1)';
        }

        $isBucketOfDuration = isset(self::WORK_STOP_DURATION_LIMITS[$bucket]);
        if (!$isBucketOfDuration && !in_array($bucket, [self::NO_WORK_STOP_FILTER, self::ANY_WORK_STOP_FILTER])) {
            return '';
        }

        $durationFilter = '';
        if ($isBucketOfDuration) {
            // Same duration as getWorkStopDuration(): the declared number of days when a date is missing
            $duration   = 'COALESCE(ABS(TIMESTAMPDIFF(SECOND, ws.date_start_workstop, ws.date_end_workstop)) / 86400, ws.workstop_days)';
            $lowerBound = 0;
            foreach (self::WORK_STOP_DURATION_LIMITS as $currentBucket => $limit) {
                if ($currentBucket == $bucket) {
                    break;
                }
                $lowerBound = $limit;
            }

            $durationFilter = ' AND ' . $duration . ' >= ' . (int) $lowerBound;
            if (!empty(self::WORK_STOP_DURATION_LIMITS[$bucket])) {
                $durationFilter .= ' AND ' . $duration . ' < ' . (int) self::WORK_STOP_DURATION_LIMITS[$bucket];
            }
        }

        return ' AND t.rowid ' . ($bucket == self::NO_WORK_STOP_FILTER ? 'NOT IN' : 'IN')
             . ' (SELECT ws.fk_accident FROM ' . MAIN_DB_PREFIX . (new AccidentWorkStop($this->db))->table_element . ' as ws'
             . ' WHERE ws.fk_accident > 0 AND ws.status > ' . AccidentWorkStop::STATUS_DRAFT . $durationFilter . ')';
    }

    /**
     * Get the SQL criteria restricting an accident list to the accidents with, or without, an investigation
     *
     * An investigation in draft is already opened: its accident is no longer waiting for one
     *
     * @param  string $criteria WITH_INVESTIGATION_FILTER or WITHOUT_INVESTIGATION_FILTER
     * @return string           SQL criteria, empty when the criteria is unknown
     */
    public function getInvestigationSqlFilter(string $criteria): string
    {
        if (!in_array($criteria, [self::WITH_INVESTIGATION_FILTER, self::WITHOUT_INVESTIGATION_FILTER])) {
            return '';
        }

        return ' AND t.rowid ' . ($criteria == self::WITH_INVESTIGATION_FILTER ? 'IN' : 'NOT IN')
             . ' (SELECT ai.fk_accident FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_accident_investigation as ai'
             . ' WHERE ai.fk_accident > 0 AND ai.status >= ' . self::STATUS_DRAFT . ')';
    }

    /**
     * Get graph of AccidentsWorkStopByDigiriskElem
     *
     * @param  array $accidents             Array of accidents
     * @param  array $accidentsWithWorkStop Array of work stops
     * @param  array $digiriskElements      Array of digirisk elements
     * @return array
     */
    public function getAccidentsWorkStopByDigiriskElem(array $accidents = [], array $accidentsWithWorkStop = [], array $digiriskElements = []): array
    {
        global $langs;

        $array['title'] = $langs->transnoentities('WorkStopDurationDistributionDigiriskElem');
        $array['name']  = 'WorkStopDurationDistributionDigiriskElem';
        $array['picto'] = $this->picto;

        // Graph parameters
        $array['width']      = '100%';
        $array['height']     = 400;
        $array['type']       = 'pie';
        $array['showlegend'] = 2;
        $array['dataset']    = 1;

        $array['data'] = [];
        foreach ($accidentsWithWorkStop as $workstop) {
            if (!empty($accidents[$workstop->fk_accident])) {
                $accident = $accidents[$workstop->fk_accident];
                if (empty($array['data'][$accident->fk_element])) {
                    $array['data'][$accident->fk_element] = 0;
                }
                $array['data'][$accident->fk_element] += $this->getWorkStopDuration($workstop);
            }
        }
        unset($array['data'][null]);

        $array['labels'] = [];
        $links           = [];
        foreach (array_keys($array['data']) as $digiriskElemId) {
            $digiriskElem = $digiriskElements[$digiriskElemId]['object'];
            $array['labels'][$digiriskElemId] = [
                'label' => $digiriskElem->ref . ' - ' . $digiriskElem->label,
            ];
            $links[] = $this->getAccidentListUrl(['search_fk_element=' . $digiriskElemId, 'search_workstop=' . self::ANY_WORK_STOP_FILTER]);
        }

        $array['morehtmlright'] = SaturneDashboard::getGraphOptionsInput(['links' => $links]);

        return $array;
    }

    /**
     * Get user victim object.
     *
     * @return User
     */
    public function getUserVictim():User {
        $user = new User($this->db);
        $signatory = new SaturneSignature($this->db);

        $victimSignatory = $signatory->fetchSignatory('Victim', $this->id, 'accident');

        if (is_array($victimSignatory) && !empty($victimSignatory)) {
            $victimSignatory = array_shift($victimSignatory);
            $user->fetch($victimSignatory->element_id);
        }
        return $user;
    }

    /**
     * Get the link to the place of the accident: a GP/UT or the society, a third party or a free text
     *
     * The GP/UT, the society and the third parties are fetched once per page, several accidents often share them
     *
     * @return string Link to the place, its text for a free one, empty when it is not filled in
     * @throws Exception
     */
    public function getLocationNomUrl(): string
    {
        global $conf;

        switch ($this->external_accident) {
            case 1:
                if ($this->fk_standard > 0) {
                    require_once __DIR__ . '/digiriskstandard.class.php';

                    if (!isset($conf->cache['accidentListStandard'])) {
                        $digiriskStandard = new DigiriskStandard($this->db);
                        $digiriskStandard->fetch(getDolGlobalInt('DIGIRISKDOLIBARR_ACTIVE_STANDARD'));

                        $conf->cache['accidentListStandard'] = $digiriskStandard;
                    }

                    return $conf->cache['accidentListStandard']->getNomUrl(1, 'blank', 0, '', -1, 1);
                }
                if ($this->fk_element > 0) {
                    require_once __DIR__ . '/digiriskelement.class.php';

                    if (!isset($conf->cache['accidentListElements'][$this->fk_element])) {
                        $digiriskElement = new DigiriskElement($this->db);

                        $conf->cache['accidentListElements'][$this->fk_element] = ($digiriskElement->fetch($this->fk_element) > 0 ? $digiriskElement : null);
                    }

                    $digiriskElement = $conf->cache['accidentListElements'][$this->fk_element];

                    return $digiriskElement instanceof DigiriskElement ? $digiriskElement->getNomUrl(1, 'blank', 0, '', -1, 1) : '';
                }
                break;
            case 2:
                if ($this->fk_soc > 0) {
                    if (!isset($conf->cache['accidentListThirdparties'][$this->fk_soc])) {
                        $thirdparty = new Societe($this->db);

                        $conf->cache['accidentListThirdparties'][$this->fk_soc] = ($thirdparty->fetch($this->fk_soc) > 0 ? $thirdparty : null);
                    }

                    $thirdparty = $conf->cache['accidentListThirdparties'][$this->fk_soc];

                    return $thirdparty instanceof Societe ? getNomUrlSociety($thirdparty, 1, 'blank') : '';
                }
                break;
            case 3:
                return dol_htmlentitiesbr((string) $this->accident_location);
        }

        return '';
    }

    /**
     * Get the share of the accident information filled in, as counted by the gauge of the card
     *
     * The location counts only when the accident has a kind of location, through the field matching that kind
     *
     * @param  User|null $userVictim Victim already loaded by the caller, null to load it here
     * @return float                 Percentage of the information filled in, from 0 to 100
     * @throws Exception
     */
    public function getProgress(?User $userVictim = null): float
    {
        $userVictim = $userVictim ?? $this->getUserVictim();

        $accidentData = [$this->ref, $this->label, (!empty($this->accident_type) ? $this->accident_type : 0), $this->accident_date, $this->description];
        switch ($this->external_accident) {
            case 1:
                $accidentData[] = $this->fk_element > 0 ? $this->fk_element : $this->fk_standard;
                break;
            case 2:
                $accidentData[] = $this->fk_soc;
                break;
            case 3:
                $accidentData[] = $this->accident_location;
                break;
        }
        $accidentData[] = $userVictim->id > 0 ? $userVictim->id : '';

        $accidentLesion  = new AccidentLesion($this->db);
        $accidentLesions = $accidentLesion->fetchAll('', '', 0, 0, ['customsql' => 't.fk_accident = ' . ((int) $this->id)]);
        $accidentData[]  = (is_array($accidentLesions) && !empty($accidentLesions)) ? count($accidentLesions) : '';

        $filledData = array_filter($accidentData, function ($data) {
            return dol_strlen((string) $data) > 0;
        });

        return count($filledData) / count($accidentData) * 100;
    }

    /**
     * Get the fields whose value differs from the one of oldcopy
     *
     * An empty value and 0 are the same one for a number and not for a text, which is wrong here: the danger category 0 is
     * the first one of the list, and an accident without type is an accident at work, whose value is 0.
     *
     * @return array<string, array{label: string, old: string, new: string}> Changes by field
     */
    public function getChangedFields(): array
    {
        $changes = parent::getChangedFields();
        if (!is_object($this->oldcopy)) {
            return $changes;
        }

        if ((int) $this->oldcopy->accident_type === (int) $this->accident_type) {
            unset($changes['accident_type']);
        }

        $oldCategory = $this->oldcopy->danger_category;
        if ((string) $oldCategory !== (string) $this->danger_category && !isset($changes['danger_category'])) {
            $changes['danger_category'] = [
                'label' => $this->getReadableFieldLabel('danger_category'),
                'old'   => $this->getReadableFieldValue('danger_category', $oldCategory, $this->oldcopy),
                'new'   => $this->getReadableFieldValue('danger_category', $this->danger_category, $this)
            ];
        }

        return $changes;
    }

    /**
     * Write information of trigger description
     *
     * @return string Description to display in actioncomm->note_private
     */
    public function getTriggerDescription(): string
    {
        global $conf, $langs;

        require_once DOL_DOCUMENT_ROOT . '/user/class/user.class.php';

        $userEmployer = new User($this->db);
        $userVictim   = $this->getUserVictim();

        $userEmployer->fetch($this->fk_user_employer);

        //1 : Accident in DU / GP, 2 : Accident in society, 3 : Accident in another location
        $accidentLocation = $langs->trans('NoData');
        switch ($this->external_accident) {
            case 1:
                if (!empty($this->fk_standard)) {
                    require_once __DIR__ . '/digiriskstandard.class.php';
                    $digiriskStandard = new DigiriskStandard($this->db);
                    $digiriskStandard->fetch($this->fk_standard);
                    $accidentLocation = $digiriskStandard->ref . " - " . getDolGlobalString('MAIN_INFO_SOCIETE_NOM');
                } else if (!empty($this->fk_element)) {
                    require_once __DIR__ . '/digiriskelement.class.php';
                    $digiriskElement  = new DigiriskElement($this->db);
                    $digiriskElement->fetch($this->fk_element);
                    $accidentLocation = $digiriskElement->ref . " - " . $digiriskElement->label;
                }
                break;
            case 2:
                require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';
                $society = new Societe($this->db);
                if ($this->fk_soc > 0 && $society->fetch($this->fk_soc) > 0) {
                    $accidentLocation = $society->name;
                }
                break;
            case 3:
                if (dol_strlen($this->accident_location) > 0) {
                    $accidentLocation = $this->accident_location;
                }
                break;
        }

        $ret  = parent::getTriggerDescription();
        $ret .= $userVictim->id > 0 ? $langs->trans('UserVictim') . ' : ' . $userVictim->firstname . $userVictim->lastname . '<br>' : '';
        $ret .= $langs->trans('UserEmployer') . ' : ' . $userEmployer->firstname . $userEmployer->lastname . '<br>';
        $ret .= $langs->trans('AccidentLocation') . ' : ' . $accidentLocation  . '<br>';
        $ret .= $langs->trans('AccidentType') . ' : ' . ($this->accident_type ? $langs->trans('CommutingAccident') : $langs->trans('WorkAccidentStatement')) . '<br>';
        $ret .= isset($this->fields['danger_category']['arrayofkeyval'][$this->danger_category]) ? $langs->trans('AccidentDangerCategory') . ' : ' . $this->fields['danger_category']['arrayofkeyval'][$this->danger_category] . '<br>' : '';
        $ret .= (dol_strlen($this->accident_date) > 0 ? $langs->trans('AccidentDate') . ' : ' . dol_print_date($this->accident_date, 'dayhoursec') . '<br>' : '');

        return $ret;
    }

    /**
     * Return banner tab content.
     * @return array
     * @throws Exception
     */
    public function getBannerTabContent() : array
    {
        global $langs;

        // Without a loaded accident there is no work stop line to read, and fetchFromParent() only accepts an int id
        if (empty($this->id)) {
            return [$langs->trans('RegisterAccident') . '<br>', []];
        }

        $workstopLine      = new AccidentWorkStop($this->db);
        $accidentLines     = $workstopLine->fetchFromParent($this->id);
        $totalWorkStopDays = 0;

        if (!empty($accidentLines) && $accidentLines > 0) {
            foreach ($accidentLines as $accidentLine) {
                if ($accidentLine->status > 0) {
                    $totalWorkStopDays += $accidentLine->workstop_days;
                }
            }
            $moreHtmlRef      = $langs->trans('TotalWorkStopDays') . ' : ' . $totalWorkStopDays;
            $lastaccidentline = end($accidentLines);
            if ($this->status == Accident::STATUS_LOCKED) {
                $moreHtmlRef     .= '<br>' . $langs->trans('ReturnWorkDate') . ' : ' . dol_print_date($lastaccidentline->date_end_workstop, 'dayhour');
            }
        } else {
            $moreHtmlRef = $langs->trans('RegisterAccident');
        }
        $moreHtmlRef .= '<br>';
        $moreParams = [];

        return [$moreHtmlRef, $moreParams];
    }
}

/**
 *	Class to manage accident workstop.
 *  Saved into database table llx_digiriskdolibarr_accident_workstop
 */
class AccidentWorkStop extends SaturneObject
{
    /**
     * @var string Module name
     */
    public $module = 'digiriskdolibarr';

    /**
     * @var string Element type of object
     */
    public $element = 'accidentworkstop';

    /**
     * @var string Name of table without prefix where object is stored
     */
    public $table_element = 'digiriskdolibarr_accident_workstop';

    /**
     * @var string Name of icon for accidentworkstop
     * Must be a 'fa-xxx' fontawesome code (or 'fa-xxx_fa_color_size')
     * or 'accidentworkstop@digiriskdolibarr' if picto is file 'img/object_accidentworkstop.png'
     */
    public string $picto = 'fontawesome_fa-user-injured_fas_#d35968';

    /**
     * @var array  Array with all fields and their property. Do not use it as a static var. It may be modified by constructor.
     */
    public $fields = [
        'rowid'               => ['type' => 'integer',      'label' => 'TechnicalID',       'enabled' => '1', 'position' => 1,  'notnull' => 1,  'visible' => 0, 'noteditable' => '1', 'index' => 1, 'comment' => "Id"],
        'ref'                 => ['type' => 'varchar(128)', 'label' => 'Ref',               'enabled' => '1', 'position' => 10, 'notnull' => 1,  'visible' => 1, 'noteditable' => '1', 'default' => '(PROV)', 'index' => 1, 'searchall' => 1, 'showoncombobox' => '1', 'comment' => "Reference of object"],
        'entity'              => ['type' => 'integer',      'label' => 'Entity',            'enabled' => '1', 'position' => 30, 'notnull' => 1,  'visible' => 0,],
        'date_creation'       => ['type' => 'datetime',     'label' => 'DateCreation',      'enabled' => '1', 'position' => 40, 'notnull' => 1,  'visible' => 0,],
        'tms'                 => ['type' => 'timestamp',    'label' => 'DateModification',  'enabled' => '1', 'position' => 50, 'notnull' => 0,  'visible' => 0,],
        'status'              => ['type' => 'smallint',     'label' => 'Status',            'enabled' => '1', 'position' => 60, 'notnull' => 0,  'visible' => 0, 'index' => 0,],
        'workstop_days'       => ['type' => 'integer',      'label' => 'WorkStopDays',      'enabled' => '1', 'position' => 70, 'notnull' => 0, 'visible' => -1,],
        'date_start_workstop' => ['type' => 'datetime',     'label' => 'DateStartWorkStop', 'enabled' => '1', 'position' => 80, 'notnull' => 0,  'visible' => 0,],
        'date_end_workstop'   => ['type' => 'datetime',     'label' => 'DateEndWorkStop',   'enabled' => '1', 'position' => 81, 'notnull' => 0,  'visible' => 0,],
        'declaration_link'    => ['type' => 'text',         'label' => 'DeclarationLink',   'enabled' => '1', 'position' => 82, 'notnull' => 0,  'visible' => 0,],
        'fk_accident'         => ['type' => 'integer',      'label' => 'FkAccident',        'enabled' => '1', 'position' => 90, 'notnull' => 1,  'visible' => 0,],
    ];

    public $workstop_days;
    public $date_start_workstop;
    public $date_end_workstop;
    public $declaration_link;
    public $fk_accident;

    /**
     * Constructor
     *
     * @param DoliDB $db Database handler
     */
    public function __construct(DoliDB $db)
    {
        return parent::__construct($db, $this->module, $this->element);
    }

    /*
     * Load object in memory from the database
     *
     * @param  int       $parent_id Id parent object
     * @return array|int            <0 if KO, 0 if not found, >0 if OK
     * @throws Exception
     */
    public function fetchFromParent(int $parent_id)
    {
        $filter = ['customsql' => 'fk_accident =' . $this->db->escape($parent_id) . ' AND t.status >= 0'];

        return $this->fetchAll('', '', 0, 0, $filter);
    }

    /**
     * Write information of trigger description
     *
     * @return string Description to display in actioncomm->note_private
     */
    public function getTriggerDescription(): string
    {
        global $langs;

        $ret  = parent::getTriggerDescription();
        $ret .= $langs->transnoentities('WorkStopDays') . ' : ' . $this->workstop_days . '<br>';
        $ret .= $langs->transnoentities('WorkStopDocument') . ' : ' . (!empty($this->declaration_link) ? $this->declaration_link : 'N/A') . '<br>';
        $ret .= (dol_strlen($this->date_start_workstop) > 0 ? $langs->transnoentities('DateStartWorkStop') . ' : ' . dol_print_date($this->date_start_workstop, 'dayhoursec') . '<br>' : '');
        $ret .= (dol_strlen($this->date_end_workstop) > 0 ? $langs->transnoentities('DateEndWorkStop') . ' : ' . dol_print_date($this->date_end_workstop, 'dayhoursec') . '<br>' : '');

        return $ret;
    }
}

/**
 *	Class to manage accident metadata.
 *  Saved into database table llx_digiriskdolibarr_accident_metadata
 */
class AccidentMetaData extends SaturneObject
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
	 * @var string ID to identify managed object.
	 */
	public $element = 'accidentmetadata';

	/**
	 * @var string Name of table without prefix where object is stored. This is also the key used for extrafields management.
	 */
	public $table_element = 'digiriskdolibarr_accidentmetadata';

	/**
	 * @var int  Does this object support multicompany module ?
	 * 0=No test on entity, 1=Test with field entity, 'field@table'=Test with link by field@table
	 */
	public $ismultientitymanaged = 1;

	/**
	 * @var string String with name of icon for digiriskelement. Must be the part after the 'object_' into object_digiriskelement.png
	 */
	public string $picto = 'fontawesome_fa-user-injured_fas_#d35968';


	/**
	 * @var array  Array with all fields and their property. Do not use it as a static var. It may be modified by constructor.
	 */
	public $fields = [
		'rowid'                                => ['type' => 'integer',      'label' => 'TechnicalID',                      'enabled' => '1', 'position' => 1,   'notnull' => 1,  'visible' => 0, 'noteditable' => '1', 'index' => 1, 'comment' => "Id"],
		'entity'                               => ['type' => 'integer',      'label' => 'Entity',                           'enabled' => '1', 'position' => 10,  'notnull' => 1,  'visible' => 0,],
		'date_creation'                        => ['type' => 'datetime',     'label' => 'DateCreation',                     'enabled' => '1', 'position' => 20,  'notnull' => 1,  'visible' => 0,],
		'tms'                                  => ['type' => 'timestamp',    'label' => 'DateModification',                 'enabled' => '1', 'position' => 30,  'notnull' => 0,  'visible' => 0,],
		'status'                               => ['type' => 'smallint',     'label' => 'Status',                           'enabled' => '1', 'position' => 40,  'notnull' => 0,  'visible' => 1, 'index' => 0,],
		'relative_location'                    => ['type' => 'varchar(255)', 'label' => 'RelativeLocation',                 'enabled' => '1', 'position' => 50,  'notnull' => -1, 'visible' => 1,],
		'victim_activity'                      => ['type' => 'html',         'label' => 'VictimActivity',                   'enabled' => '1', 'position' => 60,  'notnull' => -1, 'visible' => 1,],
		'accident_nature'                      => ['type' => 'html',         'label' => 'AccidentNature',                   'enabled' => '1', 'position' => 70,  'notnull' => -1, 'visible' => 1,],
		'accident_object'                      => ['type' => 'html',         'label' => 'AccidentObject',                   'enabled' => '1', 'position' => 80,  'notnull' => -1, 'visible' => 1,],
		'accident_nature_doubt'                => ['type' => 'html',         'label' => 'AccidentNatureDoubt',              'enabled' => '1', 'position' => 90,  'notnull' => -1, 'visible' => 1,],
		'accident_nature_doubt_link'           => ['type' => 'url',          'label' => 'AccidentNatureDoubtLink',          'enabled' => '1', 'position' => 100, 'notnull' => -1, 'visible' => 1,],
		'victim_transported_to'                => ['type' => 'text',         'label' => 'VictimTransportedTo',              'enabled' => '1', 'position' => 110, 'notnull' => -1, 'visible' => 1,],
		'collateral_victim'                    => ['type' => 'boolean',      'label' => 'CollateralVictim',                 'enabled' => '1', 'position' => 120, 'notnull' => -1, 'visible' => 1,],
		'workhours_morning_date_start'         => ['type' => 'datetime',     'label' => 'WorkHoursMorningDateStart',        'enabled' => '1', 'position' => 130, 'notnull' => -1, 'visible' => 1,],
		'workhours_morning_date_end'           => ['type' => 'datetime',     'label' => 'WorkHoursMorningDateEnd',          'enabled' => '1', 'position' => 131, 'notnull' => -1, 'visible' => 1,],
		'workhours_afternoon_date_start'       => ['type' => 'datetime',     'label' => 'WorkHoursAfternoonDateStart',      'enabled' => '1', 'position' => 132, 'notnull' => -1, 'visible' => 1,],
		'workhours_afternoon_date_end'         => ['type' => 'datetime',     'label' => 'WorkHoursAfternoonDateEnd',        'enabled' => '1', 'position' => 133, 'notnull' => -1, 'visible' => 1,],
		'accident_noticed'                     => ['type' => 'text',         'label' => 'AccidentNoticed',                  'enabled' => '1', 'position' => 140, 'notnull' => -1, 'visible' => 1,],
		'accident_notice_date'                 => ['type' => 'datetime',     'label' => 'AccidentNoticeDate',               'enabled' => '1', 'position' => 150, 'notnull' => -1, 'visible' => 1,],
		'accident_notice_by'                   => ['type' => 'text',         'label' => 'AccidentNoticeBy',                 'enabled' => '1', 'position' => 160, 'notnull' => -1, 'visible' => 1,],
		'accident_described_by_victim'         => ['type' => 'boolean',      'label' => 'AccidentDescribedByVictim',        'enabled' => '1', 'position' => 170, 'notnull' => -1, 'visible' => 1,],
		'registered_in_accident_register'      => ['type' => 'boolean',      'label' => 'RegisteredInAccidentRegister',     'enabled' => '1', 'position' => 180, 'notnull' => -1, 'visible' => 1,],
		'register_date'                        => ['type' => 'datetime',     'label' => 'RegisterDate',                     'enabled' => '1', 'position' => 190, 'notnull' => -1, 'visible' => 1,],
		'register_number'                      => ['type' => 'varchar(255)', 'label' => 'RegisterNumber',                   'enabled' => '1', 'position' => 200, 'notnull' => -1, 'visible' => 1,],
		'consequence'                          => ['type' => 'text',         'label' => 'Consequence',                      'enabled' => '1', 'position' => 210, 'notnull' => -1, 'visible' => 1,],
		'police_report'                        => ['type' => 'boolean',      'label' => 'PoliceReport',                     'enabled' => '1', 'position' => 220, 'notnull' => -1, 'visible' => 1,],
		'police_report_by'                     => ['type' => 'text',         'label' => 'PoliceReportBy',                   'enabled' => '1', 'position' => 230, 'notnull' => -1, 'visible' => 1,],
		'first_person_noticed_is_witness'      => ['type' => 'text',         'label' => 'FirstPersonNoticedIsWitness',      'enabled' => '1', 'position' => 240, 'notnull' => -1, 'visible' => 1,],
		'thirdparty_responsibility'            => ['type' => 'boolean',      'label' => 'ThirdPartyResponsability',         'enabled' => '1', 'position' => 250, 'notnull' => -1, 'visible' => 1,],
		'accident_investigation'               => ['type' => 'boolean',      'label' => 'AccidentInvestigation',            'enabled' => '1', 'position' => 260, 'notnull' => -1, 'visible' => 1,],
		'accident_investigation_link'          => ['type' => 'url',          'label' => 'AccidentInvestigationLink',        'enabled' => '1', 'position' => 270, 'notnull' => -1, 'visible' => 1,],
		'cerfa_link'                           => ['type' => 'url',          'label' => 'CerfaLink',                        'enabled' => '1', 'position' => 280, 'notnull' => -1, 'visible' => 1,],
		'json'                                 => ['type' => 'text',         'label' => 'Json',                             'enabled' => '1', 'position' => 290, 'notnull' => -1, 'visible' => 1,],
		'fk_user_witness'                      => ['type' => 'integer',      'label' => 'FirstPersonNoticedIsWitness',      'enabled' => '1', 'position' => 241, 'notnull' => -1, 'visible' => 1,],
		'fk_soc_responsible'                   => ['type' => 'integer',      'label' => 'FkSocResponsible',                 'enabled' => '1', 'position' => 251, 'notnull' => -1, 'visible' => 1,],
		'fk_soc_responsible_insurance_society' => ['type' => 'integer',      'label' => 'FkSocResponsibleInsuranceSociety', 'enabled' => '1', 'position' => 252, 'notnull' => -1, 'visible' => 1,],
		'fk_accident'                          => ['type' => 'integer',      'label' => 'FkAccident',                       'enabled' => '1', 'position' => 330, 'notnull' => -1, 'visible' => -2,],
	];

	public $rowid;
	public $entity;
	public $date_creation;
	public $tms;
	public $status;
	public $relative_location;
	public $victim_activity;
	public $accident_nature;
	public $accident_object;
	public $accident_nature_doubt;
	public $accident_nature_doubt_link;
	public $victim_transported_to;
	public $collateral_victim;
	public $workhours_morning_date_start;
	public $workhours_morning_date_end;
	public $workhours_afternoon_date_start;
	public $workhours_afternoon_date_end;
	public $accident_noticed;
	public $accident_notice_date;
	public $accident_notice_by;
	public $accident_described_by_victim;
	public $registered_in_accident_register;
	public $register_date;
	public $register_number;
	public $consequence;
	public $police_report;
	public $police_report_by;
	public $first_person_noticed_is_witness;
	public $thirdparty_responsibility;
	public $accident_investigation;
	public $accident_investigation_link;
	public $cerfa_link;
	public $json;
	public $fk_user_witness;
	public $fk_soc_responsible;
	public $fk_soc_responsible_insurance_society;
	public $fk_accident;

	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct(DoliDB $db)
	{
		return parent::__construct($db, $this->module, $this->element);
	}

    /**
     * Get the choices of the lists of the form, "-1" being saved when nothing is chosen
     *
     * @return array<string, array<int, string>> Translation keys by value, for each field
     */
    public static function getChoices(): array
    {
        return [
            'accident_noticed'                => [1 => 'Found', 2 => 'Known'],
            'accident_notice_by'              => [1 => 'ByEmployer', 2 => 'ByEmployees'],
            'consequence'                     => [1 => 'WithoutWorkStop', 2 => 'WithWorkStop', 3 => 'Fatal'],
            'first_person_noticed_is_witness' => [1 => 'Witness', 2 => 'FirstPersonNoticed']
        ];
    }

    /**
     * Get the fields whose value differs from the one of oldcopy
     *
     * A list left empty is saved as -1, empty or null: going from one to the other changes nothing for the user
     *
     * @return array<string, array{label: string, old: string, new: string}> Changes by field
     */
    public function getChangedFields(): array
    {
        $listFields = array_merge(array_keys(self::getChoices()), ['relative_location', 'fk_user_witness', 'fk_soc_responsible', 'fk_soc_responsible_insurance_society']);

        return array_filter(parent::getChangedFields(), function (array $change, string $field) use ($listFields): bool {
            return !in_array($field, $listFields, true) || $change['old'] !== $change['new'];
        }, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Get the value of a field as a user reads it, in plain text
     *
     * @param  string $field  Name of the field
     * @param  mixed  $value  Value of the field
     * @param  object $source Object the value comes from: this one, or the one of oldcopy
     * @return string         Readable value, empty when the field has none
     */
    protected function getReadableFieldValue(string $field, $value, object $source): string
    {
        global $langs;

        $emptyValue = $langs->transnoentities('EmptyFieldValue');
        $choices    = self::getChoices();
        if (isset($choices[$field])) {
            return isset($choices[$field][(int) $value]) ? $langs->transnoentities($choices[$field][(int) $value]) : $emptyValue;
        }

        switch ($field) {
            case 'relative_location':
                return empty($value) || $value == '-1' ? $emptyValue : $langs->transnoentities($value);
            case 'workhours_morning_date_start':
            case 'workhours_morning_date_end':
            case 'workhours_afternoon_date_start':
            case 'workhours_afternoon_date_end':
                // Only the hour is asked, the day saved with it means nothing
                return empty($value) ? $emptyValue : dol_print_date($value, 'hour', 'tzuser');
            case 'fk_user_witness':
                $witness = new User($this->db);

                return $value > 0 && $witness->fetch((int) $value) > 0 ? $witness->getFullName($langs) : $emptyValue;
            case 'fk_soc_responsible':
            case 'fk_soc_responsible_insurance_society':
                $thirdParty = new Societe($this->db);

                return $value > 0 && $thirdParty->fetch((int) $value) > 0 ? (string) $thirdParty->name : $emptyValue;
        }

        return parent::getReadableFieldValue($field, $value, $source);
    }
}

/**
 *	Class to manage accident lesion.
 *  Saved into database table llx_digiriskdolibarr_accident_lesion
 */
class AccidentLesion extends SaturneObject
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
	public $element = 'accidentlesion';

	/**
	 * @var string Name of table without prefix where object is stored
	 */
	public $table_element = 'digiriskdolibarr_accident_lesion';

    /**
     * @var int  Does object support extrafields ? 0=No, 1=Yes
     */
    public $isextrafieldmanaged = 0;

	/**
	 * @var string String with name of icon for digiriskelement. Must be the part after the 'object_' into object_digiriskelement.png
	 */
	public string $picto = 'fontawesome_fa-user-injured_fas_#d35968';

    const STATUS_DELETED   = -1;

    /**
	 * @var array  Array with all fields and their property. Do not use it as a static var. It may be modified by constructor.
	 */
	public $fields = [
		'rowid'               => ['type' => 'integer',      'label' => 'TechnicalID',       'enabled' => '1',  'position' => 1,  'notnull' => 1,  'visible' => 0, 'noteditable' => '1', 'index' => 1, 'comment' => "Id"],
		'ref'                 => ['type' => 'varchar(128)', 'label' => 'Ref',                'enabled' => '1', 'position' => 10, 'notnull' => 1,  'visible' => 1, 'noteditable' => '1', 'default' => '(PROV)', 'index' => 1, 'searchall' => 1, 'showoncombobox' => '1', 'comment' => "Reference of object"],
		'entity'              => ['type' => 'integer',      'label' => 'Entity',             'enabled' => '1', 'position' => 30, 'notnull' => 1,  'visible' => 0,],
		'date_creation'       => ['type' => 'datetime',     'label' => 'DateCreation',       'enabled' => '1', 'position' => 40, 'notnull' => 1,  'visible' => 0,],
		'tms'                 => ['type' => 'timestamp',    'label' => 'DateModification',   'enabled' => '1', 'position' => 50, 'notnull' => 0,  'visible' => 0,],
		'lesion_localization' => ['type' => 'text',         'label' => 'LesionLocalization', 'enabled' => '1', 'position' => 60, 'notnull' => -1, 'visible' => 1,],
		'lesion_nature'       => ['type' => 'text',         'label' => 'LesionNature',       'enabled' => '1', 'position' => 70, 'notnull' => -1, 'visible' => 1,],
		'fk_accident'         => ['type' => 'integer',      'label' => 'FkAccident',         'enabled' => '1', 'position' => 80, 'notnull' => 1,  'visible' => 0,],
	];

	public $rowid;
	public $ref;
	public $entity;
	public $date_creation;
	public $tms;
	public $lesion_localization;
	public $lesion_nature;
	public $fk_accident;

	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct(DoliDB $db)
	{
		return parent::__construct($db, $this->module, $this->element);
	}

    /**
     * Write information of trigger description
     *
     * @return string Description to display in actioncomm->note_private
     */
    public function getTriggerDescription(): string
    {
        global $langs;

        $ret  = parent::getTriggerDescription();
        $ret .= $langs->transnoentities('LesionLocalization') . ' : ' . $this->lesion_localization . '<br>';
        $ret .= $langs->transnoentities('LesionNature') . ' : ' . $this->lesion_nature . '<br>';

        return $ret;
    }
}
