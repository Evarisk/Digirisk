<?php
/* Copyright (C) 2021-2023 EVARISK <technique@evarisk.com>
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
 * \file    admin/config/riskassessmentdocument.php
 * \ingroup digiriskdolibarr
 * \brief   Digiriskdolibarr riskassessmentdocument page.
 */

// Load DigiriskDolibarr environment
if (file_exists('../digiriskdolibarr.main.inc.php')) {
	require_once __DIR__ . '/../digiriskdolibarr.main.inc.php';
} elseif (file_exists('../../digiriskdolibarr.main.inc.php')) {
	require_once __DIR__ . '/../../digiriskdolibarr.main.inc.php';
} else {
	die('Include of digiriskdolibarr main fails');
}

global $conf, $db, $langs, $mc, $user;

// Libraries
require_once DOL_DOCUMENT_ROOT . "/core/lib/admin.lib.php";
require_once DOL_DOCUMENT_ROOT . '/core/lib/ajax.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/security2.lib.php';

require_once __DIR__ . '/../../lib/digiriskdolibarr.lib.php';
require_once __DIR__ . '/../../class/riskanalysis/risk.class.php';
require_once __DIR__ . '/../../class/evaluator.class.php';
require_once __DIR__ . '/../../class/riskanalysis/riskassessment.class.php';
require_once __DIR__ . '/../../class/riskanalysis/risksign.class.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_mobile.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_riskoverview.lib.php';

$action     = GETPOST('action', 'alpha');
$backtopage = GETPOST('backtopage', 'alpha');
$value      = GETPOST('value', 'alpha');

// Translations
// Multicompany: names of its sharing options, quoted by the shared risks and risk signs settings when they are off
saturne_load_langs(["admin", "multicompany@multicompany"]);

// Parameters
$action     = GETPOST('action', 'alpha');
$backtopage = GETPOST('backtopage', 'alpha');

// Security check - Protection if external user
$permissiontoread  = $user->hasRight('digiriskdolibarr', 'adminpage', 'read');
$permissiontowrite = saturne_check_admin_write_access();
saturne_check_access($permissiontoread);

/*
 * Actions
 */

$action = digiriskdolibarr_check_admin_write_action($action, $permissiontowrite);

// Actions update_mask
require_once dol_buildpath('/saturne/core/tpl/actions/admin_conf_actions.tpl.php');

// Les deux méthodes d'évaluation des RPS restent proposées tant que leur constante n'existe pas :
// sans cette création, une installation mise à jour sans réactivation du module afficherait deux
// commutateurs éteints alors que les deux méthodes sont bien proposées dans la liste des risques.
// De même pour le bloc RPS consolidé, actif tant que sa constante n'existe pas (#5885)
if (saturne_check_admin_write_access()) {
    foreach (['DIGIRISKDOLIBARR_PSYCHOSOCIAL_RISK_METHOD', 'DIGIRISKDOLIBARR_PSYCHOSOCIAL_RISK_GRID_METHOD', 'DIGIRISKDOLIBARR_RPS_SCOPE_BLOCK'] as $psychosocialRiskMethodConst) {
        if (!isset($conf->global->$psychosocialRiskMethodConst)) {
            dolibarr_set_const($db, $psychosocialRiskMethodConst, 1, 'integer', 0, '', $conf->entity);
        }
    }
}

// Public overview of the risks: its switch saves itself and reloads the page, which creates here the
// key carried by the link the first time the overview is published
if (saturne_check_admin_write_access() && getDolGlobalInt('DIGIRISKDOLIBARR_RISK_OVERVIEW_PUBLIC_INTERFACE') && !dol_strlen(getDolGlobalString('DIGIRISKDOLIBARR_RISK_OVERVIEW_PUBLIC_KEY'))) {
    dolibarr_set_const($db, 'DIGIRISKDOLIBARR_RISK_OVERVIEW_PUBLIC_KEY', bin2hex(random_bytes(24)), 'chaine', 0, '', $conf->entity);
}

// The strenuousness, psychosocial and register tabs of the overview, and its export, are shown until
// switched off: created here for an installation updated without reactivating the module, whose switches
// would read off
if (saturne_check_admin_write_access()) {
    foreach (array_merge(DIGIRISK_RISK_OVERVIEW_TAB_CONSTS, [DIGIRISK_RISK_OVERVIEW_EXPORT_CONST]) as $riskOverviewSwitchConst) {
        if (!isset($conf->global->$riskOverviewSwitchConst)) {
            dolibarr_set_const($db, $riskOverviewSwitchConst, 1, 'integer', 0, '', $conf->entity);
        }
    }
}

