<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    core/ajax/save_rps_assessment.php
 * \ingroup digiriskdolibarr
 * \brief   Enregistrement consolide des risques psychosociaux.
 *
 *          Contrairement a create_risk.php, qui cree un risque par critere coté et fait
 *          donc gonfler la liste des risques d'une unite de 26 lignes a chaque grille,
 *          cet appel maintient UN SEUL risque psychosocial par unite de travail :
 *          - le risque de categorie 17 de l'unite est reutilise s'il existe, cree sinon,
 *          - une evaluation porte la cotation consolidee de la grille,
 *          - le detail par critere part dans llx_digiriskdolibarr_rpsanswer.
 *
 *          Gere aussi la qualification du perimetre (concernee / non concernee).
 */

if (file_exists('../digiriskdolibarr.main.inc.php')) {
    require_once __DIR__ . '/../digiriskdolibarr.main.inc.php';
} elseif (file_exists('../../digiriskdolibarr.main.inc.php')) {
    require_once __DIR__ . '/../../digiriskdolibarr.main.inc.php';
} else {
    die('Include of digiriskdolibarr main fails');
}

require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
require_once DOL_DOCUMENT_ROOT . '/projet/class/task.class.php';
require_once __DIR__ . '/../../class/riskanalysis/risk.class.php';
require_once __DIR__ . '/../../class/riskanalysis/riskassessment.class.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_risk.lib.php';

global $conf, $db, $langs, $user;

// Les messages d'erreur sont affiches tels quels par js/modules/psychosocialScope.js
saturne_load_langs();

header('Content-Type: application/json');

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

$action    = $data['action'] ?? '';
$elementId = (int) ($data['fk_element'] ?? 0);

// La qualification peut viser plusieurs unites d'un coup : la selection du tableau du niveau 0
$elementIds = $elementId > 0 ? [$elementId] : [];
if (in_array($action, ['scope', 'consolidate_all'], true) && isset($data['fk_elements']) && is_array($data['fk_elements'])) {
    $elementIds = array_values(array_unique(array_filter(array_map('intval', $data['fk_elements']), function ($id) {
        return $id > 0;
    })));
}

if (empty($elementIds)) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing work unit']);
    exit;
}

// Chaque unite visee doit etre une unite de travail active de l'entite (#5881) : ni un element a la corbeille, ni une
// unite d'une autre entite. Le perimetre RPS appartient a l'entite courante. Un groupement ne l'est que si la
// configuration fait evaluer les groupements (#6146)
$digiriskElement     = new DigiriskElement($db);
$activeEntityElements = $digiriskElement->getActiveDigiriskElements();
$rpsElementTypes      = Risk::isPsychosocialGroupmentAssessment() ? ['workunit', 'groupment'] : ['workunit'];
foreach ($elementIds as $checkedElementId) {
    if (!is_array($activeEntityElements) || !isset($activeEntityElements[$checkedElementId]) || !in_array($activeEntityElements[$checkedElementId]->element_type, $rpsElementTypes, true)) {
        http_response_code(404);
        echo json_encode(['error' => $langs->transnoentities('PsychosocialWorkUnitNotFound', $checkedElementId)]);
        exit;
    }
}

/* --------------------------------------------------------------------------
 * Qualification du perimetre : une ligne par unite de travail
 * ----------------------------------------------------------------------- */

if ($action == 'scope') {
    $concerned = (int) ($data['concerned'] ?? -1);
    if (!in_array($concerned, [RpsScope::STATE_TO_QUALIFY, RpsScope::STATE_NOT_CONCERNED, RpsScope::STATE_CONCERNED], true)) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid state']);
        exit;
    }

    // Le motif d'une non-exposition est obligatoire : le DU doit pouvoir la justifier (#5881)
    $reason = trim((string) ($data['reason'] ?? ''));
    if ($concerned === RpsScope::STATE_NOT_CONCERNED && $reason === '') {
        http_response_code(400);
        echo json_encode(['error' => $langs->transnoentities('PsychosocialReasonRequired')]);
        exit;
    }

    $db->begin();

    // Toutes les unites ou aucune : une selection a moitie qualifiee ne se verrait pas dans le tableau.
    // Chaque changement passe par RpsScope : il laisse un evenement sur l'unite (#5882)
    foreach ($elementIds as $scopeElementId) {
        $rpsScope = new RpsScope($db);
        if ($rpsScope->qualify($user, $scopeElementId, $concerned, $reason) < 0) {
            $db->rollback();
            http_response_code(500);
            echo json_encode(['error' => $rpsScope->errorsToString() ?: $rpsScope->error]);
            exit;
        }
    }

    $db->commit();
    echo json_encode(['success' => 1, 'concerned' => $concerned, 'elements' => $elementIds]);
    exit;
}

