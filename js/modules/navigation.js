
/**
 * Initialise l'objet "navigation" ainsi que la méthode "init" obligatoire pour la bibliothèque DigiriskDolibarr.
 *
 * @since   1.0.0
 * @version 1.0.0
 */

window.digiriskdolibarr.navigation = {};

/**
 * La méthode appelée automatiquement par la bibliothèque DigiriskDolibarr.
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.navigation.init = function() {
	window.digiriskdolibarr.navigation.event();
	window.digiriskdolibarr.navigation.syncChevrons();
	window.digiriskdolibarr.navigation.saveOpenIds();
	window.digiriskdolibarr.navigation.restoreBranches();
};

/**
 * Remet chaque chevron d'accord avec l'état de son groupement (#5971).
 *
 * La page rend déjà dépliés, chevron ouvert, les groupements laissés ouverts ; saturneElement.js les re-déplie au
 * chargement en basculant leur chevron (toggleClass), qui se refermerait. Les deux tournent au chargement du
 * document, l'un après l'autre : le chevron est corrigé avant d'être affiché.
 *
 * @since   24.0.0
 * @version 24.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.navigation.syncChevrons = function() {
	$('.organization-tree .unit > .unit-container > .toggle-unit > .toggle-icon').each(function() {
		let toggled = $(this).closest('.unit').hasClass('toggled');
		$(this).toggleClass('fa-chevron-down', toggled).toggleClass('fa-chevron-right', !toggled);
	});
};

/**
 * Recopie les groupements laissés dépliés dans un cookie, pour que la page suivante les rende dépliés au lieu de
 * les charger en AJAX une fois toute la page lue (#5971).
 *
 * Le cookie ne vaut que pour les pages du module (chemin donné par la page) et s'arrête vers 3 Ko : ce qui
 * dépasse arrive encore par restoreBranches().
 *
 * @since   24.0.0
 * @version 24.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.navigation.saveOpenIds = function() {
	let path = $('.organization-tree').data('cookie-path');
	if (!path) {
		return;
	}

	let value = '';
	window.digiriskdolibarr.navigation.getOpenIds().forEach(function(id) {
		if (/^\d+$/.test(id) && value.length + id.length < 3000) {
			value += (value ? '-' : '') + id;
		}
	});
	document.cookie = 'DOLUSERCOOKIE_digirisk_tree_open=' + value + '; path=' + path + '; max-age=31536000; SameSite=Lax' + (window.location.protocol === 'https:' ? '; Secure' : '');
};

/**
 * Après un dépliage ou un repliage, recopie l'état une fois que les autres gestionnaires du clic l'ont enregistré
 * (#5971).
 *
 * @since   24.0.0
 * @version 24.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.navigation.saveOpenIdsAfterToggle = function() {
	setTimeout(window.digiriskdolibarr.navigation.saveOpenIds, 0);
};

/**
 * Ids des groupements laissés dépliés : ceux de « menu » (cette page) et de « saturneElementLeftMenu » (chevrons,
 * saturneElement.js).
 *
 * @since   24.0.0
 * @version 24.0.0
 *
 * @return {Set<string>} Ids des groupements dépliés.
 */
window.digiriskdolibarr.navigation.getOpenIds = function() {
	let openIds = new Set();
	['menu', 'saturneElementLeftMenu'].forEach(function(key) {
		try {
			JSON.parse(localStorage.getItem(key) || '[]').forEach(function(id) {
				if (id) {
					openIds.add(String(id));
				}
			});
		} catch (e) {
			// Valeur illisible : la branche reste repliée
		}
	});
	return openIds;
};

