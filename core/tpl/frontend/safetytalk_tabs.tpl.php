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
 * \file    core/tpl/frontend/safetytalk_tabs.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Two tabs of the safety talks, of a plan or of all of them: the planning, and the talks.
 *          Expects: $langs, $safetyTalkTab ('planning' or 'talks'), $safetyTalkTabUrl (address of the screen, to
 *          which the tab is added).
 */

global $langs;

$safetyTalkTabs = [
    'planning' => ['label' => 'SafetyTalkTabPlanning', 'icon' => 'fa-calendar-alt'],
    'talks'    => ['label' => 'SafetyTalks', 'icon' => 'fa-comments'],
];
?>
<nav class="digirisk-safetytalk-tabs">
    <?php foreach ($safetyTalkTabs as $tabName => $tab) { ?>
    <a class="digirisk-safetytalk-tab<?php print $tabName === $safetyTalkTab ? ' digirisk-safetytalk-tab--active' : ''; ?>" href="<?php print dol_escape_htmltag($safetyTalkTabUrl . (strpos($safetyTalkTabUrl, '?') === false ? '?' : '&') . 'tab=' . $tabName); ?>"<?php print $tabName === $safetyTalkTab ? ' aria-current="page"' : ''; ?>>
        <i class="fas <?php print $tab['icon']; ?>"></i>
        <span><?php print $langs->trans($tab['label']); ?></span>
    </a>
    <?php } ?>
</nav>
