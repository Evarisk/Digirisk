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
 * \file    lib/digiriskdolibarr_rpsdigiquali.lib.php
 * \ingroup digiriskdolibarr
 * \brief   Psychosocial risk questionnaires answered through DigiQuali surveys (#5324).
 *
 * Digirisk creates in DigiQuali a survey sheet with the 26 criteria of the RPS-DU grid (INRS ED 6403), one
 * single choice question each, answered from "never" to "always". A survey of that sheet linked to a work unit
 * is one answer of an employee: its answers count in the common average of the work unit for the year of the
 * survey, with those of the questionnaire sessions (lib/digiriskdolibarr_rpsquestionnaire.lib.php, which loads
 * this library and gives digiriskRpsQuestionnaireLevel()).
 *
 * Constants: DIGIRISKDOLIBARR_RPS_DIGIQUALI_SHEET (ID of the sheet) and DIGIRISKDOLIBARR_RPS_DIGIQUALI_QUESTIONS
 * (JSON: criterion position by question ID, the questions keep their criterion even when moved in the sheet).
 */

/**
 * Whether DigiQuali can take the RPS-DU questionnaire: module enabled, with its sheets and surveys
 *
 * @return bool True when DigiQuali is enabled
 */
function digiriskRpsDigiQualiAvailable(): bool
{
    return isModEnabled('digiquali') && file_exists(dol_buildpath('/digiquali/class/survey.class.php', 0));
}

/**
 * Criterion position of the questions of the sheet, by question ID
 *
 * @return array<int, int> Criterion position by question ID
 */
function digiriskRpsDigiQualiQuestionMap(): array
{
    $map = json_decode(getDolGlobalString('DIGIRISKDOLIBARR_RPS_DIGIQUALI_QUESTIONS'), true);
    if (!is_array($map)) {
        return [];
    }

    $questions = [];
    foreach ($map as $questionId => $position) {
        $questions[(int) $questionId] = (int) $position;
    }

    return $questions;
}

/**
 * The RPS-DU sheet Digirisk created in DigiQuali
 *
 * @param  DoliDB     $db Database handler
 * @return array|null     Sheet: id, ref, label, status, url (card), surveyUrl (new survey of the sheet); null when
 *                        DigiQuali is disabled or the sheet was not created or deleted
 */
function digiriskRpsDigiQualiSheet(DoliDB $db): ?array
{
    global $conf;

    $sheetId = getDolGlobalInt('DIGIRISKDOLIBARR_RPS_DIGIQUALI_SHEET');
    if ($sheetId <= 0 || !digiriskRpsDigiQualiAvailable()) {
        return null;
    }

    $sql  = 'SELECT rowid, ref, label, status FROM ' . MAIN_DB_PREFIX . 'digiquali_sheet';
    $sql .= ' WHERE rowid = ' . $sheetId . ' AND entity = ' . (int) $conf->entity . ' AND status > 0';

    $resql = $db->query($sql);
    $obj   = $resql ? $db->fetch_object($resql) : false;
    if (!$obj) {
        return null;
    }

    return [
        'id'        => (int) $obj->rowid,
        'ref'       => (string) $obj->ref,
        'label'     => (string) $obj->label,
        'status'    => (int) $obj->status,
        'url'       => dol_buildpath('/digiquali/view/sheet/sheet_card.php', 1) . '?id=' . (int) $obj->rowid,
        'surveyUrl' => dol_buildpath('/digiquali/view/survey/survey_card.php', 1) . '?action=create&fk_sheet=' . (int) $obj->rowid,
    ];
}

/**
 * Create the RPS-DU sheet in DigiQuali: one single choice question per criterion of the grid, its four answers
 * coloured by the level they give, every question mandatory, the sheet linkable to the work units and locked,
 * ready for surveys
 *
 * @param  DoliDB    $db    Database handler
 * @param  User      $user  User creating the sheet
 * @param  Translate $langs Language of the sheet
 * @param  array     $grid  Criteria of digiriskRpsQuestionnaireGrid()
 * @return int              ID of the sheet, < 0 on error
 */
function digiriskRpsDigiQualiCreateSheet(DoliDB $db, User $user, Translate $langs, array $grid): int
{
    global $conf;

    if (!digiriskRpsDigiQualiAvailable() || empty($grid)) {
        return -1;
    }

    require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
    dol_include_once('/digiquali/class/sheet.class.php');
    dol_include_once('/digiquali/class/question.class.php');
    dol_include_once('/digiquali/class/answer.class.php');

    // Colour of each level, the one of the other psychosocial screens: green, yellow, orange, red
    $levelColors = [1 => '#4e9a06', 2 => '#c99a00', 3 => '#e26a00', 4 => '#cc0000'];
    $frequencies = [1 => 'PsychosocialGridAnswerNever', 2 => 'PsychosocialGridAnswerSometimes', 3 => 'PsychosocialGridAnswerOften', 4 => 'PsychosocialGridAnswerAlways'];

    $db->begin();

    $sheet                 = new Sheet($db);
    $sheet->type           = 'survey';
    $sheet->label          = $langs->transnoentities('PsychosocialDigiQualiSheetLabel');
    $sheet->description    = $langs->transnoentities('PsychosocialDigiQualiSheetDescription');
    $sheet->element_linked = json_encode(['digiriskdolibarr_digiriskelement' => 1]);
    $sheet->status         = Sheet::STATUS_VALIDATED;
    if ($sheet->create($user) <= 0) {
        $db->rollback();
        return -1;
    }

    $questionMap = [];
    foreach ($grid as $position => $criterion) {
        $question                         = new Question($db);
        $question->type                   = Question::TYPE_UNIQUE_CHOICE;
        $question->label                  = dol_trunc($position . '. ' . $criterion['name'], 255, 'right', 'UTF-8', 1);
        $question->description            = $criterion['questionSelf'] ?? $criterion['question'];
        $question->enter_comment          = true;
        $question->show_photo             = false;
        $question->authorize_answer_photo = false;
        $question->status                 = Question::STATUS_VALIDATED;
        if ($question->create($user) <= 0) {
            $db->rollback();
            return -1;
        }

        // The answers in the order of the printed grid, their position is the frequency read back
        foreach ($frequencies as $frequency => $frequencyKey) {
            $answer              = new Answer($db);
            $answer->fk_question = $question->id;
            $answer->value       = $langs->transnoentities($frequencyKey);
            $answer->color       = $levelColors[digiriskRpsQuestionnaireLevel($criterion, $frequency)];
            $answer->pictogram   = '';
            if ($answer->create($user) <= 0) {
                $db->rollback();
                return -1;
            }
        }

        if ($question->add_object_linked('digiquali_' . $sheet->element, $sheet->id) <= 0) {
            $db->rollback();
            return -1;
        }
        $questionMap[(int) $question->id] = (int) $position;
    }

    // Positions of the questions in the sheet, in the order they were linked, then every question mandatory: the
    // averages of a work unit compare answers on the same questions
    $sheet->updateQuestionsAndGroupsPosition([], [], true);
    if ($sheet->setValueFrom('mandatory_questions', json_encode(array_keys($questionMap)), '', null, '', '', $user) <= 0) {
        $db->rollback();
        return -1;
    }
    if ($sheet->setLocked($user) <= 0) {
        $db->rollback();
        return -1;
    }

    dolibarr_set_const($db, 'DIGIRISKDOLIBARR_RPS_DIGIQUALI_SHEET', (string) $sheet->id, 'integer', 0, '', $conf->entity);
    dolibarr_set_const($db, 'DIGIRISKDOLIBARR_RPS_DIGIQUALI_QUESTIONS', json_encode($questionMap), 'chaine', 0, '', $conf->entity);

    $db->commit();

    return (int) $sheet->id;
}

/**
 * Surveys of the RPS-DU sheet that were answered (validated or locked) and are linked to a work unit
 *
 * @param  DoliDB $db   Database handler
 * @param  int    $year Year the surveys were created, every year when 0
 * @return array<int, array> Surveys by ID: element (work unit ID), date
 */
function digiriskRpsDigiQualiSurveys(DoliDB $db, int $year = 0): array
{
    global $conf;

    $surveys = [];

    $sheetId = getDolGlobalInt('DIGIRISKDOLIBARR_RPS_DIGIQUALI_SHEET');
    if ($sheetId <= 0 || !digiriskRpsDigiQualiAvailable()) {
        return $surveys;
    }

    $sql  = 'SELECT s.rowid, s.date_creation, ee.fk_source AS fk_element';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'digiquali_survey as s';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . "element_element as ee ON ee.fk_target = s.rowid AND ee.targettype = 'digiquali_survey'";
    $sql .= " AND ee.sourcetype = 'digiriskdolibarr_digiriskelement'";
    $sql .= ' WHERE s.fk_sheet = ' . $sheetId . ' AND s.entity = ' . (int) $conf->entity;
    $sql .= ' AND s.status IN (1, 2)';
    if ($year > 0) {
        list($yearStart, $yearEnd) = digiriskRpsYearBounds($db, $year);
        $sql .= " AND s.date_creation >= '" . $yearStart . "' AND s.date_creation < '" . $yearEnd . "'";
    }
    $sql .= ' ORDER BY s.rowid ASC';

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_ERR);
        return $surveys;
    }
    while ($obj = $db->fetch_object($resql)) {
        // A survey linked to several work units counts for the first one only: it is the answer of one employee
        if (!isset($surveys[(int) $obj->rowid])) {
            $surveys[(int) $obj->rowid] = ['element' => (int) $obj->fk_element, 'date' => $db->jdate($obj->date_creation)];
        }
    }
    $db->free($resql);

    return $surveys;
}

