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
 * \file    lib/digiriskdolibarr_rpsquestionnaire.lib.php
 * \ingroup digiriskdolibarr
 * \brief   Psychosocial risk questionnaires (#5324): the employees answer the RPS-DU grid of the INRS brochure
 *          ED 6403 themselves, anonymously, through a public link.
 *
 * A session targets a job category (an exposure group of #5644, or every category, the respondent then gives
 * his) and some work units, each with the number of answers it accepts, proposed from its exposed headcount.
 * Each answer is given for one of those work units, through the link of the session or the link of the work
 * unit. The answers of a work unit are averaged criterion by criterion, then read as the grid of the assessment
 * modal reads them: a criterion takes the level of its average, a factor the average of its criteria, the work
 * unit the average of its factors, or the highest level at each step when the setup asks for it. A work unit with few answers takes the median of each criterion instead of
 * its average: one answer far from the others does not move it.
 *
 * The sessions created in the same year make one campaign: a work unit covered by several sessions (one per job
 * category) gets one average of all their answers, with those of the DigiQuali surveys of the year linked to it
 * (lib/digiriskdolibarr_rpsdigiquali.lib.php). Closing a session records that common average as the
 * psychosocial assessment of each of its work units that got answers, with the "rps" method of the other grids:
 * the risk list, the public overview and the risk assessment document read it like any other one, and the
 * document names the questionnaire as the method that gave it.
 *
 * Tables: llx_digiriskdolibarr_rpssession (the sessions), llx_digiriskdolibarr_rpssession_element (their
 * work units, with their limit and the assessment recorded at the closure) and llx_digiriskdolibarr_rpsresponse
 * (the answers).
 */

require_once __DIR__ . '/../class/riskanalysis/risk.class.php';
require_once __DIR__ . '/../class/riskanalysis/riskassessment.class.php';
require_once __DIR__ . '/../class/riskanalysis/rpsanswer.class.php';
require_once __DIR__ . '/../class/riskanalysis/rpsscope.class.php';
require_once __DIR__ . '/digiriskdolibarr_exposuregroup.lib.php';
require_once __DIR__ . '/digiriskdolibarr_rpsdigiquali.lib.php';
require_once __DIR__ . '/digiriskdolibarr_rpscriterion.lib.php';

/**
 * Status of a session that takes answers
 */
const DIGIRISK_RPS_SESSION_OPEN = 1;

/**
 * Status of a closed session: no more answers, its averages are recorded on the work units
 */
const DIGIRISK_RPS_SESSION_CLOSED = 2;

/**
 * Below this number of answers, the criteria of a work unit take the median of their answers instead of their
 * average (DIGIRISKDOLIBARR_RPS_QUESTIONNAIRE_MEDIAN_BELOW changes it, 0 never takes the median)
 */
const DIGIRISK_RPS_MEDIAN_BELOW = 10;

/**
 * Method of a session asking the 26 criteria of the RPS-DU grid (ED 6403), on 4 levels
 */
const DIGIRISK_RPS_METHOD_GRID = 'grid';

/**
 * Method of a session asking one question per psychosocial factor, on 3 levels: the "Faire le point" method of the
 * assessment modal
 */
const DIGIRISK_RPS_METHOD_POINT = 'point';

/**
 * The criteria of "Faire le point" are numbered from 900 in llx_digiriskdolibarr_rpsanswer, as the assessment modal
 * numbers them, apart from the 26 criteria of the grid
 */
const DIGIRISK_RPS_POINT_OFFSET = 900;

/**
 * Longest comment of an employee on one question
 */
const DIGIRISK_RPS_QUESTION_COMMENT_MAX = 1000;

/**
 * Return the criteria of the questionnaire: the RPS-DU grid, by position
 *
 * The grid asks a working group about "the employees"; the questionnaire asks the employee himself, with the
 * same criterion, in the second person ("questionSelf" of the grid, the question of the grid otherwise). The
 * questions are those the entity reworded, if it did (#5877).
 *
 * @return array<int, array> Criteria (position, family, subCategory, name, question, questionSelf, reversed), by position
 */
function digiriskRpsQuestionnaireGrid(): array
{
    global $db;

    return digiriskRpsInrsGrid($db);
}

/**
 * Methods a new session can use, those the configuration of the psychosocial risks enables, the grid first
 *
 * A session keeps the method it was created with: its answers are only read with its own questions.
 *
 * @return array<string, int> Number of questions by method
 */
function digiriskRpsQuestionnaireMethods(): array
{
    $methods = [];
    if (getDolGlobalInt('DIGIRISKDOLIBARR_PSYCHOSOCIAL_RISK_GRID_METHOD', 1)) {
        $methods[DIGIRISK_RPS_METHOD_GRID] = count(digiriskRpsQuestionnaireAskedCriteria(DIGIRISK_RPS_METHOD_GRID));
    }
    if (getDolGlobalInt('DIGIRISKDOLIBARR_PSYCHOSOCIAL_RISK_METHOD', 1)) {
        $methods[DIGIRISK_RPS_METHOD_POINT] = count(digiriskRpsQuestionnaireAskedCriteria(DIGIRISK_RPS_METHOD_POINT));
    }

    // A questionnaire asks something: the grid when the configuration enables neither
    return !empty($methods) ? $methods : [DIGIRISK_RPS_METHOD_GRID => count(digiriskRpsQuestionnaireGrid())];
}

/**
 * Method of a session read from the database or a form: the grid unless "point"
 *
 * @param  string $method Method
 * @return string         DIGIRISK_RPS_METHOD_GRID or DIGIRISK_RPS_METHOD_POINT
 */
function digiriskRpsQuestionnaireMethod(string $method): string
{
    return $method === DIGIRISK_RPS_METHOD_POINT ? DIGIRISK_RPS_METHOD_POINT : DIGIRISK_RPS_METHOD_GRID;
}

/**
 * Questions of a method, by position, in the shape of the criteria of the grid, to read the answers
 *
 * The grid asks its 26 criteria, then the additional criteria of the entity (#5877), those no longer asked
 * included: answers given to them still count. "Faire le point" asks one question per exposure factor (F1 to F6),
 * at the position the assessment modal gives it (900 + factor): each factor is its own criterion. The context
 * factors of the modal (prevention, impact) do not rate the work unit and are not asked to the employees.
 *
 * @param  string $method DIGIRISK_RPS_METHOD_GRID or DIGIRISK_RPS_METHOD_POINT
 * @return array<int, array> Criteria (position, family, subCategory, name, question, questionSelf, reversed, and for an
 *                           additional criterion custom, id, active), by position
 */
function digiriskRpsQuestionnaireCriteria(string $method): array
{
    global $db, $langs;

    if ($method !== DIGIRISK_RPS_METHOD_POINT) {
        return digiriskRpsQuestionnaireGrid() + digiriskRpsCustomCriteria($db, false);
    }

    $criteria = [];
    foreach ((Risk::getDangerSubCategories()[Risk::PSYCHOSOCIAL_CATEGORY_POSITION] ?? []) as $subCategory) {
        $factor = (int) $subCategory['position'];
        if ($factor > 5) {
            continue;
        }
        $position = DIGIRISK_RPS_POINT_OFFSET + $factor;

        $criteria[$position] = [
            'position'     => $position,
            'family'       => '',
            'subCategory'  => $factor,
            'name'         => $langs->transnoentities($subCategory['label']),
            'question'     => $langs->transnoentities($subCategory['label']),
            'questionSelf' => $langs->transnoentities('PsychosocialQuestionnairePointQuestion' . $factor),
            'reversed'     => false,
        ];
    }
    ksort($criteria);

    return $criteria;
}

/**
 * Questions a session of a method asks now: those of digiriskRpsQuestionnaireCriteria() without the additional
 * criteria no longer asked
 *
 * @param  string $method DIGIRISK_RPS_METHOD_GRID or DIGIRISK_RPS_METHOD_POINT
 * @return array<int, array> Criteria by position
 */
function digiriskRpsQuestionnaireAskedCriteria(string $method): array
{
    return array_filter(digiriskRpsQuestionnaireCriteria($method), function (array $criterion): bool {
        return !isset($criterion['active']) || $criterion['active'];
    });
}

/**
 * Number of levels of the answers of a method: 4 for the grid (never to always), 3 for "Faire le point"
 *
 * @param  string $method DIGIRISK_RPS_METHOD_GRID or DIGIRISK_RPS_METHOD_POINT
 * @return int            Number of levels
 */
function digiriskRpsQuestionnaireLevels(string $method): int
{
    return $method === DIGIRISK_RPS_METHOD_POINT ? 3 : 4;
}

/**
 * Answers an employee picks from, by value: the frequencies of the printed grid, or the three levels of exposure of
 * "Faire le point"
 *
 * @param  string    $method DIGIRISK_RPS_METHOD_GRID or DIGIRISK_RPS_METHOD_POINT
 * @param  Translate $langs  Language of the labels
 * @return array<int, string> Labels by value, from 1
 */
function digiriskRpsQuestionnaireAnswerLabels(string $method, Translate $langs): array
{
    if ($method === DIGIRISK_RPS_METHOD_POINT) {
        return [
            1 => $langs->trans('PsychosocialQuestionnairePointAnswer1'),
            2 => $langs->trans('PsychosocialQuestionnairePointAnswer2'),
            3 => $langs->trans('PsychosocialQuestionnairePointAnswer3'),
        ];
    }

    return [
        1 => $langs->trans('PsychosocialGridAnswerNever'),
        2 => $langs->trans('PsychosocialGridAnswerSometimes'),
        3 => $langs->trans('PsychosocialGridAnswerOften'),
        4 => $langs->trans('PsychosocialGridAnswerAlways'),
    ];
}

/**
 * Name of a method with its number of questions: "RPS-DU grid · 26 questions"
 *
 * @param  string    $method DIGIRISK_RPS_METHOD_GRID or DIGIRISK_RPS_METHOD_POINT
 * @param  Translate $langs  Language of the label
 * @return string            Label
 */
function digiriskRpsQuestionnaireMethodLabel(string $method, Translate $langs): string
{
    $key = $method === DIGIRISK_RPS_METHOD_POINT ? 'PsychosocialQuestionnaireMethodPoint' : 'PsychosocialQuestionnaireMethodGrid';

    return $langs->transnoentities($key, (string) count(digiriskRpsQuestionnaireAskedCriteria($method)));
}

/**
 * Level of an average of levels, from 1 to 4: the bands of the other psychosocial grids
 *
 * @param  float $average Average of levels from 1 to 4
 * @return int            Level from 1 to 4
 */
function digiriskRpsQuestionnaireBand(float $average): int
{
    if ($average >= 3.5) {
        return 4;
    }
    if ($average >= 2.5) {
        return 3;
    }
    if ($average >= 1.5) {
        return 2;
    }
    return 1;
}

/**
 * Level of a criterion from the frequency an employee gave, from 1 (never) to 4 (always)
 *
 * A criterion that describes a resource reads it backwards: "never" is the worst answer there.
 *
 * @param  array $criterion Criterion of the grid
 * @param  int   $frequency Frequency from 1 to 4
 * @return int              Level from 1 to 4
 */
function digiriskRpsQuestionnaireLevel(array $criterion, int $frequency): int
{
    return !empty($criterion['reversed']) ? 5 - $frequency : $frequency;
}

/**
 * Number of answers below which a work unit takes the median of each criterion
 *
 * @return int Number of answers, 0 when the median is never taken
 */
function digiriskRpsMedianBelow(): int
{
    return max(0, getDolGlobalInt('DIGIRISKDOLIBARR_RPS_QUESTIONNAIRE_MEDIAN_BELOW', DIGIRISK_RPS_MEDIAN_BELOW));
}

/**
 * Median of levels from 1 to 4, read from the number of answers at each level
 *
 * @param  array<int, int> $spread Number of answers by level from 1 to 4
 * @return float|null              Middle level of the sorted answers, the average of the two middle ones for an even
 *                                 number of answers; null without answer
 */
function digiriskRpsMedian(array $spread): ?float
{
    $count = array_sum($spread);
    if ($count <= 0) {
        return null;
    }

    // Ranks, from 1, of the middle answer(s) once the answers are sorted: the same one for an odd number
    $lowerRank  = intdiv($count + 1, 2);
    $upperRank  = intdiv($count, 2) + 1;
    $lowerLevel = null;
    $upperLevel = null;
    $seen       = 0;

    ksort($spread);
    foreach ($spread as $level => $number) {
        $seen += (int) $number;
        if ($lowerLevel === null && $seen >= $lowerRank) {
            $lowerLevel = (int) $level;
        }
        if ($seen >= $upperRank) {
            $upperLevel = (int) $level;
            break;
        }
    }

    return ($lowerLevel + $upperLevel) / 2;
}

/**
 * Levels of one answer, read as the grid reads them: a factor takes the average of its criteria and the answer
 * the average of its factors, or the highest level at each step when the setup asks for it
 * (Risk::isPsychosocialRatingWorst())
 *
 * @param  array $answers Level from 1 to 4 by position of the criterion
 * @param  array $grid    Criteria of digiriskRpsQuestionnaireGrid()
 * @return array          factors (level by factor), average (value of the factors, null without a criterion), band (its level, 0 without)
 */
function digiriskRpsAnswerLevels(array $answers, array $grid): array
{
    $criteria = [];
    foreach ($answers as $position => $level) {
        $position = (int) $position;
        $level    = (int) $level;
        if (!isset($grid[$position]) || $level < 1 || $level > 4) {
            continue;
        }
        $criteria[(int) $grid[$position]['subCategory']][] = $level;
    }

    $factors = [];
    foreach ($criteria as $factor => $factorCriteria) {
        $factors[$factor] = Risk::getPsychosocialRatingLevel($factorCriteria);
    }
    ksort($factors);

    $average = Risk::getPsychosocialRatingValue($factors);

    return ['factors' => $factors, 'average' => $average, 'band' => $average !== null ? digiriskRpsQuestionnaireBand($average) : 0];
}

/**
 * Bounds of a campaign year, as database dates
 *
 * @param  DoliDB $db   Database handler
 * @param  int    $year Year
 * @return string[]     First instant of the year, first instant of the next one
 */
function digiriskRpsYearBounds(DoliDB $db, int $year): array
{
    return [$db->idate(dol_mktime(0, 0, 0, 1, 1, $year)), $db->idate(dol_mktime(0, 0, 0, 1, 1, $year + 1))];
}

/**
 * Return the sessions of the current entity, newest first, with their work units and number of answers
 *
 * @param  DoliDB $db        Database handler
 * @param  int    $sessionId Only this session, all of them when 0
 * @return array<int, array> Sessions by ID: rowid, label, fk_exposuregroup, method (of the questions), max_answers (legacy limit of the session),
 *                           public_key, status, date_creation, date_closure, year (of the campaign), total (answers),
 *                           elements (by work unit ID: fk_riskassessment, count, max_answers, 0 for no limit)
 */
function digiriskRpsSessionFetchAll(DoliDB $db, int $sessionId = 0): array
{
    global $conf;

    $sessions = [];

    $sql  = 'SELECT rowid, label, fk_exposuregroup, method, max_answers, public_key, status, date_creation, date_closure';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpssession';
    $sql .= ' WHERE entity = ' . (int) $conf->entity;
    if ($sessionId > 0) {
        $sql .= ' AND rowid = ' . $sessionId;
    }
    $sql .= ' ORDER BY rowid DESC';

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_ERR);
        return $sessions;
    }
    while ($obj = $db->fetch_object($resql)) {
        $dateCreation = $db->jdate($obj->date_creation);

        $sessions[(int) $obj->rowid] = [
            'rowid'            => (int) $obj->rowid,
            'label'            => (string) $obj->label,
            'fk_exposuregroup' => (int) $obj->fk_exposuregroup,
            'method'           => digiriskRpsQuestionnaireMethod((string) $obj->method),
            'max_answers'      => (int) $obj->max_answers,
            'public_key'       => (string) $obj->public_key,
            'status'           => (int) $obj->status,
            'date_creation'    => $dateCreation,
            'date_closure'     => $obj->date_closure ? $db->jdate($obj->date_closure) : null,
            'year'             => (int) dol_print_date($dateCreation, '%Y'),
            'total'            => 0,
            'elements'         => [],
        ];
    }
    $db->free($resql);

    if (empty($sessions)) {
        return $sessions;
    }

    // Work units of the sessions with their number of answers, in one query
    $sql  = 'SELECT se.fk_session, se.fk_element, se.fk_riskassessment, se.max_answers, COUNT(r.rowid) AS nb';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpssession_element se';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpsresponse r ON r.fk_session = se.fk_session AND r.fk_element = se.fk_element';
    $sql .= ' WHERE se.fk_session IN (' . implode(',', array_keys($sessions)) . ')';
    $sql .= ' GROUP BY se.fk_session, se.fk_element, se.fk_riskassessment, se.max_answers';

    $resql = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $session = (int) $obj->fk_session;

            $sessions[$session]['elements'][(int) $obj->fk_element] = [
                'fk_riskassessment' => (int) $obj->fk_riskassessment,
                'count'             => (int) $obj->nb,
                // A work unit saved before the limit per work unit keeps the limit of its session
                'max_answers'       => $obj->max_answers !== null ? (int) $obj->max_answers : $sessions[$session]['max_answers'],
            ];
            $sessions[$session]['total'] += (int) $obj->nb;
        }
        $db->free($resql);
    }

    return $sessions;
}

