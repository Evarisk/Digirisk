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
 * \file    class/actions_digiriskdolibarr.class.php
 * \ingroup digiriskdolibarr
 * \brief   DigiriskDolibarr hook overload.
 */

/**
 * Class ActionsDigiriskdolibarr
 */
class ActionsDigiriskdolibarr
{
	/**
	 * @var array<string, string> Objects of the module carrying tags: element of the object by type of tag, see constructCategory()
	 */
	private const TAGGED_ELEMENTS = [
		'digiriskaccident'       => 'accident',
		'digiriskpreventionplan' => 'preventionplan',
		'digiriskfirepermit'     => 'firepermit',
		'digiriskrisk'           => 'risk',
	];

    /**
     * Where Saturne starts adding the third party and the project to the banner of a ticket, see formDolBanner()
     */
    private const TICKET_BANNER_MARKER = '<!-- digirisk-ticket-banner -->';

	/**
	 * @var DoliDB Database handler.
	 */
	public $db;

	/**
	 * @var string Error string
	 */
	public $error;

	/**
	 * @var string[] Array of error strings
	 */
	public $errors = array();

	/**
	 * @var array Hook results. Propagated to $hookmanager->resArray for later reuse
	 */
	public $results = array();

	/**
	 * @var string|null String displayed by executeHook() immediately after return
	 */
	public ?string $resprints;

	/**
	 * @var int Level of the output buffer holding the ticket list back while its Excel export is built, 0 without export
	 */
	protected int $ticketXlsxExportBufferLevel = 0;

	/**
	 * @var array<int, array{ref: string, subject: string}> Open tickets of the page of the list of the registers, whose
	 *                                                       state opens the quick close modal
	 */
	protected array $ticketQuickCloseRows = [];

	/**
	 * Constructor
	 *
	 *  @param		DoliDB		$db      Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

    /**
     * Overloading the constructCategory function : replacing the parent's function with the one below
     *
     * @param   array           $parameters     Hook metadatas (context, etc...)
     * @param   CommonObject    $object         The object to process (an invoice if you are in invoice module, a propale in propale's module, etc...)
     * @return  int                             0 < on error, 0 on success, 1 to replace standard code
     */
    public function constructCategory($parameters, &$object)
    {
        $error = 0; // Error counter

        if (strpos($parameters['context'], 'category') !== false) {
            // cat_table / cat_fk : link tables of the sql folder (llx_categorie_risk.fk_risk...), without them
            // Categorie reads llx_categorie_digiriskrisk.fk_digiriskrisk, which does not exist
            $this->results = [
                'digiriskaccident' => [
                    'id'        => 436302001,
                    'code'      => 'digiriskaccident',
                    'cat_table' => 'accident',
                    'cat_fk'    => 'accident',
                    'obj_class' => 'Accident',
                    'obj_table' => 'digiriskdolibarr_accident',
                    'label'     => 'Accident',
                ],
                'digiriskpreventionplan' => [
                    'id'        => 436302002,
                    'code'      => 'digiriskpreventionplan',
                    'cat_table' => 'preventionplan',
                    'cat_fk'    => 'preventionplan',
                    'obj_class' => 'PreventionPlan',
                    'obj_table' => 'digiriskdolibarr_preventionplan',
                    'label'     => 'PreventionPlan',
                ],
                'digiriskfirepermit' => [
                    'id'        => 436302003,
                    'code'      => 'digiriskfirepermit',
                    'cat_table' => 'firepermit',
                    'cat_fk'    => 'firepermit',
                    'obj_class' => 'FirePermit',
                    'obj_table' => 'digiriskdolibarr_firepermit',
                    'label'     => 'FirePermit',
                ],
                'digiriskrisk' => [
                    'id'        => 436302004,
                    'code'      => 'digiriskrisk',
                    'cat_table' => 'risk',
                    'cat_fk'    => 'risk',
                    'obj_class' => 'Risk',
                    'obj_table' => 'digiriskdolibarr_risk',
                    'label'     => 'Risk',
                ],
            ];
            
            return 0; // 0 means array_merge_recursive with existing results
        }

        return $error;
    }

    /**
     * Overloading the addMoreCategoriesList function : list the objects of the module carrying the tag on its card
     *
     * @param  array $parameters Hook metadata (context, type of the tag, etc...)
     * @return int               0 to let the other modules print their own list
     * @throws Exception
     */
    public function addMoreCategoriesList(array $parameters): int
    {
        $taggedElement = self::TAGGED_ELEMENTS[$parameters['type'] ?? ''] ?? '';
        if ($taggedElement !== '') {
            require_once dol_buildpath('/saturne/lib/object.lib.php');

            // A risk is created from its GP/UT
            print saturne_show_object_list_in_category('digiriskdolibarr', $taggedElement, $taggedElement !== 'risk');
        }

        return 0;
    }

    /**
     * Overwrites properties for getElementProperties
     *
     * @param array $parameters
     * @param Object $object
     * @param string $action
     * @param HookManager $hookmanager
     * @return int
     */
    public function getElementProperties($parameters, &$object, &$action, $hookmanager)
    {
        if (in_array('elementproperties', explode(':', $parameters['context']))) {
            $elementType = $parameters['elementType'];
            
            // categories/index.php includes DOL_DOCUMENT_ROOT . '/' . classpath, other readers use dol_include_once(): class directory
            // relative to DOL_DOCUMENT_ROOT (custom/digiriskdolibarr/class on a standard install), bare module path outside the main document root
            $classDir  = dirname(dol_buildpath('/digiriskdolibarr/class/accident.class.php', 0));
            $classPath = strpos($classDir, DOL_DOCUMENT_ROOT . '/') === 0 ? substr($classDir, strlen(DOL_DOCUMENT_ROOT) + 1) : 'digiriskdolibarr/class';

            $map = [
                'digiriskaccident' => ['classfile' => 'accident', 'classname' => 'Accident', 'classpath' => $classPath],
                'digiriskpreventionplan' => ['classfile' => 'preventionplan', 'classname' => 'PreventionPlan', 'classpath' => $classPath],
                'digiriskfirepermit' => ['classfile' => 'firepermit', 'classname' => 'FirePermit', 'classpath' => $classPath],
                'digiriskrisk' => ['classfile' => 'risk', 'classname' => 'Risk', 'classpath' => $classPath . '/riskanalysis']
            ];

            if (isset($map[$elementType])) {
                $this->results = array(
                    'module' => 'digiriskdolibarr',
                    'classfile' => $map[$elementType]['classfile'],
                    'classname' => $map[$elementType]['classname'],
                    'classpath' => $map[$elementType]['classpath'],
                    'element' => $elementType,
                    'subelement' => $elementType,
                    'table_element' => 'digiriskdolibarr_' . $map[$elementType]['classfile']
                );
                return 1; // Return 1 to replace standard code entirely
            }
        }
        return 0;
    }

    /**
     * Overloading the saturneIndex hook: print a weather vigilance banner on the Digirisk dashboard.
     *
     * @param  array        $parameters Hook metadata (context, etc...)
     * @param  CommonObject $object     Current object
     * @return int                      0 to let Dolibarr continue
     */
    public function saturneIndex($parameters, &$object)
    {
        if (strpos($parameters['context'], 'digiriskdolibarrindex') === false) {
            return 0;
        }

        // Feature disabled in the module configuration (off by default): no banner.
        if (!getDolGlobalInt('DIGIRISKDOLIBARR_METEOFRANCE_VIGILANCE_ENABLED')) {
            return 0;
        }

        require_once __DIR__ . '/meteovigilance.class.php';

        $meteoVigilance = new MeteoVigilance($this->db);
        $vigilance      = $meteoVigilance->fetchVigilance();
        if (is_array($vigilance) && (int) $vigilance['level'] >= 3) {
            global $langs;
            $departmentCode = $meteoVigilance->getDepartmentCode();
            ob_start();
            require __DIR__ . '/../core/tpl/meteovigilance/banner.tpl.php';
            $this->resprints = ob_get_clean();
        }

        return 0;
    }

    /**
     * Overloading the addHtmlHeader function : replacing the parent's function with the one below
     *
     * @param  array $parameters Hook metadata (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function addHtmlHeader(array $parameters): int
    {
        // saturne_asset_full_url() for the assets printed below: without a version, the browser keeps serving the previous release
        dol_include_once('/saturne/lib/asset.lib.php');

        // La modale du suivi de temps s'appuie sur la librairie Saturne, absente des pages natives
        if (preg_match('/ticketcard|projecttasktime/', $parameters['context'])) {
            $resourcesRequired = [
                'css' => '/saturne/css/saturne.min.css',
                'js'  => '/saturne/js/saturne.min.js'
            ];

            $out  = '<!-- Includes CSS added by module saturne -->';
            $out .= '<link rel="stylesheet" type="text/css" href="' . saturne_asset_full_url($resourcesRequired['css']) . '">';
            $out .= '<!-- Includes JS added by module saturne -->';
            $out .= '<script src="' . saturne_asset_full_url($resourcesRequired['js']) . '"></script>';

            $this->resprints = $out;
        }

        // The schedules tab Digirisk adds on the third parties is the Saturne view opened for the
        // "societe" module: it only loads the stylesheet of that module, which does not exist
        if (strpos($_SERVER['PHP_SELF'], '/saturne/view/saturne_schedules.php') !== false && GETPOST('module_name', 'alpha') === 'societe') {
            $this->resprints .= '<link rel="stylesheet" type="text/css" href="' . saturne_asset_full_url('/digiriskdolibarr/css/digiriskdolibarr.min.css') . '">';
        }

        // The tabs other modules add on the Digirisk objects (DoliLetter spread, DigiQuali controls and surveys)
        // are pages of those modules: they only load their own stylesheet, so the Digirisk theme is missing on
        // the menu, banner and tabs of the object
        if (strpos($_SERVER['PHP_SELF'], '/digiriskdolibarr/') === false && strpos(GETPOST('fromtype', 'alpha'), 'digiriskdolibarr_') === 0) {
            $this->resprints .= '<link rel="stylesheet" type="text/css" href="' . saturne_asset_full_url('/digiriskdolibarr/css/digiriskdolibarr.min.css') . '">';
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the llxHeader function : replacing the parent's function with the one below
     *
     * The other tabs of the Digirisk ticket and task cards are the native pages of the object (contacts, notes, files,
     * agenda, time spent) or pages of other modules: browsed from the Digirisk menu, they keep the look of the card.
     * Its modern theme is scoped to the saturne-theme class saturne_header() puts on the body, which llxHeader() alone
     * does not. So are the native pages the Digirisk menu opens, its left menu beside them: the tags, the project of the
     * environmental action plan and the company setup, with their tabs. And so are the pages of the Ticket menu while the
     * tickets are browsed with the Digirisk card (#6184).
     *
     * The tabs other modules add on the risk assessment document and on the GP/UT open their main area after the GP/UT
     * tree, as the Digirisk tabs of the same object do (#5970).
     *
     * @param  array $parameters Hook metadata (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function llxHeader(array $parameters): int
    {
        global $conf, $langs, $user;

        if ($this->isDigiriskTreeTab() && empty($parameters['replacemainareaby'])) {
            dol_include_once('/saturne/lib/asset.lib.php');
            require_once __DIR__ . '/../lib/digiriskdolibarr_function.lib.php';

            // The tree loads its branches and saves its drag and drop on the page itself: answered here, before any output
            digirisk_organization_actions();

            $langs->load('digiriskdolibarr@digiriskdolibarr');

            // Layout of the tree beside the main area (css/scss/page/_page-ut-gp-list.scss) and its behaviour
            // (js/modules/navigation.js); the stylesheet of Digirisk comes from addHtmlHeader(). These tabs are lists:
            // a wide one (DigiQuali controls) scrolls in the main area, as the Digirisk lists do, instead of stretching the page
            $parameters['morecssonbody'] = trim('digirisk-ut-gp-page digirisk-horizontal-scroll ' . $parameters['morecssonbody']);
            $treeJs                      = array_map('saturne_htmlhead_asset_url', ['/digiriskdolibarr/js/digiriskdolibarr.min.js']);
            $parameters['arrayofjs']     = array_values(array_unique(array_merge(is_array($parameters['arrayofjs']) ? $parameters['arrayofjs'] : [], $treeJs)));

            // llxHeader() prints it in place of main_area(): the nesting of digirisk_header(), which opens the main area of
            // llxHeader(), then the tree and the main area of the page beside it, the one its layout rules expect
            ob_start();
            main_area($parameters['title']);
            digirisk_navigation_panel();
            main_area($parameters['title']);
            $parameters['replacemainareaby'] = ob_get_clean();

            return 0;
        }

        $isTicketList   = $this->isDigiriskTicketList($parameters['context']);
        $isCategoryPage = $this->isDigiriskCategoryPage();
        $isCompanySetup = $this->isDigiriskCompanySetupTab();
        $isTicketPage   = $this->isDigiriskTicketPage($parameters['context']);
        if (!$isTicketList && !$isCategoryPage && !$isCompanySetup && !$isTicketPage && !$this->isDigiriskTicketTab($parameters['context']) && !$this->isDigiriskTaskTab($parameters['context']) && !$this->isDigiriskProjectTab($parameters['context'])) {
            return 0;
        }

        dol_include_once('/saturne/lib/asset.lib.php');

        // The entries are references to the llxHeader() locals, so the assignments reach the body tag and top_htmlhead()
        if (!preg_match('/(^|\s)saturne-theme(\s|$)/', (string) $parameters['morecssonbody'])) {
            $parameters['morecssonbody'] = trim('saturne-theme ' . $parameters['morecssonbody']);
        }
        if ($isTicketList) {
            // The list of the registers has many columns and keeps the left menu (#5980): #id-right is a table-cell, so
            // the list would stretch the whole page. digirisk-horizontal-scroll (css/scss/page/_page-ut-gp-list.scss)
            // hands #id-right what the left menu leaves, be it displayed, minimized or hidden, and the list scrolls in
            // its own box
            $parameters['morecssonbody'] .= ' digirisk-ticket-list digirisk-horizontal-scroll';

            // The state of an open ticket opens the quick close modal printed by printCommonFooter()
            if ($user->hasRight('ticket', 'write')) {
                $quickCloseJs            = array_map('saturne_htmlhead_asset_url', ['/saturne/js/saturne.min.js', '/digiriskdolibarr/js/digiriskdolibarr.min.js']);
                $parameters['arrayofjs'] = array_values(array_unique(array_merge(is_array($parameters['arrayofjs']) ? $parameters['arrayofjs'] : [], $quickCloseJs)));
            }
        } elseif ($isCategoryPage || $isCompanySetup) {
            // The tag pages and the company setup only need the theme: their lists are narrow and the core already
            // bounds them (bodyforlist)
        } elseif ($isTicketPage) {
            // The boxes of the ticket area and the form of a new ticket are wider than what the left menu leaves
            $parameters['morecssonbody'] .= ' digirisk-ticket-page digirisk-horizontal-scroll';
        } elseif (GETPOST('fromtype', 'alpha') === '') {
            // The lists of the native pages, as the time spent of a task, are wider than the screen: #id-right is a
            // table-cell, so their own overflow-x never scrolls and the whole page stretches instead.
            // digirisk-horizontal-scroll bounds it as on the list of the registers, digirisk-object-tab fits the height
            // of the list that scrolls (css/scss/page/_page-object-tabs.scss). Not classforhorizontalscrolloftabs: it
            // floats the left menu, whose background then stops at its last entry on a long page. The pages of the
            // other modules (fromtype) handle their own lists.
            $parameters['morecssonbody'] .= ' digirisk-object-tab digirisk-horizontal-scroll';
        }
        // The tabs of the other modules carry the banner of the Digirisk card (formDolBanner()), whose third party and
        // project are edited in place
        if ($this->isDigiriskTicketModuleTab()) {
            $bannerJs                = array_map('saturne_htmlhead_asset_url', ['/saturne/js/saturne.min.js', '/digiriskdolibarr/js/digiriskdolibarr.min.js']);
            $parameters['arrayofjs'] = array_values(array_unique(array_merge(is_array($parameters['arrayofjs']) ? $parameters['arrayofjs'] : [], $bannerJs)));
        }
        $themeCss                 = array_map('saturne_htmlhead_asset_url', ['/saturne/css/saturne.min.css', '/digiriskdolibarr/css/digiriskdolibarr.min.css']);
        $parameters['arrayofcss'] = array_values(array_unique(array_merge(is_array($parameters['arrayofcss']) ? $parameters['arrayofcss'] : [], $themeCss)));

        return 0;
    }

    /**
     * Tell whether the current page is a tab another module adds on the risk assessment document or on a GP/UT
     * (DoliLetter spread, DigiQuali controls and surveys): the Digirisk tabs of these objects show the GP/UT tree.
     * The other Digirisk objects (accident, prevention plan...) show none on their own tabs either.
     *
     * @return bool
     */
    private function isDigiriskTreeTab(): bool
    {
        global $conf, $user;

        // Without the left menu (PWA mode of the spread, popup), the page has no room for the tree
        if (!empty($conf->dol_hide_leftmenu) || GETPOST('dol_openinpopup', 'aZ09') || strpos($_SERVER['PHP_SELF'], '/digiriskdolibarr/') !== false) {
            return false;
        }

        return in_array(GETPOST('fromtype', 'alpha'), ['digiriskdolibarr_digiriskstandard', 'digiriskdolibarr_digiriskelement'], true) && $user->hasRight('digiriskdolibarr', 'digiriskelement', 'read');
    }

    /**
     * Tell whether the current page is the native list of the tickets browsed from the Digirisk menu (list of the registers),
     * from the Digirisk entries of the Ticket menu and the ticket dashboard (leftmenu digiriskticketlist, kept in session
     * by the menu manager while the list is sorted, filtered or paged), or from anywhere else while the tickets are browsed
     * with the Digirisk card. The tickets of a third party or of a project are a tab of that object: the hook contexts of
     * the page are then others
     *
     * @param  string $context Hook contexts of the page
     * @return bool
     */
    private function isDigiriskTicketList(string $context): bool
    {
        if (!preg_match('/\/ticket\/list\.php$/', $_SERVER['PHP_SELF']) || !preg_match('/\bticketlist\b/', $context)) {
            return false;
        }

        require_once __DIR__ . '/../lib/digiriskdolibarr_ticket_card.lib.php';

        $mainMenu         = $_SESSION['mainmenu'] ?? '';
        $fromDigiriskMenu = $mainMenu === 'digiriskdolibarr' || ($mainMenu === 'ticket' && ($_SESSION['leftmenu'] ?? '') === 'digiriskticketlist');

        return $fromDigiriskMenu || digiriskdolibarr_ticket_card_in_use();
    }

    /**
     * Tell whether the current page is another page of the Ticket menu, while the tickets are browsed with the Digirisk
     * card: the ticket area, the creation of a ticket (and the answer of the native card to a form, which is not
     * redirected to the Digirisk one), the statistics, and the knowledge base the core files in the same menu
     *
     * @param  string $context Hook contexts of the page
     * @return bool
     */
    private function isDigiriskTicketPage(string $context): bool
    {
        require_once __DIR__ . '/../lib/digiriskdolibarr_ticket_card.lib.php';

        if (!digiriskdolibarr_ticket_card_in_use()) {
            return false;
        }
        if (preg_match('/\/knowledgemanagement\/[a-z_]+\.php$/', $_SERVER['PHP_SELF'])) {
            return ($_SESSION['mainmenu'] ?? '') === 'ticket';
        }

        return preg_match('/\b(ticketsindex|ticketstats|ticketcard)\b/', $context) && preg_match('/\/ticket\/(index|card|stats\/index)\.php$/', $_SERVER['PHP_SELF']);
    }

    /**
     * Tell whether the current page is a page of the tags (list, card, creation, edition, photos, translation, types)
     * browsed from the Digirisk menu: the entries "Categories" of the risks, prevention plans, fire permits, accidents and
     * registers open the native list of the tags, and the left menu of Digirisk stays beside them. Same from the Ticket
     * menu while the tickets are browsed with the Digirisk card
     *
     * @return bool
     */
    private function isDigiriskCategoryPage(): bool
    {
        if (!preg_match('/\/categories\/[a-z_]+\.php$/', $_SERVER['PHP_SELF'])) {
            return false;
        }

        require_once __DIR__ . '/../lib/digiriskdolibarr_ticket_card.lib.php';

        $mainMenu = $_SESSION['mainmenu'] ?? '';

        return $mainMenu === 'digiriskdolibarr' || ($mainMenu === 'ticket' && digiriskdolibarr_ticket_card_in_use());
    }

    /**
     * Tell whether the current page is a tab of the company setup browsed from the Digirisk menu (entry "Company
     * configuration"): the organization, social networks, opening hours and subcontractors. The security and social tabs
     * are Digirisk pages
     *
     * @return bool
     */
    private function isDigiriskCompanySetupTab(): bool
    {
        return ($_SESSION['mainmenu'] ?? '') === 'digiriskdolibarr' && preg_match('/\/admin\/(company|company_socialnetworks|openinghours|subcontractors)\.php$/', $_SERVER['PHP_SELF']);
    }

    /**
     * Tell whether the current page is a tab of a project browsed from the Digirisk menu (entry "Action plan" of the
     * environment, which opens the tasks of its project): the card, contacts, tasks, overview, tickets, notes, files and
     * events, or a tab of another module. The time spent is a tab of the tasks (isDigiriskTaskTab())
     *
     * @param  string $context Hook contexts of the page
     * @return bool
     */
    private function isDigiriskProjectTab(string $context): bool
    {
        if (($_SESSION['mainmenu'] ?? '') !== 'digiriskdolibarr' || strpos($_SERVER['PHP_SELF'], '/digiriskdolibarr/') !== false) {
            return false;
        }

        return preg_match('/\b(projectcard|projectcontactcard|projecttaskscard|projectOverview|projetnote|projectcarddocument|projectcardinfo|projectticket)\b/', $context) || GETPOST('fromtype', 'alpha') === 'project';
    }

