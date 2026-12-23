<?php
/* Copyright (C) 2021-2025 EVARISK <technique@evarisk.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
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
 * \file    public/ticket/create_ticket.php
 * \ingroup digiriskdolibarr
 * \brief   Ticket creation form for public interface
 */

if ( ! defined('NOTOKENRENEWAL')) define('NOTOKENRENEWAL', '1');
if ( ! defined('NOREQUIREMENU'))  define('NOREQUIREMENU', '1');
if ( ! defined('NOREQUIREHTML'))  define('NOREQUIREHTML', '1');
if ( ! defined('NOLOGIN'))        define("NOLOGIN", 1); // This means this output page does not require to be logged.
if ( ! defined('NOCSRFCHECK'))    define("NOCSRFCHECK", 1); // We accept to go on this page from external web site.
if ( ! defined('NOIPCHECK'))      define('NOIPCHECK', '1'); // Do not check IP defined into conf $dolibarr_main_restrict_ip
if ( ! defined('NOBROWSERNOTIF')) define('NOBROWSERNOTIF', '1');

// Load DigiriskDolibarr environment
if (file_exists('../digiriskdolibarr.main.inc.php')) {
    require_once __DIR__ . '/../digiriskdolibarr.main.inc.php';
} elseif (file_exists('../../digiriskdolibarr.main.inc.php')) {
    require_once __DIR__ . '/../../digiriskdolibarr.main.inc.php';
} else {
    die('Include of digiriskdolibarr main fails');
}

require_once DOL_DOCUMENT_ROOT . '/ticket/class/actions_ticket.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/html.formticket.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/images.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/ticket.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/security.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/company.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/payments.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/public.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/extrafields.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/html.formfile.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/doleditor.class.php';
require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/modules/ticket/mod_ticket_simple.php';

require_once __DIR__ . '/../../lib/digiriskdolibarr_function.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_ticket.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_media.lib.php';
require_once __DIR__ . '/../../class/digiriskelement.class.php';

// Load Saturne libraries
dol_include_once('/saturne/class/saturnesignature.class.php');

global $conf, $db, $hookmanager, $langs, $mc, $user;

// Load translation files required by the page
saturne_load_langs(['companies', 'other', 'mails', 'ticket']);

// Get parameters
$action      = GETPOST('action', 'aZ09');
$entity      = !isModEnabled('multicompany') ? $conf->entity : GETPOSTINT('entity');

// Initialize technical object to manage hooks of page. Note that conf->hooks_modules contains array of hook context
$hookmanager->initHooks(['publicticket', 'saturnepublicinterface']);

$object          = new Ticket($db);
$formfile        = new FormFile($db);
$extrafields     = new ExtraFields($db);
$category        = new Categorie($db);
$digiriskelement = new DigiriskElement($db);
$signatory       = new SaturneSignature($db, $moduleNameLowerCase, $object->element);

$tzString = !empty($_SESSION['dol_tz_string']) ? $_SESSION['dol_tz_string'] : 'UTC';
$timezone = new DateTimeZone($tzString);
$now      = new DateTime('now', $timezone);

$form = new Form($db);

$numRefConf = strtoupper($object->element) . '_ADDON';

$numberingModuleName = [
	$object->element => $conf->global->$numRefConf,
];
list($modTicket) = saturne_require_objects_mod($numberingModuleName);

$extrafields->fetch_name_optionals_label($object->table_element);

if ($entity > 0) {
    $conf->setEntityValues($db, $entity);
    $upload_dir = $conf->categorie->multidir_output[isset($entity) ? $entity : 1];
}

digiriskdolibarr_ticket_public_set_browser_lang(['companies', 'other', 'mails', 'ticket']);

// Read once the entity is loaded: closed, the interface processes no action and its view only says so
$publicInterfaceOpen = $entity <= 0 || getDolGlobalInt('DIGIRISKDOLIBARR_TICKET_ENABLE_PUBLIC_INTERFACE');

// With a PIN code set for the entity, nothing but its check is processed until the session typed it (#5549)
$publicPinUnlocked = $entity <= 0 || digiriskdolibarr_ticket_public_pin_unlocked($entity);
$publicPinError    = '';
if ($publicInterfaceOpen && !$publicPinUnlocked && $action === 'checkPin') {
    $pinResult = digiriskdolibarr_ticket_public_pin_check(GETPOST('pin', 'alphanohtml'), $entity);
    if ($pinResult > 0) {
        header('Location: ' . $_SERVER['PHP_SELF'] . '?entity=' . $entity);
        exit;
    }
    $publicPinError = $pinResult < 0 ? $langs->trans('TicketPublicInterfacePinLocked', (string) -$pinResult) : $langs->trans('TicketPublicInterfacePinWrong');
}
$publicInterfaceUsable = $publicInterfaceOpen && $publicPinUnlocked;

// The medias of the ticket wait there until it is created
$ticketUploadSubDir = digiriskTicketPublicUploadSubDir();

$moreParams           = [];
$moreParams['filter'] = ' AND t.show_in_selector = 1';
$digiriskelement      = $digiriskelement->getActiveDigiriskElements('current', $moreParams);

/*
 * Actions
 */

// The timezone of the browser, posted then reloaded by every page until the session holds it: kept on a closed
// interface too, whose page would otherwise reload for ever
if ($_SERVER['REQUEST_METHOD'] === 'POST' && GETPOSTISSET('tz')) {
    $_SESSION['dol_tz_string'] = GETPOST('tz');
    exit;
}

