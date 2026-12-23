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
 * \file    core/tpl/digiriskelement/digiriskelement_inherited_evaluators_view.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Read-only list of the evaluators of the GP/UT above an element - issue #3510
 *
 * Rendered by view/digiriskelement/digiriskelement_evaluator.php (inherits its scope). Expects:
 * - DigiriskElement $object
 */

// Protection to avoid direct call of template
if (empty($conf) || !is_object($conf)) {
    print 'Error, template page cannot be called as URL';
    exit;
}

$inheritedEvaluators = Evaluator::getInheritedEvaluators($object);
$parentElements      = [];

print '<div class="fichecenter inherited-evaluator-list">';
print load_fiche_titre($langs->trans('InheritedEvaluatorList') . '<span class="opacitymedium colorblack paddingleft">(' . count($inheritedEvaluators) . ')</span>', '', '');

print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
foreach (['ParentElement', 'Ref', 'EvaluationDuration', 'AssignmentDate', 'UserAssigned', 'PostOrFunction'] as $label) {
    print '<td>' . $langs->trans($label) . '</td>';
}
print '</tr>';

foreach ($inheritedEvaluators as $inheritedEvaluator) {
    $parentId = (int) $inheritedEvaluator->fk_parent;
    if (!isset($parentElements[$parentId])) {
        $parentElements[$parentId] = new DigiriskElement($db);
        $parentElements[$parentId]->fetch($parentId);
    }
    $inheritedUser = new User($db);
    $isReferent    = !empty($inheritedEvaluator->is_referent);
    // They are managed on the tab of their own GP/UT
    $evaluatorUrl  = dol_buildpath('/digiriskdolibarr/view/digiriskelement/digiriskelement_evaluator.php', 1) . '?id=' . $parentId;

    print '<tr class="oddeven">';
    print '<td>' . $parentElements[$parentId]->getNomUrl(1, 'blank', 0, '', -1, 1) . '</td>';
    print '<td class="nowraponall"><a href="' . $evaluatorUrl . '">' . dol_escape_htmltag($inheritedEvaluator->ref) . '</a></td>';
    print '<td>' . ((int) $inheritedEvaluator->duration) . ' min</td>';
    print '<td>' . dol_print_date($inheritedEvaluator->assignment_date, 'day', 'tzuser') . '</td>';
    print '<td class="nowraponall"><button type="button" class="evaluator-referent" aria-pressed="' . ($isReferent ? 'true' : 'false') . '" title="' . dol_escape_htmltag($langs->trans('Referent')) . '" disabled><i class="' . ($isReferent ? 'fas' : 'far') . ' fa-star"></i></button>';
    print ($inheritedUser->fetch((int) $inheritedEvaluator->fk_user) > 0 ? $inheritedUser->getNomUrl(1) : '') . '</td>';
    print '<td>' . dol_escape_htmltag((string) $inheritedEvaluator->job) . '</td>';
    print '</tr>';
}
if (empty($inheritedEvaluators)) {
    print '<tr><td colspan="6" class="opacitymedium">' . $langs->trans('NoRecordFound') . '</td></tr>';
}

print '</table>';
print '</div>';
print '</div>';