// Psychosocial rating, average or highest level: the switch reloads the page rather than saving itself, so
// that the current assessment of each work unit is rated again at once with the new method
if (in_array($action, ['setPsychosocialRatingWorst', 'delPsychosocialRatingWorst']) && saturne_check_admin_write_access()) {
    $db->begin();
    dolibarr_set_const($db, 'DIGIRISKDOLIBARR_RPS_RATING_WORST', $action == 'setPsychosocialRatingWorst' ? 1 : 0, 'integer', 0, '', $conf->entity);
    $ratedAssessments = Risk::rateConsolidatedPsychosocialAssessments($db);
    if ($ratedAssessments < 0) {
        $db->rollback();
        setEventMessages($db->lasterror(), null, 'errors');
    } else {
        $db->commit();
        setEventMessages($langs->trans('PsychosocialRatingUpdated', $ratedAssessments), null, 'mesgs');
    }
    header('Location: ' . $_SERVER['PHP_SELF'] . '#psychosocialrating');
    exit;
}

// A new key cuts off every link handed out so far
if ($action == 'setNewRiskOverviewKey' && saturne_check_admin_write_access()) {
    dolibarr_set_const($db, 'DIGIRISKDOLIBARR_RISK_OVERVIEW_PUBLIC_KEY', bin2hex(random_bytes(24)), 'chaine', 0, '', $conf->entity);
    setEventMessages($langs->trans('RiskOverviewPublicKeyRenewed'), null, 'mesgs');
    header('Location: ' . $_SERVER['PHP_SELF'] . '#riskoverview');
    exit;
}

// PIN code asked by the overview after the key of its link, empty for the link alone to open it. A new
// code asks it again to every visitor
if ($action == 'setRiskOverviewPin' && saturne_check_admin_write_access()) {
    $riskOverviewPin = trim(GETPOST('riskOverviewPin', 'alphanohtml'));
    if ($riskOverviewPin !== '' && !preg_match('/^\d{4,8}$/', $riskOverviewPin)) {
        setEventMessages($langs->trans('RiskOverviewPublicPinInvalid'), null, 'errors');
    } else {
        if ($riskOverviewPin === '') {
            dolibarr_del_const($db, 'DIGIRISKDOLIBARR_RISK_OVERVIEW_PUBLIC_PIN_SECRET', $conf->entity);
        } else {
            dolibarr_set_const($db, 'DIGIRISKDOLIBARR_RISK_OVERVIEW_PUBLIC_PIN_SECRET', $riskOverviewPin, 'chaine', 0, '', $conf->entity);
        }
        setEventMessages($langs->trans($riskOverviewPin === '' ? 'RiskOverviewPublicPinRemoved' : 'RiskOverviewPublicPinSaved'), null, 'mesgs');
    }
    header('Location: ' . $_SERVER['PHP_SELF'] . '#riskoverview');
    exit;
}

// Months past which the last assessment of a risk is due for a review (#6017)
if ($action == 'setRiskAssessmentReviewDelay' && saturne_check_admin_write_access()) {
    $reviewDelay = GETPOSTINT('riskAssessmentReviewDelay');
    if ($reviewDelay > 0) {
        dolibarr_set_const($db, 'DIGIRISKDOLIBARR_RISKASSESSMENT_REVIEW_DELAY', $reviewDelay, 'integer', 0, '', $conf->entity);
        setEventMessages($langs->trans('SavedConfig'), null, 'mesgs');
    } else {
        setEventMessages($langs->trans('ErrorFieldFormat', $langs->transnoentities('RiskAssessmentReviewDelay')), null, 'errors');
    }
    header('Location: ' . $_SERVER['PHP_SELF'] . '#riskassessmentreviewdelay');
    exit;
}

if ($action == 'setmod') {
    $value = GETPOST('value');
    $valueArray = explode('_', $value);
    $objectType = $valueArray[1];

    dolibarr_set_const($db, 'DIGIRISKDOLIBARR_'. strtoupper($objectType) .'_ADDON', $value, 'chaine', 0, '', $conf->entity);
}

