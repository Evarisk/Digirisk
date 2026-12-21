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
 * \file    view/ticket/ticket_setup.php
 * \ingroup digiriskdolibarr
 * \brief   Guided setup of the public ticket interface: the form as the declarant gets it, set up by clicking on it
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
require_once __DIR__ . '/../../lib/digiriskdolibarr.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_ticket_setup.lib.php';

global $conf, $db, $langs, $user;

// Load translation files required by the page
saturne_load_langs(['admin', 'errors', 'ticket', 'categories']);

// Security check - Protection if external user
$permissionToRead        = $user->hasRight('categorie', 'creer') && $user->hasRight('digiriskdolibarr', 'ticket', 'categoryconfig');
$permissionToDelete      = $user->hasRight('categorie', 'supprimer');
$permissionToWriteGlobal = saturne_check_admin_write_access();
saturne_check_access($permissionToRead);

$setup = digiriskdolibarr_ticket_setup_load(GETPOSTINT('id'));

$publicInterfaceUrl   = digiriskdolibarr_ticket_public_interface_type_url('current');
$publicInterfaceLocal = dol_buildpath('/digiriskdolibarr/public/ticket/create_ticket.php', 1) . '?entity=' . $conf->entity;
$advancedSetupUrl     = dol_buildpath('/digiriskdolibarr/admin/ticket/ticket.php', 1);
$qrCode               = digiriskdolibarr_ticket_setup_qrcode($publicInterfaceUrl);
$preview              = $setup ? digiriskdolibarr_ticket_setup_preview($setup) : [];

/*
 * View
 */

$title   = $langs->trans('TicketSetup');
$helpUrl = 'FR:Module_Digirisk';

saturne_header(0, '', $title, $helpUrl);

$advancedLink = $user->hasRight('digiriskdolibarr', 'adminpage', 'read') ? '<a class="ticket-setup-advanced" href="' . dol_sanitizeUrl($advancedSetupUrl) . '">' . img_picto('', 'fa-arrow-left', 'class="paddingrightonly"') . $langs->transnoentities('TicketSetupBack') . '</a>' : '';
print load_fiche_titre($title, $advancedLink, 'fa-edit');

if (!$setup) {
    // The registers are created by Configuration -> Tickets, once per entity
    print '<div class="wpeo-notice notice-warning"><div class="notice-content">';
    print '<div class="notice-title">' . $langs->transnoentities('TicketCategoriesNotCreated') . '</div>';
    print '<a href="' . dol_sanitizeUrl($advancedSetupUrl) . '#TicketCategories">' . $langs->transnoentities('ConfigTicketCategories') . '</a>';
    print '</div></div>';
} else {
    require_once __DIR__ . '/../../core/tpl/ticket/ticket_setup_view.tpl.php';
}

// End of page
llxFooter();
$db->close();
