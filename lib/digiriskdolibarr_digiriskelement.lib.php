<?php
/* Copyright (C) 2021-2025 EVARISK <technique@evarisk.com>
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
 * \file    lib/digiriskdolibarr_digiriskelement.lib.php
 * \ingroup digiriskdolibarr
 * \brief   Library files with common functions for digirisk element
 */

/**
 * Prepare array of tabs for digirisk element
 *
 * @param  DigiriskElement $object Digirisk element object
 * @return array           $head   Array of tabs
 * @throws Exception
 */
function digiriskelement_prepare_head(DigiriskElement $object): array
{
    // Global variables definitions
    global $conf, $langs, $user;

    // Load translation files required by the page
    saturne_load_langs();

    // Initialize values
    $h    = -10;
    $head = [];

    if ($object->id > 0 && $user->hasRight('digiriskdolibarr', 'digiriskelement', 'read')) {
        if ($user->hasRight('digiriskdolibarr', 'risk', 'read')) {
            $head[$h][0] = dol_buildpath('digiriskdolibarr/view/digiriskelement/digiriskelement_risk.php', 1) . '?id=' . $object->id . '&risk_type=risk';
            $head[$h][1] = $conf->browser->layout == 'classic' ? '<i class="fas fa-exclamation-triangle pictofixedwidth"></i>' . $langs->trans('Risks') : '<i class="fas fa-exclamation-triangle"></i>';
            $head[$h][2] = 'elementRisk';
            $h++;

            $head[$h][0] = dol_buildpath('digiriskdolibarr/view/digiriskelement/digiriskelement_risk.php', 1) . '?id=' . $object->id . '&risk_type=riskenvironmental';
            $head[$h][1] = $conf->browser->layout == 'classic' ? '<i class="fas fa-leaf pictofixedwidth"></i>' . $langs->trans('RiskEnvironmentals') : '<i class="fas fa-leaf"></i>';
            $head[$h][2] = 'elementRiskenvironmental';
            $h++;
        }

        if ($user->hasRight('digiriskdolibarr', 'evaluator', 'read')) {
            $head[$h][0] = dol_buildpath('digiriskdolibarr/view/digiriskelement/digiriskelement_evaluator.php', 1) . '?id=' . $object->id;
            $head[$h][1] = $conf->browser->layout == 'classic' ? '<i class="fas fa-user-check pictofixedwidth"></i>' . $langs->trans('Evaluators') : '<i class="fas fa-user-check"></i>';
            $head[$h][2] = 'elementEvaluator';
            $h++;
        }

        if ($user->hasRight('digiriskdolibarr', 'risksign', 'read')) {
            $head[$h][0] = dol_buildpath('digiriskdolibarr/view/digiriskelement/digiriskelement_risksign.php', 1) . '?id=' . $object->id;
            $head[$h][1] = $conf->browser->layout == 'classic' ? '<i class="fas fa-map-signs pictofixedwidth"></i>' . $langs->trans('RiskSigns') : '<i class="fas fa-map-signs"></i>';
            $head[$h][2] = 'elementRiskSign';
            $h++;
        }

        if ($user->hasRight('digiriskdolibarr', 'accident', 'read')) {
            $head[$h][0] = dol_buildpath('digiriskdolibarr/view/accident/accident_list.php', 1) . '?fromid=' . $object->id;
            $head[$h][1] = $conf->browser->layout == 'classic' ? '<i class="fas fa-user-injured pictofixedwidth"></i>' . $langs->trans('Accidents') : '<i class="fas fa-user-injured"></i>';
            $head[$h][2] = 'elementAccidents';
            $h++;
        }

        if ($user->hasRight('ticket', 'read')) {
            $head[$h][0] = dol_buildpath('digiriskdolibarr/view/digiriskelement/digiriskelement_register.php', 1) . '?id=' . $object->id;
            $head[$h][1] = $conf->browser->layout == 'classic' ? '<i class="fa fa-ticket-alt pictofixedwidth"></i>' . $langs->trans('Registers') : '<i class="fas fa-ticket-alt"></i>';
            $head[$h][2] = 'elementRegister';
            $h++;
        }

        $head[$h][0] = dol_buildpath('digiriskdolibarr/view/digiriskelement/digiriskelement_product.php', 1) . '?id=' . $object->id;
        $head[$h][1] = $conf->browser->layout == 'classic' ? '<i class="fas fa-box pictofixedwidth"></i>' . $langs->trans('ProductsServices') : '<i class="fas fa-box"></i>';
        $head[$h][2] = 'elementProduct';
        $h++;

        $head[$h][0] = dol_buildpath('digiriskdolibarr/view/digiriskelement/digiriskelement_jobsheet.php', 1) . '?id=' . $object->id;
        $head[$h][1] = $conf->browser->layout == 'classic' ? '<i class="fas fa-id-card pictofixedwidth"></i>' . $langs->trans('JobSheet') : '<i class="fas fa-id-card"></i>';
        $head[$h][2] = 'elementJobSheet';
        $h++;

        $head[$h][0] = dol_buildpath('digiriskdolibarr/view/digiriskelement/digiriskelement_informations.php', 1) . '?id=' . $object->id;
        $head[$h][1] = $conf->browser->layout == 'classic' ? '<i class="fas fa-info-circle pictofixedwidth"></i>' . $langs->trans('Informations') : '<i class="fas fa-info-circle pictofixedwidth"></i>';
        $head[$h][2] = 'elementInformations';
        $h++;

        // Archived risks and archived sub elements of the current element
        $archiveCount = $object->getArchiveCount();
        $head[$h][0]  = dol_buildpath('digiriskdolibarr/view/digiriskelement/digiriskelement_archive.php', 1) . '?id=' . $object->id;
        $head[$h][1]  = ($conf->browser->layout == 'classic' ? '<i class="fas fa-archive pictofixedwidth"></i>' . $langs->trans('Archives') : '<i class="fas fa-archive"></i>') . ($archiveCount > 0 ? '<span class="badge marginleftonlyshort">' . $archiveCount . '</span>' : '');
        $head[$h][2]  = 'elementArchive';
        $h++;

        if ($object->element_type == 'groupment') {
            $head[$h][0] = dol_buildpath('digiriskdolibarr/view/digiriskelement/digiriskelement_listingrisksdocument.php', 1) . '?id=' . $object->id;
            $head[$h][1] = $conf->browser->layout == 'classic' ? '<i class="fas fa-list pictofixedwidth"></i>' . $langs->trans('ListingRisksDocument') : '<i class="fas fa-list"></i>';
            $head[$h][2] = 'elementListingRisksDocument';
            $h++;

            $head[$h][0] = dol_buildpath('digiriskdolibarr/view/digiriskelement/digiriskelement_environment.php', 1) . '?id=' . $object->id;
            $head[$h][1] = $conf->browser->layout == 'classic' ? '<i class="fas fa-list pictofixedwidth"></i>' . $langs->trans('Environment') : '<i class="fas fa-list"></i>';
            $head[$h][2] = 'elementEnvironment';
            $h++;
        }

        $head[$h][0] = dol_buildpath('/digiriskdolibarr/view/digiriskelement/digiriskelement_digiai.php', 1) . '?id=' . $object->id;
        $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fas fa-magic pictofixedwidth"></i>' . $langs->trans('DigiAI') : '<i class="fas fa-magic"></i>';
        $head[$h][2] = 'elementDigiAI';
        $h++;
    }

    // Saturne writes its card tab at index 0 and its own tabs from 10: the tabs of the element, shown before the card,
    // are renumbered below 0 whatever their number. Numbered from -10, the eleventh one and the next were overwritten
    if (!empty($head)) {
        $head = array_combine(range(-count($head), -1), array_values($head));
    }

    $moreParams['showNav']     = 0;
    $moreParams['handlePhoto'] = 'true';
    // One word, as on the company card: "Events/Agenda" took the room of a tab (#5939)
    $moreParams['agendaTabName'] = 'Events';

    $head = saturne_object_prepare_head($object, $head, $moreParams);

    // One tab per group, its tabs under the bar (#5939). A Saturne older than the groups leaves the tabs one by one
    if (function_exists('saturne_head_set_groups')) {
        $head = saturne_head_set_groups($head, [
            'risks' => [
                'label' => $langs->trans('TabGroupRisks'),
                'picto' => 'fas fa-exclamation-triangle',
                'tabs'  => ['elementRisk', 'elementRiskenvironmental', 'elementRiskSign', 'elementDigiAI', 'elementArchive'],
            ],
            'followUp' => [
                'label' => $langs->trans('TabGroupFollowUp'),
                'picto' => 'fas fa-clipboard-check',
                'tabs'  => ['elementAccidents', 'elementRegister', 'elementEvaluator'],
            ],
            'sheet' => [
                'label' => $langs->trans('TabGroupSheet'),
                'picto' => 'fas fa-info-circle',
                'tabs'  => ['card', 'elementInformations', 'elementJobSheet', 'elementProduct', 'note'],
            ],
            'documents' => [
                'label' => $langs->trans('TabGroupDocuments'),
                'picto' => 'fas fa-file-alt',
                'tabs'  => ['elementListingRisksDocument', 'elementEnvironment', 'document'],
            ],
            // The two tabs of DoliLetter
            'spread' => [
                'label' => $langs->trans('TabGroupSpread'),
                'picto' => 'fas fa-bullhorn',
                'tabs'  => ['spread', 'spreaddocuments'],
            ],
        ]);
    }

    return $head;
}

/**
 * Add the job of each user to a list of users, after the name
 *
 * @param  array<int|string, string> $userList Label by user ID, as select_dolusers() gives it with $outputmode = 1
 * @return array<int|string, string>           The same list, "Name - job" for the users who have one
 */
function digiriskdolibarr_user_list_with_jobs(array $userList): array
{
    global $db;

    $userIds = array_filter(array_map('intval', array_keys($userList)), function ($userId) {
        return $userId > 0;
    });
    if (empty($userIds)) {
        return $userList;
    }

    $sql   = 'SELECT rowid, job FROM ' . MAIN_DB_PREFIX . 'user WHERE rowid IN (' . implode(',', $userIds) . ") AND job <> ''";
    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_ERR);
        return $userList;
    }

    while ($obj = $db->fetch_object($resql)) {
        $userList[(int) $obj->rowid] .= ' - ' . $obj->job;
    }
    $db->free($resql);

    return $userList;
}
