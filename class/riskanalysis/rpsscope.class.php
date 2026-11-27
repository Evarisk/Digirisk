<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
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
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    class/riskanalysis/rpsscope.class.php
 * \ingroup digiriskdolibarr
 * \brief   Psychosocial qualification of a work unit: concerned, not concerned (with the reason) or to qualify.
 */

require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php';

// Load Saturne libraries
dol_include_once('/saturne/class/saturneobject.class.php');

/**
 * Class RpsScope
 *
 * One line per work unit of the entity in llx_digiriskdolibarr_rpsscope. A work unit without a line is to qualify.
 * Each change goes through create() or update(), so through the triggers RPSSCOPE_CREATE and RPSSCOPE_MODIFY,
 * which write an event on the work unit: for a risk assessment document, the justification of a non exposure
 * must be found again, with who decided it and when (issue #5882).
 */
class RpsScope extends SaturneObject
{
    /**
     * @var string Module name
     */
    public $module = 'digiriskdolibarr';

    /**
     * @var string Element type of object
     */
    public $element = 'rpsscope';

    /**
     * @var string Name of table without prefix where object is stored
     */
    public $table_element = 'digiriskdolibarr_rpsscope';

    /**
     * @var int<0,1>|string Does this object support multicompany module ?
     */
    public $ismultientitymanaged = 1;

    /**
     * @var string Name of icon for the object
     */
    public string $picto = 'fontawesome_fa-brain_fas_#d35968';

    /**
     * @var int The exposure of the work unit is still to decide
     */
    public const STATE_TO_QUALIFY = -1;

    /**
     * @var int The work unit is not exposed to psychosocial risks: a reason is required
     */
    public const STATE_NOT_CONCERNED = 0;

    /**
     * @var int The work unit is exposed to psychosocial risks
     */
    public const STATE_CONCERNED = 1;

    /**
     * @var array<string,array{type:string,label:string,enabled:int<0,2>|string,position:int,visible:int<-6,6>|string,notnull?:int<-1,1>,noteditable?:int<0,1>,default?:string|int,index?:int<0,1>}> Fields of the table
     */
    public $fields = [
        'rowid'         => ['type' => 'integer',  'label' => 'TechnicalID',              'enabled' => 1, 'position' => 1,  'notnull' => 1,  'visible' => 0, 'noteditable' => 1, 'index' => 1],
        'entity'        => ['type' => 'integer',  'label' => 'Entity',                   'enabled' => 1, 'position' => 10, 'notnull' => 1,  'visible' => 0],
        'date_creation' => ['type' => 'datetime', 'label' => 'DateCreation',             'enabled' => 1, 'position' => 20, 'notnull' => 1,  'visible' => 0],
        'tms'           => ['type' => 'timestamp', 'label' => 'DateModification',        'enabled' => 1, 'position' => 30, 'notnull' => 0,  'visible' => 0],
        'fk_element'    => ['type' => 'integer',  'label' => 'WorkUnit',                 'enabled' => 1, 'position' => 40, 'notnull' => 1,  'visible' => 0, 'index' => 1],
        'concerned'     => ['type' => 'smallint', 'label' => 'PsychosocialQualification', 'enabled' => 1, 'position' => 50, 'notnull' => 1, 'visible' => 0, 'default' => '-1'],
        'reason'        => ['type' => 'text',     'label' => 'PsychosocialNonExposureReason', 'enabled' => 1, 'position' => 60, 'notnull' => 0, 'visible' => 0],
        'fk_user_modif' => ['type' => 'integer:User:user/class/user.class.php', 'label' => 'UserModif', 'enabled' => 1, 'position' => 70, 'notnull' => -1, 'visible' => 0],
    ];

    /**
     * @var int ID
     */
    public $rowid;

    /**
     * @var int Entity
     */
    public $entity;

    /**
     * @var int Work unit
     */
    public $fk_element;

    /**
     * @var int State: STATE_TO_QUALIFY, STATE_NOT_CONCERNED or STATE_CONCERNED
     */
    public $concerned = self::STATE_TO_QUALIFY;

    /**
     * @var string|null Reason of a work unit not concerned
     */
    public $reason;

