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
 * \file    lib/digiriskdolibarr_feature.lib.php
 * \ingroup digiriskdolibarr
 * \brief   Modules of Digirisk: the parts of the application each entity turns on or off (Digirisk > Modules).
 *
 *          A module is declared once, in digiriskdolibarr_features(), by the pages it owns. Everything that leads to
 *          these pages (menu entries, tabs, settings tabs, search box, mobile shortcuts) is hidden by comparing its URL
 *          to them, and the pages themselves answer that their module is off.
 */

/**
 * Modules of Digirisk, by key
 *
 * - group:     group of the Modules page, see digiriskdolibarr_feature_groups()
 * - icon:      Font Awesome icon
 * - const:     constant keeping the choice. It holds the hidden state, as the visibility of the menus did before: without
 *              it the module is on. No _ENV in its name, dol_eval() refuses the menu conditions holding it. Until the
 *              entity has its modules, see digiriskdolibarr_feature_chosen(), the menus it hid before turn nothing off
 * - optIn:     the constant holds the active state instead, the module is off without it
 * - requires:  modules this one can not work without
 * - dolibarr:  Dolibarr module it relies on
 * - pages:     pages of the module, from its root: a folder (ends with /), or a page with the parameters telling it apart
 * - shared:    pages used by several modules, shown while one of them is on
 * - links:     pages out of the module, or public: the links to them are hidden, the pages keep answering
 * - objects:   records and documents of the module, in lower case. Their lines in the settings several modules share
 *              (events, document templates) are shown while one of the modules having them is on
 * - dashboard: blocks of the dashboard, the Load<name> of DigiriskDolibarrDashboard
 * - setup:     its settings page
 * - setupKey:  constant it does nothing without
 * - essential: kept by the "Essentials" choice, the one an entity starts with, and never suggested as unused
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
                'admin/config/heatwave.php',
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
        'evaluation'  => 'FeatureGroupEvaluation',
        'work'        => 'FeatureGroupWork',
        'followUp'    => 'FeatureGroupFollowUp',
        'information' => 'FeatureGroupInformation',
    ];
}

/**
 * Translation key of the name of a module, its description has the same one followed by Description
 *
 * @param  string $key Module
 * @return string
 */
function digiriskdolibarr_feature_label_key(string $key): string
{
    return 'Feature' . ucfirst($key);
}

/**
 * Tell whether a module is on: its own switch, the modules it requires and the Dolibarr module it relies on
 *
 * @param  string $key Module
 * @return bool        True as well for a key that is no module
 */
function digiriskdolibarr_feature_enabled(string $key): bool
{
    $feature = digiriskdolibarr_features()[$key] ?? null;
    if ($feature === null) {
        return true;
    }

    // An option the entity turned on itself, as the weather alerts, keeps its state until then
    $chosen = !empty($feature['optIn']) || digiriskdolibarr_feature_chosen();
    if ($chosen && (getDolGlobalInt($feature['const']) > 0) !== !empty($feature['optIn'])) {
        return false;
    }
    if (!empty($feature['dolibarr']) && !isModEnabled($feature['dolibarr'])) {
        return false;
    }
    foreach ($feature['requires'] ?? [] as $requiredKey) {
        if (!digiriskdolibarr_feature_enabled($requiredKey)) {
            return false;
        }
    }

    return true;
}

/**
 * Turn a module on or off in the current entity
 *
 * Turned on, it takes along the modules it requires. Turned off, the ones requiring it keep their own choice: they go
 * off with it and come back with it.
 *
 * @param  string $key   Module
 * @param  bool   $state True to turn it on
 * @return int           Negative on error, positive on success
 */
function digiriskdolibarr_feature_set(string $key, bool $state): int
{
    global $conf, $db;

    $feature = digiriskdolibarr_features()[$key] ?? null;
    if ($feature === null) {
        return -1;
    }

    require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';

    // Chosen before the activation following the update: the others are turned on first, as that activation does
    if (!digiriskdolibarr_feature_chosen() && digiriskdolibarr_feature_choose(false) < 0) {
        return -1;
    }

    if ($state) {
        foreach ($feature['requires'] ?? [] as $requiredKey) {
            if (digiriskdolibarr_feature_set($requiredKey, true) < 0) {
                return -1;
            }
        }
    }

    $value = $state === !empty($feature['optIn']) ? 1 : 0;

    return dolibarr_set_const($db, $feature['const'], (string) $value, 'integer', 0, '', $conf->entity);
}

