<?php
/* Copyright (C) 2022-2023 EVARISK <dev@evarisk.com>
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
 *	\file       core/modules/digiriskdolibarr/digiriskdocuments/projectdocument/pdf_papripact_a3_synthesis_projectdocument.modules.php
 *	\ingroup    digiriskdolibarr
 *	\brief      File of class to generate project document papripact_a3_synthesis: the PAPRIPACT in the style of the PDF
 *	            documents of the DU, a title band, key figures, then the corrective actions grouped by risk level
 */

require_once DOL_DOCUMENT_ROOT . '/core/modules/project/modules_project.php';
require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
require_once DOL_DOCUMENT_ROOT . '/projet/class/task.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/extrafields.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/company.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/pdf.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/functions2.lib.php';

// Load Saturne libraries: a page of the core, such as the project card, does not load them
dol_include_once('/saturne/lib/dolibarr.lib.php');

require_once __DIR__ . '/../modules_digiriskdolibarrpdfdocument.php';
require_once __DIR__ . '/../../../../../class/digiriskelement.class.php';
require_once __DIR__ . '/../../../../../class/riskanalysis/risk.class.php';
require_once __DIR__ . '/../../../../../class/riskanalysis/riskassessment.class.php';
require_once __DIR__ . '/../../../../../lib/digiriskdolibarr_actionplan.lib.php';

/**
 *	Class to manage generation of project document papripact_a3_synthesis
 *
 *	It runs next to papripact_a3_paysage, the former layout, until it replaces it: the documents configuration page sets
 *	which one the action plan prints, the project card offers both
 */
class pdf_papripact_a3_synthesis_projectdocument extends ModelePDFDigiriskDolibarrDocument
{
	/**
	 * @var string Document type
	 */
	public string $document_type = 'papripact_a3_synthesis_projectdocument';

	/**
	 * Side of the danger category picto, in mm
	 */
	const CATEGORY_PICTO_SIZE = 6.5;

	/**
	 * Air above and below the content of a row, in mm
	 */
	const ROW_VPAD = 1.4;

	/**
	 * Minimal height of a row, in mm: a one line action keeps room for its pills
	 */
	const ROW_MIN_HEIGHT = 8;

	/**
	 * Line height of the texts of the table, in font size: tighter than the 1.25 of TCPDF, a row reads as one block
	 */
	const TABLE_LINE_HEIGHT = 1.1;

	/**
	 * Height of the pills and of the initials circle of a row, in mm
	 */
	const PILL_HEIGHT   = 4.6;
	const CIRCLE_HEIGHT = 5.2;

	/**
	 * Lines kept of the long texts of a row: a row never grows past a page
	 */
	const LABEL_MAX_LINES       = 14;
	const DESCRIPTION_MAX_LINES = 16;
	const COMMENT_MAX_LINES     = 8;

	/**
	 * @var array<string, float> Width of each column of the table, in mm, in their order
	 */
	protected array $columns = [
		'action'      => 88,
		'element'     => 38,
		'start'       => 22,
		'end'         => 22,
		'workload'    => 16,
		'budget'      => 20,
		'progress'    => 22,
		'user'        => 14,
		'risk'        => 60,
		'description' => 74,
		'cotation'    => 16,
	];

	/**
	 * @var array Header of the table, filled once the output language is known
	 */
	protected array $tableHeader = [];

	/**
	 * @var string Title of the continuation pages, printed above the table
	 */
	protected string $runningTitle = '';

	/**
	 * @var string Subtitle of the continuation pages, on their right
	 */
	protected string $runningMeta = '';

	/**
	 * @var array Group currently printed, its pill is repeated on top of a continuation page ['label', 'count', 'fill', 'ink']
	 */
	protected array $currentGroup = [];

	/**
	 * @var int Print the cotation and the risk levels in their colors (DIGIRISKDOLIBARR_PROJECTDOCUMENT_DISPLAY_RISKASSESSMENT_COLOR)
	 */
	protected int $levelColors = 1;

	/**
	 * @var Translate|null Lang object of the document being written
	 */
	protected ?Translate $outputLangs = null;

	/**
	 * @var array Texts of the cells already laid out, from textItem()
	 */
	protected array $textCache = [];

	/**
	 *	Constructor
	 *
	 *  @param		DoliDB		$db      Database handler
	 */
	public function __construct($db)
	{
		global $langs, $mysoc;

		// Translations
		$langs->loadLangs(['main', 'projects', 'companies']);

		parent::__construct($db, $this->module, $this->document_type);

		$this->name        = 'PAPRIPACT-A3-SYNTHESE';
		$this->description = $langs->trans('DocumentModelPapripactA3Synthesis');
		$this->version     = '2.0.0';

		// A3 landscape
		$this->orientation  = 'L';
		$this->page_largeur = 420;
		$this->page_hauteur = 297;
		$this->format       = [$this->page_largeur, $this->page_hauteur];
		$this->marge_gauche = 14;
		$this->marge_droite = 14;
		$this->marge_haute  = 14;
		$this->marge_basse  = 14;

		// Get source company
		$this->emetteur = $mysoc;
		if (!$this->emetteur->country_code) {
			$this->emetteur->country_code = substr($langs->defaultlang, -2); // By default if not defined
		}
	}

