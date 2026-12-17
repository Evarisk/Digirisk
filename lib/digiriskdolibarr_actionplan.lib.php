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
 * \file    lib/digiriskdolibarr_actionplan.lib.php
 * \ingroup digiriskdolibarr
 * \brief   Library files with common functions for the action plan (PAPRIPACT)
 *
 * The Kanban, the Gantt and the CSV export display the same corrective actions, so the
 * displayed year and the GP/UT, risk level and tag criteria are resolved here once instead of
 * in each consumer.
 */

/**
 * Read the action plan filter criteria from the request
 *
 * The displayed year comes from the tabs and not from the filter bar, so it survives a
 * "remove filter". It is read here anyway so every consumer receives one single criteria set;
 * digiriskActionPlanResolveYear() turns it into the year actually displayed.
 *
 * @return array Filters: element (GP/UT id), element_children (include the sub elements),
 *               scale (risk level 1 to 4), tags (category ids), period (current or history),
 *               year (asked calendar year)
 */
function digiriskActionPlanGetFilters(): array
{
    $scope = [
        'period' => GETPOST('period', 'aZ09') == 'history' ? 'history' : 'current',
        'year'   => GETPOSTINT('year'),
    ];

    // "Remove filter" wins over any criterion still posted by the form
    if (GETPOST('button_removefilter', 'alpha') || GETPOST('button_removefilter_x', 'alpha') || GETPOST('button_removefilter.x', 'alpha')) {
        return array_merge(['element' => 0, 'element_children' => 1, 'scale' => 0, 'tags' => []], $scope);
    }

    $tags = GETPOST('search_tags', 'array');
    $tags = is_array($tags) ? array_values(array_filter(array_map('intval', $tags))) : [];

    return array_merge([
        // The empty option of the GP/UT selector posts -1, it means "every GP/UT" like 0
        'element'          => max(0, GETPOSTINT('search_element')),
        // Sub elements are included by default: a GP is rarely interesting without its work units
        'element_children' => GETPOSTISSET('search_element_children') ? GETPOSTINT('search_element_children') : 1,
        'scale'            => GETPOSTINT('search_scale'),
        'tags'             => $tags,
    ], $scope);
}

/**
 * Return the calendar year a corrective action belongs to
 *
 * The CARSAT recommends the calendar year over the fiscal one, and an action belongs to the
 * year it is due in: the due date wins, then the start date, then the creation date so an
 * action carrying no date at all still shows up on the year it was written.
 *
 * @param  int $dateEnd      Due date of the corrective action
 * @param  int $dateStart    Start date
 * @param  int $dateCreation Creation date
 * @return int               Calendar year, 0 when the action carries no date at all
 */
function digiriskActionPlanGetTaskYear(int $dateEnd, int $dateStart = 0, int $dateCreation = 0): int
{
    foreach ([$dateEnd, $dateStart, $dateCreation] as $date) {
        if ($date > 0) {
            return (int) dol_print_date($date, '%Y');
        }
    }

    return 0;
}

/**
 * Return whether the late corrective actions are carried over to the running year
 *
 * Off by default: an action stays on the year it was due in, which is what a closed action
 * plan is read against. Once on, an unfinished action of a past year also shows up on the
 * running year so the year in progress holds everything left to do.
 *
 * @return bool True when the option is on
 */
function digiriskActionPlanCarriesOverLate(): bool
{
    return getDolGlobalInt('DIGIRISKDOLIBARR_ACTIONPLAN_CARRY_OVER_LATE') > 0;
}

/**
 * Return the action plan tag of the current entity
 *
 * Each entity has a tag of its own. The constant may hold the tag of another entity, when the
 * configuration of a model entity was copied to create this one: it is then not this entity's tag.
 *
 * @param  DoliDB $db Database handler
 * @return int        Tag id, 0 when the entity has none yet
 */
function digiriskActionPlanGetProjectTagId(DoliDB $db): int
{
    $tagId = getDolGlobalInt('DIGIRISKDOLIBARR_ACTIONPLAN_PROJECT_TAG');

    return $tagId > 0 ? digiriskActionPlanFetchEntityProjectTagId($db, $tagId) : 0;
}

/**
 * Return a project tag of the current entity, found by its id or by its name
 *
 * The tags shared between entities are left out: the same name may be used by every entity.
 *
 * @param  DoliDB $db    Database handler
 * @param  int    $tagId Tag id, 0 to find the tag by its name
 * @param  string $label Tag name
 * @return int           Tag id, 0 when not found
 */
