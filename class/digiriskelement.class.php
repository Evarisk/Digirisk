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
 * \file    class/digiriskelement.class.php
 * \ingroup digiriskdolibarr
 * \brief   This file is a CRUD class file for DigiriskElement (Create/Read/Update/Delete).
 */

// Put here all includes required by your class file
require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';

// Load Saturne libraries.
dol_include_once('/saturne/class/saturneobject.class.php');

require_once __DIR__ . '/../lib/digiriskdolibarr_function.lib.php';
require_once __DIR__ . '/riskanalysis/risk.class.php';

/**
 * Class for DigiriskElement.
 */
class DigiriskElement extends SaturneObject
{
    /**
     * @var string Module name.
     */
    public $module = 'digiriskdolibarr';

    /**
     * @var string Element type of object.
     */
    public $element = 'digiriskelement';

    /**
     * @var string String with name of icon for digiriskelement.
     */
    public string $picto = 'fontawesome_fa-network-wired_fas_#d35968';

    /**
     * @var string Name of table without prefix where object is stored. This is also the key used for extrafields management.
     */
    public $table_element = 'digiriskdolibarr_digiriskelement';

    /**
     * @var int Does this object support multicompany module ?
     * 0 = No test on entity, 1 = Test with field entity, 'field@table' = Test with link by field@table.
     */
    public $ismultientitymanaged = 1;

    /**
     * @var int Does object support extrafields ? 0 = No, 1 = Yes.
     */
    public $isextrafieldmanaged = 1;

    /**
     * @var int Does object support category module ? 0 = No, 1 = Yes.
     */
    public int $isCategoryManaged = 0;

    /**
     * The bin itself is a groupment kept out of the active tree by its own status. Do not
     * confuse it with STATUS_TRASHED, which marks the elements that were put inside it.
     */
    public const STATUS_TRASH_ROOT = 0;

    public const STATUS_TRASHED   = -2;
    public const STATUS_DELETED   = -1;
    public const STATUS_VALIDATED = 1;
    public const STATUS_ARCHIVED  = 3;

    /**
     * @var array  Array with all fields and their property. Do not use it as a static var. It may be modified by constructor.
     */
    public $fields = [
        'rowid'            => ['type' => 'integer', 'label' => 'TechnicalID', 'enabled' => '1', 'position' => 1, 'notnull' => 1, 'visible' => 0, 'noteditable' => '1', 'index' => 1, 'comment' => "Id"],
        'ref'              => ['type' => 'varchar(128)', 'label' => 'Ref', 'enabled' => '1', 'position' => 10, 'notnull' => 1, 'visible' => 1, 'noteditable' => '1', 'default' => '(PROV)', 'index' => 1, 'searchall' => 1, 'showoncombobox' => '1', 'comment' => "Reference of object"],
        'ref_ext'          => ['type' => 'varchar(128)', 'label' => 'RefExt', 'enabled' => '1', 'position' => 20, 'notnull' => 0, 'visible' => 0,],
        'entity'           => ['type' => 'integer', 'label' => 'Entity', 'enabled' => '1', 'position' => 30, 'notnull' => 1, 'visible' => -1,],
        'date_creation'    => ['type' => 'datetime', 'label' => 'DateCreation', 'enabled' => '1', 'position' => 40, 'notnull' => 1, 'visible' => -2,],
        'tms'              => ['type' => 'timestamp', 'label' => 'DateModification', 'enabled' => '1', 'position' => 50, 'notnull' => 0, 'visible' => -2,],
        'import_key'       => ['type' => 'integer', 'label' => 'ImportId', 'enabled' => '1', 'position' => 60, 'notnull' => 1, 'visible' => -2,],
        'status'           => ['type' => 'smallint', 'label' => 'Status', 'enabled' => '1', 'position' => 70, 'notnull' => 1, 'default' => 1, 'visible' => 1, 'index' => 1,],
        'label'            => ['type' => 'varchar(255)', 'label' => 'Label', 'enabled' => '1', 'position' => 80, 'notnull' => 1, 'visible' => 1, 'searchall' => 1, 'css' => 'minwidth400', 'showoncombobox' => '1',],
        'description'      => ['type' => 'html', 'label' => 'Description', 'enabled' => '1', 'position' => 90, 'notnull' => 0, 'visible' => 3,],
        'element_type'     => ['type' => 'varchar(50)', 'label' => 'ElementType', 'enabled' => '1', 'position' => 100, 'notnull' => -1, 'visible' => 1,],
        'photo'            => ['type' => 'varchar(255)', 'label' => 'Photo', 'enabled' => '1', 'position' => 105, 'notnull' => -1, 'visible' => -2,],
        'show_in_selector' => ['type' => 'boolean', 'label' => 'ShowInSelectOnPublicTicketInterface', 'enabled' => '1', 'position' => 106, 'notnull' => 1, 'visible' => 1, 'default' => 1,],
        // Share of the company workforce present in the element, NULL while it is not entered
        'people_percentage' => ['type' => 'double(24,8)', 'label' => 'PeoplePercentage', 'enabled' => '1', 'position' => 107, 'notnull' => 0, 'visible' => 0,],
        // Last time the element was reviewed and left unchanged, and who confirmed it (#6154)
        'date_review'      => ['type' => 'datetime', 'label' => 'DigiriskElementReviewDate', 'enabled' => '1', 'position' => 108, 'notnull' => 0, 'visible' => 0,],
        'fk_user_review'   => ['type' => 'integer:User:user/class/user.class.php', 'label' => 'DigiriskElementReviewUser', 'enabled' => '1', 'position' => 109, 'notnull' => 0, 'visible' => 0,],
        'fk_user_creat'    => ['type' => 'integer:User:user/class/user.class.php', 'label' => 'UserAuthor', 'enabled' => '1', 'position' => 110, 'notnull' => 1, 'visible' => -2, 'foreignkey' => 'user.rowid',],
        'fk_user_modif'    => ['type' => 'integer:User:user/class/user.class.php', 'label' => 'UserModif', 'enabled' => '1', 'position' => 120, 'notnull' => -1, 'visible' => -2,],
        'fk_parent'        => ['type' => 'integer', 'label' => 'ParentElement', 'enabled' => '1', 'position' => 130, 'notnull' => 1, 'visible' => 1, 'default' => 0,],
        'fk_standard'      => ['type' => 'integer', 'label' => 'Standard', 'enabled' => '1', 'position' => 140, 'notnull' => 1, 'visible' => 0, 'default' => 1,],
        'ranks'            => ['type' => 'integer', 'label' => 'Order', 'enabled' => '1', 'position' => 150, 'notnull' => 1, 'visible' => 0],
    ];

    public $rowid;
    public $ref;
    public $ref_ext;
    public $entity;
    public $date_creation;
    public $tms;
    public $import_key;
    public $status;
    public $label;
    public $description;
    public $element_type;
    public $photo;
    public $show_in_selector;

    /**
     * @var float|string|null Share of the company workforce present in the element, from 0 to 100
     */
    public $people_percentage;

    /**
     * @var int|string|null Last time the element was reviewed and left unchanged
     */
    public $date_review;

    /**
     * @var int|string|null User who confirmed the last review
     */
    public $fk_user_review;

    public $fk_user_creat;
    public $fk_user_modif;
    public $fk_parent;
    public $fk_standard;
    public $ranks;

    /**
     * @var array<string, int> Number of objects created by the last createFromClone(), by type
     */
    public array $clonedObjects = [];

    /**
     * Constructor.
     *
     * @param DoliDB $db Database handler.
     */
    public function __construct(DoliDB $db)
    {
        parent::__construct($db, $this->module, $this->element);
    }

    /**
     * Create object into database
     *
     * @param  User        $user      User that creates
     * @param  int<0,1>    $noTrigger 0 = launch triggers after, 1 = disable triggers
     * @return int<-1,max>            Return integer 0 < if KO, ID of created object if OK
     */
    public function create(User $user, int $noTrigger = 0): int
    {
        global $conf;
        if (empty($this->ref)) {
            $type           = 'DIGIRISKDOLIBARR_' . dol_strtoupper($this->element_type) . '_ADDON';
            $objectMod = $conf->global->$type;
            $numberingModules = [
                'digiriskelement/' . $this->element_type => $objectMod
            ];
            list($refDigiriskElementMod) = saturne_require_objects_mod($numberingModules, 'digiriskdolibarr');

            $ref = $refDigiriskElementMod->getNextValue($this);
            $this->ref = $ref;
        }
        $this->element     = $this->element_type . '@digiriskdolibarr';
        $this->fk_standard = $conf->global->DIGIRISKDOLIBARR_ACTIVE_STANDARD;
        $this->status      = 1;

        $result = $this->createCommon($user, $noTrigger);
        self::$activeElementsCache = [];

        return $result;
    }

    /**
     * Load ordered flat list of DigiriskElement in memory from the database
     *
     * @param  int   $parentID                 Id parent object
     * @param  array $fetchedDigiriskElements  Preloaded digirisk elements (optional)
     * @param  bool $addCurrentDigiriskElement Add current digirisk element info
     * @return array                           Flat list with depth
     * @throws Exception
     */
    public function fetchDigiriskElementFlat(int $parentID = 0, array $fetchedDigiriskElements = [], string $multiEntityManagement = 'all', bool $addCurrentDigiriskElement = false): array
    {
        $digiriskElements = $fetchedDigiriskElements ?: self::getActiveDigiriskElements($multiEntityManagement);
        if (!is_array($digiriskElements) || empty($digiriskElements)) {
            return [];
        }

        $tree = recurse_tree($parentID, 0, $digiriskElements, $addCurrentDigiriskElement);

        return flatten_tree($tree);
    }

