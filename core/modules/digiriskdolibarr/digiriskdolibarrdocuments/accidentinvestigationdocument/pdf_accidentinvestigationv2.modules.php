<?php
/* Copyright (C) 2025 EVARISK <technique@evarisk.com>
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
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    core/modules/digiriskdolibarr/digiriskdolibarrdocuments/accidentinvestigationdocument/pdf_accidentinvestigationv2.modules.php
 * \ingroup digiriskdolibarr
 * \brief   File of class to generate the V2 of the accident investigation document as a native PDF, proposed next to the
 *          original one. It reads as a story: a sentence says what happened, then a thread links the steps of the
 *          investigation, each one answering a question - what happened, why (the ITAMAMI schema of the card), the
 *          causes, the actions, who signed it.
 */

// Load DigiriskDolibarr libraries
require_once __DIR__ . '/../modules_digiriskdolibarrpdfdocument.php';
require_once __DIR__ . '/../../../../../lib/digiriskdolibarr_accidentinvestigation.lib.php';
require_once __DIR__ . '/../../../../../lib/digiriskdolibarr_action.lib.php';
require_once __DIR__ . '/../../../../../lib/digiriskdolibarr_digiriskstandard.lib.php';

// Load Saturne libraries
dol_include_once('/saturne/class/saturnesignature.class.php');

/**
 * Class to build the V2 of the accident investigation document: the accident and its victim, the circumstances, the ITAMAMI
 * schema, the causality tree, the actions decided and the attendants of the investigation
 */
class pdf_accidentinvestigationv2 extends ModelePDFDigiriskDolibarrDocument
{
    /**
     * @var string Document type
     */
    public string $document_type = 'accidentinvestigationdocument';

    /**
     * Left, in mm, of the header, of the sentence of the accident and of the thread of the steps. The content of a step
     * starts at the left margin, on the right of the thread
     */
    const PAGE_LEFT = 15;

    /**
     * Diameter, in mm, of the dot opening a step on the thread
     */
    const DOT = 9.8;

    /**
     * Air, in mm, above a step
     */
    const STEP_GAP = 6;

    /**
     * Columns of the fields of the accident, and lines a value can take in its column: a longer one is printed under
     * the columns, on the full width
     */
    const FIELD_COLUMNS   = 3;
    const FIELD_MAX_LINES = 6;

    /**
     * Characters of the location printed in the sentence of the accident, a longer one is printed in full in the fields
     */
    const LEAD_LOCATION_LENGTH = 90;

    /**
     * Lines of text kept in a node of the ITAMAMI schema: the schema always fits on one page, a longer text is cut
     * and printed in full under it
     */
    const ITAMAMI_MAX_LINES = 9;

    /**
     * Columns of the signatures, and height, in mm, of the cell of an attendant
     */
    const SIGNATURE_COLUMNS = 3;
    const SIGNATURE_HEIGHT  = 36;

    /**
     * @var array Blue of the document, that of the Evarisk palette
     */
    protected array $accent = [45, 75, 155];

    /**
     * @var array Red of the late actions
     */
    protected array $accentWarn = [201, 53, 43];

    /**
     * @var array Green of the finished actions
     */
    protected array $doneColor = [43, 122, 75];

    /**
     * @var array Ink of the titles and of the values
     */
    protected array $ink = [28, 35, 51];

    /**
     * @var array Ink of the text of the schema
     */
    protected array $inkSoft = [61, 69, 87];

    /**
     * @var array Ink of the labels
     */
    protected array $inkMuted = [89, 98, 122];

    /**
     * @var array Gray of the rules
     */
    protected array $rule = [211, 216, 230];

    /**
     * @var array Lavender of the thread and of the frames, from the Evarisk palette
     */
    protected array $lavender = [183, 181, 219];

    /**
     * @var array Axes of the ITAMAMI schema, as the card draws them: the code of the method and the icon of each axis.
     *            The real activity is the middle of the schema, the four factors are its corners
     */
    protected array $itamamiAxes = [
        'individual'  => ['code' => 'I',  'icon' => 'user'],
        'task'        => ['code' => 'TA', 'icon' => 'clipboard-list'],
        'activity'    => ['code' => '',   'icon' => 'running'],
        'material'    => ['code' => 'MA', 'icon' => 'tools'],
        'environment' => ['code' => 'MI', 'icon' => 'industry'],
    ];

    /**
     * @var array Colors of the axes of the ITAMAMI schema, those of the card (_page-accidentinvestigation.scss)
     */
    protected array $itamamiColors = [
        'individual'  => [13, 138, 255],
        'task'        => [124, 58, 237],
        'activity'    => [38, 60, 92],
        'material'    => [217, 119, 6],
        'environment' => [22, 163, 74],
        'accident'    => [224, 83, 83],
    ];

    /**
     * @var array Gray of the links between the axes of the schema
     */
    protected array $linkColor = [203, 213, 225];

    /**
     * @var array Sections of the actions, by digirisk_action_type: those of the actions tab of the investigation
     */
    protected array $actionSections = [
        1 => 'CurativeActions',
        2 => 'CorrectiveActions',
    ];

    /**
     * @var array Steps drawn on the thread: page and top of their dot, page and bottom of their content
     */
    protected array $steps = [];

    /**
     * @var array Header of the pages: document, ref, accident, logo, size
     */
    protected array $header = [];

    /**
     * @var string|null Sprite of the Font Awesome icons of Dolibarr, read once
     */
    protected ?string $iconSprite = null;

    /**
     * @var array SVG of the icons already drawn, by name and color
     */
    protected array $iconCache = [];

    /**
     * Constructor
     *
     * @param DoliDB $db Database handler
     */
    public function __construct($db)
    {
        global $langs;

        parent::__construct($db, $this->module, $this->document_type);

        $this->name        = 'accidentinvestigationv2';
        $this->description = $langs->trans('AccidentInvestigationV2PDFDescription');
        $this->version     = '1.0.0';

        $this->orientation  = 'P';
        $this->page_largeur = 210;
        $this->page_hauteur = 297;
        $this->format       = [$this->page_largeur, $this->page_hauteur];
        $this->marge_gauche = 31;
        $this->marge_droite = 15;
        $this->marge_haute  = 24;
        $this->marge_basse  = 14;
    }

    /**
     * Write the PDF file to disk
     *
     * @param  SaturneDocuments $objectDocument  Document being generated
     * @param  Translate        $outputLangs     Lang object for output
     * @param  string           $srcTemplatePath Unused, the model is not a template
     * @param  int              $hideDetails     Unused
     * @param  int              $hideDesc        Unused
     * @param  int              $hideRef         Unused
     * @param  array            $moreParam       More parameters, the investigation in 'object'
     * @return int                               1 = OK, < 0 = KO
     */
    public function write_file($objectDocument, $outputLangs, $srcTemplatePath = '', $hideDetails = 0, $hideDesc = 0, $hideRef = 0, $moreParam = []): int
    {
        global $action, $hookmanager, $langs;

        require_once __DIR__ . '/../../../../../class/accident.class.php';
        require_once __DIR__ . '/../../../../../class/digiriskelement.class.php';
        require_once __DIR__ . '/../../../../../class/digiriskstandard.class.php';

        $moreParam = self::getMoreParam($objectDocument, $moreParam);
        $object    = $moreParam['object'];

        // Lastname, Day and Days live in main, the roles of the attendants in the module
        $outputLangs->loadLangs(['main', 'companies', 'projects', 'other', 'digiriskdolibarr@digiriskdolibarr']);

        $moreParam['hideTemplateName'] = 1;

        $object->module = $this->module;
        $file           = $this->buildDocumentFilename($objectDocument, $outputLangs, $object, $moreParam);
        if (!is_string($file) || $file === '') {
            $this->error = $langs->transnoentities('ErrorFileNameCanNotBeBuilt');
            return -1;
        }

        $hookmanager->initHooks(['pdfgeneration']);
        $parameters = ['file' => $file, 'object' => $object, 'outputlangs' => $outputLangs];
        $hookmanager->executeHooks('beforePDFCreation', $parameters, $object, $action);

        return $this->writePdf($object, $outputLangs, $file);
    }