function digiriskActionPlanFetchEntityProjectTagId(DoliDB $db, int $tagId, string $label = ''): int
{
    global $conf;

    require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';

    $category = new Categorie($db);

    $sql  = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'categorie';
    $sql .= ' WHERE entity = ' . ((int) $conf->entity);
    $sql .= '   AND type = ' . ((int) $category->MAP_ID['project']);
    $sql .= $tagId > 0 ? ' AND rowid = ' . $tagId : " AND label = '" . $db->escape($label) . "'";
    $sql .= ' ORDER BY rowid';

    $tagIds = digiriskActionPlanFetchProjectIds($db, $sql . $db->plimit(1));

    return $tagIds[0] ?? 0;
}

/**
 * Return the projects of the current entity carrying the action plan tag
 *
 * @param  DoliDB $db Database handler
 * @return array      Project ids, most recent project first
 */
function digiriskActionPlanGetTaggedProjectIds(DoliDB $db): array
{
    global $conf;

    $tagId = digiriskActionPlanGetProjectTagId($db);
    if ($tagId <= 0) {
        return [];
    }

    // A project shared by another entity belongs to the action plan of that entity
    $sql  = 'SELECT p.rowid FROM ' . MAIN_DB_PREFIX . 'categorie_project as cp';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet as p ON p.rowid = cp.fk_project';
    $sql .= ' WHERE cp.fk_categorie = ' . $tagId;
    $sql .= '   AND p.entity = ' . ((int) $conf->entity);
    $sql .= ' ORDER BY p.dateo DESC, p.rowid DESC';

    return digiriskActionPlanFetchProjectIds($db, $sql);
}

/**
 * Return the projects of the entity holding corrective actions of the risk assessment document
 *
 * A corrective action is written in the Document Unique project of its time, so these projects
 * are the action plans of the years before the tag existed. The environmental risks have a
 * project of their own, which is not part of the PAPRIPACT.
 *
 * @param  DoliDB $db Database handler
 * @return array      Project ids
 */
function digiriskActionPlanGetDUProjectIds(DoliDB $db): array
{
    global $conf;

    $sql  = 'SELECT DISTINCT p.rowid FROM ' . MAIN_DB_PREFIX . 'projet as p';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet_task as t ON t.fk_projet = p.rowid';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet_task_extrafields as te ON te.fk_object = t.rowid';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'digiriskdolibarr_risk as r ON r.rowid = te.fk_risk';
    $sql .= ' WHERE p.entity = ' . ((int) $conf->entity);
    $sql .= "   AND r.type = 'risk'";

    return digiriskActionPlanFetchProjectIds($db, $sql);
}

/**
 * Return the project ids selected by a query
 *
 * @param  DoliDB $db  Database handler
 * @param  string $sql Query selecting the rowid of the projects
 * @return array       Project ids
 */
function digiriskActionPlanFetchProjectIds(DoliDB $db, string $sql): array
{
    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_ERR);
        return [];
    }

    $projectIds = [];
    while ($obj = $db->fetch_object($resql)) {
        $projectIds[] = (int) $obj->rowid;
    }
    $db->free($resql);

    return $projectIds;
}

/**
 * Put the action plan tag on projects, the tag is created when it is missing
 *
 * The tag is known by its id, so renaming it changes nothing. Each entity has its own tag, even
 * when the tags are shared between entities. When it is created, the projects of the entity
 * already holding the corrective actions of the previous years receive it too. A tag of the same
 * name set up by hand in the entity is taken as it is, its projects were already chosen.
 *
 * @param  DoliDB $db         Database handler
 * @param  User   $user       Current user
 * @param  array  $projectIds Projects of the action plan
 * @return int                Id of the tag, 0 on failure
 */
function digiriskActionPlanTagProjects(DoliDB $db, User $user, array $projectIds): int
{
    global $conf, $langs;

    require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
    require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';
    require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';

    $projectTag = new Categorie($db);
    $tagId      = digiriskActionPlanGetProjectTagId($db);
    if ($tagId <= 0) {
        $langs->load('digiriskdolibarr@digiriskdolibarr');
        $tagLabel = $langs->transnoentities('ActionPlanProjectTag');

        $tagId = digiriskActionPlanFetchEntityProjectTagId($db, 0, $tagLabel);
        if ($tagId <= 0) {
            $projectTag->label     = $tagLabel;
            $projectTag->type      = 'project';
            $projectTag->fk_parent = digiriskActionPlanFetchEntityProjectTagId($db, 0, 'QHSE');

            $tagId = $projectTag->create($user);
            if ($tagId <= 0) {
                dol_syslog(__FUNCTION__ . ': ' . $projectTag->error, LOG_ERR);
                return 0;
            }
            $projectIds = array_merge($projectIds, digiriskActionPlanGetDUProjectIds($db));
        }

        dolibarr_set_const($db, 'DIGIRISKDOLIBARR_ACTIONPLAN_PROJECT_TAG', $tagId, 'integer', 0, '', $conf->entity);
    }

    if ($projectTag->fetch($tagId) <= 0) {
        dol_syslog(__FUNCTION__ . ': ' . $projectTag->error, LOG_ERR);
        return 0;
    }

    foreach (array_unique(array_map('intval', $projectIds)) as $projectId) {
        $project = new Project($db);
        if ($projectId > 0 && !$projectTag->containsObject('project', $projectId) && $project->fetch($projectId) > 0) {
            $projectTag->add_type($project, 'project');
        }
    }

    return (int) $projectTag->id;
}

