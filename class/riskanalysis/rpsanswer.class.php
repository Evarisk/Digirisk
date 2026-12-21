<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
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
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    class/riskanalysis/rpsanswer.class.php
 * \ingroup digiriskdolibarr
 * \brief   Answer to one criterion of a consolidated psychosocial assessment.
 */

require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php';

// Load Saturne libraries
dol_include_once('/saturne/class/saturneobject.class.php');

/**
 * Class RpsAnswer
 *
 * A consolidated psychosocial assessment is one risk assessment for the whole work unit; the level of each
 * criterion of its grid is a line of llx_digiriskdolibarr_rpsanswer. The label of the criterion is copied at the
 * time of the answer, so that a past assessment keeps reading the question that was asked.
 *
 * Criterion numbers: 1 to 26 for the RPS-DU grid of the INRS (ED 6403), from 900 for "Faire le point", one per
 * factor. An answer is written without trigger: its assessment already writes the event of the work unit.
 */
class RpsAnswer extends SaturneObject
{
    /**
     * @var string Module name
     */
    public $module = 'digiriskdolibarr';

    /**
     * @var string Element type of object
     */
    public $element = 'rpsanswer';

    /**
     * @var string Name of table without prefix where object is stored
     */
    public $table_element = 'digiriskdolibarr_rpsanswer';

    /**
     * @var int<0,1>|string Does this object support multicompany module ?
     */
    public $ismultientitymanaged = 1;

    /**
     * @var string Name of icon for the object
     */
    public string $picto = 'fontawesome_fa-brain_fas_#d35968';

    /**
     * @var int First criterion number of the "Faire le point" method
     */
    public const POINT_CRITERION_START = 900;

    /**
     * @var array<string,array{type:string,label:string,enabled:int<0,2>|string,position:int,visible:int<-6,6>|string,notnull?:int<-1,1>,noteditable?:int<0,1>,default?:string,index?:int<0,1>}> Fields of the table
     */
    public $fields = [
        'rowid'             => ['type' => 'integer',  'label' => 'TechnicalID',  'enabled' => 1, 'position' => 1,   'notnull' => 1,  'visible' => 0, 'noteditable' => 1, 'index' => 1],
        'entity'            => ['type' => 'integer',  'label' => 'Entity',       'enabled' => 1, 'position' => 10,  'notnull' => 1,  'visible' => 0],
        'date_creation'     => ['type' => 'datetime', 'label' => 'DateCreation', 'enabled' => 1, 'position' => 20,  'notnull' => 1,  'visible' => 0],
        'tms'               => ['type' => 'timestamp', 'label' => 'DateModification', 'enabled' => 1, 'position' => 30, 'notnull' => 0, 'visible' => 0],
        'fk_riskassessment' => ['type' => 'integer',  'label' => 'RiskAssessment', 'enabled' => 1, 'position' => 40, 'notnull' => 1, 'visible' => 0, 'index' => 1],
        'criterion'         => ['type' => 'integer',  'label' => 'Criterion',    'enabled' => 1, 'position' => 50,  'notnull' => 1,  'visible' => 0],
        'criterion_label'   => ['type' => 'varchar(255)', 'label' => 'Label',    'enabled' => 1, 'position' => 60,  'notnull' => 0,  'visible' => 0],
        'sub_category'      => ['type' => 'integer',  'label' => 'PsychosocialFactor', 'enabled' => 1, 'position' => 70, 'notnull' => 1, 'visible' => 0],
        'scale'             => ['type' => 'smallint', 'label' => 'Level',        'enabled' => 1, 'position' => 80,  'notnull' => 1,  'visible' => 0],
        'cotation'          => ['type' => 'integer',  'label' => 'Evaluation',   'enabled' => 1, 'position' => 90,  'notnull' => 1,  'visible' => 0],
        'comment'           => ['type' => 'text',     'label' => 'Comment',      'enabled' => 1, 'position' => 100, 'notnull' => 0,  'visible' => 0],
        'fk_user_creat'     => ['type' => 'integer:User:user/class/user.class.php', 'label' => 'UserAuthor', 'enabled' => 1, 'position' => 110, 'notnull' => 1, 'visible' => 0],
    ];

    /**
     * @var int ID
     */
    public $rowid;

    /**
     * @var int Entity
     */
    public $entity;

    /**
     * @var int Consolidated assessment
     */
    public $fk_riskassessment;

    /**
     * @var int Criterion number
     */
    public $criterion;

    /**
     * @var string|null Label of the criterion at the time of the answer
     */
    public $criterion_label;

    /**
     * @var int Factor: position of the psychosocial sub-category
     */
    public $sub_category;

    /**
     * @var int Level from 1 to 4
     */
    public $scale;

    /**
     * @var int Cotation of the level, Risk::PSYCHOSOCIAL_SCALE_COTATIONS
     */
    public $cotation;

    /**
     * @var string|null Comment
     */
    public $comment;

