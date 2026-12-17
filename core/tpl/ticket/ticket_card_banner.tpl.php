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
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    core/tpl/ticket/ticket_card_banner.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Top of every page of a ticket in Digirisk (#6173): opens the block of the design of the card
 *          (.digirisk-ticket-card) and the one of the tabs, then prints the tabs and the banner. The page closes both
 *          with ticket_card_end.tpl.php. The content of the banner is the one of ticket_card_banner_content.tpl.php.
 *
 * Variables expected:
 *   $conf, $db, $langs, $user
 *   $form          Form   Form
 *   $object        Ticket Ticket
 *   $ticketTabName string Key of the tab of the page
 */

require_once __DIR__ . '/../../../lib/digiriskdolibarr_ticket.lib.php';

$langs->load('ticket');

// From now on, the tabs and the links of the tickets lead to the Digirisk card, see digiriskdolibarr_ticket_card_in_use()
$_SESSION['digiriskdolibarr_ticket_card'] = 1;

print '<div class="digirisk-ticket-card">';

print dol_get_fiche_head(digiriskdolibarr_ticket_prepare_head($object), $ticketTabName, $langs->trans('Ticket'), -1, 'ticket');

require __DIR__ . '/ticket_card_banner_content.tpl.php';

dol_banner_tab($object, 'ref', $linkback, ($user->socid ? 0 : 1), 'ref', 'ref', $morehtmlref, '', 0, '', $morehtmlstatus);
