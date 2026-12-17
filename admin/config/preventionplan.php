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
 * \file    admin/config/preventionplan.php
 * \ingroup digiriskdolibarr
 * \brief   Digiriskdolibarr preventionplan page.
 */

// Load DigiriskDolibarr environment
if (file_exists('../digiriskdolibarr.main.inc.php')) {
	require_once __DIR__ . '/../digiriskdolibarr.main.inc.php';
} elseif (file_exists('../../digiriskdolibarr.main.inc.php')) {
	require_once __DIR__ . '/../../digiriskdolibarr.main.inc.php';
} else {
	die('Include of digiriskdolibarr main fails');
}

global $conf, $db, $langs, $user;

// Libraries
require_once DOL_DOCUMENT_ROOT . "/core/class/html.formprojet.class.php";
require_once DOL_DOCUMENT_ROOT . "/core/class/doleditor.class.php";
require_once DOL_DOCUMENT_ROOT . "/core/lib/admin.lib.php";

require_once __DIR__ . '/../../lib/digiriskdolibarr.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_function.lib.php';
require_once __DIR__ . '/../../class/preventionplan.class.php';
require_once __DIR__ . '/../../class/digiriskresources.class.php';

// Translations
saturne_load_langs(["admin", "companies"]);


// Parameters
$action     = GETPOST('action', 'alpha');
$backtopage = GETPOST('backtopage', 'alpha');

$error = 0;

// Initialize technical objects
$usertmp = new User($db);
$object  = new PreventionPlan($db);

// Initialize view objects
if (isModEnabled('project')) {
	$formproject = new FormProjets($db);
}
$form = new Form($db);

// Security check - Protection if external user
$permissiontoread  = $user->hasRight('digiriskdolibarr', 'adminpage', 'read');
$permissiontowrite = saturne_check_admin_write_access();
saturne_check_access($permissiontoread);

/*
 * Actions
 */

$action = digiriskdolibarr_check_admin_write_action($action, $permissiontowrite);

if (($action == 'update' && ! GETPOST("cancel", 'alpha')) || ($action == 'updateedit')) {
	$PPRProject = GETPOST('PPRProject', 'none');
	$PPRProject = preg_split('/_/', $PPRProject);

	dolibarr_set_const($db, "DIGIRISKDOLIBARR_PREVENTIONPLAN_PROJECT", $PPRProject[0], 'integer', 0, '', $conf->entity);

	if ($action != 'updateedit' && ! $error) {
		header("Location: " . $_SERVER["PHP_SELF"]);
		exit;
	}
}

// Actions set_mod, update_mask
require_once dol_buildpath('/saturne/core/tpl/actions/admin_conf_actions.tpl.php');

if ($action == 'setMaitreOeuvre') {
	$masterWorkerId = GETPOST('maitre_oeuvre');

	if ( ! $error) {
		$constForVal = 'DIGIRISKDOLIBARR_' . strtoupper($object->element) . "_MAITRE_OEUVRE";
		dolibarr_set_const($db, $constForVal, $masterWorkerId, 'integer', 0, '', $conf->entity);

		// Labour inspector suggested on new plans: the security setup page edits the same resources
		if ($permissiontowrite && GETPOSTISSET('labourinspector_socid')) {
			$resources                 = new DigiriskResources($db);
			$labourInspectorId         = GETPOSTINT('labourinspector_socid');
			$labourInspectorContactIds = array_filter(array_map('intval', GETPOST('labourinspector_contactid', 'array')));
			$resources->setDigiriskResources($db, $user->id, 'LabourInspectorSociety', 'societe', [$labourInspectorId > 0 ? $labourInspectorId : 0], $conf->entity);
			$resources->setDigiriskResources($db, $user->id, 'LabourInspectorContact', 'socpeople', $labourInspectorContactIds, $conf->entity);
		}

		setEventMessages($langs->trans("SetupSaved"), null, 'mesgs');
	}
}

// Images of the document parts, sent by the Saturne media blocks
if ($permissiontowrite) {
	digiriskPreventionPlanDocumentImagesActions($action);
}

