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
 *   	\file       view/digiriskelement/digiriskelement_card.php
 *		\ingroup    digiriskdolibarr
 *		\brief      Page to create/edit/view digiriskelement
 */

// Load DigiriskDolibarr environment
if (file_exists('../digiriskdolibarr.main.inc.php')) {
	require_once __DIR__ . '/../digiriskdolibarr.main.inc.php';
} elseif (file_exists('../../digiriskdolibarr.main.inc.php')) {
	require_once __DIR__ . '/../../digiriskdolibarr.main.inc.php';
} else {
	die('Include of digiriskdolibarr main fails');
}

require_once DOL_DOCUMENT_ROOT . '/core/class/html.formfile.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/doleditor.class.php';
require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/images.lib.php';

require_once __DIR__ . '/../../class/digiriskdocuments.class.php';
require_once __DIR__ . '/../../class/digiriskresources.class.php';
require_once __DIR__ . '/../../class/digiriskelement.class.php';
require_once __DIR__ . '/../../class/digiriskelement/groupment.class.php';
require_once __DIR__ . '/../../class/digiriskelement/workunit.class.php';
require_once __DIR__ . '/../../class/digiriskstandard.class.php';
require_once __DIR__ . '/../../class/evaluator.class.php';
require_once __DIR__ . '/../../class/digiriskdolibarrdocuments/groupmentdocument.class.php';
require_once __DIR__ . '/../../class/digiriskdolibarrdocuments/workunitdocument.class.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_digiriskelement.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_exposuregroup.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_function.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_media.lib.php';

global $conf, $db, $hookmanager, $langs, $user;

// Load translation files required by the page
saturne_load_langs(['other']);

// Get parameters
$id                  = GETPOSTINT('id');
$ref                 = GETPOST('ref', 'alpha');
$action              = GETPOST('action', 'aZ09');
$subaction           = GETPOST('subaction', 'aZ09');
$confirm             = GETPOST('confirm', 'alpha');
$cancel              = GETPOST('cancel', 'aZ09');
$contextpage         = GETPOST('contextpage', 'aZ') ? GETPOST('contextpage', 'aZ') : 'digiriskelementcard'; // To manage different context of search
$backtopage          = GETPOST('backtopage', 'alpha');
$backtopageforcancel = GETPOST('backtopageforcancel', 'alpha');
$element_type        = GETPOST('element_type', 'alpha');
$fkParent            = GETPOST('fk_parent', 'int');

// Initialize technical objects
$object           = new DigiriskElement($db);
$extrafields      = new ExtraFields($db);
$digiriskstandard = new DigiriskStandard($db);
$project          = new Project($db);

$object->fetch($id);

if ( $object->element_type == 'groupment') {
	$document = new GroupmentDocument($db);
} elseif (  $object->element_type == 'workunit' ) {
	$document = new WorkUnitDocument($db);
}

// Fetch optionals attributes and labels
$extrafields->fetch_name_optionals_label($object->table_element);

$hookmanager->initHooks(array('digiriskelementcard', 'digiriskelementview','globalcard')); // Note that conf->hooks_modules contains array

$upload_dir = $conf->digiriskdolibarr->multidir_output[!empty($object->entity) ? $object->entity : $conf->entity] ?? $conf->digiriskdolibarr->dir_output;

// Security check - Protection if external user
$permissiontoread   = $user->hasRight('digiriskdolibarr', 'digiriskelement', 'read');
$permissiontoadd    = $user->hasRight('digiriskdolibarr', 'digiriskelement', 'write');
$permissiontodelete = $user->hasRight('digiriskdolibarr', 'digiriskelement', 'delete');

// Copy of the element: an archived or deleted one is not a model, and each part asks for its own right
$canClone    = $object->id > 0 && $object->status == $object::STATUS_VALIDATED && $object->entity == $conf->entity;
$cloneRights = [
	'children'  => $object->element_type == 'groupment',
	'risks'     => $user->hasRight('digiriskdolibarr', 'risk', 'write'),
	'risksigns' => $user->hasRight('digiriskdolibarr', 'risksign', 'write'),
	'tasks'     => $user->hasRight('digiriskdolibarr', 'risk', 'write') && $user->hasRight('projet', 'creer') && getDolGlobalInt('DIGIRISKDOLIBARR_TASK_MANAGEMENT') > 0,
];

// The bin of the entity: its card is where it is emptied (#3271)
$trashID       = $object->getTrashID();
$isTrash       = $object->id > 0 && $object->id == $trashID;
$nbInTrash     = $isTrash ? count($object->getTrashContentIds()) : 0;

// Les elements n'ont pas de liste, ils se parcourent dans l'arborescence : c'est la que renvoie
// un element introuvable, plutot que sur l'accueil du module
$elementTreeUrl = dol_buildpath('/digiriskdolibarr/view/digiriskstandard/digiriskstandard_card.php?id=1', 1);

saturne_check_access($permissiontoread, $object, false, $elementTreeUrl);

/*
 * Actions
 */

$parameters = [];
$reshook    = $hookmanager->executeHooks('doActions', $parameters, $object, $action); // Note that $action and $object may have been modified by some hooks
if ($reshook < 0) setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');

