<?php
/* Copyright (C) 2021-2023 EVARISK <technique@evarisk.com>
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
 *   	\file       view/firepermit/firepermit_card.php
 *		\ingroup    digiriskdolibarr
 *		\brief      Page to create/edit/view firepermit
 */

// Load DigiriskDolibarr environment
if (file_exists('../digiriskdolibarr.main.inc.php')) {
	require_once __DIR__ . '/../digiriskdolibarr.main.inc.php';
} elseif (file_exists('../../digiriskdolibarr.main.inc.php')) {
	require_once __DIR__ . '/../../digiriskdolibarr.main.inc.php';
} else {
	die('Include of digiriskdolibarr main fails');
}

// Libraries
require_once DOL_DOCUMENT_ROOT . '/core/class/html.formfile.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/html.formprojet.class.php';
require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';

// Load Saturne libraries.
dol_include_once('/saturne/class/saturnesignature.class.php');

// Load DigiriskDolibarr libraries.
require_once __DIR__ . '/../../class/digiriskdocuments.class.php';
require_once __DIR__ . '/../../class/digiriskelement.class.php';
require_once __DIR__ . '/../../class/digiriskresources.class.php';
require_once __DIR__ . '/../../class/firepermit.class.php';
require_once __DIR__ . '/../../class/firepermitround.class.php';
require_once __DIR__ . '/../../class/preventionplan.class.php';
require_once __DIR__ . '/../../class/riskanalysis/risk.class.php';
require_once __DIR__ . '/../../class/digiriskdolibarrdocuments/firepermitdocument.class.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_function.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_firepermit.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_firepermitround.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_mobile.lib.php';

// Global variables definitions
global $conf, $db, $hookmanager, $langs, $user;

// Load translation files required by the page
saturne_load_langs(['other', 'mails']);

// Get parameters
$id                  = GETPOSTINT('id');
$lineid              = GETPOST('lineid', 'int');
$ref                 = GETPOST('ref', 'alpha');
$action              = GETPOST('action', 'aZ09');
$subaction           = GETPOST('subaction', 'aZ09');
$confirm             = GETPOST('confirm', 'alpha');
$cancel              = GETPOST('cancel', 'aZ09');
$contextpage         = GETPOST('contextpage', 'aZ') ? GETPOST('contextpage', 'aZ') : 'firepermitcard'; // To manage different context of search
$backtopage          = GETPOST('backtopage', 'alpha');
$backtopageforcancel = GETPOST('backtopageforcancel', 'alpha');
$fk_parent           = GETPOST('fk_parent', 'int');

// Initialize technical objects
$object              = new FirePermit($db);
$preventionplan      = new PreventionPlan($db);
$preventionplanline  = new PreventionPlanLine($db);
$signatory           = new SaturneSignature($db, $moduleNameLowerCase, $object->element);
$objectLine          = new FirePermitLine($db);
$document            = new FirePermitDocument($db);
$risk                = new Risk($db);
$contact             = new Contact($db);
$usertmp             = new User($db);
$thirdparty          = new Societe($db);
$extrafields         = new ExtraFields($db);
$digiriskelement     = new DigiriskElement($db);
$digiriskelementtmp  = new DigiriskElement($db);
$digiriskresources   = new DigiriskResources($db);
$project             = new Project($db);

$deletedElements = $digiriskelement->getMultiEntityTrashList();
if (empty($deletedElements)) {
	$deletedElements = [0];
}

// Load object
$object->fetch($id);

// Load resources
$allLinks = $digiriskresources->fetchDigiriskResources();

// Load numbering modules
$numberingModules = [
	'digiriskelement/' . $object->element     => $conf->global->DIGIRISKDOLIBARR_FIREPERMIT_ADDON,
	'digiriskelement/' . $objectLine->element => $conf->global->DIGIRISKDOLIBARR_FIREPERMITDET_ADDON,
];

list($refFirePermitMod, $refFirePermitDetMod) = saturne_require_objects_mod($numberingModules, $moduleNameLowerCase);

// Fetch optionals attributes and labels
$extrafields->fetch_name_optionals_label($object->table_element);
$extrafields->fetch_name_optionals_label($objectLine->table_element);

// Initialize hooks
$hookmanager->initHooks(array('firepermitcard', 'globalcard')); // Note that conf->hooks_modules contains array

// Get files upload dir
$upload_dir = $conf->digiriskdolibarr->multidir_output[!empty($object->entity) ? $object->entity : $conf->entity] ?? $conf->digiriskdolibarr->dir_output;

// Security check - Protection if external user
$permissiontoread   = $user->hasRight('digiriskdolibarr', 'firepermit', 'read');
$permissiontoadd    = $user->hasRight('digiriskdolibarr', 'firepermit', 'write');
$permissiontodelete = $user->hasRight('digiriskdolibarr', 'firepermit', 'delete');

saturne_check_access($permissiontoadd, $object);

/*
 * Actions
 */

$parameters = array();
$reshook    = $hookmanager->executeHooks('doActions', $parameters, $object, $action); // Note that $action and $object may have been modified by some hooks
if ($reshook < 0) setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');