    /**
     * Return the id of the bin of the current entity, 0 when there is none usable
     *
     * The constant is not enough on its own: a failed creation used to leave -1 in it, and a conf
     * cloned from another entity (multicompany) points to a groupment of that other entity.
     *
     * @return int<0, max> Id of the bin, 0 if the constant cannot be trusted
     * @throws Exception
     */
    public function getTrashID(): int
    {
        global $conf;

        $trashID = getDolGlobalInt('DIGIRISKDOLIBARR_DIGIRISKELEMENT_TRASH');
        $trash   = new self($this->db);
        if ($trashID > 0 && $trash->fetch($trashID) > 0 && (int) $trash->entity === (int) $conf->entity) {
            return $trashID;
        }

        if ($trash->fetch(0, '', ' AND t.entity = ' . ((int) $conf->entity) . " AND (t.status = " . self::STATUS_TRASH_ROOT . " OR t.ref = 'GP0')") > 0 && (int) $trash->id > 0) {
            require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
            dolibarr_set_const($this->db, 'DIGIRISKDOLIBARR_DIGIRISKELEMENT_TRASH', (int) $trash->id, 'integer', 0, '', $conf->entity);
            return (int) $trash->id;
        }

        return 0;
    }

    /**
     * Delete object in database
     *
     * @param  User        $user       User that deletes
     * @param  int<0,1>    $noTrigger  0 = launch triggers after, 1 = disable triggers
     * @param  bool        $softDelete Don't delete object
     * @return int<-1,1>               Return integer 0 < if KO, > 0 if OK
     */
    public function delete(User $user, int $noTrigger = 0, bool $softDelete = true): int
    {
        global $langs;

        // Without a usable bin the element would be reparented on a missing id: on an entity whose
        // constant had been left at -1, deleting made it unreachable, out of the tree and out of every list
        $trashID = $this->getTrashID();
        if ($trashID <= 0) {
            $langs->load('digiriskdolibarr@digiriskdolibarr');
            $this->errors[] = $langs->trans('ErrorTrashNotFound');
            dol_syslog(__METHOD__ . ' ' . join(',', $this->errors), LOG_ERR);
            return -1;
        }

        $this->fk_parent = $trashID;
        $this->status    = self::STATUS_TRASHED;

        $result = $this->update($user, true);
        self::$activeElementsCache = [];
        if ($result > 0 && getDolGlobalInt('DIGIRISKDOLIBARR_MAIN_AGENDA_ACTIONAUTO_DIGIRISKELEMENT_DELETE') > 0) {
            $this->call_trigger('DIGIRISKELEMENT_DELETE', $user);
        }

        return $result;
    }

    /**
     * Return the ids of everything the bin of the current entity holds
     *
     * Only the element put in the bin carries STATUS_TRASHED: what was under it keeps its own status, archived
     * elements included, so the content is read from the parents and not from the status.
     *
     * @return array<int, int> Ids indexed by id, without the bin itself
     * @throws Exception
     */
    public function getTrashContentIds(): array
    {
        global $conf;

        $trashID = $this->getTrashID();
        if ($trashID <= 0) {
            return [];
        }

        $sql    = 'SELECT t.rowid, t.fk_parent FROM ' . $this->db->prefix() . $this->table_element . ' AS t';
        $sql   .= ' WHERE t.entity = ' . ((int) $conf->entity) . ' AND t.status <> ' . self::STATUS_DELETED;
        $resql  = $this->db->query($sql);
        if (!$resql) {
            $this->errors[] = $this->db->lasterror();
            return [];
        }

        $childrenByParent = [];
        while ($obj = $this->db->fetch_object($resql)) {
            $childrenByParent[(int) $obj->fk_parent][] = (int) $obj->rowid;
        }
        $this->db->free($resql);

        $contentIds = [];
        $queue      = $childrenByParent[$trashID] ?? [];
        while (!empty($queue)) {
            $elementID = array_shift($queue);
            // A loop of parents in corrupted data must neither hang the page nor catch the bin
            if ($elementID == $trashID || isset($contentIds[$elementID])) {
                continue;
            }
            $contentIds[$elementID] = $elementID;
            $queue                  = array_merge($queue, $childrenByParent[$elementID] ?? []);
        }

        return $contentIds;
    }

    /**
     * Empty the bin of the current entity (#3271)
     *
     * What it holds takes STATUS_DELETED: it leaves the bin for good, and nothing offers to restore it any more. The
     * rows, their risks and their documents stay in place, as for every other deleted object of the module: the audit
     * report lists what was deleted, and a document unique already issued keeps what it was made from.
     *
     * @param  User      $user      User that empties the bin
     * @param  int<0,1>  $noTrigger 0 = launch triggers after, 1 = disable triggers
     * @return int                  Number of deleted elements, < 0 if KO
     * @throws Exception
     */
    public function emptyTrash(User $user, int $noTrigger = 0): int
    {
        global $langs;

        dol_syslog(__METHOD__, LOG_DEBUG);

        if ($this->getTrashID() <= 0) {
            $langs->load('digiriskdolibarr@digiriskdolibarr');
            $this->errors[] = $langs->trans('ErrorTrashNotFound');
            return -1;
        }

        $contentIds = $this->getTrashContentIds();
        if (!empty($this->errors)) {
            return -1;
        }

        $this->db->begin();

        foreach ($contentIds as $elementID) {
            $digiriskElement = new self($this->db);
            $result          = $digiriskElement->fetch($elementID);
            if ($result > 0) {
                // The agenda tells this deletion from the move to the bin
                $digiriskElement->context['emptytrash'] = 1;

                $wasTrashed = (int) $digiriskElement->status === self::STATUS_TRASHED;
                $result     = $digiriskElement->setDeleted($user, $noTrigger);
                // The audit report dates a deletion by tms: an element put in the bin during a period must stay in the
                // report of that period, whenever the bin is emptied
                if ($result > 0 && $wasTrashed) {
                    $sql = 'UPDATE ' . $this->db->prefix() . $this->table_element . " SET tms = '" . $this->db->idate($digiriskElement->tms) . "' WHERE rowid = " . ((int) $elementID);
                    if (!$this->db->query($sql)) {
                        $digiriskElement->errors[] = $this->db->lasterror();
                        $result                    = -1;
                    }
                }
            }
            if ($result <= 0) {
                $this->error  = $digiriskElement->error;
                $this->errors = $digiriskElement->errors;
                $this->db->rollback();
                return -1;
            }
        }

        $this->db->commit();
        self::$activeElementsCache = [];

        return count($contentIds);
    }

    /**
     * Copy an element with its risks, so that only what differs has to be entered (#4583)
     *
     * The card of the source is taken over: description, photos, prevention officers, extrafields, visibility on the
     * public ticket interface. What is measured on the source itself is not: share of the workforce present, evaluators,
     * exposure groups, psychosocial scope, attached documents, archived risks.
     *
     * Everything is created in one transaction, number of created objects in clonedObjects. The copy comes last among
     * the children of its parent, its sub elements keep the order and the label of the source.
     *
     * @param  User                 $user    User that creates
     * @param  int                  $fromID  ID of the element to copy, validated and in the current entity
     * @param  array<string, mixed> $options Options: label (of the copy), fk_parent (groupment receiving it, 0 for the
     *                                       root), children, risks, risksigns, tasks (copy them too)
     * @return int                           ID of the copy if OK, < 0 if KO
     * @throws Exception
     */
    public function createFromClone(User $user, int $fromID, array $options = []): int
    {
        global $conf, $langs;

        dol_syslog(__METHOD__, LOG_DEBUG);

        $langs->load('digiriskdolibarr@digiriskdolibarr');
        $this->clonedObjects = ['digiriskelement' => 0, 'risk' => 0, 'risksign' => 0, 'task' => 0];

        $source = new self($this->db);
        if ($source->fetch($fromID) <= 0 || (int) $source->status !== self::STATUS_VALIDATED || (int) $source->entity !== (int) $conf->entity) {
            $this->errors[] = $langs->trans('ErrorCloneSourceNotAllowed');
            return -1;
        }

        // Read before anything is created: the copy of a groupment must not find itself among what is left to copy
        $descendants  = $source->getDescendants();
        $parentID     = (int) ($options['fk_parent'] ?? $source->fk_parent);
        $reachableIds = $this->getReachableDigiriskElementIds();
        $parent       = new self($this->db);
        if (
            $parentID != 0 && ($parentID == $source->id || isset($descendants[$parentID]) || !isset($reachableIds[$parentID])
            || $parent->fetch($parentID) <= 0 || $parent->element_type != 'groupment' || (int) $parent->entity !== (int) $conf->entity)
        ) {
            $this->errors[] = $langs->trans('ErrorCloneParentNotAllowed');
            return -2;
        }

        $source->label     = dol_substr(dol_strlen($options['label'] ?? '') > 0 ? $options['label'] : $langs->transnoentities('CopyOf') . ' ' . $source->label, 0, 255);
        $source->fk_parent = $parentID;
        $source->ranks     = $this->getNextRank($parentID);

        // A site of sixty units with thirty risks each takes more than the usual thirty seconds
        @set_time_limit(0);

        $this->db->begin();

        $clones  = [];
        $cloneID = $this->cloneBranch($user, $source, $options, $descendants, $clones);
        if ($cloneID <= 0) {
            // Read before the rollback, which forgets them: their references are free again, the next objects to take
            // them would find the photos of the copy in their folder
            $this->deleteClonedFolders($clones);
            $this->db->rollback();
            self::$activeElementsCache = [];
            return -3;
        }

        $this->db->commit();

        return $cloneID;
    }

