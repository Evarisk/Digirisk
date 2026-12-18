<?php
/* Copyright (C) 2021-2024 EVARISK <technique@evarisk.com>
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
 *     \file        admin/ticket/ticket.php
 *     \ingroup     digiriskdolibarr
 *     \brief       Page to public interface of module DigiriskDolibarr for ticket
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
require_once DOL_DOCUMENT_ROOT . "/core/lib/files.lib.php";
require_once DOL_DOCUMENT_ROOT . '/core/lib/geturl.lib.php';
require_once DOL_DOCUMENT_ROOT . "/core/lib/images.lib.php";
require_once DOL_DOCUMENT_ROOT . "/core/lib/admin.lib.php";
require_once DOL_DOCUMENT_ROOT . "/core/class/html.formother.class.php";
include_once DOL_DOCUMENT_ROOT . '/core/class/extrafields.class.php';
include_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';
include_once DOL_DOCUMENT_ROOT . '/ticket/class/ticket.class.php';
require_once DOL_DOCUMENT_ROOT . "/core/class/html.formprojet.class.php";
require_once DOL_DOCUMENT_ROOT . '/core/class/doleditor.class.php';

require_once __DIR__ . '/../../lib/digiriskdolibarr.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_ticket.lib.php';

// Translations
saturne_load_langs(["admin"]);

// Initialize technical objects
$extra_fields = new ExtraFields($db);
$category     = new Categorie($db);
$ticket       = new Ticket($db);

// Initialize view objects
if (isModEnabled('project')) {
	$formproject = new FormProjets($db);
}
$form      = new Form($db);
$formother = new FormOther($db);

// Parameters
$action     = GETPOST('action', 'alpha');
$backtopage = GETPOST('backtopage', 'alpha');
$value      = GETPOST('value', 'alpha');
$pageY      = GETPOST('page_y', 'int');

// Security check - Protection if external user
$permissiontoread  = $user->hasRight('digiriskdolibarr', 'adminpage', 'read');
$permissiontowrite = saturne_check_admin_write_access();
saturne_check_access($permissiontoread);

/*
 * Actions
 */

$action = digiriskdolibarr_check_admin_write_action($action, $permissiontowrite);

if (($action == 'update' && ! GETPOST("cancel", 'alpha')) || ($action == 'updateedit')) {
	$TSProject = GETPOST('TSProject', 'none');
	$TSProject = explode('_', $TSProject);

	dolibarr_set_const($db, "DIGIRISKDOLIBARR_TICKET_PROJECT", $TSProject[0], 'integer', 0, '', $conf->entity);
	setEventMessages($langs->transnoentities('TicketProjectUpdated'), array());

	if ($action != 'updateedit') {
		header('Location: ' . $_SERVER['PHP_SELF'] . '?page_y=' . $pageY);
		exit;
	}
}

