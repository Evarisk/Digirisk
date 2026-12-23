<?php
/* Copyright (C) 2025 EVARISK <technique@evarisk.com>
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
 * \file    lib/digiriskdolibarr_mobile.lib.php
 * \ingroup digiriskdolibarr
 * \brief   Helper functions for the mobile quick-creation interface.
 *          The reusable user signature is the native "ElectronicSignature": a SaturneSignature
 *          record with object_type = "user" and role = "UserSignature" (the one shown on the user card),
 *          shared across the ecosystem — not a Digirisk-specific storage.
 */

// Load Dolibarr libraries — the risk photo helpers work on the object document directory
require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';

// Load Saturne libraries — photos are captured through the Saturne media block
dol_include_once('/saturne/lib/medias.lib.php');

/**
 * Directory, relative to the module output directory, holding the photos of the mobile
 * interfaces while they are not attached to an object yet.
 */
if (!defined('DIGIRISK_MOBILE_UPLOAD_DIR')) {
    define('DIGIRISK_MOBILE_UPLOAD_DIR', 'mobile_upload');
}

/**
 * Settings of the Digirisk media library, as the saturneMediaLibraryFolders hook gives them to Saturne
 *
 * The photos of the tickets sit in the ticket folder of Dolibarr. The work folders of the mobile forms
 * hold photos still on their way to an object, the certificates of the external workers are personal
 * documents, and the images of the prevention plan document are settings, not the photos of a record:
 * they all stay out of a library everyone can browse. An accident investigation shows its causality
 * tree, not a photo.
 *
 * @param  int   $entity Entity, the current one when left out
 * @return array         'folders': element => folder holding one <ref>/ folder per record, 'excluded': folder
 *                       names, 'favorite_fields': element => field naming the media the record shows
 */
function digiriskMediaLibrarySettings(int $entity = 0): array
{
    global $conf;

    $entity = $entity > 0 ? $entity : (int) $conf->entity;

    return [
        // The default layout stands in while Digirisk is being activated, before its configuration is loaded
        'folders'         => ['ticket' => $conf->ticket->multidir_output[$entity] ?? DOL_DATA_ROOT . ($entity > 1 ? '/' . $entity : '') . '/ticket'],
        'excluded'        => [DIGIRISK_MOBILE_UPLOAD_DIR, 'certifications', 'documentimages'],
        'favorite_fields' => ['accidentinvestigation' => 'causality_tree'],
    ];
}

/**
 * Cancel an action of the mobile interfaces that does not carry the anti CSRF token of the session.
 *
 * Dolibarr checks the token only when MAIN_SECURITY_CSRF_WITH_TOKEN is set, and on a GET request only
 * for the action names it deems sensitive (set*, add*, del*... from level 2, every action from level 3):
 * the lock_mobile link went through without any token below level 3. Every action of these screens
 * changes data, so the token is required here whatever the setting.
 *
 * @param  string $action Requested action, emptied when the token is missing or wrong (as Dolibarr does)
 * @return void           Ends an AJAX request with an HTTP 403 JSON answer instead
 */
function digiriskMobileCheckToken(string &$action): void
{
    global $langs;

    $token = GETPOST('token', 'alpha');
    if (!dol_strlen($action) || (dol_strlen($token) && $token === currentToken())) {
        return;
    }

    dol_syslog(__FUNCTION__ . ' ' . $_SERVER['PHP_SELF'] . ' action ' . $action . ' refused: anti CSRF token missing or invalid', LOG_WARNING);

    $message = $langs->transnoentities('SecurityTokenHasExpiredSoActionHasBeenCanceledPleaseRetry');
    // The AJAX calls (jQuery) expect JSON, not the page the canceled action falls back to
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => $message, 'errors' => [$message], 'message' => $message]);
        exit;
    }

    setEventMessages($message, [], 'warnings');
    $action = '';
}

/**
 * Get the reusable electronic signature (base64 data URL) of a user.
 * Reads the "UserSignature" SaturneSignature record (the ElectronicSignature shown on the user card).
 *
 * @param  DoliDB $db     Database handler
 * @param  int    $userId User id
 * @return string         Base64 signature data URL, or empty string if none
 */
function digiriskGetUserElectronicSignature(DoliDB $db, int $userId): string
{
    if ($userId <= 0) {
        return '';
    }

    dol_include_once('/saturne/class/saturnesignature.class.php');

    // Saturne reads the record in every entity : with multicompany, the signature drawn in another
    // entity was not found here
    $signatory = new SaturneSignature($db);

    return $signatory->fetchUserSignature($userId);
}

/**
 * Save (create or update) the reusable electronic signature of a user.
 * Uses the standard "UserSignature" SaturneSignature record so it matches the user card widget.
 *
 * @param  DoliDB $db        Database handler
 * @param  User   $user      User performing the action
 * @param  int    $userId    Target user id (the signature owner)
 * @param  string $signature Base64 signature data URL
 * @return int               < 0 if KO, > 0 if OK
 */
function digiriskSaveUserElectronicSignature(DoliDB $db, User $user, int $userId, string $signature): int
{
    if ($userId <= 0) {
        return -1;
    }

    dol_include_once('/saturne/class/saturnesignature.class.php');

    // Saturne updates the single record of the user and retires the copies left in other entities,
    // instead of creating one record per entity
    $signatory = new SaturneSignature($db);

    return $signatory->saveUserSignature($user, $userId, $signature, 1) > 0 ? 1 : -1;
}

/**
 * Responsable de l'entreprise utilisatrice d'un plan de prevention ou d'un permis de feu de l'appli.
 *
 * L'appli prenait toujours la personne connectee et ignorait celui choisi dans la configuration, que
 * la fiche Dolibarr reprend. C'est donc celui de la configuration, sauf s'il n'y en a pas ou que son
 * compte est desactive. En modification, c'est celui que le document porte deja.
 *
 * @param  DoliDB                $db      Database handler
 * @param  User                  $user    Connected user, the responsible by default
 * @param  string                $element Element (preventionplan, firepermit)
 * @param  SaturneSignature|null $current Current responsible of the document, null on creation
 * @return User                           Responsible of the interior company
 */
