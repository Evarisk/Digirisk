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
 * \file    core/tpl/frontend/safetytalk_plan_list.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Talks of every plan, plan by plan: the ones to come or to sign in sight, the ones that are over folded.
 *          Expects: $langs, $listRows (each ['cycle' => Project, 'url', 'peopleCount', 'events']).
 */

global $langs;

$talkEventCycle = false;
foreach ($listRows as $listRow) {
    $doneEvents = array_filter($listRow['events'], fn ($event) => $event['state'] === 'done');
    $openEvents = array_filter($listRow['events'], fn ($event) => $event['state'] !== 'done'); ?>
<section class="digirisk-safetytalk-plan">
    <a class="digirisk-safetytalk-plan__head" href="<?php print dol_escape_htmltag($listRow['url']); ?>">
        <span class="digirisk-safetytalk-plan__title"><?php print dol_escape_htmltag($listRow['cycle']->title); ?></span>
        <span class="digirisk-safetytalk-plan__info"><?php print dol_escape_htmltag($langs->transnoentities('Project') . ' ' . $listRow['cycle']->ref); ?></span>
        <span class="digirisk-safetytalk-plan__info"><i class="fas fa-users"></i> <?php print $listRow['peopleCount']; ?></span>
        <span class="digirisk-safetytalk-plan__info"><i class="fas fa-comments"></i> <?php print count($listRow['events']); ?></span>
        <?php print digiriskSafetyTalkCycleStatusHtml($listRow['cycle']); ?>
        <i class="fas fa-chevron-right"></i>
    </a>
    <?php if (empty($openEvents)) { ?>
    <div class="digirisk-safetytalk-plan__empty"><?php print $langs->trans('SafetyTalkPlanNothingLeft'); ?></div>
    <?php } else { ?>
    <div class="digirisk-safetytalk-timeline">
        <?php foreach ($openEvents as $talkEvent) {
            require __DIR__ . '/safetytalk_talk_item.tpl.php';
        } ?>
    </div>
    <?php }
    if (!empty($doneEvents)) { ?>
    <details class="digirisk-safetytalk-plan__done">
        <summary><i class="fas fa-check-circle"></i> <?php print $langs->trans('SafetyTalkPlanHeld', count($doneEvents)); ?></summary>
        <div class="digirisk-safetytalk-timeline">
            <?php foreach ($doneEvents as $talkEvent) {
                require __DIR__ . '/safetytalk_talk_item.tpl.php';
            } ?>
        </div>
    </details>
    <?php } ?>
</section>
<?php }