if (($action == 'update' && ! GETPOST("cancel", 'alpha')) || ($action == 'updateedit')) {
	$evaluatorDuration = GETPOST('EvaluatorDuration', 'alpha');

	if (!empty($evaluatorDuration) || $evaluatorDuration === '0') {
		dolibarr_set_const($db, "DIGIRISKDOLIBARR_EVALUATOR_DURATION", $evaluatorDuration, 'integer', 0, '', $conf->entity);
	}

	if ($action != 'updateedit') {
		setEventMessage($langs->trans('SavedConfig'));
		header("Location: " . $_SERVER["PHP_SELF"]);
		exit;
	}
}

/*
 * View
 */

$title    = $langs->trans("ModuleSetup", $moduleName);
$helpUrl  = 'FR:Module_Digirisk#L.27onglet_Analyse_des_risques';

saturne_header(0,'', $title, $helpUrl);

// Subheader
$linkback = '<a href="' . ($backtopage ?: DOL_URL_ROOT . '/admin/modules.php?restore_lastsearch_values=1') . '">' . $langs->trans("BackToModuleList") . '</a>';
print load_fiche_titre($title, $linkback, 'title_setup');

// Configuration header
$head = digiriskdolibarr_admin_prepare_head();
print saturne_get_tabs_head($head, 'riskassessmentdocument', $title, 'digiriskdolibarr_color@digiriskdolibarr');

require_once dol_buildpath('/saturne/core/tpl/admin/admin_write_access_notice.tpl.php');


// Risks
print load_fiche_titre('<i class="fas fa-exclamation-triangle"></i> ' . $langs->trans('RiskConfig'), '', '');
print '<hr>';

$object          = new Risk($db);
$objectModSubdir = 'riskanalysis';

require dol_buildpath('/saturne/core/tpl/admin/object/object_numbering_module_view.tpl.php');

/**
 * Ids of the other active entities sharing an element with this one
 *
 * Multicompany lists them in $mc->entities[<element>] followed by this entity: "<ids>,<this one>", or
 * "0,<this one>" when none is active. Ids are compared as such: strpos() found entity 1 inside "10,1".
 *
 * @param  string $element Shared element, as in the Multicompany options (risk, risksign...)
 * @return array           Entity ids, empty when nothing is shared with this entity
 */
$entitiesSharingElement = function (string $element): array {
    global $conf, $mc;

    $entities = !empty($mc->entities[$element]) ? explode(',', (string) $mc->entities[$element]) : [];

    return array_values(array_diff($entities, ['0', (string) $conf->entity]));
};

/**
 * First setup step missing for an element to be shared with this entity, with a link to the page where it is done
 *
 * Steps in the order of the setup: the Multicompany module, its sharing options, the entities chosen on the card of
 * this entity, which must be active. The Multicompany pages only open to its superadministrator: the others read the
 * step without the link.
 *
 * @param  string $element Shared element, as in the Multicompany options (risk, risksign)
 * @return string          Warning shown under the setting, empty when the element is shared with this entity
 */
$sharedElementMissingStep = function (string $element) use ($entitiesSharingElement): string {
    global $conf, $langs, $mc, $user;

    if (!isModEnabled('multicompany')) {
        $step     = $langs->trans('SharedElementMulticompanyDisabled');
        $setupUrl = DOL_URL_ROOT . '/admin/modules.php?search_keyword=multicompany';
        $canSetup = !empty($user->admin);
        $setupBy  = 'SharedElementSetupByAdmin';
    } else {
        // Switches of the Multicompany options, named as on that page: each one only shows once the previous one is on
        $sharingSwitchesOff = [];
        $sharingSwitches    = [
            'MULTICOMPANY_SHARINGS_ENABLED'                             => 'EnableGlobalSharings',
            'MULTICOMPANY_DIGIRISKELEMENT_SHARING_ENABLED'              => 'ShareDigiriskelement',
            'MULTICOMPANY_' . strtoupper($element) . '_SHARING_ENABLED' => 'Share' . ucfirst($element),
        ];
        foreach ($sharingSwitches as $sharingConst => $sharingLabel) {
            if (!getDolGlobalInt($sharingConst)) {
                $sharingSwitchesOff[] = '<b>' . $langs->trans($sharingLabel) . '</b>';
            }
        }

        // Block of the entity card listing the entities that share the element with this one
        $sharingBlock = $langs->transnoentities(strtoupper($element) . 'Sharing');
        $entitiesUrl  = dol_buildpath('/multicompany/admin/multicompany.php', 1);
        $canSetup     = !empty($user->admin) && empty($user->entity);
        $setupBy      = 'SharedElementSetupBySuperAdmin';
        if (!empty($sharingSwitchesOff)) {
            $step     = $langs->trans('SharedElementSharingOptionsOff') . ' ' . implode(', ', $sharingSwitchesOff) . '.';
            $setupUrl = dol_buildpath('/multicompany/admin/options.php', 1);
        } elseif (empty($mc->sharings[$element])) {
            $step     = $langs->trans('SharedElementNoEntityChosen', $sharingBlock);
            $setupUrl = $entitiesUrl . '?action=edit&id=' . $conf->entity;
        } elseif (empty($entitiesSharingElement($element))) {
            $step     = $langs->trans('SharedElementEntitiesDisabled', $sharingBlock);
            $setupUrl = $entitiesUrl;
        } else {
            return '';
        }
    }

    $step .= ' ' . ($canSetup ? '<a class="nowraponall" href="' . $setupUrl . '">' . img_picto('', 'setup', 'class="pictofixedwidth"') . '<u>' . $langs->trans('SharedElementOpenSetup') . '</u></a>' : $langs->trans($setupBy));

    return '<br>' . img_warning('default', '', 'pictowarning pictofixedwidth') . $step;
};

