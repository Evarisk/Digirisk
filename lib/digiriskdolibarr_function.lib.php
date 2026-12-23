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
 * \file    lib/digiriskdolibarr_function.lib.php
 * \ingroup digiriskdolibarr
 * \brief   Library files with common functions for Digiriskdolibarr
 */

/**
 * Process the GP/UT organization actions (reorder, quick create, delete).
 * Renaming a label is not handled here: it goes through the generic Saturne contentEditable
 * endpoint (core/ajax/saturne_update_field.php), see digirisk_element_label().
 * Shared by the left navigation panel (digirisk_header, rendered on every digirisk page)
 * and the standalone organization page. Must run before any HTML output: AJAX actions
 * answer JSON and form actions redirect, both ending with exit().
 *
 * @return void
 */
function digirisk_organization_actions()
{
    global $conf, $db, $langs, $user;

    $action = GETPOST('action', 'aZ09');
    if (!in_array($action, ['saveOrganization', 'quickCreateElement', 'deleteElement', 'loadTreeBranches'])) {
        return;
    }

    require_once __DIR__ . '/../class/digiriskelement.class.php';

    // Branches of the navigation panel left out of the page, rendered on demand (#5063)
    if ($action == 'loadTreeBranches') {
        digirisk_tree_branches_response();
    }

    if ($action == 'saveOrganization' && $user->hasRight('digiriskdolibarr', 'digiriskelement', 'write')) {
        $arrayIds       = preg_split('/,/', GETPOST('ids'));
        $arrayParentIds = preg_split('/,/', GETPOST('parent_ids'));

        if (!empty($arrayIds)) {
            $trashElement = new DigiriskElement($db);
            $trashID      = $trashElement->getTrashID();
            // Element dragged: the only one whose new place among the same siblings is told in the agenda
            $movedID      = GETPOSTINT('moved_id');
            // Ranks count among the siblings of a parent, not along the whole list sent: the navigation panel
            // only renders its open branches, the elements of the others are not sent and keep their ranks.
            // A branch is rendered in one piece, so the siblings sent are always all the siblings (#5063)
            $rankByParent = [];
            foreach ($arrayIds as $position => $elementId) {
                $digiriskelement = new DigiriskElement($db);
                if ($digiriskelement->fetch((int) $elementId) <= 0) {
                    continue;
                }
                $digiriskelement->oldcopy   = dol_clone($digiriskelement, 2);
                $parentID                   = (int) $arrayParentIds[$position];
                $rankByParent[$parentID]    = ($rankByParent[$parentID] ?? 0) + 1;
                $digiriskelement->ranks     = $rankByParent[$parentID];
                $digiriskelement->fk_parent = $parentID;
                // Dropping an element in or out of the bin is what deletes or restores it: leaving the
                // status behind would keep a restored element out of every list, or a binned one in them
                if ($trashID > 0 && $digiriskelement->id != $trashID) {
                    if ($parentID == $trashID) {
                        $digiriskelement->status = DigiriskElement::STATUS_TRASHED;
                    } elseif ($digiriskelement->status == DigiriskElement::STATUS_TRASHED) {
                        $digiriskelement->status = DigiriskElement::STATUS_VALIDATED;
                    }
                }

                $hasMoved   = (int) $digiriskelement->oldcopy->fk_parent != $parentID || (int) $digiriskelement->oldcopy->status != (int) $digiriskelement->status;
                $hasNewRank = (int) $digiriskelement->oldcopy->ranks != $digiriskelement->ranks;
                // The whole tree is sent at each drop: an element left where it was is not written again, and one
                // whose rank is only shifted by the drop of another gets no event in the agenda (#4313)
                if ($hasMoved || $hasNewRank) {
                    $digiriskelement->update($user, (int) (!$hasMoved && $digiriskelement->id != $movedID));
                }
            }
        }

        header('Content-Type: application/json');
        echo json_encode(['status' => 'success']);
        exit;
    }

    if ($action == 'quickCreateElement') {
        $elementType  = GETPOST('element_type', 'alpha');
        $fkParent     = GETPOSTINT('fk_parent');
        $label        = trim(GETPOST('label', 'alphanohtml'));
        $description  = trim(GETPOST('description', 'restricthtml'));
        $showInSelect = GETPOSTINT('show_in_selector');

        if (!empty($label) && $fkParent > 0 && in_array($elementType, ['groupment', 'workunit']) && $user->hasRight('digiriskdolibarr', 'digiriskelement', 'write')) {
            $digiriskelement                   = new DigiriskElement($db);
            $digiriskelement->element_type     = $elementType;
            $digiriskelement->label            = $label;
            $digiriskelement->description      = $description;
            $digiriskelement->fk_parent        = $fkParent;
            $digiriskelement->show_in_selector = $showInSelect;
            $digiriskelement->entity           = $conf->entity;
            $digiriskelement->status           = 1;

            $result = $digiriskelement->create($user);

            if ($result > 0) {
                setEventMessages($langs->trans('ObjectCreated', $digiriskelement->ref), null, 'mesgs');
            } else {
                setEventMessages($digiriskelement->error, $digiriskelement->errors, 'errors');
            }
        } else {
            setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('Label')), null, 'errors');
        }

        header('Location: ' . digirisk_organization_return_url());
        exit;
    }

    if ($action == 'deleteElement') {
        $deleteId = GETPOSTINT('deleteid');

        if ($deleteId > 0 && $user->hasRight('digiriskdolibarr', 'digiriskelement', 'delete')) {
            $digiriskelement = new DigiriskElement($db);
            $result          = $digiriskelement->fetch($deleteId);

            if ($result > 0) {
                if ($digiriskelement->delete($user) > 0) {
                    setEventMessages($langs->trans('RecordDeleted'), null, 'mesgs');
                } else {
                    setEventMessages($digiriskelement->error, $digiriskelement->errors, 'errors');
                }
            } else {
                setEventMessages($langs->trans('ErrorRecordNotFound'), null, 'errors');
            }
        } else {
            setEventMessages($langs->trans('NotEnoughPermissions'), null, 'errors');
        }

        header('Location: ' . digirisk_organization_return_url($deleteId));
        exit;
    }
}

/**
 * URL to come back to after a form action of the GP/UT organization panel (quick create, delete).
 *
 * The page keeps its own parameters: on a tab served by Saturne (agenda, documents, notes...), module_name and
 * object_type tell it which object to load, and without them it stopped on an error before the action ran
 * (Digirisk#5957). Only the parameters of the action itself are dropped. When the deleted element is the one
 * the page shows, the page would show it in the bin: back to the organization page instead.
 *
 * @param  int    $deletedId Id of the element just deleted, 0 after a creation
 * @return string            URL of the page to redirect to
 */
function digirisk_organization_return_url(int $deletedId = 0): string
{
    $menuParameters = ['mainmenu' => GETPOST('mainmenu', 'alpha'), 'leftmenu' => GETPOST('leftmenu', 'alpha')];

    // "id" names a GP/UT on the element pages of Digirisk and on the tabs Saturne serves for them only
    $showsElement = strpos($_SERVER['PHP_SELF'], '/digiriskelement/') !== false || GETPOST('object_type', 'aZ09') == 'digiriskelement';
    if ($deletedId > 0 && $showsElement && GETPOSTINT('id') == $deletedId) {
        return dol_buildpath('/digiriskdolibarr/view/digiriskelement/digiriskelement_organization.php', 1) . '?' . http_build_query($menuParameters);
    }

    $parameters = [];
    foreach (array_keys($_GET) as $name) {
        if (!in_array($name, ['action', 'token', 'deleteid'], true) && !is_array($_GET[$name])) {
            $parameters[$name] = GETPOST($name, 'alphanohtml');
        }
    }

    return $_SERVER['PHP_SELF'] . '?' . http_build_query($parameters + $menuParameters);
}

/**
 *	Show HTML header HTML + BODY + Top menu + left menu + DIV
 *
* @param 	string 	$title				HTML title
* @param	string	$help_url			Url links to help page
 * 		                            	Syntax is: For a wiki page: EN:EnglishPage|FR:FrenchPage|ES:SpanishPage
 *                                  	For other external page: http://server/url
* @param array $arrayofjs Array of complementary js files
* @param array $arrayofcss Array of complementary css files
* @param	string	$morequerystring	Query string to add to the link "print" to get same parameters (use only if autodetect fails)
* @param   string  $morecssonbody      More CSS on body tag.
* @param	string	$replacemainareaby	Replace call to main_area() by a print of this string
* @return	void
*@throws Exception
*/
function digirisk_header($title = '', $helpUrl = '', $arrayofjs = [], $arrayofcss =  [], $morequerystring = '', $morecssonbody = '', $replacemainareaby = '')
{
	// Process GP/UT organization actions (drag & drop save, quick add, delete) before any HTML output
	digirisk_organization_actions();

	// The body says it hosts the GP/UT layout below: a body:has(.page-ut-gp-list) made the browser
	// search the whole page again at each node inserted in it (seconds of select2 at load)
	saturne_header(1, '', $title, $helpUrl, '', 0, 0, $arrayofjs, $arrayofcss, $morequerystring, trim('digirisk-ut-gp-page ' . $morecssonbody));

	digirisk_navigation_panel();

	// main area
	if ($replacemainareaby) {
		print $replacemainareaby;
		return;
	}
	main_area($title);
}

/**
 * Print the GP/UT navigation panel, opened before the main area of the page
 *
 * Printed by digirisk_header() on the Digirisk pages, and by the llxHeader hook on the tabs other modules add on the
 * risk assessment document and on the GP/UT (DoliLetter spread, DigiQuali controls and surveys, #5970)
 *
 * @return void
 * @throws Exception
 */
function digirisk_navigation_panel(): void
{
	global $conf, $langs, $db, $user;

	require_once __DIR__ . '/../class/digiriskelement/groupment.class.php';
	require_once __DIR__ . '/../class/digiriskelement/workunit.class.php';

	$numberingModules = [
		'digiriskelement/groupment' => $conf->global->DIGIRISKDOLIBARR_GROUPMENT_ADDON,
		'digiriskelement/workunit' => $conf->global->DIGIRISKDOLIBARR_WORKUNIT_ADDON,
	];

	// The numbering modules of Digirisk, whatever module draws the page: $moduleNameLowerCase is doliletter on its spread tab
	list($modGroupment, $modWorkUnit) = saturne_require_objects_mod($numberingModules, 'digiriskdolibarr');

	//Body navigation digirisk
	$object  = new DigiriskElement($db);
	$objects = digirisk_navigation_elements($object);

	$digiriskElementTree = array();
	if (!is_array($objects) && $objects<0) {
		setEventMessages($object->error, $object->errors, 'errors');
	} elseif (is_array($objects) && count($objects)>0) {
		$digiriskElementTree = recurse_tree(0, 0, $objects);
	}

	// "id" only maps to a digiriskelement on the element/accident pages; on other
	// pages (e.g. the standard card) it refers to a different object, so don't use it
	// to expand the tree branch of the element that happens to share that id.
	// The tab of another module on a GP/UT names it by fromid.
	$isElementPage = strpos($_SERVER['PHP_SELF'], 'digiriskelement') !== false || strpos($_SERVER['PHP_SELF'], 'accident') !== false || GETPOST('fromtype', 'alpha') === 'digiriskdolibarr_digiriskelement';
	$idToFetch     = $isElementPage ? (GETPOSTINT('id') ?: GETPOSTINT('fromid')) : 0;

	// Only the open branches are rendered (#5063): every GP/UT used to be rendered on every page of the module and
	// folded in CSS, about 3 kB of HTML each. The page renders the first level, the branches down to its element and
	// the ones the user left open (cookie written by navigation.js, #5971); any other open branch comes by AJAX, see
	// digirisk_tree_branches_response()
	$openIds = digirisk_navigation_open_ids(is_array($objects) ? $objects : [], $idToFetch, digirisk_navigation_cookie_ids());
	?>

	<div id="id-container" class="id-container page-ut-gp-list">
		<input type="hidden" name="token" value="<?php echo newToken(); ?>">
		<div class="side-nav">
			<div class="side-nav-responsive"><i class="fas fa-bars"></i> <?php echo "Navigation UT/GP"; ?></div>
			<div id="id-left">
				<div class="digirisk-wrap wpeo-wrap">
					<div class="navigation-container organization-tree" data-cookie-path="<?php echo dol_escape_htmltag(dol_buildpath('/digiriskdolibarr/', 1)); ?>">
						<div class="society-header">
							<a class="linkElement" href="<?php echo dol_buildpath('/digiriskdolibarr/view/digiriskstandard/digiriskstandard_card.php?id=' . $conf->global->DIGIRISKDOLIBARR_ACTIVE_STANDARD, 1);?>">
								<span class="icon fas fa-building fa-fw"></span>
								<div class="title"><?php echo getDolGlobalString('MAIN_INFO_SOCIETE_NOM') ?></div>
							</a>
                            <?php if ($user->hasRight('digiriskdolibarr', 'digiriskelement', 'write')) : ?>
                                <div class="add-container">
                                    <a id="newGroupment" href="<?php echo dol_buildpath('/digiriskdolibarr/view/digiriskelement/digiriskelement_card.php?action=create&element_type=groupment&fk_parent=0', 1);?>">
                                        <div class="wpeo-button button-square-40 button-secondary wpeo-tooltip-event" data-direction="bottom" data-color="light" aria-label="<?php echo $langs->trans('NewGroupment'); ?>"><strong><?php echo $modGroupment->prefix; ?></strong><span class="button-add animated fas fa-plus-circle"></span></div>
                                    </a>
                                    <a id="newWorkunit" href="<?php echo dol_buildpath('/digiriskdolibarr/view/digiriskelement/digiriskelement_card.php?action=create&element_type=workunit&fk_parent=0', 1);?>">
                                        <div class="wpeo-button button-square-40 wpeo-tooltip-event" data-direction="bottom" data-color="light" aria-label="<?php echo $langs->trans('NewWorkUnit'); ?>"><strong><?php echo $modWorkUnit->prefix; ?></strong><span class="button-add animated fas fa-plus-circle"></span></div>
                                    </a>
                                </div>
                            <?php endif; ?>
						</div>
						<?php if ( ! empty($objects) && $objects > 0) : ?>
							<div class="toolbar">
								<div class="toggle-plus tooltip hover" aria-label="<?php echo $langs->trans('UnwrapAll'); ?>"><span class="icon fas fa-plus-square"></span></div>
								<div class="toggle-minus tooltip hover" aria-label="<?php echo $langs->trans('WrapAll'); ?>"><span class="icon fas fa-minus-square"></span></div>
							</div>
						<?php else : ?>
							<div class="society-header">
								<a id="newGroupment" href="<?php echo dol_buildpath('/digiriskdolibarr/view/digiriskelement/digiriskelement_card.php?action=create&element_type=groupment&fk_parent=0', 1);?>">
									<div class="wpeo-button button-square-40 button-secondary wpeo-tooltip-event" data-direction="bottom" data-color="light" aria-label="<?php echo $langs->trans('NewGroupment'); ?>"><strong><?php echo $modGroupment->prefix; ?></strong><span class="button-add animated fas fa-plus-circle"></span></div>
								</a>
								<a id="newWorkunit" href="<?php echo dol_buildpath('/digiriskdolibarr/view/digiriskelement/digiriskelement_card.php?action=create&element_type=workunit&fk_parent=0', 1);?>">
									<div class="wpeo-button button-square-40 wpeo-tooltip-event" data-direction="bottom" data-color="light" aria-label="<?php echo $langs->trans('NewWorkUnit'); ?>"><strong><?php echo $modWorkUnit->prefix; ?></strong><span class="button-add animated fas fa-plus-circle"></span></div>
								</a>
							</div>
						<?php endif; ?>

						<ul class="workunit-list space space-0 first-space" id="space0" value="0">
							<?php display_recurse_tree($digiriskElementTree, 1, $openIds); ?>
							<script>
								// Get previous menu to display it
								var MENU = localStorage.menu;
								if (MENU == null || MENU == '') {
									MENU = new Set()
								} else {
									MENU = JSON.parse(MENU);
									MENU = new Set(MENU);
								}

								MENU.forEach((id) =>  {
									jQuery( '#menu'+id).removeClass( 'fa-chevron-right').addClass( 'fa-chevron-down' );
									jQuery( '#unit'+id ).addClass( 'toggled' );
								});

								<?php
								if ($idToFetch > 0) {
									$object->fetch($idToFetch);
								}
								?>
								var idParent = <?php echo json_encode($object->fk_parent);?> ;

								jQuery( '#menu'+idParent).removeClass( 'fa-chevron-right').addClass( 'fa-chevron-down' );
								jQuery( '#unit'+idParent ).addClass( 'toggled' );

								// Set active unit active
								jQuery( '.digirisk-wrap .navigation-container .unit.active' ).removeClass( 'active' );

								var params = new window.URLSearchParams(window.location.search);
								var id = params.get('id');
								id = !id ? params.get('fromid') : id

								if ((document.URL.match(/digiriskelement/) || document.URL.match(/accident/)) && !document.URL.match(/type=standard/)) {
									var elementBranch = <?php echo json_encode($idToFetch > 0 ? $object->getBranch($idToFetch) : []); ?>;
									elementBranch.forEach((id) =>  {
										jQuery( '#menu'+id).removeClass( 'fa-chevron-right').addClass( 'fa-chevron-down' );
										jQuery( '#unit'+id ).addClass( 'toggled' );
									});

									jQuery( '#unit'  + id ).addClass( 'active' );
									jQuery( '#unit'  + id ).closest( '.unit' ).attr( 'value', id );

									// A creation page carries no id: #unitnull does not exist and offset()
									// comes back undefined, which used to break the whole inline script
									var currentUnit = jQuery( '#unit' + id );
									if (currentUnit.length > 0) {
										jQuery('.navigation-container').animate({
											scrollTop: currentUnit.offset().top - 100
										}, 500);
									}
								}
							</script>
						</ul>
					</div>
				</div>
			</div>
		</div>
	<?php
	// Organization tree dialogs + JS config (shared with the standalone organization page)
	require __DIR__ . '/../core/tpl/digiriskelement/digiriskelement_organization_tree.tpl.php';
}

/**
 * Recursive tree process
 *
 * @param  int   $parentID                  Element parent id of Digirisk Element object
 * @param  int   $depth                     Depth of tree
 * @param  array $digiriskElements          Global Digirisk Element list
 * @param  bool  $addCurrentDigiriskElement Add current digirisk element info
 * @return array $tree                      Global Digirisk Element list after recursive process
 */
function recurse_tree(int $parentID, int $depth, array $digiriskElements, bool $addCurrentDigiriskElement = false): array
{
    $tree = [];

    foreach ($digiriskElements as $digiriskElement) {
        if ($digiriskElement->fk_parent == $parentID || ($digiriskElement->id == $parentID && $addCurrentDigiriskElement)) {
            $tree[$digiriskElement->id] = [
                'id'       => $digiriskElement->id,
                'depth'    => $depth,
                'object'   => $digiriskElement,
                'children' => recurse_tree($digiriskElement->id, $depth + 1, $digiriskElements)
            ];
        }
    }

    return $tree;
}

/**
 * Elements of the GP/UT navigation panel, in rank order
 *
 * Shared by the page and by the branches loaded on demand (#5063). The archived elements are never listed here,
 * they live in the archive tab of their parent element. The bin and the elements inside it are out of the active
 * tree as well, and only come back when DIGIRISKDOLIBARR_SHOW_HIDDEN_DIGIRISKELEMENT is on -- without that branch
 * the config does nothing and a deleted GP/WU cannot be reached from anywhere anymore
 *
 * @param  DigiriskElement $object Element object the fetch runs on (holds the error when it fails)
 * @return array|int               Elements indexed by id, int < 0 if KO
 * @throws Exception
 */
function digirisk_navigation_elements(DigiriskElement $object)
{
    global $conf;

    $statusFilter = 't.status > 0 AND t.status <> ' . DigiriskElement::STATUS_ARCHIVED;
    if (getDolGlobalInt('DIGIRISKDOLIBARR_SHOW_HIDDEN_DIGIRISKELEMENT') > 0) {
        $trashID = $object->getTrashID();
        if ($trashID > 0) {
            $statusFilter = '(' . $statusFilter . ' OR t.rowid = ' . $trashID . ' OR t.status = ' . DigiriskElement::STATUS_TRASHED . ')';
        }
    }

    return $object->fetchAll('', 'ranks', 0, 0, ['customsql' => $statusFilter . ' AND t.entity IN (' . $conf->entity . ')']);
}

/**
 * Groupments rendered unfolded in the navigation panel of a page (#5063)
 *
 * The element of the page and its ancestors: the page shows the branch it is about. Then the groupments the user
 * left open (#5971): rendered with the page, they no longer wait for the whole page to be read before coming by
 * AJAX. Any other branch is left out of the page, and comes by AJAX when the user unfolds it.
 *
 * @param  array           $elements    Elements of the panel, indexed by id
 * @param  int             $currentId   Element of the page, 0 when the page is about none
 * @param  array<int, int> $userOpenIds Groupments the user left open, see digirisk_navigation_cookie_ids()
 * @return array<int, int>              Ids indexed by id
 */
function digirisk_navigation_open_ids(array $elements, int $currentId, array $userOpenIds = []): array
{
    $openIds = [];
    // The guard stops on a loop of parents in corrupted data
    for ($id = $currentId, $guard = 0; $id > 0 && isset($elements[$id]) && !isset($openIds[$id]) && $guard < 100; $guard++) {
        $openIds[$id] = $id;
        $id           = (int) $elements[$id]->fk_parent;
    }

    foreach ($userOpenIds as $id) {
        if (isset($elements[$id])) {
            $openIds[$id] = $id;
        }
    }

    return $openIds;
}

/**
 * Groupments the user left open in the navigation panel (#5971)
 *
 * navigation.js copies the ids kept in localStorage into a cookie at each change, so the page can render their
 * branches unfolded instead of loading them by AJAX once the whole page is read.
 *
 * @return array<int, int> Ids indexed by id
 */
function digirisk_navigation_cookie_ids(): array
{
    $cookie = $_COOKIE['DOLUSERCOOKIE_digirisk_tree_open'] ?? '';

    $ids = [];
    foreach (explode('-', is_string($cookie) ? $cookie : '') as $id) {
        if ((int) $id > 0) {
            $ids[(int) $id] = (int) $id;
        }
    }

    return $ids;
}

/**
 * Answers the navigation panel asking for branches left out of the page, then stops the page (#5063)
 *
 * GET parent_ids: groupments whose children are wanted. GET open_ids: groupments to render unfolded inside them,
 * the branches the user left open, or "all" for "Unwrap all". JSON {parent id: HTML of its children}, rendered
 * by display_recurse_tree() at the depth of the parent, like the page would have.
 *
 * @return void
 * @throws Exception
 */
function digirisk_tree_branches_response(): void
{
    global $db, $user;

    header('Content-Type: application/json');

    $object   = new DigiriskElement($db);
    $elements = $user->hasRight('digiriskdolibarr', 'digiriskelement', 'read') ? digirisk_navigation_elements($object) : -1;
    if (!is_array($elements)) {
        echo json_encode([]);
        exit;
    }

    $toIds = static function (string $list): array {
        $ids = [];
        foreach (explode(',', $list) as $id) {
            if ((int) $id > 0) {
                $ids[(int) $id] = (int) $id;
            }
        }
        return $ids;
    };
    $parentIds = $toIds(GETPOST('parent_ids', 'alphanohtml'));
    $openIds   = GETPOST('open_ids', 'alphanohtml') === 'all' ? true : $toIds(GETPOST('open_ids', 'alphanohtml'));

    $branches = [];
    foreach ($parentIds as $parentId) {
        if (!isset($elements[$parentId])) {
            continue;
        }
        // Depth of the parent in the panel: its children are rendered one level below, as on the page
        $level = 1;
        for ($id = (int) $elements[$parentId]->fk_parent, $guard = 0; $id > 0 && isset($elements[$id]) && $guard < 100; $id = (int) $elements[$id]->fk_parent, $guard++) {
            $level++;
        }
        ob_start();
        display_recurse_tree(recurse_tree($parentId, $level, $elements), $level + 1, $openIds);
        $branches[$parentId] = ob_get_clean();
    }

    echo json_encode($branches);
    exit;
}

function flatten_tree($tree)
{
    $flat = [];

    foreach ($tree as $node) {
        $flat[$node['id']] = [
            'object' => $node['object'],
            'depth'  => $node['depth']
        ];

        if (!empty($node['children'])) {
            $flat += flatten_tree($node['children']);
        }
    }

    return $flat;
}

/**
 * Translate a label built from a risk type, falling back on the generic risk label
 *
 * Risk types other than risk and riskenvironmental are brought by other modules and have no
 * translation of their own here, the derived key would be printed raw
 *
 * @param  string $keyPrefix Key part before the risk type (DigiriskElementShared, ImportShared, Add, ...)
 * @param  string $riskType  Risk type (risk, riskenvironmental or a type brought by another module)
 * @param  string $keySuffix Key part after the risk type (sList, s, Title, ...)
 * @return string            Translated label
 */
function digirisk_trans_risk_type(string $keyPrefix, string $riskType, string $keySuffix = ''): string
{
    global $langs;

    $key   = $keyPrefix . ucfirst($riskType) . $keySuffix;
    $label = $langs->trans($key);
    if ($label != $key) {
        return $label;
    }

    return $langs->trans($keyPrefix . 'Risk' . $keySuffix);
}

