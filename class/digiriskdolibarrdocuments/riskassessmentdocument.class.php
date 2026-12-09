<?php
/* Copyright (C) 2021-2024 EVARISK <technique@evarisk.com>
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
 */

/**
 * \file        class/digiriskdocuments/riskassessmentdocument.class.php
 * \ingroup     digiriskdolibarr
 * \brief       This file is a class file for RiskAssessmentDocument
 */

require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';

require_once __DIR__ . '/../digiriskdocuments.class.php';

/**
 * Class for RiskAssessmentDocument
 */
class RiskAssessmentDocument extends DigiriskDocuments
{
	/**
	 * @var string Module name
	 */
	public $module = 'digiriskdolibarr';

	/**
	 * @var string Element type of object
	 */
	public $element = 'riskassessmentdocument';

    /**
     * @var string Name of icon for riskassessmentdocument. Must be a 'fa-xxx' fontawesome code (or 'fa-xxx_fa_color_size') or 'riskassessmentdocument@digiriskdolibarr' if picto is file 'img/object_riskassessmentdocument.png'
     */
    public string $picto = 'fontawesome_fa-file-alt_fas_#d35968';

	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct(DoliDB $db)
	{
		parent::__construct($db, $this->module, $this->element);
	}

	/**
	 * Function for JSON filling before saving in database
	 *
	 * @param $object
	 * @return false|string
	 */
	public function RiskAssessmentDocumentFillJSON()
	{
		global $conf, $user;

		$json = [];
        $now  = dol_now(); // To change later because we have to use this->date_creation

        $userTmp = new User($this->db);

		if (!isset($conf->global->DIGIRISKDOLIBARR_RISKASSESSMENTDOCUMENT_AUDIT_START_DATE) || dol_strlen($conf->global->DIGIRISKDOLIBARR_RISKASSESSMENTDOCUMENT_AUDIT_START_DATE) < 1) {
			dolibarr_set_const($this->db, 'DIGIRISKDOLIBARR_RISKASSESSMENTDOCUMENT_AUDIT_START_DATE', dol_now(), 'chaine', 0, '', $conf->entity);
		}
		if (!isset($conf->global->DIGIRISKDOLIBARR_RISKASSESSMENTDOCUMENT_AUDIT_END_DATE) || !strlen($conf->global->DIGIRISKDOLIBARR_RISKASSESSMENTDOCUMENT_AUDIT_END_DATE)) {
			dolibarr_set_const($this->db, 'DIGIRISKDOLIBARR_RISKASSESSMENTDOCUMENT_AUDIT_END_DATE', dol_now(), 'chaine', 0, '', $conf->entity);
		}

		// *** JSON FILLING ***
		$json['RiskAssessmentDocument']['nomEntreprise']  = getDolGlobalString('MAIN_INFO_SOCIETE_NOM');
		$json['RiskAssessmentDocument']['dateAudit']      = dol_print_date($conf->global->DIGIRISKDOLIBARR_RISKASSESSMENTDOCUMENT_AUDIT_START_DATE, 'day', 'tzuser') . ' - ' . dol_print_date($conf->global->DIGIRISKDOLIBARR_RISKASSESSMENTDOCUMENT_AUDIT_END_DATE, 'day', 'tzuser');
		$json['RiskAssessmentDocument']['emetteurDUER']   = $user->lastname . ' ' . $user->firstname;
		$json['RiskAssessmentDocument']['dateGeneration'] = dol_print_date($now, 'dayhour', 'tzuser');

		$userRecipient = json_decode($conf->global->DIGIRISKDOLIBARR_RISKASSESSMENTDOCUMENT_RECIPIENT);

        $json['RiskAssessmentDocument']['destinataireDUER'] = '';
        $json['RiskAssessmentDocument']['telephone'] = '';
        $json['RiskAssessmentDocument']['portable'] = '';
		if (is_array($userRecipient) && !empty($userRecipient)) {
			foreach ($userRecipient as $recipientId) {
				$userTmp->fetch($recipientId);

				$json['RiskAssessmentDocument']['destinataireDUER'] .= dol_strtoupper($userTmp->lastname) . ' ' . ucfirst($userTmp->firstname) . chr(0x0A);
				$json['RiskAssessmentDocument']['telephone']        .= (dol_strlen($userTmp->office_phone) > 0 ? $userTmp->office_phone : '-') . chr(0x0A);
				$json['RiskAssessmentDocument']['portable']         .= (dol_strlen($userTmp->user_mobile) > 0 ? $userTmp->user_mobile : '-') . chr(0x0A);
			}
		}

		$json['RiskAssessmentDocument']['methodologie']       = $conf->global->DIGIRISKDOLIBARR_RISKASSESSMENTDOCUMENT_METHOD;
		$json['RiskAssessmentDocument']['sources']            = $conf->global->DIGIRISKDOLIBARR_RISKASSESSMENTDOCUMENT_SOURCES;
		$json['RiskAssessmentDocument']['remarqueImportante'] = $conf->global->DIGIRISKDOLIBARR_RISKASSESSMENTDOCUMENT_IMPORTANT_NOTES;

		$jsonFormatted = json_encode($json, JSON_UNESCAPED_UNICODE);

		return $jsonFormatted;
	}