    /**
     * @var int|null User of the last change
     */
    public $fk_user_modif;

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
     * Load the qualification of a work unit, in the current entity.
     *
     * @param  int $elementId Work unit
     * @return int            1 if found, 0 if the work unit has no line (to qualify), < 0 if KO
     */
    public function fetchByElement(int $elementId): int
    {
        global $conf;

        $sql  = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . $this->table_element;
        $sql .= ' WHERE fk_element = ' . $elementId . ' AND entity = ' . (int) $conf->entity;

        $resql = $this->db->query($sql);
        if (!$resql) {
            $this->error = $this->db->lasterror();
            return -1;
        }

        $obj = $this->db->fetch_object($resql);
        if (!$obj) {
            return 0;
        }

        return $this->fetch((int) $obj->rowid) > 0 ? 1 : -1;
    }

    /**
     * Qualify a work unit: create its line, or update it when the state or the reason changes.
     *
     * The reason only belongs to a work unit not concerned: it is emptied otherwise, so that an old reason does not
     * stay with a work unit that is concerned again. Nothing is written, and no event either, when nothing changes.
     *
     * @param  User   $user      User qualifying
     * @param  int    $elementId Work unit
     * @param  int    $concerned STATE_TO_QUALIFY, STATE_NOT_CONCERNED or STATE_CONCERNED
     * @param  string $reason    Reason of a work unit not concerned
     * @param  int    $noTrigger 1 to write no event
     * @return int               > 0 if written, 0 if nothing changed, < 0 if KO
     */
    public function qualify(User $user, int $elementId, int $concerned, string $reason = '', int $noTrigger = 0): int
    {
        global $conf;

        $reason = $concerned === self::STATE_NOT_CONCERNED ? trim($reason) : '';

        $found = $this->fetchByElement($elementId);
        if ($found < 0) {
            return -1;
        }

        if ($found == 0) {
            // A work unit without a line already is to qualify
            if ($concerned === self::STATE_TO_QUALIFY) {
                return 0;
            }

            $this->entity        = $conf->entity;
            $this->fk_element    = $elementId;
            $this->concerned     = $concerned;
            $this->reason        = $reason;
            $this->fk_user_modif = $user->id;
            // The previous state of a work unit without a line, for the event
            $this->oldcopy            = clone $this;
            $this->oldcopy->concerned = self::STATE_TO_QUALIFY;
            $this->oldcopy->reason    = '';

            return $this->create($user, $noTrigger);
        }

        if ((int) $this->concerned === $concerned && trim((string) $this->reason) === $reason) {
            return 0;
        }

        $this->oldcopy   = clone $this;
        $this->concerned = $concerned;
        $this->reason    = $reason;

        return $this->update($user, $noTrigger);
    }

    /**
     * Label of a state of the qualification.
     *
     * @param  int       $state       STATE_TO_QUALIFY, STATE_NOT_CONCERNED or STATE_CONCERNED
     * @param  Translate $outputLangs Language to use
     * @return string                 Label, without HTML
     */
    public static function getStateLabel(int $state, Translate $outputLangs): string
    {
        $keys = [self::STATE_CONCERNED => 'PsychosocialStateConcerned', self::STATE_NOT_CONCERNED => 'PsychosocialStateNotConcerned', self::STATE_TO_QUALIFY => 'PsychosocialStateToQualify'];

        return $outputLangs->transnoentities($keys[$state] ?? $keys[self::STATE_TO_QUALIFY]);
    }

    /**
     * Qualification of every work unit of the current entity that has a line.
     *
     * @param  DoliDB $db Database handler
     * @return array      By work unit: state, reason, date (timestamp of the last change) and user (of the last change)
     */
    public static function getStatesByElement(DoliDB $db): array
    {
        global $conf;

        $states = [];

        $sql  = 'SELECT fk_element, concerned, reason, date_creation, tms, fk_user_modif FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpsscope';
        $sql .= ' WHERE entity = ' . (int) $conf->entity;

        $resql = $db->query($sql);
        if (!$resql) {
            return $states;
        }

        while ($obj = $db->fetch_object($resql)) {
            $states[(int) $obj->fk_element] = [
                'state'  => (int) $obj->concerned,
                'reason' => (string) $obj->reason,
                'date'   => $db->jdate($obj->tms ?: $obj->date_creation),
                'user'   => (int) $obj->fk_user_modif,
            ];
        }

        return $states;
    }
}