/**
 * Render the label of a GP/UT tree row, inline-editable when the user can write.
 *
 * Relies on the generic Saturne contentEditable mechanism (js/modules/contentEditable.js +
 * core/ajax/saturne_update_field.php), the same one used by the banner and the lists, so the
 * save path, the feedback and the permission checks are identical everywhere.
 *
 * The editable node is an inner span, not the <h3> itself: the title grows to fill the row
 * (flex-grow) so its box would drag the hover outline and the ✓ feedback icon away from the
 * text, up against the risk badges.
 *
 * @param  DigiriskElement $object    Element of the row
 * @param  string          $moreClass Extra CSS classes appended to the tag
 * @return string                     HTML of the label
 */
function digirisk_element_label(DigiriskElement $object, string $moreClass = ''): string
{
    global $langs, $user;

    $class = trim('title element-label ' . $moreClass);
    $label = dol_escape_htmltag($object->label);

    if (!$user->hasRight('digiriskdolibarr', 'digiriskelement', 'write')) {
        return '<h3 class="' . $class . '">' . $label . '</h3>';
    }

    return '<h3 class="' . $class . '"><span class="contenteditable" contenteditable="true" role="textbox"'
        . ' aria-label="' . dol_escape_htmltag($langs->trans('Label')) . '"'
        . ' data-field="label"'
        . ' data-id="' . ((int) $object->id) . '"'
        . ' data-element="' . dol_escape_htmltag($object->element . '@' . $object->module) . '"'
        . ' data-type="text"'
        . ' data-error="' . dol_escape_htmltag($langs->trans('ErrorSaving')) . '">' . $label . '</span></h3>';
}

/**
 * Last update of each GP/UT of the entity, shown next to its ref in the navigation tree - issue #1860
 *
 * What updates the risk assessment of an element: a risk added or changed, and its assessments, its actions, the
 * evaluators and the signs of the element, and its review when it was confirmed without a change (#6154). Not the
 * element itself, whose tms moves when the tree is only reordered.
 * Its creation is the date of an element left as it was created. One request for the whole tree, kept for the
 * branches the page renders later (navigation.js loads a folded groupment when it is unfolded)
 *
 * @return array<int, int> Timestamp of the last update, by element id
 */
function digirisk_element_last_updates(): array
{
    global $conf, $db;

    static $lastUpdates = null;
    if ($lastUpdates !== null) {
        return $lastUpdates;
    }

    $entity = (int) $conf->entity;
    $risk   = MAIN_DB_PREFIX . 'digiriskdolibarr_risk';

    $sql  = 'SELECT u.fk_element, MAX(u.tms) AS lastupdate FROM (';
    $sql .= ' SELECT r.fk_element, r.tms FROM ' . $risk . ' AS r WHERE r.entity = ' . $entity;
    $sql .= ' UNION ALL SELECT r.fk_element, ra.tms FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_riskassessment AS ra INNER JOIN ' . $risk . ' AS r ON r.rowid = ra.fk_risk WHERE r.entity = ' . $entity;
    $sql .= ' UNION ALL SELECT r.fk_element, t.tms FROM ' . MAIN_DB_PREFIX . 'projet_task AS t INNER JOIN ' . MAIN_DB_PREFIX . 'projet_task_extrafields AS te ON te.fk_object = t.rowid INNER JOIN ' . $risk . ' AS r ON r.rowid = te.fk_risk WHERE r.entity = ' . $entity;
    $sql .= ' UNION ALL SELECT ev.fk_parent, ev.tms FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_evaluator AS ev WHERE ev.entity = ' . $entity;
    $sql .= ' UNION ALL SELECT rs.fk_element, rs.tms FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_risksign AS rs WHERE rs.entity = ' . $entity;
    $sql .= ' UNION ALL SELECT d.rowid, d.date_creation FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_digiriskelement AS d WHERE d.entity = ' . $entity;
    $sql .= ' UNION ALL SELECT d.rowid, d.date_review FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_digiriskelement AS d WHERE d.entity = ' . $entity . ' AND d.date_review IS NOT NULL';
    $sql .= ') AS u GROUP BY u.fk_element';

    $lastUpdates = [];
    $resql       = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $lastUpdates[(int) $obj->fk_element] = (int) $db->jdate($obj->lastupdate);
        }
        $db->free($resql);
    }

    return $lastUpdates;
}

/**
 *	Display Recursive tree process for the left GP/UT navigation panel.
 *  Keeps the navigation hooks (.unit / #unit / #menu / data-object-id / .sub-list / .toggled)
 *  used by saturneElement.js and adds the organization interactions: drag & drop reorder,
 *  inline rename, quick add, delete and risk cotation badges.
 *
 *  A groupment left folded is rendered without its children (#5063): its list stays empty with data-lazy, the
 *  chevron still tells it has some, and navigation.js loads them when it is unfolded. A groupment of $openIds is
 *  rendered with its children and already unfolded (#5971).
 *
 * @param	array      $digiriskElementTree Global Digirisk Element list after recursive process
 * @param	int        $i                   Current depth
 * @param	array|bool $openIds             Groupments rendered with their children, indexed by id; true for all
 * @return	void
 */
function display_recurse_tree($digiriskElementTree, $i = 1, $openIds = true)
{
    include_once DOL_DOCUMENT_ROOT . '/core/lib/images.lib.php';

    global $conf, $langs, $user;

    $numberingModules = [
        'digiriskelement/groupment' => $conf->global->DIGIRISKDOLIBARR_GROUPMENT_ADDON,
        'digiriskelement/workunit'  => $conf->global->DIGIRISKDOLIBARR_WORKUNIT_ADDON,
    ];

    // Same tree on the tabs other modules add on the GP/UT (#5970), where $moduleNameLowerCase is not Digirisk
    list($modGroupment, $modWorkUnit) = saturne_require_objects_mod($numberingModules, 'digiriskdolibarr');

    if (!$user->hasRight('digiriskdolibarr', 'digiriskelement', 'read')) {
        print $langs->trans('YouDontHaveTheRightToSeeThis');
        return;
    }

    if (empty($digiriskElementTree)) {
        return;
    }

    $riskType    = GETPOSTISSET('risk_type') && !empty(GETPOST('risk_type')) ? GETPOST('risk_type') : 'risk';
    $lastUpdates = digirisk_element_last_updates();

    require_once __DIR__ . '/digiriskdolibarr_feature.lib.php';
    $areRisksShown = digiriskdolibarr_feature_url_visible('/digiriskdolibarr/view/digiriskelement/digiriskelement_risk.php?risk_type=' . $riskType);

    foreach ($digiriskElementTree as $element) {
        $obj         = $element['object'];
        $type        = $obj->element_type;
        $hasChildren = ($type == 'groupment' && count($element['children']) > 0);
        $isRendered  = ($openIds === true || isset($openIds[$obj->id]));
        // A branch rendered is a branch shown unfolded: it no longer waits for the scripts of the end of the page (#5971)
        $isUnfolded  = ($hasChildren && $isRendered);
        $isTrash     = ((int) $obj->id === getDolGlobalInt('DIGIRISKDOLIBARR_DIGIRISKELEMENT_TRASH'));
        // An element sitting in the bin is already deleted: it can only be dragged back out
        $isTrashed   = ((int) $obj->status === DigiriskElement::STATUS_TRASHED);

        // Without the risks, by right or because their module is off, the element opens on its card
        $navLink = $user->hasRight('digiriskdolibarr', 'risk', 'read') && $areRisksShown
            ? dol_buildpath('/digiriskdolibarr/view/digiriskelement/digiriskelement_risk.php?id=' . $obj->id . '&risk_type=' . $riskType, 1)
            : dol_buildpath('/digiriskdolibarr/view/digiriskelement/digiriskelement_card.php?id=' . $obj->id, 1);
        ?>
        <?php if ($isTrash) : ?>
        <hr>
        <?php endif; ?>
        <li class="unit route ui-sortable-handle type-<?php echo $type; ?> level-<?php echo $i; ?><?php echo $isUnfolded ? ' toggled' : ''; ?>" id="unit<?php echo $obj->id; ?>" data-object-id="<?php echo $obj->id; ?>" data-route-id="<?php echo $obj->id; ?>" value="<?php echo $i; ?>">
            <div class="unit-container row-container <?php echo $type; ?>">
                <?php if ($user->hasRight('digiriskdolibarr', 'digiriskelement', 'write') && !$isTrash) : ?>
                <div class="drag-handle"><i class="fas fa-grip-vertical"></i></div>
                <?php endif; ?>

                <?php if ($type == 'groupment' && $hasChildren) : ?>
                <div class="toggle-unit chevron">
                    <i class="toggle-icon fas <?php echo $isUnfolded ? 'fa-chevron-down' : 'fa-chevron-right'; ?>" id="menu<?php echo $obj->id; ?>"></i>
                </div>
                <?php elseif ($type == 'groupment') : ?>
                <div class="chevron"><i class="fas fa-chevron-right chevron-empty"></i></div>
                <?php else : ?>
                <div class="spacer"></div>
                <?php endif; ?>

                <span class="open-media-gallery add-media modal-open photo-container digirisk-element-photo-<?php echo $obj->id; ?>" value="0">
                    <input type="hidden" class="modal-options" data-modal-to-open="media_gallery" data-from-id="<?php echo $obj->id; ?>" data-from-type="<?php echo $type; ?>" data-from-subtype="photo" data-from-subdir="" data-photo-class="digirisk-element-photo-<?php echo $obj->id; ?>"/>
                    <?php
                    $mediaOutput = saturne_show_medias_linked('digiriskdolibarr', $conf->digiriskdolibarr->multidir_output[$conf->entity] . '/' . $type . '/' . $obj->ref, 'small', 1, 0, 0, 0, 40, 40, 1, 1, 0, $type . '/' . $obj->ref, $obj, 'photo', 0, 0, 1, 1, 'cursorpointer');
                    if (strpos($mediaOutput, 'nophoto.png') !== false) {
                        print '<svg class="nophoto-placeholder" width="40" height="40" viewBox="0 0 40 40" fill="none" xmlns="http://www.w3.org/2000/svg"><rect width="40" height="40" rx="6" fill="#f0f0f0"/><path d="M20 16a3 3 0 100 6 3 3 0 000-6z" fill="#bbb"/><path d="M14 13h3l1.5-2h3l1.5 2h3a2 2 0 012 2v10a2 2 0 01-2 2H14a2 2 0 01-2-2V15a2 2 0 012-2z" stroke="#bbb" stroke-width="1.5" fill="none"/></svg>';
                    } else {
                        print $mediaOutput;
                    }
                    ?>
                </span>

                <div class="ref-badge <?php echo $type; ?>-badge">
                    <a id="slider" class="linkElement id<?php echo $obj->id; ?>" value="<?php echo $obj->id; ?>" href="<?php echo $navLink; ?>"><?php echo $obj->ref; ?></a>
                </div>

                <div class="element-text">
                    <?php echo digirisk_element_label($obj, 'name'); ?>
                    <?php if (!$isTrash && !empty($lastUpdates[(int) $obj->id])) : ?>
                    <span class="element-last-update" title="<?php echo dol_escape_htmltag($langs->trans('DigiriskElementLastUpdateHelp')); ?>"><?php echo $langs->trans('DigiriskElementLastUpdate', dol_print_date($lastUpdates[(int) $obj->id], 'day', 'tzuser')); ?></span>
                    <?php endif; ?>
                </div>

                <div class="actions">
                    <?php if ($user->hasRight('digiriskdolibarr', 'digiriskelement', 'write') && $type == 'groupment' && !$isTrash && !$isTrashed) : ?>
                    <div class="wpeo-button button-square-40 button-secondary wpeo-tooltip-event quick-add-btn" data-direction="bottom" data-color="light" aria-label="<?php echo $langs->trans('NewGroupment'); ?>" data-parent-id="<?php echo $obj->id; ?>" data-parent-ref="<?php echo $obj->ref; ?>" data-parent-label="<?php echo dol_escape_htmltag($obj->label); ?>" data-type="groupment"><strong><?php echo $modGroupment->prefix; ?></strong><span class="button-add animated fas fa-plus-circle"></span></div>
                    <div class="wpeo-button button-square-40 wpeo-tooltip-event quick-add-btn" data-direction="bottom" data-color="light" aria-label="<?php echo $langs->trans('NewWorkUnit'); ?>" data-parent-id="<?php echo $obj->id; ?>" data-parent-ref="<?php echo $obj->ref; ?>" data-parent-label="<?php echo dol_escape_htmltag($obj->label); ?>" data-type="workunit"><strong><?php echo $modWorkUnit->prefix; ?></strong><span class="button-add animated fas fa-plus-circle"></span></div>
                    <?php endif; ?>
                    <?php if ($user->hasRight('digiriskdolibarr', 'digiriskelement', 'delete') && !$isTrash && !$isTrashed) : ?>
                    <div class="wpeo-button button-square-40 button-red wpeo-tooltip-event delete-element-btn" data-direction="bottom" data-color="light" aria-label="<?php echo $langs->trans('Delete'); ?>" data-id="<?php echo $obj->id; ?>" data-ref="<?php echo $obj->ref; ?>"><i class="fas fa-trash"></i></div>
                    <?php endif; ?>
                    <?php // The bin is emptied from its card, where the number of elements to delete is confirmed (#3271) ?>
                    <?php if ($isTrash && $hasChildren && $user->hasRight('digiriskdolibarr', 'digiriskelement', 'delete')) : ?>
                    <a class="wpeo-button button-square-40 button-red wpeo-tooltip-event empty-trash-btn" data-direction="bottom" data-color="light" aria-label="<?php echo dol_escape_htmltag($langs->trans('EmptyTrash')); ?>" href="<?php echo dol_buildpath('/digiriskdolibarr/view/digiriskelement/digiriskelement_card.php', 1) . '?id=' . $obj->id . '&action=empty_trash&token=' . newToken(); ?>"><i class="fas fa-dumpster"></i></a>
                    <?php endif; ?>
                </div>
            </div>
            <ul class="sub-list space space-<?php echo $i; ?> ui-sortable <?php echo $type; ?>" id="space<?php echo $obj->id; ?>" value="<?php echo $i; ?>"<?php echo ($hasChildren && !$isRendered) ? ' data-lazy="1"' : ''; ?>><?php if ($isRendered) { display_recurse_tree($element['children'], $i + 1, $openIds); } ?></ul>
        </li>
        <?php if ($isTrash) : ?>
        <hr>
        <?php endif; ?>
        <?php
    }
}

/**
 *	Display Recursive tree for edit
 *
* @param	array $digiriskElementTree Global Digirisk Element list after recursive process
* @param 	int   $i
* @return	void
*/
function display_recurse_tree_organization($digiriskElementTree, $i = 1, $riskInfos = array())
{
	global $langs, $user, $conf;

	if ($user->hasRight('digiriskdolibarr', 'digiriskelement', 'read')) {
		if ( ! empty($digiriskElementTree)) {
			$lastUpdates = digirisk_element_last_updates();
			foreach ($digiriskElementTree as $element) {
                $obj = $element['object'];
                $type = $obj->element_type;
                $hasChildren = ($type == 'groupment' && count($element['children']) > 0);
                $fk_element = $obj->id;

                $counts = array(4 => 0, 3 => 0, 2 => 0, 1 => 0);
                if (!empty($riskInfos['current']['riskByRiskAssessmentCotations'][$fk_element])) {
                    foreach(array(4, 3, 2, 1) as $scale) {
                        $counts[$scale] = isset($riskInfos['current']['riskByRiskAssessmentCotations'][$fk_element][$scale]) ? $riskInfos['current']['riskByRiskAssessmentCotations'][$fk_element][$scale] : 0;
                    }
                }
            ?>
				<li class="route ui-sortable-handle level-<?php echo $i ?>" id="<?php  echo $obj->id; ?>" value="<?php echo $i ?>">
                    <div class="row-container <?php echo $type ?>">
                        <div class="drag-handle"><i class="fas fa-grip-vertical"></i></div>
                        
                        <div class="chevron">
                            <?php if ($type == 'groupment' && $hasChildren) { ?>
                            <i class="fas fa-chevron-down toggle-children"></i>
                            <?php } elseif ($type == 'groupment') { ?>
                            <i class="fas fa-chevron-right chevron-empty"></i>
                            <?php } ?>
                        </div>

                        <div class="photo-container">
                            <?php
                            $mediaOutput = saturne_show_medias_linked('digiriskdolibarr', $conf->digiriskdolibarr->multidir_output[$conf->entity] . '/' . $obj->element_type . '/' . $obj->ref, 'small', 1, 0, 0, 0, 40, 40, 1, 1, 0, $obj->element_type . '/' . $obj->ref, $obj, 'photo', 0, 0, 1, 1, 'cursorpointer');
                            if (strpos($mediaOutput, 'nophoto.png') !== false) {
                                print '<svg class="nophoto-placeholder" width="40" height="40" viewBox="0 0 40 40" fill="none" xmlns="http://www.w3.org/2000/svg"><rect width="40" height="40" rx="6" fill="#f0f0f0"/><path d="M20 16a3 3 0 100 6 3 3 0 000-6z" fill="#bbb"/><path d="M14 13h3l1.5-2h3l1.5 2h3a2 2 0 012 2v10a2 2 0 01-2 2H14a2 2 0 01-2-2V15a2 2 0 012-2z" stroke="#bbb" stroke-width="1.5" fill="none"/></svg>';
                            } else {
                                print $mediaOutput;
                            }
                            ?>
                        </div>

                        <div class="ref-badge <?php echo $type ?>-badge">
                            <a href="<?php echo dol_buildpath('/digiriskdolibarr/view/digiriskelement/digiriskelement_card.php', 1) . '?id=' . $obj->id ?>"><?php echo $obj->ref; ?></a>
                        </div>
                        
                        <?php echo digirisk_element_label($obj); ?>

                        <?php // The elements to review are the ones left unchanged for the longest time: their date is next to the box (#6154) ?>
                        <?php if (!empty($lastUpdates[(int) $obj->id])) { ?>
                        <span class="opacitymedium small nowraponall paddingleft paddingright" title="<?php echo dol_escape_htmltag($langs->trans('DigiriskElementLastUpdateHelp')); ?>"><?php echo $langs->trans('DigiriskElementLastUpdate', dol_print_date($lastUpdates[(int) $obj->id], 'day', 'tzuser')); ?></span>
                        <?php } ?>
                        <?php if ($user->hasRight('digiriskdolibarr', 'digiriskelement', 'write') && $obj->isReviewable()) { ?>
                        <input type="checkbox" class="element-review-check marginleftonly marginrightonly" name="toselect[]" value="<?php echo ((int) $obj->id); ?>" form="element-review-form" aria-label="<?php echo dol_escape_htmltag($langs->trans('SelectElementToReview', $obj->ref)); ?>">
                        <?php } ?>

                        <div class="risk-badges">
                            <?php foreach(array(4 => 'black', 3 => 'red', 2 => 'orange', 1 => 'grey') as $scale => $colorClass) { ?>
                            <span class="badge <?php echo $colorClass ?><?php echo (empty($counts[$scale]) ? ' empty' : '') ?>"><?php echo $counts[$scale] ?></span>
                            <?php } ?>
                        </div>

                        <div class="actions">
                            <?php if ($user->hasRight('digiriskdolibarr', 'digiriskelement', 'write') && $type == 'groupment') { ?>
                            <div class="wpeo-button button-square-40 button-secondary wpeo-tooltip-event quick-add-btn" data-direction="bottom" data-color="light" aria-label="<?php echo $langs->trans('NewGroupment'); ?>" data-parent-id="<?php echo $obj->id ?>" data-parent-ref="<?php echo $obj->ref ?>" data-parent-label="<?php echo dol_escape_htmltag($obj->label) ?>" data-type="groupment"><strong>GP</strong><span class="button-add animated fas fa-plus-circle"></span></div>
                            <div class="wpeo-button button-square-40 wpeo-tooltip-event quick-add-btn" data-direction="bottom" data-color="light" aria-label="<?php echo $langs->trans('NewWorkUnit'); ?>" data-parent-id="<?php echo $obj->id ?>" data-parent-ref="<?php echo $obj->ref ?>" data-parent-label="<?php echo dol_escape_htmltag($obj->label) ?>" data-type="workunit"><strong>UT</strong><span class="button-add animated fas fa-plus-circle"></span></div>
                            <?php } ?>
                            <?php if ($user->hasRight('digiriskdolibarr', 'digiriskelement', 'delete')) { ?>
                            <div class="wpeo-button button-square-40 button-red wpeo-tooltip-event delete-element-btn" data-direction="bottom" data-color="light" aria-label="<?php echo $langs->trans('Delete'); ?>" data-id="<?php echo $obj->id ?>" data-ref="<?php echo $obj->ref ?>"><i class="fas fa-trash"></i></div>
                            <?php } ?>
                        </div>
                    </div>
					<ul class="space space-<?php echo $i; ?> ui-sortable <?php echo $type ?>" id="space<?php echo $obj->id?>" value="<?php echo $i ?>"><?php display_recurse_tree_organization($element['children'], $i + 1, $riskInfos) ?></ul>
				</li>
			<?php }
		}
	} else {
		print $langs->trans('YouDontHaveTheRightToSeeThis');
	}
}