/* --------------------------------------------------------------------------
 * Ajout d'une action de prevention, sans repasser par l'evaluation
 * ----------------------------------------------------------------------- */

if ($action == 'task_create') {
    $taskLabel = trim((string) ($data['label'] ?? ''));
    if ($taskLabel === '') {
        http_response_code(400);
        echo json_encode(['error' => $langs->transnoentities('PsychosocialActionLabelMissing')]);
        exit;
    }

    // L'action se rattache au risque de l'evaluation consolidee, comme celles saisies dans l'evaluation
    $riskId = Risk::getConsolidatedPsychosocialRiskId($db, $elementId);
    if ($riskId <= 0) {
        http_response_code(409);
        echo json_encode(['error' => $langs->transnoentities('PsychosocialAssessBeforeAction')]);
        exit;
    }

    // Le facteur vise part en tete du libelle, comme pour les actions saisies dans l'evaluation
    $factor = (int) ($data['factor'] ?? -1);
    foreach ((Risk::getDangerSubCategories()[Risk::PSYCHOSOCIAL_CATEGORY_POSITION] ?? []) as $subCategory) {
        if ((int) $subCategory['position'] === $factor && $factor <= 5) {
            $taskLabel = $langs->transnoentities($subCategory['label']) . ' : ' . $taskLabel;
        }
    }

    list($refTaskMod) = saturne_require_objects_mod(['project/task' => $conf->global->PROJECT_TASK_ADDON], 'digiriskdolibarr');

    $db->begin();

    $task                                   = new Task($db);
    $task->ref                              = $refTaskMod->getNextValue('', $task);
    $task->label                            = $taskLabel;
    $task->description                      = '';
    $task->status                           = 1;
    $task->progress                         = 0;
    $task->fk_project                       = $conf->global->DIGIRISKDOLIBARR_DU_PROJECT;
    $task->array_options['options_fk_risk'] = $riskId;
    $task->date_start                       = dol_now();
    $task->date_end                         = dol_now() + 30 * 86400;

    if ($task->create($user) <= 0) {
        $db->rollback();
        http_response_code(500);
        echo json_encode(['error' => $task->errorsToString() ?: $task->error]);
        exit;
    }

    $db->commit();
    echo json_encode(['success' => 1, 'task' => $task->id, 'ref' => $task->ref]);
    exit;
}

/* --------------------------------------------------------------------------
 * Action existante liee au risque psychosocial de l'unite, sans changer le risque
 * pour lequel elle a ete creee (#5878) : recherche, liaison, deliaison
 * ----------------------------------------------------------------------- */

if (in_array($action, ['task_search', 'task_link', 'task_unlink'], true)) {
    $riskId = Risk::getConsolidatedPsychosocialRiskId($db, $elementId);
    $risk   = new Risk($db);
    if ($riskId <= 0 || $risk->fetch($riskId) <= 0) {
        http_response_code(409);
        echo json_encode(['error' => $langs->transnoentities('PsychosocialAssessBeforeAction')]);
        exit;
    }

    if ($action == 'task_search') {
        echo json_encode(['success' => 1, 'tasks' => $risk->searchLinkableTasks((string) ($data['search'] ?? ''))]);
        exit;
    }

    $taskId = (int) ($data['task_id'] ?? 0);
    $task   = new Task($db);
    // Seule une action du projet du document unique se lie : pas n'importe quelle tache de l'instance
    if ($taskId <= 0 || $task->fetch($taskId) <= 0 || (int) $task->fk_project !== getDolGlobalInt('DIGIRISKDOLIBARR_DU_PROJECT')) {
        http_response_code(404);
        echo json_encode(['error' => $langs->transnoentities('PsychosocialActionNotFound')]);
        exit;
    }

    $result = $action == 'task_link' ? $risk->linkTask($user, $taskId) : $risk->unlinkTask($user, $taskId);
    if ($result < 0) {
        http_response_code(500);
        echo json_encode(['error' => $risk->errorsToString() ?: $risk->error]);
        exit;
    }

    echo json_encode(['success' => 1, 'task' => $taskId]);
    exit;
}

