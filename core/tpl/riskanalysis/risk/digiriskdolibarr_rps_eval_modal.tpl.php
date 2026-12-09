<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       core/tpl/riskanalysis/risk/digiriskdolibarr_rps_eval_modal.tpl.php
 * \ingroup    digiriskdolibarr
 * \brief      Evaluation des risques psychosociaux d'une unite de travail.
 *
 *             Une seule fenetre, dans laquelle se choisit la methode parmi celles activees
 *             en configuration :
 *             - "Faire le point" : 8 facteurs, 3 niveaux de cotation,
 *             - grille RPS-DU de l'INRS (ED 6403) : 26 criteres, 4 niveaux, suivis des questions
 *               complementaires de l'entite (#5877), qui comptent dans la cotation de leur facteur.
 *
 *             Les deux aboutissent au meme enregistrement : une evaluation unique sur le
 *             risque psychosocial de l'unite, le detail partant dans rpsanswer. La liste des
 *             risques ne gagne jamais de ligne, quelle que soit la methode.
 *
 *             Les sous-categories 6 et 7 decrivent le contexte de prevention et l'impact :
 *             saisissables avec "Faire le point", conservees, mais hors cotation.
 *
 * Variables attendues : $object, $rpsSubCategories, $rpsSubCategoriesAll, $rpsScale,
 *                       $rpsAssessmentByElement, $langs
 */

global $db, $langs;

require_once __DIR__ . '/../../../../lib/digiriskdolibarr_rpscriterion.lib.php';

$rpsPointEnabled = getDolGlobalInt('DIGIRISKDOLIBARR_PSYCHOSOCIAL_RISK_METHOD', 1);
$rpsGridEnabled  = getDolGlobalInt('DIGIRISKDOLIBARR_PSYCHOSOCIAL_RISK_GRID_METHOD', 1);
$rpsGridCriteria = $rpsGridEnabled ? digiriskRpsGridWithCustomCriteria($db) : [];

if (!$rpsPointEnabled && empty($rpsGridCriteria)) {
    return;
}

$rpsPrevious = $rpsAssessmentByElement[(int) $object->id]['criteria'] ?? [];

// Les reponses de "Faire le point" sont numerotees a partir de 900 pour ne pas entrer en
// collision avec les 26 criteres de la grille, qui vivent dans la meme table.
$rpsPointOffset = 900;

// La fenetre s'ouvre sur la methode de la derniere evaluation, sinon sur la grille
$rpsUsedPoint    = false;
foreach (array_keys($rpsPrevious) as $rpsCriterion) {
    if ($rpsCriterion >= $rpsPointOffset) {
        $rpsUsedPoint = true;
    }
}
$rpsActiveMethod = ($rpsUsedPoint || empty($rpsGridCriteria)) ? 'point' : 'grid';
if ($rpsActiveMethod == 'point' && !$rpsPointEnabled) {
    $rpsActiveMethod = 'grid';
}

// Les 4 reponses de la grille imprimee, dans son ordre de lecture
$rpsGridAnswers = ['PsychosocialGridAnswerNever', 'PsychosocialGridAnswerSometimes', 'PsychosocialGridAnswerOften', 'PsychosocialGridAnswerAlways'];
$rpsGridFamily  = '';
$rpsGridNumber  = 0;

// "Faire le point" cote sur trois niveaux : le quatrieme palier n'est pas propose
$rpsPointScale = [1 => $rpsScale[1], 2 => $rpsScale[2], 3 => $rpsScale[3]];