/**
 * Return the session a public link opens
 *
 * @param  DoliDB     $db  Database handler
 * @param  string     $key Secret key of the link
 * @return array|null      Session as digiriskRpsSessionFetchAll() returns it, null when the key opens none
 */
function digiriskRpsSessionFetchByKey(DoliDB $db, string $key): ?array
{
    global $conf;

    // A key is 32 hexadecimal characters: anything else is not even looked for
    if (!preg_match('/^[a-f0-9]{32}$/', $key)) {
        return null;
    }

    $sql  = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpssession';
    $sql .= " WHERE public_key = '" . $db->escape($key) . "' AND entity = " . (int) $conf->entity;

    $resql = $db->query($sql);
    $obj   = $resql ? $db->fetch_object($resql) : false;
    if (!$obj) {
        return null;
    }
    $sessionId = (int) $obj->rowid;
    $db->free($resql);

    return digiriskRpsSessionFetchAll($db, $sessionId)[$sessionId] ?? null;
}

/**
 * Create or update a session, with its work units and the number of answers each one accepts
 *
 * A work unit that already got answers stays in the session: taking it out would leave its answers aside. A session
 * that got answers keeps its method: they were given to its questions.
 *
 * @param  DoliDB          $db         Database handler
 * @param  User            $user       User saving the session
 * @param  int             $sessionId  Session to update, 0 to create one
 * @param  string          $label      Label, required
 * @param  int             $groupId    Job category (exposure group), 0 for every category
 * @param  string          $method     Method of the questions, DIGIRISK_RPS_METHOD_GRID or DIGIRISK_RPS_METHOD_POINT
 * @param  array<int, int> $unitLimits Answers accepted by work unit ID, 0 for no limit
 * @return int                         ID of the session, <= 0 on error
 */