	/**
	 * Function to build a document on disk using the generic pdf module.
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
		global $action, $conf, $hookmanager, $langs, $moduleNameLowerCase;

		if (empty($moreParam)) {
			$moreParam = $objectDocument->context['moreparams'] ?? [];
		}

		$object = $moreParam['object'];

		if (empty($moduleNameLowerCase)) {
			$moduleNameLowerCase = $objectDocument->module;
		}

		// Add PDF generation hook
		$hookmanager->initHooks(['pdfgeneration']);

		$outputLangs->loadLangs(['main', 'projects', 'digiriskdolibarr@digiriskdolibarr']);
		$this->outputLangs = $outputLangs;

		if (empty($conf->projet->dir_output)) {
			$this->error = $langs->transnoentities('ErrorConstantNotDefined', 'PROJECT_OUTPUTDIR');
			return 0;
		}

		$numberingModules = ['digiriskdolibarrdocuments/projectdocument' => $conf->global->DIGIRISKDOLIBARR_PROJECTDOCUMENT_ADDON];
		list($refModName) = saturne_require_objects_mod($numberingModules, 'digiriskdolibarr');

		$objectDocumentRef    = $refModName->getNextValue($objectDocument);
		$objectDocument->ref  = $objectDocumentRef;
		$objectDocument->type = $this->document_type;
		$objectDocumentID     = $objectDocument->create($moreParam['user'], 1, $object);

		$objectDocument->fetch($objectDocumentID);

		$objectDocumentRef = dol_sanitizeFileName($objectDocument->ref);
		$isSpecimen        = !empty($moreParam['specimen']);

		// A generated report is filed with the project it reports on, a specimen has no
		// project: file it in the module directory, where the admin preview looks for it
		if ($isSpecimen && ($moreParam['zone'] ?? '') == 'public') {
			$dir = getMultidirOutput($objectDocument, $objectDocument->module) . '/' . $objectDocument->element . '/public_specimen';
		} else {
			$dir = $conf->projet->dir_output . '/' . (dol_strlen($object->ref) > 0 ? $object->ref : '');
		}

		if (!file_exists($dir) && dol_mkdir($dir) < 0) {
			$this->error = $langs->transnoentities('ErrorCanNotCreateDir', $dir);
			return -1;
		}

		$societyName = preg_replace('/\./', '_', getDolGlobalString('MAIN_INFO_SOCIETE_NOM'));

		$date       = dol_print_date(dol_now(), 'dayxcard');
		$newFileTmp = $date . (dol_strlen($object->ref) > 0 ? '_' . $object->ref : '') . '_' . $objectDocumentRef . '_' .  $societyName;
		if ($isSpecimen) {
			$newFileTmp .= '_specimen';
		}
		$newFileTmp = str_replace(' ', '_', $newFileTmp);
		$fileName   = dol_sanitizeFileName($newFileTmp) . '.pdf';
		$file       = $dir . '/' . $fileName;

		$objectDocument->setValueFrom('last_main_doc', $fileName, '', null, '', '', $moreParam['user'], '', '');
		if (!empty($objectDocument->error)) {
			$objectDocument->errors[] = $objectDocument->ref;
			setEventMessages($objectDocument->error, $objectDocument->errors, 'errors');
			return -1;
		}

		$parameters = ['file' => $file, 'object' => $object, 'outputlangs' => $outputLangs];
		$hookmanager->executeHooks('beforePDFCreation', $parameters, $object, $action); // Note that $action and $object may have been modified by some hooks

		$data   = $this->gatherData($object, $outputLangs, $moreParam);
		$result = $this->writePdf($object, $outputLangs, $file, $data);
		if ($result < 0) {
			return $result;
		}

		// Add pdfgeneration hook
		$hookmanager->initHooks(['pdfgeneration']);
		$parameters = ['file' => $file, 'object' => $object, 'outputlangs' => $outputLangs];
		$reshook    = $hookmanager->executeHooks('afterPDFCreation', $parameters, $this, $action); // Note that $action and $object may have been modified by some hooks
		if ($reshook < 0) {
			$this->error  = $hookmanager->error;
			$this->errors = $hookmanager->errors;
		}

		dolChmod($file);

		$this->result = ['fullpath' => $file];

		return 1; // No error
	}

	/**
	 * Read the corrective actions the document prints, with their risk, and the figures summing them up
	 *
	 * @param  Project   $object      Project of the action plan
	 * @param  Translate $outputLangs Lang object for output
	 * @param  array     $moreParam   More param: actionPlanProjectIds, actionPlanFilters
	 * @return array                  Rows grouped by risk level, key figures, counts by level and by Kanban column, period
	 * @throws Exception
	 */
	protected function gatherData($object, Translate $outputLangs, array $moreParam): array
	{
		global $conf;

		$task           = new Task($this->db);
		$extrafields    = new ExtraFields($this->db);
		$riskassessment = new RiskAssessment($this->db);

		$extrafields->fetch_name_optionals_label($task->table_element);

		// The PAPRIPACT may be spread over several projects, one per year
		if (!empty($moreParam['actionPlanProjectIds'])) {
			$lines = digiriskActionPlanGetTasks($task, $moreParam['actionPlanProjectIds'], $extrafields);
		} else {
			$lines = $task->getTasksArray(null, null, $object->id, 0, 0, '', '-1', '', 0, 0, $extrafields);
		}

		if (!$object->id > 0) {  // Special case when used with object = specimen, we may return all lines
			$lines = array_slice($lines, 0, min(5, count($lines)));
		}

		// The document follows the criteria applied on the action plan screen (displayed year, GP/UT, risk level, tags)
		$filters = $moreParam['actionPlanFilters'] ?? [];
		if (!empty($filters) && digiriskActionPlanHasCriteria($filters)) {
			$keptTaskIDs = digiriskActionPlanFilterTasks($this->db, array_map(function ($line) {
				return (int) $line->id;
			}, $lines), $filters);
			$keptTaskMap = array_flip($keptTaskIDs);
			$lines       = array_values(array_filter($lines, function ($line) use ($keptTaskMap) {
				return isset($keptTaskMap[(int) $line->id]);
			}));
		}
		$object->lines = $lines;

		// The progress pill takes the color of the Kanban column the action stands in
		$kanbanColumns     = digiriskActionPlanGetKanbanColumns($this->db);
		$this->levelColors = getDolGlobalInt('DIGIRISKDOLIBARR_PROJECTDOCUMENT_DISPLAY_RISKASSESSMENT_COLOR');

		$today         = dol_print_date(dol_now(), 'dayrfc');
		$elementLabels = [];
		$rows          = [];
		$levelCounts   = [4 => 0, 3 => 0, 2 => 0, 1 => 0, 0 => 0];
		$columnCounts  = array_fill(0, count($kanbanColumns), 0);
		$totals        = ['count' => 0, 'progress' => 0, 'done' => 0, 'late' => 0, 'budget' => 0.0, 'workload' => 0];

		foreach ($lines as $line) {
			$line->fetch_optionals();

			// A corrective action is not necessarily linked to a risk
			$risk           = new Risk($this->db);
			$fkRisk         = (int) ($line->array_options['options_fk_risk'] ?? 0);
			$lastEvaluation = null;
			if ($fkRisk > 0 && $risk->fetch($fkRisk) > 0) {
				$evaluations = $riskassessment->fetchFromParent($risk->id, 1);
				if (is_array($evaluations) && !empty($evaluations)) {
					$lastEvaluation = array_shift($evaluations);
				}
			} else {
				$fkRisk = 0;
			}

			$row = [
				'ref'          => (string) $line->ref,
				'label'        => (string) $line->label,
				'elementRef'   => '',
				'elementLabel' => '',
				'dateStart'    => (int) $line->date_start,
				'dateEnd'      => (int) $line->date_end,
				'workload'     => (int) $line->planned_workload,
				'budget'       => (float) $line->budget_amount,
				'progress'     => max(0, min(100, (int) $line->progress)),
				'initials'     => '',
				'riskRef'      => '',
				'category'     => '',
				'picto'        => '',
				'description'  => '',
				'comment'      => '',
				'cotation'     => -1,
				'cotationText' => '',
				'level'        => 0,
			];

			if ($fkRisk > 0) {
				$riskType        = $risk->type ?: 'risk';
				$categoryName    = $risk->getDangerCategoryName($risk, $riskType);
				$row['riskRef']  = (string) $risk->ref;
				$row['category'] = ($categoryName === -1) ? '' : (string) $categoryName;
				$row['picto']    = $this->categoryPictoPath($risk, $risk);

				// A description prefilled with the category name would only repeat it
				$description        = trim(saturne_flatten_wysiwyg_blocks($risk->description, true));
				$row['description'] = ($description == $row['category']) ? '' : $description;

				$cotation            = is_object($lastEvaluation) ? (int) $lastEvaluation->cotation : 0;
				$row['cotation']     = $cotation;
				$row['cotationText'] = $risk->getCotationLabel($cotation, is_object($lastEvaluation) ? $lastEvaluation->method : null);
				$row['level']        = digiriskActionPlanGetScaleFromCotation($cotation);

				// The comment of the last assessment, dated as in the other risk documents
				if (is_object($lastEvaluation)) {
					$comment        = trim(saturne_flatten_wysiwyg_blocks($lastEvaluation->comment, true));
					$assessmentDate = (getDolGlobalInt('DIGIRISKDOLIBARR_SHOW_RISKASSESSMENT_DATE') && !empty($lastEvaluation->date_riskassessment)) ? $lastEvaluation->date_riskassessment : $lastEvaluation->date_creation;
					if (dol_strlen($comment) && !empty($assessmentDate) && !getDolGlobalInt('DIGIRISKDOLIBARR_RISKASSESSMENT_HIDE_DATE_IN_DOCUMENT')) {
						$comment = dol_print_date($assessmentDate, 'dayreduceformat', 'tzuser', $outputLangs) . ' : ' . $comment;
					}
					$row['comment'] = $comment;
				}

				// GP/UT carrying the risk: the same element carries many risks, resolve it once
				$elementID = (int) $risk->fk_element;
				if ($elementID > 0) {
					if (!isset($elementLabels[$elementID])) {
						$digiriskElement           = new DigiriskElement($this->db);
						$elementLabels[$elementID] = $digiriskElement->fetch($elementID) > 0 ? [(string) $digiriskElement->ref, (string) $digiriskElement->label] : ['', ''];
					}
					[$row['elementRef'], $row['elementLabel']] = $elementLabels[$elementID];
				}
			}

			// A task has not necessarily a TASKEXECUTIVE contact
			$contacts = $line->liste_contact(-1, 'internal');
			foreach (is_array($contacts) ? $contacts : [] as $contact) {
				if (!empty($contact) && $contact['code'] == 'TASKEXECUTIVE') {
					$row['initials'] = dol_strtoupper(dol_substr($contact['firstname'] ?? '', 0, 1) . dol_substr($contact['lastname'] ?? '', 0, 1));
				}
			}

			// Late as on the action plan screen: due before today and not done
			$row['done'] = $row['progress'] >= 100;
			$row['late'] = !$row['done'] && $row['dateEnd'] > 0 && dol_print_date($row['dateEnd'], 'dayrfc') < $today;

			$column       = digiriskActionPlanGetColumnForProgress($kanbanColumns, $row['progress']);
			$columnIndex  = array_search($column, $kanbanColumns, true);
			$row['color'] = $this->hexColor((string) ($column['color'] ?? '')) ?: [153, 153, 153];
			if ($columnIndex !== false) {
				$columnCounts[$columnIndex]++;
			}

			$levelCounts[$row['level']]++;
			$totals['count']++;
			$totals['progress'] += $row['progress'];
			$totals['done']     += $row['done'] ? 1 : 0;
			$totals['late']     += $row['late'] ? 1 : 0;
			$totals['budget']   += $row['budget'];
			$totals['workload'] += $row['workload'];

			$rows[] = $row;
		}

		// The most serious risks first
		usort($rows, function ($first, $second) {
			return $second['cotation'] <=> $first['cotation'];
		});
		$groups = [];
		foreach ($rows as $row) {
			$groups[$row['level']][] = $row;
		}

		$states = [];
		foreach ($kanbanColumns as $index => $column) {
			$states[] = [
				'label' => dol_html_entity_decode((string) $column['label'], ENT_QUOTES | ENT_HTML5),
				'count' => $columnCounts[$index],
				'fill'  => $this->hexColor((string) $column['color']) ?: [153, 153, 153],
			];
		}

		$average       = $totals['count'] > 0 ? (int) round($totals['progress'] / $totals['count']) : 0;
		$averageColumn = digiriskActionPlanGetColumnForProgress($kanbanColumns, $average);

		return [
			'groups'      => $groups,
			'levelCounts' => $levelCounts,
			'states'      => $states,
			'totals'      => $totals,
			'average'     => $average,
			'averageFill' => $this->hexColor((string) ($averageColumn['color'] ?? '')) ?: [153, 153, 153],
			'year'        => (int) ($moreParam['actionPlanFilters']['year'] ?? 0),
			'currency'    => $conf->currency,
		];
	}