/**
 * Return the projects whose corrective actions make up the displayed action plan
 *
 * The Document Unique is often given a new project every year: the tagged projects are read
 * together with the Document Unique one, as a single action plan split by year. Any other
 * project is displayed on its own. The tag gives no access, a project the user may not read is
 * left out.
 *
 * @param  DoliDB $db        Database handler
 * @param  User   $user      Current user
 * @param  int    $projectId Displayed project
 * @return array             Project ids, the displayed one first
 */
function digiriskActionPlanGetProjectIds(DoliDB $db, User $user, int $projectId): array
{
    if ($projectId <= 0) {
        return [];
    }

    $duProjectId = getDolGlobalInt('DIGIRISKDOLIBARR_DU_PROJECT');
    $planIds     = array_unique(array_filter(array_merge([$duProjectId], digiriskActionPlanGetTaggedProjectIds($db))));
    if (!in_array($projectId, $planIds, true)) {
        return [$projectId];
    }

    $projectIds = [$projectId];
    foreach (array_diff($planIds, [$projectId]) as $planId) {
        $project = new Project($db);
        if ($planId == $duProjectId || ($project->fetch($planId) > 0 && $project->restrictedProjectArea($user, 'read') > 0)) {
            $projectIds[] = $planId;
        }
    }

    return $projectIds;
}

/**
 * Return the projects offered by the project switcher of the action plan
 *
 * Only the projects of the action plan are offered: the Document Unique one and the ones carrying
 * the action plan tag. The displayed project stays in the list even outside the plan: a task card
 * opens the board on the project of its task.
 *
 * @param  DoliDB $db        Database handler
 * @param  User   $user      Current user
 * @param  int    $projectId Displayed project
 * @return array             Labels of the projects by id, sorted by ref
 */
function digiriskActionPlanGetSwitchProjects(DoliDB $db, User $user, int $projectId): array
{
    global $langs;

    $planIds    = digiriskActionPlanGetProjectIds($db, $user, getDolGlobalInt('DIGIRISKDOLIBARR_DU_PROJECT'));
    $projectIds = array_unique(array_filter(array_merge([$projectId], $planIds)));
    if (empty($projectIds)) {
        return [];
    }

    $sql  = 'SELECT p.rowid, p.ref, p.title, p.fk_statut, s.nom as name, s.name_alias';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'projet as p';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'societe as s ON s.rowid = p.fk_soc';
    $sql .= ' WHERE p.rowid IN (' . $db->sanitize(implode(',', $projectIds)) . ')';
    $sql .= ' ORDER BY p.ref ASC';

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_ERR);
        return [];
    }

    // Same wording as the project selector of Dolibarr
    $projects = [];
    while ($obj = $db->fetch_object($resql)) {
        $label = $obj->ref . ', ' . $obj->title;
        if (!empty($obj->name)) {
            $label .= ' - ' . $obj->name . (!empty($obj->name_alias) ? ' (' . $obj->name_alias . ')' : '');
        }
        if ($obj->fk_statut == Project::STATUS_DRAFT) {
            $label .= ' - ' . $langs->trans('Draft');
        } elseif ($obj->fk_statut == Project::STATUS_CLOSED) {
            $label .= ' - ' . $langs->trans('Closed');
        }
        $projects[(int) $obj->rowid] = $label;
    }
    $db->free($resql);

    return $projects;
}

/**
 * Return the corrective actions of the given projects
 *
 * @param  Task             $task        Task object
 * @param  array            $projectIds  Projects from digiriskActionPlanGetProjectIds()
 * @param  ExtraFields|null $extrafields Extra fields to load with the tasks
 * @return array                         Tasks
 */
function digiriskActionPlanGetTasks(Task $task, array $projectIds, ?ExtraFields $extrafields = null): array
{
    $tasks = [];
    foreach ($projectIds as $projectId) {
        $projectTasks = $task->getTasksArray(null, null, (int) $projectId, 0, 0, '', '-1', '', 0, 0, $extrafields);
        if (is_array($projectTasks)) {
            $tasks = array_merge($tasks, $projectTasks);
        }
    }

    return $tasks;
}