if (empty($reshook)) {
	$error = 0;

	// Photo sent, taken from the media library or removed from the media block of the card
	$canEditPhotos = $object->status == $object::STATUS_VALIDATED;
	digiriskObjectMediaActions($object, $action, $object->element_type . '/' . $object->ref, 'photo', $permissiontoadd && $canEditPhotos, $permissiontodelete && $canEditPhotos);

	$backurlforlist = dol_buildpath('/digiriskdolibarr/view/digiriskstandard/digiriskstandard_card.php?id=1', 1);

	if (empty($backtopage) || ($cancel && empty($id))) {
		if (empty($backtopage) || ($cancel && strpos($backtopage, '__ID__'))) {
			if (empty($object->id) && (($action != 'add' && $action != 'create') || $cancel)) $backtopage = $backurlforlist;
			else $backtopage                                                                              = dol_buildpath('/digiriskdolibarr/view/digiriskelement/digiriskelement_card.php', 1) . '?id=' . ($object->id > 0 ? $object->id : '__ID__');
		}
	}

	// The share of the company workforce is checked before anything of the form is saved, prevention
	// officers included: an out of range value sends the user back to the form
	if (in_array($action, ['add', 'update']) && $permissiontoadd && !$cancel && !DigiriskElement::isValidPeoplePercentage(price2num(GETPOST('people_percentage', 'alphanohtml')))) {
		setEventMessages($langs->trans('ErrorPeoplePercentage'), [], 'errors');
		$action = ($action == 'add' ? 'create' : 'edit');
	}

	// Responsables de la prevention de l'element : enregistres avant l'inclusion ci-dessous, qui
	// redirige des que l'objet est mis a jour. La creation ne les propose pas, l'element n'a pas
	// encore d'identifiant auquel les rattacher
	if ($action == 'update' && $object->id > 0 && $permissiontoadd && !$cancel) {
		$digiriskResources = new DigiriskResources($db);
		// setDigiriskResources concatene les identifiants dans son INSERT sans les quoter
		$preventionOfficerIds = array_filter(array_map('intval', GETPOST('PreventionOfficer', 'array')));
		$digiriskResources->setDigiriskResources($db, $user->id, 'PreventionOfficer', 'user', $preventionOfficerIds, $conf->entity, 'digiriskelement', $object->id);
	}

	// The parent can be changed in the form: the agenda tells the move from the state before it (#4313)
	if ($action == 'update' && $object->id > 0) {
		$object->oldcopy = dol_clone($object, 2);
	}

	// Copy of the element, with what the user chose and may create (#4583). Before the include below, which has its
	// own confirm_clone and would copy without the choices
	if ($action == 'confirm_clone' && $confirm == 'yes' && $permissiontoadd && $canClone) {
		$cloneOptions = ['label' => trim(GETPOST('clone_label', 'alphanohtml')), 'fk_parent' => GETPOSTINT('clone_fk_parent')];
		foreach (array_keys(array_filter($cloneRights)) as $cloneOption) {
			$cloneOptions[$cloneOption] = GETPOST('clone_' . $cloneOption, 'alpha') != '';
		}

		$digiriskElementClone = new DigiriskElement($db);
		$cloneID              = $digiriskElementClone->createFromClone($user, $object->id, $cloneOptions);
		if ($cloneID > 0) {
			$clonedObjects = [];
			foreach (array_filter(['digiriskelement' => $digiriskElementClone->clonedObjects['digiriskelement'] - 1] + $digiriskElementClone->clonedObjects) as $clonedType => $nbCloned) {
				$clonedObjects[] = $langs->trans('ElementCloned' . ucfirst($clonedType), $nbCloned);
			}
			$digiriskElementClone->fetch($cloneID);
			setEventMessages($langs->trans('ElementCloned', $digiriskElementClone->ref, $object->ref) . (!empty($clonedObjects) ? ' : ' . implode(', ', $clonedObjects) : ''), []);
			header('Location: ' . dol_buildpath('/digiriskdolibarr/view/digiriskelement/digiriskelement_card.php', 1) . '?id=' . $cloneID);
			exit;
		}

		setEventMessages($digiriskElementClone->error, $digiriskElementClone->errors, 'errors');
		// The box comes back with what was entered
		$action = 'clone';
	}

	// Action to add record
	include DOL_DOCUMENT_ROOT . '/core/actions_addupdatedelete.inc.php';

	if ($action == 'add' && $permissiontoadd) { ?>
		<script>
			jQuery( '.digirisk-wrap .navigation-container .unit.active' ).removeClass( 'active' );
			//console.log( this );
			let id = $(this).attr('value');
			jQuery( this ).closest( '.unit' ).addClass( 'active' );

			var unitActive = jQuery( this ).closest( '.unit.active' ).attr('id');
			localStorage.setItem('unitactive', unitActive );

			jQuery( this ).closest( '.unit' ).attr( 'value', id );
		</script>
		<?php
	}

	if ($action == 'view' && $permissiontoadd) {
		header('Location: ' . $backtopage);
	}

    $object->element = $object->element_type;

	// Actions builddoc, forcebuilddoc, remove_file.
	require_once dol_buildpath('/saturne/core/tpl/documents/documents_action.tpl.php');

	// Action to generate pdf from odt file
    require_once dol_buildpath('/saturne/core/tpl/documents/saturne_manual_pdf_generation_action.tpl.php');

    $object->element = 'digiriskelement';

	// The number of elements is typed by the user, and compared to what the bin holds now and not when the box was
	// opened: an element put in the bin meanwhile must not go with the others unseen
	if ($action == 'confirm_empty_trash' && $confirm == 'yes' && $permissiontodelete && $isTrash) {
		if ($nbInTrash > 0 && trim(GETPOST('nb_elements', 'alphanohtml')) === (string) $nbInTrash) {
			$result = $object->emptyTrash($user);
			if ($result > 0) {
				setEventMessages($langs->trans('TrashEmptied', $result), []);
				header('Location: ' . $_SERVER['PHP_SELF'] . '?id=' . $object->id);
				exit;
			}
			setEventMessages($object->error, $object->errors, 'errors');
		} else {
			setEventMessages($langs->trans('ErrorEmptyTrashNumber', $nbInTrash), [], 'errors');
			$action = 'empty_trash';
		}
	}

	// Archiving is not deleting: the element leaves the organization tree but stays reachable from
	// the archive tab of its parent, with its risks and its documents
	if ($action == 'confirm_archive' && GETPOST('confirm') == 'yes' && $permissiontoadd) {
		$object->fetch($id);
		$result = $object->archive($user);

		if ($result > 0) {
			setEventMessages($langs->trans('ElementArchived', $object->ref), null);
			// Back to the archive tab of the parent, where the element has just landed
			$backToArchive = $object->fk_parent > 0
				? dol_buildpath('/digiriskdolibarr/view/digiriskelement/digiriskelement_archive.php', 1) . '?id=' . $object->fk_parent
				: $backurlforlist;
			header('Location: ' . $backToArchive);
			exit;
		} else {
			dol_syslog($object->error, LOG_DEBUG);
			setEventMessages($object->error, $object->errors, 'errors');
		}
	}

	// The element was reviewed and stays as it is: only the date of the review changes (#6154)
	if ($action == 'confirm_review' && $confirm == 'yes' && $permissiontoadd) {
		if ($object->review($user) > 0) {
			setEventMessages($langs->trans('ElementReviewed', $object->ref), []);
			header('Location: ' . $_SERVER['PHP_SELF'] . '?id=' . $object->id);
			exit;
		}
		setEventMessages($object->error, $object->errors, 'errors');
	}

	if ($action == 'confirm_unarchive' && GETPOST('confirm') == 'yes' && $permissiontoadd) {
		$object->fetch($id);
		$result = $object->unarchive($user);

		if ($result > 0) {
			setEventMessages($langs->trans('ElementUnarchived', $object->ref), null);
			header('Location: ' . dol_buildpath('/digiriskdolibarr/view/digiriskelement/digiriskelement_card.php', 1) . '?id=' . $object->id);
			exit;
		} else {
			dol_syslog($object->error, LOG_DEBUG);
			setEventMessages($object->error, $object->errors, 'errors');
		}
	}
}

