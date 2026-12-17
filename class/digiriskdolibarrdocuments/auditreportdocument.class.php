<?php
/* Copyright (C) 2024 EVARISK <technique@evarisk.com>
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
 * \file    class/digiriskdolibarrdocuments/auditreportdocument.class.php
 * \ingroup digiriskdolibarr
 * \brief   This file is a class file for AuditReportDocument
 */


// Load DigiriskDolibarr librairies
require_once __DIR__ . '/../digiriskdocuments.class.php';

/**
 * Class for AuditReportDocument
 */

class AuditReportDocument extends DigiriskDocuments
{
    /**
     * @var string Module name
     */
    public $module = 'digiriskdolibarr';

    /**
     * @var string Element type of object
     */
    public $element = 'auditreportdocument';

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
     * Load the risks, risk signs, evaluators and accidents deleted over the period - issue #4057
     *
     * Deleting any of them is a soft delete (SaturneObject::delete()): the row stays with
     * STATUS_DELETED and its tms is the date of the deletion. Every list of the audit report only
     * reads validated rows, so what was removed from the risk assessment during the period left no
     * trace in the report meant to retrace it. Tickets are left out: Dolibarr deletes them for good.
     *
     * @param  DoliDB $db        Database handler
     * @param  array  $moreParam More param (dateStart, dateEnd)
     * @return array             Deleted objects by type (risks, riskSigns, evaluators, accidents), oldest deletion first
     * @throws Exception
     */
    public static function loadDeletedElements(DoliDB $db, array $moreParam): array
    {
        global $conf;

        $deletedElements = ['risks' => [], 'riskSigns' => [], 'evaluators' => [], 'accidents' => []];
        if (empty($moreParam['dateStart']) || empty($moreParam['dateEnd'])) {
            return $deletedElements;
        }

        // Load DigiriskDolibarr libraries
        require_once __DIR__ . '/../riskanalysis/risk.class.php';
        require_once __DIR__ . '/../riskanalysis/risksign.class.php';
        require_once __DIR__ . '/../evaluator.class.php';
        require_once __DIR__ . '/../accident.class.php';

        $prefix = $db->prefix() . 'digiriskdolibarr_';
        $filter = ' AND t.entity = ' . ((int) $conf->entity) . " AND t.tms BETWEEN '" . $db->idate($moreParam['dateStart']) . "' AND '" . $db->idate($moreParam['dateEnd']) . "'";

        // A LEFT JOIN: the element of a deleted object may be deleted as well, the object still belongs in the list
        $select      = ', d.ref AS digiriskElementRef, d.entity AS digiriskElementEntity, d.label AS digiriskElementLabel';
        $moreSelects = ['digiriskElementRef', 'digiriskElementEntity', 'digiriskElementLabel'];
        $joinElement = ' LEFT JOIN ' . $prefix . 'digiriskelement AS d ON d.rowid = t.';

        // Deleting a risk deletes its evaluations too: the last one holds the cotation the risk had when it went
        $join  = $joinElement . 'fk_element';
        $join .= ' LEFT JOIN ' . $prefix . 'riskassessment AS ra ON ra.rowid = (SELECT MAX(ra2.rowid) FROM ' . $prefix . 'riskassessment AS ra2 WHERE ra2.fk_risk = t.rowid)';
        $risks = saturne_fetch_all_object_type('Risk', 'ASC', 't.tms', 0, 0, ['customsql' => 't.status = ' . Risk::STATUS_DELETED . " AND t.type = 'risk'" . $filter], 'AND', false, false, false, $join, [], $select . ', ra.cotation AS riskAssessmentCotation, ra.method AS riskAssessmentMethod', array_merge($moreSelects, ['riskAssessmentCotation', 'riskAssessmentMethod']));

        $riskSigns = saturne_fetch_all_object_type('RiskSign', 'ASC', 't.tms', 0, 0, ['customsql' => 't.status = ' . RiskSign::STATUS_DELETED . $filter], 'AND', false, false, false, $joinElement . 'fk_element', [], $select, $moreSelects);

        $join       = $joinElement . 'fk_parent LEFT JOIN ' . $db->prefix() . 'user AS u ON u.rowid = t.fk_user';
        $evaluators = saturne_fetch_all_object_type('Evaluator', 'ASC', 't.tms', 0, 0, ['customsql' => 't.status = ' . Evaluator::STATUS_DELETED . $filter], 'AND', false, false, false, $join, [], $select . ', u.lastname AS userLastName, u.firstname AS userFirstName', array_merge($moreSelects, ['userLastName', 'userFirstName']));

        $accidents = saturne_fetch_all_object_type('Accident', 'ASC', 't.tms', 0, 0, ['customsql' => 't.status = ' . Accident::STATUS_DELETED . $filter], 'AND', false, false, false, $joinElement . 'fk_element', [], $select, $moreSelects);

        // A failed fetch returns -1: logged, since the report then reads as if nothing had been deleted
        foreach (['risks' => $risks, 'riskSigns' => $riskSigns, 'evaluators' => $evaluators, 'accidents' => $accidents] as $type => $objects) {
            if (!is_array($objects)) {
                dol_syslog(__METHOD__ . ' ' . $type . ' ' . $db->lasterror(), LOG_ERR);
                continue;
            }
            $deletedElements[$type] = $objects;
        }

        return $deletedElements;
    }
}
