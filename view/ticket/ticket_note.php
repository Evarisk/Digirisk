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
 * \file    view/ticket/ticket_note.php
 * \ingroup digiriskdolibarr
 * \brief   Notes tab of a ticket (#6173): the one of Dolibarr (ticket/note.php) in the design of the Digirisk ticket card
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
require_once DOL_DOCUMENT_ROOT . '/ticket/class/ticket.class.php';

// Load DigiriskDolibarr libraries
require_once __DIR__ . '/../../lib/digiriskdolibarr_ticket.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_ticket_card.lib.php';

// Load translation files required by the page
saturne_load_langs(['companies', 'ticket']);

// Get parameters
$id      = GETPOSTINT('id');
$ref     = GETPOST('ref', 'alpha');
$trackId = GETPOST('track_id', 'alpha');
$action  = GETPOST('action', 'aZ09');

// Initialize technical objects
$object = new Ticket($db);

// Initialize view objects
$form = new Form($db);

$hookmanager->initHooks(['ticketnote', 'digiriskdolibarrglobal', 'globalcard']);

if ($id > 0 || !empty($ref) || !empty($trackId)) {
    $object->fetch($id, $ref, $trackId);
}
// Read by actions_setnotes.inc.php
$id = (int) $object->id;

// Security check
digiriskdolibarr_ticket_check_access($object);
$permissionnote = (int) $user->hasRight('ticket', 'write');

/*
 * Actions
 */

$parameters = [];
$reshook    = $hookmanager->executeHooks('doActions', $parameters, $object, $action);
if ($reshook < 0) {
    setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

if (empty($reshook) && in_array($action, ['setnote_public', 'setnote_private'], true)) {
    $isPublicNote = $action === 'setnote_public';
    $oldNote      = (string) ($isPublicNote ? $object->note_public : $object->note_private);

    include DOL_DOCUMENT_ROOT . '/core/actions_setnotes.inc.php';

    // Traceability (#4885): the changes are logged on the ticket like those made from its card
    digiriskdolibarr_ticket_log_field_change(
        $object,
        $langs->transnoentities($isPublicNote ? 'NotePublic' : 'NotePrivate'),
        dol_trunc(dol_string_nohtmltag($oldNote), 250),
        dol_trunc(dol_string_nohtmltag((string) ($isPublicNote ? $object->note_public : $object->note_private)), 250),
        'DIGIRISKDOLIBARR_TICKET_LOG_MODIFICATIONS'
    );
}

/*
 * View
 */

$title   = $langs->trans('Ticket') . ' ' . $object->ref . ' - ' . $langs->trans('Notes');
$helpUrl = 'FR:Module_Digirisk';

saturne_header(0, '', $title, $helpUrl);

$ticketTabName = 'note';
require __DIR__ . '/../../core/tpl/ticket/ticket_card_banner.tpl.php';

print '<div class="fichecenter dtc-tab-content">';

// Both notes, from the core or from the module that overwrites its template
$cssclass = 'titlefield';
foreach (array_merge($conf->modules_parts['tpl'], ['/core/tpl']) as $tplDir) {
    $tplFile = dol_buildpath($tplDir . '/notes.tpl.php');
    if (is_file($tplFile)) {
        include $tplFile;
        break;
    }
}

print '</div>';

require __DIR__ . '/../../core/tpl/ticket/ticket_card_end.tpl.php';

// End of page
llxFooter();
$db->close();