$sharedRisksMissingStep = $sharedElementMissingStep('risk');

$constArray[$moduleNameLowerCase] = [
	'RiskDescription' => [
		'name'        => 'RiskDescription',
		'description' => 'RiskDescriptionDescription',
		'code'        => 'DIGIRISKDOLIBARR_RISK_DESCRIPTION',
	],
	'RiskCategoryEdit' => [
		'name'        => 'RiskCategoryEdit',
		'description' => 'RiskCategoryEditDescription',
		'code'        => 'DIGIRISKDOLIBARR_RISK_CATEGORY_EDIT',
	],
	'MoveRisks' => [
		'name'        => 'MoveRisks',
		'description' => 'MoveRisksDescription',
		'code'        => 'DIGIRISKDOLIBARR_MOVE_RISKS',
	],
	'SortRisksListingsByEvaluation' => [
		'name'        => 'SortRisksListingsByEvaluation',
		'description' => 'SortRisksListingsByEvaluationDescription',
		'code'        => 'DIGIRISKDOLIBARR_SORT_LISTINGS_BY_COTATION',
	],
	'RiskDescriptionPrefill' => [
		'name'        => 'RiskDescriptionPrefill',
		'description' => 'RiskDescriptionPrefillDescription',
		'code'        => 'DIGIRISKDOLIBARR_RISK_DESCRIPTION_PREFILL',
	],
	'ShowRiskOrigin' => [
		'name'        => 'ShowRiskOrigin',
		'description' => 'ShowRiskOriginDescription',
		'code'        => 'DIGIRISKDOLIBARR_SHOW_RISK_ORIGIN',
	],
    'RiskListParentView' => [
        'name'        => 'RiskListParentView',
        'description' => 'RiskListParentViewDescription',
        'code'        => 'DIGIRISKDOLIBARR_RISK_LIST_PARENT_VIEW',
    ],
    'CategoryOnRisk' => [
        'name'        => 'CategoryOnRisk',
        'description' => 'CategoryOnRiskDescription',
        'code'        => 'DIGIRISKDOLIBARR_CATEGORY_ON_RISK',
    ],
	'ShowInheritedRisksInDocuments' => [
		'name'        => 'ShowInheritedRisksInDocuments',
		'description' => 'ShowInheritedRisksInDocumentsDescription',
		'code'        => 'DIGIRISKDOLIBARR_SHOW_INHERITED_RISKS_IN_DOCUMENTS',
	],
	'ShowInheritedRisksInListings' => [
		'name'        => 'ShowInheritedRisksInListings',
		'description' => 'ShowInheritedRisksInListingsDescription',
		'code'        => 'DIGIRISKDOLIBARR_SHOW_INHERITED_RISKS_IN_LISTINGS',
	],
	'ShowSharedRisks' => [
		'name'        => 'ShowSharedRisks',
		'description' => $langs->trans('ShowSharedRisksDescription') . $sharedRisksMissingStep,
		'code'        => 'DIGIRISKDOLIBARR_SHOW_SHARED_RISKS',
        'disabled'    => $sharedRisksMissingStep !== ''
	],
    'PsychosocialRiskMethod' => [
        'name'        => 'PsychosocialRiskMethod',
        'description' => 'PsychosocialRiskMethodDescription',
        'code'        => 'DIGIRISKDOLIBARR_PSYCHOSOCIAL_RISK_METHOD',
    ],
    'PsychosocialRiskGridMethod' => [
        'name'        => 'PsychosocialRiskGridMethod',
        'description' => 'PsychosocialRiskGridMethodDescription',
        'code'        => 'DIGIRISKDOLIBARR_PSYCHOSOCIAL_RISK_GRID_METHOD',
    ],
    // Off, the former windows that create one risk per factor are offered again next to the block (#5885)
    'PsychosocialScopeBlock' => [
        'name'        => 'PsychosocialScopeBlock',
        'description' => 'PsychosocialScopeBlockDescription',
        'code'        => 'DIGIRISKDOLIBARR_RPS_SCOPE_BLOCK',
    ],
    // Off by default: on, a groupment is assessed once for the work units below it without an assessment of their own (#6146)
    'PsychosocialGroupmentAssessment' => [
        'name'        => 'PsychosocialGroupmentAssessment',
        'description' => 'PsychosocialGroupmentAssessmentDescription',
        'code'        => 'DIGIRISKDOLIBARR_RPS_GROUPMENT_ASSESSMENT',
    ],
];

