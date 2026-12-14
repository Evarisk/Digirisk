<?php
/* Copyright (C) 2021-2026 EVARISK <technique@evarisk.com>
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
 * \file    core/tpl/actionplan/actionplan_year_selector.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Year selector of the action plan history
 *
 * Variables expected from calling PHP:
 * - $actionPlanFilters    array  Criteria from digiriskActionPlanGetFilters(), year resolved
 * - $actionPlanYearCounts array  [year => number of corrective actions] from digiriskActionPlanGetYearCounts()
 * - $actionPlanTaskYears  array  [task id => ['year', 'progress', 'project']] from digiriskActionPlanGetProjectTaskYears()
 * - $projectId            int    Displayed project ID
 * - $duProjectId          int    Document Unique project ID
 * - $view                 string Current view ('kanban' or 'gantt')
 * - $db                   DoliDB
 * - $langs                Translate
 * - $user                 User
 */

$currentYear = (int) dol_print_date(dol_now(), '%Y');

// Only the closed action plans, the running year has its own tab
$pastYearCounts = array_filter($actionPlanYearCounts, function ($year) use ($currentYear) {
    return $year < $currentYear;
}, ARRAY_FILTER_USE_KEY);

// Switching year keeps the view, the displayed project, the criteria and the menu highlight
$yearUrl  = $_SERVER['PHP_SELF'] . '?view=' . urlencode($view) . '&projectid=' . (int) $projectId . '&period=history';
$yearUrl .= digiriskActionPlanFilterUrlParams($actionPlanFilters);
if (GETPOST('mainmenu', 'aZ09')) {
    $yearUrl .= '&mainmenu=' . urlencode(GETPOST('mainmenu', 'aZ09'));
}
if (GETPOST('leftmenu', 'aZ09')) {
    $yearUrl .= '&leftmenu=' . urlencode(GETPOST('leftmenu', 'aZ09'));
}
if (GETPOSTINT('idmenu') > 0) {
    $yearUrl .= '&idmenu=' . GETPOSTINT('idmenu');
}

// Projects the corrective actions of the displayed year come from
$yearProjectUrls = [];
foreach (digiriskActionPlanGetYearProjectIds($actionPlanTaskYears, (int) $actionPlanFilters['year']) as $yearProjectId) {
    $yearProject = new Project($db);
    if ($yearProject->fetch($yearProjectId) > 0) {
        $yearProjectUrls[] = $yearProject->getNomUrl(1) . ' <span class="ayb-project-title">' . dol_escape_htmltag($yearProject->title) . '</span>';
    }
}

// Tag bringing the projects of the previous years here, a project displayed on its own has nothing to do with it
$projectTag     = new Categorie($db);
$projectTagId   = digiriskActionPlanGetProjectTagId($db);
$showProjectTag = $projectTagId > 0 && $projectTag->fetch($projectTagId) > 0
    && ($projectId == $duProjectId || in_array((int) $projectId, digiriskActionPlanGetTaggedProjectIds($db), true));
?>

<div class="actionplan-year-bar">
    <span class="ayb-caption" title="<?php echo dol_escape_htmltag($langs->trans('ActionPlanYearRule')); ?>">
        <i class="fas fa-history"></i> <?php echo $langs->trans('ActionPlanHistoryYear'); ?>
    </span>
    <?php if (empty($pastYearCounts)) : ?>
        <span class="ayb-none"><?php echo $langs->trans('ActionPlanNoHistory'); ?></span>
    <?php else : ?>
        <div class="ayb-years">
            <?php foreach ($pastYearCounts as $year => $yearCount) : ?>
                <a class="ayb-year<?php echo ($year == $actionPlanFilters['year']) ? ' selected' : ''; ?>"
                   href="<?php echo dol_escape_htmltag($yearUrl . '&year=' . (int) $year); ?>">
                    <?php echo (int) $year; ?>
                    <span class="ayb-count"><?php echo (int) $yearCount; ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if (!empty($yearProjectUrls) || $showProjectTag) : ?>
        <div class="ayb-projects">
            <?php foreach ($yearProjectUrls as $yearProjectUrl) : ?>
                <span class="ayb-project"><?php echo $yearProjectUrl; ?></span>
            <?php endforeach; ?>
            <?php if ($showProjectTag) : ?>
                <?php // The closed projects are listed too, the ones of the previous years often are ?>
                <?php if ($user->hasRight('projet', 'lire')) : ?>
                    <a class="ayb-tag" href="<?php echo DOL_URL_ROOT . '/projet/list.php?search_category_project_list[]=' . (int) $projectTag->id . '&search_status=-1'; ?>" title="<?php echo dol_escape_htmltag($langs->trans('ActionPlanProjectTagHelp')); ?>"><i class="fas fa-tag"></i> <?php echo dol_escape_htmltag($projectTag->label); ?></a>
                <?php else : ?>
                    <span class="ayb-tag" title="<?php echo dol_escape_htmltag($langs->trans('ActionPlanProjectTagHelp')); ?>"><i class="fas fa-tag"></i> <?php echo dol_escape_htmltag($projectTag->label); ?></span>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
