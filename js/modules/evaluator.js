
/**
 * Initialise l'objet "évaluateur" ainsi que la méthode "init" obligatoire pour la bibliothèque DigiriskDolibarr.
 *
 * @since   1.0.0
 * @version 1.0.0
 */
window.digiriskdolibarr.evaluator = {};

/**
 * La méthode appelée automatiquement par la bibliothèque DigiriskDolibarr.
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.evaluator.init = function() {
	window.digiriskdolibarr.evaluator.event();
};

/**
 * La méthode contenant tous les événements pour l'évaluateur.
 *
 * @since   1.0.0
 * @version 9.6.0
 *
 * @return {void}
 */
window.digiriskdolibarr.evaluator.event = function() {
	$( document ).on( 'click', '.evaluator-create', window.digiriskdolibarr.evaluator.createEvaluator );
	$( document ).on( 'change', '#fk_user_employer', window.digiriskdolibarr.evaluator.selectUser );

	$( document ).on( 'click', '.evaluator-referent', window.digiriskdolibarr.evaluator.toggleReferent );

	$( document ).on( 'click', '#openCreateUser', window.digiriskdolibarr.evaluator.openCreateUser );
	$( document ).on( 'click', '.user-create .wpeo-button', window.digiriskdolibarr.evaluator.createUser );
};

/**
 * Clique sur une des user de la liste.
 *
 * @since   1.0.0
 * @version 9.6.0
 *
 * @param  {ClickEvent} event L'état du clic.
 * @return {void}
 */
window.digiriskdolibarr.evaluator.selectUser = function( event ) {
	let token = window.saturne.toolbox.getToken()

	var elementParent = $(this).closest('.modal-container')
	let userID = elementParent.find('#fk_user_employer').val()

	// La fiche accident a aussi un select #fk_user_employer (employeur) : hors de la modale évaluateur,
	// la requête écraserait l'action de la page par action=getEvaluatorJob, que seule la page des évaluateurs traite.
	if (!elementParent.find('input[name="evaluatorJob"]').length) {
		return;
	}

	window.saturne.loader.display(elementParent.find('input[name="evaluatorJob"]'));

	$.ajax({
		url:  document.URL + '&action=getEvaluatorJob&token='+token,
		type: "POST",
		processData: false,
		data: JSON.stringify({
			userID: userID
		}),
    contentType: 'application/json',
		success: function ( resp ) {
			elementParent.find('input[name="evaluatorJob"]').val($(resp).find('input[name="evaluatorJob"]').val())
			elementParent.find('input[name="evaluatorJob"]').removeClass('wpeo-loader')
		},
		error: function ( resp ) {
		}
	});

	// Rend le bouton "active".
	window.digiriskdolibarr.evaluator.haveDataInInput(elementParent);
}

/**
 * Check value on evaluatorUser.
 *
 * @since   9.6.0
 * @version 9.6.0
 *
 * @param  elementParent --- Parent element
 * @return {void}
 */
window.digiriskdolibarr.evaluator.haveDataInInput = function( elementParent ) {
	var element = elementParent.parent().parent();

	if (element.hasClass('evaluator-add-modal')) {
		var evaluator_user = element.find('#fk_user_employer');
		if ( evaluator_user.val() > 0 ) {
			element.find('.button-disable').removeClass('button-disable');
		} else {
			element.find('.evaluator-create').addClass('button-disable');
		}
	}
};

/**
 * Action create evaluator.
 *
 * @since   1.0.0
 * @version 23.1.0
 *
 * @return {void}
 */
