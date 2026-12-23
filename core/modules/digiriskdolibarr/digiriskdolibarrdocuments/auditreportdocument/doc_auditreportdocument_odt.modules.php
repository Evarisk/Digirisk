<?php
/* Copyright (C) 2024-2025 EVARISK <technique@evarisk.com>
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
 * \file    core/modules/digiriskdolibarr/digiriskdolibarrdocuments/auditreportdocument/doc_auditreportdocument_odt.modules.php
 * \ingroup digiriskdolibarr
 * \brief   File of class to build ODT documents for audit report document
 */

// Load DigiriskDolibarr libraries
require_once __DIR__ . '/../modules_digiriskdolibarrdocument.php';

/**
 * Class to build documents using ODF templates generator
 */
class doc_auditreportdocument_odt extends ModeleODTDigiriskDolibarrDocument
{
    /**
     * @var string Document type
     */
    public string $document_type = 'auditreportdocument';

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
        if (!empty($moreParam['dateStart']) && !empty($moreParam['dateEnd'])) {
            $digiriskElement = new DigiriskElement($this->db);

            $loadDigiriskElementInfos = $digiriskElement->loadDigiriskElementInfos($moreParam);

            $moreParam = $this->setDateRangeFilters($moreParam);

            $moreParam['entity']                 = 'current';
            $moreParam['digiriskElements']       = $loadDigiriskElementInfos[$moreParam['entity']]['digiriskElements'];
            $moreParam['digiriskElementChanges'] = $digiriskElement->loadDigiriskElementChanges($moreParam);
        }

        // The report lists what changed over the period, whether the evaluator is a referent or not - issue #4353
        $moreParam['nameAllEvaluators'] = true;

        $result = parent::fillTagsLines($odfHandler, $outputLangs, $moreParam);
        if ($result < 0) {
            return $result;
        }

        try {
            static::setDigiriskElementChangesSegment($odfHandler, $outputLangs, $moreParam);
            self::setDeletedElementsSegment($odfHandler, $outputLangs, $moreParam);
        } catch (OdfException $e) {
            $this->error = $e->getMessage();
            dol_syslog($this->error, LOG_WARNING);
            return -1;
        }

