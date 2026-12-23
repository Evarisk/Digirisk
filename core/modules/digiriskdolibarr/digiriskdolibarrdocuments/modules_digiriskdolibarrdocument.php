<?php
/* Copyright (C) 2021-2025 EVARISK <technique@evarisk.com>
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
 * or see https://www.gnu.org/
 */

/**
 * \file    core/modules/digiriskdolibarr/digiriskdolibarrdocuments/modules_digiriskdolibarrdocument.php
 * \ingroup digiriskdolibarr
 * \brief   File that contains parent class for digiriskdolibarr documents models
 */

// Load Dolibarr libraries
require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';

// Load Saturne libraries
dol_include_once('/saturne/core/modules/saturne/modules_saturne.php');
dol_include_once('/saturne/lib/dolibarr.lib.php');

/**
 * Parent class for documents models
 */
abstract class ModeleODTDigiriskDolibarrDocument extends SaturneDocumentModel
{
    /**
     * @var string Module
     */
    public string $module = 'digiriskdolibarr';

    /**
     * @var array Lang key of each risk assessment level, indexed by evaluation scale
     */
    public const RISK_ASSESSMENT_LEVEL_LABELS = [
        1 => 'GreyRisk',
        2 => 'OrangeRisk',
        3 => 'RedRisk',
        4 => 'BlackRisk'
    ];

    /**
     * @var int Number of pictograms on a row of the legend, each with its {pictoN} and {categoryNameN} tags in the templates
     */
    public const PICTO_LEGEND_COLUMNS = 4;

    /**
     * Exposed headcount tags of a GP/UT sheet (#5837), both empty when no exposure group works in the GP/UT: the
     * default templates show their block under [!-- IF {exposedPeople_nocheck} --], so a sheet without group shows nothing
     *   - exposedPeople_nocheck  : exposed headcount, formatted (3,5)
     *   - exposureGroups_nocheck : one line by group (Agents de collecte : 25 % de 12 pers., soit 3)
     *
     * @param  int                   $elementId   GP/UT
     * @param  Translate             $outputLangs Lang object to use for output
     * @return array<string, string>              Tags, to merge into the tmparray of the sheet
     */
    protected function exposureTags(int $elementId, Translate $outputLangs): array
    {
        require_once __DIR__ . '/../../../../lib/digiriskdolibarr_exposuregroup.lib.php';

        $groups  = digiriskdolibarr_exposuregroup_fetch_all($this->db);
        $shares  = empty($groups) ? [] : digiriskdolibarr_exposuregroup_fetch_shares($this->db, $elementId);
        $summary = digiriskdolibarr_exposuregroup_element_summary($elementId, $groups, $shares, $outputLangs);

        return [
            'exposedPeople_nocheck'  => $summary['people'],
            'exposureGroups_nocheck' => implode("\n", $summary['groups'])
        ];
    }

    /**
     * People present tag of a GP/UT sheet (#5933), empty while the share of the GP/UT is not entered: the default
     * templates show it under [!-- IF {peoplePresent_nocheck} --], so a sheet without share shows nothing
     *   - peoplePresent_nocheck : share of the company workforce and the people it stands for (25 % de l'effectif,
     *     soit 3 personne(s) sur 12)
     *
     * @param  DigiriskElement       $element     GP/UT
     * @param  Translate             $outputLangs Lang object to use for output
     * @return array<string, string>              Tag, to merge into the tmparray of the sheet
     * @throws Exception
     */
    protected function peoplePresentTags(DigiriskElement $element, Translate $outputLangs): array
    {
        require_once __DIR__ . '/../../../../class/evaluator.class.php';

        $nbEmployees = (int) ((new Evaluator($this->db))->getNbEmployees()['nbemployees'] ?? 0);

        return ['peoplePresent_nocheck' => $element->getPeoplePresentText($nbEmployees, $outputLangs)];
    }

    /**
     * Heading tags of a document (#4379): its reference, its print date, and the GP/UT it is about. The reference tag was
     * written in the risk listing templates and filled by nobody, "{object_document_ref}" was printed as such
     *   - object_document_ref        : reference of the document
     *   - printDate_nocheck          : date and hour of the generation
     *   - elementTitle_nocheck       : reference and label of the GP/UT, the company name for the whole company
     *   - elementDescription_nocheck : description of the GP/UT, empty for the whole company
     *
     * @param  SaturneDocuments      $objectDocument Document being written
     * @param  CommonObject|null     $object         Object the document is about
     * @param  Translate             $outputLangs    Lang object to use for output
     * @return array<string, string>                 Tags, to merge into the tmparray of the document
     */
    protected function headingTags(SaturneDocuments $objectDocument, ?CommonObject $object, Translate $outputLangs): array
    {
        $isElement = $object instanceof DigiriskElement;

        return [
            'object_document_ref'        => (string) $objectDocument->ref,
            'printDate_nocheck'          => dol_print_date(dol_now(), 'dayhour', 'tzuser', $outputLangs),
            'elementTitle_nocheck'       => $isElement ? implode(' - ', array_filter([$object->ref, $object->label])) : getDolGlobalString('MAIN_INFO_SOCIETE_NOM'),
            'elementDescription_nocheck' => $isElement ? (string) $object->description : ''
        ];
    }

