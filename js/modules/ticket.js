/* Copyright (C) 2023-2024 EVARISK <technique@evarisk.com>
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
 *
 * Library javascript to enable Browser notifications
 */

/**
 * \file    js/modules/ticket.js
 * \ingroup digiriskdolibarr
 * \brief   JavaScript ticket file for module DigiriskDolibarr
 */

'use strict';

/**
 * Init ticket JS
 *
 * @memberof DigiriskDolibarr_Ticket
 *
 * @since   1.1.0
 * @version 1.1.0
 *
 * @type {Object}
 */
window.digiriskdolibarr.ticket = {};

/**
 * Ticket init
 *
 * @memberof DigiriskDolibarr_Ticket
 *
 * @since   1.1.0
 * @version 1.1.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticket.init = function() {
  window.digiriskdolibarr.ticket.event();
};

/**
 * Registers all event listeners for the ticket system.
 *
 * This method binds various events to elements associated with ticket functionalities:
 * - Click events for managing parent and subcategories.
 * - Keyup events for validating email and phone inputs.
 *
 * The commented-out lines are placeholders for additional functionality, such as file handling
 * and dashboard ticket info management, which can be activated as needed.
 *
 * @memberof DigiriskDolibarr_Ticket
 * @since    1.1.0
 * @version  10.3.0
 *
 * @returns {void} This method does not return a value.
 */
window.digiriskdolibarr.ticket.event = function() {
  $(document).on('click', '.ticket-parentCategory, .ticket-subCategory', function() {
	if (!$(this).parent().hasClass('category-redirect')) {
		window.digiriskdolibarr.ticket.handleCategorySelection({
		  clickedElement: this,
		  isSubCategory: $(this).hasClass('ticket-subCategory')
		});
	}
  });


  $(document).on( 'click', '.public-ticket-validate', window.digiriskdolibarr.ticket.addSignature);
  // Public declaration form (issue #5988) — sent once, however many clicks its button gets
  $(document).on( 'submit', '#public-ticket-form', window.digiriskdolibarr.ticket.lockPublicForm);
  $(window).on( 'pageshow', window.digiriskdolibarr.ticket.unlockPublicForm);
  $(document).on( 'change', '.add-dashboard-info', window.digiriskdolibarr.ticket.addDashBoardTicketInfo);
  $(document).on( 'click', '.close-dashboard-info', window.digiriskdolibarr.ticket.closeDashBoardTicketInfo);
  $(document).on( 'keyup', '#email', window.digiriskdolibarr.ticket.checkValidEmail);
  $(document).on( 'keyup', '#options_digiriskdolibarr_ticket_phone', window.digiriskdolibarr.ticket.checkValidPhone);

  // Register form (issue #4732) — location picked in a dictionary, and optional geolocation
  // Scoped to the select itself: Dolibarr gives select2 containerCssClass ':all:', so every class
  // of the source select is copied onto the widget <span> and a bare class selector matches twice
  $(document).on( 'change', 'select.ticket-location-select', window.digiriskdolibarr.ticket.toggleLocationOther);
  $(document).on( 'click',  '.ticket-geoloc-button',   window.digiriskdolibarr.ticket.fillGeolocation);
  // Register form (issue #5176) — the GP/UT picked narrows the list of locations
  $(document).on( 'change', '#options_digiriskdolibarr_ticket_service', window.digiriskdolibarr.ticket.filterLocationsByService);

  // Ticket card (issue #4443) — inline (on-the-fly) editing
  $(document).on( 'click',   '.digirisk-ticket-card .dtc-subject-value', window.digiriskdolibarr.ticket.editSubjectInline);
  $(document).on( 'keydown', '.digirisk-ticket-card .dtc-subject-input', window.digiriskdolibarr.ticket.subjectInputKeydown);
  $(document).on( 'blur',    '.digirisk-ticket-card .dtc-subject-input', window.digiriskdolibarr.ticket.saveSubjectInline);
  $(document).on( 'click',   '.digirisk-ticket-card .kanban-add-tag-btn', window.digiriskdolibarr.ticket.toggleTagDropdown);
  $(document).on( 'click',   '.digirisk-ticket-card .kanban-tag-option', window.digiriskdolibarr.ticket.addCategoryInline);
  $(document).on( 'click',   '.digirisk-ticket-card .kanban-tag-remove', window.digiriskdolibarr.ticket.removeCategoryInline);
  $(document).on( 'click',   '.digirisk-ticket-card .kanban-tag-dropdown', function(event) { event.stopPropagation(); });
  $(document).on( 'click',   window.digiriskdolibarr.ticket.closeTagDropdowns);
  $(document).on( 'click',   '.digirisk-ticket-card .dtc-assignee-value', window.digiriskdolibarr.ticket.editAssigneeInline);
  $(document).on( 'change',  '.digirisk-ticket-card .dtc-assignee-select', window.digiriskdolibarr.ticket.saveAssigneeInline);
  $(document).on( 'blur',    '.digirisk-ticket-card .dtc-assignee-select', window.digiriskdolibarr.ticket.closeAssigneeInline);
  $(document).on( 'click',   '.digirisk-ticket-card .dtc-thirdparty-name.dtc-inline-edit', window.digiriskdolibarr.ticket.editThirdpartyInline);
  $(document).on( 'click',   '.digirisk-ticket-card .dtc-project-name.dtc-inline-edit',    window.digiriskdolibarr.ticket.editProjectInline);
  $(document).on( 'focus',   '.digirisk-ticket-card .dtc-progress-value[contenteditable]', window.digiriskdolibarr.ticket.progressFocus);
  $(document).on( 'keydown', '.digirisk-ticket-card .dtc-progress-value[contenteditable]', window.digiriskdolibarr.ticket.progressKeydown);
  $(document).on( 'blur',    '.digirisk-ticket-card .dtc-progress-value[contenteditable]', window.digiriskdolibarr.ticket.saveProgressInline);
  $(document).on( 'click',   '.digirisk-ticket-card .edit-message-on-click, .digirisk-ticket-card .dtc-message-edit', window.digiriskdolibarr.ticket.editMessageInline);
  $(document).on( 'click',   '.digirisk-ticket-card .dtc-extrafield-value', window.digiriskdolibarr.ticket.editExtrafieldInline);
  // Keyboard navigation: Enter/Space on a tabbable extrafield span triggers inline edit
  $(document).on( 'keydown', '.digirisk-ticket-card .dtc-extrafield-value[tabindex]', function(e) {
    if (e.key === 'Enter' || e.key === ' ' || e.keyCode === 13 || e.keyCode === 32) {
      e.preventDefault();
      $(this).trigger('click');
    }
  });

  // Ticket card (issue #4885) — Tab / Shift+Tab walks the inline-editable fields and opens the
  // next one straight in edit mode, both from a resting field and from inside an open editor.
  $(document).on( 'keydown', '.digirisk-ticket-card .dtc-tabfield', window.digiriskdolibarr.ticket.tabFieldKeydown);
  $(document).on( 'keydown', '.digirisk-ticket-card .dtc-extrafield-input,'
                           + '.digirisk-ticket-card .dtc-subject-input,'
                           + '.digirisk-ticket-card .dtc-assignee-select', window.digiriskdolibarr.ticket.tabEditorKeydown);
  $(document).on( 'keydown', '.digirisk-ticket-card .select2-selection', window.digiriskdolibarr.ticket.tabSelect2Keydown);

  $(document).on( 'change', '.param-table input, .param-table select, .param-table textarea', window.digiriskdolibarr.ticket.handleParamChange);
  $(document).on( 'change', '.param-table input[type="checkbox"][id$="_visible"]', window.digiriskdolibarr.ticket.handleVisibleChange);
  $(document).on( 'change', '#use_signatory', window.digiriskdolibarr.ticket.handleSignatoryChange);
  // CKEDITOR is only loaded on pages with a rich-text editor. Guard the global
  // so this handler never throws "CKEDITOR is not defined" — an uncaught error
  // here aborts the whole digiriskdolibarr init chain (no try/catch in the
  // auto-init loop), leaving later modules (e.g. the ticket kanban picker)
  // unwired.
  if (typeof CKEDITOR !== 'undefined') {
    CKEDITOR.on('instanceReady', function(e) {
      CKEDITOR.instances[e.editor.name].on('change', function() {
        window.digiriskdolibarr.ticket.handleParamChange.call(this.container.$);
      });
    });
  }
};

