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
 * \file    view/digiriskstandard/digiriskstandard_rpsquestionnaire.php
 * \ingroup digiriskdolibarr
 * \brief   Psychosocial risk questionnaires of the company (#5324): the sessions in which the employees of a job
 *          category answer the RPS-DU grid themselves, through a public link, for their work unit. Each session
 *          shows its link and QR code, those of each of its work units, the number of answers of each work unit
 *          and their averages. The common average of the year gathers, work unit by work unit, the answers of
 *          every session of the year and of the DigiQuali surveys; closing a session records it as the
 *          psychosocial assessment of its work units.
 */

// Load DigiriskDolibarr environment
if (file_exists('../digiriskdolibarr.main.inc.php')) {
    require_once __DIR__ . '/../digiriskdolibarr.main.inc.php';
} elseif (file_exists('../../digiriskdolibarr.main.inc.php')) {
    require_once __DIR__ . '/../../digiriskdolibarr.main.inc.php';
} else {
    die('Include of digiriskdolibarr main fails');
}

// Load Dolibarr libraries
require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';

// Load DigiriskDolibarr libraries
require_once __DIR__ . '/../../class/digiriskstandard.class.php';
require_once __DIR__ . '/../../class/digiriskelement.class.php';
require_once __DIR__ . '/../../class/riskanalysis/rpsscope.class.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_digiriskstandard.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_function.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_mobile.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_riskoverview.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_rpsquestionnaire.lib.php';

// Global variables definitions
global $conf, $db, $hookmanager, $langs, $moduleNameLowerCase, $user;

// Load translation files required by the page
saturne_load_langs();

// Get parameters
$action     = GETPOST('action', 'aZ09');
$confirm    = GETPOST('confirm', 'alpha');
$sessionId  = GETPOSTINT('sessionid');
$responseId = GETPOSTINT('responseid');

// Initialize technical objects
$object          = new DigiriskStandard($db);
$digiriskElement = new DigiriskElement($db);
$project         = new Project($db);

$hookmanager->initHooks(['digiriskstandardrpsquestionnaire', 'digiriskstandardview', 'globalcard']); // Note that conf->hooks_modules contains array

// Load object
$object->fetch(getDolGlobalInt('DIGIRISKDOLIBARR_ACTIVE_STANDARD'));

// Security check - A session ends in the psychosocial assessment of its work units: the rights of the risks apply
$permissiontoread = $user->hasRight('digiriskdolibarr', 'digiriskstandard', 'read') && $user->hasRight('digiriskdolibarr', 'risk', 'read');
$permissiontoadd  = $user->hasRight('digiriskdolibarr', 'risk', 'write');

saturne_check_access($permissiontoread);

$pageUrl  = $_SERVER['PHP_SELF'];
$sessions = digiriskRpsSessionFetchAll($db);
$grid     = digiriskRpsQuestionnaireGrid();
$methods  = digiriskRpsQuestionnaireMethods();
$groups   = digiriskdolibarr_exposuregroup_fetch_all($db);
$shares   = digiriskdolibarr_exposuregroup_fetch_shares($db);

// Year of the common average shown: the current one unless another year with questionnaires is asked
$years = digiriskRpsQuestionnaireYears($db);
$year  = in_array(GETPOSTINT('year'), $years, true) ? GETPOSTINT('year') : (int) dol_print_date(dol_now(), '%Y');

// The work units of the company, in the order of the tree: the questionnaire is answered for a work unit
$activeDigiriskElements = $digiriskElement->getActiveDigiriskElements();
$elementNodes           = is_array($activeDigiriskElements) ? flatten_tree(recurse_tree(0, 0, $activeDigiriskElements)) : [];
$workUnits              = [];
foreach ($elementNodes as $elementId => $elementNode) {
    if ($elementNode['object']->element_type == 'workunit') {
        $workUnits[(int) $elementId] = $elementNode['object'];
    }
}

// The work units a session can ask (#6166): only those declared concerned by psychosocial risks
$rpsScopeStates = RpsScope::getStatesByElement($db);
$unitStates     = [];
foreach (array_keys($workUnits) as $unitId) {
    $unitStates[$unitId] = $rpsScopeStates[$unitId]['state'] ?? RpsScope::STATE_TO_QUALIFY;
}
$sessionUnitIds = array_keys(array_filter($unitStates, function ($unitState) {
    return $unitState === RpsScope::STATE_CONCERNED;
}));
// The session edited keeps the work units it already asks, even no longer concerned since
if (in_array($action, ['edit', 'updateSession'], true) && isset($sessions[$sessionId])) {
    $sessionUnitIds = array_values(array_unique(array_merge($sessionUnitIds, array_keys(array_intersect_key($sessions[$sessionId]['elements'], $workUnits)))));
}

// Answers proposed for each work unit: the exposed headcount of the job category there (0 for every category)
$proposedLimits = digiriskRpsProposedLimits($groups, $shares, array_keys($workUnits));

// The answer to delete, found in its session
$deletedResponse = null;
if (in_array($action, ['deleteResponse', 'confirm_deleteResponse'], true) && $responseId > 0 && isset($sessions[$sessionId])) {
    foreach (digiriskRpsSessionAnswerSets($db, $sessionId) as $answerSet) {
        if ($answerSet['id'] === $responseId) {
            $deletedResponse = $answerSet;
            break;
        }
    }
}

/*
 * Actions
 */

$parameters = [];
$reshook    = $hookmanager->executeHooks('doActions', $parameters, $object, $action); // Note that $action and $object may have been modified by some hooks
if ($reshook < 0) {
    setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

if (empty($reshook)) {
    // Create or update a session: a label, at least one work unit, a whole number of answers for each work unit
    if (in_array($action, ['addSession', 'updateSession'], true) && $permissiontoadd && !GETPOST('cancel', 'alpha')) {
        $label    = trim(GETPOST('label', 'alphanohtml'));
        $groupId  = GETPOSTINT('fk_exposuregroup');
        $groupId  = isset($groups[$groupId]) ? $groupId : 0;
        $unitIds  = array_values(array_intersect(array_map('intval', GETPOST('units', 'array')), $sessionUnitIds));
        $unitMax  = GETPOST('unit_max', 'array');
        // A method the configuration enables, or the one a session already has
        $method   = GETPOST('method', 'aZ09');
        if (!isset($methods[$method]) && !(isset($sessions[$sessionId]) && $sessions[$sessionId]['method'] === $method)) {
            $method = (string) array_key_first($methods);
        }

        // A work unit added without its field (page without JavaScript) takes the number proposed for it
        $unitLimits    = [];
        $invalidLimits = false;
        foreach ($unitIds as $unitId) {
            if (!array_key_exists($unitId, $unitMax)) {
                $unitLimits[$unitId] = $proposedLimits[$groupId][$unitId] ?? 0;
                continue;
            }
            $unitLimit = trim((string) $unitMax[$unitId]);
            if ($unitLimit !== '' && !ctype_digit($unitLimit)) {
                $invalidLimits = true;
            }
            $unitLimits[$unitId] = (int) $unitLimit;
        }

        $formAction = $action === 'addSession' ? 'create' : 'edit';
        if ($label === '') {
            setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentities('Label')), [], 'errors');
            $action = $formAction;
        } elseif (empty($unitIds)) {
            setEventMessages($langs->trans('PsychosocialQuestionnaireErrorNoUnit'), [], 'errors');
            $action = $formAction;
        } elseif ($invalidLimits) {
            setEventMessages($langs->trans('PsychosocialQuestionnaireErrorMaxAnswers'), [], 'errors');
            $action = $formAction;
        } else {
            $savedSessionId = $action === 'updateSession' && isset($sessions[$sessionId]) ? $sessionId : 0;
            $result         = digiriskRpsSessionSave($db, $user, $savedSessionId, $label, $groupId, $method, $unitLimits);
            if ($result > 0) {
                setEventMessages(dol_escape_htmltag($langs->transnoentities($savedSessionId > 0 ? 'PsychosocialQuestionnaireSessionUpdated' : 'PsychosocialQuestionnaireSessionCreated', $label)), []);
                header('Location: ' . $pageUrl . '#rps-session-' . $result);
                exit;
            }
            setEventMessages($db->lasterror(), [], 'errors');
        }
    }

    // Close a session: no more answers, and the common average of the year becomes the psychosocial assessment
    // of its work units
    if ($action === 'confirm_closeSession' && $confirm === 'yes' && $permissiontoadd && isset($sessions[$sessionId])) {
        $assessed = digiriskRpsSessionClose($db, $user, $sessions[$sessionId], $langs);
        if ($assessed >= 0) {
            setEventMessages(dol_escape_htmltag($langs->transnoentities('PsychosocialQuestionnaireSessionClosed', $sessions[$sessionId]['label'], $assessed)), []);
        } else {
            setEventMessages($langs->trans('PsychosocialQuestionnaireErrorClose') . ' ' . $db->lasterror(), [], 'errors');
        }
        header('Location: ' . $pageUrl . '#rps-session-' . $sessionId);
        exit;
    }

    if ($action === 'setOpenSession' && $permissiontoadd && isset($sessions[$sessionId])) {
        if (digiriskRpsSessionSetStatus($db, $user, $sessionId, DIGIRISK_RPS_SESSION_OPEN) > 0) {
            setEventMessages(dol_escape_htmltag($langs->transnoentities('PsychosocialQuestionnaireSessionReopened', $sessions[$sessionId]['label'])), []);
        } else {
            setEventMessages($db->lasterror(), [], 'errors');
        }
        header('Location: ' . $pageUrl . '#rps-session-' . $sessionId);
        exit;
    }

    if ($action === 'confirm_deleteSession' && $confirm === 'yes' && $permissiontoadd && isset($sessions[$sessionId])) {
        if (digiriskRpsSessionDelete($db, $sessionId) > 0) {
            setEventMessages(dol_escape_htmltag($langs->transnoentities('PsychosocialQuestionnaireSessionDeleted', $sessions[$sessionId]['label'])), []);
        } else {
            setEventMessages($db->lasterror(), [], 'errors');
        }
        header('Location: ' . $pageUrl);
        exit;
    }

    // Delete one answer of a session, then back to the detail of its work unit
    if ($action === 'confirm_deleteResponse' && $confirm === 'yes' && $permissiontoadd && $deletedResponse !== null) {
        if (digiriskRpsResponseDelete($db, $sessionId, $responseId) > 0) {
            setEventMessages($langs->trans('PsychosocialQuestionnaireAnswerDeleted'), []);
        } else {
            setEventMessages($db->lasterror(), [], 'errors');
        }
        header('Location: ' . $pageUrl . '#rps-session-' . $sessionId . '-unit-' . $deletedResponse['element'] . '-answers');
        exit;
    }

    // Record the common average of the year as the psychosocial assessment of a work unit, or of every work unit
    // that got answers: the one of the DigiQuali surveys, or of sessions still open, without closing them
    // Each method has its own common average: a work unit is recorded with the one of its row, or, for every work
    // unit, with the method of its latest answer
    if ($action === 'addYearAssessment' && $permissiontoadd) {
        $elementId       = GETPOSTINT('fk_element');
        $recordMethod    = digiriskRpsQuestionnaireMethod(GETPOST('method', 'aZ09'));
        $resultsByMethod = digiriskRpsYearResultsByMethod($db, $year);

        $toRecord = [];
        if ($elementId > 0) {
            if (isset($resultsByMethod[$recordMethod][$elementId], $workUnits[$elementId])) {
                $toRecord[$recordMethod][$elementId] = $resultsByMethod[$recordMethod][$elementId];
            }
        } else {
            $latestMethods = [];
            foreach ($resultsByMethod as $resultsMethod => $methodResults) {
                foreach (array_intersect_key($methodResults, $workUnits) as $unitId => $unitResult) {
                    if (!isset($latestMethods[$unitId]) || $unitResult['last'] > $latestMethods[$unitId]['last']) {
                        $latestMethods[$unitId] = ['method' => $resultsMethod, 'last' => $unitResult['last']];
                    }
                }
            }
            foreach ($latestMethods as $unitId => $latestMethod) {
                $toRecord[$latestMethod['method']][$unitId] = $resultsByMethod[$latestMethod['method']][$unitId];
            }
        }

        $recordedCount = 0;
        $recordError   = false;
        foreach ($toRecord as $resultsMethod => $methodResults) {
            $recorded = digiriskRpsRecordAssessments($db, $user, $methodResults, $resultsMethod, $year, $langs);
            if (!is_array($recorded)) {
                $recordError = true;
                break;
            }
            $recordedCount += count($recorded);
        }
        if (!$recordError) {
            setEventMessages($langs->trans('PsychosocialQuestionnaireYearRecorded', $recordedCount, $year), []);
        } else {
            setEventMessages($langs->trans('PsychosocialQuestionnaireErrorRecord') . ' ' . $db->lasterror(), [], 'errors');
        }
        header('Location: ' . $pageUrl . '?year=' . $year . '#rps-year');
        exit;
    }

    // Create the RPS-DU sheet in DigiQuali, once
    if ($action === 'addDigiQualiSheet' && $permissiontoadd && digiriskRpsDigiQualiAvailable() && digiriskRpsDigiQualiSheet($db) === null) {
        if (digiriskRpsDigiQualiCreateSheet($db, $user, $langs, $grid) > 0) {
            setEventMessages($langs->trans('PsychosocialDigiQualiSheetCreated'), []);
        } else {
            setEventMessages($langs->trans('PsychosocialDigiQualiSheetError') . ' ' . $db->lasterror(), [], 'errors');
        }
        header('Location: ' . $pageUrl . '#rps-digiquali');
        exit;
    }
}

