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
 * \file    core/modules/digiriskdolibarr/digiriskdocuments/riskassessmentdocument/doc_riskassessmentdocument_odt.modules.php
 * \ingroup digiriskdolibarr
 * \brief   File of class to build ODT documents for risk assessment document
 */

require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/images.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/company.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/doc.lib.php';
require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';
require_once DOL_DOCUMENT_ROOT . '/ticket/class/ticket.class.php';
require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';

// Load DigiriskDolibarr libraries
require_once __DIR__ . '/../../../../../class/digiriskelement.class.php';
require_once __DIR__ . '/../../../../../class/evaluator.class.php';
require_once __DIR__ . '/../../../../../class/riskanalysis/risk.class.php';
require_once __DIR__ . '/../../../../../class/riskanalysis/riskassessment.class.php';
require_once __DIR__ . '/../../../../../class/riskanalysis/risksign.class.php';
require_once __DIR__ . '/../modules_digiriskdolibarrdocument.php';

/**
 * Class to build documents using ODF templates generator
 */
class doc_riskassessmentdocument_odt extends ModeleODTDigiriskDolibarrDocument
{
    /**
     * @var string Document type
     */
    public string $document_type = 'riskassessmentdocument';

    /**
     * Constructor
     *
     * @param DoliDB $db Database handler
     */
    public function __construct(DoliDB $db)
    {
        parent::__construct($db, $this->module, $this->document_type);
    }

    /**
     * Load risk assessment document infos
     *
     * @param array $moreParam More param (filter)
     *
     * @throws Exception
     */
    public function loadRiskAssessmentDocumentInfos(array $moreParam): array
    {
        $array = [];

        $risk = new Risk($this->db);

        $array['dangerCategories'] = Risk::getDangerCategories();
        $array['dangerSubCategories'] = Risk::getDangerSubCategories();

        $riskArray = $risk->loadRiskInfos($moreParam);

        $array['current']['risks']                         = $riskArray['current']['risks'];
        $array['current']['riskByRiskAssessmentCotations'] = $riskArray['current']['riskByRiskAssessmentCotations'];
        $array['current']['riskByCategories']              = $riskArray['current']['riskByCategories'];
        $array['current']['riskBySubCategories']           = $riskArray['current']['riskBySubCategories'];
        $array['current']['psychosocialRisksByGPUT']       = $riskArray['current']['psychosocialRisksByGPUT'];
        $array['current']['riskByRiskAssessmentLevels']    = $riskArray['current']['riskByRiskAssessmentLevels'];
        $array['shared']['risks']                          = $riskArray['shared']['risks'];
        $array['shared']['riskByCategories']               = $riskArray['shared']['riskByCategories'];
        $array['shared']['riskBySubCategories']            = $riskArray['shared']['riskBySubCategories'];
        $array['shared']['psychosocialRisksByGPUT']        = $riskArray['shared']['psychosocialRisksByGPUT'];
        $array['shared']['riskByRiskAssessmentCotations']  = $riskArray['shared']['riskByRiskAssessmentCotations'];
        $array['shared']['riskByRiskAssessmentLevels']     = $riskArray['shared']['riskByRiskAssessmentLevels'];
        $array['current']['totalRisks']                    = $riskArray['current']['totalRisks'];
        $array['shared']['totalRisks']                     = $riskArray['shared']['totalRisks'];
        $array['current']['riskTasks']                     = $riskArray['current']['riskTasks'];
        $array['shared']['riskTasks']                      = $riskArray['shared']['riskTasks'] ?? [];
        $array['shared']['projectEntities']                = $riskArray['shared']['projectEntities'] ?? [];
        $array['riskByEntities']                           = $riskArray['riskByEntities'];

        return $array;
    }

    /**
     * Set digirisk elements segment
     *
     * @param Odf       $odfHandler  Object builder odf library
     * @param Translate $outputLangs Lang object to use for output
     * @param array     $moreParam   More param (segmentName, digiriskElements)
     *
     * @throws OdfException
     * @throws Exception
     */
    private static function setDigiriskElementsSegment(Odf $odfHandler, Translate $outputLangs, array $moreParam): void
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
            $digiriskElements = $moreParam['digiriskElements'];
            if (empty($digiriskElements)) {
                $tmpArray['digiriskElementLabel']            = '';
                $tmpArray['digiriskElementExposure_nocheck'] = '';

                static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
                $odfHandler->mergeSegment($listLines);
                return;
            }

            // Exposure groups belong to the current entity: none for the shared elements (#5837)
            $exposureGroups = $moreParam['exposureGroups'] ?? [];
            $exposureShares = $moreParam['exposureShares'] ?? [];

