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
 * \file    core/modules/digiriskdolibarr/digiriskdolibarrdocuments/modules_digiriskdolibarrelementpdfdocument.php
 * \ingroup digiriskdolibarr
 * \brief   Classe parente du document unique d'un groupement ou d'une unite de travail, en PDF A4 portrait.
 *
 *          Le DU-A4-PORTRAIT de l'entite, ramene a un element pour etre remis a ceux qu'il concerne : ses risques, son
 *          plan d'actions, ses registres et son detail RPS. Celui d'un groupement porte aussi tout ce qui est en dessous
 *          de lui, comme le detail des RPS (#6167). Les risques herites et partages suivent les reglages des documents,
 *          comme sur les fiches ODT. Ce qui ne vaut que pour l'entite entiere - la fiche du DU, le plan du site, la
 *          repartition des groupes d'exposition, la periode d'audit - n'y est pas.
 */

// Load DigiriskDolibarr libraries
require_once __DIR__ . '/riskassessmentdocument/pdf_riskassessmentdocumentpdf.modules.php';

/**
 * Classe parente du document unique d'un element.
 */
abstract class ModelePDFDigiriskDolibarrElementDu extends pdf_riskassessmentdocumentpdf
{
    /**
     * @var DigiriskElement|null Element imprime
     */
    protected ?DigiriskElement $element = null;

    /**
     * @var array Sections imprimees : numero dans ce document => cle du titre
     */
    protected array $printedSections = [];

    /**
     * @var array Numero dans ce document de chaque section du DU de l'entite, pour celles qui s'impriment
     */
    protected array $sectionNumbers = [];

    /**
     * @var int Le tableau des risques par GP/UT ne s'imprime qu'a partir de deux lignes
     */
    protected int $unitTableMinRows = 2;

    /**
     * Constructor.
     *
     * @param DoliDB $db Database handler
     */
    public function __construct($db)
    {
        global $langs;

        parent::__construct($db);

        $this->name        = $this->document_type . 'pdf';
        $this->description = $langs->trans('DigiriskElementDuPDFDescription');

        $this->showTaskDoneConst = 'DIGIRISKDOLIBARR_' . dol_strtoupper($this->document_type) . '_SHOW_TASK_DONE';
    }

    /**
     * Ecrit le document sur disque.
     *
     * @param  SaturneDocuments $objectDocument  Document source
     * @param  Translate        $outputLangs     Lang object
     * @param  string           $srcTemplatePath Inutilise, ce modele porte sa mise en page
     * @param  int              $hideDetails     Non utilise
     * @param  int              $hideDesc        Non utilise
     * @param  int              $hideRef         Non utilise
     * @param  array            $moreParam       Object/user/etc
     * @return int                               1 si OK, <= 0 si KO
     * @throws Exception
     */
    public function write_file($objectDocument, $outputLangs, $srcTemplatePath = '', $hideDetails = 0, $hideDesc = 0, $hideRef = 0, $moreParam = []): int
    {
        global $action, $hookmanager, $langs, $mysoc;

        $moreParam = self::getMoreParam($objectDocument, $moreParam);
        $object    = $moreParam['object'];

        $outputLangs->loadLangs(['main', 'companies', 'projects', 'other', 'ticket', 'digiriskdolibarr@digiriskdolibarr']);

        $moreParam['hideTemplateName'] = 1;
        $moreParam['documentName']     = $outputLangs->transnoentities('DigiriskDuFileName') . '_';

        $file = $this->buildDocumentFilename($objectDocument, $outputLangs, $object, $moreParam);
        if (!is_string($file) || empty($file)) {
            $this->error = $langs->transnoentities('ErrorFileNameCanNotBeBuilt');
            return -1;
        }

        $hookmanager->initHooks(['pdfgeneration']);
        $parameters = ['file' => $file, 'object' => $object, 'outputlangs' => $outputLangs];
        $hookmanager->executeHooks('beforePDFCreation', $parameters, $object, $action);

        require_once __DIR__ . '/../../../../lib/digiriskdolibarr_ticket.lib.php';

        $this->element      = $object;
        $this->sectionPages = [];

        $stats                 = $this->loadDigiriskStatistics($moreParam);
        $stats['levelOf']      = $this->levelByRisk($stats);
        $stats['tickets']      = $this->scopeTickets($this->loadTickets($moreParam), $stats['scopeElements']);
        $stats['ticketPeriod'] = digiriskdolibarr_ticket_period_label($moreParam, $outputLangs);
        $stats['rpsDetail']    = $this->loadElementPsychosocialDetail((int) $object->id, $outputLangs);
        $stats['description']  = $this->elementDescription($object);
        $stats['headcount']    = $this->headcountLines($object, $outputLangs);

        $this->numberSections($stats);

        $title = $outputLangs->transnoentities('DigiriskCseCoverTitle') . ' - ' . $object->ref . ' - ' . $object->label;
        $size  = pdf_getPDFFontSize($outputLangs);
        $pdf   = $this->openPdf($object, $outputLangs, $title);

        $this->footerText = $outputLangs->transnoentities('DigiriskCseCoverTitle') . ' - ' . $object->ref . ' - ' . $mysoc->name;

        $this->cover($pdf, $object, $outputLangs, $size, $stats, []);

        $this->sectionElement($pdf, $outputLangs, $size, $stats);
        if (isset($this->sectionNumbers[2])) {
            $this->sectionOrganisation($pdf, $outputLangs, $size, array_merge($stats, ['elements' => $stats['scopeElements']]));
        }
        $this->sectionDashboards($pdf, $outputLangs, $size, $stats);
        $this->sectionRisks($pdf, $outputLangs, $size, $stats);
        $this->sectionRegisters($pdf, $outputLangs, $size, $stats);
        $this->sectionPsychosocialDetail($pdf, $outputLangs, $size, $stats);

        $this->coverSummary($pdf, $outputLangs, $size);
        $this->_pagefooter($pdf, $object, $outputLangs, $size);

        try {
            $pdf->Output($file, 'F');
        } catch (Exception $exception) {
            $this->error = $exception->getMessage();
            dol_syslog($this->error, LOG_ERR);
            return -1;
        }
        dolChmod($file);

        $this->result = ['fullpath' => $file];

        return 1;
    }

    /**
     * Sections imprimees, numerotees a la suite : le document d'une unite de travail n'a pas d'organisation, et une
     * section sans donnee ne laisse pas de trou dans la numerotation.
     *
     * @param  array $stats Chiffres de l'element
     * @return void
     */
    protected function numberSections(array $stats)
    {
        $printed = [
            1 => dol_strlen($stats['description']) > 0 || dol_strlen($stats['headcount']) > 0 || !empty($stats['evaluators']),
            2 => $this->element->element_type == 'groupment' && count($stats['scopeElements']) > 1,
            3 => !empty($stats['totalRisks']),
            4 => !empty($stats['totalRisks']),
            // Les mesures fortes chaleurs valent pour toute l'entreprise : elles sont dans le DU de l'entite (#4465)
            5 => false,
            6 => !empty($stats['tickets']),
            7 => !empty($stats['rpsDetail'])
        ];

        $keys    = parent::sections();
        $keys[1] = $this->element->element_type == 'groupment' ? 'DigiriskElementDuSectionGroupment' : 'DigiriskElementDuSectionWorkUnit';

        $this->printedSections = [];
        $this->sectionNumbers  = [];
        foreach ($keys as $duNumber => $key) {
            if (!empty($printed[$duNumber])) {
                $number                          = count($this->printedSections) + 1;
                $this->printedSections[$number]  = $key;
                $this->sectionNumbers[$duNumber] = $number;
            }
        }
    }

    /**
     * Les sections du document : cle du titre, dans l'ordre du sommaire.
     *
     * @return array Sections imprimees, numerotees a partir de 1
     */
    protected function sections(): array
    {
        return $this->printedSections;
    }

    /**
     * Ouvre une section, sous son numero dans ce document.
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  int       $number      Numero de la section dans le DU de l'entite
     * @param  Translate $outputLangs Lang object
     * @param  float     $size        Taille de police
     * @param  bool      $newPage     Toujours ouvrir une nouvelle page
     * @return void
     */
    protected function section($pdf, int $number, Translate $outputLangs, float $size, bool $newPage = false)
    {
        parent::section($pdf, $this->sectionNumbers[$number] ?? $number, $outputLangs, $size, $newPage);
    }

    /**
     * Chiffres de l'element : ceux du DU de l'entite, sur sa branche.
     *
     * @param  array $moreParam More param (object/user/tmparray)
     * @return array            Chiffres de pdf_riskassessmentdocumentpdf, plus scopeElements (la branche, profondeurs
     *                          ramenees a l'element) et evaluators
     * @throws Exception
     */
    protected function loadDigiriskStatistics(array $moreParam): array
    {
        require_once __DIR__ . '/../../../../class/digiriskelement.class.php';
        require_once __DIR__ . '/../../../../class/evaluator.class.php';
        require_once __DIR__ . '/../../../../class/riskanalysis/risk.class.php';

        $object          = $moreParam['object'];
        $risk            = new Risk($this->db);
        $digiriskElement = new DigiriskElement($this->db);

        // La branche de l'element, profondeurs ramenees a la sienne : l'organisation part de lui. Un element hors de
        // l'arborescence active (archive) imprime le sien seul
        $scope      = [];
        $branch     = $this->elementBranch((int) $object->id, $digiriskElement->fetchDigiriskElementFlat(0, [], 'current'));
        $startDepth = (int) (reset($branch)['depth'] ?? 0);
        foreach ($branch as $id => $element) {
            $scope[(int) $id] = ['object' => $element['object'], 'depth' => (int) $element['depth'] - $startDepth];
        }
        if (empty($scope)) {
            $scope[(int) $object->id] = ['object' => $object, 'depth' => 0];
        }
        $scopeIds = implode(',', array_keys($scope));

        // L'element passe dans object : loadRiskInfos() y ajoute ses risques herites et partages, selon les reglages
        $moreParam['filter'] = ' AND t.fk_element IN (' . $scopeIds . ')';
        $riskInfos           = $risk->loadRiskInfos($moreParam);

        $risks   = $riskInfos['current']['risks'] ?? [];
        $riskIds = [];
        foreach ($risks as $riskLine) {
            $riskIds[(int) $riskLine->id] = true;
        }

        // Les GP/UT des risques herites et partages nomment leur ligne, sans entrer dans l'organisation ni dans les compteurs
        $elements = $scope + ($riskInfos['inheritedDigiriskElements'] ?? []) + ($riskInfos['sharedDigiriskElements'] ?? []);

        $evaluators = Evaluator::loadEvaluatorInfos(['filterEvaluator' => ' AND t.fk_parent IN (' . $scopeIds . ')'])['evaluators'] ?? [];
        uasort($evaluators, function ($first, $second) {
            return (int) $second->assignment_date <=> (int) $first->assignment_date;
        });

        $stats = [
            'risks'         => $risks,
            'riskLevels'    => $riskInfos['current']['riskByRiskAssessmentLevels'] ?? [],
            // loadRiskInfos() lit les actions de toute l'entite : seules celles des risques imprimes comptent ici
            'riskTasks'     => array_intersect_key($riskInfos['current']['riskTasks'] ?? [], $riskIds),
            'totalRisks'    => (int) ($riskInfos['current']['totalRisks'] ?? 0),
            'elements'      => $elements,
            'scopeElements' => $scope,
            // Ceux que le document nomme : les referents d'abord, ou eux seuls selon le reglage - issue #4353. Puis ceux
            // des GP au-dessus, selon le reglage : ils ne comptent pas dans les evaluateurs de l'element - issue #3510
            'evaluators'    => Evaluator::getDocumentEvaluators($evaluators, $object),
            'nbEvaluators'  => count($evaluators),
            'levelCounts'   => [1 => 0, 2 => 0, 3 => 0, 4 => 0],
            'auditStart'    => 0,
            'auditEnd'      => 0
        ];

        // Ce qui est en dessous de l'element : il ne se compte pas lui-meme
        $stats = array_merge($stats, $this->countElementTypes(array_diff_key($scope, [(int) $object->id => true])));

        foreach (array_keys($stats['levelCounts']) as $level) {
            $stats['levelCounts'][$level] = count($stats['riskLevels'][$level] ?? []);
        }

        $stats['byCategory']   = $this->countRisksByCategory($stats['risks']);
        $stats['byElement']    = $this->groupRisksByElement($stats['risks']);
        $stats['actionPlan']   = $this->summarizeActionPlan($stats['riskTasks']);
        $stats['rpsByElement'] = $riskInfos['current']['psychosocialRisksByGPUT'] ?? [];
        $stats['rpsByFactor']  = $riskInfos['current']['riskBySubCategories'] ?? [];

        return $stats;
    }

    /**
     * Registres declares sur l'element ou en dessous de lui. Un registre peut porter plusieurs GP/UT : il suffit que
     * l'un d'eux soit dans la branche.
     *
     * @param  array $tickets Registres de l'entite, sur la periode
     * @param  array $scope   Branche de l'element, par identifiant
     * @return array          Registres de la branche
     */
    protected function scopeTickets(array $tickets, array $scope): array
    {
        return array_filter($tickets, function ($ticket) use ($scope) {
            foreach (digiriskdolibarr_ticket_service_ids($ticket) as $elementId) {
                if (isset($scope[(int) $elementId])) {
                    return true;
                }
            }
            return false;
        });
    }

    /**
     * Lignes des questionnaires RPS de la branche de l'element.
     *
     * @param  Translate $outputLangs Lang object
     * @return array                  Lignes de digiriskRpsQuestionnaireDocumentRows()
     */
    protected function psychosocialQuestionnaireRows(Translate $outputLangs): array
    {
        $scope = $this->elementBranch((int) $this->element->id, (new DigiriskElement($this->db))->fetchDigiriskElementFlat(0, [], 'current'));
        $scope = $scope ?: [(int) $this->element->id => true];

        return array_values(array_filter(parent::psychosocialQuestionnaireRows($outputLangs), function ($row) use ($scope) {
            return isset($scope[(int) ($row['elementId'] ?? 0)]);
        }));
    }

    /**
     * Description de l'element en texte : les retours a la ligne gardes, les balises retirees.
     *
     * @param  DigiriskElement $object Groupement ou unite de travail
     * @return string                  Description, vide s'il n'y en a pas
     */
    protected function elementDescription($object): string
    {
        $description = preg_replace('/<br\s*\/?>|<\/p>/i', "\n", (string) $object->description);

        return trim(html_entity_decode(strip_tags((string) $description), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * Groupements au-dessus de l'element, du plus haut au plus proche.
     *
     * @param  DigiriskElement $object Groupement ou unite de travail
     * @return array                   « Ref - libelle » de chacun ; vide pour un element a la racine
     * @throws Exception
     */
    protected function elementParents($object): array
    {
        $digiriskElement = new DigiriskElement($this->db);
        $elements        = $digiriskElement->getActiveDigiriskElements('current');
        if (!is_array($elements)) {
            return [];
        }

        $parents  = [];
        $parentId = (int) $object->fk_parent;
        // Un identifiant deja vu signale une boucle dans fk_parent : s'arreter plutot que tourner
        while ($parentId > 0 && isset($elements[$parentId]) && !isset($parents[$parentId])) {
            $parents[$parentId] = $elements[$parentId]->ref . ' - ' . $elements[$parentId]->label;
            $parentId           = (int) $elements[$parentId]->fk_parent;
        }

        return array_reverse(array_values($parents));
    }

    /**
     * Couverture : bandeau au nom de l'element, rattachement et evaluateurs, chiffres cles.
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  object    $object      Groupement ou unite de travail
     * @param  Translate $outputLangs Lang object
     * @param  float     $size        Taille de police
     * @param  array     $stats       Chiffres de l'element
     * @param  array     $header      Inutilise : la fiche du DU vaut pour l'entite
     * @return void
     * @throws Exception
     */
    protected function cover($pdf, $object, Translate $outputLangs, float $size, array $stats, array $header)
    {
        global $mysoc;

        $width       = $this->contentWidth($pdf);
        $white       = [255, 255, 255];
        $light       = $this->tint($this->accent, 0.62);
        $isGroupment = $object->element_type == 'groupment';

        $this->coverBand($pdf, $object);

        $this->kicker($pdf, $this->marge_gauche, 44, $width, $outputLangs->transnoentities('DigiriskGuideKicker'), $size + 1.5, $light);

        // Le libelle d'un element peut etre long : deux lignes au plus
        $pdf->SetFont('', 'B', $size + 18);
        $pdf->SetTextColor($white[0], $white[1], $white[2]);
        $pdf->MultiCell($width, 9.5, $this->fitLines($pdf, (string) $object->label, $width, 2), 0, 'L', false, 1, $this->marge_gauche, 51);

        $y = $pdf->GetY() + 3;
        $pdf->SetFillColor($white[0], $white[1], $white[2]);
        $pdf->RoundedRect($this->marge_gauche, $y, 26, 1.6, 0.8, '1111', 'F');

        $pdf->SetFont('', 'B', $size + 5);
        $pdf->SetXY($this->marge_gauche, $y + 6);
        $pdf->Cell($width, 9, $object->ref . '  -  ' . $outputLangs->transnoentities($isGroupment ? 'Groupment' : 'WorkUnit'), 0, 1, 'L');

        $pdf->SetFont('', '', $size);
        $pdf->SetTextColor($light[0], $light[1], $light[2]);
        $pdf->SetX($this->marge_gauche);
        $pdf->Cell($width, 6, $mysoc->name . '  -  ' . $outputLangs->transnoentities('DigiriskSynthesisGeneratedAt') . ' ' . dol_print_date(dol_now(), 'dayhour', 'tzuser', $outputLangs), 0, 1, 'L');

        // Ou se trouve l'element, et qui l'a evalue
        $evaluatorNames = [];
        foreach ($stats['evaluators'] as $evaluator) {
            $evaluatorNames[] = trim($evaluator->userFirstName . ' ' . dol_strtoupper((string) $evaluator->userLastName)) . (!empty($evaluator->is_referent) ? ' - ' . $outputLangs->transnoentities('Referent') : '');
        }
        if (count($evaluatorNames) > 5) {
            $more           = count($evaluatorNames) - 4;
            $evaluatorNames = array_slice($evaluatorNames, 0, 4);
            $evaluatorNames[] = $outputLangs->transnoentities('DigiriskElementDuMoreEvaluators', (string) $more);
        }

        $pdf->SetY(self::COVER_BAND + 10);
        $this->cardGrid($pdf, [
            ['kicker' => $outputLangs->transnoentities('DigiriskElementDuParents'), 'title' => '', 'lines' => $this->elementParents($object) ?: [$mysoc->name]],
            ['kicker' => $outputLangs->transnoentities('Evaluators'), 'title' => '', 'lines' => $evaluatorNames ?: ['-'], 'color' => $this->accentAlt]
        ], 2, $size);

        // Chiffres cles : un groupement compte ce qui est en dessous de lui, une unite ses evaluateurs
        $doneShare = $stats['actionPlan']['total'] > 0 ? round($stats['actionPlan']['done'] * 100 / $stats['actionPlan']['total']) . ' %' : '-';
        $tiles     = [['value' => (string) $stats['totalRisks'], 'label' => $outputLangs->transnoentities('DigiriskSynthesisRisksAssessed'), 'color' => $this->accent]];
        if ($isGroupment) {
            if ($stats['nbGroupment'] > 0) {
                $tiles[] = ['value' => (string) $stats['nbGroupment'], 'label' => $outputLangs->transnoentities('DigiriskSynthesisGroupmentsCount'), 'color' => $this->accentAlt];
            }
            $tiles[] = ['value' => (string) $stats['nbWorkunit'], 'label' => $outputLangs->transnoentities('DigiriskSynthesisWorkUnitsCount'), 'color' => $this->accentAlt];
        } else {
            $tiles[] = ['value' => (string) $stats['nbEvaluators'], 'label' => $outputLangs->transnoentities('DigiriskElementDuEvaluatorsCount'), 'color' => $this->accentAlt];
        }
        $tiles[] = ['value' => (string) $stats['actionPlan']['total'], 'label' => $outputLangs->transnoentities('DigiriskSynthesisActionsTotal'), 'color' => $this->accent];
        $tiles[] = ['value' => $doneShare, 'label' => $outputLangs->transnoentities('DigiriskSynthesisActionsDoneShare'), 'color' => $this->accent];
        $this->statTileRow($pdf, $tiles, 30, $size);

        $this->coverSummaryY = $pdf->GetY() + 4;

        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetAutoPageBreak(true, self::FOOTER_BAND);
    }

    /**
     * Section 1 : l'element, sa description, son effectif et ses evaluateurs.
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  Translate $outputLangs Lang object
     * @param  float     $size        Taille de police
     * @param  array     $stats       Chiffres de l'element
     * @return void
     */
    protected function sectionElement($pdf, Translate $outputLangs, float $size, array $stats)
    {
        if (!isset($this->sectionNumbers[1])) {
            return;
        }

        $this->section($pdf, 1, $outputLangs, $size, true);

        $cards = [];
        if (dol_strlen($stats['description'])) {
            $cards[] = ['kicker' => $outputLangs->transnoentities('Description'), 'text' => $stats['description'], 'color' => $this->accent];
        }
        if (dol_strlen($stats['headcount'])) {
            $cards[] = ['kicker' => $outputLangs->transnoentities('DigiriskElementDuHeadcount'), 'text' => $stats['headcount'], 'color' => $this->accentAlt];
        }
        if (!empty($cards)) {
            $this->cardGrid($pdf, $cards, 1, $size + 0.5);
        }

        if (empty($stats['evaluators'])) {
            return;
        }

        // Un groupement nomme le GP/UT de chaque evaluateur, une unite aussi des qu'elle en herite d'un groupement
        $inherited = array_filter($stats['evaluators'], static fn ($evaluator): bool => !isset($stats['scopeElements'][(int) $evaluator->fk_parent]));
        $withUnit  = count($stats['scopeElements']) > 1 || !empty($inherited);
        $rows      = [];
        foreach ($stats['evaluators'] as $evaluator) {
            $row = [];
            if ($withUnit) {
                $row[] = $evaluator->digiriskElementRef . ' - ' . $evaluator->digiriskElementLabel;
            }
            $row[]  = ['text' => trim($evaluator->userFirstName . ' ' . dol_strtoupper((string) $evaluator->userLastName)), 'bold' => true];
            $row[]  = $evaluator->getJobLabel($outputLangs);
            $row[]  = ['text' => dol_print_date($evaluator->assignment_date, 'day', 'tzuser', $outputLangs), 'align' => 'C'];
            $row[]  = ['text' => ((int) $evaluator->duration) . ' min', 'align' => 'C'];
            $rows[] = $row;
        }

        $width  = $this->contentWidth($pdf);
        $header = [
            $outputLangs->transnoentities('Evaluator'),
            $outputLangs->transnoentities('PostOrFunction'),
            ['text' => $outputLangs->transnoentities('AssignmentDate'), 'align' => 'C'],
            ['text' => $outputLangs->transnoentities('Duration'), 'align' => 'C']
        ];
        $widths = [$width * 0.34, $width * 0.30, $width * 0.20, $width * 0.16];
        if ($withUnit) {
            array_unshift($header, $outputLangs->transnoentities('DigiriskDuUnit'));
            $widths = [$width * 0.26, $width * 0.24, $width * 0.22, $width * 0.15, $width * 0.13];
        }

        $pdf->Ln(2);
        $this->sectionTitle($pdf, $outputLangs->transnoentities('Evaluators'), $size, 40);
        $this->table($pdf, $header, $rows, $widths, $size - 1);
    }

    /**
     * Carte des tableaux de bord : l'element et les salaries impliques dans son evaluation.
     *
     * @param  Translate $outputLangs Lang object
     * @param  array     $stats       Chiffres de l'element
     * @return array                  Carte de drawCard()
     */
    protected function dashboardCard(Translate $outputLangs, array $stats): array
    {
        return ['kicker' => $outputLangs->transnoentities($this->element->element_type == 'groupment' ? 'Groupment' : 'WorkUnit'), 'title' => $this->element->ref . ' - ' . $this->element->label, 'lines' => [
            $outputLangs->transnoentities('DigiriskDuEmployeesInvolved', (string) $stats['nbEvaluators'])
        ]];
    }

    /**
     * La repartition des groupes d'exposition vaut pour l'entite : elle reste dans son document unique.
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  Translate $outputLangs Lang object
     * @param  float     $size        Taille de police
     * @return void
     */
    protected function exposureGroupSpreadTable($pdf, Translate $outputLangs, float $size)
    {
    }

    /**
     * Derniere section : le detail RPS de l'element et de ceux en dessous, ou celui du groupement qui le couvre.
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  Translate $outputLangs Lang object
     * @param  float     $size        Taille de police
     * @param  array     $stats       Chiffres de l'element
     * @return void
     * @throws Exception
     */
    protected function sectionPsychosocialDetail($pdf, Translate $outputLangs, float $size, array $stats)
    {
        $units = $stats['rpsDetail'] ?? [];
        if (empty($units)) {
            return;
        }

        $this->section($pdf, 7, $outputLangs, $size, true);

        // L'evaluation imprimee n'est pas toujours celle de l'element : le dire avant de la donner
        if ($this->element->element_type == 'workunit' && !isset($units[$this->element->id])) {
            $this->paragraph($pdf, $outputLangs->transnoentities('DigiriskRpsDetailCoveredBy', $this->element->ref, reset($units)['label']), $size);
        }

        foreach ($units as $unit) {
            $this->psychosocialDetailUnit($pdf, $unit, $outputLangs, $size);
        }
    }
}
