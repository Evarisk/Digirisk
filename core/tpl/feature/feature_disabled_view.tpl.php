<?php
/* Copyright (C) 2026 EVARISK
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    core/tpl/feature/feature_disabled_view.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Shown in place of a page whose module is off
 *
 * Rendered by digiriskdolibarr_feature_guard() (inherits its scope).
 * Expects: $langs, $feature, $featureKey, $featureLabel, $missingDolibarr, $permissionToRead, $canEnable, $modulesUrl, $backToPage.
 */
?>
<div class="digirisk-feature-off">
    <span class="digirisk-feature__icon"><i class="<?php echo $feature['icon']; ?>"></i></span>
    <div class="digirisk-feature-off__title"><?php echo $langs->trans('FeatureIsDisabled', $featureLabel); ?></div>
    <div class="digirisk-feature-off__help">
        <?php
        if ($missingDolibarr) {
            echo $langs->trans('FeatureNeedsDolibarr', $langs->transnoentities('FeatureDolibarr' . ucfirst($feature['dolibarr'])));
        } else {
            echo $langs->trans($canEnable ? 'FeatureIsDisabledHelp' : 'FeatureIsDisabledAskAdmin');
        }
        ?>
    </div>
    <div class="digirisk-feature-off__actions">
        <?php if ($canEnable) : ?>
            <form method="POST" action="<?php echo $modulesUrl; ?>">
                <input type="hidden" name="token" value="<?php echo newToken(); ?>">
                <input type="hidden" name="action" value="setfeature">
                <input type="hidden" name="feature" value="<?php echo $featureKey; ?>">
                <input type="hidden" name="state" value="1">
                <input type="hidden" name="backtopage" value="<?php echo dol_escape_htmltag($backToPage); ?>">
                <button type="submit" class="digirisk-feature-off__enable"><?php echo $langs->trans('FeatureEnable'); ?></button>
            </form>
        <?php endif; ?>
        <?php if ($permissionToRead) : ?>
            <a href="<?php echo $modulesUrl; ?>"><?php echo $langs->trans('FeatureSeeModules'); ?></a>
        <?php endif; ?>
    </div>
</div>
