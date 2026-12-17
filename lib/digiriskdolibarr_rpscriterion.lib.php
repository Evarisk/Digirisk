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
 * \file    lib/digiriskdolibarr_rpscriterion.lib.php
 * \ingroup digiriskdolibarr
 * \brief   Additional psychosocial criteria of the entity (#5877): questions of its own, asked after the 26 criteria
 *          of the RPS-DU grid of the INRS (ED 6403), in the assessment modal of a work unit and in the questionnaires
 *          of the employees. Each one belongs to a factor and counts in its rating as a criterion of the grid: a
 *          factor takes the average of its criteria, or the highest of them when the setup asks for it
 *          (Risk::isPsychosocialRatingWorst()). The criteria of the INRS are not disabled: their questions may be
 *          reworded in the words of the entity, and their direction turned with them when the new wording asks the
 *          other way round ("Avez-vous les moyens d'agir…" becoming "Devez-vous traiter…"); their number and factor
 *          stay those of the ED 6403.
 *
 * Table: llx_digiriskdolibarr_rpscriterion. The answers of a criterion carry the number 1000 + its ID, apart from the
 * 26 criteria of the grid and from the 900 range of "Faire le point". A row with inrs_position rewords the INRS
 * criterion of that number instead.
 */

require_once __DIR__ . '/../class/riskanalysis/risk.class.php';

/**
 * Answers to an additional criterion are numbered from this offset plus its ID
 */
const DIGIRISK_RPS_CUSTOM_CRITERION_OFFSET = 1000;

/**
 * Additional criteria of the entity, in the shape of the criteria of the grid, oldest first
 *
 * @param  DoliDB $db         Database handler
 * @param  bool   $activeOnly True for the criteria still asked, false to read the answers given to the others too
 * @return array<int, array>  Criteria by position (1000 + ID): position, family, subCategory, name, question,
 *                            questionSelf, reversed, custom (true), id, active
 */
function digiriskRpsCustomCriteria(DoliDB $db, bool $activeOnly = true): array
{
    global $conf, $langs;

    $criteria = [];

    $sql  = 'SELECT rowid, sub_category, label, question, reversed, active FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpscriterion';
    $sql .= ' WHERE entity = ' . (int) $conf->entity . ' AND inrs_position IS NULL';
    if ($activeOnly) {
        $sql .= ' AND active = 1';
    }
    $sql .= ' ORDER BY rowid ASC';

    $resql = $db->query($sql);
    if (!$resql) {
        // Before the reactivation of the module the table does not exist yet: the grid alone
        dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_WARNING);
        return $criteria;
    }
    while ($obj = $db->fetch_object($resql)) {
        $position = DIGIRISK_RPS_CUSTOM_CRITERION_OFFSET + (int) $obj->rowid;

        $criteria[$position] = [
            'position'     => $position,
            'family'       => $langs->transnoentities('PsychosocialCustomCriteriaFamily'),
            'subCategory'  => (int) $obj->sub_category,
            'name'         => (string) $obj->label,
            'question'     => (string) $obj->question,
            'questionSelf' => (string) $obj->question,
            'reversed'     => (bool) $obj->reversed,
            'custom'       => true,
            'id'           => (int) $obj->rowid,
            'active'       => (bool) $obj->active,
        ];
    }
    $db->free($resql);

    return $criteria;
}

/**
 * Questions of the INRS criteria reworded by the entity, with the direction they are read in
 *
 * @param  DoliDB $db Database handler
 * @return array<int, array{question: string, questionSelf: string, reversed: bool}> Wordings by criterion number
 */
function digiriskRpsInrsRewordings(DoliDB $db): array
{
    global $conf;

    $rewordings = [];

    $resql = $db->query('SELECT inrs_position, question, question_self, reversed FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpscriterion WHERE entity = ' . (int) $conf->entity . ' AND inrs_position > 0');
    if (!$resql) {
        return $rewordings;
    }
    while ($obj = $db->fetch_object($resql)) {
        $rewordings[(int) $obj->inrs_position] = ['question' => (string) $obj->question, 'questionSelf' => (string) $obj->question_self, 'reversed' => (bool) $obj->reversed];
    }
    $db->free($resql);

    return $rewordings;
}

/**
 * The 26 criteria of the INRS, by number, with the questions the entity reworded
 *
 * question is asked to the working group in the assessment modal, questionSelf to the employee in a questionnaire.
 * inrsQuestion, inrsQuestionSelf and inrsReversed keep the wordings and the direction of the INRS, reworded tells
 * whether the entity changed one of them. reversed is the direction of the questions asked: a wording that asks the
 * other way round turns the colours of the answers with it.
 *
 * @param  DoliDB $db Database handler
 * @return array<int, array> Criteria by number
 */
