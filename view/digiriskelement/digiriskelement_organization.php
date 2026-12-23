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
 *   	\file       view/digiriskelement/digiriskelement_organization.php
 *		\ingroup    digiriskdolibarr
 *		\brief      Page to organize arborescence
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
require_once DOL_DOCUMENT_ROOT . '/core/lib/images.lib.php';

require_once __DIR__ . '/../../class/digiriskelement.class.php';
require_once __DIR__ . '/../../class/riskanalysis/risk.class.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_function.lib.php';

global $conf, $db, $hookmanager, $langs, $user;

// Load translation files required by the page
saturne_load_langs(['other']);
// Get parameters
$id                  = GETPOSTINT('id');
$ref                 = GETPOST('ref', 'alpha');
$action              = GETPOST('action', 'aZ09');
$confirm             = GETPOST('confirm', 'alpha');
$cancel              = GETPOST('cancel', 'aZ09');
$contextpage         = GETPOST('contextpage', 'aZ') ? GETPOST('contextpage', 'aZ') : 'digiriskelementcard'; // To manage different context of search
$backtopage          = GETPOST('backtopage', 'alpha');
$backtopageforcancel = GETPOST('backtopageforcancel', 'alpha');

// Initialize technical objects
$object      = new DigiriskElement($db);
$extrafields = new ExtraFields($db);

$object->fetch($id);

// Fetch optionals attributes and labels
$extrafields->fetch_name_optionals_label($object->table_element);

$hookmanager->initHooks(array('digiriskelementcard', 'globalcard')); // Note that conf->hooks_modules contains array

//Security check
$permissiontoread = $user->hasRight('digiriskdolibarr', 'digiriskelement', 'read');
$permissiontoadd  = $user->hasRight('digiriskdolibarr', 'digiriskelement', 'write');

saturne_check_access($permissiontoread, $object);

/*
 * Actions
 */

// Process GP/UT organization actions (drag & drop save, rename, quick add, delete) before any HTML output
digirisk_organization_actions();

$parameters = array();
$reshook    = $hookmanager->executeHooks('doActions', $parameters, $object, $action); // Note that $action and $object may have been modified by some hooks
if ($reshook < 0) setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');

if (empty($reshook)) {
	$error = 0;

	$backurlforlist = dol_buildpath('/digiriskdolibarr/view/digiriskstandard/digiriskstandard_card.php?id=1', 1);

	// Review of the elements ticked in the tree, left unchanged: all of them or none (#6154)
	if ($action == 'review_elements' && $permissiontoadd) {
		$reviewedIds = array_unique(array_filter(GETPOST('toselect', 'array:int')));

		$db->begin();
		foreach ($reviewedIds as $reviewedId) {
			$reviewedElement = new DigiriskElement($db);
			if ($reviewedElement->fetch((int) $reviewedId) <= 0) {
				setEventMessages($langs->trans('ErrorRecordNotFound'), [], 'errors');
				$error++;
			} elseif ($reviewedElement->review($user) <= 0) {
				setEventMessages($reviewedElement->error, $reviewedElement->errors, 'errors');
				$error++;
			}
		}

		if (empty($reviewedIds)) {
			setEventMessages($langs->trans('NoElementToReview'), [], 'warnings');
		} elseif ($error == 0) {
			setEventMessages($langs->trans('ElementsReviewed', count($reviewedIds)), []);
		}
		if ($error > 0) {
			$db->rollback();
		} else {
			$db->commit();
		}

		header('Location: ' . digirisk_organization_return_url());
		exit;
	}

	if (empty($backtopage) || ($cancel && empty($id))) {
		if (empty($backtopage) || ($cancel && strpos($backtopage, '__ID__'))) {
			if (empty($object->id) && (($action != 'add' && $action != 'create') || $cancel)) $backtopage = $backurlforlist;
			else $backtopage                                                                              = dol_buildpath('/digiriskdolibarr/view/digiriskelement/digiriskelement_card.php', 1) . '?id=' . ($object->id > 0 ? $object->id : '__ID__');
		}
	}

}

