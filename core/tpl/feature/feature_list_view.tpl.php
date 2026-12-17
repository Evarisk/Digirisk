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
 * \file    core/tpl/feature/feature_list_view.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Modules of Digirisk: one card and one switch per module, by group. Each switch is a form of its own, so the
 *          page works without JavaScript; js/modules/feature.js sends them without leaving the page.
 *
 * Rendered by admin/modules.php (inherits its scope).
 * Expects: $langs, $permissionToWrite, $features, $featureGroups, $enabledCount, $unusedKeys.
 */

$choices = [
    'essential' => ['icon' => 'fas fa-star', 'label' => $langs->trans('FeatureChoiceEssential'), 'help' => $langs->trans('FeatureChoiceEssentialHelp'), 'confirm' => $langs->trans('FeatureChoiceEssentialConfirm')],
    'used'      => ['icon' => 'fas fa-broom', 'label' => $langs->trans('FeatureChoiceUsed', count($unusedKeys)), 'help' => $langs->trans('FeatureChoiceUsedHelp'), 'confirm' => ''],
    'all'       => ['icon' => 'fas fa-check-double', 'label' => $langs->trans('FeatureChoiceAll'), 'help' => '', 'confirm' => ''],
];
if (empty($unusedKeys)) {
    unset($choices['used']);
}
if ($enabledCount == count($features)) {
    unset($choices['all']);
}
?>
<div class="digirisk-features">
    <div class="digirisk-features__head">
        <div class="digirisk-features__intro">
            <div class="digirisk-features__count"><?php echo $langs->trans('FeatureEnabledCount', $enabledCount, count($features)); ?></div>
            <div class="digirisk-features__help"><?php echo $langs->trans('FeatureModulesHelp'); ?></div>
        </div>
        <?php if ($permissionToWrite) : ?>
            <div class="digirisk-features__choices">
                <?php foreach ($choices as $choiceKey => $choice) : ?>
                    <form method="POST" action="<?php echo $_SERVER['PHP_SELF']; ?>"<?php echo $choice['confirm'] ? ' data-confirm="' . dol_escape_htmltag($choice['confirm']) . '"' : ''; ?>>
                        <input type="hidden" name="token" value="<?php echo newToken(); ?>">
                        <input type="hidden" name="action" value="setfeatures">
                        <input type="hidden" name="choice" value="<?php echo $choiceKey; ?>">
                        <button type="submit" class="digirisk-features__choice" title="<?php echo dol_escape_htmltag($choice['help']); ?>">
                            <i class="<?php echo $choice['icon']; ?>"></i><?php echo $choice['label']; ?>
                        </button>
                    </form>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php foreach ($featureGroups as $featureGroup) : ?>
        <h3 class="digirisk-features__group"><?php echo $featureGroup['label']; ?></h3>
        <div class="digirisk-features__grid">
            <?php foreach ($featureGroup['cards'] as $featureKey => $card) : ?>
                <form method="POST" action="<?php echo $_SERVER['PHP_SELF']; ?>" class="digirisk-feature<?php echo $card['enabled'] ? '' : ' digirisk-feature--off'; ?>" data-feature="<?php echo $featureKey; ?>">
                    <input type="hidden" name="token" value="<?php echo newToken(); ?>">
                    <input type="hidden" name="action" value="setfeature">
                    <input type="hidden" name="feature" value="<?php echo $featureKey; ?>">
                    <input type="hidden" name="state" value="<?php echo $card['enabled'] ? 0 : 1; ?>">

                    <span class="digirisk-feature__icon"><i class="<?php echo $card['icon']; ?>"></i></span>
                    <div class="digirisk-feature__body">
                        <div class="digirisk-feature__label"><?php echo dol_escape_htmltag($card['label']); ?></div>
                        <div class="digirisk-feature__description"><?php echo dol_escape_htmltag($card['description']); ?></div>
                        <div class="digirisk-feature__facts">
                            <?php if ($card['missingDolibarr']) : ?>
                                <span class="digirisk-feature__need"><?php echo $langs->trans('FeatureNeedsDolibarr', $card['missingDolibarr']); ?></span>
                            <?php elseif ($card['missingModules']) : ?>
                                <span class="digirisk-feature__need"><?php echo $langs->trans('FeatureNeeds', $card['missingModules']); ?></span>
                            <?php elseif ($card['hasMissingKey']) : ?>
                                <span class="digirisk-feature__need"><?php echo $langs->trans('FeatureNeedsKey'); ?></span>
                            <?php elseif ($card['isUnused']) : ?>
                                <span class="digirisk-feature__need"><?php echo $langs->trans('FeatureNeverUsed'); ?></span>
                            <?php elseif ($card['usage']) : ?>
                                <span><?php echo dol_escape_htmltag($card['usage']); ?></span>
                            <?php endif; ?>
                            <?php if ($card['setupUrl']) : ?>
                                <a href="<?php echo dol_escape_htmltag($card['setupUrl']); ?>"><i class="fas fa-cog"></i><?php echo $langs->trans('FeatureSetup'); ?></a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <button type="submit" class="digirisk-feature__switch" role="switch" aria-checked="<?php echo $card['enabled'] ? 'true' : 'false'; ?>" aria-label="<?php echo dol_escape_htmltag($card['label']); ?>"<?php echo !$permissionToWrite || $card['missingDolibarr'] ? ' disabled' : ''; ?>></button>
                </form>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
</div>
