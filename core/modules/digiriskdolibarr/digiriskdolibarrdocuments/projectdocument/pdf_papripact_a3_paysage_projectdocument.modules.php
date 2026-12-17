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
 *	\file       core/modules/digiriskdolibarr/digiriskdocuments/projectdocument/pdf_papripact_a3_paysage_projectdocument.modules.php
 *	\ingroup    digiriskdolibarr
 *	\brief      File of class to generate project document papripact_a3_paysage
 */

require_once DOL_DOCUMENT_ROOT . '/core/modules/project/modules_project.php';
require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
require_once DOL_DOCUMENT_ROOT . '/projet/class/task.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/company.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/pdf.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/functions2.lib.php';

// Load Saturne libraries: a page of the core, such as the project card, does not load them
dol_include_once('/saturne/lib/dolibarr.lib.php');

require_once __DIR__ . '/../../../../../class/digiriskelement.class.php';
require_once __DIR__ . '/../../../../../class/riskanalysis/risk.class.php';
require_once __DIR__ . '/../../../../../class/riskanalysis/riskassessment.class.php';
require_once __DIR__ . '/../../../../../lib/digiriskdolibarr_actionplan.lib.php';

/**
 *	Class to manage generation of project document papripact_a3_paysage
 */
class pdf_papripact_a3_paysage_projectdocument
{
	/**
	 * @var DoliDB Database handler
	 */
	public $db;

	/**
	 * @var string model name
	 */
	public $name;

	/**
	 * @var string model description (short text)
	 */
	public $description;

	/**
	 * @var string document type
	 */
	public $type;

	/**
	 * @var array Minimum version of PHP required by module.
	 * e.g.: PHP ≥ 5.6 = array(5, 6)
	 */
	public $phpmin = array(5, 6);

	/**
	 * Dolibarr version of the loaded document
	 * @var string
	 */
	public $version = 'dolibarr';

	/**
	 * @var int page_largeur
	 */
	public $page_largeur;

	/**
	 * @var int page_hauteur
	 */
	public $page_hauteur;

	/**
	 * @var array format
	 */
	public $format;

	/**
	 * @var int marge_gauche
	 */
	public $marge_gauche;

	/**
	 * @var int marge_droite
	 */
	public $marge_droite;

	/**
	 * @var int marge_haute
	 */
	public $marge_haute;

	/**
	 * @var int marge_basse
	 */
	public $marge_basse;

	/**
	 * @var float X position of the column of the reference of the task
	 */
	public $posxref;

	/**
	 * @var float X position of the column of the label of the task
	 */
	public $posxlabel;

	/**
	 * @var float X position of the column of the risk assessment group or work unit
	 */
	public $posxelement;

	/**
	 * @var float X position of the column of the start date
	 */
	public $posxdatestart;

	/**
	 * @var float X position of the column of the end date
	 */
	public $posxdateend;

	/**
	 * @var float X position of the column of the planned workload
	 */
	public $posxworkload;

	/**
	 * @var float X position of the column of the budget
	 */
	public $posxbudget;

	/**
	 * @var float X position of the column of the progress
	 */
	public $posxprogress;

	/**
	 * @var float X position of the column of the users in charge
	 */
	public $posxuser;

	/**
	 * @var float X position of the column of the risk
	 */
	public $posxrisk;

	/**
	 * @var float X position of the column of the risk category
	 */
	public $posxriskcategory;

	/**
	 * @var float X position of the column of the risk description and of its last assessment
	 */
	public $posxdescription;

	/**
	 * @var float X position of the column of the risk assessment
	 */
	public $posxriskassessment;

	/**
	 * @var int Side of the danger category picto, in mm
	 */
	private const CATEGORY_PICTO_SIZE = 6;

	/**
	 * Page orientation
	 * @var string 'P' or 'Portait' (default), 'L' or 'Landscape'
	 */
	private $orientation = 'L';

	/**
	 * Issuer
	 * @var Societe Object that emits
	 */
	public $emetteur;

    /**
     * @var string Module
     */
    public string $module = 'digiriskdolibarr';

    /**
     * @var string Document type
     */
    public string $document_type = 'papripact_a3_paysage_projectdocument';

	/**
	 * @var string Error message
	 */
	public $error = '';

	/**
	 * @var string[] Array of error strings
	 */
	public $errors = array();

	/**
	 * @var string[] Array of warnings strings
	 */
	public $warnings = array();