/**
 * Tell whether the entity has its modules: given at its first activation, or at the one following the update bringing
 * them
 *
 * @return bool
 */
function digiriskdolibarr_feature_chosen(): bool
{
    return getDolGlobalInt('DIGIRISKDOLIBARR_FEATURES_CHOSEN') > 0;
}

/**
 * Give the entity its modules, once: "Essentials" for a new entity, everything for one having Digirisk before them,
 * whatever menus it hid. It turns off what it does not use in the list of the modules. The options it turns on itself,
 * as the weather alerts, keep their state there
 *
 * @param  bool $essentials True for a new entity
 * @return int              Negative on error, positive on success
 */
function digiriskdolibarr_feature_choose(bool $essentials): int
{
    global $conf, $db;

    require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';

    foreach (digiriskdolibarr_features() as $feature) {
        if (!$essentials && !empty($feature['optIn'])) {
            continue;
        }

        $state = !$essentials || !empty($feature['essential']);
        $value = $state === !empty($feature['optIn']) ? 1 : 0;
        if (dolibarr_set_const($db, $feature['const'], (string) $value, 'integer', 0, '', $conf->entity) < 0) {
            return -1;
        }
    }

    return dolibarr_set_const($db, 'DIGIRISKDOLIBARR_FEATURES_CHOSEN', '1', 'integer', 0, '', $conf->entity);
}

/**
 * Split a URL into what the pages of the modules are compared to
 *
 * @param  string $url URL, or path given to dol_buildpath()
 * @return array{path: string, params: array<string, string>} Path from the root of Digirisk, or from the one of Dolibarr,
 *                                                            then starting with /
 */
function digiriskdolibarr_feature_split_url(string $url): array
{
    $parts  = parse_url(html_entity_decode($url));
    $path   = is_array($parts) ? ($parts['path'] ?? '') : '';
    $params = [];
    if (!empty($parts['query'])) {
        parse_str($parts['query'], $params);
    }

    $digiriskPosition = strrpos('/' . ltrim($path, '/'), '/digiriskdolibarr/');
    if ($digiriskPosition !== false) {
        $path = substr('/' . ltrim($path, '/'), $digiriskPosition + strlen('/digiriskdolibarr/'));
    } elseif (strpos($path, DOL_URL_ROOT . '/') === 0) {
        $path = substr($path, strlen(DOL_URL_ROOT));
    }

    return ['path' => $path, 'params' => array_filter($params, 'is_scalar')];
}

/**
 * Tell whether a URL is a page of a module
 *
 * @param  string                                              $page Page, as declared in digiriskdolibarr_features()
 * @param  array{path: string, params: array<string, string>} $url  URL, from digiriskdolibarr_feature_split_url()
 * @return bool
 */
function digiriskdolibarr_feature_page_matches(string $page, array $url): bool
{
    list($pagePath, $pageQuery) = array_pad(explode('?', $page, 2), 2, '');

    if (substr($pagePath, -1) === '/') {
        return strpos($url['path'], $pagePath) === 0;
    }
    if ($url['path'] !== $pagePath) {
        return false;
    }

    parse_str($pageQuery, $pageParams);
    foreach ($pageParams as $name => $value) {
        if ((string) ($url['params'][$name] ?? '') !== $value) {
            return false;
        }
    }

    return true;
}

/**
 * Modules a URL belongs to
 *
 * @param  array{path: string, params: array<string, string>} $url URL, from digiriskdolibarr_feature_split_url()
 * @return array{pages: string[], links: string[], shared: string[]}  Keys of the modules, by kind of page
 */
function digiriskdolibarr_feature_owners(array $url): array
{
    $owners = ['pages' => [], 'links' => [], 'shared' => []];
    foreach (digiriskdolibarr_features() as $key => $feature) {
        foreach (array_keys($owners) as $kind) {
            foreach ($feature[$kind] ?? [] as $page) {
                if (digiriskdolibarr_feature_page_matches($page, $url)) {
                    $owners[$kind][] = $key;
                    break;
                }
            }
        }
    }

    return $owners;
}