    /**
     * Fill all odt tags of a document, its heading ones included: only then does it have its reference
     *
     * @param  Odf       $odfHandler  Object builder odf library
     * @param  Translate $outputLangs Lang object to use for output
     * @param  array     $tmpArray    Temp array contains all document data
     * @param  array     $moreParam   More param (objectDocument, object)
     * @param  bool      $segmentVars Fill the segment lines as well
     * @return void
     * @throws Exception
     */
    public function fillTags(Odf $odfHandler, Translate $outputLangs, array $tmpArray, array $moreParam, bool $segmentVars = true)
    {
        $tmpArray += $this->headingTags($moreParam['objectDocument'], $moreParam['object'] ?? null, $outputLangs);

        parent::fillTags($odfHandler, $outputLangs, $tmpArray, $moreParam, $segmentVars);
    }

    /**
     * Set risk by risk assessment levels segment
     *
     * @param Odf       $odfHandler  Object builder odf library
     * @param Translate $outputLangs Lang object to use for output
     * @param array     $moreParam   More param (segmentName, digiriskElements, riskByRiskAssessmentLevels)
     *
     * @throws OdfException
     * @throws Exception
     */
    protected static function setRiskByRiskAssessmentLevelsSegment(Odf $odfHandler, Translate $outputLangs, array $moreParam): void
    {
        $foundTagForLines = 1;
        try {
            $listLines = $odfHandler->setSegment($moreParam['segmentName']);
        } catch (OdfExceptionSegmentNotFound $e) {
            // We may arrive here if tags for lines not present into template
            $foundTagForLines = 0;
            $listLines        = '';
            dol_syslog($e->getMessage());
        }

        if ($foundTagForLines) {
            $digiriskElements           = $moreParam['digiriskElements'];
            $riskByRiskAssessmentLevels = $moreParam['riskByRiskAssessmentLevels'];
            $riskAssessmentLevel        = explode('Risks', $moreParam['segmentName'])[1];
            // A cotation level with no risk used to be merged as one row full of "-". The four levels
            // share the same table, so up to four unreadable rows landed in the middle of the list.
            // The row now names the level it stands for, and the columns that mean nothing here are
            // blanked with a space: setTmpArrayVars() turns a truly empty value into "N/A", which is
            // exactly the noise being complained about — issue #4459
            if (empty($digiriskElements) || empty($riskByRiskAssessmentLevels) || empty($riskByRiskAssessmentLevels[$riskAssessmentLevel])) {
                $levelLabel = $outputLangs->transnoentities(static::RISK_ASSESSMENT_LEVEL_LABELS[$riskAssessmentLevel] ?? '');

                $tmpArray['digiriskElementLabel']   = ' ';
                $tmpArray['picto']                  = '';
                $tmpArray['riskCategoryName']       = ' ';
                $tmpArray['ref']                    = ' ';
                $tmpArray['riskAssessmentCotation'] = ' ';
                $tmpArray['description']            = $outputLangs->transnoentities('NoRiskAtThisLevel', $levelLabel);
                $tmpArray['riskAssessmentComment']  = ' ';
                $tmpArray['riskAssessmentTrend']    = ' ';
                $tmpArray['riskTaskUncompleted']    = ' ';
                $tmpArray['riskTaskCompleted']      = ' ';
                $tmpArray['riskAssessment_photo']   = '';

                SaturneDocumentModel::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
                $odfHandler->mergeSegment($listLines);
                return;
            }

            foreach ($riskByRiskAssessmentLevels[$riskAssessmentLevel] as $risk) {
                $digiriskElement = $digiriskElements[$risk->fk_element] ?? null;
                if (empty($digiriskElement)) {
                    continue; // Skip if digirisk element not found (case of GP/UT fiche with spécific id)
                }

                $depthHyphens                     = str_repeat('  ', $digiriskElement['depth']);
                $tmpArray['digiriskElementLabel'] = $depthHyphens . 'S' . $digiriskElement['object']->entity . ' - ' . $digiriskElement['object']->ref . ' - ' . $digiriskElement['object']->label;

                $tmpArray['picto']                  = dol_buildpath('/digiriskdolibarr/img/categorieDangers/' . $risk->getDangerCategory($risk, $risk->type) . '.png', 0);
                $tmpArray['riskCategoryName']       = getDolGlobalInt('DIGIRISKDOLIBARR_DOCUMENT_SHOW_PICTO_NAME') ? $risk->getDangerCategoryName($risk, $risk->type) : ' ';
                $tmpArray['ref']                    = $risk->ref . ' - ' . $risk->riskAssessmentRef;
                $tmpArray['riskAssessmentCotation'] = $risk->getCotationLabel($risk->riskAssessmentCotation, $risk->riskAssessmentMethod);
                $tmpArray['description']            = $risk->description;

                $tmpArray['riskAssessmentComment'] = '';
                if (!getDolGlobalInt('DIGIRISKDOLIBARR_RISKASSESSMENT_HIDE_DATE_IN_DOCUMENT') && !empty($risk->riskAssessmentComment)) {
                    $tmpArray['riskAssessmentComment'] = dol_print_date((getDolGlobalInt('DIGIRISKDOLIBARR_SHOW_RISKASSESSMENT_DATE') && !empty($risk->riskAssessmentDate) ? $risk->riskAssessmentDate : $risk->riskAssessmentDateCreation), 'dayreduceformat') . ': ';
                }
                $tmpArray['riskAssessmentComment'] .= $risk->riskAssessmentComment ?: '';
                $tmpArray['riskAssessmentTrend']   = static::setRiskAssessmentTrendTag($outputLangs, $risk, $moreParam);

                $moreParam['riskId']             = $risk->id;
                $riskTask                        = static::setRiskTasksTag($outputLangs, $moreParam);
                $tmpArray['riskTaskUncompleted'] = $riskTask['riskTaskUncompleted'];
                $tmpArray['riskTaskCompleted']   = $riskTask['riskTaskCompleted'];

                $tmpArray['riskAssessment_photo'] = $outputLangs->transnoentities('NoFileLinked');
                if (!empty($risk->riskAssessmentPhoto)) {
                    $entityPath                       = $risk->entity != 1 ? '/' . $risk->entity : '';
                    $path                             = DOL_DATA_ROOT . $entityPath . '/digiriskdolibarr/riskassessment/' . $risk->riskAssessmentRef;
                    $fileSmall                        = saturne_get_thumb_name($risk->riskAssessmentPhoto);
                    $image                            = $path . '/thumbs/' . $fileSmall;
                    $tmpArray['riskAssessment_photo'] = $image;
                }

                // setTmpArrayVars() prints "N/A" for an empty value: a risk without description, comment
                // or action showed it in every such cell. A space keeps the cell blank, as on the row of a
                // level without risk above - issue #6139
                foreach (['description', 'riskAssessmentComment', 'riskAssessmentTrend', 'riskTaskUncompleted', 'riskTaskCompleted'] as $key) {
                    if ((string) $tmpArray[$key] === '') {
                        $tmpArray[$key] = ' ';
                    }
                }

                SaturneDocumentModel::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
            }
            $odfHandler->mergeSegment($listLines);
        }
    }