    /**
     * Copy an element as it stands in memory, then its children under the copy
     *
     * @param  User                    $user        User that creates
     * @param  DigiriskElement         $source      Element to copy, with the label, parent and rank of the copy
     * @param  array<string, mixed>    $options     Options of createFromClone()
     * @param  array<int, self>        $descendants Descendants of the element copied, read beforehand
     * @param  DigiriskElement[]       $clones      Elements created so far
     * @return int                                  ID of the copy if OK, < 0 if KO
     * @throws Exception
     */
    protected function cloneBranch(User $user, DigiriskElement $source, array $options, array $descendants, array &$clones): int
    {
        $clone = new self($this->db);
        foreach (['label', 'description', 'element_type', 'photo', 'show_in_selector', 'fk_parent', 'ranks'] as $field) {
            $clone->$field = $source->$field;
        }
        $clone->array_options              = digiriskdolibarr_get_cloneable_extrafields($source);
        $clone->context['createfromclone'] = $source->ref;

        if ($clone->create($user) <= 0) {
            $this->error  = $clone->error;
            $this->errors = $clone->errors;
            return -1;
        }
        $clones[(int) $clone->id] = $clone;
        $this->clonedObjects['digiriskelement']++;

        if ($this->cloneCard($user, $source, $clone) <= 0 || $this->cloneRiskAnalysis($user, $source, $clone, $options) <= 0) {
            return -2;
        }

        if (!empty($options['children'])) {
            foreach ($descendants as $descendant) {
                if ((int) $descendant->fk_parent !== (int) $source->id || (int) $descendant->status !== self::STATUS_VALIDATED) {
                    continue;
                }
                $descendant->fk_parent = $clone->id;
                if ($this->cloneBranch($user, $descendant, $options, $descendants, $clones) <= 0) {
                    return -3;
                }
            }
        }

        return (int) $clone->id;
    }

    /**
     * Copy what the card of an element shows besides its own fields: prevention officers and photos
     *
     * @param  User            $user   User that creates
     * @param  DigiriskElement $source Element copied
     * @param  DigiriskElement $clone  Copy
     * @return int                     1 if OK, < 0 if KO
     * @throws Exception
     */
    protected function cloneCard(User $user, DigiriskElement $source, DigiriskElement $clone): int
    {
        global $conf, $langs;

        require_once __DIR__ . '/digiriskresources.class.php';

        $digiriskResources    = new DigiriskResources($this->db);
        $preventionOfficerIds = $digiriskResources->fetchResourcesIdsFromObject('PreventionOfficer', 'digiriskelement', (int) $source->id);
        if (
            !empty($preventionOfficerIds)
            && $digiriskResources->setDigiriskResources($this->db, $user->id, 'PreventionOfficer', 'user', array_map('intval', $preventionOfficerIds), $conf->entity, 'digiriskelement', $clone->id) < 0
        ) {
            $this->error = $digiriskResources->error;
            return -1;
        }

        $sourceFolder = $source->getMediaFolder();
        if (dol_is_dir($sourceFolder) && dolCopyDir($sourceFolder, $clone->getMediaFolder(), '0', 0) < 0) {
            $langs->load('errors');
            $this->errors[] = $langs->trans('ErrorFailToCopyDir', $source->ref, $clone->ref);
            return -2;
        }

        return 1;
    }

    /**
     * Copy the risks and the risk signs entered on an element, the ones chosen in the options
     *
     * @param  User                 $user    User that creates
     * @param  DigiriskElement      $source  Element copied
     * @param  DigiriskElement      $clone   Copy
     * @param  array<string, mixed> $options Options of createFromClone()
     * @return int                           1 if OK, < 0 if KO
     * @throws Exception
     */
    protected function cloneRiskAnalysis(User $user, DigiriskElement $source, DigiriskElement $clone, array $options): int
    {
        if (!empty($options['risks'])) {
            $risk  = new Risk($this->db);
            $risks = $risk->fetchAll('ASC', 'rowid', 0, 0, ['customsql' => 'fk_element = ' . ((int) $source->id) . ' AND status = ' . Risk::STATUS_VALIDATED]);
            foreach (is_array($risks) ? $risks : [] as $sourceRisk) {
                $cloneRiskID = $risk->createFromClone($user, (int) $sourceRisk->id, ['fk_element' => $clone->id, 'tasks' => !empty($options['tasks'])]);
                if ($cloneRiskID <= 0) {
                    $this->error  = $risk->error;
                    $this->errors = $risk->errors;
                    return -1;
                }
                $this->clonedObjects['risk']++;
                $this->clonedObjects['task'] += $risk->nbClonedTasks;
            }
        }

        if (!empty($options['risksigns'])) {
            require_once __DIR__ . '/riskanalysis/risksign.class.php';

            $riskSign  = new RiskSign($this->db);
            $riskSigns = $riskSign->fetchAll('ASC', 'rowid', 0, 0, ['customsql' => 'fk_element = ' . ((int) $source->id) . ' AND status = ' . RiskSign::STATUS_VALIDATED]);

            list($refRiskSignMod) = saturne_require_objects_mod(['riskanalysis/' . $riskSign->element => getDolGlobalString('DIGIRISKDOLIBARR_RISKSIGN_ADDON')], 'digiriskdolibarr');
            foreach (is_array($riskSigns) ? $riskSigns : [] as $sourceRiskSign) {
                $cloneRiskSign                             = new RiskSign($this->db);
                $cloneRiskSign->ref                        = $refRiskSignMod->getNextValue($cloneRiskSign);
                $cloneRiskSign->category                   = $sourceRiskSign->category;
                $cloneRiskSign->description                = $sourceRiskSign->description;
                $cloneRiskSign->status                     = RiskSign::STATUS_VALIDATED;
                $cloneRiskSign->fk_element                 = $clone->id;
                $cloneRiskSign->array_options              = digiriskdolibarr_get_cloneable_extrafields($sourceRiskSign);
                $cloneRiskSign->context['createfromclone'] = $sourceRiskSign->ref;
                if ($cloneRiskSign->create($user) <= 0) {
                    $this->error  = $cloneRiskSign->error;
                    $this->errors = $cloneRiskSign->errors;
                    return -2;
                }
                $this->clonedObjects['risksign']++;
            }
        }

        return 1;
    }

    /**
     * Delete the folders written for the copies of a createFromClone() that failed
     *
     * @param  DigiriskElement[] $clones Elements created, the transaction that created them still open
     * @return void
     */
    protected function deleteClonedFolders(array $clones): void
    {
        global $conf;

        if (empty($clones)) {
            return;
        }

        foreach ($clones as $clone) {
            dol_delete_dir_recursive($clone->getMediaFolder());
        }

        $sql  = 'SELECT ra.ref FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_riskassessment as ra';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'digiriskdolibarr_risk as r ON r.rowid = ra.fk_risk';
        $sql .= ' WHERE r.fk_element IN (' . implode(',', array_map('intval', array_keys($clones))) . ')';

        $resql = $this->db->query($sql);
        while ($resql && ($obj = $this->db->fetch_object($resql))) {
            if (dol_strlen($obj->ref) > 0) {
                dol_delete_dir_recursive($conf->digiriskdolibarr->multidir_output[$conf->entity] . '/riskassessment/' . dol_sanitizeFileName($obj->ref));
            }
        }
    }

    /**
     * Folder of the photos of the element
     *
     * @return string Absolute path
     */
    public function getMediaFolder(): string
    {
        global $conf;

        return $conf->digiriskdolibarr->multidir_output[$this->entity ?: $conf->entity] . '/' . $this->element_type . '/' . dol_sanitizeFileName($this->ref);
    }

    /**
     * Rank putting an element after the children its parent already has
     *
     * @param  int $parentID Parent element, 0 for the root
     * @return int           Rank
     */
    protected function getNextRank(int $parentID): int
    {
        global $conf;

        $sql   = 'SELECT MAX(ranks) as lastrank FROM ' . MAIN_DB_PREFIX . $this->table_element;
        $sql  .= ' WHERE fk_parent = ' . $parentID . ' AND entity = ' . ((int) $conf->entity);
        $resql = $this->db->query($sql);
        $obj   = $resql ? $this->db->fetch_object($resql) : null;

        return $obj ? (int) $obj->lastrank + 1 : 1;
    }

    /**
     * Tell whether the review of the element can be confirmed: an element of the entity, in use, and not the bin
     *
     * @return bool
     */
    public function isReviewable(): bool
    {
        global $conf;

        return $this->id > 0 && (int) $this->status === self::STATUS_VALIDATED && (int) $this->entity === (int) $conf->entity
            && (int) $this->id !== getDolGlobalInt('DIGIRISKDOLIBARR_DIGIRISKELEMENT_TRASH');
    }