/**
 * Tell whether a link is shown: the modules its page belongs to are on. A link to anything else is always shown
 *
 * @param  string $url URL
 * @return bool
 */
function digiriskdolibarr_feature_url_visible(string $url): bool
{
    $owners = digiriskdolibarr_feature_owners(digiriskdolibarr_feature_split_url($url));

    foreach (array_merge($owners['pages'], $owners['links']) as $key) {
        if (!digiriskdolibarr_feature_enabled($key)) {
            return false;
        }
    }

    return empty($owners['shared']) || !empty(array_filter($owners['shared'], 'digiriskdolibarr_feature_enabled'));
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
    $owners = array_keys(array_filter(digiriskdolibarr_features(), function ($feature) use ($object) {
        return in_array(strtolower($object), $feature['objects'] ?? [], true);
    }));

    return empty($owners) || !empty(array_filter($owners, 'digiriskdolibarr_feature_enabled'));
}

/**
 * Conditions to add to a menu entry of the module descriptor, for it to follow the modules its page belongs to
 *
 * Written in the menu table when Digirisk is activated, then read at each page: the switches act at once.
 *
 * @param  string $url     URL of the entry
 * @param  string $enabled Condition the entry already has
 * @return string          Conditions starting with &&, empty when the page belongs to no module
 */
function digiriskdolibarr_feature_menu_condition(string $url, string $enabled): string
{
    $features = digiriskdolibarr_features();
    $owners   = digiriskdolibarr_feature_owners(digiriskdolibarr_feature_split_url($url));
    $keys     = array_merge($owners['pages'], $owners['links']);

    // The list grows with the modules required, themselves looked at in turn
    for ($i = 0; $i < count($keys); $i++) {
        $keys = array_merge($keys, array_diff($features[$keys[$i]]['requires'] ?? [], $keys));
    }

    $condition = '';
    foreach (array_unique($keys) as $key) {
        $const = $features[$key]['const'];
        if (strpos($enabled, $const) === false) {
            $condition .= ' && ' . (empty($features[$key]['optIn']) ? '!' : '') . 'getDolGlobalInt(\'' . $const . '\')';
        }
    }

    return $condition;
}

/**
 * Number of records each module holds in the current entity
 *
 * @return array<string, int|null> Null for a module that holds none of its own
 */
function digiriskdolibarr_feature_usage(): array
{
    global $conf, $db;

    $entity  = (int) $conf->entity;
    $prefix  = MAIN_DB_PREFIX . 'digiriskdolibarr_';
    $project = getDolGlobalInt('DIGIRISKDOLIBARR_DU_PROJECT');

    $documents = ' FROM ' . MAIN_DB_PREFIX . "saturne_object_documents WHERE entity = $entity AND module_name = 'digiriskdolibarr' AND type IN ";

    $sources = [
        'riskassessment'        => [" FROM {$prefix}risk WHERE entity = $entity AND status > 0 AND type = 'risk'"],
        'actionplan'            => [' FROM ' . MAIN_DB_PREFIX . "projet_task WHERE fk_projet = $project"],
        'psychosocial'          => [" FROM {$prefix}rpsscope WHERE entity = $entity", " FROM {$prefix}rpssession WHERE entity = $entity"],
        'workstation'           => [" FROM {$prefix}digiriskelement_product WHERE entity = $entity", " FROM {$prefix}exposuregroup WHERE entity = $entity", $documents . "('jobsheetdocument')"],
        'riskenvironmental'     => [" FROM {$prefix}risk WHERE entity = $entity AND status > 0 AND type = 'riskenvironmental'"],
        'preventionplan'        => [" FROM {$prefix}preventionplan WHERE entity = $entity AND status > 0"],
        'firepermit'            => [" FROM {$prefix}firepermit WHERE entity = $entity AND status > 0"],
        'safetytalk'            => [' FROM ' . MAIN_DB_PREFIX . 'projet_task AS t INNER JOIN ' . MAIN_DB_PREFIX . "projet_task_extrafields AS te ON te.fk_object = t.rowid WHERE t.entity = $entity AND te.digirisk_safetytalk_theme <> ''"],
        'accident'              => [" FROM {$prefix}accident WHERE entity = $entity AND status >= 0"],
        'accidentinvestigation' => [" FROM {$prefix}accident_investigation WHERE entity = $entity AND status >= 0"],
        'register'              => [' FROM ' . MAIN_DB_PREFIX . "ticket WHERE entity = $entity"],
        'legaldisplay'          => [$documents . "('legaldisplay', 'informationssharing')"],
    ];

    $usage = array_fill_keys(array_keys(digiriskdolibarr_features()), null);
    foreach ($sources as $key => $queries) {
        foreach ($queries as $query) {
            $resql = $db->query('SELECT COUNT(*) AS nb' . $query);
            if (!$resql) {
                // A count that fails is no reason to call the module unused
                dol_syslog(__FUNCTION__ . ' ' . $key . ': ' . $db->lasterror(), LOG_WARNING);
                $usage[$key] = null;
                break;
            }
            $usage[$key] = (int) $usage[$key] + (int) $db->fetch_object($resql)->nb;
            $db->free($resql);
        }
    }

    return $usage;
}