	/**
	 * Draw the document and save it
	 *
	 * @param  Project   $object      Project of the action plan
	 * @param  Translate $outputLangs Lang object for output
	 * @param  string    $file        Full path of the file to write
	 * @param  array     $data        Data of the document, from gatherData()
	 * @return int                    1 = OK, < 0 = KO
	 */
	protected function writePdf($object, Translate $outputLangs, string $file, array $data): int
	{
		$size    = pdf_getPDFFontSize($outputLangs);
		$title   = 'PAPRIPACT' . ($data['year'] > 0 ? ' ' . $data['year'] : '');
		$company = getDolGlobalString('MAIN_INFO_SOCIETE_NOM');

		$hasRef  = dol_strlen((string) $object->ref) > 0;

		$pdf = $this->openPdf($object, $outputLangs, $title . ($hasRef ? ' - ' . $object->ref : ''));
		$pdf->SetKeyWords($outputLangs->convToOutputCharset((string) $object->ref) . ' ' . $outputLangs->transnoentities('Project'));

		$this->runningTitle = $title . ($company !== '' ? ' · ' . $company : '');
		$this->runningMeta  = $hasRef ? $outputLangs->transnoentities('Project') . ' ' . $object->ref : '';
		$this->footerText   = implode(' · ', array_filter([$this->runningTitle, $this->runningMeta, $outputLangs->transnoentities('DigiriskSynthesisGeneratedAt') . ' ' . dol_print_date(dol_now(), 'dayhour', 'tzuser', $outputLangs)]));
		$this->tableHeader  = [
			$outputLangs->transnoentities('Actions'),
			$outputLangs->transnoentities('ActionPlanElement'),
			['text' => $outputLangs->transnoentities('DateStart'), 'align' => 'C'],
			['text' => $outputLangs->transnoentities('Deadline'), 'align' => 'C'],
			['text' => 'CTP (h)', 'align' => 'C'],
			['text' => $outputLangs->transnoentities('Budget'), 'align' => 'R'],
			['text' => 'ARD (%)', 'align' => 'C'],
			['text' => 'Resp.', 'align' => 'C'],
			$outputLangs->transnoentities('Risk'),
			$outputLangs->transnoentities('PapripactRiskDescriptionAssessment'),
			['text' => 'Cot.', 'align' => 'C'],
		];

		$this->band($pdf, $object, $outputLangs, $size, $title, $company, $data);
		$this->summary($pdf, $outputLangs, $size, $data);
		$this->publicNote($pdf, $object, $outputLangs, $size);
		$this->actionTable($pdf, $outputLangs, $size, $data);

		// A long action plan spreads over several pages: each one gets its footer and its number
		$this->writeFooter($pdf);

		try {
			$pdf->Output($file, 'F');
		} catch (Exception $exception) {
			$this->error = 'Erreur PDF : ' . $exception->getMessage();
			return -1;
		}

		return 1;
	}

