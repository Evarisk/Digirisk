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
 * \file    core/ajax/save_rps_criterion.php
 * \ingroup digiriskdolibarr
 * \brief   Additional psychosocial criteria of the entity (#5877), from the window of the criteria of the
 *          psychosocial risks tab (core/tpl/riskanalysis/risk/digiriskdolibarr_rps_dict_modal.tpl.php).
 *          JSON in, JSON out: {success: 1, id} or {error}.
 *          - save: create or update a criterion (id, label, question, sub_category, reversed)
 *          - active: ask it again or no longer (id, active)
 *          - delete: delete a criterion without answers (id)
 *          - reword: reword the questions of an INRS criterion (position, question, question_self) and give it the
 *            direction they are read in (reversed, the direction stays when it is missing)
 *          - restore: give an INRS criterion its own questions and direction back (position)
 */

if (file_exists('../digiriskdolibarr.main.inc.php')) {
    require_once __DIR__ . '/../digiriskdolibarr.main.inc.php';
} elseif (file_exists('../../digiriskdolibarr.main.inc.php')) {
    require_once __DIR__ . '/../../digiriskdolibarr.main.inc.php';
} else {
    die('Include of digiriskdolibarr main fails');
}

require_once __DIR__ . '/../../lib/digiriskdolibarr_rpscriterion.lib.php';

global $db, $langs, $user;

saturne_load_langs();

header('Content-Type: application/json');

// The criteria rate the psychosocial risks of every work unit: the right to write the risks
if (empty($user->id) || !$user->hasRight('digiriskdolibarr', 'risk', 'write')) {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid data']);
    exit;
}

$action = (string) ($data['action'] ?? '');
$id     = (int) ($data['id'] ?? 0);

if ($action === 'save') {
    $result = digiriskRpsCustomCriterionSave($db, $user, $id, (int) ($data['sub_category'] ?? -1), (string) ($data['label'] ?? ''), (string) ($data['question'] ?? ''), !empty($data['reversed']));
    if ($result === -2) {
        http_response_code(400);
        echo json_encode(['error' => $langs->transnoentities('PsychosocialCustomCriterionRequired')]);
        exit;
    }
    if ($result < 0) {
        http_response_code(500);
        echo json_encode(['error' => $db->lasterror()]);
        exit;
    }
    echo json_encode(['success' => 1, 'id' => $result]);
    exit;
}

// Questions of an INRS criterion in the words of the entity, or back to those of the INRS
if ($action === 'reword' || $action === 'restore') {
    $position = (int) ($data['position'] ?? 0);
    if ($action === 'reword') {
        // A page loaded before the direction could be changed does not send it: the direction stays
        $reversed = array_key_exists('reversed', $data) ? !empty($data['reversed']) : null;
        $result   = digiriskRpsInrsCriterionReword($db, $user, $position, (string) ($data['question'] ?? ''), (string) ($data['question_self'] ?? ''), $reversed);
    } else {
        $result = digiriskRpsInrsCriterionRestore($db, $position);
    }
    if ($result === -2) {
        http_response_code(400);
        echo json_encode(['error' => $langs->transnoentities('PsychosocialInrsCriterionRequired')]);
        exit;
    }
    if ($result < 0) {
        http_response_code(500);
        echo json_encode(['error' => $db->lasterror()]);
        exit;
    }
    echo json_encode(['success' => 1, 'position' => $position]);
    exit;
}

if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing criterion']);
    exit;
}

if ($action === 'active') {
    if (digiriskRpsCustomCriterionSetActive($db, $user, $id, !empty($data['active'])) < 0) {
        http_response_code(500);
        echo json_encode(['error' => $db->lasterror()]);
        exit;
    }
    echo json_encode(['success' => 1, 'id' => $id]);
    exit;
}

if ($action === 'delete') {
    $result = digiriskRpsCustomCriterionDelete($db, $id);
    if ($result === -2) {
        http_response_code(409);
        echo json_encode(['error' => $langs->transnoentities('PsychosocialCustomCriterionAnswered')]);
        exit;
    }
    if ($result < 0) {
        http_response_code(500);
        echo json_encode(['error' => $db->lasterror()]);
        exit;
    }
    echo json_encode(['success' => 1, 'id' => $id]);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Unknown action']);