$isPsychosocialEnabled = digiriskdolibarr_feature_enabled('psychosocial');
if (!$isPsychosocialEnabled) {
    $psychosocialSettings              = ['PsychosocialRiskMethod', 'PsychosocialRiskGridMethod', 'PsychosocialScopeBlock', 'PsychosocialGroupmentAssessment'];
    $constArray['digiriskdolibarr']   = array_diff_key($constArray['digiriskdolibarr'], array_flip($psychosocialSettings));
}

require dol_buildpath('/saturne/core/tpl/admin/object/object_const_view.tpl.php');

if ($isPsychosocialEnabled) {
    // Psychosocial rating: a link rather than the switch of the table, which saves itself without the page, for the
    // action above to rate again the current assessments
    $psychosocialRatingWorst = Risk::isPsychosocialRatingWorst();
    $psychosocialRatingPicto = $psychosocialRatingWorst ? img_picto($langs->trans('Enabled'), 'switch_on') : img_picto($langs->trans('Disabled'), 'switch_off');
    print '<table class="noborder" id="psychosocialrating">';
    print '<tr class="liste_titre"><td>' . $langs->trans('Parameters') . '</td><td>' . $langs->trans('Description') . '</td><td class="center">' . $langs->trans('Status') . '</td></tr>';
    print '<tr class="oddeven"><td>' . $langs->trans('PsychosocialRatingWorst') . '</td>';
    print '<td>' . $langs->trans('PsychosocialRatingWorstDescription') . '</td>';
    print '<td class="center">';
    if ($permissiontowrite) {
        print '<a class="reposition inline-block" href="' . $_SERVER['PHP_SELF'] . '?action=' . ($psychosocialRatingWorst ? 'del' : 'set') . 'PsychosocialRatingWorst&token=' . newToken() . '">' . $psychosocialRatingPicto . '</a>';
    } else {
        print '<span class="opacitymedium">' . $psychosocialRatingPicto . '</span>';
    }
    print '</td></tr>';
    print '</table>';
}

// Risk Assessments
print load_fiche_titre('<i class="fas fa-exclamation-circle"></i> ' . $langs->trans('RiskAssessmentConfig'), '', '');
print '<hr>';

$object          = new RiskAssessment($db);
$objectModSubdir = 'riskanalysis';

require dol_buildpath('/saturne/core/tpl/admin/object/object_numbering_module_view.tpl.php');

$constArray[$moduleNameLowerCase] = [
	'AdvancedRiskAssessmentMethod' => [
		'name'        => 'AdvancedRiskAssessmentMethod',
		'description' => 'AdvancedRiskAssessmentMethodDescription',
		'code'        => 'DIGIRISKDOLIBARR_ADVANCED_RISKASSESSMENT_METHOD',
	],
	'MultipleRiskAssessmentMethodName' => [
		'name'        => 'MultipleRiskAssessmentMethodName',
		'description' => 'MultipleRiskAssessmentMethodDescription',
		'code'        => 'DIGIRISKDOLIBARR_MULTIPLE_RISKASSESSMENT_METHOD',
	],
    'ShowAllRiskAssessments' => [
        'name'        => 'ShowAllRiskAssessments',
        'description' => 'ShowAllRiskAssessmentsDescription',
        'code'        => 'DIGIRISKDOLIBARR_SHOW_ALL_RISKASSESSMENTS',
    ],
    'ShowRiskAssessmentDate' => [
        'name'        => 'ShowRiskAssessmentDate',
        'description' => 'ShowRiskAssessmentDateDescription',
        'code'        => 'DIGIRISKDOLIBARR_SHOW_RISKASSESSMENT_DATE',
    ],
    'RiskAssessmentHideDateInDocument' => [
        'name'        => 'RiskAssessmentHideDateInDocument',
        'description' => 'RiskAssessmentHideDateInDocumentDescription',
        'code'        => 'DIGIRISKDOLIBARR_RISKASSESSMENT_HIDE_DATE_IN_DOCUMENT',
    ]
];

