<?php
/* Copyright (C) 2021-2026 EVARISK <technique@evarisk.com>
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
 * \file    public/digiriskelement/digiriskelement_risk_overview.php
 * \ingroup digiriskdolibarr
 * \brief   Public overview of the risks of the groupments and work units, in three tabs: the risks
 *          of the INRS brochure ED 840, the strenuousness factors and the psychosocial risks.
 *
 * Meant for the people the single document is presented to, who have no Dolibarr account: the page
 * is reached through a link carrying a secret key, set up in the risk assessment document
 * configuration, which may also ask a PIN code and hide the strenuousness, psychosocial and register
 * tabs. It shows counts and levels; a number of risks details on hover the worst risks it counts
 * (description, cotation, photo and comment of their assessment). The register tab only counts the
 * tickets, whose content names people. When the setup allows it, the psychosocial tab also gives the
 * assessment of an element question by question, as a PDF.
 */

if (!defined('NOTOKENRENEWAL')) define('NOTOKENRENEWAL', '1');
if (!defined('NOREQUIREMENU'))  define('NOREQUIREMENU', '1');
if (!defined('NOREQUIREHTML'))  define('NOREQUIREHTML', '1');
if (!defined('NOLOGIN'))        define('NOLOGIN', '1');
if (!defined('NOCSRFCHECK'))    define('NOCSRFCHECK', '1');
if (!defined('NOIPCHECK'))      define('NOIPCHECK', '1');
if (!defined('NOBROWSERNOTIF')) define('NOBROWSERNOTIF', '1');

// Load DigiriskDolibarr environment
if (file_exists('../digiriskdolibarr.main.inc.php')) {
    require_once __DIR__ . '/../digiriskdolibarr.main.inc.php';
} elseif (file_exists('../../digiriskdolibarr.main.inc.php')) {
    require_once __DIR__ . '/../../digiriskdolibarr.main.inc.php';
} else {
    die('Include of digiriskdolibarr main fails');
}

// Load DigiriskDolibarr libraries
require_once __DIR__ . '/../../class/digiriskelement.class.php';
require_once __DIR__ . '/../../class/digiriskresources.class.php';
require_once __DIR__ . '/../../class/riskanalysis/risk.class.php';
require_once __DIR__ . '/../../class/riskanalysis/riskassessment.class.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_function.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_riskoverview.lib.php';

// Global variables definitions
global $conf, $db, $hookmanager, $langs, $mysoc;

// Load translation files required by the page: ticket for the status and severity of the register tab,
// companies for the professional identifier of the header
saturne_load_langs(['companies', 'ticket']);

// Get parameters
$key    = GETPOST('key', 'alphanohtml');
$tab    = GETPOST('tab', 'aZ09');
$action = GETPOST('action', 'aZ09');
$entity = !isModEnabled('multicompany') ? $conf->entity : GETPOSTINT('entity');

if ($entity > 0) {
    $conf->setEntityValues($db, $entity);
    // $mysoc was read on the entity of the session, or the first one: the company of the page and of its
    // export is the one of the entity of the link
    $mysoc->setMysoc($conf);
}

// A tab hidden in the setup opens the first one
$overviewTabNames = digiriskRiskOverviewTabs();
if (!in_array($tab, $overviewTabNames, true)) {
    $tab = $overviewTabNames[0];
}

// Nobody is logged in
$user = new User($db);

$hookmanager->initHooks(['riskoverviewpublic', 'saturnepublicinterface']);

// The key opens the page: without it, nothing about the risks is shown
$accessAllowed = digiriskRiskOverviewCheckPublicKey($key);

// Filters of the register tab: by default the open tickets only, whatever their date
$registerFilters = digiriskRiskOverviewRegisterFilters();

$tabUrl = function (string $tabName) use ($key) {
    global $conf;
    return $_SERVER['PHP_SELF'] . '?' . http_build_query(['entity' => $conf->entity, 'key' => $key, 'tab' => $tabName]);
};

// The PIN code of the setup, when there is one, is asked after the key, once per session
$pinError = '';
if ($accessAllowed && $action == 'checkpin') {
    $pinError = digiriskRiskOverviewCheckPin(GETPOST('pin', 'aZ09'));
    if ($pinError == 'ok') {
        header('Location: ' . $tabUrl($tab));
        exit;
    }
}
$pinAsked = $accessAllowed && !digiriskRiskOverviewPinGiven();

