/* Copyright (C) 2021-2024 EVARISK <technique@evarisk.com>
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
 * Initialise l'objet "organization" ainsi que la méthode "init" obligatoire pour la bibliothèque DigiriskDolibarr.
 *
 * Gère l'arborescence GP/UT : réorganisation par glisser-déposer (auto-sauvegarde),
 * ajout rapide et suppression via dialogs natifs.
 * Utilisé à la fois par le panneau de navigation de gauche et par la page d'organisation autonome.
 * Le renommage inline du libellé passe par le mécanisme générique Saturne (contentEditable.js
 * + core/ajax/saturne_update_field.php) : aucun code spécifique ici.
 *
 * @since   9.0.0
 * @version 9.0.0
 */

window.digiriskdolibarr.organization = {};

/**
 * La méthode appelée automatiquement par la bibliothèque DigiriskDolibarr.
 *
 * @since   9.0.0
 * @version 9.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.organization.init = function() {
	window.digiriskdolibarr.organization.event();
	window.digiriskdolibarr.organization.initSortable();
};

/**
 * La méthode contenant tous les événements pour l'organisation.
 *
 * @since   9.0.0
 * @version 9.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.organization.event = function() {
	$(document).on('click', '.organization-tree .chevron', window.digiriskdolibarr.organization.toggleChildren);
	$(document).on('click', '.organization-tree .quick-add-btn', window.digiriskdolibarr.organization.openQuickAdd);
	$(document).on('click', '.quick-add-cancel', window.digiriskdolibarr.organization.closeQuickAdd);
	$(document).on('click', '.organization-tree .delete-element-btn', window.digiriskdolibarr.organization.openDelete);
	$(document).on('click', '#confirm-delete-yes', window.digiriskdolibarr.organization.confirmDelete);
	$(document).on('click', '.confirm-delete-cancel', window.digiriskdolibarr.organization.closeDelete);
	$(document).on('click', '.organization-tree .ref-badge', window.digiriskdolibarr.organization.navigateToElement);
	$(document).on('change', '.element-review-check, .element-review-check-all', window.digiriskdolibarr.organization.selectToReview);
	$(document).on('click', '.element-review-open', window.digiriskdolibarr.organization.openReview);
	$(document).on('click', '.element-review-cancel', window.digiriskdolibarr.organization.closeReview);
	$(document).on('submit', '#quick-add-dialog form, #element-review-form, form.digiriskelement-create-form', window.digiriskdolibarr.organization.preventDoubleSubmit);
	// A page restored from the back-forward cache keeps the flag of its last submission
	$(window).on('pageshow', function(event) {
		if (event.originalEvent && event.originalEvent.persisted) {
			$('#quick-add-dialog form, #element-review-form, form.digiriskelement-create-form').removeData('submitting');
		}
	});
};

/**
 * Ignore le second envoi d'un formulaire de création de GP/UT tant que le premier est en cours.
 *
 * Un double toucher sur tablette envoyait deux fois le formulaire, et créait deux GP/UT identiques (#2626).
 * Le bouton n'est pas désactivé : son nom ferait défaut aux données envoyées.
 *
 * @since   24.0.0
 * @version 24.0.0
 *
 * @param  {SubmitEvent} event L'envoi du formulaire.
 * @return {boolean|void}      false pour un second envoi.
 */
window.digiriskdolibarr.organization.preventDoubleSubmit = function(event) {
	let $form = $(this);
	if ($form.data('submitting')) {
		event.preventDefault();
		return false;
	}
	$form.data('submitting', true);
	// Un autre script peut encore annuler cet envoi : le formulaire doit alors rester utilisable
	setTimeout(function() {
		if (event.isDefaultPrevented()) {
			$form.removeData('submitting');
		}
	}, 0);
};

/**
 * Récupère les libellés traduits déposés dans l'élément de configuration par le TPL.
 *
 * @since   9.0.0
 * @version 9.0.0
 *
 * @return {Object} Les traductions disponibles côté JS.
 */
window.digiriskdolibarr.organization.getConfig = function() {
	let $config = $('#digirisk-organization-config');
	return {
		saving:       $config.data('saving'),
		saved:        $config.data('saved'),
		errorSaving:  $config.data('error-saving'),
		newGroupment: $config.data('new-groupment'),
		newWorkunit:  $config.data('new-workunit')
	};
};

/**
 * Active le glisser-déposer (jQuery UI sortable) sur les listes d'éléments avec auto-sauvegarde.
 *
 * @since   9.0.0
 * @version 9.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.organization.initSortable = function() {
	let $spaces = $('.organization-tree .space');
	if (!$spaces.length || typeof $spaces.sortable !== 'function') {
		return;
	}

	// "stop" fires once on the origin list per drag, capturing both sibling reordering and re-parenting
	// No disableSelection(): it would cancel selectstart/mousedown inside the rows and block the caret
	// in the contenteditable labels. Dragging is handle-only, and jQuery UI already prevents the default
	// selection once a drag starts.
	$spaces.sortable({
		connectWith: '.organization-tree .space:not(.workunit)',
		tolerance:   'intersect',
		handle:      '.drag-handle',
		stop:        window.digiriskdolibarr.organization.onDrop
	});
};

/**
 * Callback lors d'un dépôt : met à jour les chevrons puis déclenche l'auto-sauvegarde.
 *
 * @since   9.0.0
 * @version 24.0.0
 *
 * @param  {Event}  event L'événement "stop" du glisser-déposer.
 * @param  {Object} ui    L'élément déplacé, dans ui.item.
 * @return {void}
 */