/**
 * Handles the retrieval of category data (main or subcategory) and updates the display.
 *
 * This function performs the following actions:
 * - Retrieves the `data-rowid` attribute of the clicked element to identify the category (main or sub).
 * - Optionally identifies the currently active parent category if handling a subcategory.
 * - Sends an AJAX request to fetch and update the category display based on the selected category.
 * - Replaces the `.digirisk-page-container` content with the updated response.
 * - Highlights the selected category as active.
 * - Redraws the signature canvas using `window.saturne.signature.drawSignatureOnCanvas()`.
 *
 * Error handling can be added within the `error` callback to manage failures gracefully.
 *
 * @memberof DigiriskDolibarr_Ticket
 * @since    10.3.0
 * @version  10.3.0
 *
 * @param {Object}      options An object containing configuration for the request:
 * @param {HTMLElement} options.clickedElement The DOM element that triggered the click event.
 * @param {boolean}     options.isSubCategory Indicates whether the clicked element is a subcategory.
 *
 * @returns {void} This method does not return a value.
 */
window.digiriskdolibarr.ticket.handleCategorySelection = function(options) {
  const { clickedElement, isSubCategory } = options;

  let mainCategoryID = isSubCategory ? $('.ticket-parentCategory.active').data('rowid') : $(clickedElement).data('rowid');
  let subCategoryID  = isSubCategory ? $(clickedElement).data('rowid') : null;
  let token          = window.saturne.toolbox.getToken();
  let querySeparator = window.saturne.toolbox.getQuerySeparator(document.URL);
  window.saturne.loader.display($('.categories-container'));

  let url = document.URL + querySeparator + 'parentCategory=' + mainCategoryID + (isSubCategory ? '&subCategory=' + subCategoryID : '') + '&token=' + token;
  $.ajax({
    url: url,
    type: 'POST',
    processData: false,
    contentType: false,
    success: function(resp) {
      $('.digirisk-page-container').replaceWith($(resp).find('.digirisk-page-container'));
      $('.ticket-parentCategory[data-rowid=' + mainCategoryID + ']').addClass('active');
      if (isSubCategory) {
        $('.ticket-subCategory[data-rowid=' + subCategoryID + ']').addClass('active');
      }
      window.saturne.signature.drawSignatureOnCanvas();
    },
    error: function() {
      console.error('Failed to retrieve category data. Please try again.');
    }
  });
};

/**
 * Captures and stores the current signature from the canvas.
 *
 * This function performs the following actions:
 * - Checks if the `signaturePad` canvas exists and contains a drawn signature.
 * - Converts the signature into a Base64 data URL format.
 * - Stores the serialized signature data into a hidden input field named `signature`.
 *
 * @memberof DigiriskDolibarr_Ticket
 * @since    10.3.0
 * @version  10.3.0
 *
 * @returns {void} This method does not return a value.
 */
window.digiriskdolibarr.ticket.addSignature = function() {
  if (window.saturne.signature.canvas) {
    if (!window.saturne.signature.canvas.signaturePad.isEmpty()) {
      let signature = window.saturne.signature.canvas.toDataURL();
      $('input[name="signature"]').val(JSON.stringify(signature));
    }
  }
};

/**
 * Sends the public declaration form once (issue #5988)
 *
 * The submit event only comes once the browser accepted the required fields: from then on the button shows the loader
 * and is disabled, and any later click or Enter sends nothing more. The button is no-load on purpose: the loader of
 * Saturne, bound to its click, would leave it disabled after the browser refused the form.
 *
 * @memberof DigiriskDolibarr_Ticket
 * @since    23.12.0
 * @version  23.12.0
 *
 * @param  {Event} event Submit of the form
 * @returns {void}
 */
window.digiriskdolibarr.ticket.lockPublicForm = function(event) {
  const form = $(this);
  if (form.data('sending')) {
    event.preventDefault();
    return;
  }

  const button = form.find('button[type="submit"]');
  form.data('sending', true);
  button.data('was-disabled', button.hasClass('button-disable'));
  window.saturne.loader.display(button);
  button.addClass('button-disable');
};

/**
 * Gives back a usable form when the browser shows the page again from its history (issue #5988)
 *
 * Going back from the confirmation restores the page as it was left, button disabled. The server shows the ticket
 * already created when the same declaration comes again.
 *
 * @memberof DigiriskDolibarr_Ticket
 * @since    23.12.0
 * @version  23.12.0
 *
 * @param  {Event} event Page shown
 * @returns {void}
 */
window.digiriskdolibarr.ticket.unlockPublicForm = function(event) {
  const form = $('#public-ticket-form');
  if (!event.originalEvent.persisted || !form.data('sending')) {
    return;
  }

  const button = form.find('button[type="submit"]');
  form.removeData('sending');
  window.saturne.loader.remove(button);
  button.toggleClass('button-disable', button.data('was-disabled') === true);
};