function digiriskRpsSessionSave(DoliDB $db, User $user, int $sessionId, string $label, int $groupId, string $method, array $unitLimits): int
{
    global $conf;

    $method = digiriskRpsQuestionnaireMethod($method);

    $limits = [];
    foreach ($unitLimits as $elementId => $maxAnswers) {
        if ((int) $elementId > 0) {
            $limits[(int) $elementId] = max(0, (int) $maxAnswers);
        }
    }

    $db->begin();

    // The limit lives on each work unit now: the one of the session is no longer read for its work units
    if ($sessionId > 0) {
        $sql  = 'UPDATE ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpssession SET';
        $sql .= " label = '" . $db->escape($label) . "',";
        $sql .= ' fk_exposuregroup = ' . $groupId . ',';
        // Answers were given to the questions of the method of the session
        $sql .= " method = CASE WHEN EXISTS (SELECT 1 FROM " . MAIN_DB_PREFIX . "digiriskdolibarr_rpsresponse r WHERE r.fk_session = " . $sessionId . ") THEN method ELSE '" . $db->escape($method) . "' END,";
        $sql .= ' max_answers = 0,';
        $sql .= ' fk_user_modif = ' . (int) $user->id;
        $sql .= ' WHERE rowid = ' . $sessionId . ' AND entity = ' . (int) $conf->entity;
        if (!$db->query($sql)) {
            $db->rollback();
            return -1;
        }
    } else {
        $sql  = 'INSERT INTO ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpssession';
        $sql .= ' (entity, date_creation, label, fk_exposuregroup, method, max_answers, public_key, status, fk_user_creat) VALUES (';
        $sql .= (int) $conf->entity . ", '" . $db->idate(dol_now()) . "', '" . $db->escape($label) . "', " . $groupId . ", '" . $db->escape($method) . "', 0, ";
        $sql .= "'" . bin2hex(random_bytes(16)) . "', " . DIGIRISK_RPS_SESSION_OPEN . ', ' . (int) $user->id . ')';
        if (!$db->query($sql)) {
            $db->rollback();
            return -1;
        }
        $sessionId = (int) $db->last_insert_id(MAIN_DB_PREFIX . 'digiriskdolibarr_rpssession');
    }

    $elementIds = array_keys($limits);

    // Work units taken out, unless they got answers
    $sql  = 'DELETE FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpssession_element';
    $sql .= ' WHERE fk_session = ' . $sessionId;
    if (!empty($elementIds)) {
        $sql .= ' AND fk_element NOT IN (' . implode(',', $elementIds) . ')';
    }
    $sql .= ' AND fk_element NOT IN (SELECT r.fk_element FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpsresponse r WHERE r.fk_session = ' . $sessionId . ')';
    if (!$db->query($sql)) {
        $db->rollback();
        return -1;
    }

    $existingIds = [];
    $resql       = $db->query('SELECT fk_element FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpssession_element WHERE fk_session = ' . $sessionId);
    if (!$resql) {
        $db->rollback();
        return -1;
    }
    while ($obj = $db->fetch_object($resql)) {
        $existingIds[] = (int) $obj->fk_element;
    }

    foreach ($limits as $elementId => $maxAnswers) {
        if (in_array($elementId, $existingIds, true)) {
            $sql  = 'UPDATE ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpssession_element SET max_answers = ' . $maxAnswers;
            $sql .= ' WHERE fk_session = ' . $sessionId . ' AND fk_element = ' . $elementId;
        } else {
            $sql  = 'INSERT INTO ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpssession_element (entity, fk_session, fk_element, max_answers)';
            $sql .= ' VALUES (' . (int) $conf->entity . ', ' . $sessionId . ', ' . $elementId . ', ' . $maxAnswers . ')';
        }
        if (!$db->query($sql)) {
            $db->rollback();
            return -1;
        }
    }

    $db->commit();

    return $sessionId;
}