// Averages of the work units of every session, the public link and QR code of the session and of each work unit
$sessionResults = [];
$sessionLinks   = [];
$unitLinks      = [];
foreach ($sessions as $session) {
    $sessionResults[$session['rowid']] = digiriskRpsSessionResults($db, $session);
    $sessionLinks[$session['rowid']]   = digiriskRpsSessionPublicUrl($session);
    foreach (array_keys($session['elements']) as $unitId) {
        $unitLinks[$session['rowid']][$unitId] = digiriskRpsSessionPublicUrl($session, $unitId);
    }
}

// Common averages of the year, one per method that got answers, work unit by work unit, beside the assessment in force
$yearResultsByMethod = [];
$yearUnitIds         = [];
foreach (digiriskRpsYearResultsByMethod($db, $year) as $yearMethod => $methodResults) {
    $methodResults = array_intersect_key($methodResults, $workUnits);
    if (!empty($methodResults)) {
        $yearResultsByMethod[$yearMethod] = $methodResults;
        $yearUnitIds                     += array_fill_keys(array_keys($methodResults), true);
    }
}
$unitAssessments = digiriskRpsUnitAssessments($db, array_keys($yearUnitIds));

// The DigiQuali surveys: the sheet Digirisk creates there, and the answered surveys of the year
$digiQuali = [
    'available' => digiriskRpsDigiQualiAvailable(),
    'sheet'     => digiriskRpsDigiQualiSheet($db),
    'surveys'   => 0,
];
if ($digiQuali['sheet'] !== null) {
    $digiQuali['surveys'] = count(digiriskRpsDigiQualiSurveys($db, $year));
}