    /**
     * Models of the risk assessment document tab that are not the document itself: the user guide
     * explains it and the CSE presentation presents it. The archive of the groupment and work unit
     * documents goes with the document only, generating one of these must not rebuild every sheet
     */
    public const MODELS_WITHOUT_ARCHIVE = ['riskassessmentdocumentguide', 'csepresentationdocument'];

    /**
     * Return the model the sheet of each type of element is generated with in the ZIP archive: the default model of
     * the type, the first one available when none is set
     *
     * @return array<string, string> Model by element type ('groupment', 'workunit'), empty if a type has no model
     */
    public function getDigiriskElementDocumentModels(): array
    {
        global $langs;

        $models                        = [];
        $digiriskElementDocumentLabels = ['groupment' => 'GroupmentDocument', 'workunit' => 'WorkUnitDocument'];
        foreach ($digiriskElementDocumentLabels as $digiriskElementObject => $digiriskElementDocumentLabel) {
            $modelList = saturne_get_list_of_models($this->db, $digiriskElementObject . 'document');
            if (!is_array($modelList) || empty($modelList)) {
                $this->error = $langs->trans('ErrorNoDocumentModelFound', $langs->transnoentities($digiriskElementDocumentLabel));
                return [];
            }

            $model        = '';
            $defaultModel = getDolGlobalString(dol_strtoupper($this->module) . '_' . dol_strtoupper($digiriskElementObject . 'document') . '_DEFAULT_MODEL');
            if (!dol_strlen($defaultModel)) {
                $model = key($modelList);
            } else {
                foreach ($modelList as $modelKey => $modelLabel) {
                    if (strpos($modelKey, $defaultModel) !== false) {
                        $model = $modelKey;
                    }
                }
            }
            $models[$digiriskElementObject] = str_replace($digiriskElementObject . 'document_custom_odt', $digiriskElementObject . 'document_odt', $model);
        }

        return $models;
    }

    /**
     * Generate the sheet of a groupment or a workunit, with the model of its type in the ZIP archive
     *
     * @param  DigiriskElement       $digiriskElement Groupment or workunit
     * @param  array<string, string> $models          Model by element type, from getDigiriskElementDocumentModels()
     * @param  Translate             $outputLangs     Lang object to use for output
     * @param  int                   $hideDetails     Do not show line details
     * @param  int                   $hideDesc        Do not show desc
     * @param  int                   $hideRef         Do not show ref
     * @return string                                 Name of the generated file in the folder of the element, empty if KO
     * @throws Exception
     */
    public function generateDigiriskElementDocument(DigiriskElement $digiriskElement, array $models, Translate $outputLangs, int $hideDetails = 0, int $hideDesc = 0, int $hideRef = 0): string
    {
        global $langs, $user;

        $digiriskElementDocument          = new DigiriskDocuments($this->db, $this->module, $digiriskElement->element_type . 'document');
        $digiriskElementDocument->element = $digiriskElement->element_type . 'document';

        $moreParams = ['object' => $digiriskElement, 'zone' => 'private', 'user' => $user];

        $result = $digiriskElementDocument->generateDocument($models[$digiriskElement->element_type] ?? '', $outputLangs, $hideDetails, $hideDesc, $hideRef, $moreParams);
        if ($result <= 0 || !dol_strlen($digiriskElementDocument->last_main_doc)) {
            // Only the document object knows the underlying cause (numbering conflict, missing ODT template, ...)
            $this->error  = $langs->trans('ErrorFailToGenerateDigiriskElementDocument', $digiriskElement->ref . ' - ' . $digiriskElement->label);
            $this->errors = array_filter(array_merge([$digiriskElementDocument->error], (array) $digiriskElementDocument->errors));
            return '';
        }

        return $digiriskElementDocument->last_main_doc;
    }