function digiriskMobileGetMasterWorker(DoliDB $db, User $user, string $element, ?SaturneSignature $current = null): User
{
    if (is_object($current)) {
        $masterWorkerId = ($current->element_type == 'user') ? (int) $current->element_id : 0;
    } else {
        $masterWorkerId = getDolGlobalInt('DIGIRISKDOLIBARR_' . strtoupper($element) . '_MAITRE_OEUVRE');
    }

    if ($masterWorkerId > 0 && $masterWorkerId != $user->id) {
        $masterWorker = new User($db);
        if ($masterWorker->fetch($masterWorkerId) > 0 && (is_object($current) || (int) $masterWorker->status === User::STATUS_ENABLED)) {
            return $masterWorker;
        }
    }

    return $user;
}

/**
 * Validate that a string is a base64 PNG/JPEG image data URL (the format produced by the signature canvas).
 *
 * @param  string $signature Candidate signature string
 * @return bool              True if it looks like a valid image data URL
 */
function digiriskIsValidSignature(string $signature): bool
{
    dol_include_once('/saturne/class/saturnesignature.class.php');

    return SaturneSignature::isValidSignatureData($signature);
}

/**
 * Convert the value of a native date / datetime-local input into a timestamp.
 * Accepts "YYYY-MM-DD" (prevention plan) and "YYYY-MM-DDTHH:MM" (fire permit).
 *
 * @param  string $value Raw input value
 * @return int           Timestamp, or 0 when the value is empty or malformed
 */
function digiriskMobileParseDateTime(string $value): int
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?$/', $value, $parts)) {
        return 0;
    }

    return (int) dol_mktime(
        isset($parts[4]) ? (int) $parts[4] : 0,
        isset($parts[5]) ? (int) $parts[5] : 0,
        0,
        (int) $parts[2],
        (int) $parts[3],
        (int) $parts[1]
    );
}

/**
 * Create the fire permit lines (types of work) posted by the mobile interface.
 * The mobile interface uses a single location for the whole permit, applied to every line.
 *
 * @param  DoliDB $db             Database handler
 * @param  User   $user           User performing the action
 * @param  int    $firePermitId   Parent fire permit id
 * @param  int    $fkElement      GP/UT the work takes place in
 * @param  array  $risks          Types of work, each ['category', 'description', 'used_equipment']
 * @param  object $refLineModule  Numbering module used to compute each line ref
 * @return void
 */
function digiriskMobileCreateFirePermitLines(DoliDB $db, User $user, int $firePermitId, int $fkElement, array $risks, $refLineModule)
{
    global $conf;

    if (empty($risks)) {
        return;
    }

    require_once __DIR__ . '/../class/firepermit.class.php';

    foreach ($risks as $riskEntry) {
        $line                 = new FirePermitLine($db);
        $line->ref            = $refLineModule->getNextValue($line);
        $line->entity         = $conf->entity;
        $line->date_creation  = $db->idate(dol_now());
        $line->status         = FirePermitLine::STATUS_VALIDATED;
        $line->category       = (int) $riskEntry['category'];
        $line->description    = $riskEntry['description'];
        $line->used_equipment = $riskEntry['used_equipment'];
        $line->fk_firepermit  = $firePermitId;
        $line->fk_element     = $fkElement;
        $line->create($user, true);
    }
}

/**
 * Save the weekly schedules of an object created through a mobile interface.
 *
 * The Saturne schedules keep one line per day ("morning afternoon"), and an object only ever has a
 * single active record: the existing one is updated rather than stacking a second.
 *
 * @param  DoliDB $db          Database handler
 * @param  User   $user        User performing the action
 * @param  string $elementType Object element (preventionplan, firepermit...)
 * @param  int    $elementId   Object id
 * @param  array  $schedules   Day name => schedule line
 * @return int                 < 0 if KO, > 0 if OK
 */
function digiriskMobileSaveSchedules(DoliDB $db, User $user, string $elementType, int $elementId, array $schedules): int
{
    dol_include_once('/saturne/class/saturneschedules.class.php');

    $saturneSchedules = new SaturneSchedules($db);
    $saturneSchedules->fetch(0, '', ' AND element_type = "' . $db->escape($elementType) . '" AND element_id = ' . $elementId . ' AND status = 1');

    $saturneSchedules->element_type = $elementType;
    $saturneSchedules->element_id   = $elementId;
    $saturneSchedules->status       = 1;
    foreach ($schedules as $day => $value) {
        $saturneSchedules->$day = $value;
    }

    return ($saturneSchedules->id > 0) ? $saturneSchedules->update($user) : $saturneSchedules->create($user);
}

/**
 * Keep only the digits of a company identifier typed by the user.
 * SIREN and SIRET are commonly written with spaces or dots ("552 100 554 00012").
 *
 * @param  string $value Raw input value
 * @return string        Digits only
 */
function digiriskMobileCleanIdProf(string $value): string
{
    return preg_replace('/[^0-9]/', '', $value);
}

/**
 * A company identifier is either a 9 digit SIREN or a 14 digit SIRET (SIREN + NIC).
 *
 * @param  string $value Cleaned identifier (digits only)
 * @return bool          True when the length matches one of the two formats
 */
function digiriskMobileIsValidIdProf(string $value): bool
{
    return in_array(dol_strlen($value), [9, 14], true);
}

/**
 * Find the third party an exterior company block describes, before creating a new one.
 *
 * The mobile forms let the user either pick a company in the list or type its details. Typing them
 * used to create a new third party every single time, so a company already on file but whose SIREN
 * is missing or written differently came back as a duplicate. Match on the identifier first, then
 * fall back on the company name, which is what the user actually recognises.
 *
 * @param  DoliDB $db      Database handler
 * @param  string $idProf  SIREN or SIRET as typed (may hold spaces or dots)
 * @param  string $name    Company name as typed
 * @return int             Id of the third party found, 0 when there is none
 */
function digiriskMobileFindThirdparty(DoliDB $db, string $idProf = '', string $name = ''): int
{
    require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';

    $idProfClean = digiriskMobileCleanIdProf($idProf);

    if (digiriskMobileIsValidIdProf($idProfClean)) {
        // A SIRET starts with the SIREN of its company, so comparing the first 9 digits of both
        // columns matches whichever of the two was typed and whichever the company has on file.
        // Done in SQL rather than through fetch() because stored values may carry spaces or dots.
        $sirenPart = substr($idProfClean, 0, 9);

        $sql  = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'societe';
        $sql .= ' WHERE entity IN (' . getEntity('societe') . ')';
        $sql .= "   AND (REPLACE(REPLACE(REPLACE(siren, ' ', ''), '.', ''), '-', '') = '" . $db->escape($sirenPart) . "'";
        $sql .= "    OR LEFT(REPLACE(REPLACE(REPLACE(siret, ' ', ''), '.', ''), '-', ''), 9) = '" . $db->escape($sirenPart) . "')";
        $sql .= ' ORDER BY rowid ASC';

        $resql = $db->query($sql);
        if ($resql && $db->num_rows($resql)) {
            $obj = $db->fetch_object($resql);
            return (int) $obj->rowid;
        }
    }

    $name = trim($name);
    if (dol_strlen($name)) {
        $thirdparty = new Societe($db);
        if ($thirdparty->fetch(0, $name) > 0) {
            return (int) $thirdparty->id;
        }
    }

    return 0;
}