// The psychosocial factors, F1 to F6, as the other psychosocial screens show them
$rpsSubCategories = [];
foreach ((Risk::getDangerSubCategories()[Risk::PSYCHOSOCIAL_CATEGORY_POSITION] ?? []) as $subCategory) {
    if ($subCategory['position'] <= 5) {
        $rpsSubCategories[(int) $subCategory['position']] = $subCategory;
    }
}
$rpsScaleLabels = [1 => $langs->trans('Weak'), 2 => $langs->trans('Moderate'), 3 => $langs->trans('High'), 4 => $langs->trans('Extreme')];

// Work units of each job category, and its headcount, proposed by the form of a session: those it can ask
$groupUnits = [];
foreach ($groups as $group) {
    $groupUnits[$group->rowid] = [];
    foreach (($shares[$group->rowid] ?? []) as $elementId => $percentage) {
        if ($percentage > 0 && in_array((int) $elementId, $sessionUnitIds, true)) {
            $groupUnits[$group->rowid][] = (int) $elementId;
        }
    }
}

// The form of a new session, or of the session edited
$sessionForm = null;
if ($permissiontoadd && ($action === 'create' || ($action === 'edit' && isset($sessions[$sessionId])))) {
    $editedSession = $action === 'edit' ? $sessions[$sessionId] : null;
    $formGroup     = GETPOSTISSET('fk_exposuregroup') ? GETPOSTINT('fk_exposuregroup') : ($editedSession['fk_exposuregroup'] ?? 0);
    $formUnits     = GETPOSTISSET('units') ? array_map('intval', GETPOST('units', 'array')) : array_keys($editedSession['elements'] ?? []);

    // Number of answers of each work unit of the form: typed, saved, or proposed from its exposed headcount
    $formLimits = [];
    $postedMax  = GETPOST('unit_max', 'array');
    foreach ($formUnits as $unitId) {
        if (!in_array($unitId, $sessionUnitIds, true)) {
            continue;
        }
        if (array_key_exists($unitId, $postedMax)) {
            $formLimits[$unitId] = trim((string) $postedMax[$unitId]);
        } elseif (isset($editedSession['elements'][$unitId])) {
            $formLimits[$unitId] = $editedSession['elements'][$unitId]['max_answers'] > 0 ? (string) $editedSession['elements'][$unitId]['max_answers'] : '';
        } else {
            $formLimits[$unitId] = isset($proposedLimits[$formGroup][$unitId]) ? (string) $proposedLimits[$formGroup][$unitId] : '';
        }
    }

    // The work units to choose, in the order of the tree, with the qualification of a work unit of the session edited
    // that is no longer concerned
    $formOptions = [];
    foreach ($workUnits as $unitId => $workUnit) {
        if (!in_array($unitId, $sessionUnitIds, true)) {
            continue;
        }
        $unitLabel = $workUnit->ref . ' - ' . $workUnit->label;
        $unitHtml  = dol_escape_htmltag($unitLabel);
        if ($unitStates[$unitId] !== RpsScope::STATE_CONCERNED) {
            $unitHtml .= ' <span class="opacitymedium">· ' . dol_escape_htmltag(RpsScope::getStateLabel($unitStates[$unitId], $langs)) . '</span>';
        }
        $formOptions[$unitId] = ['id' => $unitId, 'label' => $unitLabel, 'labelhtml' => $unitHtml];
    }

    $sessionForm = [
        'action'       => $editedSession ? 'updateSession' : 'addSession',
        'options'      => $formOptions,
        'sessionid'    => $editedSession ? $editedSession['rowid'] : 0,
        'label'        => GETPOSTISSET('label') ? GETPOST('label', 'alphanohtml') : ($editedSession['label'] ?? $langs->transnoentities('PsychosocialQuestionnaireDefaultLabel', dol_print_date(dol_now(), '%Y'))),
        'group'        => $formGroup,
        'units'        => $formUnits,
        'limits'       => $formLimits,
        // The method of a new session is picked, the one of a session that got answers is kept
        'method'       => GETPOSTISSET('method') ? digiriskRpsQuestionnaireMethod(GETPOST('method', 'aZ09')) : ($editedSession['method'] ?? (string) array_key_first($methods)),
        'methodLocked' => !empty($editedSession['total']),
        // A work unit that got answers stays in the session
        'locked'       => array_keys(array_filter($editedSession['elements'] ?? [], function ($sessionElement) {
            return $sessionElement['count'] > 0;
        })),
    ];
}