    /**
     * Draw the document and save it
     *
     * @param  AccidentInvestigation $object      Investigation of the document
     * @param  Translate             $outputLangs Lang object for output
     * @param  string                $file        Full path of the file to write
     * @return int                                1 = OK, < 0 = KO
     */
    protected function writePdf($object, Translate $outputLangs, string $file): int
    {
        $size = pdf_getPDFFontSize($outputLangs);
        $data = $this->gatherData($object, $outputLangs);
        $pdf  = $this->openPdf($object, $outputLangs, $outputLangs->transnoentities('AccidentInvestigation') . ' ' . $object->ref);

        // No inner margin in the cells: the texts line up with the frames, the rules and the checkboxes
        $pdf->setCellPaddings(0, 0, 0, 0);

        $this->steps      = [];
        $this->footerText = $outputLangs->transnoentities('AccidentInvestigation') . ' - ' . $object->ref . ' - ' . $outputLangs->transnoentities('AccidentInvestigationDocumentGeneratedAt') . ' ' . dol_print_date(dol_now(), 'dayhour', 'tzuser', $outputLangs);
        $this->header     = [
            'document' => $outputLangs->transnoentities('AccidentInvestigation'),
            'ref'      => (string) $object->ref,
            'accident' => implode(' - ', $this->filled([$data['accidentRef'], $data['accidentLabel']])),
            'logo'     => $this->companyLogoPath($object),
            'size'     => $size - 1,
        ];

        $this->lead($pdf, $outputLangs, $size, $data);
        $this->stepAccident($pdf, $outputLangs, $size, $data);
        $this->stepItamami($pdf, $outputLangs, $size, $data);
        $this->stepCauses($pdf, $outputLangs, $size, $data);
        $this->stepActions($pdf, $outputLangs, $size, $data);
        $this->stepAttendants($pdf, $outputLangs, $size, $data);
        $this->thread($pdf);

        // The header and the footer take the width of the page, the thread included
        $contentLeft        = $this->marge_gauche;
        $this->marge_gauche = self::PAGE_LEFT;
        $this->writeFooter($pdf);
        $this->marge_gauche = $contentLeft;

        try {
            $pdf->Output($file, 'F');
        } catch (Exception $exception) {
            $this->error = $exception->getMessage();
            dol_syslog($this->error, LOG_ERR);
            return -1;
        }
        $this->result = ['fullpath' => $file];

        return 1;
    }

    /**
     * Read everything the document prints, with the same rules as the ODT model
     *
     * @param  AccidentInvestigation $object      Investigation of the document
     * @param  Translate             $outputLangs Lang object for output
     * @return array                              Accident, victim, fields, ITAMAMI axes, causality tree, actions and
     *                                            attendants of the investigation
     */
    protected function gatherData($object, Translate $outputLangs): array
    {
        $accident         = new Accident($this->db);
        $accidentMetadata = new AccidentMetaData($this->db);

        $accident->fetch((int) $object->fk_accident);
        $accidentMetadata->fetch(0, '', 'AND status = 1 AND fk_accident = ' . ((int) $accident->id));

        $accidentDate = !empty($accident->accident_date) ? (int) $accident->accident_date : 0;
        $budget       = get_recursive_task_budget((int) $object->fk_task);

        $data = [
            'accidentRef'   => (string) $accident->ref,
            'accidentLabel' => (string) $accident->label,
            // In the time zone of the user, as the card prints it: the server one put the accident an hour earlier
            'accidentDate'  => $accidentDate > 0 ? dol_print_date($accidentDate, 'dayhour', 'tzuser', $outputLangs) : '',
            'leadDate'      => $this->leadDate($accidentDate, $outputLangs),
            'location'      => $this->accidentLocation($accident),
            'victim'        => '',
            'period'        => '',
            'circumstances' => $this->plainText((string) $object->circumstances),
            'fields'        => [],
            'note'          => $this->plainText((string) $object->note_public),
            'hasTask'       => (int) $object->fk_task > 0,
            'actions'       => [],
            'tags'          => [],
            'budget'        => (float) $budget > 0 ? price($budget, 0, $outputLangs, 1, -1, -1, 'auto') : '',
            'itamami'       => [],
            'itamamiFilled' => false,
            'causalityTree' => (string) $object->getCausalityTreePhotoPath(),
            'attendants'    => [],
        ];

        $hireDate = '';
        $victim   = $accident->getUserVictim();
        if ($victim->id > 0) {
            $data['victim'] = trim(dol_strtoupper((string) $victim->lastname) . ' ' . ucfirst((string) $victim->firstname));
            if ($victim->dateemployment > 0) {
                $days     = (int) round((dol_now() - $victim->dateemployment) / 86400);
                $hireDate = dol_print_date($victim->dateemployment, 'day', 'tzuser', $outputLangs) . ' (' . $days . ' ' . $outputLangs->transnoentities($days <= 1 ? 'Day' : 'Days') . ')';
            }
        }

        $dateStart = !empty($object->date_start) ? dol_print_date($object->date_start, 'day', 'tzuser', $outputLangs) : '';
        $dateEnd   = !empty($object->date_end) ? dol_print_date($object->date_end, 'day', 'tzuser', $outputLangs) : '';
        if ($dateStart !== '' && $dateEnd !== '') {
            $data['period'] = $outputLangs->transnoentities('AccidentInvestigationPdfPeriodRange', $dateStart, $dateEnd);
        } elseif ($dateStart !== '' || $dateEnd !== '') {
            $data['period'] = $outputLangs->transnoentities('AccidentInvestigationPdfPeriod') . ' ' . $dateStart . $dateEnd;
        }

        $data['fields'] = [
            [$outputLangs->transnoentities('AccidentInvestigationPdfPlace'), $this->plainText((string) $accidentMetadata->relative_location)],
            [$outputLangs->transnoentities('AccidentInvestigationPdfHireDate'), $hireDate],
            [$outputLangs->transnoentities('SeniorityInPosition'), (string) $object->seniority_in_position],
            [$outputLangs->transnoentities('VictimSkills'), $this->plainText((string) $object->victim_skills)],
            [$outputLangs->transnoentities('AccidentInvestigationPdfCollective'), $this->plainText((string) $object->collective_equipment)],
            [$outputLangs->transnoentities('AccidentInvestigationPdfIndividual'), $this->plainText((string) $object->individual_equipment)],
        ];
        // The sentence of the accident cuts a long location: in full here
        if (dol_strlen($data['location']) > self::LEAD_LOCATION_LENGTH) {
            array_unshift($data['fields'], [$outputLangs->transnoentities('AccidentLocation'), $data['location']]);
        }

        foreach (array_keys($this->itamamiAxes) as $axis) {
            // Browsers post a textarea with \r\n: TCPDF measures the text on it but drops the line after the \r
            $data['itamami'][$axis] = trim(str_replace(["\r\n", "\r"], "\n", (string) $object->{'itamami_' . $axis}));
            if ($data['itamami'][$axis] !== '') {
                $data['itamamiFilled'] = true;
            }
        }

        // The actions are those of the actions tab: project tasks typed by digirisk_action_type under the task of the
        // investigation, none on a draft (#5894)
        $actionIds = [];
        foreach (array_keys($this->actionSections) as $type) {
            $data['actions'][$type] = digiriskdolibarr_get_actions_by_type($this->db, (int) $object->fk_task, $type);
            foreach ($data['actions'][$type] as $action) {
                $actionIds[] = (int) $action->rowid;
            }
        }
        $data['tags'] = digiriskdolibarr_get_actions_tags($this->db, $actionIds);

        $signatory   = new SaturneSignature($this->db, $this->module, $object->element);
        $signatories = $signatory->fetchSignatories($object->id, $object->element);
        if (is_array($signatories)) {
            foreach ($signatories as $attendant) {
                $isSigned             = (int) $attendant->status === SaturneSignature::STATUS_SIGNED;
                $data['attendants'][] = [
                    'role'      => $outputLangs->transnoentities((string) $attendant->role),
                    'name'      => trim(dol_strtoupper((string) $attendant->lastname) . ' ' . ucfirst((string) $attendant->firstname)),
                    'details'   => implode(' - ', $this->filled([(string) $attendant->job, (string) $attendant->society_name])),
                    'signature' => $isSigned ? $this->signatureImage((string) $attendant->signature) : '',
                    'signedOn'  => ($isSigned && !empty($attendant->signature_date)) ? dol_print_date($attendant->signature_date, 'day', 'tzuser', $outputLangs) : '',
                ];
            }
        }

        return $data;
    }

