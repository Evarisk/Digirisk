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
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    core/tpl/digiriskdolibarr_preventionplan_firepermits_view.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Fire permits linked to a prevention plan, on its card (#3942)
 *
 * The following vars must be defined:
 * Global : $db, $langs, $user
 * Variable : $object (prevention plan, fetched)
 */

// Protection to avoid direct call of template
if (!is_object($object)) {
    print 'Error, template page can\'t be called as URL';
    exit;
}

if (!$user->hasRight('digiriskdolibarr', 'firepermit', 'read')) {
    return;
}

require_once __DIR__ . '/../../class/firepermit.class.php';

$firePermit        = new FirePermit($db);
$linkedFirePermits = $firePermit->fetchAll('ASC', 't.date_start, t.rowid', 0, 0, ['customsql' => 't.fk_preventionplan = ' . ((int) $object->id) . ' AND t.status > ' . FirePermit::STATUS_DELETED]);
if (!is_array($linkedFirePermits)) {
    setEventMessages($firePermit->error, $firePermit->errors, 'errors');
    $linkedFirePermits = [];
}

$newFirePermitButton = dolGetButtonTitle($langs->trans('NewFirepermit'), '', 'fa fa-plus-circle', dol_buildpath('/digiriskdolibarr/view/firepermit/firepermit_card.php', 1) . '?action=create&fk_preventionplan=' . $object->id, '', (int) $user->hasRight('digiriskdolibarr', 'firepermit', 'write'));

print load_fiche_titre($langs->trans('FirepermitList') . ' <span class="opacitymedium colorblack paddingleft">(' . count($linkedFirePermits) . ')</span>', $newFirePermitButton, $firePermit->picto);

print '<div class="div-table-responsive-no-min" id="linkedfirepermits">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans('Ref') . '</td>';
print '<td>' . $langs->trans('Label') . '</td>';
print '<td class="center">' . $langs->trans('DateStart') . '</td>';
print '<td class="center">' . $langs->trans('DateEnd') . '</td>';
print '<td class="right">' . $langs->trans('Status') . '</td>';
print '</tr>';

foreach ($linkedFirePermits as $linkedFirePermit) {
    print '<tr class="oddeven">';
    print '<td class="nowraponall">' . $linkedFirePermit->getNomUrl(1) . '</td>';
    print '<td class="tdoverflowmax300" title="' . dol_escape_htmltag($linkedFirePermit->label) . '">' . dol_escape_htmltag($linkedFirePermit->label) . '</td>';
    print '<td class="center nowraponall">' . dol_print_date($linkedFirePermit->date_start, 'dayhour') . '</td>';
    print '<td class="center nowraponall">' . dol_print_date($linkedFirePermit->date_end, 'dayhour') . '</td>';
    print '<td class="right">' . $linkedFirePermit->getLibStatut(5) . '</td>';
    print '</tr>';
}
if (empty($linkedFirePermits)) {
    print '<tr class="oddeven"><td colspan="5"><span class="opacitymedium">' . $langs->trans('NoLinkedFirePermit') . '</span></td></tr>';
}

print '</table>';
print '</div>';
