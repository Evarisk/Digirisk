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
 * \file    view/ticket/ticket_agenda.php
 * \ingroup digiriskdolibarr
 * \brief   Events tab of a ticket (#6173): the two views of Dolibarr, conversation (ticket/messaging.php) and list
 *          (ticket/agenda.php), in the design of the Digirisk ticket card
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
require_once DOL_DOCUMENT_ROOT . '/core/lib/company.lib.php';
require_once DOL_DOCUMENT_ROOT . '/ticket/class/ticket.class.php';

// Load DigiriskDolibarr libraries
require_once __DIR__ . '/../../lib/digiriskdolibarr_ticket.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_ticket_card.lib.php';

// Load translation files required by the page
saturne_load_langs(['agenda', 'companies', 'other', 'ticket']);

// Get parameters
$id          = GETPOSTINT('id');
$ref         = GETPOST('ref', 'alpha');
$trackId     = GETPOST('track_id', 'alpha');
$action      = GETPOST('action', 'aZ09');
$sortfield   = GETPOST('sortfield', 'aZ09comma') ?: 'a.datep,a.id';
$sortorder   = GETPOST('sortorder', 'aZ09comma') ?: 'DESC';
$searchRowId = GETPOST('search_rowid', 'alpha');
$searchLabel = GETPOST('search_agenda_label', 'alpha');

// Types of events shown: the ones picked in the filter, the default ones of the agenda otherwise
if (GETPOSTISSET('actioncode')) {
    $actionCodes = GETPOSTISARRAY('actioncode') ? GETPOST('actioncode', 'array:alpha', 3) : GETPOST('actioncode', 'alpha', 3);
    $actionCodes = empty($actionCodes) ? '0' : $actionCodes;
} else {
    $actionCodes = getDolGlobalString('AGENDA_DEFAULT_FILTER_TYPE_FOR_OBJECT');
}
if (GETPOST('button_removefilter_x', 'alpha') || GETPOST('button_removefilter.x', 'alpha') || GETPOST('button_removefilter', 'alpha')) {
    $actionCodes = '';
    $searchLabel = '';
    $searchRowId = '';
}

// View of the events, kept in session where the native tabs keep theirs
if (in_array(GETPOST('viewtype', 'aZ09'), ['list', 'messaging'], true)) {
    $_SESSION['ticket-view-type'] = GETPOST('viewtype', 'aZ09');
}
// The conversation of the core shows the private messages whoever reads them: an external user has the list, and the
// conversation of the card, which leaves them out
$hasConversationView = empty($user->socid);
$isListView          = !$hasConversationView || ($_SESSION['ticket-view-type'] ?? 'messaging') === 'list';

// Initialize technical objects
$object = new Ticket($db);

// Initialize view objects
$form = new Form($db);

$hookmanager->initHooks([$isListView ? 'ticketagenda' : 'ticketmessaging', 'digiriskdolibarrglobal', 'globalcard']);

if ($id > 0 || !empty($ref) || !empty($trackId)) {
    $object->fetch($id, $ref, $trackId);
}

// Security check
digiriskdolibarr_ticket_check_access($object);
$permissiontoadd = $user->hasRight('ticket', 'write') && empty($user->socid);
$pageUrl         = $_SERVER['PHP_SELF'] . '?id=' . (int) $object->id;

/*
 * Actions
 */

$parameters = ['id' => (int) $object->fk_soc];
$reshook    = $hookmanager->executeHooks('doActions', $parameters, $object, $action);
if ($reshook < 0) {
    setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

/*
 * View
 */

$title   = $langs->trans('Ticket') . ' ' . $object->ref . ' - ' . $langs->trans('Agenda');
$helpUrl = 'FR:Module_Digirisk';

saturne_header(0, '', $title, $helpUrl);

$ticketTabName = 'tabTicketLogs';
require __DIR__ . '/../../core/tpl/ticket/ticket_card_banner.tpl.php';

print '<div class="fichecenter dtc-tab-content">';

// Buttons of the native tab; the two that write lead to the composer of the card
$canAnswer   = (int) $permissiontoadd;
$composerUrl = digiriskdolibarr_ticket_tab_urls((int) $object->id)['tabTicket'] . '&composer=';
$eventUrl    = DOL_URL_ROOT . '/comm/action/card.php?action=create&datep=now&origin=ticket&originid=' . (int) $object->id . '&projectid=' . (int) $object->fk_project . '&backtopage=' . urlencode($pageUrl);

$buttons  = dolGetButtonTitle($langs->trans('ShowAsConversation'), '', 'fa fa-comments imgforviewmode', $pageUrl . '&viewtype=messaging', '', (int) $hasConversationView, $isListView ? [] : ['morecss' => 'btnTitleSelected']);
$buttons .= dolGetButtonTitle($langs->trans('MessageListViewType'), '', 'fa fa-bars imgforviewmode', $pageUrl . '&viewtype=list', '', 1, $isListView ? ['morecss' => 'btnTitleSelected'] : []);
$buttons .= dolGetButtonTitle($langs->trans('SendMail'), '', 'fa fa-paper-plane', $composerUrl . 'public', 'email-title-button', $canAnswer);
$buttons .= dolGetButtonTitle($langs->trans('TicketAddPrivateMessage'), '', 'fa fa-comment-dots', $composerUrl . 'internal', 'add-new-ticket-title-button', $canAnswer);
$buttons .= dolGetButtonTitle($langs->trans('AddAction'), '', 'fa fa-plus-circle', $eventUrl, 'add-new-ticket-even-button', $canAnswer);

print_barre_liste($langs->trans('ActionsOnTicket'), 0, $_SERVER['PHP_SELF'], '', $sortfield, $sortorder, '', 0, -1, '', 0, $buttons, '', 0, 1);

$filters = ['search_agenda_label' => $searchLabel, 'search_rowid' => $searchRowId];
if ($isListView) {
    show_actions_done($conf, $langs, $db, $object, null, 0, $actionCodes, '', $filters, $sortfield, $sortorder);
} else {
    show_actions_messaging($conf, $langs, $db, $object, null, 0, $actionCodes, '', $filters, $sortfield, $sortorder);
}

print '</div>';

require __DIR__ . '/../../core/tpl/ticket/ticket_card_end.tpl.php';

// End of page
llxFooter();
$db->close();