    /**
     * Confirm that the element was reviewed and that its content is still right, without changing it (#6154)
     *
     * The date is one of those the last update of the element is taken from, see digirisk_element_last_updates(). Only
     * the last review is kept on the element, its agenda keeps them all with their author.
     *
     * @param  User      $user      User that reviewed the element
     * @param  int<0,1>  $noTrigger 0 = launch triggers after, 1 = disable triggers
     * @return int<-2,1>            Return integer < 0 if KO, > 0 if OK
     */
    public function review(User $user, int $noTrigger = 0): int
    {
        global $langs;

        if (!$this->isReviewable()) {
            $this->errors[] = $langs->trans('ErrorDigiriskElementNotReviewable', $this->ref);
            return -1;
        }

        $now = dol_now();

        $this->db->begin();

        $sql  = 'UPDATE ' . MAIN_DB_PREFIX . $this->table_element;
        $sql .= " SET date_review = '" . $this->db->idate($now) . "', fk_user_review = " . ((int) $user->id);
        $sql .= ' WHERE rowid = ' . ((int) $this->id);
        if (!$this->db->query($sql)) {
            $this->errors[] = $this->db->lasterror();
            $this->db->rollback();
            return -2;
        }

        $this->date_review    = $now;
        $this->fk_user_review = $user->id;

        if (!$noTrigger && $this->call_trigger('DIGIRISKELEMENT_REVIEW', $user) < 0) {
            $this->db->rollback();
            return -2;
        }

        $this->db->commit();

        return 1;
    }

    /**
     * Archive the element and all its descendants
     *
     * Archiving is not deleting: the element keeps its parent, its risks and its documents. It only
     * leaves the active organization tree (every listing filters on STATUS_VALIDATED) to show up in
     * the archive tab of its parent element.
     *
     * @param  User      $user      User that archives
     * @param  int<0,1>  $noTrigger 0 = launch triggers after, 1 = disable triggers
     * @return int<-1,1>            Return integer < 0 if KO, > 0 if OK
     * @throws Exception
     */
    public function archive(User $user, int $noTrigger = 1): int
    {
        $this->db->begin();

        // The whole subtree follows: a child left validated under an archived parent would be
        // unreachable from the tree without ever showing up in an archive tab
        foreach ($this->getDescendants() as $descendant) {
            if ((int) $descendant->status !== self::STATUS_VALIDATED) {
                continue;
            }
            if ($descendant->setArchived($user, $noTrigger) <= 0) {
                $this->error  = $descendant->error;
                $this->errors = $descendant->errors;
                $this->db->rollback();
                return -1;
            }
        }

        if ($this->setArchived($user, $noTrigger) <= 0) {
            $this->db->rollback();
            return -1;
        }

        $this->db->commit();
        self::$activeElementsCache = [];

        return 1;
    }

    /**
     * Restore the element and all its archived descendants
     *
     * @param  User      $user      User that unarchives
     * @param  int<0,1>  $noTrigger 0 = launch triggers after, 1 = disable triggers
     * @return int<-1,1>            Return integer < 0 if KO, > 0 if OK
     * @throws Exception
     */
    public function unarchive(User $user, int $noTrigger = 1): int
    {
        $this->db->begin();

        if ($this->setUnarchived($user, $noTrigger) <= 0) {
            $this->db->rollback();
            return -1;
        }

        foreach ($this->getDescendants() as $descendant) {
            if ((int) $descendant->status !== self::STATUS_ARCHIVED) {
                continue;
            }
            if ($descendant->setUnarchived($user, $noTrigger) <= 0) {
                $this->error  = $descendant->error;
                $this->errors = $descendant->errors;
                $this->db->rollback();
                return -1;
            }
        }

        $this->db->commit();
        self::$activeElementsCache = [];

        return 1;
    }

    /**
     * Return every descendant of the element, whatever its status
     *
     * @param  int                $depth Current recursion depth, guards against a corrupted fk_parent loop
     * @return DigiriskElement[]         Descendants indexed by id
     * @throws Exception
     */
    public function getDescendants(int $depth = 0): array
    {
        if ($this->id <= 0 || $depth > 20) {
            return [];
        }

        $children = $this->fetchAll('', 'ranks', 0, 0, ['customsql' => 't.fk_parent = ' . (int) $this->id]);
        if (!is_array($children) || empty($children)) {
            return [];
        }

        $descendants = [];
        foreach ($children as $child) {
            $descendants[$child->id] = $child;
            foreach ($child->getDescendants($depth + 1) as $descendantID => $descendant) {
                $descendants[$descendantID] = $descendant;
            }
        }

        return $descendants;
    }

    /**
     * Return the direct children of the element that are archived
     *
     * Only direct children: an archived subtree shows up as its root, the rest of it lives in the
     * archive tab of that root.
     *
     * @return DigiriskElement[] Archived children indexed by id
     * @throws Exception
     */
    public function getArchivedChildren(): array
    {
        if ($this->id <= 0) {
            return [];
        }

        $children = $this->fetchAll('', 'ranks', 0, 0, ['customsql' => 't.fk_parent = ' . (int) $this->id . ' AND t.status = ' . self::STATUS_ARCHIVED]);

        return is_array($children) ? $children : [];
    }

    /**
     * Return the archived risks of the element
     *
     * @param  string $riskType Risk type (risk, riskenvironmental), empty for all of them
     * @return Risk[]           Archived risks indexed by id
     * @throws Exception
     */
    public function getArchivedRisks(string $riskType = ''): array
    {
        if ($this->id <= 0) {
            return [];
        }

        $risk  = new Risk($this->db);
        $risks = $risk->fetchAll('', 'ref', 0, 0, ['customsql' => 't.fk_element = ' . (int) $this->id . ' AND t.status = ' . Risk::STATUS_ARCHIVED . (dol_strlen($riskType) > 0 ? ' AND t.type = \'' . $this->db->escape($riskType) . '\'' : '')]);

        return is_array($risks) ? $risks : [];
    }

    /**
     * Return how many archived items the element holds, for the tab badge
     *
     * @return int Number of archived risks and archived children
     * @throws Exception
     */
    public function getArchiveCount(): int
    {
        return count($this->getArchivedRisks()) + count($this->getArchivedChildren());
    }

    /**
     * Load digirisk element infos
     *
     * When a date range is given, only the elements created or modified inside it are counted:
     * the audit report announces the GP/UT "added or modified" over the period, not the whole
     * tree. The returned digiriskElements stay complete, the risk tables need them all — issue #4459
     *
     * @param  array     $moreParam More param (tmparray, dateStart, dateEnd)
     * @return array     $array     Array of current and shared digirisk elements
     * @throws Exception
     */
    public  function loadDigiriskElementInfos(array $moreParam = []): array
    {
        global $conf;

        $array = [];

        $array['current']['digiriskElements'] = $this->fetchDigiriskElementFlat(0, [], 'current');
        if (empty($array['current']['digiriskElements'])) {
            $array['current']['digiriskElements'] = [];
        }

        $array['shared']['digiriskElements'] = [];
        if (!empty($moreParam['tmparray']['showSharedRisk_nocheck'])) {
            $array['shared']['digiriskElements'] = $this->fetchDigiriskElementFlat(0, [], 'shared');
        }

        foreach (['current', 'shared'] as $entityScope) {
            $array[$entityScope]['nbGroupment'] = 0;
            $array[$entityScope]['nbWorkunit']  = 0;
        }

        $digiriskElements = array_merge($array['current']['digiriskElements'], $array['shared']['digiriskElements']);
        foreach ($digiriskElements as $digiriskElement) {
            if (!self::isInDateRange($digiriskElement['object'], $moreParam)) {
                continue;
            }

            $entity = ($digiriskElement['object']->entity == $conf->entity) ? 'current' : 'shared';
            if ($digiriskElement['object']->element_type == 'groupment') {
                $array[$entity]['nbGroupment']++;
            } else {
                $array[$entity]['nbWorkunit']++;
            }
        }

        return $array;
    }