if (empty($reshook)) {
	$error = 0;

	$backurlforlist = dol_buildpath('/digiriskdolibarr/view/firepermit/firepermit_list.php', 1);

	if (empty($backtopage) || ($cancel && empty($id))) {
		if (empty($backtopage) || ($cancel && strpos($backtopage, '__ID__'))) {
			if (empty($object->id) && (($action != 'add' && $action != 'create') || $cancel)) $backtopage = $backurlforlist;
			else $backtopage                                                                              = dol_buildpath('/digiriskdolibarr/view/firepermit/firepermit_card.php', 1) . '?id=' . ($object->id > 0 ? $object->id : '__ID__');
		}
	}

	if (GETPOST('cancel') || GETPOST('cancelLine')) {
		// Cancel fire permit
		$urltogo = str_replace('__ID__', $result, $backtopage);
		$urltogo = preg_replace('/--IDFORBACKTOPAGE--/', $id, $urltogo); // New method to autoselect project after a New on another form object creation
		header("Location: " . $urltogo);
		exit;
	}

	// Action to add record
	if ($action == 'add' && $permissiontoadd) {
		// Get parameters
		$project                  = GETPOST('fk_project');
		$masterWorkerId           = GETPOST('maitre_oeuvre');
		$extSocietyId             = GETPOST('ext_society');
		$extResponsibleId         = GETPOST('ext_society_responsible');
		$extIntervenantsIds       = GETPOST('ext_intervenants');
		$labourInspectorId        = GETPOST('labour_inspector');
		$labourInspectorContactId = GETPOST('labour_inspector_contact');
		$label                    = GETPOST('label');
		$description              = GETPOST('description');
		$fkPreventionPlan         = GETPOST('fk_preventionplan');

		// Initialize object firepermit
		$now                   = dol_now();
		$object->ref           = $refFirePermitMod->getNextValue($object);
		$object->ref_ext       = 'digirisk_' . $object->ref;
		$object->date_creation = $object->db->idate($now);
		$object->tms           = $now;
		$object->import_key    = "";
		$object->status        = 1;
		$object->label         = $label;
        $object->status        = FirePermit::STATUS_DRAFT;
		$object->description   = $description;
		$object->fk_project    = $project;

		$date_start = dol_mktime(GETPOST('dateohour', 'int'), GETPOST('dateomin', 'int'), 0, GETPOST('dateomonth', 'int'), GETPOST('dateoday', 'int'), GETPOST('dateoyear', 'int'));
		$date_end   = dol_mktime(GETPOST('dateehour', 'int'), GETPOST('dateemin', 'int'), 0, GETPOST('dateemonth', 'int'), GETPOST('dateeday', 'int'), GETPOST('dateeyear', 'int'));

		$object->date_start = $date_start;
		$object->date_end   = $date_end;

		$object->fk_preventionplan = $fkPreventionPlan;
		$object->fk_user_creat     = $user->id ?: 1;

		// Check parameters
		if ($masterWorkerId < 0) {
			setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('MasterWorker')), null, 'errors');
			$error++;
		} else {
			$usertmp->fetch($masterWorkerId);
		}

		if ($extSocietyId < 0) {
			setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('ExtSociety')), null, 'errors');
			$error++;
		}

		if (is_array($extResponsibleId)) {
			if (empty(array_filter($extResponsibleId))) {
				setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('ExtSocietyResponsible')), null, 'errors');
				$error++;
			}
		} elseif (empty($extResponsibleId)) {
			setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('ExtSocietyResponsible')), null, 'errors');
			$error++;
		}

		if ($labourInspectorId < 0) {
			setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('LabourInspectorSociety')), null, 'errors');
			$error++;
		}

		if (is_array($labourInspectorContactId)) {
			if (empty(array_filter($labourInspectorContactId))) {
				setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('LabourInspector')), null, 'errors');
				$error++;
			}
		} elseif (empty($labourInspectorContactId)) {
			setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('LabourInspector')), null, 'errors');
			$error++;
		}

		if ($fkPreventionPlan < 0) {
			setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('PreventionPlanLinked')), null, 'errors');
			$error++;
		}

		// A fire permit covers one intervention: end after start, within the maximum duration of the setup
		$periodError = digiriskFirePermitCheckPeriod($date_start, $date_end, $langs);
		if (dol_strlen($periodError)) {
			setEventMessages($periodError, null, 'errors');
			$error++;
		}

		if ( ! $error) {
			$result = $object->create($user, true);
			if ($result > 0) {
                if (isModEnabled('categorie')) {
                    $categories = GETPOST('categories', 'array');
                    if (method_exists($object, 'setCategories')) {
                        $object->setCategories($categories);
                    }
                }
				$digiriskresources->setDigiriskResources($db, $user->id, 'ExtSociety', 'societe', array($extSocietyId), $conf->entity, 'firepermit', $object->id, 1);
				$digiriskresources->setDigiriskResources($db, $user->id, 'LabourInspector', 'societe', array($labourInspectorId), $conf->entity, 'firepermit', $object->id, 1);
				$digiriskresources->setDigiriskResources($db, $user->id, 'LabourInspectorAssigned', 'socpeople', array($labourInspectorContactId), $conf->entity, 'firepermit', $object->id, 1);

				if ($masterWorkerId > 0) {
					$signatory->setSignatory($object->id, 'firepermit', 'user', array($masterWorkerId), 'MasterWorker');
				}

				if ($extResponsibleId > 0) {
					$signatory->setSignatory($object->id, 'firepermit', 'socpeople', array($extResponsibleId), 'ExtSocietyResponsible');
				}

				if (!empty($conf->global->DIGIRISKDOLIBARR_MAIN_AGENDA_ACTIONAUTO_FIREPERMIT_CREATE)) {
					$object->call_trigger('FIREPERMIT_CREATE', $user);
				}
				// Creation fire permit OK
				$urltogo = str_replace('__ID__', $result, $backtopage);
				$urltogo = preg_replace('/--IDFORBACKTOPAGE--/', $id, $urltogo); // New method to autoselect project after a New on another form object creation
				header("Location: " . $urltogo);
				exit;
			} else {
				// Creation fire permit KO
				if ( ! empty($object->errors)) setEventMessages(null, $object->errors, 'errors');
				else setEventMessages($object->error, null, 'errors');
				// Back to the creation form with what was typed, as for a missing required field
				$action = 'create';
			}
		} else {
			$action = 'create';
		}
	}

	// Action to update record
	if ($action == 'update' && $permissiontoadd) {
		// Get parameters
		$project                     = GETPOST('fk_project');
		$masterWorkerId            = GETPOST('maitre_oeuvre');
		$extSocietyId               = GETPOST('ext_society');
		$extResponsibleId           = GETPOST('ext_society_responsible');
		$extIntervenantsIds          = GETPOST('ext_intervenants');
		$labourInspectorId         = GETPOST('labour_inspector');
		$labourInspectorContactId = GETPOST('labour_inspector_contact') ? GETPOST('labour_inspector_contact') : 0;
		$label                       = GETPOST('label');
		$description                 = GETPOST('description');
		$fkPreventionPlan           = GETPOST('fk_preventionplan');

		// Initialize object fire permit
		$now           = dol_now();
		$object->tms   = $now;
		$object->label = $label;

		$date_start = dol_mktime(GETPOST('dateohour', 'int'), GETPOST('dateomin', 'int'), 0, GETPOST('dateomonth', 'int'), GETPOST('dateoday', 'int'), GETPOST('dateoyear', 'int'));
		$date_end   = dol_mktime(GETPOST('dateehour', 'int'), GETPOST('dateemin', 'int'), 0, GETPOST('dateemonth', 'int'), GETPOST('dateeday', 'int'), GETPOST('dateeyear', 'int'));

		$object->description = $description;
		$object->date_start  = $date_start;
		$object->date_end    = $date_end;

		$object->fk_preventionplan = $fkPreventionPlan;
		$object->fk_user_creat     = $user->id ?: 1;

		$object->fk_project = $project;

		// Check parameters
		if ($masterWorkerId < 0) {
			setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('MasterWorker')), null, 'errors');
			$error++;
		} else {
			$usertmp->fetch($masterWorkerId);
		}

		if ($extSocietyId < 0) {
			setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('ExtSociety')), null, 'errors');
			$error++;
		}

		if (is_array($extResponsibleId)) {
			if (empty(array_filter($extResponsibleId))) {
				setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('ExtSocietyResponsible')), null, 'errors');
				$error++;
			}
		} elseif (empty($extResponsibleId)) {
			setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('ExtSocietyResponsible')), null, 'errors');
			$error++;
		}

		if ($labourInspectorId < 0) {
			setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('LabourInspectorSociety')), null, 'errors');
			$error++;
		}

		if (is_array($labourInspectorContactId)) {
			if (empty(array_filter($labourInspectorContactId))) {
				setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('LabourInspector')), null, 'errors');
				$error++;
			}
		} elseif (empty($labourInspectorContactId)) {
			setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('LabourInspector')), null, 'errors');
			$error++;
		}

		if ($fkPreventionPlan < 0) {
			setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('PreventionPlanLinked')), null, 'errors');
			$error++;
		}

		// Same period rule as on creation
		$periodError = digiriskFirePermitCheckPeriod($date_start, $date_end, $langs);
		if (dol_strlen($periodError)) {
			setEventMessages($periodError, null, 'errors');
			$error++;
		}

		if ( ! $error) {
			$result = $object->update($user, false);
			if ($result > 0) {
                if (isModEnabled('categorie')) {
                    $categories = GETPOST('categories', 'array');
                    if (method_exists($object, 'setCategories')) {
                        $object->setCategories($categories);
                    }
                }
				$digiriskresources->setDigiriskResources($db, $user->id, 'ExtSociety', 'societe', array($extSocietyId), $conf->entity, 'firepermit', $object->id, 0);
				$digiriskresources->setDigiriskResources($db, $user->id, 'LabourInspector', 'societe', array($labourInspectorId), $conf->entity, 'firepermit', $object->id, 0);
				$digiriskresources->setDigiriskResources($db, $user->id, 'LabourInspectorAssigned', 'socpeople', array($labourInspectorContactId), $conf->entity, 'firepermit', $object->id, 0);

				// A responsible saved unchanged keeps their row: setSignatory() would add an unsigned one next to
				// the signed one, and the documents could then show the unsigned row, without the signature
				$signatoriesChanged  = false;
				$currentMasterWorker = digiriskGetCurrentSignatory($signatory, 'MasterWorker', (int) $object->id, 'firepermit');
				if (!is_object($currentMasterWorker) || $currentMasterWorker->element_id != $masterWorkerId) {
					$signatory->setSignatory($object->id, 'firepermit', 'user', array($masterWorkerId), 'MasterWorker');
					$signatoriesChanged = true;
				}
				$currentExtResponsible = digiriskGetCurrentSignatory($signatory, 'ExtSocietyResponsible', (int) $object->id, 'firepermit');
				if (!is_object($currentExtResponsible) || is_array($extResponsibleId) || $currentExtResponsible->element_id != $extResponsibleId) {
					$signatory->setSignatory($object->id, 'firepermit', 'socpeople', array($extResponsibleId), 'ExtSocietyResponsible');
					$signatoriesChanged = true;
				}
				// The update trigger regenerated the document before the responsibles changed
				if ($signatoriesChanged) {
					digiriskRefreshFirePermitDocument($db, (int) $object->id, $user, $langs, true);
				}

				// Update fire permit OK
				$urltogo = str_replace('__ID__', $result, $backtopage);
				$urltogo = preg_replace('/--IDFORBACKTOPAGE--/', $id, $urltogo); // New method to autoselect project after a New on another form object creation
				header("Location: " . $urltogo);
				exit;
			} else {
				// Update fire permit KO
				if ( ! empty($object->errors)) setEventMessages(null, $object->errors, 'errors');
				else setEventMessages($object->error, null, 'errors');
				// Back to the edit form with the changes, as for a missing required field
				$action = 'edit';
			}
		} else {
			$action = 'edit';
		}
	}

	// Action to delete record
	if ($action == 'confirm_delete' && $permissiontodelete) {
		$object->status = 0;
		$result         = $object->delete($user);

		if ($result < 0) {
			// Delete accident KO
			if (!empty($accident->errors)) setEventMessages(null, $accident->errors, 'errors');
			else setEventMessages($accident->error, null, 'errors');
		}
		// Delete accident OK
		$urltogo = str_replace('firepermit_card.php', 'firepermit_list.php', $_SERVER["PHP_SELF"]);
		header("Location: " . $urltogo);
		exit;
	}

	// Action to add line
	if ($action == 'addLine' && $permissiontoadd) {
		// Get parameters
		$actionsDescription = GETPOST('actionsdescription');
		$usedEquipment      = GETPOST('used_equipment');
		$location           = GETPOST('fk_element');
		$riskCategoryId     = GETPOST('risk_category_id');
		$parentId           = GETPOST('parent_id');

		// Initialize object firepermit line
		$objectLine->date_creation  = $object->db->idate($now);
		$objectLine->ref            = $refFirePermitDetMod->getNextValue($objectLine);
		$objectLine->entity         = $conf->entity;
        $objectLine->status         = FirePermitLine::STATUS_VALIDATED;
		$objectLine->description    = $actionsDescription;
		$objectLine->category       = $riskCategoryId;
		$objectLine->used_equipment = $usedEquipment;
		$objectLine->fk_firepermit  = $parentId;
		$objectLine->fk_element     = $location;

		// Check parameters
		if ($parentId < 1) {
			setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('Location')), null, 'errors');
			$error++;
		}

		if ($riskCategoryId < 0 || $riskCategoryId == 'undefined') {
			setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('INRSRisk')), null, 'errors');
			$error++;
		}

		if ( ! $error) {
			$result = $objectLine->create($user, false);
			if ($result > 0) {
				// Creation fire permit line OK
				setEventMessages($langs->trans('AddFirePermitLine') . ' ' . $objectLine->ref . ' ' . $langs->trans('FirePermitMessage'), array());
				$objectLine->call_trigger('FIREPERMITDET_CREATE', $user);
				$urltogo = str_replace('__ID__', $result, $backtopage);
				$urltogo = preg_replace('/--IDFORBACKTOPAGE--/', $id, $urltogo); // New method to autoselect project after a New on another form object creation
				header("Location: " . $urltogo);
				exit;
			} else {
				// Creation fire permit line KO
				if ( ! empty($objectLine->errors)) setEventMessages(null, $objectLine->errors, 'errors');
				else setEventMessages($objectLine->error, null, 'errors');
			}
		}
	}

	// Action to update line
	if ($action == 'updateLine' && $permissiontoadd) {
		// Get parameters
		$actionsDescription = GETPOST('actionsdescription');
		$usedEquipment      = GETPOST('used_equipment');
		$location           = GETPOST('fk_element');
		$riskCategoryId     = GETPOST('risk_category_id');
		$parentId           = GETPOST('parent_id');

		$objectLine->fetch($lineid);

		// Initialize object fire permit line
		$objectLine->description    = $actionsDescription;
		$objectLine->category       = $riskCategoryId;
		$objectLine->used_equipment = $usedEquipment;
		$objectLine->fk_firepermit  = $parentId;
		$objectLine->fk_element     = $location;

		// Check parameters
		if ($parentId < 1) {
			setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('Location')), null, 'errors');
			$error++;
		}
		if ($riskCategoryId < 0) {
			setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('INRSRisk')), null, 'errors');
			$error++;
		}

		if ( ! $error) {
			$result = $objectLine->update($user, false);
			if ($result > 0) {
				// Update fire permit line OK
				setEventMessages($langs->trans('UpdateFirePermitLine') . ' ' . $objectLine->ref . ' ' . $langs->trans('FirePermitMessage'), array());
				$urltogo = str_replace('__ID__', $result, $backtopage);
				$urltogo = preg_replace('/--IDFORBACKTOPAGE--/', $parentId, $urltogo); // New method to autoselect project after a New on another form object creation
				header("Location: " . $urltogo);
				exit;
			} else {
				// Update fire permit line KO
				if ( ! empty($object->errors)) setEventMessages(null, $object->errors, 'errors');
				else setEventMessages($object->error, null, 'errors');
			}
		}
	}

	// Action to delete line
	if ($action == 'deleteline' && $permissiontodelete) {
		$objectLine->fetch($lineid);
		$result = $objectLine->delete($user, false, false);
		if ($result > 0) {
			// Deletion fire permit line OK
			setEventMessages($langs->trans('DeleteFirePermitLine') . ' ' . $objectLine->ref . ' ' . $langs->trans('FirePermitMessage'), array());
			$urltogo = str_replace('__ID__', $result, $backtopage);
			$urltogo = preg_replace('/--IDFORBACKTOPAGE--/', $parentId, $urltogo); // New method to autoselect project after a New on another form object creation
			header("Location: " . $urltogo);
			exit;
		} else {
			// Deletion fire permit line KO
			if ( ! empty($object->errors)) setEventMessages(null, $object->errors, 'errors');
			else setEventMessages($object->error, null, 'errors');
		}
	}

    // Actions set_thirdparty, set_project
    require_once dol_buildpath('/saturne/core/tpl/actions/banner_actions.tpl.php');

	// Actions builddoc, forcebuilddoc, remove_file.
	require_once dol_buildpath('/saturne/core/tpl/documents/documents_action.tpl.php');

	// Action to generate pdf from odt file
	require_once dol_buildpath('/saturne/core/tpl/documents/saturne_manual_pdf_generation_action.tpl.php');

	// Action to set status STATUS_INPROGRESS
	if ($action == 'confirm_setInProgress') {
		$object->fetch($id);
		if ( ! $error) {
			$result = $object->setInProgress($user, false);
			if ($result > 0) {
				// Set In progress OK
				$urltogo = str_replace('__ID__', $result, $backtopage);
				$urltogo = preg_replace('/--IDFORBACKTOPAGE--/', $id, $urltogo); // New method to autoselect project after a New on another form object creation
				header("Location: " . $urltogo);
				exit;
			} else {
				// Set In progress KO
				if ( ! empty($object->errors)) setEventMessages(null, $object->errors, 'errors');
				else setEventMessages($object->error, null, 'errors');
			}
		}
	}

	// Action to set status STATUS_VALIDATED
	if ($action == 'confirm_setPendingSignature') {
		$object->fetch($id);
		if ( ! $error) {
			$result = $object->setPendingSignature($user, false);
			if ($result > 0) {
				// Set pending signature OK
				$urltogo = str_replace('__ID__', $result, $backtopage);
				$urltogo = preg_replace('/--IDFORBACKTOPAGE--/', $id, $urltogo); // New method to autoselect project after a New on another form object creation
				header("Location: " . $urltogo);
				exit;
			} else {
				// Set pending signature KO
				if ( ! empty($object->errors)) setEventMessages(null, $object->errors, 'errors');
				else setEventMessages($object->error, null, 'errors');
			}
		}
	}

	// Action to set status STATUS_LOCKED
	if ($action == 'confirm_setLocked') {
		$object->fetch($id);
		if ( ! $error) {
			$result = $object->setLocked($user, false);
			if ($result > 0) {
				// Set locked OK
				$urltogo = str_replace('__ID__', $result, $backtopage);
				$urltogo = preg_replace('/--IDFORBACKTOPAGE--/', $id, $urltogo); // New method to autoselect project after a New on another form object creation
				header("Location: " . $urltogo);
				exit;
			} else {
				// Set locked KO
				if ( ! empty($object->errors)) setEventMessages(null, $object->errors, 'errors');
				else setEventMessages($object->error, null, 'errors');
			}
		}
	}

	// Action to declare the end of the hot work: the fire watch rounds are planned from it
	if ($action == 'declareWorkEnd' && $permissiontoadd) {
		$object->fetch($id);

		$dateWorkEnd   = dol_mktime(GETPOSTINT('work_endhour'), GETPOSTINT('work_endmin'), 0, GETPOSTINT('work_endmonth'), GETPOSTINT('work_endday'), GETPOSTINT('work_endyear'), 'tzuserrel');
		$fireWatchName = GETPOST('firewatch_name', 'alphanohtml');

		if (empty($dateWorkEnd) || !dol_strlen(trim($fireWatchName))) {
			setEventMessages($langs->trans('FireWatchErrorWorkEndIncomplete'), null, 'errors');
		} elseif ($dateWorkEnd > dol_now() + FirePermitRound::EARLY_TOLERANCE) {
			// The rounds follow a work that is over: a future end would plan them for nothing
			setEventMessages($langs->trans('FireWatchErrorWorkEndInFuture'), null, 'errors');
		} elseif ($object->declareWorkEnd($user, $dateWorkEnd, $fireWatchName, digiriskFirePermitGetRoundDelays()) > 0) {
			digiriskFirePermitAddRoundEvent($db, $object, $user, 'FIREPERMIT_WORKEND', $langs->transnoentities('FireWatchWorkEndEvent', $object->ref), $langs->transnoentities('FireWatchName') . ' : ' . $object->firewatch_name);
			setEventMessages($langs->trans('FireWatchWorkEndDeclared'), null);
			header('Location: ' . $_SERVER['PHP_SELF'] . '?id=' . $object->id . '#firewatch');
			exit;
		} else {
			setEventMessages($langs->trans($object->error), $object->errors, 'errors');
		}
	}

	// Action to set status STATUS_ARCHIVED
	if ($action == 'setArchived') {
		$object->fetch($id);
		// Closing the permit means the surveillance after the work is over
		if ($object->countPendingRounds() > 0) {
			setEventMessages($langs->trans('FireWatchArchiveBlocked'), null, 'errors');
			$error++;
		}
		if ( ! $error) {
			$result = $object->setArchived($user, false);
			if ($result > 0) {
				// Set Archived OK
				$urltogo = str_replace('__ID__', $result, $backtopage);
				$urltogo = preg_replace('/--IDFORBACKTOPAGE--/', $id, $urltogo); // New method to autoselect project after a New on another form object creation
				header("Location: " . $urltogo);
				exit;
			} else {
				// Set Archived KO
				if ( ! empty($object->errors)) setEventMessages(null, $object->errors, 'errors');
				else setEventMessages($object->error, null, 'errors');
			}
		}
	}

	// Action clone object
	if ($action == 'confirm_clone' && $confirm == 'yes') {
		$options['clone_label']     = GETPOST('clone_label');
		$options['firepermit_risk'] = GETPOST('clone_firepermit_risk');
		$options['attendants']      = GETPOST('clone_attendants');
        $options['categories']      = GETPOST('clone_categories');

		if (1 == 0 && ! GETPOST('clone_firepermit_risk') && ! GETPOST('clone_attendants')) {
			setEventMessages($langs->trans("NoCloneOptionsSpecified"), null, 'errors');
		} else {
			if ($object->id > 0) {
				$result = $object->createFromClone($user, $object->id, $options);
				if ($result > 0) {
					header("Location: " . $_SERVER['PHP_SELF'] . '?id=' . $result);
					exit();
				} else {
					setEventMessages($object->error, $object->errors, 'errors');
					$action = '';
				}
			}
		}
	}

	// Actions to send emails
	$triggersendname     = 'FIREPERMIT_SENTBYMAIL';
	$trackid             = 'firepermit' . $object->id;
	$labourInspector     = $digiriskresources->fetchResourcesFromObject('LabourInspector', $object);
	$labourInspectorId   = is_object($labourInspector) ? $labourInspector->id : 0;
	if ($labourInspectorId > 0) {
		$thirdparty->fetch($labourInspectorId);
		$object->thirdparty = $thirdparty;
	}

	$signatoryReceivers = digirisk_signatory_mail_receivers($signatory, (int) $object->id, 'firepermit', (string) $action);

	include DOL_DOCUMENT_ROOT . '/core/actions_sendmails.inc.php';

	// A sending that failed shows the form again, with the signatories picked
	$_POST = array_merge($_POST, $signatoryReceivers);
}

