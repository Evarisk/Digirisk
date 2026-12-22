<?php
/* Copyright (C) 2026 EVARISK
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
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
 * \file    core/tpl/frontend/safetytalk_confirm_modal.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Confirmation window of the removals of the safety talk screens, one for the whole screen: safetytalk.js
 *          fills it in with the texts of the form (.digirisk-safetytalk-confirm) that is being sent.
 *          Expects: $langs.
 */

global $langs;
?>
<div class="digirisk-mobile-confirm-modal digirisk-safetytalk-modal hidden" role="dialog" aria-modal="true" aria-labelledby="digirisk-safetytalk-modal-title" aria-describedby="digirisk-safetytalk-modal-text">
    <div class="digirisk-mobile-confirm-modal__overlay digirisk-safetytalk-modal__cancel"></div>
    <div class="digirisk-mobile-risk-modal__dialog">
        <div class="digirisk-mobile-risk-modal__header">
            <span class="digirisk-safetytalk-modal__title" id="digirisk-safetytalk-modal-title"></span>
            <button type="button" class="digirisk-safetytalk-modal__cancel" aria-label="<?php print dol_escape_htmltag($langs->trans('Close')); ?>"><i class="fas fa-times"></i></button>
        </div>
        <div class="digirisk-mobile-confirm-modal__body">
            <div class="digirisk-safetytalk-modal__text" id="digirisk-safetytalk-modal-text"></div>
            <div class="digirisk-safetytalk-warning digirisk-safetytalk-modal__warning hidden"><i class="fas fa-exclamation-triangle"></i> <span></span></div>
        </div>
        <div class="digirisk-mobile-confirm-modal__actions digirisk-safetytalk-modal__actions">
            <button type="button" class="digirisk-safetytalk-modal__cancel wpeo-button button-grey"><?php print $langs->trans('Cancel'); ?></button>
            <button type="button" class="digirisk-safetytalk-modal__accept wpeo-button button-red" data-label="<?php print dol_escape_htmltag($langs->trans('Delete')); ?>"><i class="fas fa-trash"></i> <span><?php print $langs->trans('Delete'); ?></span></button>
        </div>
    </div>
</div>