/**
*  Return a link to the user card (with optionaly the picto)
*  Use this->id,this->lastname, this->firstname
*
* @param  User   $object                    User object
* @param  int	 $withpictoimg				Include picto in link (0=No picto, 1=Include picto into link, 2=Only picto, -1=Include photo into link, -2=Only picto photo, -3=Only photo very small)
* @param  string $option					On what the link point to ('leave', 'nolink', )
* @param  int    $infologin      			0=Add default info tooltip, 1=Add complete info tooltip, -1=No info tooltip
* @param  int	 $notooltip					1=Disable tooltip on picto and name
* @param  int	 $maxlen					Max length of visible username
* @param  int	 $hidethirdpartylogo		Hide logo of thirdparty if user is external user
* @param  string $mode               		''=Show firstname and lastname, 'firstname'=Show only firstname, 'firstelselast'=Show firstname or lastname if not defined, 'login'=Show login
* @param  string $morecss            		Add more css on link
* @param  int    $save_lastsearch_value    	-1=Auto, 0=No save of lastsearch_values when clicking, 1=Save lastsearch_values whenclicking
* @param  int    $display_initials          Show only initials for firstname/lastname of user
* @return string							String with URL
*/
function getNomUrlUser(User $object, $withpictoimg = 0, $option = '', $infologin = 0, $notooltip = 0, $maxlen = 24, $hidethirdpartylogo = 0, $mode = '', $morecss = '', $save_lastsearch_value = -1, $display_initials = 1)
{
	global $langs, $conf, $db, $hookmanager, $dolibarr_main_demo;
	global $menumanager;

	if ( ! empty($conf->global->MAIN_OPTIMIZEFORTEXTBROWSER) && $withpictoimg) $withpictoimg = 0;

	$result = ''; $label = '';

	if ( ! empty($object->photo)) {
		$label .= '<div class="photointooltip">';
		$label .= Form::showphoto('userphoto', $object, 0, 60, 0, 'photowithmargin photologintooltip', 'small', 0, 1); // Force height to 60 so we total height of tooltip can be calculated and collision can be managed
		$label .= '</div><div style="clear: both;"></div>';
	}

	// Info Login
	$company = '';
	$companylink = '';
	$label                               .= '<div class="centpercent">';
	$label                               .= '<u>' . $langs->trans("User") . '</u><br>';
	$label                               .= '<b>' . $langs->trans('Name') . ':</b> ' . $object->getFullName($langs, '');
	if ( ! empty($object->login)) $label .= '<br><b>' . $langs->trans('Login') . ':</b> ' . $object->login;
	if ( ! empty($object->job)) $label   .= '<br><b>' . $langs->trans("Job") . ':</b> ' . $object->job;
	$label                               .= '<br><b>' . $langs->trans("Email") . ':</b> ' . $object->email;
	if ( ! empty($object->phone)) $label .= '<br><b>' . $langs->trans("Phone") . ':</b> ' . $object->phone;
	if ( ! empty($object->admin))
		$label                           .= '<br><b>' . $langs->trans("Administrator") . '</b>: ' . yn($object->admin);
	if ( ! empty($object->socid)) {	// Add thirdparty for external users
		$thirdpartystatic = new Societe($db);
		$thirdpartystatic->fetch($object->socid);
		if (empty($hidethirdpartylogo)) $companylink = ' ' . $thirdpartystatic->getNomUrl(2, (($option == 'nolink') ? 'nolink' : '')); // picto only of company
		$company                                     = ' (' . $langs->trans("Company") . ': ' . $thirdpartystatic->name . ')';
	}
	$type   = ($object->socid ? $langs->trans("External") . $company : $langs->trans("Internal"));
	$label .= '<br><b>' . $langs->trans("Type") . ':</b> ' . $type;
	$label .= '<br><b>' . $langs->trans("Status") . '</b>: ' . $object->getLibStatut(4);
	$label .= '</div>';
	if ($infologin > 0) {
		$label                                                        .= '<br>';
		$label                                                        .= '<br><u>' . $langs->trans("Session") . '</u>';
		$label                                                        .= '<br><b>' . $langs->trans("IPAddress") . '</b>: ' . $_SERVER["REMOTE_ADDR"];
		if ( ! empty($conf->global->MAIN_MODULE_MULTICOMPANY)) $label .= '<br><b>' . $langs->trans("ConnectedOnMultiCompany") . ':</b> ' . $conf->entity . ' (user entity ' . $object->entity . ')';
		$label                                                        .= '<br><b>' . $langs->trans("AuthenticationMode") . ':</b> ' . $_SESSION["dol_authmode"] . (empty($dolibarr_main_demo) ? '' : ' (demo)');
		$label                                                        .= '<br><b>' . $langs->trans("ConnectedSince") . ':</b> ' . dol_print_date($object->datelastlogin, "dayhour", 'tzuser');
		$label                                                        .= '<br><b>' . $langs->trans("PreviousConnexion") . ':</b> ' . dol_print_date($object->datepreviouslogin, "dayhour", 'tzuser');
		$label                                                        .= '<br><b>' . $langs->trans("CurrentTheme") . ':</b> ' . $conf->theme;
		$label                                                        .= '<br><b>' . $langs->trans("CurrentMenuManager") . ':</b> ' . $menumanager->name;
		$s                                                             = picto_from_langcode($langs->getDefaultLang());
		$label                                                        .= '<br><b>' . $langs->trans("CurrentUserLanguage") . ':</b> ' . ($s ? $s . ' ' : '') . $langs->getDefaultLang();
		$label                                                        .= '<br><b>' . $langs->trans("Browser") . ':</b> ' . $conf->browser->name . ($conf->browser->version ? ' ' . $conf->browser->version : '') . ' (' . $_SERVER['HTTP_USER_AGENT'] . ')';
		$label                                                        .= '<br><b>' . $langs->trans("Layout") . ':</b> ' . $conf->browser->layout;
		$label                                                        .= '<br><b>' . $langs->trans("Screen") . ':</b> ' . $_SESSION['dol_screenwidth'] . ' x ' . $_SESSION['dol_screenheight'];
		if ($conf->browser->layout == 'phone') $label                 .= '<br><b>' . $langs->trans("Phone") . ':</b> ' . $langs->trans("Yes");
		if ( ! empty($_SESSION["disablemodules"])) $label             .= '<br><b>' . $langs->trans("DisabledModules") . ':</b> <br>' . join(', ', explode(',', $_SESSION["disablemodules"]));
	}
	if ($infologin < 0) $label = '';

	$url                         = DOL_URL_ROOT . '/user/card.php?id=' . $object->id;
	if ($option == 'leave') $url = DOL_URL_ROOT . '/holiday/list.php?id=' . $object->id;

	if ($option != 'nolink') {
		// Add param to save lastsearch_values or not
		$add_save_lastsearch_values                                                                                      = ($save_lastsearch_value == 1 ? 1 : 0);
		if ($save_lastsearch_value == -1 && preg_match('/list\.php/', $_SERVER["PHP_SELF"])) $add_save_lastsearch_values = 1;
		if ($add_save_lastsearch_values) $url                                                                           .= '&save_lastsearch_values=1';
	}

	$linkclose = "";
	if ($option == 'blank') {
		$linkclose .= ' target=_blank';
	}
	$linkstart = '<a href="' . $url . '"';
	if (empty($notooltip)) {
		if ( ! empty($conf->global->MAIN_OPTIMIZEFORTEXTBROWSER)) {
			$langs->load("users");
			$label      = $langs->trans("ShowUser");
			$linkclose .= ' alt="' . dol_escape_htmltag($label, 1) . '"';
		}
		$linkclose .= ' title="' . dol_escape_htmltag($label, 1) . '"';
		$linkclose .= ' class="classfortooltip' . ($morecss ? ' ' . $morecss : '') . '"';

		/*
		 $hookmanager->initHooks(array('userdao'));
		 $parameters=array('id'=>$object->id);
		 $reshook=$hookmanager->executeHooks('getnomurltooltip',$parameters,$object,$action);    // Note that $action and $object may have been modified by some hooks
		 if ($reshook > 0) $linkclose = $hookmanager->resPrint;
		 */
	}

	$linkstart .= $linkclose . '>';
	$linkend    = '</a>';

	//if ($withpictoimg == -1) $result.='<div class="nowrap">';
	$result .= (($option == 'nolink') ? '' : $linkstart);
	if ($withpictoimg) {
		$paddafterimage                              = '';
		if (abs($withpictoimg) == 1) $paddafterimage = 'style="margin-' . ($langs->trans("DIRECTION") == 'rtl' ? 'left' : 'right') . ': 3px;"';
		// Only picto
		if ($withpictoimg > 0) $picto = '<!-- picto user --><span class="nopadding userimg' . ($morecss ? ' ' . $morecss : '') . '">' . img_object('', 'user', $paddafterimage . ' ' . ($notooltip ? '' : 'class="paddingright classfortooltip"'), 0, 0, $notooltip ? 0 : 1) . '</span>';
		// Picto must be a photo
		else $picto = '<!-- picto photo user --><span class="nopadding userimg' . ($morecss ? ' ' . $morecss : '') . '"' . ($paddafterimage ? ' ' . $paddafterimage : '') . '>' . Form::showphoto('userphoto', $object, 0, 0, 0, 'userphoto' . ($withpictoimg == -3 ? 'small' : ''), 'mini', 0, 1) . '</span>';
		$result    .= $picto;
	}

	if ($withpictoimg > -2 && $withpictoimg != 2 && $display_initials) {
		$initials = '';
		if (dol_strlen($object->firstname)) {
			$initials .= str_split($object->firstname, 1)[0];
		}
		if (dol_strlen($object->lastname)) {
			$initials .= str_split($object->lastname, 1)[0];
		}
		if (empty($conf->global->MAIN_OPTIMIZEFORTEXTBROWSER)) $result .= '<span class=" nopadding usertext' . (( ! isset($object->statut) || $object->statut) ? '' : ' strikefordisabled') . ($morecss ? ' ' . $morecss : '') . '">';
		if ($mode == 'login') $result                                  .= $initials;
		else $result                                                   .= $initials;
		if (empty($conf->global->MAIN_OPTIMIZEFORTEXTBROWSER)) $result .= '</span>';
	} elseif ($display_initials == 0) {
		if (empty($conf->global->MAIN_OPTIMIZEFORTEXTBROWSER)) {
			$result .= '<span class="nopadding usertext' . (( ! isset($object->statut) || $object->statut) ? '' : ' strikefordisabled') . ($morecss ? ' ' . $morecss : '') . '">';
		}
		if ($mode == 'login') {
			$result .= dol_string_nohtmltag(dol_trunc($object->login, $maxlen));
		} else {
			$result .= dol_string_nohtmltag($object->getFullName($langs, '', ($mode == 'firstelselast' ? 3 : ($mode == 'firstname' ? 2 : -1)), $maxlen));
		}
		if (empty($conf->global->MAIN_OPTIMIZEFORTEXTBROWSER)) {
			$result .= '</span>';
		}
	}
	$result .= (($option == 'nolink') ? '' : $linkend);
	//if ($withpictoimg == -1) $result.='</div>';

	$result .= $companylink;

	global $action;
	$hookmanager->initHooks(array('userdao'));
	$parameters               = array('id' => $object->id, 'getnomurluser' => $result);
	$reshook                  = $hookmanager->executeHooks('getNomUrlUser', $parameters, $object, $action); // Note that $action and $object may have been modified by some hooks
	if ($reshook > 0) $result = $hookmanager->resPrint;
	else $result             .= $hookmanager->resPrint;

	return $result;
}

/**
 * Return a ticket reference as a clickable getNomUrl link for the public ticket interface.
 *
 * The public pages are NOLOGIN, so $user is never loaded from the session. We detect an active
 * back-office session through $_SESSION['dol_login'] and only render a link when that user is
 * connected and holds the ticket read permission, otherwise we keep the bold reference.
 *
 * @param  Ticket $ticket Ticket object, already fetched
 * @return string         getNomUrl link if connected with read access, '<b>ref</b>' otherwise
 */
function getNomUrlTicketPublic(Ticket $ticket): string
{
	global $db;

	$display = '<b>' . $ticket->ref . '</b>';
	if (!empty($_SESSION['dol_login'])) {
		$connectedUser = new User($db);
		if ($connectedUser->fetch(0, $_SESSION['dol_login']) > 0) {
			// fetch() does not populate rights, so hasRight() would always return 0 without this
			$connectedUser->loadRights('ticket');
			if ($connectedUser->hasRight('ticket', 'read')) {
				// Tooltip disabled: the public interface does not load Dolibarr tooltip CSS/JS
				$display = $ticket->getNomUrl(1, '', 1);
			}
		}
	}

	return $display;
}

/**
 *	Show category image
 *
* @param object	$object
* @param string $upload_dir
*/
function show_category_image($object, $upload_dir, $noprint = 0)
{

	global $langs;
	$nbphoto = 0;
	$nbbyrow = 5;

	$maxWidth  = 160;
	$maxHeight = 120;

	$pdir = get_exdir($object->id, 2, 0, 0, $object, 'category') . $object->id . "/photos/";
	$dir  = $upload_dir . '/' . $pdir;

	$listofphoto = $object->liste_photos($dir);
	if (is_array($listofphoto) && count($listofphoto)) {
		//      print '<br>';
		//      print '<table width="100%" valign="top" align="center">';

		foreach ($listofphoto as $key => $obj) {
			$nbphoto++;

			//          if ($nbbyrow && ($nbphoto % $nbbyrow == 1)) print '<tr align=center valign=middle border=1>';
			//          if ($nbbyrow) print '<td width="'.ceil(100 / $nbbyrow).'%" class="">';


			// Si fichier vignette disponible, on l'utilise, sinon on utilise photo origine
			if ($obj['photo_vignette']) {
				$filename = $obj['photo_vignette'];
			} else {
				$filename = $obj['photo'];
			}

			// Nom affiche
			//$viewfilename = $obj['photo'];

			// Taille de l'image
			$object->get_image_size($dir . $filename);
			$imgWidth  = ($object->imgWidth < $maxWidth) ? $object->imgWidth : $maxWidth;
			$imgHeight = ($object->imgHeight < $maxHeight) ? $object->imgHeight : $maxHeight;

			if ($noprint) {
				$out = '<img border="0" width="' . $imgWidth . '" height="' . $imgHeight . '" src="' . dol_buildpath('/digiriskdolibarr/documents/viewimage.php', 1) . '?modulepart=category&entity=' . $object->entity . '&file=' . urlencode($pdir . $filename) . '">';
			} else {
				print '<img border="0" width="' . $imgWidth . '" height="' . $imgHeight . '" src="' . dol_buildpath('/digiriskdolibarr/documents/viewimage.php', 1) . '?modulepart=category&entity=' . $object->entity . '&file=' . urlencode($pdir . $filename) . '">';
			}

			//          if ($nbbyrow) print '</td>';
			//          if ($nbbyrow && ($nbphoto % $nbbyrow == 0)) print '</tr>';

		}

		// Ferme tableau
		while ($nbphoto % $nbbyrow) {
			$nbphoto++;
		}

		//      print '</table>';
	}

	if ($nbphoto < 1) {
		if (!$noprint) {
			print '<div class="opacitymedium">' . $langs->trans("NoPhotoYet") . "</div>";
		}
	}

	if ($noprint) {
		return $out;
	}
}

/**
* @param $sdir
* @param string $size
* @param int $maxHeight
* @param int $maxWidth
* @return string
*/
function digirisk_show_medias($sdir, $size = '', $maxHeight = 80, $maxWidth = 80)
{
	global $conf, $langs;

	include_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
	include_once DOL_DOCUMENT_ROOT . '/core/lib/images.lib.php';

	$sortfield = 'date';
	$sortorder = 'desc';
	$dir       = $sdir . '/';

	$return  = '<!-- Photo -->' . "\n";
	$nbphoto = 0;

	$filearray = dol_dir_list($dir, "files", 0, '', '(\.meta|_preview.*\.png)$', $sortfield, SORT_DESC, 1);
	$j         = 0;

	if (count($filearray)) {
		print '<div class="wpeo-gridlayout grid-4 grid-gap-3 grid-margin-2 ecm-photo-list ecm-photo-list">';
		if ($sortfield && $sortorder) {
			$filearray = dol_sort_array($filearray, $sortfield, $sortorder);
		}
		foreach ($filearray as $key => $val) {
			if (preg_match('/' . $size . '/', $val['name'])) {
				$file = $val['name'];

				if (image_format_supported($file) >= 0) {
					$nbphoto++;

					if ($size == 'small') {   // Format vignette
						$relativepath = 'digiriskdolibarr/medias/thumbs';
						$modulepart   = 'ecm';
						$path         = DOL_URL_ROOT . '/document.php?modulepart=' . $modulepart . '&attachment=0&file=' . str_replace('/', '%2F', $relativepath);
						?>

						<div class="center clickable-photo clickable-photo<?php echo $j; ?>" value="<?php echo $j; ?>" element="risk-evaluation">
							<figure class="photo-image">
								<?php
								$urladvanced = getAdvancedPreviewUrl($modulepart, 'digiriskdolibarr/medias/' . preg_replace('/_' . $size . '/', '', $val['relativename']), 0, 'entity=' . $conf->entity); ?>
								<a class="clicked-photo-preview" href="<?php echo $urladvanced; ?>">
									<div class="wpeo-button button-square-30 button-transparent wpeo-tooltip-event" aria-label="<?php echo $langs->trans('Preview'); ?>">
										<i class="fas fa-search-plus"></i>
									</div>
								</a>
								<?php if (image_format_supported($val['name']) >= 0) : ?>
									<?php $fullpath = $path . '/' . urlencode($val['relativename']) . '&entity=' . $conf->entity; ?>
								<input class="filename" type="hidden" value="<?php echo preg_replace('/_' . $size . '/', '', $val['name']) ?>">
								<img class="photo photo<?php echo $j ?>" height="<?php echo $maxHeight; ?>" width="<?php echo $maxWidth; ?>" src="<?php echo $fullpath; ?>">
								<?php endif; ?>
							</figure>
							<div class="title"><?php echo preg_replace('/_' . $size . '/', '', $val['name']); ?></div>
						</div><?php
						$j++;
					}
				}
			}
		}
		print '</div>';
	} else {
		// Display media library is empty if no media uploaded
		if (!is_array($_FILES['userfile']['tmp_name'])) {
			print($langs->trans("EmptyMediaLibrary"));
		}
	}

	return $return;
}

/**
 *  Show photos of an object (nbmax maximum), into several columns
 *
 *  @param		string	$modulepart		'product', 'ticket', ...
 *  @param      string	$sdir        	Directory to scan (full absolute path)
 *  @param      string	$size        	0=original size, 1='small' use thumbnail if possible
 *  @param      int		$nbmax       	Nombre maximum de photos (0=pas de max)
 *  @param      int		$nbbyrow     	Number of image per line or -1 to use div. Used only if size=1.
 * 	@param		int		$showfilename	1=Show filename
 * 	@param		int		$showaction		1=Show icon with action links (resize, delete)
 * 	@param		int		$maxHeight		Max height of original image when size='small' (so we can use original even if small requested). If 0, always use 'small' thumb image.
 * 	@param		int		$maxWidth		Max width of original image when size='small'
 *  @param      int     $nolink         Do not add a href link to view enlarged imaged into a new tab
 *  @param      int     $notitle        Do not add title tag on image
 *  @param		int		$usesharelink	Use the public shared link of image (if not available, the 'nophoto' image will be shown instead)
 *  @param		string  $subdir			Subdirectory to scan
 *  @param		object	$object			Object element
 *  @return     string					Html code to show photo. Number of photos shown is saved in this->nbphoto
 */
function digirisk_show_medias_linked($modulepart, $sdir, $size = '', $nbmax = 0, $nbbyrow = 5, $showfilename = 0, $showaction = 0, $maxHeight = 120, $maxWidth = 160, $nolink = 0, $notitle = 0, $usesharelink = 0, $subdir = "", $object = null)
{
	global $conf, $langs;

	include_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
	include_once DOL_DOCUMENT_ROOT . '/core/lib/images.lib.php';

	$sortfield = 'position_name';
	$sortorder = 'desc';

	$dir  = $sdir . '/' . $object->ref . '/';
	$pdir = $subdir . '/' . $object->ref . '/';

	// Defined relative dir to DOL_DATA_ROOT
	if ($dir) {
		$relativedir = preg_replace('/^' . preg_quote(DOL_DATA_ROOT, '/') . '/', '', $dir);
		$relativedir = preg_replace('/^[\\/]/', '', $relativedir);
		preg_replace('/[\\/]$/', '', $relativedir);
	}

	$dirthumb  = $dir . 'thumbs/';
	$pdirthumb = $pdir . 'thumbs/';

	$return  = '<!-- Photo -->' . "\n";
	$nbphoto = 0;

	$filearray = dol_dir_list($dir, "files", 0, '', '(\.meta|_preview.*\.png)$', $sortfield, SORT_DESC, 1);
	if (count($filearray)) {
		if ($sortfield && $sortorder) {
			$filearray = dol_sort_array($filearray, $sortfield, $sortorder);
		}
		$return .= '<div class=" wpeo-gridlayout grid-4 grid-gap-3 grid-margin-2 valigntop center centpercent" style="height:50%; border: 0; padding: 2px; border-spacing: 2px; border-collapse: separate;">';

		foreach ($filearray as $key => $val) {
			$return .= '<div class="media-container">';
			$photo   = '';
			$file    = $val['name'];

			//if (! utf8_check($file)) $file=utf8_encode($file);	// To be sure file is stored in UTF8 in memory

			//if (dol_is_file($dir.$file) && image_format_supported($file) >= 0)
			if (image_format_supported($file) >= 0) {
				$nbphoto++;
				$photo        = $file;
				$viewfilename = $file;

				if ($size == 1 || $size == 'small') {   // Format vignette
					// Find name of thumb file
					$photo_vignette                                                  = basename(getImageFileNameForSize($dir . $file, '_small'));
					if ( ! dol_is_file($dirthumb . $photo_vignette)) $photo_vignette = '';

					// Get filesize of original file
					$imgarray = dol_getImageSize($dir . $photo);

					if ($nbbyrow > 0) {
						if ($nbphoto == 1) $return .= '<table class="valigntop center centpercent" style="border: 0; padding: 2px; border-spacing: 2px; border-collapse: separate;">';

						if ($nbphoto % $nbbyrow == 1) $return .= '<tr class="center valignmiddle" style="border: 1px">';
						$return                               .= '<td style="width: ' . ceil(100 / $nbbyrow) . '%" class="photo">';
					} elseif ($nbbyrow < 0) $return .= '<div class="inline-block">';

					$return .= "\n";

					$relativefile = preg_replace('/^\//', '', $pdir . $photo);
					if (empty($nolink)) {
						$urladvanced               = getAdvancedPreviewUrl($modulepart, $relativefile, 0, 'entity=' . $conf->entity);
						if ($urladvanced) $return .= '<a href="' . $urladvanced . '">';
						else $return              .= '<a href="' . DOL_URL_ROOT . '/viewimage.php?modulepart=' . $modulepart . '&entity=' . $conf->entity . '&file=' . urlencode($pdir . $photo) . '" class="aphoto" target="_blank">';
					}

					// Show image (width height=$maxHeight)
					// Si fichier vignette disponible et image source trop grande, on utilise la vignette, sinon on utilise photo origine
					$alt               = $langs->transnoentitiesnoconv('File') . ': ' . $relativefile;
					$alt              .= ' - ' . $langs->transnoentitiesnoconv('Size') . ': ' . $imgarray['width'] . 'x' . $imgarray['height'];
					if ($notitle) $alt = '';
					if ($usesharelink) {
						if ($val['share']) {
							if (empty($maxHeight) || $photo_vignette && $imgarray['height'] > $maxHeight) {
								$return .= '<!-- Show original file (thumb not yet available with shared links) -->';
								$return .= '<img width="65" height="65" class="photo photowithmargin clicked-photo-preview" height="' . $maxHeight . '" src="' . DOL_URL_ROOT . '/viewimage.php?hashp=' . urlencode($val['share']) . '" title="' . dol_escape_htmltag($alt) . '">';
							} else {
								$return .= '<!-- Show original file -->';
								$return .= '<img  width="65" height="65" class="photo photowithmargin clicked-photo-preview" height="' . $maxHeight . '" src="' . DOL_URL_ROOT . '/viewimage.php?hashp=' . urlencode($val['share']) . '" title="' . dol_escape_htmltag($alt) . '">';
							}
						} else {
							$return .= '<!-- Show nophoto file (because file is not shared) -->';
							$return .= '<img  width="65" height="65" class="photo photowithmargin" height="' . $maxHeight . '" src="' . DOL_URL_ROOT . '/public/theme/common/nophoto.png" title="' . dol_escape_htmltag($alt) . '">';
						}
					} elseif (empty($maxHeight) || $photo_vignette && $imgarray['height'] > $maxHeight) {
						$return .= '<!-- Show thumb -->';
						$return .= '<img width="' . $maxWidth . '" height="' . $maxHeight . '" class="photo clicked-photo-preview"  src="' . DOL_URL_ROOT . '/viewimage.php?modulepart=' . $modulepart . '&entity=' . $conf->entity . '&file=' . urlencode($pdirthumb . $photo_vignette) . '" title="' . dol_escape_htmltag($alt) . '">';
					} else {
						$return .= '<!-- Show original file -->';
						$return .= '<img width="' . $maxWidth . '" height="' . $maxHeight . '" class="photo photowithmargin  clicked-photo-preview" height="' . $maxHeight . '" src="' . DOL_URL_ROOT . '/viewimage.php?modulepart=' . $modulepart . '&entity=' . $conf->entity . '&file=' . urlencode($pdir . $photo) . '" title="' . dol_escape_htmltag($alt) . '">';
					}

					if (empty($nolink)) $return .= '</a>';
					$return                     .= "\n";
					if ($showfilename) $return  .= '<br>' . $viewfilename;
					if ($showaction) {
						$return .= '<br>';
						// On propose la generation de la vignette si elle n'existe pas et si la taille est superieure aux limites
						if ($photo_vignette && (image_format_supported($photo) > 0) && ($object->imgWidth > $maxWidth || $object->imgHeight > $maxHeight)) {
							$return .= '<a href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '&amp;action=addthumb&amp;file=' . urlencode($pdir . $viewfilename) . '">' . img_picto($langs->trans('GenerateThumb'), 'refresh') . '&nbsp;&nbsp;</a>';
						}
					}
					$return .= "\n";

					if ($nbbyrow > 0) {
						$return                                 .= '</td>';
						if (($nbphoto % $nbbyrow) == 0) $return .= '</tr>';
					} elseif ($nbbyrow < 0) $return .= '</div>';
				}

				if (empty($size)) {     // Format origine
					$return .= '<img class="photo photowithmargin" src="' . DOL_URL_ROOT . '/viewimage.php?modulepart=' . $modulepart . '&entity=' . $conf->entity . '&file=' . urlencode($pdir . $photo) . '">';

					if ($showfilename) $return .= '<br>' . $viewfilename;
				}

				// On continue ou on arrete de boucler ?
				if ($nbmax && $nbphoto >= $nbmax) break;
			}
			$return .= '<div>
				<div class="wpeo-button button-square-50 button-blue media-gallery-favorite" value="' . $object->id . '">
				<input class="element-linked-id" type="hidden" value="' . ($object->id > 0 ? $object->id : 0) . '">
				<input class="filename" type="hidden" value="' . $photo . '">
				<i class="' . (GETPOST('favorite') == $photo ? 'fas' : ($object->photo == $photo ? 'fas' : 'far')) . ' fa-star button-icon"></i>
			</div>
			<div class="wpeo-button button-square-50 button-grey media-gallery-unlink" value="' . $object->id . '">
				<input class="element-linked-id" type="hidden" value="' . ($object->id > 0 ? $object->id : 0) . '">
				<input class="filename" type="hidden" value="' . $photo . '">
				<i class="fas fa-unlink button-icon"></i>
			</div></div></div>';
		}
		$return .= "</div>\n";

		if ($size == 1 || $size == 'small') {
			if ($nbbyrow > 0) {
				// Ferme tableau
				while ($nbphoto % $nbbyrow) {
					$return .= '<td style="width: ' . ceil(100 / $nbbyrow) . '%">&nbsp;</td>';
					$nbphoto++;
				}

				if ($nbphoto) $return .= '</table>';
			}
		}
	} else {
		print $langs->trans('NoMediaLinked');
	}
	if (is_object($object)) {
		$object->nbphoto = $nbphoto;
	}
	return $return;
}