require dol_buildpath('/saturne/core/tpl/admin/object/object_const_view.tpl.php');

// Review of the assessments (#6017)
print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '" id="riskassessmentreviewdelay">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="setRiskAssessmentReviewDelay">';
print '<table class="noborder centpercent editmode">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans('Parameters') . '</td>';
print '<td>' . $langs->trans('Description') . '</td>';
print '<td>' . $langs->trans('Value') . '</td>';
print '<td>' . $langs->trans('Action') . '</td>';
print '</tr>';
print '<tr class="oddeven"><td><label for="riskAssessmentReviewDelay">' . $langs->trans('RiskAssessmentReviewDelay') . '</label></td>';
print '<td>' . $langs->trans('RiskAssessmentReviewDelayDescription') . '</td>';
print '<td class="nowrap"><input type="number" min="1" step="1" class="maxwidth75" id="riskAssessmentReviewDelay" name="riskAssessmentReviewDelay" value="' . Risk::getReviewDelay() . '"' . ($permissiontowrite ? '' : ' disabled') . '> ' . $langs->trans('RiskAssessmentReviewDelayUnit') . '</td>';
print '<td><input type="submit" class="button smallpaddingimp" value="' . $langs->trans('Save') . '"' . ($permissiontowrite ? '' : ' disabled') . '></td>';
print '</tr>';
// A task done no longer offers to assess its risk again (#6110), to anyone: each user may also stop it for themselves (#6137)
print '<tr class="oddeven"><td>' . $langs->trans('RiskAssessmentNoReassessProposal') . '</td>';
print '<td>' . $langs->trans('RiskAssessmentNoReassessProposalDescription') . '</td>';
print '<td>' . saturne_constant_onoff('DIGIRISKDOLIBARR_RISKASSESSMENT_NO_REASSESS_PROPOSAL', $permissiontowrite) . '</td>';
print '<td></td>';
print '</tr>';
print '</table>';
print '</form>';

if (digiriskdolibarr_feature_enabled('riskassessment')) {
    // Evaluators
    print load_fiche_titre('<i class="fas fa-user-check"></i> ' . $langs->trans("EvaluatorConfig"), '', '');
    print '<hr>';

    $object          = new Evaluator($db);
    $objectModSubdir = 'digiriskelement';

    require dol_buildpath('/saturne/core/tpl/admin/object/object_numbering_module_view.tpl.php');

    print load_fiche_titre($langs->trans("DigiriskEvaluatorData"), '', '');

    print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '">';
    print '<input type="hidden" name="token" value="' . newToken() . '">';
    print '<input type="hidden" name="action" value="update">';
    print '<table class="noborder centpercent editmode">';
    print '<tr class="liste_titre">';
    print '<td>' . $langs->trans("Name") . '</td>';
    print '<td>' . $langs->trans("Description") . '</td>';
    print '<td>' . $langs->trans("Value") . '</td>';
    print '<td>' . $langs->trans("Action") . '</td>';
    print '</tr>';

    print '<tr class="oddeven"><td><label for="EvaluatorDuration">' . $langs->trans("EvaluatorDuration") . '</label></td>';
    print '<td>' . $langs->trans("EvaluatorDurationDescription") . '</td>';
    print '<td><input type="number" name="EvaluatorDuration" value="' . $conf->global->DIGIRISKDOLIBARR_EVALUATOR_DURATION . '"></td>';
    print '<td><input type="submit" class="button" name="save" value="' . $langs->trans("Save") . '">';
    print '</td></tr>';

    // Evaluators named in the documents: all of them, or the referents only (#4353)
    print '<tr class="oddeven"><td>' . $langs->trans('EvaluatorShowOnlyReferents') . '</td>';
    print '<td>' . $langs->trans('EvaluatorShowOnlyReferentsDescription') . '</td>';
    print '<td>' . saturne_constant_onoff('DIGIRISKDOLIBARR_EVALUATOR_SHOW_ONLY_REFERENTS', $permissiontowrite) . '</td>';
    print '<td></td>';
    print '</tr>';

    // Evaluators of the groupments above, on the evaluator tab and in the sheets (#3510)
    print '<tr class="oddeven"><td>' . $langs->trans('ShowInheritedEvaluators') . '</td>';
    print '<td>' . $langs->trans('ShowInheritedEvaluatorsDescription') . '</td>';
    print '<td>' . saturne_constant_onoff('DIGIRISKDOLIBARR_SHOW_INHERITED_EVALUATORS', $permissiontowrite) . '</td>';
    print '<td></td>';
    print '</tr>';

    print '</table>';
    print '</form>';
}