	/**
	 * Title band of the first page: the company, the title, the full name of the PAPRIPACT, the project and its period
	 *
	 * @param  TCPDF     $pdf         PDF handler
	 * @param  Project   $object      Project of the action plan
	 * @param  Translate $outputLangs Lang object for output
	 * @param  float     $size        Font size
	 * @param  string    $title       Title of the document
	 * @param  string    $company     Name of the company
	 * @param  array     $data        Data of the document, from gatherData()
	 * @return void
	 */
	protected function band($pdf, $object, Translate $outputLangs, float $size, string $title, string $company, array $data)
	{
		$pageWidth  = $pdf->GetPageWidth();
		$textWidth  = $this->contentWidth($pdf);
		$white      = [255, 255, 255];
		$light      = $this->tint($this->accent, 0.62);
		$bandHeight = 52;

		// The logo sits on a white card at the right of the band, the texts stop before it
		$logo      = $this->companyLogoPath($object);
		$logoWidth = !empty($logo) ? $this->companyLogoSize($logo, 16, 70)[0] : 0;
		if ($logoWidth > 0) {
			$textWidth -= $logoWidth + 18;
		}

		$pdf->SetAutoPageBreak(false);

		$pdf->SetFillColor($this->accent[0], $this->accent[1], $this->accent[2]);
		$pdf->Rect(0, 0, $pageWidth, $bandHeight, 'F');

		$pdf->SetAlpha(0.10);
		$pdf->SetFillColor(255, 255, 255);
		$pdf->Circle($pageWidth - 30, 4, 52, 0, 360, 'F');
		$pdf->Circle($pageWidth - 110, $bandHeight - 2, 20, 0, 360, 'F');
		$pdf->SetAlpha(1);

		if ($logoWidth > 0) {
			$cardX = $pageWidth - $this->marge_droite - $logoWidth - 10;
			$this->card($pdf, $cardX, 14, $logoWidth + 10, 24, $white, 3);
			$this->companyLogo($pdf, $object, $cardX + 5, 18, 16, 70);
		}

		if ($company !== '') {
			$this->kicker($pdf, $this->marge_gauche, 11, $textWidth, $company, $size + 2, $light);
		}

		$pdf->SetFont('', 'B', $size + 18);
		$pdf->SetTextColor($white[0], $white[1], $white[2]);
		$pdf->SetXY($this->marge_gauche, 16);
		$pdf->Cell($textWidth, 13, $title, 0, 1, 'L');

		$pdf->SetFillColor($white[0], $white[1], $white[2]);
		$pdf->RoundedRect($this->marge_gauche, 31, 26, 1.5, 0.75, '1111', 'F');

		$pdf->SetFont('', 'B', $size + 3);
		$pdf->SetXY($this->marge_gauche, 35);
		$pdf->Cell($textWidth, 7, $this->fitLines($pdf, $outputLangs->transnoentities('PapripactFullName'), $textWidth, 1), 0, 1, 'L');

		// The specimen of the configuration page has neither project nor period
		$meta = [];
		if (dol_strlen((string) $object->ref)) {
			$meta[] = $outputLangs->transnoentities('Project') . ' ' . $object->ref . ($object->title ? ' - ' . $object->title : '');
		}
		$period = $this->periodLabel($object, $outputLangs, $data['year']);
		if ($period !== '') {
			$meta[] = $period;
		}
		$pdf->SetFont('', '', $size);
		$pdf->SetTextColor($light[0], $light[1], $light[2]);
		$pdf->SetXY($this->marge_gauche, 43);
		$pdf->Cell($textWidth, 5, $this->fitLines($pdf, implode('   ·   ', $meta), $textWidth, 1), 0, 1, 'L');

		$pdf->SetTextColor(0, 0, 0);
		$pdf->SetAutoPageBreak(true, self::FOOTER_BAND);
		$pdf->SetXY($this->marge_gauche, $bandHeight + 8);
	}

	/**
	 * Period the document covers: the printed year, else the dates of the project
	 *
	 * @param  Project   $object      Project of the action plan
	 * @param  Translate $outputLangs Lang object for output
	 * @param  int       $year        Year printed, 0 for every year
	 * @return string                 "Du 01/01/2026 au 31/12/2026", "A partir du 01/01/2021" or nothing
	 */
	protected function periodLabel($object, Translate $outputLangs, int $year): string
	{
		$start = $year > 0 ? dol_mktime(0, 0, 0, 1, 1, $year) : (int) $object->date_start;
		$end   = $year > 0 ? dol_mktime(0, 0, 0, 12, 31, $year) : (int) $object->date_end;

		if ($start > 0 && $end > 0) {
			return $outputLangs->transnoentities('DateFromTo', dol_print_date($start, 'day', false, $outputLangs, true), dol_print_date($end, 'day', false, $outputLangs, true));
		}
		if ($start > 0) {
			return $outputLangs->transnoentities('FromDate') . ' ' . dol_print_date($start, 'day', false, $outputLangs, true);
		}

		return '';
	}

	/**
	 * Key figures, then the actions spread by risk level and by Kanban column
	 *
	 * @param  TCPDF     $pdf         PDF handler
	 * @param  Translate $outputLangs Lang object for output
	 * @param  float     $size        Font size
	 * @param  array     $data        Data of the document, from gatherData()
	 * @return void
	 */
	protected function summary($pdf, Translate $outputLangs, float $size, array $data)
	{
		$totals = $data['totals'];

		$this->statTileRow($pdf, [
			['value' => (string) $totals['count'], 'label' => $outputLangs->transnoentities('CorrectiveActions'), 'color' => $this->accent],
			['value' => $data['average'] . ' %', 'label' => $outputLangs->transnoentities('ActionPlanKpiProgress') . "\n" . $outputLangs->transnoentities('ActionPlanKpiProgressDetail', (string) $totals['done'], (string) $totals['count']), 'color' => $this->doneColor],
			['value' => (string) $totals['late'], 'label' => $outputLangs->transnoentities('ActionPlanKpiLate'), 'color' => $totals['late'] > 0 ? $this->accentWarn : $this->inkMuted],
			['value' => price($totals['budget'], 0, $outputLangs, 1, 0, 0, $data['currency']), 'label' => $outputLangs->transnoentities('ActionPlanKpiBudget'), 'color' => $this->accentAlt],
			['value' => (int) round($totals['workload'] / 3600) . ' h', 'label' => $outputLangs->transnoentities('ActionPlanKpiWorkload'), 'color' => $this->accent],
		], 30, $size);

		if ($totals['count'] <= 0) {
			return;
		}

		$levels = [];
		foreach ([4, 3, 2, 1] as $level) {
			$levels[] = ['label' => $outputLangs->transnoentities($this->levelLabelKey($level)), 'count' => $data['levelCounts'][$level], 'fill' => $this->levelBg[$level]];
		}
		if ($data['levelCounts'][0] > 0) {
			// No risk, no color: an outlined segment, set apart from the grey of the low risks
			$levels[] = ['label' => $outputLangs->transnoentities('PapripactPdfNoRisk'), 'count' => $data['levelCounts'][0], 'fill' => [255, 255, 255], 'outline' => true];
		}

		$gap    = 14;
		$width  = ($this->contentWidth($pdf) - $gap) / 2;
		$y      = $pdf->GetY() + 1;
		$bottom = max(
			$this->segmentBar($pdf, $this->marge_gauche, $y, $width, $outputLangs->transnoentities('PapripactPdfByLevel'), $levels, $size),
			$this->segmentBar($pdf, $this->marge_gauche + $width + $gap, $y, $width, $outputLangs->transnoentities('PapripactPdfByState'), $data['states'], $size)
		);

		$pdf->SetXY($this->marge_gauche, $bottom + 4);
	}