/**
 * Return the projects holding the corrective actions of a year
 *
 * @param  array $taskYears [task id => ['year', 'progress', 'project']] from digiriskActionPlanGetProjectTaskYears()
 * @param  int   $year      Calendar year
 * @return array            Project ids, the one holding most of the actions first
 */
function digiriskActionPlanGetYearProjectIds(array $taskYears, int $year): array
{
    $projectCounts = [];
    foreach ($taskYears as $taskYear) {
        if ($taskYear['year'] == $year) {
            $projectCounts[$taskYear['project']] = ($projectCounts[$taskYear['project']] ?? 0) + 1;
        }
    }
    arsort($projectCounts);

    return array_keys($projectCounts);
}

/**
 * Return the year and the progress of every corrective action of the given projects
 *
 * @param  DoliDB $db         Database handler
 * @param  array  $projectIds Projects from digiriskActionPlanGetProjectIds()
 * @return array              [task id => ['year' => int, 'progress' => int, 'project' => int]]
 */
function digiriskActionPlanGetProjectTaskYears(DoliDB $db, array $projectIds): array
{
    if (empty($projectIds)) {
        return [];
    }

    return digiriskActionPlanFetchTaskYears($db, 'fk_projet IN (' . implode(',', array_map('intval', $projectIds)) . ')');
}

/**
 * Return the year and the progress of the given corrective actions
 *
 * @param  DoliDB $db      Database handler
 * @param  array  $taskIDs Task ids
 * @return array           [task id => ['year' => int, 'progress' => int, 'project' => int]]
 */
function digiriskActionPlanGetTaskYears(DoliDB $db, array $taskIDs): array
{
    if (empty($taskIDs)) {
        return [];
    }

    return digiriskActionPlanFetchTaskYears($db, 'rowid IN (' . implode(',', array_map('intval', $taskIDs)) . ')');
}

/**
 * Return the year and the progress of the corrective actions matching a where clause
 *
 * The three dates are read at once so a task is dated the same way whether it comes from the
 * screen, from an export or from the document; the progress comes along, it is what tells a
 * late action from a closed one.
 *
 * @param  DoliDB $db          Database handler
 * @param  string $whereClause Where clause on the task table, built from integers only
 * @return array               [task id => ['year' => int, 'progress' => int, 'project' => int]]
 */
function digiriskActionPlanFetchTaskYears(DoliDB $db, string $whereClause): array
{
    $sql = 'SELECT rowid, fk_projet, datee, dateo, datec, progress FROM ' . MAIN_DB_PREFIX . 'projet_task WHERE ' . $whereClause;

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_ERR);
        return [];
    }

    $taskYears = [];
    while ($obj = $db->fetch_object($resql)) {
        $taskYears[(int) $obj->rowid] = [
            'year'     => digiriskActionPlanGetTaskYear((int) $db->jdate($obj->datee), (int) $db->jdate($obj->dateo), (int) $db->jdate($obj->datec)),
            'progress' => (int) $obj->progress,
            'project'  => (int) $obj->fk_projet,
        ];
    }
    $db->free($resql);

    return $taskYears;
}

/**
 * Return the years holding corrective actions, most recent first
 *
 * An action is counted on the year it is due in, carried over or not: the history keeps the
 * action plan of each year as it was written.
 *
 * @param  array $taskYears [task id => ['year', 'progress']] from digiriskActionPlanGetProjectTaskYears()
 * @return array            [year => number of corrective actions]
 */
function digiriskActionPlanGetYearCounts(array $taskYears): array
{
    $yearCounts = [];
    foreach ($taskYears as $taskYear) {
        if ($taskYear['year'] <= 0) {
            continue;
        }
        $yearCounts[$taskYear['year']] = ($yearCounts[$taskYear['year']] ?? 0) + 1;
    }
    krsort($yearCounts);

    return $yearCounts;
}

/**
 * Return whether a corrective action is displayed by the tab of a year
 *
 * @param  int $taskYear      Year of the action, from digiriskActionPlanGetTaskYear()
 * @param  int $progress      Progress percentage of the action
 * @param  int $displayedYear Year of the tab
 * @return bool               True when the action belongs to that year, carry over included
 */
function digiriskActionPlanTaskMatchesYear(int $taskYear, int $progress, int $displayedYear): bool
{
    if ($taskYear == $displayedYear) {
        return true;
    }

    return digiriskActionPlanIsCarriedOver($taskYear, $progress, $displayedYear);
}

/**
 * Return whether a corrective action is a late one carried over to the displayed year
 *
 * Only the running year receives them, a closed action plan is never rewritten by the actions
 * of the years before it.
 *
 * @param  int $taskYear      Year of the action, from digiriskActionPlanGetTaskYear()
 * @param  int $progress      Progress percentage of the action
 * @param  int $displayedYear Year of the tab
 * @return bool               True when the action is shown on a year later than its own
 */
