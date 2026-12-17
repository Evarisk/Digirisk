<?php
/* Copyright (C) 2026 EVARISK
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
 * \file    admin/modules.php
 * \ingroup digiriskdolibarr
 * \brief   Modules of Digirisk: the parts of the application shown in the current entity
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
require_once __DIR__ . '/../lib/digiriskdolibarr.lib.php';

global $conf, $db, $langs, $user;

// Load translation files required by the page
saturne_load_langs(['admin']);

// Get parameters
$action     = GETPOST('action', 'aZ09');
$backToPage = GETPOST('backtopage', 'alpha');

// Security check - Protection if external user
$permissionToRead  = $user->hasRight('digiriskdolibarr', 'adminpage', 'read');
$permissionToWrite = saturne_check_admin_write_access();
saturne_check_access($permissionToRead);

$features = digiriskdolibarr_features();

/*
 * Actions
 */

$action = digiriskdolibarr_check_admin_write_action($action, $permissionToWrite);

if (in_array($action, ['setfeature', 'setfeatures'], true)) {
    $states = [];
    if ($action == 'setfeature') {
        $states[GETPOST('feature', 'aZ09')] = GETPOSTINT('state') > 0;
    } elseif (GETPOST('choice', 'aZ09') == 'all') {
        $states = array_fill_keys(array_keys($features), true);
    } elseif (GETPOST('choice', 'aZ09') == 'essential') {
        $states = digiriskdolibarr_feature_essential_states();
    } elseif (GETPOST('choice', 'aZ09') == 'used') {
        $states = array_fill_keys(digiriskdolibarr_feature_unused(digiriskdolibarr_feature_usage()), false);
    }

    $error = 0;
    $db->begin();
    foreach ($states as $featureKey => $state) {
        if (digiriskdolibarr_feature_set($featureKey, $state) < 0) {
            $error++;
        }
    }
    if ($error) {
        $db->rollback();
        setEventMessages($langs->trans('Error'), [], 'errors');
    } else {
        $db->commit();
    }

    // The page that answered that its module was off, only on this site
    $isLocalPage = preg_match('#^/(?![/\\\\])#', $backToPage);
    header('Location: ' . ($isLocalPage ? $backToPage : $_SERVER['PHP_SELF']));
    exit;
}

$usage        = digiriskdolibarr_feature_usage();
$unusedKeys   = digiriskdolibarr_feature_unused($usage);
$enabledCount = count(array_filter(array_keys($features), 'digiriskdolibarr_feature_enabled'));

$featureGroups = [];
foreach (digiriskdolibarr_feature_groups() as $groupKey => $groupLabelKey) {
    $featureGroups[$groupKey] = ['label' => $langs->trans($groupLabelKey), 'cards' => []];
}
foreach ($features as $featureKey => $feature) {
    $missingModules = [];
    foreach ($feature['requires'] ?? [] as $requiredKey) {
        if (!digiriskdolibarr_feature_enabled($requiredKey)) {
            $missingModules[] = $langs->transnoentities(digiriskdolibarr_feature_label_key($requiredKey));
        }
    }

    $labelKey = digiriskdolibarr_feature_label_key($featureKey);
    $enabled  = digiriskdolibarr_feature_enabled($featureKey);

    $featureGroups[$feature['group']]['cards'][$featureKey] = [
        'icon'            => $feature['icon'],
        'label'           => $langs->transnoentities($labelKey),
        'description'     => $langs->transnoentities($labelKey . 'Description'),
        'enabled'         => $enabled,
        'usage'           => $usage[$featureKey] === null ? '' : $langs->transnoentities($labelKey . 'Usage', $usage[$featureKey]),
        'isUnused'        => in_array($featureKey, $unusedKeys, true),
        'hasMissingKey'   => $enabled && !empty($feature['setupKey']) && getDolGlobalString($feature['setupKey']) === '',
        'missingModules'  => implode(', ', $missingModules),
        'missingDolibarr' => !empty($feature['dolibarr']) && !isModEnabled($feature['dolibarr']) ? $langs->transnoentities('FeatureDolibarr' . ucfirst($feature['dolibarr'])) : '',
        'setupUrl'        => $enabled && !empty($feature['setup']) ? dol_buildpath('/digiriskdolibarr/' . $feature['setup'], 1) : '',
    ];
}

/*
 * View
 */

$title   = $langs->trans('ModuleSetup', 'DigiriskDolibarr');
$helpUrl = 'FR:Module_Digirisk#Configuration';

saturne_header(0, '', $title, $helpUrl);

$linkback = '<a href="' . DOL_URL_ROOT . '/admin/modules.php?restore_lastsearch_values=1">' . $langs->trans('BackToModuleList') . '</a>';
print load_fiche_titre($title, $linkback, 'title_setup');

$head = digiriskdolibarr_admin_prepare_head();
print saturne_get_tabs_head($head, 'modules', $title, 'digiriskdolibarr_color@digiriskdolibarr');

require_once dol_buildpath('/saturne/core/tpl/admin/admin_write_access_notice.tpl.php');

require_once __DIR__ . '/../core/tpl/feature/feature_list_view.tpl.php';

// Page end
print dol_get_fiche_end();
llxFooter();
$db->close();