/**
 * Load list of objects in memory from the database.
 *
 * @param  string      $sortorder    Sort Order
 * @param  string      $sortfield    Sort field
 * @param  int         $limit        limit
 * @param  int         $offset       Offset
 * @param  array       $filter       Filter array. Example array('field'=>'valueforlike', 'customurl'=>...)
 * @param  string      $filtermode   Filter mode (AND or OR)
 * @return array|int                 int <0 if KO, array of pages if OK
 * @throws Exception
*/
function fetchAllSocPeople($sortorder = '', $sortfield = '', $limit = 0, $offset = 0, array $filter = array(), $filtermode = 'AND')
{
	global $db;

	dol_syslog(__METHOD__, LOG_DEBUG);

	$records = array();
	$errors  = array();

	$sql  = "SELECT c.rowid, c.entity, c.fk_soc, c.ref_ext, c.civility as civility_code, c.lastname, c.firstname,";
	$sql .= " c.address, c.statut, c.zip, c.town,";
	$sql .= " c.fk_pays as country_id,";
	$sql .= " c.fk_departement as state_id,";
	$sql .= " c.birthday,";
	$sql .= " c.poste, c.phone, c.phone_perso, c.phone_mobile, c.fax, c.email,";
	$sql .= " c.socialnetworks,";
	$sql .= " c.photo,";
	$sql .= " c.priv, c.note_private, c.note_public, c.default_lang, c.canvas,";
	$sql .= " c.fk_prospectcontactlevel, c.fk_stcommcontact, st.libelle as stcomm, st.picto as stcomm_picto,";
	$sql .= " c.import_key,";
	$sql .= " c.datec as date_creation, c.tms as date_modification,";
	$sql .= " co.label as country, co.code as country_code,";
	$sql .= " d.nom as state, d.code_departement as state_code,";
	$sql .= " u.rowid as user_id, u.login as user_login,";
	$sql .= " s.nom as socname, s.address as socaddress, s.zip as soccp, s.town as soccity, s.default_lang as socdefault_lang";
	$sql .= " FROM " . MAIN_DB_PREFIX . "socpeople as c";
	$sql .= " LEFT JOIN " . MAIN_DB_PREFIX . "c_country as co ON c.fk_pays = co.rowid";
	$sql .= " LEFT JOIN " . MAIN_DB_PREFIX . "c_departements as d ON c.fk_departement = d.rowid";
	$sql .= " LEFT JOIN " . MAIN_DB_PREFIX . "user as u ON c.rowid = u.fk_socpeople";
	$sql .= " LEFT JOIN " . MAIN_DB_PREFIX . "societe as s ON c.fk_soc = s.rowid";
	$sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'c_stcommcontact as st ON c.fk_stcommcontact = st.id';
	$sql .= " WHERE c.entity IN (" . getEntity('socpeople') . ")";
	// Manage filter
	$sqlwhere = array();
	if (count($filter) > 0) {
		foreach ($filter as $key => $value) {
			if ($key == 't.rowid') {
				$sqlwhere[] = $key . '=' . $value;
			} elseif (strpos($key, 'date') !== false) {
				$sqlwhere[] = $key . ' = \'' . $db->idate($value) . '\'';
			} elseif ($key == 'customsql') {
				$sqlwhere[] = $value;
			} else {
				$sqlwhere[] = $key . ' LIKE \'%' . $db->escape($value) . '%\'';
			}
		}
	}
	if (count($sqlwhere) > 0) {
		$sql .= ' AND (' . implode(' ' . $filtermode . ' ', $sqlwhere) . ')';
	}

	if ( ! empty($sortfield)) {
		$sql .= $db->order($sortfield, $sortorder);
	}
	if ( ! empty($limit)) {
		$sql .= ' ' . $db->plimit($limit, $offset);
	}
	$resql = $db->query($sql);
	if ($resql) {
		$num = $db->num_rows($resql);
		$i   = 0;
		while ($i < ($limit ? min($limit, $num) : $num)) {
			$obj = $db->fetch_object($resql);

			$record = new Contact($db);
			$record->setVarsFromFetchObj($obj);

			$records[$record->id] = $record;

			$i++;
		}
		$db->free($resql);

		return $records;
	} else {
		$errors[] = 'Error ' . $db->lasterror();
		dol_syslog(__METHOD__ . ' ' . join(',', $errors), LOG_ERR);

		return -1;
	}
}

/**
 * Return HTML code of the SELECT of list of all contacts (for a third party or all).
 * This also set the number of contacts found into $this->num
 *
 * @since 9.0 Add afterSelectContactOptions hook
 *
 * @param	int			$socid      	Id ot third party or 0 for all or -1 for empty list
 * @param string $selected Array of ID of pre-selected contact id
 * @param  string		$htmlname  	    Name of HTML field ('none' for a not editable field)
 * @param  int			$showempty     	0=no empty value, 1=add an empty value, 2=add line 'Internal' (used by user edit), 3=add an empty value only if more than one record into list
 * @param  array		$exclude        List of contacts id to exclude
 * @param	string		$limitto		Disable answers that are not id in this array list
 * @param	int		$showfunction   Add function into label
 * @param	string		$moreclass		Add more class to class style
 * @param	bool		$options_only	Return options only (for ajax treatment)
 * @param	int		$showsoc	    Add company into label
 * @param	int			$forcecombo		Force to use combo box (so no ajax beautify effect)
 * @param	array		$events			Event options. Example: array(array('method'=>'getContacts', 'url'=>dol_buildpath('/core/ajax/contacts.php',1), 'htmlname'=>'contactid', 'params'=>array('add-customer-contact'=>'disabled')))
 * @param	string		$moreparam		Add more parameters onto the select tag. For example 'style="width: 95%"' to avoid select2 component to go over parent container
 * @param	string		$htmlid			Html id to use instead of htmlname
 * @param	bool		$multiple		add [] in the name of element and add 'multiple' attribut
 * @param	int		$disableifempty Set tag 'disabled' on select if there is no choice
 * @param string $exclude_already_add
 * @return	 string|int						<0 if KO, Nb of contact in list if OK
 *
*/
function digirisk_selectcontacts($socid, $selected = '', $htmlname = 'contactid', $showempty = 0, $exclude = array(), $limitto = '', $showfunction = 0, $moreclass = '', $options_only = false, $showsoc = 0, $forcecombo = 0, $events = array(), $moreparam = '', $htmlid = '', $multiple = false, $disableifempty = 0, $exclude_already_add = '')
{
	global $conf, $langs, $hookmanager, $db;

	$langs->loadLangs(array("digiriskdolibarr@digiriskdolibarr", "companies"));

	if (empty($htmlid)) $htmlid = $htmlname;

//	if ($selected === '') $selected           = array();
//	elseif ( ! is_array($selected)) $selected = array($selected);
	$selected = array($selected);
	$out                                      = '';

	if ( ! is_object($hookmanager)) {
		include_once DOL_DOCUMENT_ROOT . '/core/class/hookmanager.class.php';
		$hookmanager = new HookManager($db);
	}

	// We search third parties
	$sql                                                                                        = "SELECT sp.rowid, sp.lastname, sp.statut, sp.firstname, sp.poste, sp.email, sp.phone, sp.phone_perso, sp.phone_mobile, sp.town AS contact_town";
	if ($showsoc > 0 || ! empty($conf->global->CONTACT_SHOW_EMAIL_PHONE_TOWN_SELECTLIST)) $sql .= ", s.nom as company, s.town AS company_town";
	$sql                                                                                       .= " FROM " . MAIN_DB_PREFIX . "socpeople as sp";
	if ($showsoc > 0 || ! empty($conf->global->CONTACT_SHOW_EMAIL_PHONE_TOWN_SELECTLIST)) $sql .= " LEFT OUTER JOIN  " . MAIN_DB_PREFIX . "societe as s ON s.rowid=sp.fk_soc";
	$sql                                                                                       .= " WHERE sp.entity IN (" . getEntity('socpeople') . ")";
	if ($socid > 0 || $socid == -1) $sql                                                       .= " AND sp.fk_soc=" . $socid;
	if ( ! empty($conf->global->CONTACT_HIDE_INACTIVE_IN_COMBOBOX)) $sql                       .= " AND sp.statut <> 0";
	$sql                                                                                       .= " ORDER BY sp.lastname ASC";

	//dol_syslog(get_class($this)."::select_contacts", LOG_DEBUG);
	$resql = $db->query($sql);

	if ($resql) {
		$num = $db->num_rows($resql);

		if ($conf->use_javascript_ajax && ! $forcecombo && ! $options_only) {
			include_once DOL_DOCUMENT_ROOT . '/core/lib/ajax.lib.php';
			$out .= ajax_combobox($htmlid, $events, $conf->global->CONTACT_USE_SEARCH_TO_SELECT);
		}

		if ($htmlname != 'none' && ! $options_only) {
			$out .= '<select class="flat' . ($moreclass ? ' ' . $moreclass : '') . '" id="' . $htmlid . '" name="' . $htmlname . (($num || empty($disableifempty)) ? '' : ' disabled') . ($multiple ? '[]' : '') . '" ' . ($multiple ? 'multiple' : '') . ' ' . ( ! empty($moreparam) ? $moreparam : '') . '>';
		}

		if ($showempty == 1 || ($showempty == 3 && $num > 1 && ! $multiple)) $out .= '<option value="0"' . (in_array(0, $selected) ? ' selected' : '') .  '>&nbsp;</option>';
		if ($showempty == 2) $out                                                   .= '<option value="0"' . (in_array(0, $selected) ? ' selected' : '') .  '>-- ' . $langs->trans("Internal") . ' --</option>';

		$i = 0;
		if ($num) {
			include_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';
			$contactstatic = new Contact($db);

			while ($i < $num) {
				$obj = $db->fetch_object($resql);

				// Set email (or phones) and town extended infos
				$extendedInfos = '';
				if ( ! empty($conf->global->CONTACT_SHOW_EMAIL_PHONE_TOWN_SELECTLIST)) {
					$extendedInfos                         = array();
					$email                                 = trim($obj->email);
					if ( ! empty($email)) $extendedInfos[] = $email;
					else {
						$phone                                        = trim($obj->phone);
						$phone_perso                                  = trim($obj->phone_perso);
						$phone_mobile                                 = trim($obj->phone_mobile);
						if ( ! empty($phone)) $extendedInfos[]        = $phone;
						if ( ! empty($phone_perso)) $extendedInfos[]  = $phone_perso;
						if ( ! empty($phone_mobile)) $extendedInfos[] = $phone_mobile;
					}
					$contact_town                                     = trim($obj->contact_town);
					$company_town                                     = trim($obj->company_town);
					if ( ! empty($contact_town)) $extendedInfos[]     = $contact_town;
					elseif ( ! empty($company_town)) $extendedInfos[] = $company_town;
					$extendedInfos                                    = implode(' - ', $extendedInfos);
					if ( ! empty($extendedInfos)) $extendedInfos      = ' - ' . $extendedInfos;
				}

				$contactstatic->id        = $obj->rowid;
				$contactstatic->lastname  = $obj->lastname;
				$contactstatic->firstname = $obj->firstname;
				if ($obj->statut == 1) {
					if ($htmlname != 'none') {
						$disabled                                                                               = 0;
						 $noTooltip                                                                             = 0;
						if (is_array($exclude) && count($exclude) && in_array($obj->rowid, $exclude)) $disabled = 1;
						if (is_array($exclude_already_add) && count($exclude_already_add) && in_array($obj->rowid, $exclude_already_add)) {
							$disabled  = 1;
							$noTooltip = 1;
						}
						if (is_array($limitto) && count($limitto) && ! in_array($obj->rowid, $limitto)) $disabled = 1;
						if ( ! empty($selected) && in_array($obj->rowid, $selected)) {
							$out                                      .= '<option value="' . $obj->rowid . '"';
							if ($disabled) $out                       .= ' disabled';
							$out                                      .= ' selected>';
							$out                                      .= $contactstatic->getFullName($langs) . $extendedInfos;
							if ($showfunction && $obj->poste) $out    .= ' (' . $obj->poste . ')';
							if (($showsoc > 0) && $obj->company) $out .= ' - (' . $obj->company . ')';
							if ($noTooltip == 0 && $disabled) $out    .= ' - (' . $langs->trans('NoEmailContact') . ')';
							$out                                      .= '</option>';
						} else {
							$out                                      .= '<option value="' . $obj->rowid . '"';
							if ($disabled) $out                       .= ' disabled';
							$out                                      .= '>';
							$out                                      .= $contactstatic->getFullName($langs) . $extendedInfos;
							if ($showfunction && $obj->poste) $out    .= ' (' . $obj->poste . ')';
							if (($showsoc > 0) && $obj->company) $out .= ' - (' . $obj->company . ')';
							if ($noTooltip == 0 && $disabled) $out    .= ' - (' . $langs->trans('NoEmailContact') . ')';
							$out                                      .= '</option>';
						}
					} elseif (in_array($obj->rowid, $selected)) {
						$out                                      .= $contactstatic->getFullName($langs) . $extendedInfos;
						if ($showfunction && $obj->poste) $out    .= ' (' . $obj->poste . ')';
						if (($showsoc > 0) && $obj->company) $out .= ' - (' . $obj->company . ')';
					}
				}
				$i++;
			}
		} else {
			$labeltoshow = ($socid != -1) ? ($langs->trans($socid ? "NoContactDefinedForThirdParty" : "NoContactDefined")) : $langs->trans('SelectAThirdPartyFirst');
			$out        .= '<option class="disabled" value="-1"' . (($showempty == 2 || $multiple) ? '' : ' selected') . ' disabled="disabled">';
			$out        .= $labeltoshow;
			$out        .= '</option>';
		}

//		$parameters = array(
//			'socid' => $socid,
//			'htmlname' => $htmlname,
//			'resql' => $resql,
//			'out' => &$out,
//			'showfunction' => $showfunction,
//			'showsoc' => $showsoc,
//		);

		//$reshook = $hookmanager->executeHooks('afterSelectContactOptions', $parameters, $this, $action); // Note that $action and $object may have been modified by some hooks

		if ($htmlname != 'none' && ! $options_only) {
			$out .= '</select>';
		}

		return $out;
	} else {
		dol_print_error($db);
		return -1;
	}
}

/**
 * 	Return clickable name (with picto eventually)
 *
* @param $project
* @param	int		$withpicto		          0=No picto, 1=Include picto into link, 2=Only picto
* @param	string	$option			          Variant where the link point to ('', 'nolink')
* @param	int		$addlabel		          0=Default, 1=Add label into string, >1=Add first chars into string
* @param	string	$moreinpopup	          Text to add into popup
* @param	string	$sep			          Separator between ref and label if option addlabel is set
* @param	int   	$notooltip		          1=Disable tooltip
* @param  int     $save_lastsearch_value    -1=Auto, 0=No save of lastsearch_values when clicking, 1=Save lastsearch_values whenclicking
* @param	string	$morecss				  More css on a link
* @return	string					          String with URL
*/
function getNomUrlProject($project, $withpicto = 0, $option = '', $addlabel = 0, $moreinpopup = '', $sep = ' - ', $notooltip = 0, $save_lastsearch_value = -1, $morecss = '')
{
	global $conf, $langs, $user, $hookmanager;

	if ( ! empty($conf->dol_no_mouse_hover)) $notooltip = 1; // Force disable tooltips

	$result = '';
	if ( ! empty($conf->global->PROJECT_OPEN_ALWAYS_ON_TAB)) {
		$option = $conf->global->PROJECT_OPEN_ALWAYS_ON_TAB;
	}

	$label                          = '';
	if ($option != 'nolink') $label = img_picto('', $project->picto) . ' <u class="paddingrightonly">' . $langs->trans("Project") . '</u>';
	if (isset($project->status)) {
		$label .= ' ' . $project->getLibStatut(5);
	}
	$label .= ($label ? '<br>' : '') . '<b>' . $langs->trans('Ref') . ': </b>' . $project->ref; // The space must be after the : to not being explode when showing the title in img_picto
	$label .= ($label ? '<br>' : '') . '<b>' . $langs->trans('Label') . ': </b>' . $project->title; // The space must be after the : to not being explode when showing the title in img_picto
	if (isset($project->public)) {
		$label .= '<br><b>' . $langs->trans("Visibility") . ":</b> " . ($project->public ? $langs->trans("SharedProject") : $langs->trans("PrivateProject"));
	}
	if ( ! empty($project->thirdparty_name)) {
		$label .= ($label ? '<br>' : '') . '<b>' . $langs->trans('ThirdParty') . ': </b>' . $project->thirdparty_name; // The space must be after the : to not being explode when showing the title in img_picto
	}
	if ( ! empty($project->dateo)) {
		$label .= ($label ? '<br>' : '') . '<b>' . $langs->trans('DateStart') . ': </b>' . dol_print_date($project->dateo, 'day'); // The space must be after the : to not being explode when showing the title in img_picto
	}
	if ( ! empty($project->datee)) {
		$label .= ($label ? '<br>' : '') . '<b>' . $langs->trans('DateEnd') . ': </b>' . dol_print_date($project->datee, 'day'); // The space must be after the : to not being explode when showing the title in img_picto
	}
	if ($moreinpopup) $label .= '<br>' . $moreinpopup;

	$url = '';
	if ($option != 'nolink') {
		if (preg_match('/\.php$/', $option)) {
			$url = dol_buildpath($option, 1) . '?id=' . $project->id;
		} elseif ($option == 'task') {
			$url = DOL_URL_ROOT . '/projet/tasks.php?id=' . $project->id;
		} elseif ($option == 'preview') {
			$url = DOL_URL_ROOT . '/projet/element.php?id=' . $project->id;
		} else {
			$url = DOL_URL_ROOT . '/projet/card.php?id=' . $project->id;
		}
		// Add param to save lastsearch_values or not
		$add_save_lastsearch_values                                                                                      = ($save_lastsearch_value == 1 ? 1 : 0);
		if ($save_lastsearch_value == -1 && preg_match('/list\.php/', $_SERVER["PHP_SELF"])) $add_save_lastsearch_values = 1;
		if ($add_save_lastsearch_values) $url                                                                           .= '&save_lastsearch_values=1';
	}

	$linkclose = '';
	if ($option == 'blank') {
		$linkclose .= ' target=_blank';
	}
	if (empty($notooltip) && $user->hasRight('projet', 'lire')) {
		if ( ! empty($conf->global->MAIN_OPTIMIZEFORTEXTBROWSER)) {
			$label      = $langs->trans("ShowProject");
			$linkclose .= ' alt="' . dol_escape_htmltag($label, 1) . '"';
		}
		$linkclose .= ' title="' . dol_escape_htmltag($label, 1) . '"';
		$linkclose .= ' class="classfortooltip' . ($morecss ? ' ' . $morecss : '') . '"';
	} else $linkclose = ($morecss ? ' class="' . $morecss . '"' : '');

	$picto                          = 'projectpub';
	if ( ! $project->public) $picto = 'project';

	$linkstart  = '<a href="' . $url . '"';
	$linkstart .= $linkclose . '>';
	$linkend    = '</a>';

	$result                      .= $linkstart;
	if ($withpicto) $result      .= img_object(($notooltip ? '' : $label), $picto, ($notooltip ? (($withpicto != 2) ? 'class="paddingright"' : '') : 'class="' . (($withpicto != 2) ? 'paddingright ' : '') . 'classfortooltip"'), 0, 0, $notooltip ? 0 : 1);
	if ($withpicto != 2) $result .= $project->ref;
	$result                      .= $linkend;
	if ($withpicto != 2) $result .= (($addlabel && $project->title) ? $sep . dol_trunc($project->title, ($addlabel > 1 ? $addlabel : 0)) : '');

	global $action;
	$hookmanager->initHooks(array('projectdao'));
	$parameters               = array('id' => $project->id, 'getnomurl' => $result);
	$reshook                  = $hookmanager->executeHooks('getNomUrl', $parameters, $project, $action); // Note that $action and $object may have been modified by some hooks
	if ($reshook > 0) $result = $hookmanager->resPrint;
	else $result             .= $hookmanager->resPrint;

	return $result;
}

// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
/**
 *  Return a HTML select list of a dictionary
 *
 *  @param  string	$htmlname          	Name of select zone
 *  @param	string	$dictionarytable	Dictionary table
 *  @param	string	$keyfield			Field for key
 *  @param	string	$labelfield			Label field
 *  @param	string	$selected			Selected value
 *  @param  int		$useempty          	1=Add an empty value in list, 2=Add an empty value in list only if there is more than 2 entries.
 *  @param  string  $moreattrib         More attributes on HTML select tag
 * 	@return	void
 */
function digirisk_select_dictionary($htmlname, $dictionarytable, $keyfield = 'code', $labelfield = 'label', $selected = '', $useempty = 0, $moreattrib = '', $placeholder = '', $morecss = '')
{
	// phpcs:enable
	global $langs, $db;

	$langs->load("admin");

	$out = '';
	$sql  = "SELECT rowid, " . $keyfield . ", " . $labelfield;
	$sql .= " FROM " . MAIN_DB_PREFIX . $dictionarytable;
	$sql .= " ORDER BY " . $labelfield;

	$result = $db->query($sql);
	if ($result) {
		$num = $db->num_rows($result);
		$i   = 0;
		if ($num) {
			$rows = [];
			while ($i < $num) {
				$rows[] = $db->fetch_object($result);
				$i++;
			}

			// A single selected option, matched on the exact key: a loose match on the rowid also selected
			// another line ('0413' == 413), which the browser kept and the next save recorded instead
			$selectedKey = null;
			foreach ($rows as $obj) {
				if ((string) $selected === (string) $langs->transnoentities($obj->$keyfield)) {
					$selectedKey = (string) $langs->transnoentities($obj->$keyfield);
					break;
				}
			}
			// The rowid only stands for the value when no key matches it
			if ($selectedKey === null) {
				foreach ($rows as $obj) {
					if ((string) $selected === (string) $obj->rowid) {
						$selectedKey = (string) $langs->transnoentities($obj->$keyfield);
						break;
					}
				}
			}

			$out .= '<select id="select' . $htmlname . '" class="flat selectdictionary' . ($morecss ? ' ' . $morecss : '') . '" name="' . $htmlname . '"' . ($moreattrib ? ' ' . $moreattrib : '') . '>';
			if ($useempty == 1 || ($useempty == 2 && $num > 1)) {
				$out .= '<option value="-1">'. (dol_strlen($placeholder) > 0 ? $langs->transnoentities($placeholder) : '') .'&nbsp;</option>';
			}

			$i = 0;
			while ($i < $num) {
				$obj = $rows[$i];
				if ($selectedKey !== null && (string) $langs->transnoentities($obj->$keyfield) === $selectedKey) {
					// Marked once: a duplicated key in the dictionary does not select two lines
					$selectedKey = null;
					$out .= '<option value="' . $langs->transnoentities($obj->$keyfield) . '" selected>';
				} else {
					$out .= '<option value="' . $langs->transnoentities($obj->$keyfield) . '">';
				}
				$out .= $langs->transnoentities($obj->$keyfield) . ' - ' .  $langs->transnoentities($obj->$labelfield);
				$out .= '</option>';
				$i++;
			}
			$out .= "</select>";
			$out .= ajax_combobox('select'.$htmlname);

		} else {
			$out .= $langs->trans("DictionaryEmpty");
		}
	} else {
		dol_print_error($db);
	}
	return $out;
}