// What the parts of the document print from the setup: emergency numbers and texts
if ($action == 'setDocumentContent' && $permissiontowrite && !GETPOST('cancel', 'alpha')) {
	$resources = new DigiriskResources($db);
	$allLinks  = $resources->fetchDigiriskResources();

	// The security setup page edits the same resources, with the same rules: an emergency number
	// left empty keeps the current one
	foreach (digiriskPreventionPlanEmergencyResources() as $resourceRef => $resource) {
		$resourceId = GETPOSTINT($resource['field']) > 0 ? GETPOSTINT($resource['field']) : (int) ($allLinks[$resourceRef]->id[0] ?? 0);
		if ($resourceId > 0) {
			$resources->setDigiriskResources($db, $user->id, $resourceRef, 'societe', [$resourceId], $conf->entity);
		}
	}

	foreach (digiriskPreventionPlanDocumentTexts() as $text) {
		dolibarr_set_const($db, $text['const'], GETPOST($text['field'], 'restricthtml'), 'chaine', 0, '', $conf->entity);
	}

	setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
	// Back on the section that was just saved
	header('Location: ' . $_SERVER['PHP_SELF'] . '#document-content');
	exit;
}

if ($action == 'setMobileDefaults' && !GETPOST('cancel', 'alpha')) {
	$defaultDuration = GETPOSTINT('DIGIRISKDOLIBARR_PREVENTIONPLAN_DEFAULT_DURATION');
	if ($defaultDuration < 1) {
		$defaultDuration = 30;
	}
	if ($defaultDuration > 365) {
		$defaultDuration = 365;
	}
	dolibarr_set_const($db, 'DIGIRISKDOLIBARR_PREVENTIONPLAN_DEFAULT_DURATION', $defaultDuration, 'integer', 0, '', $conf->entity);

	$defaultStartToday = GETPOSTINT('DIGIRISKDOLIBARR_PREVENTIONPLAN_DEFAULT_DATE_START_TODAY');
	dolibarr_set_const($db, 'DIGIRISKDOLIBARR_PREVENTIONPLAN_DEFAULT_DATE_START_TODAY', $defaultStartToday ? 1 : 0, 'integer', 0, '', $conf->entity);

	$defaultEmailAutoSend = GETPOSTINT('DIGIRISKDOLIBARR_PREVENTIONPLAN_EMAIL_AUTO_SEND');
	dolibarr_set_const($db, 'DIGIRISKDOLIBARR_PREVENTIONPLAN_EMAIL_AUTO_SEND', $defaultEmailAutoSend ? 1 : 0, 'integer', 0, '', $conf->entity);

	$emailTemplateExt = GETPOSTINT('DIGIRISKDOLIBARR_PREVENTIONPLAN_EMAIL_TEMPLATE_EXT');
	dolibarr_set_const($db, 'DIGIRISKDOLIBARR_PREVENTIONPLAN_EMAIL_TEMPLATE_EXT', $emailTemplateExt, 'integer', 0, '', $conf->entity);

	$emailTemplateInt = GETPOSTINT('DIGIRISKDOLIBARR_PREVENTIONPLAN_EMAIL_TEMPLATE_INT');
	dolibarr_set_const($db, 'DIGIRISKDOLIBARR_PREVENTIONPLAN_EMAIL_TEMPLATE_INT', $emailTemplateInt, 'integer', 0, '', $conf->entity);

	setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
	if (!$error) {
		header('Location: ' . $_SERVER['PHP_SELF']);
		exit;
	}
}

// Phone and email of the public spread shared one switch: each new switch starts from its value, so that
// it shows what the page already displays. The spread page falls back on it the same way until then
foreach (['DIGIRISKDOLIBARR_SPREAD_SHOW_SIGNATORY_PHONE', 'DIGIRISKDOLIBARR_SPREAD_SHOW_SIGNATORY_EMAIL'] as $contactConst) {
    if ($permissiontowrite && getDolGlobalString($contactConst) === '' && getDolGlobalString('DIGIRISKDOLIBARR_SPREAD_SHOW_SIGNATORY_CONTACT') !== '') {
        dolibarr_set_const($db, $contactConst, getDolGlobalInt('DIGIRISKDOLIBARR_SPREAD_SHOW_SIGNATORY_CONTACT'), 'integer', 0, '', $conf->entity);
    }
}


/*
 * View
 */

$title    = $langs->trans("ModuleSetup", $moduleName);
$helpUrl = 'FR:Module_Digirisk';

saturne_header(0,'', $title, $helpUrl);

// Subheader
$linkback = '<a href="' . ($backtopage ?: DOL_URL_ROOT . '/admin/modules.php?restore_lastsearch_values=1') . '">' . $langs->trans("BackToModuleList") . '</a>';