    /**
     * Load the GP/UT added, modified or deleted over a date range — issue #4459
     *
     * Deleted elements are read on purpose: an audit report is a historical trace, dropping the
     * work units that disappeared during the period would hide precisely what the reader is
     * looking for. They are soft deleted (status STATUS_TRASHED) so their row is still there.
     *
     * @param  array $moreParam More param (dateStart, dateEnd)
     * @return array            Elements sorted by ref, each one as
     *                          ['object' => DigiriskElement, 'state' => Added|Modified|Deleted, 'date' => timestamp]
     * @throws Exception
     */
    public function loadDigiriskElementChanges(array $moreParam = []): array
    {
        global $conf;

        if (empty($moreParam['dateStart']) || empty($moreParam['dateEnd'])) {
            return [];
        }

        $startDate = $this->db->idate($moreParam['dateStart']);
        $endDate   = $this->db->idate($moreParam['dateEnd']);

        $statuses = [self::STATUS_VALIDATED, self::STATUS_TRASHED, self::STATUS_DELETED];

        $filter  = 't.entity = ' . $conf->entity;
        $filter .= ' AND t.status IN (' . implode(', ', $statuses) . ')';
        $filter .= " AND (t.date_creation BETWEEN '" . $startDate . "' AND '" . $endDate . "'";
        $filter .= " OR t.tms BETWEEN '" . $startDate . "' AND '" . $endDate . "')";

        // The bin is a groupment like any other in database, it has nothing to do in an audit
        $trashID = getDolGlobalInt('DIGIRISKDOLIBARR_DIGIRISKELEMENT_TRASH');
        if ($trashID > 0) {
            $filter .= ' AND t.rowid != ' . $trashID;
        }

        $digiriskElements = $this->fetchAll('ASC', 'ref', 0, 0, ['customsql' => $filter]);
        if (!is_array($digiriskElements) || empty($digiriskElements)) {
            return [];
        }

        $changes = [];
        foreach ($digiriskElements as $digiriskElement) {
            $createdInRange = !empty($digiriskElement->date_creation)
                && $digiriskElement->date_creation >= $moreParam['dateStart']
                && $digiriskElement->date_creation <= $moreParam['dateEnd'];

            if ($digiriskElement->status != self::STATUS_VALIDATED) {
                $state = 'Deleted';
            } elseif ($createdInRange) {
                $state = 'Added';
            } else {
                $state = 'Modified';
            }

            // An element created during the period but touched again later would otherwise be
            // dated after the audit window, which reads as an error in the report
            $date = $state == 'Added' ? $digiriskElement->date_creation : $digiriskElement->tms;

            $changes[] = ['object' => $digiriskElement, 'state' => $state, 'date' => $date];
        }

        return $changes;
    }

    /**
     * Tell whether an element was created or modified inside the requested date range
     *
     * @param  DigiriskElement $digiriskElement Element to test
     * @param  array           $moreParam       More param (dateStart, dateEnd)
     * @return bool                             True when no range is requested or when the element falls in it
     */
    protected static function isInDateRange(DigiriskElement $digiriskElement, array $moreParam): bool
    {
        if (empty($moreParam['dateStart']) || empty($moreParam['dateEnd'])) {
            return true;
        }

        foreach ([$digiriskElement->date_creation, $digiriskElement->tms] as $date) {
            if (!empty($date) && $date >= $moreParam['dateStart'] && $date <= $moreParam['dateEnd']) {
                return true;
            }
        }

        return false;
    }

    /**
     *  Output html form to select a digirisk element.
     *
     * @param  string 		$selected 			Preselected type
     * @param  string 		$htmlname 			Name of field in form
     * @param  array 		$filter 			Optional filters criteras (example: 's.rowid <> x', 's.client in (1,3)')
     * @param  string 		$showempty 			Add an empty field (Can be '1' or text to use on empty line like 'SelectThirdParty')
     * @param  int 			$forcecombo 		Force to use standard HTML select component without beautification
     * @param  array 		$events 			Event options. Example: array(array('method'=>'getContacts', 'url'=>dol_buildpath('/core/ajax/contacts.php',1), 'htmlname'=>'contactid', 'params'=>array('add-customer-contact'=>'disabled')))
     * @param  int 			$outputmode 		0=HTML select string, 1=Array
     * @param  int 			$limit 				Limit number of answers
     * @param  string 		$morecss 			Add more css styles to the SELECT component
     * @param  int	 		$current_element 	id of current digiriskelement
     * @param  bool 		$multiple 			add [] in the name of element and add 'multiple' attribut
     * @param  int 			$noroot  			Don't show root element
     * @param  string 		$contextpage 		Context page
     * @param  bool 		$multientitymanaged Multi entity filter
     * @param  bool 		$hideref 			Hide ref
     * @return string 							HTML string with
     * @throws Exception
     */
    public function selectDigiriskElementList($selected = '', $htmlname = 'fk_element', $filter = [], $showempty = '1', $forcecombo = 0, $events = array(), $outputmode = 0, $limit = 0, $morecss = 'minwidth100 maxwidth300', $current_element = 0, $multiple = false, $noroot = 0, $contextpage = '', $multientitymanaged = true, $hideref  = false)
    {
        global $conf, $form, $langs;

        // The filter used to be completed and then dropped: only the STATUS_VALIDATED condition of
        // getActiveDigiriskElements() was ever applied, so a caller asking for the groupments of the
        // other entities, or for anything but its own descendants, got the whole active tree instead
        $customFilter = '';
        if (isset($filter['customsql']) && dol_strlen($filter['customsql'])) {
            $customFilter = ' AND (' . $filter['customsql'] . ') AND t.rowid != ' . ($this->id ?? 0);
        }

        $digiriskElements = $this->getActiveDigiriskElements('all', ['filter' => $customFilter]);
        $objectList       = $this->fetchDigiriskElementFlat(0, is_array($digiriskElements) ? $digiriskElements : []);
        $digiriskElementsData = [];
        if ($noroot == 0) {
            $digiriskElementsData[0] = $langs->trans('Root') . ' : ' . getDolGlobalString('MAIN_INFO_SOCIETE_NOM') ;
        }

        if (is_array($objectList) && !empty($objectList)) {
            foreach ($objectList as $digiriskElement) {
                $tmpdigiriskElement = current($digiriskElement);
                if ($tmpdigiriskElement->status < 0) {
                    continue;
                }
                $digiriskElementsData[$tmpdigiriskElement->id] = '<span style="margin-left: ' . (15 * $digiriskElement['depth']) . 'px;"></span> ' . ($hideref ? '' : $tmpdigiriskElement->ref . ' - ') . $tmpdigiriskElement->label;
            }
        }

        return $form::selectarray($htmlname, $digiriskElementsData, $selected, $showempty, 0, 0, '', 0, 0, 0, '', $morecss);
    }