/**
 *    	Return a link on thirdparty (with picto)
 *
* @param $thirdparty
* @param	int		$withpicto		          Add picto into link (0=No picto, 1=Include picto with link, 2=Picto only)
* @param	string	$option			          Target of link ('', 'customer', 'prospect', 'supplier', 'project')
* @param	int		$maxlen			          Max length of name
* @param	int  	$notooltip		          1=Disable tooltip
* @param  int     $save_lastsearch_value    -1=Auto, 0=No save of lastsearch_values when clicking, 1=Save lastsearch_values whenclicking
* @return	string					          String with URL
*/
function getNomUrlSociety($thirdparty, $withpicto = 0, $option = '', $maxlen = 0, $notooltip = 0, $save_lastsearch_value = -1)
{
	global $conf, $langs, $hookmanager;

	if ( ! empty($conf->dol_no_mouse_hover)) {
		$notooltip = 1; // Force disable tooltips
	}

	$name = $thirdparty->name ? $thirdparty->name : $thirdparty->nom;

	if ( ! empty($conf->global->SOCIETE_ON_SEARCH_AND_LIST_GO_ON_CUSTOMER_OR_SUPPLIER_CARD)) {
		if (empty($option) && $thirdparty->client > 0) {
			$option = 'customer';
		}
		if (empty($option) && $thirdparty->fournisseur > 0) {
			$option = 'supplier';
		}
	}

	if ( ! empty($conf->global->SOCIETE_ADD_REF_IN_LIST) && ( ! empty($withpicto))) {
		$code = '';
		if (($thirdparty->client) && ( ! empty($thirdparty->code_client)) && ($conf->global->SOCIETE_ADD_REF_IN_LIST == 1 || $conf->global->SOCIETE_ADD_REF_IN_LIST == 2)) {
			$code = $thirdparty->code_client . ' - ';
		}

		if (($thirdparty->fournisseur) && ( ! empty($thirdparty->code_fournisseur)) && ($conf->global->SOCIETE_ADD_REF_IN_LIST == 1 || $conf->global->SOCIETE_ADD_REF_IN_LIST == 3)) {
			$code .= $thirdparty->code_fournisseur . ' - ';
		}

		if ($code) {
			if ($conf->global->SOCIETE_ADD_REF_IN_LIST == 1) {
				$name = $code . ' ' . $name;
			} else {
				$name = $code;
			}
		}
	}

	if ( ! empty($thirdparty->name_alias)) {
		$name .= ' (' . $thirdparty->name_alias . ')';
	}

	$result = ''; $label = '';
	$linkstart = '';

	if ( ! empty($thirdparty->logo) && class_exists('Form')) {
		$label .= '<div class="photointooltip">';
		$label .= Form::showphoto('societe', $thirdparty, 0, 40, 0, '', 'mini', 0); // Important, we must force height so image will have height tags and if image is inside a tooltip, the tooltip manager can calculate height and position correctly the tooltip.
		$label .= '</div><div style="clear: both;"></div>';
	}

	$label .= '<div class="centpercent">';

	if ($option == 'customer' || $option == 'compta' || $option == 'category') {
		$label    .= img_picto('', $thirdparty->picto) . ' <u class="paddingrightonly">' . $langs->trans("Customer") . '</u>';
		$linkstart = '<a href="' . DOL_URL_ROOT . '/comm/card.php?socid=' . $thirdparty->id;
	} elseif ($option == 'prospect' && empty($conf->global->SOCIETE_DISABLE_PROSPECTS)) {
		$label    .= img_picto('', $thirdparty->picto) . ' <u class="paddingrightonly">' . $langs->trans("Prospect") . '</u>';
		$linkstart = '<a href="' . DOL_URL_ROOT . '/comm/card.php?socid=' . $thirdparty->id;
	} elseif ($option == 'supplier' || $option == 'category_supplier') {
		$label    .= img_picto('', $thirdparty->picto) . ' <u class="paddingrightonly">' . $langs->trans("Supplier") . '</u>';
		$linkstart = '<a href="' . DOL_URL_ROOT . '/fourn/card.php?socid=' . $thirdparty->id;
	} elseif ($option == 'agenda') {
		$label    .= img_picto('', $thirdparty->picto) . ' <u class="paddingrightonly">' . $langs->trans("ThirdParty") . '</u>';
		$linkstart = '<a href="' . DOL_URL_ROOT . '/societe/agenda.php?socid=' . $thirdparty->id;
	} elseif ($option == 'project') {
		$label    .= img_picto('', $thirdparty->picto) . ' <u class="paddingrightonly">' . $langs->trans("ThirdParty") . '</u>';
		$linkstart = '<a href="' . DOL_URL_ROOT . '/societe/project.php?socid=' . $thirdparty->id;
	} elseif ($option == 'margin') {
		$label    .= img_picto('', $thirdparty->picto) . ' <u class="paddingrightonly">' . $langs->trans("ThirdParty") . '</u>';
		$linkstart = '<a href="' . DOL_URL_ROOT . '/margin/tabs/thirdpartyMargins.php?socid=' . $thirdparty->id . '&type=1';
	} elseif ($option == 'contact') {
		$label    .= img_picto('', $thirdparty->picto) . ' <u class="paddingrightonly">' . $langs->trans("ThirdParty") . '</u>';
		$linkstart = '<a href="' . DOL_URL_ROOT . '/societe/contact.php?socid=' . $thirdparty->id;
	} elseif ($option == 'ban') {
		$label    .= img_picto('', $thirdparty->picto) . ' <u class="paddingrightonly">' . $langs->trans("ThirdParty") . '</u>';
		$linkstart = '<a href="' . DOL_URL_ROOT . '/societe/paymentmodes.php?socid=' . $thirdparty->id;
	}

	// By default
	if (empty($linkstart)) {
		$label    .= img_picto('', $thirdparty->picto) . ' <u class="paddingrightonly">' . $langs->trans("ThirdParty") . '</u>';
		$linkstart = '<a href="' . DOL_URL_ROOT . '/societe/card.php?socid=' . $thirdparty->id;
	}
	if (isset($thirdparty->status)) {
		$label .= ' ' . $thirdparty->getLibStatut(5);
	}

	if ( ! empty($thirdparty->name)) {
		$label .= '<br><b>' . $langs->trans('Name') . ':</b> ' . dol_escape_htmltag($thirdparty->name);
		if ( ! empty($thirdparty->name_alias)) {
			$label .= ' (' . dol_escape_htmltag($thirdparty->name_alias) . ')';
		}
	}
	$label .= '<br><b>' . $langs->trans('Email') . ':</b> ' . $thirdparty->email;
	if ( ! empty($thirdparty->country_code)) {
		$label .= '<br><b>' . $langs->trans('Country') . ':</b> ' . $thirdparty->country_code;
	}
	if ( ! empty($thirdparty->tva_intra) || ( ! empty($conf->global->SOCIETE_SHOW_FIELD_IN_TOOLTIP) && strpos($conf->global->SOCIETE_SHOW_FIELD_IN_TOOLTIP, 'vatnumber') !== false)) {
		$label .= '<br><b>' . $langs->trans('VATIntra') . ':</b> ' . dol_escape_htmltag($thirdparty->tva_intra);
	}
	if ( ! empty($conf->global->SOCIETE_SHOW_FIELD_IN_TOOLTIP)) {
		if (strpos($conf->global->SOCIETE_SHOW_FIELD_IN_TOOLTIP, 'profid1') !== false) {
			$label .= '<br><b>' . $langs->trans('ProfId1' . $thirdparty->country_code) . ':</b> ' . $thirdparty->idprof1;
		}
		if (strpos($conf->global->SOCIETE_SHOW_FIELD_IN_TOOLTIP, 'profid2') !== false) {
			$label .= '<br><b>' . $langs->trans('ProfId2' . $thirdparty->country_code) . ':</b> ' . $thirdparty->idprof2;
		}
		if (strpos($conf->global->SOCIETE_SHOW_FIELD_IN_TOOLTIP, 'profid3') !== false) {
			$label .= '<br><b>' . $langs->trans('ProfId3' . $thirdparty->country_code) . ':</b> ' . $thirdparty->idprof3;
		}
		if (strpos($conf->global->SOCIETE_SHOW_FIELD_IN_TOOLTIP, 'profid4') !== false) {
			$label .= '<br><b>' . $langs->trans('ProfId4' . $thirdparty->country_code) . ':</b> ' . $thirdparty->idprof4;
		}
		if (strpos($conf->global->SOCIETE_SHOW_FIELD_IN_TOOLTIP, 'profid5') !== false) {
			$label .= '<br><b>' . $langs->trans('ProfId5' . $thirdparty->country_code) . ':</b> ' . $thirdparty->idprof5;
		}
		if (strpos($conf->global->SOCIETE_SHOW_FIELD_IN_TOOLTIP, 'profid6') !== false) {
			$label .= '<br><b>' . $langs->trans('ProfId6' . $thirdparty->country_code) . ':</b> ' . $thirdparty->idprof6;
		}
	}
	if ( ! empty($thirdparty->code_client) && ($thirdparty->client == 1 || $thirdparty->client == 3)) {
		$label .= '<br><b>' . $langs->trans('CustomerCode') . ':</b> ' . $thirdparty->code_client;
	}
	if ( ! empty($thirdparty->code_fournisseur) && $thirdparty->fournisseur) {
		$label .= '<br><b>' . $langs->trans('SupplierCode') . ':</b> ' . $thirdparty->code_fournisseur;
	}
	if ( ! empty($conf->accounting->enabled) && ($thirdparty->client == 1 || $thirdparty->client == 3)) {
		$label .= '<br><b>' . $langs->trans('CustomerAccountancyCode') . ':</b> ' . ($thirdparty->code_compta ? $thirdparty->code_compta : $thirdparty->code_compta_client);
	}
	if ( ! empty($conf->accounting->enabled) && $thirdparty->fournisseur) {
		$label .= '<br><b>' . $langs->trans('SupplierAccountancyCode') . ':</b> ' . $thirdparty->code_compta_fournisseur;
	}
	$label .= '</div>';

	// Add type of canvas
	$linkstart .= ( ! empty($thirdparty->canvas) ? '&canvas=' . $thirdparty->canvas : '');
	// Add param to save lastsearch_values or not
	$add_save_lastsearch_values = ($save_lastsearch_value == 1 ? 1 : 0);
	if ($save_lastsearch_value == -1 && preg_match('/list\.php/', $_SERVER["PHP_SELF"])) {
		$add_save_lastsearch_values = 1;
	}
	if ($add_save_lastsearch_values) {
		$linkstart .= '&save_lastsearch_values=1';
	}
	$linkstart .= '"';

	$linkclose = '';
	if ($option == 'blank') {
		$linkclose .= ' target=_blank';
	}
	if (empty($notooltip)) {
		if ( ! empty($conf->global->MAIN_OPTIMIZEFORTEXTBROWSER)) {
			$label      = $langs->trans("ShowCompany");
			$linkclose .= ' alt="' . dol_escape_htmltag($label, 1) . '"';
		}
		$linkclose .= ' title="' . dol_escape_htmltag($label, 1) . '"';
		$linkclose .= ' class="classfortooltip refurl"';

		/*
		$hookmanager->initHooks(array('thirdpartydao'));
		$parameters=array('id'=>$thirdparty->id);
		$reshook=$hookmanager->executeHooks('getnomurltooltip',$parameters,$thirdparty,$action);    // Note that $action and $object may have been modified by some hooks
		if ($reshook > 0) $linkclose = $hookmanager->resPrint;
		*/
	}
	$linkstart .= $linkclose . '>';
	$linkend    = '</a>';

	global $user;
	if ( ! $user->hasRight('societe', 'client', 'voir') && $user->socid > 0 && $thirdparty->id != $user->socid) {
		$linkstart = '';
		$linkend   = '';
	}

	$result .= $linkstart;
	if ($withpicto) {
		$result .= img_object(($notooltip ? '' : $label), ($thirdparty->picto ? $thirdparty->picto : 'generic'), ($notooltip ? (($withpicto != 2) ? 'class="paddingright"' : '') : 'class="' . (($withpicto != 2) ? 'paddingright ' : '') . 'classfortooltip"'), 0, 0, $notooltip ? 0 : 1);
	}
	if ($withpicto != 2) {
		$result .= dol_escape_htmltag($maxlen ? dol_trunc($name, $maxlen) : $name);
	}
	$result .= $linkend;

	global $action;
	$hookmanager->initHooks(array('thirdpartydao'));
	$parameters = array(
		'id' => $thirdparty->id,
		'getnomurl' => $result,
		'withpicto ' => $withpicto,
		'option' => $option,
		'maxlen' => $maxlen,
		'notooltip' => $notooltip,
		'save_lastsearch_value' => $save_lastsearch_value
	);
	$reshook    = $hookmanager->executeHooks('getNomUrl', $parameters, $thirdparty, $action); // Note that $action and $object may have been modified by some hooks
	if ($reshook > 0) {
		$result = $hookmanager->resPrint;
	} else {
		$result .= $hookmanager->resPrint;
	}

	return $result;
}

/**
 * 	Return clickable name (with picto eventually)
 *
 * 	@param	int		$withpicto		          0=No picto, 1=Include picto into link, 2=Only picto
 * 	@param	string	$option			          Variant where the link point to ('', 'nolink')
 * 	@param	int		$addlabel		          0=Default, 1=Add label into string, >1=Add first chars into string
 *  @param	string	$moreinpopup	          Text to add into popup
 *  @param	string	$sep			          Separator between ref and label if option addlabel is set
 *  @param	int   	$notooltip		          1=Disable tooltip
 *  @param  int     $save_lastsearch_value    -1=Auto, 0=No save of lastsearch_values when clicking, 1=Save lastsearch_values whenclicking
 *  @param	string	$morecss				  More css on a link
 * 	@return	string					          String with URL
 */
function getNomUrlEntity($object, $withpicto = 0, $option = '', $addlabel = 0, $moreinpopup = '', $sep = ' - ', $notooltip = 0, $save_lastsearch_value = -1, $morecss = '')
{
	global $conf, $langs, $user, $hookmanager, $db;

	require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

	if ( ! empty($conf->dol_no_mouse_hover)) $notooltip = 1; // Force disable tooltips

	$result = '';

	$label = '';
	$label .= '<i class="fas fa-building"></i> <u class="paddingrightonly">' . $langs->trans('Entity') . '</u>';
	$label .= ($label ? '<br>' : '') . '<b>' . $langs->trans('Ref') . ': </b>' . 'S' . $object->entity; // The space must be after the : to not being explode when showing the title in img_picto
	$label .= ($label ? '<br>' : '') . '<b>' . $langs->trans('Label') . ': </b>' .  dolibarr_get_const($db, 'MAIN_INFO_SOCIETE_NOM', $object->entity); // The space must be after the : to not being explode when showing the title in img_picto
	if ($moreinpopup) $label .= '<br>' . $moreinpopup;

	$url = $_SERVER['REQUEST_URI'];

	if ($option != 'nolink') {
		// Add param to save lastsearch_values or not
		$add_save_lastsearch_values                                                                                      = ($save_lastsearch_value == 1 ? 1 : 0);
		if ($save_lastsearch_value == -1 && preg_match('/list\.php/', $_SERVER["PHP_SELF"])) $add_save_lastsearch_values = 1;
		if ($add_save_lastsearch_values) $url                                                                           .= '&save_lastsearch_values=1';
	}

	$linkclose = '';
	if ($option == 'blank') {
		$linkclose .= ' target=_blank';
	}

	if (empty($notooltip) && $user->hasRight('digiriskdolibarr', 'digiriskelement', 'read')) {
		if ( ! empty($conf->global->MAIN_OPTIMIZEFORTEXTBROWSER)) {
			$label      = $langs->trans("ShowEntity");
			$linkclose .= ' alt="' . dol_escape_htmltag($label, 1) . '"';
		}
		$linkclose .= ' title="' . dol_escape_htmltag($label, 1) . '"';
		$linkclose .= ' class="classfortooltip' . ($morecss ? ' ' . $morecss : '') . '"';
	} else $linkclose = ($morecss ? ' class="' . $morecss . '"' : '');

	if ($option != 'nolink') {
		$linkstart  = '<a href="' . $url . '"';
		$linkstart .= $linkclose . '>';
		$linkend    = '</a>';
	    $result    .= $linkstart;
	}

	if ($withpicto) $result      .= '<i class="fas fa-building"></i>' . ' ';
	if ($withpicto != 2) $result .= 'S' . $object->entity;
	if ($withpicto != 2) $result .= (($addlabel && dolibarr_get_const($db, 'MAIN_INFO_SOCIETE_NOM', $object->entity)) ? $sep . dol_trunc(dolibarr_get_const($db, 'MAIN_INFO_SOCIETE_NOM', $object->entity), ($addlabel > 1 ? $addlabel : 0)) : '');
    if (isset($linked)) {
        $result .= $linkend;
    }

	global $action;
	$hookmanager->initHooks(array('entitydao'));
	$parameters               = array('id' => $object->id, 'getnomurl' => $result);
	$reshook                  = $hookmanager->executeHooks('getNomUrl', $parameters, $object, $action); // Note that $action and $this may have been modified by some hooks
	if ($reshook > 0) $result = $hookmanager->resPrint;
	else $result             .= $hookmanager->resPrint;

	return $result;
}

/**
 *  Output html form to select a third party.
 *  Note, you must use the select_company to get the component to select a third party. This function must only be called by select_company.
 *
 * @param  string 		$selected Preselected type
 * @param  string 		$htmlname Name of field in form
 * @param  string 		$filter Optional filters criteras (example: 's.rowid <> x', 's.client in (1,3)')
 * @param  string 		$showempty Add an empty field (Can be '1' or text to use on empty line like 'SelectThirdParty')
 * @param  int 			$forcecombo Force to use standard HTML select component without beautification
 * @param  array 		$events Event options. Example: array(array('method'=>'getContacts', 'url'=>dol_buildpath('/core/ajax/contacts.php',1), 'htmlname'=>'contactid', 'params'=>array('add-customer-contact'=>'disabled')))
 * @param  int 			$outputmode 0=HTML select string, 1=Array
 * @param  int 			$limit Limit number of answers
 * @param  string 		$morecss Add more css styles to the SELECT component
 * @param  int	 		$moreparam Add more parameters onto the select tag. For example 'style="width: 95%"' to avoid select2 component to go over parent container
 * @param  bool 		$multiple add [] in the name of element and add 'multiple' attribut
 * @param  int 			$noroot
 * @return string HTML string with
 * @throws Exception
 */
function select_entity_list($selected = '', $htmlname = 'entity', $filter = '', $showempty = '1', $forcecombo = 0, $events = array(), $outputmode = 0, $limit = 0, $morecss = 'minwidth200', $moreparam = 0, $multiple = false)
{
	global $conf, $langs, $db;

	$out      = '';
	$outarray = array();

	$selected = array($selected);

	$digiriskelement = new DigiriskElement($db);
	// Clean $filter that may contains sql conditions so sql code
	if (function_exists('testSqlAndScriptInject')) {
		if (testSqlAndScriptInject($filter, 3) > 0) {
			$filter = '';
		}
	}
	$sql  = "SELECT *";
	$sql .= " FROM " . MAIN_DB_PREFIX . "entity as e";

	$sql              .= " WHERE e.rowid IN (" . getEntity($digiriskelement->element) . ")";
	//$sql .= ' WHERE 1 = 1';
	if ($filter) $sql .= " AND (" . $filter . ")";
	$sql .= $db->order("rowid", "ASC");
	$sql .= $db->plimit($limit, 0);

	// Build output string
	$resql = $db->query($sql);
	$num = '';
	if ($resql) {
		if ( ! $forcecombo) {
			include_once DOL_DOCUMENT_ROOT . '/core/lib/ajax.lib.php';
			$out .= ajax_combobox($htmlname, $events, 0);
		}

		// Construct $out and $outarray
		$out .= '<select id="' . $htmlname . '" class="flat' . ($morecss ? ' ' . $morecss : '') . '"' . ($moreparam ? ' ' . $moreparam : '') . ' name="' . $htmlname . ($multiple ? '[]' : '') . '" ' . ($multiple ? 'multiple' : '') . '>' . "\n";
		$num                  = $db->num_rows($resql);
		$i                    = 0;

		$textifempty          = (($showempty && ! is_numeric($showempty)) ? $langs->trans($showempty) : '');
		if ($showempty) $out .= '<option value="-1">' . $textifempty . '</option>' . "\n";

		if ($num) {
			while ($i < $num) {
				$obj   = $db->fetch_object($resql);
				$label = 'S' . $obj->rowid . ' - ' . $obj->label;


				if (empty($outputmode)) {
					if (in_array($obj->rowid, $selected)) {
						$out .= '<option value="' . $obj->rowid . '" selected>' . $label . '</option>';
					} else {
						$out .= '<option value="' . $obj->rowid . '">' . $label . '</option>';
					}
				} else {
					array_push($outarray, array('key' => $obj->rowid, 'value' => $label, 'label' => $label));
				}

				$i++;
				if (($i % 10) == 0) $out .= "\n";
			}
		}
		$out .= '</select>' . "\n";
	} else {
		dol_print_error($db);
	}

	$result = array('nbofdigiriskelement' => $num);

	return $out;
}

/**
 *	Delete all links between an object $this
 *
 *	@param	int		$sourceid		Object source id
 *	@param  string	$sourcetype		Object source type
 *	@param  int		$targetid		Object target id
 *	@param  string	$targettype		Object target type
 *  @param	int		$rowid			Row id of line to delete. If defined, other parameters are not used.
 * 	@param	User	$f_user			User that create
 * 	@param	int		$notrigger		1=Does not execute triggers, 0= execute triggers
 *	@return     					int	>0 if OK, <0 if KO
 *	@see	add_object_linked(), updateObjectLinked(), fetchObjectLinked()
 */
function deleteObjectLinkedDigirisk($object, $sourceid = null, $sourcetype = '', $targetid = null, $targettype = '', $rowid = '', $f_user = null, $notrigger = 0)
{
	global $user;
	$deletesource = false;
	$deletetarget = false;
	$f_user = isset($f_user) ? $f_user : $user;

	if (!empty($sourceid) && !empty($sourcetype) && empty($targetid) && empty($targettype)) {
		$deletesource = true;
	} elseif (empty($sourceid) && empty($sourcetype) && !empty($targetid) && !empty($targettype)) {
		$deletetarget = true;
	}

	$sourceid = (!empty($sourceid) ? $sourceid : $object->id);
	$sourcetype = (!empty($sourcetype) ? $sourcetype : $object->element);
	$targetid = (!empty($targetid) ? $targetid : $object->id);
	$targettype = (!empty($targettype) ? $targettype : $object->element);
	$object->db->begin();
	$error = 0;

	if (!$notrigger) {
		// Call trigger
		$object->context['link_id'] = $rowid;
		$object->context['link_source_id'] = $sourceid;
		$object->context['link_source_type'] = $sourcetype;
		$object->context['link_target_id'] = $targetid;
		$object->context['link_target_type'] = $targettype;
		$result = $object->call_trigger('OBJECT_LINK_DELETE', $f_user);
		if ($result < 0) {
			$error++;
		}
		// End call triggers
	}

	if (!$error) {
		$sql = "DELETE FROM " . MAIN_DB_PREFIX . "element_element";
		$sql .= " WHERE";
		if ($rowid > 0) {
			$sql .= " rowid = " . ((int) $rowid);
		} else {
			if ($deletesource) {
				$sql .= " fk_source = " . ((int) $sourceid) . " AND sourcetype = '" . $object->db->escape($sourcetype) . "'";
				$sql .= " AND fk_target = " . ((int) $object->id) . " AND targettype = '" . $object->db->escape($object->element) . "'";
			} elseif ($deletetarget) {
				$sql .= " fk_target = " . ((int) $targetid) . " AND targettype = '" . $object->db->escape($targettype) . "'";
				$sql .= " AND fk_source = " . ((int) $object->id) . " AND sourcetype = '" . $object->db->escape($object->element) . "'";
			} else {
				$sql .= " (fk_source = " . ((int) $sourceid) . " AND sourcetype = '" . $object->db->escape($sourcetype) . "')";
				$sql .= " AND";
				$sql .= " (fk_target = " . ((int) $targetid) . " AND targettype = '" . $object->db->escape($targettype) . "')";
			}
		}

		dol_syslog(get_class($object) . "::deleteObjectLinkedDigirisk", LOG_DEBUG);

		if (!$object->db->query($sql)) {
			$object->error = $object->db->lasterror();
			$object->errors[] = $object->error;
			$error++;
		}
	}

	if (!$error) {
		$object->db->commit();
		return 1;
	} else {
		$object->db->rollback();
		return 0;
	}
}

/**
 * Get and save an upload file (for example after submitting a new file a mail form). Database index of file is also updated if donotupdatesession is set.
 * All information used are in db, conf, langs, user and _FILES.
 * Note: This function can be used only into a HTML page context.
 *
 * @param	string	$upload_dir				Directory where to store uploaded file (note: used to forge $destpath = $upload_dir + filename)
 * @param	int		$allowoverwrite			1=Allow overwrite existing file
 * @param	int		$donotupdatesession		1=Do no edit _SESSION variable but update database index. 0=Update _SESSION and not database index. -1=Do not update SESSION neither db.
 * @param	string	$varfiles				_FILES var name
 * @param	string	$savingdocmask			Mask to use to define output filename. For example 'XXXXX-__YYYYMMDD__-__file__'
 * @param	string	$link					Link to add (to add a link instead of a file)
 * @param   string  $trackid                Track id (used to prefix name of session vars to avoid conflict)
 * @param	int		$generatethumbs			1=Generate also thumbs for uploaded image files
 * @param   Object  $object                 Object used to set 'src_object_*' fields
 * @return	int                             <=0 if KO, >0 if OK
 * @see dol_remove_file_process()
 */