/**
 * Answers of the DigiQuali surveys of a year, as answer sets of digiriskRpsAggregate()
 *
 * The position of the answer picked is the frequency, from never to always: it gives the level of the criterion
 * as the public questionnaire does. A comment typed on a question joins the comments of the work unit.
 *
 * @param  DoliDB $db   Database handler
 * @param  int    $year Year the surveys were created
 * @param  array  $grid Criteria of digiriskRpsQuestionnaireGrid()
 * @return array        Answer sets: element, group, date, answers (level by position), comment, source, sourceId
 */
function digiriskRpsDigiQualiAnswerSets(DoliDB $db, int $year, array $grid): array
{
    $answerSets = [];

    $surveys     = digiriskRpsDigiQualiSurveys($db, $year);
    $questionMap = digiriskRpsDigiQualiQuestionMap();
    if (empty($surveys) || empty($questionMap)) {
        return $answerSets;
    }

    foreach ($surveys as $surveyId => $survey) {
        $answerSets[$surveyId] = [
            'element'  => $survey['element'],
            'group'    => 0,
            'date'     => $survey['date'],
            'answers'  => [],
            'comment'  => '',
            'source'   => 'digiquali',
            'sourceId' => $surveyId,
        ];
    }

    $sql  = 'SELECT fk_survey, fk_question, answer, comment FROM ' . MAIN_DB_PREFIX . 'digiquali_surveydet';
    $sql .= ' WHERE fk_survey IN (' . implode(',', array_keys($surveys)) . ')';
    $sql .= ' AND fk_question IN (' . implode(',', array_keys($questionMap)) . ')';
    $sql .= ' ORDER BY rowid ASC';

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_ERR);
        return [];
    }

    $comments = [];
    while ($obj = $db->fetch_object($resql)) {
        $position  = $questionMap[(int) $obj->fk_question];
        $frequency = (int) $obj->answer;
        if (!isset($grid[$position])) {
            continue;
        }
        if ($frequency >= 1 && $frequency <= 4) {
            $answerSets[(int) $obj->fk_survey]['answers'][$position] = digiriskRpsQuestionnaireLevel($grid[$position], $frequency);
        }
        if (trim((string) $obj->comment) !== '') {
            $comments[(int) $obj->fk_survey][] = $position . '. ' . $grid[$position]['name'] . ' : ' . trim((string) $obj->comment);
        }
    }
    $db->free($resql);

    foreach ($comments as $surveyId => $surveyComments) {
        $answerSets[$surveyId]['comment'] = implode("\n", $surveyComments);
    }

    // A survey still without any answer is not an answer of the work unit
    return array_values(array_filter($answerSets, function ($answerSet) {
        return !empty($answerSet['answers']);
    }));
}

/**
 * Years of the answered DigiQuali surveys of the RPS-DU sheet
 *
 * @param  DoliDB $db Database handler
 * @return int[]      Years
 */
function digiriskRpsDigiQualiYears(DoliDB $db): array
{
    $years = [];
    foreach (digiriskRpsDigiQualiSurveys($db) as $survey) {
        $years[(int) dol_print_date($survey['date'], '%Y')] = (int) dol_print_date($survey['date'], '%Y');
    }

    return array_values($years);
}
