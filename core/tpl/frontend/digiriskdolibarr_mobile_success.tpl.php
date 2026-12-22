<?php
/* Copyright (C) 2025 EVARISK <technique@evarisk.com>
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
 * \file    core/tpl/frontend/digiriskdolibarr_mobile_success.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Success screen shared by the mobile quick-creation interfaces.
 *          Reads as a receipt: the reference is the anchor, then what already happened, then the
 *          QR code to hand round on site so the people involved can join the spread.
 *          Expects: $langs, $successTitle, $successRef, $successLabel, $successFacts, $successShareUrl,
 *                   $successViewUrl, $successViewLabel, $successAgainUrl, $successAgainLabel.
 *          Optional: $successArchiveUrl, $successArchiveLabel, $successArchiveConfirmTitle, $successArchiveConfirmText
 *                    (archive button and its confirmation, shown when the URL is set),
 *                    $successArchiveDisabledText (archive button shown greyed out with this reason, when there is no URL yet),
 *                    $successBannerText (confirmation banner on top, ready to print),
 *                    $successExtraBlockFile (template, or list of templates, of the blocks proper to the object),
 *                    $successFooterBlockFile (same, for discreet secondary actions under the buttons),
 *                    $successTopBlockFile (same, on top of the screen, e.g. a bar with the way back and the actions:
 *                    the buttons at the bottom are then left out by giving no $successViewUrl nor $successAgainUrl).
 */

global $langs;

