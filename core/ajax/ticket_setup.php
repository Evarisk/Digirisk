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
 * \file    core/ajax/ticket_setup.php
 * \ingroup digiriskdolibarr
 * \brief   Saves one change of the guided setup of the public ticket interface, and returns the page parts redrawn:
 *          {success: bool, message: string, selected: int, canvas: string, panel: string}
 */

if (!defined('NOTOKENRENEWAL')) {
    define('NOTOKENRENEWAL', '1');
}
if (!defined('NOREQUIREMENU')) {
    define('NOREQUIREMENU', '1');
}

// Load DigiriskDolibarr environment
if (file_exists('../../digiriskdolibarr.main.inc.php')) {
    require_once __DIR__ . '/../../digiriskdolibarr.main.inc.php';
} else {
    die('Include of digiriskdolibarr main fails');
}

require_once __DIR__ . '/../../lib/digiriskdolibarr.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_ticket_setup.lib.php';

global $conf, $db, $langs, $user;

saturne_load_langs(['admin', 'errors', 'ticket', 'categories']);

top_httphead('application/json');

$permissionToWrite       = $user->hasRight('categorie', 'creer') && $user->hasRight('digiriskdolibarr', 'ticket', 'categoryconfig');
$permissionToDelete      = $permissionToWrite && $user->hasRight('categorie', 'supprimer');
$permissionToWriteGlobal = $permissionToWrite && saturne_check_admin_write_access();

$action     = GETPOST('action', 'aZ09');
$categoryId = GETPOSTINT('id');
$error      = '';
$result     = -1;

$setup = $permissionToWrite ? digiriskdolibarr_ticket_setup_load($categoryId) : null;
// A category outside of the tree falls back on the main one to be shown, never to be written
if (!$permissionToWrite || !$setup || $setup['selected']->id != $categoryId) {
    print json_encode(['success' => false, 'message' => $langs->transnoentities($permissionToWrite ? 'ErrorRecordNotFound' : 'NotEnoughPermissions')]);
    exit;
}