function digirisk_dol_add_file_process($upload_dir, $allowoverwrite = 0, $donotupdatesession = 0, $varfiles = 'addedfile', $savingdocmask = '', $link = null, $trackid = '', $generatethumbs = 1, $object = null)
{
	global $db, $user, $conf, $langs;

	$res = 0;

	if (!empty($_FILES[$varfiles])) { // For view $_FILES[$varfiles]['error']
		dol_syslog('digirisk_dol_add_file_process upload_dir='.$upload_dir.' allowoverwrite='.$allowoverwrite.' donotupdatesession='.$donotupdatesession.' savingdocmask='.$savingdocmask, LOG_DEBUG);

		$result = dol_mkdir($upload_dir);
		//      var_dump($result);exit;
		if ($result >= 0) {
			$TFile = $_FILES[$varfiles];
			if (!is_array($TFile['name'])) {
				foreach ($TFile as $key => &$val) {
					$val = array($val);
				}
			}

			$nbfile = count($TFile['name']);
			$nbok = 0;
			for ($i = 0; $i < $nbfile; $i++) {
				if (empty($TFile['name'][$i])) {
					continue; // For example, when submitting a form with no file name
				}

				// Define $destfull (path to file including filename) and $destfile (only filename)
				$destfull = $upload_dir."/".$TFile['name'][$i];
				$destfile = $TFile['name'][$i];
				$destfilewithoutext = preg_replace('/\.[^\.]+$/', '', $destfile);

				if ($savingdocmask && strpos($savingdocmask, $destfilewithoutext) !== 0) {
					$destfull = $upload_dir."/".preg_replace('/__file__/', $TFile['name'][$i], $savingdocmask);
					$destfile = preg_replace('/__file__/', $TFile['name'][$i], $savingdocmask);
				}

				$filenameto = basename($destfile);
				if (preg_match('/^\./', $filenameto)) {
					$langs->load("errors"); // key must be loaded because we can't rely on loading during output, we need var substitution to be done now.
					setEventMessages($langs->trans("ErrorFilenameCantStartWithDot", $filenameto), null, 'errors');
					break;
				}

				// dol_sanitizeFileName the file name and lowercase extension
				$info = pathinfo($destfull);
				$destfull = $info['dirname'].'/'.dol_sanitizeFileName($info['filename'].($info['extension'] != '' ? ('.'.strtolower($info['extension'])) : ''));
				$info = pathinfo($destfile);

				$destfile = dol_sanitizeFileName($info['filename'].($info['extension'] != '' ? ('.'.strtolower($info['extension'])) : ''));

				// We apply dol_string_nohtmltag also to clean file names (this remove duplicate spaces) because
				// this function is also applied when we rename and when we make try to download file (by the GETPOST(filename, 'alphanohtml') call).
				$destfile = dol_string_nohtmltag($destfile);
				$destfull = dol_string_nohtmltag($destfull);

				// Move file from temp directory to final directory. A .noexe may also be appended on file name.
				$resupload = dol_move_uploaded_file($TFile['tmp_name'][$i], $destfull, $allowoverwrite, 0, $TFile['error'][$i], 0, $varfiles, $upload_dir);

				if (is_numeric($resupload) && $resupload > 0) {   // $resupload can be 'ErrorFileAlreadyExists'
					global $maxwidthsmall, $maxheightsmall, $maxwidthmini, $maxheightmini;

					include_once DOL_DOCUMENT_ROOT.'/core/lib/images.lib.php';
					dol_include_once('/saturne/lib/dolibarr.lib.php');

					// Generate thumbs.
					if ($generatethumbs) {
						if (image_format_supported($destfull) == 1) {
							// Create thumbs
							// We can't use $object->addThumbs here because there is no $object known
							// The core vignette() only accepts '_small' and '_mini': with '_large' or '_medium' it wrote the image
							// to a file named 'Bad parameter extName' in the current directory, saturne_vignette() accepts them
							saturne_vignette($destfull, getDolGlobalInt('DIGIRISKDOLIBARR_MEDIA_MAX_WIDTH_LARGE'), getDolGlobalInt('DIGIRISKDOLIBARR_MEDIA_MAX_HEIGHT_LARGE'), '_large', 50, 'thumbs');
							saturne_vignette($destfull, getDolGlobalInt('DIGIRISKDOLIBARR_MEDIA_MAX_WIDTH_MEDIUM'), getDolGlobalInt('DIGIRISKDOLIBARR_MEDIA_MAX_HEIGHT_MEDIUM'), '_medium', 50, 'thumbs');
							// Used on logon for example
							$imgThumbSmall = vignette($destfull, $maxwidthsmall, $maxheightsmall, '_small', 50, "thumbs");
							// Create mini thumbs for image (Ratio is near 16/9)
							// Used on menu or for setup page for example
							$imgThumbMini = vignette($destfull, $maxwidthmini, $maxheightmini, '_mini', 50, "thumbs");
						}
					}

					// Update session
					if (empty($donotupdatesession)) {
						include_once DOL_DOCUMENT_ROOT.'/core/class/html.formmail.class.php';
						$formmail = new FormMail($db);
						$formmail->trackid = $trackid;
						$formmail->add_attached_files($destfull, $destfile, $TFile['type'][$i]);
					}

					// Update index table of files (llx_ecm_files)
					if ($donotupdatesession == 1) {
						$result = addFileIntoDatabaseIndex($upload_dir, basename($destfile).($resupload == 2 ? '.noexe' : ''), $TFile['name'][$i], 'uploaded', 0, $object);
						if ($result < 0) {
							if ($allowoverwrite) {
								// Do not show error message. We can have an error due to DB_ERROR_RECORD_ALREADY_EXISTS
							} else {
								setEventMessages('WarningFailedToAddFileIntoDatabaseIndex', '', 'warnings');
							}
						}
					}

					$nbok++;
				} else {
					$langs->load("errors");
					if ($resupload < 0) {	// Unknown error
						setEventMessages($langs->trans("ErrorFileNotUploaded"), null, 'errors');
					} elseif (preg_match('/ErrorFileIsInfectedWithAVirus/', $resupload)) {	// Files infected by a virus
						setEventMessages($langs->trans("ErrorFileIsInfectedWithAVirus"), null, 'errors');
					} else // Known error
					{
						setEventMessages($langs->trans($resupload), null, 'errors');
					}
				}
			}
			if ($nbok > 0) {
				$res = 1;
				setEventMessages($langs->trans("FileTransferComplete"), null, 'mesgs');
			}
		} else {
			setEventMessages($langs->trans("ErrorFailedToCreateDir", $upload_dir), null, 'errors');
		}
	} elseif ($link) {
		require_once DOL_DOCUMENT_ROOT.'/core/class/link.class.php';
		$linkObject = new Link($db);
		$linkObject->entity = $conf->entity;
		$linkObject->url = $link;
		$linkObject->objecttype = GETPOST('objecttype', 'alpha');
		$linkObject->objectid = GETPOST('objectid', 'int');
		$linkObject->label = GETPOST('label', 'alpha');
		$res = $linkObject->create($user);
		$langs->load('link');
		if ($res > 0) {
			setEventMessages($langs->trans("LinkComplete"), null, 'mesgs');
		} else {
			setEventMessages($langs->trans("ErrorFileNotLinked"), null, 'errors');
		}
	} else {
		$langs->load("errors");
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentities("File")), null, 'errors');
	}

	return $res;
}


/**
 * Security check when accessing to a document (used by document.php, viewimage.php and webservices to get documents).
 * TODO Replace code that set $accessallowed by a call to restrictedArea()
 *
 * @param	string	$modulepart			Module of document ('module', 'module_user_temp', 'module_user' or 'module_temp'). Exemple: 'medias', 'invoice', 'logs', 'tax-vat', ...
 * @param	string	$original_file		Relative path with filename, relative to modulepart.
 * @param	string	$entity				Restrict onto entity (0=no restriction)
 * @param  	User	$fuser				User object (forced)
 * @param	string	$refname			Ref of object to check permission for external users (autodetect if not provided) or for hierarchy
 * @param   string  $mode               Check permission for 'read' or 'write'
 * @return	mixed						Array with access information : 'accessallowed' & 'sqlprotectagainstexternals' & 'original_file' (as a full path name)
 * @see restrictedArea()
 */
function digirisk_check_secure_access_document($modulepart, $original_file, $entity, $fuser = '', $refname = '', $mode = 'read')
{
	if ( ! defined('NOREQUIREUSER'))  define('NOREQUIREUSER', '1');
	if ( ! defined('NOTOKENRENEWAL')) define('NOTOKENRENEWAL', '1');
	if ( ! defined('NOREQUIREMENU'))  define('NOREQUIREMENU', '1');
	if ( ! defined('NOREQUIREHTML'))  define('NOREQUIREHTML', '1');
	if ( ! defined('NOLOGIN'))        define("NOLOGIN", 1); // This means this output page does not require to be logged.
	if ( ! defined('NOCSRFCHECK'))    define("NOCSRFCHECK", 1); // We accept to go on this page from external web site.
	if ( ! defined('NOIPCHECK'))      define('NOIPCHECK', '1'); // Do not check IP defined into conf $dolibarr_main_restrict_ip
	if ( ! defined('NOBROWSERNOTIF')) define('NOBROWSERNOTIF', '1');

	global $conf, $user;

	if (empty($modulepart)) {
		return 'ErrorBadParameter';
	}
	if (empty($entity)) {
		if (empty($conf->multicompany->enabled)) {
			$entity = 1;
		} else {
			$entity = 0;
		}
	}

	//print 'dol_check_secure_access_document modulepart='.$modulepart.' original_file='.$original_file.' entity='.$entity;
	dol_syslog('digirisk_check_secure_access_document modulepart='.$modulepart.' original_file='.$original_file.' entity='.$entity);

	$accessallowed = 0;
	$sqlprotectagainstexternals = '';

	if (empty($refname)) {
		$refname = basename(dirname($original_file)."/");
		if ($refname == 'thumbs') {
			$refname = basename(dirname(dirname($original_file))."/");
		}
	}

	if ($modulepart == 'mycompany' && !empty($conf->mycompany->dir_output)) {
		// Wrapping for some images
		$accessallowed = 1;
		$original_file = $conf->mycompany->dir_output.'/'.$original_file;
	} elseif ($modulepart == 'category' && !empty($conf->categorie->multidir_output[$entity])) {
		$accessallowed = 1;
		$original_file = $conf->categorie->multidir_output[$entity].'/'.$original_file;
	} elseif ($modulepart == 'digiriskdolibarr' && !empty($conf->digiriskdolibarr->multidir_output[$entity])) {
		$accessallowed = 1;
		$original_file = $conf->digiriskdolibarr->multidir_output[$entity].'/'.$original_file;
	}

	$ret = array(
		'accessallowed' => ($accessallowed ? 1 : 0),
		'sqlprotectagainstexternals' => $sqlprotectagainstexternals,
		'original_file' => $original_file
	);

	return $ret;
}

/**
 * Load indicators for dashboard
 *
 * @param  User	   			$user		 		User object
 * @param  array   			$cat     	 		Category info
 * @param  DigiriskElement  $digiriskelement	DigiriskElement object
 * @return WorkboardResponse|int <0 if KO, WorkboardResponse if OK
 * @throws Exception
 */
function load_board($user, $cat, $digiriskelement)
{
	global $db;

	$categorie = new Categorie($db);

	$categorie->fetch(0, $cat['name']);
	$allObjects = $categorie->getObjectsInCateg(Categorie::TYPE_TICKET);

	if (is_array($allObjects) && !empty($allObjects)) {
		foreach ($allObjects as $object) {
			if (!empty($object->array_options['options_digiriskdolibarr_ticket_service']) && $object->array_options['options_digiriskdolibarr_ticket_service'] == $digiriskelement->id && $object->fk_statut != 9) {
				$arrayCountObject[] = $object;
			}
		}
	}

	if (!empty($arrayCountObject)) {
		$nbobject = count($arrayCountObject);
	}

	if ($allObjects > 0) {
		$response = new WorkboardResponse();
		$response->id = $cat['id'];
		$response->color = $cat['color'];
		$response->img = $cat['photo'];
		$response->label = $cat['name'] . ' : ';
		$response->url = DOL_URL_ROOT . '/ticket/list.php?search_options_digiriskdolibarr_ticket_service='.$digiriskelement->id.'&search_category_ticket_list='.$cat['id'];
		$response->nbtodo = ($nbobject ?: 0);
		$visible = json_decode($user->conf->DIGIRISKDOLIBARR_TICKET_DISABLED_DASHBOARD_INFO);
		$digiriskelementID = $digiriskelement->id;
		$catID = $cat['id'];
		if (isset($visible->$digiriskelementID->$catID) && $visible->$digiriskelementID->$catID == 0){
			$response->visible = 0;
		} else {
			$response->visible = 1;
		}
		return $response;
	} else {
		return -1;
	}
}

/**
 *  Load dictionnary from database
 *
 * 	@param  int       $parent_id
 *	@param  int       $limit
 * 	@return array|int             <0 if KO, >0 if OK
 */
function fetchDictionnary($tablename)
{
	global $db;

	$sql  = 'SELECT t.rowid, t.entity, t.ref, t.label, t.description, t.active';
	$sql .= ' FROM ' . MAIN_DB_PREFIX . $tablename . ' as t';
	$sql .= ' WHERE 1 = 1';
	$sql .= ' AND entity IN (0, ' . getEntity($tablename) . ')';

	$resql = $db->query($sql);

	if ($resql) {
		$num = $db->num_rows($resql);
		$i = 0;
		$records = array();
		while ($i < $num) {
			$obj = $db->fetch_object($resql);

			$record = new stdClass();

			$record->id          = $obj->rowid;
			$record->entity      = $obj->entity;
			$record->ref         = $obj->ref;
			$record->label       = $obj->label;
			$record->description = $obj->description;
			$record->active      = $obj->active;

			$records[$record->id] = $record;

			$i++;
		}

		$db->free($resql);

		return $records;
	} else {
		return -1;
	}
}

/**
 * Return list of fetched instance of elements having this category
 *
 * @param  object            $object           Category object
 * @param  string     	     $type             Type of category ('customer', 'supplier', 'contact', 'product', 'member', ...)
 * @param  int        	     $onlyids          Return only ids of objects (consume less memory)
 * @param  int			     $limit		       Limit
 * @param  int			     $offset		   Offset
 * @param  string		     $sortfield	       Sort fields
 * @param  string		     $sortorder	       Sort order ('ASC' or 'DESC');
 * @param  string            $morewherefilter  Filter
 * @return array|int                           -1 if KO, array of instance of object if OK
 * @throws Exception
 * @see    containsObject()
*/
function getObjectsInCategDigirisk($object, $type, $onlyids = 0, $limit = 0, $offset = 0, $sortfield = '', $sortorder = 'ASC', $morewherefilter = '')
{
	global $user;

	$objs = array();

	$classnameforobj = 'Ticket';
	$obj = new $classnameforobj($object->db);

	$sql = "SELECT c.fk_".(empty($object->MAP_CAT_FK[$type]) ? $type : $object->MAP_CAT_FK[$type]);
	$sql .= " FROM ".MAIN_DB_PREFIX."categorie_".(empty($object->MAP_CAT_TABLE[$type]) ? $type : $object->MAP_CAT_TABLE[$type])." as c";
	$sql .= ", ".MAIN_DB_PREFIX.(empty($object->MAP_OBJ_TABLE[$type]) ? $type : $object->MAP_OBJ_TABLE[$type])." as o";
	$sql .= " WHERE o.entity IN (".getEntity($obj->element).")";
	$sql .= " AND c.fk_categorie = ".((int) $object->id);
	$sql .= " AND c.fk_".(empty($object->MAP_CAT_FK[$type]) ? $type : $object->MAP_CAT_FK[$type])." = o.rowid";
	// Protection for external users
	if (($type == 'customer' || $type == 'supplier') && $user->socid > 0) {
		$sql .= " AND o.rowid = ".((int) $user->socid);
	}
	if ($morewherefilter) {
		$sql .= $morewherefilter;
	}
	if ($limit > 0 || $offset > 0) {
		$sql .= $object->db->plimit($limit + 1, $offset);
	}
	$sql .= $object->db->order($sortfield, $sortorder);

	dol_syslog(get_class($object)."::getObjectsInCateg", LOG_DEBUG);
	$resql = $object->db->query($sql);
	if ($resql) {
		while ($rec = $object->db->fetch_array($resql)) {
			if ($onlyids) {
				$objs[] = $rec['fk_'.(empty($object->MAP_CAT_FK[$type]) ? $type : $object->MAP_CAT_FK[$type])];
			} else {
				$classnameforobj = 'Ticket';

				$obj = new $classnameforobj($object->db);
				$obj->fetch($rec['fk_'.(empty($object->MAP_CAT_FK[$type]) ? $type : $object->MAP_CAT_FK[$type])]);

				$objs[] = $obj;
			}
		}
		return $objs;
	} else {
		$object->error = $object->db->error().' sql='.$sql;
		return -1;
	}
}

/**
 * Return file specified thumb name
 *
 * @param  object            $object           Category object
 * @param  string     	     $filename         File name
 * @param  string        	 $thumb_type       Thumb type (small, mini, large, medium)
 * @return string
 * @throws Exception
*/
function getThumbName($filename, $thumb_type = 'small')
{
	$img_name = pathinfo($filename, PATHINFO_FILENAME);
	$img_extension = pathinfo($filename, PATHINFO_EXTENSION);
	$thumb_fullname = $img_name . '_'. $thumb_type .'.' . $img_extension;

	return $thumb_fullname;
}

/**
 * Return file thumbs names
 *
 * @param  object            $object           Category object
 * @param  string     	     $filename         File name
 * @param  string        	 $thumb_type       Thumb type (small, mini, large, medium)
 * @return string
 * @throws Exception
*/
function getAllThumbsNames($filename)
{
	$thumbs_fullnames = array();
	$thumb_types = array(
		'large',
		'medium',
		'small',
		'mini'
	);
	$img_name = pathinfo($filename, PATHINFO_FILENAME);
	$img_extension = pathinfo($filename, PATHINFO_EXTENSION);

	foreach ($thumb_types as $thumb_type) {
		$thumbs_fullnames[] = $img_name . '_'. $thumb_type .'.' . $img_extension;
	}

	return $thumbs_fullnames;
}

/**
 * get all working hours
 *
 * @return float
*/
function getWorkedHours()
{
	global $conf, $db;

	if ($conf->global->DIGIRISKDOLIBARR_MANUAL_INPUT_NB_WORKED_HOURS) {
		$total_workhours = $conf->global->DIGIRISKDOLIBARR_NB_WORKED_HOURS;
	} else {
		// The employees are read into a user of their own: the global one is the logged-in user, the rest of the page
		// checks its rights and signs its records with it
		$employee = new User($db);
		$userList = $employee->get_full_tree();
		$total_workhours = 0;
		if (!empty($userList) && is_array($userList)) {
			foreach ($userList as $sub_user) {
				$employee->fetch($sub_user['rowid']);
				if ($employee->employee && $employee->weeklyhours && $employee->dateemployment) {
					$employmentdate = $employee->dateemployment;
					// Stored as a decimal, read as a string
					$weeklyhours    = (float) $employee->weeklyhours;

					$diff = dol_now() - $employmentdate;
					$work_weeks = floor($diff / 604800);
					$total_workhours += $work_weeks * $weeklyhours;
				}
			}
		}
	}

	return $total_workhours;
}

/**
 *     Show a confirmation HTML form or AJAX popup.
 *     Easiest way to use this is with useajax=1.
 *     If you use useajax='xxx', you must also add jquery code to trigger opening of box (with correct parameters)
 *     just after calling this method. For example:
 *       print '<script type="text/javascript">'."\n";
 *       print 'jQuery(document).ready(function() {'."\n";
 *       print 'jQuery(".xxxlink").click(function(e) { jQuery("#aparamid").val(jQuery(this).attr("rel")); jQuery("#dialog-confirm-xxx").dialog("open"); return false; });'."\n";
 *       print '});'."\n";
 *       print '</script>'."\n";
 *
 *     @param  	string			$page        	   	Url of page to call if confirmation is OK. Can contains parameters (param 'action' and 'confirm' will be reformated)
 *     @param	string			$title       	   	Title
 *     @param	string			$question    	   	Question
 *     @param 	string			$action      	   	Action
 *	   @param  	array|string	$formquestion	   	An array with complementary inputs to add into forms: array(array('label'=> ,'type'=> , 'size'=>, 'morecss'=>, 'moreattr'=>))
 *													type can be 'hidden', 'text', 'password', 'checkbox', 'radio', 'date', 'morecss', 'other' or 'onecolumn'...
 * 	   @param  	string			$selectedchoice  	'' or 'no', or 'yes' or '1' or '0'
 * 	   @param  	int|string		$useajax		   	0=No, 1=Yes, 2=Yes but submit page with &confirm=no if choice is No, 'xxx'=Yes and preoutput confirm box with div id=dialog-confirm-xxx
 *     @param  	int|string		$height          	Force height of box (0 = auto)
 *     @param	int				$width				Force width of box ('999' or '90%'). Ignored and forced to 90% on smartphones.
 *     @param	int				$disableformtag		1=Disable form tag. Can be used if we are already inside a <form> section.
 *     @return 	string      		    			HTML ajax code if a confirm ajax popup is required, Pure HTML code if it's an html form
 */