/**
 * Signature state of a prevention plan, as a single value two pages can compare.
 *
 * The mobile success screen is often left open on a desk while the signature happens elsewhere (the
 * phone that scanned the QR code, the link opened from the mail). Rendering this value with the page
 * and polling for it lets the screen notice the signature instead of waiting for a manual reload.
 *
 * @param  DoliDB $db     Database handler
 * @param  object $object Prevention plan
 * @return array          ['signed_count' => int, 'status' => int, 'state' => string]
 */
function digiriskMobileGetSignatureState(DoliDB $db, $object): array
{
    dol_include_once('/saturne/class/saturnesignature.class.php');

    $signatory   = new SaturneSignature($db, 'digiriskdolibarr', $object->element);
    $signatories = $signatory->fetchSignatory('', (int) $object->id, $object->element);

    $parts       = [];
    $signedCount = 0;

    if (is_array($signatories)) {
        foreach ($signatories as $roleSignatories) {
            foreach ((array) $roleSignatories as $roleSignatory) {
                $isSigned = !empty($roleSignatory->signature);
                if ($isSigned) {
                    $signedCount++;
                }
                // The email date belongs to the state as well: a request resent from another tab
                // must refresh the screen too, otherwise it keeps claiming the mail never left.
                $parts[] = (int) $roleSignatory->id . ':' . ($isSigned ? 1 : 0)
                    . ':' . (int) $roleSignatory->signature_date
                    . ':' . (int) $roleSignatory->last_email_sent_date;
            }
        }
    }

    sort($parts);

    return [
        'signed_count' => $signedCount,
        'status'       => (int) $object->status,
        'state'        => md5(implode('|', $parts) . '#' . (int) $object->status),
    ];
}

/**
 * Directory holding the photos taken for one risk of a mobile-created object.
 *
 * Keyed by danger category rather than by line ref: the edit path replaces the lines (new refs),
 * while the category identifies the risk for the whole life of the object.
 *
 * @param  string $elementType Object element (preventionplan, firepermit...)
 * @param  string $objectRef   Object reference
 * @param  int    $category    Danger category position
 * @return string              Absolute directory path, without trailing slash
 */
function digiriskMobileRiskPhotoDir(string $elementType, string $objectRef, int $category): string
{
    global $conf;

    // dir_output, like the Saturne media helpers reading those photos back
    return $conf->digiriskdolibarr->dir_output . '/' . digiriskMobileRiskPhotoSubDir($elementType, $objectRef, $category);
}

/**
 * Sub directory, relative to the module output directory, of the photos of one risk.
 * See digiriskMobileRiskPhotoDir().
 *
 * @param  string $elementType Object element (preventionplan, firepermit...)
 * @param  string $objectRef   Object reference
 * @param  int    $category    Danger category position
 * @return string              Sub directory, without leading nor trailing slash
 */
function digiriskMobileRiskPhotoSubDir(string $elementType, string $objectRef, int $category): string
{
    return $elementType . '/' . dol_sanitizeFileName($objectRef) . '/risks/' . $category;
}

/**
 * Hand the photos of a risk over to its new danger category, thumbs included.
 *
 * Photos are keyed by category: left behind, they would sit in a folder nothing reads any more.
 * No other risk of the object holds the new category, so whatever its folder still holds belongs to
 * a removed risk and goes away.
 *
 * @param  string $elementType  Object element (preventionplan, firepermit...)
 * @param  string $objectRef    Object reference
 * @param  int    $fromCategory Former danger category position
 * @param  int    $toCategory   New danger category position
 * @return void
 */
function digiriskMobileMoveRiskPhotoDir(string $elementType, string $objectRef, int $fromCategory, int $toCategory)
{
    $fromDir = digiriskMobileRiskPhotoDir($elementType, $objectRef, $fromCategory);
    $toDir   = digiriskMobileRiskPhotoDir($elementType, $objectRef, $toCategory);

    if ($fromCategory === $toCategory || !dol_is_dir($fromDir)) {
        return;
    }

    if (dol_is_dir($toDir)) {
        dol_delete_dir_recursive($toDir);
    }
    dol_mkdir($toDir);

    // One file at a time so the file index follows them: dol_move_dir() would also rename every
    // file whose name holds the former category
    foreach (dol_dir_list($fromDir, 'files') as $photoFile) {
        dol_move($photoFile['fullname'], $toDir . '/' . $photoFile['name']);
    }
    if (dol_is_dir($fromDir . '/thumbs')) {
        dol_move_dir($fromDir . '/thumbs', $toDir . '/thumbs', 1, 0, 0);
    }

    dol_delete_dir_recursive($fromDir);
}

/**
 * Sub directory, relative to the module output directory, where the Saturne media block stores
 * the photos of one risk block while the form is being filled in.
 *
 * Uploads happen before the object exists (and before the danger category is even known for a
 * brand new block), so they land in a per-session token directory keyed by the block index.
 *
 * @param  string     $uploadToken Upload token of the form (see saturne_get_upload_token)
 * @param  int|string $blockIndex  Index of the risk block in the form
 * @return string                  Sub directory, without leading nor trailing slash
 */
function digiriskMobileRiskUploadSubDir(string $uploadToken, $blockIndex): string
{
    return DIGIRISK_MOBILE_UPLOAD_DIR . '/' . $uploadToken . '/' . $blockIndex;
}

/**
 * List the photos already stored for one risk.
 *
 * @param  string $elementType Object element (preventionplan, firepermit...)
 * @param  string $objectRef   Object reference
 * @param  int    $category    Danger category position
 * @return array               List of ['name' => file name, 'url' => displayable URL]
 */