window.digiriskdolibarr.organization.onDrop = function(event, ui) {
	window.digiriskdolibarr.organization.updateChevrons();
	window.digiriskdolibarr.organization.saveOrganization(ui.item.attr('data-route-id') || ui.item.attr('id'));
};

/**
 * Met à jour dynamiquement les chevrons des groupements après un glisser-déposer.
 *
 * @since   9.0.0
 * @version 9.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.organization.updateChevrons = function() {
	$('.organization-tree .groupment').each(function() {
		let $row        = $(this);
		let $chevronDiv = $row.find('.chevron');
		let $space      = $row.siblings('.space').first();
		if (!$space.length) {
			$space = $row.closest('li.route').find('> ul.space');
		}
		// Branche que la page n'a pas rendue (#5063) : ses enfants ne sont pas dans la page, son chevron reste tel quel
		if ($space.is('[data-lazy]')) {
			return;
		}
		let hasChildren = $space.children('li.route').length > 0;
		let $icon       = $chevronDiv.find('i');

		if (hasChildren) {
			$icon.removeClass('chevron-empty fa-chevron-right').addClass('fa-chevron-down toggle-children');
			$icon.css('pointer-events', '');
		} else {
			$icon.removeClass('toggle-children fa-chevron-down').addClass('fa-chevron-right chevron-empty');
			$icon.css('pointer-events', 'none');
		}
	});
};

/**
 * Sauvegarde l'organisation (ordre et parents) des GP/UT via une requête AJAX.
 *
 * @since   9.0.0
 * @version 24.0.0
 *
 * @param  {string} movedId L'identifiant de l'élément déplacé, pour l'événement de l'agenda.
 * @return {void}
 */
window.digiriskdolibarr.organization.saveOrganization = function(movedId) {
	let config      = window.digiriskdolibarr.organization.getConfig();
	let token       = window.saturne.toolbox.getToken();
	// Sans separateur, une page ouverte sans query string donne un chemin et non une requete :
	// le deplacement n'etait jamais enregistre
	let separator   = window.saturne.toolbox.getQuerySeparator(document.URL);
	let idArray     = [];
	let parentArray = [];

	$('.organization-tree .route').each(function() {
		idArray.push($(this).attr('data-route-id') || $(this).attr('id'));
		parentArray.push($(this).parent('ul').attr('id').split(/space/)[1]);
	});

	let $indicator = $('.unsaved-indicator');
	if ($indicator.length) {
		$indicator.addClass('visible').removeClass('saved');
		$indicator.html('<i class="fas fa-spinner fa-spin"></i> ' + config.saving);
	}

	$.ajax({
		url: document.URL + separator + 'action=saveOrganization&ids=' + idArray.toString() + '&parent_ids=' + parentArray + '&moved_id=' + movedId + '&token=' + token,
		success: function() {
			if ($indicator.length) {
				$indicator.addClass('saved');
				$indicator.html('<i class="fas fa-check-circle"></i> ' + config.saved);
				setTimeout(function() {
					$indicator.removeClass('visible saved');
				}, 2000);
			}
		},
		error: function() {
			if ($indicator.length) {
				$indicator.html('<i class="fas fa-exclamation-triangle"></i> ' + config.errorSaving);
				setTimeout(function() {
					$indicator.removeClass('visible');
				}, 4000);
			}
		}
	});
};

/**
 * Déplie ou replie les enfants d'un groupement (page d'organisation autonome).
 *
 * @since   9.0.0
 * @version 9.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.organization.toggleChildren = function() {
	// The click is caught on the whole chevron column, wider and taller than the arrow itself
	let $icon = $(this).find('.toggle-children');
	if (!$icon.length) {
		return;
	}

	let $children = $icon.closest('.row-container').siblings('.space');

	$children.slideToggle(200, function() {
		if ($children.is(':visible')) {
			$icon.removeClass('fa-chevron-right').addClass('fa-chevron-down');
		} else {
			$icon.removeClass('fa-chevron-down').addClass('fa-chevron-right');
		}
	});
};

/**
 * Ouvre le dialog d'ajout rapide d'un GP/UT.
 *
 * @since   9.0.0
 * @version 9.0.0
 *
 * @param  {MouseEvent} event Les attributs lors du clic.
 * @return {void}
 */