function digiriskformconfirm($page, $title, $question, $action, $formquestion = '', $selectedchoice = '', $useajax = 0, $height = 0, $width = 500, $disableformtag = 0)
{
	global $conf, $form, $langs;

	$more = '<!-- formconfirm before calling page='.dol_escape_htmltag($page).' -->';
	$formconfirm = '';
	$inputok = array();
	$inputko = array();

	// Clean parameters
	$newselectedchoice = empty($selectedchoice) ? "no" : $selectedchoice;
	if ($conf->browser->layout == 'phone') {
		$width = '95%';
	}

	// Set height automatically if not defined
	if (empty($height)) {
		$height = 220;
		if (is_array($formquestion) && count($formquestion) > 2) {
			$height += ((count($formquestion) - 2) * 24);
		}
	}

	if (is_array($formquestion) && !empty($formquestion)) {
		// First add hidden fields and value
		foreach ($formquestion as $key => $input) {
			if (is_array($input) && !empty($input)) {
				if ($input['type'] == 'hidden') {
					$more .= '<input type="hidden" id="'.dol_escape_htmltag($input['name']).'" name="'.dol_escape_htmltag($input['name']).'" value="'.dol_escape_htmltag($input['value']).'">'."\n";
				}
			}
		}

		// Now add questions
		$moreonecolumn = '';
		$more .= '<div class="tagtable paddingtopbottomonly centpercent noborderspacing">'."\n";
		foreach ($formquestion as $key => $input) {
			if (is_array($input) && !empty($input)) {
				$size = (!empty($input['size']) ? ' size="'.$input['size'].'"' : '');	// deprecated. Use morecss instead.
				$moreattr = (!empty($input['moreattr']) ? ' '.$input['moreattr'] : '');
				$morecss = (!empty($input['morecss']) ? ' '.$input['morecss'] : '');

				if ($input['type'] == 'text') {
					$more .= '<div class="tagtr"><div class="tagtd'.(empty($input['tdclass']) ? '' : (' '.$input['tdclass'])).'">'.$input['label'].'</div><div class="tagtd"><input type="text" class="flat'.$morecss.'" id="'.dol_escape_htmltag($input['name']).'" name="'.dol_escape_htmltag($input['name']).'"'.$size.' value="'.$input['value'].'"'.$moreattr.' /></div></div>'."\n";
				} elseif ($input['type'] == 'password')	{
					$more .= '<div class="tagtr"><div class="tagtd'.(empty($input['tdclass']) ? '' : (' '.$input['tdclass'])).'">'.$input['label'].'</div><div class="tagtd"><input type="password" class="flat'.$morecss.'" id="'.dol_escape_htmltag($input['name']).'" name="'.dol_escape_htmltag($input['name']).'"'.$size.' value="'.$input['value'].'"'.$moreattr.' /></div></div>'."\n";
				} elseif ($input['type'] == 'textarea') {
					/*$more .= '<div class="tagtr"><div class="tagtd'.(empty($input['tdclass']) ? '' : (' '.$input['tdclass'])).'">'.$input['label'].'</div><div class="tagtd">';
					$more .= '<textarea name="'.$input['name'].'" class="'.$morecss.'"'.$moreattr.'>';
					$more .= $input['value'];
					$more .= '</textarea>';
					$more .= '</div></div>'."\n";*/
					$moreonecolumn .= '<div class="margintoponly">';
					$moreonecolumn .= $input['label'].'<br>';
					$moreonecolumn .= '<textarea name="'.dol_escape_htmltag($input['name']).'" id="'.dol_escape_htmltag($input['name']).'" class="'.$morecss.'"'.$moreattr.'>';
					$moreonecolumn .= $input['value'];
					$moreonecolumn .= '</textarea>';
					$moreonecolumn .= '</div>';
				} elseif ($input['type'] == 'select') {
					if (empty($morecss)) {
						$morecss = 'minwidth100';
					}

					$show_empty = isset($input['select_show_empty']) ? $input['select_show_empty'] : 1;
					$key_in_label = isset($input['select_key_in_label']) ? $input['select_key_in_label'] : 0;
					$value_as_key = isset($input['select_value_as_key']) ? $input['select_value_as_key'] : 0;
					$translate = isset($input['select_translate']) ? $input['select_translate'] : 0;
					$maxlen = isset($input['select_maxlen']) ? $input['select_maxlen'] : 0;
					$disabled = isset($input['select_disabled']) ? $input['select_disabled'] : 0;
					$sort = isset($input['select_sort']) ? $input['select_sort'] : '';

					$more .= '<div class="tagtr"><div class="tagtd'.(empty($input['tdclass']) ? '' : (' '.$input['tdclass'])).'">';
					if (!empty($input['label'])) {
						$more .= $input['label'].'</div><div class="tagtd left">';
					}
					$more .= $form->selectarray($input['name'], $input['values'], $input['default'], $show_empty, $key_in_label, $value_as_key, $moreattr, $translate, $maxlen, $disabled, $sort, $morecss);
					$more .= '</div></div>'."\n";
				} elseif ($input['type'] == 'checkbox') {
					$more .= '<div class="tagtr">';
					$more .= '<div class="tagtd'.(empty($input['tdclass']) ? '' : (' '.$input['tdclass'])).'">'.(empty($input['label']) ? '' : $input['label']).' </div><div class="tagtd">';
					$more .= '<input type="checkbox" class="flat'.$morecss.'" id="'.dol_escape_htmltag($input['name']).'" name="'.dol_escape_htmltag($input['name']).'"'.$moreattr;
					if (!is_bool($input['value']) && $input['value'] != 'false' && $input['value'] != '0' && $input['value'] != '') {
						$more .= ' checked';
					}
					if (is_bool($input['value']) && $input['value']) {
						$more .= ' checked';
					}
					if (isset($input['disabled'])) {
						$more .= ' disabled';
					}
					$more .= ' /></div>';
					$more .= '</div>'."\n";
				} elseif ($input['type'] == 'radio') {
					$i = 0;
					foreach ($input['values'] as $selkey => $selval) {
						$more .= '<div class="tagtr">';
						if ($i == 0) {
							$more .= '<div class="tagtd'.(empty($input['tdclass']) ? ' tdtop' : (' tdtop '.$input['tdclass'])).'">'.$input['label'].'</div>';
						} else {
							$more .= '<div clas="tagtd'.(empty($input['tdclass']) ? '' : (' "'.$input['tdclass'])).'">&nbsp;</div>';
						}
						$more .= '<div class="tagtd'.($i == 0 ? ' tdtop' : '').'"><input type="radio" class="flat'.$morecss.'" id="'.dol_escape_htmltag($input['name'].$selkey).'" name="'.dol_escape_htmltag($input['name']).'" value="'.$selkey.'"'.$moreattr;
						if ($input['disabled']) {
							$more .= ' disabled';
						}
						if (isset($input['default']) && $input['default'] === $selkey) {
							$more .= ' checked="checked"';
						}
						$more .= ' /> ';
						$more .= '<label for="'.dol_escape_htmltag($input['name'].$selkey).'">'.$selval.'</label>';
						$more .= '</div></div>'."\n";
						$i++;
					}
				} elseif ($input['type'] == 'date') {
					$more .= '<div class="tagtr"><div class="tagtd'.(empty($input['tdclass']) ? '' : (' '.$input['tdclass'])).'">'.$input['label'].'</div>';
					$more .= '<div class="tagtd">';
					$addnowlink = (empty($input['datenow']) ? 0 : 1);
					$more .= $form->selectDate($input['value'], $input['name'], 0, 0, 0, '', 1, $addnowlink);
					$more .= '</div></div>'."\n";
					$formquestion[] = array('name'=>$input['name'].'day');
					$formquestion[] = array('name'=>$input['name'].'month');
					$formquestion[] = array('name'=>$input['name'].'year');
					$formquestion[] = array('name'=>$input['name'].'hour');
					$formquestion[] = array('name'=>$input['name'].'min');
				} elseif ($input['type'] == 'other') {
					$more .= '<div class="tagtr"><div class="tagtd'.(empty($input['tdclass']) ? '' : (' '.$input['tdclass'])).'">';
					if (!empty($input['label'])) {
						$more .= $input['label'].'</div><div class="tagtd">';
					}
					$more .= $input['value'];
					$more .= '</div></div>'."\n";
				} elseif ($input['type'] == 'onecolumn') {
					$moreonecolumn .= '<div class="margintoponly">';
					$moreonecolumn .= $input['value'];
					$moreonecolumn .= '</div>'."\n";
				} elseif ($input['type'] == 'hidden') {
					// Do nothing more, already added by a previous loop
				} elseif ($input['type'] == 'separator') {
					$more .= '<br>';
				} else {
					$more .= 'Error type '.$input['type'].' for the confirm box is not a supported type';
				}
			}
		}
		$more .= '</div>'."\n";
		$more .= $moreonecolumn;
	}

	// JQUERY method dialog is broken with smartphone, we use standard HTML.
	// Note: When using dol_use_jmobile or no js, you must also check code for button use a GET url with action=xxx and check that you also output the confirm code when action=xxx
	// See page product/card.php for example
	if (!empty($conf->dol_use_jmobile)) {
		$useajax = 0;
	}
	if (empty($conf->use_javascript_ajax)) {
		$useajax = 0;
	}

	if ($useajax) {
		$autoOpen = true;
		$dialogconfirm = 'dialog-confirm';
		$button = '';
		if (!is_numeric($useajax)) {
			$button = $useajax;
			$useajax = 1;
			$autoOpen = false;
			$dialogconfirm .= '-'.$button;
		}
		$pageyes = $page.(preg_match('/\?/', $page) ? '&' : '?').'action='.$action.'&confirm=yes';
		$pageno = ($useajax == 2 ? $page.(preg_match('/\?/', $page) ? '&' : '?').'confirm=no' : '');

		// Add input fields into list of fields to read during submit (inputok and inputko)
		if (is_array($formquestion)) {
			foreach ($formquestion as $key => $input) {
				//print "xx ".$key." rr ".is_array($input)."<br>\n";
				// Add name of fields to propagate with the GET when submitting the form with button OK.
				if (is_array($input) && isset($input['name'])) {
					if (strpos($input['name'], ',') > 0) {
						$inputok = array_merge($inputok, explode(',', $input['name']));
					} else {
						array_push($inputok, $input['name']);
					}
				}
				// Add name of fields to propagate with the GET when submitting the form with button KO.
				if (isset($input['inputko']) && $input['inputko'] == 1) {
					array_push($inputko, $input['name']);
				}
			}
		}

		// Show JQuery confirm box.
		$formconfirm .= '<div id="'.$dialogconfirm.'" title="'.dol_escape_htmltag($title).'" style="display: none;">';
		if (is_array($formquestion) && !empty($formquestion['text'])) {
			$formconfirm .= '<div class="confirmtext">'.$formquestion['text'].'</div>'."\n";
		}
		if (!empty($more)) {
			$formconfirm .= '<div class="confirmquestions">'.$more.'</div>'."\n";
		}
		$formconfirm .= ($question ? '<div class="confirmmessage">'.img_help('', '').' '.$question.'</div>' : '');
		$formconfirm .= '</div>'."\n";

		$formconfirm .= "\n<!-- begin code of popup for formconfirm page=".$page." -->\n";
		$formconfirm .= '<script type="text/javascript">'."\n";
		$formconfirm .= "/* Code for the jQuery('#dialogforpopup').dialog() */\n";
		$formconfirm .= 'jQuery(document).ready(function() {
		$(function() {
			$( "#'.$dialogconfirm.'" ).dialog(
			{
				autoOpen: '.($autoOpen ? "true" : "false").',';
		if ($newselectedchoice == 'no') {
			$formconfirm .= '
					open: function() {
						$(this).parent().find("button.ui-button:eq(2)").focus();
					},';
		}
		$formconfirm .= '
				resizable: false,
				height: "'.$height.'",
				width: "'.$width.'",
				modal: true,
				closeOnEscape: false,
				buttons: {
					"'.dol_escape_js($langs->transnoentities("Yes")).'": function() {
						var options = "&token='.urlencode(newToken()).'";
						var inputok = '.json_encode($inputok).';	/* List of fields into form */
						var pageyes = "'.dol_escape_js(!empty($pageyes) ? $pageyes : '').'";
						if (inputok.length>0) {
							$.each(inputok, function(i, inputname) {
								var more = "";
								var inputvalue;
								if ($("input[name=\'" + inputname + "\']").attr("type") == "radio") {
									inputvalue = $("input[name=\'" + inputname + "\']:checked").val();
								} else {
									if ($("#" + inputname).attr("type") == "checkbox") { more = ":checked"; }
									inputvalue = $("#" + inputname + more).val();
								}
								if (typeof inputvalue == "undefined") { inputvalue=""; }
								console.log("formconfirm check inputname="+inputname+" inputvalue="+inputvalue);
								if (inputvalue) {
									options += "&" + inputname + "=" + encodeURIComponent(inputvalue);
								}
							});
						}
						var urljump = pageyes + (pageyes.indexOf("?") < 0 ? "?" : "") + options;
						if (pageyes.length > 0) { location.href = urljump; }
						$(this).dialog("close");
					},
					"'.dol_escape_js($langs->transnoentities("No")).'": function() {
						var options = "&token='.urlencode(newToken()).'";
						var inputko = '.json_encode($inputko).';	/* List of fields into form */
						var pageno="'.dol_escape_js(!empty($pageno) ? $pageno : '').'";
						if (inputko.length>0) {
							$.each(inputko, function(i, inputname) {
								var more = "";
								if ($("#" + inputname).attr("type") == "checkbox") { more = ":checked"; }
								var inputvalue = $("#" + inputname + more).val();
								if (typeof inputvalue == "undefined") { inputvalue=""; }
								if (inputvalue) {
									options += "&" + inputname + "=" + encodeURIComponent(inputvalue);
								}
							});
						}
						var urljump=pageno + (pageno.indexOf("?") < 0 ? "?" : "") + options;
						//alert(urljump);
						if (pageno.length > 0) { location.href = urljump; }
						$(this).dialog("close");
					}
				}
			}
			);

			var button = "'.$button.'";
			if (button.length > 0) {
				$( "#" + button ).click(function() {
					$("#'.$dialogconfirm.'").dialog("open");
				});
			}
		});
		});
		</script>';
		$formconfirm .= "<!-- end ajax formconfirm -->\n";
	} else {
		$formconfirm .= "\n<!-- begin formconfirm page=".dol_escape_htmltag($page)." -->\n";

		if (empty($disableformtag)) {
			$formconfirm .= '<form method="POST" action="'.$page.'" class="notoptoleftroright">'."\n";
		}

		$formconfirm .= '<input type="hidden" name="action" value="'.$action.'">'."\n";
		$formconfirm .= '<input type="hidden" name="token" value="'.newToken().'">'."\n";

		$formconfirm .= '<table class="valid centpercent">'."\n";

		// Line title
		$formconfirm .= '<tr class="validtitre"><td class="validtitre" colspan="2">';
		$formconfirm .= img_picto('', 'recent').' '.$title;
		$formconfirm .= '</td></tr>'."\n";

		// Line text
		if (is_array($formquestion) && !empty($formquestion['text'])) {
			$formconfirm .= '<tr class="valid"><td class="valid" colspan="2">'.$formquestion['text'].'</td></tr>'."\n";
		}

		// Line form fields
		if ($more) {
			$formconfirm .= '<tr class="valid"><td class="valid" colspan="2">'."\n";
			$formconfirm .= $more;
			$formconfirm .= '</td></tr>'."\n";
		}

		// Line with question
		$formconfirm .= '<tr class="valid">';
		$formconfirm .= '<td class="valid">'.$question.'</td>';
		$formconfirm .= '<td class="valid center">';
		$formconfirm .= $form->selectyesno("confirm", $newselectedchoice, 0, false, 0, 0, 'marginleftonly marginrightonly');
		$formconfirm .= '<input class="button valignmiddle confirmvalidatebutton small" type="submit" value="'.$langs->trans("Validate").'">';
		$formconfirm .= '</td>';
		$formconfirm .= '</tr>'."\n";

		$formconfirm .= '</table>'."\n";

		if (empty($disableformtag)) {
			$formconfirm .= "</form>\n";
		}
		$formconfirm .= '<br>';

		if (!empty($conf->use_javascript_ajax)) {
			$formconfirm .= '<!-- code to disable button to avoid double clic -->';
			$formconfirm .= '<script type="text/javascript">'."\n";
			$formconfirm .= '
			$(document).ready(function () {
				$(".confirmvalidatebutton").on("click", function() {
					console.log("We click on button");
					$(this).attr("disabled", "disabled");
					setTimeout(\'$(".confirmvalidatebutton").removeAttr("disabled")\', 3000);
					//console.log($(this).closest("form"));
					$(this).closest("form").submit();
				});
			});
			';
			$formconfirm .= '</script>'."\n";
		}

		$formconfirm .= "<!-- end formconfirm -->\n";
	}

	return $formconfirm;
}

/**
 * Get the date range criteria of a Dolibarr list
 *
 * The bounds are the ones of the list search form, so a graph bar and the list it opens hold the same records
 *
 * @param  string $prefix      Name of the list date filter, without its bound suffix ('search_date', 'search_accident_date')
 * @param  int    $start       Timestamp of the first day of the range, 0 for no lower bound
 * @param  int    $end         Timestamp of the last day of the range, 0 for no upper bound
 * @param  string $boundPrefix Text between the name of the filter and its bound: '_' for the Dolibarr lists
 *                             (search_date_startday), '_dt' for the Saturne ones (search_accident_date_dtstartday)
 * @return string              Search criteria, empty when the range is unbounded
 */
function digirisk_get_date_range_filter(string $prefix, int $start = 0, int $end = 0, string $boundPrefix = '_'): string
{
    $filter = [];
    foreach (['start' => $start, 'end' => $end] as $bound => $timestamp) {
        if (empty($timestamp)) {
            continue;
        }

        $date     = dol_getdate($timestamp);
        $filter[] = $prefix . $boundPrefix . $bound . 'day=' . $date['mday'];
        $filter[] = $prefix . $boundPrefix . $bound . 'month=' . $date['mon'];
        $filter[] = $prefix . $boundPrefix . $bound . 'year=' . $date['year'];
    }

    return implode('&', $filter);
}

/**
 * Get the collection giving the author of a risk assessment, a task or a time spent line
 *
 * Risk lists only display the few users their rows reference, but used to load them with
 * User::fetchAll(), which issues a fetch() and a fetch_optionals() per user of the whole
 * database (two queries each). The collection returned here loads a user the first time
 * its id is read and keeps the array syntax of the templates.
 *
 * @return DigiriskLazyMap Collection of User objects, keyed by user id
 */
function digirisk_get_user_list(): DigiriskLazyMap
{
    global $db;

    require_once __DIR__ . '/../class/digirisklazymap.class.php';

    static $userList = null;
    if ($userList === null) {
        $userList = new DigiriskLazyMap(function ($userId) use ($db) {
            $userAuthor = new User($db);

            // A row may reference a user that no longer exists; the callers type-hint User,
            // so hand them an empty object rather than null
            if ($userId > 0) {
                $userAuthor->fetch($userId);
            }

            return $userAuthor;
        });
    }

    return $userList;
}

/**
 * Return the initials of somebody, three at most
 *
 * @param  string $name Full name
 * @return string       Initials, in upper case, escaped for HTML
 */
function digiriskdolibarr_get_name_initials(string $name): string
{
    return dol_escape_htmltag(dol_strtoupper(dol_substr(dolGetFirstLetters($name), 0, 3)));
}

/**
 * Return the link to a user reduced to its initials, its tooltip giving the full name
 *
 * getNomUrl() has no such mode: its link and its tooltip are kept, only its name gives way to the initials.
 *
 * @param  User   $user   User, fetched
 * @param  string $option Option of getNomUrl(), 'nolink' for the tooltip alone
 * @return string         HTML link
 */
function digiriskdolibarr_get_user_initials_url(User $user, string $option = ''): string
{
    global $langs;

    $userInitials = digiriskdolibarr_get_name_initials($user->getFullName($langs));

    return (string) preg_replace_callback('/(<span class="nopadding usertext[^"]*">)[^<]*(<\/span>)/', function ($userText) use ($userInitials) {
        return $userText[1] . $userInitials . $userText[2];
    }, $user->getNomUrl(0, $option), 1);
}

/**
 * Return who last modified an assessment or an action, and when, to print after its author and its date (#4327)
 *
 * The author and the date of the creation stay what they are: the risk assessment document relies on them. Nothing is
 * returned for a row never modified, nor when its author modified it on the very day already shown. Another user on that
 * day is named without the date: it is the one already shown, and the date Saturne kept until #1180 for older rows.
 *
 * @param  int                                     $modifierId       User of the last modification, 0 when there was none
 * @param  int|string|null                         $modificationDate Timestamp of the last modification
 * @param  int                                     $authorId         User shown as the author
 * @param  int|string|null                         $shownDate        Timestamp of the date shown next to the author
 * @param  array<int, User>|ArrayAccess<int, User> $usersList        Users by ID, an array or digirisk_get_user_list()
 * @return string                                                    HTML, empty when there is nothing to tell
 */
function digiriskdolibarr_get_modification_badge(int $modifierId, $modificationDate, int $authorId, $shownDate, $usersList): string
{
    global $langs;

    if ($modifierId <= 0 || empty($modificationDate)) {
        return '';
    }

    $modificationDay = dol_print_date($modificationDate, 'day');
    $sameDay         = $modificationDay === dol_print_date($shownDate, 'day');
    if ($modifierId === $authorId && $sameDay) {
        return '';
    }

    $modifier = $usersList[$modifierId] ?? null;
    if (!is_object($modifier) || empty($modifier->id)) {
        return '';
    }

    $title = $sameDay ? $langs->transnoentities('ModifiedByUser', $modifier->getFullName($langs)) : $langs->transnoentities('ModifiedOnBy', $modificationDay, $modifier->getFullName($langs));

    return '<span class="digirisk-modification" title="' . dol_escape_htmltag($title) . '"><i class="fas fa-user-edit"></i> ' . ($sameDay ? '' : $modificationDay . ' ') . digiriskdolibarr_get_user_initials_url($modifier) . '</span>';
}

/**
 * Get the collection giving the risk assessments of a risk
 *
 * Risk lists are paginated and read this collection by risk id, but used to build it from a
 * RiskAssessment::fetchAll() with neither limit nor entity filter, so every risk assessment
 * of every entity was instantiated on each page. The collection returned here queries the
 * assessments of a risk the first time that risk is read.
 *
 * @return DigiriskLazyMap Collection of arrays of RiskAssessment objects, keyed by risk id
 */
function digirisk_get_risk_assessments_by_risk(): DigiriskLazyMap
{
    global $db;

    require_once __DIR__ . '/../class/digirisklazymap.class.php';
    require_once __DIR__ . '/../class/riskanalysis/riskassessment.class.php';

    static $riskAssessmentsByRisk = null;
    if ($riskAssessmentsByRisk === null) {
        $riskAssessmentsByRisk = new DigiriskLazyMap(function ($riskId) use ($db) {
            if ($riskId <= 0) {
                return [];
            }

            // Shared risks belong to other entities, so keep the entity filter off as the
            // preloading it replaces did
            $riskAssessment = new RiskAssessment($db);
            $riskAssessment->ismultientitymanaged = 0;

            $riskAssessments = $riskAssessment->fetchAll('', '', 0, 0, ['customsql' => 't.fk_risk = ' . (int) $riskId]);

            return is_array($riskAssessments) ? $riskAssessments : [];
        });
    }

    return $riskAssessmentsByRisk;
}

/**
 * Give a reference to the risk tasks that do not have one
 *
 * The DigiAI risk creation endpoint saved its tasks without asking the numbering module
 * until 37a696a7 : those rows still carry an empty reference. Only the tasks the module
 * is responsible for are repaired, those linked to a risk, and only in the current entity.
 *
 * The numbering module reads the highest reference already stored, so each task is saved
 * before the next number is computed - otherwise they would all get the same one.
 *
 * @return int Number of repaired tasks, -1 on database error
 */
function digiriskdolibarr_backfill_task_refs(): int
{
    global $conf, $db;

    require_once DOL_DOCUMENT_ROOT . '/projet/class/task.class.php';

    $sql  = 'SELECT t.rowid FROM ' . MAIN_DB_PREFIX . 'projet_task as t';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet_task_extrafields as ef ON ef.fk_object = t.rowid AND ef.fk_risk > 0';
    $sql .= " WHERE (t.ref IS NULL OR t.ref = '') AND t.entity = " . (int) $conf->entity;
    $sql .= ' ORDER BY t.rowid';

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog('digiriskdolibarr_backfill_task_refs : ' . $db->lasterror(), LOG_ERR);
        return -1;
    }

    $taskIds = [];
    while ($obj = $db->fetch_object($resql)) {
        $taskIds[] = (int) $obj->rowid;
    }
    $db->free($resql);

    if (empty($taskIds)) {
        return 0;
    }

    list($refTaskMod) = saturne_require_objects_mod(['project/task' => getDolGlobalString('PROJECT_TASK_ADDON')], 'digiriskdolibarr');

    $nbRepaired = 0;
    foreach ($taskIds as $taskId) {
        $task = new Task($db);
        if ($task->fetch($taskId) <= 0) {
            continue;
        }

        // The numbering module needs the loaded task : its mask may use the creation date
        $ref = $refTaskMod->getNextValue('', $task);
        if (empty($ref) || $ref == '-1') {
            continue;
        }

        // Direct update rather than Task::update() : a repair has no reason to fire the
        // modification trigger, nor to rewrite every other field of the row
        $sql = 'UPDATE ' . MAIN_DB_PREFIX . "projet_task SET ref = '" . $db->escape($ref) . "' WHERE rowid = " . $taskId;
        if ($db->query($sql)) {
            $nbRepaired++;
        }
    }

    dol_syslog('digiriskdolibarr_backfill_task_refs : ' . $nbRepaired . ' task(s) repaired');

    return $nbRepaired;
}

/**
 * Rename to UT the work unit references still numbered WU - issue #5235
 *
 * Work units were numbered WU until 9.14.1, UT since. bcb1aac5 only moved the mask of the
 * installs that had never created anything, so an install older than that kept producing
 * WU references forever and still shows them in every list and every document.
 *
 * Three things carry the prefix and have to move together :
 * - the element reference itself, in digiriskelement,
 * - the reference of its generated documents, WUD in saturne_object_documents,
 * - the media directories, named after the element reference : SaturneDocumentModel builds
 *   its path as <media>/<document type>/<element ref>, so leaving WU1 on disk while the
 *   element becomes UT1 hides every document already generated for it.
 *
 * digiriskelement and saturne_object_documents both carry a unique key on their reference,
 * so a reference whose UT twin already exists - an archived element, a restored backup - is
 * left alone and logged rather than failing the whole activation.
 *
 * @return int Number of renamed references, -1 on database error
 */
function digiriskdolibarr_migrate_workunit_refs_to_ut(): int
{
    global $conf, $db;

    $nbRenamed  = 0;
    $mediaPath  = DOL_DATA_ROOT . ($conf->entity > 1 ? '/' . $conf->entity : '') . '/digiriskdolibarr';
    $renamedRef = [];

    // Elements : WU<n> becomes UT<n>
    $sql   = 'SELECT rowid, ref FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_digiriskelement';
    $sql  .= " WHERE entity = " . (int) $conf->entity . " AND ref LIKE 'WU%' ORDER BY rowid";
    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog('digiriskdolibarr_migrate_workunit_refs_to_ut : ' . $db->lasterror(), LOG_ERR);
        return -1;
    }

    $elements = [];
    while ($obj = $db->fetch_object($resql)) {
        if (preg_match('/^WU(\d+)$/', $obj->ref, $matches)) {
            $elements[(int) $obj->rowid] = ['old' => $obj->ref, 'new' => 'UT' . $matches[1]];
        }
    }
    $db->free($resql);

    $takenRefs = digiriskdolibarr_taken_refs(MAIN_DB_PREFIX . 'digiriskdolibarr_digiriskelement', 'entity = ' . (int) $conf->entity);
    if (!is_array($takenRefs)) {
        return -1;
    }

    foreach ($elements as $elementId => $refs) {
        if (isset($takenRefs[$refs['new']])) {
            dol_syslog('digiriskdolibarr_migrate_workunit_refs_to_ut : element ' . $refs['old'] . ' kept, ' . $refs['new'] . ' is already taken', LOG_WARNING);
            continue;
        }

        // Direct update rather than DigiriskElement::update() : a renaming has no reason to
        // fire the modification trigger, nor to rewrite every other field of the row
        $sql = 'UPDATE ' . MAIN_DB_PREFIX . "digiriskdolibarr_digiriskelement SET ref = '" . $db->escape($refs['new']) . "' WHERE rowid = " . (int) $elementId;
        if (!$db->query($sql)) {
            dol_syslog('digiriskdolibarr_migrate_workunit_refs_to_ut : ' . $db->lasterror(), LOG_ERR);
            continue;
        }

        $takenRefs[$refs['new']] = 1;
        $renamedRef[]            = $refs;
        $nbRenamed++;
    }

    // Documents : WUD<n> becomes UTD<n>
    $sql   = 'SELECT rowid, ref FROM ' . MAIN_DB_PREFIX . 'saturne_object_documents';
    $sql  .= " WHERE entity = " . (int) $conf->entity . " AND module_name = 'digiriskdolibarr'";
    $sql  .= " AND type = 'workunitdocument' AND ref LIKE 'WUD%' ORDER BY rowid";
    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog('digiriskdolibarr_migrate_workunit_refs_to_ut : ' . $db->lasterror(), LOG_ERR);
        return -1;
    }

    $documents = [];
    while ($obj = $db->fetch_object($resql)) {
        if (preg_match('/^WUD(\d+)$/', $obj->ref, $matches)) {
            $documents[(int) $obj->rowid] = ['old' => $obj->ref, 'new' => 'UTD' . $matches[1]];
        }
    }
    $db->free($resql);

    $takenDocumentRefs = digiriskdolibarr_taken_refs(MAIN_DB_PREFIX . 'saturne_object_documents', 'entity = ' . (int) $conf->entity . " AND module_name = 'digiriskdolibarr'");
    if (!is_array($takenDocumentRefs)) {
        return -1;
    }

    foreach ($documents as $documentId => $refs) {
        if (isset($takenDocumentRefs[$refs['new']])) {
            dol_syslog('digiriskdolibarr_migrate_workunit_refs_to_ut : document ' . $refs['old'] . ' kept, ' . $refs['new'] . ' is already taken', LOG_WARNING);
            continue;
        }

        $sql = 'UPDATE ' . MAIN_DB_PREFIX . "saturne_object_documents SET ref = '" . $db->escape($refs['new']) . "' WHERE rowid = " . (int) $documentId;
        if (!$db->query($sql)) {
            dol_syslog('digiriskdolibarr_migrate_workunit_refs_to_ut : ' . $db->lasterror(), LOG_ERR);
            continue;
        }

        $takenDocumentRefs[$refs['new']] = 1;
        $nbRenamed++;
    }

    // Media directories, whatever the document type they belong to. Their content is left
    // untouched on purpose : saturne_object_documents.last_main_doc holds the file name
    // alone, so rewriting WU1 into UT1 inside it - what dol_move_dir does by default - would
    // make every document already generated unreachable. A generated file keeps the
    // reference its element had the day it was written
    if (!empty($renamedRef) && is_dir($mediaPath)) {
        foreach (dol_dir_list($mediaPath, 'directories', 0) as $typeDir) {
            foreach ($renamedRef as $refs) {
                $oldDir = $typeDir['fullname'] . '/' . $refs['old'];
                $newDir = $typeDir['fullname'] . '/' . $refs['new'];
                if (is_dir($oldDir) && !is_dir($newDir)) {
                    dol_move_dir($oldDir, $newDir, 0, 1, 0);
                }
            }
        }
    }

    dol_syslog('digiriskdolibarr_migrate_workunit_refs_to_ut : ' . $nbRenamed . ' reference(s) renamed');

    return $nbRenamed;
}