/* --------------------------------------------------------------------------
 * Pilotage d'une action : responsable, echeance, etat, suppression.
 * Le bloc psychosocial affiche le plan d'action de l'unite ; il doit aussi
 * permettre de le tenir, sans ouvrir chaque tache une par une.
 * ----------------------------------------------------------------------- */

if ($action == 'task_update' || $action == 'task_delete') {
    $taskId = (int) ($data['task_id'] ?? 0);
    if ($taskId <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing task']);
        exit;
    }

    // La tache doit bien etre une action du risque psychosocial de cette unite :
    // cet appel ne doit pas servir a modifier n'importe quelle tache du projet.
    $sql  = 'SELECT t.rowid FROM ' . MAIN_DB_PREFIX . 'projet_task t';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet_task_extrafields te ON te.fk_object = t.rowid';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'digiriskdolibarr_risk r ON r.rowid = te.fk_risk';
    $sql .= ' WHERE t.rowid = ' . $taskId;
    $sql .= ' AND r.fk_element = ' . $elementId;
    $sql .= ' AND r.category = ' . (int) Risk::PSYCHOSOCIAL_CATEGORY_POSITION;
    $sql .= ' AND r.entity IN (' . getEntity('digiriskelement') . ')';

    $resql   = $db->query($sql);
    $ownTask = $resql && $db->num_rows($resql) > 0;

    // Une action liee au risque psychosocial de l'unite (#5878) se pilote d'ici aussi, mais ne s'y supprime
    // pas : elle appartient au risque pour lequel elle a ete creee, elle se delie
    $linkedTask = false;
    if (!$ownTask) {
        $unitRiskId = Risk::getConsolidatedPsychosocialRiskId($db, $elementId);
        $linkedTask = $unitRiskId > 0 && in_array($taskId, Risk::getLinkedTaskIdsByRisk($db, [$unitRiskId])[$unitRiskId] ?? [], true);
    }
    if (!$ownTask && !$linkedTask) {
        http_response_code(404);
        echo json_encode(['error' => $langs->transnoentities('PsychosocialActionNotFoundOnUnit')]);
        exit;
    }
    if ($linkedTask && $action == 'task_delete') {
        http_response_code(409);
        echo json_encode(['error' => $langs->transnoentities('PsychosocialLinkedActionUnlinkOnly')]);
        exit;
    }

    $task = new Task($db);
    if ($task->fetch($taskId) <= 0) {
        http_response_code(404);
        echo json_encode(['error' => $langs->transnoentities('PsychosocialActionNotFound')]);
        exit;
    }

    $db->begin();

    if ($action == 'task_delete') {
        if ($task->delete($user) <= 0) {
            $db->rollback();
            http_response_code(500);
            echo json_encode(['error' => $task->errorsToString() ?: $task->error]);
            exit;
        }

        $db->commit();
        echo json_encode(['success' => 1, 'deleted' => $taskId]);
        exit;
    }

    if (array_key_exists('done', $data)) {
        // Une action faite est a 100 % : c'est ce que lit la fiche de tache et le plan d'action
        $task->progress = !empty($data['done']) ? 100 : 0;
    }

    if (array_key_exists('due', $data)) {
        $due              = trim((string) $data['due']);
        $task->date_end   = $due !== '' ? strtotime($due) : null;
    }

    if ($task->update($user) <= 0) {
        $db->rollback();
        http_response_code(500);
        echo json_encode(['error' => $task->errorsToString() ?: $task->error]);
        exit;
    }

    if (array_key_exists('owner', $data)) {
        $owner = (int) $data['owner'];

        // Un seul responsable : les contacts internes precedents sont retires avant d'ajouter
        foreach (($task->liste_contact(-1, 'internal') ?: []) as $contact) {
            if ($contact['code'] == 'TASKEXECUTIVE') {
                $task->delete_contact($contact['rowid']);
            }
        }

        if ($owner > 0 && $task->add_contact($owner, 'TASKEXECUTIVE', 'internal') < 0) {
            $db->rollback();
            http_response_code(500);
            echo json_encode(['error' => $task->errorsToString() ?: $task->error]);
            exit;
        }
    }

    $db->commit();
    echo json_encode(['success' => 1, 'task' => $taskId]);
    exit;
}
/* --------------------------------------------------------------------------
 * Consolidation : les risques psychosociaux eclates d'une unite deviennent
 * une evaluation unique, et les originaux partent aux archives.
 * ----------------------------------------------------------------------- */