print load_fiche_titre($title, $linkback, 'title_setup');

// Configuration header
$head = digiriskdolibarr_admin_prepare_head();
print saturne_get_tabs_head($head, 'preventionplan', $title, "digiriskdolibarr_color@digiriskdolibarr");

require_once dol_buildpath('/saturne/core/tpl/admin/admin_write_access_notice.tpl.php');

print load_fiche_titre('<i class="fas fa-info"></i> ' . $langs->trans("PreventionPlanManagement"), '', '');
print '<hr>';
print load_fiche_titre($langs->trans("LinkedProject"), '', '');

// Project
if (isModEnabled('project')) {
	print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '" name="social_form">';
	print '<input type="hidden" name="token" value="' . newToken() . '">';
	print '<input type="hidden" name="action" value="update">';
	print '<table class="noborder centpercent editmode">';
	print '<tr class="liste_titre">';
	print '<td>' . $langs->trans("Name") . '</td>';
	print '<td>' . $langs->trans("SelectProject") . '</td>';
	print '<td>' . $langs->trans("Action") . '</td>';
	print '</tr>';

	$langs->load("projects");
	print '<tr class="oddeven"><td><label for="PPRProject">' . $langs->trans("PPRProject") . '</label></td><td>';
	$formproject->select_projects(-1,  $conf->global->DIGIRISKDOLIBARR_PREVENTIONPLAN_PROJECT, 'PPRProject', 0, 0, 0, 0, 0, 0, 0, '', 0, 0, 'maxwidth500');
	print ' <a href="' . DOL_URL_ROOT . '/projet/card.php?&action=create&status=1&backtopage=' . urlencode($_SERVER["PHP_SELF"] . '?action=create') . '"><span class="fa fa-plus-circle valignmiddle" title="' . $langs->trans("AddProject") . '"></span></a>';
	print '<td><input type="submit" class="button" name="save" value="' . $langs->trans("Save") . '">';
	print '</td></tr>';

	print '</table>';
	print '</form>';
}

$objectModSubdir = 'digiriskelement';

require dol_buildpath('/saturne/core/tpl/admin/object/object_numbering_module_view.tpl.php');

$object = new PreventionPlanLine($db);

require dol_buildpath('/saturne/core/tpl/admin/object/object_numbering_module_view.tpl.php');

print load_fiche_titre($langs->trans("PreventionPlanData"), '', '');

print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '" name="prevention_plan_data">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="setMaitreOeuvre">';
print '<table class="noborder centpercent editmode">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans("Name") . '</td>';
print '<td>' . $langs->trans("Description") . '</td>';
print '<td>' . $langs->trans("Value") . '</td>';
print '<td>' . $langs->trans("Action") . '</td>';
print '</tr>';

print '<tr class="oddeven"><td><label for="MasterWorker">' . $langs->trans("MasterWorker") . '</label></td>';
print '<td>' . $langs->trans("MasterWorkerDescription") . '</td>';
$userlist = $form->select_dolusers(( ! empty($conf->global->DIGIRISKDOLIBARR_PREVENTIONPLAN_MAITRE_OEUVRE) ? $conf->global->DIGIRISKDOLIBARR_PREVENTIONPLAN_MAITRE_OEUVRE : $user->id), '', 0, null, 0, '', '', $conf->entity, 0, 0, '(u.statut:=:1)', 0, '', 'minwidth300', 0, 1);
print '<td>';
print $form->selectarray('maitre_oeuvre', $userlist, ( ! empty($conf->global->DIGIRISKDOLIBARR_PREVENTIONPLAN_MAITRE_OEUVRE) ? $conf->global->DIGIRISKDOLIBARR_PREVENTIONPLAN_MAITRE_OEUVRE : $user->id), $langs->trans('SelectUser'), null, null, null, "40%", 0, 0, '', 'minwidth300', 1);
print ' <a href="' . DOL_URL_ROOT . '/user/card.php?action=create&backtopage=' . urlencode($_SERVER["PHP_SELF"] . '?action=create') . '" target="_blank"><span class="fa fa-plus-circle valignmiddle paddingleft" title="' . $langs->trans("AddUser") . '"></span></a>';
print '</td>';
print '<td><input type="submit" class="button" name="save" value="' . $langs->trans("Save") . '">';
print '</td></tr>';