if ($action == 'update_user_group') {
    $TSProject = GETPOST('userGroup', 'none');

    dolibarr_set_const($db, "DIGIRISKDOLIBARR_TICKET_USER_GROUP_ID_FOR_USER_ASSIGN", $TSProject, 'integer', 0, '', $conf->entity);

    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

if ($action == 'update_user_default_group') {
	$TSProject = GETPOST('userDefaultGroup', 'none');

	dolibarr_set_const($db, "DIGIRISKDOLIBARR_TICKET_DEFAULT_USER_GROUP", $TSProject, 'integer', 0, '', $conf->entity);

	header('Location: ' . $_SERVER['PHP_SELF']);
	exit;
}

if ($action == 'setPublicInterface') {
	if (GETPOST('value')) {
        dolibarr_set_const($db, 'DIGIRISKDOLIBARR_TICKET_ENABLE_PUBLIC_INTERFACE', 1, 'integer', 0, '', $conf->entity);
        setEventMessages($langs->transnoentities('TicketPublicInterfaceEnabled'), array());
    } else {
        dolibarr_set_const($db, 'DIGIRISKDOLIBARR_TICKET_ENABLE_PUBLIC_INTERFACE', 0, 'integer', 0, '', $conf->entity);
        setEventMessages($langs->transnoentities('TicketPublicInterfaceDisabled'), array(), 'errors');
    }
}

if ($action == 'update_ticket_public_interface_url') {
    $urlInfos             = ['origin', 'short', 'external'];
    $publicInterfaceTypes = array_merge(['current'], isModEnabled('multicompany') ? ['multicompany'] : []);
    foreach ($publicInterfaceTypes as $publicInterfaceType) {
        $radio = GETPOST($publicInterfaceType . '_ticket_public_interface_url');
        foreach ($urlInfos as $urlType) {
            if ($radio != $urlType . dol_ucfirst($publicInterfaceType) . 'TicketPublicInterfaceURL') {
                continue;
            }

            $url = GETPOST($urlType . '_' . $publicInterfaceType . '_ticket_public_interface_url', 'custom', 0, FILTER_SANITIZE_URL);
            if (empty($url)) {
                setEventMessages($langs->transnoentities('ErrorFieldRequired', $langs->transnoentities(dol_ucfirst($urlType) . 'URL')) . '<br>' . $langs->transnoentities(dol_ucfirst($publicInterfaceType) . 'TicketPublicInterfaceURL'), [], 'errors');
                header('Location: ' . $_SERVER['PHP_SELF'] . '?page_y=' . $pageY);
                exit;
            }

            dolibarr_set_const($db, 'DIGIRISKDOLIBARR_TICKET_' . dol_strtoupper($publicInterfaceType) . '_PUBLIC_INTERFACE_URL_' . dol_strtoupper($urlType), $url, 'chaine', 0, '', $conf->entity);
        }

        dolibarr_set_const($db, 'DIGIRISKDOLIBARR_TICKET_' . dol_strtoupper($publicInterfaceType) . '_PUBLIC_INTERFACE_RADIO', $radio, 'chaine', 0, '', $conf->entity);
    }

    setEventMessages('SavedConfig', []);
    header('Location: ' . $_SERVER['PHP_SELF'] . '?page_y=' . $pageY);
    exit;
}

if ($action == 'setEmails') {
	// One address per line, or several separated by ";" or "," (#3013): saved as the ";" list the declaration mail splits
	$emails        = preg_split('/[;,\s]+/', GETPOST('emails', 'alphanohtml'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
	$emails        = array_values(array_unique($emails));
	$invalidEmails = array_filter($emails, function ($email) {
		return !isValidEmail($email);
	});
	if (!empty($invalidEmails)) {
		// Nothing saved: the declaration mail would go nowhere for these addresses. The entered list is shown again
		$langs->load('errors');
		setEventMessages($langs->transnoentities('ErrorBadEMail', implode(', ', $invalidEmails)), [], 'errors');
		$emailsToShow = implode("\n", $emails);
	} else {
		// 'chaine' et non 'integer' : la valeur est une liste d'adresses, le type etait mal renseigne
		dolibarr_set_const($db, 'DIGIRISKDOLIBARR_TICKET_SUBMITTED_SEND_MAIL_TO', implode(';', $emails), 'chaine', 0, '', $conf->entity);
		dolibarr_set_const($db, 'DIGIRISKDOLIBARR_TICKET_SUBMITTED_MAIL_MODEL', GETPOST('ticket_submitted_mail_model', 'restricthtml'), 'chaine', 0, '', $conf->entity);
		setEventMessages($langs->transnoentities('EmailsToNotifySet'), array());
	}
}

if ($action == 'generateExtrafields') {
    $commonExtraFieldsValue = [
        'alwayseditable' => 1, 'list' => 1, 'help' => '', 'entity' => 0, 'langfile' => 'digiriskdolibarr@digiriskdolibarr', 'enabled' => "isModEnabled('digiriskdolibarr') && isModEnabled('ticket')", 'moreparams' => ['css' => 'minwidth100 maxwidth300']
    ];

    $extraFieldsArrays = [
        'digiriskdolibarr_ticket_lastname'   => ['Label' => 'LastName',         'type' => 'varchar', 'length' => 255,  'elementtype' => ['ticket'], 'position' => 43630210,                                                                                                        ],
        'digiriskdolibarr_ticket_firstname'  => ['Label' => 'FirstName',        'type' => 'varchar', 'length' => 255,  'elementtype' => ['ticket'], 'position' => 43630220,                                                                                                        ],
        'digiriskdolibarr_ticket_phone'      => ['Label' => 'Phone',            'type' => 'varchar', 'length' => 255,  'elementtype' => ['ticket'], 'position' => 43630230,                                                                                                        ],
        'digiriskdolibarr_ticket_service'    => ['Label' => 'GP/UT',            'type' => 'link',                      'elementtype' => ['ticket'], 'position' => 43630240, 'params' => ['DigiriskElement:digiriskdolibarr/class/digiriskelement.class.php:1:(status:>:0)' => NULL], 'list' => 4],
        'digiriskdolibarr_ticket_location'   => ['Label' => 'Location',         'type' => 'varchar',  'length' => 255, 'elementtype' => ['ticket'], 'position' => 43630250,                                                                                                        ],
        // Deliberately not prefixed with 'digiriskdolibarr_ticket_' : that prefix is what the public form
        // and the ticket category configuration use to pick the fields they render on their own. The GPS
        // coordinates are captured by the Location field itself, never typed in a field of their own
        'digiriskdolibarr_location_gps'      => ['Label' => 'GPSCoordinates',   'type' => 'varchar',  'length' => 64,  'elementtype' => ['ticket'], 'position' => 43630255,                                                                                                        ],
        'digiriskdolibarr_ticket_date'       => ['Label' => 'DeclarationDate',  'type' => 'datetime',                  'elementtype' => ['ticket'], 'position' => 43630260,                                                                                                        ],
        'digiriskdolibarr_condition_message' => ['Label' => 'ConditionMessage', 'type' => 'text',                      'elementtype' => ['ticket'], 'position' => 43630270]
    ];

    saturne_manage_extrafields($extraFieldsArrays, $commonExtraFieldsValue);
    setEventMessages($langs->transnoentities('ExtrafieldsCreated'), []);
    dolibarr_set_const($db, 'DIGIRISKDOLIBARR_TICKET_EXTRAFIELDS', 4, 'integer', 0, '', 0);
}

if ($action == 'generateCategories') {
	global $maxwidthmini, $maxheightmini, $maxwidthsmall, $maxheightsmall;

	$upload_dir = $conf->categorie->multidir_output[$conf->entity?:1];

	$result = createTicketCategory($langs->transnoentities('Register'), '', '', 1, 'ticket');

	$category = new Categorie($db);

	if ($result > 0) {
		$category->fetch($result);

		// The same defaults as the first entity, email and photos included (#5710)
		$category->table_element = 'categorie';
		$category->array_options['options_ticket_category_config'] = json_encode(digiriskdolibarr_ticket_default_category_config());
		$category->updateExtraField('ticket_category_config');

		// A register that could not be created, one left by a former attempt for instance, kept the error code as main category
		dolibarr_set_const($db, 'DIGIRISKDOLIBARR_TICKET_MAIN_CATEGORY', $result, 'integer', 0, '', $conf->entity);

		$result2 = createTicketCategory($langs->transnoentities('Accident'), '', 'FFA660', 1, 'ticket', $result,'pictogramme_Accident_32px.png');

		if ($result2 > 0) {

			createTicketCategory($langs->transnoentities('PresquAccident'), '', '', 1, 'ticket', $result2,"pictogramme_presqu-accident_64px.png");
			createTicketCategory($langs->transnoentities('AccidentWithoutDIAT'), '', '', 1, 'ticket', $result2,'pictogramme_accident-benin_64px.png');
			createTicketCategory($langs->transnoentities('AccidentWithDIAT'), '', '', 1, 'ticket', $result2,'pictogramme_accident-du-travail_64px.png');

		} else {
			setEventMessages($category->error, array(), 'errors');
		}

		$result3 = createTicketCategory($langs->transnoentities('SST'), '', '7594F6', 1, 'ticket', $result,'pictogramme_Sante-et-securite_32px.png');

		if ($result3 > 0) {

			createTicketCategory($langs->transnoentities('AnticipatedLeave'), '', '', 1, 'ticket', $result3,'pictogramme_depart-anticipe_64px.png');
			createTicketCategory($langs->transnoentities('HumanProblem'), '', '', 1, 'ticket', $result3,'pictogramme_Probleme-humain_64px.png');
			createTicketCategory($langs->transnoentities('MaterialProblem'), '', '', 1, 'ticket', $result3,'pictogramme_Probleme-materiel_64px.png');
			createTicketCategory($langs->transnoentities('Others'), '', '', 1, 'ticket', $result3,'pictogramme_autres_64px.png');

		} else {
			setEventMessages($category->error, array(), 'errors');
		}

		$resultDGI = createTicketCategory($langs->transnoentities('DGI'), '', 'E96A6A', 1, 'ticket', $result,'pictogramme_Danger-grave-et-imminent_32px.png');

		// The serious and imminent danger register comes with its own mail template - issue #5282
		if ($resultDGI > 0) {
			digiriskdolibarr_ticket_set_category_mail_template((int) $resultDGI, '(TicketSeriousImminentDangerMail)');
		}

		$result4 = createTicketCategory($langs->transnoentities('Quality'), '', 'FFDF77', 1, 'ticket', $result,'pictogramme_Qualité_32px.png');

		if ($result4 > 0) {

			createTicketCategory($langs->transnoentities('NonCompliance'), '', '', 1, 'ticket', $result4,'pictogramme_non-conformite_64px.png');
			createTicketCategory($langs->transnoentities('EnhancementSuggestion'), '', '', 1, 'ticket', $result4,"pictogramme_suggestions-amelioration_64px.png");

		} else {
			setEventMessages($category->error, array(), 'errors');
		}

		$result5 = createTicketCategory($langs->transnoentities('Environment'), '', '5CD264', 1, 'ticket', $result,'pictogramme_environnement_32px.png');

		if ($result5 > 0) {

			createTicketCategory($langs->transnoentities('NonCompliance'), '', '', 1, 'ticket', $result5,'pictogramme_non-conformite_64px.png');
			createTicketCategory($langs->transnoentities('Others'), '', '', 1, 'ticket', $result5,'pictogramme_autres_64px.png');

		} else {
			setEventMessages($category->error, array(), 'errors');
		}

		if ($result2 > 0 && $result3 > 0 && $result4 > 0) {
			dolibarr_set_const($db, 'DIGIRISKDOLIBARR_TICKET_CATEGORIES_CREATED', 1, 'integer', 0, '', $conf->entity);
			setEventMessages($langs->transnoentities('CategoriesCreated'), array());
		}
	} else {
		setEventMessages($category->error, array(), 'errors');
	}
}

if ($action == 'setMainCategory') {
	$category_id = GETPOST('mainCategory');
	dolibarr_set_const($db, 'DIGIRISKDOLIBARR_TICKET_MAIN_CATEGORY', $category_id, 'integer', 0, '', $conf->entity);
	setEventMessages($langs->transnoentities('MainCategorySet'), array());
}

if ($action == 'setTicketCategoriesInDocuments') {
	$documentCategories = GETPOST('documentCategories', 'array');
	dolibarr_set_const($db, 'DIGIRISKDOLIBARR_TICKET_DOCUMENT_CATEGORIES', implode(',', array_map('intval', $documentCategories)), 'chaine', 0, '', $conf->entity);
	setEventMessages($langs->transnoentities('TicketCategoriesInDocumentsSet'), array());
}

if ($action == 'setParentCategoryLabel') {
	$label = GETPOST('parentCategoryLabel');
	dolibarr_set_const($db, 'DIGIRISKDOLIBARR_TICKET_PARENT_CATEGORY_LABEL', $label, 'chaine', 0, '', $conf->entity);
	// The same label typed language by language, for the public interface (#5921)
	digiriskdolibarr_ticket_public_label_save_languages('DIGIRISKDOLIBARR_TICKET_PARENT_CATEGORY_LABEL', 'parentCategoryLabel', 'alphanohtml', $conf->entity);
	setEventMessages($langs->transnoentities('ParentCategoryLabelSet'), array());
}

if ($action == 'setChildCategoryLabel') {
	$label = GETPOST('childCategoryLabel');
	dolibarr_set_const($db, 'DIGIRISKDOLIBARR_TICKET_CHILD_CATEGORY_LABEL', $label, 'chaine', 0, '', $conf->entity);
	digiriskdolibarr_ticket_public_label_save_languages('DIGIRISKDOLIBARR_TICKET_CHILD_CATEGORY_LABEL', 'childCategoryLabel', 'alphanohtml', $conf->entity);
	setEventMessages($langs->transnoentities('ChildCategoryLabelSet'), array());
}

// PIN code of the public interface (#5549): empty, everyone may declare
if ($action == 'setPublicInterfacePin' && $permissiontowrite) {
    $publicInterfacePin = trim(GETPOST('public_interface_pin', 'alphanohtml'));
    if ($publicInterfacePin !== '' && !preg_match('/^[0-9]{4,12}$/', $publicInterfacePin)) {
        setEventMessages($langs->transnoentities('TicketPublicInterfacePinFormat'), [], 'errors');
    } else {
        dolibarr_set_const($db, 'DIGIRISKDOLIBARR_TICKET_PUBLIC_INTERFACE_PIN', $publicInterfacePin, 'chaine', 0, '', $conf->entity);
        setEventMessages($langs->transnoentities($publicInterfacePin === '' ? 'TicketPublicInterfacePinRemoved' : 'TicketPublicInterfacePinSet'), []);
    }
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

if ($action == 'generateQRCode' && $permissiontowrite) {
    // Folder and encoded URL are computed here from the QR code type, never read from the form. The URL is the one
    // chosen for that public interface above, short or external included: the code always encoded the origin one (#4460)
    $qrCodeType = (GETPOST('qrcode_type', 'aZ09') == 'multicompany' && isModEnabled('multicompany')) ? 'multicompany' : 'current';
    if ($qrCodeType == 'multicompany') {
        $targetPath = DOL_DATA_ROOT . '/digiriskdolibarr/multicompany/ticketqrcode/';
    } else {
        $targetPath = $conf->digiriskdolibarr->multidir_output[$conf->entity ?: 1] . '/ticketqrcode/';
    }
    $urlToEncode = digiriskdolibarr_ticket_public_interface_type_url($qrCodeType);
    ob_clean();

    // quickchart replaces chart.googleapis.com, which no longer exists; text and size are two distinct parameters, so the size stays out of the encoded URL
    $response = getURLContent('https://quickchart.io/qr?' . http_build_query(['text' => $urlToEncode, 'size' => 400]), 'GET', '', 1, [], ['https'], 0, -1, 5, 10);
    $QR       = (($response['http_code'] ?? 0) == 200 && !empty($response['content'])) ? imagecreatefromstring($response['content']) : false;

    // An unreachable or failing quickchart leaves the QR code already generated untouched
    if ($QR === false) {
        dol_syslog('generateQRCode quickchart error http_code=' . ($response['http_code'] ?? '?') . ' ' . ($response['curl_error_msg'] ?? ''), LOG_WARNING);
        setEventMessages($langs->transnoentities('QRCodeGenerationFailed'), [], 'errors');
    } else {
        if (!is_dir($targetPath)) {
            dol_mkdir($targetPath);
        }

        imagepng($QR, $targetPath . 'ticketQRCode.png');

        // The URL encoded is kept beside the code, which the page compares with the one chosen since. The shared code
        // is one file for all the entities, its URL is kept for all of them
        dolibarr_set_const($db, 'DIGIRISKDOLIBARR_TICKET_' . dol_strtoupper($qrCodeType) . '_QRCODE_URL', $urlToEncode, 'chaine', 0, '', $qrCodeType == 'multicompany' ? 0 : $conf->entity);
        setEventMessages($langs->transnoentities('QRCodeGenerated'), []);
    }
}

if ($action == 'createTimeRange') {
    $comparatorPost  = GETPOST('comparator');
    $rangeNumberPost = GETPOST('range_value');
    $timeRangePost   = GETPOST('time_range');
    $constraintLabel = GETPOST('range_label');

    if (empty($rangeNumberPost)) {
        setEventMessage($langs->trans('MissingRangeValue'), 'errors');
        header('Location: ' . $_SERVER['PHP_SELF'] . '?page_y=' . $pageY);
        exit;
    }
    if (dol_strlen($constraintLabel) == 0) {
        $constraintLabel = $langs->trans($langs->transnoentities(ucfirst($comparatorPost) . 'Than') . ' ' . $rangeNumberPost . ' ' . $langs->transnoentities(ucfirst($timeRangePost)));
    }

    $accidentWorkStopTimeRangesJson = $conf->global->DIGIRISKDOLIBARR_TICKET_STATISTICS_ACCIDENT_TIME_RANGE;
    $accidentWorkStopTimeRanges     = json_decode($accidentWorkStopTimeRangesJson, true);
    $accidentWorkStopTimeRanges[$constraintLabel]  = $comparatorPost . ':' . $rangeNumberPost . ':' . $timeRangePost;

    $newTimeRangeJson = json_encode($accidentWorkStopTimeRanges);

    dolibarr_set_const($db, 'DIGIRISKDOLIBARR_TICKET_STATISTICS_ACCIDENT_TIME_RANGE', $newTimeRangeJson, 'chaine', 0, '', $conf->entity);

    setEventMessages($langs->transnoentities('TimeRangeAdded'), array());

    header('Location: ' . $_SERVER['PHP_SELF'] . '?page_y=' . $pageY);
    exit;
}

if ($action == 'deleteTimeRange') {
    $constraintLabel = GETPOST('value');
    $accidentWorkStopTimeRangesJson = $conf->global->DIGIRISKDOLIBARR_TICKET_STATISTICS_ACCIDENT_TIME_RANGE;
    $accidentWorkStopTimeRanges     = json_decode($accidentWorkStopTimeRangesJson, true);
    unset($accidentWorkStopTimeRanges[$constraintLabel]);

    $newTimeRangeJson = json_encode($accidentWorkStopTimeRanges);

    dolibarr_set_const($db, 'DIGIRISKDOLIBARR_TICKET_STATISTICS_ACCIDENT_TIME_RANGE', $newTimeRangeJson, 'chaine', 0, '', $conf->entity);

    setEventMessages($langs->transnoentities('TimeRangeDeleted'), array());

    header('Location: ' . $_SERVER['PHP_SELF'] . '?page_y=' . $pageY);
    exit;
}

// Written for every entity: only an administrator may change it, as the switch of the entity selector
if ($action == 'set_multi_company_ticket_public_interface' && empty($user->admin)) {
    setEventMessages($langs->trans('NotEnoughPermissions'), [], 'errors');
    $action = '';
}

if ($action == 'set_multi_company_ticket_public_interface') {
    $multiCompanyTicketPublicInterfaceTitle   = GETPOST('multiCompanyTicketPublicInterfaceTitle', 'none');
    $multiCompanyTicketPublicInterfaceSubtitle = GETPOST('multiCompanyTicketPublicInterfaceSubtitle', 'none');
    dolibarr_set_const($db, 'DIGIRISKDOLIBARR_TICKET_MULTI_COMPANY_PUBLIC_INTERFACE_TITLE', $multiCompanyTicketPublicInterfaceTitle, 'chaine', 0, '', 0);
    dolibarr_set_const($db, 'DIGIRISKDOLIBARR_TICKET_MULTI_COMPANY_PUBLIC_INTERFACE_SUBTITLE', $multiCompanyTicketPublicInterfaceSubtitle, 'chaine', 0, '', 0);
    // The title and subtitle typed language by language, for every entity like them (#5921)
    digiriskdolibarr_ticket_public_label_save_languages('DIGIRISKDOLIBARR_TICKET_MULTI_COMPANY_PUBLIC_INTERFACE_TITLE', 'multiCompanyTicketPublicInterfaceTitle', 'restricthtml', 0);
    digiriskdolibarr_ticket_public_label_save_languages('DIGIRISKDOLIBARR_TICKET_MULTI_COMPANY_PUBLIC_INTERFACE_SUBTITLE', 'multiCompanyTicketPublicInterfaceSubtitle', 'restricthtml', 0);

    setEventMessage('SavedConfig');
    header('Location: ' . $_SERVER['PHP_SELF'] . '?page_y=' . $pageY);
    exit;
}

if ($action == 'set_ticket_location_input_mode' && $permissiontowrite) {
    $locationInputMode = GETPOST('location_input_mode', 'alpha');
    if (!in_array($locationInputMode, ['free', 'list', 'listfree'])) {
        $locationInputMode = 'free';
    }

    dolibarr_set_const($db, 'DIGIRISKDOLIBARR_TICKET_LOCATION_INPUT_MODE', $locationInputMode, 'chaine', 0, '', $conf->entity);

    setEventMessages($langs->transnoentities('SavedConfig'), []);
    header('Location: ' . $_SERVER['PHP_SELF'] . '?page_y=' . $pageY);
    exit;
}

// Seed the location dictionary with the locations already typed in the registers of the entity, so
// switching an existing customer to the list mode does not mean retyping their whole history (#4732)
if ($action == 'import_ticket_locations' && $permissiontowrite) {
    $existingLocations = array_map('dol_strtolower', array_keys(digiriskdolibarr_ticket_location_dictionary()));
    $importedLocations = 0;

    $sql  = 'SELECT DISTINCT ef.digiriskdolibarr_ticket_location as label';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'ticket_extrafields as ef';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'ticket as t ON t.rowid = ef.fk_object';
    $sql .= ' WHERE ef.digiriskdolibarr_ticket_location IS NOT NULL';
    $sql .= " AND ef.digiriskdolibarr_ticket_location != ''";
    $sql .= ' AND t.entity IN (' . getEntity('ticket') . ')';

    $resql = $db->query($sql);
    if ($resql) {
        $position = 1000;
        while ($obj = $db->fetch_object($resql)) {
            // The dictionary columns are shorter than the extrafield the labels come from
            $label = dol_substr(trim($obj->label), 0, 255);
            if (!dol_strlen($label) || in_array(dol_strtolower($label), $existingLocations)) {
                continue;
            }

            $ref        = dol_substr(dol_string_nospecial(dol_string_unaccent(dol_strtoupper($label)), '_'), 0, 128);
            $sqlInsert  = 'INSERT INTO ' . MAIN_DB_PREFIX . 'c_digiriskdolibarr_ticket_location(entity, ref, label, description, active, position)';
            $sqlInsert .= ' VALUES (' . (int) $conf->entity . ", '" . $db->escape($ref) . "', '" . $db->escape($label) . "', '', 1, " . (int) $position . ')';
            if ($db->query($sqlInsert)) {
                $existingLocations[] = dol_strtolower($label);
                $importedLocations++;
                $position += 10;
            }
        }
        $db->free($resql);

        setEventMessages($langs->transnoentities('TicketLocationsImported', $importedLocations), []);
    } else {
        setEventMessages($db->lasterror(), [], 'errors');
    }

    header('Location: ' . $_SERVER['PHP_SELF'] . '?page_y=' . $pageY);
    exit;
}

// Attach each location of the dictionary to a GP/UT, or to none (#5176)
if ($action == 'set_ticket_location_elements' && $permissiontowrite) {
    $locationElements = GETPOST('location_element', 'array');

    foreach ($locationElements as $locationID => $elementID) {
        $sql  = 'UPDATE ' . MAIN_DB_PREFIX . 'c_digiriskdolibarr_ticket_location';
        $sql .= ' SET fk_digiriskelement = ' . ((int) $elementID > 0 ? (int) $elementID : 'NULL');
        $sql .= ' WHERE rowid = ' . (int) $locationID;

        if (!$db->query($sql)) {
            setEventMessages($db->lasterror(), [], 'errors');
            header('Location: ' . $_SERVER['PHP_SELF'] . '?page_y=' . $pageY);
            exit;
        }
    }

    setEventMessages($langs->transnoentities('SavedConfig'), []);
    header('Location: ' . $_SERVER['PHP_SELF'] . '?page_y=' . $pageY);
    exit;
}

// Actions set_mod, update_mask and the set_/del_ switch of the module constants
require_once dol_buildpath('/saturne/core/tpl/actions/admin_conf_actions.tpl.php');

/*
 * View
 */

$title    = $langs->transnoentities("ModuleSetup", $moduleName);
$helpUrl  = 'FR:Module_Digirisk';

saturne_header(0,'', $title, $helpUrl);

// Subheader
$linkback = '<a href="' . ($backtopage ?: DOL_URL_ROOT . '/admin/modules.php?restore_lastsearch_values=1') . '">' . $langs->transnoentities("BackToModuleList") . '</a>';

print load_fiche_titre($title, $linkback, 'title_setup');

// Configuration header
$head = digiriskdolibarr_admin_prepare_head();

print saturne_get_tabs_head($head, 'ticket', $title, "digiriskdolibarr_color@digiriskdolibarr");

require_once dol_buildpath('/saturne/core/tpl/admin/admin_write_access_notice.tpl.php');

$enableDisableHtml = $langs->transnoentities("TicketActivatePublicInterface") . ' ';
if (empty($conf->global->DIGIRISKDOLIBARR_TICKET_ENABLE_PUBLIC_INTERFACE)) {
	// Button off, click to enable
	$enableDisableHtml .= '<a class="reposition valignmiddle" href="' . $_SERVER["PHP_SELF"] . '?action=setPublicInterface&token=' . newToken() . '&value=1">';
	$enableDisableHtml .= img_picto($langs->transnoentities("Disabled"), 'switch_off');
} else {
	// Button on, click to disable
	$enableDisableHtml .= '<a class="reposition valignmiddle" href="' . $_SERVER["PHP_SELF"] . '?action=setPublicInterface&token=' . newToken() . '&value=0">';
	$enableDisableHtml .= img_picto($langs->transnoentities("Activated"), 'switch_on');
}
$enableDisableHtml .= '</a>';
print $enableDisableHtml;
print '<input type="hidden" id="DIGIRISKDOLIBARR_TICKET_ENABLE_PUBLIC_INTERFACE" name="DIGIRISKDOLIBARR_TICKET_ENABLE_PUBLIC_INTERFACE" value="' . (empty($conf->global->DIGIRISKDOLIBARR_TICKET_ENABLE_PUBLIC_INTERFACE) ? 0 : 1) . '">';

print '<br><br>';

// Digirisk card and design in the whole Ticket menu, without opening a Digirisk card first (#6184)
print load_fiche_titre($langs->transnoentities('TicketDisplayConfig'), '', '');

print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->transnoentities('Parameters') . '</td>';
print '<td>' . $langs->transnoentities('Description') . '</td>';
print '<td class="center">' . $langs->transnoentities('Status') . '</td>';
print '</tr>';
print '<tr class="oddeven"><td>' . $langs->transnoentities('TicketCardByDefault') . '</td>';
print '<td>' . $langs->transnoentities('TicketCardByDefaultHelp') . '</td>';
print '<td class="center">' . saturne_constant_onoff('DIGIRISKDOLIBARR_TICKET_CARD_BY_DEFAULT', $permissiontowrite) . '</td>';
print '</tr>';
print '</table>';
print '</div>';

if ($conf->global->DIGIRISKDOLIBARR_TICKET_ENABLE_PUBLIC_INTERFACE == 1) {

    // Public interface configuration
    $simpleSetupButton = '';
    if ($user->hasRight('categorie', 'creer') && $user->hasRight('digiriskdolibarr', 'ticket', 'categoryconfig')) {
        $simpleSetupButton = '<a class="butAction" href="' . dol_buildpath('/digiriskdolibarr/view/ticket/ticket_setup.php', 1) . '"><i class="fas fa-edit pictofixedwidth"></i>' . $langs->transnoentities('TicketSetupGoTo') . '</a>';
    }
    print load_fiche_titre($langs->transnoentities('TicketsPublicInterfaceConfig'), $simpleSetupButton, '');

    print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '" name="ticket_public_interface_form">';
    print '<input type="hidden" name="token" value="' . newToken() . '">';
    print '<input type="hidden" name="action" value="update_ticket_public_interface_url">';
    print '<input type="hidden" name="page_y">';
    print '<table class="noborder centpercent">';
    print '<tr class="liste_titre">';
    print '<td>' . $langs->transnoentities('Name') . '</td>';
    print '<td class="widthcentpercentminusx">' . $langs->transnoentities('Value') . '</td>';
    print '</tr>';

    // Ticket public interface URL
    $urlInfos = [
        'origin'   => 'https://dolibarr.org',
        'short'    => 'https://demo.digirisk.com/registre',
        'external' => 'https://evarisk.com/help'
    ];
    $publicInterfaceTypes = array_merge(['current'], isModEnabled('multicompany') ? ['multicompany'] : []);
    foreach ($publicInterfaceTypes as $publicInterfaceType) {
        print '<tr class="oddeven"><td>' . $langs->transnoentities(dol_ucfirst($publicInterfaceType) . 'TicketPublicInterfaceURL') . '</td>';
        print '<td class="widthcentpercentminusx">';
        foreach ($urlInfos as $urlType => $placeholder) {
            print '<input type="radio" id="' . $urlType . '-' . $publicInterfaceType . '-ticket-public-interface-url" name="' . $publicInterfaceType . '_ticket_public_interface_url" value="' . $urlType . dol_ucfirst($publicInterfaceType) . 'TicketPublicInterfaceURL"' . (getDolGlobalString('DIGIRISKDOLIBARR_TICKET_' . dol_strtoupper($publicInterfaceType) . '_PUBLIC_INTERFACE_RADIO') == $urlType . dol_ucfirst($publicInterfaceType) . 'TicketPublicInterfaceURL' ? 'checked' : '') . '/>';
            $link                     = img_picto('', 'external-link-alt', 'class="paddingright"');
            $ticketPublicInterfaceURL = getDolGlobalString('DIGIRISKDOLIBARR_TICKET_' . dol_strtoupper($publicInterfaceType) . '_PUBLIC_INTERFACE_URL_' . dol_strtoupper($urlType));
            if (!empty($ticketPublicInterfaceURL)) {
                $link = '<a href="' . $ticketPublicInterfaceURL . '" target="_blank">' . img_picto('', 'external-link-alt', 'class="paddingright"') . '</a>';
            }
            print '<label for="' . $urlType . '-' . $publicInterfaceType . '-ticket-public-interface-url" id="' . $urlType . '-' . $publicInterfaceType . '-ticket-public-interface-url-label">' . $link . $langs->transnoentities(dol_ucfirst($urlType) . 'URL');
            if (!empty($ticketPublicInterfaceURL)) {
                print showValueWithClipboardCPButton($ticketPublicInterfaceURL, 0, 'none');
            }
            print '</label><br>';
            print '<input type="url" name="' . $urlType . '_' . $publicInterfaceType . '_ticket_public_interface_url" id="' . $urlType . '-' . $publicInterfaceType . '-ticket-public-interface-url-input" class="marginleftonly widthcentpercentminusx" placeholder="' . $placeholder . '" pattern="https?://.*" size="30" value="' . $ticketPublicInterfaceURL . '" /><br>';
        }
        print '</td></tr>';
    }

    print '</table>';
    print '<div class="tabsAction reposition"><button type="submit" class="butAction">' . $langs->trans('Save') . '</button></div>';
    print '</form>';

    // PIN code asked by the public interface before its form (#5549)
    print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '" name="ticket_public_interface_pin_form">';
    print '<input type="hidden" name="token" value="' . newToken() . '">';
    print '<input type="hidden" name="action" value="setPublicInterfacePin">';
    print '<table class="noborder centpercent">';
    print '<tr class="liste_titre">';
    print '<td>' . $langs->transnoentities('Name') . '</td>';
    print '<td>' . $langs->transnoentities('Value') . '</td>';
    print '<td class="center">' . $langs->transnoentities('Action') . '</td>';
    print '</tr>';
    print '<tr class="oddeven"><td>' . $form->textwithpicto($langs->transnoentities('TicketPublicInterfacePin'), $langs->transnoentities('TicketPublicInterfacePinHelp')) . '</td>';
    print '<td><input type="text" name="public_interface_pin" class="maxwidth150" inputmode="numeric" pattern="[0-9]{4,12}" maxlength="12" autocomplete="off" value="' . dol_escape_htmltag(getDolGlobalString('DIGIRISKDOLIBARR_TICKET_PUBLIC_INTERFACE_PIN')) . '" placeholder="' . dol_escape_htmltag($langs->transnoentities('TicketPublicInterfacePinNone')) . '"' . ($permissiontowrite ? '' : ' disabled') . '></td>';
    print '<td class="center">' . ($permissiontowrite ? '<button type="submit" class="button">' . $langs->trans('Save') . '</button>' : '') . '</td>';
    print '</tr>';
    print '</table>';
    print '</form>';

    print load_fiche_titre($langs->transnoentities('Config'), '', '');

	print '<div class="div-table-responsive-no-min">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>' . $langs->transnoentities("Parameters") . '</td>';
	print '<td class="center">' . $langs->transnoentities("TutoImage") . '</td>';
	print '<td class="center">' . $langs->transnoentities("Status") . '</td>';
	print '<td class="center">' . $langs->transnoentities("Action") . '</td>';
	print '<td class="center">' . $langs->transnoentities("ShortInfo") . '</td>';
	print '</tr>';

    // Show logo for company
    print '<tr class="oddeven"><td>' . $langs->transnoentities("TicketShowCompanyLogo") . '</td>';
    print '<td class="center">';
    print digiriskdolibarr_tuto_image('ticket_sst', 'company_logo', $langs->transnoentities("TicketShowCompanyLogo"));
    print '</td>';
    print '<td class="center">';
    print saturne_constant_onoff('DIGIRISKDOLIBARR_TICKET_SHOW_COMPANY_LOGO', $permissiontowrite);
    print '</td>';
    print '<td class="center">';
    print '';
    print '</td>';
    print '<td class="center">';
    print $form->textwithpicto('', $langs->transnoentities("TicketShowCompanyLogoHelp"));
    print '</td>';
    print '</tr>';

	// GP/UT Hide ref
	print '<tr class="oddeven"><td>' . $langs->transnoentities("TicketDigiriskElementHideRef") . '</td>';
	print '<td class="center">';
	print digiriskdolibarr_tuto_image('ticket_sst', 'hide_ref', $langs->transnoentities("TicketDigiriskElementHideRef"));
	print '</td>';
	print '<td class="center">';
	print saturne_constant_onoff('DIGIRISKDOLIBARR_TICKET_DIGIRISKELEMENT_HIDE_REF', $permissiontowrite);
	print '</td>';
	print '<td class="center">';
	print '';
	print '</td>';
	print '<td class="center">';
	print $form->textwithpicto('', $langs->transnoentities("TicketDigiriskElementHideRefHelp"));
	print '</td>';
	print '</tr>';

    // Location input mode of the register form (#4732)
    print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
    print '<input type="hidden" name="token" value="' . newToken() . '">';
    print '<input type="hidden" name="action" value="set_ticket_location_input_mode">';
    print '<input type="hidden" name="page_y">';

    $locationInputModes = [
        'free'     => $langs->transnoentities('TicketLocationInputModeFree'),
        'list'     => $langs->transnoentities('TicketLocationInputModeList'),
        'listfree' => $langs->transnoentities('TicketLocationInputModeListFree')
    ];

    print '<tr class="oddeven"><td>' . $langs->transnoentities('TicketLocationInputMode') . '</td>';
    print '<td class="center"></td>';
    print '<td class="center">';
    print $form->selectarray('location_input_mode', $locationInputModes, digiriskdolibarr_ticket_location_input_mode(), 0, 0, 0, '', 0, 0, 0, '', 'minwidth200');
    print '</td>';
    print '<td class="center">';
    print '<input type="submit" class="button reposition" value="' . $langs->transnoentities('Save') . '">';
    print '</td>';
    print '<td class="center">';
    print $form->textwithpicto('', $langs->transnoentities('TicketLocationInputModeHelp'));
    print '</td>';
    print '</tr>';
    print '</form>';

    // The dictionary feeds the list modes, and the import saves retyping the locations of an existing base
    print '<tr class="oddeven"><td>' . $langs->transnoentities('TicketLocationDictionary') . '</td>';
    print '<td class="center"></td>';
    print '<td class="center">';
    print count(digiriskdolibarr_ticket_location_dictionary());
    print ' <a href="' . DOL_URL_ROOT . '/admin/dict.php?mainmenu=home" target="_blank" class="wpeo-tooltip-event" aria-label="' . $langs->trans('ConfigDico') . '">' . img_picto('', 'globe') . '</a>';
    print '</td>';
    print '<td class="center">';
    print '<a class="button reposition" href="' . $_SERVER['PHP_SELF'] . '?action=import_ticket_locations&token=' . newToken() . '">' . $langs->transnoentities('ImportExistingTicketLocations') . '</a>';
    print '</td>';
    print '<td class="center">';
    print $form->textwithpicto('', $langs->transnoentities('ImportExistingTicketLocationsHelp'));
    print '</td>';
    print '</tr>';

    // Geolocation of the declarant, off by default : it needs HTTPS and the consent of the declarant
    print '<tr class="oddeven"><td>' . $langs->transnoentities('TicketLocationGeoloc') . '</td>';
    print '<td class="center"></td>';
    print '<td class="center">';
    print saturne_constant_onoff('DIGIRISKDOLIBARR_TICKET_LOCATION_GEOLOC', $permissiontowrite);
    print '</td>';
    print '<td class="center">';
    print '';
    print '</td>';
    print '<td class="center">';
    print $form->textwithpicto('', $langs->transnoentities('TicketLocationGeolocHelp'));
    print '</td>';
    print '</tr>';

	if (isModEnabled('multicompany')) {
		//Page de sélection de l'entité
		print '<tr class="oddeven"><td>' . $langs->transnoentities("ShowSelectorOnTicketPublicInterface") . '</td>';
		print '<td class="center"></td>';
		print '<td class="center">';
		// The constant is shared by every entity, so it keeps the ajax component and only asks for the zero instead of the deletion.
		// That component only answers to administrators: the switch is disabled for the others
		print ajax_constantonoff('DIGIRISKDOLIBARR_SHOW_MULTI_ENTITY_SELECTOR_ON_TICKET_PUBLIC_INTERFACE', [], 0, 0, 0, 0, 2, 0, 1, '', '', 'inline-block', 0, '', empty($user->admin) ? 1 : 0);
		print '</a>';
		print '</td>';
		print '<td class="center">';
		print '';
		print '</td>';
		print '<td class="center">';
		print $form->textwithpicto('', $langs->transnoentities("ShowSelectorOnTicketPublicInterfaceHelp"));
		print '</td>';
		print '</tr>';

		// The page without entity lists every entity, so every client of a partner (#4489): it can list none, each
		// declarant then coming through the link of their own entity. Shared by every entity, as the switch above
		print '<tr class="oddeven"><td>' . $langs->transnoentities('HideEntitiesOnTicketPublicInterface') . '</td>';
		print '<td class="center"></td>';
		print '<td class="center">';
		print ajax_constantonoff('DIGIRISKDOLIBARR_TICKET_PUBLIC_INTERFACE_HIDE_ENTITIES', [], 0, 0, 0, 0, 2, 0, 1, '', '', 'inline-block', 0, '', empty($user->admin) ? 1 : 0);
		print '</td>';
		print '<td class="center"></td>';
		print '<td class="center">';
		print $form->textwithpicto('', $langs->transnoentities('HideEntitiesOnTicketPublicInterfaceHelp'));
		print '</td>';
		print '</tr>';
	}

	//Envoi d'emails automatique
	print '<tr class="oddeven"><td>' . $langs->transnoentities("SendEmailOnTicketSubmit") . '</td>';
	print '<td class="center"></td>';
	print '<td class="center">';
	print saturne_constant_onoff('DIGIRISKDOLIBARR_SEND_EMAIL_ON_TICKET_SUBMIT', $permissiontowrite);
	print '</td>';
	print '<td class="center">';
	print '';
	print '</td>';
	print '<td class="center">';
	print $form->textwithpicto('', $langs->transnoentities("SendEmailOnTicketSubmitHelp"));
	print '</td>';
	print '</tr>';

	//Email to send ticket submitted
	print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '">';
	print '<input type="hidden" name="token" value="' . newToken() . '">';
	print '<input type="hidden" name="action" value="setEmails">';
	print '<input type="hidden" name="backtopage" value="' . $backtopage . '">';
    print '<input type="hidden" name="page_y">';

	print '<tr class="oddeven"><td>' . $langs->transnoentities("SendEmailTo") . '</td>';
	print '<td class="center"></td>';
	print '<td class="center">';
	// One address per line, easier to read and to change than a single line of addresses (#3013)
	$emailsToShow = $emailsToShow ?? implode("\n", preg_split('/[;,\s]+/', getDolGlobalString('DIGIRISKDOLIBARR_TICKET_SUBMITTED_SEND_MAIL_TO'), -1, PREG_SPLIT_NO_EMPTY) ?: []);
	print '<textarea name="emails" id="emails" rows="' . ROWS_3 . '" class="quatrevingtpercent">' . dol_escape_htmltag($emailsToShow, 0, 1) . '</textarea>';
	print '</td>';
	print '<td class="center">';
	print '<input type="submit" class="button reposition" value="'. $langs->transnoentities('Save').'">';
	print '</td>';
	print '<td class="center">';
	print $form->textwithpicto('', $langs->transnoentities("MultipleEmailsSeparator"));
	print '</td>';
	print '</tr>';

	// Modele d'email de ce mail de declaration - issue #5235. Vide : le contenu historique,
	// ecrit en dur dans le trigger, est conserve
	print '<tr class="oddeven"><td>' . $langs->transnoentities('TicketSubmittedMailModel') . '</td>';
	print '<td class="center"></td>';
	print '<td class="center">';
	print $form::selectarray('ticket_submitted_mail_model', digiriskdolibarr_ticket_mail_models(), getDolGlobalString('DIGIRISKDOLIBARR_TICKET_SUBMITTED_MAIL_MODEL'));
	print '</td>';
	print '<td class="center"></td>';
	print '<td class="center">';
	print $form->textwithpicto('', $langs->transnoentities('TicketSubmittedMailModelHelp'));
	print '</td>';
	print '</tr>';
	print '</form>';

	print '</div>';

	// Click on a tuto image to display it full size
	digiriskdolibarr_tuto_overlay();

    // Locations attached to a GP/UT (#5176). The core dictionary page renders a raw text input for
    // a column it does not know, so the association is made here, where a real selector fits
    $locationRecords = digiriskdolibarr_ticket_location_records();
    if (!empty($locationRecords)) {
        dol_include_once('/digiriskdolibarr/class/digiriskelement.class.php');

        $locationElement       = new DigiriskElement($db);
        $locationElementList   = $locationElement->fetchDigiriskElementFlat(0);
        $locationElementLabels = [];
        if (is_array($locationElementList)) {
            foreach ($locationElementList as $locationElementLine) {
                $locationElementObject = $locationElementLine['object'] ?? null;
                if (empty($locationElementObject->id)) {
                    continue;
                }

                // The option label is escaped by selectarray, so the tree depth is shown with
                // plain characters instead of the usual non breaking spaces
                $locationElementLabels[$locationElementObject->id] = str_repeat('- ', (int) ($locationElementLine['depth'] ?? 0)) . $locationElementObject->ref . ' - ' . $locationElementObject->label;
            }
        }

        print load_fiche_titre($langs->transnoentities('TicketLocationElements'), '', '');

        print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
        print '<input type="hidden" name="token" value="' . newToken() . '">';
        print '<input type="hidden" name="action" value="set_ticket_location_elements">';
        print '<input type="hidden" name="page_y">';

        print '<div class="div-table-responsive-no-min">';
        print '<table class="noborder centpercent">';
        print '<tr class="liste_titre">';
        print '<td>' . $langs->transnoentities('Location') . '</td>';
        print '<td>' . $langs->transnoentities('GP/UT') . '</td>';
        print '</tr>';

        foreach ($locationRecords as $locationRecord) {
            print '<tr class="oddeven">';
            print '<td>' . dol_escape_htmltag($langs->transnoentities($locationRecord->label)) . '</td>';
            print '<td>' . $form->selectarray('location_element[' . $locationRecord->rowid . ']', $locationElementLabels, $locationRecord->fk_digiriskelement, $langs->transnoentities('AllGPUT'), 0, 0, '', 0, 0, 0, '', 'minwidth200 maxwidth300') . '</td>';
            print '</tr>';
        }

        print '</table>';
        print '</div>';
        print '<div class="tabsAction reposition"><button type="submit" class="butAction">' . $langs->trans('Save') . '</button></div>';
        print '</form>';

        print '<div class="opacitymedium">' . $langs->transnoentities('TicketLocationElementsHelp') . '</div>';
    }

    // Multi company ticket public interface config
    print load_fiche_titre($langs->transnoentities('MultiCompanyTicketPublicInterfaceConfig'), '', '');

    print '<form method="post" action="' . $_SERVER['PHP_SELF'] . '">';
    print '<input type="hidden" name="token" value="' . newToken() . '">';
    print '<input type="hidden" name="action" value="set_multi_company_ticket_public_interface">';
    print '<input type="hidden" name="page_y">';

    print '<table class="noborder centpercent">';
    print '<tr class="liste_titre">';
    print '<td>' . $langs->trans('Parameters') . '</td>';
    print '<td>' . $langs->trans('Description') . '</td>';
    print '<td class="center">' . $langs->trans('Action') . '</td>';
    print '</tr>';

    // Multi company ticket public interface title
    $multiCompanyTicketPublicInterfaceTitle = $langs->transnoentities(getDolGlobalString('DIGIRISKDOLIBARR_TICKET_MULTI_COMPANY_PUBLIC_INTERFACE_TITLE')) ?: $langs->transnoentities('WelcomeToPublicTicketInterface');
    print '<tr class="oddeven"><td>' . $langs->trans('Title') . '</td>';
    print '<td>';
    $dolEditor = new DolEditor('multiCompanyTicketPublicInterfaceTitle', $multiCompanyTicketPublicInterfaceTitle, '100%', 120, 'dolibarr_details', '', false, true, $conf->global->FCKEDITOR_ENABLE_MAIL, ROWS_2, 70);
    $dolEditor->Create();
    print digiriskdolibarr_ticket_public_label_languages_inputs('DIGIRISKDOLIBARR_TICKET_MULTI_COMPANY_PUBLIC_INTERFACE_TITLE', 'multiCompanyTicketPublicInterfaceTitle', true);
    print '</td><td class="center">';
    print $form->buttonsSaveCancel('Save', '', [], 1, 'reposition');
    print '</td></tr>';

    // Multi company ticket public interface subtitle
    $multiCompanyTicketPublicInterfaceSubtitle = $langs->transnoentities(getDolGlobalString('DIGIRISKDOLIBARR_TICKET_MULTI_COMPANY_PUBLIC_INTERFACE_SUBTITLE')) ?: $langs->transnoentities('PleaseSelectAnEntity');
    print '<tr class="oddeven"><td>' . $langs->trans('Subtitle') . '</td>';
    print '<td>';
    $dolEditor = new DolEditor('multiCompanyTicketPublicInterfaceSubtitle', $multiCompanyTicketPublicInterfaceSubtitle, '100%', 120, 'dolibarr_details', '', false, true, $conf->global->FCKEDITOR_ENABLE_MAIL, ROWS_2, 70);
    $dolEditor->Create();
    print digiriskdolibarr_ticket_public_label_languages_inputs('DIGIRISKDOLIBARR_TICKET_MULTI_COMPANY_PUBLIC_INTERFACE_SUBTITLE', 'multiCompanyTicketPublicInterfaceSubtitle', true);
    print '</td><td class="center">';
    print $form->buttonsSaveCancel('Save', '', [], 1, 'reposition');
    print '</td></tr>';
    print '</table>';
    print '</form>';

	// Project
	if (isModEnabled('project')) {
		print load_fiche_titre($langs->transnoentities("LinkedProject"), '', '');

		print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '" name="project_form">';
		print '<input type="hidden" name="token" value="' . newToken() . '">';
		print '<input type="hidden" name="action" value="update">';
        print '<input type="hidden" name="page_y">';
		print '<table class="noborder centpercent editmode">';
		print '<tr class="liste_titre">';
		print '<td>' . $langs->transnoentities("Name") . '</td>';
		print '<td>' . $langs->transnoentities("SelectProject") . '</td>';
		print '<td>' . $langs->transnoentities("Action") . '</td>';
		print '</tr>';

		$langs->load("projects");
		print '<tr class="oddeven"><td><label for="TSProject">' . $langs->transnoentities("TSProject") . '</label></td><td>';
		$numprojet = $formproject->select_projects(-1,  $conf->global->DIGIRISKDOLIBARR_TICKET_PROJECT, 'TSProject', 0, 0, 0, 0, 0, 0, 0, '', 0, 0, 'maxwidth500');
		print ' <a href="' . DOL_URL_ROOT . '/projet/card.php?&action=create&status=1&backtopage=' . urlencode($_SERVER["PHP_SELF"] . '?action=create') . '"><span class="fa fa-plus-circle valignmiddle" title="' . $langs->transnoentities("AddProject") . '"></span></a>';
		print '<td><input type="submit" class="button reposition" name="save" value="' . $langs->transnoentities("Save") . '">';
		print '</td></tr>';

		print '</table>';
		print '</form>';
	}

    // Project
    print load_fiche_titre($langs->transnoentities('UserGroup'), '', '');

    print '<table class="noborder centpercent editmode">';
    print '<tr class="liste_titre">';
    print '<td>' . $langs->transnoentities('Parameter') . '</td>';
    print '<td>' . $langs->transnoentities('Description') . '</td>';
    print '<td>' . $langs->transnoentities('Value') . '</td>';
    print '<td>' . $langs->transnoentities('Action') . '</td>';
    print '</tr>';

    print '<tr class="oddeven"><td><label for="userGroup">' . $langs->transnoentities('UserGroup') . '</label></td>';
	print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '" name="user_group_form">';
    print '<input type="hidden" name="token" value="' . newToken() . '">';
    print '<input type="hidden" name="action" value="update_user_group">';
    print '<td>' . $langs->transnoentities('Choix du groupe d\'affectation des utilisateurs') . '</td>';
    print '<td>' . $form->select_dolgroups(getDolGlobalInt('DIGIRISKDOLIBARR_TICKET_USER_GROUP_ID_FOR_USER_ASSIGN'),  'userGroup', 1, 0, 0, 0, 0, 0, 0, 'maxwidth500') . '</td>';
    //print ' <a href="' . DOL_URL_ROOT . '/projet/card.php?&action=create&status=1&backtopage=' . urlencode($_SERVER["PHP_SELF"] . '?action=create') . '"><span class="fa fa-plus-circle valignmiddle" title="' . $langs->transnoentities("AddProject") . '"></span></a>';
    print '<td><input type="submit" class="button reposition" name="save" value="' . $langs->transnoentities('Save') . '">';
    print '</td></form></tr>';

	print '<tr class="oddeven" id="userGroup"><td><label for="userGroup">' . $langs->transnoentities('DefaultUserGroup') . '</label></td>';
	print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '" name="user_default_group_form">';
    print '<input type="hidden" name="token" value="' . newToken() . '">';
    print '<input type="hidden" name="action" value="update_user_default_group">';
    print '<td>' . $langs->transnoentities('DefaultUserGroupDescription') . '</td>';
    print '<td>' . $form->select_dolgroups(getDolGlobalInt('DIGIRISKDOLIBARR_TICKET_DEFAULT_USER_GROUP'),  'userDefaultGroup', 1, 0, 0, 0, 0, 0, 0, 'maxwidth500') . '</td>';
    //print ' <a href="' . DOL_URL_ROOT . '/projet/card.php?&action=create&status=1&backtopage=' . urlencode($_SERVER["PHP_SELF"] . '?action=create') . '"><span class="fa fa-plus-circle valignmiddle" title="' . $langs->transnoentities("AddProject") . '"></span></a>';
    print '<td><input type="submit" class="button reposition" name="save" value="' . $langs->transnoentities('Save') . '">';
    print '</td></form></tr>';

    print '</table>';

	print load_fiche_titre($langs->transnoentities("TicketCategories"), '', '', 0, 'TicketCategories');

	print '<div class="div-table-responsive-no-min">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>' . $langs->transnoentities("Parameters") . '</td>';
	print '<td class="center">' . $langs->transnoentities("Status") . '</td>';
	print '<td class="center">' . $langs->transnoentities("Action") . '</td>';
	print '<td class="center">' . $langs->transnoentities("ShortInfo") . '</td>';
	print '</tr>';

	//Categories generation
	print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '">';
	print '<input type="hidden" name="token" value="' . newToken() . '">';
	print '<input type="hidden" name="action" value="generateCategories">';
	print '<input type="hidden" name="backtopage" value="' . $backtopage . '">';
    print '<input type="hidden" name="page_y">';

	print '<tr class="oddeven"><td>' . $langs->transnoentities("GenerateTicketCategories") . '<sup><a href="https://wiki.dolibarr.org/index.php?title=Module_Digirisk#DigiRisk_-_Registre_de_s.C3.A9curit.C3.A9_et_Tickets" target="_blank" > 1</a></sup></td>';
	print '<td class="center">';
	print $conf->global->DIGIRISKDOLIBARR_TICKET_CATEGORIES_CREATED ? $langs->transnoentities('AlreadyGenerated') : $langs->transnoentities('NotCreated');
	print '</td>';
	print '<td class="center">';
	print $conf->global->DIGIRISKDOLIBARR_TICKET_CATEGORIES_CREATED ? '<a type="" class=" butActionRefused" value="">'.$langs->transnoentities('Create') .'</a>' : '<input type="submit" class="button reposition" value="'.$langs->transnoentities('Create') .'">' ;
	print '</td>';

	print '<td class="center">';
	print $form->textwithpicto('', $langs->transnoentities("CategoriesGeneration"));
	print '</td>';
	print '</tr>';
	print '</form>';

	//Set default main category
	print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '">';
	print '<input type="hidden" name="token" value="' . newToken() . '">';
	print '<input type="hidden" name="action" value="setMainCategory">';
	print '<input type="hidden" name="backtopage" value="' . $backtopage . '">';
    print '<input type="hidden" name="page_y">';

	print '<tr class="oddeven"><td>' . $langs->transnoentities("MainCategory") . '</td>';
	print '<td class="center">';
	print $formother->select_categories('ticket', $conf->global->DIGIRISKDOLIBARR_TICKET_MAIN_CATEGORY,'mainCategory');
	print '</td>';

	print '<td class="center">';
	print '<input type="submit" class="button reposition" value="'. $langs->transnoentities('Save').'">';
	print '</td>';

	print '<td class="center">';
	print $form->textwithpicto('', $langs->transnoentities("MainCategorySetting"));
	print '</td>';
	print '</tr>';
	print '</form>';

	//Set parent category label
	print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '">';
	print '<input type="hidden" name="token" value="' . newToken() . '">';
	print '<input type="hidden" name="action" value="setParentCategoryLabel">';
	print '<input type="hidden" name="backtopage" value="' . $backtopage . '">';
    print '<input type="hidden" name="page_y">';

	print '<tr class="oddeven"><td>' . $langs->transnoentities("ParentCategoryLabel") . '<sup><a href="https://wiki.dolibarr.org/index.php?title=Module_Digirisk#DigiRisk_-_Registre_de_s.C3.A9curit.C3.A9_et_Tickets" target="_blank" > 2</a></sup></td>';
	print '<td class="center">';
	print '<input name="parentCategoryLabel" value="'. dol_escape_htmltag(getDolGlobalString('DIGIRISKDOLIBARR_TICKET_PARENT_CATEGORY_LABEL')) .'">';
	print digiriskdolibarr_ticket_public_label_languages_inputs('DIGIRISKDOLIBARR_TICKET_PARENT_CATEGORY_LABEL', 'parentCategoryLabel');
	print '</td>';

	print '<td class="center">';
	print '<input type="submit" class="button reposition" value="'. $langs->transnoentities('Save').'">';
	print '</td>';

	print '<td class="center">';
	print $form->textwithpicto('', $langs->transnoentities("ParentCategorySetting"));
	print '</td>';
	print '</tr>';
	print '</form>';

	//Set child category label
	print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '">';
	print '<input type="hidden" name="token" value="' . newToken() . '">';
	print '<input type="hidden" name="action" value="setChildCategoryLabel">';
	print '<input type="hidden" name="backtopage" value="' . $backtopage . '">';
    print '<input type="hidden" name="page_y">';

	print '<tr class="oddeven"><td>' . $langs->transnoentities("ChildCategoryLabel") . '<sup><a href="https://wiki.dolibarr.org/index.php?title=Module_Digirisk#DigiRisk_-_Registre_de_s.C3.A9curit.C3.A9_et_Tickets" target="_blank" > 3</a></sup></td>';
	print '<td class="center">';
	print '<input name="childCategoryLabel" value="'. dol_escape_htmltag(getDolGlobalString('DIGIRISKDOLIBARR_TICKET_CHILD_CATEGORY_LABEL')) .'">';
	print digiriskdolibarr_ticket_public_label_languages_inputs('DIGIRISKDOLIBARR_TICKET_CHILD_CATEGORY_LABEL', 'childCategoryLabel');
	print '</td>';

	print '<td class="center">';
	print '<input type="submit" class="button reposition" value="'. $langs->transnoentities('Save').'">';
	print '</td>';

	print '<td class="center">';
	print $form->textwithpicto('', $langs->transnoentities("ChildCategorySetting"));
	print '</td>';
	print '</tr>';
	print '</form>';

	print '</table>';
	print '</div>';

	// Extrafields generation
	print load_fiche_titre($langs->transnoentities("TicketExtrafields"), '', '');

	print '<div class="div-table-responsive-no-min">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>' . $langs->transnoentities("Parameters") . '</td>';
	print '<td class="center">' . $langs->transnoentities("Status") . '</td>';
	print '<td class="center">' . $langs->transnoentities("Action") . '</td>';
	print '<td class="center">' . $langs->transnoentities("ShortInfo") . '</td>';
	print '</tr>';

	print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '">';
	print '<input type="hidden" name="token" value="' . newToken() . '">';
	print '<input type="hidden" name="action" value="generateExtrafields">';
	print '<input type="hidden" name="backtopage" value="' . $backtopage . '">';
    print '<input type="hidden" name="page_y">';

	print '<tr class="oddeven"><td>' . $langs->transnoentities("GenerateExtrafields") . '<sup><a href="https://wiki.dolibarr.org/index.php?title=Module_Digirisk#DigiRisk_-_Registre_de_s.C3.A9curit.C3.A9_et_Tickets" target="_blank" > 4</a></sup></td>';
	print '<td class="center">';
	print dolibarr_get_const($db, 'DIGIRISKDOLIBARR_TICKET_EXTRAFIELDS', 0) ? $langs->transnoentities('AlreadyGenerated') : $langs->transnoentities('NotCreated');
	print '</td>';
	print '<td class="center">';
    if (dolibarr_get_const($db, 'DIGIRISKDOLIBARR_TICKET_EXTRAFIELDS', 0)) {
        // Generating them a second time is refused, but the button used to be a dead link : it now
        // opens the register configuration of the main category, the page where the ticket
        // extrafields are listed, ordered, shown, made required and created (issue #4714)
        $mainCategoryId = getDolGlobalInt('DIGIRISKDOLIBARR_TICKET_MAIN_CATEGORY');
        if ($mainCategoryId > 0) {
            $extrafieldsConfigUrl = dol_buildpath('/digiriskdolibarr/view/ticket/category_config.php', 1) . '?id=' . $mainCategoryId . '&type=ticket';
            print '<a class="butAction" href="' . dol_sanitizeUrl($extrafieldsConfigUrl) . '">' . $langs->transnoentities('ConfigureExtrafields') . '</a>';
        } else {
            print $form->textwithpicto('<span class="butActionRefused">' . $langs->transnoentities('ConfigureExtrafields') . '</span>', $langs->transnoentities('MainCategoryNotSet'));
        }
    } else {
        print '<input type="submit" class="button reposition" value="' . $langs->transnoentities('Create') . '">';
    }
	print '</td>';

	print '<td class="center">';
	print $form->textwithpicto('', $langs->transnoentities("ExtrafieldsGeneration"));
	print '</td>';
	print '</tr>';
	print '</form>';

	print '</table>';
	print '</div>';

	// Entity QR Code generation
	print load_fiche_titre($langs->transnoentities("CompanyQRCodeGeneration"), '', '');

	$qrCodePath = $conf->digiriskdolibarr->multidir_output[$conf->entity?:1] . "/ticketqrcode/";
	$QRCodeList = dol_dir_list($qrCodePath);
	if (is_array($QRCodeList) && !empty($QRCodeList)) {
		$QRCode = array_shift($QRCodeList);
	} else {
		$QRCode = array();
	}

	print '<div class="div-table-responsive-no-min">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>' . $langs->transnoentities("Parameters") . '</td>';
	print '<td class="center">' . $langs->transnoentities("Status") . '</td>';
	print '<td class="center">' . $langs->transnoentities("Action") . '</td>';
	print '<td class="center">' . $langs->transnoentities("ShortInfo") . '</td>';
	print '</tr>';

	print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '">';
	print '<input type="hidden" name="token" value="' . newToken() . '">';
	print '<input type="hidden" name="action" value="generateQRCode">';
	print '<input type="hidden" name="backtopage" value="' . $backtopage . '">';
    print '<input type="hidden" name="page_y">';

	print '<tr class="oddeven"><td>' . $langs->transnoentities("GenerateQRCode") . '</td>';

	print '<input type="hidden" name="qrcode_type" value="current">';

	print '<td class="center">';
	print array_key_exists('fullname', $QRCode) ? $langs->transnoentities('QRCodeAlreadyGenerated') : $langs->transnoentities('NotGenerated');
	print '</td>';
	print '<td class="center">';
	if (array_key_exists('fullname', $QRCode)) {
		$urladvanced = getAdvancedPreviewUrl('digiriskdolibarr', 'ticketqrcode/' . $QRCode['name']);
		// File date in the URL: the browser shows the regenerated image, not its cached copy
		$qrCodeVersion = '&t=' . dol_filemtime($QRCode['fullname']);
		print '<a class="clicked-photo-preview" href="'. $urladvanced .'">' . '<img width="200" src="'.dol_buildpath('/digiriskdolibarr/documents/viewimage.php', 1) . '?modulepart=digiriskdolibarr&entity=' . $conf->entity . '&file=' . 'ticketqrcode/' . $QRCode['name'] . $qrCodeVersion . '" alt="' . $langs->transnoentities("TicketPublicInterfaceQRCode") . '"></a>';
		print '<a id="download" href="'.dol_buildpath('/digiriskdolibarr/documents/viewimage.php', 1) . '?modulepart=digiriskdolibarr&entity=' . $conf->entity . '&file=' . 'ticketqrcode/' . $QRCode['name'] . $qrCodeVersion . '" download="'.dol_buildpath('/digiriskdolibarr/documents/viewimage.php', 1) . '?modulepart=digiriskdolibarr&entity=' . $conf->entity . '&file=' . 'ticketqrcode/' . $QRCode['name'] .'"><i class="fas fa-download"></i></a>';
		print digiriskdolibarr_ticket_qrcode_url_notice('current');
		// Regenerating rewrites the PNG: a QR code generated before #5916 encodes a wrong URL or size
		print '<br><input type="submit" class="button reposition smallpaddingimp" value="' . $langs->transnoentities('RegenerateQRCode') . '">';
	} else {
		print '<input type="submit" class="button reposition" value="'.$langs->transnoentities('Generate') .'">' ;
	}
	print '</td>';

	print '<td class="center minwidth800">';
	print $form->textwithpicto('', $langs->transnoentities("QRCodeGeneration"));
	print '</td>';
	print '</tr>';
	print '</form>';

	if (isModEnabled('multicompany')) {

		// Multi Entity QR Code generation
		print load_fiche_titre($langs->transnoentities("MultiCompanyQRCodeGeneration"), '', '');

		$qrCodePath = DOL_DATA_ROOT . "/digiriskdolibarr/multicompany/ticketqrcode/";
		$QRCodeList = dol_dir_list($qrCodePath);

		if (is_array($QRCodeList) && !empty($QRCodeList)) {
			$QRCode = array_shift($QRCodeList);
		} else {
			$QRCode = array();
		}

		print '<div class="div-table-responsive-no-min">';
		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre">';
		print '<td>' . $langs->transnoentities("Parameters") . '</td>';
		print '<td class="center">' . $langs->transnoentities("Status") . '</td>';
		print '<td class="center">' . $langs->transnoentities("Action") . '</td>';
		print '<td class="center">' . $langs->transnoentities("ShortInfo") . '</td>';
		print '</tr>';

		print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '">';
		print '<input type="hidden" name="token" value="' . newToken() . '">';
		print '<input type="hidden" name="action" value="generateQRCode">';
		print '<input type="hidden" name="backtopage" value="' . $backtopage . '">';
        print '<input type="hidden" name="page_y">';

		print '<tr class="oddeven"><td>' . $langs->transnoentities("GenerateQRCode") . '</td>';

		print '<input type="hidden" name="qrcode_type" value="multicompany">';

		print '<td class="center">';
		print array_key_exists('fullname', $QRCode) ? $langs->transnoentities('QRCodeAlreadyGenerated') : $langs->transnoentities('NotGenerated');
		print '</td>';
		print '<td class="center">';
		if (array_key_exists('fullname', $QRCode)) {
			// The shared code is stored with the documents of the main entity: its preview opened the code of the entity (#4460)
			$urladvanced = getAdvancedPreviewUrl('digiriskdolibarr', 'multicompany/ticketqrcode/' . $QRCode['name'], 0, 'entity=1');
			// File date in the URL: the browser shows the regenerated image, not its cached copy
			$qrCodeVersion = '&t=' . dol_filemtime($QRCode['fullname']);
			print '<a class="clicked-photo-preview" href="'. $urladvanced .'">' . '<img width="200" src="'.dol_buildpath('/digiriskdolibarr/documents/viewimage.php', 1) . '?modulepart=digiriskdolibarr&entity=1&file=' . 'multicompany/ticketqrcode/' . $QRCode['name'] . $qrCodeVersion . '" alt="' . $langs->transnoentities("MultiEntityTicketPublicInterfaceQRCode") . '"></a>';
			print '<a id="download" href="'.dol_buildpath('/digiriskdolibarr/documents/viewimage.php', 1) . '?modulepart=digiriskdolibarr&entity=1&file=' . 'multicompany/ticketqrcode/' . $QRCode['name'] . $qrCodeVersion . '" download="'.dol_buildpath('/digiriskdolibarr/documents/viewimage.php', 1) . '?modulepart=digiriskdolibarr'. '&file=' . 'multicompany/ticketqrcode/' . $QRCode['name'] .'"><i class="fas fa-download"></i></a>';
			print digiriskdolibarr_ticket_qrcode_url_notice('multicompany');
			// Regenerating rewrites the PNG: a QR code generated before #5916 encodes a wrong URL or size
			print '<br><input type="submit" class="button reposition smallpaddingimp" value="' . $langs->transnoentities('RegenerateQRCode') . '">';
		} else {
			print '<input type="submit" class="button reposition" value="'.$langs->transnoentities('Generate') .'">' ;
		}
		print '</td>';

		print '<td class="center minwidth800">';
		print $form->textwithpicto('', $langs->transnoentities("QRCodeGeneration"));
		print '</td>';
		print '</tr>';
		print '</form>';
	}

	print '</table>';
	print '</div>';
	print '<span class="opacitymedium">' . $langs->transnoentities("TicketPublicInterfaceConfigDocumentation") . '</span> : <a href="https://wiki.dolibarr.org/index.php?title=Module_Digirisk#DigiRisk_-_Registre_de_s.C3.A9curit.C3.A9_et_Tickets" target="_blank" >' . $langs->transnoentities('DigiriskDocumentation') . '</a>';
}

print load_fiche_titre($langs->transnoentities("TicketDocumentsConfig"), '', '');

print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->transnoentities("Parameters") . '</td>';
print '<td class="center">' . $langs->transnoentities("Value") . '</td>';
print '<td class="center">' . $langs->transnoentities("Action") . '</td>';
print '<td class="center">' . $langs->transnoentities("ShortInfo") . '</td>';
print '</tr>';

// Set ticket categories printed in documents
print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="setTicketCategoriesInDocuments">';
print '<input type="hidden" name="backtopage" value="' . $backtopage . '">';
print '<input type="hidden" name="page_y">';

$ticketCategories            = $form->select_all_categories(Categorie::TYPE_TICKET, null, 'parent', null, null, 1);
$ticketCategoriesInDocuments = array_filter(explode(',', getDolGlobalString('DIGIRISKDOLIBARR_TICKET_DOCUMENT_CATEGORIES')));

print '<tr class="oddeven"><td>' . $langs->transnoentities("TicketCategoriesInDocuments") . '</td>';
print '<td class="center">';
print img_picto('', 'category', 'class="pictofixedwidth"') . $form->multiselectarray('documentCategories', $ticketCategories, $ticketCategoriesInDocuments, 0, 0, 'minwidth200 maxwidth400');
print '</td>';

print '<td class="center">';
print '<input type="submit" class="button reposition" value="' . $langs->transnoentities('Save') . '">';
print '</td>';

print '<td class="center">';
print $form->textwithpicto('', $langs->transnoentities("TicketCategoriesInDocumentsSetting"));
print '</td>';
print '</tr>';
print '</form>';

print '</table>';
print '</div>';

print load_fiche_titre($langs->transnoentities("TicketStatistics"), '', '');

$comparators = [
    'less' => $langs->trans('Inferior'),
    'more' => $langs->trans('Superior')
];
$range = [
    'days' => $langs->trans('Days'),
    'weeks' => $langs->trans('Weeks'),
    'months' => $langs->trans('Months'),
    'years' => $langs->trans('Years')
];

$accidentWorkStopTimeRangesJson = $conf->global->DIGIRISKDOLIBARR_TICKET_STATISTICS_ACCIDENT_TIME_RANGE;
$accidentWorkStopTimeRanges     = json_decode($accidentWorkStopTimeRangesJson, true);

print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->transnoentities("RangeLabel") . '</td>';
print '<td>' . $langs->transnoentities("Comparator") . '</td>';
print '<td>' . $langs->transnoentities("RangeNumber") . '</td>';
print '<td>' . $langs->transnoentities("TimeRange") . '</td>';
print '<td>' . $langs->transnoentities("Action") . '</td>';
print '</tr>';

// Existing constraints
if (is_array($accidentWorkStopTimeRanges) && !empty($accidentWorkStopTimeRanges)) {
    foreach ($accidentWorkStopTimeRanges as $rangeName => $rangeConstraint) {
        if (strstr($rangeConstraint, ':')) {
            $rangeConstraintDetails = explode(':', $rangeConstraint);
            $rangeComparator        = $rangeConstraintDetails[0] == 'less' ? $langs->trans('LessThan') : $langs->trans('MoreThan');
            $rangeNumber            = $rangeConstraintDetails[1];
            $rangeUnit              = $langs->trans(ucfirst($rangeConstraintDetails[2]));
        }
        print '<tr>';
        print '<td>';
        print $langs->transnoentities($rangeName);
        print '</td>';
        print '<td>';
        print $rangeComparator;
        print '</td>';
        print '<td>';
        print $rangeNumber;
        print '</td>';
        print '<td>';
        print $rangeUnit;
        print '</td>';
        print '<td>';
        print '<a href="'. $_SERVER['PHP_SELF'] . '?action=deleteTimeRange&token=' . newToken() . '&value=' . $rangeName.'" class="wpeo-button button-grey reposition">';
        print '<i class="fas fa-trash"></i>';
        print '</a>';
        print '</td>';
    }
}

// Add new constraint
print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="createTimeRange">';
print '<input type="hidden" name="backtopage" value="' . $backtopage . '">';
print '<input type="hidden" name="page_y">';
print '<tr>';
print '<td>';
print '<input type="text" name="range_label" />';
print '</td>';
print '<td>';
print $form::selectarray('comparator', $comparators);
print '</td>';
print '<td>';
print '<input type="number" min="0" name="range_value" />';
print '</td>';
print '<td>';
print $form::selectarray('time_range', $range);
print '</td>';
print '<td>';
print '<button type="submit" class="wpeo-button button-blue reposition"><i class="fas fa-plus"></i></button>';
print '</td>';
print '</td>';
print '</tr>';
print '</form>';

// End of page
llxFooter();
$db->close();