	/**
	 *	Constructor
	 *
	 *  @param		DoliDB		$db      Database handler
	 */
	public function __construct($db)
	{
		global $conf, $langs, $mysoc;

		// Translations
		$langs->loadLangs(array('main', 'projects', 'companies'));

		$this->db = $db;
		$this->name = 'PAPRIPACT-A3-PAYSAGE';
		$this->description = $langs->trans('DocumentModelPapripactA3Paysage');

		// Page size for A3 format
		$this->type = 'pdf';
        $formatarray['width'] = 420;
        $formatarray['height'] = 297;
		$this->orientation = 'L';
		if ($this->orientation == 'L' || $this->orientation == 'Landscape') {
			$this->page_largeur = $formatarray['width'];
			$this->page_hauteur = $formatarray['height'];
		} else {
			$this->page_largeur = $formatarray['height'];
			$this->page_hauteur = $formatarray['width'];
		}
		$this->format = array($this->page_largeur, $this->page_hauteur);
		$this->marge_gauche = isset($conf->global->MAIN_PDF_MARGIN_LEFT) ? $conf->global->MAIN_PDF_MARGIN_LEFT : 10;
		$this->marge_droite = isset($conf->global->MAIN_PDF_MARGIN_RIGHT) ? $conf->global->MAIN_PDF_MARGIN_RIGHT : 10;
		$this->marge_haute = isset($conf->global->MAIN_PDF_MARGIN_TOP) ? $conf->global->MAIN_PDF_MARGIN_TOP : 10;
		$this->marge_basse = isset($conf->global->MAIN_PDF_MARGIN_BOTTOM) ? $conf->global->MAIN_PDF_MARGIN_BOTTOM : 10;

		// Get source company
		$this->emetteur = $mysoc;
		if (!$this->emetteur->country_code) {
			$this->emetteur->country_code = substr($langs->defaultlang, -2); // By default if not defined
		}

        // Define position of columns
        if ($this->orientation == 'L' || $this->orientation == 'Landscape') {
            $this->posxref                   = $this->marge_gauche + 1;           // Start position
            $this->posxlabel                 = $this->posxref + 25;               // Ref: 25mm
            $this->posxelement               = $this->posxlabel + 95;             // Label: 95mm (main content)
            $this->posxdatestart             = $this->posxelement + 25;           // GP/UT: 25mm
            $this->posxdateend               = $this->posxdatestart + 20;         // Start Date: 20mm
            $this->posxworkload              = $this->posxdateend + 20;           // End Date: 20mm
            $this->posxbudget                = $this->posxworkload + 16;          // Workload: 16mm
            $this->posxprogress              = $this->posxbudget + 16;            // Budget: 16mm
            $this->posxuser                  = $this->posxprogress + 16;          // Progress: 16mm
            $this->posxrisk                  = $this->posxuser + 12;              // User: 12mm
            $this->posxriskcategory          = $this->posxrisk + 20;              // Risk: 20mm
            $this->posxdescription           = $this->posxriskcategory + 55;      // Risk category: 55mm
            $this->posxriskassessment        = $this->posxdescription + 63;       // Risk description and assessment: 63mm
        } else {
            $this->posxref                   = $this->marge_gauche + 1;
            $this->posxlabel                 = $this->marge_gauche + 25;
            $this->posxelement               = $this->marge_gauche + 28;
            $this->posxdatestart             = $this->marge_gauche + 30;
            $this->posxdateend               = $this->marge_gauche + 40;
            $this->posxworkload              = $this->marge_gauche + 60;
            $this->posxbudget                = $this->marge_gauche + 120;
            $this->posxprogress              = $this->marge_gauche + 150;
            $this->posxuser                  = $this->marge_gauche + 140;
            $this->posxrisk                  = $this->marge_gauche + 170;
            $this->posxriskcategory          = $this->marge_gauche + 180;
            $this->posxdescription           = $this->marge_gauche + 185;
            $this->posxriskassessment        = $this->marge_gauche + 190;
        }
        if ($this->page_largeur < 210) { // To work with US executive format
            $this->posxref                   -= 20;
            $this->posxlabel                 -= 20;
            $this->posxelement               -= 20;
            $this->posxdatestart             -= 20;
            $this->posxdateend               -= 20;
            $this->posxworkload              -= 20;
            $this->posxbudget                -= 20;
            $this->posxprogress              -= 20;
            $this->posxuser                  -= 20;
            $this->posxrisk                  -= 20;
            $this->posxriskcategory          -= 20;
            $this->posxdescription           -= 20;
            $this->posxriskassessment        -= 20;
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
        global $action, $conf, $hookmanager, $langs, $moduleNameLowerCase, $user;

        if (empty($moreParam)) {
            $moreParam = $objectDocument->context['moreparams'] ?? [];
        }

        $object = $moreParam['object'];

        if (empty($moduleNameLowerCase)) {
            $moduleNameLowerCase = $objectDocument->module;
        }

        // Add PDF generation hook
        $hookmanager->initHooks(['pdfgeneration']);

        if (!is_object($outputLangs)) {
            $outputLangs                 = $langs;
            $outputLangs->charset_output = 'UTF-8';
        }

        if ($conf->projet->dir_output) {
            $numberingModules = ['digiriskdolibarrdocuments/projectdocument' => $conf->global->DIGIRISKDOLIBARR_PROJECTDOCUMENT_ADDON];
            list($refModName) = saturne_require_objects_mod($numberingModules, 'digiriskdolibarr');

            $objectDocumentRef    = $refModName->getNextValue($objectDocument);
            $objectDocument->ref  = $objectDocumentRef;
            $objectDocument->type = $this->document_type;
            $objectDocumentID     = $objectDocument->create($moreParam['user'], true, $object);

            $objectDocument->fetch($objectDocumentID);

            $objectDocumentRef = dol_sanitizeFileName($objectDocument->ref);

            // A generated report is filed with the project it reports on, a specimen has no
            // project: file it in the module directory, where the admin preview looks for it
            if ($moreParam['specimen'] == 1 && $moreParam['zone'] == 'public') {
                $dir = getMultidirOutput($objectDocument, $objectDocument->module) . '/' . $objectDocument->element . '/public_specimen';
            } else {
                $dir = $conf->projet->dir_output . '/' . (dol_strlen($object->ref) > 0 ? $object->ref : '');
            }

            if (!file_exists($dir)) {
                if (dol_mkdir($dir) < 0) {
                    $this->error = $langs->transnoentities('ErrorCanNotCreateDir', $dir);
                    return -1;
                }
            }

            if (file_exists($dir)) {
                $societyName = preg_replace('/\./', '_', getDolGlobalString('MAIN_INFO_SOCIETE_NOM'));

                $date       = dol_print_date(dol_now(), 'dayxcard');
                $newFileTmp = $date . (dol_strlen($object->ref) > 0 ? '_' . $object->ref : '') . '_' . $objectDocumentRef . '_' .  $societyName;

                if ($moreParam['specimen'] == 1) {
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

				// Create pdf instance
				$pdf = pdf_getInstance($this->format);
				$default_font_size = pdf_getPDFFontSize($outputLangs); // Must be after pdf_getInstance
				$pdf->SetAutoPageBreak(1, 0);

				$heightforinfotot = 40; // Height reserved to output the info and total part
				$heightforfreetext = (isset($conf->global->MAIN_PDF_FREETEXT_HEIGHT) ? $conf->global->MAIN_PDF_FREETEXT_HEIGHT : 5); // Height reserved to output the free text on last page
				$heightforfooter = $this->marge_basse + 8; // Height reserved to output the footer (value include bottom margin)
				if (!empty($conf->global->MAIN_GENERATE_DOCUMENTS_SHOW_FOOT_DETAILS)) {
					$heightforfooter += 6;
				}

				if (class_exists('TCPDF')) {
					$pdf->setPrintHeader(false);
					$pdf->setPrintFooter(false);
				}
				$pdf->SetFont(pdf_getPDFFont($outputLangs));
				// Set path to the background PDF File
				if (!empty($conf->global->MAIN_ADD_PDF_BACKGROUND)) {
					$pagecount = $pdf->setSourceFile($conf->mycompany->dir_output.'/'.$conf->global->MAIN_ADD_PDF_BACKGROUND);
					$tplidx = $pdf->importPage(1);
				}

				// Complete object by loading several other informations
				$task           = new Task($this->db);
				$extrafields    = new ExtraFields($this->db);
				$risk           = new Risk($this->db);
				$riskassessment = new RiskAssessment($this->db);

				$extrafields->fetch_name_optionals_label($task->table_element);

				// The PAPRIPACT may be spread over several projects, one per year
				if (!empty($moreParam['actionPlanProjectIds'])) {
					$tasksarray = digiriskActionPlanGetTasks($task, $moreParam['actionPlanProjectIds'], $extrafields);
				} else {
					$tasksarray = $task->getTasksArray(0, 0, $object->id, 0, 0, '', '-1', '', 0, 0, $extrafields);
				}

				if (!$object->id > 0) {  // Special case when used with object = specimen, we may return all lines
					$tasksarray = array_slice($tasksarray, 0, min(5, count($tasksarray)));
				}

				$object->lines = $tasksarray;

				// The document follows the criteria applied on the action plan screen (displayed year, GP/UT, risk level, tags)
				if (!empty($moreParam['actionPlanFilters']) && digiriskActionPlanHasCriteria($moreParam['actionPlanFilters'])) {
					$keptTaskIDs   = digiriskActionPlanFilterTasks($this->db, array_map(function ($line) { return (int) $line->id; }, $object->lines), $moreParam['actionPlanFilters']);
					$keptTaskMap   = array_flip($keptTaskIDs);
					$object->lines = array_values(array_filter($object->lines, function ($line) use ($keptTaskMap) {
						return isset($keptTaskMap[(int) $line->id]);
					}));
				}

				$nblines = count($object->lines);

				// The progress cell takes the color of the Kanban column the action stands in
				$kanbanColumns = digiriskActionPlanGetKanbanColumns($this->db);

				$pdf->Open();
				$pagenb = 0;
				$pdf->SetDrawColor(128, 128, 128);

				$pdf->SetTitle($outputLangs->convToOutputCharset($object->ref));
				$pdf->SetSubject($outputLangs->transnoentities('Project'));
				$pdf->SetCreator('Dolibarr ' .DOL_VERSION);
				$pdf->SetAuthor($outputLangs->convToOutputCharset($user->getFullName($outputLangs)));
				$pdf->SetKeyWords(
                    $outputLangs->convToOutputCharset($object->ref) . ' pdf_papripact_a3_paysage_projectdocument.modules.php' .$outputLangs->transnoentities('Project'));
				if (!empty($conf->global->MAIN_DISABLE_PDF_COMPRESSION)) {
					$pdf->SetCompression(false);
				}

				$pdf->SetMargins($this->marge_gauche, $this->marge_haute, $this->marge_droite); // Left, Top, Right

				// New page
				$pdf->AddPage($this->orientation);
				if (!empty($tplidx)) {
					$pdf->useTemplate($tplidx);
				}
				$pagenb++;
				$this->_pagehead($pdf, $object, 1, $outputLangs);
				$pdf->SetFont(pdf_getPDFFont($outputLangs), '', $default_font_size - 1);
				$pdf->MultiCell(0, 3, ''); // Set interline to 3
				$pdf->SetTextColor(0, 0, 0);

				$tab_top = 50;
				$tab_top_newpage = (empty($conf->global->MAIN_PDF_DONOTREPEAT_HEAD) ? 42 : 10);

				$tab_height = $this->page_hauteur - $tab_top - $heightforfooter - $heightforfreetext;

				// Show public note
				$notetoshow = empty($object->note_public) ? '' : $object->note_public;
				if ($notetoshow) {
					$substitutionarray = pdf_getSubstitutionArray($outputLangs, null, $object);
					complete_substitutions_array($substitutionarray, $outputLangs, $object);
					$notetoshow = make_substitutions($notetoshow, $substitutionarray, $outputLangs);
					$notetoshow = convertBackOfficeMediasLinksToPublicLinks($notetoshow);

					$tab_top -= 2;

					$pdf->SetFont(pdf_getPDFFont($outputLangs), '', $default_font_size - 1);
					$pdf->writeHTMLCell(420, 3, $this->posxref - 1, $tab_top - 2, dol_htmlentitiesbr($notetoshow), 0, 1);
					$nexY = $pdf->GetY();
					$height_note = $nexY - $tab_top;

					// Rect takes a length in 3rd parameter
					$pdf->SetDrawColor(192, 192, 192);
					$pdf->Rect($this->marge_gauche, $tab_top - 2, $this->page_largeur - $this->marge_gauche - $this->marge_droite, $height_note + 2);

					$tab_height = $tab_height - $height_note;
					$tab_top = $nexY + 6;
				} else {
					$height_note = 0;
				}

				$heightoftitleline = 10;
				$iniY = $tab_top + $heightoftitleline + 1;
				$curY = $tab_top + $heightoftitleline + 1;
				$nexY = $tab_top + $heightoftitleline + 1;

				// Sort the info by descending order of cotation
				$objectDoc = array();
				$digiriskElementLabels = array();
				for ($i = 0; $i < $nblines; $i++) {
                    $object->lines[$i]->fetch_optionals();
                    // A corrective action is not necessarily linked to a risk: reset and guard the fetch to avoid a fatal on a null fk_risk
                    $risk           = new Risk($this->db);
                    $fkRisk         = (int) ($object->lines[$i]->array_options['options_fk_risk'] ?? 0);
                    $lastEvaluation = null;
                    if ($fkRisk > 0) {
                        $risk->fetch($fkRisk);
                        $lastEvaluation = $riskassessment->fetchFromParent($risk->id, 1);
                        if ($lastEvaluation > 0 && !empty($lastEvaluation) && is_array($lastEvaluation)) {
                            $lastEvaluation = array_shift($lastEvaluation);
                        }
                    }

                    // Danger category: its picto stands before its name
                    $riskCategoryName  = '';
                    $riskCategoryPicto = '';
                    if ($fkRisk > 0) {
                        $riskType          = $risk->type ?: 'risk';
                        $riskCategoryName  = $risk->getDangerCategoryName($risk, $riskType);
                        $riskCategoryName  = ($riskCategoryName === -1) ? '' : $riskCategoryName;
                        $riskCategoryPicto = dol_buildpath('/digiriskdolibarr/img/categorieDangers/' . $risk->getDangerCategory($risk, $riskType) . '.png', 0);
                        $riskCategoryPicto = is_readable($riskCategoryPicto) ? $riskCategoryPicto : '';
                    }

                    // Description of the risk, then the comment of its last assessment, dated as in the other risk documents
                    $riskDescription   = $fkRisk > 0 ? trim(saturne_flatten_wysiwyg_blocks($risk->description, true)) : '';
                    // A description prefilled with the category name would only repeat the column next to it
                    $riskDescription   = ($riskDescription == $riskCategoryName) ? '' : $riskDescription;
                    $assessmentComment = '';
                    if (is_object($lastEvaluation)) {
                        $assessmentComment = trim(saturne_flatten_wysiwyg_blocks($lastEvaluation->comment, true));
                        $assessmentDate    = (getDolGlobalInt('DIGIRISKDOLIBARR_SHOW_RISKASSESSMENT_DATE') && !empty($lastEvaluation->date_riskassessment)) ? $lastEvaluation->date_riskassessment : $lastEvaluation->date_creation;
                        if (dol_strlen($assessmentComment) && !empty($assessmentDate) && !getDolGlobalInt('DIGIRISKDOLIBARR_RISKASSESSMENT_HIDE_DATE_IN_DOCUMENT')) {
                            $assessmentComment = dol_print_date($assessmentDate, 'dayreduceformat', 'tzuser', $outputLangs) . ' : ' . $assessmentComment;
                        }
                    }

                    $users          = $object->lines[$i]->liste_contact(-1, 'internal');
                    $userExecutives = [];
                    foreach ($users as $gooduser) {
                        if (!empty($gooduser) && $gooduser['code'] == 'TASKEXECUTIVE') {
                            $userExecutives = $gooduser;
                        }
                    };

                    // GP/UT carrying the risk — the same element carries many risks, resolve it once.
                    // The column is narrow, the ref sits on its own line above the truncated label.
                    $elementText = '';
                    if ($fkRisk > 0 && $risk->fk_element > 0) {
                        $elementID = (int) $risk->fk_element;
                        if (!isset($digiriskElementLabels[$elementID])) {
                            $digiriskElement                   = new DigiriskElement($this->db);
                            $digiriskElementLabels[$elementID] = $digiriskElement->fetch($elementID) > 0 ? $digiriskElement->ref . "\n" . dol_trunc($digiriskElement->label, 15) : '';
                        }
                        $elementText = $digiriskElementLabels[$elementID];
                    }

					$tmpArray = array("cotation" => empty($lastEvaluation->cotation) ? 0 : $lastEvaluation->cotation);
					$tmpArray += array("task_ref" => $object->lines[$i]->ref);
					$tmpArray += array("risk_ref" => $risk->ref);
                    $tmpArray += array("risk_category" => $riskCategoryName);
                    $tmpArray += array("risk_category_picto" => $riskCategoryPicto);
                    $tmpArray += array("risk_description" => $riskDescription);
                    $tmpArray += array("assessment_comment" => $assessmentComment);
                    $tmpArray += array("element" => $elementText);
					$tmpArray += array("label" => $object->lines[$i]->label);
					$tmpArray += array("budget" => $object->lines[$i]->budget_amount);
					$tmpArray += array("progress" => (int) $object->lines[$i]->progress);
					$tmpArray += array("date_start" => $object->lines[$i]->date_start);
					$tmpArray += array("date_end" => $object->lines[$i]->date_end);
					$tmpArray += array("workload" =>  $object->lines[$i]->planned_workload);
                    $tmpArray += array("userExecutive" =>  $userExecutives);
					array_push($objectDoc, $tmpArray);
				}
				usort($objectDoc, function($a, $b) {
					return $b['cotation'] <=> $a['cotation'];
				});
				// Loop on each lines
				$totalbudget = 0;

				for ($i = 0; $i < $nblines; $i++) {
					$curY = $nexY;
					$pdf->SetFont(pdf_getPDFFont($outputLangs), '', $default_font_size - 1); // Into loop to work with multipage
					$pdf->SetTextColor(0, 0, 0);

					$pdf->setTopMargin($tab_top_newpage);
					$pdf->setPageOrientation($this->orientation, 1, $heightforfooter + $heightforfreetext + $heightforinfotot); // The only function to edit the bottom margin of current page to set it.
					$pageposbefore = $pdf->getPage();

					// Description of line
					$ref              = $objectDoc[$i]['task_ref'];
					$libelleline      = $objectDoc[$i]['label'];
					$riskref          = $objectDoc[$i]['risk_ref'];
                    $riskcategory     = $objectDoc[$i]['risk_category'];
                    $riskpicto        = $objectDoc[$i]['risk_category_picto'];
                    $riskdescription  = $objectDoc[$i]['risk_description'];
                    $riskcomment      = $objectDoc[$i]['assessment_comment'];
                    $elementline      = $objectDoc[$i]['element'];
					$lastEvaluation   = $objectDoc[$i]['cotation'];
					$budget           = price($objectDoc[$i]['budget'], 0, $langs, 1, 0, 0, $conf->currency);
					$progress         = $objectDoc[$i]['progress'];
					$datestart        = dol_print_date($objectDoc[$i]['date_start'], 'day');
					$dateend          = dol_print_date($objectDoc[$i]['date_end'], 'day');
					$planned_workload = convertSecondToTime((int) $objectDoc[$i]['workload'], 'allhourmin');
                    $userExecutive    = $objectDoc[$i]['userExecutive'];
					$totalbudget      += (float) $objectDoc[$i]['budget'];

					$showpricebeforepagebreak = 1;
					$pdf->startTransaction();
					// Label, risk description and assessment: the columns tall enough to push the row onto the next page
					$this->_tallColumns($pdf, $curY, $libelleline, $riskdescription, $riskcomment, $outputLangs, $default_font_size);
					$posyafter = $pdf->GetY(); // Y position reached by the tallest of them, used below to know if there is still room for the total block
					$pageposafter = $pdf->getPage();
					if ($pageposafter > $pageposbefore) { // There is a pagebreak
						$pdf->rollbackTransaction(true);
						$pageposafter = $pageposbefore;
					 	$pdf->SetXY($this->posxlabel, $curY);
						$pdf->setPageOrientation($this->orientation, 1, $heightforfooter); // The only function to edit the bottom margin of current page to set it.
						if ($posyafter > ($this->page_hauteur - ($heightforfooter + $heightforfreetext + $heightforinfotot))) {	// There is no space left for total+free text
							if ($i == ($nblines - 1)) {	// No more lines, and no space left to show total, so we create a new page
								$pdf->AddPage($this->orientation, '', true);
								if (!empty($tplidx)) {
									$pdf->useTemplate($tplidx);
								}
								if (empty($conf->global->MAIN_PDF_DONOTREPEAT_HEAD)) {
									$this->_pagehead($pdf, $object, 0, $outputLangs);
								}
								$pdf->setPage($pageposafter + 1);
							}
						} else {
							// We found a page break

							// Allows data in the first page if description is long enough to break in multiples pages
							if (!empty($conf->global->MAIN_PDF_DATA_ON_FIRST_PAGE)) {
								$showpricebeforepagebreak = 1;
							} else {
								$showpricebeforepagebreak = 0;
							}

							$forcedesconsamepage = 1;
							if ($forcedesconsamepage) {
								//$pdf->rollbackTransaction(true);
								$pageposafter = $pageposbefore;
								$pdf->setPageOrientation($this->orientation, 1, $heightforfooter); // The only function to edit the bottom margin of current page to set it.

								$pdf->AddPage('', '', true);
								if (!empty($tplidx)) {
									$pdf->useTemplate($tplidx);
								}
								if (empty($conf->global->MAIN_PDF_DONOTREPEAT_HEAD)) {
									$this->_pagehead($pdf, $object, 0, $outputLangs);
								}
								$pdf->setPage($pageposafter + 1);
								$pdf->SetFont(pdf_getPDFFont($outputLangs), '', $default_font_size - 1); // On repositionne la police par defaut
								$pdf->MultiCell(0, 3, ''); // Set interline to 3
								$pdf->SetTextColor(0, 0, 0);

								$pdf->setPageOrientation($this->orientation, 1, $heightforfooter); // The only function to edit the bottom margin of current page to set it.
								$curY = $tab_top_newpage + $heightoftitleline + 1;

								// Label, risk description and assessment
								$this->_tallColumns($pdf, $curY, $libelleline, $riskdescription, $riskcomment, $outputLangs, $default_font_size);
								$pageposafter = $pdf->getPage();
								$posyafter    = $pdf->GetY();
							}
						}
					} else {
                        // No pagebreak
                        $pdf->commitTransaction();
					}

					$nexY = $pdf->GetY();
					$pageposafter = $pdf->getPage();
					$pdf->setPage($pageposbefore);
					$pdf->setTopMargin($this->marge_haute);
					$pdf->setPageOrientation($this->orientation, 1, 0); // The only function to edit the bottom margin of current page to set it.

					// We suppose that a too long description is moved completely on next page
					if ($pageposafter > $pageposbefore && empty($showpricebeforepagebreak)) {
						$pdf->setPage($pageposafter);
						$curY = $tab_top_newpage + $heightoftitleline + 1;
					}

					$pdf->SetFont(pdf_getPDFFont($outputLangs), '', $default_font_size - 1); // We reposition the default font

					// Ref of task
					$pdf->SetXY($this->posxref, $curY);
					$pdf->MultiCell($this->posxlabel - $this->posxref, 3, $outputLangs->convToOutputCharset($ref), 0, 'L');
					// The row ends below its tallest column: a wrapped ref, the two lines of the GP/UT or the risk category can go past the label
					$rowBottom = max($nexY, $pdf->GetY());

                    // GP/UT carrying the risk of the task
                    $pdf->SetXY($this->posxelement, $curY);
                    $pdf->SetFont(pdf_getPDFFont($outputLangs), '', $default_font_size - 3);
                    $pdf->MultiCell($this->posxdatestart - $this->posxelement, 3, $outputLangs->convToOutputCharset($elementline), 0, 'L');
                    $rowBottom = max($rowBottom, $pdf->GetY());
                    $pdf->SetFont(pdf_getPDFFont($outputLangs), '', $default_font_size - 1);

                    // Date start and end
                    $pdf->SetXY($this->posxdatestart, $curY);
                    $pdf->MultiCell($this->posxdateend - $this->posxdatestart, 6, $datestart, 0, 'C');
                    $pdf->SetXY($this->posxdateend, $curY);
                    $pdf->MultiCell($this->posxworkload - $this->posxdateend, 6, $dateend, 0, 'C');

                    // Workload
                    $pdf->SetXY($this->posxworkload, $curY);
                    $pdf->SetFont(pdf_getPDFFont($outputLangs), '', $default_font_size - 2); // We use a smaller font
                    $pdf->MultiCell($this->posxbudget - $this->posxworkload, 6, $planned_workload ? $planned_workload : '', 0, 'C');

                    // task budget
                    $pdf->SetXY($this->posxbudget, $curY);
                    $pdf->MultiCell($this->posxprogress - $this->posxbudget, 6, $budget, 0, 'C');
                    $pdf->SetFont(pdf_getPDFFont($outputLangs), '', $default_font_size - 1); // We restore font

                    // Executive name
                    $pdf->SetXY($this->posxuser, $curY);
                    // A task has not necessarily a TASKEXECUTIVE contact, then $userExecutive is an empty array
                    $userExecutiveInitials = ucfirst(substr($userExecutive['firstname'] ?? '', 0, 1)) . ucfirst(substr($userExecutive['lastname'] ?? '', 0, 1));
                    $pdf->MultiCell($this->posxrisk - $this->posxuser, 6, $userExecutiveInitials, 0, 'C');
                    $pdf->SetFont(pdf_getPDFFont($outputLangs), '', $default_font_size - 1); // We restore font

					// Risk
					$pdf->SetXY($this->posxrisk, $curY);
					$pdf->MultiCell($this->posxriskcategory - $this->posxrisk, 6, $riskref, 0, 'L');

                    // Risk category, its picto on the left of its name
                    $riskCategoryX = $this->posxriskcategory;
                    if (dol_strlen($riskpicto)) {
                        $pdf->Image($riskpicto, $this->posxriskcategory, $curY, self::CATEGORY_PICTO_SIZE, self::CATEGORY_PICTO_SIZE);
                        $rowBottom     = max($rowBottom, $curY + self::CATEGORY_PICTO_SIZE);
                        $riskCategoryX += self::CATEGORY_PICTO_SIZE + 1.5;
                    }
                    $pdf->SetXY($riskCategoryX, $curY);
                    $pdf->SetFont(pdf_getPDFFont($outputLangs), '', $default_font_size - 3); // We use a smaller font
                    $pdf->MultiCell($this->posxdescription - $riskCategoryX - 1, 0, $outputLangs->convToOutputCharset($riskcategory), 0, 'L');
                    $rowBottom = max($rowBottom, $pdf->GetY());
                    $pdf->SetFont(pdf_getPDFFont($outputLangs), '', $default_font_size - 1); // We restore font

                    // The colored cells come last, once every column has set the height of the row
                    $rowHeight = $rowBottom - $curY;
                    $nexY      = $rowBottom;

                    // Progress, inset by 1 mm so the colored cell does not touch its neighbours
                    $progressColumn = digiriskActionPlanGetColumnForProgress($kanbanColumns, $progress);
                    $progressColor  = colorStringToArray($progressColumn['color'] ?? '', [153, 153, 153]);
                    // Dictionary columns can take any color: a dark one carries white text
                    $progressTextColor = (($progressColor[0] * 299 + $progressColor[1] * 587 + $progressColor[2] * 114) / 1000) >= 128 ? 0 : 255;
                    $pdf->SetFont(pdf_getPDFFont($outputLangs), '', $default_font_size - 2); // We use a smaller font
                    $pdf->SetFillColor($progressColor[0], $progressColor[1], $progressColor[2]);
                    $pdf->SetTextColor($progressTextColor, $progressTextColor, $progressTextColor);
                    $pdf->SetXY($this->posxprogress + 1, $curY);
                    $pdf->MultiCell($this->posxuser - $this->posxprogress - 2, $rowHeight, $progress . '%', 0, 'C', true, 1, null, null, true, 0, false, true, $rowHeight, 'M');
                    $pdf->SetFillColor(255, 255, 255);
                    $pdf->SetTextColor(0, 0, 0);
                    $pdf->SetFont(pdf_getPDFFont($outputLangs), '', $default_font_size - 1); // We restore font

					// Risk assessment
					if ($conf->global->DIGIRISKDOLIBARR_PROJECTDOCUMENT_DISPLAY_RISKASSESSMENT_COLOR) {
                        $pdf->SetTextColor(255, 255, 255);
						if ($lastEvaluation < 47) {
                            $pdf->SetFillColor(236, 236, 236);
                            $pdf->SetTextColor(0, 0, 0);
						} else if ($lastEvaluation < 51) {
                            $pdf->SetFillColor(233, 173, 79);
						} else if ($lastEvaluation < 80) {
                            $pdf->SetFillColor(224, 83, 83);
						} else {
                            $pdf->SetFillColor(43, 43, 43);
						}
					}
					$pdf->SetXY($this->posxriskassessment, $curY);
					$pdf->MultiCell($this->page_largeur - $this->marge_droite - $this->posxriskassessment, $rowHeight, $lastEvaluation, 0, 'C', true, 1, null, null, true, 0, false, true, $rowHeight, 'M');
					$pdf->SetTextColor(0, 0, 0);

					// Add line
					if (!empty($conf->global->MAIN_PDF_DASH_BETWEEN_LINES) && $i < ($nblines - 1)) {
						$pdf->setPage($pageposafter);
						$pdf->SetLineStyle(array('dash'=>'1,1', 'color'=>array(80, 80, 80)));
						//$pdf->SetDrawColor(190,190,200);
						$pdf->line($this->marge_gauche, $nexY + 1, $this->page_largeur - $this->marge_droite, $nexY + 1);
						$pdf->SetLineStyle(array('dash'=>0));
					}

					$nexY += 2; // Add space between lines

					// Detect if some page were added automatically and output _tableau for past pages
					while ($pagenb < $pageposafter) {
						$pdf->setPage($pagenb);
						if ($pagenb == 1) {
							$this->_tableau($pdf, $tab_top, $this->page_hauteur - $tab_top - $heightforfooter, 0, $outputLangs, 0, 1);
						} else {
							$this->_tableau($pdf, $tab_top_newpage, $this->page_hauteur - $tab_top_newpage - $heightforfooter, 0, $outputLangs, 1, 1);
						}
						$this->_pagefoot($pdf, $object, $outputLangs, 1);
						$pagenb++;
						$pdf->setPage($pagenb);
						$pdf->setPageOrientation('', 1, 0); // The only function to edit the bottom margin of current page to set it.
						if (empty($conf->global->MAIN_PDF_DONOTREPEAT_HEAD)) {
							$this->_pagehead($pdf, $object, 0, $outputLangs);
						}
						if (!empty($tplidx)) {
							$pdf->useTemplate($tplidx);
						}
					}
					if (isset($object->lines[$i + 1]->pagebreak) && $object->lines[$i + 1]->pagebreak) {
						if ($pagenb == 1) {
							$this->_tableau($pdf, $tab_top, $this->page_hauteur - $tab_top - $heightforfooter, 0, $outputLangs, 0, 1);
						} else {
							$this->_tableau($pdf, $tab_top_newpage, $this->page_hauteur - $tab_top_newpage - $heightforfooter, 0, $outputLangs, 1, 1);
						}
						$this->_pagefoot($pdf, $object, $outputLangs, 1);
						// New page
						$pdf->AddPage($this->orientation);
						if (!empty($tplidx)) {
							$pdf->useTemplate($tplidx);
						}
						$pagenb++;
						if (empty($conf->global->MAIN_PDF_DONOTREPEAT_HEAD)) {
							$this->_pagehead($pdf, $object, 0, $outputLangs);
						}
					}
				}

				// Break line between total budget and tasks
				$curY += 10;
				$pdf->line($this->marge_gauche, $curY, $this->page_largeur - $this->marge_droite, $curY);
				$curY += 5;
				$totalbudget = price($totalbudget, 0, $langs, 1, 0, 0, $conf->currency);

				// Total budget of task
				$pdf->SetXY($this->posxref, $curY);
				$pdf->MultiCell($this->posxbudget - $this->posxlabel, 3, $outputLangs->convToOutputCharset($langs->transnoentities('TotalBudget')) . ' : ' . $outputLangs->convToOutputCharset($totalbudget), 0, 'L');


				// Show square
				if ($pagenb == 1) {
					$this->_tableau($pdf, $tab_top, $this->page_hauteur - $tab_top - $heightforinfotot - $heightforfreetext - $heightforfooter, 0, $outputLangs, 0, 0);
				} else {
					$this->_tableau($pdf, $tab_top_newpage, $this->page_hauteur - $tab_top_newpage - $heightforinfotot - $heightforfreetext - $heightforfooter, 0, $outputLangs, 1, 0);
				}
				$bottomlasttab = $this->page_hauteur - $heightforinfotot - $heightforfreetext - $heightforfooter + 1;



				// Footer of the page
				$this->_pagefoot($pdf, $object, $outputLangs);
				if (method_exists($pdf, 'AliasNbPages')) {
					$pdf->AliasNbPages();
				}

				$pdf->Close();

				$pdf->Output($file, 'F');

				// Add pdfgeneration hook
				$hookmanager->initHooks(array('pdfgeneration'));
				$parameters = array('file'=>$file, 'object'=>$object, 'outputlangs'=>$outputLangs);
				global $action;
				$reshook = $hookmanager->executeHooks('afterPDFCreation', $parameters, $this, $action); // Note that $action and $object may have been modified by some hooks
				if ($reshook < 0) {
					$this->error = $hookmanager->error;
					$this->errors = $hookmanager->errors;
				}

				if (!empty($conf->global->MAIN_UMASK)) {
					@chmod($file, octdec($conf->global->MAIN_UMASK));
				}

				$this->result = array('fullpath'=>$file);

				return 1; // No error
			} else {
				$this->error = $langs->transnoentities('ErrorCanNotCreateDir', $dir);
				return 0;
			}
		} else {
			$this->error = $langs->transnoentities('ErrorConstantNotDefined', 'PROJECT_OUTPUTDIR');
			return 0;
		}
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 *   Show table for lines
	 *
	 *   @param		TCPDF		$pdf     		Object PDF
	 *   @param		float		$tab_top		Top position of table
	 *   @param		float		$tab_height		Height of table (rectangle)
	 *   @param		int			$nexY			Y
	 *   @param		Translate	$outputLangs	Langs object
	 *   @param		int			$hidetop		Hide top bar of array
	 *   @param		int			$hidebottom		Hide bottom bar of array
	 *   @return	void
	 */
	protected function _tableau(&$pdf, $tab_top, $tab_height, $nexY, $outputLangs, $hidetop = 0, $hidebottom = 0)
	{
		global $conf, $mysoc;

		$heightoftitleline = 10;

		$default_font_size = pdf_getPDFFontSize($outputLangs);

		$pdf->SetDrawColor(128, 128, 128);

		// Draw rect of all tab (title + lines). Rect takes a length in 3rd parameter
		$pdf->Rect($this->marge_gauche, $tab_top, $this->page_largeur - $this->marge_gauche - $this->marge_droite, $tab_height);

		// Line takes a position y in 3rd parameter
		$pdf->line($this->marge_gauche, $tab_top + $heightoftitleline, $this->page_largeur - $this->marge_droite, $tab_top + $heightoftitleline);

		$pdf->SetTextColor(0, 0, 0);
		$pdf->SetFont(pdf_getPDFFont($outputLangs), '', $default_font_size);

        // Task ref
		$pdf->SetXY($this->posxref, $tab_top + 1);
		$pdf->MultiCell($this->posxlabel - $this->posxref, 3, $outputLangs->transnoentities('Tasks'), '', 'L');

        // Task label
        $pdf->SetXY($this->posxlabel, $tab_top + 1);
        $pdf->MultiCell($this->posxelement - $this->posxlabel, 3, $outputLangs->transnoentities('PapripactTaskLabel'), 0, 'L');

        // GP/UT carrying the risk of the task
        $pdf->SetXY($this->posxelement, $tab_top + 1);
        $pdf->MultiCell($this->posxdatestart - $this->posxelement, 3, $outputLangs->transnoentities('ActionPlanElement'), 0, 'L');

        // Date start
        $pdf->SetXY($this->posxdatestart, $tab_top + 1);
        $pdf->MultiCell($this->posxdateend - $this->posxdatestart, 3, $outputLangs->transnoentities('Début'), 0, 'C');

        // Date end
        $pdf->SetXY($this->posxdateend, $tab_top + 1);
        $pdf->MultiCell($this->posxworkload - $this->posxdateend, 3, $outputLangs->transnoentities('Fin'), 0, 'C');

        // Task Workload
        $pdf->SetXY($this->posxworkload, $tab_top + 1);
        $pdf->MultiCell($this->posxbudget - $this->posxworkload, 3, $outputLangs->transnoentities('CTP(h)'), 0, 'C');

        // Task Budget
        $pdf->SetXY($this->posxbudget, $tab_top + 1);
        $pdf->MultiCell($this->posxprogress - $this->posxbudget, 3, $outputLangs->transnoentities('Budget'), 0, 'C');

        // Task Progress
        $pdf->SetXY($this->posxprogress, $tab_top + 1);
        $pdf->MultiCell($this->posxuser - $this->posxprogress, 3, $outputLangs->transnoentities('ARD(%)'), 0, 'C');

        // Executive user
        $pdf->SetXY($this->posxuser, $tab_top + 1);
        $pdf->MultiCell($this->posxrisk - $this->posxuser, 3, $outputLangs->transnoentities('Resp.'), 0, 'C');

        // Task Risk
		$pdf->SetXY($this->posxrisk, $tab_top + 1);
		$pdf->MultiCell($this->posxriskcategory - $this->posxrisk, 3, $outputLangs->transnoentities('Risk'), '', 'L');

        // Rsk Category
        $pdf->SetXY($this->posxriskcategory, $tab_top + 1);
        $pdf->MultiCell($this->posxdescription - $this->posxriskcategory, 3, $outputLangs->transnoentities('RiskCategoryEdit'), '', 'L');

        // Risk description and last assessment
        $pdf->SetXY($this->posxdescription, $tab_top + 1);
        $pdf->MultiCell($this->posxriskassessment - $this->posxdescription, 3, $outputLangs->transnoentities('PapripactRiskDescriptionAssessment'), '', 'L');

        // Risk Evaluation
		$pdf->SetXY($this->posxriskassessment, $tab_top + 1);
		$pdf->MultiCell($this->page_largeur - $this->marge_droite - $this->posxriskassessment, 3, $outputLangs->transnoentities('Cot.'), '', 'C');
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 *  Show the columns of a line that can run over several lines: the label of the task, the description of its
	 *  risk and the comment of the last assessment. The PDF is left on the page and at the Y of the one ending lowest.
	 *
	 *  @param  TCPDF     $pdf               Object PDF
	 *  @param  float     $curY              Top of the line
	 *  @param  string    $label             Label of the task
	 *  @param  string    $riskDescription   Description of the risk
	 *  @param  string    $assessmentComment Comment of the last assessment of the risk
	 *  @param  Translate $outputLangs       Langs object
	 *  @param  int       $defaultFontSize   Default font size
	 *  @return void
	 */
	protected function _tallColumns(&$pdf, $curY, $label, $riskDescription, $assessmentComment, $outputLangs, $defaultFontSize)
	{
		$startPage = $pdf->getPage();

		$pdf->SetFont(pdf_getPDFFont($outputLangs), '', $defaultFontSize - 1);
		$pdf->SetXY($this->posxlabel, $curY);
		$pdf->MultiCell($this->posxelement - $this->posxlabel, 3, $outputLangs->convToOutputCharset($label), 0, 'L');
		$endPage = $pdf->getPage();
		$endY    = $pdf->GetY();

		// The comment of the assessment goes in italics under the description
		$pdf->setPage($startPage);
		$pdf->SetXY($this->posxdescription, $curY);
		foreach (['' => $riskDescription, 'I' => $assessmentComment] as $style => $text) {
			if (dol_strlen($text)) {
				$pdf->SetFont(pdf_getPDFFont($outputLangs), $style, $defaultFontSize - 3);
				$pdf->SetX($this->posxdescription);
				$pdf->MultiCell($this->posxriskassessment - $this->posxdescription - 1, 3, $outputLangs->convToOutputCharset($text), 0, 'L');
			}
		}
		if ($pdf->getPage() > $endPage || ($pdf->getPage() == $endPage && $pdf->GetY() > $endY)) {
			$endPage = $pdf->getPage();
			$endY    = $pdf->GetY();
		}

		$pdf->setPage($endPage);
		$pdf->SetY($endY);
		$pdf->SetFont(pdf_getPDFFont($outputLangs), '', $defaultFontSize - 1);
	}
	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 *  Show top header of page.
	 *
	 *  @param	TCPDF		$pdf     		Object PDF
	 *  @param  Project		$object     	Object to show
	 *  @param  int	    	$showaddress    0=no, 1=yes
	 *  @param  Translate	$outputLangs	Object lang for output
	 *  @return	void
	 */
	protected function _pagehead(&$pdf, $object, $showaddress, $outputLangs)
	{
		global $langs, $conf, $mysoc;

		$default_font_size = pdf_getPDFFontSize($outputLangs);

		pdf_pagehead($pdf, $outputLangs, $this->page_hauteur);

		$pdf->SetTextColor(0, 0, 60);
		$pdf->SetFont(pdf_getPDFFont($outputLangs), 'B', $default_font_size + 3);

		$posx = $this->page_largeur - $this->marge_droite - 100;
		$posy = $this->marge_haute;

		$pdf->SetXY($this->marge_gauche, $posy);

        // PAPRIPACT title
        $pdf->Cell(0, 10, 'PAPRIPACT - ' . getDolGlobalString('MAIN_INFO_SOCIETE_NOM') . ' ' . dol_print_date($object->date_start, 'day', false, $outputLangs, true) . ' - ' . dol_print_date($object->date_end, 'day', false, $outputLangs, true), 0, 1, 'C');
        $pdf->Cell(0, 10, $langs->transnoentities('PapripactFullName'), 0, 1, 'C');
		// Logo
		$logo = $conf->mycompany->dir_output.'/logos/'.$mysoc->logo;
		if ($mysoc->logo) {
			if (is_readable($logo)) {
				$height = pdf_getHeightForLogo($logo);
				$pdf->Image($logo, $this->marge_gauche, $posy, 0, $height); // width=0 (auto)
			} else {
				$pdf->SetTextColor(200, 0, 0);
				$pdf->SetFont(pdf_getPDFFont($outputLangs), 'B', $default_font_size - 2);
				$pdf->MultiCell(100, 3, $langs->transnoentities('ErrorLogoFileNotFound', $logo), 0, 'L');
				$pdf->MultiCell(100, 3, $langs->transnoentities('ErrorGoToModuleSetup'), 0, 'L');
			}
		} else {
			$pdf->MultiCell(100, 4, $outputLangs->transnoentities($this->emetteur->name), 0, 'L');
		}

		$pdf->SetFont(pdf_getPDFFont($outputLangs), 'B', $default_font_size + 3);
		$pdf->SetXY($posx, $posy);
		$pdf->SetTextColor(0, 0, 60);
		$pdf->MultiCell(100, 4, $outputLangs->transnoentities('Project') . ' ' .$outputLangs->convToOutputCharset($object->ref), '', 'R');
		$pdf->SetFont(pdf_getPDFFont($outputLangs), '', $default_font_size + 2);

		$posy += 6;
		$pdf->SetXY($posx, $posy);
		$pdf->SetTextColor(0, 0, 60);
		$pdf->MultiCell(100, 4, $outputLangs->transnoentities('DateStart') . ' : ' . dol_print_date($object->date_start, 'day', false, $outputLangs, true), '', 'R');

		if ($object->date_end) {
			$posy += 6;
			$pdf->SetXY($posx, $posy);
			$pdf->MultiCell(100, 4, $outputLangs->transnoentities('DateEnd') . ' : ' . dol_print_date($object->date_end, 'day', false, $outputLangs, true), '', 'R');
		}

		if (is_object($object->thirdparty)) {
			$posy += 6;
			$pdf->SetXY($posx, $posy);
			$pdf->MultiCell(100, 4, $outputLangs->transnoentities('ThirdParty'). ' : ' .$object->thirdparty->getFullName($outputLangs), '', 'R');
		}

		$pdf->SetTextColor(0, 0, 60);

		// Add list of linked objects
		/* Removed: A project can have more than thousands linked objects (orders, invoices, proposals, etc....
		$object->fetchObjectLinked();

		foreach($object->linkedObjects as $objecttype => $objects)
		{
			var_dump($objects);exit;
			if ($objecttype == 'commande')
			{
				$outputLangs->load('orders');
				$num=count($objects);
				for ($i=0;$i<$num;$i++)
				{
					$posy+=4;
					$pdf->SetXY($posx,$posy);
					$pdf->SetFont(pdf_getPDFFont($outputLangs),'', $default_font_size - 1);
					$text=$objects[$i]->ref;
					if ($objects[$i]->ref_client) $text.=' ('.$objects[$i]->ref_client.')';
					$pdf->MultiCell(100, 4, $outputLangs->transnoentities("RefOrder")." : ".$outputLangs->transnoentities($text), '', 'R');
				}
			}
		}
		*/
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 *  Show footer of page. Need this->emetteur object
	 *
	 *  @param	TCPDF		$pdf     			PDF
	 *  @param	Project		$object				Object to show
	 *  @param	Translate	$outputLangs		Object lang for output
	 *  @param	int			$hidefreetext		1=Hide free text
	 *  @return    int
	 */
	protected function _pagefoot(&$pdf, $object, $outputLangs, $hidefreetext = 0)
	{
		global $conf;
		$showdetails = empty($conf->global->MAIN_GENERATE_DOCUMENTS_SHOW_FOOT_DETAILS) ? 0 : $conf->global->MAIN_GENERATE_DOCUMENTS_SHOW_FOOT_DETAILS;
		return pdf_pagefoot($pdf, $outputLangs, 'PROJECT_FREE_TEXT', $this->emetteur, $this->marge_basse, $this->marge_gauche, $this->page_hauteur, $object, $showdetails, $hidefreetext);
	}
}
