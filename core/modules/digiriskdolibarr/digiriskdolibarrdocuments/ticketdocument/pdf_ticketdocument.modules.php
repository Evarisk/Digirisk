<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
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
 * \file    core/modules/digiriskdolibarr/digiriskdolibarrdocuments/ticketdocument/pdf_ticketdocument.modules.php
 * \ingroup digiriskdolibarr
 * \brief   File of class to generate the sheet of a ticket in PDF (#5997): the declaration, its QQOQCCP analysis, its
 *          actions, the events of its agenda and the signature of the declarant, in the style of the PDF documents of
 *          the DU.
 */

// Load Dolibarr libraries
require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';
require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/extrafields.class.php';

// Load Saturne libraries
dol_include_once('/saturne/class/saturnesignature.class.php');
dol_include_once('/saturne/lib/medias.lib.php');

// Load DigiriskDolibarr libraries
require_once __DIR__ . '/../ticketqqoqcpdocument/pdf_ticketqqoqcpdocument.modules.php';

/**
 * Class to build the sheet of a ticket: everything the register keeps of it on paper. It is the QQOQCCP document, whose
 * analysis and actions it prints the same way, with the declaration before them, and after them the events of the
 * agenda of the ticket and the signature of the declarant
 */
class pdf_ticketdocument extends pdf_ticketqqoqcpdocument
{
    /**
     * @var string Document type
     */
    public string $document_type = 'ticketdocument';

    /**
     * Width, in mm, of the column of the labels of the declaration and of the dates of the events
     */
    const LABEL_WIDTH = 44;

    /**
     * Photos on a line of the declaration
     */
    const PHOTO_COLUMNS = 3;

    /**
     * Height, in mm, of the frame of a photo
     */
    const PHOTO_HEIGHT = 46;

    /**
     * Height, in mm, of the card of a signature
     */
    const SIGNATURE_HEIGHT = 38;

    /**
     * Constructor
     *
     * @param DoliDB $db Database handler
     */
    public function __construct($db)
    {
        global $langs;

        parent::__construct($db);

        $this->name        = 'ticketdocument';
        $this->description = $langs->trans('TicketDocumentPDFDescription');
        $this->version     = '2.0.0';
    }

    /**
     * Draw the document and save it
     *
     * @param  Ticket    $object      Ticket of the document
     * @param  Translate $outputLangs Lang object for output
     * @param  string    $file        Full path of the file to write
     * @return int                    1 = OK, < 0 = KO
     */
    protected function writePdf($object, Translate $outputLangs, string $file): int
    {
        // The types of the events are in the commercial file
        $outputLangs->loadLangs(['agenda', 'commercial']);

        $size  = pdf_getPDFFontSize($outputLangs);
        $data  = $this->gatherSheetData($object, $outputLangs);
        $title = $this->documentTitle($outputLangs);
        $pdf   = $this->openPdf($object, $outputLangs, $title . ' ' . $object->ref);

        $this->footerText = $title . ' - ' . $object->ref . ' - ' . $outputLangs->transnoentities('DigiriskSynthesisGeneratedAt') . ' ' . dol_print_date(dol_now(), 'dayhour', 'tzuser', $outputLangs);

        $this->band($pdf, $object, $outputLangs, $size, $data);
        $this->sheetCards($pdf, $object, $outputLangs, $size, $data);
        $this->sectionDeclaration($pdf, $outputLangs, $size, $data);
        $this->sectionSheetAnalysis($pdf, $outputLangs, $size, $data);
        $this->sectionSheetActions($pdf, $object, $outputLangs, $size, $data);
        $this->sectionEvents($pdf, $outputLangs, $size, $data);
        $this->sectionSignature($pdf, $outputLangs, $size, $data);

        // A long ticket spreads over several pages: each one gets its footer
        $this->writeFooter($pdf);

        try {
            $pdf->Output($file, 'F');
        } catch (Exception $exception) {
            $this->error = 'Erreur PDF : ' . $exception->getMessage();
            return -1;
        }
        $this->result = ['fullpath' => $file];

        return 1;
    }

    /**
     * Title of the document, printed in its band
     *
     * @param  Translate $outputLangs Lang object for output
     * @return string                 Title
     */
    protected function documentTitle(Translate $outputLangs): string
    {
        return $outputLangs->transnoentities('TicketDocument');
    }

    /**
     * Read everything the sheet prints: what the QQOQCCP document prints, then the declaration, the registers, the
     * contacts, the photos, the events and the signatures of the ticket
     *
     * @param  Ticket    $object      Ticket of the document
     * @param  Translate $outputLangs Lang object for output
     * @return array                  Data of gatherData(), and the ones of the sheet
     * @throws Exception
     */
    protected function gatherSheetData($object, Translate $outputLangs): array
    {
        $data  = $this->gatherData($object, $outputLangs);
        $extra = $object->array_options;

        $data['declarant'] = dolGetFirstLastname((string) ($extra['options_digiriskdolibarr_ticket_firstname'] ?? ''), (string) ($extra['options_digiriskdolibarr_ticket_lastname'] ?? ''));
        $data['phone']     = (string) ($extra['options_digiriskdolibarr_ticket_phone'] ?? '');

        // A date declared without its hour is printed alone, rather than at midnight
        $declarationDate         = (int) ($extra['options_digiriskdolibarr_ticket_date'] ?? 0);
        $declarationFormat       = dol_print_date($declarationDate, '%H:%M', 'tzuser') === '00:00' ? 'day' : 'dayhour';
        $data['declarationDate'] = $declarationDate > 0 ? dol_print_date($declarationDate, $declarationFormat, 'tzuser', $outputLangs) : '';

        // The GPS coordinates captured on the public form are the exact spot of the declaration (#4732)
        $data['location'] = (string) ($extra['options_digiriskdolibarr_ticket_location'] ?? '');
        $gpsLocation      = (string) ($extra['options_digiriskdolibarr_location_gps'] ?? '');
        if ($gpsLocation !== '') {
            $data['location'] = $data['location'] !== '' ? $data['location'] . ' (' . $gpsLocation . ')' : $gpsLocation;
        }

        $data['message']   = $this->plainText((string) $object->message);
        $data['condition'] = $this->plainText((string) ($extra['options_digiriskdolibarr_condition_message'] ?? ''));

        // A register is printed after the ones above it, "Registre > Santé et sécurité au travail > Accident bénin": a
        // category of the ticket that is above another one of its categories is already in the path of that one
        $paths      = [];
        $ancestors  = [];
        $categories = (new Categorie($this->db))->containing($object->id, Categorie::TYPE_TICKET);
        foreach (is_array($categories) ? $categories : [] as $category) {
            foreach ($category->get_all_ways() as $way) {
                $labels = [];
                foreach ($way as $wayCategory) {
                    $labels[] = (string) $wayCategory->label;
                    if ((int) $wayCategory->id !== (int) $category->id) {
                        $ancestors[(int) $wayCategory->id] = true;
                    }
                }
                $paths[(int) $category->id][] = implode(' > ', $labels);
            }
        }

        $data['registers'] = [];
        foreach ($paths as $categoryId => $categoryPaths) {
            if (empty($ancestors[$categoryId])) {
                array_push($data['registers'], ...$categoryPaths);
            }
        }

        $data['contacts'] = [];
        foreach (['external', 'internal'] as $source) {
            $contacts = $object->liste_contact(-1, $source);
            foreach (is_array($contacts) ? $contacts : [] as $contact) {
                $data['contacts'][] = dolGetFirstLastname((string) $contact['firstname'], (string) $contact['lastname']);
            }
        }

        $data['customFields'] = $this->customFields($object, $outputLangs);
        $data['photos']       = $this->photos($object);
        $data['events']       = $this->events($object, $outputLangs);
        $data['signatures']   = $this->signatures($object, $outputLangs);

        return $data;
    }

    /**
     * Fields added from the ticket category configuration, as the Digirisk card of the ticket shows them (#6008)
     *
     * @param  Ticket    $object      Ticket of the document
     * @param  Translate $outputLangs Lang object for output
     * @return array<int, array{label: string, text: string}> Label and value of each field holding one
     * @throws Exception
     */
    protected function customFields($object, Translate $outputLangs): array
    {
        $extraFields = new ExtraFields($this->db);
        $extraFields->fetch_name_optionals_label($object->table_element);

        $fields = [];
        foreach (digiriskdolibarr_ticket_card_custom_fields($extraFields, $object) as $key) {
            $value = $object->array_options['options_' . $key];

            // Stars are printed as a score: the fonts of the PDF have no star character
            if (($extraFields->attributes['ticket']['type'][$key] ?? '') == 'stars') {
                $text = (int) $value . ' / ' . max(1, (int) ($extraFields->attributes['ticket']['size'][$key] ?? 5));
            } else {
                $text = $this->plainText(digiriskdolibarr_ticket_card_custom_field_output($extraFields, $key, $value));
            }

            $fields[] = ['label' => $outputLangs->transnoentities($extraFields->attributes['ticket']['label'][$key]), 'text' => $text];
        }

        return $fields;
    }

    /**
     * Photos of the ticket, in the order of their names: the medium thumbnail when there is one
     *
     * @param  Ticket   $object Ticket of the document
     * @return string[]         Full paths of the images
     */
    protected function photos($object): array
    {
        $photoDir = getMultidirOutput($object, 'ticket') . '/' . dol_sanitizeFileName($object->ref);

        // Only the images TCPDF prints: the documents and the voice notes of the ticket stay out
        $photos = [];
        foreach (dol_dir_list($photoDir, 'files', 0, '\.(jpe?g|png|gif)$') as $file) {
            $thumb    = $photoDir . '/thumbs/' . saturne_get_thumb_name($file['name'], 'medium', $photoDir);
            $photos[] = is_readable($thumb) ? $thumb : $file['fullname'];
        }

        return $photos;
    }

    /**
     * Events of the agenda of the ticket, from the oldest: its history as the declaration went on
     *
     * @param  Ticket    $object      Ticket of the document
     * @param  Translate $outputLangs Lang object for output
     * @return array<int, array{date: string, author: string, type: string, title: string, note: string}> Events
     */
    protected function events($object, Translate $outputLangs): array
    {
        $actionComms = (new ActionComm($this->db))->getActions(0, $object->id, $object->element, '', 'a.datep,a.id', 'ASC');

        $events  = [];
        $authors = [];
        foreach (is_array($actionComms) ? $actionComms : [] as $actionComm) {
            $authorId = (int) $actionComm->authorid;
            if ($authorId > 0 && !isset($authors[$authorId])) {
                $author             = new User($this->db);
                $authors[$authorId] = $author->fetch($authorId) > 0 ? $author->getFullName($outputLangs) : '';
            }

            // A type without translation keeps the label of its dictionary
            $typeKey = 'Action' . $actionComm->type_code;
            $type    = $outputLangs->transnoentities($typeKey);
            if ($type === $typeKey) {
                $type = (string) ($actionComm->type_label ?: $actionComm->type_code);
            }

            $events[] = [
                'date'   => dol_print_date($actionComm->datep, 'dayhour', 'tzuser', $outputLangs),
                'author' => $authors[$authorId] ?? '',
                'type'   => $type,
                'title'  => $this->plainText((string) $actionComm->label),
                'note'   => $this->plainText((string) $actionComm->note_private),
            ];
        }

        return $events;
    }

    /**
     * Signatures of the declarant, given on the public interface
     *
     * @param  Ticket    $object      Ticket of the document
     * @param  Translate $outputLangs Lang object for output
     * @return array<int, array{name: string, date: string, image: string}> Name of each signatory, date and image of
     *                                                                       the signature, empty when not signed
     * @throws Exception
     */
    protected function signatures($object, Translate $outputLangs): array
    {
        $signatories = (new SaturneSignature($this->db))->fetchSignatory('Attendant', $object->id, $object->element);

        $signatures = [];
        foreach (is_array($signatories) ? $signatories : [] as $signatory) {
            // A signatory who has not signed yet carries no drawing (Digirisk#5956)
            $image = '';
            if (SaturneSignature::isValidSignatureData((string) $signatory->signature)) {
                $image = (string) base64_decode(explode(',', $signatory->signature, 2)[1]);
            }

            $signatures[] = [
                'name'  => dolGetFirstLastname((string) $signatory->firstname, (string) $signatory->lastname),
                'date'  => ($image !== '' && !empty($signatory->signature_date)) ? dol_print_date($signatory->signature_date, 'dayhour', 'tzuser', $outputLangs) : '',
                'image' => $image,
            ];
        }

        return $signatures;
    }

    /**
     * Text of a rich text field, its paragraphs and its line breaks kept
     *
     * @param  string $html Rich text
     * @return string       Plain text
     */
    protected function plainText(string $html): string
    {
        $text = dol_string_nohtmltag((string) preg_replace('#</(p|div|li|h[1-6])>#i', "\n", $html), 0);
        // Browsers post a textarea with \r\n: TCPDF measures the text on it but drops the line after the \r
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $text));
    }

    /**
     * Text the font of the PDF can print: the core fonts, Helvetica by default, have no arrow, which the history of the
     * ticket writes between the old and the new value of a field
     *
     * @param  TCPDF  $pdf  PDF handler, its font set
     * @param  string $text Text
     * @return string       Text, its arrows written with dashes when the font has none
     */
    protected function printable($pdf, string $text): string
    {
        return $pdf->isUnicodeFont() ? $text : str_replace(['→', '←'], ['->', '<-'], $text);
    }

    /**
     * Cards of the ticket under the band: when, where and by whom it was declared, who handles it, its registers, its
     * contacts and its dates
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  Ticket    $object      Ticket of the document
     * @param  Translate $outputLangs Lang object for output
     * @param  float     $size        Font size
     * @param  array     $data        Data of the document, from gatherSheetData()
     * @return void
     */
    protected function sheetCards($pdf, $object, Translate $outputLangs, float $size, array $data)
    {
        $closing = !empty($object->date_close) ? $outputLangs->transnoentities('DateClosing') . ' ' . dol_print_date($object->date_close, 'dayhour', 'tzuser', $outputLangs) : '';

        $this->cardGrid($pdf, [
            ['kicker' => $outputLangs->transnoentities('DeclarationDate'),          'title' => $data['declarationDate'] ?: '-'],
            ['kicker' => $outputLangs->transnoentities('QQOQCPPdfElement'),         'title' => $data['elements'] ?: '-', 'color' => $this->accentAlt],
            ['kicker' => $outputLangs->transnoentities('Location'),                 'title' => $data['location'] ?: '-'],
            ['kicker' => $outputLangs->transnoentities('TicketSheetDeclarant'),     'title' => $data['declarant'] ?: '-', 'text' => $data['phone'], 'color' => $this->accentAlt],
            ['kicker' => $outputLangs->transnoentities('DigiriskActionAssignedTo'), 'title' => $data['assignee'] ?: '-'],
            ['kicker' => $outputLangs->transnoentities('Status'),                   'title' => $data['status'] ?: '-', 'text' => $outputLangs->transnoentities('Progression') . ' ' . (int) $object->progress . ' %', 'color' => $this->accentAlt],
            ['kicker' => $outputLangs->transnoentities('TicketSheetRegisters'),     'title' => implode(', ', $data['registers']) ?: '-'],
            ['kicker' => $outputLangs->transnoentities('TicketSheetContacts'),      'title' => implode(', ', $data['contacts']) ?: '-', 'color' => $this->accentAlt],
            ['kicker' => $outputLangs->transnoentities('DateCreation'),             'title' => dol_print_date($object->datec, 'dayhour', 'tzuser', $outputLangs) ?: '-', 'text' => $closing],
        ], 3, $size);
    }

    /**
     * Section of the declaration: the message of the declarant, the fields added to its register, then its photos
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  Translate $outputLangs Lang object for output
     * @param  float     $size        Font size
     * @param  array     $data        Data of the document, from gatherSheetData()
     * @return void
     */
    protected function sectionDeclaration($pdf, Translate $outputLangs, float $size, array $data)
    {
        $rows = $data['customFields'];
        if ($data['message'] !== '') {
            array_unshift($rows, ['label' => $outputLangs->transnoentities('TicketInitialMessage'), 'text' => $data['message']]);
        }

        if (empty($rows) && empty($data['photos'])) {
            return;
        }

        $this->titleWithCounter($pdf, $outputLangs->transnoentities('TicketSheetDeclarationSection'), '', $size, $this->accent);

        foreach ($rows as $row) {
            $this->labelRow($pdf, $row['label'], $row['text'], $size);
        }

        $this->photoGrid($pdf, $data['photos'], $outputLangs, $size);
    }

    /**
     * One line of the declaration: its label on the left, its value on the right
     *
     * @param  TCPDF  $pdf   PDF handler
     * @param  string $label Label
     * @param  string $text  Value
     * @param  float  $size  Font size
     * @return void
     */
    protected function labelRow($pdf, string $label, string $text, float $size)
    {
        $pad        = 3;
        $labelWidth = self::LABEL_WIDTH - 4;
        $valueX     = $this->marge_gauche + self::LABEL_WIDTH;
        $valueWidth = $this->contentWidth($pdf) - self::LABEL_WIDTH;
        $text       = $this->printable($pdf, $text);

        // Height of the line, measured with the fonts it is drawn with
        $pdf->SetFont('', 'B', $size - 0.5);
        $labelHeight = $pdf->getNumLines($label, $labelWidth) * self::LINE;
        $pdf->SetFont('', '', $size - 0.5);
        $valueHeight = $pdf->getNumLines($text, $valueWidth) * self::LINE;

        // A value longer than a page flows over the next ones, MultiCell keeping its column
        $this->checkPageBreak($pdf, max($labelHeight, $valueHeight) + (2 * $pad));

        $y         = $pdf->GetY();
        $startPage = $pdf->getPage();

        $pdf->SetFont('', 'B', $size - 0.5);
        $pdf->SetTextColor($this->ink[0], $this->ink[1], $this->ink[2]);
        $pdf->MultiCell($labelWidth, self::LINE, $label, 0, 'L', false, 1, $this->marge_gauche, $y + $pad, true, 0, false, true, 0, 'T');
        $labelBottom = $pdf->GetY();

        $pdf->SetFont('', '', $size - 0.5);
        $pdf->SetTextColor($this->inkSoft[0], $this->inkSoft[1], $this->inkSoft[2]);
        $pdf->MultiCell($valueWidth, self::LINE, $text, 0, 'L', false, 1, $valueX, $y + $pad, true, 0, false, true, 0, 'T');
        $valueBottom = $pdf->GetY();
        $pdf->SetTextColor(0, 0, 0);

        $bottom = ($pdf->getPage() === $startPage ? max($labelBottom, $valueBottom) : $valueBottom) + $pad;
        $this->hairline($pdf, $bottom);
        $pdf->SetXY($this->marge_gauche, $bottom);
    }

    /**
     * Photos of the ticket, each fitted in a frame, a few on a line
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  string[]  $photos      Full paths of the images
     * @param  Translate $outputLangs Lang object for output
     * @param  float     $size        Font size
     * @return void
     */
    protected function photoGrid($pdf, array $photos, Translate $outputLangs, float $size)
    {
        if (empty($photos)) {
            return;
        }

        $gap   = 4;
        $width = ($this->contentWidth($pdf) - ((self::PHOTO_COLUMNS - 1) * $gap)) / self::PHOTO_COLUMNS;

        // The label never ends a page alone, the first line of photos comes with it
        $this->reserveSpace($pdf, 10 + self::PHOTO_HEIGHT + $gap);
        $this->kicker($pdf, $this->marge_gauche, $pdf->GetY() + 3, $this->contentWidth($pdf), $outputLangs->transnoentities('TicketSheetPhotos') . ' (' . count($photos) . ')', $size, $this->accent);
        $pdf->SetXY($this->marge_gauche, $pdf->GetY() + 10);

        foreach (array_chunk($photos, self::PHOTO_COLUMNS) as $line) {
            $this->reserveSpace($pdf, self::PHOTO_HEIGHT + $gap);

            $y = $pdf->GetY();
            $x = $this->marge_gauche;
            foreach ($line as $photo) {
                $this->card($pdf, $x, $y, $width, self::PHOTO_HEIGHT, $this->surface);
                $this->drawImageInBox($pdf, $photo, $x + 1.5, $y + 1.5, $width - 3, self::PHOTO_HEIGHT - 3);
                $x += $width + $gap;
            }

            $pdf->SetXY($this->marge_gauche, $y + self::PHOTO_HEIGHT + $gap);
        }
    }

    /**
     * Section of the QQOQCCP analysis, as the QQOQCCP document prints it, or a line saying it is not filled yet
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  Translate $outputLangs Lang object for output
     * @param  float     $size        Font size
     * @param  array     $data        Data of the document, from gatherSheetData()
     * @return void
     */
    protected function sectionSheetAnalysis($pdf, Translate $outputLangs, float $size, array $data)
    {
        $counter = $outputLangs->transnoentities('TicketSheetQuestionsFilled', (string) $data['filled'], (string) count($data['fields']));
        $this->titleWithCounter($pdf, $outputLangs->transnoentities('QQOQCPTitle'), $counter, $size, $this->accent, 50);

        if (empty($data['filled'])) {
            $this->emptyCard($pdf, $outputLangs->transnoentities('TicketSheetAnalysisEmpty'), $size);
            return;
        }

        foreach ($data['fields'] as $field) {
            $this->analysisRow($pdf, $field, $outputLangs, $size);
        }
    }

    /**
     * Sections of the actions, as the QQOQCCP document prints them, or one line saying there is none yet
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  Ticket    $object      Ticket of the document
     * @param  Translate $outputLangs Lang object for output
     * @param  float     $size        Font size
     * @param  array     $data        Data of the document, from gatherSheetData()
     * @return void
     */
    protected function sectionSheetActions($pdf, $object, Translate $outputLangs, float $size, array $data)
    {
        // Without the project module the ticket has no action, the sheet leaves them out as the QQOQCCP document does
        if (!$data['withActions']) {
            return;
        }

        $total = 0;
        foreach ($data['actions'] as $actions) {
            $total += count($actions);
        }

        // One block rather than an empty one per type: a ticket without a project says how to add them
        if ($total == 0) {
            $this->titleWithCounter($pdf, $outputLangs->transnoentities('TicketActionsTab'), '', $size, $this->correctiveColor);
            $this->emptyCard($pdf, $outputLangs->transnoentities(empty($object->fk_project) ? 'TicketActionsNeedProject' : 'NoActionsYet'), $size);
            return;
        }

        foreach (digiriskdolibarr_ticket_action_sections() as $type => $section) {
            $this->sectionActions($pdf, $outputLangs->transnoentities($section['titleKey']), $data['actions'][$type] ?? [], $data['tags'], $outputLangs, $size, $outputLangs->transnoentities('NoActionsYet'), $this->actionTypeColor($type));
        }
    }

    /**
     * Section of the events of the agenda of the ticket, from the oldest
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  Translate $outputLangs Lang object for output
     * @param  float     $size        Font size
     * @param  array     $data        Data of the document, from gatherSheetData()
     * @return void
     */
    protected function sectionEvents($pdf, Translate $outputLangs, float $size, array $data)
    {
        $count   = count($data['events']);
        $counter = $count > 0 ? $outputLangs->transnoentities('TicketSheetEventsCount', (string) $count) : '';
        $this->titleWithCounter($pdf, $outputLangs->transnoentities('TicketSheetEventsSection'), $counter, $size, $this->accentAlt);

        if ($count == 0) {
            $this->emptyCard($pdf, $outputLangs->transnoentities('TicketSheetNoEvent'), $size);
            return;
        }

        foreach ($data['events'] as $event) {
            $this->eventRow($pdf, $event, $size);
        }
    }

    /**
     * One event: its date and its author on the left, its type, its title and its note on the right
     *
     * @param  TCPDF $pdf   PDF handler
     * @param  array $event Event, from events()
     * @param  float $size  Font size
     * @return void
     */
    protected function eventRow($pdf, array $event, float $size)
    {
        $pad        = 2.6;
        $leftWidth  = self::LABEL_WIDTH - 8;
        $valueX     = $this->marge_gauche + self::LABEL_WIDTH;
        $valueWidth = $this->contentWidth($pdf) - self::LABEL_WIDTH;
        $event['title'] = $this->printable($pdf, $event['title']);
        $event['note']  = $this->printable($pdf, $event['note']);

        // Height of the line, measured with the fonts it is drawn with
        $pdf->SetFont('', '', $size - 2);
        $leftHeight = 4.6 + ($event['author'] !== '' ? $pdf->getNumLines($event['author'], $leftWidth) * 3.8 : 0);
        $pdf->SetFont('', 'B', $size - 0.5);
        $valueHeight = 5 + ($event['title'] !== '' ? $pdf->getNumLines($event['title'], $valueWidth) * 4.8 : 0);
        $pdf->SetFont('', '', $size - 1.5);
        $valueHeight += $event['note'] !== '' ? 0.8 + ($pdf->getNumLines($event['note'], $valueWidth) * 4) : 0;

        // A note longer than a page flows over the next ones, MultiCell keeping its column
        $this->checkPageBreak($pdf, max($leftHeight, $valueHeight) + (2 * $pad));

        $y         = $pdf->GetY();
        $startPage = $pdf->getPage();

        // A dot of the timeline before the event
        $pdf->SetFillColor($this->accentAlt[0], $this->accentAlt[1], $this->accentAlt[2]);
        $pdf->Circle($valueX - 4, $y + $pad + 2.2, 1.1, 0, 360, 'F');

        $pdf->SetFont('', 'B', $size - 1);
        $pdf->SetTextColor($this->ink[0], $this->ink[1], $this->ink[2]);
        $pdf->SetXY($this->marge_gauche, $y + $pad);
        $pdf->Cell($leftWidth, 4.6, $event['date'], 0, 1, 'L');
        if ($event['author'] !== '') {
            $pdf->SetFont('', '', $size - 2);
            $pdf->SetTextColor($this->inkMuted[0], $this->inkMuted[1], $this->inkMuted[2]);
            $pdf->MultiCell($leftWidth, 3.8, $event['author'], 0, 'L', false, 1, $this->marge_gauche, $y + $pad + 4.6, true, 0, false, true, 0, 'T');
        }
        $leftBottom = $pdf->GetY();

        $this->kicker($pdf, $valueX, $y + $pad, $valueWidth, $event['type'], $size, $this->accentAlt);
        $cursor = $y + $pad + 5;
        if ($event['title'] !== '') {
            $pdf->SetFont('', 'B', $size - 0.5);
            $pdf->SetTextColor($this->ink[0], $this->ink[1], $this->ink[2]);
            $pdf->MultiCell($valueWidth, 4.8, $event['title'], 0, 'L', false, 1, $valueX, $cursor, true, 0, false, true, 0, 'T');
            $cursor = $pdf->GetY();
        }
        if ($event['note'] !== '') {
            $pdf->SetFont('', '', $size - 1.5);
            $pdf->SetTextColor($this->inkSoft[0], $this->inkSoft[1], $this->inkSoft[2]);
            $pdf->MultiCell($valueWidth, 4, $event['note'], 0, 'L', false, 1, $valueX, $cursor + 0.8, true, 0, false, true, 0, 'T');
            $cursor = $pdf->GetY();
        }
        $pdf->SetTextColor(0, 0, 0);

        $bottom = ($pdf->getPage() === $startPage ? max($leftBottom, $cursor) : $cursor) + $pad;
        $this->hairline($pdf, $bottom);
        $pdf->SetXY($this->marge_gauche, $bottom);
    }

    /**
     * Section of the signature: the conditions the declarant accepted, then a card per signature. A ticket not signed
     * gets an empty frame, to be signed on paper
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  Translate $outputLangs Lang object for output
     * @param  float     $size        Font size
     * @param  array     $data        Data of the document, from gatherSheetData()
     * @return void
     */
    protected function sectionSignature($pdf, Translate $outputLangs, float $size, array $data)
    {
        $this->titleWithCounter($pdf, $outputLangs->transnoentities('TicketSheetSignatureSection'), '', $size, $this->accent, self::SIGNATURE_HEIGHT + 20);

        if ($data['condition'] !== '') {
            $this->labelRow($pdf, $outputLangs->transnoentities('ConditionMessage'), $data['condition'], $size);
            $pdf->Ln(3);
        }

        $signatures = $data['signatures'] ?: [['name' => $data['declarant'], 'date' => '', 'image' => '']];
        foreach ($signatures as $signature) {
            $this->signatureCard($pdf, $signature, $outputLangs, $size);
        }
    }

    /**
     * Card of a signature: the signatory and the date on the left, the drawing fitted in a white frame on the right
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  array     $signature   Signature, from signatures()
     * @param  Translate $outputLangs Lang object for output
     * @param  float     $size        Font size
     * @return void
     */
    protected function signatureCard($pdf, array $signature, Translate $outputLangs, float $size)
    {
        $height    = self::SIGNATURE_HEIGHT;
        $width     = $this->contentWidth($pdf);
        $boxWidth  = 74;
        $boxHeight = $height - 8;
        $boxX      = $this->marge_gauche + $width - $boxWidth - 4;
        $textX     = $this->marge_gauche + self::CARD_PAD + 1.6;
        $textWidth = $boxX - $textX - 4;

        $this->reserveSpace($pdf, $height + 4);
        $y = $pdf->GetY();

        $this->card($pdf, $this->marge_gauche, $y, $width, $height, $this->surface);
        $this->card($pdf, $this->marge_gauche, $y, 1.6, $height, $this->accent, 0.8);

        $this->kicker($pdf, $textX, $y + self::CARD_PAD, $textWidth, $outputLangs->transnoentities('TicketSheetDeclarant'), $size, $this->accent);

        $pdf->SetFont('', 'B', $size + 1);
        $pdf->SetTextColor($this->ink[0], $this->ink[1], $this->ink[2]);
        $pdf->MultiCell($textWidth, 5.5, $signature['name'] ?: '-', 0, 'L', false, 1, $textX, $y + self::CARD_PAD + 6, true, 0, false, true, 11, 'T');

        if ($signature['image'] === '') {
            $state = $outputLangs->transnoentities('TicketSheetNotSigned');
        } else {
            $state = $signature['date'] !== '' ? $outputLangs->transnoentities('TicketSheetSignedOn', $signature['date']) : $outputLangs->transnoentities('TicketSheetSigned');
        }
        $pdf->SetFont('', $signature['image'] === '' ? 'I' : '', $size - 1);
        $pdf->SetTextColor($this->inkSoft[0], $this->inkSoft[1], $this->inkSoft[2]);
        $pdf->SetXY($textX, $pdf->GetY() + 1);
        $pdf->Cell($textWidth, 5, $state, 0, 0, 'L');
        $pdf->SetTextColor(0, 0, 0);

        $boxY = $y + 4;
        $this->card($pdf, $boxX, $boxY, $boxWidth, $boxHeight, [255, 255, 255], 1.8);

        $imageSize = $signature['image'] !== '' ? @getimagesizefromstring($signature['image']) : false;
        if (!empty($imageSize[0]) && !empty($imageSize[1])) {
            $scale       = min(($boxWidth - 4) / $imageSize[0], ($boxHeight - 4) / $imageSize[1]);
            $imageWidth  = $imageSize[0] * $scale;
            $imageHeight = $imageSize[1] * $scale;
            $pdf->Image('@' . $signature['image'], $boxX + (($boxWidth - $imageWidth) / 2), $boxY + (($boxHeight - $imageHeight) / 2), $imageWidth, $imageHeight);
        }

        $pdf->SetXY($this->marge_gauche, $y + $height + 4);
    }

    /**
     * Card saying a section has nothing to print yet
     *
     * @param  TCPDF  $pdf  PDF handler
     * @param  string $text Text of the card
     * @param  float  $size Font size
     * @return void
     */
    protected function emptyCard($pdf, string $text, float $size)
    {
        $this->reserveSpace($pdf, 16);

        $y     = $pdf->GetY();
        $width = $this->contentWidth($pdf);

        $this->card($pdf, $this->marge_gauche, $y, $width, 12, $this->surface);
        $pdf->SetFont('', 'I', $size - 1);
        $pdf->SetTextColor($this->inkMuted[0], $this->inkMuted[1], $this->inkMuted[2]);
        $pdf->SetXY($this->marge_gauche, $y);
        $pdf->Cell($width, 12, $text, 0, 0, 'C');
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetXY($this->marge_gauche, $y + 16);
    }
}