/*
 * View
 */

$form        = new Form($db);
$formproject = new FormProjets($db);

$title       = $langs->trans("FirePermit");
$titleCreate = $langs->trans("NewFirepermit");
$titleEdit   = $langs->trans("ModifyFirePermit");

$helpUrl = 'FR:Module_Digirisk#DigiRisk_-_Permis_de_feu';

saturne_header(1, '', $title, $helpUrl);

// Part to create
if ($action == 'create') {
	print load_fiche_titre($titleCreate, '', $object->picto);

	print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '">';
	print '<input type="hidden" name="token" value="' . newToken() . '">';
	print '<input type="hidden" name="action" value="add">';
	print '<input type="hidden" name="backtopage" value="' . $backtopage . '">';

	if ($backtopageforcancel) print '<input type="hidden" name="backtopageforcancel" value="' . $backtopageforcancel . '">';

	print dol_get_fiche_head();

	print '<table class="border centpercent tableforfieldcreate firepermit-table">' . "\n";

	//Project -- projet
	print '<tr><td class="fieldrequired minwidth400">' . img_picto('', 'project') . ' ' . $langs->trans("Project") . '</td><td>';
	print $formproject->select_projects(-1, $conf->global->DIGIRISKDOLIBARR_FIREPERMIT_PROJECT, 'fk_project', 0, 0, 0, 0, 0, 0, 0, '', 0, 0, 'minwidth100imp widthcentpercentminusxx maxwidth400');
	print '</td></tr>';

	//Label -- Libellé
	print '<tr><td class="minwidth400">' . $langs->trans("Label") . '</td><td>';
	print '<input class="flat minwidth100imp widthcentpercentminusxx maxwidth400" type="text" size="36" name="label" id="label" value="' . GETPOST('label') . '">';
	print '</td></tr>';

	// Dates typed before a refused creation are shown again; otherwise now, and the default duration capped
	// to the maximum duration of the setup
	$createDateStart = GETPOSTISSET('dateoday') ? dol_mktime(GETPOSTINT('dateohour'), GETPOSTINT('dateomin'), 0, GETPOSTINT('dateomonth'), GETPOSTINT('dateoday'), GETPOSTINT('dateoyear')) : dol_now('tzuser');
	$createDateEnd   = GETPOSTISSET('dateeday') ? dol_mktime(GETPOSTINT('dateehour'), GETPOSTINT('dateemin'), 0, GETPOSTINT('dateemonth'), GETPOSTINT('dateeday'), GETPOSTINT('dateeyear')) : digiriskFirePermitGetDefaultDateEnd((int) $createDateStart);

	//Start Date -- Date début
	print '<tr><td class="minwidth400"><label for="date_debut">' . $langs->trans("StartDate") . '</label></td><td>';
	print $form->selectDate($createDateStart, 'dateo', 1, 1, 0, '', 1);
	print '</td></tr>';

	//End Date -- Date fin
	print '<tr class="oddeven"><td class="minwidth400"><label for="date_fin">' . $langs->trans("EndDate") . '</label></td><td>';
	print $form->selectDate($createDateEnd, 'datee', 1, 1, 0, '', 1);
	print '<div class="opacitymedium">' . $langs->trans('FirePermitMaxDurationHint', digiriskFirePermitGetMaxDuration()) . '</div>';
	print '</td></tr>';

	//Maitre d'oeuvre
	if ($conf->global->DIGIRISKDOLIBARR_FIREPERMIT_MAITRE_OEUVRE < 0 || empty($conf->global->DIGIRISKDOLIBARR_FIREPERMIT_MAITRE_OEUVRE)) {
		$userlist = $form->select_dolusers(( ! empty(GETPOST('maitre_oeuvre')) ? GETPOST('maitre_oeuvre') : $user->id), '', 0, null, 0, '', '', $conf->entity, 0, 0, '(u.statut:=:1)', 0, '', 'minwidth100imp widthcentpercentminusxx maxwidth400', 0, 1);
		print '<tr>';
		print '<td class="fieldrequired minwidth400" style="width:10%">' . img_picto('', 'user') . ' ' . $form->editfieldkey('MasterWorker', 'MaitreOeuvre_id', '', $object, 0) . '</td>';
		print '<td>';
		print $form->selectarray('maitre_oeuvre', $userlist, ( ! empty(GETPOST('maitre_oeuvre')) ? GETPOST('maitre_oeuvre') : $user->id), $langs->trans('SelectUser'), null, null, null, "40%", 0, 0, '', 'minwidth100imp widthcentpercentminusxx maxwidth400', 1);
		print ' <a href="' . DOL_URL_ROOT . '/user/card.php?action=create&backtopage=' . urlencode($_SERVER["PHP_SELF"] . '?action=create') . '" target="_blank"><span class="fa fa-plus-circle valignmiddle paddingleft" title="' . $langs->trans("AddUser") . '"></span></a>';
		print '</td></tr>';
	} else {
		$usertmp->fetch($conf->global->DIGIRISKDOLIBARR_FIREPERMIT_MAITRE_OEUVRE);
		print '<tr>';
		print '<td class="fieldrequired minwidth400" style="width:10%">' . img_picto('', 'user') . ' ' . $form->editfieldkey('MasterWorker', 'MaitreOeuvre_id', '', $object, 0) . '</td>';
		print '<td>' . $usertmp->getNomUrl(1) . '</td>';
		print '<input type="hidden" name="maitre_oeuvre" value="' . $conf->global->DIGIRISKDOLIBARR_FIREPERMIT_MAITRE_OEUVRE . '">';
		print '</td></tr>';
	}

	//External society -- Société extérieure
	print '<tr><td class="fieldrequired minwidth400">' . img_picto('', 'building') . ' ' . $langs->trans("ExtSociety") . '</td><td>';
	$events    = array();
	$events[1] = array('method' => 'getContacts', 'url' => dol_buildpath('/digiriskdolibarr/core/ajax/contacts.php?showempty=1', 1), 'htmlname' => 'ext_society_responsible', 'params' => array('add-customer-contact' => 'disabled'));
	print $form->select_company(GETPOST('ext_society'), 'ext_society', '', 'SelectThirdParty', 1, 0, $events, 0, 'minwidth100imp widthcentpercentminusxx maxwidth400');
	print ' <a href="' . DOL_URL_ROOT . '/societe/card.php?action=create&backtopage=' . urlencode($_SERVER["PHP_SELF"] . '?action=create') . '" target="_blank"><span class="fa fa-plus-circle valignmiddle paddingleft" title="' . $langs->trans("AddThirdParty") . '"></span></a>';
	print '</td></tr>';

	$extSocietyResponsibleId = GETPOST('ext_society_responsible');

	//External responsible -- Responsable de la société extérieure
	print '<tr><td class="fieldrequired minwidth400">';
	$htmltext = img_picto('', 'address') . ' ' . $langs->trans("ExtSocietyResponsible");
	print $htmltext;
	print '</td><td>';
	print $form->selectcontacts((empty(GETPOST('ext_society', 'int')) ? -1 : GETPOST('ext_society', 'int')), $extSocietyResponsibleId, 'ext_society_responsible', 1, '', '', 1, 'minwidth100imp widthcentpercentminusxx maxwidth400');
	print '<a href="' . DOL_URL_ROOT . '/contact/card.php?action=create' . (empty(GETPOST('ext_society', 'int')) ? '' : '&socid=' . GETPOST('ext_society', 'int')) .'&backtopage=' . urlencode($_SERVER["PHP_SELF"] . '?action=create&ext_society='. (empty(GETPOST('ext_society', 'int')) ? '' : GETPOST('ext_society', 'int'))) . '" target="_blank"><span class="fa fa-plus-circle valignmiddle paddingleft" title="' . $langs->trans("AddContact") . '"></span></a>';
	print '</td></tr>';

	//Labour inspector Society -- Entreprise Inspecteur du travail
	print '<tr><td class="fieldrequired minwidth400">';
	print img_picto('', 'building') . ' ' . $langs->trans("LabourInspectorSociety");
	print '</td>';
	print '<td>';
	$events    = array();
	$events[1] = array('method' => 'getContacts', 'url' => dol_buildpath('/digiriskdolibarr/core/ajax/contacts.php?showempty=1', 1), 'htmlname' => 'labour_inspector_contact', 'params' => array('add-customer-contact' => 'disabled'));
	print $form->select_company((GETPOST('labour_inspector') ? GETPOST('labour_inspector') : ($allLinks['LabourInspectorSociety']->id[0] ?: 0)), 'labour_inspector', '', 'SelectThirdParty', 1, 0, $events, 0, 'minwidth100imp widthcentpercentminusxx maxwidth400');
	print ' <a href="' . DOL_URL_ROOT . '/societe/card.php?action=create&backtopage=' . urlencode($_SERVER["PHP_SELF"] . '?action=create') . '" target="_blank"><span class="fa fa-plus-circle valignmiddle paddingleft" title="' . $langs->trans("AddThirdParty") . '"></span></a>';
	print '<a href="' . dol_buildpath('/digiriskdolibarr/admin/securityconf.php', 1) . '" target="_blank">' . $langs->trans("ConfigureLabourInspector") . '</a>';
	print '</td></tr>';
	$labourInspectorContactId = (GETPOST('labour_inspector_contact') ? GETPOST('labour_inspector_contact') : ($allLinks['LabourInspectorContact']->id[0] ?: -1));

	if ( ! empty($allLinks['LabourInspectorContact'])) {
		$contact->fetch($allLinks['LabourInspectorContact']->id[0]);
	}

	//Labour inspector -- Inspecteur du travail
	print '<tr><td class="fieldrequired minwidth400">';
	$htmltext = img_picto('', 'address') . ' ' . $langs->trans("LabourInspector");
	print $htmltext;
	print '</td><td>';
	print $form->selectcontacts((GETPOST('labour_inspector') ? GETPOST('labour_inspector') : ($allLinks['LabourInspectorSociety']->id[0] ?: -1)), $labourInspectorContactId, 'labour_inspector_contact', 1, '', '', 1, 'minwidth100imp widthcentpercentminusxx maxwidth400');
	print '</td></tr>';

	//FK PREVENTION PLAN
	print '<tr class="fieldrequired oddeven"><td>' . $langs->trans("PreventionPlanLinked") . '</td><td>';
	print $preventionplan->select_preventionplan_list(GETPOST('fk_preventionplan'), 'fk_preventionplan', [], '1', 0, [], 0, 0, 'minwidth100imp widthcentpercentminusxx maxwidth400');
	print '<a href="' . dol_buildpath('/digiriskdolibarr/view/preventionplan/preventionplan_card.php', 1) . '?action=create&backtopage=' . urlencode($_SERVER["PHP_SELF"] . '?action=create') . '" target="_blank"><span class="fa fa-plus-circle valignmiddle paddingleft" title="' . $langs->trans("NewPreventionplan") . '"></span></a>';
	print '</td></tr>';

    // Categories
    if (!empty($conf->categorie->enabled)) {
        print '<tr><td>'.$langs->trans("Categories").'</td><td>';
        $categoryArborescence = $form->select_all_categories('digiriskfirepermit', '', 'parent', 64, 0, 1);
        print img_picto('', 'category', 'class="pictofixedwidth"').$form->multiselectarray('categories', $categoryArborescence, GETPOST('categories', 'array'), '', 0, 'minwidth100imp widthcentpercentminusxx maxwidth400');
        print '<a class="butActionNew" href="' . DOL_URL_ROOT . '/categories/index.php?type=firepermit&backtopage=' . urlencode($_SERVER['PHP_SELF'] . '?action=create') . '" target="_blank"><span class="fa fa-plus-circle valignmiddle paddingleft" title="' . $langs->trans('AddCategories') . '"></span></a>';
        print "</td></tr>";
    }

	// Other attributes
	//  include DOL_DOCUMENT_ROOT.'/core/tpl/extrafields_add.tpl.php';

	print '</table>';

	print dol_get_fiche_end();

	print '<div class="center">';
	print '<input type="submit" class="button" id ="actionButtonCreate" name="add" value="' . dol_escape_htmltag($langs->trans("Create")) . '">';
	print ' &nbsp; <input type="submit" id ="actionButtonCancelCreate" class="button" name="cancel" value="' . $langs->trans("Cancel") . '">';
	print '</div>';

	print '</form>';
}