    /**
     * Texts of a list that are not empty
     *
     * @param  string[] $texts Texts
     * @return string[]        Texts, trimmed, without the empty ones
     */
    protected function filled(array $texts): array
    {
        return array_values(array_filter(array_map('trim', $texts), function (string $text): bool {
            return $text !== '';
        }));
    }

    /**
     * Date of the accident as the sentence of the document says it: "mercredi 28 mai 2025 à 19:08"
     *
     * @param  int       $accidentDate Date of the accident, 0 for none
     * @param  Translate $outputLangs  Lang object for output
     * @return string                  Date, empty for none
     */
    protected function leadDate(int $accidentDate, Translate $outputLangs): string
    {
        if ($accidentDate <= 0) {
            return '';
        }

        // The names of the days and of the months are stored with a capital, which only English and German keep in a
        // sentence
        $day = dol_print_date($accidentDate, '%A', 'tzuser', $outputLangs) . ' ' . dol_print_date($accidentDate, 'daytext', 'tzuser', $outputLangs);
        if (!in_array(substr($outputLangs->defaultlang, 0, 2), ['de', 'en'])) {
            $day = dol_strtolower($day);
        }

        return $outputLangs->transnoentities('AccidentInvestigationPdfLeadDate', $day, dol_print_date($accidentDate, 'hour', 'tzuser', $outputLangs));
    }

    /**
     * Where the accident happened: in a GP/UT, at another company or at a free location
     *
     * @param  Accident $accident Accident
     * @return string             Location
     */
    protected function accidentLocation(Accident $accident): string
    {
        if ($accident->external_accident == 1) {
            if ($accident->fk_element > 0) {
                $element = new DigiriskElement($this->db);
                $element->fetch($accident->fk_element);
                return $element->ref . ' - ' . $element->label;
            }

            $element = new DigiriskStandard($this->db);
            $element->fetch($accident->fk_standard);
            return $element->ref . ' - ' . getDolGlobalString('MAIN_INFO_SOCIETE_NOM');
        }

        if ($accident->external_accident == 2) {
            $society = new Societe($this->db);
            $society->fetch($accident->fk_soc);
            return (string) $society->name;
        }

        return saturne_flatten_wysiwyg_blocks($accident->accident_location, true);
    }

    /**
     * Plain text of a field typed in the editor, its line breaks and list items kept
     *
     * @param  string $html Content
     * @return string       Text
     */
    protected function plainText(string $html): string
    {
        return digiriskstandard_html_to_text($html);
    }

    /**
     * Image data of a signature, stored as a data URI
     *
     * @param  string $signature Signature of the attendant
     * @return string            PNG data, empty when there is none
     */
    protected function signatureImage(string $signature): string
    {
        if ($signature === '') {
            return '';
        }

        $parts = explode(',', $signature, 2);
        $image = base64_decode(count($parts) > 1 ? $parts[1] : $parts[0], true);

        return is_string($image) ? $image : '';
    }

    /**
     * Header of a page: the investigation on the left, the logo of the company on the right of the first page, the
     * accident on the right of the others. Drawn with the footer, once every page is known
     *
     * @param  TCPDF $pdf        PDF handler
     * @param  int   $page       Page
     * @param  int   $totalPages Number of pages
     * @return void
     */
    protected function decorateFooter($pdf, int $page, int $totalPages)
    {
        $y     = 10.5;
        $width = $this->contentWidth($pdf);

        $pdf->SetFont('', '', $this->header['size']);
        $pdf->SetTextColor($this->inkMuted[0], $this->inkMuted[1], $this->inkMuted[2]);
        $documentWidth = $pdf->GetStringWidth($this->header['document'] . ' ');
        $pdf->SetXY($this->marge_gauche, $y);
        $pdf->Cell($documentWidth, 5, $this->header['document'], 0, 0, 'L');

        $pdf->SetFont('', 'B', $this->header['size']);
        $pdf->SetTextColor($this->ink[0], $this->ink[1], $this->ink[2]);
        $refWidth = $pdf->GetStringWidth($this->header['ref']) + 1;
        $pdf->Cell($refWidth, 5, $this->header['ref'], 0, 0, 'L');

        $pageRight = $this->marge_gauche + $width;
        if ($page === 1 && $this->header['logo'] !== '') {
            [$logoWidth, $logoHeight] = $this->companyLogoSize($this->header['logo'], 9.5, 55);
            $pdf->Image($this->header['logo'], $pageRight - $logoWidth, 17.5 - $logoHeight, $logoWidth, $logoHeight);
        } else {
            $accidentWidth = $width - $documentWidth - $refWidth - 8;
            $pdf->SetFont('', '', $this->header['size']);
            $pdf->SetTextColor($this->inkMuted[0], $this->inkMuted[1], $this->inkMuted[2]);
            $pdf->SetXY($pageRight - $accidentWidth, $y);
            $pdf->Cell($accidentWidth, 5, $this->fitLines($pdf, $this->header['accident'], $accidentWidth, 1), 0, 0, 'R');
        }

        $this->hairline($pdf, 19);
    }

    /**
     * Sentence opening the document: when, who, where and what. The accident says it all in one line, the rest of the
     * document explains it
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  Translate $outputLangs Lang object for output
     * @param  float     $size        Font size
     * @param  array     $data        Data of the document, from gatherData()
     * @return void
     */
    protected function lead($pdf, Translate $outputLangs, float $size, array $data)
    {
        $location = trim((string) preg_replace('/\s+/u', ' ', $data['location']));
        $label    = rtrim($data['accidentLabel'], '. ');
        $color    = sprintf('#%02x%02x%02x', $this->accent[0], $this->accent[1], $this->accent[2]);
        $parts    = [$data['leadDate'], $data['victim'], dol_trunc($location, self::LEAD_LOCATION_LENGTH)];
        $strong   = [];
        foreach ($this->filled($parts) as $part) {
            $strong[] = '<b style="color:' . $color . '">' . dol_escape_htmltag($part) . '</b>';
        }

        // The sentence needs all its parts, the known ones are listed when one is missing
        if (count($strong) === count($parts) && $label !== '') {
            $html = $outputLangs->transnoentities('AccidentInvestigationPdfLead', $strong[0], $strong[1], $strong[2], dol_escape_htmltag($label));
        } else {
            $html = implode(', ', array_merge($label !== '' ? [dol_escape_htmltag($label)] : [], $strong));
        }
        if ($html === '') {
            return;
        }

        $ratio = $pdf->getCellHeightRatio();
        $pdf->setCellHeightRatio(1.35);
        $pdf->SetFont('', '', $size + 7);
        $pdf->SetTextColor($this->ink[0], $this->ink[1], $this->ink[2]);
        $pdf->writeHTMLCell($pdf->GetPageWidth() - self::PAGE_LEFT - $this->marge_droite, 0, self::PAGE_LEFT, $pdf->GetY(), $html, 0, 1, false, true, 'L');
        $pdf->setCellHeightRatio($ratio);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetXY($this->marge_gauche, $pdf->GetY() + 7);
    }