function digiriskActionPlanIsCarriedOver(int $taskYear, int $progress, int $displayedYear): bool
{
    return digiriskActionPlanCarriesOverLate()
        && $taskYear > 0 && $taskYear < $displayedYear
        && $progress < 100
        && $displayedYear == (int) dol_print_date(dol_now(), '%Y');
}

/**
 * Resolve the year displayed by the action plan tabs
 *
 * The current year tab always shows the running calendar year, empty or not. The history tab
 * shows the asked year as long as it is a past year holding corrective actions, and falls back
 * on the most recent past one; with no history at all it lands on last year, so the board is
 * empty next to the "no history" message instead of showing every corrective action.
 *
 * @param  array $filters    Filters from digiriskActionPlanGetFilters()
 * @param  array $yearCounts Years from digiriskActionPlanGetYearCounts()
 * @return array             Filters carrying the displayed year
 */
function digiriskActionPlanResolveYear(array $filters, array $yearCounts): array
{
    $currentYear = (int) dol_print_date(dol_now(), '%Y');

    if ($filters['period'] != 'history') {
        $filters['year'] = $currentYear;

        return $filters;
    }

    $pastYears = array_values(array_filter(array_keys($yearCounts), function ($year) use ($currentYear) {
        return $year < $currentYear;
    }));

    if (empty($filters['year']) || !in_array((int) $filters['year'], $pastYears, true)) {
        // Years are sorted from the most recent one, which is the last closed action plan
        $filters['year'] = !empty($pastYears) ? $pastYears[0] : $currentYear - 1;
    }

    return $filters;
}

/**
 * Return whether at least one filter bar criterion is active
 *
 * The displayed year is left out on purpose: it is the tab, not a filter, so it neither turns
 * the count red nor raises the "remove filter" button.
 *
 * @param  array $filters Filters from digiriskActionPlanGetFilters()
 * @return bool           True if the filter bar restricts the task list
 */
function digiriskActionPlanHasFilters(array $filters): bool
{
    return !empty($filters['element']) || !empty($filters['scale']) || !empty($filters['tags']);
}

/**
 * Return whether the task list is restricted, by the filter bar or by the displayed year
 *
 * @param  array $filters Filters from digiriskActionPlanGetFilters()
 * @return bool           True if digiriskActionPlanFilterTasks() has something to drop
 */
function digiriskActionPlanHasCriteria(array $filters): bool
{
    return digiriskActionPlanHasFilters($filters) || !empty($filters['year']);
}

/**
 * Return the hidden inputs carrying the current filters through a form (exports, view switch)
 *
 * @param  array  $filters Filters from digiriskActionPlanGetFilters()
 * @return string          HTML hidden inputs
 */
function digiriskActionPlanFilterHiddenInputs(array $filters): string
{
    $out  = '<input type="hidden" name="period" value="' . dol_escape_htmltag($filters['period']) . '">';
    $out .= '<input type="hidden" name="year" value="' . (int) $filters['year'] . '">';
    $out .= '<input type="hidden" name="search_element" value="' . (int) $filters['element'] . '">';
    $out .= '<input type="hidden" name="search_element_children" value="' . (int) $filters['element_children'] . '">';
    $out .= '<input type="hidden" name="search_scale" value="' . (int) $filters['scale'] . '">';
    foreach ($filters['tags'] as $tagID) {
        $out .= '<input type="hidden" name="search_tags[]" value="' . (int) $tagID . '">';
    }

    return $out;
}

/**
 * Return the filter bar criteria as url parameters, for the tab and year links
 *
 * The displayed year is left out: every link carrying these parameters sets its own one.
 *
 * @param  array  $filters Filters from digiriskActionPlanGetFilters()
 * @return string          Url parameters, each one starting with an ampersand
 */
function digiriskActionPlanFilterUrlParams(array $filters): string
{
    $out  = '&search_element=' . (int) $filters['element'];
    $out .= '&search_element_children=' . (int) $filters['element_children'];
    $out .= '&search_scale=' . (int) $filters['scale'];
    foreach ($filters['tags'] as $tagID) {
        $out .= '&search_tags[]=' . (int) $tagID;
    }

    return $out;
}

/**
 * Return the GP/UT tree of the current entity, ordered as the organization navigation
 *
 * @param  DoliDB $db Database handler
 * @return array      ['flat' => [id => ['ref', 'label', 'type', 'depth']], 'children' => [parent id => [child ids]]]
 * @throws Exception
 */