/**
 * Open or close a session
 *
 * @param  DoliDB $db        Database handler
 * @param  User   $user      User changing the status
 * @param  int    $sessionId Session
 * @param  int    $status    DIGIRISK_RPS_SESSION_OPEN or DIGIRISK_RPS_SESSION_CLOSED
 * @return int               1 if OK, < 0 on error
 */
function digiriskRpsSessionSetStatus(DoliDB $db, User $user, int $sessionId, int $status): int
{
    global $conf;

    $sql  = 'UPDATE ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpssession SET status = ' . $status . ',';
    $sql .= ' date_closure = ' . ($status === DIGIRISK_RPS_SESSION_CLOSED ? "'" . $db->idate(dol_now()) . "'" : 'NULL') . ',';
    $sql .= ' fk_user_modif = ' . (int) $user->id;
    $sql .= ' WHERE rowid = ' . $sessionId . ' AND entity = ' . (int) $conf->entity;

    return $db->query($sql) ? 1 : -1;
}

/**
 * Delete a session with its work units and answers. The assessments it recorded stay on the work units.
 *
 * @param  DoliDB $db        Database handler
 * @param  int    $sessionId Session
 * @return int               1 if OK, < 0 on error
 */
function digiriskRpsSessionDelete(DoliDB $db, int $sessionId): int
{
    global $conf;

    $db->begin();

    foreach (['rpsresponse', 'rpssession_element'] as $table) {
        if (!$db->query('DELETE FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_' . $table . ' WHERE fk_session = ' . $sessionId . ' AND entity = ' . (int) $conf->entity)) {
            $db->rollback();
            return -1;
        }
    }
    if (!$db->query('DELETE FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpssession WHERE rowid = ' . $sessionId . ' AND entity = ' . (int) $conf->entity)) {
        $db->rollback();
        return -1;
    }

    $db->commit();

    return 1;
}

/**
 * Public link of a session, the one the employees open
 *
 * With a work unit, the link opens the questionnaire with that work unit already chosen: the link or QR code
 * posted in the work unit itself.
 *
 * @param  array  $session   Session
 * @param  int    $elementId Work unit the link is for, 0 for the link of the whole session
 * @return string            Absolute URL
 */
function digiriskRpsSessionPublicUrl(array $session, int $elementId = 0): string
{
    global $conf;

    $parameters = ['entity' => $conf->entity, 'key' => $session['public_key']];
    if ($elementId > 0) {
        $parameters['unit'] = $elementId;
    }

    return dol_buildpath('/digiriskdolibarr/public/rps/rps_questionnaire.php', 2) . '?' . http_build_query($parameters);
}

/**
 * Whether a work unit of a session still takes answers
 *
 * @param  array $session   Session
 * @param  int   $elementId Work unit
 * @return bool             True while the session is open and the work unit has not got all its answers
 */
function digiriskRpsSessionElementOpen(array $session, int $elementId): bool
{
    if ($session['status'] !== DIGIRISK_RPS_SESSION_OPEN || !isset($session['elements'][$elementId])) {
        return false;
    }

    $sessionElement = $session['elements'][$elementId];

    return $sessionElement['max_answers'] <= 0 || $sessionElement['count'] < $sessionElement['max_answers'];
}

/**
 * Save the answer of an employee
 *
 * The number of answers of the work unit is read under a lock of its row in the session: two answers sent at
 * the same time cannot both take the last place.
 *
 * @param  DoliDB          $db        Database handler
 * @param  array           $session   Session
 * @param  int             $elementId Work unit the employee answers for
 * @param  int             $groupId   Job category of the employee, 0 when not given
 * @param  array<int, int> $answers   Level from 1 to 4 of every criterion, by position
 * @param  string          $comment   Free comment
 * @param  array           $questionComments Comment typed on each question, by position
 * @return int                        ID of the answer, -1 on database error, -2 when the work unit has all its answers,
 *                                    -3 when the work unit is not in the session or the session is closed
 */
function digiriskRpsResponseAdd(DoliDB $db, array $session, int $elementId, int $groupId, array $answers, string $comment, array $questionComments = []): int
{
    global $conf;

    // Only the questions really commented
    $savedComments = [];
    foreach ($questionComments as $position => $questionComment) {
        $questionComment = trim(str_replace("\r\n", "\n", $questionComment));
        if (isset($answers[$position]) && $questionComment !== '') {
            $savedComments[(int) $position] = dol_trunc($questionComment, DIGIRISK_RPS_QUESTION_COMMENT_MAX, 'right', 'UTF-8', 1);
        }
    }

    if ($session['status'] !== DIGIRISK_RPS_SESSION_OPEN) {
        return -3;
    }

    $db->begin();

    $sql  = 'SELECT rowid, max_answers FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpssession_element';
    $sql .= ' WHERE fk_session = ' . (int) $session['rowid'] . ' AND fk_element = ' . $elementId . ' FOR UPDATE';
    $resql = $db->query($sql);
    if (!$resql) {
        $db->rollback();
        return -1;
    }
    $sessionElement = $db->fetch_object($resql);
    if (!$sessionElement) {
        $db->rollback();
        return -3;
    }

    $maxAnswers = $sessionElement->max_answers !== null ? (int) $sessionElement->max_answers : (int) $session['max_answers'];
    if ($maxAnswers > 0) {
        $sql  = 'SELECT COUNT(*) AS nb FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpsresponse';
        $sql .= ' WHERE fk_session = ' . (int) $session['rowid'] . ' AND fk_element = ' . $elementId;
        $resql = $db->query($sql);
        $obj   = $resql ? $db->fetch_object($resql) : false;
        if (!$obj) {
            $db->rollback();
            return -1;
        }
        if ((int) $obj->nb >= $maxAnswers) {
            $db->rollback();
            return -2;
        }
    }

    $sql  = 'INSERT INTO ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpsresponse (entity, date_creation, fk_session, fk_element, fk_exposuregroup, answers, question_comments, comment) VALUES (';
    $sql .= (int) $conf->entity . ", '" . $db->idate(dol_now()) . "', " . (int) $session['rowid'] . ', ' . $elementId . ', ' . $groupId . ', ';
    $sql .= "'" . $db->escape(json_encode($answers)) . "', " . (!empty($savedComments) ? "'" . $db->escape(json_encode($savedComments)) . "'" : 'NULL') . ', ';
    $sql .= (trim($comment) !== '' ? "'" . $db->escape(dol_trunc(trim($comment), 2000, 'right', 'UTF-8', 1)) . "'" : 'NULL') . ')';
    if (!$db->query($sql)) {
        $db->rollback();
        return -1;
    }
    $responseId = (int) $db->last_insert_id(MAIN_DB_PREFIX . 'digiriskdolibarr_rpsresponse');

    $db->commit();

    return $responseId;
}

