<?php
/* Copyright (C) 2026 EVARISK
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
 * \file    lib/digiriskdolibarr_features.lib.php
 * \ingroup digiriskdolibarr
 * \brief   Modules of Digirisk: the parts of the application each entity turns on or off (Digirisk > Modules).
 *
 *          The page, the menus, the tabs and the pages answering that their module is off come from Saturne, which reads
 *          the declaration below: see saturne/lib/feature.lib.php for the values of a module. The settings, the dashboard
 *          and the lists several modules share ask the functions at the end.
 */

/**
 * Modules of Digirisk, by key
 *
 * On top of the values Saturne reads:
 * - const:     the constants that hid the menus before the modules. Until the entity has its modules, see
 *              saturne_feature_chosen(), the menus it hid turn nothing off
 * - objects:   records and documents of the module. Their lines in the settings several modules share (events, document
 *              templates) are shown while one of the modules having them is on
 * - dashboard: blocks of the dashboard, the Load<name> of DigiriskDolibarrDashboard
 *
 * @return array<string, array<string, mixed>>
 */
function digiriskdolibarr_features(): array
{
    return [
        'riskassessment' => [
            'group'     => 'evaluation',
            'icon'      => 'fas fa-exclamation-triangle',
            'const'     => 'DIGIRISKDOLIBARR_RISKASSESSMENTDOCUMENT_MENU_HIDDEN',
            'pages'     => [
                'view/digiriskelement/digiriskelement_risk.php?risk_type=risk',
                'view/digiriskelement/digiriskelement_risk.php?risk_type=',
                'view/digiriskelement/risk_list.php?risk_type=risk',
                'view/digiriskelement/risk_list.php?risk_type=',
                'view/digiriskelement/digiriskelement_evaluator.php',
                'view/digiriskelement/digiriskelement_listingrisksdocument.php',
                'view/digiriskstandard/digiriskstandard_card.php?risk_type=risk',
                'view/digiriskstandard/digiriskstandard_risklibrary.php',
                'view/digiriskstandard/digiriskstandard_riskassessmentdocument.php',
                'view/digiriskstandard/digiriskstandard_auditreportdocument.php',
            ],
            'shared'    => ['admin/config/riskassessmentdocument.php'],
            'links'     => ['/categories/categorie_list.php?type=digiriskrisk'],
            'objects'   => ['risk', 'riskassessment', 'evaluator', 'riskassessmentdocument', 'auditreportdocument', 'listingrisksdocument', 'listingrisksaction', 'listingrisksphoto'],
            'dashboard' => ['RiskAssessmentDocument', 'Risk', 'Evaluator'],
            'setup'     => 'admin/config/riskassessmentdocument.php',
            'essential' => true,
        ],
        'actionplan' => [
            'group'     => 'evaluation',
            'icon'      => 'fas fa-tasks',
            'const'     => 'DIGIRISKDOLIBARR_ACTIONPLAN_MENU_HIDDEN',
            'requires'  => ['riskassessment'],
            'dolibarr'  => 'project',
            'pages'     => ['view/digiriskstandard/actionplan_list.php', 'admin/config/actionplan.php'],
            'objects'   => ['task'],
            'dashboard' => ['SaturneTask'],
            'setup'     => 'admin/config/actionplan.php',
            'essential' => true,
        ],
        'psychosocial' => [
            'group'    => 'evaluation',
            'icon'     => 'fas fa-brain',
            'const'    => 'DIGIRISKDOLIBARR_PSYCHOSOCIAL_MENU_HIDDEN',
            'requires' => ['riskassessment'],
            'pages'    => ['view/digiriskstandard/digiriskstandard_psychosocial.php', 'view/digiriskstandard/digiriskstandard_rpsquestionnaire.php'],
            'objects'  => ['rpsscope'],
            'setup'    => 'admin/config/riskassessmentdocument.php',
        ],
        'workstation' => [
            'group' => 'evaluation',
            'icon'  => 'fas fa-id-card',
            'const' => 'DIGIRISKDOLIBARR_WORKSTATION_MENU_HIDDEN',
            'pages' => [
                'view/digiriskelement/digiriskelement_jobsheet.php',
                'view/digiriskelement/digiriskelement_product.php',
                'view/digiriskstandard/digiriskstandard_exposuregroup.php',
                'view/product/',
                'admin/config/product.php',
            ],
            'setup' => 'admin/config/product.php',
        ],
        'riskenvironmental' => [
            'group'   => 'evaluation',
            'icon'    => 'fas fa-leaf',
            'const'   => 'DIGIRISKDOLIBARR_RISKENVIRONMENTAL_MENU_HIDDEN',
            'pages'   => [
                'view/digiriskelement/digiriskelement_risk.php?risk_type=riskenvironmental',
                'view/digiriskelement/risk_list.php?risk_type=riskenvironmental',
                'view/digiriskelement/digiriskelement_environment.php',
                'view/digiriskstandard/digiriskstandard_card.php?risk_type=riskenvironmental',
            ],
            'shared'  => ['admin/config/riskassessmentdocument.php'],
            'objects' => ['risk', 'riskassessment', 'task', 'listingrisksenvironmentaldocument', 'listingrisksenvironmentalaction'],
            'setup'   => 'admin/config/riskassessmentdocument.php',
        ],
        'digiai' => [
            'group'    => 'evaluation',
            'icon'     => 'fas fa-magic',
            'const'    => 'DIGIRISKDOLIBARR_DIGIAI_MENU_HIDDEN',
            'requires' => ['riskassessment'],
            'pages'    => ['view/digiriskelement/digiriskelement_digiai.php', 'admin/config/digiai.php'],
            'setup'    => 'admin/config/digiai.php',
            'setupKey' => 'DIGIRISKDOLIBARR_CHATGPT_API_KEY',
        ],
        'preventionplan' => [
            'group'     => 'work',
            'icon'      => 'fas fa-file-signature',
            'const'     => 'DIGIRISKDOLIBARR_PREVENTIONPLAN_MENU_HIDDEN',
            'pages'     => ['view/preventionplan/', 'view/frontend/pwa_preventionplan_list.php', 'admin/config/preventionplan.php'],
            'links'     => ['/categories/categorie_list.php?type=digiriskpreventionplan'],
            'objects'   => ['preventionplan', 'preventionplanline', 'preventionplandocument'],
            'dashboard' => ['PreventionPlan'],
            'setup'     => 'admin/config/preventionplan.php',
        ],
        'firepermit' => [
            'group'     => 'work',
            'icon'      => 'fas fa-fire-alt',
            'const'     => 'DIGIRISKDOLIBARR_FIREPERMIT_MENU_HIDDEN',
            'pages'     => ['view/firepermit/', 'view/frontend/pwa_firepermit_list.php', 'view/frontend/pwa_firepermit_rounds.php', 'admin/config/firepermit.php'],
            'links'     => ['/categories/categorie_list.php?type=digiriskfirepermit'],
            'objects'   => ['firepermit', 'firepermitline', 'firepermitdocument'],
            'dashboard' => ['FirePermit'],
            'setup'     => 'admin/config/firepermit.php',
        ],
        'pwa' => [
            'group'  => 'work',
            'icon'   => 'fas fa-mobile-alt',
            'const'  => 'DIGIRISKDOLIBARR_PWA_MENU_HIDDEN',
            'pages'  => ['view/frontend/'],
            'shared' => ['/custom/saturne/admin/pwa.php?module_name=DigiriskDolibarr'],
        ],
        'safetytalk' => [
            'group'    => 'work',
            'icon'     => 'fas fa-comments',
            'const'    => 'DIGIRISKDOLIBARR_SAFETYTALK_MENU_HIDDEN',
            'requires' => ['pwa'],
            'dolibarr' => 'project',
            'pages'    => ['view/safetytalk/', 'view/frontend/pwa_safetytalk_list.php'],
        ],
        'accident' => [
            'group'     => 'followUp',
            'icon'      => 'fas fa-user-injured',
            'const'     => 'DIGIRISKDOLIBARR_ACCIDENT_MENU_HIDDEN',
            'pages'     => ['view/accident/', 'admin/config/accident.php'],
            'links'     => ['/categories/categorie_list.php?type=digiriskaccident'],
            'objects'   => ['accident', 'accidentworkstop', 'accidentlesion'],
            'dashboard' => ['Accident'],
            'setup'     => 'admin/config/accident.php',
        ],
        'accidentinvestigation' => [
            'group'    => 'followUp',
            'icon'     => 'fas fa-search',
            'const'    => 'DIGIRISKDOLIBARR_ACCIDENTINVESTIGATION_MENU_HIDDEN',
            'requires' => ['accident'],
            'pages'    => ['view/accidentinvestigation/'],
            'objects'  => ['accidentinvestigation', 'accidentinvestigationdocument'],
            'setup'    => 'admin/config/accident.php',
        ],
        'register' => [
            'group'     => 'followUp',
            'icon'      => 'fas fa-ticket-alt',
            'const'     => 'DIGIRISKDOLIBARR_REGISTER_MENU_HIDDEN',
            'dolibarr'  => 'ticket',
            'pages'     => [
                'view/ticket/',
                'view/digiriskelement/digiriskelement_register.php',
                'view/digiriskstandard/digiriskstandard_registerdocument.php',
                'admin/ticket/',
                'admin/config/ticket_kanban.php',
            ],
            'links'     => ['public/ticket/', '/ticket/list.php', '/categories/categorie_list.php?type=ticket'],
            'shared'    => ['/custom/saturne/admin/pwa.php?module_name=DigiriskDolibarr'],
            'objects'   => ['registerdocument', 'ticketdocument'],
            'dashboard' => ['TicketDashboard', 'TicketStatsDashboard'],
            'setup'     => 'admin/ticket/ticket.php',
        ],
        'legaldisplay' => [
            'group'   => 'information',
            'icon'    => 'fas fa-thumbtack',
            'const'   => 'DIGIRISKDOLIBARR_LEGALDISPLAY_MENU_HIDDEN',
            'objects' => ['legaldisplay', 'informationssharing'],
            'pages'   => ['view/digiriskstandard/digiriskstandard_legaldisplay.php', 'view/digiriskstandard/digiriskstandard_informationssharing.php'],
        ],
        'meteovigilance' => [
            'group'     => 'information',
            'icon'      => 'fas fa-cloud-sun-rain',
            'const'     => 'DIGIRISKDOLIBARR_METEOFRANCE_VIGILANCE_ENABLED',
            'optIn'     => true,
            'pages'     => ['admin/config/meteovigilance.php'],
            'dashboard' => ['MeteoVigilance'],
            'setup'     => 'admin/config/meteovigilance.php',
            'setupKey'  => 'DIGIRISKDOLIBARR_METEOFRANCE_VIGILANCE_API_KEY',
        ],
        'tools' => [
            'group' => 'information',
            'icon'  => 'fas fa-file-export',
            'const' => 'DIGIRISKDOLIBARR_TOOLS_MENU_HIDDEN',
            'pages' => ['view/digirisktools.php'],
        ],
    ];
}