function digiriskRpsInrsGrid(DoliDB $db): array
{
    $rewordings = digiriskRpsInrsRewordings($db);

    $criteria = [];
    foreach (Risk::getPsychosocialRiskGrid() as $criterion) {
        $position = (int) $criterion['position'];

        $criterion['reversed']         = !empty($criterion['reversed']);
        $criterion['questionSelf']     = !empty($criterion['questionSelf']) ? $criterion['questionSelf'] : $criterion['question'];
        $criterion['inrsQuestion']     = $criterion['question'];
        $criterion['inrsQuestionSelf'] = $criterion['questionSelf'];
        $criterion['inrsReversed']     = $criterion['reversed'];
        $criterion['reworded']         = false;
        if (isset($rewordings[$position])) {
            $criterion['question']     = $rewordings[$position]['question'] !== '' ? $rewordings[$position]['question'] : $criterion['question'];
            $criterion['questionSelf'] = $rewordings[$position]['questionSelf'] !== '' ? $rewordings[$position]['questionSelf'] : $criterion['questionSelf'];
            $criterion['reversed']     = $rewordings[$position]['reversed'];
            $criterion['reworded']     = true;
        }

        $criteria[$position] = $criterion;
    }

    return $criteria;
}

/**
 * Criteria of the grid method: the 26 criteria of the INRS, in the words of the entity, then its additional criteria
 *
 * @param  DoliDB $db         Database handler
 * @param  bool   $activeOnly True for the criteria still asked, false to read the answers given to the others too
 * @return array<int, array>  Criteria by position
 */
function digiriskRpsGridWithCustomCriteria(DoliDB $db, bool $activeOnly = true): array
{
    return digiriskRpsInrsGrid($db) + digiriskRpsCustomCriteria($db, $activeOnly);
}

/**
 * Reword the questions of an INRS criterion, and turn its direction when they ask the other way round: its number and
 * factor do not change
 *
 * The answers already given keep the level they were given: only the answers to come read the new direction.
 *
 * @param  DoliDB    $db           Database handler
 * @param  User      $user         User rewording the criterion
 * @param  int       $position     Number of the criterion in the grid, from 1 to 26
 * @param  string    $question     Question asked to the working group
 * @param  string    $questionSelf Question asked to the employee in a questionnaire
 * @param  bool|null $reversed     True when "never" is the worst answer to the new questions, null to keep the direction
 * @return int                     1 if OK, -1 on database error, -2 on invalid fields
 */
function digiriskRpsInrsCriterionReword(DoliDB $db, User $user, int $position, string $question, string $questionSelf, ?bool $reversed = null): int
{
    global $conf;

    $grid         = digiriskRpsInrsGrid($db);
    $question     = trim($question);
    $questionSelf = trim($questionSelf);
    if (!isset($grid[$position]) || $question === '' || $questionSelf === '') {
        return -2;
    }
    $reversed = $reversed ?? $grid[$position]['reversed'];

    // Back to both wordings and to the direction of the INRS: nothing is kept
    if ($question === $grid[$position]['inrsQuestion'] && $questionSelf === $grid[$position]['inrsQuestionSelf'] && $reversed === $grid[$position]['inrsReversed']) {
        return digiriskRpsInrsCriterionRestore($db, $position);
    }

    $resql = $db->query('SELECT rowid FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpscriterion WHERE entity = ' . (int) $conf->entity . ' AND inrs_position = ' . $position);
    $obj   = $resql ? $db->fetch_object($resql) : false;
    if ($obj) {
        $sql  = 'UPDATE ' . MAIN_DB_PREFIX . "digiriskdolibarr_rpscriterion SET question = '" . $db->escape($question) . "',";
        $sql .= " question_self = '" . $db->escape($questionSelf) . "', reversed = " . ($reversed ? 1 : 0) . ', fk_user_modif = ' . (int) $user->id . ' WHERE rowid = ' . (int) $obj->rowid;
    } else {
        $sql  = 'INSERT INTO ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpscriterion (entity, date_creation, sub_category, label, question, question_self, inrs_position, reversed, active, fk_user_creat)';
        $sql .= ' VALUES (' . (int) $conf->entity . ", '" . $db->idate(dol_now()) . "', " . (int) $grid[$position]['subCategory'] . ", '";
        $sql .= $db->escape(dol_trunc((string) $grid[$position]['name'], 255, 'right', 'UTF-8', 1)) . "', '" . $db->escape($question) . "', '";
        $sql .= $db->escape($questionSelf) . "', " . $position . ', ' . ($reversed ? 1 : 0) . ', 1, ' . (int) $user->id . ')';
    }

    return $db->query($sql) ? 1 : -1;
}

/**
 * Give an INRS criterion its own questions and direction back
 *
 * @param  DoliDB $db       Database handler
 * @param  int    $position Number of the criterion in the grid
 * @return int              1 if OK, -1 on error
 */
