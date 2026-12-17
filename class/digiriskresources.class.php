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
 * \file        class/digiriskresources.class.php
 * \ingroup     digiriskdolibarr
 * \brief       This file is a CRUD class file for DigiriskResources (Create/Read/Update/Delete)
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';


// Load Saturne libraries.
dol_include_once('/saturne/class/saturneobject.class.php');


/**
 * Class for DigiriskResources
 */
class DigiriskResources extends SaturneObject
{
	/**
	 * @var string Module name.
	 */
	public $module = 'digiriskdolibarr';

	/**
	 * @var string Element type of object.
	 */
	public $element = 'digiriskresources';

	/**
	 * @var string Name of table without prefix where object is stored. This is also the key used for extrafields management.
	 */
	public $table_element = 'digiriskdolibarr_digiriskresources';

	/**
	 * @var int Does this object support multicompany module ?
	 * 0 = No test on entity, 1 = Test with field entity, 'field@table' = Test with link by field@table.
	 */
	public $ismultientitymanaged = 1;

	/**
	 * @var string String with name of icon for digiriskresources. Must be the part after the 'object_' into object_digiriskresources.png
	 */
	public string $picto = 'digiriskresources@digiriskdolibarr';

	/**
	 * @var array  Array with all fields and their property. Do not use it as a static var. It may be modified by constructor.
	 */
	public $fields = array(
		'rowid'         => array('type' => 'integer', 'label' => 'TechnicalID', 'enabled' => '1', 'position' => 1, 'notnull' => 1, 'visible' => 0, 'noteditable' => '1', 'index' => 1, 'comment' => "Id"),
		'ref'           => array('type' => 'varchar(128)', 'label' => 'Ref', 'enabled' => '1', 'position' => 10, 'notnull' => 1, 'visible' => 1, 'comment' => "ref for the object"),
		'ref_ext'       => array('type' => 'varchar(128)', 'label' => 'RefExt', 'enabled' => '1', 'position' => 20, 'notnull' => 0, 'visible' => 4, 'index' => 1,),
		'entity'        => array('type' => 'integer', 'label' => 'Entity', 'enabled' => '1', 'position' => 30, 'notnull' => 1, 'visible' => -1,),
		'date_creation' => array('type' => 'datetime', 'label' => 'DateCreation', 'enabled' => '1', 'position' => 40, 'notnull' => 1, 'visible' => -2,),
		'tms'           => array('type' => 'timestamp', 'label' => 'DateModification', 'enabled' => '1', 'position' => 50, 'notnull' => 0, 'visible' => -2,),
		'status'        => array('type' => 'smallint', 'label' => 'Status', 'enabled' => '1', 'position' => 60, 'notnull' => 0, 'visible' => -1,),
		'element_type'  => array('type' => 'varchar(50)', 'label' => 'ElementType', 'enabled' => '1', 'position' => 70, 'notnull' => 0, 'visible' => -1,),
		'element_id'    => array('type' => 'integer', 'label' => 'ElementID', 'enabled' => '1', 'position' => 80, 'notnull' => 1, 'visible' => -1,),
		'fk_user_creat' => array('type' => 'integer:User:user/class/user.class.php', 'label' => 'UserAuthor', 'enabled' => '1', 'position' => 90, 'notnull' => 1, 'visible' => -2, 'foreignkey' => 'user.rowid',),
		'object_type'   => array('type' => 'varchar(50)', 'label' => 'ObjectType', 'enabled' => '1', 'position' => 70, 'notnull' => 0, 'visible' => -1,),
		'object_id'     => array('type' => 'integer', 'label' => 'ObjectID', 'enabled' => '1', 'position' => 80, 'notnull' => 0, 'visible' => -1,),
	);

	public $rowid;
	public $ref;
	public $ref_ext;
	public $entity;
	public $date_creation;
	public $tms;
	public $status;
	public $element_type;
	public $element_id;

	/**
	 * @var string|null Type of the object the resource is linked to (digiriskelement, preventionplan...)
	 */
	public $object_type;

	/**
	 * @var int|null ID of the object the resource is linked to
	 */
	public $object_id;