// Labour inspector suggested on new plans, shared with the security setup page and the legal display
$resources                 = new DigiriskResources($db);
$allLinks                  = $resources->fetchDigiriskResources();
$labourInspectorId         = (int) ($allLinks['LabourInspectorSociety']->id[0] ?? 0);
$labourInspectorContactIds = array_filter(array_map('intval', (array) ($allLinks['LabourInspectorContact']->id ?? [])));
$labourInspectorEvents     = [['method' => 'getContacts', 'url' => dol_buildpath('/core/ajax/contacts.php?showempty=1', 1), 'htmlname' => 'labourinspector_contactid', 'params' => ['add-customer-contact' => 'disabled']]];

print '<tr class="oddeven"><td class="tdtop"><label for="labourinspector_socid">' . $langs->trans('LabourInspector') . '</label></td>';
print '<td class="tdtop">' . $langs->trans('PreventionPlanDefaultLabourInspectorDescription') . '</td>';
print '<td>';
print $form->select_company($labourInspectorId ?: '', 'labourinspector_socid', '', 'SelectThirdParty', 1, 0, $labourInspectorEvents, 0, 'minwidth300');
print ' <a href="' . DOL_URL_ROOT . '/societe/card.php?action=create&backtopage=' . urlencode($_SERVER['PHP_SELF']) . '" target="_blank"><span class="fa fa-plus-circle valignmiddle paddingleft" title="' . $langs->trans('AddThirdParty') . '"></span></a>';
print '<div class="paddingtop">' . $form->selectcontacts($labourInspectorId > 0 ? $labourInspectorId : -1, array_map('strval', $labourInspectorContactIds), 'labourinspector_contactid', 0, '', '', 0, 'quatrevingtpercent', 0, 0, 0, [], '', 'labourinspector_contactid', true) . '</div>';
print '</td>';
print '<td class="tdtop"><input type="submit" class="button" name="save" value="' . $langs->trans('Save') . '"></td>';
print '</tr>';

print '</table>';
print '</form>';

// --- Document content: for each part of the PDF, the text it prints and the images added to it ---
$societe       = new Societe($db);
$documentTexts = digiriskPreventionPlanDocumentTexts();

$emergencyNumbers = [];
foreach (digiriskPreventionPlanEmergencyResources() as $resourceRef => $resource) {
	$resourceId = (int) ($allLinks[$resourceRef]->id[0] ?? 0);
	$phone      = ($resourceId > 0 && $societe->fetch($resourceId) > 0) ? $societe->phone : '';

	$emergencyNumbers[$resourceRef] = $resource + ['id' => $resourceId, 'phone' => $phone];
}

$documentParts = [];
foreach (digiriskPreventionPlanDocumentImageParts() as $documentPart => $documentPartTitle) {
	$documentParts[$documentPart] = [
		'title'   => $langs->trans($documentPartTitle),
		// What the part prints besides its images: a text of the setup, the emergency numbers, nothing
		// at all for the site traffic, or what each plan holds
		'content' => isset($documentTexts[$documentPart]) ? 'text' : ($documentPart == 'emergency' ? 'emergency' : ($documentPart == 'sitetraffic' ? 'imagesonly' : 'plan')),
		'images'  => digiriskPreventionPlanDocumentImagesBlock($documentPart, !empty($permissiontowrite)),
	];

	if (isset($documentTexts[$documentPart])) {
		$documentParts[$documentPart] += $documentTexts[$documentPart] + ['value' => getDolGlobalString($documentTexts[$documentPart]['const'])];
	}
}

require __DIR__ . '/../../core/tpl/digiriskdocuments/digiriskdolibarr_preventionplan_document_content.tpl.php';

// Opening a photo of a block hands over to the Saturne editor
print saturne_photo_editor_modal();

// --- List ---
print load_fiche_titre($langs->trans('PreventionplanList'), '', '');

print '<table class="noborder centpercent editmode">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans('Name') . '</td>';
print '<td>' . $langs->trans('Description') . '</td>';
print '<td class="center">' . $langs->trans('Status') . '</td>';
print '</tr>';