// Part to edit record
if (($id || $ref) && $action == 'edit') {
	print load_fiche_titre($titleEdit, '', $object->picto);

	print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '">';
	print '<input type="hidden" name="token" value="' . newToken() . '">';
	print '<input type="hidden" name="action" value="update">';
	print '<input type="hidden" name="id" value="' . $object->id . '">';
	if ($backtopage) print '<input type="hidden" name="backtopage" value="' . $backtopage . '">';
	if ($backtopageforcancel) print '<input type="hidden" name="backtopageforcancel" value="' . $backtopageforcancel . '">';

	print dol_get_fiche_head();

	// Toujours un tableau [ref][id] : avec une seule ressource liee, fetchResourcesFromObject('')
	// rendait l'objet seul, remplace par [] ici, et le selecteur arrivait vide
	$objectResources   = $digiriskresources->fetchAllResourcesFromObject($object);
	$objectSignatories = $signatory->fetchSignatory('', $object->id, 'firepermit');
	if (!is_array($objectSignatories)) {
		$objectSignatories = [];
	}

	print '<table class="border centpercent tableforfieldedit firepermit-table">' . "\n";

	//Ref -- Ref
	print '<tr><td class="fieldrequired minwidth400">' . $langs->trans("Ref") . '</td><td>';
	print $object->ref;
	print '</td></tr>';

	//Project -- projet
	print '<tr><td class="fieldrequired minwidth400">' . img_picto('', 'project') . ' ' . $langs->trans("Project") . '</td><td>';
	print $formproject->select_projects(-1, $object->fk_project, 'fk_project', 0, 0, 0, 0, 0, 0, 0, '', 0, 0, 'minwidth100imp widthcentpercentminusxx maxwidth400');
	print '</td></tr>';

	//Label -- Libellé
	print '<tr><td class="minwidth400">' . $langs->trans("Label") . '</td><td>';
	print '<input class="flat minwidth100imp widthcentpercentminusxx maxwidth400" type="text" size="36" name="label" id="label" value="' . $object->label . '">';
	print '</td></tr>';

	//Start Date -- Date début
	print '<tr class="oddeven"><td><label for="date_debut">' . $langs->trans("StartDate") . '</label></td><td>';
	print $form->selectDate($object->date_start, 'dateo', 1, 1, 0, '', 1);
	print '</td></tr>';

	//End Date -- Date fin
	print '<tr class="oddeven"><td><label for="date_fin">' . $langs->trans("EndDate") . '</label></td><td>';
	print $form->selectDate($object->date_end, 'datee', 1, 1, 0, '', 1);
	print '<div class="opacitymedium">' . $langs->trans('FirePermitMaxDurationHint', digiriskFirePermitGetMaxDuration()) . '</div>';
	print '</td></tr>';

	//Maitre d'oeuvre
	// Not the first row returned: a role can hold several rows, in no fixed order
	$currentMasterWorker = digiriskGetCurrentSignatory($signatory, 'MasterWorker', (int) $object->id, 'firepermit');
	$masterWorker = is_object($currentMasterWorker) ? $currentMasterWorker->element_id : '';
	$userlist     = $form->select_dolusers($masterWorker, '', 1, null, 0, '', '', 0, 0, 0, '(u.statut:=:1)', 0, '', 'minwidth100imp widthcentpercentminusxx maxwidth400', 0, 1);
	print '<tr>';
	print '<td class="fieldrequired minwidth400" style="width:10%">' . img_picto('', 'user') . ' ' . $form->editfieldkey('MasterWorker', 'MaitreOeuvre_id', '', $object, 0) . '</td>';
	print '<td>';
	print $form->selectarray('maitre_oeuvre', $userlist, $masterWorker, 1, null, null, null, "40%", 0, 0, 0, 'minwidth100imp widthcentpercentminusxx maxwidth400', 1);
	print ' <a href="' . DOL_URL_ROOT . '/user/card.php?action=create&backtopage=' . urlencode($_SERVER["PHP_SELF"] . '?action=create') . '" target="_blank"><span class="fa fa-plus-circle valignmiddle paddingleft" title="' . $langs->trans("AddUser") . '"></span></a>';
	print '</td></tr>';

	//External society -- Société extérieure
	print '<tr><td class="fieldrequired minwidth400">';
	print img_picto('', 'building') . ' ' . $langs->trans("ExtSociety");
	print '</td>';
	print '<td>';
	$events    = array();
	$events[1] = array('method' => 'getContacts', 'url' => dol_buildpath('/digiriskdolibarr/core/ajax/contacts.php?showempty=1', 1), 'htmlname' => 'ext_society_responsible', 'params' => array('add-customer-contact' => 'disabled'));
	//For external user force the company to user company
	if ( ! empty($user->socid)) {
		print $form->select_company($user->socid, 'ext_society', '', 1, 1, 0, $events, 0, 'minwidth100imp widthcentpercentminusxx maxwidth400');
	} else {
		$extSocietyId = is_array($objectResources['ExtSociety'] ?? null) ? array_shift($objectResources['ExtSociety'])->id : '';
		print $form->select_company($extSocietyId, 'ext_society', '', 'SelectThirdParty', 1, 0, $events, 0, 'minwidth100imp widthcentpercentminusxx maxwidth400');
	}
	print ' <a href="' . DOL_URL_ROOT . '/societe/card.php?action=create&backtopage=' . urlencode($_SERVER["PHP_SELF"] . '?action=create') . '" target="_blank"><span class="fa fa-plus-circle valignmiddle paddingleft" title="' . $langs->trans("AddThirdParty") . '"></span></a>';
	print '</td></tr>';

	$currentExtResponsible   = digiriskGetCurrentSignatory($signatory, 'ExtSocietyResponsible', (int) $object->id, 'firepermit');
	$extSocietyResponsibleId = is_object($currentExtResponsible) ? $currentExtResponsible->element_id : GETPOST('ext_society_responsible');

	if ($extSocietyResponsibleId > 0) {
		$contact->fetch($extSocietyResponsibleId);
	}

	//External responsible -- Responsable de la société extérieure
	$extSociety   = $digiriskresources->fetchSingleResourceFromObject('ExtSociety', $object);
	$extSocietyId = $extSociety !== null ? $extSociety->id : 0;
	print '<tr class="oddeven"><td class="fieldrequired minwidth400">';
	$htmltext = img_picto('', 'address') . ' ' . $langs->trans("ExtSocietyResponsible");
	print $htmltext;
	print '</td><td>';
	print $form->selectcontacts($extSocietyId, dol_strlen($contact->email) ? $extSocietyResponsibleId : -1, 'ext_society_responsible', '', 0, '', 1, 'minwidth100imp widthcentpercentminusxx maxwidth400');
    print '<a href="' . DOL_URL_ROOT . '/contact/card.php?action=create' . (empty($extSocietyId) ? '' : '&socid=' . $extSocietyId) .'&backtopage=' . urlencode($_SERVER["PHP_SELF"] . '?action=create&ext_society='. (empty($extSocietyId) ? '' : $extSocietyId)) . '" target="_blank"><span class="fa fa-plus-circle valignmiddle paddingleft" title="' . $langs->trans("AddContact") . '"></span></a>';
    print '</td></tr>';

	// Les deux ressources ne sont pas toujours renseignees : les initialiser evite de lire une
	// propriete sur une variable inexistante dans les selecteurs ci-dessous
	$labourInspectorSociety   = null;
	$labourInspector_assigned = null;
	if (is_array($objectResources['LabourInspector'] ?? null) && !empty($objectResources['LabourInspector'])) {
		$labourInspectorSociety = array_shift($objectResources['LabourInspector']);
	}
	if (is_array($objectResources['LabourInspectorAssigned'] ?? null) && !empty($objectResources['LabourInspectorAssigned'])) {
		$labourInspector_assigned = array_shift($objectResources['LabourInspectorAssigned']);
	}
	//Labour inspector Society -- Entreprise Inspecteur du travail
	print '<tr><td class="fieldrequired minwidth400">';
	print img_picto('', 'building') . ' ' . $langs->trans("LabourInspectorSociety");
	print '</td>';
	print '<td>';
	$events    = array();
	$events[1] = array('method' => 'getContacts', 'url' => dol_buildpath('/digiriskdolibarr/core/ajax/contacts.php?showempty=1', 1), 'htmlname' => 'labour_inspector_contact', 'params' => array('add-customer-contact' => 'disabled'));
	print $form->select_company($labourInspectorSociety !== null ? $labourInspectorSociety->id : '', 'labour_inspector', '', 'SelectThirdParty', 1, 0, $events, 0, 'minwidth100imp widthcentpercentminusxx maxwidth400');
	print ' <a href="' . DOL_URL_ROOT . '/societe/card.php?action=create&backtopage=' . urlencode($_SERVER["PHP_SELF"] . '?action=create') . '" target="_blank"><span class="fa fa-plus-circle valignmiddle paddingleft" title="' . $langs->trans("AddThirdParty") . '"></span></a>';
	print '<a href="' . dol_buildpath('/digiriskdolibarr/admin/securityconf.php', 1) . '" target="_blank">' . $langs->trans("ConfigureLabourInspector") . '</a>';
	print '</td></tr>';

	// A defaut de ressource enregistree, le contact vient du formulaire : c'est un identifiant,
	// pas un objet, d'ou la lecture de l'identifiant plutot que de la propriete
	$labourInspectorContact   = $digiriskresources->fetchSingleResourceFromObject('LabourInspectorAssigned', $object);
	$labourInspectorContactId = $labourInspectorContact !== null ? $labourInspectorContact->id : GETPOSTINT('labour_inspector_contact');

	if ($labourInspectorContactId > 0) {
		$contact->fetch($labourInspectorContactId);
	}

	//Labour inspector -- Inspecteur du travail
	$labourInspectorSociety   = $digiriskresources->fetchSingleResourceFromObject('LabourInspector', $object);
	$labourInspectorSocietyId = $labourInspectorSociety !== null ? $labourInspectorSociety->id : -1;
	print '<tr><td class="fieldrequired minwidth400">';
	$htmltext = img_picto('', 'address') . ' ' . $langs->trans("LabourInspector");
	print $htmltext;
	print '</td><td>';
	print $form->selectcontacts($labourInspectorSocietyId, dol_strlen($contact->email) ? $labourInspectorContactId : -1, 'labour_inspector_contact', '', 0, '', 1, 'minwidth100imp widthcentpercentminusxx maxwidth400');
	print '</td></tr>';

	//FK PREVENTION PLAN
	print '<tr class="fieldrequired"><td>' . $langs->trans("PreventionPlanLinked") . '</td><td>';
    print $preventionplan->select_preventionplan_list($object->fk_preventionplan, 'fk_preventionplan', [], '1', 0, [], 0, 0, 'minwidth100imp widthcentpercentminusxx maxwidth400');
	print '</td></tr>';

    // Tags-Categories
    if ($conf->categorie->enabled) {
        print '<tr><td>'.$langs->trans("Categories").'</td><td>';
        $categoryArborescence = $form->select_all_categories('digiriskfirepermit', '', 'parent', 64, 0, 1);
        $c = new Categorie($db);
        $cats = $c->containing($object->id, 'firepermit');
        $arrayselected = array();
        if (is_array($cats)) {
            foreach ($cats as $cat) {
                $arrayselected[] = $cat->id;
            }
        }
        print img_picto('', 'category', 'class="pictofixedwidth"').$form->multiselectarray('categories', $categoryArborescence, $arrayselected, '', 0, 'minwidth100imp widthcentpercentminusxx maxwidth400');
        print '<a class="butActionNew" href="' . DOL_URL_ROOT . '/categories/index.php?type=firepermit&backtopage=' . urlencode($_SERVER['PHP_SELF'] . '?action=create') . '" target="_blank"><span class="fa fa-plus-circle valignmiddle paddingleft" title="' . $langs->trans('AddCategories') . '"></span></a>';
        print "</td></tr>";
    }

	// Other attributes
	include DOL_DOCUMENT_ROOT . '/core/tpl/extrafields_add.tpl.php';
	print '</table>';

	print dol_get_fiche_end();

	print '<div class="center"><input type="submit" id ="actionButtonSave" class="button" name="save" value="' . $langs->trans("Save") . '">';
	print ' &nbsp; <input type="submit" id ="actionButtonCancelEdit" class="button" name="cancel" value="' . $langs->trans("Cancel") . '">';
	print '</div>';

	print '</form>';
}