if ($action == 'consolidate') {
    $risk   = new Risk($db);
    $report = $risk->consolidatePsychosocialRisks($user, $elementId);

    if ($report['result'] < 0) {
        http_response_code(500);
        echo json_encode(['error' => $report['error']]);
        exit;
    }
    if ($report['result'] == 0) {
        echo json_encode(['success' => 0, 'message' => $langs->transnoentities('PsychosocialNothingToConsolidate')]);
        exit;
    }

    echo json_encode([
        'success'  => 1,
        'archived' => $report['archived'],
        'fk_risk'  => $report['fk_risk'],
        'cotation' => $report['cotation'],
    ]);
    exit;
}

/* --------------------------------------------------------------------------
 * Consolidation de plusieurs unites d'un coup, depuis le niveau 0 (#5883) :
 * une transaction par unite, puis un compte rendu
 * ----------------------------------------------------------------------- */

if ($action == 'consolidate_all') {
    $risk     = new Risk($db);
    $response = ['success' => 1, 'units' => 0, 'risks' => 0, 'archived' => 0, 'nothing' => [], 'failed' => []];

    foreach ($elementIds as $consolidatedElementId) {
        $unitRef = $activeEntityElements[$consolidatedElementId]->ref;
        $report  = $risk->consolidatePsychosocialRisks($user, $consolidatedElementId);

        if ($report['result'] < 0) {
            $response['failed'][] = ['ref' => $unitRef, 'error' => $report['error']];
        } elseif ($report['result'] == 0) {
            $response['nothing'][] = $unitRef;
        } else {
            $response['units']++;
            $response['risks']    += $report['consolidated'];
            $response['archived'] += $report['archived'];
        }
    }

    // Le compte rendu, tel que l'ecran l'affiche
    $lines = [$langs->transnoentities('PsychosocialConsolidateAllReport', $response['units'], $response['archived'])];
    if (!empty($response['nothing'])) {
        $lines[] = $langs->transnoentities('PsychosocialConsolidateAllNothing', implode(', ', $response['nothing']));
    }
    foreach ($response['failed'] as $failure) {
        $lines[] = $langs->transnoentities('PsychosocialConsolidateAllFailed', $failure['ref'], $failure['error']);
    }
    $response['message'] = implode("\n", $lines);

    echo json_encode($response);
    exit;
}

/* --------------------------------------------------------------------------
 * Evaluation : un risque, une evaluation, N reponses
 * ----------------------------------------------------------------------- */

if ($action != 'assessment') {
    http_response_code(400);
    echo json_encode(['error' => 'Unknown action']);
    exit;
}

$answers = (isset($data['answers']) && is_array($data['answers'])) ? $data['answers'] : [];
if (empty($answers)) {
    http_response_code(400);
    echo json_encode(['error' => 'No answer']);
    exit;
}