	public $fk_user_creat;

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
	 * Set resources in database
	 *
	 * @param DoliDB $db
	 * @param $user_creat
	 * @param string $ref name of resource
	 * @param string $element_type type of resource
	 * @param array $element_id Id of resource
	 * @param int $entity
	 * @param string $object_type
	 * @param int $object_id
	 * @param int $noupdate
	 * @return int
	 * @throws Exception
	 */
	public function setDigiriskResources($db, $user_creat, $ref, $element_type, $element_id, $entity = 1, $object_type = '', $object_id = 0, $noupdate = 0)
	{
		global $conf;
		$now = dol_now();
		// Clean parameters
		$ref = trim($ref);

		// Check parameters
		if (empty($ref)) {
			dol_print_error($db, "Error: Call to function dolibarr_set_const with wrong parameters", LOG_ERR);
			return -1;
		}
		//dol_syslog("dolibarr_set_const name=$name, value=$value type=$type, visible=$visible, note=$note entity=$entity");

		$db->begin();
		$resql = '';
		if (!$noupdate) {
			// Change status previous ressources at 0
			$sql = "UPDATE " . MAIN_DB_PREFIX . "digiriskdolibarr_digiriskresources";
			$sql .= " SET status = 0";
			$sql .= " WHERE ref = " . $db->encrypt($ref);
			if ($entity >= 0) $sql .= " AND entity = " . $entity;
			$sql .= " AND element_type = " . $db->encrypt($element_type);
			$sql .= " AND object_type = " . $db->encrypt($object_type);
			$sql .= " AND object_id = " . $object_id;
			dol_syslog("admin.lib::setDigiriskResources", LOG_DEBUG);
			$resql = $db->query($sql);
		}

		if (strcmp($element_type, '') && !empty($element_id))    // true if different. Must work for $value='0' or $value=0
		{
			$sql = "INSERT INTO " . MAIN_DB_PREFIX . "digiriskdolibarr_digiriskresources(ref, fk_user_creat, date_creation, tms, element_type, element_id, status, entity, object_type, object_id)";
			$sql .= " VALUES ";
			foreach ($element_id as $id) {
				$sql .= "(" . $db->encrypt($ref);
				$sql .= ", " . $user_creat;
				$sql .= ", " . $db->encrypt($this->db->idate($now));
				$sql .= ", " . $db->encrypt($this->db->idate($now));
				$sql .= ", " . $db->encrypt($element_type);
				$sql .= ", " . $id;
				$sql .= ", 1";
				$sql .= ", " . $entity;
				$sql .=  ", '" . $object_type . "'";
				$sql .=  ", " . $object_id. "),";
			}
			$sql = substr($sql, 0, -1);
			//print "sql".$value."-".pg_escape_string($value)."-".$sql;exit;
			//print "xx".$db->escape($value);
			dol_syslog("admin.lib::dolibarr_set_resources", LOG_DEBUG);
			$resql = $db->query($sql);
		}

		if ($resql) {
			$db->commit();
			$conf->global->ref = $ref;
			return 1;
		} else {
			$this->error = $db->lasterror();
			$db->rollback();
			return -1;
		}

	}

	/**
	 * Fetch resource in database
	 *
	 * @param string $ref name of resource
	 * @return int
	 * @throws Exception
	 */
	public function fetchDigiriskResource($ref)
	{
		global $langs;
		$allLinks = $this->fetchDigiriskResources();

		if(!empty($allLinks[$ref])) {
			return array_shift($allLinks[$ref]->id);
		}
		return $langs->trans('NoLabourInspectorAssigned');
	}

