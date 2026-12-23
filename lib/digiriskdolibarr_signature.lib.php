<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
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
 * \file    lib/digiriskdolibarr_signature.lib.php
 * \ingroup digiriskdolibarr
 * \brief   State of the signatures of the prevention plans and of the fire permits: lists and dashboard (#4345)
 *
 *          The signatures are complete when every signatory has signed or was absent, the rule that lets the record be
 *          locked, see SaturneSignature::checkSignatoriesSignatures().
 */

// Load Saturne libraries
dol_include_once('/saturne/class/saturnesignature.class.php');

/**
 * States the lists can be filtered on
 *
 * @return array<string, string> Translation key of each state
 */
function digiriskSignatureStates(): array
{
    return ['pending' => 'SignatureStatePending', 'complete' => 'SignatureStateComplete'];
}

/**
 * SQL condition matching the records whose signatures are complete
 *
 * @param  DoliDB $db         Database handler
 * @param  string $objectType Element of the record (preventionplan, firepermit)
 * @return string             Condition on the record, aliased as t
 */
function digiriskSignatureCompleteSql(DoliDB $db, string $objectType): string
{
    $signatories  = 'SELECT sig.rowid FROM ' . MAIN_DB_PREFIX . 'saturne_object_signature AS sig';
    $signatories .= " WHERE sig.fk_object = t.rowid AND sig.object_type = '" . $db->escape($objectType) . "' AND sig.status > " . SaturneSignature::STATUS_DRAFT;

    $awaited = ' AND sig.status <> ' . SaturneSignature::STATUS_SIGNED . ' AND (sig.attendance IS NULL OR sig.attendance <> ' . SaturneSignature::ATTENDANCE_ABSENT . ')';

    return '(EXISTS (' . $signatories . ') AND NOT EXISTS (' . $signatories . $awaited . '))';
}

/**
 * SQL filter of a list on the state of the signatures
 *
 * @param  DoliDB $db         Database handler
 * @param  string $state      State, see digiriskSignatureStates()
 * @param  string $objectType Element of the listed records
 * @return string             Condition starting with AND, empty for an unknown state
 */
function digiriskSignatureStateSqlFilter(DoliDB $db, string $state, string $objectType): string
{
    if (!array_key_exists($state, digiriskSignatureStates())) {
        return '';
    }

    return ' AND ' . ($state === 'pending' ? 'NOT ' : '') . digiriskSignatureCompleteSql($db, $objectType);
}

/**
 * Say whether nothing more is expected from a signatory
 *
 * @param  SaturneSignature $signatory Signatory
 * @return bool                        True once signed, or absent
 */
function digiriskIsSignatureSettled(SaturneSignature $signatory): bool
{
    return $signatory->status == SaturneSignature::STATUS_SIGNED || $signatory->attendance == SaturneSignature::ATTENDANCE_ABSENT;
}

/**
 * Icon telling whether a signatory has signed, for the attendant columns of the lists
 *
 * @param  SaturneSignature $signatory Signatory
 * @param  bool             $isDraft   Record still in progress: nobody is asked to sign yet
 * @return string                      Icon, its tooltip gives the date of the signature or of the request
 */
function digiriskGetSignatureStateIcon(SaturneSignature $signatory, bool $isDraft = false): string
{
    global $langs;

    if ($signatory->attendance == SaturneSignature::ATTENDANCE_ABSENT) {
        return '<i class="fas fa-user-slash opacitymedium pictofixedwidth classfortooltip" title="' . dol_escape_htmltag($langs->transnoentities('Absent')) . '"></i>';
    }
    if ($signatory->status == SaturneSignature::STATUS_SIGNED) {
        $title = !empty($signatory->signature_date) ? $langs->transnoentities('SignatureSignedOn', dol_print_date($signatory->signature_date, 'dayhour', 'tzuser')) : $langs->transnoentities('Signed');
        return '<i class="fas fa-check-circle text-success pictofixedwidth classfortooltip" title="' . dol_escape_htmltag($title) . '"></i>';
    }

    $title = !empty($signatory->last_email_sent_date) ? $langs->transnoentities('SignatureRequestedOn', dol_print_date($signatory->last_email_sent_date, 'day', 'tzuser')) : $langs->transnoentities('PendingSignature');
    return '<i class="fas fa-hourglass-half ' . ($isDraft ? 'opacitymedium' : 'text-warning') . ' pictofixedwidth classfortooltip" title="' . dol_escape_htmltag($title) . '"></i>';
}

/**
 * Number of signatures obtained out of those expected, linked to the attendants of the record
 *
 * @param  PreventionPlan|FirePermit             $object      Record
 * @param  array<string, SaturneSignature[]>|int $signatories Signatories by role, from SaturneSignature::fetchSignatory()
 * @return string                                             Badge, its tooltip names who still has to sign
 */
function digiriskGetSignatureStateBadge($object, $signatories): string
{
    global $langs;

    $nbSettled = 0;
    $nbTotal   = 0;
    $waiting   = [];
    foreach (is_array($signatories) ? $signatories : [] as $role => $roleSignatories) {
        foreach ($roleSignatories as $signatory) {
            $nbTotal++;
            if (digiriskIsSignatureSettled($signatory)) {
                $nbSettled++;
            } else {
                $waiting[] = dol_escape_htmltag(trim($signatory->firstname . ' ' . $signatory->lastname) . ' (' . $langs->transnoentities($role) . ')');
            }
        }
    }

    if ($nbTotal == 0) {
        $tooltip = $langs->trans('SignatureNoSignatory');
    } elseif (empty($waiting)) {
        $tooltip = $langs->trans('SignatureStateComplete');
    } else {
        $tooltip = '<b>' . $langs->trans('SignatureStatePending') . '</b><br>' . implode('<br>', $waiting);
    }

    // Green once complete, orange while signatures are asked for, grey as long as the record is in progress
    $badgeStatus = ($nbTotal > 0 && empty($waiting)) ? 4 : ($object->status == $object::STATUS_DRAFT ? 0 : 1);
    $url         = dol_buildpath('/saturne/view/saturne_attendants.php', 1) . '?id=' . $object->id . '&module_name=DigiriskDolibarr&object_type=' . $object->element . '&document_type=' . get_class($object) . 'Document';

    return '<a class="badge badge-status badge-status' . $badgeStatus . ' classfortooltip" href="' . dol_escape_htmltag($url) . '" title="' . dol_escape_htmltag($tooltip, 1) . '">' . $nbSettled . ' / ' . $nbTotal . '</a>';
}

/**
 * Dashboard widget of the prevention plans or of the fire permits, by state of their signatures
 *
 * @param  PreventionPlan|FirePermit $object Record of the widget, for its table and its statuses
 * @return array                             Widget, in the format of load_dashboard(), empty without the right to read the records
 */
function digiriskGetSignatureWidget($object): array
{
    global $db, $langs, $user;

    if (!$user->hasRight($object->module, $object->element, 'read')) {
        return [];
    }

    // The list filters its dates by day: an intervention starting today counts as started here too
    $today    = dol_getdate(dol_now());
    $endOfDay = dol_mktime(23, 59, 59, $today['mon'], $today['mday'], $today['year']);
    $counts   = ['draft' => 0, 'pending' => 0, 'started' => 0, 'tolock' => 0, 'locked' => 0];

    $sql  = 'SELECT t.status, CASE WHEN ' . digiriskSignatureCompleteSql($db, $object->element) . ' THEN 1 ELSE 0 END AS is_complete,';
    $sql .= " CASE WHEN t.date_start <= '" . $db->idate($endOfDay) . "' THEN 1 ELSE 0 END AS is_started";
    $sql .= ' FROM ' . MAIN_DB_PREFIX . $object->table_element . ' AS t';
    $sql .= ' WHERE t.entity IN (' . getEntity($object->element) . ')';
    $sql .= ' AND t.status IN (' . $object::STATUS_DRAFT . ', ' . $object::STATUS_VALIDATED . ', ' . $object::STATUS_LOCKED . ')';

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        return [];
    }
    while ($obj = $db->fetch_object($resql)) {
        if ($obj->status == $object::STATUS_DRAFT) {
            $counts['draft']++;
        } elseif ($obj->status == $object::STATUS_LOCKED) {
            $counts['locked']++;
        } elseif ($obj->is_complete) {
            $counts['tolock']++;
        } else {
            $counts['pending']++;
            $counts['started'] += (int) $obj->is_started;
        }
    }
    $db->free($resql);

    $listUrl = dol_buildpath('/digiriskdolibarr/view/' . $object->element . '/' . $object->element . '_list.php', 1) . '?search_status=';
    $links   = [
        'draft'   => $object::STATUS_DRAFT,
        'pending' => $object::STATUS_VALIDATED . '&search_signatures=pending',
        'started' => $object::STATUS_VALIDATED . '&search_signatures=pending&search_date_start_dtendday=' . $today['mday'] . '&search_date_start_dtendmonth=' . $today['mon'] . '&search_date_start_dtendyear=' . $today['year'],
        'tolock'  => $object::STATUS_VALIDATED . '&search_signatures=complete',
        'locked'  => $object::STATUS_LOCKED,
    ];

    $contents = [];
    foreach ($counts as $key => $count) {
        // Interventions started without every signature are the ones to act on first
        $style      = ($key == 'started' && $count > 0) ? ' class="error"' : '';
        $contents[] = '<a href="' . dol_escape_htmltag($listUrl . $links[$key]) . '"' . $style . '>' . $count . '</a>';
    }

    return [
        'title'      => $langs->transnoentities($object->element == 'firepermit' ? 'FirePermits' : 'PreventionPlans'),
        'picto'      => $object->element == 'firepermit' ? 'fas fa-fire-alt' : 'fas fa-file-signature',
        'pictoColor' => $object->element == 'firepermit' ? '#FF6B35' : '#0D8AFF',
        'label'      => [
            $langs->transnoentities('InProgress'),
            $langs->transnoentities('SignatureWidgetPending'),
            $langs->transnoentities('SignatureWidgetStarted'),
            $langs->transnoentities('SignatureWidgetToLock'),
            $langs->transnoentities('Locked'),
        ],
        'content'    => $contents,
        'tooltip'    => ['', $langs->transnoentities('SignatureWidgetPendingTooltip'), $langs->transnoentities('SignatureWidgetStartedTooltip'), $langs->transnoentities('SignatureWidgetToLockTooltip'), ''],
        'widgetName' => $langs->transnoentities($object->element == 'firepermit' ? 'FirePermits' : 'PreventionPlans'),
    ];
}