    /**
     * Tell whether the page is the native card of a ticket, merely displayed, while the tickets are browsed with the
     * Digirisk one
     *
     * @param  Ticket $ticket Ticket of the page
     * @return bool
     */
    private function isNativeTicketCardView(Ticket $ticket): bool
    {
        if ($ticket->id <= 0 || substr($_SERVER['PHP_SELF'], -strlen('/ticket/card.php')) !== '/ticket/card.php') {
            return false;
        }
        // A form, an action or a page refreshed in the background is the business of the native card
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || GETPOST('action', 'aZ09') !== '' || !empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
            return false;
        }

        require_once __DIR__ . '/../lib/digiriskdolibarr_ticket_card.lib.php';

        return digiriskdolibarr_ticket_card_in_use();
    }

    /**
     * Tell whether the current page is a tab of a ticket browsed with the Digirisk card, other than the Digirisk pages:
     * a native tab, reached by a link of the core, or the tab of another module
     *
     * @param  string $context Hook contexts of the page
     * @return bool
     */
    private function isDigiriskTicketTab(string $context): bool
    {
        require_once __DIR__ . '/../lib/digiriskdolibarr_ticket_card.lib.php';

        if (!digiriskdolibarr_ticket_card_in_use() || strpos($_SERVER['PHP_SELF'], '/digiriskdolibarr/') !== false) {
            return false;
        }

        return preg_match('/\b(contactticketcard|documentticketcard|ticketnote|ticketmessaging|ticketagenda)\b/', $context) || GETPOST('fromtype', 'alpha') === 'ticket';
    }

    /**
     * Tell whether the current page is the tab another module adds on a ticket browsed with the Digirisk card (DoliLetter
     * spread, DigiQuali controls and surveys, ReedCRM recordings)
     *
     * @return bool
     */
    private function isDigiriskTicketModuleTab(): bool
    {
        return GETPOST('fromtype', 'alpha') === 'ticket' && $this->isDigiriskTicketTab('');
    }

    /**
     * Tell whether the current page is a tab of a task browsed from the Digirisk menu, other than the Digirisk card:
     * the native card ("Dolibarr card" button), contacts, time spent, notes and files, or a tab of another module
     *
     * @param  string $context Hook contexts of the page
     * @return bool
     */
    private function isDigiriskTaskTab(string $context): bool
    {
        if (($_SESSION['mainmenu'] ?? '') !== 'digiriskdolibarr' || strpos($_SERVER['PHP_SELF'], '/digiriskdolibarr/') !== false) {
            return false;
        }

        return preg_match('/\b(projecttaskcard|projecttaskcontact|projecttasktime|projettasknote|projecttaskdocument)\b/', $context) || GETPOST('fromtype', 'alpha') === 'project_task';
    }

    /**
     * Overloading the saturneEmailTemplateSettings function : replacing the parent's function with the one below
     *
     * Declares the Digirisk settings designating an email template, shown by their label in the "Used by" column of
     * the Saturne email templates overview (#5630)
     *
     * @param  array $parameters Hook metadata (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function saturneEmailTemplateSettings(array $parameters): int
    {
        global $langs;

        $langs->loadLangs(['ticket', 'digiriskdolibarr@digiriskdolibarr']);

        $this->results = [];

        // Prevention plans and fire permits each mail the outside company's manager and its attendants
        $documents = [
            'PREVENTIONPLAN' => ['PreventionPlan', '/digiriskdolibarr/admin/config/preventionplan.php'],
            'FIREPERMIT'     => ['FirePermit', '/digiriskdolibarr/admin/config/firepermit.php'],
        ];
        foreach ($documents as $document => $setting) {
            foreach (['EXT' => 'MobilePPEmailTemplateExt', 'INT' => 'MobilePPEmailTemplateInt'] as $recipient => $labelKey) {
                $this->results['DIGIRISKDOLIBARR_' . $document . '_EMAIL_TEMPLATE_' . $recipient] = [
                    'label' => $langs->transnoentities($setting[0]) . ' · ' . $langs->transnoentities($labelKey),
                    'url'   => dol_buildpath($setting[1], 1),
                ];
            }
        }

        // Holds a label, looked up by getEMailTemplate() among the ticket templates
        $this->results['DIGIRISKDOLIBARR_TICKET_SUBMITTED_MAIL_MODEL'] = [
            'label' => 'Digirisk · ' . $langs->transnoentities('Ticket') . ' · ' . $langs->transnoentities('TicketSubmittedMailModel'),
            'url'   => dol_buildpath('/digiriskdolibarr/admin/ticket/ticket.php', 1),
            'type'  => 'ticket',
        ];

        return 0;
    }

    /**
     * Overloading the completeTabsHead function : replacing the parent's function with the one below
     *
     * @param  array $parameters Hook metadata (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function completeTabsHead(array $parameters): int
    {
        // The hook manager merges $this->results into the tabs: a value left by a previous hook would become a tab
        $this->results = [];

        // Tickets browsed with the Digirisk card: the native tabs lead to their Digirisk page (#6173). Dolibarr 23 does
        // not give the type of the tabs to the hook, the object tells it
        $tabsType = $parameters['type'] ?? ($parameters['object']->element ?? '');
        if ($tabsType === 'ticket' && ($parameters['mode'] ?? '') === 'remove' && !empty($parameters['object']->id)) {
            require_once __DIR__ . '/../lib/digiriskdolibarr_ticket_card.lib.php';
            if (digiriskdolibarr_ticket_card_in_use()) {
                digiriskdolibarr_ticket_rewrite_tabs($parameters['head'], (int) $parameters['object']->id);
            }
        }

        // Same for the tabs of a task opened from Digirisk: the "Task" tab leads back to the Digirisk task card
        if (in_array($tabsType, ['task', 'project_task'], true) && ($parameters['mode'] ?? '') === 'remove' && ($_SESSION['mainmenu'] ?? '') === 'digiriskdolibarr' && ($parameters['object'] ?? null) instanceof Task && $parameters['object']->id > 0) {
            require_once __DIR__ . '/../lib/digiriskdolibarr_task.lib.php';
            foreach ($parameters['head'] as $key => $tab) {
                if (($tab[2] ?? '') === 'task_task') {
                    $parameters['head'][$key][0] = digiriskdolibarr_task_card_url((int) $parameters['object']->id);
                }
            }
        }

        // Tab of the corrective and preventive actions of a ticket (#5549), right after its contacts. Tested on the
        // object: Dolibarr 23 does not give the type of the tabs to the hook
        $object = $parameters['object'] ?? null;
        if (($parameters['mode'] ?? '') === 'add' && ($parameters['filterorigmodule'] ?? '') === 'external' && $object instanceof Ticket && $object->id > 0) {
            $this->addTicketActionsTab($parameters['head'], $object);
            $this->addTicketQqoqcpTab($parameters['head'], $object);
        }

        // Tabs leading to a module that is off (Digirisk > Modules), on the Digirisk objects and setup pages as well as on
        // the native cards Digirisk adds tabs to. 'head' is a reference to the tabs of complete_head_from_modules()
        if (($parameters['mode'] ?? '') === 'remove') {
            require_once __DIR__ . '/../lib/digiriskdolibarr_feature.lib.php';
            $parameters['head'] = array_filter($parameters['head'], function ($tab) {
                return !is_array($tab) || digiriskdolibarr_feature_url_visible((string) ($tab[0] ?? ''));
            });
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Insert the QQOQCP tab into the tabs of a ticket (#5549), after its actions, with the number of filled fields
     *
     * @param  array  $head   Tabs of the ticket, a reference to the array of complete_head_from_modules()
     * @param  Ticket $ticket Ticket
     * @return void
     */
    private function addTicketQqoqcpTab(array &$head, Ticket $ticket): void
    {
        global $langs;

        require_once __DIR__ . '/../lib/digiriskdolibarr_ticket.lib.php';

        $langs->load('digiriskdolibarr@digiriskdolibarr');

        if (empty($ticket->array_options)) {
            $ticket->fetch_optionals();
        }
        $filled = digiriskdolibarr_ticket_qqoqcp_filled_count($ticket);

        $tab = [
            dol_buildpath('/digiriskdolibarr/view/ticket/ticket_qqoqcp.php', 1) . '?id=' . (int) $ticket->id,
            '<i class="fas fa-question-circle pictofixedwidth"></i>' . $langs->trans('QQOQCP') . ($filled > 0 ? '<span class="badge marginleftonlyshort">' . $filled . '/' . count(digiriskdolibarr_ticket_qqoqcp_fields()) . '</span>' : ''),
            'digiriskqqoqcp',
        ];

        // After the actions tab, or the contacts when it is not shown
        $position = count($head);
        foreach (array_values($head) as $index => $existingTab) {
            if (in_array($existingTab[2] ?? '', ['contact', 'digiriskactions'], true)) {
                $position = $index + 1;
            }
        }
        array_splice($head, $position, 0, [$tab]);
    }

    /**
     * Insert the tab of the corrective and preventive actions into the tabs of a ticket, with the number of actions
     *
     * @param  array  $head   Tabs of the ticket, a reference to the array of complete_head_from_modules()
     * @param  Ticket $ticket Ticket
     * @return void
     */
    private function addTicketActionsTab(array &$head, Ticket $ticket): void
    {
        global $db, $langs, $user;

        if (!isModEnabled('project') || !$user->hasRight('projet', 'lire')) {
            return;
        }

        require_once __DIR__ . '/../lib/digiriskdolibarr_ticket.lib.php';

        $langs->load('digiriskdolibarr@digiriskdolibarr');

        // One short label per type with its own count: "Correctives 1 / Preventives 2"
        $counters  = digiriskdolibarr_ticket_count_actions(digiriskdolibarr_ticket_get_actions($db, digiriskdolibarr_ticket_get_parent_task($db, $ticket)));
        $tabLabels = [];
        foreach (digiriskdolibarr_ticket_action_sections() as $type => $section) {
            $tabLabels[] = $langs->trans($section['tabKey']) . '<span class="badge marginleftonlyshort">' . (int) ($counters[$type]['total'] ?? 0) . '</span>';
        }

        $tab = [
            dol_buildpath('/digiriskdolibarr/view/ticket/ticket_actions.php', 1) . '?id=' . (int) $ticket->id,
            '<i class="fas fa-tasks pictofixedwidth"></i>' . implode(' / ', $tabLabels),
            'digiriskactions',
        ];

        $position = count($head);
        foreach (array_values($head) as $index => $existingTab) {
            if (($existingTab[2] ?? '') === 'contact') {
                $position = $index + 1;
            }
        }
        array_splice($head, $position, 0, [$tab]);
    }

    /**
     * Overloading the hookSetManifest function : replacing the parent's function with the one below
     *
     * @param  array $parameters Hook metadata (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function hookSetManifest(array $parameters): int
    {
        if (strpos($_SERVER['PHP_SELF'], 'digiriskdolibarr') !== false) {
            // A home screen shortcut opens the start_url of the manifest, not the page it was created from:
            // the public ticket declaration app and the internal application (prevention plans and fire permits)
            // each declare their own manifest, so a shortcut made on an internal page opens the internal application
            if (strpos($_SERVER['PHP_SELF'], '/digiriskdolibarr/public/ticket/') !== false) {
                $manifestFile = 'manifest.json.php';
            } elseif (strpos($_SERVER['PHP_SELF'], '/digiriskdolibarr/public/') !== false) {
                // The other public pages (risk overview, fire permit rounds) are opened by a link with its parameters:
                // without a manifest, the shortcut keeps that link
                $this->resprints = '';
                return 1;
            } else {
                $manifestFile = 'manifest_pwa.json.php';
            }

            // The browser keeps a manifest 3 hours: the version makes an updated one reach it at once
            $manifestVersion = (int) @filemtime(__DIR__ . '/../' . $manifestFile);

            $this->resprints = dol_buildpath('/digiriskdolibarr/' . $manifestFile, 1) . '?v=' . $manifestVersion;
            return 1; // Replace the manifest of Dolibarr
        }

        return 0; // or return 1 to replace standard code
    }

	/**
	 * Overloading the printCommonFooter function : replacing the parent's function with the one below
	 *
	 * @param   array           $parameters     Hook metadatas (context, etc...)
	 * @return  int                             < 0 on error, 0 on success, 1 to replace standard code
	 */
	public function printCommonFooter($parameters)
	{
		global $action, $conf, $db, $form, $langs, $object, $user;

		dol_include_once('/saturne/lib/saturne_functions.lib.php');
		// saturne_asset_full_url() for the scripts printed below: without a version, the browser keeps serving the previous release
		dol_include_once('/saturne/lib/asset.lib.php');

		if (strpos($parameters['context'], 'admincompany') !== false) {	    // do something only for the context 'somecontext1' or 'somecontext2'
			?>
			<script src="<?php echo saturne_asset_full_url('/digiriskdolibarr/js/digiriskdolibarr.js'); ?>"></script>
			<?php
			if (getDolGlobalString('MAIN_INFO_SOCIETE_COUNTRY') == '1:FR:France') {
				require_once __DIR__ . '/../lib/digiriskdolibarr_function.lib.php';
				$form      = new Form($db);
                $pictopath = dol_buildpath('/digiriskdolibarr/img/digiriskdolibarr_color.png', 1);
                $pictoDigirisk = img_picto('', $pictopath, '', 1, 0, 0, '', 'pictoModule');
				// Bounded: select2 takes the width of the longest agreement (over 300 characters), which stretched the page to 2700px
				$idcc_form = digirisk_select_dictionary('DIGIRISKDOLIBARR_COLLECTIVE_AGREEMENT_TITLE', 'c_conventions_collectives', 'code', 'libelle', getDolGlobalString('DIGIRISKDOLIBARR_COLLECTIVE_AGREEMENT_TITLE'), 1, '', '', 'minwidth100 maxwidth500 widthcentpercentminusx');
				$pee_input = '<input type="checkbox" name="DIGIRISKDOLIBARR_PEE_ENABLED" '. (getDolGlobalInt('DIGIRISKDOLIBARR_PEE_ENABLED') ? 'checked' : '') .'>';
				$perco_input = '<input type="checkbox" name="DIGIRISKDOLIBARR_PERCO_ENABLED" '. (getDolGlobalInt('DIGIRISKDOLIBARR_PERCO_ENABLED') ? 'checked' : '') .'>';
				$nbemployees_input = '<input type="number" name="DIGIRISKDOLIBARR_NB_EMPLOYEES" class="minwidth200" value="' . getDolGlobalString('DIGIRISKDOLIBARR_NB_EMPLOYEES') . '"' . (getDolGlobalInt('DIGIRISKDOLIBARR_MANUAL_INPUT_NB_EMPLOYEES') ? '' : 'disabled') . '>';
				$nbworkedhours_input = '<input type="number" name="DIGIRISKDOLIBARR_NB_WORKED_HOURS" class="minwidth200" value="' . getDolGlobalString('DIGIRISKDOLIBARR_NB_WORKED_HOURS') . '"' . (getDolGlobalInt('DIGIRISKDOLIBARR_MANUAL_INPUT_NB_WORKED_HOURS') ? '' : 'disabled') . '>';
				?>
				<script>
					let collectiveAgreementDictionary = $('<tr class="oddeven"><td><label for="selectidcc_id"><?php print $pictoDigirisk . $form->textwithpicto($langs->trans('IDCC'), $langs->trans('IDCCTooltip'));?></label></td>');
					collectiveAgreementDictionary.append('<td>' + <?php echo json_encode($idcc_form) ; ?> + '</td></tr>');

					let peeInput = $('<tr class="oddeven"><td><label for="pee"><?php print $pictoDigirisk . $form->textwithpicto($langs->trans('PEE'), $langs->trans('PEETooltip'));?></label></td>');
					peeInput.append('<td>' + <?php echo json_encode($pee_input) ; ?> + '</td></tr>');

					let percoInput = $('<tr class="oddeven"><td><label for="perco"><?php print $pictoDigirisk . $form->textwithpicto($langs->trans('PERCO'), $langs->trans('PERCOTooltip'));?></label></td>');
					percoInput.append('<td>' + <?php echo json_encode($perco_input) ; ?> + '</td></tr>');

					let nbemployeesInput = $('<tr class="oddeven"><td><label for="nbemployees"><?php print $pictoDigirisk . $form->textwithpicto($langs->transnoentities('NbEmployees'), $langs->transnoentities('HowToConfigureSetupConf')); ?></label></td>');
					nbemployeesInput.append('<td><i class="fas fa-users"></i> ' + <?php echo json_encode($nbemployees_input); ?> + '</td></tr>');

					let nbworkedhoursInput = $('<tr class="oddeven"><td><label for="nbworkedhours"><?php print $pictoDigirisk . $form->textwithpicto($langs->transnoentities('NbWorkedHours'), $langs->transnoentities('HowToConfigureSetupConf')); ?></label></td>');
					nbworkedhoursInput.append('<td><i class="fas fa-clock"></i> ' + <?php echo json_encode($nbworkedhours_input); ?> + '</td></tr>');

					let currentOtherElement = $('table:eq(1) .oddeven:last-child');
					currentOtherElement.after(nbworkedhoursInput);
					currentOtherElement.after(nbemployeesInput);

					let currentElement = $('table:eq(2) .oddeven:last-child');
					currentElement.after(collectiveAgreementDictionary);
					currentElement.after(peeInput);
					currentElement.after(percoInput);
				</script>
				<?php
				print ajax_combobox('selectDIGIRISKDOLIBARR_COLLECTIVE_AGREEMENT_TITLE');
			}
		} else if (preg_match('/product\/admin\/product\.php$/', $_SERVER['PHP_SELF'])) {
            $iconPath = dol_buildpath('/digiriskdolibarr/img/digiriskdolibarr_color.png', 1);
            $title = '<img src="' . $iconPath . '" style="height:18px; width:18px; vertical-align:middle; margin-right:5px; margin-bottom:2px;"> Paramètres du pdf pour les produit : FI_DigiRisk (Fiche d\'Instruction)';
            $titleHtml = load_fiche_titre($title, '', '');
            
            $valMode = getDolGlobalString('DIGIRISK_PDF_PHOTO_HEIGHT_MODE', 'photo');
            $optText = '<option value="text"' . ($valMode=='text'?' selected':'') . '>Adapté au texte (cadre de gauche)</option>';
            $optPhoto = '<option value="photo"' . ($valMode=='photo'?' selected':'') . '>Adapté à la photo (limite max)</option>';

            $html = '<br>';
            $html .= '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
            $html .= '<input type="hidden" name="token" value="'.newToken().'">';
            $html .= '<input type="hidden" name="action" value="setModuleOptions">';
            $html .= $titleHtml;
            $html .= '<div class="div-table-responsive-no-min">';
            $html .= '<table class="noborder centpercent">';
            $html .= '<tr class="liste_titre"><td>Paramètres FI_DigiRisk</td><td class="right" width="300">Valeur</td></tr>';
            
            $fields = [
                'DIGIRISK_PDF_BORDER_THICKNESS' => ['label' => 'Épaisseur du liseret (mm)', 'default' => '0.5'],
                'DIGIRISK_PDF_BORDER_RADIUS' => ['label' => 'Arrondi du liseret (mm)', 'default' => '2'],
                'DIGIRISK_PDF_EQUIP_LEFT_RATIO' => ['label' => 'Ratio colonne Identification (%)', 'default' => '66'],
                'DIGIRISK_PDF_PHOTO_MAX_WIDTH' => ['label' => 'Largeur max. photo équipement (mm)', 'default' => '80'],
                'DIGIRISK_PDF_PHOTO_MAX_HEIGHT' => ['label' => 'Hauteur max. photo équipement (mm)', 'default' => '80']
            ];
            $i = 100;
            foreach($fields as $k => $v) {
                $val = dol_escape_htmltag(getDolGlobalString($k, $v['default']));
                $btn = '<input type="submit" class="button button-edit" name="modify" value="'.$langs->trans("Modify").'">';
                $html .= '<tr class="oddeven"><td>'.$v['label'].'</td><td class="right nowraponall"><input type="hidden" name="param'.$i.'" value="'.$k.'"><input type="text" name="value'.$i.'" value="'.$val.'" class="flat minwidth175"> '.$btn.'</td></tr>';
                $i++;
            }
            
            $btn = '<input type="submit" class="button button-edit" name="modify" value="'.$langs->trans("Modify").'">';
            $html .= '<tr class="oddeven"><td>Mode de hauteur (Photo équipement)</td><td class="right nowraponall"><input type="hidden" name="param'.$i.'" value="DIGIRISK_PDF_PHOTO_HEIGHT_MODE"><select name="value'.$i.'" class="flat minwidth175">'.$optText.$optPhoto.'</select> '.$btn.'</td></tr>';
            
            $html .= '</table></div></form><br>';
            
            ?>
            <script>
                $(document).ready(function() {
                    var modelsTable = $('table.noborder').eq(1).parent('.div-table-responsive-no-min');
                    if (modelsTable.length) {
                        modelsTable.after(<?php echo json_encode($html); ?>);
                    }
                });
            </script>
            <?php
		} else if (preg_match('/\bticketcard\b/', $parameters['context'])) {
            // $action, not GETPOST('action'): a refused creation posts action=add and ticket/card.php shows the form
            // again with $action = 'create', on a ticket without id (#6112)
            if ($action != 'create' && !empty($object->id)) {

                $moduleNameLowerCase = 'digiriskdolibarr';

                dol_include_once('/saturne/lib/documents.lib.php');

                $upload_dir = $conf->digiriskdolibarr->multidir_output[$object->entity ?? 1];
                $objRef     = dol_sanitizeFileName($object->ref);
                $dirFiles   = $object->element . 'document/' . $objRef;
                $fileDir    = $upload_dir . '/' . $dirFiles;
                $urlSource  = $_SERVER['PHP_SELF'] . '?id=' . $object->id;

                $out = saturne_show_documents('digiriskdolibarr:TicketDocument', $dirFiles, $fileDir, $urlSource, $user->hasRight('ticket', 'write'), $user->hasRight('ticket', 'delete'), getDolGlobalString('DIGIRISKDOLIBARR_TICKETDOCUMENT_DEFAULT_MODEL'), 1, 0, 0, 0, '', $langs->trans('DigiriskDolibarr'), '', '', '', $object); ?>

                <script>
                    jQuery('.fichehalfleft .div-table-responsive-no-min').first().append(<?php echo json_encode($out); ?>);
                </script>
                <?php

                require_once __DIR__ . '/accident.class.php';
                $accident           = new Accident($db);
                $linkedAccidents    = $accident->fetchAll('', '', 0, 0, ['customsql' => 't.fk_ticket = ' . $object->id]);
                $linkedAccidentList = '';
                if (is_array($linkedAccidents) && !empty($linkedAccidents)) {
                    foreach ($linkedAccidents as $linkedAccident) {
                        $linkedAccidentList .= $linkedAccident->getNomUrl(1) . '<br>';
                    }
                }

                $pictoDigirisk = img_picto('', 'digiriskdolibarr_color@digiriskdolibarr', 'class="pictoModule"');
                $fieldLinkedAccidents  = '<tr class="trextrafields_collapse_2"><td class="titlefield">' . $pictoDigirisk . $langs->trans('AccidentsLinked').'</td>';
                $fieldLinkedAccidents .= '<td id="ticket_extras_digiriskdolibarr_ticket_accident_'. $object->id .'" class="valuefield ticket_extras_digiriskdolibarr_ticket_accident wordbreak">';
                $fieldLinkedAccidents .= $linkedAccidentList;
                $fieldLinkedAccidents .= '</td>';
                $fieldLinkedAccidents .= '</tr>';
                ?>
                <script>
                    jQuery('table.border.tableforfield.centpercent').first().append(<?php echo json_encode($fieldLinkedAccidents) ; ?>)
                </script>
                <?php

                // Not while the GP/UT is being edited: rewriting the cell would wipe its edit form
                $isEditingService = GETPOST('action') == 'edit_extras' && GETPOST('attribute') == 'digiriskdolibarr_ticket_service';
                if (!empty($object->array_options['options_digiriskdolibarr_ticket_service']) && !$isEditingService) {
                    require_once __DIR__ . '/digiriskelement.class.php';
                    $digiriskelement    = new DigiriskElement($db);
                    $res = $digiriskelement->fetch((int)$object->array_options['options_digiriskdolibarr_ticket_service']);
                    if ($res > 0) {
                        $outDigiriskElement = $digiriskelement->getNomUrl(1, 'blank', 0, '', -1, 1);
                        ?>
                        <script>
                            jQuery('td[id*="digiriskdolibarr_ticket_service"]').html(<?php echo json_encode($outDigiriskElement); ?>);
                        </script>
                        <?php
                    }
                }

                // Collect ticket category IDs including their ancestors (getListForItem returns the full hierarchy)
                $ticketCategoryIds = array_column((array) (new Categorie($db))->getListForItem($object->id, 'ticket'), 'id');

                // Hide extrafields not available for the ticket's categories
                require_once __DIR__ . '/../lib/digiriskdolibarr_ticket.lib.php';
                $extraFieldsTmp = new ExtraFields($db);
                $extraFieldsTmp->fetch_name_optionals_label($object->table_element);
                $fieldsToHide = array_keys(array_filter(
                    $extraFieldsTmp->attributes[$object->table_element]['label'] ?? [],
                    function ($_, $key) use ($extraFieldsTmp, $object, $ticketCategoryIds) {
                        $fieldCats = digiriskdolibarr_ticket_extrafield_categories($extraFieldsTmp->attributes[$object->table_element]['param'][$key] ?? '');
                        return !empty($fieldCats) && empty(array_intersect($ticketCategoryIds, $fieldCats));
                    },
                    ARRAY_FILTER_USE_BOTH
                ));
                if (!empty($fieldsToHide)) { ?>
                    <script>
                        <?php foreach ($fieldsToHide as $fieldKey): ?>
                        jQuery('td[id*="<?= $fieldKey ?>"]').closest('tr').hide();
                        <?php endforeach; ?>
                    </script>
                <?php }


                if (!empty($object->id)) {
                    $signatory   = new SaturneSignature($db, 'digiriskdolibarr', $object->element);
                    $signatories = $signatory->fetchSignatory('Attendant', $object->id, $object->element);

                    $signature = null;
                    if (is_array($signatories) && !empty($signatories)) {
                        $signature = current($signatories);
                    }

                    $object->fetch_optionals();

                    $pictoDigirisk2 = img_picto('', 'digiriskdolibarr_color@digiriskdolibarr', 'class="pictoModule"');
                    $signatureTab  = '<tr class="trextrafields_collapse_2"><td class="titlefield">' . $pictoDigirisk2 . '<span class="fas fa-edit paddingrightonly" style=""></span>' . $langs->trans('ValidateText').'</td>';
                    $signatureTab .= '<td id="ticket_extras_digiriskdolibarr_ticket_signature_'. $object->id .'" class="valuefield ticket_extras_digiriskdolibarr_ticket_signature wordbreak">';
                    $signatureTab .= $object->array_options['options_digiriskdolibarr_condition_message'] ?? '';
                    if ($signature && !empty($signature->signature)) {
                        $signatureTab .= ' <button type="button" class="wpeo-button button-blue" onclick="window.open(\'' . dol_buildpath('/saturne/public/signature/add_signature.php?track_id=' . $signature->signature_url . '&entity=' . $conf->entity . '&module_name=ticket&object_type=' . $object->element . '&document_type=TicketDocument', 3) . '\', \'_blank\')"><i class="fas fa-eye"></i></button>';
                    }
                    $signatureTab .= '</td>';
                    $signatureTab .= '</tr>';

                    $signatureTab .= '<tr class="trextrafields_collapse_2"><td class="titlefield">' . $pictoDigirisk2 . $langs->trans('RegisterSigned') .'</td>';
                    $signatureTab .= '<td id="ticket_extras_digiriskdolibarr_ticket_signature_ok_'. $object->id .'" class="valuefield ticket_extras_digiriskdolibarr_ticket_signature_ok wordbreak">';
                    $signatureTab .= '<input type="checkbox"' . ($signature && !empty($signature->signature) ? ' checked' : '') . ' disabled>';
                    $signatureTab .= '</td>';
                    $signatureTab .= '</tr>';
                    ?>
                    <script>
                        jQuery('table.border.tableforfield.centpercent').first().append(<?php echo json_encode($signatureTab) ; ?>)
                    </script>
                    <?php
                }
			}
			if (GETPOST('action') == 'edit_extras' && GETPOST('attribute') == 'digiriskdolibarr_ticket_service') {
				require_once __DIR__ . '/../lib/digiriskdolibarr_function.lib.php';

				$object = new Ticket($db);
				$object->fetch(GETPOSTINT('id'),'',GETPOST('track_id'));
				require_once __DIR__ . '/digiriskelement.class.php';
				$digiriskelement = new DigiriskElement($db);
				$selectDigiriskElement = $digiriskelement->selectDigiriskElementList($object->array_options['options_digiriskdolibarr_ticket_service'], 'options_digiriskdolibarr_ticket_service', ['customsql' => ' t.status > 0 AND t.status <> ' . DigiriskElement::STATUS_ARCHIVED], 1, 0, array(), 0, 0, 'minwidth100 maxwidth300', 0, false, 1);
                ?>
				<script>
					jQuery('#options_digiriskdolibarr_ticket_service').remove()
					jQuery('.ticket_extras_digiriskdolibarr_ticket_service form').prepend(<?php echo json_encode($selectDigiriskElement) ; ?>)
				</script>
				<?php
			}
			if ($action == 'create') {
				require_once __DIR__ . '/../lib/digiriskdolibarr_function.lib.php';
				require_once __DIR__ . '/digiriskelement.class.php';
				$digiriskelement = new DigiriskElement($db);
				$selectDigiriskElement = '<tr class="valuefieldcreate ticket_extras_digiriskdolibarr_ticket_service trextrafields_collapse" data-element="extrafield" data-targetelement="ticket" data-targetid=""><td class="wordbreak">'.$langs->trans('GP/UT').'</td>';
				$selectDigiriskElement .= '<td class="ticket_extras_digiriskdolibarr_ticket_service">';
				$selectDigiriskElement .= $digiriskelement->selectDigiriskElementList(GETPOST('options_digiriskdolibarr_ticket_service'), 'options_digiriskdolibarr_ticket_service', [], 1, 0, array(), 0, 0, 'minwidth500', 0, false, 1);
				$selectDigiriskElement .= '</td>';
				$selectDigiriskElement .= '</tr>';
				?>
				<script>
					jQuery('tr.ticket_extras_digiriskdolibarr_ticket_firstname').after(<?php echo json_encode($selectDigiriskElement) ; ?>)
				</script>
				<?php
            }

            // The assignable users are the members of the default group of the configuration (#4184), shown frozen
            // (#4476). Without one, the list of Dolibarr stays, filtered by the assignment group when set: the frozen
            // picker on an empty group left nobody to assign (#5717)
            if (getDolGlobalInt('DIGIRISKDOLIBARR_TICKET_DEFAULT_USER_GROUP') > 0) {
                require_once DOL_DOCUMENT_ROOT . '/user/class/usergroup.class.php';
                require_once __DIR__ . '/../lib/digiriskdolibarr_ticket.lib.php';

                $userGroup  = new UserGroup($this->db);
                $userGroups = saturne_fetch_all_object_type('UserGroup');
                $userGroups = array_column($userGroups, 'nom', 'id');

                // The default group may belong to another entity, as in the transverse mode of Multicompany: the frozen
                // picker showed an empty group (#5720)
                $defaultUserGroup = new UserGroup($this->db);
                if (!isset($userGroups[getDolGlobalInt('DIGIRISKDOLIBARR_TICKET_DEFAULT_USER_GROUP')]) && $defaultUserGroup->fetch(getDolGlobalInt('DIGIRISKDOLIBARR_TICKET_DEFAULT_USER_GROUP')) > 0) {
                    $userGroups[$defaultUserGroup->id] = $defaultUserGroup->name;
                }

                $out  = '<tr class="field_user_group"><td class="titlefieldmax45 wordbreak">';
                $out .= $langs->transnoentities('UserGroup');
                $out .= '</td><td class="valuefieldcreate_ticket_user_group">';
                $out .= img_picto('', $userGroup->picto, 'class="pictofixedwidth"') . Form::selectarray('user_group', $userGroups, getDolGlobalInt('DIGIRISKDOLIBARR_TICKET_DEFAULT_USER_GROUP'), -1, 0, 0, 'disabled', '', 0, 0, '', 'minwidth100imp maxwidth500 widthcentpercentminusxx');
                $out .= ' <a href="' . dol_buildpath('/digiriskdolibarr/admin/ticket/ticket.php', 1) . '#userGroup" title="' . $langs->trans('ConfigureDefaultUserGroup') . '" target="_blank">';
                $out .= img_picto($langs->trans('ConfigureDefaultUserGroup'), 'setup', 'class="pictofixedwidth opacitymedium"');
                $out .= '</a>';
                $out .= '</td></tr>';

                $userGroupID = GETPOSTISSET('user_group') ? GETPOSTINT('user_group') : getDolGlobalInt('DIGIRISKDOLIBARR_TICKET_DEFAULT_USER_GROUP');
                // Only enabled users can be assigned to a ticket, members of the group in this entity (#5720)
                $users = array_map(fn($userTmp) => dolGetFirstLastname($userTmp['firstname'], $userTmp['lastname']), digiriskdolibarr_ticket_assignable_users($userGroupID));

                // The current assignee is picked, and kept in the list when outside the group: GETPOSTINT() never
                // returns null, so "Validate" used to unassign the ticket
                $assignedUserID = GETPOSTISSET('fk_user_assign') ? GETPOSTINT('fk_user_assign') : (int) $object->fk_user_assign;
                if ($assignedUserID > 0 && !isset($users[$assignedUserID])) {
                    $assignedUser = new User($this->db);
                    if ($assignedUser->fetch($assignedUserID) > 0) {
                        $users[$assignedUserID] = $assignedUser->getFullName($langs);
                    }
                }

                $out .= '<tr class="field_fk_user_assign"><td class="titlefieldmax45 wordbreak">';
                $out .= $langs->transnoentities('AssignedTo');
                $out .= '</td><td class="valuefieldcreate_ticket_fk_user_assign">';
                $out .= img_picto('', $user->picto, 'class="pictofixedwidth"') . Form::selectarray('fk_user_assign', $users, $assignedUserID, -1, 0, 0, '', '', 0, 0, '', 'minwidth100imp maxwidth500 widthcentpercentminusxx');
                $out .= '</td></tr>'; ?>

                <?php if ($action == 'create') : ?>
                    <script>
                        $('#fk_user_assign').closest('tr').remove();
                        $('#notify_tiers_at_create').closest('tr').after(<?php echo json_encode($out); ?>);

                    </script>
                <?php endif;
                if (GETPOST('set') == 'assign_ticket') : ?>
                    <script>
                        $('#fk_user_assign').remove();
                        $('input[value="assign_user"]').parent().prepend(<?php echo json_encode($out); ?>);
                        $('input[value="assign_user"]').closest('tr').children('td').first().html('');
                    </script>
                <?php endif;

                if ($action == 'create' || GETPOST('set') == 'assign_ticket') {
                    ?>
                    <script>
                        $('#user_group').on('change', function () {
                            let querySeparator = window.saturne.toolbox.getQuerySeparator(document.URL);

                            $('#fk_user_assign').empty();
                            $.ajax({
                                url: document.URL + querySeparator + 'action=get_user_group&token=' + window.saturne.toolbox.getToken() + '&user_group=' + $(this).val(),
                                type: 'POST',
                                success: function (data) {
                                    let usersList = JSON.parse(atob($('<div>').html(data).find('input[name="users_list"]').val()));
                                    $('#fk_user_assign').empty();
                                    $.each(usersList, function (index, userName) {
                                        let option = new Option(userName, index);
                                        $('#fk_user_assign').append(option);
                                    });
                                    $('#fk_user_assign').trigger('change');
                                }
                            });
                        });
                    </script>
                    <?php
                }

                if (GETPOST('action') == 'get_user_group') {
                    $users = array_map(fn($userTmp) => dolGetFirstLastname($userTmp['firstname'], $userTmp['lastname']), digiriskdolibarr_ticket_assignable_users(GETPOSTINT('user_group')));

                    echo '<input type="hidden" name="users_list" value="' . base64_encode(json_encode($users)) . '">';
                }
            }

            // Files of the ticket in the native message form (#5581). The form has no hook: the row is moved into
            // it before the form's own script shows or hides the email rows (.email_line) along the checkbox.
            // ticket/card.php sets $action to add_message just before printing the form.
            if ($action == 'add_message' && $object instanceof Ticket && !empty($object->id)) {
                require_once __DIR__ . '/../lib/digiriskdolibarr_ticket.lib.php';

                $ticketFilesOptions = digiriskdolibarr_ticket_files_options(digiriskdolibarr_ticket_files($object));
                if (!empty($ticketFilesOptions)) {
                    // Picked files survive the upload of a file, which posts and prints the form again
                    $selectedTicketFiles = [];
                    foreach (digiriskdolibarr_ticket_linked_files($object, GETPOST('linked_files', 'array') ?: []) as $ticketFile) {
                        $selectedTicketFiles[] = dol_escape_htmltag($ticketFile['name']);
                    }

                    print '<table style="display: none;"><tr class="email_line" id="digirisk_ticket_linked_files">';
                    print '<td><span class="fas fa-paperclip pictofixedwidth"></span>' . $langs->trans('AttachTicketFiles') . '</td>';
                    print '<td>' . Form::multiselectarray('linked_files', $ticketFilesOptions, $selectedTicketFiles, 0, 0, '', 0, '100%', '', '', $langs->trans('AttachTicketFiles'));
                    // A download link makes the file public: as the "Share" box of the file list, for who can edit the ticket
                    if ($user->hasRight('ticket', 'write')) {
                        if (!is_object($form)) {
                            $form = new Form($db);
                        }
                        print '<div class="paddingtop"><input type="checkbox" name="linked_files_as_links" id="linked_files_as_links" value="1"' . (GETPOSTINT('linked_files_as_links') ? ' checked' : '') . '> ';
                        print '<label for="linked_files_as_links">' . $langs->trans('SendTicketFilesAsShareLinks') . '</label> ' . $form->textwithpicto('', $langs->trans('SendTicketFilesAsShareLinksHelp')) . '</div>';
                    }
                    print '</td>';
                    print '</tr></table>'; ?>
                    <script>
                        (function () {
                            let linkedFilesRow = jQuery('#digirisk_ticket_linked_files');
                            let ticketForm     = jQuery('form#ticket');
                            let anchorRow      = ticketForm.find('#addedfile').closest('tr');
                            if (!anchorRow.length) {
                                anchorRow = ticketForm.find('input[name="subject"]').closest('tr');
                            }
                            if (anchorRow.length) {
                                anchorRow.after(linkedFilesRow);
                                linkedFilesRow.toggle(jQuery('#send_msg_email').is(':checked'));
                            }
                        })();
                    </script>
                    <?php
                }
            }

			if (GETPOST('action') == 'add_message') {

				$object = new Ticket($this->db);
				$result = $object->fetch(GETPOSTINT('id'),GETPOST('ref','alpha'),GETPOST('track_id','alpha'));

				if ($result > 0) {
					$object->fetch_optionals();

					require_once __DIR__ . '/../class/digiriskelement.class.php';

					$digiriskelement = new DigiriskElement($this->db);
					$digiriskelement->fetch($object->array_options['options_digiriskdolibarr_ticket_service']);

					?>
					<script>
						let mailContent = $('#message').html()
						let digiriskElementRefAndLabel = <?php echo json_encode($digiriskelement->ref . ' - ' . $digiriskelement->label); ?>;
						let digiriskElementId = <?php echo json_encode($digiriskelement->id); ?>;
						let mailContentWithDigiriskElementLabel = mailContent.replace('__EXTRAFIELD_DIGIRISKDOLIBARR_TICKET_SERVICE_NAME__', digiriskElementRefAndLabel);
						$('#message').html(mailContentWithDigiriskElementLabel);
					</script>
					<?php
				}
			}

            if (is_integer($object->id) && !empty($object->id)) {
                $signatory = new SaturneSignature($db, 'digiriskdolibarr', $object->element);
                $signatories = $signatory->fetchSignatory('Attendant', $object->id, $object->element);
                if (is_array($signatories) && !empty($signatories)) {
                    $signatory = array_shift($signatories);
                    if (dol_strlen( $signatory->signature_url ) > 0) {
                        $picto        = img_picto('', 'digiriskdolibarr_color@digiriskdolibarr', 'class="pictoModule"');
                        $signatureUrl = dol_buildpath('/saturne/public/signature/add_signature.php?track_id=' . $signatory->signature_url . '&entity=' . $conf->entity . '&module_name=digiriskdolibarr&object_type=' . $object->element . '&document_type=TicketDocument', 3);

                        $out  = '<tr class="trextrafields_collapse_' . $object->id . '"><td class="titlefield">' . $picto . $langs->trans('Signature') . '</td>';
                        $out .= '<td id="ticket_extras_digiriskdolibarr_ticket_signature_'. $object->id . '" class="valuefield ticket_extras_digiriskdolibarr_ticket_signature wordbreak copy-signatureurl-container">';
                        $out .= '<a href=' . $signatureUrl . ' target="_blank"><div class="wpeo-button button-blue" style="' . ($conf->browser->layout != 'classic' ? 'font-size: 25px;': '') . '"><i class="fas fa-eye"></i></div></a>';
                        $out .= ' <i class="fas fa-clipboard copy-signatureurl" data-signature-url="' . $signatureUrl . '" style="color: #666;' .  ($conf->browser->layout != 'classic' ? 'display: none;': '') . '"></i>';
                        $out .= '<span class="copied-to-clipboard" style="display: none;">' . '  ' . $langs->trans('CopiedToClipboard') . '</span>';
                        $out .= '</td>';
                        $out .= '</tr>';

                        ?>
                        <script>
                            jQuery('.tabBar .fichehalfleft table:first').append(<?php echo json_encode($out); ?>);
                        </script>
                        <?php
                    }
                }
            }
        } else if (preg_match('/projectcard|projectcontactcard|projecttaskcard|projecttaskscard|projecttasktime|projectOverview|tasklist|category/', $parameters['context'])) {
			if ((GETPOST('action') == '' || empty(GETPOST('action')) || GETPOST('action') != 'edit')) {
				require_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';
                dol_include_once('/saturne/class/task/saturnetask.class.php');

				$task        = new SaturneTask($db);
				$project     = new Project($db);
				$extrafields = new ExtraFields($db);

				if (preg_match('/projectcard|projectcontactcard|projecttaskcard|projecttaskscard|projecttasktime|projectOverview/', $parameters['context']) || (strpos($parameters['context'], 'category') !== false && preg_match('/contacttpl/', $parameters['context']))) {
                    if (strpos($parameters['context'], 'projecttaskcard') !== false && !GETPOSTISSET('withproject')) {
                        return 0;
                    } else {
                        if (preg_match('/projectcard|projectcontactcard|projecttaskscard|projectOverview/', $parameters['context'])) {
                            $project->fetch(GETPOSTINT('id'), GETPOST('ref', 'alpha'));
                            $projectId = $project->id;
                        } else if (GETPOSTISSET('projectid') || GETPOSTISSET('ref')) {
                            $project->fetch( GETPOST('projectid'), GETPOST('ref'));
                            $projectId = $project->id;
                        } else {
                            $task->fetch(GETPOST('id'));
                            $projectId = $task->fk_project;
                        }

                        // Sans projet identifié, getTasksArray() agrégerait les tâches de toute l'instance
                        if ($projectId <= 0) {
                            return 0;
                        }

                        // Indicateurs du plan d'action : seulement sur les projets gérés par Digirisk
                        $digiriskProjectIds = [];
                        foreach (['DU', 'ENVIRONMENT', 'ACCIDENT', 'PREVENTIONPLAN', 'FIREPERMIT', 'TICKET'] as $projectType) {
                            $digiriskProjectIds[] = getDolGlobalInt('DIGIRISKDOLIBARR_' . $projectType . '_PROJECT');
                        }
                        if (!in_array((int) $projectId, $digiriskProjectIds, true)) {
                            return 0;
                        }

                        $allTasks = $task->getTasksArray(null, null, $projectId, 0, 0, '', '-1', '', 0, 0, $extrafields);
                        $totalConsumedTime       = 0;
                        $totatConsumedTimeAmount = 0;
                        $nbTasks                 = 0;
                        $totalProgress           = 0;
                        $totalTasksBudget        = 0;
                        if (is_array($allTasks) && !empty($allTasks)) {
                            $nbTasks = count($allTasks);
                            foreach ($allTasks as $taskSingle) {
                                $totalConsumedTime += (float) $taskSingle->duration_effective;
                                $totalProgress     += (float) $taskSingle->progress;
                                $totalTasksBudget  += (float) $taskSingle->budget_amount;
                            }
                        }

                        $allTimespent = $task->fetchAllTimeSpentAllUsers(' AND project_id = ' . ((int) $projectId));
                        if (is_array($allTimespent)) {
                            foreach ($allTimespent as $timespent) {
                                $totatConsumedTimeAmount += ((float) $timespent->timespent_duration / 3600) * (float) $timespent->timespent_thm;
                            }
                        }
                        $outTotatConsumedTime       = '<tr><td>' . $langs->trans('TotalConsumedTime') . '</td><td>' . convertSecondToTime($totalConsumedTime, 'allhourmin') . '</td></tr>';
                        $outTotatConsumedTimeAmount = '<tr><td>' . $langs->trans('TotalConsumedTimeAmount') . '</td><td>' . price($totatConsumedTimeAmount, 0, $langs, 1, -1, 2, $conf->currency) . '</td></tr>';
                        $outNbtasks                 = '<tr><td>' . $langs->trans('NbTasks') . '</td><td>' . $nbTasks . '</td></tr>';
                        $outTotalProgress           = '<tr><td>' . $langs->trans('TotalProgress') . '</td><td>' . (($totalProgress) ? price2num($totalProgress/$nbTasks, 2) . ' %' : '0 %') . '</td></tr>';
                        $outTotalTasksBudget        = '<tr><td>' . $langs->trans('TotalBudget') . '</td><td>' . price($totalTasksBudget, 0, $langs, 1, -1, 2, $conf->currency) . '</td></tr>';?>
                        <script>
                            jQuery('.fichecenter .fichehalfright .tableforfield tbody tr:last-child').first().after(<?php echo json_encode($outTotatConsumedTime) ?>);
                            jQuery('.fichecenter .fichehalfright .tableforfield tbody tr:last-child').first().after(<?php echo json_encode($outTotatConsumedTimeAmount) ?>);
                            jQuery('.fichecenter .fichehalfright .tableforfield tbody tr:last-child').first().after(<?php echo json_encode($outNbtasks) ?>);
                            jQuery('.fichecenter .fichehalfright .tableforfield tbody tr:last-child').first().after(<?php echo json_encode($outTotalProgress) ?>);
                            jQuery('.fichecenter .fichehalfright .tableforfield tbody tr:last-child').first().after(<?php echo json_encode($outTotalTasksBudget) ?>);
                        </script> <?php
                    }
				}
			}
		} elseif (strpos($parameters['context'], 'categoryindex') !== false) {	    // do something only for the context 'somecontext1' or 'somecontext2'
            print '<script src="' . saturne_asset_full_url('/digiriskdolibarr/js/digiriskdolibarr.js') . '"></script>';
        }

        // List of the registers: quick close modal of the open tickets of the page, after the form of the list
        if (!empty($this->ticketQuickCloseRows) && $this->isDigiriskTicketList($parameters['context'])) {
            $ticketQuickCloseListTickets = $this->ticketQuickCloseRows;
            require __DIR__ . '/../core/tpl/ticket/ticket_quick_close_modal.tpl.php';
        }

        if (strpos($parameters['context'], 'ticketlist')) {
            ?>
            <script>
                    //$('table tr.oddeven td').css('padding', 2);

                    var titles = ["Sujet"];

                    // Récupère les index correspondants
                    var indexes = {};

                    titles.forEach(function(title) {
                        var index = $('th[title="' + title + '"]').index();
                        if (index !== -1) {
                            indexes[index] = title.replace(" ", "_");
                        }
                    });

                    // Applique le traitement sur chaque colonne trouvée
                    Object.entries(indexes).forEach(([index, title]) => {
                        var cells = $('table tr').find('td:eq(' + index + ')');
                        cells.removeClass('tdoverflowmax250 ');
                    });
                </script>

            <?php
        }
        return 0; // or return 1 to replace standard code
	}

    /**
     *  Overloading the addSQLWhereFilterOnSelectUsers function : replacing the parent's function with the one below
     *
     * @param Hook $parameters metadatas (context, etc...)
     * @param $object current object
     * @param $action
     * @return int              < 0 on error, 0 on success, 1 to replace standard code
     */
    public function addSQLWhereFilterOnSelectUsers($parameters, $object, $action) {
        if (strpos($parameters['context'], 'ticketcard') !== false){
            $sql         = '';
            $userGroupID = getDolGlobalInt('DIGIRISKDOLIBARR_TICKET_USER_GROUP_ID_FOR_USER_ASSIGN');
            if ($userGroupID > 0) {
                $sql = ' AND u.rowid IN (SELECT ug.fk_user FROM ' . $this->db->prefix() . 'usergroup_user as ug WHERE ug.entity IN (' . getEntity('usergroup') . ') AND ug.fk_usergroup = ' . $userGroupID . ')';
            }

            $this->resprints = $sql;
            return  1;
        }

        return 0; // or return 1 to replace standard code
    }

	/**
	 *  Overloading the doActions function : replacing the parent's function with the one below
	 *
	 * @param array<string, mixed> $parameters metadatas (context, etc...)
	 * @param $object current object
	 * @param $action
	 * @return int 0 on success, 1 to replace standard code, negative on error
	 */
	public function doActions($parameters, $object, $action)
	{
		global $arrayfields, $conf, $langs, $db, $user;

        $error = 0;

        // Excel export of the ticket list: the list builds its query as usual, then printFieldListFooter sends the
        // workbook in place of the page, held back until then
        if (preg_match('/ticketlist|thirdpartyticket|projectticket/', $parameters['context']) && $action == 'export_xlsx' && $user->hasRight('ticket', 'read') && file_exists(dol_buildpath('/saturne/class/saturnexlsxexport.class.php'))) {
            ob_start();
            $this->ticketXlsxExportBufferLevel = ob_get_level();
        }

        // Task list: the cotation of the risk is a column of its own, next to the risk in the selector of the columns
        if ($this->hasTaskRiskCotation($parameters['context'])) {
            $langs->load('digiriskdolibarr@digiriskdolibarr');

            $arrayfields['digirisk.risk_cotation'] = ['label' => 'TaskRiskCotation', 'position' => $arrayfields['ef.fk_risk']['position'] + 1] + $arrayfields['ef.fk_risk'];
            $arrayfields = dol_sort_array($arrayfields, 'position');
        }

		/* print_r($parameters); print_r($object); echo "action: " . $action; */
		if (strpos($parameters['context'], 'admincompany') !== false) {	    // do something only for the context 'somecontext1' or 'somecontext2'
			if ($action == 'update') {
				// The empty choice of the agreement list is posted as -1: no agreement chosen
				$collectiveAgreementCode = GETPOST("DIGIRISKDOLIBARR_COLLECTIVE_AGREEMENT_TITLE", 'nohtml');
				dolibarr_set_const($db, "DIGIRISKDOLIBARR_COLLECTIVE_AGREEMENT_TITLE", $collectiveAgreementCode == '-1' ? '' : $collectiveAgreementCode, 'chaine', 0, '', $conf->entity);
				dolibarr_set_const($db, "DIGIRISKDOLIBARR_PEE_ENABLED", GETPOST("DIGIRISKDOLIBARR_PEE_ENABLED") == 'on' ? 1 : 0, 'integer', 0, '', $conf->entity);
				dolibarr_set_const($db, "DIGIRISKDOLIBARR_PERCO_ENABLED", GETPOST("DIGIRISKDOLIBARR_PERCO_ENABLED") == 'on' ? 1 : 0, 'integer', 0, '', $conf->entity);
				if ($conf->global->DIGIRISKDOLIBARR_MANUAL_INPUT_NB_EMPLOYEES) {
					dolibarr_set_const($db, "DIGIRISKDOLIBARR_NB_EMPLOYEES", GETPOST("DIGIRISKDOLIBARR_NB_EMPLOYEES"), 'integer', 0, '', $conf->entity);
				}
				if ($conf->global->DIGIRISKDOLIBARR_MANUAL_INPUT_NB_WORKED_HOURS) {
					dolibarr_set_const($db, "DIGIRISKDOLIBARR_NB_WORKED_HOURS", GETPOST("DIGIRISKDOLIBARR_NB_WORKED_HOURS"), 'integer', 0, '', $conf->entity);
				}
			}
		} else if (strpos($parameters['context'], 'ticketcard') !== false) {
            // documents_action.tpl.php, included at the end of this block, runs on the builddoc and remove_file of
            // every module of the card (GMAO's ticket documents too): only the branches below grant it the rights
            $permissiontoadd    = 0;
            $permissiontodelete = 0;

            // The Dolibarr card asked for from the Digirisk one: its tabs and the links of the tickets are the native ones again.
            // Otherwise whoever browses the tickets with the Digirisk card comes back to it, from a link to the native card
            // or once a ticket has been created
            if (GETPOSTISSET('digiriskcard')) {
                $_SESSION['digiriskdolibarr_ticket_card'] = 0;
            } elseif ($object instanceof Ticket && $this->isNativeTicketCardView($object)) {
                header('Location: ' . digiriskdolibarr_ticket_tab_urls((int) $object->id)['tabTicket']);
                exit;
            }

            // btn_add_message only comes from the message form of ticket/card.php
            if ($action == 'add_message' && GETPOSTISSET('btn_add_message') && $object instanceof Ticket && $this->addMessageWithTicketFiles($object) > 0) {
                return 1;
            }

            if ($action == 'builddoc' && preg_match('/\bticketdocument\b/', GETPOST('model'))) {
                require_once __DIR__ . '/digiriskdolibarrdocuments/ticketdocument.class.php';

                $document = new TicketDocument($this->db);

                $moduleNameLowerCase = 'digiriskdolibarr';
                $permissiontoadd     = $user->hasRight('ticket', 'write');

                // The ticket belongs to the Dolibarr core and carries no module : without this,
                // documents_action.tpl.php builds its download link on an empty modulepart
                $object->module = $moduleNameLowerCase;
            }

            if ($action == 'remove_file' && preg_match('/\/(ticketdocument)\/|\/(digiriskdolibarr)\//', GETPOST('file'))) {
                $upload_dir         = $conf->digiriskdolibarr->multidir_output[$conf->entity ?? 1];
                $permissiontodelete = $user->hasRight('ticket', 'delete');
            }

            // Only its own documents: the action then exits, the documents of the other modules of the card (GMAO) were never converted
            if ($action == 'pdfGeneration' && preg_match('/^ticketdocument\//', GETPOST('file'))) {
                $moduleName          = 'DigiriskDolibarr';
                $moduleNameLowerCase = strtolower($moduleName);
                $upload_dir          = $conf->digiriskdolibarr->multidir_output[$conf->entity ?? 1];
                $permissiontoadd     = $user->hasRight('ticket', 'write');

                // Action to generate pdf from odt file
                require dol_buildpath('/saturne/core/tpl/documents/saturne_manual_pdf_generation_action.tpl.php');

                $urlToRedirect = $_SERVER['REQUEST_URI'];
                $urlToRedirect = preg_replace('/#pdfGeneration$/', '', $urlToRedirect);
                $urlToRedirect = preg_replace('/action=pdfGeneration&?/', '', $urlToRedirect); // To avoid infinite loop

                header('Location: ' . $urlToRedirect);
                exit;
            }

            require dol_buildpath('/saturne/core/tpl/documents/documents_action.tpl.php');
        } else if (strpos($parameters['context'], 'projectcard') !== false) {
            // The model set as default on the documents configuration page, PAPRIPACT when none is, and both PAPRIPACT
            // models: the card offers the one that is not the default too while the new layout replaces the former one
            $projectDocumentModels = [getDolGlobalString('DIGIRISKDOLIBARR_PROJECTDOCUMENT_DEFAULT_MODEL', 'papripact_a3_paysage_projectdocument'), 'papripact_a3_paysage_projectdocument', 'papripact_a3_synthesis_projectdocument'];
            if ($action == 'builddoc' && in_array(GETPOST('model'), $projectDocumentModels, true)) {
                require_once __DIR__ . '/digiriskdolibarrdocuments/projectdocument.class.php';

                $document = new ProjectDocument($this->db);

                $moduleNameLowerCase      = 'digiriskdolibarr';
                $permissiontoadd          = $user->hasRight('projet', 'creer');
                $moreParams['modulePart'] = 'project';

                require dol_buildpath('/saturne/core/tpl/documents/documents_action.tpl.php');
            }
        } else if (strpos($parameters['context'], 'projecttasktime') !== false) {
            if ($action == 'builddoc' && GETPOST('model', 'alpha') == 'timespent_projectdocument') {
                require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
                require_once __DIR__ . '/digiriskdolibarrdocuments/projectdocument.class.php';

                // time.php ne charge pas errors, d'ou les messages d'echec du modele affiches en
                // clair (ErrorCanNotCreateDir, ErrorRecordNotFound) sans ce chargement
                $langs->loadLangs(['errors', 'digiriskdolibarr@digiriskdolibarr']);

                // doActions passe avant que la page n'ait charge le projet : le formulaire de la
                // modale porte son id
                $project = new Project($this->db);
                if ($project->fetch(GETPOSTINT('projectid')) <= 0) {
                    setEventMessages($langs->trans('ErrorRecordNotFound'), [], 'errors');
                    return 0;
                }

                // documents_action.tpl.php travaille sur $object : ici le projet, pas la tache
                $object = $project;

                $document        = new ProjectDocument($this->db);
                $permissiontoadd = $user->hasRight('projet', 'lire');

                $moreParams = [
                    'modulePart'         => 'project',
                    'timeSpentUserIds'   => GETPOST('timespent_users', 'array:int'),
                    'timeSpentDateStart' => dol_mktime(0, 0, 0, GETPOSTINT('timespent_date_startmonth'), GETPOSTINT('timespent_date_startday'), GETPOSTINT('timespent_date_startyear')),
                    'timeSpentDateEnd'   => dol_mktime(23, 59, 59, GETPOSTINT('timespent_date_endmonth'), GETPOSTINT('timespent_date_endday'), GETPOSTINT('timespent_date_endyear'))
                ];

                require dol_buildpath('/saturne/core/tpl/documents/documents_action.tpl.php');
            }
        } elseif (preg_match('/ticketlist|thirdpartyticket|projectticket/', $parameters['context'])) {
			if ($action == 'list') {
				if (GETPOST('button_removefilter_x', 'alpha') || GETPOST('button_removefilter.x', 'alpha') || GETPOST('button_removefilter', 'alpha')) {
					$searchCategoryTicketList = GETPOST('search_category_ticket_list', 'array');
					if (is_array($searchCategoryTicketList) && !empty($searchCategoryTicketList)) {
						$_GET['search_category_ticket_list'] = array();
					} else {
						$_GET['search_category_ticket_list'] = '';
					}
				}
			}
		} elseif (strpos($parameters['context'], 'categorycard') !== false) {
            require_once __DIR__ . '/../class/preventionplan.class.php';
            require_once __DIR__ . '/../class/firepermit.class.php';
            require_once __DIR__ . '/../class/accident.class.php';
            require_once __DIR__ . '/../class/riskanalysis/risk.class.php';

            // Object put on the tag, or taken off it, from the list printed by addMoreCategoriesList()
            $taggedElement = self::TAGGED_ELEMENTS[$parameters['type'] ?? ''] ?? '';
            if ($taggedElement !== '' && in_array($action, ['add_object_into_category', 'unlink_object_from_category'], true)) {
                require_once dol_buildpath('/saturne/lib/object.lib.php');

                saturne_object_action_for_category('digiriskdolibarr', $taggedElement);
            }
        }
		if (!$error) {
			$this->results   = array('myreturn' => 999);
			$this->resprints = 'A text to show';
			return 0; // or return 1 to replace standard code
		} else {
            $this->errors[] = 'Error message';
            return -1;
		}
	}

    /**
     * Post a message of the native ticket card with files of the ticket on its mails (#5581)
     *
     * Runs Ticket::newMessage() as ticket/card.php does, on a TicketLinkedFilesMailer that adds the picked
     * files to every mail sent. Left to the standard code when no file is picked, when no mail is asked
     * for, or when the message is empty: newMessage() stops on its own check and the form comes back filled.
     * Sent as download links (#4650), the files need no help: their links are added at the end of the posted
     * message, and the standard code sends it.
     *
     * @param  Ticket $object Ticket of the card
     * @return int            0 when left to the standard code, 1 when done here
     */
    private function addMessageWithTicketFiles(Ticket $object): int
    {
        global $langs, $user;

        if (!GETPOSTINT('send_email') || !GETPOST('message') || !$user->hasRight('ticket', 'read')) {
            return 0;
        }

        require_once __DIR__ . '/../lib/digiriskdolibarr_ticket.lib.php';
        require_once __DIR__ . '/ticketlinkedfilesmailer.class.php';

        $linkedFiles = digiriskdolibarr_ticket_linked_files($object, GETPOST('linked_files', 'array') ?: []);
        if (empty($linkedFiles)) {
            return 0;
        }

        if (GETPOSTINT('linked_files_as_links') && $user->hasRight('ticket', 'write')) {
            $message = GETPOST('message', 'restricthtml');
            // newMessage() turns a text message into HTML only when it holds no HTML: the links would make it skip that
            if (!dol_textishtml($message)) {
                $message = dol_nl2br($message);
            }
            $_POST['message'] = $message . digiriskdolibarr_ticket_files_share_block($linkedFiles, digiriskdolibarr_ticket_files_share_links($object, $linkedFiles));
            return 0;
        }

        $mailer = new TicketLinkedFilesMailer($this->db);
        if ($mailer->fetch($object->id) <= 0) {
            return 0;
        }
        $mailer->linkedFiles = $linkedFiles;

        $messageAction = 'add_message';
        if ($mailer->newMessage($user, $messageAction, GETPOSTINT('private_message'), 0) <= 0) {
            setEventMessages($mailer->error, $mailer->errors, 'errors');
            return 1;
        }

        // The files are not tied to the message: the thread keeps their names in an event, as in the composer.
        if (!empty($mailer->linkedFilesSent)) {
            $langs->load('digiriskdolibarr@digiriskdolibarr');
            digiriskdolibarr_ticket_log_event($mailer, $langs->transnoentities('TicketFilesSentByMail', implode(', ', $mailer->linkedFilesSent)), implode("\n", $mailer->linkedFilesSent), 'DIGIRISKDOLIBARR_TICKET_LOG_MODIFICATIONS');
        }

        $backtopage = GETPOST('backtopage', 'alpha');
        header('Location: ' . (!empty($backtopage) ? $backtopage : DOL_URL_ROOT . '/ticket/card.php?track_id=' . urlencode($mailer->track_id)));
        exit;
    }

    /**
     * Overloading the formConfirm function : replacing the parent's function with the one below.
     *
     * Pose sur l'onglet Temps consomme d'un projet le bouton et la modale de generation du suivi
     * de temps en PDF. Ce hook est le seul point de la page qui soit hors du formulaire de la
     * liste : la modale y porte donc son propre formulaire, sans imbrication.
     *
     * @param  array  $parameters Hook metadata (context, etc...)
     * @param  object $object     The object to process
     * @return int                < 0 on error, 0 on success, 1 to replace standard code
     */
    public function formConfirm(array $parameters, $object): int
    {
        global $db, $form, $langs, $user;

        if (strpos($parameters['context'], 'projecttasktime') === false) {
            return 0;
        }

        $project = $parameters['projectstatic'] ?? null;
        if (!is_object($project) || $project->id <= 0 || !$user->hasRight('projet', 'lire')) {
            return 0;
        }

        // Le document couvre tout le projet : ne le proposer que sur l'onglet Temps consomme du
        // projet, pas sur celui d'une tache ou il promettrait le temps de la seule tache affichee
        if (GETPOSTINT('projectid') <= 0 && !GETPOST('project_ref', 'alpha')) {
            return 0;
        }

        $langs->loadLangs(['projects', 'digiriskdolibarr@digiriskdolibarr']);

        // Ne proposer que les personnes qui ont reellement saisi du temps sur ce projet : une
        // liste de tous les utilisateurs n'aurait aucun rapport avec le contenu du document
        $userIds = [];
        $sql     = 'SELECT DISTINCT et.fk_user';
        $sql    .= ' FROM ' . MAIN_DB_PREFIX . 'element_time as et';
        $sql    .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet_task as pt ON pt.rowid = et.fk_element';
        $sql    .= " WHERE et.elementtype = 'task'";
        $sql    .= ' AND pt.fk_projet = ' . (int) $project->id;
        $sql    .= ' AND et.fk_user > 0';

        $resql = $db->query($sql);
        if ($resql) {
            while ($obj = $db->fetch_object($resql)) {
                $userIds[] = (int) $obj->fk_user;
            }
            $db->free($resql);
        }

        if (empty($userIds)) {
            return 0;
        }

        if (!is_object($form)) {
            require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
            $form = new Form($db);
        }

        // Periode par defaut : le mois en cours, le cas le plus courant d'un releve de temps
        $now       = dol_getdate(dol_now());
        $dateStart = dol_mktime(0, 0, 0, GETPOSTINT('timespent_date_startmonth'), GETPOSTINT('timespent_date_startday'), GETPOSTINT('timespent_date_startyear'));
        $dateEnd   = dol_mktime(0, 0, 0, GETPOSTINT('timespent_date_endmonth'), GETPOSTINT('timespent_date_endday'), GETPOSTINT('timespent_date_endyear'));
        if (empty($dateStart)) {
            $dateStart = dol_get_first_day($now['year'], $now['mon']);
        }
        if (empty($dateEnd)) {
            $dateEnd = dol_get_last_day($now['year'], $now['mon']);
        }

        $selectedUsers = GETPOST('timespent_users', 'array:int');
        $formUrl       = $_SERVER['PHP_SELF'] . '?projectid=' . $project->id . (!empty($parameters['withproject']) ? '&withproject=1' : '');

        $out  = '<div class="tabsAction">';
        $out .= '<span class="butAction modal-open">';
        $out .= '<input type="hidden" class="modal-options" data-modal-to-open="digirisk-timespent-report-modal">';
        $out .= '<i class="fas fa-file-pdf paddingright"></i>' . $langs->trans('GenerateTimeSpentReport');
        $out .= '</span>';
        $out .= '</div>';

        // Le formulaire enveloppe la modale plutot que d'etre pose dedans : la mise en page de
        // .modal-container repose sur ses descendants directs
        $out .= '<form method="POST" action="' . $formUrl . '">';
        $out .= '<input type="hidden" name="token" value="' . newToken() . '">';
        $out .= '<input type="hidden" name="action" value="builddoc">';
        $out .= '<input type="hidden" name="model" value="timespent_projectdocument">';
        $out .= '<input type="hidden" name="projectid" value="' . $project->id . '">';
        $out .= '<input type="hidden" name="withproject" value="' . (!empty($parameters['withproject']) ? 1 : 0) . '">';

        $out .= '<div class="wpeo-modal modal-flex" id="digirisk-timespent-report-modal">';
        $out .= '<div class="modal-container wpeo-modal-event">';

        $out .= '<div class="modal-header">';
        $out .= '<h2 class="modal-title">' . $langs->trans('GenerateTimeSpentReport') . '</h2>';
        $out .= '<div class="modal-close"><i class="fas fa-times"></i></div>';
        $out .= '</div>';

        $out .= '<div class="modal-content">';
        $out .= '<table class="border centpercent">';

        $out .= '<tr><td class="titlefieldcreate">' . $langs->trans('Users') . '</td><td>';
        // select_dolusers n'honore $include que sous forme de tableau : une chaine ne filtre rien
        $out .= $form->select_dolusers($selectedUsers, 'timespent_users', 0, null, 0, $userIds, '', 0, 0, 0, '', 0, '', 'minwidth300 maxwidth500 widthcentpercentminusx', 0, 0, true);
        $out .= '<div class="opacitymedium">' . $langs->trans('TimeSpentReportUsersHelp') . '</div>';
        $out .= '</td></tr>';

        $out .= '<tr><td>' . $langs->trans('DateStart') . '</td><td>';
        $out .= $form->selectDate($dateStart, 'timespent_date_start', 0, 0, 1, '', 1, 0);
        $out .= '</td></tr>';

        $out .= '<tr><td>' . $langs->trans('DateEnd') . '</td><td>';
        $out .= $form->selectDate($dateEnd, 'timespent_date_end', 0, 0, 1, '', 1, 0);
        $out .= '</td></tr>';

        $out .= '</table>';
        $out .= '</div>';

        $out .= '<div class="modal-footer">';
        $out .= '<div class="wpeo-button button-grey modal-close"><span>' . $langs->trans('Cancel') . '</span></div>';
        $out .= '<button type="submit" class="wpeo-button button-blue"><span>' . $langs->trans('Generate') . '</span></button>';
        $out .= '</div>';

        $out .= '</div>';
        $out .= '</div>';
        $out .= '</form>';

        $this->resprints = $out;

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the addMoreActionsButtons function : replacing the parent's function with the one below
     *
     * @param array       $parameters Hook metadata (context, etc...)
     * @param object|null $object     The object to process
     *
     * @return int                    0 < on error, 0 on success, 1 to replace standard code
     */
    public function addMoreActionsButtons(array $parameters, ?object $object): int
    {
        global $conf, $langs, $user;

        // The Digirisk card has its own button, beside the accidents of the ticket
        if (strpos($parameters['context'], 'ticketcard') !== false && empty($parameters['digiriskTicketCard'])) {
            // The accident card reads the register itself (subject, message, place, date, #4284): the subject and the
            // message were put in the link unencoded, and an "&" or a long message broke it
            $urlParameters  = '&fk_ticket=' . ((int) $object->id);
            $urlParameters .= '&backtopageforcancel=' . urlencode($_SERVER['PHP_SELF'] . '?id=' . $object->id);

            $url   = dol_buildpath('digiriskdolibarr/view/accident/accident_card.php?action=create' . $urlParameters, 1);
            $label = $conf->browser->layout == 'classic' ? '<i class="fas fa-user-injured"></i>' . ' ' . $langs->trans('NewAccident') : '<i class="fas fa-user-injured fa-2x"></i>';
            print dolGetButtonAction($label, '', 'default', $url, '', $user->hasRight('digiriskdolibarr', 'accident', 'write'));
        }

        // Cycle of safety talks or one of its talks: open it in the mobile application
        $safetyTalkUrl = is_object($object) ? $this->safetyTalkAppUrl($parameters['context'], $object) : '';
        if (dol_strlen($safetyTalkUrl)) {
            $label = $conf->browser->layout == 'classic' ? '<i class="fas fa-comments"></i> ' . $langs->trans('SafetyTalkOpenInApp') : '<i class="fas fa-comments fa-2x"></i>';
            print dolGetButtonAction($label, '', 'default', $safetyTalkUrl, '', $user->hasRight('projet', 'lire'));
        }

        return 0; // or return 1 to replace standard code
    }

	/**
	 *  Overloading the doActions function : replacing the parent's function with the one below
	 *
	 * @param $parameters
	 * @return int
	 */
	public function emailElementlist($parameters)
	{
		global $conf, $user, $langs;

		$value = array();

		/* print_r($parameters); print_r($object); echo "action: " . $action; */
		if (isModEnabled('digiriskdolibarr') && strpos($parameters['context'], 'emailtemplates') !== false) {	    // do something only for the context 'somecontext1' or 'somecontext2'
			if ($user->hasRight('digiriskdolibarr', 'preventionplan', 'read')) {
				$value['preventionplan'] = '<i class="fas fa-info"></i>  ' . dol_escape_htmltag($langs->trans('PreventionPlan'));
			}
			if ($user->hasRight('digiriskdolibarr', 'firepermit', 'read')) {
				$value['firepermit'] = '<i class="fas fa-fire-alt"></i>  ' . dol_escape_htmltag($langs->trans('FirePermit'));
			}
			if ($user->hasRight('digiriskdolibarr', 'riskassessmentdocument', 'read')) {
				$value['riskassessmentdocument'] = '<i class="fas fa-exclamation-triangle"></i>  ' . dol_escape_htmltag($langs->trans('RiskAssessmentDocument'));
			}
		}

		if (true) {
			$this->results = $value;
			return 0; // or return 1 to replace standard code
		} else {
			$this->errors[] = 'Error message';
			return -1;
		}
	}

	/**
	 *  Overloading the doActions function : replacing the parent's function with the one below
	 *
	 * @param $parameters
	 * @return int
	 */
	public function redirectAfterConnection($parameters)
	{
		global $conf;

		$value = array();

		/* print_r($parameters); print_r($object); echo "action: " . $action; */
		if (strpos($parameters['context'], 'mainloginpage') !== false) {	    // do something only for the context 'somecontext1' or 'somecontext2'
			if ($conf->global->DIGIRISKDOLIBARR_REDIRECT_AFTER_CONNECTION > 0) {
				$value = dol_buildpath('/digiriskdolibarr/digiriskdolibarrindex.php?idmenu=1319&mainmenu=digiriskdolibarr&leftmenu=', 1);
			} else {
				$value = '';
			}
		}

		if (true) {
			$this->resprints = $value;
			return 0; // or return 1 to replace standard code
		} else {
			$this->errors[] = 'Error message';
			return -1;
		}
	}

    /**
     * Overloading the hookGetEntity function : replacing the parent's function with the one below
     *
     * @param  array $parameters Hook metadata (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function hookGetEntity(array $parameters): int
    {
        global $mc;

        if (preg_match('/digiriskstandardriskassessmentdocument|risklist|riskcard/', $parameters['context']) && in_array($parameters['element'], ['digiriskelement', 'riskassessment']) && getDolGlobalInt('DIGIRISKDOLIBARR_SHOW_SHARED_RISKS') && !empty($mc)) {
            $this->resprints = $mc->getEntity('risk', 1);
            return 1;
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the getActionsListWhere function : replacing the parent's function with the one below
     *
     * @param  array $parameters Hook metadata (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function getActionsListWhere(array $parameters): int
    {
        if (strpos($parameters['context'], 'digiriskstandardauditreportdocument') !== false) {
            $this->resprints = ' AND a.code = \'AC_AUDITREPORTDOCUMENT_GENERATE\'';
        }
        if (strpos($parameters['context'], 'digiriskstandardriskassessmentdocument') !== false) {
            $this->resprints = ' AND a.code = \'AC_RISKASSESSMENTDOCUMENT_GENERATE\'';
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the viewDictionaryFieldlist function : replacing the parent's function with the one below
     *
     * The Kanban column dictionary stores a translation key as label, so a column keeps its meaning in
     * every language. The generic dictionary page prints that key as is: translate it on the row it is
     * about to render, a label renamed by the admin coming back unchanged from trans().
     *
     * @param  array  $parameters Hook metadata (context, tabname, etc...)
     * @param  object $object     Dictionary line about to be displayed
     * @return int                0 < on error, 0 on success, 1 to replace standard code
     */
    public function viewDictionaryFieldlist(array $parameters, $object): int
    {
        global $langs;

        if (($parameters['tabname'] ?? '') == MAIN_DB_PREFIX . 'c_digiriskdolibarr_actionplan_column' && !empty($object->label)) {
            $object->label = $langs->trans($object->label);
        }

        return 0; // or return 1 to replace standard code
    }

    /**
	 *  Overloading the printFieldListFrom function : replacing the parent's function with the one below
	 *
	 * @param array $parameters metadatas (context, etc...)
	 * @param $object current object
	 * @return int
	 */
	public function printFieldListFrom($parameters, $object)
	{
		global $conf, $user, $langs;

        $sql = '';
		/* print_r($parameters); print_r($object); echo "action: " . $action; */
		// No join on categorie_ticket: the category filter is built with subqueries in printFieldListWhere().
		// Joining would return one row per category link, and the record count of the list (a COUNT(*) built
		// from this same request, with the GROUP BY stripped) would count those links instead of the tickets.

        if (preg_match('/preventionplanlist|firepermitlist/', $parameters['context'])) {
            // Only join the active resource: setDigiriskResources keeps previous ones with status = 0, they would duplicate the object row
            $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'digiriskdolibarr_digiriskresources as rs ON rs.ref = "ExtSociety" AND rs.object_type = "' . $this->db->escape($object->element) . '" AND rs.object_id = t.rowid AND rs.status = 1';
        }

        $this->resprints = $sql;
        return 0; // or return 1 to replace standard code
	}

    /**
     * Overloading the printFieldListSelect function : replacing the parent's function with the one below
     *
     * @param  array        $parameters Hook metadata (context, etc...)
     * @param  CommonObject $object     Current object
     * @return int                      0 < on error, 0 on success, 1 to replace standard code
     */
    public function printFieldListSelect(array $parameters, $object): int
    {
        $this->resprints = '';

        if (preg_match('/preventionplanlist|firepermitlist/', $parameters['context'])) {
            // The external company of a prevention plan or a fire permit is a digirisk resource, not a column of its table :
            // alias it as the generic list would alias a t.<key>, so the column can be sorted on
            $this->resprints = ', rs.element_id as extsociety';
        }

        if ($this->hasTaskRiskCotation($parameters['context'])) {
            require_once __DIR__ . '/riskanalysis/risk.class.php';

            $risk = new Risk($this->db);

            $this->resprints  = ', ' . $risk->getLastRiskAssessmentSqlField('cotation', 'ef.fk_risk') . ' as risk_cotation';
            $this->resprints .= ', ' . $risk->getLastRiskAssessmentSqlField('method', 'ef.fk_risk') . ' as risk_cotation_method';
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Check if the page is the native task list, with the cotation of the risk of the tasks
     *
     * The cotation is the one of the risk the task is linked to: no cotation without that link, nor without the right
     * to read the risks.
     *
     * @param  string $context Hook context of the page
     * @return bool            True if the list shows the cotation of the risks
     */
    private function hasTaskRiskCotation(string $context): bool
    {
        global $arrayfields, $user;

        return in_array('tasklist', explode(':', $context), true) && !empty($arrayfields['ef.fk_risk']) && $user->hasRight('digiriskdolibarr', 'risk', 'read');
    }

    /**
     * Get the level of the cotation scale the task list is filtered on
     *
     * @return int Level of the scale or Risk::COTATION_NOT_ASSESSED, 0 or -1 when the list is not filtered on it
     */
    private function getTaskRiskCotationFilter(): int
    {
        // The button removing the filters of the list posts them with it
        if (GETPOST('button_removefilter_x', 'alpha') || GETPOST('button_removefilter.x', 'alpha') || GETPOST('button_removefilter', 'alpha')) {
            return 0;
        }

        return GETPOSTINT('search_risk_cotation');
    }

    /**
     * Overloading the printFieldListSearch function : replacing the parent's function with the one below
     *
     * When enabled in the setup of the object (off by default), a number alone in the reference filter of the
     * prevention plan and fire permit lists finds the record carrying that number, not every reference
     * containing it: 1 gives PP1, not PP11 or PP21. Any other text keeps the standard "contains" search.
     *
     * @param  array        $parameters Hook metadata (context, key and value of the search criteria)
     * @param  CommonObject $object     Listed object
     * @return int                      0 to keep the standard criteria, 1 to replace it
     */
    public function printFieldListSearch(array $parameters, $object): int
    {
        $this->resprints = '';

        if (preg_match('/preventionplanlist|firepermitlist/', $parameters['context']) && $parameters['key'] == 'ref'
            && getDolGlobalInt('DIGIRISKDOLIBARR_' . dol_strtoupper($object->element) . '_SEARCH_REF_BY_NUMBER')
            && preg_match('/^\s*0*(\d+)\s*$/', (string) $parameters['val'], $matches)) {
            // The number closes the reference, after its prefix (PP, FP or a custom mask) and any leading zero
            $this->resprints = ' AND ' . $this->db->regexpsql('t.ref', '(^|[^0-9])0*' . $matches[1] . '$', 1);

            return 1;
        }

        if (preg_match('/preventionplanlist|firepermitlist/', $parameters['context']) && $parameters['key'] == 'signatures') {
            require_once __DIR__ . '/../lib/digiriskdolibarr_signature.lib.php';

            $this->resprints = digiriskSignatureStateSqlFilter($this->db, (string) $parameters['val'], $object->element);

            return 1;
        }

        // An accident saved without a type is a work accident: the work accident filter takes them too
        if (preg_match('/accidentlist/', $parameters['context']) && $parameters['key'] == 'accident_type' && (string) $parameters['val'] === '0') {
            $this->resprints = " AND (t.accident_type IS NULL OR t.accident_type = '0')";

            return 1;
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the saturneSetVarsFromFetchObj function : replacing the parent's function with the one below
     *
     * @param  array  $parameters Hook metadata (context, etc...)
     * @param  object $object     Current object
     * @return int                0 < on error, 0 on success, 1 to replace standard code
     * @throws Exception
     */
    public function saturneSetVarsFromFetchObj(array $parameters, object $object): int
    {
        global $conf;

        if (preg_match('/preventionplanlist|firepermitlist/', $parameters['context'])) {
            // Load Saturne libraries
            dol_include_once('/saturne/class/saturnesignature.class.php');

            $signatory = new SaturneSignature($this->db, 'digiriskdolibarr', $object->element);

            // One query per row rather than one per attendant column : with an empty role, fetchSignatory()
            // returns every signatory of the object indexed by role, which is exactly one entry per column
            $signatories = $signatory->fetchSignatory('', $object->id, $object->element);

            $conf->cache['riskObjectListSignatories'] = is_array($signatories) ? $signatories : [];
        }

        if (preg_match('/accidentlist/', $parameters['context'])) {
            // The victim is shown in its own column and counts in the progress of the accident: load it once per row
            $victim = $object->getUserVictim();

            $conf->cache['accidentListVictim']   = $victim;
            $conf->cache['accidentListProgress'] = $object->getProgress($victim);
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the saturnePrintFieldListLoopObject function : replacing the parent's function with the one below
     *
     * @param  array  $parameters Hook metadata (context, etc...)
     * @param  object $object     Current object
     * @return int                0 < on error, 0 on success, 1 to replace standard code
     */
    public function saturnePrintFieldListLoopObject(array $parameters, object $object): int
    {
        global $conf, $langs;

        if (preg_match('/preventionplanlist|firepermitlist/', $parameters['context'])) {
            // Load Dolibarr libraries
            require_once DOL_DOCUMENT_ROOT . '/user/class/user.class.php';
            require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';

            // Load DigiriskDolibarr libraries
            require_once __DIR__ . '/../lib/digiriskdolibarr_signature.lib.php';

            $out = [];
            $key = $parameters['key'];

            if ($key == 'signatures') {
                $out[$key] = digiriskGetSignatureStateBadge($object, $conf->cache['riskObjectListSignatories'] ?? []);
            } elseif (in_array($key, ['date_start', 'date_end'])) {
                // Both dates carry the hour the intervention starts and ends, which the generic date renderer drops
                $out[$key] = dol_print_date($object->$key, 'dayhour', 'tzserver');
            } elseif (!empty($conf->cache['riskObjectListSignatories'][$key])) {
                // Attendant columns : one column per role of the dictionary, a role can hold several attendants
                $links = [];
                foreach ($conf->cache['riskObjectListSignatories'][$key] as $signatory) {
                    $attendantId   = (int) $signatory->element_id;
                    $attendantType = ($signatory->element_type == 'user' ? 'user' : 'socpeople');
                    if ($attendantId <= 0) {
                        continue;
                    }

                    // The same user or contact is usually signatory of several prevention plans : fetch it once per page
                    if (!isset($conf->cache['riskObjectListAttendants'][$attendantType][$attendantId])) {
                        $attendant = ($attendantType == 'user' ? new User($this->db) : new Contact($this->db));

                        $conf->cache['riskObjectListAttendants'][$attendantType][$attendantId] = ($attendant->fetch($attendantId) > 0 ? $attendant : null);
                    }

                    $attendant = $conf->cache['riskObjectListAttendants'][$attendantType][$attendantId];
                    if ($attendant instanceof CommonObject) {
                        $links[] = '<span class="nowraponall">' . digiriskGetSignatureStateIcon($signatory, $object->status == $object::STATUS_DRAFT) . $attendant->getNomUrl(1) . '</span>';
                    }
                }

                $out[$key] = implode('<br>', $links);
            }

            $this->results = $out;
        }

        if (preg_match('/accidentlist/', $parameters['context'])) {
            $out = [];
            $key = $parameters['key'];

            // The generic list falls back on the value of the field when a hook gives an empty one: these columns have
            // no field of their own, a non-breaking space keeps an empty cell empty
            switch ($key) {
                case 'fk_element':
                    $out[$key] = $this->getAccidentLocationNomUrl($object) ?: '&nbsp;';
                    break;
                case 'accident_type':
                    // An accident saved without a type is a work accident
                    $out[$key] = $langs->trans($object->accident_type == 1 ? 'CommutingAccident' : 'WorkAccidentStatement');
                    break;
                case 'accident_date':
                    // We suppose dates without time are always gmt (storage of course + output)
                    $out[$key] = dol_print_date($object->accident_date, 'dayhour', 'tzserver') ?: '&nbsp;';
                    break;
                case 'victim':
                    $victim    = $conf->cache['accidentListVictim'] ?? null;
                    $out[$key] = ($victim instanceof User && $victim->id > 0) ? $victim->getNomUrl(-1) : '&nbsp;';
                    break;
                case 'progress':
                    $progress  = (int) round($conf->cache['accidentListProgress'] ?? 0);
                    $out[$key] = '<div class="accident-progress' . ($progress >= 100 ? ' accident-progress--complete' : '') . '">';
                    $out[$key] .= '<progress class="accident-progress__bar" max="100" value="' . $progress . '"></progress>';
                    $out[$key] .= '<span class="accident-progress__value">' . $progress . '&nbsp;%</span>';
                    $out[$key] .= '</div>';
                    break;
            }

            $this->results = $out;
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Get the link to the place of an accident: a GP/UT or the society, a third party or a free text
     *
     * The GP/UT, the society and the third parties are fetched once per page, several accidents often share them
     *
     * @param  Accident $accident Accident
     * @return string             Link to the place, its text for a free one, empty when it is not filled in
     * @throws Exception
     */
    private function getAccidentLocationNomUrl(Accident $accident): string
    {
        global $conf;

        switch ($accident->external_accident) {
            case 1:
                if ($accident->fk_standard > 0) {
                    if (!isset($conf->cache['accidentListStandard'])) {
                        $digiriskStandard = new DigiriskStandard($this->db);
                        $digiriskStandard->fetch(getDolGlobalInt('DIGIRISKDOLIBARR_ACTIVE_STANDARD'));

                        $conf->cache['accidentListStandard'] = $digiriskStandard;
                    }

                    return $conf->cache['accidentListStandard']->getNomUrl(1, 'blank', 0, '', -1, 1);
                }
                if ($accident->fk_element > 0) {
                    if (!isset($conf->cache['accidentListElements'][$accident->fk_element])) {
                        $digiriskElement = new DigiriskElement($this->db);

                        $conf->cache['accidentListElements'][$accident->fk_element] = ($digiriskElement->fetch($accident->fk_element) > 0 ? $digiriskElement : null);
                    }

                    $digiriskElement = $conf->cache['accidentListElements'][$accident->fk_element];

                    return $digiriskElement instanceof DigiriskElement ? $digiriskElement->getNomUrl(1, 'blank', 0, '', -1, 1) : '';
                }
                break;
            case 2:
                if ($accident->fk_soc > 0) {
                    require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';

                    if (!isset($conf->cache['accidentListThirdparties'][$accident->fk_soc])) {
                        $thirdparty = new Societe($this->db);

                        $conf->cache['accidentListThirdparties'][$accident->fk_soc] = ($thirdparty->fetch($accident->fk_soc) > 0 ? $thirdparty : null);
                    }

                    $thirdparty = $conf->cache['accidentListThirdparties'][$accident->fk_soc];

                    return $thirdparty instanceof Societe ? getNomUrlSociety($thirdparty, 1, 'blank') : '';
                }
                break;
            case 3:
                return dol_htmlentitiesbr((string) $accident->accident_location);
        }

        return '';
    }

	/**
	 *  Overloading the printFieldListWhere function : replacing the parent's function with the one below
	 *
	 * @param array $parameters metadatas (context, etc...)
	 * @param $object current object
	 * @return int
	 */
	public function printFieldListWhere($parameters, $object)
	{
        global $conf;

        // The same instance carries the result of every hook method : a value left by printFieldListFrom
        // would be appended to the WHERE clause of the request
        $this->resprints = '';

        if (preg_match('/preventionplanlist|firepermitlist/', $parameters['context'])) {
            // Filter on the external company, joined as rs by printFieldListFrom. The empty entry of the
            // search select posts -1, so only a real third party id is turned into a criteria
            $extSocietyId = (int) ($parameters['search']['extsociety'] ?? 0);
            if ($extSocietyId > 0) {
                $this->resprints = ' AND rs.element_id = ' . $extSocietyId;
            }
        }

        if (preg_match('/accidentlist/', $parameters['context'])) {
            // Accidents tab of a GP/UT: kept out of the search criteria, removing the filters of the list must not lift it
            if (!empty($conf->cache['accidentListElementId'])) {
                $this->resprints .= ' AND t.fk_element = ' . ((int) $conf->cache['accidentListElementId']);
            }

            // Work stops and register have no column in the accident table
            if (!empty($parameters['search']['workstop'])) {
                $this->resprints .= $object->getWorkStopSqlFilter($parameters['search']['workstop']);
            }
            if (($parameters['search']['register'] ?? '') == Accident::WITH_REGISTER_FILTER) {
                $this->resprints .= ' AND t.fk_ticket > 0';
            } elseif (($parameters['search']['register'] ?? '') == Accident::WITHOUT_REGISTER_FILTER) {
                $this->resprints .= ' AND (t.fk_ticket IS NULL OR t.fk_ticket <= 0)';
            }
        }

		if (preg_match('/ticketlist|thirdpartyticket|projectticket/', $parameters['context'])) {
			$searchCategoryTicketSqlList = array();
			$searchCategoryTicketList = GETPOST('search_category_ticket_list');
            $sql                      = '';
			if (is_array($searchCategoryTicketList) && !empty($searchCategoryTicketList)) {
				foreach ($searchCategoryTicketList as $searchCategoryTicket) {
					if (intval($searchCategoryTicket) == -2) {
						$searchCategoryTicketSqlList[] = "t.rowid NOT IN (SELECT fk_ticket FROM " . MAIN_DB_PREFIX . "categorie_ticket)";
					} elseif (intval($searchCategoryTicket) > 0) {
						$searchCategoryTicketSqlList[] = "t.rowid IN (SELECT fk_ticket FROM " . MAIN_DB_PREFIX . "categorie_ticket WHERE fk_categorie = " . ((int)$searchCategoryTicket) . ")";
					}
				}
				if (!empty($searchCategoryTicketSqlList)) {
					$sql = " AND (" . implode(' AND ', $searchCategoryTicketSqlList) . ")";
				}
			} else {
				if (!empty($searchCategoryTicketList) && $searchCategoryTicketList > 0) {
					$sql = " AND t.rowid IN (SELECT fk_ticket FROM " . MAIN_DB_PREFIX . "categorie_ticket WHERE fk_categorie = " . ((int) $searchCategoryTicketList) . ")";
				}
				if ($searchCategoryTicketList == -2) {
					$sql = " AND t.rowid NOT IN (SELECT fk_ticket FROM " . MAIN_DB_PREFIX . "categorie_ticket)";
				}
			}
			// No GROUP BY: the subqueries above never duplicate a ticket, and a GROUP BY here would be
			// stripped from the COUNT(*) request of the list, giving a wrong number of records and phantom pages.

            $this->resprints = $sql;
		}

        // Task::getTasksArray() runs this hook too, without any object, on a request that does not join the extrafields:
        // a module calling it on the page of the list got a technical error
        if ($object instanceof Task && $this->hasTaskRiskCotation($parameters['context'])) {
            require_once __DIR__ . '/riskanalysis/risk.class.php';

            $cotationLevel = $this->getTaskRiskCotationFilter();

            $this->resprints = (new Risk($this->db))->getCotationSqlFilter($cotationLevel, 'ef.fk_risk');
            if ($cotationLevel == Risk::COTATION_NOT_ASSESSED) {
                // A task without any risk has no risk to assess
                $this->resprints .= ' AND ef.fk_risk > 0';
            }
        }

        return 0; // or return 1 to replace standard code
	}


	/**
	 *  Overloading the printFieldPreListTitle function : replacing the parent's function with the one below
	 *
	 * @param Hook $parameters metadatas (context, etc...)
	 * @param $object current object
	 * @return int
	 */
	public function printFieldPreListTitle($parameters, $object)
	{
		global $conf, $db, $user, $langs;

		/* print_r($parameters); print_r($object); echo "action: " . $action; */
		if (preg_match('/ticketlist|thirdpartyticket|projectticket/', $parameters['context'])) {        // do something only for the context 'somecontext1' or 'somecontext2'
			require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';

			$form = new Form($db);

			// Filter on categories
			$moreforfilter = '';
			if (!empty($conf->categorie->enabled) && $user->hasRight('categorie', 'lire')) {
				$moreforfilter .= '<div class="divsearchfield">';
				$moreforfilter .= img_picto($langs->trans('Categories'), 'category', 'class="pictofixedwidth"');
				$categoriesTicketArr = $form->select_all_categories(Categorie::TYPE_TICKET, '', '', 64, 0, 1);
				$categoriesTicketArr[-2] = '- ' . $langs->trans('NotCategorized') . ' -';
				$searchCategoryTicketList = GETPOST('search_category_ticket_list');
				if (is_array($searchCategoryTicketList) && !empty($searchCategoryTicketList)) {
					$searchCategoryTicket = GETPOST('search_category_ticket_list', 'array');
				} else {
					$searchCategoryTicket = array($searchCategoryTicketList);
				}
				$moreforfilter .= Form::multiselectarray('search_category_ticket_list', $categoriesTicketArr, $searchCategoryTicket, 0, 0, 'minwidth300', 0, 0, '', '', $langs->transnoentitiesnoconv('Categories'));
				$moreforfilter .= '</div>';
			}

            // Excel export of every ticket matching the filters, the way the list sorts them
            if ($user->hasRight('ticket', 'read') && file_exists(dol_buildpath('/saturne/class/saturnexlsxexport.class.php'))) {
                dol_include_once('/saturne/class/saturnexlsxexport.class.php');

                $moreforfilter .= '<div class="divsearchfield">';
                $moreforfilter .= SaturneXlsxExport::getListExportButton(array_filter(['socid' => GETPOSTINT('socid'), 'projectid' => GETPOSTINT('projectid')]), '');
                $moreforfilter .= '</div>';
            }
		}

        if (preg_match('/accidentlist/', $parameters['context'])) {
            // The accident list keeps its criteria in $search, the work stops and the register hold no column of their own
            global $search;

            $form = new Form($db);

            $workStopFilterLabels = [
                Accident::ANY_WORK_STOP_FILTER => $langs->transnoentities('AccidentWithDIAT'),
                Accident::NO_WORK_STOP_FILTER  => $langs->transnoentities('AccidentWithoutDIAT')
            ];
            foreach (array_keys(Accident::WORK_STOP_DURATION_LIMITS) as $workStopBucket) {
                $workStopFilterLabels[$workStopBucket] = $langs->transnoentities(ucfirst($workStopBucket));
            }
            $registerFilterLabels = [
                Accident::WITH_REGISTER_FILTER    => $langs->transnoentities('AccidentWithRegister'),
                Accident::WITHOUT_REGISTER_FILTER => $langs->transnoentities('AccidentWithoutRegister')
            ];

            $moreforfilter  = '<div class="divsearchfield">' . $langs->trans('WorkStopDuration') . ' ';
            $moreforfilter .= $form->selectarray('search_workstop', $workStopFilterLabels, $search['workstop'] ?? '', 1, 0, 0, '', 0, 0, 0, '', 'maxwidth200');
            $moreforfilter .= '</div>';
            $moreforfilter .= '<div class="divsearchfield">' . $langs->trans('AccidentRegister') . ' ';
            $moreforfilter .= $form->selectarray('search_register', $registerFilterLabels, $search['register'] ?? '', 1, 0, 0, '', 0, 0, 0, '', 'maxwidth200');
            $moreforfilter .= '</div>';
        }

        $this->resprints = $moreforfilter ?? '';
        return 0; // or return 1 to replace standard code
	}

    /**
     * Overloading the printFieldListFooter function : replacing the parent's function with the one below
     *
     * @param  array        $parameters Hook metadata (context, etc...)
     * @param  CommonObject $object     Current object
     * @return int                      0 < on error, 0 on success, 1 to replace standard code
     */
    public function printFieldListFooter($parameters, $object): int
    {
        global $langs;

        if ($this->ticketXlsxExportBufferLevel > 0 && preg_match('/ticketlist|thirdpartyticket|projectticket/', $parameters['context']) && $object instanceof Ticket) {
            require_once __DIR__ . '/digiriskticketexport.class.php';

            // The query of the list without its paging: every ticket matching the filters, in the order of the list
            $ticketIds = [];
            $resql     = $this->db->query(preg_replace('/\s+LIMIT\s+\d+(\s*,\s*\d+)?(\s+OFFSET\s+\d+)?\s*$/i', '', (string) $parameters['sql']));
            if ($resql) {
                while ($obj = $this->db->fetch_object($resql)) {
                    $ticketIds[] = (int) $obj->rowid;
                }
                $this->db->free($resql);
            }

            // The page built so far is dropped, the workbook goes out in its place
            while (ob_get_level() >= $this->ticketXlsxExportBufferLevel) {
                ob_end_clean();
            }

            $export = new DigiriskTicketExport($this->db);
            $export->addTicketListFilters($object);
            $export->export(array_values(array_unique($ticketIds)), $langs->transnoentities('TicketXlsxTitle') . '_' . dol_print_date(dol_now(), 'dayhourlog'));

            $this->db->close();
            exit;
        }

        return 0;
    }

	/**
	 *  Overloading the printFieldListSearchParam function : replacing the parent's function with the one below
	 *
	 * @param array<string, mixed> $parameters metadatas (context, etc...)
	 * @param $object current object
	 * @return int
	 */
	public function printFieldListSearchParam($parameters, $object)
	{
		global $conf, $db, $user, $langs;

        $param = '';
		/* print_r($parameters); print_r($object); echo "action: " . $action; */
		if (preg_match('/ticketlist|thirdpartyticket|projectticket/', $parameters['context'])) {        // do something only for the context 'somecontext1' or 'somecontext2'
			$searchCategoryTicketList = GETPOST('search_category_ticket_list');
			if (is_array($searchCategoryTicketList) && !empty($searchCategoryTicketList)) {
				foreach ($searchCategoryTicketList as $searchCategoryTicket) {
					$param .= "&search_category_ticket_list[]=" . urlencode($searchCategoryTicket);
				}
			} elseif (!empty($searchCategoryTicketList)) {
				$param = "&search_category_ticket_list=" . urlencode($searchCategoryTicketList);
			}
		}

        if ($this->hasTaskRiskCotation($parameters['context']) && !in_array($this->getTaskRiskCotationFilter(), [0, -1], true)) {
            $param = '&search_risk_cotation=' . $this->getTaskRiskCotationFilter();
        }

		if (true) {
			$this->resprints = $param;
			return 0; // or return 1 to replace standard code
		} else {
			$this->errors[] = 'Error message';
			return -1;
		}
	}

    /**
     * Overloading the getNomUrl function : replacing the parent's function with the one below
     *
     * The links to a ticket lead to its Digirisk card from the list of the registers, and everywhere once the tickets are
     * browsed with that card (#6173)
     *
     * @param  array       $parameters Hook metadata (context, etc...), getnomurl being a reference to the link
     * @param  object|null $object     The object to process
     * @return int                     0 < on error, 0 on success, 1 to replace standard code
     */
    public function getNomUrl(array $parameters, ?object $object): int
    {
        if (!$object instanceof Ticket || $object->id <= 0 || empty($parameters['getnomurl'])) {
            return 0;
        }

        require_once __DIR__ . '/../lib/digiriskdolibarr_ticket_card.lib.php';

        if (digiriskdolibarr_ticket_card_in_use() || $this->isDigiriskTicketList($parameters['context'])) {
            $ticketCardUrl           = digiriskdolibarr_ticket_tab_urls((int) $object->id)['tabTicket'];
            $parameters['getnomurl'] = str_replace('href="' . DOL_URL_ROOT . '/ticket/card.php?id=' . (int) $object->id, 'href="' . $ticketCardUrl, $parameters['getnomurl']);
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the moreHtmlRef function : replacing the parent's function with the one below
     *
     * @param  array       $parameters Hook metadata (context, etc...)
     * @param  object|null $object     The object to process
     * @return int                     0 < on error, 0 on success, 1 to replace standard code
     */
    public function moreHtmlRef(array $parameters, $object): int
    {
        global $langs, $user;

        // The native ticket card leads to the Digirisk one, under the ref of its banner (#5644)
        if (preg_match('/\bticketcard\b/', $parameters['context']) && $object instanceof Ticket && $object->id > 0 && $user->hasRight('ticket', 'read')) {
            $digiriskCardUrl = dol_buildpath('/digiriskdolibarr/view/ticket/ticket_card.php', 1) . '?id=' . (int) $object->id;

            $this->resprints  = '<div class="refidno">';
            $this->resprints .= '<a href="' . dol_escape_htmltag($digiriskCardUrl) . '">' . img_picto('', 'digiriskdolibarr_color@digiriskdolibarr', 'class="pictofixedwidth"') . $langs->trans('TicketOpenDigiriskCard') . '</a>';
            $this->resprints .= '</div>';
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the formBuilddocOptions function : options of a generation, in the form of the documents box
     *
     * The risk assessment document takes the registers of the period ticked here, all of them otherwise - issue #2817. A
     * row of the box, so that the background generation of Saturne posts it with the model. The range starts on the
     * audit dates of the document when they are filled in
     *
     * @param  array $parameters Hook metadata (context, colspan, modulepart, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function formBuilddocOptions(array $parameters): int
    {
        global $db, $langs;

        // The page of the risk assessment document only: Saturne passes the module alone as modulepart, the same for the
        // other documents of the company (legal display, audit report...)
        if (!preg_match('/\bdigiriskstandardriskassessmentdocument\b/', $parameters['context'] ?? '')) {
            return 0;
        }

        $auditStartDate = getDolGlobalString('DIGIRISKDOLIBARR_RISKASSESSMENTDOCUMENT_AUDIT_START_DATE');
        $auditEndDate   = getDolGlobalString('DIGIRISKDOLIBARR_RISKASSESSMENTDOCUMENT_AUDIT_END_DATE');
        $registerStart  = dol_strlen($auditStartDate) ? dol_stringtotime($auditStartDate . ' 00:00:00', 0) : dol_get_first_day((int) date('Y'));
        $registerEnd    = dol_strlen($auditEndDate) ? dol_stringtotime($auditEndDate . ' 00:00:00', 0) : dol_now();

        require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';

        $form = new Form($db);

        $this->resprints  = '<tr class="oddeven risk-assessment-document-options">';
        $this->resprints .= '<td colspan="' . ((int) ($parameters['colspan'] ?? 1)) . '">';
        $this->resprints .= '<span class="marginrightonly">' . $langs->trans('RiskAssessmentDocumentRegistersDateRange') . '</span>';
        $this->resprints .= '<input type="checkbox" id="registerdaterange" name="registerdaterange">';
        $this->resprints .= '<label for="registerdaterange" class="marginrightonly">' . $langs->trans('UseDateRange') . '</label> ';
        $this->resprints .= $langs->trans('From') . ' ' . $form->selectDate($registerStart, 'registerdatestart');
        $this->resprints .= ' ' . $langs->trans('At') . ' ' . $form->selectDate($registerEnd, 'registerdateend');
        $this->resprints .= '</td></tr>';

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the formObjectOptions function : replacing the parent's function with the one below
     *
     * @param  array     $parameters Hook metadata (context, etc...)
     * @return int                   0 < on error, 0 on success, 1 to replace standard code
     * @throws Exception
     */
    public function formObjectOptions(array $parameters, $object, $action): int
    {
        global $extrafields, $langs;

        if (strpos($parameters['context'], 'projecttaskcard') !== false && $object instanceof Task) {
            $picto            = img_picto('', 'digiriskdolibarr_color@digiriskdolibarr', 'class="pictoModule"');
            $extraFieldsNames = ['fk_risk', 'fk_preventionplan', 'fk_firepermit', 'fk_accident', 'fk_accidentinvestigation'];
            foreach ($extraFieldsNames as $extraFieldsName) {
                $extrafields->attributes['projet_task']['label'][$extraFieldsName] = $picto . $langs->transnoentities($extrafields->attributes['projet_task']['label'][$extraFieldsName]);
            }
        }

        if (strpos($parameters['context'], 'ticketcard') !== false) {
            $picto = img_picto('', 'digiriskdolibarr_color@digiriskdolibarr', 'class="pictoModule"');
            foreach ($extrafields->attributes['ticket']['label'] as $key => $value) {
                if (strpos($key, 'digiriskdolibarr_') === false) {
                    continue; // Goes to the next element if 'digiriskdolibarr_' is not found
                }
                $extrafields->attributes['ticket']['label'][$key] = $picto . $langs->transnoentities($value);
            }
        }

        // A cycle of safety talks, or one of its talks, says so on its card, with the way to its mobile screen
        if (!in_array($action, ['create', 'edit'], true) && is_object($object)) {
            $safetyTalkUrl = $this->safetyTalkAppUrl($parameters['context'], $object);
            if (dol_strlen($safetyTalkUrl)) {
                $picto = img_picto('', 'digiriskdolibarr_color@digiriskdolibarr', 'class="pictoModule"');
                $this->resprints = '<tr><td class="titlefield">' . $picto . $langs->trans($object instanceof Task ? 'SafetyTalk' : 'SafetyTalkCycle') . '</td>';
                $this->resprints .= '<td><a href="' . dol_escape_htmltag($safetyTalkUrl) . '"><i class="fas fa-comments pictofixedwidth"></i>' . $langs->trans('SafetyTalkOpenInApp') . '</a></td></tr>';
            }
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Mobile screen of a cycle of safety talks (a project with the CAUSERIE tag) or of one of its talks
     * (a task of such a project), from its Dolibarr card.
     *
     * @param  string $context Hook contexts of the page
     * @param  object $object  Project or task shown
     * @return string          URL of the screen, empty when the object is no safety talk
     */
    private function safetyTalkAppUrl(string $context, object $object): string
    {
        global $db, $langs;

        $isProject = strpos($context, 'projectcard') !== false && $object instanceof Project;
        $isTask    = strpos($context, 'projecttaskcard') !== false && $object instanceof Task;
        if ((!$isProject && !$isTask) || $object->id <= 0 || !isModEnabled('project')) {
            return '';
        }

        require_once __DIR__ . '/../lib/digiriskdolibarr_feature.lib.php';
        if (!digiriskdolibarr_feature_enabled('safetytalk')) {
            return '';
        }

        require_once __DIR__ . '/../lib/digiriskdolibarr_safetytalk.lib.php';

        $cycle = $object;
        if ($isTask) {
            $cycle = new Project($db);
            if ($cycle->fetch((int) $object->fk_project) <= 0) {
                return '';
            }
        }
        if (!digiriskSafetyTalkIsCycle($db, $cycle)) {
            return '';
        }

        // The cards of the core do not load the translations of the module
        $langs->load('digiriskdolibarr@digiriskdolibarr');

        return $isTask
            ? dol_buildpath('/digiriskdolibarr/view/safetytalk/safetytalk_card.php', 1) . '?id=' . $object->id
            : dol_buildpath('/digiriskdolibarr/view/safetytalk/safetytalk_project.php', 1) . '?id=' . $object->id;
    }

    /**
     * Overloading the showInputExtraField function : replacing the parent's function with the one below
     *
     * A risk has no label: the task risk selector only showed "RK1", and the same ref of two shared entities
     * could not be told apart. Each option is labelled with its danger category and its parent element instead.
     *
     * @param  array $parameters Hook metadata (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function showInputExtraField(array $parameters): int
    {
        global $form;

        if ($parameters['key'] != 'fk_risk' || $parameters['extrafieldsobjectkey'] != 'projet_task' || $parameters['mode'] == 1 || !is_object($form)) {
            return 0;
        }

        require_once __DIR__ . '/riskanalysis/risk.class.php';

        $value = (int) $parameters['value'];

        $sql  = 'SELECT r.rowid, r.ref, r.category, r.type, e.ref AS element_ref, e.label AS element_label';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_risk AS r';
        $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'digiriskdolibarr_digiriskelement AS e ON e.rowid = r.fk_element';
        $sql .= ' WHERE r.entity IN (' . getEntity('risk') . ')';
        $sql .= ' AND (r.status > ' . Risk::STATUS_DELETED . ($value > 0 ? ' OR r.rowid = ' . $value : '') . ')';
        $sql .= ' ORDER BY r.rowid';

        $resql = $this->db->query($sql);
        if (!$resql) {
            return 0; // Fall back on the standard selector
        }

        $dangerCategories = [];
        $risks            = [];
        while ($obj = $this->db->fetch_object($resql)) {
            if (!isset($dangerCategories[$obj->type])) {
                $dangerCategories[$obj->type] = array_column(Risk::getDangerCategories($obj->type), 'name', 'position');
            }

            $label = $obj->ref;
            if (isset($dangerCategories[$obj->type][$obj->category])) {
                $label .= ' - ' . $dangerCategories[$obj->type][$obj->category];
            }
            if (!empty($obj->element_ref)) {
                $label .= ' (' . $obj->element_ref . ' - ' . $obj->element_label . ')';
            }
            $risks[$obj->rowid] = $label;
        }
        $this->db->free($resql);

        $keyPrefix = $parameters['keyprefix'];
        if (!preg_match('/options_$/', $keyPrefix)) {
            $keyPrefix .= 'options_';
        }

        $this->resprints = $form->selectarray($keyPrefix . $parameters['key'] . $parameters['keysuffix'], $risks, $value, 1, 0, 0, '', 0, 0, 0, '', $parameters['morecss'], 1);

        return 1;
    }

    /**
     * Overloading the printFieldListOption function : replacing the parent's function with the one below
     *
     * @param  array        $parameters Hook metadata (context, etc...)
     * @param  CommonObject $object     Current object
     * @return int                      0 < on error, 0 on success, 1 to replace standard code
     */
    public function printFieldListOption(array $parameters, $object): int
    {
        global $extrafields, $form, $langs;

        $this->resprints = '';

        if ($this->hasTaskRiskCotation($parameters['context']) && !empty($parameters['arrayfields']['digirisk.risk_cotation']['checked'])) {
            require_once __DIR__ . '/riskanalysis/risk.class.php';

            $risk                                       = new Risk($this->db);
            $cotationLabels                             = array_map(static fn (array $cotation): string => $cotation['label'], $risk->getCotations());
            $cotationLabels[Risk::COTATION_NOT_ASSESSED] = $langs->transnoentities('RisksNotAssessed');

            $this->resprints = '<td class="liste_titre">' . $form->selectarray('search_risk_cotation', $cotationLabels, $this->getTaskRiskCotationFilter(), 1, 0, 0, '', 0, 0, 0, '', 'maxwidth100') . '</td>';
        }

        if (preg_match('/tasklist|projecttaskscard/', $parameters['context'])) {
            $picto            = img_picto('', 'digiriskdolibarr_color@digiriskdolibarr', 'class="pictoModule"');
            $extraFieldsNames = ['fk_risk', 'fk_preventionplan', 'fk_firepermit', 'fk_accident', 'fk_accidentinvestigation'];
            foreach ($extraFieldsNames as $extraFieldsName) {
                $extrafields->attributes['projet_task']['label'][$extraFieldsName] = $picto . $langs->transnoentities($extrafields->attributes['projet_task']['label'][$extraFieldsName]);
            }
        }

        if (strpos($parameters['context'], 'ticketlist') !== false) {
            $picto = img_picto('', 'digiriskdolibarr_color@digiriskdolibarr', 'class="pictoModule"');
            foreach ($extrafields->attributes['ticket']['label'] as $key => $value) {
                if (strpos($key, 'digiriskdolibarr_') === false) {
                    continue; // Goes to the next element if 'digiriskdolibarr_' is not found
                }
                $extrafields->attributes['ticket']['label'][$key] = $picto . $langs->transnoentities($value);
            }
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the printFieldListTitle function : replacing the parent's function with the one below
     *
     * @param  array        $parameters Hook metadata (context, arrayfields, param, sortfield, sortorder, totalarray, etc...)
     * @param  CommonObject $object     Current object
     * @return int                      0 < on error, 0 on success, 1 to replace standard code
     */
    public function printFieldListTitle(array $parameters, $object): int
    {
        global $langs;

        $this->resprints = '';

        if ($this->hasTaskRiskCotation($parameters['context']) && !empty($parameters['arrayfields']['digirisk.risk_cotation']['checked'])) {
            $picto = img_picto('', 'digiriskdolibarr_color@digiriskdolibarr', 'class="pictoModule"');

            $this->resprints = getTitleFieldOfList($picto . $langs->transnoentities('TaskRiskCotation'), 0, $_SERVER['PHP_SELF'], 'risk_cotation', '', $parameters['param'], '', $parameters['sortfield'], $parameters['sortorder']);
            $parameters['totalarray']['nbfield']++;
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the addMoreMassActions function : replacing the parent's function with the one below
     *
     * @param  array $parameters Hook metadata (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function addMoreMassActions(array $parameters): int
    {
        global $langs, $user;

        if (preg_match('/tasklist|projecttaskscard/', $parameters['context']) && $user->hasRight('projet', 'creer')) {
            // Hook runs on a Dolibarr core page, module lang files are not loaded there
            $langs->load('digiriskdolibarr@digiriskdolibarr');

            $arrayOfMassActions = [
                'prevalidatetasks'      => '<span class="fas fa-check paddingrightonly"></span>' . $langs->trans('MassValidateTasks'),
                'prechangeprojecttasks' => '<span class="fas fa-random paddingrightonly"></span>' . $langs->trans('MassChangeTasksProject')
            ];

            $out = '';
            foreach ($arrayOfMassActions as $code => $label) {
                $out .= '<option value="' . $code . '" data-html="' . dol_escape_htmltag($label) . '">' . $label . '</option>';
            }

            $this->resprints = $out;
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the doPreMassActions function : replacing the parent's function with the one below
     *
     * @param  array $parameters Hook metadata (context, massaction, toselect, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     * @throws Exception
     */
    public function doPreMassActions(array $parameters): int
    {
        global $form, $langs, $user;

        if (!preg_match('/tasklist|projecttaskscard/', $parameters['context']) || !$user->hasRight('projet', 'creer')) {
            return 0;
        }

        $langs->load('digiriskdolibarr@digiriskdolibarr');

        $nbSelected = is_array($parameters['toselect']) ? count($parameters['toselect']) : 0;

        if ($parameters['massaction'] == 'prevalidatetasks') {
            $this->resprints = $form->formconfirm($_SERVER['PHP_SELF'], $langs->trans('MassValidateTasks'), $langs->trans('ConfirmMassValidateTasksQuestion', $nbSelected), 'digirisk_validate_tasks', null, 'yes', 0, 200, 500, 1);
        }

        if ($parameters['massaction'] == 'prechangeprojecttasks') {
            require_once DOL_DOCUMENT_ROOT . '/core/class/html.formprojet.class.php';

            $formProject  = new FormProjets($this->db);
            $formQuestion = [
                [
                    'type'  => 'other',
                    'name'  => 'digiriskdolibarr_fk_project',
                    'label' => $langs->trans('Project'),
                    'value' => $formProject->select_projects(-1, GETPOSTINT('digiriskdolibarr_fk_project'), 'digiriskdolibarr_fk_project', 0, 0, 1, 1, 0, 0, 0, '', 1, 0, 'minwidth300')
                ]
            ];

            $this->resprints = $form->formconfirm($_SERVER['PHP_SELF'], $langs->trans('MassChangeTasksProject'), $langs->trans('ConfirmMassChangeTasksProjectQuestion', $nbSelected), 'digirisk_change_project_tasks', $formQuestion, 'yes', 0, 250, 500, 1);
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the doMassActions function : replacing the parent's function with the one below
     *
     * @param  array  $parameters Hook metadata (context, toselect, etc...)
     * @param  object $object     Current object
     * @param  string $action     Current action
     * @return int                0 < on error, 0 on success, 1 to replace standard code
     */
    public function doMassActions(array $parameters, $object, $action): int
    {
        global $langs, $user;

        if (!preg_match('/tasklist|projecttaskscard/', $parameters['context']) || !$user->hasRight('projet', 'creer')) {
            return 0;
        }

        if (!in_array($action, ['digirisk_validate_tasks', 'digirisk_change_project_tasks']) || GETPOST('confirm', 'alpha') != 'yes') {
            return 0;
        }

        $langs->load('digiriskdolibarr@digiriskdolibarr');

        $taskIds = array_filter(array_map('intval', (array) $parameters['toselect']));
        if (empty($taskIds)) {
            $this->errors[] = $langs->trans('ErrorSelectAtLeastOne');
            return -1;
        }

        require_once DOL_DOCUMENT_ROOT . '/projet/class/task.class.php';

        if ($action == 'digirisk_validate_tasks') {
            $nbValidated = 0;
            foreach ($taskIds as $taskId) {
                $task = new Task($this->db);
                // Only a draft task can be validated, same rule as the task card
                if ($task->fetch($taskId) <= 0 || $task->status != Task::STATUS_DRAFT) {
                    continue;
                }

                // An explicit trigger code is needed, triggers parse it and warn on the empty one Dolibarr sends by default
                if ($task->setStatusCommon($user, Task::STATUS_VALIDATED, 0, 'TASK_VALIDATE') < 0) {
                    $this->errors[] = $task->errorsToString();
                    return -1;
                }

                $nbValidated++;
            }

            setEventMessages($langs->trans('MassValidateTasksSuccess', $nbValidated, count($taskIds)), []);

            return 0;
        }

        $projectId = GETPOSTINT('digiriskdolibarr_fk_project');
        if ($projectId <= 0) {
            $this->errors[] = $langs->trans('ErrorFieldRequired', $langs->transnoentities('Project'));
            return -1;
        }

        require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';

        $targetProject = new Project($this->db);
        if ($targetProject->fetch($projectId) <= 0) {
            $this->errors[] = $langs->trans('ErrorRecordNotFound');
            return -1;
        }

        $sourceProjects = [];
        $nbMoved        = 0;
        foreach ($taskIds as $taskId) {
            $task = new Task($this->db);
            if ($task->fetch($taskId) <= 0 || $task->fk_project == $projectId) {
                continue;
            }

            $sourceProjectId = (int) $task->fk_project;
            if (!isset($sourceProjects[$sourceProjectId])) {
                $sourceProject                    = new Project($this->db);
                $sourceProjects[$sourceProjectId] = $sourceProject->fetch($sourceProjectId) > 0 ? $sourceProject->ref : '';
            }

            // A parent task left behind in the previous project would break the task hierarchy
            if ($task->fk_task_parent > 0 && !in_array((int) $task->fk_task_parent, $taskIds)) {
                $task->fk_task_parent = 0;
            }

            $task->fk_project = $projectId;
            if ($task->update($user) <= 0) {
                $this->errors[] = $task->errorsToString();
                return -1;
            }

            $this->moveTaskDocuments($task, $sourceProjects[$sourceProjectId], $targetProject->ref);

            $nbMoved++;
        }

        setEventMessages($langs->trans('MassChangeTasksProjectSuccess', $nbMoved, $targetProject->getNomUrl(1)), []);

        return 0; // or return 1 to replace standard code
    }

    /**
     * Move the document directory of a task that has just been attached to another project.
     * Task files are stored under <project_ref>/<task_ref>, so they have to follow the task.
     *
     * @param  Task   $task             Task that has been moved
     * @param  string $sourceProjectRef Ref of the project the task was attached to
     * @param  string $targetProjectRef Ref of the project the task is now attached to
     * @return void
     */
    protected function moveTaskDocuments(Task $task, string $sourceProjectRef, string $targetProjectRef): void
    {
        global $conf;

        if (empty($sourceProjectRef) || empty($targetProjectRef)) {
            return;
        }

        require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';

        $entity    = !empty($task->entity) ? (int) $task->entity : (int) $conf->entity;
        $rootDir   = $conf->project->multidir_output[$entity] ?? $conf->project->dir_output;
        $sourceDir = $rootDir . '/' . dol_sanitizeFileName($sourceProjectRef) . '/' . dol_sanitizeFileName($task->ref);
        if (!is_dir($sourceDir)) {
            return;
        }

        $targetDir = $rootDir . '/' . dol_sanitizeFileName($targetProjectRef) . '/' . dol_sanitizeFileName($task->ref);

        dol_mkdir(dirname($targetDir));
        dol_move_dir($sourceDir, $targetDir);
    }

    /**
     * Overloading the saturneBannerTab function : replacing the parent's function with the one below
     *
     * @param  array  $parameters Hook metadatas (context, etc...)
     * @param  object $object     Current object
     * @return int                0 < on error, 0 on success, 1 to replace standard code
     */
    public function saturneBannerTab(array $parameters, object $object): int
    {
        global $conf, $langs;

        if (strpos($parameters['context'], 'firepermitsignature') !== false) {
            require_once __DIR__ . '/../class/digiriskresources.class.php';

            $digiriskResources = new DigiriskResources($this->db);

            $extSociety  = $digiriskResources->fetchSingleResourceFromObject('ExtSociety', $object);
            $moreHtmlRef = $langs->trans('ExtSociety') . ' : ' . ($extSociety !== null ? $extSociety->getNomUrl(1) : $langs->trans('None'));

            $this->resprints = $moreHtmlRef;
        }

        if (preg_match('/digiriskelementdocument|digiriskelementagenda|accidentdocument|accidentagenda|accidentsignature|digiriskstandardagenda/', $parameters['context'])) {
            $contexts = [
                'digiriskelementdocument',
                'digiriskelementagenda',
                'accidentdocument',
                'accidentagenda',
                'accidentsignature',
                'digiriskstandardagenda'
            ];
            $currentContext = '';
            $contextParts   = explode(':', $parameters['context']);
            foreach ($contextParts as $context) {
                if (in_array($context, $contexts)) {
                    $currentContext = $context;
                }
            }
            list($moreHtmlRef, $moreParams) = $object->getBannerTabContent();
            switch ($currentContext) {
                case 'digiriskelementdocument' :
                case 'digiriskelementagenda' :
                case 'digiriskstandardagenda' :
                    $moreParams['moreHtml'] = 'none';
                    $object->fk_project     = $conf->global->DIGIRISKDOLIBARR_DU_PROJECT;
                    break;
                case 'accidentdocument' :
                case 'accidentagenda' :
                    if ($object->id > 0 && $object->external_accident != 2) {
                        unset($object->fk_soc);
                    }
                    break;
            }
            $this->results = [$moreHtmlRef, $moreParams];
        }

        if ($object instanceof Ticket && $this->isDigiriskTicketModuleTab()) {
            $this->resprints = self::TICKET_BANNER_MARKER;
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the formDolBanner function : replacing the parent's function with the one below
     *
     * The tabs other modules add on a ticket print the banner of Saturne: while the tickets are browsed with the Digirisk
     * card, they carry the one of the card (#6179), then what the module itself puts under the ref.
     *
     * @param  array       $parameters Hook metadata (context, etc...), the parts of the banner by reference
     * @param  object|null $object     Object of the banner
     * @return int                     0 < on error, 0 on success, 1 to replace standard code
     */
    public function formDolBanner(array $parameters, ?object $object): int
    {
        global $db, $langs, $user;

        // The core appends the output of the hook to the ref: what an earlier hook left must not land there
        $this->resprints = '';

        // These pages check the rights of their own module: the banner of the card tells more about the ticket (who opened it
        // and from where), so it takes the right to see it
        if (!$object instanceof Ticket || !$this->isDigiriskTicketModuleTab() || !digiriskdolibarr_ticket_can_read($object)) {
            return 0;
        }

        $form               = new Form($db);
        $ticketBannerMarker = self::TICKET_BANNER_MARKER;
        require __DIR__ . '/../core/tpl/ticket/ticket_card_banner_module_tab.tpl.php';

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the moreHtmlStatus function : on the risk page, replace the banner status by the risk cotation counts (black/red/orange/grey) of the current element.
     *
     * @param  array        $parameters Hook metadatas (context, morehtmlstatus, etc...).
     * @param  CommonObject $object     Current object.
     * @return int                      0 to keep the standard status, 1 to replace it.
     */
    public function moreHtmlStatus(array $parameters, $object): int
    {
        if (strpos($parameters['context'], 'riskcard') === false || !is_a($object, 'DigiriskElement')) {
            return 0;
        }

        global $langs;

        require_once __DIR__ . '/riskanalysis/risk.class.php';

        $riskType = GETPOST('risk_type', 'aZ09');
        if (empty($riskType)) {
            $riskType = 'risk';
        }

        // Count only this element's risks of the current type (lightweight filtered fetch)
        $risk      = new Risk($this->db);
        $riskInfos = $risk->loadRiskInfos([
            'filter'     => ' AND t.fk_element = ' . (int) $object->id,
            'filterRisk' => ' AND t.type = \'' . $this->db->escape($riskType) . '\''
        ]);
        $counts = $riskInfos['current']['riskByRiskAssessmentCotations'][$object->id] ?? [];

        // Cotation scale: 4 = black, 3 = red, 2 = orange, 1 = grey
        $cotations = [
            4 => ['class' => 'black',  'label' => 'BlackRisk'],
            3 => ['class' => 'red',    'label' => 'RedRisk'],
            2 => ['class' => 'orange', 'label' => 'OrangeRisk'],
            1 => ['class' => 'grey',   'label' => 'GreyRisk'],
        ];
        $out = '<div class="banner-risk-badges">';
        foreach ($cotations as $scale => $info) {
            $count = (int) ($counts[$scale] ?? 0);
            // Short label to keep the badge compact in the banner (e.g. "Risque inacceptable" -> "Inacceptable")
            $label = dol_ucfirst(preg_replace('/^risque\s+/i', '', $langs->trans($info['label'])));
            $out  .= '<span class="banner-risk-badge ' . $info['class'] . ($count ? '' : ' empty') . '"><span class="brb-count">' . $count . '</span>' . dol_escape_htmltag($label) . '</span>';
        }
        $out .= '</div>';

        $this->resprints = $out;

        return 1;
    }

	/**
	 *  Overloading the saturneAttendantsBackToCard function : replacing the parent's function with the one below.
	 *
	 * @param  array        $parameters Hook metadatas (context, etc...).
	 * @param  CommonObject $object     Current object.
	 * @return int                      0 < on error, 0 on success, 1 to replace standard code.
	 */
	public function saturneSchedules(array $parameters, CommonObject $object): int
	{
		global $moduleNameLowerCase;

		// Do something only for the current context.
		if (preg_match('/preventionplanschedules|firepermitschedules/', $parameters['context'])) {
			if ($object->status >= $object::STATUS_LOCKED) {
				return -1;
			}
		}

		return 0; // or return 1 to replace standard code.
	}


	/**
	 *  Overloading the saturneAdminDocumentData function : replacing the parent's function with the one below.
	 *
	 * @param  array        $parameters Hook metadatas (context, etc...).
	 * @param  CommonObject $object     Current object.
	 * @return int                      0 < on error, 0 on success, 1 to replace standard code.
	 */
	public function saturneAdminDocumentData(array $parameters): int
	{
		global $moduleNameLowerCase;

		$types = [
			'LegalDisplay' => [
				'documentType' => 'legaldisplay',
				'picto'        => 'fontawesome_fa-file_fas_#d35968'
			],
			'InformationsSharing' => [
				'documentType' => 'informationssharing',
				'picto'        => 'fontawesome_fa-comment-dots_fas_#d35968'
			],
            'RegisterDocument' => [
                'documentType' => 'registerdocument',
                'picto'        => 'fontawesome_fa-ticket-alt_fas_#d35968'
            ],
            'ListingRisksDocument' => [
                'documentType' => 'listingrisksdocument',
                'picto'        => 'fontawesome_fa-file_fas_#d35968'
            ],
			'ListingRisksAction' => [
				'documentType' => 'listingrisksaction',
				'picto'        => 'fontawesome_fa-exclamation_fas_#d35968'
			],
            'ListingRisksEnvironmentalDocument' => [
                'documentType' => 'listingrisksenvironmentaldocument',
                'picto'        => 'fontawesome_fa-leaf_fas_#d35968'
            ],
            'ListingRisksEnvironmentalAction' => [
                'documentType' => 'listingrisksenvironmentalaction',
                'picto'        => 'fontawesome_fa-exclamation_fas_#d35968'
            ],
			'ListingRisksPhoto' => [
				'documentType' => 'listingrisksphoto',
				'picto'        => 'fontawesome_fa-images_fas_#d35968'
			],
			'GroupmentDocument' => [
				'documentType' => 'groupmentdocument',
				'picto'        => 'fontawesome_fa-info-circle_fas_#d35968'
			],
			'WorkUnitDocument' => [
				'documentType' => 'workunitdocument',
				'picto'        => 'fontawesome_fa-info-circle_fas_#d35968'
			],
			'RiskAssessmentDocument' => [
				'documentType' => 'riskassessmentdocument',
				'picto'        => 'fontawesome_fa-file-alt_fas_#d35968'
			],
            'AuditReportDocument' => [
                'documentType' => 'auditreportdocument',
                'picto'        => 'fontawesome_fa-file-alt_fas_#d35968'
            ],
			'PreventionPlanDocument' => [
				'documentType' => 'preventionplandocument',
				'picto'        => 'fontawesome_fa-info_fas_#d35968'
			],
			'FirePermitDocument' => [
				'documentType' => 'firepermitdocument',
				'picto'        => 'fontawesome_fa-fire-alt_fas_#d35968'
			],
            'AccidentInvestigationDocument' => [
                'documentType' => 'accidentinvestigationdocument',
                'picto'        => 'fontawesome_fa-search_fas_#d35968'
            ],
			'Ticket' => [
				'documentType' => 'ticketdocument',
				'picto'        => 'ticket'
			],
			'Project' => [
				'documentType' => 'project',
                'className'    => 'projectdocument',
				'picto'        => 'project'
			]

		];

		// Do something only for the current context.
		if (strpos($parameters['context'], 'digiriskdolibarradmindocuments') !== false) {
            // The documents of a module that is off (Digirisk > Modules) have no settings to show
            require_once __DIR__ . '/../lib/digiriskdolibarr_feature.lib.php';

			$this->results = array_filter($types, function ($documentType) {
                return digiriskdolibarr_feature_object_visible($documentType['documentType']);
            });
        }

		return 0; // or return 1 to replace standard code.
	}

	/**
	 *  Overloading the saturneAdminAdditionalConfig function : replacing the parent's function with the one below.
	 *
	 * @param  array        $parameters Hook metadatas (context, etc...).
	 * @param  CommonObject $object     Current object.
	 * @return int                      0 < on error, 0 on success, 1 to replace standard code.
	 */
	public function saturneAdminAdditionalConfig(array $parameters): int
	{
		$additionalConfig = [
			'ShowPictoName' => 'DIGIRISKDOLIBARR_DOCUMENT_SHOW_PICTO_NAME',
            'HideEmptyLists' => 'DIGIRISKDOLIBARR_DOCUMENT_HIDE_EMPTY_LISTS',
            'GenerateZipArchiveWithDigiriskElementDocuments' => 'DIGIRISKDOLIBARR_GENERATE_ARCHIVE_WITH_DIGIRISKELEMENT_DOCUMENTS',
			'RiskAssessmentColor' => 'DIGIRISKDOLIBARR_PROJECTDOCUMENT_DISPLAY_RISKASSESSMENT_COLOR'
		];

		// Do something only for the current context.
        if (strpos($parameters['context'], 'digiriskdolibarradmindocuments') !== false) {
			$this->results = $additionalConfig;
		}

		return 0; // or return 1 to replace standard code.
	}

	/**
	 *  Overloading the saturneCustomHeaderFunction function : replacing the parent's function with the one below.
	 *
	 * @param  array        $parameters Hook metadatas (context, etc...).
	 * @param  CommonObject $object     Current object.
	 * @return int                      0 < on error, 0 on success, 1 to replace standard code.
	 */
	public function saturneCustomHeaderFunction(array $parameters, object $object): int
	{
		// Do something only for the current context.

		if (preg_match('/digiriskelementdocument|digiriskelementagenda|digiriskstandardagenda/', $parameters['context'])) {
			require_once __DIR__ . '/../lib/digiriskdolibarr_function.lib.php';

			$this->resprints = 'digirisk_header';
			return 1;
		}
		return 0; // or return 1 to replace standard code.
	}

	/**
	 *  Overloading the saturneBannerTabCustomSubdir function : replacing the parent's function with the one below.
	 *
	 * @param  array        $parameters Hook metadatas (context, etc...).
	 * @param  CommonObject $object     Current object.
	 * @return int                      0 < on error, 0 on success, 1 to replace standard code.
	 */
	public function saturneBannerTabCustomSubdir(array $parameters, object $object): int
	{
        global $conf;

		// Do something only for the current context.
		if (preg_match('/digiriskelementview|digiriskstandardview|digiriskstandardagenda|digiriskelementagenda|digiriskelementdocument/', $parameters['context'])) {
			require_once __DIR__ . '/../lib/digiriskdolibarr_function.lib.php';
			if ($object->element == 'digiriskelement') {
				$this->results = ['subdir' => $object->element_type . '/'. $object->ref, 'photoLimit' => 1];
			} elseif ($object->element == 'digiriskstandard') {
				$this->results = ['modulepart' => 'mycompany', 'dir' => $conf->mycompany->dir_output, 'subdir' => 'logos', 'photoLimit' => 1];
			}

			return 1;
		}
		return 0; // or return 1 to replace standard code.
	}

    /**
     * Overloading the addSearchEntry function : replacing the parent's function with the one below
     *
     * @param  array $parameters Hook metadata (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function addSearchEntry(array $parameters): int
    {
        global $langs, $user;

        if (strpos($parameters['context'], 'searchform') === false || !$user->hasRight('digiriskdolibarr', 'lire')) {
            return 0;
        }

        // The search box is built before the module lang file is loaded, the labels would come out as their key
        $langs->load('digiriskdolibarr@digiriskdolibarr');

        // Lists opened from the search box, keyed by the right they need : picto, label and path of the list
        $lists = [
            'risk'                  => ['exclamation-triangle', 'Riskprofessionals',     'view/digiriskelement/risk_list.php?risk_type=risk'],
            'riskenvironmental'     => ['leaf',                 'Riskenvironmentals',    'view/digiriskelement/risk_list.php?risk_type=riskenvironmental'],
            'preventionplan'        => ['info',                 'PreventionPlan',        'view/preventionplan/preventionplan_list.php'],
            'firepermit'            => ['fire-alt',             'FirePermit',            'view/firepermit/firepermit_list.php'],
            'accident'              => ['user-injured',         'Accident',              'view/accident/accident_list.php'],
            'accidentinvestigation' => ['search',               'AccidentInvestigation', 'view/accidentinvestigation/accidentinvestigation_list.php']
        ];

        require_once __DIR__ . '/../lib/digiriskdolibarr_feature.lib.php';

        $moduleNum     = 436302;
        $position      = 0;
        $searchEntries = [];
        foreach ($lists as $rightName => $list) {
            if (!$user->hasRight('digiriskdolibarr', $rightName, 'read') || !digiriskdolibarr_feature_url_visible('/digiriskdolibarr/' . $list[2])) {
                continue;
            }

            list($picto, $langKey, $listPath) = $list;

            $position += 10;
            $picto     = 'fontawesome_fa-' . $picto . '_fas_#d35968';
            $url       = dol_buildpath('/digiriskdolibarr/' . $listPath, 1) . (strpos($listPath, '?') !== false ? '&' : '?') . 'mainmenu=digiriskdolibarr';

            $searchEntries['searchinto' . $rightName] = [
                'position' => $moduleNum . sprintf('%02d', $position),
                'img'      => $picto,
                'label'    => $langs->trans($langKey),
                'text'     => img_picto('', $picto, 'class="pictofixedwidth"') . $langs->trans($langKey),
                'url'      => $url . (!empty($parameters['search_boxvalue']) ? '&search_all=' . urlencode($parameters['search_boxvalue']) : '')
            ];
        }

        $this->results = $searchEntries;

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the saturneExtendGetObjectsMetadata function : replacing the parent's function with the one below
     *
     * @param  array $parameters Hook metadata (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function saturneExtendGetObjectsMetadata(array $parameters): int
    {
        // Paths relative to DOL_DOCUMENT_ROOT as installed (custom/digiriskdolibarr on a standard install): Saturne < 23.3.0 and older
        // readers prepend DOL_DOCUMENT_ROOT, newer ones use dol_buildpath(). Bare name only outside the main document root
        $moduleDir  = dol_buildpath('/digiriskdolibarr', 0);
        $modulePath = strpos($moduleDir, DOL_DOCUMENT_ROOT . '/') === 0 ? substr($moduleDir, strlen(DOL_DOCUMENT_ROOT) + 1) : 'digiriskdolibarr';

        $objects = [
            'digiriskstandard'      => 'sitemap',
            'digiriskelement'       => 'network-wired',
            'risk'                  => 'exclamation-triangle',
            'riskassessment'        => 'chart-line',
            'evaluator'             => 'user-check',
            'risksign'              => 'map-signs',
            'preventionplan'        => 'info',
            'firepermit'            => 'fire-alt',
            'accident'              => 'user-injured',
            'accidentinvestigation' => 'search',
        ];
        foreach ($objects as $objectName => $picto) {
            $objectsMetadata['digiriskdolibarr_' . $objectName] = [
                'mainmenu'       => 'digiriskdolibarr',
                'leftmenu'       => '',
                'langs'          => ucfirst($objectName),
                'langfile'       => 'digiriskdolibarr@digiriskdolibarr',
                'picto'          => 'fontawesome_fa-' . $picto . '_fas_#d35968',
                'color'          => '#d35968',
                'class_name'     => ucfirst($objectName),
                'post_name'      => 'fk_' . $objectName,
                'link_name'      => 'digiriskdolibarr_' . $objectName,
                'tab_type'       => $objectName,
                'table_element'  => 'digiriskdolibarr_' . $objectName,
                'name_field'     => 'ref, label',
                'label_field'    => 'label',
                'hook_name_card' => $objectName . 'list',
                'hook_name_list' => $objectName . 'card',
                'create_url'     => $modulePath . '/view/' . $objectName . '/' . $objectName . '_card.php?action=create',
                'class_path'     => $modulePath . '/class/' . $objectName . '.class.php',
                'lib_path'       => $modulePath . '/lib/digiriskdolibarr_' . $objectName . '.lib.php'
            ];
        }

        // objects specificataions
        $objects = ['risk', 'riskassessment', 'risksign'];
        foreach ($objects as $objectName) {
            $objectsMetadata['digiriskdolibarr_' . $objectName]['create_url'] = '';
            $objectsMetadata['digiriskdolibarr_' . $objectName]['class_path'] = $modulePath . '/class/riskanalysis/' . $objectName . '.class.php';
            $objectsMetadata['digiriskdolibarr_' . $objectName]['lib_path']   = $modulePath . '/lib/digiriskdolibarr_digiriskelement.lib.php';
        }
        // The risk has its own card: risk_prepare_head() lives in its library, needed by the pages of other
        // modules showing the header of a risk (DoliLetter spread tabs)
        $objectsMetadata['digiriskdolibarr_risk']['lib_path'] = $modulePath . '/lib/digiriskdolibarr_risk.lib.php';

        // La table de l'enquete accident ne suit pas la regle de nommage des autres objets : sans
        // cette correction, la metadonnee pointe une table inexistante et plus rien ne matche
        // (les fichiers lies, donc la diffusion, cherchent sur src_object_type = table_element)
        $objectsMetadata['digiriskdolibarr_accidentinvestigation']['table_element'] = 'digiriskdolibarr_accident_investigation';

        $objectsMetadata['digiriskdolibarr_digiriskelement']['create_url'] = $modulePath . '/view/digiriskelement/digiriskelement_card.php?action=create&element_type=groupment&fk_parent=0';

        $objectsMetadata['digiriskdolibarr_evaluator']['create_url'] = '';
        $objectsMetadata['digiriskdolibarr_evaluator']['class_path'] = $modulePath . '/class/evaluator.class.php';
        $objectsMetadata['digiriskdolibarr_evaluator']['lib_path']   = $modulePath . '/lib/digiriskdolibarr_digiriskelement.lib.php';

        // A risk has no label: its description tells it apart when medias are assigned to it
        $objectsMetadata['digiriskdolibarr_risk']['label_field'] = 'description';

        // ucfirst() gives Risksign, the translation key is RiskSign
        $objectsMetadata['digiriskdolibarr_risksign']['langs'] = 'RiskSign';

        // Digiriskstandard is the technical name of the object ("Standard Digirisk"): the interface calls it the
        // risk assessment document, and so must the pages of other modules (DoliLetter spread, its emails)
        $objectsMetadata['digiriskdolibarr_digiriskstandard']['langs'] = 'RiskAssessmentDocument';

        $this->results = $objectsMetadata;

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the saturneMediaAssignTarget function : the medias assigned from the library must land
     * where the card of the record shows them. A risk shows the photos of its last assessment, a work
     * unit or a groupment the ones of its <type>/<ref>/ folder, an accident the ones of photos/, an
     * accident investigation its causality tree
     *
     * @param  array  $parameters Hook metadata (context, etc...)
     * @param  object $object     Record picked in the list of the library medias
     * @return int                0 to keep the folder Saturne computes, 1 to give the record and the folder
     * @throws Exception
     */
    public function saturneMediaAssignTarget(array $parameters, $object): int
    {
        global $conf;

        if (($parameters['moduleName'] ?? 'digiriskdolibarr') !== 'digiriskdolibarr' || !is_object($object)) {
            return 0;
        }

        $root = $conf->digiriskdolibarr->multidir_output[$conf->entity];

        switch ($object->element) {
            case 'risk':
                require_once __DIR__ . '/riskanalysis/riskassessment.class.php';

                $riskAssessment  = new RiskAssessment($this->db);
                $riskAssessments = $riskAssessment->fetchFromParent($object->id, 1, 'DESC');
                if (!is_array($riskAssessments) || empty($riskAssessments)) {
                    return 0;
                }

                $lastAssessment = array_shift($riskAssessments);
                $this->results  = ['object' => $lastAssessment, 'dir' => $root . '/riskassessment/' . $lastAssessment->ref];
                return 1;

            case 'digiriskelement':
                $this->results = ['object' => $object, 'dir' => $root . '/' . $object->element_type . '/' . $object->ref];
                return 1;

            case 'accident':
                $this->results = ['object' => $object, 'dir' => $root . '/accident/' . $object->ref . '/photos'];
                return 1;

            case 'accidentinvestigation':
                $this->results = ['object' => $object, 'dir' => $root . '/accidentinvestigation/' . $object->ref . '/causality_tree', 'favorite_field' => 'causality_tree'];
                return 1;
        }

        return 0;
    }

    /**
     * Overloading the saturneMediaLibraryFolders function : the media library of Digirisk also holds the
     * photos of the tickets, and keeps out the work folders of the mobile forms and the certificates of
     * the external workers
     *
     * @param  array $parameters Hook metadata (context, etc...)
     * @return int               0, the settings are in the results
     */
    public function saturneMediaLibraryFolders(array $parameters): int
    {
        if (($parameters['moduleName'] ?? '') !== 'digiriskdolibarr') {
            return 0;
        }

        require_once __DIR__ . '/../lib/digiriskdolibarr_mobile.lib.php';

        $this->results = digiriskMediaLibrarySettings();

        return 0;
    }

	public function saturneAddAttendantRow($parameters)
	{
		if ($parameters['signatoryRole'] == 'Victim' && !empty($parameters['signatories'])) {
			return 1;
		}

		return 0;
	}

    /**
     * Company proposed in the add row of an attendant role (Saturne attendants page): the outside company of a
     * prevention plan or of a fire permit, for its responsible and for its attendants (#4334)
     *
     * @param  array        $parameters Hook parameters: signatoryRole, selectedCompany
     * @param  CommonObject $object     Object whose attendants are listed
     * @return int                      0, the company is returned in results['socid']
     */
    public function saturneAttendantDefaultCompany(array $parameters, $object): int
    {
        if (!in_array($parameters['signatoryRole'] ?? '', ['ExtSocietyResponsible', 'ExtSocietyAttendant'], true)) {
            return 0;
        }
        if (!($object instanceof CommonObject) || !in_array($object->element, ['preventionplan', 'firepermit'], true) || empty($object->id)) {
            return 0;
        }

        require_once __DIR__ . '/digiriskresources.class.php';

        $extSociety = (new DigiriskResources($this->db))->fetchSingleResourceFromObject('ExtSociety', $object);
        if ($extSociety !== null && $extSociety->id > 0) {
            $this->results = ['socid' => (int) $extSociety->id];
        }

        return 0;
    }

    public function printFieldListValue($parameters, $object, $action)
    {
        global $db, $langs, $user;

        if ($this->hasTaskRiskCotation($parameters['context']) && !empty($parameters['arrayfields']['digirisk.risk_cotation']['checked'])) {
            require_once __DIR__ . '/riskanalysis/risk.class.php';

            $cotation = '';
            if (isset($parameters['obj']->risk_cotation)) {
                $cotation = (new Risk($this->db))->getCotationBadge($parameters['obj']->risk_cotation, $parameters['obj']->risk_cotation_method);
            } elseif (($parameters['obj']->options_fk_risk ?? 0) > 0) {
                $cotation = '<span class="opacitymedium">' . $langs->trans('RiskNotAssessed') . '</span>';
            }

            $this->resprints = '<td class="nowrap">' . $cotation . '</td>';
            if (empty($parameters['i'])) {
                $parameters['totalarray']['nbfield']++;
            }
        }

        // List of the registers: the state of an open ticket opens the quick close modal printed by printCommonFooter()
        if ($object instanceof Ticket && $this->isDigiriskTicketList($parameters['context']) && $user->hasRight('ticket', 'write')
            && !in_array((int) $object->status, [Ticket::STATUS_CLOSED, Ticket::STATUS_CANCELED], true)) {
            $this->ticketQuickCloseRows[(int) $object->id] = ['ref' => (string) $object->ref, 'subject' => (string) $object->subject];
        }

        if (strpos($parameters['context'], 'ticketlist') && isModEnabled('categorie')) {
            $obj = $parameters['object'];

            $categorie = new Categorie($db);
            $categories = $categorie->getListForItem($obj->id, $obj->element);

            $out = '';

            foreach ($categories as $cat) {
                $out .= '<div class="noborderoncategories paddingleft marginbottom" style="background: #'. (empty($cat['color']) ? 'bbb' : $cat['color']) .'">';
                $out .= '<div class="categtextwhite" data-catid="' . $cat['id'] . '" style="cursor: pointer;"><span class="fas fa-tag paddingright" style=""></span>' . dol_escape_htmltag($cat['label']) . '</div></div>';
            }

            // json_encode: a label of a category or of a GP/UT may hold an apostrophe ("Station d'épuration"), which
            // ended the quoted string and broke the script of the row
            ?>
            <script>
                $('[data-key="ticket.ticket_categories"]').eq(<?= $parameters['i'] ?>).html(<?= json_encode($out) ?>)
                $('[data-key="ticket.ticket_categories"]').eq(<?= $parameters['i'] ?>).find('.categtextwhite').on('click', function() {
                    $('#search_category_ticket_list').val($(this).data('catid')).trigger('change');
                    $('button[name="button_search_x"]').click();
                });
            </script>
            <?php

            $serviceId = (int) ($parameters['obj']->options_digiriskdolibarr_ticket_service ?? 0);
            if ($serviceId <= 0) {
                return 0;
            }

            require_once __DIR__ . '/digiriskelement.class.php';

            $digiriskelement = new DigiriskElement($db);
            $res = $digiriskelement->fetch($serviceId);
            if ($res > 0) {
                $out = $digiriskelement->getNomUrl(1, 'blank', 0, '', -1, 1);
                ?>
                <script>
                    $('[data-key="ticket.digiriskdolibarr_ticket_service"]').eq(<?= $parameters['i'] ?>).html(<?= json_encode($out) ?>)
                </script>
                <?php
            }
        }
    }

}