    /**
     * Open a step: its dot on the thread and its question, a short text on the right of it
     *
     * @param  TCPDF  $pdf    PDF handler
     * @param  string $title  Question of the step
     * @param  string $icon   Icon of the dot
     * @param  float  $size   Font size
     * @param  float  $needed Height to keep under the question, so that it never ends a page alone
     * @param  array  $color  Color of the dot, the blue of the document by default
     * @param  string $aside  Text on the right of the question
     * @return void
     */
    protected function openStep($pdf, string $title, string $icon, float $size, float $needed, array $color = [], string $aside = '')
    {
        $color = $color ?: $this->accent;

        $this->checkPageBreak($pdf, $this->stepHeaderHeight() + $needed);
        if (!empty($this->steps) && $pdf->GetY() > $this->marge_haute + 1) {
            $pdf->SetY($pdf->GetY() + self::STEP_GAP);
        }

        $y             = $pdf->GetY();
        $radius        = self::DOT / 2;
        $iconSize      = 4.4;
        $this->steps[] = ['page' => $pdf->getPage(), 'y' => $y, 'endPage' => $pdf->getPage(), 'endY' => $y + self::DOT];

        $pdf->SetFillColor($color[0], $color[1], $color[2]);
        $pdf->Circle(self::PAGE_LEFT + $radius, $y + $radius, $radius, 0, 360, 'F');
        $this->icon($pdf, $icon, [255, 255, 255], self::PAGE_LEFT + $radius - ($iconSize / 2), $y + $radius - ($iconSize / 2), $iconSize);

        $pdf->SetFont('', 'B', $size + 4.5);
        $pdf->SetTextColor($this->ink[0], $this->ink[1], $this->ink[2]);
        $pdf->SetXY($this->marge_gauche, $y);
        $pdf->Cell($this->contentWidth($pdf), self::DOT, $title, 0, 0, 'L');
        if ($aside !== '') {
            $pdf->SetFont('', '', $size - 0.5);
            $pdf->SetTextColor($this->inkMuted[0], $this->inkMuted[1], $this->inkMuted[2]);
            $pdf->SetXY($this->marge_gauche, $y);
            $pdf->Cell($this->contentWidth($pdf), self::DOT, $aside, 0, 0, 'R');
        }
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetXY($this->marge_gauche, $y + self::DOT + 1.5);
    }

    /**
     * Height taken by the dot and the question of a step, the air above them included
     *
     * @return float Height
     */
    protected function stepHeaderHeight(): float
    {
        return self::STEP_GAP + self::DOT + 1.5;
    }

    /**
     * Close a step: the thread goes down to the bottom of its content
     *
     * @param  TCPDF $pdf PDF handler
     * @return void
     */
    protected function closeStep($pdf)
    {
        $last                          = count($this->steps) - 1;
        $this->steps[$last]['endPage'] = $pdf->getPage();
        $this->steps[$last]['endY']    = $pdf->GetY();
    }

    /**
     * Thread linking the steps, from a dot to the next one, over the pages their content took
     *
     * @param  TCPDF $pdf PDF handler
     * @return void
     */
    protected function thread($pdf)
    {
        $x          = self::PAGE_LEFT + (self::DOT / 2);
        $air        = 1.4;
        $pageBottom = $pdf->getPageHeight() - self::FOOTER_BAND;

        foreach ($this->steps as $index => $step) {
            $next = $this->steps[$index + 1] ?? null;
            for ($page = $step['page']; $page <= ($next['page'] ?? $step['endPage']); $page++) {
                $top = $page === $step['page'] ? $step['y'] + self::DOT + $air : $this->marge_haute;
                if ($next !== null && $page === $next['page']) {
                    $bottom = $next['y'] - $air;
                } elseif ($page < $step['endPage']) {
                    $bottom = $pageBottom;
                } else {
                    $bottom = $step['endY'];
                }
                if ($bottom - $top < 1) {
                    continue;
                }

                $pdf->setPage($page);
                $pdf->SetLineStyle(['width' => 0.6, 'cap' => 'butt', 'dash' => 0, 'color' => $this->lavender]);
                $pdf->Line($x, $top, $x, $bottom);
            }
        }

        $pdf->setPage($pdf->getNumPages());
        $pdf->SetLineStyle(['width' => 0.2, 'cap' => 'butt', 'dash' => 0, 'color' => $this->rule]);
    }

    /**
     * Text on the width of the content, over several pages when it is long
     *
     * @param  TCPDF  $pdf    PDF handler
     * @param  string $text   Text
     * @param  float  $size   Font size
     * @param  string $style  Font style
     * @param  array  $color  Color, the ink of the document by default
     * @param  float  $height Height of a line
     * @return void
     */
    protected function text($pdf, string $text, float $size, string $style = '', array $color = [], float $height = 5.2)
    {
        $color = $color ?: $this->ink;

        $pdf->SetFont('', $style, $size);
        $pdf->SetTextColor($color[0], $color[1], $color[2]);
        $pdf->MultiCell($this->contentWidth($pdf), $height, $text, 0, 'L', false, 1, $this->marge_gauche, $pdf->GetY(), true, 0, false, true, 0, 'T');
        $pdf->SetTextColor(0, 0, 0);
    }

    /**
     * Label and its text under it, on the width of the content
     *
     * @param  TCPDF  $pdf   PDF handler
     * @param  string $label Label
     * @param  string $text  Text
     * @param  float  $size  Font size
     * @return void
     */
    protected function textBlock($pdf, string $label, string $text, float $size)
    {
        // The label goes to the next page with the first lines of its text
        $pdf->SetFont('', '', $size - 1);
        $this->checkPageBreak($pdf, 5 + (min(3, $pdf->getNumLines($text, $this->contentWidth($pdf))) * 4.4));

        $this->text($pdf, $label, $size - 2.5, '', $this->inkMuted, 3.8);
        $this->text($pdf, $text, $size - 1, '', [], 4.4);
        $pdf->SetXY($this->marge_gauche, $pdf->GetY() + 2.5);
    }

    /**
     * Step "what happened": the circumstances, then the fields of the accident
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  Translate $outputLangs Lang object for output
     * @param  float     $size        Font size
     * @param  array     $data        Data of the document, from gatherData()
     * @return void
     */
    protected function stepAccident($pdf, Translate $outputLangs, float $size, array $data)
    {
        $notFilled = $outputLangs->transnoentities('AccidentInvestigationPdfNotFilled');

        $this->openStep($pdf, $outputLangs->transnoentities('AccidentInvestigationPdfStepWhat'), 'user-injured', $size, 20, $this->itamamiColors['accident']);

        $isEmpty = $data['circumstances'] === '';
        $this->text($pdf, $isEmpty ? $notFilled : $data['circumstances'], $size, $isEmpty ? 'I' : '', $isEmpty ? $this->inkMuted : []);
        $pdf->SetXY($this->marge_gauche, $pdf->GetY() + 3);

        $this->fieldGrid($pdf, $data['fields'], $notFilled, $size);
        if ($data['note'] !== '') {
            $this->textBlock($pdf, $outputLangs->transnoentities('NotePublic'), $data['note'], $size);
        }
        $this->closeStep($pdf);
    }

