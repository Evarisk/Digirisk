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
 * \file    core/modules/digiriskdolibarr/digiriskdolibarrdocuments/modules_digiriskdolibarrrpsdocument.php
 * \ingroup digiriskdolibarr
 * \brief   Classe parente des modeles PDF du detail RPS d'un groupement ou d'une unite de travail - issue #6167.
 *
 *          Le document unique imprime ce detail pour toute l'entite ; ici il sort pour un seul element, a remettre a
 *          ceux qu'il concerne. Le document d'une unite de travail porte sa derniere evaluation, celui d'un groupement
 *          la sienne et celles de tous les elements en dessous. Un element couvert par l'evaluation d'un groupement
 *          (#6146) imprime celle de ce groupement.
 */

// Load DigiriskDolibarr libraries
require_once __DIR__ . '/modules_digiriskdolibarrpdfdocument.php';

/**
 * Classe parente des modeles PDF du detail RPS d'un element.
 */
abstract class ModelePDFDigiriskDolibarrRpsDetail extends ModelePDFDigiriskDolibarrDocument
{
    /**
     * Constructor.
     *
     * @param DoliDB $db Database handler
     */
    public function __construct($db)
    {
        global $langs;

        parent::__construct($db, $this->module, $this->document_type);

        $this->name        = $this->document_type . 'rps';
        $this->description = $langs->trans('DigiriskRpsDetailPDFDescription');

        $this->orientation  = 'P';
        $this->page_largeur = 210;
        $this->page_hauteur = 297;
        $this->format       = [$this->page_largeur, $this->page_hauteur];
        $this->marge_gauche = 14;
        $this->marge_droite = 14;
        $this->marge_haute  = 14;
        $this->marge_basse  = 14;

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
        global $action, $hookmanager, $langs;

        $moreParam = self::getMoreParam($objectDocument, $moreParam);
        $object    = $moreParam['object'];

        $outputLangs->loadLangs(['main', 'projects', 'digiriskdolibarr@digiriskdolibarr']);

        $moreParam['hideTemplateName'] = 1;
        $moreParam['documentName']     = $outputLangs->transnoentities('DigiriskRpsDetailFileName') . '_';

        $file = $this->buildDocumentFilename($objectDocument, $outputLangs, $object, $moreParam);
        if (!is_string($file) || empty($file)) {
            $this->error = $langs->transnoentities('ErrorFileNameCanNotBeBuilt');
            return -1;
        }

        $hookmanager->initHooks(['pdfgeneration']);
        $parameters = ['file' => $file, 'object' => $object, 'outputlangs' => $outputLangs];
        $hookmanager->executeHooks('beforePDFCreation', $parameters, $object, $action);

        $pdf = $this->buildPdf($object, $outputLangs);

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
     * Contenu du document remis par l'interface publique : compose a la demande, sans fichier ni enregistrement, et sans
     * le nom des responsables des actions.
     *
     * @param  DigiriskElement $object      Groupement ou unite de travail
     * @param  Translate       $outputLangs Lang object
     * @return string                       Contenu du PDF
     * @throws Exception
     */
    public function getPublicContent(DigiriskElement $object, Translate $outputLangs): string
    {
        $outputLangs->loadLangs(['main', 'projects', 'digiriskdolibarr@digiriskdolibarr']);

        $this->hideTaskResponsible = true;

        return $this->buildPdf($object, $outputLangs)->Output('', 'S');
    }

    /**
     * Compose le document d'un element.
     *
     * @param  DigiriskElement $object      Groupement ou unite de travail
     * @param  Translate       $outputLangs Lang object
     * @return TCPDF                        PDF handler, document complet
     * @throws Exception
     */
    protected function buildPdf($object, Translate $outputLangs)
    {
        global $mysoc;

        $size  = pdf_getPDFFontSize($outputLangs);
        $title = $outputLangs->transnoentities('DigiriskDuSectionRpsDetail');
        $units = $this->loadElementPsychosocialDetail((int) $object->id, $outputLangs);
        $pdf   = $this->openPdf($object, $outputLangs, $title . ' - ' . $object->ref . ' - ' . $object->label);

        $this->footerText = $title . ' - ' . $object->ref . ' - ' . $mysoc->name;

        $this->documentHeader($pdf, $object, $outputLangs, $size, $title);

        // Un element sans evaluation sort quand meme son document : l'archive du document unique, qui genere la fiche de
        // chaque element avec le modele par defaut, s'arreterait sinon a la premiere unite non evaluee
        if (empty($units)) {
            $this->paragraph($pdf, $outputLangs->transnoentities('DigiriskRpsDetailNone'), $size, 'I', $this->inkMuted);
        }

        // L'evaluation imprimee n'est pas toujours celle de l'element demande : le dire avant de la donner
        if ($object->element_type == 'workunit' && !empty($units) && !isset($units[$object->id])) {
            $this->paragraph($pdf, $outputLangs->transnoentities('DigiriskRpsDetailCoveredBy', $object->ref, reset($units)['label']), $size);
        }

        foreach ($units as $unit) {
            $this->psychosocialDetailUnit($pdf, $unit, $outputLangs, $size);
        }

        $this->_pagefooter($pdf, $object, $outputLangs, $size);

        return $pdf;
    }

    /**
     * En-tete du document : la societe et son logo, le titre, l'element et la date d'edition.
     *
     * @param  TCPDF           $pdf         PDF handler
     * @param  DigiriskElement $object      Groupement ou unite de travail
     * @param  Translate       $outputLangs Lang object
     * @param  float           $size        Taille de police
     * @param  string          $title       Titre du document
     * @return void
     */
    protected function documentHeader($pdf, $object, Translate $outputLangs, float $size, string $title)
    {
        global $mysoc;

        $width = $this->contentWidth($pdf);
        $y     = $this->marge_haute;

        $logo      = $this->companyLogoPath($object);
        $logoWidth = empty($logo) ? 0 : $this->companyLogoSize($logo, 13, 45)[0];
        if ($logoWidth > 0) {
            $this->companyLogo($pdf, $object, $this->marge_gauche + $width - $logoWidth, $y, 13, 45);
        }
        $textWidth = $width - ($logoWidth > 0 ? $logoWidth + 6 : 0);

        $this->kicker($pdf, $this->marge_gauche, $y, $textWidth, (string) $mysoc->name, $size, $this->accent);

        $pdf->SetFont('', 'B', $size + 8);
        $pdf->SetTextColor($this->ink[0], $this->ink[1], $this->ink[2]);
        $pdf->SetXY($this->marge_gauche, $y + 6);
        $pdf->MultiCell($textWidth, 8, $title, 0, 'L');

        $pdf->SetFont('', '', $size);
        $pdf->SetTextColor($this->inkSoft[0], $this->inkSoft[1], $this->inkSoft[2]);
        $pdf->SetX($this->marge_gauche);
        $pdf->MultiCell($textWidth, self::LINE + 0.5, $object->ref . ' - ' . $object->label . '  -  ' . $outputLangs->transnoentities('DigiriskSynthesisGeneratedAt') . ' ' . dol_print_date(dol_now(), 'day', 'tzuser', $outputLangs), 0, 'L');
        $pdf->SetTextColor(0, 0, 0);

        $pdf->SetY(max($pdf->GetY(), $y + 14) + 2);
        $this->hairline($pdf, $pdf->GetY(), 0.4, $this->accent);
        $pdf->SetXY($this->marge_gauche, $pdf->GetY() + 2);
    }

    /**
     * Detail RPS a imprimer pour un element : le sien et celui des elements en dessous, dans l'ordre de l'arborescence.
     * L'evaluation d'un groupement remplace celle des elements qu'elle couvre, et n'est imprimee qu'une fois.
     *
     * @param  int       $elementId   Groupement ou unite de travail
     * @param  Translate $outputLangs Lang object
     * @return array                  Unites de loadPsychosocialDetail(), par identifiant ; vide sans evaluation
     * @throws Exception
     */
    protected function loadElementPsychosocialDetail(int $elementId, Translate $outputLangs): array
    {
        require_once __DIR__ . '/../../../../class/digiriskelement.class.php';

        $digiriskElement = new DigiriskElement($this->db);
        $elements        = $digiriskElement->fetchDigiriskElementFlat(0, [], 'current');
        $detail          = $this->loadPsychosocialDetail($elements, $outputLangs);

        // Groupement qui porte l'evaluation de chaque element couvert
        $coveredBy = [];
        foreach ($detail as $carrierId => $unit) {
            foreach (array_keys($unit['covers']) as $coveredId) {
                $coveredBy[$coveredId] = $carrierId;
            }
        }

        // L'arborescence est a plat, en profondeur : les elements en dessous suivent le leur jusqu'au retour a son niveau
        $units      = [];
        $startDepth = null;
        foreach ($elements as $id => $element) {
            if ($startDepth === null) {
                if ((int) $id !== $elementId) {
                    continue;
                }
                $startDepth = (int) $element['depth'];
            } elseif ((int) $element['depth'] <= $startDepth) {
                break;
            }

            $carrierId = isset($detail[$id]) ? (int) $id : (int) ($coveredBy[$id] ?? 0);
            if ($carrierId > 0) {
                $units[$carrierId] = $detail[$carrierId];
            }
        }

        return $units;
    }
}