/*
 * View
 */

$title   = $langs->trans('PsychosocialQuestionnaires');
$helpUrl = 'FR:Module_Digirisk';

digirisk_header($title, $helpUrl);

$form = new Form($db);

// Confirmation to close or delete a session
if ($action === 'closeSession' && isset($sessions[$sessionId])) {
    print $form->formconfirm($pageUrl . '?sessionid=' . $sessionId, $langs->trans('PsychosocialQuestionnaireCloseSession'), dol_escape_htmltag($langs->transnoentities('PsychosocialQuestionnaireConfirmClose', $sessions[$sessionId]['label'], $sessions[$sessionId]['year'])), 'confirm_closeSession', '', 'yes', 1);
}
if ($action === 'deleteSession' && isset($sessions[$sessionId])) {
    print $form->formconfirm($pageUrl . '?sessionid=' . $sessionId, $langs->trans('PsychosocialQuestionnaireDeleteSession'), dol_escape_htmltag($langs->transnoentities('PsychosocialQuestionnaireConfirmDelete', $sessions[$sessionId]['label'], $sessions[$sessionId]['total'])), 'confirm_deleteSession', '', 'yes', 1);
}
if ($action === 'deleteResponse' && $deletedResponse !== null) {
    $deletedUnit = isset($workUnits[$deletedResponse['element']]) ? $workUnits[$deletedResponse['element']]->ref . ' - ' . $workUnits[$deletedResponse['element']]->label : '-';
    $confirmText = $langs->transnoentities('PsychosocialQuestionnaireConfirmDeleteAnswer', dol_print_date($deletedResponse['date'], 'dayhour'), $deletedUnit);
    print $form->formconfirm($pageUrl . '?sessionid=' . $sessionId . '&responseid=' . $responseId, $langs->trans('PsychosocialQuestionnaireDeleteAnswer'), dol_escape_htmltag($confirmText), 'confirm_deleteResponse', '', 'yes', 1);
}

saturne_get_fiche_head($object, 'standardRpsQuestionnaire', $title);

// Project
$moreHtmlRef = '<div class="refidno">';
$project->fetch(getDolGlobalInt('DIGIRISKDOLIBARR_DU_PROJECT'));
$moreHtmlRef .= $langs->trans('Project') . ' : ' . getNomUrlProject($project, 1, 'blank', 1);
$moreHtmlRef .= '</div>';

$moduleNameLowerCase = 'mycompany';
saturne_banner_tab($object, 'ref', 'none', 0, 'ref', 'ref', $moreHtmlRef, true);
$moduleNameLowerCase = 'digiriskdolibarr';

require __DIR__ . '/../../core/tpl/riskanalysis/rpsquestionnaire/digiriskdolibarr_rpsquestionnaire_view.tpl.php';

print dol_get_fiche_end();

// End of page
llxFooter();
$db->close();
