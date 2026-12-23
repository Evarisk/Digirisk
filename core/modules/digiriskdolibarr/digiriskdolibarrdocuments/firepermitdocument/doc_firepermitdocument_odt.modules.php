<?php
/* Copyright (C) 2021-2023 EVARISK <technique@evarisk.com>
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
 *	\file       core/modules/digiriskdolibarr/digiriskdocuments/firepermitdocument/doc_firepermitdocument_odt.modules.php
 *	\ingroup    digiriskdolibarr
 *	\brief      File of class to build ODT documents for digiriskdolibarr
 */

require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/images.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/company.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/doc.lib.php';

// Load Saturne libraries.
dol_include_once('/saturne/core/modules/saturne/modules_saturne.php');
dol_include_once('/saturne/class/saturneschedules.class.php');

require_once __DIR__ . '/../../../../../class/evaluator.class.php';
require_once __DIR__ . '/../../../../../class/riskanalysis/risk.class.php';
require_once __DIR__ . '/../../../../../class/riskanalysis/riskassessment.class.php';
require_once __DIR__ . '/../../../../../class/riskanalysis/risksign.class.php';
require_once __DIR__ . '/../../../../../class/preventionplan.class.php';
require_once __DIR__ . '/../../../../../lib/digiriskdolibarr_function.lib.php';

/**
 *	Class to build documents using ODF templates generator
 */
class doc_firepermitdocument_odt extends SaturneDocumentModel
{
	/**
	 * @var string Module.
	 */
	public string $module = 'digiriskdolibarr';

	/**
	 * @var string Document type.
	 */
	public string $document_type = 'firepermitdocument';

	/**
	 *	Constructor
	 *
	 *  @param		DoliDB		$db      Database handler
	 */
	public function __construct($db)
	{
		parent::__construct($db, $this->module, $this->document_type);
	}

	/**
	 * Return description of a module.
	 *
	 * @param  Translate $langs Lang object to use f or output.
	 * @return string           Description.
	 */
	public function info(Translate $langs): string
	{
		return parent::info($langs);
	}