    /**
     * Build the "risk going up or down" tag of a risk row — issue #4459
     *
     * Only filled when the document was asked for a date range and the previous cotations were
     * loaded beforehand: outside the audit report there is no earlier state to compare with, and
     * the tag stays empty rather than claiming a risk is new.
     *
     * @param  Translate $outputLangs Lang object to use for output
     * @param  object    $risk        Risk carrying the cotation shown on the row
     * @param  array     $moreParam   More param (previousRiskAssessmentCotations)
     * @return string                 Translated trend, empty when nothing can be compared
     */
    protected static function setRiskAssessmentTrendTag(Translate $outputLangs, $risk, array $moreParam): string
    {
        if (!isset($moreParam['previousRiskAssessmentCotations'])) {
            return '';
        }

        $currentCotation = (int) $risk->riskAssessmentCotation;
        if (!array_key_exists($risk->id, $moreParam['previousRiskAssessmentCotations'])) {
            return $outputLangs->transnoentities('RiskTrendNew');
        }

        $previousRiskAssessment = $moreParam['previousRiskAssessmentCotations'][$risk->id];
        $previousCotation       = (int) $previousRiskAssessment['cotation'];
        if ($currentCotation > $previousCotation) {
            $trendKey = 'RiskTrendUp';
        } elseif ($currentCotation < $previousCotation) {
            $trendKey = 'RiskTrendDown';
        } else {
            $trendKey = 'RiskTrendStable';
        }

        return $outputLangs->transnoentities($trendKey, $risk->getCotationLabel($previousCotation, $previousRiskAssessment['method']), $risk->getCotationLabel($risk->riskAssessmentCotation, $risk->riskAssessmentMethod));
    }

