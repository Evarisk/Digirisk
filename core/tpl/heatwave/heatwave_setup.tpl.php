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
 * \file    core/tpl/heatwave/heatwave_setup.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Form of the measures against intense heat
 */

/**
 * The following vars must be defined :
 * Global    : $langs
 * Variables : $fields (digiriskdolibarr_heatwave_fields()), $dateUpdate (last save, 0 when the measures were never
 *             saved), $permissiontowrite
 */

print '<p class="opacitymedium">' . $langs->trans('HeatWaveIntro') . '</p>';

if ($dateUpdate > 0) {
    print info_admin($langs->trans('HeatWaveSavedOn', dol_print_date($dateUpdate, 'day', 'tzuser')), 0, 0, 'info', '');
} else {
    print info_admin($langs->trans('HeatWaveNeverSaved'), 0, 0, 'warning', '', '', 'warning');
}

print '<form method="POST" action="' . dol_escape_htmltag($_SERVER['PHP_SELF']) . '" class="digirisk-heatwave">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="update">';

foreach (['levels' => 'HeatWaveLevels', 'topics' => 'HeatWaveTopics'] as $group => $groupTitle) {
    print load_fiche_titre($langs->trans($groupTitle), '', '');
    print '<table class="noborder centpercent editmode">';
    print '<tr class="liste_titre">';
    print '<td class="titlefield">' . $langs->trans('Name') . '</td>';
    print '<td>' . $langs->trans('HeatWaveOneMeasurePerLine') . '</td>';
    print '</tr>';

    foreach ($fields[$group] as $name => $field) {
        $suggestion = $langs->transnoentities($field['label'] . 'Default');
        // Once saved, a text left empty stays empty: the suggestion only shows as a placeholder
        $value      = $dateUpdate > 0 ? getDolGlobalString($field['const']) : $suggestion;

        print '<tr class="oddeven">';
        print '<td class="tdtop">';
        print '<label for="heatwave_' . $name . '">';
        if ($group == 'levels') {
            print '<span class="digirisk-heatwave__level digirisk-heatwave__level--' . $name . '">' . $langs->trans($field['label']) . '</span>';
            print '<br><span class="opacitymedium">' . $langs->trans($field['meaning']) . '</span>';
        } else {
            print '<strong>' . $langs->trans($field['label']) . '</strong>';
            print '<br><span class="opacitymedium">' . $langs->trans('HeatWaveArticle', $field['article']) . '</span>';
        }
        print '</label>';
        print '</td>';
        print '<td><textarea id="heatwave_' . $name . '" name="heatwave_' . $name . '" class="centpercent" rows="' . (count(digiriskdolibarr_heatwave_lines($suggestion)) + 2) . '" placeholder="' . dol_escape_htmltag($suggestion, 0, 1) . '"' . ($permissiontowrite ? '' : ' disabled') . '>' . dol_escape_htmltag($value, 0, 1) . '</textarea></td>';
        print '</tr>';
    }

    print '</table>';
}

if ($permissiontowrite) {
    print '<div class="center"><input type="submit" class="button" name="save" value="' . $langs->trans('Save') . '"></div>';
}
print '</form>';