// Evaluer une unite declaree non concernee la repasse concernee et efface son motif : pas sans l'accord
// explicite de l'utilisateur, que l'ecran demande sur cette reponse (#5881)
$unitScope = new RpsScope($db);
if ($unitScope->fetchByElement($elementId) > 0 && (int) $unitScope->concerned === RpsScope::STATE_NOT_CONCERNED && empty($data['confirm_concerned'])) {
    http_response_code(409);
    echo json_encode([
        'error'  => $langs->transnoentities('PsychosocialAssessNotConcernedConfirm', $activeEntityElements[$elementId]->ref, (string) $unitScope->reason),
        'code'   => 'not_concerned',
        'reason' => (string) $unitScope->reason,
    ]);
    exit;
}

// Un facteur prend la moyenne de ses criteres, l'unite la moyenne de ses facteurs ; ou, si la
// configuration le demande (DIGIRISKDOLIBARR_RPS_RATING_WORST), le niveau le plus eleve a chaque
// etape, pour qu'un facteur rouge ne soit pas noye par des facteurs verts
$factorCriteria = [];
foreach ($answers as $answer) {
    $factor = (int) ($answer['sub_category'] ?? 0);
    $scale  = (int) ($answer['scale'] ?? 0);
    if ($scale < 1 || $scale > 4) {
        continue;
    }
    // Les positions 6 et 7 decrivent le contexte de prevention et l'impact des RPS :
    // elles sont conservees avec l'evaluation mais n'entrent pas dans la cotation.
    if ($factor > 5) {
        continue;
    }
    $factorCriteria[$factor][] = $scale;
}

$byFactor = [];
foreach ($factorCriteria as $factor => $criteria) {
    $byFactor[$factor] = Risk::getPsychosocialRatingLevel($criteria);
}

if (empty($byFactor)) {
    http_response_code(400);
    echo json_encode(['error' => 'No valid answer']);
    exit;
}

$scaleToCotation   = [1 => 0, 2 => 48, 3 => 51, 4 => 100];
$consolidatedValue = $scaleToCotation[Risk::getPsychosocialRatingLevel($byFactor)];

$assessmentDate = !empty($data['date']) ? strtotime($data['date']) : dol_now();

$db->begin();

$risk           = new Risk($db);
$riskAssessment = new RiskAssessment($db);
$project        = new Project($db);

$numberingModuleName = [
    'riskanalysis/' . $risk->element           => $conf->global->DIGIRISKDOLIBARR_RISK_ADDON,
    'riskanalysis/' . $riskAssessment->element => $conf->global->DIGIRISKDOLIBARR_RISKASSESSMENT_ADDON,
    $project->element                          => $conf->global->PROJECT_ADDON,
    'project/task'                             => $conf->global->PROJECT_TASK_ADDON,
];
list($refRiskMod, $refEvaluationMod, $refProjectMod, $refTaskMod) = saturne_require_objects_mod($numberingModuleName, 'digiriskdolibarr');

// Le risque psychosocial consolide de l'unite : celui qui ne porte pas de facteur et dont la derniere
// evaluation vient de ce bloc, ou qui n'en a pas encore. Les risques de l'ancienne methode, un par
// facteur, ne sont pas repris ici, ni ceux saisis avant le bloc avec leur propre cotation.
$riskId = Risk::getConsolidatedPsychosocialRiskId($db, $elementId);

if ($riskId <= 0) {
    $risk               = new Risk($db);
    $risk->fk_element   = $elementId;
    $risk->ref          = $refRiskMod->getNextValue($risk);
    $risk->category     = Risk::PSYCHOSOCIAL_CATEGORY_POSITION;
    $risk->sub_category = Risk::SUB_CATEGORY_NOT_SPECIFIED;
    $risk->description  = $langs->transnoentities('PsychosocialRisks');
    $risk->status       = 1;
    $risk->fk_projet    = $conf->global->DIGIRISKDOLIBARR_DU_PROJECT;

    if ($risk->create($user) <= 0) {
        $db->rollback();
        http_response_code(500);
        echo json_encode(['error' => $risk->errorsToString() ?: $risk->error]);
        exit;
    }
    $riskId = $risk->id;
}