    /**
     * Fields in columns, the label above the value. A value too long for its column is printed under them, on the full
     * width
     *
     * @param  TCPDF  $pdf       PDF handler
     * @param  array  $fields    Fields, [label, value]
     * @param  string $notFilled Text printed for an empty value
     * @param  float  $size      Font size
     * @return void
     */
    protected function fieldGrid($pdf, array $fields, string $notFilled, float $size)
    {
        $gap     = 6;
        $rowGap  = 2.8;
        $width   = ($this->contentWidth($pdf) - ((self::FIELD_COLUMNS - 1) * $gap)) / self::FIELD_COLUMNS;
        $columns = [];
        $blocks  = [];

        foreach ($fields as $field) {
            $pdf->SetFont('', '', $size - 2.5);
            $labelHeight = $pdf->getNumLines($field[0], $width) * 3.6;
            $pdf->SetFont('', '', $size - 1);
            $valueLines = $pdf->getNumLines($field[1], $width);
            if ($valueLines > self::FIELD_MAX_LINES) {
                $blocks[] = $field;
                continue;
            }
            $columns[] = ['label' => $field[0], 'value' => $field[1], 'labelHeight' => $labelHeight, 'height' => $labelHeight + ($valueLines * 4.2)];
        }

        foreach (array_chunk($columns, self::FIELD_COLUMNS) as $row) {
            $rowHeight = max(array_column($row, 'height'));
            $this->checkPageBreak($pdf, $rowHeight);

            $x = $this->marge_gauche;
            $y = $pdf->GetY();
            foreach ($row as $field) {
                $pdf->SetFont('', '', $size - 2.5);
                $pdf->SetTextColor($this->inkMuted[0], $this->inkMuted[1], $this->inkMuted[2]);
                $pdf->MultiCell($width, 3.6, $field['label'], 0, 'L', false, 1, $x, $y, true, 0, false, true, 0, 'T');

                $isEmpty = $field['value'] === '';
                $color   = $isEmpty ? $this->inkMuted : $this->ink;
                $pdf->SetFont('', $isEmpty ? 'I' : '', $size - 1);
                $pdf->SetTextColor($color[0], $color[1], $color[2]);
                $pdf->MultiCell($width, 4.2, $isEmpty ? $notFilled : $field['value'], 0, 'L', false, 1, $x, $y + $field['labelHeight'], true, 0, false, true, 0, 'T');
                $x += $width + $gap;
            }
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetXY($this->marge_gauche, $y + $rowHeight + $rowGap);
        }

        foreach ($blocks as $field) {
            $this->textBlock($pdf, $field[0], $field[1], $size);
        }
    }

    /**
     * Step "why": the ITAMAMI schema, left out when no axis is filled in, like on the card
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  Translate $outputLangs Lang object for output
     * @param  float     $size        Font size
     * @param  array     $data        Data of the document, from gatherData()
     * @return void
     */
    protected function stepItamami($pdf, Translate $outputLangs, float $size, array $data)
    {
        if (!$data['itamamiFilled']) {
            return;
        }

        $nodes = [];
        foreach ($this->itamamiAxes as $axis => $axisInfo) {
            $text         = $data['itamami'][$axis];
            $nodes[$axis] = [
                'color' => $this->itamamiColors[$axis],
                'icon'  => $axisInfo['icon'],
                'code'  => $axisInfo['code'],
                'label' => $outputLangs->transnoentities('ItamamiSchema' . ucfirst($axis)),
                'lines' => [$text !== '' ? ['text' => $text] : ['text' => $outputLangs->transnoentities('ItamamiSchemaNotFilled'), 'style' => 'I', 'color' => $this->inkMuted]],
                'soft'  => $axis === 'activity',
            ];
        }

        $accidentLines = [];
        if ($data['accidentRef'] !== '') {
            $accidentLines[] = ['text' => $data['accidentRef'], 'style' => 'B', 'color' => $this->ink];
        }
        if ($data['accidentLabel'] !== '') {
            $accidentLines[] = ['text' => $data['accidentLabel']];
        }
        if ($data['accidentDate'] !== '') {
            $accidentLines[] = ['text' => $data['accidentDate'], 'color' => $this->inkMuted];
        }
        $nodes['accident'] = [
            'color' => $this->itamamiColors['accident'],
            'icon'  => 'user-injured',
            'code'  => '',
            'label' => $outputLangs->transnoentities('Accident'),
            'lines' => $accidentLines,
            'soft'  => false,
            'tint'  => true,
        ];

        $layout = $this->itamamiLayout($pdf, $nodes, $size);

        // The question goes with its schema to the next page
        $this->openStep($pdf, $outputLangs->transnoentities('AccidentInvestigationPdfStepWhy'), 'running', $size, $layout['height'] + 2);
        $this->itamamiSchema($pdf, $nodes, $layout, $size);

        // A text too long for its node is printed in full under the schema
        if (!empty($layout['truncated'])) {
            $pdf->SetXY($this->marge_gauche, $pdf->GetY() + 4);
            $this->text($pdf, $outputLangs->transnoentities('AccidentInvestigationPdfItamamiFullText'), $size - 0.5, 'B', $this->accent);
            $pdf->SetXY($this->marge_gauche, $pdf->GetY() + 1);
            foreach ($layout['truncated'] as $axis) {
                $this->textBlock($pdf, $nodes[$axis]['label'], $data['itamami'][$axis], $size);
            }
        }
        $this->closeStep($pdf);
    }

    /**
     * Layout of the ITAMAMI schema, as the card draws it: the individual, the prescribed task, the material and the
     * environment at the corners of a cross whose middle is the real activity, the accident on the right. The nodes of
     * a row take the height of the highest. The texts too long for their node are cut there, so that the schema always
     * fits on one page
     *
     * @param  TCPDF $pdf   PDF handler
     * @param  array $nodes Nodes of the schema, by axis, and the accident; their texts are cut
     * @param  float $size  Font size
     * @return array        Layout: boxes of the nodes from the top of the schema, its height and the axes cut
     */
    protected function itamamiLayout($pdf, array &$nodes, float $size): array
    {
        $left          = $this->marge_gauche;
        $width         = $this->contentWidth($pdf);
        $gapY          = 8;
        $nodeWidth     = 46;
        $activityWidth = 50;
        $accidentWidth = 38;

        // The activity slips between the columns of the factors, and the accident starts above the end of the right
        // one: they are on a row of their own
        $factorsWidth = $width - $accidentWidth + 2;
        $right        = $left + $factorsWidth - $nodeWidth;
        $boxes        = [
            'individual'  => ['x' => $left, 'width' => $nodeWidth, 'row' => 0],
            'task'        => ['x' => $right, 'width' => $nodeWidth, 'row' => 0],
            'activity'    => ['x' => $left + (($factorsWidth - $activityWidth) / 2), 'width' => $activityWidth, 'row' => 1],
            'accident'    => ['x' => $left + $width - $accidentWidth, 'width' => $accidentWidth, 'row' => 1],
            'material'    => ['x' => $left, 'width' => $nodeWidth, 'row' => 2],
            'environment' => ['x' => $right, 'width' => $nodeWidth, 'row' => 2],
        ];

        $truncated  = [];
        $rowHeights = [0, 0, 0];
        foreach ($boxes as $axis => $box) {
            $lines = $this->fitNodeLines($pdf, $nodes[$axis]['lines'], $box['width'], $size);
            if ($lines !== $nodes[$axis]['lines'] && isset($this->itamamiAxes[$axis])) {
                $truncated[] = $axis;
            }
            $nodes[$axis]['lines'] = $lines;

            $boxes[$axis]['height']  = $this->itamamiNode($pdf, $nodes[$axis], 0, 0, $box['width'], 0, $size, false);
            $rowHeights[$box['row']] = max($rowHeights[$box['row']], $boxes[$axis]['height']);
        }

        $rowTops = [0, $rowHeights[0] + $gapY, $rowHeights[0] + $rowHeights[1] + (2 * $gapY)];
        foreach ($boxes as $axis => $box) {
            $boxes[$axis]['y'] = $rowTops[$box['row']];
            if ($axis === 'accident') {
                $boxes[$axis]['y'] += ($rowHeights[$box['row']] - $box['height']) / 2;
            } else {
                $boxes[$axis]['height'] = $rowHeights[$box['row']];
            }
        }

        return ['boxes' => $boxes, 'height' => array_sum($rowHeights) + (2 * $gapY), 'truncated' => $truncated];
    }

