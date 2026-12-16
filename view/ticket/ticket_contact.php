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
 * \file    view/ticket/ticket_contact.php
 * \ingroup digiriskdolibarr
 * \brief   Contacts tab of a ticket (#6173): the one of Dolibarr (ticket/contact.php) in the design of the Digirisk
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
require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/html.formcompany.class.php';
require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';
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
$form        = new Form($db);
$formcompany = new FormCompany($db);

// Not the context of the native tab, "contactticketcard": the modules looking for "ticketcard" in it would add their blocks
// of the native card to the banner of this tab alone
$hookmanager->initHooks(['ticketcontact', 'digiriskdolibarrglobal', 'globalcard']);

if ($id > 0 || !empty($ref) || !empty($trackId)) {
    $object->fetch($id, $ref, $trackId);
}

// Security check
digiriskdolibarr_ticket_check_access($object);
if (!empty($user->socid)) {
    accessforbidden();
}
$permissiontoadd = $user->hasRight('ticket', 'write');

// Traceability (#4885): the changes are logged on the ticket like those made from its card
$ticketLogConst = 'DIGIRISKDOLIBARR_TICKET_LOG_MODIFICATIONS';
$pageUrl        = $_SERVER['PHP_SELF'] . '?id=' . (int) $object->id;

// Name and role of a contact of the ticket, told by the events; null when the line is not one of its contacts
$findContact = static function (int $lineId) use ($object): ?array {
    foreach (array_merge($object->liste_contact(-1, 'internal'), $object->liste_contact(-1, 'external')) as $contact) {
        if ((int) $contact['rowid'] === $lineId) {
            $contact['title'] = trim($contact['firstname'] . ' ' . $contact['lastname']) . ' (' . $contact['libelle'] . ')';
            return $contact;
        }
    }

    return null;
};

/*
 * Actions
 */

$parameters = [];
$reshook    = $hookmanager->executeHooks('doActions', $parameters, $object, $action);
if ($reshook < 0) {
    setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

if (empty($reshook)) {
    if ($action === 'addcontact' && $permissiontoadd) {
        $error     = 0;
        $contactId = GETPOSTINT('userid') ?: GETPOSTINT('contactid');
        $typeId    = GETPOSTINT('typecontact') ?: GETPOSTINT('type');

        // The user in charge is a contact too: there is only one, who becomes the assignee of the ticket
        if ($contactId > 0 && dol_getIdFromCode($db, (string) $typeId, 'c_type_contact', 'rowid', 'code') === 'SUPPORTTEC') {
            foreach ($object->listeContact(-1, 'internal', 0, 'SUPPORTTEC') as $contact) {
                if ((int) $contact['id'] !== $contactId && $object->delete_contact($contact['rowid']) < 0) {
                    $error++;
                }
            }
            if (!$error && $object->assignUser($user, $contactId) < 0) {
                $error++;
            }
        }

        $result = $error ? -1 : $object->add_contact($contactId, $typeId, GETPOST('source', 'aZ09'));
        if ($result >= 0) {
            foreach (array_merge($object->liste_contact(-1, 'internal'), $object->liste_contact(-1, 'external')) as $contact) {
                if ($result > 0 && (int) $contact['id'] === $contactId && (int) $contact['fk_c_type_contact'] === $typeId) {
                    digiriskdolibarr_ticket_log_event($object, $langs->transnoentities('TicketContactAdded', $findContact((int) $contact['rowid'])['title']), '', $ticketLogConst);
                }
            }
            header('Location: ' . $pageUrl);
            exit;
        }

        if ($object->error === 'DB_ERROR_RECORD_ALREADY_EXISTS') {
            $langs->load('errors');
            setEventMessages($langs->trans('ErrorThisContactIsAlreadyDefinedAsThisType'), [], 'errors');
        } else {
            setEventMessages($object->error, $object->errors, 'errors');
        }
    }

    // Only the lines of this ticket: the core takes any line of the contacts of the objects
    if ($action === 'swapstatut' && $permissiontoadd && $findContact(GETPOSTINT('ligne')) !== null) {
        if ($object->swapContactStatus(GETPOSTINT('ligne')) < 0) {
            setEventMessages($object->error, $object->errors, 'errors');
        }
        header('Location: ' . $pageUrl);
        exit;
    }

    if ($action === 'deletecontact' && $permissiontoadd) {
        $contact = $findContact(GETPOSTINT('lineid'));
        $result  = 0;
        if ($contact !== null) {
            if ($contact['source'] === 'internal' && $contact['code'] === 'SUPPORTTEC' && (int) $object->fk_user_assign === (int) $contact['id']) {
                $result = $object->assignUser($user, 0);
            }
            $result = $result < 0 ? $result : $object->delete_contact(GETPOSTINT('lineid'));
        }

        if ($result < 0) {
            setEventMessages($object->error, $object->errors, 'errors');
        } elseif ($contact !== null) {
            digiriskdolibarr_ticket_log_event($object, $langs->transnoentities('TicketContactRemoved', $contact['title']), '', $ticketLogConst);
        }
        header('Location: ' . $pageUrl);
        exit;
    }
}

/*
 * View
 */

$title   = $langs->trans('Ticket') . ' ' . $object->ref . ' - ' . $langs->trans('ContactsAddresses');
$helpUrl = 'FR:Module_Digirisk';

saturne_header(0, '', $title, $helpUrl);

$ticketTabName = 'contact';
require __DIR__ . '/../../core/tpl/ticket/ticket_card_banner.tpl.php';

print '<div class="fichecenter dtc-tab-content">';

// Lines of the contacts, from the core or from the module that overwrites its template
$permission = $permissiontoadd;
foreach (array_merge($conf->modules_parts['tpl'], ['/core/tpl']) as $tplDir) {
    $tplFile = dol_buildpath($tplDir . '/contacts.tpl.php');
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
