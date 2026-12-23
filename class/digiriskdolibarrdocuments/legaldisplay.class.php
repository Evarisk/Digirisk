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
 */

/**
 * \file        class/digiriskdocuments/legaldisplay.class.php
 * \ingroup     digiriskdolibarr
 * \brief       This file is a class file for LegalDisplay
 */

// Load DigiriskDolibarr libraries
require_once __DIR__ . '/../digiriskdocuments.class.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_function.lib.php';

/**
 * Class for LegalDisplay
 */
class LegalDisplay extends DigiriskDocuments
{
	/**
	 * @var string Module name.
	 */
	public $module = 'digiriskdolibarr';

	/**
	 * @var string Element type of object.
	 */
	public $element = 'legaldisplay';

	/**
	 * Constructor.
	 *
	 * @param DoliDB $db Database handler.
	 */
	public function __construct(DoliDB $db)
	{
		parent::__construct($db, $this->module, $this->element);
	}

	/**
	 * Opening hours of the occupational health service or of the labour inspectorate, as printed on the display - issue #3233
	 *
	 * The text of the setup comes first. Without it, the days of the third party that have hours, the ones in a row with
	 * the same hours on a single line. Without any, where to find them rather than a list of empty days
	 *
	 * @param  string           $text      Text of the setup, empty for none
	 * @param  SaturneSchedules $schedules Hours of the third party, empty when it has none
	 * @return string                      One line, or several separated by a line feed
	 */
	public static function getServiceHours(string $text, SaturneSchedules $schedules): string
	{
		global $langs;

		if (trim($text) !== '') {
			return trim($text);
		}

		// The hours the module fills in when it is installed are not the ones of the service, whether they were translated or not
		$weekDayDefaults = ['weekDayDefault', $langs->transnoentities('weekDayDefault')];
		$weekEndDefaults = ['weekEndDefault', $langs->transnoentities('weekEndDefault')];

		$periods  = [];
		$hasHours = false;
		foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as $position => $day) {
			$dayHours = trim((string) $schedules->$day);
			if (in_array($dayHours, $weekDayDefaults, true)) {
				continue;
			}
			$isWeekEndDefault = in_array($dayHours, $weekEndDefaults, true);
			if ($isWeekEndDefault) {
				$dayHours = $langs->transnoentities('weekEndDefault');
			}

			// The morning of a day opened in the afternoon only is saved as N/A, and a closed day may be saved as closed twice
			$halfDays = array_unique(array_filter(digiriskdolibarr_split_day_hours($dayHours), function ($halfDay) {
				return !in_array($halfDay, ['', 'N/A'], true);
			}));
			if (empty($halfDays)) {
				continue;
			}

			// A text such as "By appointment" is not made of a morning and an afternoon
			$hours    = implode(preg_match('/\d/', $dayHours) ? ' / ' : ' ', $halfDays);
			$hasHours = $hasHours || !$isWeekEndDefault;

			$last = array_key_last($periods);
			if ($last !== null && $periods[$last]['hours'] === $hours && $periods[$last]['position'] == $position - 1) {
				$periods[$last]['end']      = $day;
				$periods[$last]['position'] = $position;
			} else {
				$periods[] = ['start' => $day, 'end' => $day, 'hours' => $hours, 'position' => $position];
			}
		}

		if (!$hasHours) {
			return $langs->transnoentities('LegalDisplayHoursSeeWebsite');
		}