    /**
     * Set risk tasks segment
     *
     * @param Translate $outputLangs Lang object to use for output
     * @param array     $moreParam   More param (projectEntities, riskId, riskTasks)
     *
     * @throws OdfException
     * @throws Exception
     */
    private static function setRiskTasksTag(Translate $outputLangs, array $moreParam): array
    {
        global $conf, $mc;

        $array = [];

        $array['riskTaskUncompleted'] = '';
        $array['riskTaskCompleted']   = '';

        $result          = 1;
        $projectEntities = $moreParam['projectEntities'] ?? [];
        if ($moreParam['entity'] == 'shared' && !empty($projectEntities)) {
            $result = !empty($mc->sharings['project']) ? empty(array_diff(array_keys($projectEntities), $mc->sharings['project'])) : 0;
        }

        if ($result == 0) {
            $array['riskTaskUncompleted'] = $outputLangs->trans('NoTaskShared');
            $array['riskTaskCompleted']   = $outputLangs->trans('NoTaskShared');
            return $array;
        }

        $riskId    = $moreParam['riskId'];
        $riskTasks = $moreParam['riskTasks'];
        if (empty($riskTasks) || empty($riskTasks[$riskId])) {
            return $array;
        }

        foreach ($riskTasks[$riskId] as $riskTask) {
            //@todo a refaire
            $AllInitiales = '';
            $related_task_contact_ids = $riskTask->getListContactId();
            if (!empty($related_task_contact_ids) && is_array($related_task_contact_ids)) {
                $userTmp = new User($riskTask->db);
                foreach ($related_task_contact_ids as $related_task_contact_id) {
                    $userTmp->fetch($related_task_contact_id);
                    $firstInitial  = dol_strtoupper(str_split($userTmp->firstname ?? '')[0] ?? '');
                    $lastInitial   = dol_strtoupper(str_split($userTmp->lastname ?? '')[0] ?? '');
                    $AllInitiales .= $firstInitial . $lastInitial . ',';
                }
            }

            $contactslistinternal = $riskTask->liste_contact(-1, 'internal');
            $responsible = '';

            if (!empty($contactslistinternal) && is_array($contactslistinternal)) {
                foreach ($contactslistinternal as $contactlistinternal) {
                    if ($contactlistinternal['code'] == 'TASKEXECUTIVE') {
                        $responsible .= $contactlistinternal['firstname'] . ' ' . $contactlistinternal['lastname'] . ', ';
                    }
                }
            }

            $riskTaskProgress = $riskTask->progress;
            if (getDolGlobalInt('DIGIRISKDOLIBARR_SHOW_TASK_CALCULATED_PROGRESS')) {
                $timeSpents = $riskTask->getSummaryOfTimeSpent();
                if ($timeSpents['total_duration'] > 0 && !empty($riskTask->planned_workload)) {
                    $riskTaskProgress = round($timeSpents['total_duration'] / $riskTask->planned_workload * 100, 2);
                }
            }

            $riskTaskTypes = [];
            if ($riskTaskProgress == 100) {
                if (!getDolGlobalInt('DIGIRISKDOLIBARR_WORKUNITDOCUMENT_SHOW_TASK_DONE')) {
                    $array['riskTaskCompleted'] = $outputLangs->transnoentities('ActionPreventionCompletedTaskDone');
                } else {
                    $riskTaskTypes[] = 'Completed';
                }
            } else {
                $riskTaskTypes[] = 'Uncompleted';
            }
            foreach ($riskTaskTypes as $riskTaskType) {
                $array['riskTask' . $riskTaskType] .= $outputLangs->transnoentities('Label') . ' : ' . $riskTask->label . '<br>';
                // Une tache sans reference n'ecrit pas la ligne, plutot qu'un libelle suivi du vide
                if (!getDolGlobalInt('DIGIRISKDOLIBARR_TASK_HIDE_REF_IN_DOCUMENT') && !empty($riskTask->ref)) {
                    $array['riskTask' . $riskTaskType] .= $outputLangs->transnoentities('Ref') . ' : ' . $riskTask->ref . '<br>';
                }
                if (!getDolGlobalInt('DIGIRISKDOLIBARR_TASK_HIDE_RESPONSIBLE_IN_DOCUMENT')) {
                    (($responsible) ? $array['riskTask' . $riskTaskType] .= $outputLangs->transnoentities('Responsible') . ' : ' . $responsible . '<br>' : '');
                }

                if (!getDolGlobalInt('DIGIRISKDOLIBARR_TASK_HIDE_DATE_IN_DOCUMENT')) {
                    $array['riskTask' . $riskTaskType] .= $outputLangs->transnoentities('DateStart') . ' : ';
                    if (getDolGlobalInt('DIGIRISKDOLIBARR_SHOW_TASK_START_DATE') && !empty($riskTask->dateo)) {
                        $array['riskTask' . $riskTaskType] .= dol_print_date($riskTask->dateo, 'dayreduceformat') . '<br>';
                    } else {
                        $array['riskTask' . $riskTaskType] .= dol_print_date($riskTask->datec, 'dayreduceformat') . '<br>';
                    }
                    if (getDolGlobalInt('DIGIRISKDOLIBARR_SHOW_TASK_END_DATE') && !empty($riskTask->datee)) {
                        $array['riskTask' . $riskTaskType] .= $outputLangs->transnoentities('Deadline') . ' : ' . dol_print_date($riskTask->datee, 'dayreduceformat') . '<br>';
                    }
                }

                if (!getDolGlobalInt('DIGIRISKDOLIBARR_TASK_HIDE_BUDGET_IN_DOCUMENT')) {
                    $array['riskTask' . $riskTaskType] .= $outputLangs->trans('Budget') . ' : ' . price($riskTask->budget_amount, 0, $outputLangs, 1, 0, 0, $conf->currency);
                    // L'avancement, seul a suivre le budget, n'est ecrit que pour une action en cours
                    $array['riskTask' . $riskTaskType] .= ($riskTaskType != 'Completed') ? ' - ' : '<br>';
                }
                if ($riskTaskType != 'Completed') {
                    $array['riskTask' . $riskTaskType] .= $outputLangs->trans('DigiriskProgress') . ' : ' . ($riskTaskProgress ?: 0) . ' %'  . '<br>';
                }

                (($AllInitiales) ? $array['riskTask' . $riskTaskType] .= $outputLangs->trans('ContactsAction') . ' : ' . $AllInitiales . '<br>' : '');
                (($riskTask->description) ? $array['riskTask' . $riskTaskType] .= $outputLangs->trans('Description') . ' : ' . $riskTask->description . '<br>' : '');

                $array['riskTask' . $riskTaskType] .= '<br>';
            }
        }

        return $array;
    }