	/**
	 * Horizontal bar of rounded segments, one per value, and its legend
	 *
	 * @param  TCPDF  $pdf      PDF handler
	 * @param  float  $x        Left of the bar
	 * @param  float  $y        Top of its title
	 * @param  float  $width    Width of the bar
	 * @param  string $title    Title, above the bar
	 * @param  array  $segments Segments ['label' => string, 'count' => int, 'fill' => array]
	 * @param  float  $size     Font size
	 * @return float            Bottom of the legend
	 */
	protected function segmentBar($pdf, float $x, float $y, float $width, string $title, array $segments, float $size): float
	{
		$this->kicker($pdf, $x, $y, $width, $title, $size + 1);

		$barY   = $y + 7;
		$height = 8;
		$gap    = 1.6;
		$total  = array_sum(array_column($segments, 'count'));

		$filled = array_filter($segments, function ($segment) {
			return $segment['count'] > 0;
		});
		if ($total > 0) {
			// A thin segment keeps a minimal width, taken back from the widest one
			$available = $width - ((count($filled) - 1) * $gap);
			$widths    = [];
			foreach ($filled as $index => $segment) {
				$widths[$index] = max(7, $available * $segment['count'] / $total);
			}
			$overflow = array_sum($widths) - $available;
			if ($overflow > 0) {
				$widest          = array_search(max($widths), $widths, true);
				$widths[$widest] = max(7, $widths[$widest] - $overflow);
			}

			$cursor = $x;
			foreach ($filled as $index => $segment) {
				$this->swatch($pdf, $cursor, $barY, $widths[$index], $height, $segment, min($height / 2, 2.6));
				$pdf->SetFont('', 'B', $size - 1);
				$ink = !empty($segment['outline']) ? $this->inkSoft : $this->inkOn($segment['fill']);
				$pdf->SetTextColor($ink[0], $ink[1], $ink[2]);
				$pdf->SetXY($cursor, $barY);
				$pdf->Cell($widths[$index], $height, (string) $segment['count'], 0, 0, 'C');
				$cursor += $widths[$index] + $gap;
			}
		} else {
			$this->card($pdf, $x, $barY, $width, $height, $this->surface, min($height / 2, 2.6));
		}

		// Legend: every segment, those at zero included, so the reader knows they are empty
		$legendX = $x;
		$legendY = $barY + $height + 3;
		$pdf->SetFont('', '', $size - 1.5);
		foreach ($segments as $segment) {
			$text      = $segment['label'] . '  ' . $segment['count'];
			$itemWidth = 5 + $pdf->GetStringWidth($text) + 7;
			if ($legendX > $x && $legendX + $itemWidth > $x + $width) {
				$legendX  = $x;
				$legendY += 5.5;
			}
			$this->swatch($pdf, $legendX, $legendY + 1, 3.2, 3.2, $segment, 1.6);
			$pdf->SetFont('', '', $size - 1.5);
			$pdf->SetTextColor($this->inkSoft[0], $this->inkSoft[1], $this->inkSoft[2]);
			$pdf->SetXY($legendX + 5, $legendY);
			$pdf->Cell($itemWidth - 5, 5.2, $text, 0, 0, 'L');
			$legendX += $itemWidth;
		}
		$pdf->SetTextColor(0, 0, 0);

		return $legendY + 5.2;
	}

	/**
	 * Rounded shape of a segment or of a pill: filled with its color, or only outlined when it marks an absence
	 *
	 * @param  TCPDF $pdf     PDF handler
	 * @param  float $x       Left
	 * @param  float $y       Top
	 * @param  float $width   Width
	 * @param  float $height  Height
	 * @param  array $segment ['fill' => array, 'outline' => bool]
	 * @param  float $radius  Radius of the corners
	 * @return void
	 */
	protected function swatch($pdf, float $x, float $y, float $width, float $height, array $segment, float $radius)
	{
		if (empty($segment['outline'])) {
			$this->card($pdf, $x, $y, $width, $height, $segment['fill'], $radius);
			return;
		}

		// The stroke is drawn inside the shape, the outlined segment keeps the size of the filled ones
		$pdf->SetDrawColor($this->inkMuted[0], $this->inkMuted[1], $this->inkMuted[2]);
		$pdf->SetLineWidth(0.3);
		$pdf->RoundedRect($x + 0.15, $y + 0.15, $width - 0.3, $height - 0.3, max(0, $radius - 0.15), '1111', 'D');
		$pdf->SetLineWidth(0.2);
		$pdf->SetDrawColor($this->rule[0], $this->rule[1], $this->rule[2]);
	}

	/**
	 * Public note of the project, in a callout above the table
	 *
	 * @param  TCPDF     $pdf         PDF handler
	 * @param  Project   $object      Project of the action plan
	 * @param  Translate $outputLangs Lang object for output
	 * @param  float     $size        Font size
	 * @return void
	 */
	protected function publicNote($pdf, $object, Translate $outputLangs, float $size)
	{
		if (empty($object->note_public)) {
			return;
		}

		$substitutionArray = pdf_getSubstitutionArray($outputLangs, null, $object);
		complete_substitutions_array($substitutionArray, $outputLangs, $object);
		$note = make_substitutions((string) $object->note_public, $substitutionArray, $outputLangs);
		$note = trim(saturne_flatten_wysiwyg_blocks($note, true));
		if ($note === '') {
			return;
		}

		$bottom = $this->calloutBox($pdf, $this->marge_gauche, $pdf->GetY(), $this->contentWidth($pdf), $outputLangs->transnoentities('NotePublic'), [$note], $size);
		$pdf->SetXY($this->marge_gauche, $bottom + 6);
	}