// Risk signs
print load_fiche_titre('<i class="fas fa-map-signs"></i> ' . $langs->trans("RiskSignConfig"), '', '');
print '<hr>';


$object          = new RiskSign($db);
$objectModSubdir = 'riskanalysis';

require dol_buildpath('/saturne/core/tpl/admin/object/object_numbering_module_view.tpl.php');

$sharedRiskSignsMissingStep = $sharedElementMissingStep('risksign');

$constArray[$moduleNameLowerCase] = [
	'ShowInheritedRiskSigns' => [
		'name'        => 'ShowInheritedRiskSigns',
		'description' => 'ShowInheritedRiskSignsDescription',
		'code'        => 'DIGIRISKDOLIBARR_SHOW_INHERITED_RISKSIGNS',
	],
	'ShowSharedRiskSigns' => [
		'name'        => 'ShowSharedRiskSigns',
		'description' => $langs->trans('ShowSharedRiskSignsDescription') . $sharedRiskSignsMissingStep,
		'code'        => 'DIGIRISKDOLIBARR_SHOW_SHARED_RISKSIGNS',
        'disabled'    => $sharedRiskSignsMissingStep !== ''

    ],
];
require dol_buildpath('/saturne/core/tpl/admin/object/object_const_view.tpl.php');

// Public overview of the risks of the groupments and work units
print '<div id="riskoverview"></div>';
print load_fiche_titre('<i class="fas fa-th pictofixedwidth"></i>' . $langs->trans('RiskOverviewPublicConfig'), '', '');