    /**
     * Set risk signs segment
     *
     * @param Odf       $odfHandler  Object builder odf library
     * @param Translate $outputLangs Lang object to use for output
     * @param array     $moreParam   More param (riskSigns)
     *
     * @throws OdfException
     * @throws Exception
     */
    private static function setRiskSignsSegment(Odf $odfHandler, Translate $outputLangs, array $moreParam): void
    {
        $foundTagForLines = 1;
        try {
            $listLines = $odfHandler->setSegment('affectedRecommandation');
        } catch (OdfExceptionSegmentNotFound $e) {
            // We may arrive here if tags for lines not present into template
            $foundTagForLines = 0;
            $listLines        = '';
            dol_syslog($e->getMessage());
        }

        if ($foundTagForLines) {
            $riskSigns = $moreParam['riskSigns'];
            if (empty($riskSigns)) {
                $tmpArray = [
                    'nomElement'                => ' ',
                    'recommandation_photo'      => '',
                    'identifiantRecommandation' => ' ',
                    'recommandationName'        => ' ',
                    'recommandationComment'     => ' ',
                ];

                static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
                $odfHandler->mergeSegment($listLines);
                return;
            }

            foreach ($riskSigns as $riskSign) {
                $tmpArray = [
                    'nomElement'                => 'S' . $riskSign->digiriskElementEntity . ' - ' . $riskSign->digiriskElementRef . ' - ' . $riskSign->digiriskElementLabel,
                    'recommandation_photo'      => dol_buildpath('/digiriskdolibarr/img/' . $riskSign->getRiskSignCategory($riskSign), 0),
                    'identifiantRecommandation' => $riskSign->ref,
                    'recommandationName'        => getDolGlobalInt('DIGIRISKDOLIBARR_DOCUMENT_SHOW_PICTO_NAME') ? $riskSign->getRiskSignCategory($riskSign, 'name') : ' ',
                    'recommandationComment'     => $riskSign->description
                ];

                static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
            }
            $odfHandler->mergeSegment($listLines);
        }
    }

    /**
     * Set evaluators segment
     *
     * @param Odf       $odfHandler  Object builder odf library
     * @param Translate $outputLangs Lang object to use for output
     * @param array     $moreParam   More param (evaluators)
     *
     * @throws OdfException
     * @throws Exception
     */
    private static function setEvaluatorsSegment(Odf $odfHandler, Translate $outputLangs, array $moreParam): void
    {
        $foundTagForLines = 1;
        try {
            $listLines = $odfHandler->setSegment('utilisateursPresents');
        } catch (OdfExceptionSegmentNotFound $e) {
            // We may arrive here if tags for lines not present into template
            $foundTagForLines = 0;
            $listLines        = '';
            dol_syslog($e->getMessage());
        }

        if ($foundTagForLines) {
            $evaluators = $moreParam['evaluators'];
            if (empty($evaluators)) {
                $tmpArray = [
                    'nomElement'                 => ' ',
                    'idUtilisateur'              => ' ',
                    'dateAffectationUtilisateur' => ' ',
                    'dureeEntretien'             => ' ',
                    'nomUtilisateur'             => ' ',
                    'prenomUtilisateur'          => ' ',
                    'travailUtilisateur'         => ' ',
                ];

                static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
                $odfHandler->mergeSegment($listLines);
                return;
            }

            foreach ($evaluators as $evaluator) {
                $tmpArray = [
                    'nomElement'                 => 'S' . $evaluator->digiriskElementEntity . ' - ' . $evaluator->digiriskElementRef . ' - ' . $evaluator->digiriskElementLabel,
                    'idUtilisateur'              => $evaluator->ref,
                    'dateAffectationUtilisateur' => dol_print_date($evaluator->assignment_date, 'day'),
                    'dureeEntretien'             => $evaluator->duration . ' min',
                    'nomUtilisateur'             => $evaluator->userLastName,
                    'prenomUtilisateur'          => $evaluator->userFirstName,
                    'travailUtilisateur'         => $evaluator->getJobLabel($outputLangs)
                ];

                static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
            }
            $odfHandler->mergeSegment($listLines);
        }
    }