    /**
     * Generate the sheets the ZIP archive holds, a step each of a generation sent to the background
     * (saturne/class/saturnedocumentgeneration.class.php): the user follows them, and a generation picked up again
     * goes on from the sheet it reached. The risk assessment document itself is the last step
     *
     * @param  SaturneDocumentGeneration $generation      Generation the request runs
     * @param  string                    $documentModel   Model of the risk assessment document
     * @param  Translate                 $outputLangs     Lang object to use for output
     * @param  DigiriskElement           $digiriskElement Groupment or workunit object, to fetch them all
     * @return array<int, string>                         Sheets generated, [element id => file name], for the archive
     * @throws Exception
     */
    public function generateDigiriskElementDocumentsInSteps(SaturneDocumentGeneration $generation, string $documentModel, Translate $outputLangs, DigiriskElement $digiriskElement): array
    {
        global $conf, $langs;

        // The elements of the archive: those of the current entity. When it fails, the archive tells why
        $digiriskElements = [];
        if (getDolGlobalInt('DIGIRISKDOLIBARR_GENERATE_ARCHIVE_WITH_DIGIRISKELEMENT_DOCUMENTS') && !in_array(explode(':', $documentModel)[0], self::MODELS_WITHOUT_ARCHIVE, true)) {
            $digiriskElements = $digiriskElement->fetchDigiriskElementFlat(0, [], 'current');
            $digiriskElements = is_array($digiriskElements) ? $digiriskElements : [];
        }

        $steps = [];
        foreach ($digiriskElements as $digiriskElementSingle) {
            $steps[] = [
                'key'   => 'sheet-' . $digiriskElementSingle['object']->id,
                'label' => $digiriskElementSingle['object']->ref . ' - ' . $digiriskElementSingle['object']->label,
                'depth' => (int) $digiriskElementSingle['depth'],
            ];
        }
        $steps[] = ['key' => 'document', 'label' => $langs->transnoentities(empty($digiriskElements) ? 'RiskAssessmentDocument' : 'RiskAssessmentDocumentWithArchive')];
        $generation->plan($steps);

        if (empty($digiriskElements)) {
            return [];
        }

        $models = $this->getDigiriskElementDocumentModels();
        if (empty($models)) {
            $generation->abort(dol_string_nohtmltag($this->error));
        }

        $documents = [];
        foreach ($digiriskElements as $digiriskElementSingle) {
            $element = $digiriskElementSingle['object'];
            $sheet   = $generation->runStep('sheet-' . $element->id, function () use ($element, $models, $outputLangs, $conf) {
                $fileName = $this->generateDigiriskElementDocument($element, $models, $outputLangs);
                if (!dol_strlen($fileName)) {
                    throw new RuntimeException(dol_string_nohtmltag(implode(' ', array_unique(array_filter(array_merge([$this->error], (array) $this->errors))))));
                }

                return [
                    'name' => $fileName,
                    'url'  => DOL_URL_ROOT . '/document.php?modulepart=digiriskdolibarr&file=' . urlencode($element->element_type . 'document/' . $element->ref . '/' . $fileName) . '&entity=' . ((int) $conf->entity),
                ];
            });
            $documents[$element->id] = $sheet['name'] ?? '';
        }

        return $documents;
    }