	/**
	 * Fetch resources in database with parent object
	 *
	 * @param string $ref name of resource
	 * @param $object
	 * @return array|int|Contact|Societe|User
	 */
	public function fetchResourcesFromObject($ref, $object)
	{
		$sql = 'SELECT '.$this->getFieldList();
		$sql .= ' FROM '.MAIN_DB_PREFIX.$this->table_element;
		if (dol_strlen($ref)) {
			$sql .= ' WHERE ref = '. "'" . $ref . "'";
		} else {
			$sql .= ' WHERE 1 = 1';
		}
		$sql .= ' AND object_type = '. "'" . $object->element . "'";
		$sql .= ' AND object_id = '.$object->id;
		$sql .= ' AND status = 1';
		if (isset($this->ismultientitymanaged) && $this->ismultientitymanaged == 1) $sql .= ' AND entity IN ('.getEntity($this->table_element).')';

		$res = $this->db->query($sql);

		if ($res) {
			$num = $this->db->num_rows($res);
			if ($num > 1) {
				$i = 0;
				$limit = 100;
				$records = array();
				while ($i < ($limit ? min($limit, $num) : $num)) {
					$obj = $this->db->fetch_object($res);

					$record = new self($this->db);
					$record->setVarsFromFetchObj($obj);

					$resourcetmp = '';
					if ($record->element_type == 'user') {
						$resourcetmp = new User($this->db);
					} elseif ($record->element_type == 'socpeople') {
						$resourcetmp = new Contact($this->db);
					} elseif ($record->element_type == 'societe') {
						$resourcetmp = new Societe($this->db);
					}

					$resourcetmp->fetch($record->element_id);

					$records[$record->ref][$record->id] = $resourcetmp;

					$i++;
				}
				$this->db->free($res);

				return $records;
			} else {
				$obj = $this->db->fetch_object($res);
				if ($obj) {
					$this->setVarsFromFetchObj($obj);

					// Retreive all extrafield
					// fetch optionals attributes and labels
					$this->fetch_optionals();

					$resourcetmp = '';
					if ($this->element_type == 'user') {
						$resourcetmp = new User($this->db);
					} elseif ($this->element_type == 'socpeople') {
						$resourcetmp = new Contact($this->db);
					} elseif ($this->element_type == 'societe') {
						$resourcetmp = new Societe($this->db);
					}
					$resourcetmp->fetch($this->element_id);

					return $resourcetmp;
				} else {
					return 0;
				}
			}

		}
		else {
			$this->error = $this->db->lasterror();
			$this->errors[] = $this->error;
			return -1;
		}
	}

    /**
     * Fetch the single resource linked to an object, as an object.
     *
     * fetchResourcesFromObject() rend l'objet resolu pour une seule ligne, un tableau a deux
     * niveaux pour plusieurs, l'entier 0 quand il n'y en a aucune et -1 sur erreur : tout
     * appelant qui dereference son retour part en erreur fatale des que la ressource n'est pas
     * renseignee. Cette methode rend toujours un objet ou null.
     *
     * @param  string       $ref    Resource reference (ExtSociety, LabourInspector, ...)
     * @param  CommonObject $object Linked object
     * @return object|null          Resolved resource, null when there is none
     */
    public function fetchSingleResourceFromObject(string $ref, $object)
    {
        $resource = $this->fetchResourcesFromObject($ref, $object);

        if (is_array($resource)) {
            // Le tableau est indexe par reference puis par identifiant de ressource
            $resourcesForRef = $resource[$ref] ?? reset($resource);
            $resource        = is_array($resourcesForRef) ? reset($resourcesForRef) : $resourcesForRef;
        }

        return is_object($resource) ? $resource : null;
    }

    /**
     * Fetch the identifiers linked to an object for one resource reference.
     *
     * fetchResourcesFromObject() renvoie tantot un objet, tantot un tableau, tantot un entier
     * selon le nombre de lignes : cette methode rend toujours une liste d'identifiants.
     *
     * @param  string $ref        Resource reference (PreventionOfficer, ...)
     * @param  string $objectType Linked object type (digiriskelement, ...)
     * @param  int    $objectId   Linked object ID
     * @return int[]              Element IDs, empty if none
     */
    public function fetchResourcesIdsFromObject(string $ref, string $objectType, int $objectId): array
    {
        $sql  = 'SELECT element_id FROM ' . MAIN_DB_PREFIX . $this->table_element;
        $sql .= " WHERE ref = '" . $this->db->escape($ref) . "'";
        $sql .= " AND object_type = '" . $this->db->escape($objectType) . "'";
        $sql .= ' AND object_id = ' . $objectId;
        $sql .= ' AND status = 1';
        $sql .= ' AND entity IN (' . getEntity($this->table_element) . ')';

        $resql = $this->db->query($sql);
        if (!$resql) {
            $this->error    = $this->db->lasterror();
            $this->errors[] = $this->error;
            return [];
        }

        $ids = [];
        while ($obj = $this->db->fetch_object($resql)) {
            $ids[] = (int) $obj->element_id;
        }
        $this->db->free($resql);

        return $ids;
    }