/**
 * Add ticket dashboard info for a category by service
 *
 * @since   9.5.0
 * @version 9.5.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticket.addDashBoardTicketInfo = function() {
	let token = window.saturne.toolbox.getToken()

	let selectTitle       = $('#select2-boxcombo-container').attr('title')
	let digiriskelementID = selectTitle.split(' : ')[0];
	let catID             = selectTitle.split(' : ')[2];
	let querySeparator    = window.saturne.toolbox.getQuerySeparator(document.URL)

	$.ajax({
		url: document.URL + querySeparator + 'action=adddashboardinfo&token='+token,
		type: "POST",
		processData: false,
		data: JSON.stringify({
			digiriskelementID: digiriskelementID,
			catID: catID
		}),
    contentType: 'application/json',
		success: function ( resp ) {
			window.location.reload();
		},
		error: function ( ) {
		}
	});
};

/**
 * Close ticket dashboard info for a category by service
 *
 * @since   9.5.0
 * @version 9.5.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticket.closeDashBoardTicketInfo = function() {
	let token = window.saturne.toolbox.getToken()

	let box               = $(this);
	let digiriskelementID = box.attr('data-digiriskelementid');
	let catID             = box.attr('data-catid');
	let querySeparator    = window.saturne.toolbox.getQuerySeparator(document.URL)

	$.ajax({
		url: document.URL + querySeparator + 'action=closedashboardinfo&token='+token,
		type: "POST",
		processData: false,
		data: JSON.stringify({
			digiriskelementID: digiriskelementID,
			catID: catID
		}),
		contentType: 'application/json',
		success: function ( resp ) {
			box.closest('.box-flex-item').fadeOut(400)
			$('.add-widget-box').attr('style', '')
			$('.add-widget-box').html($(resp).find('.add-widget-box').children())
		},
		error: function ( ) {
		}
	});
};

/**
 * Check if email is valid
 *
 * Only a hint while typing, the server has the last word (isValidEmail()): any x@y.z without a space,
 * so a "+" or a long extension (.paris) is no longer shown as wrong (#5609)
 *
 * @since   9.6.0
 * @version 23.6.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticket.checkValidEmail = function() {
	var reEmail = /^[^\s@]+@[^\s@]+\.[^\s@.]{2,}$/;
	if (reEmail.test(this.value) == false) {
		$(this).css("border", "3px solid red");
	} else {
		$(this).css("border", "3px solid green");
	}
};

/**
 * Check if phone is valid
 *
 * Same rule as the server, any country (#5622): once the usual separators are dropped, 6 to 15 digits
 * with an optional "+" or "00"
 *
 * @since   9.8.2
 * @version 23.6.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticket.checkValidPhone = function() {
	var rePhone = /^(\+|00)?\d{6,15}$/;
	if (rePhone.test(this.value.replace(/[\s.\-\/()]/g, '')) == false) {
		$(this).css("border", "3px solid red");
	} else {
		$(this).css("border", "3px solid green");
	}
};

/**
 * Register form (#4732) — reveal the free text field when "Other" is picked in the location dictionary.
 *
 * Leaving "Other" clears the typed label, so a location the declarant went back on is never submitted.
 *
 * @since   23.3.0
 * @version 23.3.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticket.toggleLocationOther = function() {
  var $other = $('.ticket-location-other');

  if ($(this).val() === 'DIGIRISK_LOCATION_OTHER') {
    $other.show().focus();
  } else {
    $other.hide().val('');
  }
};

/**
 * Register form (#5176) — rebuild the list of locations from the GP/UT picked by the declarant.
 *
 * The options are rebuilt rather than hidden: select2 reads the <option> elements of the underlying
 * select when it opens its dropdown, and hiding them there has no effect.
 * A GP/UT that carries no location of its own keeps the whole list, so the filter can never leave
 * the declarant with nothing to pick.
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticket.filterLocationsByService = function() {
  var $select = $('select.ticket-location-select');
  if (!$select.length) {
    return;
  }

  var map       = $('.ticket-location-filter').data('location-elements') || {};
  var serviceId = parseInt($(this).val(), 10);

  // Whole list kept aside on first use: it is the only place the filtered-out options survive
  var options = $select.data('all-options');
  if (!options) {
    options = [];
    $select.find('option').each(function() {
      options.push({value: $(this).val(), label: $(this).text()});
    });
    $select.data('all-options', options);
  }

  var kept = options;
  if (serviceId > 0) {
    kept = options.filter(function(option) {
      var elements = map[option.value];
      return !elements || !elements.length || elements.indexOf(serviceId) !== -1;
    });

    // '-1' is the empty entry of the select and is truthy: counting it as a location would
    // defeat the fallback and leave the declarant with an empty list
    var hasLocation = kept.some(function(option) {
      return option.value && option.value !== '-1' && option.value !== 'DIGIRISK_LOCATION_OTHER';
    });
    if (!hasLocation) {
      kept = options;
    }
  }

  var current = $select.val();
  $select.empty();
  kept.forEach(function(option) {
    $select.append($('<option></option>').val(option.value).text(option.label));
  });

  var stillThere = kept.some(function(option) { return option.value === current; });
  $select.val(stillThere ? current : (kept.length ? kept[0].value : ''));

  // Namespaced on purpose: it refreshes what select2 displays without replaying the handlers
  // bound to a plain change, which would clear the "Other" field the declarant just typed in
  $select.trigger('change.select2');
};

/**
 * Register form (#4732) — fill the hidden GPS field with the position reported by the browser.
 *
 * The button sits inside the <label> of the location field: without preventDefault() the click
 * would also activate that field, opening the select on a phone.
 * Geolocation is only served over HTTPS and always asks the declarant for permission, so a
 * refusal or an unsupported browser must leave the form usable — hence the silent empty value.
 *
 * @since   23.3.0
 * @version 23.3.0
 *
 * @param  {Object} event Click event
 * @return {void}
 */
window.digiriskdolibarr.ticket.fillGeolocation = function(event) {
  event.preventDefault();

  var $button   = $(this);
  var $feedback = $button.siblings('.ticket-geoloc-feedback');
  var $field    = $('#options_digiriskdolibarr_location_gps');

  if (!navigator.geolocation) {
    $feedback.text($button.data('geoloc-error'));
    return;
  }

  $feedback.text($button.data('geoloc-wait'));

  navigator.geolocation.getCurrentPosition(function(position) {
    var coordinates = position.coords.latitude.toFixed(6) + ',' + position.coords.longitude.toFixed(6);
    $field.val(coordinates);
    $feedback.text(coordinates);
  }, function() {
    $field.val('');
    $feedback.text($button.data('geoloc-error'));
  }, {enableHighAccuracy: true, timeout: 10000, maximumAge: 0});
};

/**
 * Handle parameter change to enable save button
 *
 * @since   21.1.0
 * @version 21.1.0
 */
window.digiriskdolibarr.ticket.handleParamChange = function() {
	var $table = $(this).closest('.param-table');
	if (!$table.length) {
		return;
	}
	var $btn = $('.' + $table.data('btn'));
	$btn.prop('disabled', false);
};