    /**
     * Set accidents segment
     *
     * @param Odf       $odfHandler  Object builder odf library
     * @param Translate $outputLangs Lang object to use for output
     * @param array     $moreParam   More param (accidents)
     *
     * @throws OdfException
     * @throws Exception
     */
    private static function setAccidentsSegment(Odf $odfHandler, Translate $outputLangs, array $moreParam): void
    {
        $foundTagForLines = 1;
        try {
            $listLines = $odfHandler->setSegment('affectedAccident');
        } catch (OdfExceptionSegmentNotFound $e) {
            // We may arrive here if tags for lines not present into template
            $foundTagForLines = 0;
            $listLines        = '';
            dol_syslog($e->getMessage());
        }

        if ($foundTagForLines) {
            $accidents = $moreParam['accidents'];
            if (empty($accidents)) {
                $tmpArray = [
                    'identifiantAccident'  => ' ',
                    'AccidentName'         => ' ',
                    'AccidentWorkStopDays' => ' ',
                    'AccidentComment'      => ' ',
                ];

                static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
                $odfHandler->mergeSegment($listLines);
                return;
            }

            foreach ($accidents as $accident) {
                $tmpArray = [
                    'identifiantAccident'  => $accident->ref,
                    'AccidentName'         => $accident->label,
                    'AccidentWorkStopDays' => $accident->nbAccidentWorkStop,
                    'AccidentComment'      => saturne_flatten_wysiwyg_blocks($accident->description),
                ];

                static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
            }
            $odfHandler->mergeSegment($listLines);
        }
    }

    /**
     * Set tickets segment
     *
     * @param Odf       $odfHandler  Object builder odf library
     * @param Translate $outputLangs Lang object to use for output
     * @param array     $moreParam   More param (tickets)
     *
     * @throws OdfException
     * @throws Exception
     */
    protected function setTicketsSegment(Odf $odfHandler, Translate $outputLangs, array $moreParam): void
    {
        $foundTagForLines = 1;
        try {
            $listLines = $odfHandler->setSegment('tickets');
        } catch (OdfExceptionSegmentNotFound $e) {
            // We may arrive here if tags for lines not present into template
            $foundTagForLines = 0;
            $listLines        = '';
            dol_syslog($e->getMessage());
        }

        if ($foundTagForLines) {
            $tickets = $moreParam['tickets'];
            if (empty($tickets)) {
                $tmpArray = [
                    'refticket'                 => ' ',
                    'categories'                => ' ',
                    'creation_date'             => ' ',
                    'subject'                   => ' ',
                    'message'                   => ' ',
                    'progress'                  => ' ',
                    'digiriskelement_ref_label' => ' ',
                    'responsible'               => ' ',
                    'status'                    => ' ',
                ];

                static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
                $odfHandler->mergeSegment($listLines);
                return;
            }

            // Load Dolibarr libraries
            require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';

            $category = new Categorie($this->db);

            // Only the ticket categories picked in the module setup are printed, all of them when the setup is empty
            $allowedCategoryIds = array_filter(array_map('intval', explode(',', getDolGlobalString('DIGIRISKDOLIBARR_TICKET_DOCUMENT_CATEGORIES'))));

            foreach ($tickets as $ticket) {
                $categories = $category->containing($ticket->id, Categorie::TYPE_TICKET);
                if (!is_array($categories)) {
                    $categories = [];
                }
                if (!empty($allowedCategoryIds)) {
                    $categories = array_filter($categories, fn($cat) => in_array((int) $cat->id, $allowedCategoryIds, true));
                }

                $tmpArray = [
                    'refticket'                 => $ticket->ref,
                    'categories'                => !empty($categories) ? implode(', ', array_map(fn($cat) => $cat->label, $categories)) : '',
                    'creation_date'             => dol_print_date($ticket->datec, 'dayhour', 'tzuser'),
                    'subject'                   => $ticket->subject,
                    'message'                   => $ticket->message,
                    'progress'                  => ($ticket->progress ?: 0) . ' %',
                    'digiriskelement_ref_label' => $ticket->digiriskElementRefLabel ?? '',
                    // The user the ticket is assigned to, set by load_ticket_infos()
                    'responsible'               => $ticket->assignedUserName ?? '',
                    'status'                    => $ticket->getLibStatut()
                ];

                static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
            }
            $odfHandler->mergeSegment($listLines);
        }
    }

