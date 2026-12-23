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
 * \file    core/tpl/frontend/safetytalk_event.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   A talk in the planning: in its day by month, in the bubble of its day by year.
 *          Expects: $langs, $calendar (digiriskSafetyTalkBuildCalendar()), $event (digiriskSafetyTalkToEvent()),
 *          $eventInBubble (bool, shown in a bubble: neither dragged nor reached with the keyboard, its day is).
 */

global $langs;

$eventMovable = $event['movable'] && !$eventInBubble;
?>
<a class="digirisk-safetytalk-event digirisk-safetytalk-event--<?php print $event['state'] . ($eventMovable ? ' digirisk-safetytalk-event--movable' : ''); ?>" <?php print digiriskSafetyTalkEventAttributes($event); ?> draggable="<?php print $eventMovable ? 'true' : 'false'; ?>"<?php print $eventInBubble ? ' tabindex="-1"' : ''; ?>>
    <span class="digirisk-safetytalk-event__picto">
        <?php if (dol_strlen($event['picto'])) { ?>
        <img src="<?php print dol_escape_htmltag($event['picto']); ?>" alt="" draggable="false">
        <?php } else { ?>
        <i class="fas fa-comments"></i>
        <?php } ?>
    </span>
    <span class="digirisk-safetytalk-event__body">
        <?php if ($calendar['cycleId'] <= 0) { ?>
        <span class="digirisk-safetytalk-event__cycle"><?php print dol_escape_htmltag($event['cycle']); ?></span>
        <?php } ?>
        <span class="digirisk-safetytalk-event__line">
            <span class="digirisk-safetytalk-event__time"><?php print $event['time']; ?></span>
            <?php if ($event['total'] > 0) { ?>
            <span class="digirisk-safetytalk-event__signed" title="<?php print dol_escape_htmltag($langs->trans('SafetyTalkSignedCount', $event['signed'], $event['total'])); ?>"><i class="fas fa-signature"></i> <?php print $event['signed'] . '/' . $event['total']; ?></span>
            <?php } ?>
        </span>
        <span class="digirisk-safetytalk-event__title"><?php print dol_escape_htmltag($event['label']); ?></span>
    </span>
</a>