function digiriskRpsInrsCriterionRestore(DoliDB $db, int $position): int
{
    global $conf;

    return $db->query('DELETE FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpscriterion WHERE entity = ' . (int) $conf->entity . ' AND inrs_position = ' . $position) ? 1 : -1;
}

/**
 * Whether an additional criterion has answers: in an assessment of a work unit or in a questionnaire
 *
 * @param  DoliDB $db Database handler
 * @param  int    $id Criterion
 * @return bool       True when answers would lose their question
 */
function digiriskRpsCustomCriterionAnswered(DoliDB $db, int $id): bool
{
    $position = DIGIRISK_RPS_CUSTOM_CRITERION_OFFSET + $id;

    $resql = $db->query('SELECT 1 FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpsanswer WHERE criterion = ' . $position . ' LIMIT 1');
    if ($resql && $db->num_rows($resql) > 0) {
        return true;
    }

    // The answers of a questionnaire are a JSON object keyed by position
    $resql = $db->query('SELECT 1 FROM ' . MAIN_DB_PREFIX . "digiriskdolibarr_rpsresponse WHERE answers LIKE '%\"" . $position . "\":%' LIMIT 1");

    return $resql && $db->num_rows($resql) > 0;
}

/**
 * Create or update an additional criterion
 *
 * @param  DoliDB $db          Database handler
 * @param  User   $user        User saving the criterion
 * @param  int    $id          Criterion to update, 0 to create one
 * @param  int    $subCategory Factor, from 0 (F1) to 5 (F6)
 * @param  string $label       Name of the criterion
 * @param  string $question    Question asked
 * @param  bool   $reversed    True for a resource: "never" is the worst answer
 * @return int                 ID of the criterion, -1 on database error, -2 on invalid fields
 */
function digiriskRpsCustomCriterionSave(DoliDB $db, User $user, int $id, int $subCategory, string $label, string $question, bool $reversed): int
{
    global $conf;

    $label    = dol_trunc(trim($label), 255, 'right', 'UTF-8', 1);
    $question = trim($question);
    if ($label === '' || $question === '' || $subCategory < 0 || $subCategory > 5) {
        return -2;
    }

    if ($id > 0) {
        $sql  = 'UPDATE ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpscriterion SET';
        $sql .= ' sub_category = ' . $subCategory . ',';
        $sql .= " label = '" . $db->escape($label) . "',";
        $sql .= " question = '" . $db->escape($question) . "',";
        $sql .= ' reversed = ' . ($reversed ? 1 : 0) . ',';
        $sql .= ' fk_user_modif = ' . (int) $user->id;
        $sql .= ' WHERE rowid = ' . $id . ' AND entity = ' . (int) $conf->entity . ' AND inrs_position IS NULL';

        return $db->query($sql) ? $id : -1;
    }

    $sql  = 'INSERT INTO ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpscriterion (entity, date_creation, sub_category, label, question, reversed, active, fk_user_creat)';
    $sql .= ' VALUES (' . (int) $conf->entity . ", '" . $db->idate(dol_now()) . "', " . $subCategory . ", '" . $db->escape($label) . "', '";
    $sql .= $db->escape($question) . "', " . ($reversed ? 1 : 0) . ', 1, ' . (int) $user->id . ')';
    if (!$db->query($sql)) {
        return -1;
    }

    return (int) $db->last_insert_id(MAIN_DB_PREFIX . 'digiriskdolibarr_rpscriterion');
}

/**
 * Ask an additional criterion again, or no longer: the answers already given stay
 *
 * @param  DoliDB $db     Database handler
 * @param  User   $user   User changing the criterion
 * @param  int    $id     Criterion
 * @param  bool   $active True to ask it
 * @return int            1 if OK, -1 on error
 */
function digiriskRpsCustomCriterionSetActive(DoliDB $db, User $user, int $id, bool $active): int
{
    global $conf;

    $sql  = 'UPDATE ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpscriterion SET active = ' . ($active ? 1 : 0) . ', fk_user_modif = ' . (int) $user->id;
    $sql .= ' WHERE rowid = ' . $id . ' AND entity = ' . (int) $conf->entity . ' AND inrs_position IS NULL';

    return $db->query($sql) ? 1 : -1;
}

/**
 * Delete an additional criterion that has no answer: one with answers is disabled instead
 *
 * @param  DoliDB $db Database handler
 * @param  int    $id Criterion
 * @return int        1 if deleted, -2 when it has answers, -1 on error
 */
function digiriskRpsCustomCriterionDelete(DoliDB $db, int $id): int
{
    global $conf;

    if (digiriskRpsCustomCriterionAnswered($db, $id)) {
        return -2;
    }

    return $db->query('DELETE FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpscriterion WHERE rowid = ' . $id . ' AND entity = ' . (int) $conf->entity . ' AND inrs_position IS NULL') ? 1 : -1;
}
