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
 * \file    core/tpl/frontend/safetytalk_talk_item.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   A talk in a list: its date on a calendar leaf, its title, and where its signatures stand.
 *          Expects: $langs, $talkEvent (digiriskSafetyTalkToEvent()), $talkEventCycle (bool, name the plan).
 */

global $langs;
?>
<a class="digirisk-safetytalk-talk digirisk-safetytalk-talk--<?php print $talkEvent['state']; ?>" href="<?php print dol_escape_htmltag($talkEvent['url']); ?>">
    <span class="digirisk-safetytalk-leaf" title="<?php print dol_escape_htmltag($talkEvent['dateText']); ?>">
        <?php if (dol_strlen($talkEvent['date'])) {
            list($leafYear, $leafMonth, $leafDay) = explode('-', $talkEvent['date']); ?>
        <span class="digirisk-safetytalk-leaf__month"><?php print $langs->trans('MonthShort' . $leafMonth); ?></span>
        <span class="digirisk-safetytalk-leaf__day"><?php print (int) $leafDay; ?></span>
        <span class="digirisk-safetytalk-leaf__year"><?php print (int) $leafYear; ?></span>
        <?php } else { ?>
        <span class="digirisk-safetytalk-leaf__day">?</span>
        <?php } ?>
    </span>
    <span class="digirisk-safetytalk-talk__body">
        <?php if (!empty($talkEventCycle)) { ?>
        <span class="digirisk-safetytalk-talk__cycle"><?php print dol_escape_htmltag($talkEvent['cycle']); ?></span>
        <?php } ?>
        <span class="digirisk-safetytalk-talk__title"><?php print dol_escape_htmltag($talkEvent['label']); ?></span>
        <span class="digirisk-safetytalk-talk__meta">
            <?php if (dol_strlen($talkEvent['time'])) { ?>
            <span><i class="fas fa-clock"></i> <?php print $talkEvent['time']; ?></span>
            <?php } ?>
            <span class="<?php print ($talkEvent['total'] > 0 && $talkEvent['signed'] == $talkEvent['total']) ? 'digirisk-safetytalk-talk__signed' : ''; ?>"><i class="fas fa-signature"></i> <?php print $langs->trans('SafetyTalkSignedCount', $talkEvent['signed'], $talkEvent['total']); ?></span>
            <span class="digirisk-safetytalk-pill digirisk-safetytalk-pill--<?php print $talkEvent['state']; ?>"><?php print dol_escape_htmltag($talkEvent['stateLabel']); ?></span>
        </span>
    </span>
    <span class="digirisk-safetytalk-talk__picto">
        <?php if (dol_strlen($talkEvent['picto'])) { ?>
        <img src="<?php print dol_escape_htmltag($talkEvent['picto']); ?>" alt="<?php print dol_escape_htmltag($talkEvent['theme']); ?>" title="<?php print dol_escape_htmltag($talkEvent['theme']); ?>" loading="lazy">
        <?php } else { ?>
        <i class="fas fa-comments"></i>
        <?php } ?>
    </span>
</a>
