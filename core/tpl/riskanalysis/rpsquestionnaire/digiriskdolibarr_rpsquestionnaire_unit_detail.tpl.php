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
 * \file    core/tpl/riskanalysis/rpsquestionnaire/digiriskdolibarr_rpsquestionnaire_unit_detail.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Detail of a work unit in the psychosocial questionnaires (#5324): the histogram of its answers (the
 *          number of answers at each level), the answers by job category, the average of each criterion (its
 *          median with few answers) with the histogram of its answers and the comments left on it, the general
 *          comments, then, in a session, the answers one by one, each one with its delete button. Shown under a
 *          work unit of a session and under a work unit of the common average of the year.
 *
 * Variables : $detailResult (averages of the work unit, digiriskRpsAggregate()), $detailMethod (method of its answers),
 *             $detailShowGroups (whether the answers by job category are shown), $detailSessionId (session whose
 *             answers are listed, 0 for none), $detailId (ID of the detail row), $rpsQuestionnaireFactors,
 *             $rpsQuestionnaireBand, $rpsMedianBelow, $groups, $rpsScaleLabels, $permissiontoadd, $pageUrl, $langs
 *             (digiriskdolibarr_rpsquestionnaire_view.tpl.php)
 */

$detailMedian   = $detailResult['statistic'] === 'median';
$detailCriteria = digiriskRpsQuestionnaireCriteria($detailMethod);

// The levels of the method: "Faire le point" has no fourth level
$detailLevels    = digiriskRpsQuestionnaireLevels($detailMethod);
$detailHistogram = array_slice($detailResult['histogram'], 0, $detailLevels, true);
$detailTallest   = max(1, max($detailHistogram));

// Height of a bar in twentieths of its plot (the stylesheet has a rule for each): a bar of at least one answer
// always shows
$detailBarShare = function (int $number, int $scale): int {
    return $number > 0 ? max(1, (int) round(20 * $number / max(1, $scale))) : 0;
};

