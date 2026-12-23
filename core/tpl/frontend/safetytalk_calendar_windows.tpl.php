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
 * \file    core/tpl/frontend/safetytalk_calendar_windows.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Windows of the planning: a talk that is touched, with its new date when it can be moved, and a new talk
 *          on the day that is touched. safetytalkCalendar.js fills them in.
 *          Expects: $langs, $calendarCycles (Project[], plans a talk can be added to).
 */

global $langs;
?>
<div class="digirisk-mobile-confirm-modal digirisk-safetytalk-window digirisk-safetytalk-window--talk hidden" role="dialog" aria-modal="true" aria-labelledby="digirisk-safetytalk-window-talk">
    <div class="digirisk-mobile-confirm-modal__overlay digirisk-safetytalk-window__close"></div>
    <div class="digirisk-mobile-risk-modal__dialog">
        <div class="digirisk-mobile-risk-modal__header">
            <span class="digirisk-safetytalk-pill" data-field="stateLabel"></span>
            <button type="button" class="digirisk-safetytalk-window__close" aria-label="<?php print dol_escape_htmltag($langs->trans('Close')); ?>"><i class="fas fa-times"></i></button>
        </div>
        <div class="digirisk-mobile-confirm-modal__body">
            <div class="digirisk-safetytalk-window__head">
                <span class="digirisk-safetytalk-window__picto"><img src="data:," alt="" class="hidden"><i class="fas fa-comments"></i></span>
                <span>
                    <span class="digirisk-safetytalk-window__cycle" data-field="cycle"></span>
                    <span class="digirisk-safetytalk-window__title" id="digirisk-safetytalk-window-talk" data-field="label"></span>
                </span>
            </div>
            <div class="digirisk-safetytalk-window__line"><i class="fas fa-calendar-alt"></i> <span data-field="dateText"></span> <b data-field="time"></b></div>
            <div class="digirisk-safetytalk-window__line digirisk-safetytalk-window__signatures">
                <i class="fas fa-signature"></i>
                <progress max="1" value="0"></progress>
                <span data-template="<?php print dol_escape_htmltag($langs->transnoentities('SafetyTalkSignedCount', '__SIGNED__', '__TOTAL__')); ?>"></span>
            </div>
            <div class="digirisk-safetytalk-window__move">
                <label for="digirisk-safetytalk-move-date"><?php print $langs->trans('SafetyTalkMoveTo'); ?></label>
                <span>
                    <input type="datetime-local" id="digirisk-safetytalk-move-date" class="digirisk-safetytalk-window__date">
                    <button type="button" class="digirisk-safetytalk-window__save"><?php print $langs->trans('SafetyTalkMove'); ?></button>
                </span>
            </div>
        </div>
        <div class="digirisk-mobile-confirm-modal__actions">
            <a class="digirisk-safetytalk-window__open" href="#"><?php print $langs->trans('SafetyTalkOpen'); ?> <i class="fas fa-arrow-right"></i></a>
        </div>
    </div>
</div>

<?php if (!empty($calendarCycles)) { ?>
<div class="digirisk-mobile-confirm-modal digirisk-safetytalk-window digirisk-safetytalk-window--create hidden" role="dialog" aria-modal="true" aria-labelledby="digirisk-safetytalk-window-create">
    <div class="digirisk-mobile-confirm-modal__overlay digirisk-safetytalk-window__close"></div>
    <form method="POST" action="<?php print dol_escape_htmltag(dol_buildpath('/digiriskdolibarr/view/safetytalk/safetytalk_card.php', 1)); ?>" class="digirisk-mobile-risk-modal__dialog">
        <input type="hidden" name="token" value="<?php print newToken(); ?>">
        <input type="hidden" name="action" value="save">
        <div class="digirisk-mobile-risk-modal__header">
            <span id="digirisk-safetytalk-window-create"><?php print $langs->trans('SafetyTalkNewTalk'); ?></span>
            <button type="button" class="digirisk-safetytalk-window__close" aria-label="<?php print dol_escape_htmltag($langs->trans('Close')); ?>"><i class="fas fa-times"></i></button>
        </div>
        <div class="digirisk-mobile-confirm-modal__body">
            <?php if (count($calendarCycles) > 1) { ?>
            <div class="digirisk-mobile-field">
                <label for="digirisk-safetytalk-create-plan"><?php print $langs->trans('SafetyTalkCycle'); ?></label>
                <select id="digirisk-safetytalk-create-plan" name="project_id">
                    <?php foreach ($calendarCycles as $calendarCycle) { ?>
                    <option value="<?php print (int) $calendarCycle->id; ?>"><?php print dol_escape_htmltag($calendarCycle->title); ?></option>
                    <?php } ?>
                </select>
            </div>
            <?php } else { ?>
            <input type="hidden" name="project_id" value="<?php print (int) $calendarCycles[0]->id; ?>">
            <?php } ?>
            <div class="digirisk-mobile-field">
                <label for="digirisk-safetytalk-create-date"><?php print $langs->trans('SafetyTalkDate'); ?> <span class="digirisk-mobile-required">*</span></label>
                <input type="datetime-local" id="digirisk-safetytalk-create-date" name="date_start" class="digirisk-safetytalk-window__date" required>
            </div>
            <div class="digirisk-mobile-field">
                <label><?php print $langs->trans('SafetyTalkTheme'); ?></label>
                <input type="hidden" name="theme" class="digirisk-safetytalk-theme-input" value="">
                <?php $selectedTheme = '';
                require __DIR__ . '/safetytalk_theme_tiles.tpl.php'; ?>
            </div>
            <div class="digirisk-mobile-field">
                <label for="digirisk-safetytalk-create-label"><?php print $langs->trans('SafetyTalkTitle'); ?> <span class="digirisk-mobile-required">*</span></label>
                <input type="text" id="digirisk-safetytalk-create-label" name="label" class="digirisk-safetytalk-label" maxlength="255" required>
            </div>
            <div class="digirisk-mobile-help"><?php print $langs->trans('SafetyTalkCreateHelp'); ?></div>
        </div>
        <div class="digirisk-mobile-confirm-modal__actions">
            <button type="submit" class="digirisk-safetytalk-window__open"><i class="fas fa-paper-plane"></i> <?php print $langs->trans('SafetyTalkTalkSave'); ?></button>
        </div>
    </form>
</div>
<?php } ?>
