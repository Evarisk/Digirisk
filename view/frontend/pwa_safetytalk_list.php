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
 * \file    view/frontend/pwa_safetytalk_list.php
 * \ingroup digiriskdolibarr
 * \brief   Safety talks of every plan, in two tabs: their planning, and the talks plan by plan.
 */

// Load DigiriskDolibarr environment
if (file_exists('../digiriskdolibarr.main.inc.php')) {
    require_once __DIR__ . '/../digiriskdolibarr.main.inc.php';
} elseif (file_exists('../../digiriskdolibarr.main.inc.php')) {
    require_once __DIR__ . '/../../digiriskdolibarr.main.inc.php';
} else {
    die('Include of digiriskdolibarr main fails');
}

// Load DigiriskDolibarr libraries
require_once __DIR__ . '/../../lib/digiriskdolibarr_pwa.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_mobile.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_safetytalk_calendar.lib.php';

// Global variables definitions
global $conf, $db, $langs, $user;

// Load translation files required by the page
saturne_load_langs(['projects']);

// Security check
$permissiontoread = isModEnabled('project') && $user->hasRight('projet', 'lire');
$permissiontoadd  = isModEnabled('project') && $user->hasRight('projet', 'creer');
saturne_check_access($permissiontoread);

// Get parameters
$listSearch = trim(GETPOST('search', 'alphanohtml'));
$listStatus = GETPOST('status', 'alphanohtml');
$listPage   = max(0, GETPOSTINT('page'));
// A search or a filter is about the list, the rest opens on the planning
$safetyTalkTab = GETPOST('tab', 'aZ09');
if (!in_array($safetyTalkTab, ['planning', 'talks'], true)) {
    $safetyTalkTab = (GETPOSTISSET('search') || GETPOSTISSET('status') || GETPOSTISSET('page')) ? 'talks' : 'planning';
}

$listStatusOptions = [
    ''                              => $langs->transnoentities('AllStatus'),
    (string) Project::STATUS_VALIDATED => $langs->transnoentities('SafetyTalkStatusOpen'),
    (string) Project::STATUS_CLOSED    => $langs->transnoentities('SafetyTalkStatusClosed'),
];
if (!array_key_exists($listStatus, $listStatusOptions)) {
    $listStatus = '';
}

$calendar = [];
if ($safetyTalkTab === 'planning') {
    $calendar       = digiriskSafetyTalkBuildCalendar($db, $user, null);
    $calendarCycles = $permissiontoadd ? digiriskSafetyTalkWritableCycles($db, $user) : [];
    $calendarCreate = true;
} else {
    list($cycles, $listTotal, $listTotalPages) = digiriskSafetyTalkFetchCycles($db, $user, $listSearch, $listStatus, $listPage, DIGIRISKDOLIBARR_PWA_LIST_LIMIT);

    $listRows = [];
    foreach ($cycles as $cycle) {
        $listRows[] = [
            'cycle'       => $cycle,
            'url'         => dol_buildpath('/digiriskdolibarr/view/safetytalk/safetytalk_project.php', 1) . '?id=' . $cycle->id,
            'peopleCount' => count(digiriskSafetyTalkGetPeopleNames($db, $cycle, $langs)),
            'events'      => digiriskSafetyTalkCycleEvents($db, $cycle, false),
        ];
    }

    // The list of the PWA screens, with the talks of each plan in place of its cards
    $listCardsFile   = __DIR__ . '/../../core/tpl/frontend/safetytalk_plan_list.tpl.php';
    $listExtraParams = ['tab' => 'talks'];
    $listCreateLabel = $langs->transnoentities('SafetyTalkNewCycle');
}

$listCreateUrl = $permissiontoadd ? dol_buildpath('/digiriskdolibarr/view/safetytalk/safetytalk_project.php', 1) . '?action=create' : '';

/*
 * View
 */

$title = $langs->trans('SafetyTalks');
digiriskPwaHeader($title);

$pwaHeaderTitle = $title;
require_once __DIR__ . '/../../core/tpl/frontend/digiriskdolibarr_pwa_header.tpl.php';

print '<div class="pwa-container digirisk-pwa digirisk-safetytalk digirisk-safetytalk--wide">';
$safetyTalkTabUrl = $_SERVER['PHP_SELF'];
require __DIR__ . '/../../core/tpl/frontend/safetytalk_tabs.tpl.php';
if (!digiriskSafetyTalkSpreadAvailable()) {
    print '<div class="digirisk-safetytalk-warning"><i class="fas fa-exclamation-triangle"></i> ' . $langs->trans('SafetyTalkSpreadMissing') . '</div>';
}
if ($safetyTalkTab === 'planning') {
    if (empty($calendarCycles) && !dol_strlen($calendar['comingUrl']) && dol_strlen($listCreateUrl)) {
        print '<a class="digirisk-safetytalk-button digirisk-safetytalk-button--wide digirisk-safetytalk-start" href="' . dol_escape_htmltag($listCreateUrl) . '"><i class="fas fa-plus"></i> ' . $langs->trans('SafetyTalkNewCycle') . '</a>';
    }
    require __DIR__ . '/../../core/tpl/frontend/safetytalk_calendar.tpl.php';
} else {
    require __DIR__ . '/../../core/tpl/frontend/digiriskdolibarr_pwa_list.tpl.php';
}
print '</div>';

require_once __DIR__ . '/../../core/tpl/frontend/digiriskdolibarr_pwa_bottom_nav.tpl.php';

llxFooter();
$db->close();