print '<tr class="oddeven"><td><label for="DIGIRISKDOLIBARR_PREVENTIONPLAN_SEARCH_REF_BY_NUMBER">' . $langs->trans('ListSearchRefByNumber') . '</label></td>';
// What the switch changes, shown on prevention plan references
print '<td>' . $langs->trans('ListSearchRefByNumberDescription');
print '<div class="opacitymedium paddingtop">' . $langs->trans('ListSearchRefByNumberExample');
print '<br>' . $langs->trans('ListSearchRefByNumberExampleOff', 'PP1, PP11, PP12, PP21…');
print '<br>' . $langs->trans('ListSearchRefByNumberExampleOn', 'PP1') . '</div></td>';
print '<td class="center">' . saturne_constant_onoff('DIGIRISKDOLIBARR_PREVENTIONPLAN_SEARCH_REF_BY_NUMBER', $permissiontowrite) . '</td>';
print '</tr>';

print '</table>';

if (digiriskdolibarr_feature_enabled('pwa')) {
	// --- Mobile creation defaults ---
	print load_fiche_titre($langs->trans('MobilePPDefaultsTitle'), '', '');

	$defaultDuration      = getDolGlobalInt('DIGIRISKDOLIBARR_PREVENTIONPLAN_DEFAULT_DURATION', 30);
	$defaultStartToday    = getDolGlobalInt('DIGIRISKDOLIBARR_PREVENTIONPLAN_DEFAULT_DATE_START_TODAY', 1);
	$defaultEmailAutoSend = getDolGlobalInt('DIGIRISKDOLIBARR_PREVENTIONPLAN_EMAIL_AUTO_SEND', 0);
	$emailTemplateExt     = getDolGlobalInt('DIGIRISKDOLIBARR_PREVENTIONPLAN_EMAIL_TEMPLATE_EXT', 0);
	$emailTemplateInt     = getDolGlobalInt('DIGIRISKDOLIBARR_PREVENTIONPLAN_EMAIL_TEMPLATE_INT', 0);

	// Fetch email templates
	$emailTemplatesList = ['0' => ''];
	$sql = "SELECT rowid, label FROM " . MAIN_DB_PREFIX . "c_email_templates WHERE type_template = 'preventionplan' AND active = 1 AND entity IN (" . getEntity('c_email_templates') . ") ORDER BY position ASC, label ASC";
	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			// The templates shipped with the module are labelled with a translation key between parentheses
			$emailTemplatesList[$obj->rowid] = preg_match('/^\((.*)\)$/', $obj->label, $reg) ? $langs->trans($reg[1]) : $obj->label;
		}
	}

	print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '" name="mobile_defaults_form">';
	print '<input type="hidden" name="token" value="' . newToken() . '">';
	print '<input type="hidden" name="action" value="setMobileDefaults">';
	print '<table class="noborder centpercent editmode">';
	print '<tr class="liste_titre">';
	print '<td>' . $langs->trans('Option') . '</td>';
	print '<td>' . $langs->trans('DefaultValue') . '</td>';
	print '<td>' . $langs->trans('Action') . '</td>';
	print '</tr>';

	// Default start date = today
	print '<tr class="oddeven"><td><label for="DIGIRISKDOLIBARR_PREVENTIONPLAN_DEFAULT_DATE_START_TODAY">' . $langs->trans('MobilePPDefaultDateStartToday') . '</label></td>';
	print '<td><input type="checkbox" name="DIGIRISKDOLIBARR_PREVENTIONPLAN_DEFAULT_DATE_START_TODAY" id="DIGIRISKDOLIBARR_PREVENTIONPLAN_DEFAULT_DATE_START_TODAY" value="1"' . ($defaultStartToday ? ' checked' : '') . '> ' . $langs->trans('Yes') . '</td>';
	print '<td rowspan="5"><input type="submit" class="button" name="save" value="' . $langs->trans('Save') . '"></td>';
	print '</tr>';

	// Default duration in days
	print '<tr class="oddeven"><td><label for="DIGIRISKDOLIBARR_PREVENTIONPLAN_DEFAULT_DURATION">' . $langs->trans('MobilePPDefaultDuration') . '</label></td>';
	print '<td><input type="number" name="DIGIRISKDOLIBARR_PREVENTIONPLAN_DEFAULT_DURATION" id="DIGIRISKDOLIBARR_PREVENTIONPLAN_DEFAULT_DURATION" value="' . $defaultDuration . '" min="1" max="365" class="flat minwidth100"> ' . $langs->trans('Days') . '</td>';
	print '</tr>';

	// Email Template Ext
	print '<tr class="oddeven"><td><label for="DIGIRISKDOLIBARR_PREVENTIONPLAN_EMAIL_TEMPLATE_EXT">' . $langs->trans('MobilePPEmailTemplateExt') . '</label></td>';
	print '<td>' . $form->selectarray('DIGIRISKDOLIBARR_PREVENTIONPLAN_EMAIL_TEMPLATE_EXT', $emailTemplatesList, $emailTemplateExt, 0, 0, 0, '', 1) . '</td>';
	print '</tr>';

	// Auto-send signature email on mobile creation
	print '<tr class="oddeven"><td><label for="DIGIRISKDOLIBARR_PREVENTIONPLAN_EMAIL_AUTO_SEND">' . $langs->trans('MobilePPEmailAutoSend') . '</label></td>';
	print '<td><input type="checkbox" name="DIGIRISKDOLIBARR_PREVENTIONPLAN_EMAIL_AUTO_SEND" id="DIGIRISKDOLIBARR_PREVENTIONPLAN_EMAIL_AUTO_SEND" value="1"' . ($defaultEmailAutoSend ? ' checked' : '') . '> ' . $langs->trans('Yes') . '</td>';
	print '</tr>';

	// Email Template Int
	print '<tr class="oddeven"><td><label for="DIGIRISKDOLIBARR_PREVENTIONPLAN_EMAIL_TEMPLATE_INT">' . $langs->trans('MobilePPEmailTemplateInt') . '</label></td>';
	print '<td>' . $form->selectarray('DIGIRISKDOLIBARR_PREVENTIONPLAN_EMAIL_TEMPLATE_INT', $emailTemplatesList, $emailTemplateInt, 0, 0, 0, '', 1) . '</td>';
	print '</tr>';

	print '</table>';
	print '</form>';
}