    /**
     * check if parent digirisk element not exists for a digirisk element
     *
     * @param  int       $limit Limit
     * @return array|int        Int <0 if KO, array of pages if OK
     * @throws Exception
     */
    public function checkNotExistsDigiriskElementForParentDigiriskElement(int $limit = 0)
    {
        dol_syslog(__METHOD__, LOG_DEBUG);

        $sql  = 'SELECT ';
        $sql .= $this->getFieldList('t');
        $sql .= ' FROM ' . MAIN_DB_PREFIX . $this->table_element . ' as t';
        $sql .= ' WHERE !EXISTS';
        $sql .= ' ( SELECT ';
        $sql .= $this->getFieldList('d');
        $sql .= ' FROM ' . MAIN_DB_PREFIX . $this->table_element . ' as d';
        $sql .= ' WHERE d.rowid = t.fk_parent )';
        $sql .= ' AND t.fk_parent > 0';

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
     * Return fk_object from wp_digi_id extrafields
     *
     * Several imports may hold the same source id: the element of the last one is returned (#2602)
     *
     * @param $wp_digi_id
     * @return array|int                 int <0 if KO, array of pages if OK
     * @throws Exception
     */
    public function fetch_id_from_wp_digi_id($wp_digi_id)
    {
        global $conf;

        dol_syslog(__METHOD__, LOG_DEBUG);

        $wp_digi_id = (int) $wp_digi_id;
        if ($wp_digi_id <= 0) {
            return 0;
        }

        $sql  = 'SELECT fk_object';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . $this->table_element . '_extrafields as t';
        $sql .= ' WHERE wp_digi_id = ' . $wp_digi_id;
        $sql .= ' AND entity = ' . ((int) $conf->entity);
        $sql .= ' ORDER BY fk_object DESC';

        $resql = $this->db->query($sql);

        if ($resql) {
            $obj = $this->db->fetch_object($resql);
            $this->db->free($resql);

            if ($obj && isset($obj->fk_object)) {
                return (int) $obj->fk_object;
            }

            return 0;
        } else {
            $this->errors[] = 'Error ' . $this->db->lasterror();
            dol_syslog(__METHOD__ . ' ' . join(',', $this->errors), LOG_ERR);
            return -1;
        }
    }

    /**
     *  Return list of deleted elements for all entities
     *
     * 	@return    array  Array with ids
     * 	@throws Exception
     */
    public function getMultiEntityTrashList()
    {
        // This trash tree is built only from id/status/fk_parent, so disable extrafield
        // loading to avoid one extrafields query per element (N+1) inside fetchAll().
        $savedIsExtrafieldManaged   = $this->isextrafieldmanaged;
        $this->isextrafieldmanaged  = 0;
        $this->ismultientitymanaged = 0;
        // The elements put in the bin carry STATUS_TRASHED: looking for the children of the bin among
        // the active ones only left every genuinely deleted element out of the list, which is exactly
        // what the callers exclude with it
        $objects = $this->fetchAll('',  'ranks', 0,0, array('customsql' => 't.status <> ' . self::STATUS_TRASH_ROOT));
        $digiriskelement_trashes = $this->fetchAll('',  'ranks', 0,0, array('customsql' => 't.status = ' . self::STATUS_TRASH_ROOT));
        $this->ismultientitymanaged = 1;
        $this->isextrafieldmanaged  = $savedIsExtrafieldManaged;
        if (is_array($digiriskelement_trashes) && !empty($digiriskelement_trashes)) {
            $ids          = [];
            foreach($digiriskelement_trashes as $digiriskelement_trash) {
                $recurse_tree = recurse_tree($digiriskelement_trash->id, 0, $objects);
                $ids[$digiriskelement_trash->id] = $digiriskelement_trash->id;

                array_walk_recursive($recurse_tree, function ($item) use (&$ids) {
                    if (is_object($item)) {
                        $ids[$item->id] = $item->id;
                    }
                }, $ids);
            }
            return $ids;
        } else {
            return array();
        }
    }

    /**
     * Return SQL filter for trash exclusion
     *
     * @return string
     * @throws Exception
     */
    public function getTrashExclusionSqlFilter(): string
    {
        $filter                = '';
        $digiriskElementTrashs = $this->getMultiEntityTrashList();
        if (!empty($digiriskElementTrashs) && is_array($digiriskElementTrashs)) {
            $filter = '(';
            foreach (array_keys($digiriskElementTrashs) as $digiriskElementTrash) {
                $filter .= $digiriskElementTrash . ', ';
            }
            if (preg_match('/, /', $filter)) {
                $filter = rtrim($filter, ', ');
            }
            $filter .= ')';
        }

        return $filter;
    }

    /**
     *  Return list of parent ids for an element
     *
     * 	@return    array  Array with ids
     * 	@throws Exception
     */
    public function getBranch($parent_id)
    {
        $object = new self($this->db);
        $object->fetch($parent_id);
        $branch_ids = array($parent_id);

        while ($object->fk_parent > 0) {
            $branch_ids[] = $object->fk_parent;
            $object->fetch($object->fk_parent);
        }
        return $branch_ids;
    }

    /**
     * Get the ids of the GP/UT above this one, the nearest first
     *
     * What an element inherits is declared higher in the tree. The parent chain is read from the validated
     * elements, which one cached query already holds, so an unvalidated element ends the walk: the caller
     * filters on the status anyway, and what its own parents carry is then left out too.
     *
     * @return array<int, int> Ids indexed by id
     * @throws Exception
     */
    public function getAncestorIds(): array
    {
        // A fresh object: a caller may have trimmed $this->fields (the element card unsets fk_parent)
        $digiriskElement  = new self($this->db);
        $digiriskElements = $digiriskElement->getActiveDigiriskElements('all');
        if (!is_array($digiriskElements)) {
            $digiriskElements = [];
        }

        $ancestorIds = [];
        $parentId    = (int) $this->fk_parent;
        // An id already seen means fk_parent forms a cycle: stop rather than loop forever
        while ($parentId > 0 && !isset($ancestorIds[$parentId])) {
            $ancestorIds[$parentId] = $parentId;
            $parentId               = isset($digiriskElements[$parentId]) ? (int) $digiriskElements[$parentId]->fk_parent : 0;
        }

        return $ancestorIds;
    }

    /**
     * Return the ids of the validated elements reachable from the root through validated ancestors only
     *
     * An element under a trashed or archived groupment, or whose parent no longer exists, is out of the
     * active tree even with STATUS_VALIDATED. The read covers every entity and ignores the caller's filter,
     * otherwise a filtered caller would lose the ancestors needed to reach its elements.
     *
     * @return array<int, int>|int Ids indexed by id, int < 0 if KO
     * @throws Exception
     */
    public function getReachableDigiriskElementIds()
    {
        // A fresh object: a caller may have trimmed $this->fields (the element card unsets fk_parent)
        $digiriskElement                       = new self($this->db);
        $digiriskElement->isextrafieldmanaged  = 0;
        $digiriskElement->ismultientitymanaged = 0;

        $digiriskElements = $digiriskElement->fetchAll('', '', 0, 0, ['customsql' => 't.status = ' . self::STATUS_VALIDATED]);
        if (!is_array($digiriskElements)) {
            return -1;
        }

        $trashID = getDolGlobalInt('DIGIRISKDOLIBARR_DIGIRISKELEMENT_TRASH');
        if ($trashID > 0) {
            unset($digiriskElements[$trashID]);
        }

        $childrenByParent = [];
        foreach ($digiriskElements as $digiriskElementId => $digiriskElementObject) {
            $childrenByParent[(int) $digiriskElementObject->fk_parent][] = (int) $digiriskElementId;
        }

        $reachableIds = [];
        $queue        = $childrenByParent[0] ?? [];
        while (!empty($queue)) {
            $digiriskElementId = array_pop($queue);
            if (isset($reachableIds[$digiriskElementId])) {
                continue;
            }
            $reachableIds[$digiriskElementId] = $digiriskElementId;
            foreach ($childrenByParent[$digiriskElementId] ?? [] as $childId) {
                $queue[] = $childId;
            }
        }

        return $reachableIds;
    }

    /**
     * @var array<string, mixed> Per-request cache of active elements
     */
    private static array $activeElementsCache = [];

    /**
     * Clear the per-request active elements cache.
     *
     * @return void
     */
    public static function clearActiveElementsCache(): void
    {
        self::$activeElementsCache = [];
    }

    /**
     * Get active digirisk elements without trash
     *
     * @param  string    $multiEntityManagement                        Multi entity management (all, current, shared, entities)
     * @param  array     $moreParams                                   More params (filter SQL)
     * @return array|int $digiriskElements|$digiriskElementsByEntities int < 0 if KO, Array of digirisk elements or digirisk elements by entities
     * @throws Exception
     */
    public function getActiveDigiriskElements(string $multiEntityManagement = 'current', array $moreParams = [])
    {
        global $conf;

        // Called many times per page (search header, one "move risk" dropdown per risk row,
        // inherited/shared lists…). Each call re-ran fetchAll(), which loads every element's
        // extrafields one row at a time (N+1). Cache the raw fetch per request, keyed by
        // everything that changes the result set (filter, entity scope).
        // The column list comes from $this->fields, which a caller may have trimmed (the element card
        // unsets fk_parent to shape its form): two objects must not share the same cache entry when
        // they do not load the same columns
        $cacheKey = ($moreParams['filter'] ?? '') . '|' . (string) ($this->ismultientitymanaged ?? '') . '|' . getEntity($this->element) . '|' . count($this->fields);
        if (!array_key_exists($cacheKey, self::$activeElementsCache)) {
            $digiriskElements = $this->fetchAll('', '', 0, 0, ['customsql' => 't.status = ' . self::STATUS_VALIDATED . ($moreParams['filter'] ?? '')]);
            // The status alone is not enough: delete() only moves the deleted GP to the bin, its descendants
            // keep STATUS_VALIDATED and their risks used to stay in every list built on this method
            $reachableIds = $this->getReachableDigiriskElementIds();
            if (is_array($digiriskElements) && is_array($reachableIds)) {
                $digiriskElements = array_intersect_key($digiriskElements, $reachableIds);
            }
            self::$activeElementsCache[$cacheKey] = $digiriskElements;
        }
        $digiriskElements = self::$activeElementsCache[$cacheKey];
        if (!is_array($digiriskElements) || empty($digiriskElements)) {
            return -1;
        }

        if ($multiEntityManagement == 'all') {
            return $digiriskElements;
        }

        $digiriskElementsByEntities = [];
        foreach ($digiriskElements as $key => $digiriskElement) {
            if ($multiEntityManagement == 'current' && ($digiriskElement->entity == $conf->entity || (!isModEnabled('multicompany') && empty($digiriskElement->entity)))) {
                $digiriskElementsByEntities[$key] = $digiriskElement;
            }
            if ($multiEntityManagement == 'shared' && $digiriskElement->entity != $conf->entity) {
                $digiriskElementsByEntities[$key] = $digiriskElement;
            }
            if ($multiEntityManagement == 'entities') {
                $digiriskElementsByEntities[$digiriskElement->entity][$key] = $digiriskElement;
            }
        }

        return $digiriskElementsByEntities;
    }

    /**
     * Get digirisk elements visible in the current entity organization, ordered as the navigation tree
     *
     * fetchAll() alone is not enough for an export: it keeps the trashed elements and, when
     * digirisk element sharing is on, getEntity() widens the query to every shared entity.
     * Only elements reachable from the tree root are kept, so orphans left behind by a
     * deleted parent are dropped too.
     *
     * @return DigiriskElement[] Visible digirisk elements indexed by id, parents before children
     * @throws Exception
     */
    public function getVisibleElements(): array
    {
        $digiriskElements = $this->getActiveDigiriskElements('current');
        if (!is_array($digiriskElements) || empty($digiriskElements)) {
            return [];
        }

        // Instances created before the trash groupment was marked as trashed still expose it as validated
        $trashID = getDolGlobalInt('DIGIRISKDOLIBARR_DIGIRISKELEMENT_TRASH');
        if ($trashID > 0) {
            $trashedElements  = $this->fetchDigiriskElementFlat($trashID, $digiriskElements, 'current', true);
            $digiriskElements = array_diff_key($digiriskElements, $trashedElements);
            if (empty($digiriskElements)) {
                return [];
            }
        }

        $visibleElements = [];
        foreach ($this->fetchDigiriskElementFlat(0, $digiriskElements) as $id => $flatDigiriskElement) {
            $visibleElements[$id] = $flatDigiriskElement['object'];
        }

        return $visibleElements;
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

            $this->labelStatus[self::STATUS_VALIDATED]      = $langs->transnoentitiesnoconv('Validated');
            $this->labelStatus[self::STATUS_ARCHIVED]       = $langs->transnoentitiesnoconv('Archived');

            $this->labelStatusShort[self::STATUS_VALIDATED] = $langs->transnoentitiesnoconv('Validated');
            $this->labelStatusShort[self::STATUS_ARCHIVED]  = $langs->transnoentitiesnoconv('Archived');
        }

        $statusType = 'status' . $status;
        if ($status == self::STATUS_VALIDATED) {
            $statusType = 'status4';
        } elseif ($status == self::STATUS_ARCHIVED) {
            $statusType = 'status8';
        }

        // The bin and the elements put in it (negative statuses) have no label of their own
        return dolGetStatus($this->labelStatus[$status] ?? '', $this->labelStatusShort[$status] ?? '', '', $statusType, $mode);
    }

    /**
     * Return pictos array.
     *
     * @return string         Picto html tags array.
     */
    public function getPicto(): array
    {
        global $conf;

        $numberingModules = [
            'digiriskelement/groupment' => $conf->global->DIGIRISKDOLIBARR_GROUPMENT_ADDON,
            'digiriskelement/workunit' => $conf->global->DIGIRISKDOLIBARR_WORKUNIT_ADDON
        ];
        list($groupmentMod, $workunitMod) = saturne_require_objects_mod($numberingModules, 'digiriskdolibarr');

        $groupmentPrefix = $groupmentMod->prefix;
        $workunitPrefix  = $workunitMod->prefix;

        $pictos = [
            'groupment' => '<span class="ref" style="font-size: 10px; color: #fff; text-transform: uppercase; font-weight: 600; display: inline-block; background: #263C5C; padding: 0.2em 0.4em; line-height: 10px !important">'. $groupmentPrefix .'</span> ',
            'workunit' => '<span class="ref" style="background: #0d8aff;  font-size: 10px; color: #fff; text-transform: uppercase; font-weight: 600; display: inline-block;; padding: 0.2em 0.4em; line-height: 10px !important">'. $workunitPrefix .'</span> '
        ];

        return $pictos;
    }

    /**
     * Check a share of the company workforce before it is saved on an element
     *
     * @param  mixed $peoplePercentage Share entered, null or '' to leave it unset
     * @return bool                    True when unset or between 0 and 100
     */
    public static function isValidPeoplePercentage($peoplePercentage): bool
    {
        if ($peoplePercentage === null || $peoplePercentage === '') {
            return true;
        }

        return is_numeric($peoplePercentage) && $peoplePercentage >= 0 && $peoplePercentage <= 100;
    }

    /**
     * Number of people present in the element, from its share of the company workforce
     *
     * @param  int      $nbEmployees Workforce of the company
     * @return int|null              Number of people rounded to the nearest unit, null while the share is not entered
     */
    public function getNbPeople(int $nbEmployees): ?int
    {
        if ($this->people_percentage === null || $this->people_percentage === '') {
            return null;
        }

        return (int) round($nbEmployees * (float) $this->people_percentage / 100);
    }

    /**
     * People present in the element, for the documents (#5933): "25 % de l'effectif, soit 3 personne(s) sur 12", the
     * share alone while the workforce of the company is not known
     *
     * @param  int       $nbEmployees Workforce of the company
     * @param  Translate $outputLangs Lang object of the document
     * @return string                 Empty while the share is not entered: nothing is printed, not "N/A"
     */
    public function getPeoplePresentText(int $nbEmployees, Translate $outputLangs): string
    {
        $nbPeople = $this->getNbPeople($nbEmployees);
        if ($nbPeople === null) {
            return '';
        }

        $percentage = price((float) $this->people_percentage, 0, $outputLangs, 1, 0) . ' %';
        if ($nbEmployees > 0) {
            $nbPeople = (string) $nbPeople;

            return $outputLangs->transnoentities('PeoplePercentageValue', $percentage, $nbPeople, (string) $nbEmployees);
        }

        return $outputLangs->transnoentities('PeoplePercentageValueNoWorkforce', $percentage);
    }

    /**
     * Return banner tab content.
     *
     * @return array
     */
    public function getBannerTabContent(): array
    {
        global $conf, $db, $langs, $user;

        require_once __DIR__ . '/digiriskstandard.class.php';

        $digiriskstandard = new DigiriskStandard($db);

        // ParentElement
        $parent_element = new self($db);
        $result         = $parent_element->fetch($this->fk_parent);
        $morehtmlref    = '';

        // Description shown after a comment icon, made inline-editable (contenteditable) when the
        // user can write; saved via saturne_update_field.php like the list inline edits.
        // The field is filled with the WYSIWYG editor on the card, so the banner only shows its
        // plain text projection: block tags would break the one line banner layout and the inline
        // editor handles plain text only. Closing block tags become spaces so paragraphs and list
        // items are not glued together once the markup is dropped.
        $descriptionIcon = '<i class="fas fa-comment-dots" title="' . dol_escape_htmltag($langs->trans("Description")) . '"></i> ';
        $descriptionText = dol_string_nohtmltag(str_replace(['</p>', '</li>'], ' ', $this->description));
        if ($user->hasRight('digiriskdolibarr', 'digiriskelement', 'write')) {
            $descriptionHtml = $descriptionIcon . '<span class="contenteditable" contenteditable="true" role="textbox" aria-label="' . dol_escape_htmltag($langs->trans("Description")) . '" data-field="description" data-id="' . ((int) $this->id) . '" data-element="' . dol_escape_htmltag($this->element . '@' . $this->module) . '" data-table="' . dol_escape_htmltag($this->table_element) . '" data-type="text" data-success="' . dol_escape_htmltag($langs->trans("RecordSaved")) . '" data-error="' . dol_escape_htmltag($langs->trans("Error")) . '">' . dol_escape_htmltag($descriptionText) . '</span>';
        } else {
            $descriptionHtml = $descriptionIcon . dol_escape_htmltag($descriptionText);
        }

        if ($result > 0) {
            $morehtmlref .= $descriptionHtml;
            $morehtmlref .= '<br>' . $parent_element->getNomUrl(1, 'blank', 1, '', -1, 1);
        } else {
            $digiriskstandard->fetch($conf->global->DIGIRISKDOLIBARR_ACTIVE_STANDARD);
            $morehtmlref .= $descriptionHtml;
            $morehtmlref .= '<br>' . $digiriskstandard->getNomUrl(1, 'blank', 1, '', -1, 1);
        }
        $morehtmlref .= '<br>';
        $this->fetch($this->id);
        $riskType         = GETPOST('risk_type');
        $this->fk_project = $riskType == 'riskenvironmental' ? $conf->global->DIGIRISKDOLIBARR_ENVIRONMENT_PROJECT : $conf->global->DIGIRISKDOLIBARR_DU_PROJECT;
        $moreParams['project']['disable_edit'] = 1;

        return [$morehtmlref, $moreParams];
    }

    /**
     * Name of a place of the GP/UT tree, as the agenda tells it when an element moves
     *
     * The label of an agenda event is cut at 128 characters, and holds two of these names.
     *
     * @param  int    $parentID Id of the parent element, 0 for the root of the tree
     * @return string           Company name for the root, "bin" for the bin, ref and label of the element otherwise
     * @throws Exception
     */
    public function getPlaceName(int $parentID): string
    {
        global $langs;

        if ($parentID <= 0) {
            return dol_trunc(getDolGlobalString('MAIN_INFO_SOCIETE_NOM'), 32);
        }
        if ($parentID == $this->getTrashID()) {
            return $langs->transnoentities('DeletedElements');
        }

        $parent = new self($this->db);
        if ($parent->fetch($parentID) <= 0) {
            return '#' . $parentID;
        }

        return dol_trunc($parent->ref . ' - ' . $parent->label, 32);
    }

    /**
     * Get the value of a field as a user reads it, for the agenda event telling what a modification changed (#4235)
     *
     * The people percentage reads as on the card, a whole percentage (#6215).
     *
     * @param  string $field  Name of the field
     * @param  mixed  $value  Value of the field
     * @param  object $source Object the value comes from: this one, or the one of oldcopy
     * @return string         Readable value
     * @throws Exception
     */
    protected function getReadableFieldValue(string $field, $value, object $source): string
    {
        global $langs;

        if ($field == 'fk_parent') {
            return $this->getPlaceName((int) $value);
        }
        if ($field == 'people_percentage' && is_numeric($value)) {
            return price((float) $value, 0, $langs, 1, 0) . ' %';
        }

        return parent::getReadableFieldValue($field, $value, $source);
    }

    /**
     * Write information of trigger description
     *
     * @return string Description to display in actioncomm->note_private
     */
    public function getTriggerDescription(): string
    {
        global $conf, $langs;

        require_once __DIR__ . '/digiriskstandard.class.php';
        dol_include_once('/saturne/class/task/saturnetask.class.php');

        $digiriskStandard = new DigiriskStandard($this->db);
        $digiriskStandard->fetch($this->fk_standard);

        $ret = parent::getTriggerDescription();

        if (!empty($this->fk_parent)) {
            require_once __DIR__ . '/digiriskelement.class.php';
            $digiriskElement = new DigiriskElement($this->db);
            $digiriskElement->fetch($this->fk_parent);
            $ret .= $langs->trans('ParentElement') . ' : ' .  $digiriskElement->ref . ' - ' . $digiriskElement->label . '<br/>';
        }

        $ret .= $langs->trans('Standard') . ' : ' . $digiriskStandard->ref . ' - ' . getDolGlobalString('MAIN_INFO_SOCIETE_NOM') . '<br/>';
        $ret .= $langs->trans('Photo') . ' : ' . (!empty($this->photo) ? $this->photo : 'N/A') . '<br>';
        $ret .= $langs->trans('ElementType') . ' : ' . $langs->trans($this->element_type) . '<br>';
        ($this->ranks != 0 ? $ret .= $langs->trans('Order') . ' : ' . $this->ranks . '<br>' : '');
        $ret .= $langs->trans('ShowInSelectOnPublicTicketInterface') . ' : ' . ($this->show_in_selector ? $langs->trans('Yes') : $langs->trans('No')) . '<br>';
        $ret .= $langs->trans('PeoplePercentage') . ' : ' . ($this->people_percentage !== null && $this->people_percentage !== '' ? price($this->people_percentage, 0, $langs, 1, 0) . ' %' : 'N/A') . '<br>';

        return $ret;
    }

    /**
     * Load dashboard info digirisk element
     *
     * @return array
     * @throws Exception
     */
    public function load_dashboard(): array
    {
        global $langs;

        $confName        = strtoupper($this->module) . '_DASHBOARD_CONFIG';
        $dashboardConfig = json_decode(getDolUserString($confName));
        $array = ['graphs' => [], 'disabledGraphs' => []];

        // No risk is shown when their module is off (Digirisk > Modules)
        require_once __DIR__ . '/../lib/digiriskdolibarr_feature.lib.php';
        $areRisksShown = digiriskdolibarr_feature_enabled('riskassessment');

        $digiriskElements = $this->fetchDigiriskElementFlat(GETPOSTISSET('id') ? GETPOST('id') : 0);

        // Information tab of a GP/UT: the risks of the element come first. The home dashboard has no id and
        // already shows the risks of the whole company
        $currentDigiriskElement = new DigiriskElement($this->db);
        if (GETPOSTINT('id') > 0 && $currentDigiriskElement->fetch(GETPOSTINT('id')) > 0 && $areRisksShown) {
            require_once __DIR__ . '/riskanalysis/risk.class.php';

            $risk  = new Risk($this->db);
            $array = array_merge($array, $risk->loadDigiriskElementDashboard($currentDigiriskElement, $digiriskElements));
        }

        if (empty($dashboardConfig->graphs->DigiriskElementsRepartitionByDepth->hide)) {
            $array['graphs'][] = $this->getDigiriskElementListsByDepth($digiriskElements);
        } else {
            $array['disabledGraphs']['DigiriskElementsRepartitionByDepth'] = $langs->transnoentities('DigiriskElementsRepartitionByDepth');
        }
        if (empty($dashboardConfig->graphs->RisksRepartitionByDigiriskElement->hide)) {
            // A work unit contains nothing: its pie had a single part, itself at 100 %
            if ($currentDigiriskElement->element_type != 'workunit' && $areRisksShown) {
                $array['graphs'][] = $this->getRisksByDigiriskElement('risk', $digiriskElements);
            }
        } else {
            $array['disabledGraphs']['RisksRepartitionByDigiriskElement'] = $langs->transnoentities('RisksRepartitionByDigiriskElement');
        }

        return $array;
    }

    /**
     * Get list of risk by digirisk element
     *
     * @param string $riskType Risk type (risk, riskenvironmental or ...)
     *
     * @return array
     * @throws Exception
     */
    public function getRisksByDigiriskElement(string $riskType = 'risk', array $digiriskElements = []): array
    {
        global $conf, $langs;

        // Graph Title parameters
        $array['title'] = $langs->transnoentities('RisksRepartitionByDigiriskElement');
        $array['name']  = 'RisksRepartitionByDigiriskElement';
        $array['picto'] = $this->picto;

        // Graph parameters
        $array['width']      = '100%';
        $array['height']     = 400;
        $array['type']       = 'pie';
        $array['showlegend'] = ($conf->browser->layout ?? '') == 'phone' ? 1 : 2;
        $array['dataset']    = 1;

        // Get current digirisk element and add data in $digiriskElements array
        if (GETPOSTISSET('id')) {
            $currentDigiriskElement = $this->fetchAll('', '', 0, 0, ['customsql' => 't.rowid = ' . GETPOST('id')]);
            if (is_array($currentDigiriskElement) && !empty($currentDigiriskElement)) {
                $currentDigiriskElement = array_shift($currentDigiriskElement);

                $array['title'] = $langs->transnoentities('RisksRepartitionByDigiriskElement', ': ' . $currentDigiriskElement->ref . ' - ' . $currentDigiriskElement->label);

                $digiriskElement[$currentDigiriskElement->id]['object'] = $currentDigiriskElement;
                $digiriskElements = array_merge($digiriskElement, $digiriskElements);
            }
        }

        $links = [];
        if (!empty($digiriskElements)) {
            foreach ($digiriskElements as $digiriskElement) {
                $risks = saturne_fetch_all_object_type('Risk', '', '', 0, 0, ['customsql' => 't.status = ' . Risk::STATUS_VALIDATED . ' AND t.entity = ' . $conf->entity . ' AND t.type = "' . $riskType . '" AND t.fk_element = ' . $digiriskElement['object']->id]);
                if (is_array($risks) && !empty($risks)) {
                    $array['labels'][$digiriskElement['object']->id] = [
                        'label' => $digiriskElement['object']->ref . ' - ' . $digiriskElement['object']->label,
                        'color' => SaturneDashboard::getColorRange($digiriskElement['object']->id)
                    ];
                    $array['data'][$digiriskElement['object']->id] = count($risks);
                    $links[]                                       = dol_buildpath('/digiriskdolibarr/view/digiriskelement/risk_list.php', 1) . '?risk_type=' . $riskType . '&search_status=' . Risk::STATUS_VALIDATED . '&search_fk_element=' . $digiriskElement['object']->id;
                }
            }
        }

        $array['morehtmlright'] = SaturneDashboard::getGraphOptionsInput(['links' => $links]);

        return $array;
    }

    /**
     * Get list of digirisk elements by depth
     *
     * @return array
     * @throws Exception
     */
    public function getDigiriskElementListsByDepth(array $digiriskElements = []): array
    {
        global $conf, $langs;

        // Graph Title parameters
        $array['title'] = $langs->transnoentities('DigiriskElementsRepartitionByDepth', getDolGlobalInt('DIGIRISKDOLIBARR_DIGIRISKELEMENT_DEPTH_GRAPH'));
        $array['name']  = 'DigiriskElementsRepartitionByDepth';
        $array['picto'] = $this->picto;

        // Graph parameters
        $array['width']      = '100%';
        $array['height']     = 400;
        $array['type']       = 'pie';
        $array['showlegend'] = ($conf->browser->layout ?? '') == 'phone' ? 1 : 2;
        $array['dataset']    = 1;

        $children = [];

        // Get current digirisk element and add data in $digiriskElements array
        if (GETPOSTISSET('id')) {
            $currentDigiriskElement = $this->fetchAll('', '', 0, 0, ['customsql' => 't.rowid = ' . GETPOST('id')]);
            if (is_array($currentDigiriskElement) && !empty($currentDigiriskElement)) {
                $currentDigiriskElement = array_shift($currentDigiriskElement);

                $array['title'] = $langs->transnoentities('DigiriskElementsRepartitionByDepth', ': ' . $currentDigiriskElement->ref . ' - ' . $currentDigiriskElement->label);

                $array['labels'][$currentDigiriskElement->id] = [
                    'label' => $currentDigiriskElement->ref . ' - ' . $currentDigiriskElement->label,
                    'color' => SaturneDashboard::getColorRange($currentDigiriskElement->id)
                ];
            }
        }

        if (!empty($digiriskElements)) {
            foreach ($digiriskElements as $digiriskElement) {
                if ($digiriskElement['depth'] <= getDolGlobalInt('DIGIRISKDOLIBARR_DIGIRISKELEMENT_DEPTH_GRAPH') && $digiriskElement['object']->element_type == 'groupment') {
                    $array['labels'][$digiriskElement['object']->id] = [
                        'label' => $digiriskElement['object']->ref . ' - ' . $digiriskElement['object']->label,
                        'color' => SaturneDashboard::getColorRange($digiriskElement['object']->id)
                    ];
                }
                if ($digiriskElement['depth'] <= getDolGlobalInt('DIGIRISKDOLIBARR_DIGIRISKELEMENT_DEPTH_GRAPH') + 1 && $digiriskElement['object']->fk_parent > 0) {
                    $children[] = $digiriskElement['object']->fk_parent;
                }
            }
            $array['data'] = array_count_values($children);
        }

        // Each part counts the children of a groupment, so it opens the card of that groupment, where they sit
        $links = [];
        foreach (array_keys($array['data'] ?? []) as $digiriskElementId) {
            $links[] = dol_buildpath('/digiriskdolibarr/view/digiriskelement/digiriskelement_card.php', 1) . '?id=' . $digiriskElementId;
        }

        $array['morehtmlright'] = SaturneDashboard::getGraphOptionsInput(['links' => $links]);

        return $array;
    }
}