/**
 * Charge les branches que la page n'a pas rendues (#5063).
 *
 * La page ne rend que le premier niveau et le chemin de son élément : un groupement replié arrive avec une liste
 * d'enfants vide marquée data-lazy. Une seule requête rend les enfants de plusieurs groupements, et, à l'intérieur,
 * déplie ceux de openIds (« all » : tous). Les listes reçues retrouvent le glisser-déposer.
 *
 * @since   24.0.0
 * @version 24.0.0
 *
 * @param  {Array<string>}             parentIds Groupements dont charger les enfants.
 * @param  {Set<string>|string}        openIds   Groupements à déplier à l'intérieur, ou « all ».
 * @return {jQuery.Promise}                      Résolue une fois les branches insérées.
 */
window.digiriskdolibarr.navigation.loadBranches = function(parentIds, openIds) {
	if (!parentIds.length) {
		return $.Deferred().resolve().promise();
	}

	let all       = (openIds === 'all');
	let url       = document.URL.split('#')[0];
	let separator = window.saturne.toolbox.getQuerySeparator(url);
	let $lists    = $(parentIds.map(function(id) { return '#space' + id; }).join(','));
	$lists.attr('data-loading', '1');

	return $.ajax({
		url:      url + separator + 'action=loadTreeBranches&token=' + window.saturne.toolbox.getToken(),
		data:     {parent_ids: parentIds.join(','), open_ids: all ? 'all' : Array.from(openIds).join(',')},
		dataType: 'json'
	}).done(function(branches) {
		$.each(branches || {}, function(parentId, html) {
			let $list = $('#space' + parentId);
			if (!$list.is('[data-lazy]')) {
				return;
			}
			$list.html(html).removeAttr('data-lazy');
			// Les branches rendues dépliées par le serveur reprennent leur chevron ouvert
			$list.find('.unit').each(function() {
				let id = String($(this).data('object-id'));
				if ((all || openIds.has(id)) && $(this).find('> .sub-list > .unit').length) {
					$(this).addClass('toggled');
					$('#menu' + id).removeClass('fa-chevron-right').addClass('fa-chevron-down');
				}
			});
		});
		if (window.digiriskdolibarr.organization) {
			window.digiriskdolibarr.organization.initSortable();
		}
	}).always(function() {
		$lists.removeAttr('data-loading');
	});
};

/**
 * Au chargement, complète les branches laissées dépliées que la page n'a pas rendues (#5063).
 *
 * @since   24.0.0
 * @version 24.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.navigation.restoreBranches = function() {
	let openIds   = window.digiriskdolibarr.navigation.getOpenIds();
	let parentIds = [];
	$('.organization-tree .unit > ul.space[data-lazy]').each(function() {
		let id = String($(this).closest('.unit').data('object-id'));
		if (openIds.has(id) || $(this).closest('.unit').hasClass('toggled')) {
			parentIds.push(id);
		}
	});
	window.digiriskdolibarr.navigation.loadBranches(parentIds, openIds);
};

/**
 * Au dépliage d'un groupement que la page n'a pas rendu, charge ses enfants (#5063). Le chevron lui-même est basculé
 * par saturneElement.js.
 *
 * @since   24.0.0
 * @version 24.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.navigation.loadOnToggle = function() {
	let $list = $(this).closest('.unit').find('> ul.space[data-lazy]');
	if ($list.length && !$list.is('[data-loading]')) {
		let id = String($(this).closest('.unit').data('object-id'));
		window.digiriskdolibarr.navigation.loadBranches([id], window.digiriskdolibarr.navigation.getOpenIds());
	}
};

/**
 * La méthode contenant tous les événements pour la navigation.
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.navigation.event = function() {
	// Main Menu Digirisk Society
	$( document ).on( 'click', '.digirisk-wrap .navigation-container .toolbar div', window.digiriskdolibarr.navigation.toggleAll );
	$( document ).on( 'click', '#slider', window.digiriskdolibarr.navigation.setUnitActive );
	$( document ).on( 'click', '.side-nav-responsive', window.digiriskdolibarr.navigation.toggleMobileNav );
	$( document ).on( 'click', '.organization-tree .toggle-unit', window.digiriskdolibarr.navigation.loadOnToggle );
	$( document ).on( 'click', '.organization-tree .toggle-unit', window.digiriskdolibarr.navigation.saveOpenIdsAfterToggle );
};

/**
 * Déplies ou replies tous les éléments enfants
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {MouseEvent} event Les attributs lors du clic
 * @return {void}
 */