function digiriskMobileGetRiskPhotos(string $elementType, string $objectRef, int $category): array
{
    return saturne_get_media_files('digiriskdolibarr', digiriskMobileRiskPhotoSubDir($elementType, $objectRef, $category), '', '', ['type' => 'image', 'sort_order' => 'asc']);
}

/**
 * Move the photos uploaded for one risk block from the temporary upload directory to the
 * final one, keyed by danger category. The final directory is emptied first, so removing a
 * photo in the form removes it for good.
 *
 * @param  string     $elementType Object element (preventionplan, firepermit...)
 * @param  string     $objectRef   Object reference
 * @param  int        $category    Danger category position
 * @param  string     $uploadToken Upload token of the form
 * @param  int|string $blockIndex  Index of the risk block in the form
 * @return int                     Number of photos moved
 */
function digiriskMobileMoveRiskPhotos(string $elementType, string $objectRef, int $category, string $uploadToken, $blockIndex): int
{
    $uploadedPhotos = saturne_get_media_files('digiriskdolibarr', digiriskMobileRiskUploadSubDir($uploadToken, $blockIndex), '', '', ['type' => 'image']);
    $photoDir       = digiriskMobileRiskPhotoDir($elementType, $objectRef, $category);

    if (dol_is_dir($photoDir)) {
        dol_delete_dir_recursive($photoDir);
    }
    if (empty($uploadedPhotos)) {
        return 0;
    }
    dol_mkdir($photoDir);

    $moved = 0;
    foreach ($uploadedPhotos as $uploadedPhoto) {
        if (dol_move($uploadedPhoto['fullname'], $photoDir . '/' . $uploadedPhoto['name'], '0', 1, 0, 0)) {
            $moved++;

            // The gallery lists the media library: a photo kept on the object joins it
            if (function_exists('saturne_add_media_to_library')) {
                saturne_add_media_to_library('digiriskdolibarr', $photoDir . '/' . $uploadedPhoto['name']);
            }
        }
    }

    return $moved;
}

/**
 * Copy the photos already attached to a risk into the temporary upload directory, so the media
 * block of the edit form shows them and can remove them like the freshly taken ones.
 * Does nothing once the temporary directory exists: the user changes must not be undone by a reload.
 *
 * @param  string     $elementType Object element (preventionplan, firepermit...)
 * @param  string     $objectRef   Object reference
 * @param  int        $category    Danger category position
 * @param  string     $uploadToken Upload token of the form
 * @param  int|string $blockIndex  Index of the risk block in the form
 * @return void
 */
function digiriskMobileSeedRiskPhotos(string $elementType, string $objectRef, int $category, string $uploadToken, $blockIndex)
{
    global $conf;

    $uploadDir = $conf->digiriskdolibarr->dir_output . '/' . digiriskMobileRiskUploadSubDir($uploadToken, $blockIndex);
    if (dol_is_dir($uploadDir)) {
        return;
    }

    $photoDir = digiriskMobileRiskPhotoDir($elementType, $objectRef, $category);
    if (!dol_is_dir($photoDir)) {
        return;
    }

    dol_mkdir($uploadDir);
    foreach (dol_dir_list($photoDir, 'files', 0, '', '(\.meta|_preview.*\.png)$') as $photoFile) {
        dol_copy($photoFile['fullname'], $uploadDir . '/' . $photoFile['name'], '0', 1);
    }
}

/**
 * Delete the photo directories of the risks that are no longer part of the object.
 *
 * @param  string $elementType     Object element (preventionplan, firepermit...)
 * @param  string $objectRef       Object reference
 * @param  array  $keptCategories  Danger category positions still submitted
 * @return void
 */
function digiriskMobileCleanRiskPhotoDirs(string $elementType, string $objectRef, array $keptCategories)
{
    global $conf;

    $risksDir = $conf->digiriskdolibarr->dir_output . '/' . $elementType . '/' . dol_sanitizeFileName($objectRef) . '/risks';
    if (!is_dir($risksDir)) {
        return;
    }

    foreach (dol_dir_list($risksDir, 'directories', 0) as $categoryDir) {
        if (!in_array((int) $categoryDir['name'], $keptCategories, true)) {
            dol_delete_dir_recursive($categoryDir['fullname']);
        }
    }
}

/**
 * Available required-certification options for the mobile quick-creation interfaces (code => label).
 * Read from the "Certifications et habilitations" dictionary, so new entries only need the
 * dictionary editor of Dolibarr.
 *
 * @param  bool  $activeOnly True to keep only the entries currently enabled in the dictionary.
 *                           Pass false to label what an object already stores: a certification
 *                           disabled afterwards must still be displayed and kept on save.
 * @return array             Certification code => label
 */
function digiriskGetCertificationOptions(bool $activeOnly = true): array
{
    global $conf, $db;

    $sql  = 'SELECT ref, label FROM ' . MAIN_DB_PREFIX . 'c_digiriskdolibarr_certification';
    $sql .= ' WHERE entity IN (0, ' . ((int) $conf->entity) . ')';
    $sql .= $activeOnly ? ' AND active = 1' : '';
    $sql .= ' ORDER BY position ASC, label ASC';

    $resql = $db->query($sql);
    if (!$resql) {
        // Dictionary table not created yet (module not reactivated since the update): fall back on
        // the values it is seeded with, so the pickers keep working and nothing is lost on save
        return digiriskGetDefaultCertificationOptions();
    }

    $options = [];
    while ($obj = $db->fetch_object($resql)) {
        $options[$obj->ref] = $obj->label;
    }
    $db->free($resql);

    return $options;
}

/**
 * Certifications the dictionary is seeded with. Only used while the dictionary table does not
 * exist yet, the dictionary is the reference once the module has been reactivated.
 *
 * @return array Certification code => label
 */
function digiriskGetDefaultCertificationOptions(): array
{
    return [
        'CACES_R482'        => 'CACES R482 - Engins de chantier',
        'CACES_R483'        => 'CACES R483 - Grues mobiles',
        'CACES_R484'        => 'CACES R484 - Ponts roulants',
        'CACES_R485'        => 'CACES R485 - Gerbeurs',
        'CACES_R486'        => 'CACES R486 - Nacelles (PEMP)',
        'CACES_R489'        => 'CACES R489 - Chariots élévateurs',
        'CACES_R490'        => 'CACES R490 - Grues de chargement',
        'PERMIS_B'          => 'Permis B',
        'PERMIS_C'          => 'Permis C',
        'PERMIS_CE'         => 'Permis CE',
        'PERMIS_D'          => 'Permis D',
        'HABILITATION_ELEC' => 'Habilitation électrique',
        'AIPR'              => 'AIPR',
        'SST'               => 'Sauveteur secouriste du travail (SST)',
        'TRAVAIL_HAUTEUR'   => 'Travail en hauteur',
        'ECHAFAUDAGE'       => 'Montage/démontage échafaudage',
        'ATEX'              => 'ATEX',
        'AMIANTE'           => 'Amiante (SS3/SS4)',
        'PONTIER'           => 'Pontier élingueur',
    ];
}