	/**
	 * Table of the corrective actions, one group per risk level, the most serious first, then the total
	 *
	 * @param  TCPDF     $pdf         PDF handler
	 * @param  Translate $outputLangs Lang object for output
	 * @param  float     $size        Font size
	 * @param  array     $data        Data of the document, from gatherData()
	 * @return void
	 */
	protected function actionTable($pdf, Translate $outputLangs, float $size, array $data)
	{
		if (empty($data['groups'])) {
			$this->paragraph($pdf, $outputLangs->transnoentities('NoActionsYet'), $size, '', $this->inkMuted);
			return;
		}

		// The cells measure their texts without padding: the gaps between columns are drawn by hand
		$paddings    = $pdf->getCellPaddings();
		$lineHeight  = $pdf->getCellHeightRatio();
		$pdf->setCellPaddings(0, 0, 0, 0);
		$pdf->setCellHeightRatio(self::TABLE_LINE_HEIGHT);

		$widths = array_values($this->columns);
		$this->drawTableHeader($pdf, $this->tableHeader, $widths, $size);

		foreach ([4, 3, 2, 1, 0] as $level) {
			if (empty($data['groups'][$level])) {
				continue;
			}
			$rows = $data['groups'][$level];

			$late = count(array_filter($rows, function ($row) {
				return $row['late'];
			}));
			$this->currentGroup = [
				'label' => $outputLangs->transnoentities($level > 0 ? $this->levelLabelKey($level) : 'PapripactPdfNoRisk'),
				'count' => $outputLangs->transnoentities('PapripactPdfActionCount', (string) count($rows)) . ($late > 0 ? '  ·  ' . $late . ' ' . dol_strtolower($outputLangs->transnoentities('QQOQCPPdfStateLate')) : ''),
				'fill'    => $level > 0 && $this->levelColors ? $this->levelBg[$level] : $this->rule,
				'ink'     => $level > 0 && $this->levelColors ? $this->levelText[$level] : $this->ink,
				'outline' => $level == 0,
			];

			// A group heading never ends a page: it goes with its first action
			$this->ensureRoom($pdf, 10 + $this->actionRowHeight($pdf, $rows[0], $size), $size, false);
			$this->groupHeading($pdf, $size, false);

			foreach ($rows as $index => $row) {
				$height = $this->actionRowHeight($pdf, $row, $size);
				$this->ensureRoom($pdf, $height, $size, true);

				$y = $pdf->GetY();
				if (($index % 2) === 1) {
					$this->card($pdf, $this->marge_gauche, $y, array_sum($widths), $height, $this->surface, 1.2);
				}
				$this->drawRow($pdf, $row, $y, $height, $size);
				$this->hairline($pdf, $y + $height);
				$pdf->SetXY($this->marge_gauche, $y + $height);
			}
		}

		$this->totalRow($pdf, $outputLangs, $size, $data);

		$pdf->setCellPaddings($paddings['L'], $paddings['T'], $paddings['R'], $paddings['B']);
		$pdf->setCellHeightRatio($lineHeight);
	}

	/**
	 * Open a new page when the block to come does not fit, its table header and group heading repeated on top
	 *
	 * @param  TCPDF $pdf       PDF handler
	 * @param  float $height    Height of the block to come
	 * @param  float $size      Font size
	 * @param  bool  $withGroup Repeat the heading of the current group
	 * @return void
	 */
	protected function ensureRoom($pdf, float $height, float $size, bool $withGroup)
	{
		if ($pdf->GetY() + $height <= $pdf->getPageHeight() - self::FOOTER_BAND - 2) {
			return;
		}

		$this->newPage($pdf);
		$this->drawTableHeader($pdf, $this->tableHeader, array_values($this->columns), $size);
		if ($withGroup && !empty($this->currentGroup)) {
			$this->groupHeading($pdf, $size, true);
		}
	}

	/**
	 * New page: the continuation pages carry a slim header naming the document
	 *
	 * @param  TCPDF $pdf PDF handler
	 * @return void
	 */
	protected function newPage($pdf)
	{
		parent::newPage($pdf);

		$size  = pdf_getPDFFontSize($this->outputLangs);
		$y     = $this->marge_haute;
		$width = $this->contentWidth($pdf);

		$pdf->SetFillColor($this->accent[0], $this->accent[1], $this->accent[2]);
		$pdf->RoundedRect($this->marge_gauche, $y + 1.2, 1.4, 4.6, 0.7, '1111', 'F');

		$pdf->SetFont('', 'B', $size);
		$pdf->SetTextColor($this->ink[0], $this->ink[1], $this->ink[2]);
		$pdf->SetXY($this->marge_gauche + 4, $y);
		$pdf->Cell($width / 2, 7, $this->runningTitle, 0, 0, 'L');

		$pdf->SetFont('', '', $size - 1);
		$pdf->SetTextColor($this->inkMuted[0], $this->inkMuted[1], $this->inkMuted[2]);
		$pdf->SetXY($this->marge_gauche + ($width / 2), $y);
		$pdf->Cell($width / 2, 7, $this->runningMeta, 0, 0, 'R');

		$pdf->SetTextColor(0, 0, 0);
		$pdf->SetXY($this->marge_gauche, $y + 12);
	}

	/**
	 * Heading of a group of actions: the pill of the risk level and the number of actions
	 *
	 * @param  TCPDF $pdf       PDF handler
	 * @param  float $size      Font size
	 * @param  bool  $continued The group started on a previous page
	 * @return void
	 */
	protected function groupHeading($pdf, float $size, bool $continued)
	{
		$group = $this->currentGroup;
		$y     = $pdf->GetY() + 2.4;

		$pdf->SetFont('', 'B', $size - 1);
		$label = $group['label'] . ($continued ? ' (' . $this->outputLangs->transnoentities('PapripactPdfContinued') . ')' : '');
		$width = $pdf->GetStringWidth($label) + 8;
		if (!empty($group['outline'])) {
			$this->swatch($pdf, $this->marge_gauche, $y, $width, 5.6, $group, 2.8);
			$pdf->SetFont('', 'B', $size - 1);
			$pdf->SetTextColor($this->inkSoft[0], $this->inkSoft[1], $this->inkSoft[2]);
			$pdf->SetXY($this->marge_gauche, $y);
			$pdf->Cell($width, 5.6, $label, 0, 0, 'C');
		} else {
			$this->pill($pdf, $this->marge_gauche, $y, $width, 5.6, $label, $group['fill'], $group['ink'], $size - 1);
		}

		$pdf->SetFont('', '', $size - 1);
		$pdf->SetTextColor($this->inkMuted[0], $this->inkMuted[1], $this->inkMuted[2]);
		$pdf->SetXY($this->marge_gauche + $width + 3, $y);
		$pdf->Cell(120, 5.6, $group['count'], 0, 0, 'L');
		$pdf->SetTextColor(0, 0, 0);

		$pdf->SetXY($this->marge_gauche, $y + 7);
	}

