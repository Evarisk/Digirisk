<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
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
 * \file    core/ajax/import_rps_grid.php
 * \ingroup digiriskdolibarr
 * \brief   Import of the RPS-DU grid of the INRS filled outside Digirisk into the psychosocial assessment modal of a
 *          work unit (#5324).
 *
 * Posted by js/modules/psychosocialScope.js with the spreadsheet. Sends back the answer read for each criterion
 * and the notes of the group: the modal shows them, the user checks them and saves the assessment as usual. The
 * spreadsheet itself joins the report of the assessment being typed (its work folder), with the media block
 * refreshed.
 */

if (file_exists('../digiriskdolibarr.main.inc.php')) {
    require_once __DIR__ . '/../digiriskdolibarr.main.inc.php';
} elseif (file_exists('../../digiriskdolibarr.main.inc.php')) {
    require_once __DIR__ . '/../../digiriskdolibarr.main.inc.php';
} else {
    die('Include of digiriskdolibarr main fails');
}

require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
require_once __DIR__ . '/../../class/digiriskelement.class.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_risk.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_rpsquestionnaire.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_rpsgridimport.lib.php';

global $conf, $db, $langs, $user;

saturne_load_langs();

header('Content-Type: application/json');

/**
 * Stop with an error message, shown as is by the modal
 *
 * @param  int    $code    HTTP status
 * @param  string $message Message
 * @return void
 */
function digiriskRpsGridImportFail(int $code, string $message): void
{
    http_response_code($code);
    echo json_encode(['success' => false, 'error' => $message]);
    exit;
}

if (empty($user->id) || !$user->hasRight('digiriskdolibarr', 'risk', 'write')) {
    digiriskRpsGridImportFail(403, 'Forbidden');
}

$elementId       = GETPOSTINT('fk_element');
$digiriskElement = new DigiriskElement($db);
if ($elementId <= 0 || $digiriskElement->fetch($elementId) <= 0) {
    digiriskRpsGridImportFail(400, $langs->transnoentities('ErrorRecordNotFound'));
}

$upload = $_FILES['grid'] ?? null;
if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
    digiriskRpsGridImportFail(400, $langs->transnoentities('PsychosocialGridImportNoFile'));
}

// The INRS spreadsheet weighs some 50 kB: a few megabytes leave room for photos pasted in it
$fileName  = dol_sanitizeFileName((string) $upload['name']);
$extension = dol_strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
if (!in_array($extension, ['xlsx', 'xlsm', 'xls', 'ods'], true) || $upload['size'] > 10 * 1024 * 1024) {
    digiriskRpsGridImportFail(400, $langs->transnoentities('PsychosocialGridImportWrongFile'));
}

$grid   = digiriskRpsQuestionnaireGrid();
$result = digiriskRpsGridImportRead($upload['tmp_name'], $grid);
if ($result['error'] !== '') {
    digiriskRpsGridImportFail(400, $langs->transnoentities($result['error']));
}

// The spreadsheet joins the report of the assessment being typed: saving the assessment moves it with the rest
$workDir     = digiriskRiskAssessmentPsychosocialWorkDir($elementId);
$documentDir = $conf->digiriskdolibarr->multidir_output[$conf->entity] . '/' . $workDir . '/documents';
if (dol_mkdir($documentDir) >= 0) {
    $target = $documentDir . '/' . $fileName;
    if (dol_is_file($target)) {
        $target = $documentDir . '/' . pathinfo($fileName, PATHINFO_FILENAME) . '_' . dol_print_date(dol_now(), '%Y%m%d%H%M%S') . '.' . $extension;
    }
    dol_move_uploaded_file($upload['tmp_name'], $target, 1, 0, $upload['error']);
}

// Labels of the criteria left aside, for the message of the modal
$criterionLabels = function (array $positions) use ($grid): array {
    $labels = [];
    foreach ($positions as $position) {
        $labels[] = $position . '. ' . $grid[$position]['name'];
    }
    return $labels;
};

$message = $langs->transnoentities('PsychosocialGridImported', count($result['answers']), count($grid));

echo json_encode([
    'success'    => true,
    'answers'    => (object) $result['answers'],
    'comments'   => (object) $result['comments'],
    'unanswered' => $criterionLabels($result['unanswered']),
    'ambiguous'  => $criterionLabels($result['ambiguous']),
    'message'    => $message,
    'report'     => digiriskRiskAssessmentMediaBlock($workDir, null, true, false),
]);
