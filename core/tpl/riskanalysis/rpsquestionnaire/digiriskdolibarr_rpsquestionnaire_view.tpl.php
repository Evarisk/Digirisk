<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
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
 * \file    core/tpl/riskanalysis/rpsquestionnaire/digiriskdolibarr_rpsquestionnaire_view.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Psychosocial risk questionnaires of the company (#5324): the form of a session with the number of answers
 *          of each work unit, then one card per session with its public link and QR code, and a row per work unit
 *          with its own link, its number of answers, the level of each factor and their average. Then the common
 *          average of the year, work unit by work unit, and the DigiQuali surveys.
 *
 * Variables : $sessions, $sessionResults, $sessionLinks, $unitLinks, $sessionForm, $grid, $groups, $groupUnits,
 *             $proposedLimits, $workUnits, $year, $years, $yearResultsByMethod, $yearUnitIds, $unitAssessments, $digiQuali, $methods,
 *             $rpsSubCategories, $rpsScaleLabels, $permissiontoadd, $pageUrl, $form, $langs
 *             (view/digiriskstandard/digiriskstandard_rpsquestionnaire.php)
 */

// The level of a work unit as the other psychosocial screens write it: "2,3 · Moderate"
$rpsQuestionnaireBand = function (?float $average, int $band) use ($rpsScaleLabels, $langs): string {
    if ($average === null) {
        return '<span class="rps-band" data-scale="0">' . $langs->trans('PsychosocialRatingNone') . '</span>';
    }
    return '<span class="rps-band" data-scale="' . $band . '">' . price(round($average, 1), 0, $langs, 0, 1, 1) . ' · ' . $rpsScaleLabels[$band] . '</span>';
};

// The level of each factor, F1 to F6
$rpsQuestionnaireFactors = function (array $factors) use ($rpsSubCategories, $rpsScaleLabels, $langs): string {
    $out = '<div class="rps-session__factors">';
    foreach ($rpsSubCategories as $rpsPosition => $rpsSub) {
        $rpsLevel = (int) ($factors[$rpsPosition] ?? 0);
        $out .= '<span class="rps-session__factor" title="' . dol_escape_htmltag($langs->trans($rpsSub['label']) . ' — ' . ($rpsLevel ? $rpsScaleLabels[$rpsLevel] : $langs->trans('PsychosocialFactorNotRated'))) . '">';
        $out .= '<span class="rps-cell" data-scale="' . $rpsLevel . '">' . ($rpsLevel ?: '') . '</span>';
        $out .= '<span class="rps-session__factor-key">F' . ((int) $rpsPosition + 1) . '</span>';
        $out .= '</span>';
    }
    return $out . '</div>';
};

// A work unit with few answers takes the median of each criterion: said beside its number of answers
$rpsMedianBelow         = digiriskRpsMedianBelow();
$rpsQuestionnaireMedian = function (array $result) use ($rpsMedianBelow, $langs): string {
    if (($result['statistic'] ?? '') !== 'median') {
        return '';
    }
    return '<span class="rps-session__statistic" title="' . dol_escape_htmltag($langs->transnoentities('PsychosocialQuestionnaireMedianHelp', $rpsMedianBelow)) . '">' . $langs->trans('PsychosocialQuestionnaireMedian') . '</span>';
};

// A link to copy and open, with its QR code: the session, or one of its work units
$rpsQuestionnaireShare = function (string $url, string $label, string $hint) use ($langs): string {
    $out  = '<div class="rps-session__share">';
    $out .= '<div class="rps-session__qr" title="' . dol_escape_htmltag($langs->trans('PsychosocialQuestionnaireQrCode')) . '">' . digiriskGetQrCodeImage($url, $langs->transnoentities('PsychosocialQuestionnaireQrCode')) . '</div>';
    $out .= '<div class="rps-session__share-text">';
    $out .= '<div class="rps-session__share-label">' . dol_escape_htmltag($label) . '</div>';
    $out .= '<div class="rps-session-link">';
    $out .= '<input type="text" class="rps-session-url" readonly value="' . dol_escape_htmltag($url) . '" aria-label="' . dol_escape_htmltag($label) . '">';
    $out .= '<button type="button" class="wpeo-button button-grey button-size-small rps-session-copy">';
    $out .= '<i class="fas fa-copy"></i> <span class="rps-session-copy-label">' . $langs->trans('PsychosocialQuestionnaireCopyLink') . '</span><span class="rps-session-copied-label">' . $langs->trans('PsychosocialQuestionnaireLinkCopied') . '</span>';
    $out .= '</button>';
    $out .= '<a class="wpeo-button button-grey button-size-small" href="' . dol_escape_htmltag($url) . '" target="_blank" rel="noopener"><i class="fas fa-external-link-alt"></i> ' . $langs->trans('PsychosocialQuestionnaireOpenLink') . '</a>';
    $out .= '</div>';
    $out .= '<small class="opacitymedium">' . $hint . '</small>';
    $out .= '</div>';
    return $out . '</div>';
};

?>
<div class="fichecenter rps-questionnaires">
    <div class="rps-questionnaires__intro">
        <i class="fas fa-clipboard-check"></i>
        <div>
            <p><?php echo $langs->trans('PsychosocialQuestionnairesIntro', count($grid)); ?></p>
            <p class="opacitymedium">
                <?php echo $langs->trans('PsychosocialQuestionnairesIntroClosure'); ?>
                <?php echo $rpsMedianBelow > 0 ? $langs->trans('PsychosocialQuestionnairesIntroMedian', $rpsMedianBelow) : ''; ?>
            </p>
        </div>
    </div>

    <?php
    $addButton = dolGetButtonTitle($langs->trans('PsychosocialQuestionnaireNewSession'), '', 'fa fa-plus-circle', $pageUrl . '?action=create', '', $permissiontoadd ? 1 : 0);
    print load_fiche_titre($langs->trans('PsychosocialQuestionnaireSessions'), $addButton, 'fontawesome_fa-clipboard-list_fas');
    ?>

    <?php if ($sessionForm !== null) : ?>
        <form class="rps-session-form" id="rps-session-form" method="POST" action="<?php echo $pageUrl; ?>">
            <input type="hidden" name="token" value="<?php echo newToken(); ?>">
            <input type="hidden" name="action" value="<?php echo $sessionForm['action']; ?>">
            <input type="hidden" name="sessionid" value="<?php echo (int) $sessionForm['sessionid']; ?>">

            <div class="rps-session-form__title"><?php echo $langs->trans($sessionForm['sessionid'] > 0 ? 'PsychosocialQuestionnaireEditSession' : 'PsychosocialQuestionnaireNewSession'); ?></div>

            <div class="rps-session-form__grid">
                <label class="rps-session-form__field rps-session-form__field--wide">
                    <span><?php echo $langs->trans('Label'); ?></span>
                    <input type="text" name="label" maxlength="255" required value="<?php echo dol_escape_htmltag($sessionForm['label']); ?>">
                </label>

                <label class="rps-session-form__field rps-session-form__field--wide">
                    <span><?php echo $langs->trans('PsychosocialQuestionnaireJobCategory'); ?></span>
                    <select name="fk_exposuregroup">
                        <option value="0" data-units="[]" data-people="0"><?php echo $langs->trans('PsychosocialQuestionnaireAllGroupsChoice'); ?></option>
                        <?php foreach ($groups as $group) : ?>
                            <option value="<?php echo (int) $group->rowid; ?>"<?php echo $sessionForm['group'] == $group->rowid ? ' selected' : ''; ?>
                                    data-units="<?php echo dol_escape_htmltag(json_encode($groupUnits[$group->rowid] ?? [])); ?>" data-people="<?php echo (int) $group->nb_people; ?>">
                                <?php echo dol_escape_htmltag($group->label) . ' (' . $langs->trans('ExposureGroupNbPeopleShort', (int) $group->nb_people) . ')'; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="opacitymedium">
                        <?php echo empty($groups) ? $langs->trans('PsychosocialQuestionnaireNoGroupHint', dol_buildpath('/digiriskdolibarr/view/digiriskstandard/digiriskstandard_exposuregroup.php', 1)) : $langs->trans('PsychosocialQuestionnaireJobCategoryHint'); ?>
                    </small>
                </label>

                <?php // The questions asked: a session that got answers keeps its method ?>
                <div class="rps-session-form__field rps-session-form__field--wide">
                    <span><?php echo $langs->trans('PsychosocialQuestionnaireMethod'); ?></span>
                    <?php if ($sessionForm['methodLocked']) : ?>
                        <input type="hidden" name="method" value="<?php echo dol_escape_htmltag($sessionForm['method']); ?>">
                        <div class="rps-session-form__locked"><i class="fas fa-lock"></i> <?php echo dol_escape_htmltag(digiriskRpsQuestionnaireMethodLabel($sessionForm['method'], $langs)); ?></div>
                        <small class="opacitymedium"><?php echo $langs->trans('PsychosocialQuestionnaireMethodLocked'); ?></small>
                    <?php else : ?>
                        <div class="rps-session-form__methods">
                            <?php foreach (array_keys($methods) as $methodOption) : ?>
                                <label class="rps-session-form__method">
                                    <input type="radio" name="method" value="<?php echo dol_escape_htmltag($methodOption); ?>"<?php echo $sessionForm['method'] === $methodOption ? ' checked' : ''; ?>>
                                    <span>
                                        <b><?php echo dol_escape_htmltag(digiriskRpsQuestionnaireMethodLabel($methodOption, $langs)); ?></b>
                                        <small><?php echo $langs->trans($methodOption === DIGIRISK_RPS_METHOD_POINT ? 'PsychosocialQuestionnaireMethodPointHint' : 'PsychosocialQuestionnaireMethodGridHint'); ?></small>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="rps-session-form__field rps-session-form__field--wide">
                    <span><?php echo $langs->trans('PsychosocialQuestionnaireUnits'); ?></span>
                    <?php
                    $unitOptions = array_column($sessionForm['options'], 'label', 'id');
                    print $form->multiselectarray('units', $sessionForm['options'], $sessionForm['units'], 0, 0, 'rps-session-units', 0, '100%');
                    ?>
                    <small class="opacitymedium"><?php echo $langs->trans('PsychosocialQuestionnaireUnitsScope'); ?></small>
                    <?php if (!empty($sessionForm['locked'])) : ?>
                        <small class="opacitymedium"><?php echo $langs->trans('PsychosocialQuestionnaireUnitsLocked'); ?></small>
                    <?php endif; ?>
                </div>

                <?php // Number of answers of each work unit, proposed from the exposed headcount of the category there ?>
                <div class="rps-session-form__field rps-session-form__field--wide rps-session-limits" data-proposed="<?php echo dol_escape_htmltag(json_encode($proposedLimits, JSON_FORCE_OBJECT)); ?>"
                     data-label-no-limit="<?php echo dol_escape_htmltag($langs->transnoentities('PsychosocialQuestionnaireNoLimit')); ?>" data-label-max="<?php echo dol_escape_htmltag($langs->transnoentities('PsychosocialQuestionnaireUnitMaxAnswers')); ?>">
                    <span><?php echo $langs->trans('PsychosocialQuestionnaireMaxAnswers'); ?></span>
                    <table class="rps-session-limits__table">
                        <thead>
                            <tr>
                                <th><?php echo $langs->trans('PsychosocialQuestionnaireUnit'); ?></th>
                                <th class="center"><?php echo $langs->trans('PsychosocialQuestionnaireExposedPeople'); ?></th>
                                <th class="center"><?php echo $langs->trans('PsychosocialQuestionnaireUnitMaxAnswers'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($sessionForm['limits'] as $unitId => $unitLimit) :
                                $unitPeople = $proposedLimits[$sessionForm['group']][$unitId] ?? null; ?>
                                <tr data-unit="<?php echo (int) $unitId; ?>">
                                    <td class="rps-session-limits__unit"><?php echo dol_escape_htmltag($unitOptions[$unitId] ?? ''); ?></td>
                                    <td class="center rps-session-limits__people"><?php echo $unitPeople !== null ? (int) $unitPeople : '-'; ?></td>
                                    <td class="center">
                                        <input type="number" name="unit_max[<?php echo (int) $unitId; ?>]" min="0" step="1" class="width75" value="<?php echo dol_escape_htmltag($unitLimit); ?>"
                                               placeholder="<?php echo dol_escape_htmltag($langs->trans('PsychosocialQuestionnaireNoLimit')); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('PsychosocialQuestionnaireUnitMaxAnswers') . ' - ' . ($unitOptions[$unitId] ?? '')); ?>">
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <div class="rps-session-limits__empty opacitymedium"<?php echo empty($sessionForm['limits']) ? '' : ' hidden'; ?>><?php echo $langs->trans('PsychosocialQuestionnaireLimitsNoUnit'); ?></div>
                    <small class="opacitymedium"><?php echo $langs->trans('PsychosocialQuestionnaireMaxAnswersHint'); ?></small>
                </div>
            </div>

            <div class="rps-session-form__buttons">
                <a class="wpeo-button button-grey" href="<?php echo $pageUrl; ?>"><?php echo $langs->trans('Cancel'); ?></a>
                <button type="submit" class="wpeo-button button-blue"><i class="fas fa-check"></i> <?php echo $langs->trans('Save'); ?></button>
            </div>
        </form>
    <?php endif; ?>

    <?php if (empty($sessions) && $sessionForm === null) : ?>
        <div class="rps-questionnaires__empty">
            <i class="fas fa-clipboard-list"></i>
            <div><?php echo $langs->trans('PsychosocialQuestionnaireNoSession'); ?></div>
        </div>
    <?php endif; ?>

    <?php foreach ($sessions as $session) :
        $sessionOpen    = $session['status'] === DIGIRISK_RPS_SESSION_OPEN;
        $results        = $sessionResults[$session['rowid']];
        $sessionUrl     = $sessionLinks[$session['rowid']];
        $sessionActions = $pageUrl . '?sessionid=' . (int) $session['rowid'] . '&token=' . newToken() . '&action=';
        $groupLabel     = $session['fk_exposuregroup'] > 0 ? ($groups[$session['fk_exposuregroup']]->label ?? '-') : $langs->trans('PsychosocialQuestionnaireAllGroups'); ?>

        <section class="rps-session<?php echo $sessionOpen ? '' : ' is-closed'; ?>" id="rps-session-<?php echo (int) $session['rowid']; ?>">
            <div class="rps-session__head">
                <div class="rps-session__heading">
                    <h3 class="rps-session__title"><?php echo dol_escape_htmltag($session['label']); ?></h3>
                    <span class="rps-session__status">
                        <?php echo $sessionOpen ? $langs->trans('PsychosocialQuestionnaireOpen') : $langs->trans('PsychosocialQuestionnaireClosedOn', dol_print_date($session['date_closure'], 'day')); ?>
                    </span>
                </div>
                <div class="rps-session__meta">
                    <span><i class="fas fa-users"></i> <?php echo dol_escape_htmltag($groupLabel); ?></span>
                    <span><i class="fas fa-list-ol"></i> <?php echo dol_escape_htmltag(digiriskRpsQuestionnaireMethodLabel($session['method'], $langs)); ?></span>
                    <span><i class="fas fa-map-marker-alt"></i> <?php echo $langs->trans('PsychosocialQuestionnaireUnitsCount', count($session['elements'])); ?></span>
                    <span><i class="fas fa-reply"></i> <?php echo $langs->trans('PsychosocialQuestionnaireAnswersCount', $session['total']); ?></span>
                    <span><i class="fas fa-calendar-alt"></i> <?php echo $langs->trans('PsychosocialQuestionnaireCreatedOn', dol_print_date($session['date_creation'], 'day')); ?></span>
                    <span><i class="fas fa-layer-group"></i> <?php echo $langs->trans('PsychosocialQuestionnaireCampaign', $session['year']); ?></span>
                </div>
                <?php if ($permissiontoadd) : ?>
                    <div class="rps-session__actions">
                        <a class="wpeo-button button-grey button-size-small" href="<?php echo $pageUrl . '?action=edit&sessionid=' . (int) $session['rowid'] . '#rps-session-form'; ?>"><i class="fas fa-pen"></i> <?php echo $langs->trans('Modify'); ?></a>
                        <?php if ($sessionOpen) : ?>
                            <a class="wpeo-button button-blue button-size-small" href="<?php echo $sessionActions; ?>closeSession"><i class="fas fa-flag-checkered"></i> <?php echo $langs->trans('PsychosocialQuestionnaireCloseSession'); ?></a>
                        <?php else : ?>
                            <a class="wpeo-button button-grey button-size-small" href="<?php echo $sessionActions; ?>setOpenSession"><i class="fas fa-redo"></i> <?php echo $langs->trans('PsychosocialQuestionnaireReopenSession'); ?></a>
                        <?php endif; ?>
                        <a class="wpeo-button button-grey button-size-small button-square-30" href="<?php echo $sessionActions; ?>deleteSession" title="<?php echo dol_escape_htmltag($langs->trans('PsychosocialQuestionnaireDeleteSession')); ?>"><i class="fas fa-trash"></i></a>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($sessionOpen) : ?>
                <?php echo $rpsQuestionnaireShare($sessionUrl, $langs->trans('PsychosocialQuestionnaireLink'), $langs->trans('PsychosocialQuestionnaireLinkHint')); ?>
            <?php endif; ?>

            <div class="div-table-responsive-no-min rps-session__table">
                <table class="rps-session__units">
                    <thead>
                        <tr>
                            <th><?php echo $langs->trans('PsychosocialQuestionnaireUnit'); ?> · <?php echo $langs->trans('PsychosocialQuestionnaireAnswers'); ?></th>
                            <th><?php echo $langs->trans('PsychosocialFactors'); ?></th>
                            <th><?php echo $langs->trans(Risk::getPsychosocialRatingLangKey('PsychosocialQuestionnaireAverage')); ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($workUnits as $unitId => $workUnit) :
                            if (!isset($session['elements'][$unitId])) {
                                continue;
                            }
                            $sessionElement = $session['elements'][$unitId];
                            $result         = $results[$unitId] ?? null;
                            $unitMax        = $sessionElement['max_answers'];
                            $unitFull       = $unitMax > 0 && $sessionElement['count'] >= $unitMax;
                            $detailId       = 'rps-session-' . (int) $session['rowid'] . '-unit-' . (int) $unitId;
                            $shareId        = $detailId . '-share'; ?>
                            <tr class="rps-session__unit">
                                <td class="rps-session__unit-name">
                                    <a href="<?php echo dol_buildpath('/digiriskdolibarr/view/digiriskelement/digiriskelement_risk.php', 1) . '?id=' . (int) $unitId; ?>">
                                        <b><?php echo dol_escape_htmltag($workUnit->ref); ?></b> <?php echo dol_escape_htmltag($workUnit->label); ?>
                                    </a>
                                    <div class="rps-session__unit-answers">
                                        <span class="rps-num"><?php echo $langs->trans('PsychosocialQuestionnaireAnswersCount', (int) $sessionElement['count'] . ($unitMax > 0 ? ' / ' . (int) $unitMax : '')); ?></span>
                                        <?php if ($unitMax > 0) : ?>
                                            <progress class="rps-session__progress" max="<?php echo (int) $unitMax; ?>" value="<?php echo min((int) $sessionElement['count'], (int) $unitMax); ?>"></progress>
                                        <?php endif; ?>
                                        <?php if ($unitFull) : ?>
                                            <span class="rps-session__full"><?php echo $langs->trans('PsychosocialQuestionnaireUnitFull'); ?></span>
                                        <?php endif; ?>
                                        <?php echo $result !== null ? $rpsQuestionnaireMedian($result) : ''; ?>
                                    </div>
                                </td>
                                <td><?php echo $rpsQuestionnaireFactors($result['factors'] ?? []); ?></td>
                                <td class="rps-session__unit-average">
                                    <?php echo $rpsQuestionnaireBand($result['average'] ?? null, (int) ($result['band'] ?? 0)); ?>
                                    <div class="rps-session__unit-assessment">
                                        <?php if ($sessionElement['fk_riskassessment'] > 0) : ?>
                                            <span class="rps-session__recorded"><i class="fas fa-check"></i> <?php echo $langs->trans('PsychosocialQuestionnaireRecorded'); ?></span>
                                        <?php elseif ($sessionOpen && !empty($result['count'])) : ?>
                                            <span class="opacitymedium"><?php echo $langs->trans('PsychosocialQuestionnaireRecordedAtClosure'); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="right nowraponall">
                                    <?php if ($sessionOpen && !$unitFull) : ?>
                                        <button type="button" class="wpeo-button button-grey button-square-30 rps-session-unit-toggle" aria-expanded="false" aria-controls="<?php echo $shareId; ?>"
                                                title="<?php echo dol_escape_htmltag($langs->trans('PsychosocialQuestionnaireUnitLink')); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('PsychosocialQuestionnaireUnitLink')); ?>">
                                            <i class="fas fa-qrcode"></i>
                                        </button>
                                    <?php endif; ?>
                                    <?php if (!empty($result['count'])) : ?>
                                        <button type="button" class="wpeo-button button-grey button-square-30 rps-session-unit-toggle" aria-expanded="false" aria-controls="<?php echo $detailId; ?>"
                                                title="<?php echo dol_escape_htmltag($langs->trans('PsychosocialQuestionnaireDetail')); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('PsychosocialQuestionnaireDetail')); ?>">
                                            <i class="fas fa-chevron-down"></i>
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php if ($sessionOpen && !$unitFull) : ?>
                                <tr class="rps-session__detail rps-session__unit-share" id="<?php echo $shareId; ?>" hidden>
                                    <td colspan="4">
                                        <?php echo $rpsQuestionnaireShare($unitLinks[$session['rowid']][$unitId], $langs->transnoentities('PsychosocialQuestionnaireUnitLinkOf', $workUnit->ref . ' - ' . $workUnit->label), $langs->trans('PsychosocialQuestionnaireUnitLinkHint')); ?>
                                    </td>
                                </tr>
                            <?php endif; ?>
                            <?php if (!empty($result['count'])) : ?>
                                <tr class="rps-session__detail" id="<?php echo $detailId; ?>" hidden>
                                    <td colspan="4">
                                        <?php
                                        $detailResult     = $result;
                                        $detailMethod     = $session['method'];
                                        $detailShowGroups = $session['fk_exposuregroup'] <= 0;
                                        $detailSessionId  = (int) $session['rowid'];
                                        require __DIR__ . '/digiriskdolibarr_rpsquestionnaire_unit_detail.tpl.php';
                                        ?>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endforeach; ?>

    <?php // Common average of the year, work unit by work unit: every session of the year and the DigiQuali surveys
    $yearButtons = '';
    foreach ($years as $yearOption) {
        $yearButtons .= '<a class="rps-year__pick' . ($yearOption === $year ? ' is-on' : '') . '" href="' . $pageUrl . '?year=' . $yearOption . '#rps-year">' . $yearOption . '</a>';
    }
    ?>
    <section class="rps-year" id="rps-year">
        <?php print load_fiche_titre($langs->trans('PsychosocialQuestionnaireCommonAverage', $year), '<div class="rps-year__picks">' . $yearButtons . '</div>', 'fontawesome_fa-layer-group_fas'); ?>
        <p class="opacitymedium rps-year__intro">
            <?php echo $langs->trans('PsychosocialQuestionnaireCommonAverageIntro', $year); ?>
            <?php echo count($yearResultsByMethod) > 1 ? $langs->trans('PsychosocialQuestionnaireCommonAverageMethods') : ''; ?>
        </p>

        <?php if (empty($yearResultsByMethod)) : ?>
            <div class="rps-questionnaires__empty">
                <i class="fas fa-layer-group"></i>
                <div><?php echo $langs->trans('PsychosocialQuestionnaireCommonAverageNone', $year); ?></div>
            </div>
        <?php else : ?>
            <?php if ($permissiontoadd) : ?>
                <form class="rps-year__record-all" method="POST" action="<?php echo $pageUrl; ?>">
                    <input type="hidden" name="token" value="<?php echo newToken(); ?>">
                    <input type="hidden" name="action" value="addYearAssessment">
                    <input type="hidden" name="year" value="<?php echo (int) $year; ?>">
                    <button type="submit" class="wpeo-button button-blue button-size-small"><i class="fas fa-file-signature"></i> <?php echo $langs->trans('PsychosocialQuestionnaireRecordAll', count($yearUnitIds)); ?></button>
                </form>
            <?php endif; ?>
            <div class="div-table-responsive-no-min rps-session__table">
                <table class="rps-session__units rps-year__units">
                    <thead>
                        <tr>
                            <th><?php echo $langs->trans('PsychosocialQuestionnaireUnit'); ?> · <?php echo $langs->trans('PsychosocialQuestionnaireAnswers'); ?></th>
                            <th><?php echo $langs->trans('PsychosocialFactors'); ?></th>
                            <th><?php echo $langs->trans('PsychosocialQuestionnaireCommonAverageShort'); ?></th>
                            <th><?php echo $langs->trans('PsychosocialQuestionnaireAssessmentInForce'); ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php // A row per work unit and method: each method has its own common average
                        foreach ($workUnits as $unitId => $workUnit) :
                            $unitFirstRow = true;
                            foreach ($yearResultsByMethod as $yearMethod => $methodResults) :
                                if (!isset($methodResults[$unitId])) {
                                    continue;
                                }
                                $result     = $methodResults[$unitId];
                                $assessment = $unitFirstRow ? ($unitAssessments[$unitId] ?? null) : null;
                                $detailId   = 'rps-year-' . (int) $year . '-' . $yearMethod . '-unit-' . (int) $unitId;
                                $sources    = [];
                                if (!empty($result['sessions'])) {
                                    $sources[] = $langs->trans('PsychosocialQuestionnaireSourceSessions', count($result['sessions']));
                                }
                                if (!empty($result['digiquali'])) {
                                    $sources[] = $langs->trans('PsychosocialQuestionnaireSourceDigiQuali', $result['digiquali']);
                                } ?>
                            <tr class="rps-session__unit">
                                <td class="rps-session__unit-name">
                                    <a href="<?php echo dol_buildpath('/digiriskdolibarr/view/digiriskelement/digiriskelement_risk.php', 1) . '?id=' . (int) $unitId; ?>">
                                        <b><?php echo dol_escape_htmltag($workUnit->ref); ?></b> <?php echo dol_escape_htmltag($workUnit->label); ?>
                                    </a>
                                    <div class="rps-session__unit-answers">
                                        <span class="rps-num"><?php echo $langs->trans('PsychosocialQuestionnaireAnswersCount', (int) $result['count']); ?></span>
                                        <span class="opacitymedium"><?php echo implode(' · ', $sources); ?></span>
                                        <?php if (count($yearResultsByMethod) > 1) : ?>
                                            <span class="rps-year__method" title="<?php echo dol_escape_htmltag(digiriskRpsQuestionnaireMethodLabel($yearMethod, $langs)); ?>"><?php echo $langs->trans($yearMethod === DIGIRISK_RPS_METHOD_POINT ? 'PsychosocialQuestionnaireMethodPointShort' : 'PsychosocialQuestionnaireMethodGridShort'); ?></span>
                                        <?php endif; ?>
                                        <?php echo $rpsQuestionnaireMedian($result); ?>
                                    </div>
                                </td>
                                <td><?php echo $rpsQuestionnaireFactors($result['factors']); ?></td>
                                <td class="rps-session__unit-average"><?php echo $rpsQuestionnaireBand($result['average'], (int) $result['band']); ?></td>
                                <td class="rps-year__assessment">
                                    <?php // The assessment in force is the one of the work unit, said on its first row
                                    if ($assessment !== null) : ?>
                                        <span class="rps-band" data-scale="<?php echo (int) $assessment['band']; ?>"><?php echo $rpsScaleLabels[$assessment['band']]; ?></span>
                                        <small class="opacitymedium"><?php echo $langs->trans('PsychosocialQuestionnaireAssessedOn', dol_print_date($assessment['date'], 'day')); ?></small>
                                    <?php elseif ($unitFirstRow) : ?>
                                        <span class="opacitymedium"><?php echo $langs->trans('PsychosocialRatingNone'); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="right nowraponall">
                                    <?php if ($permissiontoadd) : ?>
                                        <form class="rps-year__record" method="POST" action="<?php echo $pageUrl; ?>">
                                            <input type="hidden" name="token" value="<?php echo newToken(); ?>">
                                            <input type="hidden" name="action" value="addYearAssessment">
                                            <input type="hidden" name="year" value="<?php echo (int) $year; ?>">
                                            <input type="hidden" name="fk_element" value="<?php echo (int) $unitId; ?>">
                                            <input type="hidden" name="method" value="<?php echo dol_escape_htmltag($yearMethod); ?>">
                                            <button type="submit" class="wpeo-button button-grey button-size-small" title="<?php echo dol_escape_htmltag($langs->trans('PsychosocialQuestionnaireRecordHelp')); ?>"><i class="fas fa-file-signature"></i> <?php echo $langs->trans('PsychosocialQuestionnaireRecord'); ?></button>
                                        </form>
                                    <?php endif; ?>
                                    <button type="button" class="wpeo-button button-grey button-square-30 rps-session-unit-toggle" aria-expanded="false" aria-controls="<?php echo $detailId; ?>"
                                            title="<?php echo dol_escape_htmltag($langs->trans('PsychosocialQuestionnaireDetail')); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('PsychosocialQuestionnaireDetail')); ?>">
                                        <i class="fas fa-chevron-down"></i>
                                    </button>
                                </td>
                            </tr>
                            <tr class="rps-session__detail" id="<?php echo $detailId; ?>" hidden>
                                <td colspan="5">
                                    <?php
                                    $detailResult     = $result;
                                    $detailMethod     = $yearMethod;
                                    $detailShowGroups = true;
                                    $detailSessionId  = 0;
                                    require __DIR__ . '/digiriskdolibarr_rpsquestionnaire_unit_detail.tpl.php';
                                    ?>
                                </td>
                            </tr>
                            <?php $unitFirstRow = false; ?>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($digiQuali['available']) : ?>
        <section class="rps-digiquali" id="rps-digiquali">
            <?php print load_fiche_titre($langs->trans('PsychosocialDigiQualiTitle'), '', 'fontawesome_fa-tasks_fas'); ?>
            <div class="rps-digiquali__card">
                <?php if ($digiQuali['sheet'] === null) : ?>
                    <p><?php echo $langs->trans('PsychosocialDigiQualiIntro', count($grid)); ?></p>
                    <?php if ($permissiontoadd) : ?>
                        <form method="POST" action="<?php echo $pageUrl; ?>">
                            <input type="hidden" name="token" value="<?php echo newToken(); ?>">
                            <input type="hidden" name="action" value="addDigiQualiSheet">
                            <button type="submit" class="wpeo-button button-blue"><i class="fas fa-plus-circle"></i> <?php echo $langs->trans('PsychosocialDigiQualiCreateSheet'); ?></button>
                        </form>
                    <?php endif; ?>
                <?php else : ?>
                    <div class="rps-digiquali__sheet">
                        <a href="<?php echo dol_escape_htmltag($digiQuali['sheet']['url']); ?>"><i class="fas fa-list"></i> <b><?php echo dol_escape_htmltag($digiQuali['sheet']['ref']); ?></b> <?php echo dol_escape_htmltag($digiQuali['sheet']['label']); ?></a>
                        <span class="rps-digiquali__count"><?php echo $langs->trans('PsychosocialDigiQualiSurveysCount', $digiQuali['surveys'], $year); ?></span>
                        <a class="wpeo-button button-grey button-size-small" href="<?php echo dol_escape_htmltag($digiQuali['sheet']['surveyUrl']); ?>"><i class="fas fa-plus"></i> <?php echo $langs->trans('PsychosocialDigiQualiNewSurvey'); ?></a>
                    </div>
                    <p class="opacitymedium"><?php echo $langs->trans('PsychosocialDigiQualiHowTo'); ?></p>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>
</div>