/**
 * Icons of the mobile progress strip, keyed by step.
 *
 * Inline SVG rather than an icon font: the strip colours each icon with the state of its step, and
 * the same drawings are shown by the creation form and by the success screen of both interfaces.
 *
 * @return array Step key => ['viewBox' => string, 'svg' => string]
 */
function digiriskMobileWorkflowIcons(): array
{
    return [
        'created' => [
            'viewBox' => '0 0 100 100',
            'svg'     => '<path d="M30 15 H20 C14.5 15 10 19.5 10 25 V85 C10 90.5 14.5 95 20 95 H80 C85.5 95 90 90.5 90 85 V25 C90 19.5 85.5 15 80 15 H70" fill="none" stroke="currentColor" stroke-width="8" stroke-linecap="round" stroke-linejoin="round"/><rect x="35" y="5" width="30" height="15" rx="5" fill="none" stroke="currentColor" stroke-width="8"/><circle cx="50" cy="15" r="3" fill="currentColor"/><line x1="25" y1="40" x2="75" y2="40" stroke="currentColor" stroke-width="6" stroke-linecap="round"/><line x1="25" y1="55" x2="75" y2="55" stroke="currentColor" stroke-width="6" stroke-linecap="round"/><line x1="25" y1="70" x2="50" y2="70" stroke="currentColor" stroke-width="6" stroke-linecap="round"/><circle cx="75" cy="75" r="25" fill="#ffffff"/><circle cx="75" cy="75" r="20" fill="currentColor"/><path d="M65 75 L72 82 L85 65" fill="none" stroke="#ffffff" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>',
        ],
        'user' => [
            'viewBox' => '0 0 448 512',
            'svg'     => '<path d="M224 256c70.7 0 128-57.3 128-128S294.7 0 224 0 96 57.3 96 128s57.3 128 128 128zm95.8 32.6L272 480l-32-136 32 56h-96l32-56-32 136-47.8-191.4C56.9 292 0 350.3 0 422.4V464c0 26.5 21.5 48 48 48h352c26.5 0 48-21.5 48-48v-41.6c0-72.1-56.9-130.4-128.2-133.8z"/>',
        ],
        'company' => [
            'viewBox' => '0 0 512 512',
            'svg'     => '<path d="M480 288c0-80.25-49.28-148.92-119.19-177.62L320 192V80a16 16 0 0 0-16-16h-96a16 16 0 0 0-16 16v112l-40.81-81.62C81.28 139.08 32 207.75 32 288v64h448zm16 96H16a16 16 0 0 0-16 16v32a16 16 0 0 0 16 16h480a16 16 0 0 0 16-16v-32a16 16 0 0 0-16-16z"/>',
        ],
        'lock' => [
            'viewBox' => '0 0 24 24',
            'svg'     => '<path d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zM9 6c0-1.66 1.34-3 3-3s3 1.34 3 3v2H9V6zm9 14H6V10h12v10zm-6-3c1.1 0 2-.9 2-2s-.9-2-2-2-2 .9-2 2 .9 2 2 2z"/>',
        ],
        'archive' => [
            'viewBox' => '0 0 24 24',
            'svg'     => '<path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/>',
        ],
        // Rounds of the safety watcher after the hot work (Font Awesome "walking")
        'firewatch' => [
            'viewBox' => '0 0 320 512',
            'svg'     => '<path d="M208 96c26.5 0 48-21.5 48-48S234.5 0 208 0s-48 21.5-48 48 21.5 48 48 48zm94.5 149.1l-23.3-11.8-9.7-29.4c-14.7-44.6-55.7-75.8-102.2-75.9-36-.1-55.9 10.1-93.3 25.2-21.6 8.7-39.3 25.2-49.7 46.2L17.6 213c-7.8 15.8-1.5 35 14.2 42.9 15.6 7.9 34.6 1.5 42.5-14.3L81 228c3.5-7 9.3-12.5 16.5-15.4l26.8-10.8-15.2 60.7c-5.2 20.8.4 42.9 14.9 58.8l59.9 65.4c7.2 7.9 12.3 17.4 14.9 27.7l18.3 73.3c4.3 17.1 21.7 27.6 38.8 23.3 17.1-4.3 27.6-21.7 23.3-38.8l-22.2-89c-2.6-10.3-7.7-19.9-14.9-27.7l-45.5-49.7 17.2-68.7 5.5 16.5c5.3 16.1 16.7 29.4 31.7 37l23.3 11.8c15.6 7.9 34.6 1.5 42.5-14.3 7.7-15.7 1.4-35.1-14.3-43zM73.6 385.8c-3.2 8.1-8 15.4-14.2 21.5l-50 50.1c-12.5 12.5-12.5 32.8 0 45.3s32.7 12.5 45.2 0l59.4-59.4c6.1-6.1 10.9-13.4 14.2-21.5l13.5-33.8c-55.3-60.3-38.7-41.8-47.4-53.7l-20.7 51.5z"/>',
        ],
    ];
}

/**
 * Progress strip of the mobile interfaces: where the object stands, step by step.
 *
 * Rendered as a string rather than a template because the success screen composes it with the other
 * blocks it hands to the shared success template. The creation form shows it compact, the success
 * screen airier, but both draw the very same strip so one interface never drifts from the other.
 *
 * @param  array  $steps   Steps, each ['title', 'status', 'date', 'done', 'current', 'viewBox', 'svg']
 * @param  string $refHtml Ready to print reference of the object, shown on the right of the title
 * @param  bool   $compact True on the creation form, where the strip sits inside a card
 * @return string          HTML of the strip
 */
