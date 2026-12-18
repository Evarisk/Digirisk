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
 * \file    core/tpl/ticket/ticket_setup_view.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Guided setup of the public ticket interface: its address, the form of the declarant and the settings panel.
 *          Its events are in js/modules/ticket_setup.js
 *
 * Variables expected from view/ticket/ticket_setup.php:
 *   $langs, $setup, $permissionToDelete, $permissionToWriteGlobal, $publicInterfaceUrl, $publicInterfaceLocal, $qrCode,
 *   $preview
 */

if (empty($langs) || empty($setup)) {
    print 'Error: missing variables for ticket_setup_view.tpl.php';
    return;
}

$isOpen = getDolGlobalInt('DIGIRISKDOLIBARR_TICKET_ENABLE_PUBLIC_INTERFACE') > 0;
?>

<div class="ticket-setup"
     data-url="<?php print dol_escape_htmltag(dol_buildpath('/digiriskdolibarr/core/ajax/ticket_setup.php', 1)); ?>"
     data-token="<?php print currentToken(); ?>"
     data-selected="<?php print (int) $setup['selected']->id; ?>"
     data-mode="edit"
     data-text-error="<?php print dol_escape_htmltag($langs->transnoentities('Error')); ?>">

    <div class="ticket-setup-bar<?php print $isOpen ? '' : ' ticket-setup-bar--closed'; ?>">
        <label class="ticket-setup-bar__state">
            <input type="checkbox" class="ticket-setup-switch" role="switch" data-global-option="public_interface"<?php print ($isOpen ? ' checked' : '') . ($permissionToWriteGlobal ? '' : ' disabled'); ?>>
            <span class="ticket-setup-bar__open"><?php print $langs->transnoentities('TicketSetupOpen'); ?></span>
            <span class="ticket-setup-bar__close"><?php print $langs->transnoentities('TicketSetupClosed'); ?></span>
        </label>

        <span class="ticket-setup-bar__url" title="<?php print dol_escape_htmltag($publicInterfaceUrl); ?>"><?php print dol_escape_htmltag($publicInterfaceUrl); ?></span>

        <div class="ticket-setup-bar__actions">
            <button type="button" class="ticket-setup-link ticket-setup-copy" data-copy="<?php print dol_escape_htmltag($publicInterfaceUrl); ?>" data-copied-text="<?php print dol_escape_htmltag($langs->transnoentities('TicketSetupCopied')); ?>">
                <i class="fas fa-copy"></i><span><?php print $langs->transnoentities('TicketSetupCopy'); ?></span>
            </button>
            <?php if ($qrCode !== '') : ?>
                <details class="ticket-setup-qrcode">
                    <summary class="ticket-setup-link"><i class="fas fa-qrcode"></i><span><?php print $langs->transnoentities('TicketSetupQRCode'); ?></span></summary>
                    <div class="ticket-setup-qrcode__box">
                        <img src="<?php print $qrCode; ?>" alt="<?php print dol_escape_htmltag($langs->transnoentities('TicketSetupQRCode')); ?>">
                        <a class="ticket-setup-link" href="<?php print $qrCode; ?>" download="qrcode-registres.png"><i class="fas fa-download"></i><span><?php print $langs->transnoentities('Download'); ?></span></a>
                    </div>
                </details>
            <?php endif; ?>
            <a class="ticket-setup-link" href="<?php print dol_escape_htmltag($publicInterfaceLocal); ?>" target="_blank" rel="noopener"><i class="fas fa-external-link-alt"></i><span><?php print $langs->transnoentities('TicketSetupTry'); ?></span></a>
        </div>
    </div>

    <div class="ticket-setup-columns">
        <section class="ticket-setup-screen">
            <div class="ticket-setup-screen__head">
                <span class="ticket-setup-choice ticket-setup-modes" role="group">
                    <button type="button" data-mode="edit" aria-pressed="true"><i class="fas fa-pen"></i><?php print $langs->transnoentities('Modify'); ?></button>
                    <button type="button" data-mode="desktop" aria-pressed="false"><i class="fas fa-desktop"></i><?php print $langs->transnoentities('TicketSetupPreviewDesktop'); ?></button>
                    <button type="button" data-mode="mobile" aria-pressed="false"><i class="fas fa-mobile-alt"></i><?php print $langs->transnoentities('TicketSetupPreviewMobile'); ?></button>
                </span>
                <span class="ticket-setup-saved" aria-live="polite" data-saving-text="<?php print dol_escape_htmltag($langs->transnoentities('TicketSetupSaving')); ?>" data-saved-text="<?php print dol_escape_htmltag($langs->transnoentities('TicketSetupSaved')); ?>"></span>
            </div>
            <div class="ticket-setup-screen__help ticket-setup-screen__help--edit"><?php print $langs->transnoentities('TicketSetupScreenTitle'); ?></div>
            <div class="ticket-setup-screen__help ticket-setup-screen__help--preview"><?php print $langs->transnoentities('TicketSetupPreviewHelp'); ?></div>
            <div class="ticket-setup-canvas"><?php require __DIR__ . '/ticket_setup_canvas.tpl.php'; ?></div>
            <?php // The public interface itself, loaded by js/modules/ticket_setup_preview.js once the preview is asked ?>
            <div class="ticket-setup-preview" data-url="<?php print dol_escape_htmltag($preview['url']); ?>" data-title="<?php print dol_escape_htmltag($langs->transnoentities('TicketPublicInterfacePreview')); ?>">
                <div class="ticket-setup-preview__screen"></div>
                <div class="ticket-setup-preview__after"><?php require __DIR__ . '/ticket_setup_after.tpl.php'; ?></div>
            </div>
        </section>
        <aside class="ticket-setup-panel"><?php require __DIR__ . '/ticket_setup_panel.tpl.php'; ?></aside>
    </div>
</div>