/**
 * State of each module with the "Essentials" choice, the one an entity starts with
 *
 * @return array<string, bool> States, by key
 */
function digiriskdolibarr_feature_essential_states(): array
{
    return array_map(function ($feature) {
        return !empty($feature['essential']);
    }, digiriskdolibarr_features());
}

/**
 * Modules on that nobody uses: no record, or the key they need never filled. The ones a used module requires are kept
 *
 * @param  array<string, int|null> $usage Records by module, from digiriskdolibarr_feature_usage()
 * @return string[]                       Keys of the modules
 */
function digiriskdolibarr_feature_unused(array $usage): array
{
    $features = digiriskdolibarr_features();

    $unused = [];
    foreach ($features as $key => $feature) {
        $hasMissingKey = !empty($feature['setupKey']) && getDolGlobalString($feature['setupKey']) === '';
        if (empty($feature['essential']) && digiriskdolibarr_feature_enabled($key) && ($usage[$key] === 0 || $hasMissingKey)) {
            $unused[$key] = $key;
        }
    }

    foreach ($features as $key => $feature) {
        if (!isset($unused[$key]) && digiriskdolibarr_feature_enabled($key)) {
            $unused = array_diff_key($unused, array_flip($feature['requires'] ?? []));
        }
    }

    return array_values($unused);
}

/**
 * Show that the module of the page is off, in place of the page, and stop there
 *
 * Called by digiriskdolibarr.main.inc.php once Dolibarr is loaded, before the page runs any of its actions. The public
 * pages never get there: the links and QR codes already handed out keep working.
 *
 * @return void
 */
function digiriskdolibarr_feature_guard(): void
{
    global $langs, $user;

    if (defined('NOLOGIN') || empty($user->id) || strpos($_SERVER['PHP_SELF'], '/digiriskdolibarr/') === false) {
        return;
    }

    // Only risk_type tells two pages of Digirisk apart, sent by the links as well as by the forms
    $url  = $_SERVER['PHP_SELF'] . '?risk_type=' . urlencode(GETPOST('risk_type', 'aZ09'));
    if (digiriskdolibarr_feature_url_visible($url)) {
        return;
    }

    saturne_load_langs(['admin']);

    $owners     = digiriskdolibarr_feature_owners(digiriskdolibarr_feature_split_url($url));
    $featureKey = current(array_filter(array_merge($owners['pages'], $owners['shared']), function ($key) {
        return !digiriskdolibarr_feature_enabled($key);
    }));

    $feature          = digiriskdolibarr_features()[$featureKey];
    $featureLabel     = $langs->transnoentities(digiriskdolibarr_feature_label_key($featureKey));
    $missingDolibarr  = !empty($feature['dolibarr']) && !isModEnabled($feature['dolibarr']);
    $permissionToRead = $user->hasRight('digiriskdolibarr', 'adminpage', 'read');
    $canEnable        = saturne_check_admin_write_access('digiriskdolibarr') && !$missingDolibarr;
    $modulesUrl       = dol_buildpath('/digiriskdolibarr/admin/modules.php', 1);
    $backToPage       = $_SERVER['REQUEST_METHOD'] === 'GET' ? $_SERVER['REQUEST_URI'] : '';

    http_response_code(403);
    saturne_header(0, '', $featureLabel, 'FR:Module_Digirisk');
    require __DIR__ . '/../core/tpl/feature/feature_disabled_view.tpl.php';
    llxFooter();
    exit;
}