$overviewRows       = [];
$overviewColumns    = [];
$overviewCompany    = [];
$overviewDetails    = [];
$overviewRpsSummary = [];
if ($accessAllowed && !$pinAsked) {
    // Logo, name and SIRET of the company in the header, with the person to notify when the setup shows them
    $overviewCompany = digiriskRiskOverviewCompany($db);

    $digiriskElement           = new DigiriskElement($db);
    $activeDigiriskElementList = $digiriskElement->getActiveDigiriskElements();
    if (!is_array($activeDigiriskElementList)) {
        $activeDigiriskElementList = [];
    }

    // Psychosocial assessment of each work unit, as shown by the risk list: the template fills these
    $rpsLines               = [];
    $rpsGroupmentLines      = [];
    $rpsAssessmentByElement = RpsAnswer::fetchLatestByElement($db);
    $rpsSubCategories       = [];
    $rpsScale               = [];
    require __DIR__ . '/../../core/tpl/riskanalysis/risk/digiriskdolibarr_rps_scope_data.tpl.php';

    // Every tab is rendered, the visitor switches between them without reloading the page
    $overviewRows = digiriskRiskOverviewRows($db, $activeDigiriskElementList, $rpsLines, $rpsSubCategories);
    foreach (array_keys(DIGIRISK_RISK_OVERVIEW_CATEGORIES) as $categoryTab) {
        $overviewColumns[$categoryTab] = digiriskRiskOverviewCategoryColumns($categoryTab);
    }
    $overviewColumns['rps'] = digiriskRiskOverviewFactorColumns($rpsSubCategories);
    // Rating of the whole company above the psychosocial table, the one of the psychosocial block of the level 0
    $overviewRpsSummary = digiriskRiskOverviewPsychosocialSummary($rpsLines);

    // Assessment of an element question by question, as a PDF: nothing but the ones listed on the page
    if (digiriskRiskOverviewPsychosocialDetailAllowed()) {
        $overviewDetails = digiriskRiskOverviewPsychosocialDetailIds($rpsLines, $rpsGroupmentLines, $rpsAssessmentByElement, $overviewRows);
        $detailElementId = GETPOSTINT('element');
        if ($action == 'psychosocialdetail' && isset($overviewDetails[$detailElementId])) {
            digiriskRiskOverviewSendPsychosocialDetail($db, $activeDigiriskElementList[$detailElementId]);
            $db->close();
            exit;
        }
    }

    // Tickets of each register, only read when their tab is shown: the open ones unless the visitor
    // asks for the closed ones, within the period asked
    if (in_array('register', $overviewTabNames, true)) {
        $overviewColumns['register'] = digiriskRiskOverviewRegisterColumns($db);
        $overviewRows                = digiriskRiskOverviewAddTickets($db, $overviewRows, $overviewColumns['register'], $registerFilters);
    }

    // The same tables as an Excel workbook, one sheet per tab, unless the setup keeps them on screen
    if ($action == 'export' && digiriskRiskOverviewExportAllowed()) {
        digiriskRiskOverviewExportXlsx($overviewRows, $overviewColumns, $rpsScale, in_array('register', $overviewTabNames, true) ? digiriskRiskOverviewRegisterFilterLabel($registerFilters) : '', $overviewRpsSummary);
        $db->close();
        exit;
    }
}

// The export keeps the filters of the register tab; without it, the page has no export button
$exportUrl = '';
if (digiriskRiskOverviewExportAllowed()) {
    $exportUrl = $_SERVER['PHP_SELF'] . '?' . http_build_query(array_merge(['entity' => $conf->entity, 'key' => $key, 'action' => 'export'], digiriskRiskOverviewRegisterFilterParams($registerFilters)));
}

/*
 * View
 */

$title = $langs->trans('RiskOverviewPublicTitle');

$conf->dol_hide_topmenu  = 1;
$conf->dol_hide_leftmenu = 1;

if (!$accessAllowed) {
    http_response_code(403);
}

saturne_header(0, '', $title, '', '', 0, 0, [], [], '', 'page-public-card digirisk-risk-overview-public');

require __DIR__ . '/../../core/tpl/digiriskelement/digiriskelement_risk_overview_public.tpl.php';

llxFooter('', 'public');
$db->close();
