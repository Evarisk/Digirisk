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
 * \file    core/tpl/frontend/safetytalk_calendar.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Planning of the safety talks. By month: a grid of weeks, a talk is dragged to another day, and an empty
 *          day opens a new talk. By year: twelve small months, the talks of a day show when it is pointed at.
 *          Expects: $langs, $calendar (digiriskSafetyTalkBuildCalendar()), $calendarCycles (Project[], plans a talk
 *          can be added to, empty when the user may add none), $calendarCreate (bool, button to add a talk in the
 *          bar of the calendar).
 */

global $langs;

$calendarCanAdd = !empty($calendarCycles);
$weekDays       = digiriskSafetyTalkWeekDays();
$stateLabels    = digiriskSafetyTalkStateLabels();
$monthTalks     = [];
?>
<div class="digirisk-safetytalk-calendar" data-default-time="<?php print DIGIRISKDOLIBARR_SAFETYTALK_DEFAULT_TIME; ?>">
    <div class="digirisk-safetytalk-calendar__bar">
        <div class="digirisk-safetytalk-calendar__nav">
            <a class="digirisk-safetytalk-calendar__arrow" href="<?php print dol_escape_htmltag($calendar['previousUrl']); ?>" aria-label="<?php print dol_escape_htmltag($langs->trans('Previous')); ?>"><i class="fas fa-chevron-left"></i></a>
            <a class="digirisk-safetytalk-calendar__arrow" href="<?php print dol_escape_htmltag($calendar['nextUrl']); ?>" aria-label="<?php print dol_escape_htmltag($langs->trans('Next')); ?>"><i class="fas fa-chevron-right"></i></a>
            <span class="digirisk-safetytalk-calendar__title"><?php print dol_escape_htmltag($calendar['title']); ?></span>
        </div>
        <?php if (dol_strlen($calendar['comingUrl'])) { ?>
        <a class="digirisk-safetytalk-calendar__coming" href="<?php print dol_escape_htmltag($calendar['comingUrl']); ?>"><i class="fas fa-flag"></i> <?php print dol_escape_htmltag($langs->transnoentities('SafetyTalkPlanningNext', $calendar['comingText'])); ?></a>
        <?php } ?>
        <div class="digirisk-safetytalk-calendar__tools">
            <a class="digirisk-safetytalk-calendar__today" href="<?php print dol_escape_htmltag($calendar['todayUrl']); ?>"><?php print $langs->trans('Today'); ?></a>
            <span class="digirisk-safetytalk-calendar__views">
                <?php foreach (['month' => 'Month', 'year' => 'Year'] as $viewName => $viewLabel) { ?>
                <a class="<?php print $viewName === $calendar['view'] ? 'active' : ''; ?>" href="<?php print dol_escape_htmltag($calendar['viewUrls'][$viewName]); ?>"<?php print $viewName === $calendar['view'] ? ' aria-current="true"' : ''; ?>><?php print $langs->trans($viewLabel); ?></a>
                <?php } ?>
            </span>
            <?php if ($calendarCanAdd && !empty($calendarCreate)) { ?>
            <button type="button" class="digirisk-safetytalk-calendar__create digirisk-safetytalk-day-add" data-date="<?php print dol_print_date(dol_now(), '%Y-%m-%d', 'tzuserrel'); ?>"><i class="fas fa-plus"></i> <span><?php print $langs->trans('SafetyTalkNewTalk'); ?></span></button>
            <?php } ?>
        </div>
    </div>

    <?php if ($calendar['view'] === 'month') {
        $month = $calendar['months'][0]; ?>
    <div class="digirisk-safetytalk-month">
        <div class="digirisk-safetytalk-month__week digirisk-safetytalk-month__week--head">
            <span class="digirisk-safetytalk-month__number"></span>
            <?php foreach ($weekDays as $weekDay) { ?>
            <span class="digirisk-safetytalk-month__name"><span><?php print $langs->trans($weekDay); ?></span><span><?php print $langs->trans($weekDay . 'Min'); ?></span></span>
            <?php } ?>
        </div>
        <?php foreach ($month['weeks'] as $week) { ?>
        <div class="digirisk-safetytalk-month__week">
            <span class="digirisk-safetytalk-month__number" title="<?php print dol_escape_htmltag($langs->trans('Week') . ' ' . $week['number']); ?>"><?php print $week['number']; ?></span>
            <?php foreach ($week['days'] as $day) {
                $dayEvents = $calendar['events'][$day['date']] ?? [];
                if (!$day['outside']) {
                    $monthTalks = array_merge($monthTalks, $dayEvents);
                } ?>
            <div class="digirisk-safetytalk-day<?php print ($day['outside'] ? ' digirisk-safetytalk-day--outside' : '') . ($day['weekend'] ? ' digirisk-safetytalk-day--weekend' : '') . ($day['today'] ? ' digirisk-safetytalk-day--today' : '') . ($calendarCanAdd ? ' digirisk-safetytalk-day--open' : ''); ?>" data-date="<?php print $day['date']; ?>">
                <div class="digirisk-safetytalk-day__head">
                    <span class="digirisk-safetytalk-day__number"><?php print $day['day']; ?></span>
                    <?php if ($calendarCanAdd) { ?>
                    <button type="button" class="digirisk-safetytalk-day__add digirisk-safetytalk-day-add" data-date="<?php print $day['date']; ?>" aria-label="<?php print dol_escape_htmltag($langs->trans('SafetyTalkNewTalk') . ' ' . $day['day']); ?>"><i class="fas fa-plus"></i></button>
                    <?php } ?>
                </div>
                <?php foreach ($dayEvents as $event) { ?>
                <?php $eventInBubble = false;
                require __DIR__ . '/safetytalk_event.tpl.php'; ?>
                <?php } ?>
            </div>
            <?php } ?>
        </div>
        <?php } ?>
    </div>

    <!-- On a phone the days only have room for the pictograms: the talks of the month are told in full under it -->
    <div class="digirisk-safetytalk-calendar__agenda">
        <?php if (empty($monthTalks)) { ?>
        <div class="digirisk-safetytalk-calendar__empty"><?php print $langs->trans('SafetyTalkPlanningEmptyMonth'); ?></div>
        <?php }
        $talkEventCycle = ($calendar['cycleId'] <= 0);
        foreach ($monthTalks as $talkEvent) {
            require __DIR__ . '/safetytalk_talk_item.tpl.php';
        } ?>
    </div>
    <?php } else { ?>
    <div class="digirisk-safetytalk-year">
        <?php foreach ($calendar['months'] as $month) {
            $monthUrl = digiriskSafetyTalkPlanningUrl($calendar['cycleId'], 'month', $month['key']); ?>
        <section class="digirisk-safetytalk-mini<?php print $month['key'] === dol_print_date(dol_now(), '%Y-%m', 'tzuserrel') ? ' digirisk-safetytalk-mini--current' : ''; ?>">
            <a class="digirisk-safetytalk-mini__title" href="<?php print dol_escape_htmltag($monthUrl); ?>"><?php print dol_escape_htmltag($month['label']); ?></a>
            <div class="digirisk-safetytalk-mini__grid">
                <?php foreach ($weekDays as $weekDay) { ?>
                <span class="digirisk-safetytalk-mini__name"><?php print $langs->trans('Short' . $weekDay); ?></span>
                <?php }
                foreach ($month['weeks'] as $week) {
                    foreach ($week['days'] as $dayIndex => $day) {
                        if ($day['outside']) { ?>
                <span></span>
                        <?php continue;
                        }
                        $dayEvents = $calendar['events'][$day['date']] ?? [];
                        $dayClass  = 'digirisk-safetytalk-mini__day' . ($day['weekend'] ? ' digirisk-safetytalk-mini__day--weekend' : '') . ($day['today'] ? ' digirisk-safetytalk-mini__day--now' : '');
                        if (empty($dayEvents)) { ?>
                <span class="<?php print $dayClass; ?>"><?php print $day['day']; ?></span>
                        <?php } else {
                            // Several talks that day: the month tells them apart
                            $dayAttributes = count($dayEvents) == 1 ? digiriskSafetyTalkEventAttributes($dayEvents[0]) : 'href="' . dol_escape_htmltag($monthUrl) . '"';
                            $eventInBubble = true; ?>
                <span class="digirisk-safetytalk-mini__slot digirisk-safetytalk-mini__slot--<?php print (int) $dayIndex; ?>">
                    <a class="<?php print $dayClass . ' digirisk-safetytalk-mini__day--' . digiriskSafetyTalkDayState($dayEvents); ?>" <?php print $dayAttributes; ?> aria-label="<?php print dol_escape_htmltag($day['day'] . ' : ' . implode(' / ', array_column($dayEvents, 'label'))); ?>"><?php print $day['day']; ?></a>
                    <span class="digirisk-safetytalk-mini__bubble">
                        <?php foreach ($dayEvents as $event) {
                            require __DIR__ . '/safetytalk_event.tpl.php';
                        } ?>
                    </span>
                </span>
                        <?php }
                    }
                } ?>
            </div>
        </section>
        <?php } ?>
    </div>
    <?php } ?>

    <div class="digirisk-safetytalk-calendar__legend">
        <?php foreach (['upcoming', 'today', 'unsigned', 'done'] as $legendState) { ?>
        <span class="digirisk-safetytalk-calendar__key digirisk-safetytalk-calendar__key--<?php print $legendState; ?>"><?php print $langs->trans($stateLabels[$legendState]); ?></span>
        <?php }
        if ($calendarCanAdd && $calendar['view'] === 'month') { ?>
        <span class="digirisk-safetytalk-calendar__hint"><i class="fas fa-hand-pointer"></i> <?php print $langs->trans('SafetyTalkPlanningHint'); ?></span>
        <?php } ?>
    </div>

    <!-- Talk moved to another day, by hand or from its window -->
    <form method="POST" action="<?php print dol_escape_htmltag(dol_buildpath('/digiriskdolibarr/view/safetytalk/safetytalk_card.php', 1)); ?>" class="digirisk-safetytalk-move-form hidden">
        <input type="hidden" name="token" value="<?php print newToken(); ?>">
        <input type="hidden" name="action" value="move">
        <input type="hidden" name="id" value="">
        <input type="hidden" name="date_start" value="">
        <input type="hidden" name="from_plan" value="<?php print $calendar['cycleId'] > 0 ? 1 : 0; ?>">
        <input type="hidden" name="view" value="<?php print $calendar['view']; ?>">
    </form>

    <?php require __DIR__ . '/safetytalk_calendar_windows.tpl.php'; ?>
</div>
