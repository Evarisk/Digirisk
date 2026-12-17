<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       core/tpl/riskanalysis/risk/digiriskdolibarr_rps_dict_modal.tpl.php
 * \ingroup    digiriskdolibarr
 * \brief      Criteres des risques psychosociaux, ouverts depuis le bloc de qualification (#5877) : les 26 criteres
 *             de la grille RPS-DU de l'INRS, dont seules les questions se reformulent, et les questions complementaires de l'entite,
 *             que l'on ajoute, modifie, desactive ou supprime (core/ajax/save_rps_criterion.php). Elles sont posees
 *             apres les criteres de l'INRS dans l'evaluation d'une unite et dans les questionnaires des salaries.
 *
 *             Le comportement est dans js/modules/psychosocialScope.js, le style dans css/scss/page/_page-rps.scss.
 *
 * Variables attendues : $rpsScale, $rpsSubCategories (definis par le perimetre)
 */

global $db, $langs, $user;

if (empty($rpsScale)) {
    return;
}

require_once __DIR__ . '/../../../../lib/digiriskdolibarr_rpscriterion.lib.php';

$rpsGridCriteria    = digiriskRpsInrsGrid($db);
$rpsCustomCriteria  = digiriskRpsCustomCriteria($db, false);
$rpsCanEditCriteria = $user->hasRight('digiriskdolibarr', 'risk', 'write');
$rpsGridFamily      = '';

// The factor and the direction of a criterion, as the two tables write them
$rpsDictFactor = function (int $subPosition) use ($rpsSubCategories, $langs): string {
    return isset($rpsSubCategories[$subPosition]) ? 'F' . ($subPosition + 1) . ' ' . dol_escape_htmltag($langs->trans($rpsSubCategories[$subPosition]['label'])) : '&mdash;';
};
$rpsDictDirection = function (bool $reversed) use ($langs): string {
    return '<span title="' . dol_escape_htmltag($langs->trans($reversed ? 'PsychosocialResourceHelp' : 'PsychosocialConstraintHelp')) . '">' . $langs->trans($reversed ? 'PsychosocialResource' : 'PsychosocialConstraint') . '</span>';
};

?>
<div class="wpeo-modal" id="rps_dict_modal" data-endpoint="<?php echo dol_escape_htmltag(dol_buildpath('/digiriskdolibarr/core/ajax/save_rps_criterion.php', 1)); ?>"
     data-label-confirm-delete="<?php echo dol_escape_htmltag($langs->transnoentities('PsychosocialCustomCriterionConfirmDelete')); ?>"
     data-label-required="<?php echo dol_escape_htmltag($langs->transnoentities('PsychosocialCustomCriterionRequired')); ?>"
     data-label-reword-required="<?php echo dol_escape_htmltag($langs->transnoentities('PsychosocialInrsCriterionRequired')); ?>"
     data-label-original="<?php echo dol_escape_htmltag($langs->transnoentities('PsychosocialInrsCriterionOriginal', '%s')); ?>"
     data-label-original-direction="<?php echo dol_escape_htmltag($langs->transnoentities('PsychosocialInrsCriterionDirectionOriginal', '%s')); ?>">
    <div class="modal-container rps-modal-container">
        <div class="modal-header">
            <h2 class="modal-title"><i class="fas fa-sliders-h"></i> <?php echo $langs->trans('PsychosocialCriteriaTitle'); ?></h2>
            <div class="modal-close"><i class="fas fa-times"></i></div>
        </div>

        <div class="modal-content">
            <div class="rps-modal-sub">
                <?php echo dol_escape_htmltag($langs->trans('PsychosocialGridSource')); ?> &middot;
                <?php echo $langs->trans('PsychosocialCriteriaInrsLocked'); ?>
            </div>
            <div class="rps-dict-error" role="alert" hidden></div>

            <?php // The questions of the entity first: the part that changes ?>
            <section class="rps-dict-custom">
                <div class="rps-dict-custom-head">
                    <div>
                        <b><?php echo $langs->trans('PsychosocialCustomCriteriaFamily'); ?></b>
                        <span class="rps-dict-question"><?php echo $langs->trans('PsychosocialCustomCriteriaHint'); ?></span>
                    </div>
                    <?php if ($rpsCanEditCriteria) : ?>
                        <button type="button" class="wpeo-button button-blue button-size-small rps-dict-add"><i class="fas fa-plus"></i> <?php echo $langs->trans('PsychosocialNewCriterion'); ?></button>
                    <?php endif; ?>
                </div>

                <?php if ($rpsCanEditCriteria) : ?>
                    <div class="rps-dict-form" hidden>
                        <input type="hidden" class="rps-dict-form-id" value="0">
                        <label class="rps-dict-form-field rps-dict-form-field--wide">
                            <span><?php echo $langs->trans('PsychosocialGridCriterion'); ?></span>
                            <input type="text" class="rps-dict-form-label" maxlength="255" placeholder="<?php echo dol_escape_htmltag($langs->trans('PsychosocialCustomCriterionLabelPlaceholder')); ?>">
                        </label>
                        <label class="rps-dict-form-field rps-dict-form-field--wide">
                            <span><?php echo $langs->trans('PsychosocialCustomCriterionQuestion'); ?></span>
                            <textarea class="rps-dict-form-question" rows="2" placeholder="<?php echo dol_escape_htmltag($langs->trans('PsychosocialCustomCriterionQuestionPlaceholder')); ?>"></textarea>
                        </label>
                        <label class="rps-dict-form-field">
                            <span><?php echo $langs->trans('PsychosocialFactor'); ?></span>
                            <select class="rps-dict-form-factor">
                                <?php foreach ($rpsSubCategories as $rpsPosition => $rpsSub) :
                                    if ($rpsPosition > 5) {
                                        continue;
                                    } ?>
                                    <option value="<?php echo (int) $rpsPosition; ?>">F<?php echo (int) $rpsPosition + 1; ?> <?php echo dol_escape_htmltag($langs->trans($rpsSub['label'])); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <div class="rps-dict-form-field">
                            <span><?php echo $langs->trans('PsychosocialDirection'); ?></span>
                            <label class="rps-dict-form-radio"><input type="radio" name="rps-dict-direction" class="rps-dict-form-direction" value="0" checked> <?php echo $langs->trans('PsychosocialConstraintHelp'); ?></label>
                            <label class="rps-dict-form-radio"><input type="radio" name="rps-dict-direction" class="rps-dict-form-direction" value="1"> <?php echo $langs->trans('PsychosocialResourceHelp'); ?></label>
                        </div>
                        <div class="rps-dict-form-buttons">
                            <button type="button" class="wpeo-button button-grey button-size-small rps-dict-delete" hidden><i class="fas fa-trash"></i> <?php echo $langs->trans('Delete'); ?></button>
                            <span class="rps-dict-form-spacer"></span>
                            <button type="button" class="wpeo-button button-grey button-size-small rps-dict-cancel"><?php echo $langs->trans('Cancel'); ?></button>
                            <button type="button" class="wpeo-button button-blue button-size-small rps-dict-save"><i class="fas fa-check"></i> <?php echo $langs->trans('Save'); ?></button>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (empty($rpsCustomCriteria)) : ?>
                    <div class="rps-dict-empty opacitymedium"><?php echo $langs->trans('PsychosocialCustomCriteriaNone'); ?></div>
                <?php else : ?>
                    <table class="rps-dict-table">
                        <thead>
                        <tr>
                            <th class="rps-dict-position"><?php echo $langs->trans('PsychosocialNumberShort'); ?></th>
                            <th><?php echo $langs->trans('PsychosocialGridCriterion'); ?></th>
                            <th class="rps-dict-factor"><?php echo $langs->trans('PsychosocialFactor'); ?></th>
                            <th class="rps-dict-direction"><?php echo $langs->trans('PsychosocialDirection'); ?></th>
                            <th class="rps-dict-active"><?php echo $langs->trans('PsychosocialActive'); ?></th>
                            <th class="rps-dict-edit"></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php $rpsCustomNumber = count($rpsGridCriteria);
                        foreach ($rpsCustomCriteria as $rpsCustom) :
                            $rpsCustomNumber++; ?>
                            <tr class="rps-dict-row<?php echo $rpsCustom['active'] ? '' : ' is-inactive'; ?>" data-id="<?php echo (int) $rpsCustom['id']; ?>"
                                data-label="<?php echo dol_escape_htmltag($rpsCustom['name']); ?>" data-question="<?php echo dol_escape_htmltag($rpsCustom['question']); ?>"
                                data-factor="<?php echo (int) $rpsCustom['subCategory']; ?>" data-reversed="<?php echo $rpsCustom['reversed'] ? 1 : 0; ?>">
                                <td class="rps-dict-position"><?php echo $rpsCustomNumber; ?></td>
                                <td>
                                    <?php echo dol_escape_htmltag($rpsCustom['name']); ?>
                                    <span class="rps-dict-question"><?php echo dol_escape_htmltag($rpsCustom['question']); ?></span>
                                </td>
                                <td class="rps-dict-factor rps-dict-muted"><?php echo $rpsDictFactor($rpsCustom['subCategory']); ?></td>
                                <td class="rps-dict-direction rps-dict-muted"><?php echo $rpsDictDirection($rpsCustom['reversed']); ?></td>
                                <td class="rps-dict-active">
                                    <label class="rps-dict-switch" title="<?php echo dol_escape_htmltag($langs->trans('PsychosocialCriterionDisableNote')); ?>">
                                        <input type="checkbox" class="rps-dict-toggle"<?php echo $rpsCustom['active'] ? ' checked' : ''; ?><?php echo $rpsCanEditCriteria ? '' : ' disabled'; ?>
                                               aria-label="<?php echo dol_escape_htmltag($langs->trans('PsychosocialActive') . ' - ' . $rpsCustom['name']); ?>">
                                        <span></span>
                                    </label>
                                </td>
                                <td class="rps-dict-edit">
                                    <?php if ($rpsCanEditCriteria) : ?>
                                        <button type="button" class="wpeo-button button-transparent button-square-30 rps-dict-edit-button" title="<?php echo dol_escape_htmltag($langs->trans('Modify')); ?>"><i class="fas fa-pencil-alt button-icon"></i></button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

            <?php // The grid of the INRS: its questions may be reworded, and its direction turned with them; its number and factor stay ?>
            <?php if ($rpsCanEditCriteria) : ?>
                <div class="rps-dict-form rps-dict-reword" hidden>
                    <input type="hidden" class="rps-dict-reword-position" value="0">
                    <div class="rps-dict-form-field rps-dict-form-field--wide">
                        <b class="rps-dict-reword-title"></b>
                        <small class="rps-dict-reword-hint"><?php echo $langs->trans('PsychosocialInrsCriterionRewordHint'); ?></small>
                    </div>
                    <label class="rps-dict-form-field rps-dict-form-field--wide">
                        <span><?php echo $langs->trans('PsychosocialInrsCriterionQuestion'); ?></span>
                        <textarea class="rps-dict-reword-question" rows="2"></textarea>
                        <small class="rps-dict-reword-original"></small>
                    </label>
                    <label class="rps-dict-form-field rps-dict-form-field--wide">
                        <span><?php echo $langs->trans('PsychosocialInrsCriterionQuestionSelf'); ?></span>
                        <textarea class="rps-dict-reword-question-self" rows="2"></textarea>
                        <small class="rps-dict-reword-original-self"></small>
                    </label>
                    <?php // A question that asks the other way round ("Devez-vous traiter…" for "Avez-vous les moyens d'agir…") turns the colours ?>
                    <div class="rps-dict-form-field rps-dict-form-field--wide">
                        <span><?php echo $langs->trans('PsychosocialDirection'); ?></span>
                        <label class="rps-dict-form-radio"><input type="radio" name="rps-dict-reword-direction" class="rps-dict-reword-direction" value="0"> <?php echo $langs->trans('PsychosocialConstraintHelp'); ?></label>
                        <label class="rps-dict-form-radio"><input type="radio" name="rps-dict-reword-direction" class="rps-dict-reword-direction" value="1"> <?php echo $langs->trans('PsychosocialResourceHelp'); ?></label>
                        <small class="rps-dict-reword-original-direction"></small>
                        <small class="rps-dict-reword-hint"><?php echo $langs->trans('PsychosocialInrsCriterionDirectionNote'); ?></small>
                    </div>
                    <div class="rps-dict-form-buttons">
                        <button type="button" class="wpeo-button button-grey button-size-small rps-dict-restore" hidden><i class="fas fa-undo-alt"></i> <?php echo $langs->trans('PsychosocialInrsCriterionRestore'); ?></button>
                        <span class="rps-dict-form-spacer"></span>
                        <button type="button" class="wpeo-button button-grey button-size-small rps-dict-cancel"><?php echo $langs->trans('Cancel'); ?></button>
                        <button type="button" class="wpeo-button button-blue button-size-small rps-dict-reword-save"><i class="fas fa-check"></i> <?php echo $langs->trans('Save'); ?></button>
                    </div>
                </div>
            <?php endif; ?>
            <table class="rps-dict-table rps-dict-inrs">
                <thead>
                <tr>
                    <th class="rps-dict-position"><?php echo $langs->trans('PsychosocialNumberShort'); ?></th>
                    <th><?php echo $langs->trans('PsychosocialGridCriterion'); ?></th>
                    <th class="rps-dict-factor"><?php echo $langs->trans('PsychosocialFactor'); ?></th>
                    <th class="rps-dict-direction"><?php echo $langs->trans('PsychosocialDirection'); ?></th>
                    <th class="rps-dict-edit"></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rpsGridCriteria as $criterion) : ?>
                    <?php if ($criterion['family'] != $rpsGridFamily) :
                        $rpsGridFamily = $criterion['family']; ?>
                        <tr class="rps-dict-family"><td colspan="5"><?php echo dol_escape_htmltag($rpsGridFamily); ?></td></tr>
                    <?php endif; ?>
                    <tr class="rps-dict-inrs-row" data-position="<?php echo (int) $criterion['position']; ?>" data-name="<?php echo dol_escape_htmltag($criterion['position'] . '. ' . $criterion['name']); ?>"
                        data-question="<?php echo dol_escape_htmltag($criterion['question']); ?>" data-question-self="<?php echo dol_escape_htmltag($criterion['questionSelf']); ?>"
                        data-inrs-question="<?php echo dol_escape_htmltag($criterion['inrsQuestion']); ?>" data-inrs-question-self="<?php echo dol_escape_htmltag($criterion['inrsQuestionSelf']); ?>"
                        data-reworded="<?php echo $criterion['reworded'] ? 1 : 0; ?>" data-reversed="<?php echo $criterion['reversed'] ? 1 : 0; ?>"
                        data-inrs-direction="<?php echo dol_escape_htmltag($langs->transnoentities($criterion['inrsReversed'] ? 'PsychosocialResource' : 'PsychosocialConstraint')); ?>">
                        <td class="rps-dict-position"><?php echo (int) $criterion['position']; ?></td>
                        <td>
                            <?php echo dol_escape_htmltag($criterion['name']); ?>
                            <?php if ($criterion['reworded']) : ?>
                                <span class="rps-dict-reworded" title="<?php echo dol_escape_htmltag($langs->transnoentities('PsychosocialInrsCriterionOriginal', $criterion['inrsQuestion'])); ?>"><?php echo $langs->trans('PsychosocialInrsCriterionReworded'); ?></span>
                            <?php endif; ?>
                            <span class="rps-dict-question"><?php echo dol_escape_htmltag($criterion['question']); ?></span>
                        </td>
                        <td class="rps-dict-factor rps-dict-muted"><?php echo $rpsDictFactor((int) $criterion['subCategory']); ?></td>
                        <td class="rps-dict-direction rps-dict-muted">
                            <?php echo $rpsDictDirection($criterion['reversed']); ?>
                            <?php if ($criterion['reversed'] !== $criterion['inrsReversed']) : ?>
                                <span class="rps-dict-reworded" title="<?php echo dol_escape_htmltag($langs->transnoentities('PsychosocialInrsCriterionDirectionOriginal', $langs->transnoentities($criterion['inrsReversed'] ? 'PsychosocialResource' : 'PsychosocialConstraint'))); ?>"><?php echo $langs->trans('PsychosocialInrsCriterionTurned'); ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="rps-dict-edit">
                            <?php if ($rpsCanEditCriteria) : ?>
                                <button type="button" class="wpeo-button button-transparent button-square-30 rps-dict-reword-button" title="<?php echo dol_escape_htmltag($langs->trans('PsychosocialInrsCriterionReword')); ?>"><i class="fas fa-pencil-alt button-icon"></i></button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="modal-footer">
            <span class="rps-dict-foot-note"><?php echo $langs->trans('PsychosocialCriterionDisableNote'); ?></span>
        </div>
    </div>
</div>