    /**
     * ITAMAMI schema: the four factors linked to the real activity, then an arrow from the activity to the accident
     *
     * @param  TCPDF $pdf    PDF handler
     * @param  array $nodes  Nodes of the schema, by axis, and the accident
     * @param  array $layout Layout of the schema, from itamamiLayout()
     * @param  float $size   Font size
     * @return void
     */
    protected function itamamiSchema($pdf, array $nodes, array $layout, float $size)
    {
        $this->reserveSpace($pdf, $layout['height']);

        $top   = $pdf->GetY();
        $boxes = $layout['boxes'];

        $activityX = $boxes['activity']['x'] + ($boxes['activity']['width'] / 2);
        $activityY = $top + $boxes['activity']['y'] + ($boxes['activity']['height'] / 2);

        // Links under the nodes: only their part between two nodes stays visible
        $pdf->SetLineStyle(['width' => 0.6, 'cap' => 'round', 'dash' => 0, 'color' => $this->linkColor]);
        foreach (['individual', 'task', 'material', 'environment'] as $axis) {
            $pdf->Line($boxes[$axis]['x'] + ($boxes[$axis]['width'] / 2), $top + $boxes[$axis]['y'] + ($boxes[$axis]['height'] / 2), $activityX, $activityY);
        }

        $accidentX     = $boxes['accident']['x'];
        $accidentColor = $this->itamamiColors['accident'];
        $pdf->SetLineStyle(['width' => 0.9, 'cap' => 'butt', 'dash' => 0, 'color' => $accidentColor]);
        $pdf->Line($activityX, $activityY, $accidentX - 3.6, $activityY);
        $pdf->SetFillColor($accidentColor[0], $accidentColor[1], $accidentColor[2]);
        $pdf->Polygon([$accidentX - 0.6, $activityY, $accidentX - 4.4, $activityY - 2.1, $accidentX - 4.4, $activityY + 2.1], 'F', [], $accidentColor);

        foreach ($boxes as $axis => $box) {
            $this->itamamiNode($pdf, $nodes[$axis], $box['x'], $top + $box['y'], $box['width'], $box['height'], $size, true);
        }

        $pdf->SetLineStyle(['width' => 0.2, 'cap' => 'butt', 'dash' => 0, 'color' => $this->rule]);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetXY($this->marge_gauche, $top + $layout['height'] + 1);
    }

    /**
     * Cut the lines of a node to the lines it can hold
     *
     * @param  TCPDF $pdf   PDF handler
     * @param  array $lines Lines of the node
     * @param  float $width Width of the node
     * @param  float $size  Font size
     * @return array        Lines, cut
     */
    protected function fitNodeLines($pdf, array $lines, float $width, float $size): array
    {
        // Measured as itamamiNode() draws them: 3 mm of air on each side
        $innerWidth = $width - 6;
        foreach ($lines as $index => $line) {
            $pdf->SetFont('', $line['style'] ?? '', $size - 1.5);
            if ($pdf->getNumLines($line['text'], $innerWidth) > self::ITAMAMI_MAX_LINES) {
                // fitLines() works on one paragraph: the line breaks of the text are dropped in the cut text
                $lines[$index]['text'] = $this->fitLines($pdf, $line['text'], $innerWidth, self::ITAMAMI_MAX_LINES);
            }
        }

        return $lines;
    }

    /**
     * Node of the ITAMAMI schema: a card with a border of its color on top, a badge with the icon and code of its
     * axis, its label, then its text
     *
     * @param  TCPDF $pdf    PDF handler
     * @param  array $node   Node: color, icon, code, label, lines, soft (darker background), tint (tinted background)
     * @param  float $x      Left of the node
     * @param  float $y      Top of the node
     * @param  float $width  Width of the node
     * @param  float $height Height of the node, that of its content when it is taller
     * @param  float $size   Font size
     * @param  bool  $draw   Draw the node, false only measures it
     * @return float         Height of the content of the node
     */
    protected function itamamiNode($pdf, array $node, float $x, float $y, float $width, float $height, float $size, bool $draw): float
    {
        $pad        = 3;
        $top        = 0.9;
        $innerWidth = $width - (2 * $pad);
        $color      = $node['color'];
        $badgeSize  = $size - 3;
        $badgeH     = 5.2;

        $badgePad   = 1.8;
        $iconSize   = 3;

        // Badge: the icon, then the code of the axis, the same air on both sides
        $pdf->SetFont('', 'B', $badgeSize);
        $codeWidth  = $node['code'] !== '' ? $pdf->GetStringWidth($node['code']) : 0;
        $badgeWidth = $badgePad + $iconSize + ($codeWidth > 0 ? 1 + $codeWidth : 0) + $badgePad;
        $labelX     = $x + $pad + $badgeWidth + 1.8;
        $labelWidth = $innerWidth - $badgeWidth - 1.8;

        $pdf->SetFont('', 'B', $size - 1);
        $labelHeight  = $pdf->getNumLines($node['label'], $labelWidth) * 4;
        $headerHeight = max($badgeH, $labelHeight);

        // The text lines up with the badge
        $linesHeight = 0;
        foreach ($node['lines'] as $line) {
            $pdf->SetFont('', $line['style'] ?? '', $size - 1.5);
            $linesHeight += $pdf->getNumLines($line['text'], $innerWidth) * 3.7;
        }

        $contentHeight = $top + $pad + $headerHeight + (!empty($node['lines']) ? 2 + $linesHeight : 0) + $pad;
        if (!$draw) {
            return $contentHeight;
        }

        $height = max($height, $contentHeight);
        $radius = 1.8;
        $fill   = !empty($node['tint']) ? $this->tint($color, 0.95) : (!empty($node['soft']) ? [248, 250, 252] : [255, 255, 255]);

        // Shadow, colored top border, card and its border
        $this->card($pdf, $x + 0.3, $y + 0.5, $width, $height, [233, 237, 242], $radius);
        $this->card($pdf, $x, $y, $width, $height, $color, $radius);
        $this->card($pdf, $x, $y + $top, $width, $height - $top, $fill, $radius);
        $pdf->SetLineStyle(['width' => 0.2, 'cap' => 'butt', 'dash' => 0, 'color' => $this->rule]);
        $pdf->RoundedRect($x, $y, $width, $height, $radius, '1111', 'D');

        $cursor = $y + $top + $pad;
        $badgeY = $cursor + (($headerHeight - $badgeH) / 2);
        $this->card($pdf, $x + $pad, $badgeY, $badgeWidth, $badgeH, $this->tint($color, 0.86), $badgeH / 2);
        $this->icon($pdf, $node['icon'], $color, $x + $pad + $badgePad, $badgeY + (($badgeH - $iconSize) / 2), $iconSize);

        if ($codeWidth > 0) {
            $pdf->SetFont('', 'B', $badgeSize);
            $pdf->SetTextColor($color[0], $color[1], $color[2]);
            $pdf->SetXY($x + $pad + $badgePad + $iconSize + 1, $badgeY);
            $pdf->Cell($codeWidth + 0.5, $badgeH, $node['code'], 0, 0, 'L', false, '', 0, false, 'T', 'M');
        }

        $pdf->SetFont('', 'B', $size - 1);
        $pdf->SetTextColor($this->ink[0], $this->ink[1], $this->ink[2]);
        $pdf->MultiCell($labelWidth, 4, $node['label'], 0, 'L', false, 1, $labelX, $cursor + (($headerHeight - $labelHeight) / 2), true, 0, false, true, 0, 'T');
        $cursor += $headerHeight + 2;

        foreach ($node['lines'] as $line) {
            $ink = $line['color'] ?? $this->inkSoft;
            $pdf->SetFont('', $line['style'] ?? '', $size - 1.5);
            $pdf->SetTextColor($ink[0], $ink[1], $ink[2]);
            $pdf->MultiCell($innerWidth, 3.7, $line['text'], 0, 'L', false, 1, $x + $pad, $cursor, true, 0, false, true, 0, 'T');
            $cursor = $pdf->GetY();
        }
        $pdf->SetTextColor(0, 0, 0);

        return $contentHeight;
    }