    /**
     * Return the files of the risk assessment document last generated, for a generation sent to the background
     *
     * @param  string                                         $uploadDir Folder of the documents of the module
     * @return array<int, array{name: string, url: string, size: int}> The document, its PDF and its ZIP archive, those generated
     */
    public function getGeneratedFiles(string $uploadDir): array
    {
        global $conf;

        $fileName = pathinfo($this->last_main_doc, PATHINFO_FILENAME);
        $files    = [];
        foreach (array_unique([basename($this->last_main_doc), $fileName . '.pdf', $fileName . '.zip']) as $name) {
            $path = $uploadDir . '/' . $this->element . '/' . $name;
            if (is_file($path)) {
                $files[] = [
                    'name' => $name,
                    'url'  => DOL_URL_ROOT . '/document.php?modulepart=digiriskdolibarr&file=' . urlencode($this->element . '/' . $name) . '&entity=' . ((int) $conf->entity),
                    'size' => (int) dol_filesize($path),
                ];
            }
        }

        return $files;
    }

    /**
     * Generate a ZIP archive with the risk assessment document and all the groupment/workunit documents
     *
     * @param  array     $moreparams  More parameters (digiriskElement, uploadDir, user), and digiriskElementDocuments:
     *                                sheets already generated, [element id => file name in the folder of the element]
     * @param  Translate $outputLangs Lang object to use for output
     * @param  int       $hideDetails Do not show line details
     * @param  int       $hideDesc    Do not show desc
     * @param  int       $hideRef     Do not show ref
     * @param  string    $documentModel Model the document was just generated with, "name:template path" for an ODT one
     * @return int                      0 if archive generation is disabled or not for this model, 1 if OK, -1 if KO
     * @throws Exception
     */
    public function generateArchiveWithDigiriskElementDocuments($moreparams, $outputLangs, $hideDetails, $hideDesc, $hideRef, string $documentModel = '')
    {
        global $conf, $langs;

        if (!getDolGlobalInt('DIGIRISKDOLIBARR_GENERATE_ARCHIVE_WITH_DIGIRISKELEMENT_DOCUMENTS')) {
            return 0;
        }

        // Not $model: $models below holds the models of the groupment and work unit documents
        if (in_array(explode(':', $documentModel)[0], self::MODELS_WITHOUT_ARCHIVE, true)) {
            return 0;
        }

        // Both values come from the caller. An empty one turns every path below into a relative
        // one, and dol_copy() then fails on a truncated name instead of naming the real cause.
        if (!dol_strlen($moreparams['uploadDir'] ?? '')) {
            $this->error = $langs->trans('ErrorDirNotFound', $this->module . ' (entity ' . (int) $conf->entity . ')');
            return -1;
        }

        if (!dol_strlen($this->last_main_doc)) {
            $this->error = $langs->trans('ErrorFileNotFound', $this->ref);
            return -1;
        }

        // Elements of the current entity only. The default scope also brings the ones other entities
        // share, whose sheets came out empty, numbered here and filed with the local element of the
        // same ref. The risks they share to a local element are in its own sheet - issues #5741, #5736
        $digiriskElements = $moreparams['digiriskElement']->fetchDigiriskElementFlat(0, [], 'current');
        if (!is_array($digiriskElements) || empty($digiriskElements)) {
            $this->error = $langs->trans('ErrorFailToFetchDigiriskElements');
            return -1;
        }

        $uploadDir = $moreparams['uploadDir'] . '/' . $this->element;

        $fileName = pathinfo($this->last_main_doc, PATHINFO_FILENAME);
        $zipPath  = $uploadDir . '/' . $fileName;
        $result   = dol_mkdir($zipPath);
        if ($result < 0) {
            $this->error = $langs->trans('ErrorCanNotCreateDir', $zipPath);
            return -1;
        }

        $result = dol_copy($uploadDir . '/' . $this->last_main_doc, $zipPath . '/' . $this->last_main_doc);
        if ($result < 0) {
            $this->error = $langs->trans('ErrorFailToCopyFile', $uploadDir . '/' . $this->last_main_doc, $zipPath . '/' . $this->last_main_doc);
            return -1;
        }

        if (file_exists($uploadDir . '/' . $fileName . '.pdf')) {
            $result = dol_copy($uploadDir . '/' . $fileName . '.pdf', $zipPath . '/' . $fileName . '.pdf');
            if ($result < 0) {
                $this->error = $langs->trans('ErrorFailToCopyFile', $uploadDir . '/' . $fileName . '.pdf', $zipPath . '/' . $fileName . '.pdf');
                return -1;
            }
        }

        $models = $this->getDigiriskElementDocumentModels();
        if (empty($models)) {
            return -1;
        }

        foreach (array_keys($models) as $digiriskElementObject) {
            $digiriskElementDocumentPaths[$digiriskElementObject] = $moreparams['uploadDir'] . '/' . $digiriskElementObject . 'document';

            $digiriskElementDocumentZipPaths[$digiriskElementObject] = $zipPath . '/' . $digiriskElementObject . 'document';
            $result                                                  = dol_mkdir($digiriskElementDocumentZipPaths[$digiriskElementObject]);
            if ($result < 0) {
                $this->error = $langs->trans('ErrorCanNotCreateDir', $digiriskElementDocumentZipPaths[$digiriskElementObject]);
                return -1;
            }
        }

        // Sheets the generation modal of the page generated just before, one request each: taken as they are instead
        // of being generated again. A name that is not a file of the folder of its element is generated here
        $generatedDocuments = (array) ($moreparams['digiriskElementDocuments'] ?? []);

        foreach ($digiriskElements as $digiriskElementSingle) {
            $digiriskElement             = $digiriskElementSingle['object'];
            $digiriskElementDocumentPath = $digiriskElementDocumentPaths[$digiriskElement->element_type] . '/' . $digiriskElement->ref;

            $documentName = $generatedDocuments[$digiriskElement->id] ?? '';
            if (!is_string($documentName) || !dol_strlen($documentName) || $documentName !== basename($documentName) || !is_file($digiriskElementDocumentPath . '/' . $documentName)) {
                $documentName = $this->generateDigiriskElementDocument($digiriskElement, $models, $outputLangs, (int) $hideDetails, (int) $hideDesc, (int) $hideRef);
                if (!dol_strlen($documentName)) {
                    return -1;
                }
            }

            $result = dol_copy($digiriskElementDocumentPath . '/' . $documentName, $digiriskElementDocumentZipPaths[$digiriskElement->element_type] . '/' . $documentName);
            if ($result < 0) {
                $this->error = $langs->trans('ErrorFailToCopyFile', $digiriskElementDocumentPath . '/' . $documentName, $digiriskElementDocumentZipPaths[$digiriskElement->element_type] . '/' . $documentName);
                return -1;
            }

            // The sheet of the element, not the risk assessment document ($this): looking for the PDF
            // of the latter in the folder of the element never found it - issue #5740
            $fileName = pathinfo($documentName, PATHINFO_FILENAME);
            if (file_exists($digiriskElementDocumentPath . '/' . $fileName . '.pdf')) {
                $result = dol_copy($digiriskElementDocumentPath . '/' . $fileName . '.pdf', $digiriskElementDocumentZipPaths[$digiriskElement->element_type] . '/' . $fileName . '.pdf');
                if ($result < 0) {
                    $this->error = $langs->trans('ErrorFailToCopyFile', $digiriskElementDocumentPath . '/' . $fileName . '.pdf', $digiriskElementDocumentZipPaths[$digiriskElement->element_type] . '/' . $fileName . '.pdf');
                    return -1;
                }
            }
        }

        $sourceDir = realpath($zipPath);
        $zipFile   = $sourceDir . '.zip';

        $zipArchive = new ZipArchive();
        $zipArchive->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourceDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($files as $file) {
            if (!$file->isDir()) {
                $filePath     = $file->getRealPath();
                // A zip only knows "/": realpath() gives "\" on a Windows server
                $relativePath = str_replace('\\', '/', substr($filePath, strlen($sourceDir) + 1));

                $zipArchive->addFile($filePath, $relativePath);
                $zipArchive->setCompressionName($relativePath, ZipArchive::CM_DEFLATE);
            }
        }

        $zipArchive->close();

        return 1;
    }