/**
 * Groups of the Modules page, in their order
 *
 * @return array<string, string> Translation key of the title by group
 */
function digiriskdolibarr_feature_groups(): array
{
    return [
        'evaluation'  => 'DigiriskdolibarrFeatureGroupEvaluation',
        'work'        => 'DigiriskdolibarrFeatureGroupWork',
        'followUp'    => 'DigiriskdolibarrFeatureGroupFollowUp',
        'information' => 'DigiriskdolibarrFeatureGroupInformation',
    ];
}

/**
 * Records of each module in the current entity, telling the ones nobody uses. A module that holds none of its own is left
 * out: it is never called unused
 *
 * @return array<string, string[]> SQL of the queries counting them, from its FROM, by module
 */
function digiriskdolibarr_feature_usage_sources(): array
{
    global $conf;

    $entity  = (int) $conf->entity;
    $prefix  = MAIN_DB_PREFIX . 'digiriskdolibarr_';
    $project = getDolGlobalInt('DIGIRISKDOLIBARR_DU_PROJECT');

    $documents = 'FROM ' . MAIN_DB_PREFIX . "saturne_object_documents WHERE entity = $entity AND module_name = 'digiriskdolibarr' AND type IN ";

    return [
        'riskassessment'        => ["FROM {$prefix}risk WHERE entity = $entity AND status > 0 AND type = 'risk'"],
        'actionplan'            => ['FROM ' . MAIN_DB_PREFIX . "projet_task WHERE fk_projet = $project"],
        'psychosocial'          => ["FROM {$prefix}rpsscope WHERE entity = $entity", "FROM {$prefix}rpssession WHERE entity = $entity"],
        'workstation'           => ["FROM {$prefix}digiriskelement_product WHERE entity = $entity", "FROM {$prefix}exposuregroup WHERE entity = $entity", $documents . "('jobsheetdocument')"],
        'riskenvironmental'     => ["FROM {$prefix}risk WHERE entity = $entity AND status > 0 AND type = 'riskenvironmental'"],
        'preventionplan'        => ["FROM {$prefix}preventionplan WHERE entity = $entity AND status > 0"],
        'firepermit'            => ["FROM {$prefix}firepermit WHERE entity = $entity AND status > 0"],
        'safetytalk'            => ['FROM ' . MAIN_DB_PREFIX . 'projet_task AS t INNER JOIN ' . MAIN_DB_PREFIX . "projet_task_extrafields AS te ON te.fk_object = t.rowid WHERE t.entity = $entity AND te.digirisk_safetytalk_theme <> ''"],
        'accident'              => ["FROM {$prefix}accident WHERE entity = $entity AND status >= 0"],
        'accidentinvestigation' => ["FROM {$prefix}accident_investigation WHERE entity = $entity AND status >= 0"],
        'register'              => ['FROM ' . MAIN_DB_PREFIX . "ticket WHERE entity = $entity"],
        'legaldisplay'          => [$documents . "('legaldisplay', 'informationssharing')"],
    ];
}