/**
 * Ticket category config (#3627) — keep the "Required" checkbox coherent with its "Visible" one:
 * a field hidden from the public interface can not be required on it, so unchecking "Visible"
 * clears and locks "Required", and checking it back unlocks it.
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticket.handleVisibleChange = function() {
	var $required = $('#' + $(this).attr('id').replace(/_visible$/, '_required'));
	if (!$required.length || $required.data('inherited')) {
		return;
	}
	if ($(this).prop('checked')) {
		$required.prop('disabled', false);
	} else {
		$required.prop('checked', false).prop('disabled', true);
	}
};

/**
 * Ticket category config (#4510) — the text of the conditions to accept is shown with the signature that asks for
 * them: the box of this category checked, or the signature of a category above.
 *
 * @since   24.0.0
 * @version 24.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticket.handleSignatoryChange = function() {
	var $box = $(this);
	$('.ticket-category-config__validate-text').prop('hidden', !$box.prop('checked') && $box.data('inherited') != 1);
};

/**
 * Ticket card (#4443) — start inline edit of the subject.
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @param  {Object} event Click event.
 * @return {void}
 */
window.digiriskdolibarr.ticket.editSubjectInline = function(event) {
  event.preventDefault();
  var $wrap = $(this).closest('.dtc-head').find('.dtc-subject');
  if (!$wrap.length || $wrap.find('.dtc-subject-input').length) {
    return;
  }
  var current = String($wrap.attr('data-value') || '');
  var $input  = $('<input type="text" class="dtc-subject-input" autocomplete="new-password" />').val(current);
  $wrap.html($input);
  $input.trigger('focus').trigger('select');
};

/**
 * Ticket card (#4443) — Enter saves, Escape cancels the subject edit.
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @param  {Object} event Keydown event.
 * @return {void}
 */
window.digiriskdolibarr.ticket.subjectInputKeydown = function(event) {
  if (event.key === 'Enter' || event.keyCode === 13) {
    event.preventDefault();
    $(this).trigger('blur');
  } else if (event.key === 'Escape' || event.keyCode === 27) {
    var $wrap = $(this).closest('.dtc-subject');
    $(this).data('done', true);
    window.digiriskdolibarr.ticket.renderSubject($wrap, String($wrap.attr('data-value') || ''));
  }
};

/**
 * Ticket card (#4443) — save the subject on the fly (AJAX), no page reload.
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticket.saveSubjectInline = function() {
  var $input = $(this);
  var $wrap  = $input.closest('.dtc-subject');
  if ($input.data('done')) {
    return;
  }
  $input.data('done', true);
  var newValue = $input.val().trim();
  var oldValue = String($wrap.attr('data-value') || '');
  if (newValue === '' || newValue === oldValue) {
    window.digiriskdolibarr.ticket.renderSubject($wrap, oldValue);
    return;
  }
  var token = window.saturne.toolbox.getToken();
  var sep   = window.saturne.toolbox.getQuerySeparator(document.URL);
  $.ajax({
    url: document.URL + sep + 'action=setsubject_ajax&token=' + token,
    type: 'POST',
    data: { subject: newValue },
    dataType: 'json',
    success: function(resp) {
      var saved = (resp && resp.subject != null) ? resp.subject : newValue;
      $wrap.attr('data-value', saved);
      window.digiriskdolibarr.ticket.renderSubject($wrap, saved);
    },
    error: function() {
      window.digiriskdolibarr.ticket.renderSubject($wrap, oldValue);
    }
  });
};

/**
 * Ticket card (#4443) — render the subject value span.
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @param  {jQuery} $wrap Subject wrapper.
 * @param  {string} value Subject value.
 * @return {void}
 */
window.digiriskdolibarr.ticket.renderSubject = function($wrap, value) {
  var text = (value && value.length) ? $('<div>').text(value).html() : '';
  // Keep dtc-tabfield/tabindex: the subject is the first link of the Tab chain (#4885).
  $wrap.html('<span class="dtc-subject-value dtc-tabfield" tabindex="0">' + text + '</span>');
};

/**
 * Ticket card — edit the initial message on the spot (rich text editor + Save / Cancel), no page reload.
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @param  {Object} event Click event, on the message or on the pencil of its section.
 * @return {void}
 */
window.digiriskdolibarr.ticket.editMessageInline = function(event) {
  // A link written in the message keeps opening normally
  if (!$(this).hasClass('dtc-message-edit') && $(event.target).closest('a').length) {
    return;
  }
  event.preventDefault();
  var $msg = $(this).closest('table').find('.dtc-message-value');
  if (!$msg.length || $msg.data('editing')) {
    return;
  }
  $msg.data('editing', true);

  var current = String($msg.attr('data-raw') || '');
  var $area   = $('<textarea id="dtc_message_editor" rows="8"></textarea>').val(current);
  var $save   = $('<button type="button" class="dtc-message-editor__save"><i class="fas fa-check"></i> <span></span></button>');
  var $cancel = $('<button type="button" class="dtc-message-editor__cancel"></button>').text($msg.attr('data-lang-cancel'));
  $save.find('span').text($msg.attr('data-lang-save'));
  var $editor = $('<div class="dtc-message-editor"></div>').append($area, $('<div class="dtc-message-editor__bar"></div>').append($save, $cancel));
  $msg.hide().after($editor);

  var editor = null;
  if (typeof CKEDITOR !== 'undefined') {
    try {
      editor = CKEDITOR.replace('dtc_message_editor', {
        customConfig: window.ckeditorConfig || '',
        removePlugins: 'elementspath,save,flash,div,anchor,specialchar,exportpdf,wsc,scayt',
        versionCheck: false,
        htmlEncodeOutput: false,
        allowedContent: true,
        toolbar: 'dolibarr_details',
        height: 160,
        width: '100%',
        startupFocus: 'end'
      });
    } catch (e) {
      editor = null;
    }
  }
  if (!editor) {
    $area.trigger('focus');
  }

  var close = function() {
    if (editor) {
      try { editor.destroy(true); } catch (e) {}
    }
    $editor.remove();
    $msg.show().data('editing', false);
  };

  var save = function() {
    var value = editor ? editor.getData() : $area.val();
    if (value === current) {
      close();
      return;
    }
    $save.add($cancel).prop('disabled', true);
    var url = String($msg.attr('data-url'));
    $.ajax({
      url: url + window.saturne.toolbox.getQuerySeparator(url) + 'action=setmessage_ajax&token=' + window.saturne.toolbox.getToken(),
      type: 'POST',
      data: { message: value },
      dataType: 'json',
      success: function(resp) {
        if (!resp || !resp.success) {
          $save.add($cancel).prop('disabled', false);
          return;
        }
        $msg.attr('data-raw', resp.message_html).html(resp.message_html !== '' ? resp.message_html : $msg.attr('data-empty'));
        // The conversation opens on the same message
        $('.digirisk-ticket-card .dtc-msg--initial [data-msg-body]').html(resp.bubble_html);
        close();
        window.digiriskdolibarr.ticket.flashInline($msg);
      },
      error: function() {
        $save.add($cancel).prop('disabled', false);
      }
    });
  };

  $save.on('click', save);
  $cancel.on('click', close);
  // Ctrl+Enter saves and Escape cancels, from the editor as from the plain textarea
  var onKey = function(ctrlEnter, escape) {
    if (ctrlEnter) {
      save();
    } else if (escape) {
      close();
    }
  };
  if (editor) {
    editor.on('key', function(ev) {
      var ctrl = CKEDITOR.CTRL || 0x110000;
      var isCtrlEnter = ev.data.keyCode === ctrl + 13 || ev.data.keyCode === ctrl + 10;
      if (isCtrlEnter || ev.data.keyCode === 27) {
        ev.cancel();
        onKey(isCtrlEnter, !isCtrlEnter);
      }
    });
  } else {
    $area.on('keydown', function(e) {
      onKey((e.ctrlKey || e.metaKey) && e.key === 'Enter', e.key === 'Escape');
    });
  }
};