function digiriskActionPlanGetElementTree(DoliDB $db): array
{
    require_once __DIR__ . '/../class/digiriskelement.class.php';

    $digiriskElement = new DigiriskElement($db);
    $activeElements  = $digiriskElement->getActiveDigiriskElements('current');
    if (!is_array($activeElements) || empty($activeElements)) {
        return ['flat' => [], 'children' => []];
    }

    // Elements moved to the trash are still validated on old instances, drop the whole trash branch
    $trashID = getDolGlobalInt('DIGIRISKDOLIBARR_DIGIRISKELEMENT_TRASH');
    if ($trashID > 0) {
        $trashedElements = $digiriskElement->fetchDigiriskElementFlat($trashID, $activeElements, 'current', true);
        $activeElements  = array_diff_key($activeElements, $trashedElements);
        if (empty($activeElements)) {
            return ['flat' => [], 'children' => []];
        }
    }

    $flat     = [];
    $children = [];
    foreach ($digiriskElement->fetchDigiriskElementFlat(0, $activeElements, 'current') as $elementID => $flatElement) {
        $object                 = $flatElement['object'];
        $flat[(int) $elementID] = [
            'ref'   => $object->ref,
            'label' => $object->label,
            'type'  => $object->element_type,
            'depth' => (int) $flatElement['depth'],
        ];
        $children[(int) $object->fk_parent][] = (int) $elementID;
    }

    return ['flat' => $flat, 'children' => $children];
}

/**
 * Return a GP/UT and, optionally, all its descendants
 *
 * @param  array $elementTree     Tree from digiriskActionPlanGetElementTree()
 * @param  int   $elementID       Selected GP/UT
 * @param  bool  $includeChildren Add the whole sub tree
 * @return array                  Element ids
 */
function digiriskActionPlanGetElementBranch(array $elementTree, int $elementID, bool $includeChildren): array
{
    if ($elementID <= 0) {
        return [];
    }
    if (!$includeChildren) {
        return [$elementID];
    }

    $branch  = [];
    $toVisit = [$elementID];
    while (!empty($toVisit)) {
        $currentID = array_pop($toVisit);
        if (isset($branch[$currentID])) {
            continue;
        }
        $branch[$currentID] = $currentID;
        foreach ($elementTree['children'][$currentID] ?? [] as $childID) {
            $toVisit[] = $childID;
        }
    }

    return array_values($branch);
}

/**
 * Return the risk linked to each action plan task
 *
 * @param  DoliDB $db      Database handler
 * @param  array  $taskIDs Task ids
 * @return array           [task id => risk id]
 */
function digiriskActionPlanGetTaskRisks(DoliDB $db, array $taskIDs): array
{
    if (empty($taskIDs)) {
        return [];
    }

    $sql  = 'SELECT fk_object, fk_risk FROM ' . MAIN_DB_PREFIX . 'projet_task_extrafields';
    $sql .= ' WHERE fk_risk > 0 AND fk_object IN (' . implode(',', array_map('intval', $taskIDs)) . ')';

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_ERR);
        return [];
    }

    $taskRisks = [];
    while ($obj = $db->fetch_object($resql)) {
        $taskRisks[(int) $obj->fk_object] = (int) $obj->fk_risk;
    }
    $db->free($resql);

    return $taskRisks;
}

/**
 * Return the GP/UT carrying each risk
 *
 * @param  DoliDB $db      Database handler
 * @param  array  $riskIDs Risk ids
 * @return array           [risk id => digirisk element id]
 */
function digiriskActionPlanGetRiskElements(DoliDB $db, array $riskIDs): array
{
    if (empty($riskIDs)) {
        return [];
    }

    $sql  = 'SELECT rowid, fk_element FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_risk';
    $sql .= ' WHERE rowid IN (' . implode(',', array_map('intval', $riskIDs)) . ')';

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_ERR);
        return [];
    }

    $riskElements = [];
    while ($obj = $db->fetch_object($resql)) {
        $riskElements[(int) $obj->rowid] = (int) $obj->fk_element;
    }
    $db->free($resql);

    return $riskElements;
}

/**
 * Return the risk level (1 to 4) of the last validated evaluation of each risk
 *
 * Same thresholds as RiskAssessment::getEvaluationScale(), resolved in one query
 * instead of one fetchFromParent() per risk.
 *
 * @param  DoliDB $db      Database handler
 * @param  array  $riskIDs Risk ids
 * @return array           [risk id => scale]
 */
function digiriskActionPlanGetRiskScales(DoliDB $db, array $riskIDs): array
{
    if (empty($riskIDs)) {
        return [];
    }

    require_once __DIR__ . '/../class/riskanalysis/riskassessment.class.php';

    $sql  = 'SELECT fk_risk, cotation FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_riskassessment';
    $sql .= ' WHERE status = ' . RiskAssessment::STATUS_VALIDATED;
    $sql .= '   AND fk_risk IN (' . implode(',', array_map('intval', $riskIDs)) . ')';
    $sql .= ' ORDER BY date_creation DESC, rowid DESC';

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_ERR);
        return [];
    }

    $riskScales = [];
    while ($obj = $db->fetch_object($resql)) {
        $riskID = (int) $obj->fk_risk;
        if (isset($riskScales[$riskID])) {
            continue; // Rows are sorted, the first one seen is the last evaluation
        }
        $riskScales[$riskID] = digiriskActionPlanGetScaleFromCotation((int) $obj->cotation);
    }
    $db->free($resql);

    return $riskScales;
}

