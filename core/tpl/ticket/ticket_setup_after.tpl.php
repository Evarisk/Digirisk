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
 * \file    core/tpl/ticket/ticket_setup_after.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Guided setup of the public ticket interface: what the declarant reads once the declaration is sent, under the
 *          preview of the form
 *
 * Variables expected from core/tpl/ticket/ticket_setup_view.tpl.php and core/ajax/ticket_setup.php:
 *   $langs, $preview, see digiriskdolibarr_ticket_setup_preview()
 */

if (empty($langs) || !isset($preview)) {
    print 'Error: missing variables for ticket_setup_after.tpl.php';
    return;
}

if ($preview['successTitle'] === '') {
    return;
}
?>

<div class="ticket-setup-title"><?php print $langs->transnoentities('TicketPublicInterfacePreviewAfterSending'); ?></div>
<div class="ticket-setup-after">
    <div class="ticket-setup-after__title"><?php print $preview['successTitle']; ?></div>
    <div class="ticket-setup-notice"><i class="fas fa-info-circle"></i><div><?php print dolPrintHTML($preview['successMessage']); ?></div></div>
</div>