/**
 * Ticket card (#4443) — toggle the "add tag" dropdown (same UX as the ticket kanban).
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @param  {Object} event Click event.
 * @return {void}
 */
window.digiriskdolibarr.ticket.toggleTagDropdown = function(event) {
  event.preventDefault();
  event.stopPropagation();
  var $dropdown = $(this).siblings('.kanban-tag-dropdown');
  $('.digirisk-ticket-card .kanban-tag-dropdown').not($dropdown).removeClass('visible');
  $dropdown.toggleClass('visible');
  window.digiriskdolibarr.tagDropdown.open($dropdown);
};

/**
 * Ticket card (#4443) — close any open tag dropdown (outside click).
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticket.closeTagDropdowns = function() {
  $('.digirisk-ticket-card .kanban-tag-dropdown.visible').removeClass('visible');
};

/**
 * Ticket card (#4443) — add a category on the fly (same endpoint/behaviour as the kanban).
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @param  {Object} event Click event.
 * @return {void}
 */
window.digiriskdolibarr.ticket.addCategoryInline = function(event) {
  event.stopPropagation();
  var $opt = $(this);
  if ($opt.hasClass('assigned')) {
    return;
  }
  var $dropdown = $opt.closest('.kanban-tag-dropdown');
  var $tagsRow  = $opt.closest('.kanban-card-tags');
  var catId     = $opt.data('value');
  var tagUrl    = String($tagsRow.data('tag-url'));
  $dropdown.removeClass('visible');
  $.ajax({
    url: tagUrl + window.saturne.toolbox.getQuerySeparator(tagUrl) + 'action=addTicketCategory&ticket_id=' + $tagsRow.data('ticket-id') + '&cat_id=' + catId + '&token=' + window.saturne.toolbox.getToken(),
    type: 'POST',
    dataType: 'json',
    success: function(response) {
      if (!response || !response.success) {
        return;
      }
      var bgColor = response.color ? '#' + response.color : '#8c8c8c';
      var $tag = $('<span class="kanban-tag" data-cat-id="' + response.id + '" style="background:' + bgColor + '">'
        + $('<div>').text(response.label).html()
        + '<span class="kanban-tag-remove" title="&times;">&times;</span></span>');
      $tagsRow.find('.kanban-tag-dropdown-wrapper').before($tag);
      $opt.addClass('assigned').append('<i class="fas fa-check" style="margin-left:auto;font-size:9px;color:#28a745"></i>');
    }
  });
};

/**
 * Ticket card (#4443) — remove a category on the fly (same endpoint/behaviour as the kanban).
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @param  {Object} event Click event.
 * @return {void}
 */
window.digiriskdolibarr.ticket.removeCategoryInline = function(event) {
  event.stopPropagation();
  var $tag     = $(this).closest('.kanban-tag');
  var $tagsRow = $tag.closest('.kanban-card-tags');
  var catId    = $tag.data('cat-id');
  var tagUrl   = String($tagsRow.data('tag-url'));
  $tag.css('opacity', '0.4');
  $.ajax({
    url: tagUrl + window.saturne.toolbox.getQuerySeparator(tagUrl) + 'action=removeTicketCategory&ticket_id=' + $tagsRow.data('ticket-id') + '&cat_id=' + catId + '&token=' + window.saturne.toolbox.getToken(),
    type: 'POST',
    dataType: 'json',
    success: function(response) {
      if (!response || !response.success) {
        $tag.css('opacity', '1');
        return;
      }
      $tag.slideUp(150, function() {
        $(this).remove();
        $tagsRow.find('.kanban-tag-option[data-value="' + catId + '"]').removeClass('assigned').find('.fa-check').remove();
      });
    },
    error: function() {
      $tag.css('opacity', '1');
    }
  });
};

/**
 * Ticket card (#4443) — reveal the assignee select for on-the-fly editing.
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @param  {Object} event Click event.
 * @return {void}
 */
window.digiriskdolibarr.ticket.editAssigneeInline = function(event) {
  event.preventDefault();
  var $cell = $(this).closest('.dtc-assignee');
  if ($cell.find('.dtc-assignee-editor').is(':visible')) {
    return;
  }
  $cell.find('.dtc-assignee-value').hide();
  $cell.find('.dtc-assignee-editor').show();
  $cell.find('.dtc-assignee-select').trigger('focus');
};

/**
 * Ticket card (#4443) — save the assignee on the fly (same endpoint as the kanban).
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticket.saveAssigneeInline = function() {
  var $sel   = $(this);
  var $cell  = $sel.closest('.dtc-assignee');
  var userId = parseInt($sel.val(), 10) || 0;
  $.ajax({
    url: $cell.data('assign-url') + '?action=setassignee_ajax&id=' + $cell.data('ticket-id') + '&user_id=' + userId + '&token=' + window.saturne.toolbox.getToken(),
    type: 'POST',
    dataType: 'json',
    success: function(resp) {
      if (resp && resp.nomurl) {
        $cell.find('.dtc-assignee-value').html(resp.nomurl).show();
      } else {
        $cell.find('.dtc-assignee-value').show();
      }
      $cell.find('.dtc-assignee-editor').hide();
    },
    error: function() {
      $cell.find('.dtc-assignee-value').show();
      $cell.find('.dtc-assignee-editor').hide();
    }
  });
};

/**
 * Ticket card (#4443) — close the assignee editor on blur (no selection made).
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticket.closeAssigneeInline = function() {
  var $cell = $(this).closest('.dtc-assignee');
  window.setTimeout(function() {
    if ($cell.find('.dtc-assignee-editor').is(':visible')) {
      $cell.find('.dtc-assignee-editor').hide();
      $cell.find('.dtc-assignee-value').show();
    }
  }, 200);
};

/**
 * Ticket card — init (or re-open) the select2 of an inline badge editor.
 * The plain <select> is select2-ified on first reveal so the dropdown is searchable;
 * width is forced because it was built inside a display:none wrapper.
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @param  {jQuery} $sel The <select> element to enhance.
 * @return {void}
 */