switch ($action) {
    case 'select':
        $result = 1;
        break;

    case 'setField':
        $result = digiriskdolibarr_ticket_setup_set_field($setup, GETPOST('key', 'aZ09'), GETPOST('state', 'aZ09'));
        break;

    case 'setOrder':
        $knownKeys = array_column(array_merge($setup['fields'], $setup['hiddenFields']), 'key');
        $order     = array_values(array_intersect(GETPOST('keys', 'array'), $knownKeys));
        $result    = empty($order) ? -1 : digiriskdolibarr_ticket_setup_save_config($setup['selected'], ['order' => array_merge($order, array_values(array_diff($knownKeys, $order)))]);
        break;

    case 'addField':
        $result = digiriskdolibarr_ticket_setup_add_field($setup, GETPOST('label', 'alphanohtml'), GETPOST('type', 'aZ09'), GETPOST('values', 'alphanohtml'), $error);
        break;

    case 'setOption':
        $result = digiriskdolibarr_ticket_setup_set_option($setup, GETPOST('option', 'aZ09'), $error);
        break;

    case 'setGlobalOption':
        if ($permissionToWriteGlobal) {
            $result = digiriskdolibarr_ticket_setup_set_global_option(GETPOST('option', 'aZ09'), $error);
        } else {
            $error = $langs->transnoentities('NotEnoughPermissions');
        }
        break;

    case 'addCategory':
        // Under the main category a register, under a register one of its choices: nothing deeper is ever offered
        $parentId = GETPOSTINT('parent');
        $label    = trim(GETPOST('label', 'alphanohtml'));
        if ($label === '') {
            $error = $langs->transnoentities('ErrorFieldRequired', $langs->transnoentities('TicketSetupName'));
        } elseif ($parentId == $setup['main']->id || isset($setup['registers'][$parentId])) {
            $colors              = digiriskdolibarr_ticket_setup_colors();
            $category            = new Categorie($db);
            $category->label     = $label;
            $category->type      = Categorie::TYPE_TICKET;
            $category->fk_parent = $parentId;
            $category->visible   = 1;
            $category->color     = $parentId == $setup['main']->id ? $colors[count($setup['registers']) % count($colors)] : '';
            $result              = $category->create($user);
            $categoryId          = $result > 0 ? $result : $categoryId;
            $error               = $result > 0 ? '' : ($category->error ?: $langs->transnoentities('TicketSetupNameAlreadyUsed', $label));
        }
        break;

    case 'deleteCategory':
        if (!$permissionToDelete || $setup['depth'] == 0) {
            $error = $langs->transnoentities('NotEnoughPermissions');
            break;
        }
        // The declarations already filed would lose their register
        $nbTickets = digiriskdolibarr_ticket_setup_count_tickets($setup['selected']);
        if ($nbTickets != 0) {
            $error = $langs->transnoentities('TicketSetupDeleteRefused', $nbTickets);
            break;
        }
        $db->begin();
        $result = 1;
        // Deleting a category moves the ones under it one level up: the choices would become registers
        foreach ($setup['depth'] == 1 ? $setup['choices'] : [] as $choice) {
            $result = $result > 0 ? $choice->delete($user) : $result;
        }
        $result = $result > 0 ? $setup['selected']->delete($user) : $result;
        if ($result > 0) {
            $db->commit();
            $categoryId = $setup['depth'] == 2 ? $setup['register']->id : $setup['main']->id;
        } else {
            $db->rollback();
            $error = $setup['selected']->error;
        }
        break;

    case 'setPicto':
        $picto = GETPOST('picto', 'alphanohtml');
        if ($setup['depth'] > 0 && $picto === '') {
            digiriskdolibarr_ticket_setup_remove_picto($setup['selected']);
            $result = 1;
        } elseif ($setup['depth'] > 0) {
            $result = digiriskdolibarr_ticket_setup_set_picto($setup['selected'], $picto);
        }
        break;

    case 'uploadPicto':
        $file = $_FILES['picto'] ?? [];
        if ($setup['depth'] > 0 && !empty($file['tmp_name']) && empty($file['error']) && preg_match('/\.(png|jpe?g|gif)$/i', $file['name']) && getimagesize($file['tmp_name'])) {
            $file['name'] = dol_sanitizeFileName(dol_string_unaccent($file['name']));
            $setup['selected']->add_photo($conf->categorie->multidir_output[$setup['selected']->entity ?: $conf->entity], $file);
            if (dol_is_file(digiriskdolibarr_ticket_setup_photo_dir($setup['selected'])['path'] . $file['name'])) {
                digiriskdolibarr_ticket_setup_remove_picto($setup['selected'], $file['name']);
                $result = 1;
            }
        }
        $error = $result > 0 ? '' : $langs->transnoentities('TicketSetupPictoRefused');
        break;
}

if ($result <= 0) {
    print json_encode(['success' => false, 'message' => $error ?: $langs->transnoentities('Error')]);
    $db->close();
    exit;
}

// Read again: the parts sent back show what is saved, not what was asked
$setup = digiriskdolibarr_ticket_setup_load($categoryId);

ob_start();
include __DIR__ . '/../tpl/ticket/ticket_setup_canvas.tpl.php';
$canvas = ob_get_clean();

ob_start();
include __DIR__ . '/../tpl/ticket/ticket_setup_panel.tpl.php';
$panel = ob_get_clean();

$preview = digiriskdolibarr_ticket_setup_preview($setup);
ob_start();
include __DIR__ . '/../tpl/ticket/ticket_setup_after.tpl.php';
$after = ob_get_clean();

print json_encode(['success' => true, 'message' => '', 'selected' => (int) $setup['selected']->id, 'canvas' => $canvas, 'panel' => $panel, 'previewUrl' => $preview['url'], 'after' => $after]);

$db->close();