window.digiriskdolibarr.organization.openQuickAdd = function(event) {
	event.preventDefault();
	event.stopPropagation();
	let $btn   = $(this);
	let config = window.digiriskdolibarr.organization.getConfig();
	let dialog = document.getElementById('quick-add-dialog');

	$('#quick-add-type-input').val($btn.data('type'));
	$('#quick-add-fk-parent-input').val($btn.data('parent-id'));
	$('#quick-add-parent-info').text($btn.data('parent-ref') + ' - ' + $btn.data('parent-label'));
	$('#quick-add-dialog-title').text($btn.data('type') === 'groupment' ? config.newGroupment : config.newWorkunit);
	$('#quick-add-label-input').val('');
	$('#quick-add-description-input').val('');
	$('#quick-add-selector-input').prop('checked', true);
	$('#quick-add-dialog form').removeData('submitting');

	if (dialog && typeof dialog.showModal === 'function') {
		dialog.showModal();
		setTimeout(function() { $('#quick-add-label-input').focus(); }, 50);
	}
};

/**
 * Ferme le dialog d'ajout rapide.
 *
 * @since   9.0.0
 * @version 9.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.organization.closeQuickAdd = function() {
	let dialog = document.getElementById('quick-add-dialog');
	if (dialog && typeof dialog.close === 'function') {
		dialog.close();
	}
};

/**
 * Ouvre le dialog de confirmation de suppression d'un élément.
 *
 * @since   9.0.0
 * @version 9.0.0
 *
 * @param  {MouseEvent} event Les attributs lors du clic.
 * @return {void}
 */
window.digiriskdolibarr.organization.openDelete = function(event) {
	event.preventDefault();
	event.stopPropagation();
	let $btn   = $(this);
	let dialog = document.getElementById('confirm-delete-dialog');

	$('#confirm-delete-ref').text($btn.data('ref'));
	$('#confirm-delete-yes').data('id', $btn.data('id'));

	if (dialog && typeof dialog.showModal === 'function') {
		dialog.showModal();
	}
};

/**
 * Confirme la suppression et redirige vers l'action deleteElement.
 *
 * La page garde ses paramètres (id, module_name, object_type d'un onglet servi par Saturne) : sans eux,
 * l'onglet ne savait plus quel objet charger et s'arrêtait avant la suppression (Digirisk#5957).
 *
 * @since   9.0.0
 * @version 23.12.0
 *
 * @return {void}
 */
window.digiriskdolibarr.organization.confirmDelete = function() {
	let $btn = $(this);
	let url  = new URL(window.location.href);

	url.hash = '';
	url.searchParams.set('action', 'deleteElement');
	url.searchParams.set('deleteid', $btn.data('id'));
	url.searchParams.set('token', $btn.data('token'));
	url.searchParams.set('mainmenu', $btn.data('mainmenu') || '');
	url.searchParams.set('leftmenu', $btn.data('leftmenu') || '');

	window.location.href = url.toString();
};

/**
 * Ferme le dialog de confirmation de suppression.
 *
 * @since   9.0.0
 * @version 9.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.organization.closeDelete = function() {
	let dialog = document.getElementById('confirm-delete-dialog');
	if (dialog && typeof dialog.close === 'function') {
		dialog.close();
	}
};

/**
 * Coche les GP/UT dont la revue est à valider : cocher un groupement coche tout ce qu'il contient (#6154).
 *
 * @since   23.15.0
 * @version 23.15.0
 *
 * @return {void}
 */
window.digiriskdolibarr.organization.selectToReview = function() {
	let $boxes = $('.organization-tree .element-review-check');
	let $scope = $(this).is('.element-review-check-all') ? $boxes : $(this).closest('li.route').find('> .space .element-review-check');

	$scope.prop('checked', $(this).prop('checked'));

	let nbChecked = $boxes.filter(':checked').length;
	$('.element-review-check-all').prop('checked', nbChecked > 0 && nbChecked === $boxes.length);
	$('.element-review-count').text(nbChecked);
	$('.element-review-open').prop('disabled', nbChecked === 0);
};

/**
 * Ouvre le dialog de confirmation de la revue des GP/UT cochés.
 *
 * @since   23.15.0
 * @version 23.15.0
 *
 * @return {void}
 */
window.digiriskdolibarr.organization.openReview = function() {
	let dialog = document.getElementById('element-review-dialog');
	if (dialog && typeof dialog.showModal === 'function') {
		dialog.showModal();
	}
};

/**
 * Ferme le dialog de confirmation de la revue.
 *
 * @since   23.15.0
 * @version 23.15.0
 *
 * @return {void}
 */
window.digiriskdolibarr.organization.closeReview = function() {
	let dialog = document.getElementById('element-review-dialog');
	if (dialog && typeof dialog.close === 'function') {
		dialog.close();
	}
};

/**
 * Navigation : un clic sur le badge de référence (ex. GP1) ouvre la page de l'élément.
 * Restreint au seul badge — et non à toute la ligne — pour ne pas entrer en conflit
 * avec l'édition du libellé au clic sur la carte.
 *
 * @since   9.0.0
 * @version 9.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.organization.navigateToElement = function() {
	let href = $(this).find('a').attr('href');
	if (href) {
		window.location.href = href;
	}
};