$evaluation                      = new RiskAssessment($db);
$evaluation->fk_risk             = $riskId;
$evaluation->ref                 = $refEvaluationMod->getNextValue($evaluation);
$evaluation->cotation            = $consolidatedValue;
$evaluation->status              = 1;
$evaluation->method              = 'rps';
$evaluation->comment             = trim((string) ($data['comment'] ?? ''));
$evaluation->date_riskassessment = $assessmentDate;

// Le rapport joint pendant la saisie (photos et documents) rejoint le dossier de l'evaluation
digiriskRiskAssessmentMovePhotos($conf->digiriskdolibarr->multidir_output[$conf->entity] . '/' . digiriskRiskAssessmentPsychosocialWorkDir($elementId), $evaluation);

if ($evaluation->create($user) <= 0) {
    $db->rollback();
    http_response_code(500);
    echo json_encode(['error' => $evaluation->errorsToString() ?: $evaluation->error]);
    exit;
}

foreach ($answers as $answer) {
    $scale = (int) ($answer['scale'] ?? 0);
    if ($scale < 1 || $scale > 4) {
        continue;
    }

    $rpsAnswer = new RpsAnswer($db);
    if ($rpsAnswer->createAnswer($user, (int) $evaluation->id, (int) ($answer['criterion'] ?? 0), (string) ($answer['label'] ?? ''), (int) ($answer['sub_category'] ?? 0), $scale, (string) ($answer['comment'] ?? '')) <= 0) {
        $db->rollback();
        http_response_code(500);
        echo json_encode(['error' => $rpsAnswer->errorsToString() ?: $rpsAnswer->error]);
        exit;
    }
}

// Une action de prevention par facteur demande, rattachee au risque consolide.
// Le responsable est pose comme contact interne TASKEXECUTIVE : c'est ce que lit la
// fiche de la tache, et ce qui fait apparaitre l'action dans "mes taches".
foreach (($data['tasks'] ?? []) as $taskData) {
    $taskLabel = trim((string) (is_array($taskData) ? ($taskData['label'] ?? '') : $taskData));
    if ($taskLabel === '') {
        continue;
    }

    $taskOwner = is_array($taskData) ? (int) ($taskData['owner'] ?? 0) : 0;
    $taskDue   = is_array($taskData) ? trim((string) ($taskData['due'] ?? '')) : '';

    $task                                   = new Task($db);
    $task->ref                              = $refTaskMod->getNextValue('', $task);
    $task->label                            = $taskLabel;
    $task->description                      = '';
    $task->status                           = 1;
    $task->progress                         = 0;
    $task->fk_project                       = $conf->global->DIGIRISKDOLIBARR_DU_PROJECT;
    $task->array_options['options_fk_risk'] = $riskId;
    $task->date_start                       = dol_now();
    $task->date_end                         = $taskDue !== '' ? strtotime($taskDue) : (dol_now() + 30 * 86400);

    if ($task->create($user) <= 0) {
        $db->rollback();
        http_response_code(500);
        echo json_encode(['error' => $task->errorsToString() ?: $task->error]);
        exit;
    }

    if ($taskOwner > 0 && $task->add_contact($taskOwner, 'TASKEXECUTIVE', 'internal') < 0) {
        $db->rollback();
        http_response_code(500);
        echo json_encode(['error' => $task->errorsToString() ?: $task->error]);
        exit;
    }
}

// La qualification suit l'evaluation : evaluer une unite, c'est la declarer concernee. Le motif d'une
// ancienne non-exposition est vide, et l'evaluation ne passe pas si la qualification echoue
$rpsScope = new RpsScope($db);
if ($rpsScope->qualify($user, $elementId, RpsScope::STATE_CONCERNED) < 0) {
    $db->rollback();
    http_response_code(500);
    echo json_encode(['error' => $rpsScope->errorsToString() ?: $rpsScope->error]);
    exit;
}

$db->commit();

echo json_encode([
    'success'    => 1,
    'fk_risk'    => $riskId,
    'assessment' => $evaluation->ref,
    'cotation'   => $consolidatedValue,
    'factors'    => count($byFactor),
]);