    /**
     * Icon of the card, drawn from the Font Awesome sprite of Dolibarr: nothing is drawn when it is missing, the
     * badge keeps its code
     *
     * @param  TCPDF  $pdf   PDF handler
     * @param  string $name  Name of the icon, without "fa-"
     * @param  array  $color Color of the icon
     * @param  float  $x     Left of the icon
     * @param  float  $y     Top of the icon
     * @param  float  $size  Height of the icon
     * @return void
     */
    protected function icon($pdf, string $name, array $color, float $x, float $y, float $size)
    {
        $svg = $this->iconSvg($name, $color);
        if ($svg !== '') {
            $pdf->ImageSVG('@' . $svg, $x, $y, $size, $size, '', '', '', 0, false);
        }
    }

    /**
     * SVG of an icon of the Font Awesome sprite of Dolibarr, filled with a color
     *
     * @param  string $name  Name of the icon, without "fa-"
     * @param  array  $color Color of the icon
     * @return string        SVG, empty when the sprite or the icon is missing
     */
    protected function iconSvg(string $name, array $color): string
    {
        $key = $name . '-' . implode('-', $color);
        if (array_key_exists($key, $this->iconCache)) {
            return $this->iconCache[$key];
        }

        if ($this->iconSprite === null) {
            $spritePath       = DOL_DOCUMENT_ROOT . '/theme/common/fontawesome-5/sprites/solid.svg';
            $this->iconSprite = is_readable($spritePath) ? (string) file_get_contents($spritePath) : '';
        }

        $this->iconCache[$key] = '';
        if (preg_match('/<symbol id="' . preg_quote($name, '/') . '" viewBox="([0-9. ]+)">(.*?)<\/symbol>/s', $this->iconSprite, $symbol)
            && preg_match_all('/\sd="([^"]+)"/', $symbol[2], $paths)) {
            $fill = sprintf('#%02x%02x%02x', $color[0], $color[1], $color[2]);
            $svg  = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="' . $symbol[1] . '">';
            foreach ($paths[1] as $path) {
                $svg .= '<path fill="' . $fill . '" d="' . $path . '"/>';
            }
            $this->iconCache[$key] = $svg . '</svg>';
        }

        return $this->iconCache[$key];
    }

    /**
     * Step "the causes": the causality tree of the investigation, left out when there is none
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  Translate $outputLangs Lang object for output
     * @param  float     $size        Font size
     * @param  array     $data        Data of the document, from gatherData()
     * @return void
     */
    protected function stepCauses($pdf, Translate $outputLangs, float $size, array $data)
    {
        if ($data['causalityTree'] === '' || !is_readable($data['causalityTree'])) {
            return;
        }

        $imageSize = @getimagesize($data['causalityTree']);
        if (empty($imageSize[0]) || empty($imageSize[1])) {
            return;
        }

        $maxWidth = $this->contentWidth($pdf);
        $height   = min(150, $maxWidth * $imageSize[1] / $imageSize[0]);

        // A tree that almost fits in what is left of the page is drawn a little smaller there, rather than leaving the
        // bottom of the page empty
        $available = $pdf->getPageHeight() - $pdf->getBreakMargin() - $pdf->GetY() - $this->stepHeaderHeight() - 3;
        if ($height > $available && $available >= max(60, 0.75 * $height)) {
            $height = $available;
        }
        $width = $height * $imageSize[0] / $imageSize[1];

        $this->openStep($pdf, $outputLangs->transnoentities('AccidentInvestigationPdfStepCauses'), 'project-diagram', $size, $height + 2);

        $y = $pdf->GetY();
        $pdf->Image($data['causalityTree'], $this->marge_gauche, $y, $width, $height);
        $pdf->SetXY($this->marge_gauche, $y + $height + 1);
        $this->closeStep($pdf);
    }

    /**
     * Step "the actions": a checklist of the curative actions, then of the corrective ones, and the planned budget
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  Translate $outputLangs Lang object for output
     * @param  float     $size        Font size
     * @param  array     $data        Data of the document, from gatherData()
     * @return void
     */
    protected function stepActions($pdf, Translate $outputLangs, float $size, array $data)
    {
        $this->openStep($pdf, $outputLangs->transnoentities('AccidentInvestigationPdfStepActions'), 'tasks', $size, 24);

        // A draft investigation has no task yet, so no action: say how to add some rather than "none yet"
        if (!$data['hasTask']) {
            $this->text($pdf, $outputLangs->transnoentities('InvestigationNotValidatedYet'), $size - 1, 'I', $this->inkMuted);
            $this->closeStep($pdf);
            return;
        }

        foreach ($this->actionSections as $type => $titleKey) {
            $title   = $outputLangs->transnoentities($titleKey);
            $actions = array_values($data['actions'][$type]);
            if (empty($actions)) {
                $this->actionsTitle($pdf, $title, $size, 8);
                $this->text($pdf, $outputLangs->transnoentities('NoActionsYet'), $size - 1, 'I', $this->inkMuted);
                continue;
            }

            foreach ($actions as $index => $action) {
                $tags   = $data['tags'][(int) $action->rowid] ?? [];
                $height = $this->actionRow($pdf, $action, $tags, $outputLangs, $size, false);
                if ($index === 0) {
                    $this->actionsTitle($pdf, $title, $size, $height);
                } elseif (!$this->fitsOnPage($pdf, $height)) {
                    // An action pushed to the next page takes the title of its type with it
                    $this->newPage($pdf);
                    $this->actionsTitle($pdf, $title, $size, 0);
                }
                $this->actionRow($pdf, $action, $tags, $outputLangs, $size, true);
            }
        }

        if ($data['budget'] !== '') {
            $this->checkPageBreak($pdf, 8);
            $pdf->SetXY($this->marge_gauche, $pdf->GetY() + 2.5);
            $label = $outputLangs->transnoentities('TotalPlannedBudget') . '  ';
            $pdf->SetFont('', '', $size - 0.5);
            $pdf->SetTextColor($this->ink[0], $this->ink[1], $this->ink[2]);
            $pdf->Cell($pdf->GetStringWidth($label), 5, $label, 0, 0, 'L');
            $pdf->SetFont('', 'B', $size - 0.5);
            $pdf->Cell(60, 5, $data['budget'], 0, 1, 'L');
            $pdf->SetTextColor(0, 0, 0);
        }
        $this->closeStep($pdf);
    }

    /**
     * Title of a type of actions
     *
     * @param  TCPDF  $pdf    PDF handler
     * @param  string $title  Title
     * @param  float  $size   Font size
     * @param  float  $needed Height to keep under the title, so that it never ends a page alone
     * @return void
     */
    protected function actionsTitle($pdf, string $title, float $size, float $needed)
    {
        $this->checkPageBreak($pdf, 10 + $needed);
        if ($pdf->GetY() > $this->marge_haute + 1) {
            $pdf->SetXY($this->marge_gauche, $pdf->GetY() + 2.5);
        }
        $this->text($pdf, $title, $size - 0.5, 'B', $this->accent);
    }