        return $result;
    }

    /**
     * Set digirisk element changes segment
     *
     * Lists the GP/UT added, modified or deleted over the period. The synthesis only ever gave a
     * count, which does not tell the reader which work unit moved, and the deleted ones vanished
     * from the report entirely. The segment only exists in the audit report template, so the
     * method lives here and not in the parent class where its name collided with the risk
     * assessment document one.
     *
     * @param Odf       $odfHandler  Object builder odf library
     * @param Translate $outputLangs Lang object to use for output
     * @param array     $moreParam   More param (digiriskElementChanges)
     *
     * @throws OdfException
     * @throws Exception
     */
    private static function setDigiriskElementChangesSegment(Odf $odfHandler, Translate $outputLangs, array $moreParam): void
    {
        $foundTagForLines = 1;
        try {
            $listLines = $odfHandler->setSegment('digiriskElements');
        } catch (OdfExceptionSegmentNotFound $e) {
            // We may arrive here if tags for lines not present into template
            $foundTagForLines = 0;
            $listLines        = '';
            dol_syslog($e->getMessage());
        }

        if ($foundTagForLines) {
            $digiriskElementChanges = $moreParam['digiriskElementChanges'] ?? [];
            if (empty($digiriskElementChanges)) {
                $tmpArray = [
                    'digiriskElementRefLabel' => ' ',
                    'digiriskElementType'     => ' ',
                    'digiriskElementState'    => $outputLangs->transnoentities('NoDigiriskElementChange'),
                    'digiriskElementDate'     => ' '
                ];

                static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
                $odfHandler->mergeSegment($listLines);
                return;
            }

            foreach ($digiriskElementChanges as $digiriskElementChange) {
                $digiriskElement = $digiriskElementChange['object'];
                $typeKey         = $digiriskElement->element_type == 'groupment' ? 'Groupment' : 'WorkUnit';

                // DigiriskElementModified and DigiriskElementDeleted already name the agenda events, and
                // the first definition of a key wins: the state column read "Suppression d'élément
                // Digirisk" instead of "Supprimé" - issue #4057
                $tmpArray = [
                    'digiriskElementRefLabel' => 'S' . $digiriskElement->entity . ' - ' . $digiriskElement->ref . ' - ' . $digiriskElement->label,
                    'digiriskElementType'     => $outputLangs->transnoentities($typeKey),
                    'digiriskElementState'    => $outputLangs->transnoentities('DigiriskElementChange' . $digiriskElementChange['state']),
                    'digiriskElementDate'     => dol_print_date($digiriskElementChange['date'], 'day', 'tzuser')
                ];

                static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
            }
            $odfHandler->mergeSegment($listLines);
        }
    }

    /**
     * Set deleted elements segment
     *
     * Lists the risks, risk signs, evaluators and accidents deleted over the period, loaded by
     * AuditReportDocument::loadDeletedElements(). The GP/UT keep their own table, where a deleted
     * one already shows - issue #4057
     *
     * @param Odf       $odfHandler  Object builder odf library
     * @param Translate $outputLangs Lang object to use for output
     * @param array     $moreParam   More param (deletedElements)
     *
     * @throws OdfException
     * @throws Exception
     */
    private static function setDeletedElementsSegment(Odf $odfHandler, Translate $outputLangs, array $moreParam): void
    {
        $foundTagForLines = 1;
        try {
            $listLines = $odfHandler->setSegment('deletedElements');
        } catch (OdfExceptionSegmentNotFound $e) {
            // We may arrive here if tags for lines not present into template
            $foundTagForLines = 0;
            $listLines        = '';
            dol_syslog($e->getMessage());
        }

        if ($foundTagForLines) {
            $deletedElements = $moreParam['deletedElements'] ?? [];

            // Each row: the deleted object, its type and the pieces naming it
            $rows = [];
            foreach ($deletedElements['risks'] ?? [] as $risk) {
                $lastCotation = '';
                if (is_numeric($risk->riskAssessmentCotation)) {
                    $lastCotation = $outputLangs->transnoentities('DeletedRiskLastCotation', $risk->getCotationLabel($risk->riskAssessmentCotation, $risk->riskAssessmentMethod));
                }
                $rows[] = [$risk, 'Risk', [$risk->ref, $risk->getDangerCategoryName($risk, $risk->type), $risk->description, $lastCotation]];
            }
            foreach ($deletedElements['riskSigns'] ?? [] as $riskSign) {
                $rows[] = [$riskSign, 'RiskSign', [$riskSign->ref, $riskSign->getRiskSignCategory($riskSign, 'name'), $riskSign->description]];
            }
            foreach ($deletedElements['evaluators'] ?? [] as $evaluator) {
                $rows[] = [$evaluator, 'Evaluator', [$evaluator->ref, trim(dol_strtoupper($evaluator->userLastName ?? '') . ' ' . ($evaluator->userFirstName ?? '')), $evaluator->job]];
            }
            foreach ($deletedElements['accidents'] ?? [] as $accident) {
                $rows[] = [$accident, 'Accident', [$accident->ref, $accident->label]];
            }

            if (empty($rows)) {
                $tmpArray = [
                    'deletedElementRefLabel' => ' ',
                    'deletedElementType'     => ' ',
                    'deletedElementLabel'    => $outputLangs->transnoentities('NoDeletedElement'),
                    'deletedElementDate'     => ' '
                ];

                static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
                $odfHandler->mergeSegment($listLines);
                return;
            }

            foreach ($rows as [$deletedObject, $typeKey, $labelParts]) {
                // getDangerCategoryName() and getRiskSignCategory() answer -1 for an unknown category
                $labelParts = array_filter($labelParts, fn($labelPart) => dol_strlen((string) $labelPart) > 0 && $labelPart !== -1);

                // A space, not an empty string: setTmpArrayVars() prints "N/A" for an empty value
                $digiriskElementRefLabel = ' ';
                if (!empty($deletedObject->digiriskElementRef)) {
                    $digiriskElementRefLabel = 'S' . $deletedObject->digiriskElementEntity . ' - ' . $deletedObject->digiriskElementRef . ' - ' . $deletedObject->digiriskElementLabel;
                }

                $tmpArray = [
                    'deletedElementRefLabel' => $digiriskElementRefLabel,
                    'deletedElementType'     => $outputLangs->transnoentities($typeKey),
                    'deletedElementLabel'    => implode(' - ', $labelParts),
                    'deletedElementDate'     => dol_print_date($deletedObject->tms, 'day', 'tzuser')
                ];

                static::setTmpArrayVars($tmpArray, $listLines, $outputLangs);
            }
            $odfHandler->mergeSegment($listLines);
        }
    }

    /**
     * Add the date range conditions every "added or modified over the period" list relies on
     *
     * Each loader gets its own key because they do not share the same aliases: filterRiskDate
     * also looks at the riskassessment table so a re-evaluated risk shows up, and filterEvaluator
     * carries the dates because the generic filter is dropped before the evaluator segment is
     * built (see ModeleODTDigiriskDolibarrDocument::fillTagsLines) — issue #4459
     *
     * The bounds keep their time: a date alone is read by MySQL as midnight, which dropped the
     * whole end day from the report - issue #6134
     *
     * @param  array $moreParam More param (dateStart, dateEnd)
     * @return array            Same array completed with the filter keys
     */
    protected function setDateRangeFilters(array $moreParam): array
    {
        global $conf;

        $startDate = $this->db->idate($moreParam['dateStart']);
        $endDate   = $this->db->idate($moreParam['dateEnd']);

        $filter       = " AND (t.date_creation BETWEEN '$startDate' AND '$endDate' OR t.tms BETWEEN '$startDate' AND '$endDate')";
        $filterRisk   = " AND (t.date_creation BETWEEN '$startDate' AND '$endDate' OR t.tms BETWEEN '$startDate' AND '$endDate'";
        $filterRisk  .= " OR ra.date_creation BETWEEN '$startDate' AND '$endDate' OR ra.tms BETWEEN '$startDate' AND '$endDate')";
        $filterTicket = " AND (t.datec BETWEEN '$startDate' AND '$endDate' OR t.tms BETWEEN '$startDate' AND '$endDate')";

        $moreParam['filter']          = $filter;
        $moreParam['filterRiskDate']  = $filterRisk;
        $moreParam['filterTicket']    = $filterTicket;
        // The report tells what happened over the period: a register closed meanwhile is part of it (#4344)
        $moreParam['everyTicket']     = true;
        $moreParam['filterEvaluator'] = ' AND t.entity = ' . $conf->entity . $filter;

        return $moreParam;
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
        global $mysoc;

        // Load DigiriskDolibarr libraries
        require_once __DIR__ . '/../../../../../class/digiriskelement.class.php';
        require_once __DIR__ . '/../../../../../class/riskanalysis/risk.class.php';
        require_once __DIR__ . '/../../../../../class/riskanalysis/risksign.class.php';
        require_once __DIR__ . '/../../../../../class/evaluator.class.php';
        require_once __DIR__ . '/../../../../../class/accident.class.php';
        require_once __DIR__ . '/../../../../../lib/digiriskdolibarr_ticket.lib.php';
        require_once __DIR__ . '/../../../../../class/digiriskdolibarrdocuments/auditreportdocument.class.php';

        $digiriskElement = new DigiriskElement($this->db);
        $risk            = new Risk($this->db);
        $accident        = new Accident($this->db);
        $userTmp         = new User($this->db);

        $arraySoc                             = $this->get_substitutionarray_mysoc($mysoc, $outputLangs);
        $tmpArray['mycompany_photo_fullsize'] = $arraySoc['mycompany_logo'];

        $objectDocument->DigiriskFillJSON();

        $previousObjectDocumentElement = $objectDocument->element;
        $objectDocument->element       = $objectDocument->element . '@digiriskdolibarr';
        complete_substitutions_array($tmpArray, $outputLangs, $objectDocument);
        $objectDocument->element = $previousObjectDocumentElement;

        if (!empty($moreParam['dateStart']) && !empty($moreParam['dateEnd'])) {
            $tmpArray['dateAudit'] = dol_print_date($moreParam['dateStart'], 'day') . ' - ' . dol_print_date($moreParam['dateEnd'], 'day');

            $moreParam = $this->setDateRangeFilters($moreParam);
        }

        if (!empty($moreParam['recipient']) && is_array($moreParam['recipient'])) {
            $userRecipient = $moreParam['recipient'];

            $tmpArray['destinataireDUER'] = '';
            $tmpArray['telephone']        = '';
            $tmpArray['portable']         = '';
            foreach ($userRecipient as $recipientId) {
                $userTmp->fetch($recipientId);

                $tmpArray['destinataireDUER'] .= dol_strtoupper($userTmp->lastname) . ' ' . ucfirst($userTmp->firstname) . chr(0x0A);
                $tmpArray['telephone']        .= (dol_strlen($userTmp->office_phone) > 0 ? $userTmp->office_phone : '-') . chr(0x0A);
                $tmpArray['portable']         .= (dol_strlen($userTmp->user_mobile) > 0 ? $userTmp->user_mobile : '-') . chr(0x0A);
            }
        }

        $loadDigiriskElementInfos = $digiriskElement->loadDigiriskElementInfos($moreParam);
        $loadRiskInfos            = $risk->loadRiskInfos($moreParam);
        $loadRiskSignInfos        = RiskSign::loadRiskSignInfos($moreParam);
        $loadEvaluatorInfos       = Evaluator::loadEvaluatorInfos($moreParam);
        $loadAccidentInfos        = $accident->loadAccidentInfos($moreParam);
        $loadTicketInfos          = load_ticket_infos($moreParam);

        $tmpArray['nb_new_or_edit_groupments'] = $loadDigiriskElementInfos['current']['nbGroupment'];
        $tmpArray['nb_new_or_edit_workunits']  = $loadDigiriskElementInfos['current']['nbWorkunit'];
        $tmpArray['nb_new_or_edit_risks']      = count($loadRiskInfos['risks']);
        $tmpArray['nb_new_or_edit_risksigns']  = $loadRiskSignInfos['nbRiskSigns'];
        $tmpArray['nb_new_or_edit_evaluators'] = $loadEvaluatorInfos['nbEvaluators'];
        $tmpArray['nb_new_or_edit_accidents']  = $loadAccidentInfos['nbAccidents'];
        $tmpArray['nb_new_or_edit_tickets']    = $loadTicketInfos['nbTickets'];

        $deletedElements = AuditReportDocument::loadDeletedElements($this->db, $moreParam);

        $tmpArray['nb_deleted_risks']      = count($deletedElements['risks']);
        $tmpArray['nb_deleted_risksigns']  = count($deletedElements['riskSigns']);
        $tmpArray['nb_deleted_evaluators'] = count($deletedElements['evaluators']);
        $tmpArray['nb_deleted_accidents']  = count($deletedElements['accidents']);

        $moreParam['tmparray']        = $tmpArray;
        $moreParam['deletedElements'] = $deletedElements;

        return parent::write_file($objectDocument, $outputLangs, $srcTemplatePath, $hideDetails, $hideDesc, $hideRef, $moreParam);
    }
}