window.digiriskdolibarr.ticket.initInlineSelect2 = function($sel) {
  if (!$.fn.select2) {
    $sel.trigger('focus');
    return;
  }
  if (!$sel.hasClass('select2-hidden-accessible')) {
    $sel.select2({ width: '240px', dropdownAutoWidth: true, dropdownParent: $(document.body) });
  } else {
    var $container = $sel.next('.select2-container');
    if ($container.length) {
      $container.css('width', '240px');
    }
  }
  $sel.select2('open');
};

/**
 * Ticket card — flash a badge value green after a successful inline save.
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @param  {jQuery} $el Element to flash.
 * @return {void}
 */
window.digiriskdolibarr.ticket.flashInline = function($el) {
  $el.css('color', '#2ecc71');
  window.setTimeout(function() { $el.css('color', ''); }, 1200);
};

/**
 * Ticket card — reveal a badge inline editor (hide the name, show the searchable select),
 * wire the save on change and the revert on close-without-change.
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @param  {jQuery}   $cell     The badge wrapper (.dtc-thirdparty / .dtc-project).
 * @param  {string}   nameSel   Selector of the editable name inside the cell.
 * @param  {string}   wrapSel   Selector of the hidden selector wrapper inside the cell.
 * @param  {Function} saveFn    Save callback, called with ($cell, $sel).
 * @return {void}
 */
window.digiriskdolibarr.ticket.revealInlineBadge = function($cell, nameSel, wrapSel, saveFn) {
  var $name = $cell.find(nameSel);
  var $wrap = $cell.find(wrapSel);
  if ($wrap.is(':visible')) {
    return;
  }
  $name.hide();
  $wrap.show();
  var $sel = $wrap.find('select');
  window.digiriskdolibarr.ticket.initInlineSelect2($sel);
  $sel.off('change.dtcInline').on('change.dtcInline', function() {
    saveFn($cell, $sel);
  });
  $sel.off('select2:close.dtcInline').on('select2:close.dtcInline', function() {
    window.setTimeout(function() {
      if ($wrap.is(':visible')) {
        $wrap.hide();
        $name.show();
      }
    }, 150);
  });
};

/**
 * Ticket card — start editing the thirdparty badge.
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @param  {Object} event Click event.
 * @return {void}
 */
window.digiriskdolibarr.ticket.editThirdpartyInline = function(event) {
  event.preventDefault();
  event.stopPropagation();
  window.digiriskdolibarr.ticket.revealInlineBadge($(this).closest('.dtc-thirdparty'), '.dtc-thirdparty-name', '.dtc-thirdparty-selector', window.digiriskdolibarr.ticket.saveThirdpartyInline);
};

/**
 * Ticket card — save the thirdparty on the fly (AJAX) and rebuild the badge in place.
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @param  {jQuery} $cell The thirdparty badge wrapper.
 * @param  {jQuery} $sel  The thirdparty <select>.
 * @return {void}
 */
window.digiriskdolibarr.ticket.saveThirdpartyInline = function($cell, $sel) {
  var $name = $cell.find('.dtc-thirdparty-name');
  var $wrap = $cell.find('.dtc-thirdparty-selector');
  var $nav  = $cell.find('.dtc-badge-nav');
  var $hist = $cell.find('.dtc-badge-history');
  var emptyLabel = $cell.data('empty-label') || '';
  var socId = parseInt($sel.val(), 10);
  if (isNaN(socId) || socId < 0) {
    socId = 0;
  }
  if ($.fn.select2 && $sel.hasClass('select2-hidden-accessible')) {
    $sel.select2('close');
  }
  $wrap.hide();
  $name.show();
  $.ajax({
    url: $cell.data('url') + '?action=setthirdparty_ajax&id=' + $cell.data('ticket-id') + '&socid=' + socId + '&token=' + window.saturne.toolbox.getToken(),
    type: 'POST',
    dataType: 'json',
    success: function(resp) {
      if (!resp || !resp.success) {
        return;
      }
      if (resp.id > 0) {
        $name.text(resp.name).attr('href', resp.cardurl).removeClass('is-empty');
        $nav.attr('href', resp.cardurl).show();
        $hist.attr('href', resp.historyurl).show();
      } else {
        $name.text(emptyLabel).attr('href', '#').addClass('is-empty');
        $nav.hide();
        $hist.hide();
      }
      window.digiriskdolibarr.ticket.flashInline($name);
    }
  });
};

/**
 * Ticket card — start editing the project badge.
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @param  {Object} event Click event.
 * @return {void}
 */
window.digiriskdolibarr.ticket.editProjectInline = function(event) {
  event.preventDefault();
  event.stopPropagation();
  window.digiriskdolibarr.ticket.revealInlineBadge($(this).closest('.dtc-project'), '.dtc-project-name', '.dtc-project-selector', window.digiriskdolibarr.ticket.saveProjectInline);
};

/**
 * Ticket card — save the project on the fly (AJAX) and rebuild the badge in place.
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @param  {jQuery} $cell The project badge wrapper.
 * @param  {jQuery} $sel  The project <select>.
 * @return {void}
 */
window.digiriskdolibarr.ticket.saveProjectInline = function($cell, $sel) {
  var $name = $cell.find('.dtc-project-name');
  var $wrap = $cell.find('.dtc-project-selector');
  var $nav  = $cell.find('.dtc-badge-nav');
  var emptyLabel = $cell.data('empty-label') || '';
  var projectId = parseInt($sel.val(), 10);
  if (isNaN(projectId) || projectId < 0) {
    projectId = 0;
  }
  if ($.fn.select2 && $sel.hasClass('select2-hidden-accessible')) {
    $sel.select2('close');
  }
  $wrap.hide();
  $name.show();
  $.ajax({
    url: $cell.data('url') + '?action=setproject_ajax&id=' + $cell.data('ticket-id') + '&projectid=' + projectId + '&token=' + window.saturne.toolbox.getToken(),
    type: 'POST',
    dataType: 'json',
    success: function(resp) {
      if (!resp || !resp.success) {
        return;
      }
      if (resp.id > 0) {
        $name.text(resp.name).attr('href', resp.cardurl).removeClass('is-empty');
        $nav.attr('href', resp.cardurl).show();
      } else {
        $name.text(emptyLabel).attr('href', '#').addClass('is-empty');
        $nav.hide();
      }
      window.digiriskdolibarr.ticket.flashInline($name);
    }
  });
};