$parameters = [];
// Checked by the view alone, a direct POST to a closed interface still created the ticket and stored its medias (#5569)
$resHook    = $publicInterfaceUsable ? $hookmanager->executeHooks('doActions', $parameters, $object, $action) : 0; // Note that $action and $object may have been modified by some hooks.
if ($resHook < 0) {
    setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

if (empty($resHook) && $publicInterfaceUsable) {
    // Media of the ticket shown, sent or removed by its media block
    if ($action == 'showMedia') {
        digiriskTicketPublicShowMedia($ticketUploadSubDir);
    }
    digiriskTicketPublicMediaActions($action, $ticketUploadSubDir);

    // The same declaration sent again, by clicks on its button while it is sent or by the history of the browser, shows
    // the confirmation of the ticket it already created instead of creating another one (#5988). Its fingerprint is
    // taken here, before the checks below complete $_POST for the extrafields
    $postFingerprint = $action == 'add' ? digiriskdolibarr_ticket_public_post_fingerprint($_POST) : '';
    $sentTrackId     = $postFingerprint !== '' ? digiriskdolibarr_ticket_public_sent_track_id($postFingerprint) : '';
    if ($sentTrackId !== '') {
        header('Location: ' . $_SERVER['PHP_SELF'] . '/../ticket_success.php?track_id=' . urlencode($sentTrackId));
        exit;
    }

    if ($action == 'add') {
        $error = 0;

        $parentCategoryId = GETPOST('parentCategory');
        $subCategoryId    = GETPOST('subCategory');

        $message        = GETPOST('message');

        $mainCategoryObject              = $category->rechercher($conf->global->DIGIRISKDOLIBARR_TICKET_MAIN_CATEGORY, '', 'ticket', true);
        $mainCategoryExtrafields         = json_decode($mainCategoryObject[0]->array_options['options_ticket_category_config'] ?? '', true);
        $mainCategoryChildrenExtrafields = [];
        $subCategoryExtrafields          = [];
        $mainCategoryChildrenItem        = null;

        if ( ! empty($mainCategoryObject) && $mainCategoryObject > 0) {
            $mainCategoryChildren = $mainCategoryObject[0]->get_filles();
            if ( ! empty($mainCategoryChildren) && $mainCategoryChildren > 0) {
                foreach ($mainCategoryChildren as $cat) {
                    if ($cat->id == GETPOST('parentCategory')) {
                        $mainCategoryChildrenExtrafields = json_decode($cat->array_options['options_ticket_category_config'], true);
                        $mainCategoryChildrenItem        = $cat;
                    }
                }

                if ($mainCategoryChildrenItem) {
                    $category->fetch($mainCategoryChildrenItem->id);
                    $selectedParentCategoryChildren = $category->get_filles();
                    if ( ! empty($selectedParentCategoryChildren)) {
                        foreach ($selectedParentCategoryChildren as $subCategory) {
                            if ($subCategory->id == GETPOSTINT('subCategory')) {
                                $subCategoryExtrafields = json_decode($subCategory->array_options['options_ticket_category_config'], true);
                            }
                        }
                    }
                }
            }
        }
        $config = array_merge(array_filter((array) $mainCategoryExtrafields), array_filter((array) $mainCategoryChildrenExtrafields), array_filter((array) $subCategoryExtrafields));

        // Check parameters
        if (empty($parentCategoryId)) {
            setEventMessages($langs->trans('ErrorFieldNotEmpty', digiriskdolibarr_ticket_public_label_setting('DIGIRISKDOLIBARR_TICKET_PARENT_CATEGORY_LABEL', 'TicketPublicParentCategoryLabel')), array(), 'errors');
            $error++;
        }

        $email = GETPOST('email', 'alpha');
        if (!empty($config['digiriskdolibarr_ticket_email_visible']) && !empty($config['digiriskdolibarr_ticket_email_required'])) {
            if (empty($email)) {
                setEventMessages($langs->trans('ErrorFieldNotEmpty', $langs->transnoentities('Email')), array(), 'errors');
                $error++;
            }
        }

        $firstname = GETPOST('options_digiriskdolibarr_ticket_firstname', 'alpha');
        if (!empty($config['digiriskdolibarr_ticket_firstname_visible']) && !empty($config['digiriskdolibarr_ticket_firstname_required'])) {
            if (empty($firstname)) {
                setEventMessages($langs->trans('ErrorFieldNotEmpty', $langs->transnoentities('FirstName')), array(), 'errors');
                $error++;
            }
        }

        $lastname = GETPOST('options_digiriskdolibarr_ticket_lastname', 'alpha');
        if (!empty($config['digiriskdolibarr_ticket_lastname_visible']) && !empty($config['digiriskdolibarr_ticket_lastname_required'])) {
            if (empty($lastname)) {
                setEventMessages($langs->trans('ErrorFieldNotEmpty', $langs->transnoentities('LastName')), array(), 'errors');
                $error++;
            }
        }

        $phone = GETPOST('options_digiriskdolibarr_ticket_phone', 'alpha');
        if (!empty($config['digiriskdolibarr_ticket_phone_visible']) && !empty($config['digiriskdolibarr_ticket_phone_required'])) {
            if (empty($phone)) {
                setEventMessages($langs->trans('ErrorFieldNotEmpty', $langs->transnoentities('Phone')), array(), 'errors');
                $error++;
            }
        }

        // The location is posted either as free text, as a label picked in the dictionary, or as the
        // "Other" entry of that select, which carries the typed label in a field of its own (issue #4732).
        // The resolved label goes back into $_POST so setOptionalsFromPost() stores it like any extrafield
        $location = GETPOST('options_digiriskdolibarr_ticket_location', 'alpha');
        if ($location == '-1') {
            $location = '';
        }
        if ($location == 'DIGIRISK_LOCATION_OTHER') {
            $location = GETPOST('ticket_location_other', 'alpha');
        }
        $_POST['options_digiriskdolibarr_ticket_location'] = $location;

        // GPS coordinates are filled by the browser, never typed : anything that is not a lat,lon pair is dropped
        $gpsCoordinates = GETPOST('options_digiriskdolibarr_location_gps', 'alpha');
        if (dol_strlen($gpsCoordinates) > 0 && !preg_match('/^-?\d{1,3}(\.\d+)?,-?\d{1,3}(\.\d+)?$/', $gpsCoordinates)) {
            $_POST['options_digiriskdolibarr_location_gps'] = '';
        }

        if (!empty($config['digiriskdolibarr_ticket_location_visible']) && !empty($config['digiriskdolibarr_ticket_location_required'])) {
            if (empty($location)) {
                setEventMessages($langs->trans('ErrorFieldNotEmpty', $langs->transnoentities('Location')), array(), 'errors');
                $error++;
            }
        }

        // The check of the core: the former pattern refused a "+" and any extension longer than 4 letters (.paris) (#5609)
        if (empty($email) || isValidEmail($email)) {
            $object->origin_email = $email;
        } else {
            setEventMessages($langs->trans('ErrorFieldEmail'), array(), 'errors');
            $error++;
        }

        // Any country, not only the French numbering (#5622): once the usual separators are dropped, 6 to 15 digits
        // (E.164) with an optional "+" or "00". isValidPhone() of the core cannot help, it always says yes
        if (!empty($phone) && !preg_match('/^(\+|00)?\d{6,15}$/', preg_replace('/[\s.\-\/()]/', '', $phone))) {
            setEventMessages($langs->trans('ErrorFieldPhone'), array(), 'errors');
            $error++;
        }

        // Quand le registre choisi est Danger Grave et Imminent, il ne faut pas check ça
        //  if (empty($subCategory)) {
        //      setEventMessages($langs->trans('ErrorFieldNotEmpty', $langs->transnoentitiesnoconv('Pertinence')), null, 'errors');
        //      $error++;
        //  }
        if (empty($message)) {
            setEventMessages($langs->trans('ErrorFieldNotEmpty', $langs->transnoentitiesnoconv('Message')), array(), 'errors');
            $error++;
        }

        if (!empty($config['digiriskdolibarr_ticket_service_visible']) && !empty($config['digiriskdolibarr_ticket_service_required'])) {
            if (empty(GETPOST('options_digiriskdolibarr_ticket_service')) || GETPOST('options_digiriskdolibarr_ticket_service') == -1) {
                setEventMessages($langs->trans('ErrorFieldNotEmpty', $langs->transnoentitiesnoconv('GP/UT')), array(), 'errors');
                $error++;
            }
        }

        // The declaration date comes from one datetime-local field, AAAA-MM-JJTHH:MM (#5982)
        $date      = GETPOST('options_digiriskdolibarr_ticket_date', 'alpha');
        $dateParts = [];
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})(:\d{2}(\.\d+)?)?$/', $date, $dateParts)) {
            $dateParts = [];
        }
        if (!empty($config['digiriskdolibarr_ticket_date_visible']) && !empty($config['digiriskdolibarr_ticket_date_required'])) {
            if (empty($dateParts)) {
                setEventMessages($langs->trans('ErrorFieldNotEmpty', $langs->transnoentitiesnoconv('Date')), array(), 'errors');
                $error++;
            }
        }
        // setOptionalsFromPost() reads a datetime extrafield from its day, month, year, hour and minute, as the Dolibarr date
        // selector posts them: the date keeps the time zone it was stored in before
        if (!empty($dateParts)) {
            foreach (['year' => 1, 'month' => 2, 'day' => 3, 'hour' => 4, 'min' => 5] as $datePart => $partIndex) {
                $_POST['options_digiriskdolibarr_ticket_date' . $datePart] = $dateParts[$partIndex];
            }
        }
        // The date fields added from the configuration of the categories come from a native field too, AAAA-MM-JJ or
        // AAAA-MM-JJTHH:MM, cut the same way (#5984)
        foreach ($extrafields->attributes[$object->table_element]['type'] ?? [] as $fieldKey => $fieldType) {
            if (!in_array($fieldType, ['date', 'datetime'], true) || !digiriskdolibarr_ticket_is_custom_extrafield($extrafields, $fieldKey)) {
                continue;
            }
            $fieldDateParts = [];
            if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:T(\d{2}):(\d{2}))?/', GETPOST('options_' . $fieldKey, 'alpha'), $fieldDateParts)) {
                continue;
            }
            $partIndexes = ['year' => 1, 'month' => 2, 'day' => 3] + ($fieldType == 'datetime' ? ['hour' => 4, 'min' => 5] : []);
            foreach ($partIndexes as $datePart => $partIndex) {
                $_POST['options_' . $fieldKey . $datePart] = $fieldDateParts[$partIndex] ?? '00';
            }
        }

        // The media blocks send the photos and voice notes as soon as they are picked: they wait in the
        // temporary folder of the session, which a refused declaration keeps for the next try (#5709). Each
        // one is a field of its own, a voice note no longer fills the photos (#5985)
        foreach (['photo' => 'FilesLinked', 'audio' => 'TicketPublicVoiceNotes'] as $mediaKind => $mediaLabel) {
            if (!empty($config[$mediaKind . '_visible']) && !empty($config[$mediaKind . '_required']) && !digiriskTicketPublicHasMedia($ticketUploadSubDir, $mediaKind)) {
                setEventMessages($langs->trans('ErrorFieldNotEmpty', $langs->transnoentitiesnoconv($mediaLabel)), [], 'errors');
                $error++;
            }
        }

        // The signature pad of the form sends its drawing as a data URL, printed back later as the source of an image:
        // anything else than an image drawn on the canvas refuses the declaration instead of being recorded
        $signature = GETPOST('signature');
        if (dol_strlen($signature) > 0 && !SaturneSignature::isValidSignatureData($signature)) {
            setEventMessages($langs->trans('ErrorUserSignatureInvalid'), [], 'errors');
            $error++;
        }

        // Public interface has no third party attached at this point
        $object->ref = $modTicket->getNextValue(null, $object);

        $publicDefaults = digiriskdolibarr_ticket_public_defaults();

        $object->type_code  = $publicDefaults['type_code'];
        $label_type         = ($langs->trans("TicketTypeShort" . $object->type_code) != ("TicketTypeShort" . $object->type_code) ? $langs->trans("TicketTypeShort" . $object->type_code) : ($object->type_label != '-' ? $object->type_label : ''));
        $object->type_label = $label_type;

        $object->category_code  = $publicDefaults['category_code'];
        $label_category         = ($langs->trans("TicketCategoryShort" . $object->category_code) != ("TicketCategoryShort" . $object->category_code) ? $langs->trans("TicketCategoryShort" . $object->category_code) : ($object->category_label != '-' ? $object->category_label : ''));
        $object->category_label = $label_category;

        $object->severity_code  = 'NORMAL';
        $label_severity         = ($langs->trans("TicketSeverityShort" . $object->severity_code) != ("TicketSeverityShort" . $object->severity_code) ? $langs->trans("TicketSeverityShort" . $object->severity_code) : ($object->severity_label != '-' ? $object->severity_label : ''));
        $object->severity_label = $label_severity;

        $object->message = html_entity_decode($message);
        // The form asks for no subject: the start of the message stands for it in lists and selectors (#5588)
        $object->subject = digiriskdolibarr_ticket_subject_from_message($object->message);

        $object->fk_project = $conf->global->DIGIRISKDOLIBARR_TICKET_PROJECT;

        if (!empty($config['validate_text'])) {
            $validateText = $config['validate_text'];

            $substitutionarray = getCommonSubstitutionArray($langs);
            complete_substitutions_array($substitutionarray, $langs);
            $object->array_options['options_digiriskdolibarr_condition_message'] = make_substitutions($validateText, $substitutionarray, $langs);
        }

        $extrafields->setOptionalsFromPost(null, $object);

        // Check Captcha code if is enabled
        if ( ! empty($conf->global->DIGIRISKDOLIBARR_USE_CAPTCHA)) {
            $sessionkey = 'dol_antispam_value';
            $ok         = (array_key_exists($sessionkey, $_SESSION) === true && (strtolower($_SESSION[$sessionkey]) === strtolower(GETPOST('code', 'none'))));
            if ( ! $ok) {
                $error++;
                setEventMessage($langs->trans('ErrorBadValueForCode'), 'errors');
                $action = '';
            }
        }

        // As the public pages of the core (#5623): the IP is kept on the ticket, and the declarations of one IP are
        // capped by the same constant, a robot could otherwise create tickets and their notification mails endlessly
        $object->ip = getUserRemoteIP();
        $langs->load('errors');
        if (empty($error) && checkNbPostsForASpeceificIp($object, getDolGlobalInt('MAIN_SECURITY_MAX_POST_ON_PUBLIC_PAGES_BY_IP_ADDRESS', 200)) <= 0) {
            setEventMessages('', $object->errors, 'errors');
            $error++;
        }

        if (empty($error)) {
            // The mail of the declaration (setup of the tickets of Digirisk) is the notification of these tickets: the
            // mail « New ticket » of the module Ticket would be a second one, to its single address shared by every
            // module of Dolibarr. Left out for the time of the creation only, as the core does for its automatic copy
            $digiriskNotifies = getDolGlobalInt('DIGIRISKDOLIBARR_SEND_EMAIL_ON_TICKET_SUBMIT') && trim(getDolGlobalString('DIGIRISKDOLIBARR_TICKET_SUBMITTED_SEND_MAIL_TO'), " ,;") !== '';
            $globalNotifyTo   = getDolGlobalString('TICKET_NOTIFICATION_EMAIL_TO');
            if ($digiriskNotifies) {
                $conf->global->TICKET_NOTIFICATION_EMAIL_TO = '';
            }
            // As on the card of the core: a ticket created with its assigned user is no longer waiting for one
            if ($publicDefaults['fk_user_assign'] > 0) {
                $object->fk_user_assign = $publicDefaults['fk_user_assign'];
                $object->status         = Ticket::STATUS_ASSIGNED;
            }
            // The declarant whose e-mail is the one of a user is the author of the ticket (#3110)
            if (getDolGlobalInt('DIGIRISKDOLIBARR_TICKET_DECLARANT_AS_AUTHOR')) {
                $declarantUserId = digiriskdolibarr_ticket_declarant_user_id((string) $object->origin_email);
                if ($declarantUserId > 0) {
                    $object->fk_user_create = $declarantUserId;
                }
            }
            try {
                $result = $object->create($user);
            } finally {
                if ($digiriskNotifies) {
                    $conf->global->TICKET_NOTIFICATION_EMAIL_TO = $globalNotifyTo;
                }
            }
            if ($result <= 0) {
                // The form is shown again, and only offers to send a ticket that is not read yet
                $object->status = Ticket::STATUS_NOT_READ;
            }
            $object->fetch($result);
            $track_id = $object->track_id;

            if ($result > 0) {
                digiriskdolibarr_ticket_public_remember_sent($postFingerprint, $track_id);

                //Add categories linked
                $parentCategoryCat = $category;
                $parentCategoryCat->fetch($parentCategoryId);
                $parentCategoryCat->add_type($object, Categorie::TYPE_TICKET);

                if (!empty($subCategoryId)) {
                    $subCategoryCat = $category;
                    $subCategoryCat->fetch($subCategoryId);
                    $subCategoryCat->add_type($object, Categorie::TYPE_TICKET);
                }

                // Photos and voice notes of the media block, waiting in the temporary folder of the session
                $ticket_upload_dir = $conf->digiriskdolibarr->dir_output . '/' . $ticketUploadSubDir;
                $fileList          = dol_dir_list($ticket_upload_dir . '/');
                $thumbsList        = dol_dir_list($ticket_upload_dir . '/thumbs/');
                $ticketDirPath     = $conf->ticket->multidir_output[isset($conf->entity) ? $conf->entity : 1] . '/';
                $fullTicketPath    = $ticketDirPath . $object->ref . '/';
                $thumbsTicketPath  = $ticketDirPath . $object->ref . '/thumbs/';

                if ( ! is_dir($ticketDirPath)) {
                    dol_mkdir($ticketDirPath);
                }

                if ( ! is_dir($fullTicketPath)) {
                    dol_mkdir($fullTicketPath);
                }

                if ( ! is_dir($thumbsTicketPath)) {
                    dol_mkdir($thumbsTicketPath);
                }

                if ( ! empty($fileList)) {
                    foreach ($fileList as $fileToCopy) {
                        if (is_file($fileToCopy['fullname'])) {
                            rename($fileToCopy['fullname'], $fullTicketPath . $fileToCopy['name']);
                        }
                    }
                }

                if ( ! empty($thumbsList)) {
                    foreach ($thumbsList as $thumbsToCopy) {
                        if (is_file($thumbsToCopy['fullname'])) {
                            rename($thumbsToCopy['fullname'], $fullTicketPath . '/thumbs/' . $thumbsToCopy['name']);
                        }
                    }
                }

                if (GETPOSTISSET('signature')) {
                    $signatory->status         = SaturneSignature::STATUS_SIGNED;
                    $signatory->role           = 'Attendant';
                    $signatory->firstname      = $firstname;
                    $signatory->lastname       = $lastname;
                    $signatory->signature_date = dol_now();
                    $signatory->signature      = $signature;
                    $signatory->signature_url  = generate_random_id();
                    $signatory->element_type   = 'user';
                    $signatory->element_id     = 0;
                    $signatory->object_type    = 'ticket';
                    $signatory->fk_object      = $result;
                    $signatory->module_name    = 'digiriskdolibarr';

                    $signatory->create($user);
                    $object->call_trigger('TICKET_SIGN', $user);
                }

                $object->call_trigger('TICKET_PUBLIC_INTERFACE_CREATE', $user);

                // Creation OK
                saturne_invalidate_upload_token(digiriskTicketPublicUploadContext(), 'digiriskdolibarr', 'temp/ticket');
                $urltogo = $_SERVER['PHP_SELF'] . '/../ticket_success.php?track_id=' . $track_id;
                setEventMessages($langs->trans('TicketSent') . ' ' . getNomUrlTicketPublic($object), null);
                header("Location: " . $urltogo);
                exit;
            }
        }
    }
}