/**
 * Load the engine of the modules, missing with a Saturne older than the one Digirisk needs
 *
 * The hooks of Digirisk run on every page of Dolibarr: with such a Saturne every module is shown, instead of a site that
 * is down, its page of the modules included. Activating Digirisk again then asks for the right Saturne.
 *
 * @return void
 */
function digiriskdolibarr_load_feature_engine(): void
{
    if (!function_exists('saturne_feature_enabled') && file_exists(dol_buildpath('/saturne/lib/feature.lib.php'))) {
        dol_include_once('/saturne/lib/feature.lib.php');
    }
}

/**
 * Tell whether a module is on: its own switch, the modules it requires and the Dolibarr module it relies on
 *
 * @param  string $key Module
 * @return bool        True as well for a key that is no module
 */
function digiriskdolibarr_feature_enabled(string $key): bool
{
    digiriskdolibarr_load_feature_engine();

    return !function_exists('saturne_feature_enabled') || saturne_feature_enabled('digiriskdolibarr', $key);
}

/**
 * Tell whether a link is shown: the modules its page belongs to are on. A link to anything else is always shown
 *
 * @param  string $url URL
 * @return bool
 */
function digiriskdolibarr_feature_url_visible(string $url): bool
{
    digiriskdolibarr_load_feature_engine();

    return !function_exists('saturne_feature_url_visible') || saturne_feature_url_visible($url, 'digiriskdolibarr');
}

/**
 * Tell whether the settings of a record or of a document are shown: one of the modules having it is on. What belongs to
 * no module is always shown
 *
 * @param  string $object Record or document, such as accidentinvestigation or legaldisplay
 * @return bool
 */
function digiriskdolibarr_feature_object_visible(string $object): bool
{
    digiriskdolibarr_load_feature_engine();

    return !function_exists('saturne_feature_object_visible') || saturne_feature_object_visible('digiriskdolibarr', $object);
}