    /**
     * Fetch all the resources linked to an object, grouped by resource reference.
     *
     * fetchResourcesFromObject('', $object) ne rend le tableau par reference que s'il y a plus
     * d'une ligne : l'objet seul pour une ligne, l'entier 0 pour aucune. Un appelant qui lit
     * $resources['ExtSociety'] part alors en erreur fatale (clonage d'un plan de prevention a une
     * seule ressource) ou perd la ressource sans bruit. Cette methode rend toujours la meme forme.
     *
     * @param  CommonObject $object Linked object
     * @return array<string, array<int, CommonObject>> Resources indexed by reference then by resource ID, empty if none
     */
    public function fetchAllResourcesFromObject(CommonObject $object): array
    {
        require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';
        require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';
        require_once DOL_DOCUMENT_ROOT . '/user/class/user.class.php';

        $resourceClasses = [
            'user'      => 'User',
            'socpeople' => 'Contact',
            'societe'   => 'Societe',
        ];

        $sql  = 'SELECT rowid, ref, element_type, element_id FROM ' . MAIN_DB_PREFIX . $this->table_element;
        $sql .= " WHERE object_type = '" . $this->db->escape($object->element) . "'";
        $sql .= ' AND object_id = ' . ((int) $object->id);
        $sql .= ' AND status = 1';
        $sql .= ' AND entity IN (' . getEntity($this->table_element) . ')';
        $sql .= ' ORDER BY rowid ASC';

        $resql = $this->db->query($sql);
        if (!$resql) {
            $this->error    = $this->db->lasterror();
            $this->errors[] = $this->error;
            return [];
        }

        $resources = [];
        while ($obj = $this->db->fetch_object($resql)) {
            if (!isset($resourceClasses[$obj->element_type])) {
                continue;
            }

            $resource = new $resourceClasses[$obj->element_type]($this->db);
            // Une ressource dont le tiers, le contact ou l'utilisateur a ete supprime est ignoree
            if ($resource->fetch((int) $obj->element_id) > 0) {
                $resources[$obj->ref][(int) $obj->rowid] = $resource;
            }
        }
        $this->db->free($resql);

        return $resources;
    }

	/**
	 * Fetch all resources in database
	 *
	 * @return array
	 * @throws Exception
	 */
	public function fetchDigiriskResources()
	{
		$resources = new DigiriskResources($this->db);

		$links = $resources->fetchAll('', '', 0,0,['customsql' => ' status = 1']);

		$allLinks = array();
		if (!empty ($links) && $links > 0) {
			foreach ($links as $link) {
				if (isset($allLinks[$link->ref]) && $allLinks[$link->ref]->ref == $link->ref) {
					array_push($allLinks[$link->ref]->id, $link->element_id);
				} else {
					$allLinks[$link->ref] = new stdClass();
					$allLinks[$link->ref]->id[] = $link->element_id;
					$allLinks[$link->ref]->type = $link->element_type;
					$allLinks[$link->ref]->ref = $link->ref;
				}
			}
		}

		return $allLinks;
	}

    /**
     * Staff representative bodies a company can have, in display order: code => translation key of its name
     *
     * The code names the data of the body: the constant DIGIRISKDOLIBARR_<code>_ELECTION_DATE and the
     * resources Titulars<code> and Alternates<code>. The staff delegates (DP) come last: the ESC replaced
     * them in 2020, they stay for the companies that filled them in before
     *
     * @return array<string, string>
     */
    public static function getStaffRepresentativeBodies(): array
    {
        return [
            'CSE'   => 'ESC',
            'CHSCT' => 'CHSCT',
            'F3SCT' => 'F3SCT',
            'DP'    => 'StaffRepresentatives',
        ];
    }

    /**
     * Staff representative bodies chosen in the social setup, in display order: code => translation key of its name
     *
     * Until the setup is saved: the ESC, plus the staff delegates of a company that filled them in, so
     * that nothing entered before the choice existed disappears from the pages and the documents
     *
     * @return array<string, string>
     * @throws Exception
     */
    public function getActiveStaffRepresentativeBodies(): array
    {
        $setting = getDolGlobalString('DIGIRISKDOLIBARR_STAFF_REPRESENTATIVE_BODIES');
        if ($setting !== '') {
            $codes = explode(',', $setting);
        } else {
            $codes    = ['CSE'];
            $allLinks = $this->fetchDigiriskResources();
            if (!in_array(getDolGlobalString('DIGIRISKDOLIBARR_DP_ELECTION_DATE'), ['', '--']) || !empty($allLinks['TitularsDP']->id) || !empty($allLinks['AlternatesDP']->id)) {
                $codes[] = 'DP';
            }
        }

        return array_intersect_key(self::getStaffRepresentativeBodies(), array_flip($codes));
    }