/*
 * View
 */

$title  = $langs->trans('CreateTicket');
$moreJS = ['/saturne/js/includes/signature-pad.min.js'];

$conf->dol_hide_topmenu  = 1;
$conf->dol_hide_leftmenu = 1;

saturne_header(0,'', $title, '', '', 0, 0, $moreJS, [], '', 'page-public-card page-public-ticket page-signature'); ?>

<script>
    $(document).ready(function() {
        window.saturne.utils.timezoneDefined = <?= isset($_SESSION['dol_tz_string']) ? 'true' : 'false' ?>;
        window.saturne.utils.ensureTimezoneInSession();
    });
</script>

<?php if ($entity > 0) {
	if (!$publicInterfaceOpen) {
		print '<div class="error">' . $langs->trans('TicketPublicInterfaceForbidden') . '</div>';
		$db->close();
		exit();
	}

	// The PIN code of the entity is asked before the declaration form (#5549)
	if (!$publicPinUnlocked) {
		print '<div class="ticketpublicarea digirisk-page-container public-ticket-pin">';
		print load_fiche_titre($langs->trans('CreateTicket'), '', 'digiriskdolibarr_color@digiriskdolibarr');
		print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '?entity=' . $entity . '" class="public-ticket-pin__form">';
		print '<input type="hidden" name="token" value="' . newToken() . '">';
		print '<input type="hidden" name="action" value="checkPin">';
		print '<input type="hidden" name="entity" value="' . $entity . '">';
		print '<label for="public-ticket-pin" class="public-ticket-pin__prompt">' . $langs->trans('TicketPublicInterfacePinPrompt') . '</label>';
		if ($publicPinError !== '') {
			print '<div class="error public-ticket-pin__error">' . dol_escape_htmltag($publicPinError) . '</div>';
		}
		print '<input type="password" id="public-ticket-pin" name="pin" class="public-ticket-pin__input" inputmode="numeric" pattern="[0-9]*" maxlength="12" autocomplete="off" autofocus required>';
		print '<button type="submit" class="wpeo-button public-ticket-pin__submit"><i class="fas fa-unlock pictofixedwidth"></i>' . $langs->trans('Validate') . '</button>';
		print '</form>';
		print '</div>';

		llxFooter('', 'public');
		$db->close();
		exit;
	}

	// A photo picked in the media block opens in the editor first. The editor binds itself to its modal
	// once, when the page loads: the modal stays out of the container a category choice reloads
	include dol_buildpath('/saturne/core/tpl/medias/photo_editor_modal.tpl.php');

	print '<div class="ticketpublicarea digirisk-page-container">';

	print load_fiche_titre($langs->trans("CreateTicket"), '', "digiriskdolibarr_color@digiriskdolibarr");

	print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '?entity=' . $entity . '" id="public-ticket-form">';
	print '<input type="hidden" name="token" value="' . newToken() . '">';
	print '<input type="hidden" name="action" value="add">';
	print '<input type="hidden" name="entity" value="'. $entity .'">';
	print '<input type="hidden" id="parentCategory" name="parentCategory" value="' . GETPOST('parentCategory') . '">';
	print '<input type="hidden" id="subCategory" name="subCategory" value="' . GETPOST('subCategory') . '">';
	print '<input type="hidden" name="id" value="' . $object->id . '">';

	print dol_get_fiche_head(array(), '0', '', 1);

	print '<div class="img-fields-container">';
	print '<div class="centpercent tableforimgfields form-registre">' . "\n";

	if (empty($conf->global->DIGIRISKDOLIBARR_TICKET_CATEGORIES_CREATED)) : ?>
		<div class="wpeo-notice notice-error">
			<div class="notice-content">
				<div class="notice-title"><strong><?php echo $langs->trans("TicketCategoriesNotCreated"); ?></strong></div>
				<div class="notice-subtitle"><strong><?php echo $langs->trans("HowToSetupTicketCategories") . '  ' ?><a href="../../admin/ticket/ticket.php#TicketCategories"><?php echo $langs->trans('ConfigTicketCategories'); ?></a></strong></div>
			</div>
		</div>
	<?php endif;

	// The label typed for the language of the page (#5921), else the common one: left to its default, translated like
	// the rest of the page (#5909)
	print '<p><strong>' . digiriskdolibarr_ticket_public_label_setting('DIGIRISKDOLIBARR_TICKET_PARENT_CATEGORY_LABEL', 'TicketPublicParentCategoryLabel') . '</strong><span style="color:red"> *</span></p>';

	$mainCategoryObject              = $category->rechercher($conf->global->DIGIRISKDOLIBARR_TICKET_MAIN_CATEGORY, '', 'ticket', true);
    // json_decode() returns null when the category has no config saved yet, fall back on an empty object to keep property access safe
    $mainCategoryExtrafields         = new stdClass();
    if (!empty($mainCategoryObject) && is_array($mainCategoryObject) && isset($mainCategoryObject[0])) {
        $mainCategoryExtrafields     = json_decode($mainCategoryObject[0]->array_options['options_ticket_category_config']) ?: new stdClass();
    }
	$mainCategoryChildrenExtrafields = new StdClass();
    $subCategoryExtrafields          = new StdClass();
    $categoryDescription             = '';
	$mainCategoryChildrenItem		 = null;

	print '<div class="wpeo-gridlayout grid-3 categories-container">';
	if ( ! empty($mainCategoryObject) && $mainCategoryObject > 0) {
		$mainCategoryChildren = $mainCategoryObject[0]->get_filles();
		if ( ! empty($mainCategoryChildren) && $mainCategoryChildren > 0) {
			$k = 1;
			foreach ($mainCategoryChildren as $cat) {
				$catArrayOptions = json_decode($cat->array_options['options_ticket_category_config']);
				if (!empty($catArrayOptions->external_link)) {
					print '<a href="' . $catArrayOptions->external_link . '" class="category-redirect"' . (!empty($catArrayOptions->external_link_new_tab) ? 'target="_blank"' : '') . '>';
				}
				if ($cat->id == GETPOST('parentCategory')) {
					$mainCategoryChildrenExtrafields = $catArrayOptions ?: new stdClass();
                    $categoryDescription             = digiriskdolibarr_ticket_category_translation($cat, 'description');
					$mainCategoryChildrenItem        = $cat;
					print '<div class="ticket-parentCategory ticket-parentCategory'. $cat->id .' active" id="' . $cat->id . '" data-rowid="' . $cat->id . '">';
				} else {
					print '<div class="ticket-parentCategory ticket-parentCategory'. $cat->id .'" id="' . $cat->id . '" data-rowid="' . $cat->id . '">';
				}
				print '<div class="wpeo-button" style="background:#'. $cat->color.'; border-color:#'. $cat->color .'">';

				show_category_image($cat, $upload_dir);
				print '<span class="button-label">' . digiriskdolibarr_ticket_category_translation($cat, 'label') . '</span>';
				print '</div>';

				print '</div>';
				if ( ! empty($catArrayOptions->external_link)) {
					print '</a>';
				}
				$k++;
			}
			print '</div>';

			print '<div class="centpercent tableforimgfields">' . "\n";

			if ($mainCategoryChildrenItem) {
				$category->fetch($mainCategoryChildrenItem->id);
				$selectedParentCategoryChildren = $category->get_filles();
				if ( ! empty($selectedParentCategoryChildren)) {
					print '<div class="subCategories children'. $cat->id .'">';
					print '<p><strong>' . digiriskdolibarr_ticket_public_label_setting('DIGIRISKDOLIBARR_TICKET_CHILD_CATEGORY_LABEL', 'TicketPublicChildCategoryLabel') . '</strong></p>';
					print '<div class="wpeo-gridlayout grid-5">';

					foreach ($selectedParentCategoryChildren as $subCategory) {
						$subCategoryExtrafieldsTmp = json_decode($subCategory->array_options['options_ticket_category_config']);
						if (!empty($subCategoryExtrafieldsTmp->external_link)) {
							print '<a href="' . $subCategoryExtrafieldsTmp->external_link . '" class="category-redirect"' . (!empty($subCategoryExtrafieldsTmp->external_link_new_tab) ? 'target="_blank"' : '') . '>';
						}
						if ($subCategory->id == GETPOSTINT('subCategory')) {
							$categoryDescription    = digiriskdolibarr_ticket_category_translation($subCategory, 'description');
							$subCategoryExtrafields = $subCategoryExtrafieldsTmp ?: new stdClass();
							print '<div class="ticket-subCategory ticket-subCategory'. $subCategory->id .' center active" id="' . $subCategory->id . '" data-rowid="' . $subCategory->id . '">';
						} else {
							print '<div class="ticket-subCategory ticket-subCategory'. $subCategory->id .' center" id="' . $subCategory->id . '" data-rowid="' . $subCategory->id . '" style="background:#ffffff">';
						}
						show_category_image($subCategory, $upload_dir);
						print '<span class="button-label">' . digiriskdolibarr_ticket_category_translation($subCategory, 'label') . '</span>';
						print '</div>';
						if (!empty($subCategoryExtrafieldsTmp->external_link)) {
							print '</a>';
						}
					}
					print '</div>';
					print '</div>';
				}
			}
			print '</div>';

		}
	}

    if ((GETPOSTISSET('parentCategory') && empty($selectedParentCategoryChildren)) || (GETPOSTISSET('parentCategory') && GETPOSTISSET('subCategory'))) : ?>
        <div class="wpeo-form tableforinputfields">
            <div class="wpeo-gridlayout grid-2">
                <?php
				$visible = ($mainCategoryExtrafields->show_description ?? false) || ($mainCategoryChildrenExtrafields->show_description ?? false) || ($subCategoryExtrafields->show_description ?? false);
                // What the declarant should know about the category, in a notice the width of the form: the box of a
                // field it used to be drawn in only took the width of its text (#5987)
                if ($visible && dol_strlen($categoryDescription) > 0) : ?>
                    <div class="form-element gridw-2 wpeo-notice notice-info ticket-category-description">
                        <div class="notice-content">
                            <?php echo $categoryDescription; ?>
                        </div>
                    </div>
                <?php endif;

				// Named as the configuration of the categories names them, their order with it (#5985)
				$fieldList = [
					'photo' => $langs->transnoentities('FilesLinked'),
					'audio' => $langs->transnoentities('TicketPublicVoiceNotes'),
				];

				if (dolibarr_get_const($db, 'DIGIRISKDOLIBARR_TICKET_EXTRAFIELDS', 0)) {
					$fieldList['digiriskdolibarr_ticket_email'] = $langs->trans('Email');
					$fieldList = array_merge($fieldList, $extrafields->attributes[$object->table_element]['label']);
				}

				// The order of the most precise category: the subcategory, then the category picked, then the main one. The
				// main one came before the category picked, whose order was never used (#5984)
				$order = $subCategoryExtrafields->order ?? $mainCategoryChildrenExtrafields->order ?? $mainCategoryExtrafields->order ?? [];
				uksort($fieldList, function($a, $b) use ($order) {
					$indexA = array_search($a, $order);
					$indexB = array_search($b, $order);

					$indexA = ($indexA === false) ? PHP_INT_MAX : $indexA;
					$indexB = ($indexB === false) ? PHP_INT_MAX : $indexB;

					return $indexA <=> $indexB;
				});
				$fieldList = array_merge(['message' => $langs->transnoentities('Message')], $fieldList);

                $fields = [
                    'digiriskdolibarr_ticket_email' => ['type' => 'email', 'name' => 'email'],
                    'digiriskdolibarr_ticket_date'  => ['type' => 'datetime-local']
                ];

				$activeCategoryIds = array_values(array_filter([
					!empty($mainCategoryObject[0]->id) ? (int) $mainCategoryObject[0]->id : null,
					GETPOSTINT('parentCategory') ?: null,
					GETPOSTINT('subCategory') ?: null,
				]));

				foreach ($fieldList as $key => $label) {
					if (strpos($key, 'digiriskdolibarr_ticket') === false && !in_array($key, ['message', 'photo', 'audio'])) {
						continue;
					}

					// Skip if the extrafield is restricted to categories that don't include the current category path
					$fieldCategories = digiriskdolibarr_ticket_extrafield_categories($extrafields->attributes[$object->table_element]['param'][$key] ?? '');
					// The categories a field created before #5986 kept among its values are no choice of it
					if (isset($extrafields->attributes[$object->table_element]['param'][$key]['options']['categories'])) {
						unset($extrafields->attributes[$object->table_element]['param'][$key]['options']['categories']);
					}
					if (!empty($fieldCategories)) {
						$categoryInList = false;
						foreach ($activeCategoryIds as $catId) {
							if (in_array($catId, $fieldCategories)) {
								$categoryInList = true;
								break;
							}
						}
						if (!$categoryInList) {
							continue;
						}
					}

					$visible = ($mainCategoryExtrafields->{$key . '_visible'} ?? false) || ($mainCategoryChildrenExtrafields->{$key . '_visible'} ?? false) || ($subCategoryExtrafields->{$key . '_visible'} ?? false);
					$required = ($mainCategoryExtrafields->{$key . '_required'} ?? false) || ($mainCategoryChildrenExtrafields->{$key . '_required'} ?? false) || ($subCategoryExtrafields->{$key . '_required'} ?? false);
					// Photos and voice notes were one field until #5985: the categories the module did not split yet, until
					// its next activation, show the voice notes with the photos
					if ($key == 'audio' && !isset($mainCategoryExtrafields->audio_visible) && !isset($mainCategoryChildrenExtrafields->audio_visible) && !isset($subCategoryExtrafields->audio_visible)) {
						$visible = ($mainCategoryExtrafields->photo_visible ?? false) || ($mainCategoryChildrenExtrafields->photo_visible ?? false) || ($subCategoryExtrafields->photo_visible ?? false);
					}
					if (!$visible && $key != 'message') {
						continue;
					}
					$out  = '<div class="form-element form-field-container ' . ($key == 'message' ? 'gridw-2' : '') . '">';
					if (!in_array($key, ['photo', 'audio', 'message'])) {
						$out .= '<label><span class="form-label"' . ($required ? '' : 'style="font-weight:300"') . '>' . $langs->transnoentities($label) . ($required ? '<span style="color:red"> *</span>' : '') . '</span>';
					}

					switch ($key) {
						case 'message':
							$out .= '<label class="form-field-container">' . $langs->trans('Message') . '<span style="color:red"> *</span></label>' ;
                            $out .= '<textarea name="message" id="message" required>' . GETPOST('message') . '</textarea>';
							break;
						case 'photo':
						case 'audio':
							// Photos or voice notes, sent as soon as they are picked or recorded: one field each (#5985)
							$out .= '<span class="form-label">' . dol_escape_htmltag($label) . ($required ? '<span style="color:red"> *</span>' : '') . '</span>';
							$out .= '<div class="ticket-media-block">' . digiriskTicketPublicMediaBlock($ticketUploadSubDir, $key == 'photo', $key == 'audio') . '</div>';
							break;
						case 'digiriskdolibarr_ticket_email':
							$out .= '<input type="' . $fields[$key]['type'] . '" name="' . ($fields[$key]['name'] ?? 'options_' . $key) . '" id="' . ($fields[$key]['name'] ?? 'options_' . $key) . '" value="' . GETPOST($fields[$key]['name'] ?? 'options_' . $key) . '"' . ($required ? 'required' : '') . '/>';
							break;
                        case 'digiriskdolibarr_ticket_service':
                            // Kept like the other fields when a refused declaration shows the form again (#5626)
                            $postedService = GETPOSTINT('options_' . $key) > 0 ? GETPOSTINT('options_' . $key) : '';
                            if (dolibarr_get_const($db, 'DIGIRISKDOLIBARR_TASK_HIDE_REF_IN_DOCUMENT') == 1) {
                                $digiriskelementlabel = [];
                                foreach ($digiriskelement as $element) {
                                    $digiriskelementlabel[$element->id] = $element->label;
                                }
                                $out .= Form::selectarray('options_' . $key, $digiriskelementlabel, $postedService, 1);
                            } else {
                                $digiriskelementlabel = [];
                                foreach ($digiriskelement as $element) {
                                    $digiriskelementlabel[$element->id] = $element->ref . ' - ' . $element->label;
                                }
                                $out .= Form::selectarray('options_' . $key, $digiriskelementlabel, $postedService, 1);
                            }
                            break;
                        case 'digiriskdolibarr_ticket_location':
                            // Free text, dictionary, or dictionary plus an "Other" entry, depending on the
                            // module configuration. An empty dictionary always falls back to free text (issue #4732)
                            $locations      = digiriskdolibarr_ticket_location_dictionary();
                            $postedLocation = GETPOST('options_' . $key, 'alpha');
                            if (digiriskdolibarr_ticket_location_use_list($locations)) {
                                if (digiriskdolibarr_ticket_location_input_mode() == 'listfree') {
                                    $locations['DIGIRISK_LOCATION_OTHER'] = $langs->transnoentities('OtherLocation');
                                }

                                // The list is narrowed to the GP/UT picked by the declarant, in JS,
                                // from the map carried by this wrapper (issue #5176)
                                $out .= '<div class="ticket-location-filter" data-location-elements="' . dol_escape_htmltag(json_encode(digiriskdolibarr_ticket_location_element_map())) . '">';
                                $out .= Form::selectarray('options_' . $key, $locations, $postedLocation, 1, 0, 0, ($required ? 'required' : ''), 0, 0, 0, '', 'ticket-location-select');
                                $out .= '</div>';

                                if (isset($locations['DIGIRISK_LOCATION_OTHER'])) {
                                    $otherLocation = GETPOST('ticket_location_other', 'alpha');
                                    $out .= '<input type="text" class="ticket-location-other" name="ticket_location_other" id="ticket_location_other" placeholder="' . dol_escape_htmltag($langs->transnoentities('OtherLocation')) . '" value="' . dol_escape_htmltag($otherLocation) . '"' . ($postedLocation == 'DIGIRISK_LOCATION_OTHER' ? '' : ' style="display: none"') . '>';
                                }
                            } else {
                                $out .= $extrafields->showInputField($key, $postedLocation, ($required ? 'required' : ''), '', '', 0, $object, $object->table_element);
                            }

                            if (getDolGlobalInt('DIGIRISKDOLIBARR_TICKET_LOCATION_GEOLOC')) {
                                $out .= '<div class="ticket-location-geoloc">';
                                $out .= '<input type="hidden" name="options_digiriskdolibarr_location_gps" id="options_digiriskdolibarr_location_gps" value="' . dol_escape_htmltag(GETPOST('options_digiriskdolibarr_location_gps', 'alpha')) . '">';
                                $out .= '<span class="wpeo-button button-blue ticket-geoloc-button" data-geoloc-wait="' . dol_escape_htmltag($langs->transnoentities('GetMyPositionInProgress')) . '" data-geoloc-error="' . dol_escape_htmltag($langs->transnoentities('GetMyPositionError')) . '"><i class="fas fa-location-arrow button-icon"></i><span class="button-label">' . $langs->transnoentities('GetMyPosition') . '</span></span>';
                                $out .= '<span class="ticket-geoloc-feedback"></span>';
                                $out .= '</div>';
                            }
                            break;
                        case 'digiriskdolibarr_ticket_date':
                            // One native date and time field, as the preview of the public interface draws it, the phone
                            // opening its own picker; filled with now, or with what a refused declaration sent (#5982)
                            $postedDate = GETPOST('options_' . $key, 'alpha');
                            $dateValue  = preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $postedDate) ? substr($postedDate, 0, 16) : $now->format('Y-m-d\TH:i');
                            $out .= '<input type="' . $fields[$key]['type'] . '" name="options_' . $key . '" id="options_' . $key . '" value="' . dol_escape_htmltag($dateValue) . '"' . ($required ? ' required' : '') . '>';
                            break;
						default:
							$fieldType = $extrafields->attributes[$object->table_element]['type'][$key] ?? '';
							if (in_array($fieldType, ['date', 'datetime'], true)) {
								// A native date field, as the declaration date: the date selector of Dolibarr, drawn for the
								// back office, spread its day, hours, minutes and « Now » link on four lines of the form (#5984)
								$isDateTime = $fieldType == 'datetime';
								$postedDate = GETPOST('options_' . $key, 'alpha');
								$dateValue  = preg_match($isDateTime ? '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/' : '/^\d{4}-\d{2}-\d{2}/', $postedDate) ? substr($postedDate, 0, $isDateTime ? 16 : 10) : '';
								$out       .= '<input type="' . ($isDateTime ? 'datetime-local' : 'date') . '" name="options_' . $key . '" id="options_' . $key . '" value="' . dol_escape_htmltag($dateValue) . '"' . ($required ? ' required' : '') . '>';
							} else {
								$out .= $extrafields->showInputField($key, GETPOST($fields[$key]['name'] ?? 'options_' . $key), ($required ? 'required' : ''), '', '', 0, $object, $object->table_element);
							}
							break;
					}

					$out .= '</label>';
					$out .= '</div>';
					print($out);
				}
            print '</div>';

            if (!empty($conf->global->DIGIRISKDOLIBARR_USE_CAPTCHA)) {
                require_once DOL_DOCUMENT_ROOT . '/core/lib/security2.lib.php';
                print '<div class="center"><label for="email"><span class="fieldrequired">' . $langs->trans("SecurityCode") . '</span><span style="color:red"> *</span></label>';
                print '<span class="span-icon-security inline-block">';
                print '<input id="securitycode" placeholder="' . $langs->trans("SecurityCode") . '" class="flat input-icon-security width125" type="text" maxlength="5" name="code" tabindex="3" />';
                print '</span>';
                print '<span class="nowrap inline-block">';
                print '<img class="inline-block valignmiddle" src="' . DOL_URL_ROOT . '/core/antispamimage.php" border="0" width="80" height="32" id="img_securitycode" />';
                print '<a class="inline-block valignmiddle" href="' . $_SERVER["PHP_SELF"] . '?entity=' . $entity . '" tabindex="4" data-role="button">' . img_picto($langs->trans("Refresh"), 'refresh', 'id="captcha_refresh_img"') . '</a>';
                print '</span>';
                print '</div>';
            }
        print '</div>';
        print dol_get_fiche_end();

        $visible = ($mainCategoryExtrafields->use_signatory ?? false) || ($mainCategoryChildrenExtrafields->use_signatory ?? false) || ($subCategoryExtrafields->use_signatory ?? false);
        if ($visible) {

            $validateText = !empty($mainCategoryExtrafields->validate_text) || !empty($mainCategoryChildrenExtrafields->validate_text) || !empty($subCategoryExtrafields->validate_text);
            if ($validateText) {
                $content = ($subCategoryExtrafields->validate_text ?? '') ?: (($mainCategoryChildrenExtrafields->validate_text ?? '') ?: ($mainCategoryExtrafields->validate_text ?? ''));

                print '<label style="display: flex; align-items: flex-start; margin: 1em 0;">';
                print '<input type="checkbox" id="validate_text_checkbox" name="validate_text" style="margin-right: 1em; margin-top: 0.2em;" required>';
                print '<div style="flex: 1;">';
                $substitutionarray = getCommonSubstitutionArray($langs);
        		complete_substitutions_array($substitutionarray, $langs);
                print make_substitutions($content, $substitutionarray, $langs) . '<span style="color:red"> *</span>';
                print '</div>';
                print '</label>';
            }

            // Load Saturne libraries
            dol_include_once('/saturne/lib/saturne_functions.lib.php');
            dol_include_once('/saturne/class/saturnesignature.class.php');

            $signatory = new SaturneSignature($db, $moduleNameLowerCase, $object->element);
            // The signatory is not saved here: a registered status only makes the template show the signature pad
            $signatory->status = SaturneSignature::STATUS_REGISTERED;

            $previousStatus        = $object->status;
            $object->status        = $object::STATUS_READ; // Special case because public answer need draft status object to complete question
            $moreParams['moreCSS'] = 'hidden';             // Needed for prevent click on signature button action
            $objectType            = $object->element;     // The signature template locates the object document with it
            print '<div style="margin-top: 2em;">';
            require_once dol_buildpath('/saturne/core/tpl/signature/public_signature_view.tpl.php');
            print '</div>';
            $object->status = $previousStatus;
            print '<input type="hidden" name="signature" value="">';
        }
        if ($object->status == $object::STATUS_NOT_READ) {
            print '<div class="public-card__footer center" style="margin-top: 2em;">';
            print '<button type="submit" class="wpeo-button no-load ' . ($visible ? 'public-ticket-validate signature-validate button-disable' : '') . '">' . '<i class="fas fa-paper-plane pictofixedwidth"></i>' . $langs->trans('Send') . '</button>';
            print '</div>';
        }
    endif;
} else {
	print '<div class="ticketpublicarea digirisk-page-container center">';
	print '<form method="POST" action="' . $_SERVER["PHP_SELF"] .'">';
	print '<input type="hidden" name="token" value="' . newToken() . '">';

	$hideEntities   = dolibarr_get_const($db, 'DIGIRISKDOLIBARR_TICKET_PUBLIC_INTERFACE_HIDE_ENTITIES', 0);
	$publicSubtitle = (string) dolibarr_get_const($db, 'DIGIRISKDOLIBARR_TICKET_MULTI_COMPANY_PUBLIC_INTERFACE_SUBTITLE', 0);
	// The default title and subtitle used to be lost to the precedence of ?: below the concatenation, which printed an
	// empty title left open; with the entities hidden (#4489), the subtitle no longer asks to pick one of them. Left to
	// their default, saved or not, they are translated like the rest of the page (#5909). Typed for the language of the
	// page, they come first (#5921): a subtitle of its own is then shown even with the entities hidden
	print '<h1>' . digiriskdolibarr_ticket_public_label_setting('DIGIRISKDOLIBARR_TICKET_MULTI_COMPANY_PUBLIC_INTERFACE_TITLE', 'WelcomeToPublicTicketInterface', true) . '</h1>';
	$publicSubtitleOfLanguage = digiriskdolibarr_ticket_public_label_of_language('DIGIRISKDOLIBARR_TICKET_MULTI_COMPANY_PUBLIC_INTERFACE_SUBTITLE', true);
	if ($publicSubtitleOfLanguage !== '' || !digiriskdolibarr_ticket_public_label_is_default($publicSubtitle, 'PleaseSelectAnEntity') || !$hideEntities) {
		print '<h2>' . digiriskdolibarr_ticket_public_label_setting('DIGIRISKDOLIBARR_TICKET_MULTI_COMPANY_PUBLIC_INTERFACE_SUBTITLE', 'PleaseSelectAnEntity', true) . '</h2>';
	}

	$multi_entity_selector = dolibarr_get_const($db, 'DIGIRISKDOLIBARR_SHOW_MULTI_ENTITY_SELECTOR_ON_TICKET_PUBLIC_INTERFACE', 0);
	if ($hideEntities) {
		// The entities are not listed (#4489): a declarant comes through the link or the QR code of their own entity
		print '<div class="opacitymedium">' . $langs->trans('TicketPublicInterfaceUseEntityLink') . '</div>';
	} elseif ($multi_entity_selector) {
		print $mc->select_entities('', 'entity');
		print '<input class="wpeo-button button-blue" type="submit" value="'. $langs->trans('Go') .'">';
	} else {
		$entities_list = $mc->getEntitiesList(true, false, true);

		print '<div class="wpeo-gridlayout grid-4">';
		if (!empty($entities_list)) {
			foreach($entities_list as $entityId => $entityName) {
				if (!preg_match('/('.$langs->transnoentities('Hidden').')/', $entityName)) {
					$logos_path = DOL_DATA_ROOT . ($entityId > 1 ? '/' . $entityId . '/' : '/') . 'mycompany/logos/thumbs/';
					$logos_list = dol_dir_list($logos_path);
					if (is_array($logos_list) && !empty($logos_list)) {
						$logo = array_shift($logos_list);
						$logo_src = dol_buildpath('/digiriskdolibarr/documents/viewimage.php', 1) . '?modulepart=mycompany&entity=' . $entityId . '&file=' . urlencode('logos/thumbs/' . $logo['name']);
					} else {
						$logo_src = DOL_URL_ROOT.'/public/theme/common/nophoto.png';
					}

					print '<a href="' . $_SERVER["PHP_SELF"] . '?entity=' . $entityId . '">';
					print '<div class="card">';
					print '<br>';
					print '<img src="' . $logo_src . '" alt="SocietyLogo" style="width:40%">';
					print '<div class="card-container">';
					print '<h4><b>' . $entityName . '</b></h4>';
					print '</div>';
					print '</div>';
					print '</a>';
				}
			}
		}
		print '</div>';
	}
	print '</form>';
	print '</div>';

}

// End of page
llxFooter('', 'public');
$db->close();