$formconfirm = '';

// SetLocked confirmation
if (($action == 'setLocked' && (empty($conf->use_javascript_ajax) || ! empty($conf->dol_use_jmobile)))		// Output when action = clone if jmobile or no js
	|| ( ! empty($conf->use_javascript_ajax) && empty($conf->dol_use_jmobile))) {							// Always output when not jmobile nor js
    $formconfirm .= $form->formconfirm($_SERVER["PHP_SELF"] . '?id=' . $object->id, $langs->trans('LockObject', $langs->transnoentities('The' . ucfirst($object->element))), $langs->trans('ConfirmLockObject', $langs->transnoentities('The' . ucfirst($object->element))), 'confirm_setLocked', '', 'yes', 'actionButtonLock', 350, 600);
}

// setPendingSignature confirmation
if (($action == 'setPendingSignature' && (empty($conf->use_javascript_ajax) || ! empty($conf->dol_use_jmobile)))		// Output when action = clone if jmobile or no js
	|| ( ! empty($conf->use_javascript_ajax) && empty($conf->dol_use_jmobile))) {							// Always output when not jmobile nor js
    $formconfirm .= $form->formconfirm($_SERVER["PHP_SELF"] . '?id=' . $object->id, $langs->trans('ValidateObject', $langs->transnoentities('The' . ucfirst($object->element))), $langs->trans('ConfirmValidateFirePermit', $object->ref), 'confirm_setPendingSignature', '', 'yes', 'actionButtonPendingSignature', 350, 600);
}

// setInProgress confirmation
if (($action == 'setInProgress' && (empty($conf->use_javascript_ajax) || ! empty($conf->dol_use_jmobile)))		// Output when action = clone if jmobile or no js
	|| ( ! empty($conf->use_javascript_ajax) && empty($conf->dol_use_jmobile))) {							// Always output when not jmobile nor js
	$formconfirm .= $form->formconfirm($_SERVER["PHP_SELF"] . '?id=' . $object->id, $langs->trans('ReOpenFirePermit'), $langs->trans('ConfirmReOpenFirePermit', $object->ref), 'confirm_setInProgress', '', 'yes', 'actionButtonInProgress', 350, 600);
}

// Clone confirmation
if (($action == 'clone' && (empty($conf->use_javascript_ajax) || ! empty($conf->dol_use_jmobile)))		// Output when action = clone if jmobile or no js
	|| ( ! empty($conf->use_javascript_ajax) && empty($conf->dol_use_jmobile))) {							// Always output when not jmobile nor js
	// Define confirmation messages
	$formquestionclone = ['text' => $langs->trans("ConfirmClone"),
		['type' => 'text',     'name' => 'clone_label',           'label' => $langs->trans("NewLabelForCloneFirePermit"), 'value' => empty($tmpcode) ? $langs->trans("CopyOf") . ' ' . $object->ref : $tmpcode, 'size' => 24],
		['type' => 'checkbox', 'name' => 'clone_firepermit_risk', 'label' => $langs->trans("CloneFirePermitRisk"),        'value' => 1],
		['type' => 'checkbox', 'name' => 'clone_attendants',      'label' => $langs->trans("CloneAttendantsFirePermit"),  'value' => 1],
        ['type' => 'checkbox', 'name' => 'clone_categories',      'label' => $langs->trans('CloneCategories'),            'value' => 1]
    ];

	$formconfirm .= $form->formconfirm($_SERVER["PHP_SELF"] . '?id=' . $object->id, $langs->trans('ToClone'), $langs->trans('ConfirmCloneFirePermit', $object->ref), 'confirm_clone', $formquestionclone, 'yes', 'actionButtonClone', 350, 600);
}

// Confirmation to delete
if ($action == 'delete' && $permissiontodelete) {
	$formconfirm = $form->formconfirm($_SERVER["PHP_SELF"].'?id='.$object->id, $langs->trans('DeleteFirePermit'), $langs->trans('ConfirmDeleteFirePermit'), 'confirm_delete', '', 0, 1);
}

