<?php
/* Copyright (C) 2025 EVARISK <technique@evarisk.com>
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
 * \file    view/frontend/pwa_home.php
 * \ingroup digiriskdolibarr
 * \brief   Home screen of the DigiriskDolibarr PWA: counters and creation shortcuts.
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
require_once __DIR__ . '/../../class/preventionplan.class.php';
require_once __DIR__ . '/../../class/firepermit.class.php';
require_once __DIR__ . '/../../class/firepermitround.class.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_firepermitround.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_pwa.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_safetytalk.lib.php';

// Global variables definitions
global $conf, $db, $langs, $user;

// The home screen is the application entry point: reaching it only requires reading one of the objects
$canReadPreventionPlan = $user->hasRight('digiriskdolibarr', 'preventionplan', 'read');
$canReadFirePermit     = $user->hasRight('digiriskdolibarr', 'firepermit', 'read');
$canReadSafetyTalk     = isModEnabled('project') && $user->hasRight('projet', 'lire');
saturne_check_access($canReadPreventionPlan || $canReadFirePermit || $canReadSafetyTalk);

$listPreventionPlanUrl = dol_buildpath('/digiriskdolibarr/view/frontend/pwa_preventionplan_list.php', 1);
$listFirePermitUrl     = dol_buildpath('/digiriskdolibarr/view/frontend/pwa_firepermit_list.php', 1);
$listFireWatchUrl      = dol_buildpath('/digiriskdolibarr/view/frontend/pwa_firepermit_rounds.php', 1);

// Counters: one tile per status worth acting on, each linking to the matching filtered list
$homeTiles = [];
if ($canReadPreventionPlan) {
    $homeTiles[] = [
        'icon'  => 'fa-file-signature',
        'label' => $langs->transnoentities('PwaTilePreventionPlanInProgress'),
        'count' => digiriskPwaCountByStatus('PreventionPlan', PreventionPlan::STATUS_DRAFT),
        'url'   => $listPreventionPlanUrl . '?status=' . PreventionPlan::STATUS_DRAFT,
    ];
    $homeTiles[] = [
        'icon'  => 'fa-pen-nib',
        'label' => $langs->transnoentities('PwaTilePreventionPlanToSign'),
        'count' => digiriskPwaCountByStatus('PreventionPlan', PreventionPlan::STATUS_VALIDATED),
        'url'   => $listPreventionPlanUrl . '?status=' . PreventionPlan::STATUS_VALIDATED,
    ];
    $homeTiles[] = [
        'icon'  => 'fa-lock',
        'label' => $langs->transnoentities('PwaTilePreventionPlanLocked') ?: 'Plans validÃ©s',
        'count' => digiriskPwaCountByStatus('PreventionPlan', PreventionPlan::STATUS_LOCKED),
        'url'   => $listPreventionPlanUrl . '?status=' . PreventionPlan::STATUS_LOCKED,
    ];
}
if ($canReadFirePermit) {
    $homeTiles[] = [
        'icon'  => 'fa-fire-alt',
        'label' => $langs->transnoentities('PwaTileFirePermitInProgress'),
        'count' => digiriskPwaCountByStatus('FirePermit', FirePermit::STATUS_DRAFT),
        'url'   => $listFirePermitUrl . '?status=' . FirePermit::STATUS_DRAFT,
    ];
    $homeTiles[] = [
        'icon'  => 'fa-pen-nib',
        'label' => $langs->transnoentities('PwaTileFirePermitToSign'),
        'count' => digiriskPwaCountByStatus('FirePermit', FirePermit::STATUS_VALIDATED),
        'url'   => $listFirePermitUrl . '?status=' . FirePermit::STATUS_VALIDATED,
    ];
    $homeTiles[] = [
        'icon'  => 'fa-lock',
        'label' => $langs->transnoentities('PwaTileFirePermitLocked') ?: 'Permis validÃ©s',
        'count' => digiriskPwaCountByStatus('FirePermit', FirePermit::STATUS_LOCKED),
        'url'   => $listFirePermitUrl . '?status=' . FirePermit::STATUS_LOCKED,
    ];

    // Surveillance after the hot work: the rounds screen lists the most urgent first
    $fireWatchCounters = digiriskFirePermitRoundsCounters();
    $homeTiles[]       = [
        'icon'  => 'fa-walking',
        'label' => $langs->transnoentities('PwaTileFireWatchToDo'),
        'count' => $fireWatchCounters['toDo'],
        'url'   => $listFireWatchUrl,
    ];
    $homeTiles[] = [
        'icon'  => 'fa-user-shield',
        'label' => $langs->transnoentities('PwaTileFireWatchPermits'),
        'count' => $fireWatchCounters['watched'],
        'url'   => $listFireWatchUrl,
    ];
}
if ($canReadSafetyTalk) {
    $safetyTalkCounters = digiriskSafetyTalkHomeCounters($db, $user);
    $listSafetyTalkUrl  = dol_buildpath('/digiriskdolibarr/view/frontend/pwa_safetytalk_list.php', 1) . '?status=' . Project::STATUS_VALIDATED;
    $homeTiles[]        = [
        'icon'  => 'fa-comments',
        'label' => $langs->transnoentities('PwaTileSafetyTalkUpcoming'),
        'count' => $safetyTalkCounters['upcoming'],
        'url'   => dol_buildpath('/digiriskdolibarr/view/frontend/pwa_safetytalk_list.php', 1) . '?tab=planning',
    ];
    $homeTiles[] = [
        'icon'  => 'fa-pen-nib',
        'label' => $langs->transnoentities('PwaTileSafetyTalkToSign'),
        'count' => $safetyTalkCounters['toSign'],
        'url'   => $listSafetyTalkUrl,
    ];
}

// Tiles of the modules that are on (Digirisk > Modules)
$homeTiles = array_filter($homeTiles, function ($homeTile) {
    return digiriskdolibarr_feature_url_visible($homeTile['url']);
});

/*
 * View
 */

$title = $langs->trans('PwaNavHome');
digiriskPwaHeader($title);

$pwaHeaderTitle = $title;
require_once __DIR__ . '/../../core/tpl/frontend/digiriskdolibarr_pwa_header.tpl.php';

require __DIR__ . '/../../core/tpl/frontend/digiriskdolibarr_pwa_home.tpl.php';

require_once __DIR__ . '/../../core/tpl/frontend/digiriskdolibarr_pwa_bottom_nav.tpl.php';

llxFooter();
$db->close();