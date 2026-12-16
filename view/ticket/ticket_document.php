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
 * \file    view/ticket/ticket_document.php
 * \ingroup digiriskdolibarr
 * \brief   Documents tab of a ticket (#6173): the one of Dolibarr (ticket/document.php) in the design of the Digirisk
 *          ticket card
 */

// Load DigiriskDolibarr environment
if (file_exists('../digiriskdolibarr.main.inc.php')) {
    require_once __DIR__ . '/../digiriskdolibarr.main.inc.php';
} elseif (file_exists('../../digiriskdolibarr.main.inc.php')) {
    require_once __DIR__ . '/../../digiriskdolibarr.main.inc.php';
} else {
    die('Include of digiriskdolibarr main fails');
}

// Global variables definitions
global $conf, $db, $hookmanager, $langs, $user;

// Load Dolibarr libraries
require_once DOL_DOCUMENT_ROOT . '/core/class/html.formfile.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/images.lib.php';
require_once DOL_DOCUMENT_ROOT . '/ticket/class/ticket.class.php';

// Load DigiriskDolibarr libraries
require_once __DIR__ . '/../../lib/digiriskdolibarr_ticket.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_ticket_card.lib.php';

// Load translation files required by the page
saturne_load_langs(['companies', 'mails', 'other', 'ticket']);

// Get parameters
$id        = GETPOSTINT('id');
$ref       = GETPOST('ref', 'alpha');
$trackId   = GETPOST('track_id', 'alpha');
$action    = GETPOST('action', 'aZ09');
$confirm   = GETPOST('confirm', 'alpha');
$sortfield = GETPOST('sortfield', 'aZ09comma') ?: 'position_name';
$sortorder = GETPOST('sortorder', 'aZ09comma') ?: 'ASC';

// Initialize technical objects
$object = new Ticket($db);

// Initialize view objects
$form     = new Form($db);
$formfile = new FormFile($db);

// Not the context of the native tab, "documentticketcard": see ticket_contact.php
$hookmanager->initHooks(['ticketdocument', 'digiriskdolibarrglobal', 'globalcard']);

if ($id > 0 || !empty($ref) || !empty($trackId)) {
    $object->fetch($id, $ref, $trackId);
}

// Security check
digiriskdolibarr_ticket_check_access($object);
$permissiontoadd = (int) $user->hasRight('ticket', 'write');

$upload_dir = $conf->ticket->dir_output . '/' . dol_sanitizeFileName($object->ref);

// Traceability (#4885): the changes are logged on the ticket like those made from its card
$ticketLogConst = 'DIGIRISKDOLIBARR_TICKET_LOG_MODIFICATIONS';

/*
 * Actions
 */

// The include leaves the page once the file is deleted: logged before
if ($action === 'confirm_deletefile' && $confirm === 'yes' && $permissiontoadd) {
    $deletedFile = basename(GETPOST('urlfile', 'alpha', 0, null, null, 1));
    if ($deletedFile !== '' && dol_is_file($upload_dir . '/' . $deletedFile)) {
        digiriskdolibarr_ticket_log_event($object, $langs->transnoentities('TicketFileDeleted'), $deletedFile, $ticketLogConst);
    }
}

include DOL_DOCUMENT_ROOT . '/core/actions_linkedfiles.inc.php';

$parameters = [];
$reshook    = $hookmanager->executeHooks('doActions', $parameters, $object, $action);
if ($reshook < 0) {
    setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

/*
 * View
 */

$title   = $langs->trans('Ticket') . ' ' . $object->ref . ' - ' . $langs->trans('Documents');
$helpUrl = 'FR:Module_Digirisk';

saturne_header(0, '', $title, $helpUrl);

$ticketTabName = 'tabTicketDocument';
require __DIR__ . '/../../core/tpl/ticket/ticket_card_banner.tpl.php';

print '<div class="fichecenter dtc-tab-content">';

$filearray  = dol_dir_list($upload_dir, 'files', 0, '', '\.meta$', $sortfield, strtolower($sortorder) === 'desc' ? SORT_DESC : SORT_ASC, 1);
$modulepart = 'ticket';
$permtoedit = $permissiontoadd;
$param      = '&id=' . (int) $object->id;
include DOL_DOCUMENT_ROOT . '/core/tpl/document_actions_post_headers.tpl.php';

print '</div>';

require __DIR__ . '/../../core/tpl/ticket/ticket_card_end.tpl.php';

// End of page
llxFooter();
$db->close();