?>
<div class="wpeo-modal" id="rps_eval_modal" data-element="<?php echo (int) $object->id; ?>" data-method="<?php echo $rpsActiveMethod; ?>"
     data-rating="<?php echo Risk::isPsychosocialRatingWorst() ? 'worst' : 'average'; ?>">
    <div class="modal-container rps-modal-container">

        <div class="modal-header">
            <h2 class="modal-title"><i class="fas fa-brain"></i> <?php echo $langs->trans('PsychosocialAssessmentTitle'); ?></h2>
            <div class="modal-close"><i class="fas fa-times"></i></div>
        </div>

        <div class="modal-content">
            <div class="rps-modal-sub">
                <?php echo dol_escape_htmltag($object->ref . ' · ' . $object->label); ?> &middot;
                <?php echo $langs->trans('PsychosocialAssessmentModalSub'); ?>
            </div>

            <?php if ($rpsPointEnabled && !empty($rpsGridCriteria)) : ?>
                <div class="rps-method-bar">
                    <span class="rps-method-label"><?php echo $langs->trans('PsychosocialMethod'); ?></span>
                    <span class="rps-method-switch">
                        <button type="button" class="rps-method<?php echo $rpsActiveMethod == 'point' ? ' is-on' : ''; ?>" data-method="point">
                            <?php echo dol_escape_htmltag($langs->trans('PsychosocialRiskMethod')); ?>
                            <small><?php echo $langs->trans('PsychosocialFactorsLevels', count($rpsSubCategoriesAll), 3); ?></small>
                        </button>
                        <button type="button" class="rps-method<?php echo $rpsActiveMethod == 'grid' ? ' is-on' : ''; ?>" data-method="grid">
                            <?php echo dol_escape_htmltag($langs->trans('PsychosocialRiskGridMethod')); ?>
                            <small><?php echo $langs->trans('PsychosocialCriteriaLevels', count($rpsGridCriteria), 4); ?></small>
                        </button>
                    </span>
                    <span class="rps-method-hint"><?php echo $langs->trans('PsychosocialMethodChangeResets'); ?></span>
                </div>
            <?php endif; ?>

            <div class="rps-modal-toolbar">
                <label><?php echo $langs->trans('PsychosocialAssessmentDate'); ?>
                    <input type="date" id="rps-eval-date" value="<?php echo dol_print_date(dol_now('tzuser'), '%Y-%m-%d'); ?>">
                </label>
                <label class="rps-grow"><?php echo $langs->trans('PsychosocialObservation'); ?>
                    <input type="text" id="rps-eval-comment" placeholder="<?php echo dol_escape_htmltag($langs->trans('PsychosocialObservationPlaceholder')); ?>">
                </label>
                <?php // L'evaluation n'existe pas encore : son enregistrement deplace ces fichiers dans son dossier ?>
                <div class="rps-eval-report" title="<?php echo dol_escape_htmltag($langs->trans('PsychosocialReportHelp')); ?>">
                    <span class="rps-eval-report-label"><?php echo $langs->trans('PsychosocialReport'); ?></span>
                    <div class="rps-report">
                        <?php print digiriskRiskAssessmentMediaBlock(digiriskRiskAssessmentPsychosocialWorkDir((int) $object->id), null, true); ?>
                    </div>
                </div>
                <span class="rps-grid-progress"><b id="rps-eval-answered">0</b>/<span id="rps-eval-total">0</span> <?php echo $langs->trans('PsychosocialRatedCount'); ?></span>
            </div>

            <div class="rps-modal-body">

                <?php if ($rpsPointEnabled) : ?>
                    <div class="rps-pane" data-method="point">
                        <?php foreach ($rpsSubCategoriesAll as $rpsPosition => $rpsSub) :
                            $rpsCriterion = $rpsPointOffset + (int) $rpsPosition;
                            $rpsPicked    = $rpsPrevious[$rpsCriterion] ?? 0;
                            $rpsIsContext = $rpsPosition > 5; ?>
                            <div class="rps-grid-row<?php echo $rpsIsContext ? ' is-context' : ''; ?>"
                                 data-criterion="<?php echo $rpsCriterion; ?>"
                                 data-sub-category="<?php echo (int) $rpsPosition; ?>"
                                 data-label="<?php echo dol_escape_htmltag($langs->trans($rpsSub['label'])); ?>">
                                <div class="rps-grid-criterion">
                                    <span class="rps-grid-name"><?php echo dol_escape_htmltag($langs->trans($rpsSub['label'])); ?></span>
                                    <span class="rps-grid-question">
                                        <?php echo $langs->trans($rpsIsContext ? 'PsychosocialContextFactorHint' : 'PsychosocialExposureFactor'); ?>
                                    </span>
                                </div>
                                <div class="rps-grid-answers">
                                    <?php foreach ($rpsPointScale as $rpsLevel => $rpsMeta) : ?>
                                        <button type="button" class="rps-grid-answer<?php echo $rpsPicked == $rpsLevel ? ' is-picked' : ''; ?>"
                                                data-scale="<?php echo $rpsLevel; ?>"
                                                title="<?php echo dol_escape_htmltag($rpsMeta['range'] . ' · ' . $rpsMeta['label']); ?>">
                                            <?php echo dol_escape_htmltag($rpsMeta['label']); ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($rpsGridCriteria)) : ?>
                    <div class="rps-pane" data-method="grid">
                        <div class="rps-pane-source"><i class="fas fa-info-circle"></i> <?php echo dol_escape_htmltag($langs->trans('PsychosocialGridSource')); ?></div>
                        <?php // The INRS spreadsheet filled outside Digirisk fills the grid below: core/ajax/import_rps_grid.php ?>
                        <div class="rps-grid-import" data-endpoint="<?php echo dol_escape_htmltag(dol_buildpath('/digiriskdolibarr/core/ajax/import_rps_grid.php', 1)); ?>">
                            <label class="wpeo-button button-grey button-size-small rps-grid-import-button">
                                <i class="fas fa-file-excel"></i> <?php echo $langs->trans('PsychosocialGridImport'); ?>
                                <input type="file" class="rps-grid-import-file" accept=".xlsx,.xlsm,.xls,.ods" hidden>
                            </label>
                            <span class="rps-grid-import-hint"><?php echo $langs->trans('PsychosocialGridImportHint'); ?></span>
                            <div class="rps-grid-import-result" role="status" hidden></div>
                        </div>
                        <?php foreach ($rpsGridCriteria as $rpsCriterionData) : ?>
                            <?php if ($rpsCriterionData['family'] != $rpsGridFamily) :
                                $rpsGridFamily = $rpsCriterionData['family']; ?>
                                <div class="rps-grid-family"><?php echo dol_escape_htmltag($rpsGridFamily); ?></div>
                            <?php endif; ?>

                            <?php
                            $rpsPosition = (int) $rpsCriterionData['position'];
                            $rpsPicked   = $rpsPrevious[$rpsPosition] ?? 0;
                            // Un critere qui decrit une ressource se lit a l'envers : repondre
                            // "Jamais" y est la reponse la plus grave, alors que c'est la plus faible sur une contrainte.
                            $rpsScales = !empty($rpsCriterionData['reversed']) ? [4, 3, 2, 1] : [1, 2, 3, 4];
                            ?>
                            <div class="rps-grid-row" data-criterion="<?php echo $rpsPosition; ?>"
                                 data-sub-category="<?php echo (int) $rpsCriterionData['subCategory']; ?>"
                                 data-label="<?php echo dol_escape_htmltag($rpsCriterionData['name']); ?>">
                                <div class="rps-grid-criterion">
                                    <span class="rps-grid-name"><?php echo (++$rpsGridNumber) . '. ' . dol_escape_htmltag($rpsCriterionData['name']); ?></span>
                                    <span class="rps-grid-question"><?php echo dol_escape_htmltag($rpsCriterionData['question']); ?></span>
                                    <?php // Notes of the group read in an imported grid, kept as the comment of the criterion ?>
                                    <span class="rps-grid-note" hidden><i class="fas fa-sticky-note"></i> <span class="rps-grid-note-text"></span></span>
                                </div>
                                <div class="rps-grid-answers">
                                    <?php foreach ($rpsGridAnswers as $rpsIndex => $rpsAnswerLabel) :
                                        $rpsLevel = $rpsScales[$rpsIndex]; ?>
                                        <button type="button" class="rps-grid-answer<?php echo $rpsPicked == $rpsLevel ? ' is-picked' : ''; ?>"
                                                data-scale="<?php echo $rpsLevel; ?>"
                                                title="<?php echo dol_escape_htmltag($rpsScale[$rpsLevel]['range'] . ' · ' . $rpsScale[$rpsLevel]['label']); ?>">
                                            <?php echo dol_escape_htmltag($langs->trans($rpsAnswerLabel)); ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="rps-actions-block" id="rps-eval-actions">
                    <div class="rps-actions-head">
                        <span class="rps-actions-title"><?php echo $langs->trans('PreventionActions'); ?></span>
                        <span class="rps-actions-hint"><?php echo $langs->trans('PsychosocialActionsHint'); ?></span>
                    </div>
                    <?php foreach ($rpsSubCategories as $rpsPosition => $rpsSub) : ?>
                        <div class="rps-action-row" data-factor="<?php echo (int) $rpsPosition; ?>">
                            <span class="rps-cell" data-scale="0" data-action-cell></span>
                            <span class="rps-action-factor"><?php echo dol_escape_htmltag($langs->trans($rpsSub['label'])); ?></span>
                            <input type="text" class="rps-action-input"
                                   data-factor-label="<?php echo dol_escape_htmltag($langs->trans($rpsSub['label'])); ?>"
                                   placeholder="<?php echo dol_escape_htmltag($langs->trans('PsychosocialActionToTakePlaceholder')); ?>">
                            <select class="rps-action-owner" title="<?php echo dol_escape_htmltag($langs->trans('PsychosocialActionOwner')); ?>">
                                <option value=""><?php echo $langs->trans('PsychosocialOwner'); ?>…</option>
                                <?php foreach ($rpsUsers as $rpsUserId => $rpsUserName) : ?>
                                    <option value="<?php echo (int) $rpsUserId; ?>"><?php echo dol_escape_htmltag($rpsUserName); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="date" class="rps-action-due" title="<?php echo dol_escape_htmltag($langs->trans('PsychosocialActionDueDate')); ?>">
                        </div>
                    <?php endforeach; ?>
                    <button type="button" class="rps-actions-more" id="rps-actions-more">
                        <i class="fas fa-chevron-down"></i> <span><?php echo $langs->trans('PsychosocialActOnLowerFactor'); ?></span>
                    </button>
                </div>

            </div>
        </div>

        <div class="modal-footer">
            <div class="rps-grid-summary">
                <div class="rps-grid-factors">
                    <?php foreach ($rpsSubCategories as $rpsPosition => $rpsSub) : ?>
                        <span class="rps-factor">
                            <span class="rps-cell" data-scale="0" data-factor="<?php echo (int) $rpsPosition; ?>"></span>
                            <abbr class="rps-factor-key" title="<?php echo dol_escape_htmltag($langs->trans($rpsSub['label'])); ?>">F<?php echo (int) $rpsPosition + 1; ?></abbr>
                        </span>
                    <?php endforeach; ?>
                </div>
                <div class="rps-metric">
                    <span class="rps-metric-label"><?php echo $langs->trans('PsychosocialUnitRating'); ?></span>
                    <span class="rps-band" id="rps-eval-band" data-scale="0"><?php echo $langs->trans('PsychosocialRatingNone'); ?></span>
                </div>
            </div>
            <div class="rps-grid-error" id="rps-eval-error" hidden></div>
            <div class="rps-modal-actions">
                <div class="wpeo-button button-grey modal-close"><?php echo $langs->trans('Cancel'); ?></div>
                <button type="button" class="wpeo-button button-blue" id="rps-eval-save" disabled>
                    <i class="fas fa-check"></i> <?php echo $langs->trans('PsychosocialSaveAssessment'); ?>
                </button>
            </div>
        </div>
    </div>
</div>