	/**
	 * Cells of a row: each one a stack of items, texts or pills, with its alignment
	 *
	 * @param  array $row  Row, from gatherData()
	 * @param  float $size Font size
	 * @return array       Cells, in the order of the columns
	 */
	protected function rowCells(array $row, float $size): array
	{
		global $conf;

		$outputLangs = $this->outputLangs;
		$text        = $size - 1.5;
		$small       = $size - 2.6;

		$end = [['text' => $row['dateEnd'] > 0 ? dol_print_date($row['dateEnd'], 'day', false, $outputLangs) : '', 'size' => $text, 'color' => $row['late'] ? $this->accentWarn : $this->inkSoft, 'style' => $row['late'] ? 'B' : '']];
		if ($row['late']) {
			$end[] = ['gap' => 0.3];
			$end[] = ['text' => $outputLangs->transnoentities('QQOQCPPdfStateLate'), 'size' => $small, 'color' => $this->accentWarn, 'style' => 'B'];
		}

		$risk = [['text' => '-', 'size' => $text, 'color' => $this->inkMuted]];
		if ($row['riskRef'] !== '') {
			$risk = [
				['text' => $row['riskRef'], 'size' => $text, 'color' => $this->ink, 'style' => 'B'],
				['gap' => 0.2],
				['text' => $row['category'], 'size' => $small, 'color' => $this->inkSoft, 'maxLines' => 3],
			];
		}

		$description = [];
		if ($row['description'] !== '') {
			$description[] = ['text' => $row['description'], 'size' => $small + 0.4, 'color' => $this->inkSoft, 'maxLines' => self::DESCRIPTION_MAX_LINES];
		}
		if ($row['comment'] !== '') {
			if (!empty($description)) {
				$description[] = ['gap' => 0.8];
			}
			$description[] = ['text' => $row['comment'], 'size' => $small, 'color' => $this->inkMuted, 'style' => 'I', 'maxLines' => self::COMMENT_MAX_LINES];
		}

		$cotation = [];
		if ($row['level'] > 0) {
			$cotation[] = [
				'pill' => $row['cotationText'],
				'fill' => $this->levelColors ? $this->levelBg[$row['level']] : $this->surface,
				'ink'  => $this->levelColors ? $this->levelText[$row['level']] : $this->ink,
				'size' => $small,
			];
		}

		return [
			['items' => [
				['text' => $row['ref'], 'size' => $small, 'color' => $this->inkMuted],
				['gap' => 0.3],
				['text' => $row['label'], 'size' => $text, 'color' => $this->ink, 'maxLines' => self::LABEL_MAX_LINES],
			]],
			['items' => [
				['text' => $row['elementRef'] ?: '-', 'size' => $small, 'color' => $row['elementRef'] ? $this->ink : $this->inkMuted, 'style' => 'B'],
				['gap' => 0.2],
				['text' => $row['elementLabel'], 'size' => $small, 'color' => $this->inkSoft, 'maxLines' => 2],
			]],
			['align' => 'C', 'items' => [['text' => $row['dateStart'] > 0 ? dol_print_date($row['dateStart'], 'day', false, $outputLangs) : '', 'size' => $text, 'color' => $this->inkSoft]]],
			['align' => 'C', 'items' => $end],
			['align' => 'C', 'items' => [['text' => $row['workload'] > 0 ? convertSecondToTime($row['workload'], 'allhourmin') : '', 'size' => $text, 'color' => $this->inkSoft]]],
			['align' => 'R', 'items' => [['text' => $row['budget'] > 0 ? price($row['budget'], 0, $outputLangs, 1, 0, 0, $conf->currency) : '', 'size' => $text, 'color' => $this->inkSoft]]],
			['align' => 'C', 'items' => [['pill' => $row['progress'] . ' %', 'fill' => $row['color'], 'ink' => $this->inkOn($row['color']), 'size' => $small, 'width' => 15]]],
			['align' => 'C', 'items' => $row['initials'] !== '' ? [['circle' => $row['initials'], 'size' => $small - 0.4]] : []],
			['picto' => $row['picto'], 'items' => $risk],
			['items' => $description],
			['align' => 'C', 'items' => $cotation],
		];
	}

	/**
	 * Height of a row: the one of its tallest cell, plus its padding
	 *
	 * @param  TCPDF $pdf  PDF handler
	 * @param  array $row  Row, from gatherData()
	 * @param  float $size Font size
	 * @return float       Height in mm
	 */
	protected function actionRowHeight($pdf, array $row, float $size): float
	{
		$widths = array_values($this->columns);
		$height = 0;
		foreach ($this->rowCells($row, $size) as $column => $cell) {
			$height = max($height, $this->cellContentHeight($pdf, $cell, $widths[$column]));
		}

		return max(self::ROW_MIN_HEIGHT, $height + (2 * self::ROW_VPAD));
	}

	/**
	 * Draw a row, each cell centered in the height of the row
	 *
	 * @param  TCPDF $pdf    PDF handler
	 * @param  array $row    Row, from gatherData()
	 * @param  float $y      Top of the row
	 * @param  float $height Height of the row
	 * @param  float $size   Font size
	 * @return void
	 */
	protected function drawRow($pdf, array $row, float $y, float $height, float $size)
	{
		$widths = array_values($this->columns);
		$x      = $this->marge_gauche;
		foreach ($this->rowCells($row, $size) as $column => $cell) {
			$cellHeight = $this->cellContentHeight($pdf, $cell, $widths[$column]);
			$this->drawCell($pdf, $cell, $x, $y + (($height - $cellHeight) / 2), $widths[$column]);
			$x += $widths[$column];
		}
		$pdf->SetTextColor(0, 0, 0);
	}

	/**
	 * Height of the content of a cell
	 *
	 * @param  TCPDF $pdf   PDF handler
	 * @param  array $cell  Cell, from rowCells()
	 * @param  float $width Width of the column
	 * @return float        Height in mm
	 */
	protected function cellContentHeight($pdf, array $cell, float $width): float
	{
		$innerWidth = $this->cellArea($cell, 0, $width)[1];

		$height = 0;
		foreach ($cell['items'] as $item) {
			$height += $this->itemHeight($pdf, $item, $innerWidth);
		}

		return max($height, !empty($cell['picto']) ? self::CATEGORY_PICTO_SIZE : 0);
	}

	/**
	 * Draw the content of a cell from its top
	 *
	 * @param  TCPDF $pdf   PDF handler
	 * @param  array $cell  Cell, from rowCells()
	 * @param  float $x     Left of the column
	 * @param  float $y     Top of the content
	 * @param  float $width Width of the column
	 * @return void
	 */
	protected function drawCell($pdf, array $cell, float $x, float $y, float $width)
	{
		[$innerX, $innerWidth] = $this->cellArea($cell, $x, $width);
		$align                 = $cell['align'] ?? 'L';

		if (!empty($cell['picto'])) {
			$pdf->Image($cell['picto'], $x + self::CELL_PAD, $y, self::CATEGORY_PICTO_SIZE, self::CATEGORY_PICTO_SIZE, '', '', '', false, 300, '', false, false, 0, 'CM');
		}

		$cursor = $y;
		foreach ($cell['items'] as $item) {
			$itemHeight = $this->itemHeight($pdf, $item, $innerWidth);

			if (isset($item['text'])) {
				$text = $this->textItem($pdf, $item, $innerWidth)['text'];
				if ($text !== '') {
					$pdf->SetTextColor($item['color'][0], $item['color'][1], $item['color'][2]);
					$pdf->MultiCell($innerWidth, 0, $text, 0, $align, false, 1, $innerX, $cursor, true, 0, false, false, 0, 'T');
				}
			} elseif (isset($item['pill'])) {
				$pdf->SetFont('', 'B', $item['size']);
				$pillWidth = min($innerWidth, max($item['width'] ?? 0, $pdf->GetStringWidth($item['pill']) + 5));
				$pillX     = $align == 'C' ? $innerX + (($innerWidth - $pillWidth) / 2) : ($align == 'R' ? $innerX + $innerWidth - $pillWidth : $innerX);
				$this->pill($pdf, $pillX, $cursor, $pillWidth, $itemHeight, $item['pill'], $item['fill'], $item['ink'], $item['size']);
			} elseif (isset($item['circle'])) {
				$radius  = $itemHeight / 2;
				$centerX = $innerX + ($innerWidth / 2);
				$fill    = $this->tint($this->accent, 0.82);
				$pdf->SetFillColor($fill[0], $fill[1], $fill[2]);
				$pdf->Circle($centerX, $cursor + $radius, $radius, 0, 360, 'F');
				$pdf->SetFont('', 'B', $item['size']);
				$pdf->SetTextColor($this->accent[0], $this->accent[1], $this->accent[2]);
				$pdf->SetXY($centerX - $radius, $cursor);
				$pdf->Cell($itemHeight, $itemHeight, $item['circle'], 0, 0, 'C');
			}

			$cursor += $itemHeight;
		}
	}