/**
 * Ticket card (#4443) — select the whole progress value when it gains focus.
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticket.progressFocus = function() {
  var el = this;
  window.setTimeout(function() {
    var range = document.createRange();
    range.selectNodeContents(el);
    var sel = window.getSelection();
    sel.removeAllRanges();
    sel.addRange(range);
  }, 0);
};

/**
 * Ticket card (#4443) — Enter validates the progress (triggers blur), no line break.
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @param  {Object} event Keydown event.
 * @return {void}
 */
window.digiriskdolibarr.ticket.progressKeydown = function(event) {
  if (event.key === 'Enter' || event.keyCode === 13) {
    event.preventDefault();
    $(this).trigger('blur');
  }
};

/**
 * Ticket card (#4443) — save the progress on the fly from the contenteditable value.
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticket.saveProgressInline = function() {
  var $val     = $(this);
  var $cell    = $val.closest('.dtc-progress');
  var oldValue = parseInt($cell.attr('data-value'), 10) || 0;
  var newValue = parseInt(($val.text() || '').replace(/[^0-9]/g, ''), 10);
  if (isNaN(newValue)) {
    newValue = oldValue;
  }
  newValue = Math.max(0, Math.min(100, newValue));
  $val.text(newValue);
  if (newValue === oldValue) {
    return;
  }
  var action = $cell.data('action') || 'setprogress_ajax';
  // On a task row "id" carries the task id, so the ticket to trace the change on (#4885) travels apart.
  var logTicketId = $cell.data('log-ticket-id');
  $.ajax({
    url: $cell.data('progress-url') + '?action=' + action + '&id=' + $cell.data('ticket-id')
       + (logTicketId ? '&ticket_id=' + logTicketId : '')
       + '&token=' + window.saturne.toolbox.getToken(),
    type: 'POST',
    data: { progress: newValue },
    dataType: 'json',
    success: function(resp) {
      var val = (resp && resp.progress != null) ? resp.progress : newValue;
      $cell.attr('data-value', val);
      $val.text(val);
    },
    error: function() {
      $val.text(oldValue);
    }
  });
};

/**
 * Ticket card (#4883) — inline (on-the-fly) editing for extrafields
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @param  {Object} event Click event.
 * @return {void}
 */
window.digiriskdolibarr.ticket.editExtrafieldInline = function(event) {
  event.preventDefault();
  var $span = $(this);
  if ($span.data('editing')) return;
  $span.data('editing', true);

  var type = $span.data('type') || 'text';
  var rawValue = $span.data('raw');
  if (typeof rawValue === 'undefined') rawValue = '';

  var $input;
  if (type === 'textarea') {
    $input = $('<textarea class="dtc-extrafield-input" style="width:100%; min-height:80px; outline:none; transition: border-color 0.2s;" autocomplete="off"></textarea>');
  } else if (type === 'select') {
    $input = $('<select class="dtc-extrafield-input" style="width:100%; outline:none; transition: border-color 0.2s;"></select>');
    var optionsObj = $span.data('options');
    if (typeof optionsObj === 'string') {
      try { optionsObj = JSON.parse(optionsObj); } catch(e) {}
    }
    if (typeof optionsObj === 'object' && optionsObj !== null) {
      $.each(optionsObj, function(val, text) {
        var $opt = $('<option></option>').attr('value', val).text(text);
        if (val == rawValue) $opt.prop('selected', true);
        $input.append($opt);
      });
    }
  } else {
    $input = $('<input type="' + type + '" class="dtc-extrafield-input" style="width:100%; outline:none; transition: border-color 0.2s;" autocomplete="off">');
  }
  
  if (type !== 'select') {
    $input.val(rawValue);
  }
  $span.hide().after($input);
  $input.trigger('focus');

  var saveFunc = function() {
    var newValue = $input.val();
    if (newValue === rawValue) {
      $input.remove();
      $span.show();
      $span.data('editing', false);
      return;
    }
    
    var field = $span.data('field');
    var token = window.saturne.toolbox.getToken();
    var sep = window.saturne.toolbox.getQuerySeparator(document.URL);
    
    $input.prop('disabled', true);
    // Visual feedback: green border during save
    $input.css({'border-color': '#10b981', 'box-shadow': '0 0 0 1px #10b981'});
    
    $.ajax({
      url: document.URL + sep + 'action=setextrafield_ajax&token=' + token,
      type: 'POST',
      data: { field: field, value: newValue },
      dataType: 'json',
      success: function(resp) {
        $input.remove();
        $span.data('raw', newValue);
        
        var displayValue = newValue;
        if (type === 'select') {
          displayValue = $input.find('option[value="' + newValue + '"]').text() || newValue;
        }
        // The page may send back the value as it prints it, in plain text: a date, an amount (task card)
        if (type !== 'textarea' && resp && typeof resp.display === 'string') {
          displayValue = resp.display;
        }

        if (type === 'textarea') {
          $span.html(displayValue.replace(/\n/g, '<br>'));
        } else {
          $span.text(displayValue);
        }
        
        if (newValue === '') {
          var placeholder = $span.data('placeholder') || 'Non défini';
          $span.html(placeholder).addClass('is-empty');
        } else {
          $span.removeClass('is-empty');
        }
        $span.show();
        $span.data('editing', false);

        // Flash green on the span after saving
        $span.css({'border-bottom-color': '#10b981', 'color': '#10b981'});
        setTimeout(function() {
            $span.css({'border-bottom-color': '', 'color': ''});
        }, 1200);
      },
      error: function() {
        $input.remove();
        $span.show();
        $span.data('editing', false);
        $.jnotify('Erreur lors de la sauvegarde', 'error');
      }
    });
  };

  if (type === 'select') {
    $input.on('change blur', saveFunc);
  } else {
    $input.on('blur', saveFunc);
    if (type !== 'textarea') {
      $input.on('keydown', function(e) {
        if (e.key === 'Enter') {
          e.preventDefault();
          $input.trigger('blur');
        }
      });
    }
  }
};

/**
 * Ticket card (#4885) — every inline-editable field of the card, in DOM order.
 *
 * Not filtered on :visible: a field being edited is hidden behind its own editor, and it still
 * has to count as a step of the chain.
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @return {jQuery} The .dtc-tabfield elements.
 */
window.digiriskdolibarr.ticket.getTabFields = function() {
  return $('.digirisk-ticket-card').find('.dtc-tabfield');
};