    /**
     * @var int Author
     */
    public $fk_user_creat;

    /**
     * Constructor
     *
     * @param DoliDB $db Database handler
     */
    public function __construct(DoliDB $db)
    {
        parent::__construct($db, $this->module, $this->element);
    }

    /**
     * Write the answer to a criterion of an assessment, without trigger.
     *
     * @param  User   $user         User answering
     * @param  int    $assessmentId Consolidated assessment
     * @param  int    $criterion    Criterion number
     * @param  string $label        Label of the criterion
     * @param  int    $subCategory  Factor
     * @param  int    $scale        Level from 1 to 4
     * @param  string $comment      Comment
     * @return int                  ID of the answer if OK, < 0 if KO
     */
    public function createAnswer(User $user, int $assessmentId, int $criterion, string $label, int $subCategory, int $scale, string $comment = ''): int
    {
        global $conf;

        $this->entity            = $conf->entity;
        $this->fk_riskassessment = $assessmentId;
        $this->criterion         = $criterion;
        $this->criterion_label   = dol_trunc($label, 255, 'right', 'UTF-8', 1);
        $this->sub_category      = $subCategory;
        $this->scale             = $scale;
        $this->cotation          = Risk::PSYCHOSOCIAL_SCALE_COTATIONS[$scale] ?? 0;
        $this->comment           = $comment;
        $this->fk_user_creat     = $user->id;

        return $this->create($user, 1);
    }

    /**
     * Method of an assessment, read on the numbers of the criteria it answers (#5879).
     *
     * "Faire le point" numbers them from 900 and the RPS-DU grid from 1 to 26. A consolidation of the former risks
     * numbers from 0 the ones the grid does not know (Risk::consolidatePsychosocialRisks()), a number that neither
     * method uses. The complementary questions, from 1001, go with both methods and tell nothing.
     *
     * @param  int[]  $criteria Criterion numbers of the assessment
     * @return string           point, grid, consolidation, or empty when the numbers do not tell
     */
    public static function getMethodOfCriteria(array $criteria): string
    {
        if (in_array(0, $criteria, true)) {
            return 'consolidation';
        }

        foreach ($criteria as $criterion) {
            if ($criterion >= self::POINT_CRITERION_START && $criterion < self::POINT_CRITERION_START + 100) {
                return 'point';
            }
            if ($criterion >= 1 && $criterion <= 26) {
                return 'grid';
            }
        }

        return '';
    }

    /**
     * Latest consolidated assessment of each work unit, with the level of its criteria and of its factors.
     *
     * A factor takes the average of its criteria, or the highest of them as the setup asks
     * (Risk::getPsychosocialRatingLevel()). The positions 6 and 7 describe the prevention context and the
     * impact of the psychosocial risks: kept apart in context, they are no factor.
     *
     * @param  DoliDB $db Database handler
     * @return array      By work unit: id, date and cotation of the assessment, criteria (level by criterion
     *                    number), factors (level by position 0 to 5) and context (level by position 6 and 7)
     */
    public static function fetchLatestByElement(DoliDB $db): array
    {
        $assessments = [];

        $sql  = 'SELECT r.fk_element, ra.rowid AS fk_riskassessment, ra.date_riskassessment, ra.cotation,';
        $sql .= ' a.criterion, a.sub_category, a.scale';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpsanswer a';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'digiriskdolibarr_riskassessment ra ON ra.rowid = a.fk_riskassessment';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'digiriskdolibarr_risk r ON r.rowid = ra.fk_risk';
        $sql .= ' WHERE ra.status > 0 AND r.status > 0 AND r.entity IN (' . getEntity('digiriskelement') . ')';
        $sql .= ' ORDER BY r.fk_element ASC, ra.rowid ASC';

        $resql = $db->query($sql);
        if (!$resql) {
            return $assessments;
        }

        while ($obj = $db->fetch_object($resql)) {
            $element = (int) $obj->fk_element;

            // The answers come sorted: a more recent assessment replaces the previous one
            if (($assessments[$element]['id'] ?? 0) != (int) $obj->fk_riskassessment) {
                if (($assessments[$element]['id'] ?? 0) > (int) $obj->fk_riskassessment) {
                    continue;
                }
                $assessments[$element] = [
                    'id'       => (int) $obj->fk_riskassessment,
                    'date'     => $obj->date_riskassessment,
                    // The cotation it was saved with: a past assessment is not computed again
                    'cotation' => (int) $obj->cotation,
                    'criteria' => [],
                    'factors'  => [],
                    'context'  => [],
                ];
            }

            $scale = (int) $obj->scale;
            $assessments[$element]['criteria'][(int) $obj->criterion] = $scale;

            $factor = (int) $obj->sub_category;
            if ($factor >= 0 && $factor <= 5) {
                $assessments[$element]['factors'][$factor][] = $scale;
            } elseif ($factor == 6 || $factor == 7) {
                $assessments[$element]['context'][$factor] = max($assessments[$element]['context'][$factor] ?? 0, $scale);
            }
        }

        foreach ($assessments as $element => $assessment) {
            foreach ($assessment['factors'] as $factor => $criteria) {
                $assessments[$element]['factors'][$factor] = Risk::getPsychosocialRatingLevel($criteria);
            }
        }

        return $assessments;
    }