    /**
     * Line of an action: a box checked when it is finished, its label, who does it and for when, its tags, and its state
     * on the right
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  stdClass  $action      Action, from digiriskdolibarr_get_actions_by_type()
     * @param  array     $tags        Tags of the action
     * @param  Translate $outputLangs Lang object for output
     * @param  float     $size        Font size
     * @param  bool      $draw        Draw the line, false only measures it
     * @return float                  Height of the line
     */
    protected function actionRow($pdf, $action, array $tags, Translate $outputLangs, float $size, bool $draw): float
    {
        $pad       = 1.6;
        $checkSize = 4.6;
        $left      = $this->marge_gauche;
        $width     = $this->contentWidth($pdf);
        $textX     = $left + $checkSize + 3;
        $state     = $this->actionState($action, $outputLangs);
        $stateText = $state['label'] . ($state['progress'] > 0 && $state['progress'] < 100 ? ', ' . $state['progress'] . ' %' : '');
        $details   = $this->actionSummary($action, $outputLangs);

        $pdf->SetFont('', 'B', $size - 1);
        $stateWidth = $pdf->GetStringWidth($stateText) + 1;
        $textWidth  = $left + $width - $textX - $stateWidth - 4;

        $pdf->SetFont('', 'B', $size - 0.5);
        $labelHeight = $pdf->getNumLines((string) $action->label, $textWidth) * 4.5;
        $pdf->SetFont('', '', $size - 1.7);
        $detailsHeight = $details !== '' ? $pdf->getNumLines($details, $textWidth) * 3.8 : 0;
        $tagsHeight    = !empty($tags) ? 1 + $this->tagChips($pdf, $tags, 0, 0, $textWidth, $size, false) : 0;
        $height        = $pad + $labelHeight + $detailsHeight + $tagsHeight + $pad;
        if (!$draw) {
            return $height;
        }

        $y      = $pdf->GetY();
        $checkY = $y + (($height - $checkSize) / 2);
        $isDone = $state['progress'] >= 100;
        $pdf->SetFillColor($this->accent[0], $this->accent[1], $this->accent[2]);
        $pdf->SetLineStyle(['width' => 0.4, 'cap' => 'butt', 'dash' => 0, 'color' => $this->accent]);
        $pdf->RoundedRect($left + 0.2, $checkY, $checkSize, $checkSize, 0.8, '1111', $isDone ? 'DF' : 'D');
        if ($isDone) {
            $this->icon($pdf, 'check', [255, 255, 255], $left + 0.2 + (($checkSize - 3) / 2), $checkY + (($checkSize - 3) / 2), 3);
        }

        $pdf->SetFont('', 'B', $size - 0.5);
        $pdf->SetTextColor($this->ink[0], $this->ink[1], $this->ink[2]);
        $pdf->MultiCell($textWidth, 4.5, (string) $action->label, 0, 'L', false, 1, $textX, $y + $pad, true, 0, false, true, 0, 'T');

        $cursor = $y + $pad + $labelHeight;
        if ($details !== '') {
            $pdf->SetFont('', '', $size - 1.7);
            $pdf->SetTextColor($this->inkMuted[0], $this->inkMuted[1], $this->inkMuted[2]);
            $pdf->MultiCell($textWidth, 3.8, $details, 0, 'L', false, 1, $textX, $cursor, true, 0, false, true, 0, 'T');
            $cursor += $detailsHeight;
        }
        if (!empty($tags)) {
            $this->tagChips($pdf, $tags, $textX, $cursor + 1, $textWidth, $size, true);
        }

        $pdf->SetFont('', 'B', $size - 1);
        $pdf->SetTextColor($state['color'][0], $state['color'][1], $state['color'][2]);
        $pdf->SetXY($left + $width - $stateWidth, $y);
        $pdf->Cell($stateWidth, $height, $stateText, 0, 0, 'R');
        $pdf->SetTextColor(0, 0, 0);

        $this->hairline($pdf, $y + $height);
        $pdf->SetXY($left, $y + $height);

        return $height;
    }

    /**
     * Who does an action, for when and for how much, the unknown ones left out
     *
     * @param  stdClass  $action      Action, from digiriskdolibarr_get_actions_by_type()
     * @param  Translate $outputLangs Lang object for output
     * @return string                 Summary
     */
    protected function actionSummary($action, Translate $outputLangs): string
    {
        global $conf;

        $summary = [(string) ($action->user_fullname ?? '')];

        // Deadline written by dol_mktime() in the input timezone, at 23:59:59: read back in that timezone ('auto'), as
        // the Actions tab does. Read in the browser timezone, it moved to the next day east of the server
        if (!empty($action->datee) && $action->datee !== '0000-00-00 00:00:00') {
            $summary[] = $outputLangs->transnoentities('AccidentInvestigationPdfActionFor', dol_print_date($this->db->jdate($action->datee), 'day', 'auto', $outputLangs));
        }
        if ((float) $action->budget_amount > 0) {
            $summary[] = price($action->budget_amount, 0, $outputLangs, 1, -1, -1, $conf->currency);
        }

        return implode(', ', $this->filled($summary));
    }

    /**
     * Step "who led the investigation": its period, then the attendants and their signature
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  Translate $outputLangs Lang object for output
     * @param  float     $size        Font size
     * @param  array     $data        Data of the document, from gatherData()
     * @return void
     */
    protected function stepAttendants($pdf, Translate $outputLangs, float $size, array $data)
    {
        if (empty($data['attendants']) && $data['period'] === '') {
            return;
        }

        $this->openStep($pdf, $outputLangs->transnoentities('AccidentInvestigationPdfStepWho'), 'file-signature', $size, !empty($data['attendants']) ? self::SIGNATURE_HEIGHT + 1 : 6, [], $data['period']);
        if (empty($data['attendants'])) {
            $this->text($pdf, $outputLangs->transnoentities('AccidentInvestigationPdfNotFilled'), $size - 1, 'I', $this->inkMuted);
        }

        $width = $this->contentWidth($pdf) / self::SIGNATURE_COLUMNS;
        foreach (array_chunk($data['attendants'], self::SIGNATURE_COLUMNS) as $row) {
            $this->reserveSpace($pdf, self::SIGNATURE_HEIGHT);

            $y = $pdf->GetY();
            $x = $this->marge_gauche;
            foreach ($row as $attendant) {
                $this->signatureCell($pdf, $attendant, $x, $y, $width, $outputLangs, $size);
                $x += $width;
            }
            $pdf->SetXY($this->marge_gauche, $y + self::SIGNATURE_HEIGHT);
        }
        $this->closeStep($pdf);
    }

    /**
     * Cell of an attendant in the table of the signatures: its role, its name, its job, its signature and its date
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  array     $attendant   Attendant, from gatherData()
     * @param  float     $x           Left of the cell
     * @param  float     $y           Top of the cell
     * @param  float     $width       Width of the cell
     * @param  Translate $outputLangs Lang object for output
     * @param  float     $size        Font size
     * @return void
     */
    protected function signatureCell($pdf, array $attendant, float $x, float $y, float $width, Translate $outputLangs, float $size)
    {
        $pad    = 2.5;
        $inner  = $width - (2 * $pad);
        $left   = $x + $pad;
        $signed = $attendant['signedOn'] !== '' || $attendant['signature'] !== '';

        $pdf->SetLineStyle(['width' => 0.2, 'cap' => 'square', 'dash' => 0, 'color' => $this->lavender]);
        $pdf->Rect($x, $y, $width, self::SIGNATURE_HEIGHT, 'D');

        $dateText = $outputLangs->transnoentities('AccidentInvestigationPdfNotSigned');
        if ($signed) {
            $dateText = $attendant['signedOn'] !== '' ? $outputLangs->transnoentities('AccidentInvestigationPdfSignedOn', $attendant['signedOn']) : '';
        }

        $lines = [
            ['text' => $attendant['role'],    'y' => 2,   'height' => 3.6, 'style' => '',  'size' => $size - 2.5, 'color' => $this->inkMuted],
            ['text' => $attendant['name'],    'y' => 5.6, 'height' => 4.8, 'style' => 'B', 'size' => $size,       'color' => $this->ink],
            ['text' => $attendant['details'], 'y' => 10.4, 'height' => 4,  'style' => '',  'size' => $size - 1.5, 'color' => $this->ink],
            ['text' => $dateText, 'y' => self::SIGNATURE_HEIGHT - 5.4, 'height' => 3.6, 'style' => $signed ? '' : 'I', 'size' => $size - 2.5, 'color' => $this->inkMuted],
        ];
        foreach ($lines as $line) {
            $pdf->SetFont('', $line['style'], $line['size']);
            $pdf->SetTextColor($line['color'][0], $line['color'][1], $line['color'][2]);
            $pdf->SetXY($left, $y + $line['y']);
            $pdf->Cell($inner, $line['height'], $this->fitLines($pdf, $line['text'], $inner, 1), 0, 0, 'L');
        }
        $pdf->SetTextColor(0, 0, 0);

        if ($attendant['signature'] !== '') {
            $pdf->Image('@' . $attendant['signature'], $left, $y + 15, $inner, 16, '', '', '', false, 300, '', false, false, 0, 'CM');
        }
    }
}