// Same switch as the other settings of the page, saved on click; the reload shows the link at once
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans('Parameters') . '</td>';
print '<td>' . $langs->trans('Description') . '</td>';
print '<td class="center">' . $langs->trans('Status') . '</td>';
print '</tr>';
print '<tr class="oddeven">';
print '<td>' . $langs->trans('RiskOverviewPublicInterface') . '</td>';
print '<td>' . $langs->trans('RiskOverviewPublicInterfaceHelp') . '</td>';
// The core ajax component only answers to administrators: the others get the link of saturne_constant_onoff(),
// which reloads the page as well
print '<td class="center">' . (!empty($user->admin) ? ajax_constantonoff('DIGIRISKDOLIBARR_RISK_OVERVIEW_PUBLIC_INTERFACE', [], null, 0, 0, 1, 2, 0, 1) : saturne_constant_onoff('DIGIRISKDOLIBARR_RISK_OVERVIEW_PUBLIC_INTERFACE', $permissiontowrite)) . '</td>';
print '</tr>';
// The tabs the overview shows besides the risks, saved at 0 when switched off: absent, a tab is shown.
// The register tab counts tickets, it needs their module
$riskOverviewTabSwitches = [
    'penibility' => ['RiskOverviewPublicPenibility', 'RiskOverviewPublicPenibilityHelp'],
];
if ($isPsychosocialEnabled) {
    $riskOverviewTabSwitches['rps'] = ['RiskOverviewPublicPsychosocial', 'RiskOverviewPublicPsychosocialHelp'];
}
if (digiriskdolibarr_feature_enabled('register')) {
    $riskOverviewTabSwitches['register'] = ['RiskOverviewPublicRegisters', 'RiskOverviewPublicRegistersHelp'];
}
foreach ($riskOverviewTabSwitches as $riskOverviewTab => $riskOverviewTabLabels) {
    print '<tr class="oddeven">';
    print '<td>' . $langs->trans($riskOverviewTabLabels[0]) . '</td>';
    print '<td>' . $langs->trans($riskOverviewTabLabels[1]) . '</td>';
    print '<td class="center">' . saturne_constant_onoff(DIGIRISK_RISK_OVERVIEW_TAB_CONSTS[$riskOverviewTab], $permissiontowrite) . '</td>';
    print '</tr>';
    // Comments and actions for anyone holding the link: off until asked, and only with the psychosocial tab (#6167)
    if ($riskOverviewTab == 'rps' && in_array('rps', digiriskRiskOverviewTabs(), true)) {
        print '<tr class="oddeven">';
        print '<td>' . $langs->trans('RiskOverviewPublicPsychosocialDetail') . '</td>';
        print '<td>' . $langs->trans('RiskOverviewPublicPsychosocialDetailHelp') . '</td>';
        print '<td class="center">' . saturne_constant_onoff(DIGIRISK_RISK_OVERVIEW_PSYCHOSOCIAL_DETAIL_CONST, $permissiontowrite) . '</td>';
        print '</tr>';
    }
}
// The same tables as an Excel workbook, for anyone holding the link: on until switched off
print '<tr class="oddeven">';
print '<td>' . $langs->trans('RiskOverviewPublicExport') . '</td>';
print '<td>' . $langs->trans('RiskOverviewPublicExportHelp') . '</td>';
print '<td class="center">' . saturne_constant_onoff(DIGIRISK_RISK_OVERVIEW_EXPORT_CONST, $permissiontowrite) . '</td>';
print '</tr>';
// A name and a phone number on a public page: off until asked
print '<tr class="oddeven">';
print '<td>' . $langs->trans('RiskOverviewPublicResponsible') . '</td>';
print '<td>' . $langs->trans('RiskOverviewPublicResponsibleHelp') . '</td>';
print '<td class="center">' . saturne_constant_onoff('DIGIRISKDOLIBARR_RISK_OVERVIEW_RESPONSIBLE', $permissiontowrite) . '</td>';
print '</tr>';
print '<tr class="oddeven">';
print '<td>' . $langs->trans('RiskOverviewPublicPin') . '</td>';
print '<td>' . $langs->trans('RiskOverviewPublicPinHelp') . '</td>';
print '<td class="center nowraponall">';
print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="setRiskOverviewPin">';
// Hidden as a password, the eye shows it to the one who has to hand it out; new-password keeps the
// browser from filling in the Dolibarr password it remembers
print '<input type="password" class="maxwidth100" id="riskOverviewPin" name="riskOverviewPin" value="' . dol_escape_htmltag(digiriskRiskOverviewPublicPin()) . '" inputmode="numeric" pattern="[0-9]{4,8}" maxlength="8" autocomplete="new-password"' . (saturne_check_admin_write_access() ? '' : ' disabled') . '>';
print showEyeForField('riskOverviewPinEye', 'riskOverviewPin') . ' ';
print '<input type="submit" class="button smallpaddingimp" value="' . $langs->trans('Save') . '"' . (saturne_check_admin_write_access() ? '' : ' disabled') . '>';
print '</form>';
print '</td>';
print '</tr>';
print '</table>';

$riskOverviewPublicUrl = digiriskRiskOverviewPublicUrl();
if (dol_strlen($riskOverviewPublicUrl)) {
    print '<div class="risk-overview-public-link">';
    print '<div class="risk-overview-public-link__qr">' . digiriskGetQrCodeImage($riskOverviewPublicUrl, $langs->transnoentities('RiskOverviewPublicLink')) . '</div>';
    print '<div>';
    print '<div><strong>' . $langs->trans('RiskOverviewPublicLink') . '</strong></div>';
    print '<div class="opacitymedium small">' . $langs->trans('RiskOverviewPublicLinkAdminHelp') . '</div>';
    if (digiriskRiskOverviewPublicPin() !== '') {
        print '<div class="opacitymedium small"><i class="fas fa-lock pictofixedwidth"></i>' . $langs->trans('RiskOverviewPublicLinkPinHelp') . '</div>';
    }
    print '<div class="risk-overview-public-link__url"><a href="' . dol_escape_htmltag($riskOverviewPublicUrl) . '" target="_blank" rel="noopener">' . dol_escape_htmltag($riskOverviewPublicUrl) . '</a> ' . showValueWithClipboardCPButton($riskOverviewPublicUrl, 0, 'none') . '</div>';
    print '<div class="margintoponly"><a class="button smallpaddingimp" href="' . $_SERVER['PHP_SELF'] . '?action=setNewRiskOverviewKey&token=' . newToken() . '">' . $langs->trans('RiskOverviewRenewPublicKey') . '</a></div>';
    print '</div>';
    print '</div>';
}

// Page end
print dol_get_fiche_end();
llxFooter();
$db->close();