/**
 * List the references already used in a table, as an array keyed by reference
 *
 * @param  string     $table Fully prefixed table name
 * @param  string     $where Conditions restricting the scope the unique key applies to
 * @return array|int         References as keys, -1 on database error
 */
function digiriskdolibarr_taken_refs(string $table, string $where)
{
    global $db;

    $resql = $db->query('SELECT ref FROM ' . $table . ' WHERE ' . $where);
    if (!$resql) {
        dol_syslog('digiriskdolibarr_taken_refs : ' . $db->lasterror(), LOG_ERR);
        return -1;
    }

    $refs = [];
    while ($obj = $db->fetch_object($resql)) {
        $refs[$obj->ref] = 1;
    }
    $db->free($resql);

    return $refs;
}

/**
 * Hours without the spaces that separate nothing: around a dash or before the h, "8 h - 12 h" becomes "8h-12h"
 *
 * @param  string $hours Hours as typed
 * @return string        Same hours, trimmed
 */
function digiriskdolibarr_tidy_hours(string $hours): string
{
    $hours = trim($hours);

    // Null on a text that is not UTF-8: the hours stay as they were typed
    return preg_replace(['/(?<=\d)\s+(?=h(?:\d|\b))/iu', '/(?<=[\dh])\s*[-–—]\s*(?=\d)/iu'], ['', '-'], $hours) ?? $hours;
}

/**
 * Hours of a day as stored in SaturneSchedules, from its morning and its afternoon typed separately
 *
 * A plain space separates the two, so those left inside a half day ("on appointment") become non-breaking: it reads the
 * same. An afternoon alone comes after N/A, it would be read back as the morning.
 *
 * @param  string $morning   Hours of the morning, empty when none
 * @param  string $afternoon Hours of the afternoon, empty when none
 * @return string            Hours of the day, empty when both are
 */
function digiriskdolibarr_join_day_hours(string $morning, string $afternoon): string
{
    $morning   = str_replace(' ', "\u{00A0}", digiriskdolibarr_tidy_hours($morning));
    $afternoon = str_replace(' ', "\u{00A0}", digiriskdolibarr_tidy_hours($afternoon));

    if ($morning === '' && $afternoon !== '') {
        $morning = 'N/A';
    }

    return trim($morning . ' ' . $afternoon);
}

/**
 * Morning and afternoon of the hours of a day ("8-12 14-18"), typed on one line or joined by digiriskdolibarr_join_day_hours()
 *
 * @param  string $dayHours Hours of the day
 * @return array{0: string, 1: string} Morning then afternoon, empty when the day has none
 */
function digiriskdolibarr_split_day_hours(string $dayHours): array
{
    return array_pad(preg_split('/ +/', digiriskdolibarr_tidy_hours($dayHours), 2), 2, '');
}

/**
 * Current holder of a single-person signatory role of an object (EU or EE responsible).
 *
 * fetchSignatory() lists the rows of a role in no fixed order. Saving a plan or a permit from its
 * Dolibarr card used to add a new unsigned row for the same person next to the signed one
 * (setSignatory() only retires unsigned rows): depending on the order the database returned them,
 * the document showed the unsigned row and lost the signature. The latest row is the current holder,
 * but when an older row of that same person is signed, the signed one is kept.
 *
 * @param  SaturneSignature      $signatory  Signatory handler
 * @param  string                $role       Role (MasterWorker, ExtSocietyResponsible)
 * @param  int                   $objectId   Object id
 * @param  string                $objectType Object type (preventionplan, firepermit)
 * @return SaturneSignature|null             Current holder, null when the role has none
 */
function digiriskGetCurrentSignatory(SaturneSignature $signatory, string $role, int $objectId, string $objectType): ?SaturneSignature
{
    $signatories = $signatory->fetchSignatory($role, $objectId, $objectType);
    if (!is_array($signatories) || empty($signatories)) {
        return null;
    }

    usort($signatories, function ($a, $b) {
        return $b->id <=> $a->id;
    });
    $current = $signatories[0];

    if (empty($current->signature)) {
        foreach ($signatories as $other) {
            if (!empty($other->signature) && $other->element_type == $current->element_type && $other->element_id == $current->element_id) {
                return $other;
            }
        }
    }

    return $current;
}

/**
 * Emergency numbers printed in the prevention plan document, in its order. Each one is a third party
 * of the company setup, and its phone is the number.
 *
 * @return array<string, array{label: string, field: string}> Translation key of the label and name of the form field, by resource
 */
function digiriskPreventionPlanEmergencyResources(): array
{
    return [
        'Pompiers'       => ['label' => 'Firefighters', 'field' => 'pompiers_socid'],
        'Police'         => ['label' => 'Police', 'field' => 'police_socid'],
        'SAMU'           => ['label' => 'SAMU', 'field' => 'samu_socid'],
        'AllEmergencies' => ['label' => 'AnyEmergency', 'field' => 'touteurgence_socid'],
    ];
}

/**
 * Texts of the setup printed in the prevention plan document, and in the fire permit one.
 *
 * @return array<string, array{const: string, field: string}> Constant holding the text and name of the form field, by part of the document
 */
function digiriskPreventionPlanDocumentTexts(): array
{
    return [
        'means'        => ['const' => 'DIGIRISKDOLIBARR_GENERAL_MEANS', 'field' => 'moyensgeneraux'],
        'instructions' => ['const' => 'DIGIRISKDOLIBARR_GENERAL_RULES', 'field' => 'consignesgenerales'],
        'firstaid'     => ['const' => 'DIGIRISKDOLIBARR_FIRST_AID', 'field' => 'firstaid'],
    ];
}

/**
 * Text of a content written in the HTML editor, for a document that takes plain text: a line per block, the items of
 * the lists set back behind a dash.
 *
 * strip_tags() alone left the items of a list without dash, or glued together, as soon as the text had been saved once
 * from the editor: the default texts carried the dashes and the line breaks themselves, next to the bullets of the
 * editor (#3683). Both ways of writing a list give the same lines here.
 *
 * @param  string $html Content of the editor, or plain text
 * @return string       Plain text, with line feeds
 */
function digiriskdolibarr_html_to_document_text(string $html): string
{
    if (!preg_match('/<(?:br|p|div|li|h[1-6])\b/i', $html)) {
        return dol_html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);
    }

    // The line feeds and tabs between the tags only lay out the source
    $text = str_replace(["\r", "\n", "\t"], ' ', $html);
    $text = (string) preg_replace([
        '/ {2,}/',
        // A paragraph opening an item or following a title goes on the same line, or right under it
        '/(<li\b[^>]*>|<\/h[1-6]>) *<p\b[^>]*>/i',
        '/ *<li\b[^>]*> *(?:- +)?/i',
        '/ *<h[1-6]\b[^>]*> */i',
        '/ *<(?:br\b[^>]*|\/?(?:p|div|ul|ol|table|tr)\b[^>]*|\/(?:h[1-6]|li))> */i',
    ], [' ', '$1', "\n - ", "\n\n", "\n"], $text);
    $text = dol_html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5);

    $lines = [];
    foreach (explode("\n", str_replace("\xC2\xA0", ' ', $text)) as $line) {
        $isItem = strpos($line, ' - ') === 0;
        $line   = $isItem ? rtrim($line) : trim($line);
        // Never more than one empty line in a row, and none before an item
        if ($line === '' && (empty($lines) || end($lines) === '')) {
            continue;
        }
        if ($isItem && end($lines) === '') {
            array_pop($lines);
        }
        $lines[] = $line;
    }

    return trim(implode("\n", $lines), "\n");
}

/**
 * Parts of the prevention plan document that can carry images, in the order of the document.
 *
 * Each part is printed with the translation key of its title. "Circulation sur le site" has no text
 * of its own: it only shows in the document when it has images.
 *
 * @return array<string, string> Translation key of the part title, by part
 */
function digiriskPreventionPlanDocumentImageParts(): array
{
    return [
        'companies'      => 'Companies',
        'emergency'      => 'EmergencyNumbers',
        'means'          => 'GeneralMeansAtDisposal',
        'instructions'   => 'GeneralInstructions',
        'firstaid'       => 'FirstAid',
        'sitetraffic'    => 'PreventionPlanSiteTraffic',
        'priorvisit'     => 'PriorVisit',
        'intervention'   => 'Intervention',
        'risks'          => 'RiskAnalysis',
        'certifications' => 'MobilePPCertifications',
        'signatures'     => 'Signatures',
    ];
}

/**
 * Directory of the images of a part of the prevention plan document, relative to the module output.
 *
 * @param  string $part Part of the document, a key of digiriskPreventionPlanDocumentImageParts()
 * @return string       Sub directory, as the Saturne media block expects it
 */
function digiriskPreventionPlanDocumentImagesSubDir(string $part): string
{
    return 'preventionplan/documentimages/' . $part;
}

/**
 * Images of a part of the prevention plan document.
 *
 * Sorted by name: the media block names its photos after the moment they were taken, so the
 * document follows the order of upload, and a photo edited afterwards keeps its place.
 *
 * @param  string   $part Part of the document
 * @return string[]       Full paths of the images
 */
function digiriskPreventionPlanDocumentImages(string $part): array
{
    dol_include_once('/saturne/lib/medias.lib.php');

    $files = saturne_get_media_files('digiriskdolibarr', digiriskPreventionPlanDocumentImagesSubDir($part), '', '', ['type' => 'image', 'sort_field' => 'name', 'sort_order' => 'asc']);

    return array_column($files, 'fullname');
}

/**
 * Saturne media block of the images of a part of the prevention plan document.
 *
 * @param  string $part     Part of the document
 * @param  bool   $canWrite Whether the user may add and remove images
 * @return string           HTML of the block
 */
function digiriskPreventionPlanDocumentImagesBlock(string $part, bool $canWrite): string
{
    dol_include_once('/saturne/lib/medias.lib.php');

    return saturne_render_media_block('digiriskdolibarr', digiriskPreventionPlanDocumentImagesSubDir($part), 'documentimages-' . $part, 'digiriskdolibarr,adminpage,write', ['show_photo' => true, 'show_audio' => false, 'show_file' => false, 'show_upload' => $canWrite]);
}

/**
 * Image added or removed from a media block of the prevention plan setup page: the Saturne media
 * block posts on the page and expects itself back, refreshed. Only the directories of the parts of
 * the document are writable.
 *
 * @param  string $action Requested action: anything but uploadPhoto and deletePhoto returns at once
 * @return void           Ends the request when it handled the action
 * @throws Exception
 */
function digiriskPreventionPlanDocumentImagesActions(string $action): void
{
    global $conf;

    if (!in_array($action, ['uploadPhoto', 'deletePhoto'], true)) {
        return;
    }

    // Strict equality with a known part: the sub directory comes from the browser
    $part = '';
    foreach (array_keys(digiriskPreventionPlanDocumentImageParts()) as $candidate) {
        if (GETPOST('sub_dir', 'alpha') === digiriskPreventionPlanDocumentImagesSubDir($candidate)) {
            $part = $candidate;
            break;
        }
    }
    if (!dol_strlen($part)) {
        http_response_code(403);
        exit;
    }

    require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';

    $uploadDir = $conf->digiriskdolibarr->dir_output . '/' . digiriskPreventionPlanDocumentImagesSubDir($part);
    if (!dol_is_dir($uploadDir)) {
        dol_mkdir($uploadDir);
    }

    if ($action == 'uploadPhoto' && getDolGlobalInt('MAIN_UPLOAD_DOC')) {
        // The media block only sends images, make sure of it before writing anything
        require_once DOL_DOCUMENT_ROOT . '/core/lib/images.lib.php';

        $isImageUpload = true;
        $tmpNames      = (array) ($_FILES['userfile']['tmp_name'] ?? []);
        $origNames     = (array) ($_FILES['userfile']['name'] ?? []);

        foreach ($tmpNames as $key => $uploadedTmpName) {
            if (empty($uploadedTmpName)) {
                continue;
            }
            $origName = (string) ($origNames[$key] ?? '');
            $fileInfo = new finfo(FILEINFO_MIME_TYPE);
            $mimeType = (string) $fileInfo->file($uploadedTmpName);
            if (strpos($mimeType, 'image/') !== 0 || $mimeType === 'image/svg+xml' || image_format_supported($origName) < 0) {
                $isImageUpload = false;
                break;
            }
        }
        if ($isImageUpload) {
            dol_add_file_process($uploadDir, GETPOSTINT('overwrite'), 1, 'userfile', '', null, '', 1);
        }
    } elseif ($action == 'deletePhoto') {
        $photoToDelete = dol_sanitizeFileName(GETPOST('filename', 'alphanohtml'));
        if (dol_strlen($photoToDelete) && dol_is_file($uploadDir . '/' . $photoToDelete)) {
            // disableglob: a bracket in the name would be read as a character class
            dol_delete_file($uploadDir . '/' . $photoToDelete, 1);
            // The thumbnails go with it: these folders live as long as the setup, orphans would pile up
            foreach (['_small', '_mini'] as $thumbSize) {
                $thumbPath = $uploadDir . '/' . getImageFileNameForSize($photoToDelete, $thumbSize);
                if (dol_is_file($thumbPath)) {
                    dol_delete_file($thumbPath, 1);
                }
            }
        }
    }

    print digiriskPreventionPlanDocumentImagesBlock($part, true);
    exit;
}

/**
 * Read the JSON data extracted from an import archive
 *
 * The archive is expected to hold a JSON file named like itself. A missing, unreadable or malformed file returns null
 * instead of raising a PHP warning, so that the caller can report it and stop the import
 *
 * @param  string     $filePath Full path of the JSON file
 * @return array|null           Decoded data, null when the file is missing or does not hold a JSON object or array
 */
function digirisk_read_import_json(string $filePath): ?array
{
    if (!is_file($filePath) || !is_readable($filePath)) {
        return null;
    }

    $data = json_decode((string) file_get_contents($filePath), true);

    return is_array($data) ? $data : null;
}

/**
 * Count the objects held by a Dolibarr export, by type (#2602)
 *
 * @param  array<string, mixed> $exportArray Content of the export
 * @return array<string, int>                Number of objects: groupment, workunit, risk, riskassessment, task, risksign
 */
function digirisk_count_export_objects(array $exportArray): array
{
    $nbObjects = ['groupment' => 0, 'workunit' => 0, 'risk' => 0, 'riskassessment' => 0, 'task' => 0, 'risksign' => 0];

    foreach ($exportArray['digiriskelements'] ?? [] as $exportedElement) {
        $elementType = $exportedElement['element_type'] ?? '';
        if (isset($nbObjects[$elementType])) {
            $nbObjects[$elementType]++;
        }
        $nbObjects['risksign'] += count($exportedElement['risksigns'] ?? []);

        foreach ($exportedElement['risks'] ?? [] as $exportedRisk) {
            $nbObjects['risk']++;
            $nbObjects['riskassessment'] += count($exportedRisk['riskassessments'] ?? []);
            $nbObjects['task']           += count($exportedRisk['tasks'] ?? []);
        }
    }

    return $nbObjects;
}

/**
 * Sort the elements of a Dolibarr export so that a parent always comes before its children (#2602)
 *
 * An element whose parent is not in the file keeps its place.
 *
 * @param  array<int, array<string, mixed>> $exportedElements Elements of the export, each one with its rowid and its fk_parent
 * @return array<int, array<string, mixed>>                   Same elements, sorted
 */
function digirisk_sort_exported_elements(array $exportedElements): array
{
    $exportedElements = array_column($exportedElements, null, 'rowid');

    $sortedElements = [];
    $addWithParents = function (array $exportedElement, array $children = []) use (&$addWithParents, &$sortedElements, $exportedElements) {
        $elementId = $exportedElement['rowid'];
        $parentId  = $exportedElement['fk_parent'] ?? 0;
        // A file written by hand may loop: an element being the ancestor of itself is not followed again
        if (isset($sortedElements[$elementId]) || in_array($elementId, $children)) {
            return;
        }
        if (isset($exportedElements[$parentId])) {
            $addWithParents($exportedElements[$parentId], array_merge($children, [$elementId]));
        }
        $sortedElements[$elementId] = $exportedElement;
    };
    foreach ($exportedElements as $exportedElement) {
        $addWithParents($exportedElement);
    }

    return array_values($sortedElements);
}

/**
 * Get the lines telling the number of objects of an export or of an import
 *
 * @param  array<string, int> $nbObjects  Number of objects by type
 * @param  array<string, int> $nbExpected Number of objects expected, by type: told next to the other one
 * @return string[]                       Lines of the report
 */
function digirisk_get_objects_report(array $nbObjects, array $nbExpected = []): array
{
    global $langs;

    $report = [];
    foreach ($nbObjects as $type => $nb) {
        $report[] = $langs->trans('NbImported' . ucfirst($type), isset($nbExpected[$type]) ? $nb . ' / ' . $nbExpected[$type] : $nb);
    }

    return $report;
}

/**
 * Tell what an import created (#2711)
 *
 * The only message used to be the one of the core about the uploaded archive, which says nothing about its content: it
 * is replaced. With the content of the export, what was created is compared with it (#2602).
 *
 * @param  array<string, int>   $nbImported     Number of created objects by type: groupment, workunit, risk, risksign
 * @param  int                  $nbImportErrors Number of creations that failed, their errors are told by the caller
 * @param  array<string, mixed> $exportArray    Content of the Dolibarr export, empty for the other imports
 * @return void
 */
function digirisk_import_report(array $nbImported, int $nbImportErrors = 0, array $exportArray = []): void
{
    global $langs;

    if (!empty($_SESSION['dol_events']['mesgs'])) {
        $_SESSION['dol_events']['mesgs'] = array_values(array_diff($_SESSION['dol_events']['mesgs'], [$langs->trans('FileTransferComplete')]));
    }

    // The summary says what the export held when it was written, a file without it is compared with its own content
    $nbExpected = [];
    if (!empty($exportArray)) {
        $nbExpected = array_intersect_key(array_map('intval', $exportArray['summary']['objects'] ?? digirisk_count_export_objects($exportArray)), $nbImported);
        // The export of the tree alone does not speak of the risks
        $nbImported = array_intersect_key($nbImported, $nbExpected);
    }
    $isDifferent = array_diff_assoc($nbExpected, $nbImported) !== [];

    $result = $isDifferent ? 'ImportDiffersFromExport' : 'SuccessImport';
    $report = [$langs->trans($nbImportErrors > 0 ? 'ImportWithErrors' : $result)];
    if (!empty($exportArray['summary'])) {
        $report[] = dol_escape_htmltag($langs->transnoentities('ImportedExportOrigin', $exportArray['summary']['site'] ?? '', dol_print_date($exportArray['summary']['date'] ?? '', 'dayhour', 'tzuser')));
    }
    $report = array_merge($report, digirisk_get_objects_report($nbImported, $nbExpected));

    setEventMessages(implode('<br>', $report), [], $nbImportErrors > 0 || $isDifferent ? 'warnings' : 'mesgs');
}

/**
 * Delete an uploaded import archive and the files it extracted next to it
 *
 * @param  string $dir         Directory holding the archive and its extracted files, with a trailing slash
 * @param  string $archiveName File name of the archive
 * @return void
 */
function digirisk_delete_import_archive(string $dir, string $archiveName): void
{
    $zip = new ZipArchive();
    if ($zip->open($dir . $archiveName) === true) {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->getNameIndex($i);
            // Folders stay, and an entry climbing out of the directory is never followed
            if ($entry !== false && substr($entry, -1) !== '/' && strpos($entry, '..') === false) {
                dol_delete_file($dir . $entry, 1);
            }
        }
        $zip->close();
    }

    dol_delete_file($dir . $archiveName, 1);
}

/**
 * List the signatories of an object for the recipient lists (To, Cc) of its mail form
 *
 * Their key is "signatory_<id>": core/actions_sendmails.inc.php reads a numeric key as the id of a contact, and the id
 * of a signature is not one. digirisk_signatory_mail_receivers() turns the key back into an address before the sending
 *
 * @param  SaturneSignature      $signatory  Signature object the fetch runs on
 * @param  int                   $objectId   Id of the signed object
 * @param  string                $objectType Element of the signed object: preventionplan, firepermit
 * @return array<string, string>             Labels "LASTNAME Firstname <email>", indexed by key
 * @throws Exception
 */
function digirisk_signatory_mail_recipients(SaturneSignature $signatory, int $objectId, string $objectType): array
{
    $recipients  = [];
    $signatories = $signatory->fetchSignatories($objectId, $objectType);
    if (is_array($signatories)) {
        foreach ($signatories as $objectSignatory) {
            $recipients['signatory_' . $objectSignatory->id] = dol_strtoupper($objectSignatory->lastname) . ' ' . ucfirst($objectSignatory->firstname) . (!empty($objectSignatory->email) ? ' <' . $objectSignatory->email . '>' : '');
        }
    }

    return $recipients;
}

/**
 * Turn the signatories picked in the mail form into addresses, before core/actions_sendmails.inc.php reads the form
 *
 * Each "signatory_<id>" leaves receiver[] (receivercc[]) and its address joins the free field sendto (sendtocc), which
 * the core sends as it is. A signatory without a valid email is left out, with a warning. Runs only when the form is
 * sent, not when a file is attached or a template picked: the form shown again keeps the signatories selected
 *
 * The values replaced are returned: put them back in $_POST after the core, so that a form shown again after a failed
 * sending keeps the signatories picked instead of their addresses in the free fields
 *
 * @param  SaturneSignature     $signatory  Signature object the fetch runs on
 * @param  int                  $objectId   Id of the signed object
 * @param  string               $objectType Element of the signed object: preventionplan, firepermit
 * @param  string               $action     Action of the page
 * @return array<string, mixed>             Values of $_POST replaced, indexed by field
 * @throws Exception
 */
function digirisk_signatory_mail_receivers(SaturneSignature $signatory, int $objectId, string $objectType, string $action): array
{
    global $langs;

    $replaced = [];
    if ($action != 'send' || GETPOST('addfile') || GETPOST('removeAll') || GETPOST('removAll') || GETPOST('removedfile') || GETPOST('cancel') || GETPOST('modelselected')) {
        return $replaced;
    }

    $signatoriesByKey = [];
    $signatories      = $signatory->fetchSignatories($objectId, $objectType);
    if (is_array($signatories)) {
        foreach ($signatories as $objectSignatory) {
            $signatoriesByKey['signatory_' . $objectSignatory->id] = $objectSignatory;
        }
    }

    foreach (['receiver' => 'sendto', 'receivercc' => 'sendtocc'] as $listField => $freeField) {
        $picked = GETPOST($listField, 'alphawithlgt');
        if (!is_array($picked)) {
            $picked = [$picked];
        }

        $kept      = [];
        $addresses = [];
        foreach ($picked as $key) {
            if (!isset($signatoriesByKey[$key])) {
                $kept[] = $key;
                continue;
            }

            $objectSignatory = $signatoriesByKey[$key];
            $name            = dol_strtoupper($objectSignatory->lastname) . ' ' . ucfirst($objectSignatory->firstname);
            if (isValidEmail($objectSignatory->email)) {
                $addresses[] = dol_string_nospecial($name, ' ', [',']) . ' <' . $objectSignatory->email . '>';
            } else {
                setEventMessages($langs->trans('NoEmailSet', $name), [], 'warnings');
            }
        }

        if (count($kept) == count($picked)) {
            continue;
        }

        $replaced[$listField] = $_POST[$listField] ?? null;
        $replaced[$freeField] = $_POST[$freeField] ?? null;
        $_POST[$listField]    = $kept;
        $_POST[$freeField]    = implode(', ', array_filter(array_merge([trim(GETPOST($freeField, 'alphawithlgt'))], $addresses)));
    }

    return $replaced;
}

/**
 * Extrafields of an object that its copy can take over
 *
 * A unique value cannot be held twice. The id of the element in the former WordPress version and the short link of
 * EasyURL name the source: the copy carrying them would be taken for it.
 *
 * @param  CommonObject         $object Source object, with its extrafields loaded
 * @return array<string, mixed>         Extrafields indexed by options_<name>
 */
function digiriskdolibarr_get_cloneable_extrafields(CommonObject $object): array
{
    global $db;

    $arrayOptions = is_array($object->array_options) ? $object->array_options : [];
    if (empty($arrayOptions)) {
        return [];
    }

    $extraFields = new ExtraFields($db);
    $extraFields->fetch_name_optionals_label($object->table_element);
    $uniqueFields = $extraFields->attributes[$object->table_element]['unique'] ?? [];

    foreach (array_keys($arrayOptions) as $key) {
        $name = preg_replace('/^options_/', '', $key);
        if (!empty($uniqueFields[$name]) || in_array($name, ['wp_digi_id', 'easy_url_all_link'], true)) {
            unset($arrayOptions[$key]);
        }
    }

    return $arrayOptions;
}