/*
 * View
 */

$form        = new Form($db);
$formconfirm = '';

// Workforce of the company the share of people present in the element applies to
$evaluator          = new Evaluator($db);
$nbEmployees        = $evaluator->getNbEmployees()['nbemployees'];
$workforceConfigUrl = $user->hasRight('digiriskdolibarr', 'adminpage', 'read') ? dol_buildpath('/digiriskdolibarr/admin/config/digiriskelement.php', 1) : '';

$parameters                        = array('formConfirm' => $formconfirm, 'object' => $object);
$reshook                           = $hookmanager->executeHooks('formConfirm', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
if (empty($reshook)) $formconfirm .= $hookmanager->resPrint;
elseif ($reshook > 0) $formconfirm = $hookmanager->resPrint;

if ( $object->element_type == 'groupment' ) {
	$title         = $langs->trans("Groupment");
	$titleCreate   = $langs->trans("NewGroupment");
	$titleEdit     = $langs->trans("ModifyGroupment");
} elseif ( $object->element_type == 'workunit' ) {
	$title         = $langs->trans("WorkUnit");
	$titleCreate   = $langs->trans("NewWorkUnit");
	$titleEdit     = $langs->trans("ModifyWorkUnit");
} else {
	$element_type = GETPOST('element_type', 'alpha');
	if ( $element_type == 'groupment' ) {
		$title = $langs->trans("NewGroupment");
	} else {
		$title = $langs->trans("NewWorkUnit");
	}
}

$deletedElements = $object->getMultiEntityTrashList();
if (empty($deletedElements)) {
	$deletedElements = [0];
}

$helpUrl = 'FR:Module_Digirisk#Cr.C3.A9ation_UT_et_GP';

digirisk_header($title, $helpUrl); ?>

<div id="cardContent" value="">

<?php // Part to create
if ($action == 'create') {
	$object->fetch($fkParent);
	print load_fiche_titre($title, '', $object->picto);

	// digiriskelement-create-form: a second submission (double tap on a tablet) is ignored by digiriskorganization.js (#2626)
	print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '" class="digiriskelement-create-form">';
	print '<input type="hidden" name="token" value="' . newToken() . '">';
	print '<input type="hidden" name="action" value="add">';
	print '<input type="hidden" name="backtopage" value="' . $backtopage . '">';

	if ($backtopageforcancel) print '<input type="hidden" name="backtopageforcancel" value="' . $backtopageforcancel . '">';

	print dol_get_fiche_head();

	unset($object->fields['ref']);
	unset($object->fields['status']);
	unset($object->fields['description']); // Saisie au WYSIWYG plus bas
	unset($object->fields['element_type']);
	unset($object->fields['fk_parent']);
	unset($object->fields['last_main_doc']);
	unset($object->fields['entity']);
	unset($object->fields['show_in_selector']);

	print '<table class="border centpercent tableforfieldcreate">' . "\n";

	print '<tr><td class="fieldrequired">' . $langs->trans("ParentElement") . '</td><td>';
	print '<input hidden class="flat" type="text" size="36" name="parent" id="parent">';
	if (empty($fkParent)) {
		$digiriskstandard->fetch($conf->global->DIGIRISKDOLIBARR_ACTIVE_STANDARD);
		print $digiriskstandard->getNomUrl(1, 'blank', 0, '', -1, 1);
	} else {
		print $object->getNomUrl(1, 'blank', 0, '', -1, 1);
	}
	print '</td></tr>';

	include DOL_DOCUMENT_ROOT . '/core/tpl/commonfields_add.tpl.php';

	// La description est sortie des champs communs pour etre saisie au WYSIWYG comme partout
	// ailleurs dans le module : elle est reprise telle quelle en tete du listing des risques
	print '<tr><td><label for="description">' . $langs->trans('Description') . '</label></td><td>';
	$doleditor = new DolEditor('description', GETPOST('description', 'restricthtml'), '', 90, 'dolibarr_details', '', false, true, $conf->global->FCKEDITOR_ENABLE_SOCIETE, ROWS_3, '90%');
	$doleditor->Create();
	print '</td></tr>';

	// $object holds the parent here: the new element starts without a share of the workforce
	$peoplePercentage = GETPOST('people_percentage', 'alphanohtml');
	include __DIR__ . '/../../core/tpl/digiriskelement/digiriskelement_people_percentage_edit.tpl.php';

	print '<input hidden class="flat" type="text" size="36" name="element_type" value="' . $element_type . '">';
	print '<input hidden class="flat" type="text" size="36" name="fk_parent" value="' . $fkParent . '">';

	print '<tr><td>' . $langs->trans("ShowInSelectOnPublicTicketInterface") . '</td><td>';
	print '<input type="checkbox" id="show_in_selector" name="show_in_selector" checked="checked">';
	print '</td></tr>';

	// Other attributes
	include DOL_DOCUMENT_ROOT . '/core/tpl/extrafields_add.tpl.php';

	print '</table>' . "\n";

	print dol_get_fiche_end();

	print '<div class="center">';
	print '<input type="submit" class="button" id ="actionButtonCreate" name="add" value="' . dol_escape_htmltag($langs->trans("Create")) . '">';
	print '&nbsp; ';
	print ' &nbsp; <input type="submit" id ="actionButtonCancelCreate" class="button" name="cancel" value="' . $langs->trans("Cancel") . '" onClick="javascript:history.go(-1)">';
	print '</div>';

	print '</form>';
}

// Part to edit record
if (($id || $ref) && $action == 'edit') {
	print load_fiche_titre($titleEdit, '', $object->picto);

	print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '">';
	print '<input type="hidden" name="token" value="' . newToken() . '">';
	print '<input type="hidden" name="action" value="update">';
	print '<input type="hidden" name="id" value="' . $object->id . '">';
	if ($backtopage) print '<input type="hidden" name="backtopage" value="' . $backtopage . '">';
	if ($backtopageforcancel) print '<input type="hidden" name="backtopageforcancel" value="' . $backtopageforcancel . '">';

	print dol_get_fiche_head();

	unset($object->fields['status']);
	unset($object->fields['description']); // Saisie au WYSIWYG plus bas
	unset($object->fields['element_type']);
	unset($object->fields['fk_parent']);
	unset($object->fields['last_main_doc']);
	unset($object->fields['entity']);
	unset($object->fields['show_in_selector']);

	print '<table class="border centpercent tableforfieldedit">' . "\n";

	// Common attributes
	include DOL_DOCUMENT_ROOT . '/core/tpl/commonfields_edit.tpl.php';

	// La description est sortie des champs communs pour etre saisie au WYSIWYG comme partout
	// ailleurs dans le module : elle est reprise telle quelle en tete du listing des risques
	print '<tr><td><label for="description">' . $langs->trans('Description') . '</label></td><td>';
	$doleditor = new DolEditor('description', GETPOSTISSET('description') ? GETPOST('description', 'restricthtml') : $object->description, '', 90, 'dolibarr_details', '', false, true, $conf->global->FCKEDITOR_ENABLE_SOCIETE, ROWS_3, '90%');
	$doleditor->Create();
	print '</td></tr>';

	$peoplePercentage = GETPOSTISSET('people_percentage') ? GETPOST('people_percentage', 'alphanohtml') : (string) $object->people_percentage;
	include __DIR__ . '/../../core/tpl/digiriskelement/digiriskelement_people_percentage_edit.tpl.php';

	// * Prevention officers - Responsables de la prevention *

	// Sans element (fetch rate), ceux de l'etablissement : ils ne sont rattaches a aucun objet
	$digiriskResources    = new DigiriskResources($db);
	$preventionOfficerIds = $object->id > 0
		? $digiriskResources->fetchResourcesIdsFromObject('PreventionOfficer', 'digiriskelement', $object->id)
		: $digiriskResources->fetchResourcesIdsFromObject('PreventionOfficer', '', 0);
	$userList            = $form->select_dolusers('', '', 0, null, 0, '', '', $conf->entity, 0, 0, '(u.statut:=:1)', 0, '', '', 0, 1);

	print '<tr><td>' . $langs->trans('PreventionOfficers') . '</td><td>';
	print img_picto('', 'user', 'class="pictofixedwidth"') . $form->multiselectarray('PreventionOfficer', $userList, $preventionOfficerIds, null, null, null, null, '300');
	print '</td></tr>';

	print '<tr><td>';
	print $langs->trans("ShowInSelectOnPublicTicketInterface");
	print '</td>';
	print '<td>';
	print '<input type="checkbox" id="show_in_selector" name="show_in_selector"' . (($object->show_in_selector == 0) ?  '' : ' checked=""') . '"> ';
	print '</td></tr>';

	// Other attributes
	include DOL_DOCUMENT_ROOT . '/core/tpl/extrafields_edit.tpl.php';

	if ($id != $conf->global->DIGIRISKDOLIBARR_DIGIRISKELEMENT_TRASH) {
        // The edit form unsets fk_parent and element_type from $object->fields to keep them out of
        // the generic table, and fetchAll() builds its column list from there: queried through
        // $object, every element came back without its parent, so the tree was flat and no
        // descendant was ever excluded from the parent list
        $parentSelector = new DigiriskElement($db);
        $parentSelector->fetch($id);

        $children         = $parentSelector->fetchDigiriskElementFlat($id);
        $childrenElements = [];
        if (is_array($children) && !empty($children)) {
            foreach ($children as $key => $value) {
                $childrenElements[$key] = $key;
            }
        }
        print '<tr><td>' . $langs->trans("ParentElement") . '</td><td>';
		print $parentSelector->selectDigiriskElementList($object->fk_parent, 'fk_parent', ['customsql' => 't.element_type = \'groupment\' AND t.rowid NOT IN (' . rtrim(implode(',', $deletedElements) . ',' . implode(',', $childrenElements), ',') . ')'], 0, 0, [], 0, 0, 'minwidth100 maxwidth300', GETPOST('id'));
	}

	print '</td></tr>';

	print '</table>';

	print dol_get_fiche_end();

	print '<div class="center"><input type="submit" id ="actionButtonSave" class="button" name="save" value="' . $langs->trans("Save") . '">';
	print ' &nbsp; <input type="submit" id ="actionButtonCancelEdit" class="button" name="cancel" value="' . $langs->trans("Cancel") . '"  onClick="javascript:history.go(-1)">';
	print '</div>';

	print '</form>';
}

if ( ! $object->id) {
	$object->ref    = getDolGlobalString('MAIN_INFO_SOCIETE_NOM');
	$object->label  = $langs->trans('Society');
	$object->entity = $conf->entity;
	unset($object->fields['element_type']);
}

// Part to show record
if ((empty($action) || ($action != 'edit' && $action != 'create'))) {
	$formconfirm = '';
	// Confirmation to delete
	if ($action == 'delete') {
		$formconfirm = $form->formconfirm($_SERVER["PHP_SELF"] . '?id=' . $object->id, $langs->trans('DeleteObject', $langs->transnoentities('The' . ucfirst($object->element))), $langs->trans('ConfirmDeleteObject'), 'confirm_delete', '', 0, 1);
	}

	// Confirmation to empty the bin: typing the number of elements makes sure it was read (#3271)
	if ($action == 'empty_trash' && $permissiontodelete && $nbInTrash > 0) {
		$emptyTrashQuestions = [
			'text' => $langs->trans('ConfirmEmptyTrash', $nbInTrash),
			['type' => 'text', 'name' => 'nb_elements', 'label' => $langs->trans('ConfirmEmptyTrashNumber'), 'value' => '', 'morecss' => 'maxwidth75', 'moreattr' => 'autocomplete="off" inputmode="numeric"'],
		];
		$formconfirm = $form->formconfirm($_SERVER['PHP_SELF'] . '?id=' . $object->id, $langs->trans('EmptyTrash'), '', 'confirm_empty_trash', $emptyTrashQuestions, 'yes', 1, 300, 560);
	}

	// Confirmation to archive
	if ($action == 'archive') {
		$formconfirm = $form->formconfirm($_SERVER["PHP_SELF"] . '?id=' . $object->id, $langs->trans('ArchiveObject', $object->ref), $langs->trans('ConfirmArchiveDigiriskElement'), 'confirm_archive', '', 'yes', 1);
	}

	// Confirmation of the review: what is confirmed is told, the date is the proof of it
	if ($action == 'review' && $permissiontoadd && $object->isReviewable()) {
		$formconfirm = $form->formconfirm($_SERVER['PHP_SELF'] . '?id=' . $object->id, $langs->trans('ReviewElement') . ' - ' . $object->ref, $langs->trans('ConfirmReviewElement'), 'confirm_review', '', 'yes', 1, 230, 560);
	}

	// Confirmation to clone: what the copy is called, where it goes and what it takes over. Nothing done on the
	// source is done on the copy yet: its actions are left out unless asked for
	if ($action == 'clone' && $permissiontoadd && $canClone) {
		$isCloneRetry   = GETPOSTISSET('clone_label');
		$excludedIds    = array_merge(array_map('intval', $deletedElements), array_map('intval', array_keys($object->getDescendants())));
		$parentFilter   = ['customsql' => "t.element_type = 'groupment' AND t.entity = " . ((int) $conf->entity) . ' AND t.rowid NOT IN (' . implode(',', $excludedIds) . ')'];
		$cloneLabel     = $isCloneRetry ? GETPOST('clone_label', 'alphanohtml') : $langs->transnoentities('CopyOf') . ' ' . dol_html_entity_decode($object->label, ENT_QUOTES);
		$cloneParent    = $isCloneRetry ? GETPOSTINT('clone_fk_parent') : $object->fk_parent;
		$cloneQuestions = [
			'text' => $langs->trans('CloneDigiriskElementHelp'),
			['type' => 'text', 'name' => 'clone_label', 'label' => $langs->trans('Label'), 'value' => dol_escape_htmltag($cloneLabel), 'morecss' => 'minwidth300', 'moreattr' => 'maxlength="255"'],
			['type' => 'other', 'name' => 'clone_fk_parent', 'label' => $langs->trans('ParentElement'), 'value' => $object->selectDigiriskElementList($cloneParent, 'clone_fk_parent', $parentFilter, '0', 0, [], 0, 0, 'minwidth300 maxwidth300', $object->id)],
		];
		foreach (array_keys(array_filter($cloneRights)) as $cloneOption) {
			$cloneQuestions[] = ['type' => 'checkbox', 'name' => 'clone_' . $cloneOption, 'label' => $langs->trans('CloneDigiriskElement' . ucfirst($cloneOption)), 'value' => $isCloneRetry ? GETPOST('clone_' . $cloneOption, 'alpha') != '' : $cloneOption != 'tasks'];
		}
		$formconfirm = $form->formconfirm($_SERVER['PHP_SELF'] . '?id=' . $object->id, $langs->trans('CloneObject', $object->ref), '', 'confirm_clone', $cloneQuestions, 'yes', 1, 420, 640);
	}

	// Confirmation to unarchive
	if ($action == 'unarchive') {
		$formconfirm = $form->formconfirm($_SERVER["PHP_SELF"] . '?id=' . $object->id, $langs->trans('UnarchiveObject', $object->ref), $langs->trans('ConfirmUnarchiveDigiriskElement'), 'confirm_unarchive', '', 'yes', 1);
	}


	print $formconfirm;
	$res = $object->fetch_optionals();

	saturne_get_fiche_head($object, 'card', $title);

	$trashList = $object->fetchDigiriskElementFlat($conf->global->DIGIRISKDOLIBARR_DIGIRISKELEMENT_TRASH);

	if ($trashList < 0 || empty($trashList)) {
		$trashList = [];
	}

	// Object card
	// ------------------------------------------------------------
    list($morehtmlref, $moreParams) = $object->getBannerTabContent();

	saturne_banner_tab($object,'ref','none', 0, 'ref', 'ref', $morehtmlref, true, $moreParams);

	print '<div class="fichecenter">';
	print '<table class="border centpercent tableforfield">';

	print '<tr><td class="titlefield tdtop">' . $langs->trans("Description") . '</td>';
	print '<td>' . (dol_strlen($object->description) ? $object->description : '<span class="opacitymedium">&mdash;</span>') . '</td></tr>';

	// * Prevention officers - Responsables de la prevention *

	// Vue Societe (sans id) : ceux de l'etablissement, qui ne sont rattaches a aucun objet
	$digiriskResources    = new DigiriskResources($db);
	$preventionOfficerIds = $object->id > 0
		? $digiriskResources->fetchResourcesIdsFromObject('PreventionOfficer', 'digiriskelement', $object->id)
		: $digiriskResources->fetchResourcesIdsFromObject('PreventionOfficer', '', 0);
	$preventionOfficers   = [];
	foreach ($preventionOfficerIds as $preventionOfficerId) {
		// Un objet par ligne : un fetch en echec laisse l'objet sur les valeurs du precedent
		$userTmp = new User($db);
		if ($userTmp->fetch($preventionOfficerId) > 0) {
			$preventionOfficers[] = $userTmp->getNomUrl(1);
		}
	}

	print '<tr><td class="titlefield">' . $langs->trans('PreventionOfficers') . '</td>';
	print '<td>' . (!empty($preventionOfficers) ? implode(', ', $preventionOfficers) : '<span class="opacitymedium">&mdash;</span>') . '</td></tr>';

	// * Last review - Derniere revue (#6154) *

	if ($object->id > 0 && !$isTrash) {
		$reviewUser = new User($db);
		print '<tr><td class="titlefield">' . $form->textwithpicto($langs->trans('DigiriskElementReviewDate'), $langs->trans('DigiriskElementReviewDateHelp')) . '</td><td>';
		if (empty($object->date_review)) {
			print '<span class="opacitymedium">&mdash;</span>';
		} else {
			print dol_print_date($object->date_review, 'dayhour', 'tzuser');
			print $object->fk_user_review > 0 && $reviewUser->fetch($object->fk_user_review) > 0 ? ' - ' . $reviewUser->getNomUrl(1) : '';
		}
		print '</td></tr>';
	}

	// * People - Personnes presentes *

	if ($object->id > 0) {
		$nbPeople = $object->getNbPeople($nbEmployees);

		print '<tr><td class="titlefield">' . $form->textwithpicto($langs->trans('PeoplePercentage'), $langs->trans('PeoplePercentageHelp')) . '</td><td>';
		if ($nbPeople === null) {
			print '<span class="opacitymedium">&mdash;</span>';
		} elseif ($nbEmployees > 0) {
			print $langs->trans('PeoplePercentageValue', price($object->people_percentage, 0, $langs, 1, 0) . ' %', $nbPeople, $nbEmployees);
		} else {
			print price($object->people_percentage, 0, $langs, 1, 0) . ' % <span class="opacitymedium">' . $langs->trans('PeoplePercentageNoWorkforce') . '</span>';
		}
		print '</td></tr>';

		// * Exposure groups - Groupes d'exposition (#5644) *

		$exposureGroups = digiriskdolibarr_exposuregroup_fetch_all($db);
		if (!empty($exposureGroups)) {
			$exposureShares = digiriskdolibarr_exposuregroup_fetch_shares($db, $object->id);
			$exposedPeople  = 0.0;
			$exposureLines  = [];
			foreach ($exposureGroups as $exposureGroup) {
				$exposureShare = $exposureShares[$exposureGroup->rowid][$object->id] ?? 0.0;
				if ($exposureShare <= 0) {
					continue;
				}
				$groupPeople     = digiriskdolibarr_exposuregroup_people($exposureGroup->nb_people, $exposureShare);
				$exposedPeople  += $groupPeople;
				$exposureLines[] = $langs->trans('ExposureGroupOfElement', $exposureGroup->label, digiriskdolibarr_exposuregroup_format_number($exposureShare, 2) . ' %', digiriskdolibarr_exposuregroup_format_number($groupPeople, 1));
			}

			print '<tr><td class="titlefield tdtop">' . $form->textwithpicto($langs->trans('ExposureGroups'), $langs->trans('ExposureGroupsOfElementHelp')) . '</td><td>';
			if (!empty($exposureLines)) {
				print implode('<br>', $exposureLines);
				print '<br><strong>' . $langs->trans('ExposureGroupsExposedTotal', digiriskdolibarr_exposuregroup_format_number($exposedPeople, 1)) . '</strong>';
			} else {
				print '<span class="opacitymedium">&mdash;</span>';
			}
			if ($permissiontoadd) {
				print ' <a class="paddingleft" href="' . dol_buildpath('/digiriskdolibarr/view/digiriskstandard/digiriskstandard_exposuregroup.php', 1) . '#exposuregroup-grid">' . img_edit($langs->trans('ExposureGroupsEditShares')) . '</a>';
			}
			print '</td></tr>';
		}
	}

	print '<tr><td class="titlefield">';
	print $langs->trans("ShowInSelectOnPublicTicketInterface");
	print '</td>';
	print '<td>';
	print '<input type="checkbox" id="show_in_selectorshow_in_selector" name="show_in_selectorshow_in_selector"' . (($object->show_in_selector == 0) ?  '' : ' checked=""') . '" disabled> ';
	print '</td></tr>';

	print '<tr><td class="titlefield">' . $langs->trans('Photo') . '</td><td>';
	print digiriskObjectMediaBlock($object, $object->element_type . '/' . $object->ref, 'photo', $permissiontoadd && $object->status == $object::STATUS_VALIDATED);
	print '</td></tr>';

	// Other attributes. Fields from hook formObjectOptions and Extrafields.
	include DOL_DOCUMENT_ROOT . '/core/tpl/extrafields_view.tpl.php';

	print '</table>';

	print '<div class="clearboth"></div>';

	print dol_get_fiche_end();

	if ($object->id > 0) {
		// Buttons for actions
		print '<div class="tabsAction" >' . "\n";
		$parameters = [];
		$reshook    = $hookmanager->executeHooks('addMoreActionsButtons', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
		if ($reshook < 0) setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');

		if (empty($reshook)) {
			// Modify - an archived element is read-only until it is restored
			if ($object->status == $object::STATUS_ARCHIVED) {
				print '<a class="butActionRefused classfortooltip" href="#" title="' . dol_escape_htmltag($langs->trans('ArchivedElementIsReadOnly')) . '">' . $langs->trans('Modify') . '</a>' . "\n";
			} elseif ($permissiontoadd) {
				print '<a class="butAction" id="actionButtonEdit" href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '&action=edit">' . $langs->trans("Modify") . '</a>' . "\n";
			} else {
				print '<a class="butActionRefused classfortooltip" href="#" title="' . dol_escape_htmltag($langs->trans("NotEnoughPermissions")) . '">' . $langs->trans('Modify') . '</a>' . "\n";
			}

			// Review of an element left unchanged
			if ($permissiontoadd && $object->isReviewable() && !array_key_exists($object->id, $trashList)) {
				print '<a class="butAction" id="actionButtonReview" href="' . $_SERVER['PHP_SELF'] . '?id=' . $object->id . '&action=review&token=' . newToken() . '">' . $langs->trans('ReviewElement') . '</a>' . "\n";
			} else {
				print '<a class="butActionRefused classfortooltip" href="#" title="' . dol_escape_htmltag($langs->trans($permissiontoadd ? 'CanNotDoThis' : 'NotEnoughPermissions')) . '">' . $langs->trans('ReviewElement') . '</a>' . "\n";
			}

			// Clone
			if ($permissiontoadd && $canClone && ! array_key_exists($object->id, $trashList)) {
				print '<a class="butAction" id="actionButtonClone" href="' . $_SERVER['PHP_SELF'] . '?id=' . $object->id . '&action=clone&token=' . newToken() . '">' . $langs->trans('ToClone') . '</a>' . "\n";
			} else {
				print '<a class="butActionRefused classfortooltip" href="#" title="' . dol_escape_htmltag($langs->trans($permissiontoadd ? 'CanNotDoThis' : 'NotEnoughPermissions')) . '">' . $langs->trans('ToClone') . '</a>' . "\n";
			}

			// Archive / Unarchive : reversible, unlike the delete button next to it
			$isArchivable = ! array_key_exists($object->id, $trashList) && $object->id != $conf->global->DIGIRISKDOLIBARR_DIGIRISKELEMENT_TRASH && $object->fk_parent > 0;
			if ($object->status == $object::STATUS_ARCHIVED) {
				if ($permissiontoadd) {
					print '<a class="butAction" id="actionButtonUnarchive" href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '&action=unarchive&token=' . newToken() . '">' . $langs->trans('Unarchive') . '</a>' . "\n";
				} else {
					print '<a class="butActionRefused classfortooltip" href="#" title="' . dol_escape_htmltag($langs->trans('NotEnoughPermissions')) . '">' . $langs->trans('Unarchive') . '</a>' . "\n";
				}
			} elseif ($permissiontoadd && $isArchivable) {
				print '<a class="butAction" id="actionButtonArchive" href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '&action=archive&token=' . newToken() . '">' . $langs->trans('Archive') . '</a>' . "\n";
			} else {
				print '<a class="butActionRefused classfortooltip" href="#" title="' . dol_escape_htmltag($langs->trans('CanNotDoThis')) . '">' . $langs->trans('Archive') . '</a>' . "\n";
			}

			// The bin itself is never deleted, it is emptied
			if ($isTrash) {
				if ($permissiontodelete && $nbInTrash > 0) {
					print '<a class="butActionDelete" id="actionButtonEmptyTrash" href="' . $_SERVER['PHP_SELF'] . '?id=' . $object->id . '&action=empty_trash&token=' . newToken() . '">' . $langs->trans('EmptyTrash') . ' (' . $nbInTrash . ')</a>';
				} else {
					print '<a class="butActionRefused classfortooltip" href="#" title="' . dol_escape_htmltag($langs->trans($permissiontodelete ? 'TrashIsEmpty' : 'NotEnoughPermissions')) . '">' . $langs->trans('EmptyTrash') . '</a>';
				}
			} elseif ($permissiontodelete && ! array_key_exists($object->id, $trashList) && $object->id != $conf->global->DIGIRISKDOLIBARR_DIGIRISKELEMENT_TRASH) {
				print '<a class="butActionDelete" href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '&action=delete&token='.newToken().'">' . $langs->trans("Delete") . '</a>';
			} else {
				print '<a class="butActionRefused classfortooltip" href="#" title="' . $langs->trans("CanNotDoThis") . '">' . $langs->trans('Delete') . '</a>';
			}
		}
		print '</div>' . "\n";

		// Document Generation -- Génération des documents
		print '<div class="fichecenter digiriskelement-card-bottom"><div class="fichehalfleft elementDocument">';

		$objref    = dol_sanitizeFileName($object->ref);
		$dirFiles  = $document->element . '/' . $objref;
		$filedir   = $upload_dir . '/' . $dirFiles;
		$urlsource = $_SERVER["PHP_SELF"] . '?id=' . $id;

		if ($document->element == 'groupmentdocument') {
			$modulepart   = 'digiriskdolibarr:GroupmentDocument';
			$defaultmodel = $conf->global->DIGIRISKDOLIBARR_GROUPMENTDOCUMENT_DEFAULT_MODEL;
			$title        = $langs->trans('GroupmentDocument');
		} elseif ($document->element == 'workunitdocument') {
			$modulepart   = 'digiriskdolibarr:WorkUnitDocument';
			$defaultmodel = $conf->global->DIGIRISKDOLIBARR_WORKUNITDOCUMENT_DEFAULT_MODEL;
			$title        = $langs->trans('WorkUnitDocument');
		}

		if ($permissiontoadd || $permissiontoread) {
			$genallowed = 1;
		}

		print saturne_show_documents($modulepart, $dirFiles, $filedir, $urlsource, 1,1, '', 1, 0, 0, 0, 0, '', 0, '', empty($soc->default_lang) ? '' : $soc->default_lang, $object);


		print '</div><div class="fichehalfright">';

		$MAXEVENT = 10;

		$morehtmlright  = '<a href="' . dol_buildpath('/saturne/view/saturne_agenda.php', 1) . '?id=' . $object->id . '&module_name=' . $moduleName . '&object_type=' . $object->element . '">';
		$morehtmlright .= $langs->trans("SeeAll");
		$morehtmlright .= '</a>';

		// List of actions on element
		include_once DOL_DOCUMENT_ROOT . '/core/class/html.formactions.class.php';
		$formactions    = new FormActions($db);
		$somethingshown = $formactions->showactions($object, 'digiriskelement@digiriskdolibarr', (is_object($object->thirdparty) ? $object->thirdparty->id : 0), 1, '', $MAXEVENT, '', $morehtmlright);

		print '</div></div></div>';
	}
}

// End of page
llxFooter();
$db->close();