// Call Hook formConfirm
$parameters                        = array('formConfirm' => $formconfirm, 'object' => $object);
$reshook                           = $hookmanager->executeHooks('formConfirm', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
if (empty($reshook)) $formconfirm .= $hookmanager->resPrint;
elseif ($reshook > 0) $formconfirm = $hookmanager->resPrint;

// Print form confirm
print $formconfirm;

// Part to show record
if ((empty($action) || ($action != 'create' && $action != 'edit'))) {
	// Object card
	// ------------------------------------------------------------
	$res = $object->fetch_optionals();

	saturne_get_fiche_head($object, 'card', $title);

    // External Society -- Société extérieure
    $extSociety  = $digiriskresources->fetchSingleResourceFromObject('ExtSociety', $object);
    $moreHtmlRef = $langs->trans('ExtSociety') . ' : ' . ($extSociety !== null ? $extSociety->getNomUrl(1) : $langs->trans('None')) . '<br>';

	if ($conf->browser->layout == 'phone') {
		$onPhone = 1;
	} else {
		$onPhone = 0;
	}

	saturne_banner_tab($object, 'id', '', 1, 'rowid', 'ref', $moreHtmlRef);

	print '<div class="div-table-responsive">';
	print '<div class="fichecenter">';
	print '<div class="fichehalfleft">';
	print '<table class="border centpercent tableforfield">';

	//Unset for order
	unset($object->fields['label']);
	unset($object->fields['date_start']);
	unset($object->fields['date_end']);
	unset($object->fields['fk_project']);

	//Label -- Libellé
	print '<tr><td class="titlefield">';
	print $langs->trans("Label");
	print '</td>';
	print '<td>';
	print $object->label;
	print '</td></tr>';

	//StartDate -- Date de début
	print '<tr><td class="titlefield">';
	print $langs->trans("StartDate");
	print '</td>';
	print '<td>';
	print dol_print_date($object->date_start, 'dayhoursec');
	print '</td></tr>';

	//EndDate -- Date de fin
	print '<tr><td class="titlefield">';
	print $langs->trans("EndDate");
	print '</td>';
	print '<td>';
	print dol_print_date($object->date_end, 'dayhoursec');
	print '</td></tr>';

	//FK PREVENTION PLAN
	$preventionplan->fetch($object->fk_preventionplan);
	print '<tr class="oddeven"><td>' . $langs->trans("PreventionPlanLinked") . '</td><td>';
	print $preventionplan->getNomUrl(1, 'blank');
	print '</td></tr>';

	print '</table>';
	print '</div>';
	print '<div class="fichehalfright">';
	print '<table class="border centpercent tableforfield">';

	//Labour inspector Society -- Entreprise Inspecteur du travail
	print '<tr><td class="titlefield">';
	print $langs->trans("LabourInspectorSociety");
	print '</td>';
	print '<td>';
	$labourInspector = $digiriskresources->fetchSingleResourceFromObject('LabourInspector', $object);
	if ($labourInspector !== null) {
		print $labourInspector->getNomUrl(1);
	}
	print '</td></tr>';

	//Labour inspector -- Inspecteur du travail
	print '<tr><td class="titlefield">';
	print $langs->trans("LabourInspector");
	print '</td>';
	print '<td>';
	$labourInspectorContact = $digiriskresources->fetchSingleResourceFromObject('LabourInspectorAssigned', $object);
	if ($labourInspectorContact !== null) {
		print $labourInspectorContact->getNomUrl(1);
	}
	print '</td></tr>';

	//Attendants -- Participants
	print '<tr><td class="titlefield">';
	print $langs->trans("Attendants");
	print '</td>';
	print '<td>';
	$attendants  = count($signatory->fetchSignatory('MasterWorker', $object->id, 'firepermit'));
	$attendants += count($signatory->fetchSignatory('ExtSocietyResponsible', $object->id, 'firepermit'));
	$attendants += count($signatory->fetchSignatory('ExtSocietyAttendant', $object->id, 'firepermit'));
	$url         = dol_buildpath('/saturne/view/saturne_attendants.php?id=' . $object->id . '&module_name=DigiriskDolibarr&object_type=' . $object->element . '&document_type=FirePermitDocument', 3);
	$displayButton = $onPhone ? '<i class="fas fa-plus fa-2x"></i>' : '<i class="fas fa-plus"></i> ' . $langs->trans('AddAttendants');
	print '<a ' . ($object->status == 1 ? 'href="' .  $url . '"' : '') . '">' . $attendants;
	print '<span class="' . ($object->status == $object::STATUS_DRAFT ? 'butAction' : 'butActionRefused classfortooltip') . '" id="actionButtonAddAttendants" title="' . dol_escape_htmltag($langs->trans("FirePermitMustBeInProgress")) . '">' .  $displayButton . '</span></a>';
	print '</td></tr>';

    // Categories
    if ($conf->categorie->enabled) {
        print '<tr><td class="valignmiddle">'.$langs->trans("Categories").'</td><td>';
        print $form->showCategories($object->id, 'firepermit', 1);
        print "</td></tr>";
    }

	print '</table>';
	print '</div>';
	print '</div>';

	print dol_get_fiche_end();

	if ($object->id > 0) {
		// Buttons for actions
		print '<div class="tabsAction" >';
		$parameters = array();
		$reshook    = $hookmanager->executeHooks('addMoreActionsButtons', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
		if ($reshook < 0) setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');

		if (empty($reshook) && $permissiontoadd) {
			// Modify
			$displayButton = $onPhone ? '<i class="fas fa-edit fa-2x"></i>' : '<i class="fas fa-edit"></i>' . ' ' . $langs->trans('Modify');
			if ($object->status == $object::STATUS_DRAFT) {
				print '<a class="butAction" id="actionButtonEdit" href="' . dol_buildpath('/digiriskdolibarr/view/firepermit/firepermit_mobile_create.php', 1) . '?id=' . $object->id . '">' . $displayButton . '</a>';
			} else {
				print '<span class="butActionRefused classfortooltip" title="' . dol_escape_htmltag($langs->trans('PreventionPlanMustBeInProgress')) . '">' . $displayButton . '</span>';
			}

			// Validate
			$displayButton = $onPhone ? '<i class="fas fa-check fa-2x"></i>' : '<i class="fas fa-check"></i>' . ' ' . $langs->trans('Validate');
			if ($object->status == $object::STATUS_DRAFT) {
				print saturne_get_action_button('actionButtonPendingSignature', $displayButton, 'setPendingSignature', $_SERVER['PHP_SELF'] . '?id=' . $object->id);
			} else {
				print '<span class="butActionRefused classfortooltip" title="' . dol_escape_htmltag($langs->trans('PreventionPlanMustBeInProgressToValidate')) . '">' . $displayButton . '</span>';
			}

			// ReOpen
			$displayButton = $onPhone ? '<i class="fas fa-lock-open fa-2x"></i>' : '<i class="fas fa-lock-open"></i>' . ' ' . $langs->trans('ReOpenDoli');
			if ($object->status == $object::STATUS_VALIDATED) {
				print saturne_get_action_button('actionButtonInProgress', $displayButton, 'setInProgress', $_SERVER['PHP_SELF'] . '?id=' . $object->id);
			} else {
				print '<span class="butActionRefused classfortooltip" title="' . dol_escape_htmltag($langs->trans('PreventionPlanMustBeValidated')) . '">' . $displayButton . '</span>';
			}

			// Sign
			$displayButton = $onPhone ? '<i class="fas fa-signature fa-2x"></i>' : '<i class="fas fa-signature"></i>' . ' ' . $langs->trans('Sign');
			if ($object->status == $object::STATUS_VALIDATED && !$signatory->checkSignatoriesSignatures($object->id, $object->element)) {
				print '<a class="butAction" id="actionButtonSign" href="' . dol_buildpath('/saturne/view/saturne_attendants.php?id=' . $object->id . '&module_name=DigiriskDolibarr&object_type=' . $object->element . '&document_type=FirePermitDocument', 3) . '">' . $displayButton . '</a>';
			} else {
				print '<span class="butActionRefused classfortooltip" title="' . dol_escape_htmltag($langs->trans('ObjectMustBeValidatedToSign', ucfirst($langs->transnoentities('The' . ucfirst($object->element))))) . '">' . $displayButton . '</span>';
			}

			// Lock
			$displayButton = $onPhone ? '<i class="fas fa-lock fa-2x"></i>' : '<i class="fas fa-lock"></i>' . ' ' . $langs->trans('Lock');
			if ($object->status == $object::STATUS_VALIDATED && $signatory->checkSignatoriesSignatures($object->id, $object->element)) {
				print saturne_get_action_button('actionButtonLock', $displayButton, 'setLocked', $_SERVER['PHP_SELF'] . '?id=' . $object->id);
			} else {
				print '<span class="butActionRefused classfortooltip" title="' . dol_escape_htmltag($langs->trans('AllSignatoriesMustHaveSigned')) . '">' . $displayButton . '</span>';
			}

            // Send email
            $displayButton = $onPhone ? '<i class="fas fa-envelope fa-2x"></i>' : '<i class="fas fa-envelope"></i>' . ' ' . $langs->trans('SendMail') . ' ';
            if ($object->status == FirePermit::STATUS_LOCKED) {
                $fileParams = dol_most_recent_file($upload_dir . '/' . $object->element . 'document' . '/' . $object->ref);
                $file       = is_array($fileParams) ? $fileParams['fullname'] : '';
                if (!empty($file) && file_exists($file) && !strstr($fileParams['name'], 'specimen')) {
                    $forcebuilddoc = 0;
                } else {
                    $forcebuilddoc = 1;
                }
                print dolGetButtonAction($displayButton, '', 'default', $_SERVER['PHP_SELF'] . '?id=' . $object->id . '&action=presend&forcebuilddoc=' . $forcebuilddoc . '&mode=init#formmailbeforetitle');
            } else {
                print '<span class="butActionRefused classfortooltip" title="'.dol_escape_htmltag($langs->trans('ObjectMustBeLockedToSendEmail', ucfirst($langs->transnoentities('The' . ucfirst($object->element))))) . '">' . $displayButton . '</span>';
            }

			// Archive
			$displayButton = $onPhone ?  '<i class="fas fa-archive fa-2x"></i>' : '<i class="fas fa-archive"></i>' . ' ' . $langs->trans('Archive');
			if ($object->status == $object::STATUS_LOCKED && $object->countPendingRounds() > 0) {
				print '<span class="butActionRefused classfortooltip" title="' . dol_escape_htmltag($langs->trans('FireWatchArchiveBlocked')) . '">' . $displayButton . '</span>';
			} elseif ($object->status == $object::STATUS_LOCKED) {
				print '<a class="butAction" href="' . $_SERVER['PHP_SELF'] . '?id=' . $object->id . '&action=setArchived&token=' . newToken() . '">' . $displayButton . '</a>';
			} else {
				print '<span class="butActionRefused classfortooltip" title="' . dol_escape_htmltag($langs->trans('ObjectMustBeLockedToArchive', ucfirst($langs->transnoentities('The' . ucfirst($object->element))))) . '">' . $displayButton . '</span>';
			}

			// Clone
			$displayButton = $onPhone ? '<i class="fas fa-clone fa-2x"></i>' : '<i class="fas fa-clone"></i>' . ' ' . $langs->trans('ToClone');
			print saturne_get_action_button('actionButtonClone', $displayButton, 'clone', $_SERVER['PHP_SELF'] . '?id=' . $object->id);
		}
		print '</div>';


		// PREVENTIONPLAN LINES
		print '<div class="div-table-responsive-no-min" style="overflow-x: unset !important">';
		print load_fiche_titre($langs->trans("PreventionPlanRiskList"), '', '');
		print '<table id="tablelinespreventionplan" class="noborder noshadow" width="100%">';

		global $forceall, $forcetoshowtitlelines;

		if (empty($forceall)) $forceall = 0;

		// Define colspan for the button 'Add'
		$colspan = 3; // Columns: total ht + col edit + col delete

		// Linked prevention plan Lines
		$preventionplanlines = $preventionplanline->fetchAll('', '', 0, 0, ['fk_preventionplan' => $object->fk_preventionplan], 'AND');

		// The risks of a prevention plan no longer have a location: the column is left to the plans written before (#3524)
		$showPlanElement = $object->fk_preventionplan > 0 && is_array($preventionplanlines) && !empty(array_filter($preventionplanlines, function ($line) {
			return $line->fk_element > 0;
		}));

		print '<tr class="liste_titre">';
		print '<td><span>' . $langs->trans('Ref.') . '</span></td>';
		print $showPlanElement ? '<td>' . $langs->trans('GP/UT') . '</td>' : '';
		print '<td>' . $form->textwithpicto($langs->trans('ActionsDescription'), $langs->trans("ActionsDescriptionTooltip")) . '</td>';
		print '<td class="center">' . $form->textwithpicto($langs->trans('INRSRisk'), $langs->trans('INRSRiskTooltip')) . '</td>';
		print '<td>' . $form->textwithpicto($langs->trans('PreventionMethod'), $langs->trans('PreventionMethodTooltip')) . '</td>';
		print '<td class="center" colspan="' . $colspan . '">' . $langs->trans('ActionsPreventionPlanRisk') . '</td>';
		print '</tr>';

		if ($object->fk_preventionplan > 0) {
			if ( ! empty($preventionplanlines) && $preventionplanlines > 0) {
				print '<tr>';
				foreach ($preventionplanlines as $key => $item) {
					print '<tr>';
					print '<td>';
					print $item->ref;
					print '</td>';

					if ($showPlanElement) {
						print '<td>';
						// Without a location the element read before would be shown
						print $item->fk_element > 0 && $digiriskelement->fetch($item->fk_element) > 0 ? $digiriskelement->getNomUrl(1, 'blank', 0, '', -1, 1) : '';
						print '</td>';
					}

					print '<td>';
					print $item->description;
					print '</td>';

					print '<td class="center">'; ?>
					<div class="table-cell table-50 cell-risk" data-title="Risque">
						<div class="wpeo-dropdown dropdown-large category-danger padding wpeo-tooltip-event"
							 aria-label="<?php echo $risk->getDangerCategoryTooltip($item) ?>">
							<img class="danger-category-pic hover"
								 src="<?php echo dol_buildpath('/digiriskdolibarr/img/categorieDangers/' . $risk->getDangerCategory($item) . '.png', 1); ?>"
								 alt=""/>
						</div>
					</div>
					<?php
					print '</td>';

					print '<td>';
					print $item->prevention_method;
					print '</td>';


					print '<td class="center">';
					print '-';
					print '</td>';

//					if (is_object($objectLine)) {
//						print $objectLine->showOptionals($extrafields, 'edit', array('style' => $bcnd[$var], 'colspan' => $coldisplay), '', '', 1);
//					}
					print '</tr>';
				}
				print '</tr>';
			} else {
				print '<tr>';
				print '<td>';
				print $langs->trans('NoPreventionPlanRisk');
				print '</td>';
				print '<td></td>';
				print '<td></td>';
				print '<td></td>';
				print '<td></td>';
				print '</tr>';
			}
		} else {
			print '<tr>';
			print '<td>';
			print $langs->trans('NoPreventionPlanLinked');
			print '</td>';
			print '<td></td>';
			print '<td></td>';
			print '<td></td>';
			print '<td></td>';
			print '</tr>';
		}

		print '</table></div>';

		// FIREPERMIT LINES
		print '<div class="div-table-responsive-no-min" style="overflow-x: unset !important">';
		print load_fiche_titre($langs->trans("FirePermitRiskList"), '', '');
		print '<table id="tablelines" class="noborder noshadow" width="100%">';

		global $forceall, $forcetoshowtitlelines;

		if (empty($forceall)) $forceall = 0;

		// Define colspan for the button 'Add'
		$colspan = 3; // Columns: total ht + col edit + col delete

		// Fire permit Lines
		$firepermitlines = $objectLine->fetchAll('', '', 0, 0, ['fk_firepermit' => $object->id], 'AND');

		print '<tr class="liste_titre">';
		print '<td><span>' . $langs->trans('Ref.') . '</span></td>';
		print '<td>' . $langs->trans('GP/UT') . '</td>';
		print '<td>' . $form->textwithpicto($langs->trans('ActionsDescription'), $langs->trans("ActionsDescriptionTooltip")) . '</td>';
		print '<td class="center">' . $form->textwithpicto($langs->trans('INRSRisk'), $langs->trans('INRSRiskTooltip')) . '</td>';
		print '<td>' . $form->textwithpicto($langs->trans('UsedEquipment'), $langs->trans('UsedMaterialTooltip')) . '</td>';
		print '<td class="center" colspan="' . $colspan . '">' . $langs->trans('ActionsFirePermitRisk') . '</td>';
		print '</tr>';

		if ( ! empty($firepermitlines) && $firepermitlines > 0) {
			foreach ($firepermitlines as $key => $item) {
				if ($action == 'editline' && $lineid == $key) {
					print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '">';
					print '<input type="hidden" name="token" value="' . newToken() . '">';
					print '<input type="hidden" name="action" value="updateLine">';
					print '<input type="hidden" name="backtopage" value="' . $backtopage . '">';
					print '<input type="hidden" name="lineid" value="' . $item->id . '">';
					print '<input type="hidden" name="parent_id" value="' . $object->id . '">';

					print '<tr>';
					print '<td>';
					print $item->ref;
					print '</td>';

					print '<td class="bordertop nobottom linecollocation">';
					print $digiriskelementtmp->selectDigiriskElementList($item->fk_element, 'fk_element', ['customsql' => ' t.rowid NOT IN (' . implode(',', $deletedElements) . ')'], 0, 0,[], 0, 0, 'minwidth200 maxwidth300', 0, false, 1);
					print '</td>';

					print '<td>';
					print '<textarea name="actionsdescription" class="minwidth150" cols="50" rows="' . ROWS_2 . '">' . $item->description . '</textarea>' . "\n";
					print '</td>';

					print '<td  class="center">'; ?>
					<div class="wpeo-dropdown dropdown-large dropdown-grid category-danger padding">
						<div class="dropdown-toggle dropdown-add-button button-cotation">
							<input class="input-hidden-danger" type="hidden" name="risk_category_id"
								   value="<?php echo $item->category ?>"/>
							<div class="wpeo-dropdown dropdown-large category-danger padding wpeo-tooltip-event"
								 aria-label="<?php echo $risk->getFirePermitDangerCategoryName($item) ?>">
								<img class="danger-category-pic hover"
									 src="<?php echo dol_buildpath('/digiriskdolibarr/img/typeDeTravaux/' . $risk->getFirePermitDangerCategory($item) . '.png', 1); ?>"/>
							</div>
						</div>

						<ul class="saturne-dropdown-content wpeo-gridlayout grid-5 grid-gap-0">
							<?php
							$dangerCategories = $risk->getFirePermitDangerCategories();
							if ( ! empty($dangerCategories)) :
								foreach ($dangerCategories as $dangerCategory) : ?>
									<li class="item dropdown-item wpeo-tooltip-event"
										data-is-preset="<?php echo ''; ?>"
										data-id="<?php echo $dangerCategory['position'] ?>"
										aria-label="<?php echo $dangerCategory['name'] ?>">
										<img
											src="<?php echo dol_buildpath('/digiriskdolibarr/img/typeDeTravaux/' . $dangerCategory['thumbnail_name'] . '.png', 1) ?>"
											class="attachment-thumbail size-thumbnail photo photowithmargin" alt="">
									</li>
								<?php endforeach;
							endif; ?>
						</ul>
					</div>
					<?php
					print '</td>';

					print '<td>';
					print '<textarea name="used_equipment" class="minwidth150" cols="50" rows="' . ROWS_2 . '">' . $item->used_equipment . '</textarea>' . "\n";
					print '</td>';

					print '<td class="center" colspan="' . $colspan . '">';
					print '<input type="submit" class="button" value="' . $langs->trans('Save') . '" name="updateLine" id="updateLine">';
					print ' &nbsp; <input type="submit" id ="cancelLine" class="button" name="cancelLine" value="' . $langs->trans("Cancel") . '">';
					print '</td>';
					print '</tr>';

//					if (is_object($objectLine)) {
//						print $objectLine->showOptionals($extrafields, 'edit', array('style' => $bcnd[$var], 'colspan' => $coldisplay), '', '', 1);
//					}
					print '</form>';
				} else {
					print '<td>';
					print $item->ref;
					print '</td>';

					print '<td>';
					$digiriskelement->fetch($item->fk_element);
					print $digiriskelement->getNomUrl(1, 'blank', 0, '', -1, 1);
					print '</td>';

					print '<td>';
					print $item->description;
					print '</td>';

					print '<td class="center">'; ?>
					<div class="table-cell table-50 cell-risk" data-title="Risque">
						<div class="wpeo-dropdown dropdown-large category-danger padding wpeo-tooltip-event"
							 aria-label="<?php echo $risk->getFirePermitDangerCategoryName($item) ?>">
							<img class="danger-category-pic hover"
								 src="<?php echo dol_buildpath('/digiriskdolibarr/img/typeDeTravaux/' . $risk->getFirePermitDangerCategory($item) . '.png', 1); ?>"
								 alt=""/>
						</div>
					</div>
					<?php
					print '</td>';

					print '<td>';
					print $item->used_equipment;
					print '</td>';


					//Actions buttons
					if ($object->status == 1) {
						print '<td class="center">';
						print '<a href="' . $_SERVER["PHP_SELF"] . '?id=' . $id . '&action=editline&token=' . newToken() . '&lineid=' . $item->id . '" style="padding-right: 20px"><i class="fas fa-pencil-alt" style="color: #666"></i></a>';
						print '<a href="' . $_SERVER["PHP_SELF"] . '?id=' . $id . '&action=deleteline&lineid=' . $item->id . '&token=' . newToken() . '">';
						print img_delete();
						print '</a>';
						print '</td>';
					} else {
						print '<td class="center">';
						print '-';
						print '</td>';
					}

//					if (is_object($objectLine)) {
//						print $objectLine->showOptionals($extrafields, 'edit', array('style' => $bcnd[$var], 'colspan' => $coldisplay), '', '', 1);
//					}
					print '</tr>';
				}
			}
			print '</tr>';
		}
		if ($object->status == 1 && $permissiontoadd) {
			print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '">';
			print '<input type="hidden" name="token" value="' . newToken() . '">';
			print '<input type="hidden" name="action" value="addLine">';
			print '<input type="hidden" name="backtopage" value="' . $backtopage . '">';
			print '<input type="hidden" name="parent_id" value="' . $object->id . '">';

			print '<tr>';
			print '<td>';
			print $refFirePermitDetMod->getNextValue($objectLine);
			print '</td>';
			print '<td>';
			print $digiriskelementtmp->selectDigiriskElementList('', 'fk_element', ['customsql' => ' t.rowid NOT IN (' . implode(',', $deletedElements) . ')'], 0, 0, array(), 0, 0, 'minwidth200 maxwidth300', 0, false, 1);
			print '</td>';

			print '<td>';
			print '<textarea name="actionsdescription" class="minwidth150" cols="50" rows="' . ROWS_2 . '">' . ('') . '</textarea>' . "\n";
			print '</td>';

			print '<td class="center">'; ?>
			<div class="wpeo-dropdown dropdown-large dropdown-grid category-danger padding">
				<input class="input-hidden-danger" type="hidden" name="risk_category_id" value="undefined"/>
				<div class="dropdown-toggle dropdown-add-button button-cotation">
				<span class="wpeo-button button-square-50 button-grey"><i
						class="fas fa-exclamation-triangle button-icon"></i><i
						class="fas fa-plus-circle button-add"></i></span>
					<img class="danger-category-pic wpeo-tooltip-event hidden" src="" aria-label=""/>
				</div>
				<ul class="saturne-dropdown-content wpeo-gridlayout grid-5 grid-gap-0">
					<?php
					$dangerCategories = $risk->getFirePermitDangerCategories();
					if ( ! empty($dangerCategories)) :
						foreach ($dangerCategories as $dangerCategory) : ?>
							<li class="item dropdown-item wpeo-tooltip-event" data-is-preset="<?php echo ''; ?>"
								data-id="<?php echo $dangerCategory['position'] ?>"
								aria-label="<?php echo $dangerCategory['name'] ?>">
								<img
									src="<?php echo dol_buildpath('/digiriskdolibarr/img/typeDeTravaux/' . $dangerCategory['thumbnail_name'] . '.png', 1) ?>"
									class="attachment-thumbail size-thumbnail photo photowithmargin" alt="">
							</li>
						<?php endforeach;
					endif; ?>
				</ul>
			</div>
			<?php
			print '</td>';

			print '<td>';
			print '<textarea name="used_equipment" class="minwidth150" cols="50" rows="' . ROWS_2 . '">' . ('') . '</textarea>' . "\n";
			print '</td>';

			print '<td class="center" colspan="' . $colspan . '">';
			print '<input type="submit" class="button" value="' . $langs->trans('Add') . '" name="addline" id="addline">';
			print '</td>';
			print '</tr>';

			if (is_object($objectLine)) {
				//              print $objectLine->showOptionals($extrafields, 'edit', array('style' => $bcnd[$var], 'colspan' => $coldisplay), '', '', 1);
			}
			print '</form>';
		}
		print '</table>';
		print '</div>';
	}

	// Protections (EPI) and required certifications captured from the mobile quick-creation interface
	require __DIR__ . '/../../core/tpl/digiriskdolibarr_mobile_protections_view.tpl.php';

	// Surveillance after the hot work: end of the work, safety watcher and rounds
	if ($object->id > 0) {
		$fireWatchRound     = new FirePermitRound($db);
		$fireWatchRounds    = $fireWatchRound->fetchFromFirePermit($object->id);
		$fireWatchDelays    = digiriskFirePermitGetRoundDelays();
		$fireWatchNow       = dol_now();
		// The public interface only opens signed permits: no link to hand out before that
		$fireWatchPublicUrl = ($object->status == FirePermit::STATUS_LOCKED) ? digiriskFirePermitRoundsPublicUrl($object->id) : '';
		$fireWatchQrCode    = digiriskGetQrCodeImage($fireWatchPublicUrl, $langs->transnoentities('FireWatchPublicLink'));
		$fireWatchPhotos    = [];
		foreach ($fireWatchRounds as $fireWatchRound) {
			$fireWatchPhotos[$fireWatchRound->id] = digiriskFirePermitGetRoundPhotos($object, $fireWatchRound);
		}

		require __DIR__ . '/../../core/tpl/firepermit/firepermit_rounds_view.tpl.php';
	}

	// Document Generation -- Génération des documents
	$includedocgeneration = 1;
	if ($includedocgeneration) {
		print '<div class="fichecenter"><div class="firepermitDocument fichehalfleft">';

		$objref    = dol_sanitizeFileName($object->ref);
		$dirFiles = $document->element . '/' . $objref;
		$filedir   = $upload_dir . '/' . $dirFiles;
		$urlsource = $_SERVER["PHP_SELF"] . '?id=' . $id;

		$modulepart   = 'digiriskdolibarr:FirePermitDocument';
		$defaultmodel = $conf->global->DIGIRISKDOLIBARR_FIREPERMITDOCUMENT_DEFAULT_MODEL;
		$title        = $langs->trans('FirePermitDocument');

		if ($permissiontoadd || $permissiontoread) {
			$genallowed = 1;
		}

		$filelist = dol_dir_list($filedir, 'files');
		if (!empty($filelist) && is_array($filelist)) {
			foreach ($filelist as $file) {
				if (preg_match('/sign/', $file['name'])) {
					$filesigned = 1;
				}
			}
		}

		print saturne_show_documents($modulepart, $dirFiles, $filedir, $urlsource, $genallowed, 0, $defaultmodel, 1, 0, 0, 0, '', $title, '', $langs->defaultlang, '', $object);
	}

	if ($permissiontoadd) {
		print '</div><div class="fichehalfright">';
	} else {
		print '</div><div class="">';
	}

    $moreHtmlCenter = dolGetButtonTitle($langs->trans('SeeAll'), '', 'fa fa-bars imgforviewmode', dol_buildpath('/saturne/view/saturne_agenda.php', 1) . '?id=' . $object->id . '&module_name=DigiriskDolibarr&object_type=' . $object->element);

    // List of actions on element
    require_once DOL_DOCUMENT_ROOT . '/core/class/html.formactions.class.php';
    $formActions = new FormActions($db);
    $formActions->showactions($object, $object->element . '@' . $object->module, 0, 1, '', 10, '', $moreHtmlCenter);

	print '</div></div></div>';

	// Presend form
	$labourInspector   = $digiriskresources->fetchSingleResourceFromObject('LabourInspector', $object);
	$labourInspectorId = $labourInspector !== null ? $labourInspector->id : 0;
	if ($labourInspectorId > 0) {
		$thirdparty->fetch($labourInspectorId);
		$object->thirdparty = $thirdparty;
	}

	$modelmail    = 'firepermit';
	$defaulttopic = 'Information';
	$diroutput    = $conf->digiriskdolibarr->multidir_output[$conf->entity] . '/' . $object->element . 'document';
	$ref          = $object->ref . '/';
	$trackid      = 'firepermit' . $object->id;

    // Select mail models is same action as presend
    if (GETPOST('modelselected', 'alpha')) {
        $action = 'presend';
    }
    // Presend form
    if ($action == 'presend') {
        $langs->load('mails');

        $object->fetch_projet();
        if (!in_array($object->element, ['societe', 'user', 'member'])) {
            include_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';

            $ref        = dol_sanitizeFileName($object->ref);
            $fileparams = dol_most_recent_file($diroutput . '/' . $ref, preg_quote($ref, '/') . '[^\-]+');
            // No document generated yet: nothing to attach
            $file       = is_array($fileparams) ? $fileparams['fullname'] : '';
        }

        // Define output language
        $outputlangs = $langs;
        $newlang     = '';
        if (getDolGlobalInt('MAIN_MULTILANGS') && empty($newlang) && ! empty($_REQUEST['lang_id'])) {
            $newlang = $_REQUEST['lang_id'];
        }
        // The third party is the labour inspector's, absent while none is set
        if (getDolGlobalInt('MAIN_MULTILANGS') && empty($newlang) && is_object($object->thirdparty)) {
            $newlang = $object->thirdparty->default_lang;
        }

        if (!empty($newlang)) {
            $outputlangs = new Translate('', $conf);
            $outputlangs->setDefaultLang($newlang);
            // Load traductions files required by page
            $outputlangs->loadLangs(['digiriskdolibarr']);
        }

        $topicmail = '';
        if (empty($object->ref_client)) {
            $topicmail = $outputlangs->trans($defaulttopic, '__REF__');
        } else {
            $topicmail = $outputlangs->trans($defaulttopic, '__REF__ (__REFCLIENT__)');
        }

        print load_fiche_titre($langs->trans('SendMail'), '', $object->picto, '', 'formmailbeforetitle');

        print dol_get_fiche_head('');

        // Create form for email
        include_once DOL_DOCUMENT_ROOT . '/core/class/html.formmail.class.php';
        $formmail     = new FormMail($db);
        $masterWorker = $signatory->fetchSignatory('MasterWorker', $object->id, 'firepermit');
        $masterWorker = array_shift($masterWorker);

        $formmail->param['langsmodels'] = (empty($newlang) ? $langs->defaultlang : $newlang);
        $formmail->fromtype             = (GETPOST('fromtype') ? GETPOST('fromtype') : (!empty($conf->global->MAIN_MAIL_DEFAULT_FROMTYPE) ? $conf->global->MAIN_MAIL_DEFAULT_FROMTYPE : 'user'));
        $formmail->fromid               = $masterWorker->id;
        $formmail->trackid              = $trackid;
        $formmail->fromname             = $masterWorker->firstname . ' ' . $masterWorker->lastname;
        $formmail->frommail             = $masterWorker->email;
        $formmail->fromalsorobot        = 1;
        $formmail->withfrom             = 1;

        // Fill list of recipient with email inside <>.
        $liste = [];

        $labourInspectorContact = $digiriskresources->fetchSingleResourceFromObject('LabourInspectorAssigned', $object);

        if (!empty($conf->global->MAIN_MAIL_ENABLED_USER_DEST_SELECT)) {
            $listeuser = [];
            $fuserdest = new User($db);

            $result = $fuserdest->fetchAll('ASC', 't.lastname', 0, 0, ['customsql' => 't.statut=1 AND t.employee=1 AND t.email IS NOT NULL AND t.email<>\'\''], 'AND', true);
            if ($result > 0 && is_array($fuserdest->users) && count($fuserdest->users) > 0) {
                foreach ($fuserdest->users as $uuserdest) {
                    $listeuser[$uuserdest->id] = $uuserdest->user_get_property($uuserdest->id, 'email');
                }
            } elseif ($result < 0) {
                setEventMessages(null, $fuserdest->errors, 'errors');
            }
            if (count($listeuser) > 0) {
                $formmail->withtouser   = $listeuser;
                $formmail->withtoccuser = $listeuser;
            }
        }

        $liste = digirisk_signatory_mail_recipients($signatory, (int) $object->id, 'firepermit');

        if (is_object($labourInspectorContact) && !empty($labourInspectorContact->id) && !array_key_exists($labourInspectorContact->id, $liste)) {
            $liste[$labourInspectorContact->id] = $labourInspectorContact->firstname . ' ' . $labourInspectorContact->lastname . (!empty($labourInspectorContact->email) ? ' <' . $labourInspectorContact->email . '>' : '');
        }

        $formmail->withto              = $liste;
        $formmail->withtofree          = (GETPOSTISSET('sendto') ? (GETPOST('sendto', 'alphawithlgt') ? GETPOST('sendto', 'alphawithlgt') : '1') : '1');
        $formmail->withtocc            = $liste;
        $formmail->withtoccc           = getDolGlobalString('MAIN_EMAIL_USECCC');
        $formmail->withtopic           = $topicmail;
        $formmail->withfile            = 2;
        $formmail->withbody            = 1;
        $formmail->withdeliveryreceipt = 1;
        $formmail->withcancel          = 1;

        //$arrayoffamiliestoexclude=array('system', 'mycompany', 'object', 'objectamount', 'date', 'user', ...);
        if (!isset($arrayoffamiliestoexclude)) {
            $arrayoffamiliestoexclude = null;
        }

        // Make substitution in email content
        $substitutionarray                       = getCommonSubstitutionArray($outputlangs, 0, $arrayoffamiliestoexclude, $object);
        $substitutionarray['__CHECK_READ__']     = (is_object($object) && is_object($object->thirdparty)) ? '<img src="' . DOL_MAIN_URL_ROOT . '/public/emailing/mailing-read.php?tag=' . $object->thirdparty->tag . '&securitykey=' . urlencode($conf->global->MAILING_EMAIL_UNSUBSCRIBE_KEY) . '" width="1" height="1" style="width:1px;height:1px" border="0"/>' : '';
        $substitutionarray['__PERSONALIZED__']   = ''; // deprecated
        $substitutionarray['__CONTACTCIVNAME__'] = '';
        $parameters                              = [
            'mode' => 'formemail'
        ];
        complete_substitutions_array($substitutionarray, $outputlangs, $object, $parameters);

        // Find the good contact address
        $tmpobject = $object;

        $contactarr = [];
        $contactarr = $tmpobject->liste_contact(-1, 'external');

        if (is_array($contactarr) && count($contactarr) > 0) {
            require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';
            $contactstatic = new Contact($db);

            foreach ($contactarr as $contact) {
                $contactstatic->fetch($contact['id']);
                $substitutionarray['__CONTACT_NAME_' . $contact['code'] . '__'] = $contactstatic->getFullName($outputlangs, 1);
            }
        }

        // Array of substitutions
        $formmail->substit = $substitutionarray;

        // Array of other parameters
        $formmail->param['action']    = 'send';
        $formmail->param['models']    = $modelmail;
        $formmail->param['models_id'] = GETPOST('modelmailselected', 'int');
        $formmail->param['id']        = $object->id;
        $formmail->param['returnurl'] = $_SERVER["PHP_SELF"] . '?id=' . $object->id;
        $formmail->param['fileinit']  = [$file];

        // Show form
        print $formmail->get_form();

        print dol_get_fiche_end();
    }
}

// End of page
llxFooter();
$db->close();