    /**
     * Tell a GP/UT sheet which of its lists to print: an empty one goes with its title when the setup asks for it - issue #4405
     *
     * Each list sits in an IF block of the templates. A template without these blocks keeps its empty lists
     *
     * @param  Odf                  $odfHandler Object builder odf library
     * @param  array<string, array> $lists      Records of the lists, by variable of their IF block
     * @return void
     * @throws OdfException
     */
    private static function setListsVisibility(Odf $odfHandler, array $lists): void
    {
        $hideEmptyLists = getDolGlobalInt('DIGIRISKDOLIBARR_DOCUMENT_HIDE_EMPTY_LISTS') > 0;
        foreach ($lists as $variable => $list) {
            $odfHandler->setVars($variable, ($hideEmptyLists && empty($list)) ? '' : '1');
        }
    }

    /**
     * Set the legend of the danger family pictograms at the end of the risk listings - issue #4316
     *
     * The segment sits in an IF block of the templates, so that nothing of it is left when the name of the family is
     * already printed under each pictogram. A template without the segment is left as it is
     *
     * @param  Odf       $odfHandler  Object builder odf library
     * @param  Translate $outputLangs Lang object to use for output
     * @param  array     $moreParam   More param (pictoLegendRiskType)
     * @return void
     * @throws OdfException
     */
    protected static function setPictoLegendSegment(Odf $odfHandler, Translate $outputLangs, array $moreParam): void
    {
        $dangerCategories = Risk::getDangerCategoriesLegend($moreParam['pictoLegendRiskType'] ?? 'risk');
        $odfHandler->setVars('showPictoLegend', empty($dangerCategories) ? '' : '1');
        if (empty($dangerCategories)) {
            return;
        }

        try {
            $listLines = $odfHandler->setSegment('pictoLegend');
        } catch (OdfExceptionSegmentNotFound $e) {
            return; // Most of the templates have no legend
        }

        foreach (array_chunk($dangerCategories, static::PICTO_LEGEND_COLUMNS) as $row) {
            $tmpArray = [];
            for ($column = 0; $column < static::PICTO_LEGEND_COLUMNS; $column++) {
                // A space for the cells left over on the last row: setTmpArrayVars() writes "N/A" in an empty one
                $tmpArray['picto' . ($column + 1)]        = $row[$column]['picto'] ?? '';
                $tmpArray['categoryName' . ($column + 1)] = $row[$column]['name'] ?? ' ';
            }
            static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
        }
        $odfHandler->mergeSegment($listLines);
    }