window.digiriskdolibarr.navigation.toggleAll = function( event ) {
	event.preventDefault();

	if ( $( this ).hasClass( 'toggle-plus' ) ) {
		// Les branches que la page n'a pas rendues arrivent d'abord, entièrement dépliées (#5063)
		let lazyIds = $( '.digirisk-wrap .navigation-container .workunit-list .unit > ul.space[data-lazy]' ).map(function() {
			return String($( this ).closest( '.unit' ).data( 'object-id' ));
		}).get();
		window.digiriskdolibarr.navigation.loadBranches(lazyIds, 'all').always(function() {
			$( '.digirisk-wrap .navigation-container .workunit-list .unit .toggle-icon').removeClass( 'fa-chevron-right').addClass( 'fa-chevron-down' );
			$( '.digirisk-wrap .navigation-container .workunit-list .unit' ).addClass( 'toggled' );

			// Toutes les branches sont là : chaque groupement qui a des enfants est retenu déplié (#5975)
			let openIds = $( '.digirisk-wrap .navigation-container .workunit-list .unit > .unit-container > .toggle-unit' ).map(function() {
				return String($( this ).closest( '.unit' ).data( 'object-id' ));
			}).get();
			window.digiriskdolibarr.navigation.storeOpenIds(openIds);
		});
	}

	if ( $( this ).hasClass( 'toggle-minus' ) ) {
		$( '.digirisk-wrap .navigation-container .workunit-list .unit.toggled' ).removeClass( 'toggled' );
		$( '.digirisk-wrap .navigation-container .workunit-list .unit .toggle-icon').addClass( 'fa-chevron-right').removeClass( 'fa-chevron-down' );

		window.digiriskdolibarr.navigation.storeOpenIds([]);
	}
};

/**
 * Retient les groupements dépliés par « Tout déplier » ou « Tout replier » (#5975).
 *
 * Ils vont dans la clé des chevrons, saturneElementLeftMenu (saturneElement.js) : un repli au chevron qui suit s'y
 * retire. L'ancienne clé « menu » est retirée : ce qu'elle garde, aucun chevron ne peut le replier. Le cookie suit.
 *
 * @since   24.0.0
 * @version 24.0.0
 *
 * @param  {Array<string>} openIds Groupements dépliés.
 * @return {void}
 */
window.digiriskdolibarr.navigation.storeOpenIds = function(openIds) {
	try {
		localStorage.setItem('saturneElementLeftMenu', JSON.stringify(openIds));
		localStorage.removeItem('menu');
	} catch (e) {
		// Stockage refusé (navigation privée, quota) : l'état reste celui de la page
	}
	window.digiriskdolibarr.navigation.saveOpenIds();
};

/**
 * Ajout la classe 'active' à l'élément.
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {MouseEvent} event Les attributs lors du clic.
 * @return {void}
 */
window.digiriskdolibarr.navigation.setUnitActive = function( event ) {

	$( '.digirisk-wrap .navigation-container .unit.active' ).removeClass( 'active' );
	let id = $(this).attr('value');

	$( this ).closest( '.unit' ).addClass( 'active' );
	$( this ).closest( '.unit' ).attr( 'value', id );

};

/**
 * Toggle la classe "active" sur le menu des GP/UT en mobile.
 *
 * @since   1.1.0
 * @version 1.1.0
 */
window.digiriskdolibarr.navigation.toggleMobileNav = function( event ) {
	$( this ).closest( '.side-nav' ).find( '#id-left' ).toggleClass( 'active' );
}