    /**
     * Answers of some consolidated assessments, as a document prints them: the question asked, its factor, its level
     * and its comment, with the comment of the assessment itself.
     *
     * fetchLatestByElement() only keeps the level of each criterion, which is all the screens and the tables of the
     * risk assessment document need; the detail of an assessment needs the label frozen at the time of the answer
     * and the comment typed with it - issue #6167.
     *
     * @param  DoliDB $db            Database handler
     * @param  int[]  $assessmentIds Consolidated assessments
     * @return array                 By assessment: comment of the assessment, and its answers sorted by criterion
     *                               number (criterion, label, factor, level from 1 to 4, comment)
     */
    public static function fetchAnswersByAssessment(DoliDB $db, array $assessmentIds): array
    {
        $assessmentIds = array_filter(array_map('intval', $assessmentIds));
        if (empty($assessmentIds)) {
            return [];
        }

        $sql  = 'SELECT a.fk_riskassessment, a.criterion, a.criterion_label, a.sub_category, a.scale, a.comment,';
        $sql .= ' ra.comment AS assessment_comment';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpsanswer a';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'digiriskdolibarr_riskassessment ra ON ra.rowid = a.fk_riskassessment';
        $sql .= ' WHERE a.fk_riskassessment IN (' . implode(',', $assessmentIds) . ')';
        $sql .= ' ORDER BY a.fk_riskassessment ASC, a.criterion ASC';

        $resql = $db->query($sql);
        if (!$resql) {
            return [];
        }

        $assessments = [];
        while ($obj = $db->fetch_object($resql)) {
            $assessmentId = (int) $obj->fk_riskassessment;

            $assessments[$assessmentId] = $assessments[$assessmentId] ?? ['comment' => (string) $obj->assessment_comment, 'answers' => []];
            $assessments[$assessmentId]['answers'][] = [
                'criterion' => (int) $obj->criterion,
                'label'     => (string) $obj->criterion_label,
                'factor'    => (int) $obj->sub_category,
                'level'     => (int) $obj->scale,
                'comment'   => (string) $obj->comment,
            ];
        }

        return $assessments;
    }

    /**
     * Cotation of each factor of the latest consolidated assessment of some risks.
     *
     * @param  DoliDB $db      Database handler
     * @param  int[]  $riskIds Psychosocial risks
     * @return array           Cotation by risk id then factor position: the level of the criteria of the factor as
     *                         the setup reads them (Risk::getPsychosocialRatingLevel()), back to its cotation
     */
    public static function fetchFactorCotationsByRisk(DoliDB $db, array $riskIds): array
    {
        $riskIds = array_filter(array_map('intval', $riskIds));
        if (empty($riskIds)) {
            return [];
        }

        $sql  = 'SELECT ra.fk_risk, ra.rowid AS fk_riskassessment, a.sub_category, a.scale';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_rpsanswer a';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'digiriskdolibarr_riskassessment ra ON ra.rowid = a.fk_riskassessment';
        $sql .= ' WHERE ra.status > 0 AND ra.fk_risk IN (' . implode(',', $riskIds) . ')';
        $sql .= ' ORDER BY ra.fk_risk ASC, ra.rowid ASC';

        $resql = $db->query($sql);
        if (!$resql) {
            return [];
        }

        $factors    = [];
        $lastOfRisk = [];
        while ($obj = $db->fetch_object($resql)) {
            $riskId       = (int) $obj->fk_risk;
            $assessmentId = (int) $obj->fk_riskassessment;

            // The query is ordered by assessment: a more recent one replaces the previous
            if (($lastOfRisk[$riskId] ?? 0) < $assessmentId) {
                $lastOfRisk[$riskId] = $assessmentId;
                $factors[$riskId]    = [];
            }

            if ($lastOfRisk[$riskId] != $assessmentId) {
                continue;
            }

            // Positions 6 and 7 describe the prevention context and the impact, not an exposure
            $subCategory = (int) $obj->sub_category;
            if ($subCategory < 0 || $subCategory > 5) {
                continue;
            }

            $factors[$riskId][$subCategory][] = (int) $obj->scale;
        }

        foreach ($factors as $riskId => $riskFactors) {
            foreach ($riskFactors as $subCategory => $criteria) {
                $level = Risk::getPsychosocialRatingLevel($criteria);
                if ($level > 0) {
                    $factors[$riskId][$subCategory] = Risk::PSYCHOSOCIAL_SCALE_COTATIONS[$level];
                } else {
                    unset($factors[$riskId][$subCategory]);
                }
            }
        }

        return $factors;
    }
}