function digiriskMobileRenderWorkflow(array $steps, string $refHtml = '', bool $compact = false): string
{
    global $langs;

    $out  = '<div style="margin-bottom: ' . ($compact ? '10' : '20') . 'px; border-bottom: 1px dashed #eaeaea; padding-bottom: ' . ($compact ? '10' : '15') . 'px;">';
    $out .= '<div class="digirisk-mobile-extsign__title" style="margin-bottom: ' . ($compact ? '10' : '25') . 'px; padding: 0 5px; display: flex; justify-content: space-between; align-items: center;">';
    $out .= '<div style="color: #4a55d1; font-weight: bold; font-size: 1.1em; text-transform: uppercase;"><i class="fas fa-chart-line" style="margin-right: 5px;"></i> ' . $langs->trans('MobileProgress') . '</div>';
    if (dol_strlen($refHtml)) {
        $out .= '<div style="font-size: 0.9em;">' . $refHtml . '</div>';
    }
    $out .= '</div>';
    $out .= '<div style="display: flex; justify-content: space-between; overflow-x: auto; padding-bottom: ' . ($compact ? '0' : '10') . 'px; margin: 0 5px;">';

    foreach ($steps as $index => $step) {
        // A step being played counts as reached: only what is still to do is shown in red
        $isReached   = !empty($step['done']) || !empty($step['current']);
        $colorCircle = $isReached ? '#347244' : '#c94236';
        $bgColorBadg = $isReached ? '#e6f2e9' : '#fbeae9';
        $textColor   = $isReached ? '#2d6a3c' : '#c33a2f';

        $isLast = ($index === count($steps) - 1);

        $out .= '<div style="display: flex; flex-direction: column; align-items: center; min-width: 90px; text-align: center; position: relative; flex: 1; padding: 0 2px;">';

        $out .= '<div style="font-size: 0.7em; font-weight: bold; color: #333; margin-bottom: 10px; height: 28px; line-height: 1.2; display: flex; align-items: flex-end; justify-content: center;">';
        $out .= '<span>' . $step['title'] . '</span>';
        $out .= '</div>';

        // Dashed connector, aligned with the middle of the circles
        if (!$isLast) {
            $out .= '<div style="position: absolute; top: 58px; left: 50%; width: 100%; height: 0px; border-top: 2px dashed #999; z-index: 1;"></div>';
        }

        $out .= '<div style="width: 40px; height: 40px; border-radius: 50%; border: 2px solid ' . $colorCircle . '; display: flex; align-items: center; justify-content: center; background: #fff; z-index: 2; margin-bottom: 10px;">';
        // Stroked drawings take their colour from the text, filled ones from the fill attribute
        $fillAttr = (strpos($step['svg'], 'stroke=') !== false) ? 'fill="none" style="color: ' . $colorCircle . ';"' : 'fill="' . $colorCircle . '"';
        $out     .= '<svg viewBox="' . $step['viewBox'] . '" ' . $fillAttr . ' width="24px" height="24px">' . $step['svg'] . '</svg>';
        $out     .= '</div>';

        $statusText = $step['status'];
        if (!empty($step['date'])) {
            $statusText .= '<br>' . $step['date'];
        }

        $out .= '<div style="background: ' . $bgColorBadg . '; color: ' . $textColor . '; padding: 4px 6px; border-radius: 15px; font-size: 0.65em; font-weight: bold; display: inline-block; line-height: 1.2; text-align: center;">';
        $out .= $statusText;
        $out .= '</div>';

        $out .= '</div>';
    }

    $out .= '</div>';
    $out .= '</div>';

    return $out;
}

/**
 * Draw a QR code as the data URL of a PNG image, for the source of an image or a download link.
 *
 * A PNG rather than an inline SVG, which is not an image to the browser: no "Copy image" on a right click, nothing on
 * a long press on a phone. The page holds the image itself: the mobile interfaces are shown right after a creation, on
 * site, and must not depend on an extra request to display the code people scan. Its white background and its margin are
 * part of the image: the code still reads once pasted in a document or a message.
 *
 * @param  string $data Content to encode
 * @return string       Data URL, empty string when nothing to encode or without GD
 */
function digiriskGetQrCodeDataUrl(string $data): string
{
    if (!dol_strlen($data) || !function_exists('imagecreate')) {
        return '';
    }

    require_once DOL_DOCUMENT_ROOT . '/includes/tecnickcom/tcpdf/tcpdf_barcodes_2d.php';

    $barcode = (new TCPDF2DBarcode($data, 'QRCODE,M'))->getBarcodeArray();
    $count   = (int) ($barcode['num_rows'] ?? 0);
    if ($count <= 0) {
        return '';
    }

    $quietZone = 3;
    $unit      = 14;
    $side      = $unit * ($count + 2 * $quietZone);

    // The first colour of a palette image fills its background
    $image = imagecreate($side, $side);
    imagecolorallocate($image, 0xff, 0xff, 0xff);
    $ink = imagecolorallocate($image, 0x0f, 0x17, 0x2a);

    for ($row = 0; $row < $count; $row++) {
        for ($col = 0; $col < $count; $col++) {
            if (!empty($barcode['bcode'][$row][$col])) {
                $x = ($col + $quietZone) * $unit;
                $y = ($row + $quietZone) * $unit;
                imagefilledrectangle($image, $x, $y, $x + $unit - 1, $y + $unit - 1, $ink);
            }
        }
    }

    ob_start();
    imagepng($image);
    $png = (string) ob_get_clean();

    return 'data:image/png;base64,' . base64_encode($png);
}

/**
 * Build a QR code as an image tag, ready to be dropped in an HTML page.
 *
 * @param  string $data Content to encode
 * @param  string $alt  Alternative text of the image
 * @return string       Image tag scaling to its container, empty string when nothing to encode or without GD
 */
function digiriskGetQrCodeImage(string $data, string $alt): string
{
    $dataUrl = digiriskGetQrCodeDataUrl($data);

    return $dataUrl === '' ? '' : '<img class="digirisk-qr-code" src="' . $dataUrl . '" alt="' . dol_escape_htmltag($alt) . '">';
}

/**
 * Draw a QR code in the colours of Digirisk as a PNG file, for the documents.
 *
 * The look of the code shown in the risk assessment document: blue modules, orange finder patterns with
 * rounded corners and the triangle of the logo on a white square in the middle. Settings checked against
 * two decoders on a dozen addresses, sharp and blurred, from 150 to 600 pixels:
 * - the finder patterns take a deeper orange than the logo, which is too light for a scanner to find them;
 * - error correction level H, the highest: the code still reads with about a fifth of it hidden in the middle,
 *   at the cost of more, smaller modules, which a very small print reads less easily than level Q;
 * - a margin of three modules around the code, the ODT templates set it in a cell with borders.
 *
 * @param  string $data     Content to encode
 * @param  string $filePath PNG file to write, its directory is created when missing
 * @param  int    $size     Side of the image, in pixels
 * @return bool             True when the file was written
 */