$successQrCode = digiriskGetQrCodeImage($successShareUrl, $langs->transnoentities('MobileSpreadShareTitle'));
?>
<div class="pwa-container digirisk-mobile">
    <?php
    foreach ((array) ($successTopBlockFile ?? []) as $successTopBlock) {
        if (file_exists($successTopBlock)) {
            require $successTopBlock;
        }
    }
    ?>
    <?php if (!empty($successBannerText)) { ?>
    <!-- Confirmation right after the form was saved: stays on screen, unlike a notification -->
    <div class="digirisk-mobile-success-banner" role="status">
        <i class="fas fa-check-circle"></i>
        <span><?php print $successBannerText; ?></span>
    </div>
    <?php } ?>
    <div class="digirisk-mobile-card digirisk-mobile-success">
        <?php if (!empty($successTitle)) { ?>
        <div class="digirisk-mobile-success__eyebrow">
            <i class="fas fa-check"></i> <?php print dol_escape_htmltag($successTitle); ?>
        </div>
        <?php } ?>
        <div class="digirisk-mobile-success__ref"><?php print !empty($successRefHtml) ? $successRefHtml : dol_escape_htmltag($successRef); ?></div>
        <?php if (dol_strlen($successLabel)) { ?>
        <div class="digirisk-mobile-success__label"><?php print dol_escape_htmltag($successLabel); ?></div>
        <?php } ?>

        <?php if (!empty($successExtraInfoHtml)) { ?>
        <div class="digirisk-mobile-success__extrainfo" style="margin-top: 10px; font-size: 0.9em; color: #555;">
            <?php print $successExtraInfoHtml; ?>
        </div>
        <?php } ?>

    </div>

    <?php if (!empty($successCustomFactsHtml)) {
        print $successCustomFactsHtml;
    } elseif (!empty($successFacts)) { ?>
    <div class="digirisk-mobile-card digirisk-mobile-success-facts">
        <div class="digirisk-mobile-extsign__title" style="margin-bottom: 15px;"><i class="fas fa-chart-line"></i> Avancement</div>
        <ul class="digirisk-mobile-success__facts" style="margin-bottom: 0;">
            <?php foreach ($successFacts as $successFact) {
                $icon = 'fa-check-circle';
                $color = '';
                $text = $successFact;
                if (is_array($successFact)) {
                    $text = $successFact['text'];
                    if (!empty($successFact['status']) && $successFact['status'] === 'pending') {
                        $icon = 'fa-times-circle';
                        $color = 'color: #d32f2f;';
                    }
                    if (!empty($successFact['icon'])) {
                        $icon = $successFact['icon'];
                    }
                    if (!empty($successFact['color'])) {
                        $color = 'color: ' . $successFact['color'] . ';';
                    }
                }
            ?>
            <li><i class="fas <?php print $icon; ?>" style="<?php print $color; ?>"></i><span><?php print dol_escape_htmltag($text); ?></span></li>
            <?php } ?>
        </ul>
    </div>
    <?php } ?>

    <?php if (!empty($successEuBlockHtml)) {
        print $successEuBlockHtml;
    } ?>

    <?php
    // Blocs propres a l'objet cree (signature de l'entreprise exterieure, surveillance apres travaux du
    // permis de feu), inseres ici pour que l'ecran commun reste identique d'un objet a l'autre
    foreach ((array) ($successExtraBlockFile ?? []) as $successExtraBlock) {
        if (file_exists($successExtraBlock)) {
            require $successExtraBlock;
        }
    }
    ?>

    <?php if (dol_strlen($successShareUrl)) { ?>
    <?php
    $shareIsDisabled = isset($successShareEnabled) && $successShareEnabled === false;
    $shareOpacityStyle = $shareIsDisabled ? 'opacity: 0.3; pointer-events: none;' : '';
    ?>
    <div class="digirisk-mobile-card digirisk-mobile-share">
        <div class="digirisk-mobile-share__title"><i class="fas fa-paper-plane" style="margin-right: 8px;"></i><?php print $langs->trans('MobileSpreadShareTitle'); ?></div>
        <div class="digirisk-mobile-share__text"><?php print $langs->trans('MobileSpreadShareText'); ?></div>

        <?php if (dol_strlen($successQrCode)) { ?>
        <div class="digirisk-mobile-share__qr" style="<?php print $shareOpacityStyle; ?>">
            <div class="digirisk-mobile-share__qr-frame"><?php print $successQrCode; ?></div>
        </div>
        <?php } ?>

        <div class="digirisk-mobile-share__copy copy-signatureurl-container" style="<?php print $shareOpacityStyle; ?>">
            <div class="digirisk-mobile-share__link">
                <a href="<?php print $successShareUrl; ?>" target="_blank"><?php print dol_escape_htmltag($successShareUrl); ?></a>
                <i class="fas fa-clipboard copy-signatureurl" data-signature-url="<?php print dol_escape_htmltag($successShareUrl); ?>" title="<?php print dol_escape_htmltag($langs->trans('ClickToCopyToClipboard')); ?>"></i>
            </div>
            <span class="copied-to-clipboard" style="display: none;"><?php print $langs->trans('CopiedToClipboard'); ?></span>
        </div>

        <?php if ($shareIsDisabled && !empty($successShareDisabledText)) { ?>
        <div style="margin-top: 15px; padding: 12px; background: #fff3cd; color: #856404; border-radius: 6px; text-align: center; font-size: 0.9em; font-weight: 500;">
            <i class="fas fa-exclamation-triangle"></i> <?php print dol_escape_htmltag($successShareDisabledText); ?>
        </div>
        <?php } else { ?>
        <a class="digirisk-mobile-success__button digirisk-mobile-success__button--primary" href="<?php print $successShareUrl; ?>" target="_blank">
            <i class="fas fa-external-link-alt"></i> <?php print $langs->trans('MobileSpreadOpen'); ?>
        </a>
        <?php } ?>
    </div>
    <?php } ?>

    <?php
    $diffusionModDisabled = !isModEnabled('doliletter');
    if ($diffusionModDisabled) {
    ?>
    <div style="text-align: center; color: #d32f2f; margin-bottom: 5px; font-size: 0.9em; padding: 0 15px;">
        <i class="fas fa-exclamation-triangle"></i> Module DoliLetter manquant pour la diffusion - Contacter votre administrateur
    </div>
    <?php } ?>
    <?php if (!empty($successViewUrl) || !empty($successAgainUrl) || !empty($successArchiveUrl) || !empty($successArchiveDisabledText)) { ?>
    <div class="digirisk-mobile-success__actions<?php print (!empty($successArchiveUrl) || !empty($successArchiveDisabledText)) ? ' digirisk-mobile-success__actions--wrap' : ''; ?>">
        <?php if (!empty($successViewUrl)) { ?>
        <a class="digirisk-mobile-success__button" href="<?php print $successViewUrl; ?>"><?php print dol_escape_htmltag($successViewLabel); ?></a>
        <?php } ?>
        <?php if (!empty($successArchiveUrl)) { ?>
        <a id="digirisk-mobile-archive" class="digirisk-mobile-success__button digirisk-mobile-archive-open" href="<?php print $successArchiveUrl; ?>"><?php print dol_escape_htmltag($successArchiveLabel); ?></a>
        <?php } elseif (!empty($successArchiveDisabledText)) { ?>
        <span class="digirisk-mobile-success__button digirisk-mobile-success__button--disabled" title="<?php print dol_escape_htmltag($successArchiveDisabledText); ?>"><?php print dol_escape_htmltag($successArchiveLabel); ?></span>
        <?php } ?>
        <?php if (!empty($successAgainUrl)) { ?>
        <a class="digirisk-mobile-success__button" href="<?php print $successAgainUrl; ?>"><?php print dol_escape_htmltag($successAgainLabel); ?></a>
        <?php } ?>
    </div>
    <?php } ?>

    <?php
    // Actions secondaires, discretes, sous les boutons (enregistrer le plan de prevention comme trame)
    foreach ((array) ($successFooterBlockFile ?? []) as $successFooterBlock) {
        if (file_exists($successFooterBlock)) {
            require $successFooterBlock;
        }
    }
    ?>

    <?php if (!empty($successArchiveUrl)) { ?>
    <!-- Archive confirmation: the application offers no way back, and a mistap on a phone is easy -->
    <div class="digirisk-mobile-confirm-modal digirisk-mobile-archive-modal digirisk-mobile-archive-modal--<?php print $object->element; ?> hidden">
        <div class="digirisk-mobile-confirm-modal__overlay digirisk-mobile-confirm-cancel"></div>
        <div class="digirisk-mobile-risk-modal__dialog">
            <div class="digirisk-mobile-risk-modal__header">
                <span><?php print dol_escape_htmltag($successArchiveConfirmTitle); ?></span>
                <button type="button" class="digirisk-mobile-confirm-cancel"><i class="fas fa-times"></i></button>
            </div>
            <div class="digirisk-mobile-confirm-modal__body"><?php print dol_escape_htmltag($successArchiveConfirmText); ?></div>
            <div class="digirisk-mobile-confirm-modal__actions">
                <button type="button" class="digirisk-mobile-confirm-cancel wpeo-button button-grey"><?php print $langs->trans('Cancel'); ?></button>
                <a class="wpeo-button button-blue" href="<?php print $successArchiveUrl; ?>"><i class="fas fa-archive"></i> <?php print dol_escape_htmltag($successArchiveLabel); ?></a>
            </div>
        </div>
    </div>
    <?php } ?>
</div>