// --- Public spread defaults ---
print load_fiche_titre($langs->trans('MobilePPSpreadDefaultsTitle'), '', '');

print '<table class="noborder centpercent editmode">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans('Option') . '</td>';
print '<td class="center">' . $langs->trans('Action') . '</td>';
print '</tr>';

// Count
print '<tr class="oddeven"><td><label for="DIGIRISKDOLIBARR_SPREAD_SHOW_SIGNATURE_COUNT">' . $langs->trans('MobilePPSpreadShowCount') . '</label></td>';
print '<td class="center">' . saturne_constant_onoff('DIGIRISKDOLIBARR_SPREAD_SHOW_SIGNATURE_COUNT', $permissiontowrite) . '</td>';
print '</tr>';

// Name
print '<tr class="oddeven"><td><label for="DIGIRISKDOLIBARR_SPREAD_SHOW_SIGNATORY_NAME">' . $langs->trans('MobilePPSpreadShowName') . '</label></td>';
print '<td class="center">' . saturne_constant_onoff('DIGIRISKDOLIBARR_SPREAD_SHOW_SIGNATORY_NAME', $permissiontowrite) . '</td>';
print '</tr>';

// Phone
print '<tr class="oddeven"><td><label for="DIGIRISKDOLIBARR_SPREAD_SHOW_SIGNATORY_PHONE">' . $langs->trans('MobilePPSpreadShowPhone') . '</label></td>';
print '<td class="center">' . saturne_constant_onoff('DIGIRISKDOLIBARR_SPREAD_SHOW_SIGNATORY_PHONE', $permissiontowrite) . '</td>';
print '</tr>';

// Email
print '<tr class="oddeven"><td><label for="DIGIRISKDOLIBARR_SPREAD_SHOW_SIGNATORY_EMAIL">' . $langs->trans('MobilePPSpreadShowEmail') . '</label></td>';
print '<td class="center">' . saturne_constant_onoff('DIGIRISKDOLIBARR_SPREAD_SHOW_SIGNATORY_EMAIL', $permissiontowrite) . '</td>';
print '</tr>';

// Hide Public Note
print '<tr class="oddeven"><td><label for="DIGIRISKDOLIBARR_SPREAD_HIDE_PUBLIC_NOTE">' . $langs->trans('MobilePPSpreadHidePublicNote') . '</label></td>';
print '<td class="center">' . saturne_constant_onoff('DIGIRISKDOLIBARR_SPREAD_HIDE_PUBLIC_NOTE', $permissiontowrite) . '</td>';
print '</tr>';

print '</table>';

// Page end
print dol_get_fiche_end();
llxFooter();
$db->close();