		return implode("\n", array_map(function ($period) use ($langs) {
			$days = $langs->transnoentities(ucfirst($period['start']));
			if ($period['end'] != $period['start']) {
				$days .= ' - ' . $langs->transnoentities(ucfirst($period['end']));
			}

			return $days . ' : ' . $period['hours'];
		}, $periods));
	}

	/**
	 * Function for JSON filling before saving in database
	 *
	 * @return false|string
	 * @throws Exception
	 */
	public function LegalDisplayFillJSON() {
		$resources               = new DigiriskResources($this->db);
		$digirisk_resources      = $resources->fetchDigiriskResources();
		$json                    = array();

		// *** JSON FILLING ***
		if (!empty ($digirisk_resources )) {
			$labourDoctorHours     = new SaturneSchedules($this->db);
			$labour_doctor_societe = new Societe($this->db);
			$result = $labour_doctor_societe->fetch($digirisk_resources['LabourDoctorSociety']->id[0] ?? 0);
			if ($result > 0) {
				// The address is the occupational health service's, not the doctor's: the contact may have none, or a personal one
				$json['LegalDisplay']['occupational_health_service']['address'] = preg_replace('/\s\s+/', ' ', $labour_doctor_societe->address);
				$json['LegalDisplay']['occupational_health_service']['zip']     = $labour_doctor_societe->zip;
				$json['LegalDisplay']['occupational_health_service']['town']    = $labour_doctor_societe->town;

				$morewhere = ' AND element_id = ' . $labour_doctor_societe->id;
				$morewhere .= ' AND element_type = ' . "'" . $labour_doctor_societe->element . "'";
				$morewhere .= ' AND status = 1';

				$thirdparty_openinghours = $labourDoctorHours;
				$thirdparty_openinghours->fetch(0, '', $morewhere);

                $labourHoursMonday    = digiriskdolibarr_split_day_hours($thirdparty_openinghours->monday);
                $labourHoursTuesday   = digiriskdolibarr_split_day_hours($thirdparty_openinghours->tuesday);
                $labourHoursWednesday = digiriskdolibarr_split_day_hours($thirdparty_openinghours->wednesday);
                $labourHoursThursday  = digiriskdolibarr_split_day_hours($thirdparty_openinghours->thursday);
                $labourHoursFriday    = digiriskdolibarr_split_day_hours($thirdparty_openinghours->friday);
                $labourHoursSaturday  = digiriskdolibarr_split_day_hours($thirdparty_openinghours->saturday);
                $labourHoursSunday    = digiriskdolibarr_split_day_hours($thirdparty_openinghours->sunday);

                $json['LegalDisplay']['occupational_health_service']['monday_morning']    = $labourHoursMonday[0];
                $json['LegalDisplay']['occupational_health_service']['tuesday_morning']   = $labourHoursTuesday[0];
                $json['LegalDisplay']['occupational_health_service']['wednesday_morning'] = $labourHoursWednesday[0];
                $json['LegalDisplay']['occupational_health_service']['thursday_morning']  = $labourHoursThursday[0];
                $json['LegalDisplay']['occupational_health_service']['friday_morning']    = $labourHoursFriday[0];
                $json['LegalDisplay']['occupational_health_service']['saturday_morning']  = $labourHoursSaturday[0];
                $json['LegalDisplay']['occupational_health_service']['sunday_morning']    = $labourHoursSunday[0];

                $json['LegalDisplay']['occupational_health_service']['monday_afternoon']    = $labourHoursMonday[1] ?? '';
                $json['LegalDisplay']['occupational_health_service']['tuesday_afternoon']   = $labourHoursTuesday[1] ?? '';
                $json['LegalDisplay']['occupational_health_service']['wednesday_afternoon'] = $labourHoursWednesday[1] ?? '';
                $json['LegalDisplay']['occupational_health_service']['thursday_afternoon']  = $labourHoursThursday[1] ?? '';
                $json['LegalDisplay']['occupational_health_service']['friday_afternoon']    = $labourHoursFriday[1] ?? '';
                $json['LegalDisplay']['occupational_health_service']['saturday_afternoon']  = $labourHoursSaturday[1] ?? '';
                $json['LegalDisplay']['occupational_health_service']['sunday_afternoon']    = $labourHoursSunday[1] ?? '';
			}

			$json['LegalDisplay']['occupational_health_service']['hours'] = self::getServiceHours(getDolGlobalString('DIGIRISKDOLIBARR_LABOUR_DOCTOR_HOURS_TEXT'), $labourDoctorHours);

			$labour_doctor_contact = new Contact($this->db);
			$result = $labour_doctor_contact->fetch($digirisk_resources['LabourDoctorContact']->id[0] ?? 0);
			if ($result > 0) {
				$json['LegalDisplay']['occupational_health_service']['id']      = $labour_doctor_contact->id;
				$json['LegalDisplay']['occupational_health_service']['name']    = $labour_doctor_contact->firstname . " " . $labour_doctor_contact->lastname;
				$json['LegalDisplay']['occupational_health_service']['phone']   = $labour_doctor_contact->phone_pro;

				// A service without any address keeps the doctor's rather than none: address, zip and town together, never mixed
				if (empty($json['LegalDisplay']['occupational_health_service']['address']) && empty($json['LegalDisplay']['occupational_health_service']['zip']) && empty($json['LegalDisplay']['occupational_health_service']['town'])) {
					$json['LegalDisplay']['occupational_health_service']['address'] = preg_replace('/\s\s+/', ' ', $labour_doctor_contact->address);
					$json['LegalDisplay']['occupational_health_service']['zip']     = $labour_doctor_contact->zip;
					$json['LegalDisplay']['occupational_health_service']['town']    = $labour_doctor_contact->town;
				}
			}

			// A doctor without a direct line is reached through the service's number
			if (empty($json['LegalDisplay']['occupational_health_service']['phone']) && !empty($labour_doctor_societe->phone)) {
				$json['LegalDisplay']['occupational_health_service']['phone'] = $labour_doctor_societe->phone;
			}

			$labourInspectorHours     = new SaturneSchedules($this->db);
			$labour_inspector_societe = new Societe($this->db);
			$result = $labour_inspector_societe->fetch($digirisk_resources['LabourInspectorSociety']->id[0] ?? 0);

			if ($result > 0) {
				// The address is the labour inspectorate's, not the inspector's: the contact may have none, or a personal one
				$json['LegalDisplay']['detective_work']['address'] = preg_replace('/\s\s+/', ' ', $labour_inspector_societe->address);
				$json['LegalDisplay']['detective_work']['zip']     = $labour_inspector_societe->zip;
				$json['LegalDisplay']['detective_work']['town']    = $labour_inspector_societe->town;

				$morewhere = ' AND element_id = ' . $labour_inspector_societe->id;
				$morewhere .= ' AND element_type = ' . "'" . $labour_inspector_societe->element . "'";
				$morewhere .= ' AND status = 1';
				$thirdparty_openinghours = $labourInspectorHours;
				$thirdparty_openinghours->fetch(0, '', $morewhere);

                $detectiveHoursMonday    = digiriskdolibarr_split_day_hours($thirdparty_openinghours->monday);
                $detectiveHoursTuesday   = digiriskdolibarr_split_day_hours($thirdparty_openinghours->tuesday);
                $detectiveHoursWednesday = digiriskdolibarr_split_day_hours($thirdparty_openinghours->wednesday);
                $detectiveHoursThursday  = digiriskdolibarr_split_day_hours($thirdparty_openinghours->thursday);
                $detectiveHoursFriday    = digiriskdolibarr_split_day_hours($thirdparty_openinghours->friday);
                $detectiveHoursSaturday  = digiriskdolibarr_split_day_hours($thirdparty_openinghours->saturday);
                $detectiveHoursSunday    = digiriskdolibarr_split_day_hours($thirdparty_openinghours->sunday);

                $json['LegalDisplay']['detective_work']['monday_morning']    = $detectiveHoursMonday[0];
                $json['LegalDisplay']['detective_work']['tuesday_morning']   = $detectiveHoursTuesday[0];
                $json['LegalDisplay']['detective_work']['wednesday_morning'] = $detectiveHoursWednesday[0];
                $json['LegalDisplay']['detective_work']['thursday_morning']  = $detectiveHoursThursday[0];
                $json['LegalDisplay']['detective_work']['friday_morning']    = $detectiveHoursFriday[0];
                $json['LegalDisplay']['detective_work']['saturday_morning']  = $detectiveHoursSaturday[0];
                $json['LegalDisplay']['detective_work']['sunday_morning']    = $detectiveHoursSunday[0];

                $json['LegalDisplay']['detective_work']['monday_afternoon']    = $detectiveHoursMonday[1] ?? '';
                $json['LegalDisplay']['detective_work']['tuesday_afternoon']   = $detectiveHoursTuesday[1] ?? '';
                $json['LegalDisplay']['detective_work']['wednesday_afternoon'] = $detectiveHoursWednesday[1] ?? '';
                $json['LegalDisplay']['detective_work']['thursday_afternoon']  = $detectiveHoursThursday[1] ?? '';
                $json['LegalDisplay']['detective_work']['friday_afternoon']    = $detectiveHoursFriday[1] ?? '';
                $json['LegalDisplay']['detective_work']['saturday_afternoon']  = $detectiveHoursSaturday[1] ?? '';
                $json['LegalDisplay']['detective_work']['sunday_afternoon']    = $detectiveHoursSunday[1] ?? '';
			}

			$json['LegalDisplay']['detective_work']['hours'] = self::getServiceHours(getDolGlobalString('DIGIRISKDOLIBARR_LABOUR_INSPECTOR_HOURS_TEXT'), $labourInspectorHours);

			$labourInspectorContact = new Contact($this->db);
			$result                 = $labourInspectorContact->fetch($digirisk_resources['LabourInspectorContact']->id[0] ?? 0);

			if ($result > 0) {
				$json['LegalDisplay']['detective_work']['id']      = $labourInspectorContact->id;
				$json['LegalDisplay']['detective_work']['name']    = $labourInspectorContact->firstname . " " . $labourInspectorContact->lastname;
				$json['LegalDisplay']['detective_work']['phone']   = $labourInspectorContact->phone_pro;

				// An inspectorate without any address keeps the inspector's rather than none: address, zip and town together, never mixed
				if (empty($json['LegalDisplay']['detective_work']['address']) && empty($json['LegalDisplay']['detective_work']['zip']) && empty($json['LegalDisplay']['detective_work']['town'])) {
					$json['LegalDisplay']['detective_work']['address'] = preg_replace('/\s\s+/', ' ', $labourInspectorContact->address);
					$json['LegalDisplay']['detective_work']['zip']     = $labourInspectorContact->zip;
					$json['LegalDisplay']['detective_work']['town']    = $labourInspectorContact->town;
				}
			}

			// An inspector without a direct line is reached through the inspectorate's number
			if (empty($json['LegalDisplay']['detective_work']['phone']) && !empty($labour_inspector_societe->phone)) {
				$json['LegalDisplay']['detective_work']['phone'] = $labour_inspector_societe->phone;
			}

			$samu   = new Societe($this->db);
			$result = $samu->fetch($digirisk_resources['SAMU']->id[0] ?? 0);

			if ($result > 0) {
				$json['LegalDisplay']['emergency_service']['samu'] = $samu->phone;
			}

			$police = new Societe($this->db);
			$result = $police->fetch($digirisk_resources['Police']->id[0] ?? 0);

			if ($result > 0) {
				$json['LegalDisplay']['emergency_service']['police'] = $police->phone;
			}

			$pompier = new Societe($this->db);
			$result  = $pompier->fetch($digirisk_resources['Pompiers']->id[0] ?? 0);

			if ($result > 0) {
				$json['LegalDisplay']['emergency_service']['pompier'] = $pompier->phone;
			}

			$emergency = new Societe($this->db);
			$result    = $emergency->fetch($digirisk_resources['AllEmergencies']->id[0] ?? 0);

			if ($result > 0) {
				$json['LegalDisplay']['emergency_service']['emergency'] = $emergency->phone;
			}

			$rights_defender = new Societe($this->db);
			$result          = $rights_defender->fetch($digirisk_resources['RightsDefender']->id[0] ?? 0);

			if ($result > 0) {
				$json['LegalDisplay']['emergency_service']['right_defender'] = $rights_defender->phone;
			}

			$poison_control_center = new Societe($this->db);
			$result                = $poison_control_center->fetch($digirisk_resources['PoisonControlCenter']->id[0] ?? 0);

			if ($result > 0) {
				$json['LegalDisplay']['emergency_service']['poison_control_center'] = $poison_control_center->phone;
			}

			$responsible_prevent = new User($this->db);
			$result = $responsible_prevent->fetch($digirisk_resources['Responsible']->id[0] ?? 0);

			if ($result > 0) {
				$json['LegalDisplay']['safety_rule']['id']                         = $responsible_prevent->id;
				$json['LegalDisplay']['safety_rule']['responsible_for_preventing'] = $responsible_prevent->firstname . " " . $responsible_prevent->lastname;
				$json['LegalDisplay']['safety_rule']['phone']                      = $responsible_prevent->office_phone;
			}

			$opening_hours_monday    = digiriskdolibarr_split_day_hours(getDolGlobalString('MAIN_INFO_OPENINGHOURS_MONDAY'));
			$opening_hours_tuesday   = digiriskdolibarr_split_day_hours(getDolGlobalString('MAIN_INFO_OPENINGHOURS_TUESDAY'));
			$opening_hours_wednesday = digiriskdolibarr_split_day_hours(getDolGlobalString('MAIN_INFO_OPENINGHOURS_WEDNESDAY'));
			$opening_hours_thursday  = digiriskdolibarr_split_day_hours(getDolGlobalString('MAIN_INFO_OPENINGHOURS_THURSDAY'));
			$opening_hours_friday    = digiriskdolibarr_split_day_hours(getDolGlobalString('MAIN_INFO_OPENINGHOURS_FRIDAY'));
			$opening_hours_saturday  = digiriskdolibarr_split_day_hours(getDolGlobalString('MAIN_INFO_OPENINGHOURS_SATURDAY'));
			$opening_hours_sunday    = digiriskdolibarr_split_day_hours(getDolGlobalString('MAIN_INFO_OPENINGHOURS_SUNDAY'));

			$json['LegalDisplay']['working_hour']['monday_morning']    = $opening_hours_monday[0];
			$json['LegalDisplay']['working_hour']['tuesday_morning']   = $opening_hours_tuesday[0];
			$json['LegalDisplay']['working_hour']['wednesday_morning'] = $opening_hours_wednesday[0];
			$json['LegalDisplay']['working_hour']['thursday_morning']  = $opening_hours_thursday[0];
			$json['LegalDisplay']['working_hour']['friday_morning']    = $opening_hours_friday[0];
			$json['LegalDisplay']['working_hour']['saturday_morning']  = $opening_hours_saturday[0];
			$json['LegalDisplay']['working_hour']['sunday_morning']    = $opening_hours_sunday[0];

			$json['LegalDisplay']['working_hour']['monday_afternoon']    = $opening_hours_monday[1] ?? '';
			$json['LegalDisplay']['working_hour']['tuesday_afternoon']   = $opening_hours_tuesday[1] ?? '';
			$json['LegalDisplay']['working_hour']['wednesday_afternoon'] = $opening_hours_wednesday[1] ?? '';
			$json['LegalDisplay']['working_hour']['thursday_afternoon']  = $opening_hours_thursday[1] ?? '';
			$json['LegalDisplay']['working_hour']['friday_afternoon']    = $opening_hours_friday[1] ?? '';
			$json['LegalDisplay']['working_hour']['saturday_afternoon']  = $opening_hours_saturday[1] ?? '';
			$json['LegalDisplay']['working_hour']['sunday_afternoon']    = $opening_hours_sunday[1] ?? '';

			$json['LegalDisplay']['safety_rule']['location_of_detailed_instruction']                      = getDolGlobalString('DIGIRISKDOLIBARR_LOCATION_OF_DETAILED_INSTRUCTION');
			$json['LegalDisplay']['derogation_schedule']['permanent']                                     = getDolGlobalString('DIGIRISKDOLIBARR_DEROGATION_SCHEDULE_PERMANENT');
			$json['LegalDisplay']['derogation_schedule']['occasional']                                    = getDolGlobalString('DIGIRISKDOLIBARR_DEROGATION_SCHEDULE_OCCASIONAL');
			// The empty choice of the agreement list was saved as -1: no agreement chosen, nothing to print
			$collectiveAgreementCode = getDolGlobalString('DIGIRISKDOLIBARR_COLLECTIVE_AGREEMENT_TITLE');
			if ($collectiveAgreementCode == '-1') {
				$collectiveAgreementCode = '';
			}
			$json['LegalDisplay']['collective_agreement']['title_of_the_applicable_collective_agreement'] = $collectiveAgreementCode;
            $idcc = $this->getIDCCByCode($collectiveAgreementCode);
            if (!empty($idcc)) {
                $json['LegalDisplay']['collective_agreement']['title_of_the_applicable_collective_agreement'] .= ' - ' . $idcc->libelle;
            }
			$json['LegalDisplay']['collective_agreement']['location_and_access_terms_of_the_agreement']   = getDolGlobalString('DIGIRISKDOLIBARR_COLLECTIVE_AGREEMENT_LOCATION');
			$json['LegalDisplay']['DUER']['how_access_to_duer']                                           = getDolGlobalString('DIGIRISKDOLIBARR_DUER_LOCATION');
			$json['LegalDisplay']['rules']['location']                                                    = getDolGlobalString('DIGIRISKDOLIBARR_RULES_LOCATION');
			$json['LegalDisplay']['participation_agreement']['information_procedures']                    = getDolGlobalString('DIGIRISKDOLIBARR_PARTICIPATION_AGREEMENT_INFORMATION_PROCEDURE');

			$jsonFormatted = json_encode($json, JSON_UNESCAPED_UNICODE);

			return $jsonFormatted;
		}
		else
		{
			return -1;
		}
	}

	/**
	 * Get Collective Convention label with code
	 *
	 * @param $code
	 * @return Object|string
	 */
	public function getIDCCByCode($code) {
		if (isset($code) && $code !== '') {
			$sql = "SELECT rowid, libelle";
			$sql .= " FROM ".MAIN_DB_PREFIX.'c_conventions_collectives';
			$sql .= " WHERE code = '" . $this->db->escape($code) . "'";

			$result = $this->db->query($sql);
			$obj = '';
			if ($result)
			{
				$obj = $this->db->fetch_object($result);
			}
			else {
				dol_print_error($this->db);
			}

			return $obj;
		} else {
			return '';
		}
	}
}