/**
 * Delete one answer of a session: a test, a double or an answer given for the wrong work unit
 *
 * The answer no longer counts in the averages nor in the number of answers of its work unit, which takes one
 * more answer when it had all of them. An assessment already recorded from it stays as it was.
 *
 * @param  DoliDB $db         Database handler
 * @param  int    $sessionId  Session of the answer
 * @param  int    $responseId Answer
 * @return int                1 if deleted, 0 when the session has no such answer, -1 on database error
 */
function digiriskRpsResponseDelete(DoliDB $db, int $sessionId, int $responseId): int
{
    global $conf;

    $sql  = 'DELETE FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpsresponse';
    $sql .= ' WHERE rowid = ' . $responseId . ' AND fk_session = ' . $sessionId . ' AND entity = ' . (int) $conf->entity;

    $resql = $db->query($sql);
    if (!$resql) {
        return -1;
    }

    return $db->affected_rows($resql) > 0 ? 1 : 0;
}

/**
 * Answers of the sessions, as answer sets of digiriskRpsAggregate()
 *
 * @param  DoliDB $db        Database handler
 * @param  int    $sessionId Answers of this session only, 0 for every session of the campaign year
 * @param  int    $year      Campaign year (year the sessions were created), read when $sessionId is 0
 * @param  string $method    Method of the sessions of the year, read when $sessionId is 0
 * @return array             Answer sets: id (of the answer), element, group, date, answers (level by position), comment,
 *                           questionComments (comment by position), source, sourceId
 */
function digiriskRpsSessionAnswerSets(DoliDB $db, int $sessionId, int $year = 0, string $method = DIGIRISK_RPS_METHOD_GRID): array
{
    global $conf;

    $answerSets = [];

    $sql  = 'SELECT r.rowid, r.fk_session, r.fk_element, r.fk_exposuregroup, r.date_creation, r.answers, r.question_comments, r.comment';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpsresponse r';
    if ($sessionId > 0) {
        $sql .= ' WHERE r.fk_session = ' . $sessionId;
    } else {
        list($yearStart, $yearEnd) = digiriskRpsYearBounds($db, $year);

        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpssession s ON s.rowid = r.fk_session';
        $sql .= ' WHERE s.entity = ' . (int) $conf->entity;
        $sql .= " AND s.date_creation >= '" . $yearStart . "' AND s.date_creation < '" . $yearEnd . "'";
        $sql .= " AND s.method = '" . $db->escape(digiriskRpsQuestionnaireMethod($method)) . "'";
    }
    $sql .= ' ORDER BY r.rowid ASC';

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_ERR);
        return $answerSets;
    }

    while ($obj = $db->fetch_object($resql)) {
        $answers          = json_decode((string) $obj->answers, true);
        $questionComments = json_decode((string) $obj->question_comments, true);

        $answerSets[] = [
            'id'       => (int) $obj->rowid,
            'element'  => (int) $obj->fk_element,
            'group'    => (int) $obj->fk_exposuregroup,
            'date'     => $db->jdate($obj->date_creation),
            'answers'  => is_array($answers) ? $answers : [],
            'comment'  => (string) $obj->comment,
            'questionComments' => is_array($questionComments) ? $questionComments : [],
            'source'   => 'session',
            'sourceId' => (int) $obj->fk_session,
        ];
    }
    $db->free($resql);

    return $answerSets;
}

/**
 * Averages of answer sets, work unit by work unit
 *
 * A criterion takes the level of the average of its answers, a factor the average of its criteria and the work
 * unit the average of its factors, or the highest level at each step when the setup asks for it
 * (Risk::isPsychosocialRatingWorst()), as the assessment modal reads its grid: once recorded, the work unit
 * shows the same levels everywhere. Below digiriskRpsMedianBelow() answers, a criterion takes the level of the
 * median of its answers instead: with few answers, one answer far from the others would move the average.
 *
 * Each answer is also read on its own, as the grid reads it: its level makes the histogram of the work unit,
 * the number of its answers at each level.
 *
 * @param  array $answerSets Answer sets: id, element, group, date, answers (level by position), comment, questionComments
 *                           (comment by position), source, sourceId
 * @param  array $grid       Criteria of digiriskRpsQuestionnaireGrid()
 * @return array<int, array> By work unit ID: count, first, last (dates of the answers), groups (answers by job category),
 *                           statistic (median or mean, what the criteria take), criteria (by position: mean, median,
 *                           value (the statistic), level, count, spread of the levels), factors (level by factor),
 *                           average (of the factors, null without answer), band (level of the average), histogram
 *                           (answers by their own level, 1 to 4), answers (each answer: id, date, group, source,
 *                           sourceId, factors, average, band, comment, questionComments), comments, questionComments
 *                           (comments of each question, by position), sessions (answers by session ID), digiquali
 *                           (answers from DigiQuali surveys)
 */