    /**
     * Tell whether the ESC only has a deficiency report: nobody stood for its elections, nobody was elected
     *
     * The report is in force as soon as its date is set. A partial one, for a single college, leaves the
     * members elected by the others: the ESC then keeps its election date and its members
     *
     * @param  array $allLinks Resources of the company (fetchDigiriskResources())
     * @return bool            True when the report replaces the members
     */
    public static function isEscDeficient(array $allLinks): bool
    {
        return getDolGlobalString('DIGIRISKDOLIBARR_CSE_DEFICIENCY_REPORT_DATE') !== '' && empty($allLinks['TitularsCSE']->id[0]) && empty($allLinks['AlternatesCSE']->id[0]);
    }

    /**
     * Check the dates of the ESC elections: the second round and the deficiency report come at least
     * 30 days after the announcement of the election, the time left to the candidates
     *
     * @param  Translate $langs Lang object to use for output
     * @return string[]         One message per date that comes too early
     */
    public static function getEscElectionWarnings(Translate $langs): array
    {
        $announcementDate = getDolGlobalString('DIGIRISKDOLIBARR_CSE_ELECTION_ANNOUNCEMENT_DATE');
        if ($announcementDate === '') {
            return [];
        }

        $warnings     = [];
        $earliestDate = date('Y-m-d', strtotime($announcementDate . ' +30 days'));
        $checkedDates = [
            'DIGIRISKDOLIBARR_CSE_SECOND_ROUND_DATE'      => 'SecondRoundTooEarly',
            'DIGIRISKDOLIBARR_CSE_DEFICIENCY_REPORT_DATE' => 'DeficiencyReportTooEarly',
        ];
        foreach ($checkedDates as $constName => $warning) {
            $checkedDate = getDolGlobalString($constName);
            if ($checkedDate !== '' && $checkedDate < $earliestDate) {
                $warnings[] = $langs->trans($warning, dol_print_date($checkedDate, 'day'), dol_print_date($announcementDate, 'day'), dol_print_date($earliestDate, 'day'));
            }
        }

        return $warnings;
    }

    /**
     * Directory of the deficiency report files, under the documents of the module
     *
     * The first level is the right checked by document.php: informationssharing read
     *
     * @return string Relative path
     */
    public static function getDeficiencyReportDir(): string
    {
        return 'informationssharing/deficiencyreport';
    }

    /**
     * Deficiency report files dropped in the social setup, one per college when needed
     *
     * @return array Files as dol_dir_list() returns them
     */
    public static function getDeficiencyReportFiles(): array
    {
        global $conf;

        require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';

        return dol_dir_list($conf->digiriskdolibarr->multidir_output[$conf->entity] . '/' . self::getDeficiencyReportDir(), 'files', 0, '', '(\.meta|_preview.*\.png)$', 'name');
    }

    /**
     * Load dashboard info digirisk resources
     *
     * @return array
     * @throws Exception
     */
    public function load_dashboard(): array
    {
        global $langs;

        $arraySiretNumber = $this->getSiretNumber();

        $array['widgets'] = [
            'society' => [
                'title'      => $langs->transnoentities('Society'),
                'picto'      => 'fas fa-building',
                'pictoColor' => '#FB4B54',
                'label'      => [$langs->transnoentities('SiretNumber') ?? ''],
                'content'    => [$arraySiretNumber['siretnumber'] ?? 0],
                'widgetName' => $langs->transnoentities('Society')
            ]
        ];

        return $array;
    }

    /**
     * Return the identifier of the security responsible of the establishment.
     *
     * fetchDigiriskResources() only keys the resources that exist: an establishment without a
     * security responsible carries no 'Responsible' entry at all, and the callers read an
     * identifier on that null.
     *
     * @return int User identifier, 0 when no responsible is set
     * @throws Exception
     */
    public function getSecurityResponsibleId(): int
    {
        $allLinks = $this->fetchDigiriskResources();

        return (int) ($allLinks['Responsible']->id[0] ?? 0);
    }

	/**
	 * Get siret number.
	 *
	 * @return array
	 */
	public function getSiretNumber()
	{
		// Siret number
		global $mysoc;

		$array['siretnumber'] = (!empty($mysoc->idprof2) ? $mysoc->idprof2 : 'N/A');
		return $array;
	}
}