window.digiriskdolibarr.evaluator.createEvaluator = function ( event ) {
	let token = window.saturne.toolbox.getToken()

	let elementEvaluator = $(this).closest('.fichecenter').find('.evaluator-content');

	// L'id est lu directement sur le select : le retrouver à partir du libellé affiché échoue dès que
	// celui-ci contient une apostrophe (sélecteur invalide) ou est contenu dans le libellé d'un autre utilisateur.
	var userID = elementEvaluator.find('#fk_user_employer').val();

	var date     = elementEvaluator.find('#EvaluatorDate').val();
	var duration = elementEvaluator.find('.evaluator-duration .duration').val();
	var job      = elementEvaluator.find('.evaluatorJob').val();

	// Filet de sécurité : le bouton est déjà désactivé tant qu'aucun utilisateur n'est choisi
	if (!(userID > 0)) {
		return;
	}

	let elementParent = $(this).closest('.fichecenter').find('.div-table-responsive');

	window.saturne.loader.display(elementParent);

	$.ajax({
		url: document.URL + '&action=add&token='+token,
		type: "POST",
		data: JSON.stringify({
			evaluatorID: userID,
			date: date,
			duration: duration,
			job: job
		}),
		processData: false,
    contentType: 'application/json',
		success: function ( resp ) {
			$('.fichecenter').html($(resp).find('#searchFormEvaluator'))

			let actionContainerSuccess = $('.messageSuccessEvaluatorCreate');

			actionContainerSuccess.find($(resp).find('.evaluator-create-success-notice'))
			actionContainerSuccess.removeClass('hidden');
		},
		error: function ( resp ) {
			let actionContainerError = $('.messageErrorEvaluatorCreate');

			actionContainerError.find($(resp).find('.evaluator-create-error-notice'))
			actionContainerError.removeClass('hidden');
		}
	});

};

/**
 * Désigne l'évaluateur comme référent du GP/UT, ou lui retire ce rôle (#4353).
 *
 * @since   23.15.0
 * @version 23.15.0
 *
 * @return {void}
 */
window.digiriskdolibarr.evaluator.toggleReferent = function() {
	const $star      = $(this);
	const isReferent = $star.attr('aria-pressed') !== 'true';

	$star.prop('disabled', true);

	$.ajax({
		url: document.URL.split('#')[0] + '&action=setReferent&token=' + window.saturne.toolbox.getToken(),
		type: 'POST',
		data: JSON.stringify({
			evaluatorID: $star.data('evaluator-id'),
			isReferent: isReferent
		}),
		processData: false,
		contentType: 'application/json',
		dataType: 'json',
		success: function( resp ) {
			if (!resp.success) {
				$.jnotify(resp.message, 'error', true);
				return;
			}
			$star.attr('aria-pressed', isReferent ? 'true' : 'false');
			$star.find('i').toggleClass('fas', isReferent).toggleClass('far', !isReferent);
		},
		error: function( xhr ) {
			$.jnotify(xhr.status + ' ' + xhr.statusText, 'error', true);
		},
		complete: function() {
			$star.prop('disabled', false);
		}
	});
};

/**
 * Action open create user.
 * @since   21.0.0
 * @version 21.0.0
 *
 * @param  {ClickEvent} event L'état du clic.
 * @return {void}
 */
window.digiriskdolibarr.evaluator.openCreateUser = function( event ) {
	event.preventDefault();
	event.stopPropagation();

	let $box = $(document).find('.user-create');

	$box.fadeIn();

	$box.find('input:not([type="hidden"])').first().focus();
}

/**
 * Action create user.
 *  @since   21.0.0
 *  @version 24.0.0
 *  @param  {ClickEvent} event L'état du clic.
 *  @return {void}
 * */
window.digiriskdolibarr.evaluator.createUser = function( event ) {
	let $this  = $(this);
	let values = {};

	$this.closest('.user-create').find('input, select').each(function() {
		let name = $(this).attr('name');
		if (name) {
			values[name] = $(this).val();
		}
	});

	let token = window.saturne.toolbox.getToken()
	$.ajax({
		url: document.URL + '&action=create_user&token='+token,
		type: "POST",
		data: JSON.stringify(values),
		contentType: "application/json",
		success: function (resp) {
			$.jnotify($(resp).find('#actionMessage').val(), {
				type: $(resp).find('#actionNewUserId').val() > 0 ? 'success' : 'error',
				sticky: false,
				position: 'top-right',
			})
			if ($(resp).find('#actionNewUserId').val() <= 0) {
				return;
			}
			let newOption = new Option(values.lastname + ' ' + values.firstname + (values.job ? ' - ' + values.job : ''), $(resp).find('#actionNewUserId').val(), true, true);
			let $select = $('#fk_user_employer');

			$select.append(newOption);
			$select.trigger('change');

			$this.closest('.user-create').fadeOut();
		},
	});
}