function digiriskRpsAggregate(array $answerSets, array $grid): array
{
    $results = [];

    foreach ($answerSets as $answerSet) {
        $elementId = (int) $answerSet['element'];
        if (!isset($results[$elementId])) {
            $results[$elementId] = [
                'count'     => 0,
                'first'     => null,
                'last'      => null,
                'groups'    => [],
                'statistic' => 'mean',
                'sums'      => [],
                'criteria'  => [],
                'factors'   => [],
                'average'   => null,
                'band'      => 0,
                'histogram' => [1 => 0, 2 => 0, 3 => 0, 4 => 0],
                'answers'   => [],
                'comments'  => [],
                'sessions'  => [],
                'digiquali' => 0,
                'questionComments' => [],
            ];
        }

        $date             = $answerSet['date'];
        $questionComments = array_intersect_key($answerSet['questionComments'], $grid);

        // The answer on its own, for the histogram and the list of the answers
        $answerLevels = digiriskRpsAnswerLevels($answerSet['answers'], $grid);
        if ($answerLevels['band'] > 0) {
            $results[$elementId]['histogram'][$answerLevels['band']]++;
        }
        $results[$elementId]['answers'][] = [
            'id'       => (int) ($answerSet['id'] ?? 0),
            'date'     => $date,
            'group'    => (int) $answerSet['group'],
            'source'   => $answerSet['source'],
            'sourceId' => (int) $answerSet['sourceId'],
            'factors'  => $answerLevels['factors'],
            'average'  => $answerLevels['average'],
            'band'     => $answerLevels['band'],
            'comment'  => (string) $answerSet['comment'],
            'questionComments' => $questionComments,
        ];

        $results[$elementId]['count']++;
        $results[$elementId]['first'] = $results[$elementId]['first'] === null ? $date : min($results[$elementId]['first'], $date);
        $results[$elementId]['last']  = $results[$elementId]['last'] === null ? $date : max($results[$elementId]['last'], $date);
        $results[$elementId]['groups'][(int) $answerSet['group']] = ($results[$elementId]['groups'][(int) $answerSet['group']] ?? 0) + 1;
        if ($answerSet['source'] === 'digiquali') {
            $results[$elementId]['digiquali']++;
        } else {
            $results[$elementId]['sessions'][(int) $answerSet['sourceId']] = ($results[$elementId]['sessions'][(int) $answerSet['sourceId']] ?? 0) + 1;
        }
        if (trim((string) $answerSet['comment']) !== '') {
            $results[$elementId]['comments'][] = ['date' => $date, 'text' => (string) $answerSet['comment']];
        }
        foreach ($questionComments as $position => $questionComment) {
            $results[$elementId]['questionComments'][(int) $position][] = ['date' => $date, 'text' => (string) $questionComment];
        }

        foreach ($answerSet['answers'] as $position => $level) {
            $position = (int) $position;
            $level    = (int) $level;
            if (!isset($grid[$position]) || $level < 1 || $level > 4) {
                continue;
            }
            if (!isset($results[$elementId]['sums'][$position])) {
                $results[$elementId]['sums'][$position] = ['sum' => 0, 'count' => 0, 'spread' => [1 => 0, 2 => 0, 3 => 0, 4 => 0]];
            }
            $results[$elementId]['sums'][$position]['sum'] += $level;
            $results[$elementId]['sums'][$position]['count']++;
            $results[$elementId]['sums'][$position]['spread'][$level]++;
        }
    }

    $medianBelow = digiriskRpsMedianBelow();

    foreach ($results as $elementId => $result) {
        $statistic                        = $result['count'] < $medianBelow ? 'median' : 'mean';
        $results[$elementId]['statistic'] = $statistic;

        foreach ($grid as $position => $criterion) {
            if (empty($result['sums'][$position]['count'])) {
                continue;
            }
            $mean   = $result['sums'][$position]['sum'] / $result['sums'][$position]['count'];
            $median = digiriskRpsMedian($result['sums'][$position]['spread']);
            $value  = $statistic === 'median' ? $median : $mean;
            $level  = digiriskRpsQuestionnaireBand($value);

            $results[$elementId]['criteria'][$position] = [
                'mean'   => $mean,
                'median' => $median,
                'value'  => $value,
                'level'  => $level,
                'count'  => $result['sums'][$position]['count'],
                'spread' => $result['sums'][$position]['spread'],
            ];

            $results[$elementId]['factors'][(int) $criterion['subCategory']][] = $level;
        }
        unset($results[$elementId]['sums']);

        foreach ($results[$elementId]['factors'] as $factor => $factorCriteria) {
            $results[$elementId]['factors'][$factor] = Risk::getPsychosocialRatingLevel($factorCriteria);
        }

        if (!empty($results[$elementId]['factors'])) {
            ksort($results[$elementId]['factors']);
            $results[$elementId]['average'] = Risk::getPsychosocialRatingValue($results[$elementId]['factors']);
            $results[$elementId]['band']    = digiriskRpsQuestionnaireBand($results[$elementId]['average']);
        }
    }

    return $results;
}

/**
 * Averages of the answers of a session, work unit by work unit, read with the questions of its method
 *
 * @param  DoliDB $db      Database handler
 * @param  array  $session Session
 * @return array<int, array> Averages by work unit ID, as digiriskRpsAggregate() returns them
 */
function digiriskRpsSessionResults(DoliDB $db, array $session): array
{
    return digiriskRpsAggregate(digiriskRpsSessionAnswerSets($db, (int) $session['rowid']), digiriskRpsQuestionnaireCriteria($session['method']));
}

/**
 * Common averages of a campaign year for one method, work unit by work unit: every answer of the sessions of that
 * method created that year, whatever their job category, and for the grid those of the DigiQuali surveys of the
 * year linked to a work unit. The two methods do not ask the same questions: each one has its own averages.
 *
 * @param  DoliDB $db     Database handler
 * @param  int    $year   Campaign year
 * @param  string $method DIGIRISK_RPS_METHOD_GRID or DIGIRISK_RPS_METHOD_POINT
 * @return array<int, array> Averages by work unit ID, as digiriskRpsAggregate() returns them
 */
function digiriskRpsYearResults(DoliDB $db, int $year, string $method = DIGIRISK_RPS_METHOD_GRID): array
{
    $criteria   = digiriskRpsQuestionnaireCriteria($method);
    $answerSets = digiriskRpsSessionAnswerSets($db, 0, $year, $method);
    if ($method === DIGIRISK_RPS_METHOD_GRID) {
        $answerSets = array_merge($answerSets, digiriskRpsDigiQualiAnswerSets($db, $year, $criteria));
    }

    return digiriskRpsAggregate($answerSets, $criteria);
}

/**
 * Common averages of a campaign year for each method that got answers, the grid first
 *
 * @param  DoliDB $db   Database handler
 * @param  int    $year Campaign year
 * @return array<string, array<int, array>> Averages by method, then work unit ID, as digiriskRpsAggregate() returns them
 */
function digiriskRpsYearResultsByMethod(DoliDB $db, int $year): array
{
    $resultsByMethod = [];
    foreach ([DIGIRISK_RPS_METHOD_GRID, DIGIRISK_RPS_METHOD_POINT] as $method) {
        $results = digiriskRpsYearResults($db, $year, $method);
        if (!empty($results)) {
            $resultsByMethod[$method] = $results;
        }
    }

    return $resultsByMethod;
}

/**
 * Years that have questionnaires, newest first, the current year always among them
 *
 * @param  DoliDB $db Database handler
 * @return int[]      Years
 */
function digiriskRpsQuestionnaireYears(DoliDB $db): array
{
    $years = [(int) dol_print_date(dol_now(), '%Y')];
    foreach (digiriskRpsSessionFetchAll($db) as $session) {
        $years[] = $session['year'];
    }
    $years = array_merge($years, digiriskRpsDigiQualiYears($db));

    $years = array_values(array_unique($years));
    rsort($years);

    return $years;
}

/**
 * Record common averages as the psychosocial assessment of their work units
 *
 * Same record as an assessment typed in the modal (core/ajax/save_rps_assessment.php): the consolidated
 * psychosocial risk of the work unit, created when missing, gets an assessment with the "rps" method, the level
 * of each criterion goes to RpsAnswer and the work unit is declared concerned through RpsScope, which leaves the
 * event of its qualification (#5882).
 *
 * @param  DoliDB    $db      Database handler
 * @param  User      $user    User recording the averages
 * @param  array     $results Averages by work unit ID, as digiriskRpsAggregate() returns them
 * @param  string    $method  Method of the answers: the criteria recorded are its questions, as the modal records them
 * @param  int       $year    Campaign year of the answers, named in the comment of the assessment
 * @param  Translate $langs   Language of the labels recorded
 * @return array<int, int>|int Assessment ID by work unit ID, < 0 on error
 */