/**
 * Return the risk level matching a cotation
 *
 * @param  int $cotation Cotation of the evaluation
 * @return int           Scale between 1 and 4
 */
function digiriskActionPlanGetScaleFromCotation(int $cotation): int
{
    if ($cotation >= 80) {
        return 4;
    }
    if ($cotation >= 51) {
        return 3;
    }
    if ($cotation >= 48) {
        return 2;
    }

    return 1;
}

/**
 * Return the tags set on each action plan task
 *
 * @param  DoliDB $db      Database handler
 * @param  array  $taskIDs Task ids
 * @return array           [task id => [category id, ...]]
 */
function digiriskActionPlanGetTaskCategories(DoliDB $db, array $taskIDs): array
{
    if (empty($taskIDs)) {
        return [];
    }

    $sql  = 'SELECT fk_project_task, fk_categorie FROM ' . MAIN_DB_PREFIX . 'categorie_project_task';
    $sql .= ' WHERE fk_project_task IN (' . implode(',', array_map('intval', $taskIDs)) . ')';

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_ERR);
        return [];
    }

    $taskCategories = [];
    while ($obj = $db->fetch_object($resql)) {
        $taskCategories[(int) $obj->fk_project_task][] = (int) $obj->fk_categorie;
    }
    $db->free($resql);

    return $taskCategories;
}

/**
 * Keep only the tasks matching the GP/UT, risk level and tag criteria
 *
 * A task without linked risk carries neither GP/UT nor risk level, so it is dropped as soon
 * as one of those two criteria is set. The displayed year comes first, it is the tab the other
 * criteria refine.
 *
 * @param  DoliDB $db          Database handler
 * @param  array  $taskIDs     Task ids to filter
 * @param  array  $filters     Filters from digiriskActionPlanGetFilters()
 * @param  array  $elementTree Tree from digiriskActionPlanGetElementTree()
 * @return array               Matching task ids, in the given order
 * @throws Exception
 */
function digiriskActionPlanFilterTasks(DoliDB $db, array $taskIDs, array $filters, array $elementTree = []): array
{
    if (empty($taskIDs) || !digiriskActionPlanHasCriteria($filters)) {
        return $taskIDs;
    }

    $keptTaskIDs = $taskIDs;

    if (!empty($filters['year'])) {
        $taskYears   = digiriskActionPlanGetTaskYears($db, $keptTaskIDs);
        $keptTaskIDs = array_values(array_filter($keptTaskIDs, function ($taskID) use ($taskYears, $filters) {
            $taskYear = $taskYears[$taskID] ?? ['year' => 0, 'progress' => 0];
            return digiriskActionPlanTaskMatchesYear($taskYear['year'], $taskYear['progress'], (int) $filters['year']);
        }));
    }

    if (!empty($keptTaskIDs) && (!empty($filters['element']) || !empty($filters['scale']))) {
        $taskRisks = digiriskActionPlanGetTaskRisks($db, $keptTaskIDs);
        $riskIDs   = array_values(array_unique($taskRisks));

        if (!empty($filters['element'])) {
            if (empty($elementTree)) {
                $elementTree = digiriskActionPlanGetElementTree($db);
            }
            $branch       = digiriskActionPlanGetElementBranch($elementTree, (int) $filters['element'], !empty($filters['element_children']));
            $riskElements = digiriskActionPlanGetRiskElements($db, $riskIDs);
            $keptTaskIDs  = array_values(array_filter($keptTaskIDs, function ($taskID) use ($taskRisks, $riskElements, $branch) {
                $riskID = $taskRisks[$taskID] ?? 0;
                return $riskID > 0 && in_array($riskElements[$riskID] ?? 0, $branch, true);
            }));
        }

        if (!empty($filters['scale']) && !empty($keptTaskIDs)) {
            $riskScales  = digiriskActionPlanGetRiskScales($db, $riskIDs);
            $keptTaskIDs = array_values(array_filter($keptTaskIDs, function ($taskID) use ($taskRisks, $riskScales, $filters) {
                $riskID = $taskRisks[$taskID] ?? 0;
                return $riskID > 0 && ($riskScales[$riskID] ?? 0) == (int) $filters['scale'];
            }));
        }
    }

    if (!empty($filters['tags']) && !empty($keptTaskIDs)) {
        $taskCategories = digiriskActionPlanGetTaskCategories($db, $keptTaskIDs);
        $keptTaskIDs    = array_values(array_filter($keptTaskIDs, function ($taskID) use ($taskCategories, $filters) {
            return !empty(array_intersect($taskCategories[$taskID] ?? [], $filters['tags']));
        }));
    }

    return $keptTaskIDs;
}

