<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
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
 * \file    core/tpl/frontend/safetytalk_media_block.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Media block of Saturne for the files of a safety talk: photos through its editor, videos and
 *          documents through its file picker or its gallery. The wrapper carries the biggest file the setup
 *          takes, checked before sending, and the size of the pieces videos and documents are sent in: a film
 *          of a phone is far bigger than what PHP takes in one request.
 *          Expects: $langs, $mediaContext, $mediaPrefix, $maxUploadKb, $chunkSize.
 */

global $langs;
?>
<div class="digirisk-safetytalk-media"
     data-max-upload="<?php print $maxUploadKb * 1024; ?>"
     data-chunk-size="<?php print (int) $chunkSize; ?>"
     data-too-big-label="<?php print dol_escape_htmltag($langs->transnoentities('SafetyTalkErrorTooBig', digiriskSafetyTalkPrintSize($maxUploadKb))); ?>"
     data-failed-label="<?php print dol_escape_htmltag($langs->transnoentities('SafetyTalkUploadFailed')); ?>"
     data-wait-label="<?php print dol_escape_htmltag($langs->transnoentities('SafetyTalkUploadWait')); ?>">
    <?php print digiriskSafetyTalkMediaBlock($mediaContext, $mediaPrefix); ?>
    <div class="digirisk-safetytalk-upload hidden" role="status" aria-live="polite">
        <div class="digirisk-safetytalk-upload__text">
            <i class="fas fa-cloud-upload-alt"></i>
            <span class="digirisk-safetytalk-upload__name"></span>
            <span class="digirisk-safetytalk-upload__percent"></span>
        </div>
        <progress class="digirisk-safetytalk-upload__bar" max="100" value="0"></progress>
        <div class="digirisk-safetytalk-upload__hint"><?php print $langs->trans('SafetyTalkUploading'); ?></div>
    </div>
</div>
<div class="digirisk-mobile-help"><?php print $langs->trans('SafetyTalkFilesHelp', digiriskSafetyTalkPrintSize($maxUploadKb)); ?></div>