	/**
	 * Fill all odt tags for segments lines.
	 *
	 * @param  Odf       $odfHandler  Object builder odf library.
	 * @param  Translate $outputLangs Lang object to use for output.
	 * @param  array     $moreParam   More param (Object/user/etc).
	 *
	 * @return int                    1 if OK, <=0 if KO.
	 * @throws Exception
	 */
	public function fillTagsLines(Odf $odfHandler, Translate $outputLangs, array $moreParam): int
	{
		global $conf, $moduleNameLowerCase, $langs;

		$object = $moreParam['object'];

		$digiriskelement = new DigiriskElement($this->db);
		$risk = new Risk($this->db);

		$firepermitline = new FirePermitLine($this->db);
		$firepermitlines = $firepermitline->fetchAll('', '', 0, 0, ['fk_firepermit' => $object->id]);

		$preventionplanline = new PreventionPLanLine($this->db);
		$preventionplanlines = $preventionplanline->fetchAll('', '', 0, 0, ['fk_preventionplan' => $object->fk_preventionplan]);

		try {
			$this->setAttendantsSegment($odfHandler, $outputLangs, $moreParam);
		} catch (OdfException $e) {
			$this->error = $e->getMessage();
			dol_syslog($this->error, LOG_WARNING);
			return -1;
		}

		// Replace tags of lines.
		try {
			// Get attendants role controller.
			$foundTagForLines = 1;
			try {
				$listLines = $odfHandler->setSegment('interventions');
			} catch (OdfException|OdfExceptionSegmentNotFound $e) {
				// We may arrive here if tags for lines not present into template.
				$foundTagForLines = 0;
				$listLines = '';
				dol_syslog($e->getMessage());
			}

			if ($foundTagForLines) {
				if (is_array($preventionplanlines) && !empty($preventionplanlines)) {
					foreach ($preventionplanlines as $line) {
						// A risk of the prevention plan may have no location: the element read before is not its own (#3524)
						$hasElement = $line->fk_element > 0 && $digiriskelement->fetch($line->fk_element) > 0;

						$tmpArray['key_unique'] = $line->ref;
						$tmpArray['unite_travail'] = $hasElement ? $digiriskelement->ref . ' - ' . $digiriskelement->label : ' ';
						$tmpArray['action'] = $line->description;
						$tmpArray['risk_photo'] = dol_buildpath('/digiriskdolibarr/img/categorieDangers/' . $risk->getDangerCategory($line) . '.png', 0);
						$tmpArray['nomPicto'] = (!empty($conf->global->DIGIRISKDOLIBARR_DOCUMENT_SHOW_PICTO_NAME) ? $risk->getDangerCategoryName($line) : ' ');
						$tmpArray['prevention'] = $line->prevention_method;

						$this->setTmpArrayVars($tmpArray, $listLines, $outputLangs);
					}
				}
				$odfHandler->mergeSegment($listLines);
			}

			// Get attendants role controller.
			$foundTagForLines = 1;
			try {
				$listLines = $odfHandler->setSegment('interventions_FP');
			} catch (OdfException|OdfExceptionSegmentNotFound $e) {
				// We may arrive here if tags for lines not present into template.
				$foundTagForLines = 0;
				$listLines = '';
				dol_syslog($e->getMessage());
			}

			if ($foundTagForLines) {
				if (is_array($firepermitlines) && !empty($firepermitlines)) {
					foreach ($firepermitlines as $line) {
						$digiriskelement->fetch($line->fk_element);

						$tmpArray['key_unique'] = $line->ref;
						$tmpArray['unite_travail'] = $digiriskelement->ref . " - " . $digiriskelement->label;
						$tmpArray['action'] = $line->description;
						$tmpArray['type_de_travaux_photo'] = dol_buildpath('/digiriskdolibarr/img/typeDeTravaux/' . $risk->getFirePermitDangerCategory($line) . '.png', 0);
						$tmpArray['nomPictoT'] = (!empty($conf->global->DIGIRISKDOLIBARR_DOCUMENT_SHOW_PICTO_NAME) ? $risk->getFirePermitDangerCategoryName($line) : ' ');
						$tmpArray['materiel'] = $line->used_equipment;

						$this->setTmpArrayVars($tmpArray, $listLines, $outputLangs);
					}
				}
				$odfHandler->mergeSegment($listLines);
			}
		}  catch (OdfException $e) {
			$this->error = $e->getMessage();
			dol_syslog($this->error, LOG_WARNING);
			return -1;
		}
		return 0;
	}
	/**
	 * Set attendants segment.
	 *
	 * @param  Odf       $odfHandler  Object builder odf library.
	 * @param  Translate $outputLangs Lang object to use for output.
	 * @param  array     $moreParam   More param (Object/user/etc).
	 *
	 * @throws Exception
	 */
	public function setAttendantsSegment(Odf $odfHandler, Translate $outputLangs, array $moreParam)
	{
		global $conf, $moduleNameLowerCase, $langs;

		$object = $moreParam['object'];

		$signatory = new SaturneSignature($this->db, $moduleNameLowerCase, $object->element);
		// Get attendants.
		$foundTagForLines = 1;

		try {
			$listLines = $odfHandler->setSegment('intervenants');
		} catch (OdfException|OdfExceptionSegmentNotFound $e) {
			// We may arrive here if tags for lines not present into template.
			$foundTagForLines = 0;
			$listLines        = '';
			dol_syslog($e->getMessage());
		}

		$extsocietyintervenants = $signatory->fetchSignatory('ExtSocietyAttendant', $object->id, 'firepermit');

		$tempdir = $conf->digiriskdolibarr->multidir_output[$object->entity ?? 1] . '/temp/';

		if ($foundTagForLines) {
			if ( ! empty($extsocietyintervenants) && $extsocietyintervenants > 0) {
				foreach ($extsocietyintervenants as $line) {
					$signaturePath = '';
					if ($line->status == 5) {
						if (($moreParam['specimen'] == 0 && $object->status >= $object::STATUS_LOCKED)) {
							$encoded_image = explode(",", $line->signature)[1];
							$decoded_image = base64_decode($encoded_image);
							// A name of its own: signature<rank>.png was shared by the generations running at the same time
							$signaturePath = $this->getTempFilePath($tempdir, 'signature', 'png');
							file_put_contents($signaturePath, $decoded_image);
							$tmpArray['intervenants_signature'] = $signaturePath;
						} else {
							$tmpArray['intervenants_signature'] = '';
						}
					} elseif ($line->attendance == $line::ATTENDANCE_ABSENT) {
                        $tmpArray['intervenants_signature'] = $langs->trans('Absent');
                    }  else {
						$tmpArray['intervenants_signature'] = '';
					}
					$tmpArray['name']     = $line->firstname;
					$tmpArray['lastname'] = $line->lastname;
					$tmpArray['phone']    = $line->phone;
					$tmpArray['mail']     = $line->email;
					$tmpArray['status']   = $line->getLibStatut(1);

					$this->setTmpArrayVars($tmpArray, $listLines, $outputLangs);

					// The file of this line, the rank was already the next one's and left it behind
					if ($signaturePath !== '') {
						dol_delete_file($signaturePath, 1, 1, 1, null, false, 0);
					}
				}
				$odfHandler->mergeSegment($listLines);
			} else {
				$tmpArray['intervenants_signature'] = '';
				$tmpArray['name']                   = '';
				$tmpArray['lastname']               = '';
				$tmpArray['phone']                  = '';
				$tmpArray['mail']                   = '';
				$tmpArray['status']                 = '';

				foreach ($tmpArray as $key => $val) {
					try {
						if (empty($val)) {
							$listLines->setVars($key, $langs->trans('NoData'), true, 'UTF-8');
						} else {
							$listLines->setVars($key, html_entity_decode($val, ENT_QUOTES | ENT_HTML5), true, 'UTF-8');
						}
					} catch (SegmentException $e) {
						dol_syslog($e->getMessage(), LOG_INFO);
					}
				}
				$listLines->merge();
				$odfHandler->mergeSegment($listLines);
			}
		}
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
        global $conf, $langs;

        $moreParam = self::getMoreParam($objectDocument, $moreParam);

        $object = $moreParam['object'];

        $saturneSchedules = new SaturneSchedules($this->db);
        $preventionPlan   = new PreventionPlan($this->db);
        $signatory        = new SaturneSignature($this->db);

        $preventionPlan->fetch($object->fk_preventionplan);

        $tmpArray = [];

        $objectDocument->DigiriskFillJSON();

        $previousObjectDocumentElement = $objectDocument->element;
        $objectDocument->element       = $objectDocument->element . '@digiriskdolibarr';
        complete_substitutions_array($tmpArray, $outputLangs, $objectDocument);
        $objectDocument->element = $previousObjectDocumentElement;

        $arrayData = json_decode($objectDocument->json);
        $arrayData = (array) $arrayData->FirePermit;

        $tmpArray['titre_permis_feu']     = $object->ref;
        $tmpArray['raison_du_permis_feu'] = $object->label;

        $tmpArray['pompier_number']   = $arrayData['pompier_number'];
        $tmpArray['samu_number']      = $arrayData['samu_number'];
        $tmpArray['emergency_number'] = $arrayData['emergency_number'];
        $tmpArray['police_number']    = $arrayData['police_number'];

        $tmpArray['moyen_generaux_mis_disposition'] = $arrayData['moyen_generaux_mis_disposition'];
        $tmpArray['consigne_generale']              = $arrayData['consigne_generale'];
        $tmpArray['premiers_secours']               = $arrayData['premiers_secours'];

        $tmpArray['titre_plan_prevention']       = $preventionPlan->ref;
        $tmpArray['raison_plan_prevention']      = $preventionPlan->label;
        $tmpArray['date_start_intervention_PPP'] = dol_print_date($preventionPlan->date_start, 'dayhour');
        $tmpArray['date_end_intervention_PPP']   = dol_print_date($preventionPlan->date_end, 'dayhour');

        $moreWhere  = ' AND element_id = ' . $preventionPlan->id;
        $moreWhere .= ' AND element_type = ' . "'" . $preventionPlan->element . "'";
        $moreWhere .= ' AND status = 1';

        $saturneSchedules->fetch(0, '', $moreWhere);

        // Un jour sans horaire de l'apres-midi (ou sans horaires du tout) n'a qu'une moitie a exploser
        $opening_hours_monday    = digiriskdolibarr_split_day_hours($saturneSchedules->monday);
        $opening_hours_tuesday   = digiriskdolibarr_split_day_hours($saturneSchedules->tuesday);
        $opening_hours_wednesday = digiriskdolibarr_split_day_hours($saturneSchedules->wednesday);
        $opening_hours_thursday  = digiriskdolibarr_split_day_hours($saturneSchedules->thursday);
        $opening_hours_friday    = digiriskdolibarr_split_day_hours($saturneSchedules->friday);
        $opening_hours_saturday  = digiriskdolibarr_split_day_hours($saturneSchedules->saturday);
        $opening_hours_sunday    = digiriskdolibarr_split_day_hours($saturneSchedules->sunday);

        $tmpArray['lundi_matin']    = $opening_hours_monday[0];
        $tmpArray['lundi_aprem']    = $opening_hours_monday[1] ?? '';
        $tmpArray['mardi_matin']    = $opening_hours_tuesday[0];
        $tmpArray['mardi_aprem']    = $opening_hours_tuesday[1] ?? '';
        $tmpArray['mercredi_matin'] = $opening_hours_wednesday[0];
        $tmpArray['mercredi_aprem'] = $opening_hours_wednesday[1] ?? '';
        $tmpArray['jeudi_matin']    = $opening_hours_thursday[0];
        $tmpArray['jeudi_aprem']    = $opening_hours_thursday[1] ?? '';
        $tmpArray['vendredi_matin'] = $opening_hours_friday[0];
        $tmpArray['vendredi_aprem'] = $opening_hours_friday[1] ?? '';
        $tmpArray['samedi_matin']   = $opening_hours_saturday[0];
        $tmpArray['samedi_aprem']   = $opening_hours_saturday[1] ?? '';
        $tmpArray['dimanche_matin'] = $opening_hours_sunday[0];
        $tmpArray['dimanche_aprem'] = $opening_hours_sunday[1] ?? '';

        if (is_array($preventionPlan->lines) && !empty($preventionPlan->lines)) {
            $tmpArray['interventions_info'] = count($preventionPlan->lines) . ' ' . $langs->trans('PreventionPlanLine');
        } else {
            $tmpArray['interventions_info'] = 0;
        }

        $tmpArray['date_start_intervention_FP'] = dol_print_date($object->date_start, 'dayhour');
        $tmpArray['date_end_intervention_FP']   = dol_print_date($object->date_end, 'dayhour');

        if (is_array($object->lines) && !empty($object->lines)) {
            $tmpArray['interventions_info_FP'] = count($object->lines) . ' ' . $langs->trans('FirePermitLine');
        } else {
            $tmpArray['interventions_info_FP'] = 0;
        }

        // Le permis n'a plus d'horaires a saisir ni de tableau dans le modele fourni (#4557) : ceux deja
        // enregistres restent servis aux modeles personnalises qui les affichent encore
        $moreWhere  = ' AND element_id = ' . $object->id;
        $moreWhere .= ' AND element_type = ' . "'" . $object->element . "'";
        $moreWhere .= ' AND status = 1';

        $saturneSchedules->fetch(0, '', $moreWhere);

        $opening_hours_monday    = digiriskdolibarr_split_day_hours($saturneSchedules->monday);
        $opening_hours_tuesday   = digiriskdolibarr_split_day_hours($saturneSchedules->tuesday);
        $opening_hours_wednesday = digiriskdolibarr_split_day_hours($saturneSchedules->wednesday);
        $opening_hours_thursday  = digiriskdolibarr_split_day_hours($saturneSchedules->thursday);
        $opening_hours_friday    = digiriskdolibarr_split_day_hours($saturneSchedules->friday);
        $opening_hours_saturday  = digiriskdolibarr_split_day_hours($saturneSchedules->saturday);
        $opening_hours_sunday    = digiriskdolibarr_split_day_hours($saturneSchedules->sunday);

        $tmpArray['lundi_matinF']    = $opening_hours_monday[0];
        $tmpArray['lundi_apremF']    = $opening_hours_monday[1] ?? '';
        $tmpArray['mardi_matinF']    = $opening_hours_tuesday[0];
        $tmpArray['mardi_apremF']    = $opening_hours_tuesday[1] ?? '';
        $tmpArray['mercredi_matinF'] = $opening_hours_wednesday[0];
        $tmpArray['mercredi_apremF'] = $opening_hours_wednesday[1] ?? '';
        $tmpArray['jeudi_matinF']    = $opening_hours_thursday[0];
        $tmpArray['jeudi_apremF']    = $opening_hours_thursday[1] ?? '';
        $tmpArray['vendredi_matinF'] = $opening_hours_friday[0];
        $tmpArray['vendredi_apremF'] = $opening_hours_friday[1] ?? '';
        $tmpArray['samedi_matinF']   = $opening_hours_saturday[0];
        $tmpArray['samedi_apremF']   = $opening_hours_saturday[1] ?? '';
        $tmpArray['dimanche_matinF'] = $opening_hours_sunday[0];
        $tmpArray['dimanche_apremF'] = $opening_hours_sunday[1] ?? '';

        // Information external society: the keys DigiriskFillJSON() writes (siret, postal), not those of a Societe
        $extSociety = $arrayData['society_outside'] ?? null;
        if (!empty($extSociety)) {
            $tmpArray['society_title']    = $extSociety->name ?? '';
            $tmpArray['society_siret_id'] = $extSociety->siret ?? '';
            $tmpArray['society_address']  = $extSociety->address ?? '';
            $tmpArray['society_postcode'] = $extSociety->postal ?? '';
            $tmpArray['society_town']     = $extSociety->town ?? '';
        }

        $extSocietyIntervenants = (array) ($arrayData['intervenant_exterieur'] ?? []);
        if (!empty($extSocietyIntervenants)) {
            $tmpArray['intervenants_info'] = count($extSocietyIntervenants);
        } else {
            $tmpArray['intervenants_info'] = 0;
        }

        $tempDir = $conf->digiriskdolibarr->multidir_output[$object->entity ?? 1] . '/temp/';

        // A signature is printed only outside a specimen, unless the specimen is set to show them
        $showSignature = empty($moreParam['specimen']) || getDolGlobalInt('DIGIRISKDOLIBARR_SHOW_SIGNATURE_SPECIMEN') == 1;

        // MasterWorker
        $masterWorker = $arrayData['maitre_oeuvre'] ?? null;
        if (!empty($masterWorker)) {
            $tmpArray['maitre_oeuvre_lname']          = strtoupper($masterWorker->lastname ?? '');
            $tmpArray['maitre_oeuvre_fname']          = ucfirst($masterWorker->firstname ?? '');
            $tmpArray['maitre_oeuvre_email']          = $masterWorker->email ?? '';
            $tmpArray['maitre_oeuvre_phone']          = $masterWorker->phone ?? '';
            $tmpArray['maitre_oeuvre_signature_date'] = dol_print_date(($masterWorker->signature_date ?? 0) > 0 ? $masterWorker->signature_date : dol_now(), 'dayhour', 'tzuser');
        } else {
            $tmpArray['maitre_oeuvre_lname']          = '';
            $tmpArray['maitre_oeuvre_fname']          = '';
            $tmpArray['maitre_oeuvre_email']          = '';
            $tmpArray['maitre_oeuvre_phone']          = '';
            $tmpArray['maitre_oeuvre_signature_date'] = '';
        }

        // "Absent" when not signed: it sat under the signed case, where it could never be reached
        $tmpArray['maitre_oeuvre_signature'] = '';
        if (!empty($masterWorker) && dol_strlen($masterWorker->signature ?? '') > 0 && $masterWorker->signature != $langs->transnoentities('FileGenerated')) {
            if ($showSignature) {
                $encodedImage = explode(',', $masterWorker->signature)[1] ?? '';
                $decodedImage = base64_decode($encodedImage);
                // Names of their own, deleted when the generation ends: signature.png was shared by every generation
                $signaturePath = $this->getTempFilePath($tempDir, 'signature', 'png');
                file_put_contents($signaturePath, $decodedImage);
                $tmpArray['maitre_oeuvre_signature'] = $signaturePath;
            }
        } elseif (!empty($masterWorker) && ($masterWorker->attendance ?? null) == $signatory::ATTENDANCE_ABSENT) {
            $tmpArray['maitre_oeuvre_signature'] = $langs->trans('Absent');
        }

        // External society responsible
        $extSocietyResponsible = $arrayData['responsable_exterieur'] ?? null;
        if (!empty($extSocietyResponsible)) {
            $tmpArray['intervenant_exterieur_lname']          = strtoupper($extSocietyResponsible->lastname ?? '');
            $tmpArray['intervenant_exterieur_fname']          = ucfirst($extSocietyResponsible->firstname ?? '');
            $tmpArray['intervenant_exterieur_email']          = $extSocietyResponsible->email ?? '';
            $tmpArray['intervenant_exterieur_phone']          = $extSocietyResponsible->phone ?? '';
            $tmpArray['intervenant_exterieur_signature_date'] = dol_print_date(($extSocietyResponsible->signature_date ?? 0) > 0 ? $extSocietyResponsible->signature_date : dol_now(), 'dayhour', 'tzuser');
        } else {
            $tmpArray['intervenant_exterieur_lname']          = '';
            $tmpArray['intervenant_exterieur_fname']          = '';
            $tmpArray['intervenant_exterieur_email']          = '';
            $tmpArray['intervenant_exterieur_phone']          = '';
            $tmpArray['intervenant_exterieur_signature_date'] = '';
        }

        $tmpArray['intervenant_exterieur_signature'] = '';
        if (!empty($extSocietyResponsible) && dol_strlen($extSocietyResponsible->signature ?? '') > 0 && $extSocietyResponsible->signature != $langs->transnoentities('FileGenerated')) {
            if ($showSignature) {
                $encodedImage = explode(',', $extSocietyResponsible->signature)[1] ?? '';
                $decodedImage = base64_decode($encodedImage);
                $signaturePath = $this->getTempFilePath($tempDir, 'signature', 'png');
                file_put_contents($signaturePath, $decodedImage);
                $tmpArray['intervenant_exterieur_signature'] = $signaturePath;
            }
        } elseif (!empty($extSocietyResponsible) && ($extSocietyResponsible->attendance ?? null) == $signatory::ATTENDANCE_ABSENT) {
            $tmpArray['intervenant_exterieur_signature'] = $langs->trans('Absent');
        }

        $moreParam['tmparray']         = $tmpArray;
        $moreParam['hideTemplateName'] = 1;

        return parent::write_file($objectDocument, $outputLangs, $srcTemplatePath, $hideDetails, $hideDesc, $hideRef, $moreParam);
    }
}