function digiriskRpsRecordAssessments(DoliDB $db, User $user, array $results, string $method, int $year, Translate $langs)
{
    global $conf;

    $scaleToCotation = [1 => 0, 2 => 48, 3 => 51, 4 => 100];
    $grid            = digiriskRpsQuestionnaireCriteria($method);

    $risk           = new Risk($db);
    $riskAssessment = new RiskAssessment($db);

    $numberingModuleName = [
        'riskanalysis/' . $risk->element           => $conf->global->DIGIRISKDOLIBARR_RISK_ADDON,
        'riskanalysis/' . $riskAssessment->element => $conf->global->DIGIRISKDOLIBARR_RISKASSESSMENT_ADDON,
    ];
    list($refRiskMod, $refEvaluationMod) = saturne_require_objects_mod($numberingModuleName, 'digiriskdolibarr');

    $recorded = [];

    $db->begin();

    foreach ($results as $elementId => $result) {
        if ($result['count'] <= 0 || $result['average'] === null) {
            continue;
        }

        // The consolidated psychosocial risk of the work unit, as the modal finds it
        $riskId = Risk::getConsolidatedPsychosocialRiskId($db, (int) $elementId);

        if ($riskId <= 0) {
            $risk               = new Risk($db);
            $risk->fk_element   = (int) $elementId;
            $risk->ref          = $refRiskMod->getNextValue($risk);
            $risk->category     = Risk::PSYCHOSOCIAL_CATEGORY_POSITION;
            $risk->sub_category = Risk::SUB_CATEGORY_NOT_SPECIFIED;
            $risk->description  = $langs->transnoentities('PsychosocialRisks');
            $risk->status       = 1;
            $risk->fk_projet    = getDolGlobalInt('DIGIRISKDOLIBARR_DU_PROJECT');

            if ($risk->create($user) <= 0) {
                $db->rollback();
                return -1;
            }
            $riskId = (int) $risk->id;
        }

        // Where the answers come from: the method, the number of sessions, and of DigiQuali surveys
        $sources = [digiriskRpsQuestionnaireMethodLabel($method, $langs)];
        if (!empty($result['sessions'])) {
            $sources[] = $langs->transnoentities('PsychosocialQuestionnaireSourceSessions', (string) count($result['sessions']));
        }
        if (!empty($result['digiquali'])) {
            $sources[] = $langs->transnoentities('PsychosocialQuestionnaireSourceDigiQuali', (string) $result['digiquali']);
        }
        $comment = $langs->transnoentities('PsychosocialQuestionnaireYearAssessmentComment', (string) $year, (string) $result['count'], implode(', ', $sources));

        $evaluation                      = new RiskAssessment($db);
        $evaluation->fk_risk             = $riskId;
        $evaluation->ref                 = $refEvaluationMod->getNextValue($evaluation);
        $evaluation->cotation            = $scaleToCotation[$result['band']];
        $evaluation->status              = 1;
        $evaluation->method              = 'rps';
        $evaluation->comment             = $comment;
        $evaluation->date_riskassessment = dol_now();

        if ($evaluation->create($user) <= 0) {
            $db->rollback();
            return -1;
        }

        foreach ($result['criteria'] as $position => $criterionResult) {
            $answerComment = $langs->transnoentities($result['statistic'] === 'median' ? 'PsychosocialQuestionnaireCriterionCommentMedian' : 'PsychosocialQuestionnaireCriterionComment', price(round($criterionResult['value'], 1), 0, $langs, 0, 1, 1), (string) $criterionResult['count']);

            $rpsAnswer = new RpsAnswer($db);
            if ($rpsAnswer->createAnswer($user, (int) $evaluation->id, (int) $position, (string) $grid[$position]['name'], (int) $grid[$position]['subCategory'], (int) $criterionResult['level'], $answerComment) < 0) {
                $db->rollback();
                return -1;
            }
        }

        // Assessing a work unit is declaring it concerned, as the modal does: RpsScope clears the reason of a
        // former non exposure and leaves the event of the qualification (#5882)
        $rpsScope = new RpsScope($db);
        if ($rpsScope->qualify($user, (int) $elementId, RpsScope::STATE_CONCERNED) < 0) {
            $db->rollback();
            return -1;
        }

        $recorded[(int) $elementId] = (int) $evaluation->id;
    }

    $db->commit();

    return $recorded;
}

/**
 * Close a session: its work units that got answers are assessed with the common average of the campaign year for
 * its method, which also counts the answers of the other sessions of the year with that method (and, for the grid,
 * of the DigiQuali surveys)
 *
 * @param  DoliDB    $db      Database handler
 * @param  User      $user    User closing the session
 * @param  array     $session Session
 * @param  Translate $langs   Language of the labels recorded
 * @return int                Number of work units assessed, < 0 on error
 */
function digiriskRpsSessionClose(DoliDB $db, User $user, array $session, Translate $langs): int
{
    $sessionResults = digiriskRpsSessionResults($db, $session);
    $yearResults    = digiriskRpsYearResults($db, $session['year'], $session['method']);

    // Only the work units of the session that got answers in it
    $results = array_intersect_key($yearResults, array_intersect_key($session['elements'], $sessionResults));

    $db->begin();

    $recorded = digiriskRpsRecordAssessments($db, $user, $results, $session['method'], $session['year'], $langs);
    if (!is_array($recorded)) {
        $db->rollback();
        return -1;
    }

    foreach ($recorded as $elementId => $assessmentId) {
        $sql  = 'UPDATE ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpssession_element SET fk_riskassessment = ' . $assessmentId;
        $sql .= ' WHERE fk_session = ' . (int) $session['rowid'] . ' AND fk_element = ' . (int) $elementId;
        if (!$db->query($sql)) {
            $db->rollback();
            return -1;
        }
    }

    if (digiriskRpsSessionSetStatus($db, $user, (int) $session['rowid'], DIGIRISK_RPS_SESSION_CLOSED) < 0) {
        $db->rollback();
        return -1;
    }

    $db->commit();

    return count($recorded);
}

/**
 * Sessions of a work unit that still take answers, for the notice of its psychosocial block
 *
 * @param  DoliDB $db        Database handler
 * @param  int    $elementId Work unit
 * @return array             Open sessions of the work unit, as digiriskRpsSessionFetchAll() returns them
 */
function digiriskRpsSessionsOfElement(DoliDB $db, int $elementId): array
{
    $sessions = [];
    foreach (digiriskRpsSessionFetchAll($db) as $sessionId => $session) {
        if ($session['status'] === DIGIRISK_RPS_SESSION_OPEN && isset($session['elements'][$elementId])) {
            $sessions[$sessionId] = $session;
        }
    }

    return $sessions;
}

/**
 * Number of answers proposed for each work unit: the exposed headcount of the job category there, rounded up
 *
 * The exposed headcount of a group in a work unit is its headcount times its share there; for every category,
 * the sum over the groups. A work unit where no group has a share gets no proposal.
 *
 * @param  array<int, stdClass>          $groups  Exposure groups of digiriskdolibarr_exposuregroup_fetch_all()
 * @param  array<int, array<int, float>> $shares  Shares of digiriskdolibarr_exposuregroup_fetch_shares()
 * @param  int[]                         $unitIds Work units
 * @return array<int, array<int, int>>            Answers proposed by group ID (0 for every category), then work unit ID
 */
function digiriskRpsProposedLimits(array $groups, array $shares, array $unitIds): array
{
    $proposed = [0 => []];

    foreach ($groups as $group) {
        $proposed[(int) $group->rowid] = [];
        foreach ($unitIds as $unitId) {
            $percentage = (float) ($shares[(int) $group->rowid][(int) $unitId] ?? 0);
            if ($percentage <= 0) {
                continue;
            }
            $people = digiriskdolibarr_exposuregroup_people((int) $group->nb_people, $percentage);

            $proposed[(int) $group->rowid][(int) $unitId] = (int) ceil($people);
            $proposed[0][(int) $unitId]                   = ($proposed[0][(int) $unitId] ?? 0) + $people;
        }
    }

    foreach ($proposed[0] as $unitId => $people) {
        $proposed[0][$unitId] = (int) ceil($people);
    }

    return $proposed;
}

/**
 * The psychosocial assessment in force on each work unit: the last assessment of its consolidated risk
 *
 * @param  DoliDB $db         Database handler
 * @param  int[]  $elementIds Work units
 * @return array<int, array>  By work unit ID: cotation, band (1 to 4), date
 */
