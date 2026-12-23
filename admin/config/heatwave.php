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
 * \file    admin/config/heatwave.php
 * \ingroup digiriskdolibarr
 * \brief   Measures of the company against intense heat, printed in its risk assessment documents.
 */

// Load DigiriskDolibarr environment
if (file_exists('../digiriskdolibarr.main.inc.php')) {
    require_once __DIR__ . '/../digiriskdolibarr.main.inc.php';
} elseif (file_exists('../../digiriskdolibarr.main.inc.php')) {
    require_once __DIR__ . '/../../digiriskdolibarr.main.inc.php';
} else {
    die('Include of digiriskdolibarr main fails');
}

global $conf, $db, $langs, $moduleName, $user;

// Libraries
require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';

require_once __DIR__ . '/../../lib/digiriskdolibarr.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_heatwave.lib.php';

// Translations
saturne_load_langs(['admin']);

// Parameters
$action     = GETPOST('action', 'aZ09');
$backtopage = GETPOST('backtopage', 'alpha');

// Security check - Protection if external user
$permissiontoread  = $user->hasRight('digiriskdolibarr', 'adminpage', 'read');
$permissiontowrite = saturne_check_admin_write_access();
saturne_check_access($permissiontoread);

$fields = digiriskdolibarr_heatwave_fields();

/*
 * Actions
 */

$action = digiriskdolibarr_check_admin_write_action($action, $permissiontowrite);

if ($action == 'update') {
    $error = 0;
    $db->begin();
    foreach ($fields as $group) {
        foreach ($group as $name => $field) {
            if (dolibarr_set_const($db, $field['const'], trim(GETPOST('heatwave_' . $name, 'alphanohtml')), 'chaine', 0, '', $conf->entity) < 0) {
                $error++;
            }
        }
    }
    if (dolibarr_set_const($db, DIGIRISK_HEATWAVE_DATE_CONST, (string) dol_now(), 'chaine', 0, '', $conf->entity) < 0) {
        $error++;
    }

    if ($error) {
        $db->rollback();
        setEventMessages($langs->trans('Error'), [], 'errors');
    } else {
        $db->commit();
        setEventMessages($langs->trans('SetupSaved'), []);
    }

    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

/*
 * View
 */

$title   = $langs->trans('ModuleSetup', $moduleName);
$helpUrl = 'FR:Module_Digirisk';

saturne_header(0, '', $title, $helpUrl);

// Subheader
$linkback = '<a href="' . ($backtopage ?: DOL_URL_ROOT . '/admin/modules.php?restore_lastsearch_values=1') . '">' . $langs->trans('BackToModuleList') . '</a>';
print load_fiche_titre($title, $linkback, 'title_setup');

// Configuration header
$head = digiriskdolibarr_admin_prepare_head();
print saturne_get_tabs_head($head, 'heatwave', $title, 'digiriskdolibarr_color@digiriskdolibarr');

require_once dol_buildpath('/saturne/core/tpl/admin/admin_write_access_notice.tpl.php');

$dateUpdate = getDolGlobalInt(DIGIRISK_HEATWAVE_DATE_CONST);

require_once __DIR__ . '/../../core/tpl/heatwave/heatwave_setup.tpl.php';

// Page end
print dol_get_fiche_end();
llxFooter();
$db->close();