?>
<div class="rps-session__overview">
    <figure class="rps-histogram">
        <figcaption class="rps-histogram__caption">
            <b><?php echo $langs->trans('PsychosocialQuestionnaireHistogram'); ?></b>
            <small class="opacitymedium"><?php echo $langs->trans(Risk::getPsychosocialRatingLangKey('PsychosocialQuestionnaireHistogramHelp')); ?></small>
        </figcaption>
        <div class="rps-histogram__plot">
            <?php foreach ($detailHistogram as $histogramLevel => $histogramCount) : ?>
                <div class="rps-histogram__column" title="<?php echo dol_escape_htmltag($langs->transnoentities('PsychosocialQuestionnaireHistogramBar', $rpsScaleLabels[$histogramLevel], $histogramCount)); ?>">
                    <div class="rps-histogram__track">
                        <span class="rps-histogram__bar" data-scale="<?php echo (int) $histogramLevel; ?>" data-share="<?php echo $detailBarShare((int) $histogramCount, $detailTallest); ?>">
                            <span class="rps-histogram__value"><?php echo (int) $histogramCount; ?></span>
                        </span>
                    </div>
                    <span class="rps-histogram__label"><?php echo $rpsScaleLabels[$histogramLevel]; ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </figure>

    <div class="rps-session__overview-side">
        <?php if ($detailMedian) : ?>
            <p class="rps-session__statistic-note"><i class="fas fa-info-circle"></i> <?php echo $langs->trans('PsychosocialQuestionnaireMedianHelp', $rpsMedianBelow); ?></p>
        <?php endif; ?>
        <?php if ($detailShowGroups) : ?>
            <div class="rps-session__groups">
                <b><?php echo $langs->trans('PsychosocialQuestionnaireAnswersByGroup'); ?></b>
                <?php foreach ($detailResult['groups'] as $answerGroupId => $answerCount) : ?>
                    <span class="rps-session__group"><?php echo dol_escape_htmltag($answerGroupId > 0 ? ($groups[$answerGroupId]->label ?? '-') : $langs->trans('PsychosocialQuestionnaireJobNotGiven')); ?> : <b><?php echo (int) $answerCount; ?></b></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<table class="rps-session__criteria">
    <thead>
        <tr>
            <th><?php echo $langs->trans($detailMethod === DIGIRISK_RPS_METHOD_POINT ? 'PsychosocialExposureFactor' : 'PsychosocialQuestionnaireCriterion'); ?></th>
            <th class="center"><?php echo $langs->trans($detailMedian ? 'PsychosocialQuestionnaireMedian' : 'PsychosocialQuestionnaireAverage'); ?></th>
            <th><?php echo $langs->trans('PsychosocialQuestionnaireSpread'); ?></th>
        </tr>
    </thead>
    <tbody>
        <?php $criterionNumber = 0;
        $criterionTitles = [];
        foreach ($detailCriteria as $position => $criterion) :
            $criterionNumber++;
            $criterionTitles[$position] = $criterionNumber . '. ' . $criterion['name'];
            $criterionComments = $detailResult['questionComments'][$position] ?? [];
            $criterionResult = $detailResult['criteria'][$position] ?? null;
            if ($criterionResult === null) {
                continue;
            }
            $criterionStats = $langs->transnoentities('PsychosocialQuestionnaireCriterionStats', price(round($criterionResult['mean'], 1), 0, $langs, 0, 1, 1), price(round($criterionResult['median'], 1), 0, $langs, 0, 1, 1)); ?>
            <tr>
                <td>
                    <span class="rps-session__criterion-factor">F<?php echo (int) $criterion['subCategory'] + 1; ?></span>
                    <?php echo dol_escape_htmltag($criterionTitles[$position]); ?>
                    <?php if (!empty($criterion['custom'])) : ?>
                        <span class="rps-session__criterion-custom"><?php echo $langs->trans('PsychosocialCustomCriterionShort'); ?></span>
                    <?php endif; ?>
                    <?php if (!empty($criterionComments)) : ?>
                        <details class="rps-session__comments rps-session__comments--question">
                            <summary><i class="fas fa-comment"></i> <?php echo $langs->trans('PsychosocialQuestionnaireQuestionComments', count($criterionComments)); ?></summary>
                            <?php foreach ($criterionComments as $criterionComment) : ?>
                                <blockquote><?php echo dol_nl2br(dol_escape_htmltag($criterionComment['text'], 0, 1)); ?><small><?php echo dol_print_date($criterionComment['date'], 'day'); ?></small></blockquote>
                            <?php endforeach; ?>
                        </details>
                    <?php endif; ?>
                </td>
                <td class="center">
                    <span class="rps-band" data-scale="<?php echo (int) $criterionResult['level']; ?>" title="<?php echo dol_escape_htmltag($criterionStats); ?>"><?php echo price(round($criterionResult['value'], 1), 0, $langs, 0, 1, 1); ?></span>
                </td>
                <td>
                    <span class="rps-minihist">
                        <?php foreach (array_slice($criterionResult['spread'], 0, $detailLevels, true) as $spreadLevel => $spreadCount) : ?>
                            <span class="rps-minihist__column" title="<?php echo dol_escape_htmltag($langs->transnoentities('PsychosocialQuestionnaireHistogramBar', $rpsScaleLabels[$spreadLevel], $spreadCount)); ?>">
                                <span class="rps-minihist__track">
                                    <span class="rps-minihist__bar" data-scale="<?php echo (int) $spreadLevel; ?>" data-share="<?php echo $detailBarShare((int) $spreadCount, (int) $criterionResult['count']); ?>"></span>
                                </span>
                                <span class="rps-minihist__value<?php echo $spreadCount > 0 ? '' : ' is-zero'; ?>"><?php echo (int) $spreadCount; ?></span>
                            </span>
                        <?php endforeach; ?>
                    </span>
                </td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<?php if (!empty($detailResult['comments'])) : ?>
    <div class="rps-session__comments">
        <b><?php echo $langs->trans('PsychosocialQuestionnaireComments'); ?></b>
        <?php foreach ($detailResult['comments'] as $answerComment) : ?>
            <blockquote><?php echo dol_nl2br(dol_escape_htmltag($answerComment['text'], 0, 1)); ?><small><?php echo dol_print_date($answerComment['date'], 'day'); ?></small></blockquote>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php // The answers of the session one by one, to find and delete a test, a double or a wrong work unit