function digiriskGetQrCodePng(string $data, string $filePath, int $size = 600): bool
{
    if (!dol_strlen($data) || !function_exists('imagecreatetruecolor')) {
        return false;
    }

    require_once DOL_DOCUMENT_ROOT . '/includes/tecnickcom/tcpdf/tcpdf_barcodes_2d.php';

    $barcode = (new TCPDF2DBarcode($data, 'QRCODE,H'))->getBarcodeArray();
    $count   = (int) ($barcode['num_rows'] ?? 0);
    if ($count <= 0) {
        return false;
    }

    // Drawn four times larger, then scaled down: GD does not smooth the curves of filled shapes
    $quietZone = 3;
    $unit      = (int) ceil($size * 4 / ($count + 2 * $quietZone));
    $side      = $unit * ($count + 2 * $quietZone);

    $image  = imagecreatetruecolor($side, $side);
    $white  = imagecolorallocate($image, 0xff, 0xff, 0xff);
    $blue   = imagecolorallocate($image, 0x00, 0x67, 0xa6);
    $orange = imagecolorallocate($image, 0xe0, 0x78, 0x00);
    imagefilledrectangle($image, 0, 0, $side - 1, $side - 1, $white);

    $roundedRectangle = function (int $x1, int $y1, int $x2, int $y2, int $radius, int $color) use ($image) {
        $radius = min($radius, (int) floor(($x2 - $x1) / 2), (int) floor(($y2 - $y1) / 2));
        imagefilledrectangle($image, $x1 + $radius, $y1, $x2 - $radius, $y2, $color);
        imagefilledrectangle($image, $x1, $y1 + $radius, $x2, $y2 - $radius, $color);
        foreach ([[$x1 + $radius, $y1 + $radius], [$x2 - $radius, $y1 + $radius], [$x1 + $radius, $y2 - $radius], [$x2 - $radius, $y2 - $radius]] as $corner) {
            imagefilledellipse($image, $corner[0], $corner[1], 2 * $radius, 2 * $radius, $color);
        }
    };

    // The logo stands on a centred square of modules, as many on each side of it so it stays centred
    $logoModules = (int) round($count * 0.22);
    if (($count - $logoModules) % 2) {
        $logoModules++;
    }
    $logoStart = ($count - $logoModules) / 2;
    $logoEnd   = $logoStart + $logoModules;

    $finderOrigins = [[0, 0], [0, $count - 7], [$count - 7, 0]];
    $gap           = (int) round($unit * 0.05);

    for ($row = 0; $row < $count; $row++) {
        for ($col = 0; $col < $count; $col++) {
            if (empty($barcode['bcode'][$row][$col])) {
                continue;
            }
            // The finder patterns are drawn whole below, in their own colour
            foreach ($finderOrigins as $finderOrigin) {
                if ($row >= $finderOrigin[0] && $row < $finderOrigin[0] + 7 && $col >= $finderOrigin[1] && $col < $finderOrigin[1] + 7) {
                    continue 2;
                }
            }
            if ($row >= $logoStart && $row < $logoEnd && $col >= $logoStart && $col < $logoEnd) {
                continue;
            }

            $x = ($col + $quietZone) * $unit;
            $y = ($row + $quietZone) * $unit;
            $roundedRectangle($x + $gap, $y + $gap, $x + $unit - $gap - 1, $y + $unit - $gap - 1, (int) round($unit * 0.15), $blue);
        }
    }

    foreach ($finderOrigins as $finderOrigin) {
        $x = ($finderOrigin[1] + $quietZone) * $unit;
        $y = ($finderOrigin[0] + $quietZone) * $unit;
        $roundedRectangle($x, $y, $x + 7 * $unit - 1, $y + 7 * $unit - 1, (int) round($unit * 1.6), $orange);
        $roundedRectangle($x + $unit, $y + $unit, $x + 6 * $unit - 1, $y + 6 * $unit - 1, (int) round($unit * 1), $white);
        $roundedRectangle($x + 2 * $unit, $y + 2 * $unit, $x + 5 * $unit - 1, $y + 5 * $unit - 1, (int) round($unit * 0.6), $orange);
    }

    $logo = @imagecreatefrompng(__DIR__ . '/../img/digiriskdolibarr_color_512.png');
    if ($logo !== false) {
        // A module of white around the triangle, the way the modules keep their distance from each other
        $logoX    = (int) (($logoStart + $quietZone) * $unit + $unit);
        $logoSide = (int) (($logoModules - 2) * $unit);
        imagealphablending($image, true);
        imagecopyresampled($image, $logo, $logoX, $logoX, 0, 0, $logoSide, $logoSide, imagesx($logo), imagesy($logo));
        imagedestroy($logo);
    }

    $final = imagecreatetruecolor($size, $size);
    imagecopyresampled($final, $image, 0, 0, 0, 0, $size, $size, $side, $side);
    imagedestroy($image);

    dol_mkdir(dirname($filePath));
    $written = imagepng($final, $filePath);
    imagedestroy($final);

    return $written;
}

/**
 * Name of a signatory, linked to the card of the user or of the contact when it can be read
 *
 * @param  DoliDB                $db        Database handler
 * @param  SaturneSignature|null $signatory Signatory, null when the role has none
 * @return string                           HTML of the name, empty without signatory
 */
function digiriskMobileSignatoryNomUrl(DoliDB $db, ?SaturneSignature $signatory): string
{
    global $user;

    if ($signatory === null) {
        return '';
    }

    if ($signatory->element_type == 'user') {
        $signatoryUser = new User($db);
        // getNomUrl() leaves the link out by itself when the user card cannot be read
        if ($signatoryUser->fetch($signatory->element_id) > 0) {
            return $signatoryUser->getNomUrl(1, '', 0, 0, 0);
        }
    } elseif ($signatory->element_type == 'socpeople' && $user->hasRight('societe', 'contact', 'lire')) {
        require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';

        $contact = new Contact($db);
        if ($contact->fetch($signatory->element_id) > 0) {
            return $contact->getNomUrl(1);
        }
    }

    return dol_escape_htmltag(trim($signatory->firstname . ' ' . $signatory->lastname));
}

