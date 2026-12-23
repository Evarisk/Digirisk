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
 * \file    core/tpl/frontend/safetytalk_project_view.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Screen of a cycle of safety talks: its name, then two tabs, its planning, and its talks in the order
 *          they are held with the people who take part in them.
 *          Expects: $db, $langs, $object (cycle), $talks, $people (digiriskSafetyTalkGetPeopleNames()), $permissiontoadd,
 *          $permissiontodelete, $cycleSignedCount, $safetyTalkTab ('planning' or 'talks'), $calendar, $calendarCycles
 *          and $calendarCreate for the planning, $talkEvents for the talks.
 */

global $db, $langs;

$talkCardUrl = dol_buildpath('/digiriskdolibarr/view/safetytalk/safetytalk_card.php', 1);

$savedBanner = '';
if (GETPOST('saved', 'aZ09') === 'created') {
    $savedBanner = $langs->trans('SafetyTalkCycleCreated', $object->ref);
} elseif (GETPOST('saved', 'aZ09') === 'updated') {
    $savedBanner = $langs->trans('SafetyTalkCycleUpdated', $object->ref);
} elseif (GETPOST('saved', 'aZ09') === 'talk_deleted') {
    $savedBanner = $langs->trans('SafetyTalkTalkDeleted', GETPOST('ref', 'alphanohtml'));
}

// Way back and actions on top, in sight whatever the length of the list of talks
$topbarBackUrl   = dol_buildpath('/digiriskdolibarr/view/frontend/pwa_safetytalk_list.php', 1);
$topbarBackLabel = $langs->transnoentities('SafetyTalkCycles');
$topbarActions   = [];
if ($permissiontoadd) {
    $topbarActions[] = ['label' => $langs->transnoentities('Modify'), 'icon' => 'fa-pen', 'url' => $_SERVER['PHP_SELF'] . '?id=' . $object->id . '&action=edit'];
}
$topbarActions[] = ['label' => $langs->transnoentities('SafetyTalkPlanningPdf'), 'icon' => 'fa-file-pdf', 'url' => $_SERVER['PHP_SELF'] . '?id=' . $object->id . '&action=planning&token=' . newToken(), 'target' => '_blank'];
if ($permissiontodelete) {
    $topbarActions[] = [
        'label'   => $langs->transnoentities('SafetyTalkDeleteCycle'),
        'icon'    => 'fa-trash-alt',
        'post'    => ['action' => 'delete', 'id' => $object->id, 'signed_count' => $cycleSignedCount],
        'confirm' => empty($talks) ? $langs->transnoentities('SafetyTalkDeleteEmptyCycleConfirm', $object->ref) : $langs->transnoentities('SafetyTalkDeleteCycleConfirm', $object->ref, count($talks)),
        'warning' => $cycleSignedCount > 0 ? $langs->transnoentities('SafetyTalkDeleteSignedWarning', $cycleSignedCount) : '',
    ];
} elseif ($permissiontoadd) {
    $topbarActions[] = ['label' => $langs->transnoentities('SafetyTalkDeleteCycle'), 'icon' => 'fa-trash-alt', 'blocked' => $langs->transnoentities('SafetyTalkErrorDeleteCycleRight')];
}
if ($permissiontoadd) {
    $topbarActions[] = ['label' => $langs->transnoentities('SafetyTalkNewTalk'), 'icon' => 'fa-plus', 'url' => $talkCardUrl . '?project_id=' . $object->id . '&action=create', 'primary' => true];
}
?>
<div class="pwa-container digirisk-mobile digirisk-safetytalk digirisk-safetytalk--wide">
    <?php require __DIR__ . '/safetytalk_topbar.tpl.php'; ?>

    <?php if (dol_strlen($savedBanner)) { ?>
    <div class="digirisk-mobile-success-banner" role="status">
        <i class="fas fa-check-circle"></i>
        <span><?php print dol_escape_htmltag($savedBanner); ?></span>
    </div>
    <?php } ?>

    <?php if (!digiriskSafetyTalkSpreadAvailable()) { ?>
    <div class="digirisk-safetytalk-warning"><i class="fas fa-exclamation-triangle"></i> <?php print $langs->trans('SafetyTalkSpreadMissing'); ?></div>
    <?php } ?>

    <div class="digirisk-mobile-card digirisk-safetytalk-cycle">
        <div class="digirisk-safetytalk-cycle__head">
            <span class="digirisk-safetytalk-ref"><?php print $object->getNomUrl(1, '', 0, '', '-', 0, 0, 'nocss'); ?></span>
            <?php print digiriskSafetyTalkCycleStatusHtml($object); ?>
        </div>
        <div class="digirisk-safetytalk-cycle__title"><?php print dol_escape_htmltag($object->title); ?></div>
        <?php if ($safetyTalkTab === 'talks') {
            if (dol_strlen(dol_string_nohtmltag((string) $object->description))) { ?>
        <div class="digirisk-safetytalk-cycle__description"><?php print dol_escape_htmltag(dol_string_nohtmltag((string) $object->description, 0), 0, 1); ?></div>
            <?php } ?>

        <div class="digirisk-safetytalk-cycle__label"><i class="fas fa-users"></i> <?php print $langs->trans('SafetyTalkCardParticipants', count($people)); ?></div>
            <?php require __DIR__ . '/safetytalk_people_chips.tpl.php';
        } ?>
    </div>

    <?php
    $safetyTalkTabUrl = $_SERVER['PHP_SELF'] . '?id=' . $object->id;
    require __DIR__ . '/safetytalk_tabs.tpl.php';

    if ($safetyTalkTab === 'planning') {
        require __DIR__ . '/safetytalk_calendar.tpl.php';
    } elseif (empty($talkEvents)) { ?>
    <div class="digirisk-pwa-empty">
        <i class="fas fa-comments"></i>
        <div><?php print $langs->trans('SafetyTalkNoTalk'); ?></div>
    </div>
    <?php } else { ?>
    <div class="digirisk-safetytalk-timeline">
        <?php
        $talkEventCycle = false;
        foreach ($talkEvents as $talkEvent) {
            require __DIR__ . '/safetytalk_talk_item.tpl.php';
        } ?>
    </div>
    <?php } ?>

    <?php require __DIR__ . '/safetytalk_confirm_modal.tpl.php'; ?>
</div>