/**
 * Ticket card (#4885) — find the field just before/after a node in document order.
 *
 * The node is compared by DOM position rather than by index, because an open editor may have
 * replaced its own field in the DOM (the subject is rebuilt from scratch on save).
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @param  {Element} node Reference node (a field or the editor rendered in its place).
 * @param  {number}  step 1 for Tab, -1 for Shift+Tab.
 * @return {Element|null} The neighbouring field, null when the chain ends.
 */
window.digiriskdolibarr.ticket.findAdjacentField = function(node, step) {
  var target = null;
  window.digiriskdolibarr.ticket.getTabFields().each(function() {
    if (this === node || $.contains(this, node) || $.contains(node, this)) {
      return true;
    }
    // 4 = Node.DOCUMENT_POSITION_FOLLOWING — "this" comes after "node" in the document.
    var isAfter = (node.compareDocumentPosition(this) & 4) !== 0;
    if (step > 0) {
      if (isAfter && target === null) {
        target = this;
        return false;
      }
      return true;
    }
    // Backwards: the last field still placed before the node is the previous one.
    if (!isAfter) {
      target = this;
    }
    return true;
  });

  return target;
};

/**
 * Ticket card (#4885) — give focus to a field and open its editor when it has one.
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @param  {jQuery} $field Field to open.
 * @return {void}
 */
window.digiriskdolibarr.ticket.openTabField = function($field) {
  // Select2 hides the original <select> behind its own focusable box.
  if ($field.is('select')) {
    var $container = $field.next('.select2-container');
    if ($container.length) {
      $container.find('.select2-selection').trigger('focus');
    } else {
      $field.trigger('focus');
    }
    return;
  }

  $field.trigger('focus');
  // contenteditable cells (progress) are edited in place — focusing is already editing.
  if ($field.is('[contenteditable]')) {
    return;
  }
  $field.trigger('click');
};

/**
 * Ticket card (#4885) — Tab pressed on a resting field: jump to the neighbouring one.
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @param  {Object} event Keydown event.
 * @return {void}
 */
window.digiriskdolibarr.ticket.tabFieldKeydown = function(event) {
  if (event.key !== 'Tab' && event.keyCode !== 9) {
    return;
  }
  var step   = event.shiftKey ? -1 : 1;
  var target = window.digiriskdolibarr.ticket.findAdjacentField(this, step);
  if (!target) {
    return; // end of the chain: let the browser move on to the rest of the page
  }
  event.preventDefault();
  // A contenteditable field is its own editor: blur it so the value is saved before moving.
  if ($(this).is('[contenteditable]')) {
    $(this).trigger('blur');
  }
  window.digiriskdolibarr.ticket.openTabField($(target));
};

/**
 * Ticket card (#4885) — Tab pressed inside an open editor: commit, then open the neighbour.
 *
 * The target is resolved before the blur, because committing an unchanged value removes the
 * editor synchronously and a detached node can no longer be positioned in the document.
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @param  {Object} event Keydown event.
 * @return {void}
 */
window.digiriskdolibarr.ticket.tabEditorKeydown = function(event) {
  if (event.key !== 'Tab' && event.keyCode !== 9) {
    return;
  }
  event.preventDefault();
  var step   = event.shiftKey ? -1 : 1;
  var target = window.digiriskdolibarr.ticket.findAdjacentField(this, step);
  $(this).trigger('blur');
  if (target) {
    window.digiriskdolibarr.ticket.openTabField($(target));
  }
};

/**
 * Ticket card (#4885) — Tab pressed on a Select2 box (GP/UT): keep the chain going.
 *
 * @since   23.0.0
 * @version 23.0.0
 *
 * @param  {Object} event Keydown event.
 * @return {void}
 */
window.digiriskdolibarr.ticket.tabSelect2Keydown = function(event) {
  if (event.key !== 'Tab' && event.keyCode !== 9) {
    return;
  }
  var $select = $(this).closest('.select2-container').prev('.dtc-tabfield');
  if (!$select.length) {
    return;
  }
  var target = window.digiriskdolibarr.ticket.findAdjacentField($select.get(0), event.shiftKey ? -1 : 1);
  if (!target) {
    return;
  }
  event.preventDefault();
  window.digiriskdolibarr.ticket.openTabField($(target));
};

// Direct select handler
$(document).on('change', '.dtc-direct-select', function() {
  var $select = $(this);
  var field = $select.data('field');
  var newValue = $select.val();
  var token = window.saturne.toolbox.getToken();
  var sep = window.saturne.toolbox.getQuerySeparator(document.URL);
  
  $select.prop('disabled', true);
  $select.css({'border-color': '#10b981', 'box-shadow': '0 0 0 1px #10b981'});
  
  $.ajax({
    url: document.URL + sep + 'action=setextrafield_ajax&token=' + token,
    type: 'POST',
    data: { field: field, value: newValue },
    dataType: 'json',
    success: function() {
      $select.prop('disabled', false);
      $select.css({'border-color': '#10b981', 'box-shadow': ''});
      setTimeout(function() {
          $select.css({'border-color': '', 'box-shadow': ''});
      }, 1200);
    },
    error: function() {
      $select.prop('disabled', false);
      $select.css({'border-color': '', 'box-shadow': ''});
      $.jnotify('Erreur lors de la sauvegarde', 'error');
    }
  });
});


$(function() {
  if (!$.fn.select2) { return; }

  $('.dtc-direct-select').each(function() {
    var $sel = $(this);

    // Dolibarr binds a global select2:open handler that focuses the search input through
    // document.querySelector('input[aria-controls*=' + (id || name) + ']'). This select
    // carries neither an id nor a name, so the selector reads "input[aria-controls*=]",
    // throws a SyntaxError and leaves the dropdown unusable - the GP/UT of a register
    // could not be changed at all. Issue #5235
    if (!$sel.attr('id')) {
      $sel.attr('id', 'dtc-direct-select-' + ($sel.data('field') || $sel.index()));
    }

    // Capture the currently selected value BEFORE rebuilding with Select2
    var selectedId = $sel.val();

    // Build data array from <option> elements preserving HTML (&nbsp; indentation)
    var data = [];
    $sel.find('option').each(function() {
      data.push({ id: $(this).val(), text: $(this).html() });
    });

    $sel.select2({
      width: '100%',
      dropdownAutoWidth: true,
      data: data,
      // Allow raw HTML in option text (for &nbsp; indentation)
      escapeMarkup: function(m) { return m; },
      templateResult: function(d) { return d.text; },
      templateSelection: function(d) { return d.text; }
    });

    // Restore the selected value (Select2 data[] doesn't propagate the selection).
    // change.select2 refreshes the widget alone : a plain change would also run the save
    // handler above and write the unchanged value back on every load of the card
    if (selectedId !== null && selectedId !== '') {
      $sel.val(selectedId).trigger('change.select2');
    }
  });
});