/**
 * Name of a third party, linked to its card when it can be read
 *
 * @param  Societe|null $thirdParty Third party, null or not fetched when there is none
 * @return string                   HTML of the name, empty without third party
 */
function digiriskMobileThirdPartyNomUrl(?Societe $thirdParty): string
{
    global $user;

    if ($thirdParty === null || $thirdParty->id <= 0) {
        return '';
    }

    return $user->hasRight('societe', 'lire') ? $thirdParty->getNomUrl(1) : dol_escape_htmltag($thirdParty->name);
}

/**
 * People who joined the public spread of a prevention plan or a fire permit, with their answers, for the
 * mobile screen of the object: the same list as at the bottom of the spread page.
 *
 * The spread belongs to DoliLetter: its attendance sheet holds the people, and the documents they provided
 * are stored under the certifications of the object. Nothing when DoliLetter is not enabled. Before anybody
 * joined, the documents each person will be asked for are already known: the block shows them from the start.
 *
 * @param  DoliDB       $db     Database handler
 * @param  CommonObject $object Prevention plan or fire permit, fetched with its lines
 * @return array                available (DoliLetter can serve the spread), certifications (code, label,
 *                              mandatory: what each person will be asked for), people (signatory, cert_states,
 *                              risks_read, signed), signed_count, risk_count, cert_sub_dir (directory of the
 *                              documents, relative to the module output), signin_sheet_url (download of the
 *                              attendance sheet PDF by the spread page, empty while the spread has no sheet)
 */
function digiriskMobileGetSpreadPeople(DoliDB $db, CommonObject $object): array
{
    global $conf;

    $spread = ['available' => false, 'certifications' => [], 'people' => [], 'signed_count' => 0, 'risk_count' => 0, 'cert_sub_dir' => '', 'signin_sheet_url' => ''];

    if (!isModEnabled('doliletter')) {
        return $spread;
    }
    dol_include_once('/doliletter/class/doliletterattendancesheet.class.php');
    dol_include_once('/doliletter/lib/doliletter_spread.lib.php');
    dol_include_once('/saturne/class/saturnesignature.class.php');
    // An older DoliLetter may lack part of them: nothing shown rather than a fatal error
    foreach (['doliletter_spread_signatory_has_identity', 'doliletter_spread_get_certification_states', 'doliletter_spread_get_not_concerned_certifications', 'doliletter_spread_get_acknowledged_risks'] as $spreadFunction) {
        if (!function_exists($spreadFunction)) {
            return $spread;
        }
    }
    if (!class_exists('DoliletterAttendanceSheet')) {
        return $spread;
    }
    $spread['available'] = true;

    $object->fetch_optionals();
    $certifications = json_decode((string) ($object->array_options['options_mobile_certifications'] ?? ''), true);
    $certifications = is_array($certifications) ? $certifications : [];
    // Labels of what the object stores, a certification disabled afterwards included
    $certificationOptions = digiriskGetCertificationOptions(false);
    foreach ($certifications as $certification) {
        if (!empty($certification['code'])) {
            $spread['certifications'][] = [
                'code'      => (string) $certification['code'],
                'label'     => $certificationOptions[$certification['code']] ?? (string) $certification['code'],
                'mandatory' => !empty($certification['mandatory'])
            ];
        }
    }

    // Same sheet as the spread page: one per object, found by its type and its id
    $attendanceSheet = new DoliletterAttendanceSheet($db, 'doliletter');
    if ($attendanceSheet->fetch(0, '', " AND object_type = 'digiriskdolibarr_" . $db->escape($object->element) . "' AND fk_object = " . ((int) $object->id)) <= 0) {
        return $spread;
    }

    // The spread page generates the sheet again before serving it, with the signatures given so far,
    // and checks the DoliLetter read right itself
    // csrf-exempt: the spread page of DoliLetter is public, add_spread.php defines NOCSRFCHECK
    $spread['signin_sheet_url'] = dol_buildpath('/doliletter/public/spread/add_spread.php', 1) . '?id=' . ((int) $object->id) . '&object_type=digiriskdolibarr_' . urlencode($object->element) . '&action=download_signin_sheet';

    $signatory   = new SaturneSignature($db, 'doliletter', $attendanceSheet->element);
    $signatories = $signatory->fetchSignatory('', $attendanceSheet->id, $attendanceSheet->element);
    if (!is_array($signatories) || empty($signatories)) {
        return $spread;
    }
    // Grouped by role: every group counts, not only the first one, or the people given a role are left out
    $allSignatories = [];
    foreach ($signatories as $roleSignatories) {
        $allSignatories += $roleSignatories;
    }
    // A signature nobody was assigned to is not a person of the spread
    $signatories = array_filter($allSignatories, 'doliletter_spread_signatory_has_identity');

    // Signed first, the latest on top, then the ones still pending: the order of the spread page
    uasort($signatories, function ($a, $b) {
        if (!empty($a->signature) && !empty($b->signature)) {
            return $b->signature_date <=> $a->signature_date;
        }
        if (!empty($a->signature) || !empty($b->signature)) {
            return !empty($a->signature) ? -1 : 1;
        }

        return $b->id <=> $a->id;
    });

    $uploadBase            = !empty($conf->digiriskdolibarr->dir_output) ? $conf->digiriskdolibarr->dir_output : $conf->ecm->dir_output . '/digiriskdolibarr';
    $spread['cert_sub_dir'] = $object->element . '/' . dol_sanitizeFileName($object->ref) . '/certifications';

    $riskCategories       = array_map('intval', array_column((array) $object->lines, 'category'));
    $spread['risk_count'] = count($riskCategories);

    foreach ($signatories as $spreadSignatory) {
        $signed = !empty($spreadSignatory->signature);
        if ($signed) {
            $spread['signed_count']++;
        }

        $spread['people'][] = [
            'signatory'   => $spreadSignatory,
            'signed'      => $signed,
            'cert_states' => empty($certifications) ? [] : doliletter_spread_get_certification_states($certifications, $certificationOptions, $uploadBase . '/' . $spread['cert_sub_dir'], $spreadSignatory->id, doliletter_spread_get_not_concerned_certifications($spreadSignatory)),
            'risks_read'  => count(array_intersect($riskCategories, array_map('intval', doliletter_spread_get_acknowledged_risks($spreadSignatory))))
        ];
    }

    return $spread;
}