    /**
     * Load dashboard info riskassessmentdocument
     *
     * @return array
     * @throws Exception
     */
    public function load_dashboard(): array
    {
        global $langs;

        $arrayGetGenerationDateInfos = $this->getGenerationDateInfos();

        $array['widgets'] = [
            'riskassessmentdocument' => [
                'title'       => $langs->transnoentities('RiskAssessmentDocument'),
                'picto'       => 'fas fa-book',
                'pictoColor'  => '#0D8AFF',
                'label'       => [$langs->transnoentities('NextGenerateDate') ?? '', $langs->transnoentities('LastGenerateDate') ?? '', $langs->transnoentities('DelayGenerateDate') ?? ''],
                'content'     => [$arrayGetGenerationDateInfos['nextgeneratedate'], $arrayGetGenerationDateInfos['lastgeneratedate'], $arrayGetGenerationDateInfos['delaygeneratedate']],
                'picto'       => 'fas fa-info-circle',
                'moreContent' => ['', $arrayGetGenerationDateInfos['moreContent'] ?? ''],
                'widgetName'  => $langs->transnoentities('RiskAssessmentDocument')
            ]
        ];

        return $array;
    }

    /**
     * Get generation date infos
     *
     * @param array $moreParam More param (Object/user/etc)
     *
     * @return array
     * @throws Exception
     */
    public function getGenerationDateInfos(array $moreParam = []): array
    {
        global $conf, $langs;

        $entity = (int) ($moreParam['entity'] ?? $conf->entity);

        $filter                  = ['customsql' => 't.type = "' . $this->element . '"' . ($moreParam['filter'] ?? '')];
        $riskAssessmentDocuments = $this->fetchAll('desc', 't.rowid', 1, 0, $filter);
        if (!empty($riskAssessmentDocuments) && is_array($riskAssessmentDocuments)) {
            $riskAssessmentDocument = array_shift($riskAssessmentDocuments);
            $now                    = dol_now('tzuser');
            $nextGenerateTimeStamp  = dol_time_plus_duree($riskAssessmentDocument->date_creation, '1', 'y');
            $nextGenerateDate       = dol_print_date($nextGenerateTimeStamp, 'day');
            $lastGenerateDate       = dol_print_date($riskAssessmentDocument->date_creation, 'day');

            $delayGenerateColor = '#C7BA10'; // Default color
            $delayGenerateDate    = (int) round(($nextGenerateTimeStamp - $now)/(3600 * 24));
            $delayGenerateFrequencies = [0 => '#FF3535', 30 => '#FD7E00', 60 => '#FFB700', 90 => '#C7BA10'];
            foreach ($delayGenerateFrequencies as $delayGenerateFrequency => $delayGenerateFrequencyDefaultColor) {
                if ($delayGenerateDate <= $delayGenerateFrequency) {
                    $delayGenerateColor = $delayGenerateFrequencyDefaultColor;
                    break;
                }
            }

            $array['nextgeneratedate']  = $nextGenerateDate;
            $array['lastgeneratedate']  = $lastGenerateDate;
            $array['delaygeneratedate'] = '<span style="color:' . $delayGenerateColor . ';">' . $delayGenerateDate . ' ' . $langs->transnoentities('Days')  . '</span>';
        } else {
            $array['nextgeneratedate']  = 'N/A';
            $array['lastgeneratedate']  = 'N/A';
            $array['delaygeneratedate'] = 'N/A';
        }

        require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';

        // The last DU PDF, not the last PDF of the folder: the user guide and the CSE presentation are generated there too
        $array['moreContent'] = '';
        $filter               = ['customsql' => 't.type = "' . $this->element . '" AND t.model_pdf = "riskassessmentdocumentclassic"' . ($moreParam['filter'] ?? '')];
        $duPdfDocuments       = $this->fetchAll('desc', 't.rowid', 1, 0, $filter);
        if (!empty($duPdfDocuments) && is_array($duPdfDocuments)) {
            $duPdfDocument = array_shift($duPdfDocuments);
            $filePath      = $this->element . '/' . $duPdfDocument->last_main_doc;
            if (!empty($duPdfDocument->last_main_doc) && dol_is_file(DOL_DATA_ROOT . '/' . ($entity > 1 ? $entity . '/' : '') . $this->module . '/' . $filePath)) {
                $fileUrl              = DOL_URL_ROOT . '/document.php?modulepart=' . $this->module . '&file=' . urlencode($filePath) . '&entity=' . $entity;
                $array['moreContent'] = '<a class="marginleftonly" href="' . $fileUrl . '" download>' . img_picto($langs->trans('File') . ' : ' . $duPdfDocument->last_main_doc, 'fa-file-pdf') . '</a>';
            }
        }

        return $array;
    }
}