/*
 * View
 */

$form        = new Form($db);
$formconfirm = '';

$parameters                        = array('formConfirm' => $formconfirm, 'object' => $object);
$reshook                           = $hookmanager->executeHooks('formConfirm', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
if (empty($reshook)) $formconfirm .= $hookmanager->resPrint;
elseif ($reshook > 0) $formconfirm = $hookmanager->resPrint;

$helpUrl  = 'FR:Module_Digirisk';
$title    = $langs->trans('DigiriskElementOrganization');

saturne_header(0, '', $title, $helpUrl);

?>
<div id="cardContent" value="">
<?php
// Archived elements are out of the organization tree, they are listed in the archive tab of their parent
$objects = $object->fetchAll('',  'ranks',  0,  0, array('customsql' => 'status > 0 AND t.status <> ' . DigiriskElement::STATUS_ARCHIVED . ' AND t.entity = ' . $conf->entity));
if (is_array($objects)) {
	$results = recurse_tree(0, 0, $objects);
} else {
	$results = array();
}

$risk = new Risk($db);
$riskInfos = $risk->loadRiskInfos([]);


if (!empty($results)) :
?>
    <div class="organization-page organization-tree">
        <div class="organization-header">
            <h3 class='title' id='title0'><?php echo getDolGlobalString('MAIN_INFO_SOCIETE_NOM') ?></h3>
            <span class="unsaved-indicator"><i class="fas fa-exclamation-circle"></i> <?php echo $langs->trans('UnsavedChanges') ?></span>
            <?php if ($permissiontoadd) : ?>
            <div class="element-review-bar">
                <label><input type="checkbox" class="element-review-check-all"> <?php echo $langs->trans('SelectAll'); ?></label>
                <button type="button" class="butAction element-review-open" disabled><?php echo $langs->trans('ReviewElement'); ?> (<span class="element-review-count">0</span>)</button>
            </div>
            <?php endif; ?>
        </div>

        <div class='container'>
            <input type="hidden" name="token" value="<?php echo newToken() ?>">
            <ul class='space space-0 first-space ui-sortable' id='space0' value="0">
                <?php display_recurse_tree_organization($results, 1, $riskInfos) ?>
            </ul>
        </div>
    </div>
<?php
// Shared organization dialogs + JS config
require __DIR__ . '/../../core/tpl/digiriskelement/digiriskelement_organization_tree.tpl.php';
if ($permissiontoadd) : ?>
<!-- The boxes ticked in the tree belong to this form (attribute form) -->
<dialog id="element-review-dialog">
    <form method="POST" id="element-review-form" action="<?php echo dol_escape_htmltag(digirisk_organization_return_url()); ?>">
        <input type="hidden" name="token" value="<?php echo newToken(); ?>">
        <input type="hidden" name="action" value="review_elements">
        <h3 class="modal-title"><?php echo $langs->trans('ReviewElement'); ?></h3>
        <p><?php echo $langs->trans('ConfirmReviewElements'); ?></p>
        <p><strong><?php echo $langs->trans('NbElementsToReview'); ?> : <span class="element-review-count">0</span></strong></p>
        <div class="modal-actions">
            <button type="submit" class="button"><?php echo $langs->trans('Confirm'); ?></button>
            <button type="button" class="button element-review-cancel"><?php echo $langs->trans('Cancel'); ?></button>
        </div>
    </form>
</dialog>
<?php endif;
print '<hr>';

else :
		print '<div class="wpeo-notice notice-warning notice-red">';
		print '<div class="notice-content">';
		print '<a href="' . dol_buildpath('/digiriskdolibarr/view/digiriskstandard/digiriskstandard_card.php?id=' . $conf->global->DIGIRISKDOLIBARR_ACTIVE_STANDARD, 2) . '">' . '<b><div class="notice-subtitle">'.$langs->trans("YouDontHaveOrganization") . '</b></a>';
		print '</div>';
		print '</div>';
		print '</div>';
?>
<?php
endif;

// End of page
llxFooter();
$db->close();