	/**
	 * Area of a cell the texts are written in: the column less its padding, and less the picto when it has one
	 *
	 * @param  array $cell  Cell, from rowCells()
	 * @param  float $x     Left of the column
	 * @param  float $width Width of the column
	 * @return array        [left, width]
	 */
	protected function cellArea(array $cell, float $x, float $width): array
	{
		$left  = $x + self::CELL_PAD;
		$inner = $width - (2 * self::CELL_PAD);
		if (!empty($cell['picto'])) {
			$left  += self::CATEGORY_PICTO_SIZE + 2;
			$inner -= self::CATEGORY_PICTO_SIZE + 2;
		}

		return [$left, $inner];
	}

	/**
	 * Height of an item of a cell
	 *
	 * @param  TCPDF $pdf   PDF handler
	 * @param  array $item  Item: ['text'], ['pill'], ['circle'] or ['gap']
	 * @param  float $width Width of the text area
	 * @return float        Height in mm
	 */
	protected function itemHeight($pdf, array $item, float $width): float
	{
		if (isset($item['gap'])) {
			return (float) $item['gap'];
		}
		if (isset($item['pill'])) {
			return self::PILL_HEIGHT;
		}
		if (isset($item['circle'])) {
			return self::CIRCLE_HEIGHT;
		}

		return $this->textItem($pdf, $item, $width)['height'];
	}

	/**
	 * Text of an item cut to the lines it may take, and its height, its font set
	 *
	 * A row is measured before it is drawn, its texts are then laid out twice: they are kept, measuring a long
	 * description is what costs the most in the document.
	 *
	 * @param  TCPDF $pdf   PDF handler
	 * @param  array $item  Text item
	 * @param  float $width Width of the text area
	 * @return array        ['text' => string, 'height' => float]
	 */
	protected function textItem($pdf, array $item, float $width): array
	{
		$pdf->SetFont('', $item['style'] ?? '', $item['size']);

		$key = ($item['style'] ?? '') . '|' . $item['size'] . '|' . $pdf->getCellHeightRatio() . '|' . round($width, 2) . '|' . ($item['maxLines'] ?? 0) . '|' . md5((string) $item['text']);
		if (!isset($this->textCache[$key])) {
			// Browsers post a textarea with \r\n: TCPDF measures the text on it but drops the line after the \r
			$text = trim(str_replace(["\r\n", "\r"], "\n", (string) $item['text']));
			if ($text !== '' && !empty($item['maxLines']) && $pdf->getNumLines($text, $width) > $item['maxLines']) {
				$text = $this->clampLines($pdf, $text, $width, (int) $item['maxLines']);
			}

			$this->textCache[$key] = ['text' => $text, 'height' => $text === '' ? 0.0 : (float) $pdf->getStringHeight($width, $text, false, false, null, 0)];
		}

		return $this->textCache[$key];
	}

	/**
	 * Cut a text to a number of lines, an ellipsis ending it, its line breaks kept
	 *
	 * The longest start that fits is searched by halves: cutting a word at a time measured a long description
	 * hundreds of times. The cut then goes back to the last space, unless the text is one endless word.
	 *
	 * @param  TCPDF  $pdf      PDF handler, its font set
	 * @param  string $text     Text, longer than the lines
	 * @param  float  $width    Width of a line
	 * @param  int    $maxLines Lines to keep
	 * @return string           Text cut
	 */
	protected function clampLines($pdf, string $text, float $width, int $maxLines): string
	{
		$low    = 1;
		$high   = dol_strlen($text);
		$length = 0;
		while ($low <= $high) {
			$middle = intdiv($low + $high, 2);
			if ($pdf->getNumLines(rtrim(dol_substr($text, 0, $middle)) . '...', $width) <= $maxLines) {
				$length = $middle;
				$low    = $middle + 1;
			} else {
				$high = $middle - 1;
			}
		}

		$start = dol_substr($text, 0, $length);
		$space = max((int) mb_strrpos($start, ' '), (int) mb_strrpos($start, "\n"));
		if ($space > $length * 0.6) {
			$start = dol_substr($start, 0, $space);
		}

		return rtrim($start, " \n,;:.-") . '...';
	}

	/**
	 * Total row: number of actions, planned workload, budget and average progress
	 *
	 * @param  TCPDF     $pdf         PDF handler
	 * @param  Translate $outputLangs Lang object for output
	 * @param  float     $size        Font size
	 * @param  array     $data        Data of the document, from gatherData()
	 * @return void
	 */
	protected function totalRow($pdf, Translate $outputLangs, float $size, array $data)
	{
		$totals = $data['totals'];
		$height = 9;
		$widths = array_values($this->columns);

		$this->currentGroup = [];
		$this->ensureRoom($pdf, $height + 2, $size, false);

		$y = $pdf->GetY() + 1.5;
		$this->hairline($pdf, $y, 0.45, $this->ink);

		$cells = [
			['items' => [['text' => $outputLangs->transnoentities('Total') . '  ·  ' . $outputLangs->transnoentities('PapripactPdfActionCount', (string) $totals['count']), 'size' => $size - 1, 'color' => $this->ink, 'style' => 'B']]],
			['items' => []],
			['items' => []],
			['items' => []],
			['align' => 'C', 'items' => [['text' => $totals['workload'] > 0 ? convertSecondToTime($totals['workload'], 'allhourmin') : '', 'size' => $size - 1.5, 'color' => $this->ink, 'style' => 'B']]],
			['align' => 'R', 'items' => [['text' => price($totals['budget'], 0, $outputLangs, 1, 0, 0, $data['currency']), 'size' => $size - 1.5, 'color' => $this->ink, 'style' => 'B']]],
			['align' => 'C', 'items' => [['pill' => $data['average'] . ' %', 'fill' => $data['averageFill'], 'ink' => $this->inkOn($data['averageFill']), 'size' => $size - 2.6, 'width' => 15]]],
		];

		$x = $this->marge_gauche;
		foreach ($cells as $column => $cell) {
			$cellHeight = $this->cellContentHeight($pdf, $cell, $widths[$column]);
			$this->drawCell($pdf, $cell, $x, $y + (($height - $cellHeight) / 2), $widths[$column]);
			$x += $widths[$column];
		}

		$pdf->SetTextColor(0, 0, 0);
		$pdf->SetXY($this->marge_gauche, $y + $height);
	}

	/**
	 * Black or white, whichever reads best on a color: the Kanban columns of the dictionary can take any color
	 *
	 * @param  array $fill Background color
	 * @return array       Text color
	 */
	protected function inkOn(array $fill): array
	{
		return (($fill[0] * 299 + $fill[1] * 587 + $fill[2] * 114) / 1000) >= 150 ? $this->ink : [255, 255, 255];
	}
}