            foreach ($digiriskElements as $digiriskElement) {
                $depthHyphens                     = str_repeat('&nbsp;', 8 * $digiriskElement['depth']);
                $tmpArray['digiriskElementLabel'] = $depthHyphens . 'S' . $digiriskElement['object']->entity . ' - ' . $digiriskElement['object']->ref . ' - ' . $digiriskElement['object']->label;

                // Exposed headcount on its own line under the label, nothing for a GP/UT without exposure group
                $exposureLine = digiriskdolibarr_exposuregroup_element_line((int) $digiriskElement['object']->id, $exposureGroups, $exposureShares, $outputLangs);

                $tmpArray['digiriskElementExposure_nocheck'] = $exposureLine === '' ? '' : "\n" . $depthHyphens . $exposureLine;

                static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
            }
            $odfHandler->mergeSegment($listLines);
        }
    }

    /**
     * Set risk by risk assessment cotations segment
     *
     * @param Odf       $odfHandler  Object builder odf library
     * @param Translate $outputLangs Lang object to use for output
     * @param array     $moreParam   More param (segmentName, digiriskElements, riskByRiskAssessmentCotations)
     *
     * @throws OdfException
     * @throws Exception
     */
    private static function setRiskByRiskAssessmentCotationsSegment(Odf $odfHandler, Translate $outputLangs, array $moreParam): void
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
            $digiriskElements               = $moreParam['digiriskElements'];
            $riskByRiskAssessmentCotations  = $moreParam['riskByRiskAssessmentCotations'];
            $riskAssessmentCotationTypes    = [1 => 'RiskAssessmentGrey', 2 => 'RiskAssessmentOrange', 3 => 'RiskAssessmentRed', 4 => 'RiskAssessmentBlack'];
            if (empty($digiriskElements) || empty($riskByRiskAssessmentCotations)) {
                $tmpArray['digiriskElementLabel']         = '';
                $tmpArray['description']                  = '';
                $tmpArray['totalRiskAssessmentCotations'] = '';
                foreach ($riskAssessmentCotationTypes as $riskAssessmentCotationType) {
                    $tmpArray['nb' . $riskAssessmentCotationType] = '';
                }

                static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
                $odfHandler->mergeSegment($listLines);
                return;
            }

            uasort($riskByRiskAssessmentCotations, function ($a, $b) {
                return $b['totalRiskAssessmentCotations'] <=> $a['totalRiskAssessmentCotations'];
            });

            // Order digirisk elements by risk assessment
            $orderedDigiriskElements = [];
            $digiriskElementIds      = array_keys($riskByRiskAssessmentCotations);
            foreach ($digiriskElementIds as $digiriskElementId) {
                if (isset($digiriskElements[$digiriskElementId])) {
                    $orderedDigiriskElements[$digiriskElementId] = $digiriskElements[$digiriskElementId];
                }
            }

            foreach ($orderedDigiriskElements as $orderedDigiriskElementId => $orderedDigiriskElement) {
                $tmpArray['digiriskElementLabel']         = 'S' . $orderedDigiriskElement['object']->entity . ' - ' . $orderedDigiriskElement['object']->ref . ' - ' . $orderedDigiriskElement['object']->label;
                // The description is filled with the WYSIWYG editor and the ODT library only keeps
                // inline tags: closing block tags become spaces so paragraphs and list items are
                // not glued together in the document.
                $tmpArray['description']                  = str_replace(['</p>', '</li>'], ' ', $orderedDigiriskElement['object']->description);
                $tmpArray['totalRiskAssessmentCotations'] = $riskByRiskAssessmentCotations[$orderedDigiriskElementId]['totalRiskAssessmentCotations'] ?: 0;
                foreach ($riskAssessmentCotationTypes as $i => $riskAssessmentCotationType) {
                    $tmpArray['nb' . $riskAssessmentCotationType] = $riskByRiskAssessmentCotations[$orderedDigiriskElementId][$i] ?? 0;
                }

                static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
            }
            $odfHandler->mergeSegment($listLines);
        }
    }

    /**
     * Set risk by categories segment
     *
     * @param Odf       $odfHandler  Object builder odf library
     * @param Translate $outputLangs Lang object to use for output
     * @param array     $moreParam   More param (segmentName, dangerCategories, riskByCategories)
     *
     * @throws OdfException
     * @throws Exception
     */
    private static function setRiskByCategoriesSegment(Odf $odfHandler, Translate $outputLangs, array $moreParam): void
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
            $entityTag        = $moreParam['entity'] == 'current' ? 'C' : 'S';
            $dangerCategories = $moreParam['dangerCategories'];
            $riskByCategories = $moreParam['riskByCategories'];
            $totalRisks       = $moreParam['totalRisks'];

            $riskAssessmentCotationTypes             = [1 => 'RiskAssessmentGrey', 2 => 'RiskAssessmentOrange', 3 => 'RiskAssessmentRed', 4 => 'RiskAssessmentBlack'];
            $totalNbRiskByRiskAssessmentCotationType = [
                'RiskAssessmentGrey'   => ['value' => 0, 'tmpArrayName' => 'TNRBRA_RAG'],
                'RiskAssessmentOrange' => ['value' => 0, 'tmpArrayName' => 'TNRBRA_RAO'],
                'RiskAssessmentRed'    => ['value' => 0, 'tmpArrayName' => 'TNRBRA_RAR'],
                'RiskAssessmentBlack'  => ['value' => 0, 'tmpArrayName' => 'TNRBRA_RAB']
            ];
            if (empty($riskByCategories)) {
                $tmpArray['picto']            = '';
                $tmpArray['riskCategoryName'] = '';
                $tmpArray['percentage']       = '';
                $tmpArray['nbRiskByCategory'] = '';
                foreach ($riskAssessmentCotationTypes as $riskAssessmentCotationType) {
                    $tmpArray['nb' . $riskAssessmentCotationType] = '';
                }

                static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
                $odfHandler->mergeSegment($listLines);

                $tmpArray[$entityTag . 'TPBC']  = '';
                $tmpArray[$entityTag . 'TNRBC'] = '';
                foreach ($riskAssessmentCotationTypes as $riskAssessmentCotationType) {
                    $tmpArray[$entityTag . $totalNbRiskByRiskAssessmentCotationType[$riskAssessmentCotationType]['tmpArrayName']] = '';
                }

                static::setTmpArrayVars($tmpArray, $odfHandler, $outputLangs, false);
                return;
            }

            $totalPercentageByCategory = 0;
            $totalNbRiskByCategory     = 0;
            foreach ($dangerCategories as $dangerCategory) {
                if ($dangerCategory['position'] == 17) {
                    continue;
                }
                $tmpArray['picto']            = dol_buildpath('/digiriskdolibarr/img/categorieDangers/' . $dangerCategory['thumbnail_name'] . '.png', 0);
                $tmpArray['riskCategoryName'] = $dangerCategory['name'];

                $nbRiskByCategory = 0;
                foreach ($riskAssessmentCotationTypes as $i => $riskAssessmentCotationType) {
                    if (isset($riskByCategories[$dangerCategory['position']][$i])) {
                        $nbRiskByCategory += $riskByCategories[$dangerCategory['position']][$i];
                    }

                    $nbRiskByRiskAssessmentCotationType                                             = $riskByCategories[$dangerCategory['position']][$i] ?? 0;
                    $totalNbRiskByRiskAssessmentCotationType[$riskAssessmentCotationType]['value'] += $nbRiskByRiskAssessmentCotationType;
                    $tmpArray['nb' . $riskAssessmentCotationType]                                   = $riskByCategories[$dangerCategory['position']][$i] ?? 0;
                }

                $percentageByCategory       = ($nbRiskByCategory > 0) ? round(($nbRiskByCategory / $totalRisks) * 100, 1) : 0;
                $totalPercentageByCategory += $percentageByCategory;
                $tmpArray['percentage']     = $percentageByCategory > 0 ? $percentageByCategory . ' %' : '0 %';

                $totalNbRiskByCategory       += $nbRiskByCategory;
                $tmpArray['nbRiskByCategory'] = $nbRiskByCategory ?: 0;

                static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
            }
            $odfHandler->mergeSegment($listLines);

            $tmpArray[$entityTag . 'TPBC']  = $totalPercentageByCategory > 0 ? round($totalPercentageByCategory) . ' %' : '0 %'; // Total percentage by category
            $tmpArray[$entityTag . 'TNRBC'] = $totalNbRiskByCategory ?: 0;                                                            // Total number by category

            foreach ($riskAssessmentCotationTypes as $riskAssessmentCotationType) {
                $tmpArray[$entityTag . $totalNbRiskByRiskAssessmentCotationType[$riskAssessmentCotationType]['tmpArrayName']] = $totalNbRiskByRiskAssessmentCotationType[$riskAssessmentCotationType]['value'] ?: 0; // Total number by cotation type
            }

            // Drop the segment-only picto left by the loop above: at document level it would register the
            // last category image a second time and duplicate its entry in the ODT manifest (invalid ODF)
            unset($tmpArray['picto']);

            static::setTmpArrayVars($tmpArray, $odfHandler, $outputLangs, false);
        }
    }

    /**
     * Set psychosocial risk by categories segment
     *
     * @param Odf       $odfHandler  Object builder odf library
     * @param Translate $outputLangs Lang object to use for output
     * @param array     $moreParam   More param (segmentName, dangerCategories, dangerSubCategories, riskBySubCategories, totalRisks)
     *
     * @throws OdfException
     * @throws Exception
     */
    private static function setPsychosocialRiskByCategoriesSegment(Odf $odfHandler, Translate $outputLangs, array $moreParam): void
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
            $entityTag           = $moreParam['entity'] == 'current' ? 'C' : 'S';
            $dangerCategories    = $moreParam['dangerCategories'];
            $dangerSubCategories = $moreParam['dangerSubCategories'];
            $riskBySubCategories = $moreParam['riskBySubCategories'];
            $totalRisks          = $moreParam['totalRisks'];

            $riskAssessmentCotationTypes             = [1 => 'RiskAssessmentGrey', 2 => 'RiskAssessmentOrange', 3 => 'RiskAssessmentRed', 4 => 'RiskAssessmentBlack'];
            $totalNbRiskByRiskAssessmentCotationType = [
                'RiskAssessmentGrey'   => ['value' => 0, 'tmpArrayName' => 'TNPRBRA_RAG'],
                'RiskAssessmentOrange' => ['value' => 0, 'tmpArrayName' => 'TNPRBRA_RAO'],
                'RiskAssessmentRed'    => ['value' => 0, 'tmpArrayName' => 'TNPRBRA_RAR'],
                'RiskAssessmentBlack'  => ['value' => 0, 'tmpArrayName' => 'TNPRBRA_RAB']
            ];
            if (empty($riskBySubCategories)) {
                $tmpArray['picto']            = '';
                $tmpArray['riskCategoryName'] = '';
                $tmpArray['percentage']       = '';
                $tmpArray['nbRiskByCategory'] = '';
                foreach ($riskAssessmentCotationTypes as $riskAssessmentCotationType) {
                    $tmpArray['nb' . $riskAssessmentCotationType] = '';
                }

                static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
                $odfHandler->mergeSegment($listLines);

                $tmpArray[$entityTag . 'TPPRBC']  = '';
                $tmpArray[$entityTag . 'TNPRBC'] = '';

                foreach ($riskAssessmentCotationTypes as $riskAssessmentCotationType) {
                    $tmpArray[$entityTag . $totalNbRiskByRiskAssessmentCotationType[$riskAssessmentCotationType]['tmpArrayName']] = '';
                }

                static::setTmpArrayVars($tmpArray, $odfHandler, $outputLangs, false);
                return;
            }

            $totalPercentageByCategory = 0;
            $totalNbRiskByCategory     = 0;
            foreach ($dangerCategories as $dangerCategory) {
                if ($dangerCategory['position'] != Risk::PSYCHOSOCIAL_CATEGORY_POSITION) {
                    continue;
                }

                $psychosocialLines = $dangerSubCategories[$dangerCategory['position']];
                // A psychosocial risk filed without any factor is counted nowhere else: the category
                // table skips the psychosocial category and this one only knows its factors - issue #4724
                if (!empty($riskBySubCategories[Risk::SUB_CATEGORY_NOT_SPECIFIED])) {
                    $psychosocialLines[] = [
                        'name'     => $outputLangs->transnoentities('PsychosocialRiskWithoutFactor'),
                        'position' => Risk::SUB_CATEGORY_NOT_SPECIFIED
                    ];
                }

                foreach ($psychosocialLines as $dangerSubCategory) {
                    $tmpArray['picto']            = dol_buildpath('/digiriskdolibarr/img/categorieDangers/' . $dangerCategory['thumbnail_name'] . '.png', 0);
                    $tmpArray['riskCategoryName'] = $dangerSubCategory['name'];

                    $nbRiskByCategory = 0;
                    foreach ($riskAssessmentCotationTypes as $i => $riskAssessmentCotationType) {
                        if (isset($riskBySubCategories[$dangerSubCategory['position']][$i])) {
                            $nbRiskByCategory += $riskBySubCategories[$dangerSubCategory['position']][$i];
                        }

                        $nbRiskByRiskAssessmentCotationType                                             = $riskBySubCategories[$dangerSubCategory['position']][$i] ?? 0;
                        $totalNbRiskByRiskAssessmentCotationType[$riskAssessmentCotationType]['value'] += $nbRiskByRiskAssessmentCotationType;
                        $tmpArray['nb' . $riskAssessmentCotationType]                                   = $riskBySubCategories[$dangerSubCategory['position']][$i] ?? 0;
                    }
                    $percentageByCategory       = ($nbRiskByCategory > 0) ? round(($nbRiskByCategory / $totalRisks) * 100, 1) : 0;
                    $totalPercentageByCategory += $percentageByCategory;
                    $tmpArray['percentage']     = $percentageByCategory > 0 ? $percentageByCategory . ' %' : '0 %';

                    $totalNbRiskByCategory       += $nbRiskByCategory;
                    $tmpArray['nbRiskByCategory'] = $nbRiskByCategory ?: 0;

                    static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
                }
            }
            $odfHandler->mergeSegment($listLines);

            $tmpArray[$entityTag . 'TPPRBC']  = $totalPercentageByCategory > 0 ? round($totalPercentageByCategory) . ' %' : '0 %'; // Total percentage by category
            $tmpArray[$entityTag . 'TNPRBC'] = $totalNbRiskByCategory ?: 0;                                                            // Total number by category

            foreach ($riskAssessmentCotationTypes as $riskAssessmentCotationType) {
                $tmpArray[$entityTag . $totalNbRiskByRiskAssessmentCotationType[$riskAssessmentCotationType]['tmpArrayName']] = $totalNbRiskByRiskAssessmentCotationType[$riskAssessmentCotationType]['value'] ?: 0; // Total number by cotation type
            }

            // Drop the segment-only picto left by the loop above: at document level it would register the
            // last category image a second time and duplicate its entry in the ODT manifest (invalid ODF)
            unset($tmpArray['picto']);

            static::setTmpArrayVars($tmpArray, $odfHandler, $outputLangs, false);
        }
    }

    /**
     * Set psychosocial risk by GP/UT segment
     *
     * @param Odf       $odfHandler  Object builder odf library
     * @param Translate $outputLangs Lang object to use for output
     * @param array     $moreParam   More param (segmentName, psychosocialRisksByGPUT, digiriskElements)
     *
     * @throws OdfException
     * @throws Exception
     */
    private static function setPsychosocialRiskByGPUTSegment(Odf $odfHandler, Translate $outputLangs, array $moreParam): void
    {
        global $db;
        $foundTagForLines = 1;
        try {
            $listLines = $odfHandler->setSegment($moreParam['segmentName']);
        } catch (OdfExceptionSegmentNotFound $e) {
            $foundTagForLines = 0;
            $listLines        = '';
            dol_syslog($e->getMessage());
        }

        if ($foundTagForLines) {
            $digiriskElement = new DigiriskElement($db);
            $risk            = new Risk($db);

            $psychosocialRisksByGPUT = $moreParam['psychosocialRisksByGPUT'];
            $dangerSubCategories     = $risk->getDangerSubCategories()[Risk::PSYCHOSOCIAL_CATEGORY_POSITION] ?? [];

            $scaleTagBySubCategory = [];
            foreach ($dangerSubCategories as $dangerSubCategory) {
                $subCategoryName = $risk->getDangerSubCategoryName(Risk::PSYCHOSOCIAL_CATEGORY_POSITION, $dangerSubCategory['position']);
                $scaleTagBySubCategory[$dangerSubCategory['position']] = lcfirst($subCategoryName) . 'Scale';
            }

            // An element is only evaluated on some of the sub-categories: without this reset the
            // columns it leaves untouched keep the values of the previous line - issue #4724
            $emptyLine = array_fill_keys($scaleTagBySubCategory, '-');

            $nbPsychosocialRiskDigiriskElements = 0;

            if (is_array($psychosocialRisksByGPUT) && !empty($psychosocialRisksByGPUT)) {
                foreach ($psychosocialRisksByGPUT as $digiriskElementId => $psychosocialRiskByGPUT) {
                    if ($digiriskElement->fetch($digiriskElementId) <= 0) {
                        continue;
                    }

                    $tmpArray                         = $emptyLine;
                    $tmpArray['digiriskElementLabel'] = 'S' . $digiriskElement->entity . ' - ' . $digiriskElement->ref . ' - ' . $digiriskElement->label;

                    // The column holds one date for the whole line, so the most recent assessment of the
                    // element is the only one that describes it, not the last sub-category met by the loop
                    $lastElementAssessmentDate = null;
                    if (is_array($psychosocialRiskByGPUT) && !empty($psychosocialRiskByGPUT)) {
                        foreach ($psychosocialRiskByGPUT as $subCategoryPosition => $riskAssessments) {
                            if (!isset($scaleTagBySubCategory[$subCategoryPosition]) || !is_array($riskAssessments) || empty($riskAssessments)) {
                                continue;
                            }

                            $lastRiskAssessmentCotation = null;
                            $lastRiskAssessmentDate     = null;
                            foreach ($riskAssessments as $date => $riskAssessmentCotation) {
                                if (is_null($lastRiskAssessmentCotation) || $date > $lastRiskAssessmentDate) {
                                    $lastRiskAssessmentDate     = $date;
                                    $lastRiskAssessmentCotation = $riskAssessmentCotation;
                                }
                            }

                            $tmpArray[$scaleTagBySubCategory[$subCategoryPosition]] = $risk->getDangerSubCategoryScaleLabel($lastRiskAssessmentCotation, $outputLangs);

                            if ($lastRiskAssessmentDate > $lastElementAssessmentDate) {
                                $lastElementAssessmentDate = $lastRiskAssessmentDate;
                            }
                        }
                    }

                    $tmpArray['riskAssessmentDate'] = dol_print_date($lastElementAssessmentDate, 'dayhour', $outputLangs);

                    static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
                    $nbPsychosocialRiskDigiriskElements++;
                }
            }
            $odfHandler->mergeSegment($listLines);

            // The sentence introducing the table announces both counts, left as empty tags in the template
            $tmpArray = [
                'nbDigiriskElements'                 => count($moreParam['digiriskElements'] ?? []),
                'nbPsychosocialRiskDigiriskElements' => $nbPsychosocialRiskDigiriskElements
            ];

            static::setTmpArrayVars($tmpArray, $odfHandler, $outputLangs, false);
        }
    }

    /**
     * Set psychosocial cotation by GP/UT segment
     *
     * The psychosocial tab of the public risk overview, in the document: one line per groupment and work
     * unit, the level of each factor and the average of the rated ones, on 4. A groupment takes the
     * average of its assessed work units.
     *
     * A level is a chip in the colour of the psychosocial scale (green to dark red), drawn by the character styles
     * "RPS niveau 1" to "RPS niveau 4" of the template, "RPS NC" when there is no rating. They are
     * named styles, which LibreOffice keeps when the template is saved again, unlike its automatic ones
     *
     * @param Odf       $odfHandler  Object builder odf library
     * @param Translate $outputLangs Lang object to use for output
     * @param array     $moreParam   More param (segmentName)
     *
     * @throws OdfException
     * @throws Exception
     */
    private static function setPsychosocialCotationByGPUTSegment(Odf $odfHandler, Translate $outputLangs, array $moreParam): void
    {
        global $db;

        try {
            $listLines = $odfHandler->setSegment($moreParam['segmentName']);
        } catch (OdfExceptionSegmentNotFound $e) {
            // A template without the table: the assessments are not even read
            dol_syslog($e->getMessage());
            return;
        }

        require_once __DIR__ . '/../../../../../lib/digiriskdolibarr_riskoverview.lib.php';

        $digiriskElement           = new DigiriskElement($db);
        $activeDigiriskElementList = $digiriskElement->getActiveDigiriskElements();
        if (!is_array($activeDigiriskElementList)) {
            $activeDigiriskElementList = [];
        }

        // Psychosocial scope and assessments of the work units, as read by the public risk overview: the
        // template fills these two
        $rpsLines         = [];
        $rpsSubCategories = [];
        require __DIR__ . '/../../../../tpl/riskanalysis/risk/digiriskdolibarr_rps_scope_data.tpl.php';

        $factorColumns = digiriskRiskOverviewFactorColumns($rpsSubCategories, $outputLangs);

        // The value goes into the document as it is: odtphp decodes entities before writing it, so it
        // must not hold any, the level or NC never does
        $chip = function (array $cell) use ($outputLangs): string {
            if ($cell['value'] === null) {
                $style = 'RPS_20_NC';
                $text  = $outputLangs->transnoentities('RiskOverviewNotConcerned');
            } else {
                $style = 'RPS_20_niveau_20_' . (int) $cell['scale'];
                $text  = digiriskRiskOverviewFormatLevel((float) $cell['value'], $outputLangs);
            }
            return '<text:span text:style-name="' . $style . '">' . "\u{00A0}" . $text . "\u{00A0}" . '</text:span>';
        };

        foreach (digiriskRiskOverviewRows($db, $activeDigiriskElementList, $rpsLines, $rpsSubCategories) as $overviewRow) {
            $factorNumber = 1;
            foreach ($factorColumns as $factorColumn) {
                $listLines->setVars('psychosocialFactor' . $factorNumber++, $chip(digiriskRiskOverviewCell($overviewRow, 'rps', $factorColumn['position'], $factorColumns)), false, 'UTF-8');
            }
            $listLines->setVars('psychosocialAverage', $chip(digiriskRiskOverviewCell($overviewRow, 'rps', -1, $factorColumns)), false, 'UTF-8');

            $tmpArray = ['digiriskElementLabel' => str_repeat('&nbsp;', 4 * $overviewRow['depth']) . $overviewRow['ref'] . ' - ' . $overviewRow['label']];
            static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
        }
        $odfHandler->mergeSegment($listLines);

        // Header of the table: the name of each factor
        $tmpArray     = [];
        $factorNumber = 1;
        foreach ($factorColumns as $factorColumn) {
            $tmpArray['psychosocialFactorName' . $factorNumber++] = $factorColumn['name'];
        }

        static::setTmpArrayVars($tmpArray, $odfHandler, $outputLangs, false);
    }

    /**
     * Set psychosocial questionnaire segment
     *
     * The method of the questionnaires answered by the employees (#5324), then one line per work unit of a session
     * that got answers: job category, session, number of answers, period, average and status. The average is a
     * chip in the colour of the psychosocial scale, as in the cotation table.
     *
     * @param Odf       $odfHandler  Object builder odf library
     * @param Translate $outputLangs Lang object to use for output
     * @param array     $moreParam   More param (segmentName)
     *
     * @throws OdfException
     * @throws Exception
     */
    private static function setPsychosocialQuestionnaireSegment(Odf $odfHandler, Translate $outputLangs, array $moreParam): void
    {
        global $db;

        try {
            $listLines = $odfHandler->setSegment($moreParam['segmentName']);
        } catch (OdfExceptionSegmentNotFound $e) {
            // A template without the table: the questionnaires are not even read
            dol_syslog($e->getMessage());
            return;
        }

        require_once __DIR__ . '/../../../../../lib/digiriskdolibarr_riskoverview.lib.php';
        require_once __DIR__ . '/../../../../../lib/digiriskdolibarr_rpsquestionnaire.lib.php';

        $questionnaireRows = digiriskRpsQuestionnaireDocumentRows($db, $outputLangs);
        $answersCount      = 0;
        foreach ($questionnaireRows as $questionnaireRow) {
            // The value goes into the document as it is ('' and not false: odtphp types $encode as a string)
            $chip = '-';
            if ($questionnaireRow['average'] !== null) {
                $chip = '<text:span text:style-name="RPS_20_niveau_20_' . (int) $questionnaireRow['band'] . '">' . "\u{00A0}" . digiriskRiskOverviewFormatLevel((float) $questionnaireRow['average'], $outputLangs) . "\u{00A0}" . '</text:span>';
            }
            $listLines->setVars('questionnaireAverage', $chip, '', 'UTF-8');

            $tmpArray = [
                'questionnaireElement' => $questionnaireRow['element'],
                'questionnaireGroup'   => $questionnaireRow['group'],
                'questionnaireSession' => $questionnaireRow['session'],
                'questionnaireAnswers' => $questionnaireRow['answers'],
                'questionnairePeriod'  => $questionnaireRow['period'],
                'questionnaireStatus'  => $questionnaireRow['status'],
            ];
            static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);

            $answersCount += (int) $questionnaireRow['count'];
        }
        $odfHandler->mergeSegment($listLines);

        $tmpArray = [
            'psychosocialQuestionnaireMethod'  => $outputLangs->transnoentities('DigiriskDuRpsQuestionnaireMethod'),
            'psychosocialQuestionnaireSummary' => empty($questionnaireRows) ? $outputLangs->transnoentities('DigiriskDuRpsQuestionnaireNone') : $outputLangs->transnoentities('DigiriskDuRpsQuestionnaireSummary', (string) count(array_unique(array_column($questionnaireRows, 'element'))), (string) $answersCount),
        ];
        static::setTmpArrayVars($tmpArray, $odfHandler, $outputLangs, false);
    }

    /**
     * Set risk by entities segment
     *
     * @param Odf       $odfHandler  Object builder odf library
     * @param Translate $outputLangs Lang object to use for output
     * @param array     $moreParam   More param (segmentName, entities, riskByCategories)
     *
     * @throws OdfException
     * @throws Exception
     */
    private function setRiskByEntitiesSegment(Odf $odfHandler, Translate $outputLangs, array $moreParam): void
    {
        $foundTagForLines = 1;
        try {
            $listLines = $odfHandler->setSegment('RiskByEntities');
        } catch (OdfExceptionSegmentNotFound $e) {
            // We may arrive here if tags for lines not present into template
            $foundTagForLines = 0;
            $listLines        = '';
            dol_syslog($e->getMessage());
        }

        if ($foundTagForLines) {
            $riskByEntities              = $moreParam['riskByEntities'];
            $nbEvaluatorByEntities       = $moreParam['nbEvaluatorByEntities'];
            $riskAssessmentCotationTypes = [1 => 'RiskAssessmentGrey', 2 => 'RiskAssessmentOrange', 3 => 'RiskAssessmentRed', 4 => 'RiskAssessmentBlack'];
            if (empty($riskByEntities)) {
                $tmpArray['companyName']         = '';
                $tmpArray['siret']               = '';
                $tmpArray['nbEmployeesInvolved'] = '';
                $tmpArray['nbTotalRisks']        = '';
                foreach ($riskAssessmentCotationTypes as $riskAssessmentCotationType) {
                    $tmpArray['nb' . $riskAssessmentCotationType] = '';
                }

                static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
                $odfHandler->mergeSegment($listLines);
                return;
            }

            foreach ($riskByEntities as $entity => $riskByEntity) {
                $tmpArray['companyName']         = dolibarr_get_const($this->db, 'MAIN_INFO_SOCIETE_NOM', $entity);
                $tmpArray['siret']               = dolibarr_get_const($this->db, 'MAIN_INFO_SIRET', $entity);
                $tmpArray['nbEmployeesInvolved'] = $nbEvaluatorByEntities[$entity] ?? 0;
                $tmpArray['nbTotalRisks']        = $riskByEntity['nbTotalRisks'] ?? 0;
                foreach ($riskAssessmentCotationTypes as $i => $riskAssessmentCotationType) {
                    $tmpArray['nb' . $riskAssessmentCotationType] = $riskByEntity[$i] ?? 0;
                }

                static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
            }
            $odfHandler->mergeSegment($listLines);
        }
    }

    /**
     * Set risk assessment document by entity
     *
     * @param Odf       $odfHandler                      Object builder odf library
     * @param Translate $outputLangs                     Lang object to use for output
     * @param array     $moreParam                       More param (objectDocument, entity (current/shared))
     * @param array     $loadRiskAssessmentDocumentInfos Load risk assessment document infos (currentDigiriskElements, sharedDigiriskElements, riskByRiskAssessmentCotations, dangerCategories, riskByCategories)
     *
     * @throws OdfException
     * @throws Exception
     */
    private static function setRiskAssessmentDocumentByEntity(Odf $odfHandler, Translate $outputLangs, array $moreParam, array $loadRiskAssessmentDocumentInfos): void
    {
        $moreParam['segmentName'] = $moreParam['entity'] . 'DigiriskElements';
        static::setDigiriskElementsSegment($odfHandler, $outputLangs, $moreParam);

        $moreParam['riskByRiskAssessmentCotations'] = $loadRiskAssessmentDocumentInfos[$moreParam['entity']]['riskByRiskAssessmentCotations'];

        $moreParam['segmentName'] = $moreParam['entity'] . 'RiskByRiskAssessmentCotations';
        static::setRiskByRiskAssessmentCotationsSegment($odfHandler, $outputLangs, $moreParam);

        $moreParam['dangerCategories']    = $loadRiskAssessmentDocumentInfos['dangerCategories'];
        $moreParam['dangerSubCategories'] = $loadRiskAssessmentDocumentInfos['dangerSubCategories'];
        $moreParam['riskByCategories']    = $loadRiskAssessmentDocumentInfos[$moreParam['entity']]['riskByCategories'];
        $moreParam['riskBySubCategories'] = $loadRiskAssessmentDocumentInfos[$moreParam['entity']]['riskBySubCategories'];
        $moreParam['psychosocialRisksByGPUT'] = $loadRiskAssessmentDocumentInfos[$moreParam['entity']]['psychosocialRisksByGPUT'];
        $moreParam['totalRisks']          = $loadRiskAssessmentDocumentInfos[$moreParam['entity']]['totalRisks'];
        $moreParam['segmentName'] = $moreParam['entity'] . 'RiskByCategories';
        static::setRiskByCategoriesSegment($odfHandler, $outputLangs, $moreParam);

        $moreParam['segmentName'] = $moreParam['entity'] . 'PsychosocialRiskByCategories';
        static::setPsychosocialRiskByCategoriesSegment($odfHandler, $outputLangs, $moreParam);

        $moreParam['segmentName'] = $moreParam['entity'] . 'PsychosocialRiskByGPUT';
        static::setPsychosocialRiskByGPUTSegment($odfHandler, $outputLangs, $moreParam);

        $moreParam['riskTasks'] = $loadRiskAssessmentDocumentInfos[$moreParam['entity']]['riskTasks'];
        if ($moreParam['entity'] == 'shared') {
            $moreParam['projectEntities'] = $loadRiskAssessmentDocumentInfos[$moreParam['entity']]['projectEntities'];
        }
        $moreParam['riskByRiskAssessmentLevels'] = $loadRiskAssessmentDocumentInfos[$moreParam['entity']]['riskByRiskAssessmentLevels'];
        for ($i = 4; $i >= 1; $i--) {
            $moreParam['segmentName'] = $moreParam['entity'] . 'Risks' . $i;
            static::setRiskByRiskAssessmentLevelsSegment($odfHandler, $outputLangs, $moreParam);
        }
    }

    /**
     * Keep the shared digirisk elements carrying a risk shared with the current entity, and their parents
     *
     * @param  array $sharedDigiriskElements Flat shared digirisk elements (element ID => ['object' => DigiriskElement, 'depth' => int])
     * @param  array $sharedRisks            Risks of the other entities linked to a digirisk element of the current entity
     * @return array                         Filtered flat digirisk elements, in their original order
     */
    private static function filterSharedDigiriskElements(array $sharedDigiriskElements, array $sharedRisks): array
    {
        if (empty($sharedDigiriskElements) || empty($sharedRisks)) {
            return [];
        }

        $sharedDigiriskElementIDs = [];
        foreach ($sharedRisks as $sharedRisk) {
            // Parents are kept too, otherwise the shared organisation is printed with holes in its tree
            $digiriskElementID = $sharedRisk->fk_element;
            while ($digiriskElementID > 0 && isset($sharedDigiriskElements[$digiriskElementID]) && !isset($sharedDigiriskElementIDs[$digiriskElementID])) {
                $sharedDigiriskElementIDs[$digiriskElementID] = $digiriskElementID;
                $digiriskElementID                            = $sharedDigiriskElements[$digiriskElementID]['object']->fk_parent;
            }
        }

        return array_intersect_key($sharedDigiriskElements, $sharedDigiriskElementIDs);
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
            require_once __DIR__ . '/../../../../../lib/digiriskdolibarr_ticket.lib.php';
            require_once __DIR__ . '/../../../../../lib/digiriskdolibarr_exposuregroup.lib.php';

            $digiriskElement = new DigiriskElement($this->db);

            $loadRiskAssessmentDocumentInfos = $this->loadRiskAssessmentDocumentInfos($moreParam);
            $loadEvaluatorInfos              = Evaluator::loadEvaluatorInfos();
            $loadDigiriskElementInfos        = $digiriskElement->loadDigiriskElementInfos($moreParam);
            $loadTicketInfos                 = load_ticket_infos($moreParam);

            $moreParam['entity']           = 'current';
            $moreParam['digiriskElements'] = $loadDigiriskElementInfos[$moreParam['entity']]['digiriskElements'];
            // Exposed headcount of each GP/UT in the organisation, read once for the whole document (#5837)
            $moreParam['exposureGroups'] = digiriskdolibarr_exposuregroup_fetch_all($this->db);
            $moreParam['exposureShares'] = empty($moreParam['exposureGroups']) ? [] : digiriskdolibarr_exposuregroup_fetch_shares($this->db);
            static::setRiskAssessmentDocumentByEntity($odfHandler, $outputLangs, $moreParam, $loadRiskAssessmentDocumentInfos);
            unset($moreParam['exposureGroups'], $moreParam['exposureShares']);

            // The psychosocial scope belongs to the entity: no table for the shared elements
            $moreParam['segmentName'] = 'currentPsychosocialCotationByGPUT';
            self::setPsychosocialCotationByGPUTSegment($odfHandler, $outputLangs, $moreParam);

            // The questionnaires answered by the employees (#5324): the method, then the work units they assessed
            $moreParam['segmentName'] = 'psychosocialQuestionnaires';
            self::setPsychosocialQuestionnaireSegment($odfHandler, $outputLangs, $moreParam);

            if (!empty($moreParam['tmparray']['showSharedRisk_nocheck'])) {
                $moreParam['entity']           = 'shared';
                // Sharing digirisk elements between entities makes every element of the other entities visible, only those carrying a shared risk belong to this document
                $moreParam['digiriskElements'] = static::filterSharedDigiriskElements($loadDigiriskElementInfos[$moreParam['entity']]['digiriskElements'], $loadRiskAssessmentDocumentInfos[$moreParam['entity']]['risks']);
                static::setRiskAssessmentDocumentByEntity($odfHandler, $outputLangs, $moreParam, $loadRiskAssessmentDocumentInfos);
            }

            $moreParam['nbEvaluatorByEntities'] = $loadEvaluatorInfos['nbEvaluatorByEntities'];
            $moreParam['riskByEntities']        = $loadRiskAssessmentDocumentInfos['riskByEntities'];
            $this->setRiskByEntitiesSegment($odfHandler, $outputLangs, $moreParam);

            $moreParam['tickets'] = $loadTicketInfos['tickets'];
            static::setTicketsSegment($odfHandler, $outputLangs, $moreParam);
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
        global $conf, $mysoc;

        $fileArray = dol_dir_list($conf->digiriskdolibarr->multidir_output[$conf->entity] . '/' . $objectDocument->element . '/siteplans', 'files', 0, '', '(\.odt|\.zip)', 'date', 'asc', 1);
        if (is_array($fileArray) && !empty($fileArray)) {
            $sitePlans                    = array_shift($fileArray);
            $thumb_name                   = saturne_get_thumb_name($sitePlans['name']);
            $tmpArray['photo_site_plans'] = $sitePlans['path'] . '/thumbs/' . $thumb_name;
        } else {
            $noPhoto                      = '/public/theme/common/nophoto.png';
            $tmpArray['photo_site_plans'] = DOL_DOCUMENT_ROOT . $noPhoto;
        }

        $arraySoc                             = $this->get_substitutionarray_mysoc($mysoc, $outputLangs);
        $tmpArray['mycompany_photo_fullsize'] = $arraySoc['mycompany_logo'];

        $objectDocument->DigiriskFillJSON();

        $previousObjectDocumentElement = $objectDocument->element;
        $objectDocument->element       = $objectDocument->element . '@digiriskdolibarr';
        complete_substitutions_array($tmpArray, $outputLangs, $objectDocument);
        $objectDocument->element = $previousObjectDocumentElement;

        $tmpArray['showSharedRisk_nocheck'] = false;
        if (getDolGlobalInt('DIGIRISKDOLIBARR_SHOW_SHARED_RISKS')) {
            $tmpArray['showSharedRisk_nocheck'] = true;
        }

        $moreParam['tmparray'] = $tmpArray;

        return parent::write_file($objectDocument, $outputLangs, $srcTemplatePath, $hideDetails, $hideDesc, $hideRef, $moreParam);
    }
}