/**
 * Return the Kanban columns of the action plan
 *
 * Two sources: the percentage thresholds of the module configuration, which is the historical
 * behaviour and stays the default, or the column dictionary once the configuration points to it.
 * The dictionary is ignored when it holds no active column, so a board is never left empty.
 *
 * @param  DoliDB $db Database handler
 * @return array      Ordered columns: [['key', 'label', 'icon', 'color', 'min', 'max'], ...]
 */
function digiriskActionPlanGetKanbanColumns(DoliDB $db): array
{
    global $langs;

    if (getDolGlobalString('DIGIRISKDOLIBARR_KANBAN_COLUMN_SOURCE') == 'dictionary') {
        $dictionaryColumns = digiriskActionPlanGetDictionaryColumns($db);
        if (!empty($dictionaryColumns)) {
            return $dictionaryColumns;
        }
    }

    $draftMax    = getDolGlobalInt('DIGIRISKDOLIBARR_KANBAN_DRAFT_MAX', 0);
    $progressMax = getDolGlobalInt('DIGIRISKDOLIBARR_KANBAN_PROGRESS_MAX', 80);
    $controlMax  = getDolGlobalInt('DIGIRISKDOLIBARR_KANBAN_CONTROL_MAX', 99);

    return [
        ['key' => 'draft',    'label' => $langs->trans('ColumnDraft'),      'icon' => 'fa-pencil-alt', 'color' => '#999999', 'min' => 0,                'max' => $draftMax],
        ['key' => 'progress', 'label' => $langs->trans('ColumnInProgress'), 'icon' => 'fa-play',       'color' => '#e9ad4f', 'min' => $draftMax + 1,    'max' => $progressMax],
        ['key' => 'control',  'label' => $langs->trans('ColumnInControl'),  'icon' => 'fa-search',     'color' => '#3085d6', 'min' => $progressMax + 1, 'max' => $controlMax],
        ['key' => 'done',     'label' => $langs->trans('ColumnDone'),       'icon' => 'fa-check',      'color' => '#47e58e', 'min' => 100,              'max' => 100],
    ];
}

/**
 * Return the active columns of the action plan column dictionary
 *
 * The seeded rows carry a translation key as label, a renamed one carries free text:
 * trans() returns the key unchanged when it is not a translation, so both work.
 *
 * @param  DoliDB $db Database handler
 * @return array      Ordered columns, empty when the dictionary holds no active row
 */
function digiriskActionPlanGetDictionaryColumns(DoliDB $db): array
{
    global $langs;

    $sql  = 'SELECT rowid, ref, label, progress_min, progress_max, color, picto FROM ' . MAIN_DB_PREFIX . 'c_digiriskdolibarr_actionplan_column';
    $sql .= ' WHERE active = 1';
    $sql .= '   AND entity IN (0, ' . getEntity('c_digiriskdolibarr_actionplan_column') . ')';
    $sql .= ' ORDER BY position ASC, rowid ASC';

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_ERR);
        return [];
    }

    $columns = [];
    while ($obj = $db->fetch_object($resql)) {
        $columns[] = [
            'key'   => 'dict' . (int) $obj->rowid,
            'label' => $langs->trans($obj->label),
            'icon'  => !empty($obj->picto) ? $obj->picto : 'fa-columns',
            'color' => !empty($obj->color) ? $obj->color : '#999999',
            'min'   => (int) $obj->progress_min,
            'max'   => (int) $obj->progress_max,
        ];
    }
    $db->free($resql);

    return $columns;
}

/**
 * Return the column a progress percentage falls in
 *
 * Dictionary ranges may leave holes, so a percentage matching no range falls back on the last
 * column starting below it, and on the first column when it stands before every range.
 *
 * @param  array $columns  Columns from digiriskActionPlanGetKanbanColumns()
 * @param  int   $progress Progress percentage of the corrective action
 * @return array           Matching column, empty array when there is no column at all
 */
function digiriskActionPlanGetColumnForProgress(array $columns, int $progress): array
{
    if (empty($columns)) {
        return [];
    }

    $fallbackColumn = [];
    foreach ($columns as $column) {
        if ($progress >= $column['min'] && $progress <= $column['max']) {
            return $column;
        }
        if ($progress > $column['max']) {
            $fallbackColumn = $column;
        }
    }

    return !empty($fallbackColumn) ? $fallbackColumn : $columns[0];
}