if ($detailSessionId > 0 && !empty($detailResult['answers'])) : ?>
    <details class="rps-session__answers" id="<?php echo $detailId; ?>-answers">
        <summary><?php echo $langs->trans('PsychosocialQuestionnaireAnswerList', count($detailResult['answers'])); ?></summary>
        <table class="rps-session__criteria rps-session__answer-list">
            <thead>
                <tr>
                    <th class="center"><?php echo $langs->trans('PsychosocialQuestionnaireAnswerNumber'); ?></th>
                    <th><?php echo $langs->trans('PsychosocialQuestionnaireAnswerDate'); ?></th>
                    <?php if ($detailShowGroups) : ?>
                        <th><?php echo $langs->trans('PsychosocialQuestionnaireJobCategory'); ?></th>
                    <?php endif; ?>
                    <th><?php echo $langs->trans('PsychosocialFactors'); ?></th>
                    <th><?php echo $langs->trans('PsychosocialQuestionnaireAnswerLevel'); ?></th>
                    <th><?php echo $langs->trans('Comment'); ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($detailResult['answers'] as $answerIndex => $answer) : ?>
                    <tr>
                        <td class="center rps-num"><?php echo $answerIndex + 1; ?></td>
                        <td class="nowraponall"><?php echo dol_print_date($answer['date'], 'dayhour'); ?></td>
                        <?php if ($detailShowGroups) : ?>
                            <td><?php echo dol_escape_htmltag($answer['group'] > 0 ? ($groups[$answer['group']]->label ?? '-') : $langs->trans('PsychosocialQuestionnaireJobNotGiven')); ?></td>
                        <?php endif; ?>
                        <td><?php echo $rpsQuestionnaireFactors($answer['factors']); ?></td>
                        <td><?php echo $rpsQuestionnaireBand($answer['average'], (int) $answer['band']); ?></td>
                        <td class="rps-session__answer-comment">
                            <?php if (trim($answer['comment']) !== '') : ?>
                                <span title="<?php echo dol_escape_htmltag($answer['comment'], 0, 1); ?>"><?php echo dol_escape_htmltag(dol_trunc($answer['comment'], 60), 0, 1); ?></span>
                            <?php endif; ?>
                            <?php if (!empty($answer['questionComments'])) : ?>
                                <details class="rps-session__comments rps-session__comments--question">
                                    <summary><i class="fas fa-comment"></i> <?php echo $langs->trans('PsychosocialQuestionnaireQuestionComments', count($answer['questionComments'])); ?></summary>
                                    <?php foreach ($answer['questionComments'] as $position => $questionComment) : ?>
                                        <blockquote><b><?php echo dol_escape_htmltag($criterionTitles[$position]); ?></b><br><?php echo dol_nl2br(dol_escape_htmltag($questionComment, 0, 1)); ?></blockquote>
                                    <?php endforeach; ?>
                                </details>
                            <?php endif; ?>
                        </td>
                        <td class="right">
                            <?php if ($permissiontoadd && $answer['id'] > 0) : ?>
                                <a class="wpeo-button button-grey button-square-30" href="<?php echo $pageUrl . '?sessionid=' . $detailSessionId . '&responseid=' . (int) $answer['id'] . '&action=deleteResponse&token=' . newToken(); ?>"
                                   title="<?php echo dol_escape_htmltag($langs->trans('PsychosocialQuestionnaireDeleteAnswer')); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('PsychosocialQuestionnaireDeleteAnswer') . ' ' . ($answerIndex + 1)); ?>">
                                    <i class="fas fa-trash"></i>
                                </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </details>
<?php endif; ?>