    /**
     * Fill all odt tags for segments lines
     *
     * @param  Odf       $odfHandler  Object builder odf library
     * @param  Translate $outputLangs Lang object to use for output
     * @param  array     $moreParam   More param (Object/user/etc)
     *
     * @return int                    1 if OK, <=0 if KO
     * @throws Exception
     */
    public function fillTagsLines(Odf $odfHandler, Translate $outputLangs, array $moreParam): int
    {
        // Replace tags of lines
        try {
            // Load DigiriskDolibarr libraries
            require_once __DIR__ . '/../../../../class/riskanalysis/risk.class.php';
            require_once __DIR__ . '/../../../../class/riskanalysis/risksign.class.php';
            require_once __DIR__ . '/../../../../class/evaluator.class.php';
            require_once __DIR__ . '/../../../../class/accident.class.php';
            require_once __DIR__ . '/../../../../lib/digiriskdolibarr_ticket.lib.php';

            $risk     = new Risk($this->db);
            $accident = new Accident($this->db);

            $loadRiskInfos     = $risk->loadRiskInfos($moreParam);
            $loadRiskSignInfos = RiskSign::loadRiskSignInfos($moreParam);
            $loadAccidentInfos = $accident->loadAccidentInfos($moreParam);
            $loadTicketInfos   = load_ticket_infos($moreParam);

            $moreParam['filter'] = ''; // Need because Evaluator don't have fk_element @todo rework fk_parent in fk_element
            $loadEvaluatorInfos  = Evaluator::loadEvaluatorInfos($moreParam);

            if (!isset($moreParam['digiriskElements'])) {
                $digiriskElements[$moreParam['object']->id]['object'] = $moreParam['object'];
                $digiriskElements[$moreParam['object']->id]['depth']  = 0;
                $moreParam['digiriskElements']                        = $digiriskElements;
            }
            // Inherited risks belong to ancestors a document scoped on one element does not know
            // about; without their element the row renderer skips every one of them
            if (!empty($loadRiskInfos['inheritedDigiriskElements'])) {
                $moreParam['digiriskElements'] += $loadRiskInfos['inheritedDigiriskElements'];
            }
            // Same for the risks shared to the element: they belong to an element of another entity,
            // which names their line (S<entity> - ref - label) - issue #5736
            if (!empty($loadRiskInfos['sharedDigiriskElements'])) {
                $moreParam['digiriskElements'] += $loadRiskInfos['sharedDigiriskElements'];
            }
            // The trend column only makes sense against a period, and one query serves every row.
            // The ids are read from the objects: loadRiskInfos() merges the current and shared
            // risks with array_merge(), which renumbers the keys from zero
            if (!empty($moreParam['dateStart'])) {
                $riskIds   = array_map(fn($riskSingle) => $riskSingle->id, $loadRiskInfos['risks']);
                $dateStart = (int) $moreParam['dateStart'];

                $moreParam['previousRiskAssessmentCotations'] = Risk::loadPreviousRiskAssessmentCotations($this->db, $riskIds, $dateStart);
            }

            $moreParam['entity']                     = 'current';
            $moreParam['riskTasks']                  = $loadRiskInfos['current']['riskTasks'];
            $moreParam['riskByRiskAssessmentLevels'] = $loadRiskInfos['current']['riskByRiskAssessmentLevels'];
            for ($i = 4; $i >= 1; $i--) {
                $moreParam['segmentName'] = $moreParam['entity'] . 'Risks' . $i;
                static::setRiskByRiskAssessmentLevelsSegment($odfHandler, $outputLangs, $moreParam);
            }

            // Opt-in: render inherited/children and shared risks in their own dedicated tables
            // (segments inheritedRisks1..4 and sharedRisks1..4). Missing segments are skipped silently.
            if (!empty($moreParam['includeInheritedAndShared'])) {
                $ownDigiriskElements = $moreParam['digiriskElements'];
                $inheritedAndShared  = $risk->getInheritedAndSharedRiskLevels($moreParam);

                foreach (['inherited', 'shared'] as $bucket) {
                    $moreParam['riskByRiskAssessmentLevels'] = $inheritedAndShared[$bucket]['riskByRiskAssessmentLevels'];
                    $moreParam['digiriskElements']           = $ownDigiriskElements + $inheritedAndShared[$bucket]['digiriskElements'];
                    self::setListsVisibility($odfHandler, ['show' . ucfirst($bucket) . 'Risks' => array_filter($moreParam['riskByRiskAssessmentLevels'])]);
                    for ($i = 4; $i >= 1; $i--) {
                        $moreParam['segmentName'] = $bucket . 'Risks' . $i;
                        static::setRiskByRiskAssessmentLevelsSegment($odfHandler, $outputLangs, $moreParam);
                    }
                }
            }

            $moreParam['riskSigns'] = $loadRiskSignInfos['riskSigns'];
            static::setRiskSignsSegment($odfHandler, $outputLangs, $moreParam);

            $digiriskElement         = $moreParam['object'] instanceof DigiriskElement ? $moreParam['object'] : null;
            $moreParam['evaluators'] = empty($moreParam['nameAllEvaluators']) ? Evaluator::getDocumentEvaluators($loadEvaluatorInfos['evaluators'], $digiriskElement) : $loadEvaluatorInfos['evaluators'];
            static::setEvaluatorsSegment($odfHandler, $outputLangs, $moreParam);

            $moreParam['accidents'] = $loadAccidentInfos['accidents'];
            static::setAccidentsSegment($odfHandler, $outputLangs, $moreParam);

            $moreParam['tickets'] = $loadTicketInfos['tickets'];
            $this->setTicketsSegment($odfHandler, $outputLangs, $moreParam);

            self::setListsVisibility($odfHandler, [
                'showRiskSigns'  => $moreParam['riskSigns'],
                'showEvaluators' => $moreParam['evaluators'],
                'showAccidents'  => $moreParam['accidents'],
                'showTickets'    => $moreParam['tickets'],
            ]);

            static::setPictoLegendSegment($odfHandler, $outputLangs, $moreParam);
        } catch (OdfException $e) {
            $this->error = $e->getMessage();
            dol_syslog($this->error, LOG_WARNING);
            return -1;
        }

        return 0;
    }

    /**
     * Function to build a document on disk
     *
     * @param  SaturneDocuments $objectDocument  Object source to build document
     * @param  Translate        $outputLangs     Lang object to use for output
     * @param  string           $srcTemplatePath Full path of source filename for generator using a template file
     * @param  int              $hideDetails     Do not show line details
     * @param  int              $hideDesc        Do not show desc
     * @param  int              $hideRef         Do not show ref
     * @param  array            $moreParam       More param (Object/user/etc)
     * @return int                               1 if OK, <=0 if KO
     * @throws Exception
     */
    public function write_file(SaturneDocuments $objectDocument, Translate $outputLangs, string $srcTemplatePath, int $hideDetails = 0, int $hideDesc = 0, int $hideRef = 0, array $moreParam = []): int
    {
        if (!isset($moreParam['tmparray'])) {
            $moreParam['tmparray'] = [];
        }
        $moreParam['objectDocument']   = $objectDocument;
        $moreParam['hideTemplateName'] = 1;

        // The document language only knows the module keys when it is the user language itself:
        // a language picked at generation is a fresh Translate, and every module key came out raw
        $outputLangs->loadLangs(['main', 'other', 'digiriskdolibarr@digiriskdolibarr']);

        return parent::write_file($objectDocument, $outputLangs, $srcTemplatePath, $hideDetails, $hideDesc, $hideRef, $moreParam);
    }
}