function digiriskRpsUnitAssessments(DoliDB $db, array $elementIds): array
{
    $assessments = [];

    $elementIds = array_filter(array_map('intval', $elementIds));
    if (empty($elementIds)) {
        return $assessments;
    }

    $sql  = 'SELECT r.fk_element, ra.cotation, ra.date_riskassessment, ra.date_creation';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_risk as r';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'digiriskdolibarr_riskassessment as ra ON ra.fk_risk = r.rowid AND ra.status = 1';
    $sql .= ' WHERE r.fk_element IN (' . implode(',', $elementIds) . ')';
    $sql .= ' AND r.category = ' . (int) Risk::PSYCHOSOCIAL_CATEGORY_POSITION;
    $sql .= ' AND r.status > 0 AND (r.sub_category IS NULL OR r.sub_category = -1)';
    $sql .= ' AND ' . Risk::getConsolidatedPsychosocialSqlCondition('r');
    $sql .= ' AND r.entity IN (' . getEntity('digiriskelement') . ')';
    $sql .= ' ORDER BY ra.rowid ASC';

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_ERR);
        return $assessments;
    }
    while ($obj = $db->fetch_object($resql)) {
        $cotation = (int) $obj->cotation;

        $assessments[(int) $obj->fk_element] = [
            'cotation' => $cotation,
            'band'     => $cotation < 48 ? 1 : ($cotation < 51 ? 2 : ($cotation < 80 ? 3 : 4)),
            'date'     => $obj->date_riskassessment ? $db->jdate($obj->date_riskassessment) : $db->jdate($obj->date_creation),
        ];
    }
    $db->free($resql);

    return $assessments;
}

/**
 * Rows of the risk assessment document: one per work unit of a session that got answers, one per work unit
 * answered through DigiQuali surveys, and the common average of the year of a work unit that got answers from
 * more than one source, for each method. A row of the "Faire le point" method names it beside its session.
 *
 * @param  DoliDB    $db          Database handler
 * @param  Translate $outputLangs Language of the document
 * @return array                  Rows: elementId, element (ref - label), group, session, count, answers (n, or n / max), period, average
 *                                (null when no level), band, status (label), recorded (whether the average was recorded), common
 *                                (whether the row repeats the answers of the others as the common average of the year)
 */
function digiriskRpsQuestionnaireDocumentRows(DoliDB $db, Translate $outputLangs): array
{
    $rows = [];

    $sessions = digiriskRpsSessionFetchAll($db);
    $years    = [];
    foreach ($sessions as $session) {
        $years[$session['year']] = $session['year'];
    }
    foreach (digiriskRpsDigiQualiYears($db) as $year) {
        $years[$year] = $year;
    }
    if (empty($years)) {
        return $rows;
    }

    require_once __DIR__ . '/../class/digiriskelement.class.php';

    $grid            = digiriskRpsQuestionnaireGrid();
    $pointName       = $outputLangs->transnoentities('PsychosocialQuestionnaireMethodPointShort');
    $groups          = digiriskdolibarr_exposuregroup_fetch_all($db);
    $digiriskElement = new DigiriskElement($db);
    $elements        = $digiriskElement->getActiveDigiriskElements();
    if (!is_array($elements)) {
        $elements = [];
    }

    $period = function (array $result) use ($outputLangs): string {
        $period = dol_print_date($result['first'], 'day', 'tzuser', $outputLangs);
        if (dol_print_date($result['last'], 'day', 'tzuser', $outputLangs) !== $period) {
            $period .= ' - ' . dol_print_date($result['last'], 'day', 'tzuser', $outputLangs);
        }
        return $period;
    };

    // Oldest year first, and in a year the oldest session first, as a story of the assessments
    ksort($years);
    foreach ($years as $year) {
        foreach (array_reverse($sessions, true) as $session) {
            if ($session['year'] !== $year) {
                continue;
            }
            $results = digiriskRpsSessionResults($db, $session);
            foreach ($session['elements'] as $elementId => $sessionElement) {
                if (empty($results[$elementId]['count']) || !isset($elements[$elementId])) {
                    continue;
                }
                $result = $results[$elementId];

                $group = $outputLangs->transnoentities('PsychosocialQuestionnaireAllGroups');
                if ($session['fk_exposuregroup'] > 0) {
                    $group = isset($groups[$session['fk_exposuregroup']]) ? $groups[$session['fk_exposuregroup']]->label : '-';
                }

                $rows[] = [
                    'elementId' => (int) $elementId,
                    'element'  => $elements[$elementId]->ref . ' - ' . $elements[$elementId]->label,
                    'group'    => $group,
                    'session'  => $session['label'] . ($session['method'] === DIGIRISK_RPS_METHOD_POINT ? ' (' . $pointName . ')' : ''),
                    'count'    => $result['count'],
                    'answers'  => $sessionElement['max_answers'] > 0 ? $result['count'] . ' / ' . $sessionElement['max_answers'] : (string) $result['count'],
                    'period'   => $period($result),
                    'average'  => $result['average'],
                    'band'     => $result['band'],
                    'status'   => $outputLangs->transnoentities($session['status'] === DIGIRISK_RPS_SESSION_OPEN ? 'PsychosocialQuestionnaireOpen' : 'PsychosocialQuestionnaireClosed'),
                    'recorded' => $sessionElement['fk_riskassessment'] > 0,
                    'common'   => false,
                ];
            }
        }

        // The DigiQuali surveys of the year, then the common average of a work unit answered more than one way, for
        // each method
        $digiQualiResults    = digiriskRpsAggregate(digiriskRpsDigiQualiAnswerSets($db, $year, $grid), $grid);
        $yearResultsByMethod = digiriskRpsYearResultsByMethod($db, $year);
        foreach ($elements as $elementId => $element) {
            $label = $element->ref . ' - ' . $element->label;

            if (!empty($digiQualiResults[$elementId]['count'])) {
                $result = $digiQualiResults[$elementId];
                $rows[] = [
                    'elementId' => (int) $elementId,
                    'element'  => $label,
                    'group'    => $outputLangs->transnoentities('PsychosocialQuestionnaireAllGroups'),
                    'session'  => $outputLangs->transnoentities('PsychosocialQuestionnaireDigiQualiSurveys'),
                    'count'    => $result['count'],
                    'answers'  => (string) $result['count'],
                    'period'   => $period($result),
                    'average'  => $result['average'],
                    'band'     => $result['band'],
                    'status'   => '-',
                    'recorded' => false,
                    'common'   => false,
                ];
            }

            foreach ($yearResultsByMethod as $method => $yearResults) {
                $result = $yearResults[$elementId] ?? null;
                if ($result === null || count($result['sessions']) + ($result['digiquali'] > 0 ? 1 : 0) <= 1) {
                    continue;
                }
                $rows[] = [
                    'elementId' => (int) $elementId,
                    'element'  => $label,
                    'group'    => $outputLangs->transnoentities('PsychosocialQuestionnaireAllGroups'),
                    'session'  => $outputLangs->transnoentities('PsychosocialQuestionnaireCommonAverage', (string) $year) . ($method === DIGIRISK_RPS_METHOD_POINT ? ' (' . $pointName . ')' : ''),
                    'count'    => $result['count'],
                    'answers'  => (string) $result['count'],
                    'period'   => $period($result),
                    'average'  => $result['average'],
                    'band'     => $result['band'],
                    'status'   => '-',
                    'recorded' => false,
                    'common'   => true,
                ];
            }
        }
    }

    return $rows;
}
