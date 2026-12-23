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
 * \file    core/tpl/frontend/safetytalk_theme_tiles.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Theme of a safety talk, picked in tiles with the pictogram of the danger category, or found by its name. The form around it
 *          holds the .digirisk-safetytalk-theme-input field, that safetytalk.js fills in.
 *          Expects: $langs, $selectedTheme (string, position of the danger category or '').
 */

global $langs;
?>
<div class="digirisk-safetytalk-theme-search">
    <i class="fas fa-search"></i>
    <input type="search" placeholder="<?php print dol_escape_htmltag($langs->trans('RiskAddDangerSearch')); ?>" aria-label="<?php print dol_escape_htmltag($langs->trans('RiskAddDangerSearch')); ?>" autocomplete="off">
</div>
<div class="digirisk-safetytalk-themes">
    <button type="button" class="digirisk-safetytalk-theme<?php print ($selectedTheme === '') ? ' active' : ''; ?>" data-theme="" data-name="">
        <span class="digirisk-safetytalk-theme__picto"><i class="fas fa-comments"></i></span>
        <span class="digirisk-safetytalk-theme__label"><?php print $langs->trans('SafetyTalkThemeNone'); ?></span>
    </button>
    <?php foreach (Risk::getDangerCategories() as $dangerCategory) { ?>
    <button type="button" class="digirisk-safetytalk-theme<?php print ($selectedTheme !== '' && (int) $selectedTheme === (int) $dangerCategory['position']) ? ' active' : ''; ?>" data-theme="<?php print (int) $dangerCategory['position']; ?>" data-name="<?php print dol_escape_htmltag($dangerCategory['name']); ?>">
        <span class="digirisk-safetytalk-theme__picto"><img src="<?php print dol_escape_htmltag(dol_buildpath('/digiriskdolibarr/img/categorieDangers/' . $dangerCategory['thumbnail_name'] . '.png', 1)); ?>" alt="" loading="lazy"></span>
        <span class="digirisk-safetytalk-theme__label"><?php print dol_escape_htmltag($dangerCategory['name']); ?></span>
    </button>
    <?php } ?>
    <div class="digirisk-safetytalk-themes__empty hidden" role="status"><?php print $langs->trans('RiskAddDangerNoMatch'); ?></div>
</div>
