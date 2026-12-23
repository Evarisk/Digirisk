/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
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
 * \file    js/modules/ticket_setup.js
 * \ingroup digiriskdolibarr
 * \brief   Guided setup of the public ticket interface
 */

'use strict';

/**
 * Init ticket setup JS
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @type {Object}
 */
window.digiriskdolibarr.ticketSetup = {};

/**
 * Last request sent: each change waits for the one before, the parts of the page come back in the order of the changes
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @type {Promise}
 */
window.digiriskdolibarr.ticketSetup.queue = null;

/**
 * Whether a button of the mouse, or a finger, is down: the page is not redrawn under a click
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @type {boolean}
 */
window.digiriskdolibarr.ticketSetup.pointerDown = false;

/**
 * Ticket setup init
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.init = function() {
  if (!$('.ticket-setup').length) {
    return;
  }

  window.digiriskdolibarr.ticketSetup.queue = $.Deferred().resolve().promise();
  window.digiriskdolibarr.ticketSetup.event();
  window.digiriskdolibarr.ticketSetup.sortable();
  window.digiriskdolibarr.ticketSetup.fitPanel();
};

/**
 * Ticket setup events
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.event = function() {
  var setup = window.digiriskdolibarr.ticketSetup;

  $(document).on('pointerdown', function() {
    setup.pointerDown = true;
  });
  $(document).on('pointerup pointercancel', function() {
    setup.pointerDown = false;
  });

  // The form of the declarant
  $(document).on('click', '.ticket-setup [data-category]', setup.select);
  $(document).on('click', '.ticket-setup-add__open', setup.openAdd);
  $(document).on('click', '.ticket-setup-add__save', setup.addCategory);
  $(document).on('keydown', '.ticket-setup-add__input', setup.addKeydown);
  $(document).on('click', '.ticket-setup-field .ticket-setup-choice button', setup.setRequired);
  $(document).on('click', '.ticket-setup-field__remove', setup.removeField);
  $(document).on('click', '.ticket-setup-chip[data-key]', setup.showField);
  $(document).on('click', '.ticket-setup-chip--new, .ticket-setup-newfield__cancel', setup.toggleNewField);
  $(document).on('change', '.ticket-setup-newfield__type', setup.changeFieldType);
  $(document).on('click', '.ticket-setup-newfield__save', setup.addField);

  // The settings
  $(document).on('change', '.ticket-setup [data-option], .ticket-setup [data-global-option]', setup.changeOption);
  $(document).on('change', '.ticket-setup [data-clear]', setup.changeClearable);
  $(document).on('change', '#ticket_setup_recipients', setup.changeRecipients);
  $(document).on('input', '.ticket-setup-panel [data-option="label"]', setup.previewLabel);
  $(document).on('focusin', '.ticket-setup-editable', setup.startEditing);
  $(document).on('focusout', '.ticket-setup-editable', setup.stopEditing);
  $(document).on('paste', '.ticket-setup-editable', setup.pasteText);
  $(document).on('click', '.ticket-setup button[data-color]', setup.changeColor);
  $(document).on('click', '.ticket-setup button[data-picto]', setup.changePicto);
  $(document).on('change', '.ticket-setup-picto-file', setup.uploadPicto);
  $(document).on('click', '.ticket-setup-delete__button', setup.deleteCategory);

  $(window).on('scroll resize', setup.fitPanel);

  $(document).on('click', '.ticket-setup-copy', setup.copyUrl);
  $(document).on('click', function(event) {
    if (!$(event.target).closest('.ticket-setup-qrcode').length) {
      $('.ticket-setup-qrcode').prop('open', false);
    }
  });
};

/**
 * Keep the end of the settings on the screen: they start under the address bar at the top of the page, then higher once
 * it is scrolled
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.fitPanel = function() {
  var $panel = $('.ticket-setup-panel');
  var top    = Math.max($panel[0].getBoundingClientRect().top, parseInt($panel.css('top'), 10) || 0);

  $panel[0].style.setProperty('--ticket-setup-panel-height', Math.max(window.innerHeight - top - 16, 240) + 'px');
};

/**
 * Send a change, then redraw the parts of the page it changed
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @param  {Object}  data      Action and its values
 * @param  {boolean} redrawAll Whether the settings are redrawn too, the form always is
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.send = function(data, redrawAll) {
  var setup  = window.digiriskdolibarr.ticketSetup;
  var $setup = $('.ticket-setup');
  var isFile = data instanceof FormData;
  // The register the change is about is the one shown when it is made, whatever is picked while it waits
  var id     = $setup.attr('data-selected');

  if (isFile) {
    data.append('id', id);
    data.append('token', $setup.data('token'));
  } else {
    data = $.extend({id: id, token: $setup.data('token')}, data);
  }

  setup.queue = setup.queue.then(function() {
    var done = $.Deferred();

    if (data.action !== 'select') {
      $('.ticket-setup-saved').removeClass('ticket-setup-saved--done').text($('.ticket-setup-saved').data('saving-text'));
    }
    $.ajax({
      url: $setup.data('url'),
      type: 'POST',
      data: data,
      dataType: 'json',
      processData: !isFile,
      contentType: isFile ? false : 'application/x-www-form-urlencoded; charset=UTF-8'
    }).done(function(response) {
      setup.whenReleased(function() {
        if (response.success) {
          setup.redraw(response, redrawAll, data.action);
          window.digiriskdolibarr.ticketSetupPreview.update(response);
        }
        setup.showResult(response.success, response.message, data.action === 'select');
        done.resolve();
      });
    }).fail(function() {
      setup.showResult(false, '', false);
      done.resolve();
    });

    return done.promise();
  });
};

/**
 * Wait for the mouse button, or the finger, to be released: an element redrawn in between would lose its click
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @param  {Function} callback Called once released
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.whenReleased = function(callback) {
  if (!window.digiriskdolibarr.ticketSetup.pointerDown) {
    callback();
    return;
  }
  $(document).one('pointerup pointercancel', function() {
    setTimeout(callback, 50);
  });
};

/**
 * Redraw the form, and the settings when asked. What is being typed for a new register, or a new field, is kept: the
 * answer to the change before may come in the middle of it
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @param  {Object}  response  selected, canvas and panel
 * @param  {boolean} redrawAll Whether the settings are redrawn too
 * @param  {string}  action    Change made: the field it added is no longer being typed
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.redraw = function(response, redrawAll, action) {
  var setup     = window.digiriskdolibarr.ticketSetup;
  var $adding   = $('.ticket-setup-add--open');
  var parentId  = $adding.data('parent');
  var typed     = $adding.find('.ticket-setup-add__input').val();
  var focused   = document.activeElement;
  var $newField = action === 'addField' ? $() : $('.ticket-setup-newfield').not('[hidden]').detach();

  $('.ticket-setup-canvas').html(response.canvas);
  setup.sortable();
  if ($newField.length) {
    $('.ticket-setup-newfield').replaceWith($newField);
    if ($.contains($newField[0], focused)) {
      $(focused).trigger('focus');
    }
  }
  if (parentId && typed !== undefined) {
    var $add = $('.ticket-setup-add').filter(function() {
      return $(this).data('parent') === parentId;
    });
    setup.openAdd.call($add.find('.ticket-setup-add__open')[0]);
    $add.find('.ticket-setup-add__input').val(typed);
  }

  if (redrawAll) {
    $('.ticket-setup-panel').html(response.panel);
    if (parseInt($('.ticket-setup').attr('data-selected'), 10) !== response.selected) {
      $('.ticket-setup-panel').scrollTop(0);
    }
    $('.ticket-setup').attr('data-selected', response.selected);

    // The page comes back on the same register when it is reloaded
    var url = new URL(window.location.href);
    url.searchParams.set('id', response.selected);
    window.history.replaceState(null, '', url);
  }
};

/**
 * Say whether the change is saved, with the reason of a refusal
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @param  {boolean} success Whether the change is saved
 * @param  {string}  message Reason of the refusal
 * @param  {boolean} quiet   Nothing to say: no change was asked
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.showResult = function(success, message, quiet) {
  var $saved = $('.ticket-setup-saved');

  if (!success) {
    $saved.text('');
    $.jnotify(message || $('.ticket-setup').data('text-error'), 'error', true);
    return;
  }
  if (!quiet) {
    $saved.addClass('ticket-setup-saved--done').text($saved.data('saved-text'));
  }
};

/**
 * Show a register, one of its choices, or the settings common to every register
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.select = function() {
  window.digiriskdolibarr.ticketSetup.send({action: 'select', id: $(this).data('category')}, true);
};

/**
 * Open the input of the name of a new register, or of a new choice
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.openAdd = function() {
  var $add = $(this).closest('.ticket-setup-add');

  $add.addClass('ticket-setup-add--open');
  $add.find('.ticket-setup-add__open').prop('hidden', true);
  $add.find('.ticket-setup-add__form').prop('hidden', false);
  $add.find('.ticket-setup-add__input').trigger('focus');
};

/**
 * Enter adds the register, Escape gives up
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @param  {Event} event Keydown event
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.addKeydown = function(event) {
  if (event.key === 'Enter') {
    event.preventDefault();
    window.digiriskdolibarr.ticketSetup.addCategory.call(this);
  } else if (event.key === 'Escape') {
    var $add = $(this).closest('.ticket-setup-add').removeClass('ticket-setup-add--open');
    $(this).val('');
    $add.find('.ticket-setup-add__form').prop('hidden', true);
    $add.find('.ticket-setup-add__open').prop('hidden', false).trigger('focus');
  }
};

/**
 * Add a register, or a choice under the register shown
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.addCategory = function() {
  var $add  = $(this).closest('.ticket-setup-add');
  var label = $add.find('.ticket-setup-add__input').val().trim();

  if (!label) {
    $add.find('.ticket-setup-add__input').trigger('focus');
    return;
  }
  $add.removeClass('ticket-setup-add--open');
  window.digiriskdolibarr.ticketSetup.send({action: 'addCategory', parent: $add.data('parent'), label: label}, true);
};

/**
 * Make a field required, or optional
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.setRequired = function() {
  if ($(this).attr('aria-pressed') === 'true') {
    return;
  }
  window.digiriskdolibarr.ticketSetup.send({action: 'setField', key: $(this).closest('.ticket-setup-field').data('key'), state: $(this).data('state')}, false);
};

/**
 * Take a field away from the form
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.removeField = function() {
  window.digiriskdolibarr.ticketSetup.send({action: 'setField', key: $(this).closest('.ticket-setup-field').data('key'), state: 'hidden'}, false);
};

/**
 * Show a field in the form
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.showField = function() {
  window.digiriskdolibarr.ticketSetup.send({action: 'setField', key: $(this).data('key'), state: 'optional'}, false);
};

/**
 * Open or close the creation of a field
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.toggleNewField = function() {
  var $newField = $('.ticket-setup-newfield');

  $newField.prop('hidden', !$newField.prop('hidden'));
  if (!$newField.prop('hidden')) {
    $newField.find('.ticket-setup-newfield__label').trigger('focus');
  }
};

/**
 * Only a list asks for its choices
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.changeFieldType = function() {
  $('.ticket-setup-newfield__choices').prop('hidden', $(this).val() !== 'select');
};

/**
 * Add a field that does not exist yet
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.addField = function() {
  var $newField = $(this).closest('.ticket-setup-newfield');

  window.digiriskdolibarr.ticketSetup.send({
    action: 'addField',
    label: $newField.find('.ticket-setup-newfield__label').val(),
    type: $newField.find('.ticket-setup-newfield__type').val(),
    values: $newField.find('.ticket-setup-newfield__values').val()
  }, false);
};

/**
 * Let the fields be dragged by their handle
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.sortable = function() {
  $('.ticket-setup-fields').sortable({
    items: '.ticket-setup-field[data-key]',
    handle: '.ticket-setup-field__grip',
    axis: 'y',
    tolerance: 'pointer',
    placeholder: 'ticket-setup-field ticket-setup-field--placeholder',
    update: function() {
      var keys = $(this).find('.ticket-setup-field[data-key]').map(function() {
        return $(this).data('key');
      }).get();
      window.digiriskdolibarr.ticketSetup.send({action: 'setOrder', keys: keys}, false);
    }
  });
};

/**
 * Save a setting: a text, a list or a switch. The switch of a section unfolds it
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.changeOption = function() {
  var $input = $(this);
  if ($input.hasClass('ticket-setup-editable')) {
    return;
  }

  var value = $input.is(':checkbox') ? ($input.prop('checked') ? 1 : 0) : $input.val();
  if ($input.hasClass('ticket-setup-switch')) {
    $input.closest('.ticket-setup-section').toggleClass('ticket-setup-section--on', value === 1);
    $input.closest('.ticket-setup-bar').toggleClass('ticket-setup-bar--closed', value === 0);
  }
  window.digiriskdolibarr.ticketSetup.sendOption($input, value);
};

/**
 * Send the value of a setting
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @param  {jQuery}          $input Element of the setting
 * @param  {string|number}   value  Value
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.sendOption = function($input, value) {
  var isGlobal = $input.is('[data-global-option]');

  window.digiriskdolibarr.ticketSetup.send({
    action: isGlobal ? 'setGlobalOption' : 'setOption',
    option: isGlobal ? $input.data('global-option') : $input.data('option'),
    value: value
  }, false);
};

/**
 * A section without a switch of its own in the configuration is on while it holds something: switched off it is
 * emptied, switched on again it gets back what it held
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.changeClearable = function() {
  var setup    = window.digiriskdolibarr.ticketSetup;
  var isOn     = $(this).prop('checked');
  var $section = $(this).closest('.ticket-setup-section').toggleClass('ticket-setup-section--on', isOn);

  $.each($(this).data('clear').split(','), function(index, option) {
    var $input = $section.find('[data-option="' + option + '"], [data-global-option="' + option + '"]');
    if (option === 'recipients') {
      var recipients = $('#ticket_setup_recipients').val() || [];
      // Switched off, it also drops the template picked for the recipients of the category above
      if (recipients.length || !isOn) {
        setup.send({action: 'setOption', option: option, value: isOn ? recipients : ['']}, false);
      }
      return;
    }

    var value = $input.hasClass('ticket-setup-editable') ? setup.editableValue($input) : $input.val();
    if (value) {
      setup.sendOption($input, isOn ? value : '');
    }
  });
};

/**
 * Save the people told by email
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.changeRecipients = function() {
  // An empty array is not posted at all
  window.digiriskdolibarr.ticketSetup.send({action: 'setOption', option: 'recipients', value: ($(this).val() || []).length ? $(this).val() : ['']}, false);
};

/**
 * Show the name on its button while it is typed
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.previewLabel = function() {
  $('.ticket-setup-tile--selected .ticket-setup-tile__label, .ticket-setup-panel__title').text($(this).val());
};

/**
 * HTML of a text edited in place, empty when there is nothing to read in it
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @param  {jQuery} $editable Text
 * @return {string}           HTML
 */
window.digiriskdolibarr.ticketSetup.editableValue = function($editable) {
  return $editable.text().trim() || $editable.find('img').length ? $editable.html().trim() : '';
};

/**
 * Keep the text as it was, to save it only when it changed
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.startEditing = function() {
  $(this).data('before', window.digiriskdolibarr.ticketSetup.editableValue($(this)));
};

/**
 * Save a text edited in place once it is left
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.stopEditing = function() {
  var value = window.digiriskdolibarr.ticketSetup.editableValue($(this));

  if (!value) {
    // The line break the browser leaves in an emptied text would hide its placeholder
    $(this).empty();
  }
  if (value !== $(this).data('before')) {
    window.digiriskdolibarr.ticketSetup.sendOption($(this), value);
  }
};

/**
 * Paste the text alone, without the styles of the document it comes from
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @param  {Event} event Paste event
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.pasteText = function(event) {
  event.preventDefault();
  document.execCommand('insertText', false, event.originalEvent.clipboardData.getData('text/plain'));
};

/**
 * Change the color of a register
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.changeColor = function() {
  $('.ticket-setup-color').removeClass('ticket-setup-color--selected');
  $(this).addClass('ticket-setup-color--selected');
  window.digiriskdolibarr.ticketSetup.send({action: 'setOption', option: 'color', value: $(this).data('color')}, false);
};

/**
 * Give a register one of the pictograms of the module, or none
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.changePicto = function() {
  window.digiriskdolibarr.ticketSetup.send({action: 'setPicto', picto: $(this).data('picto')}, true);
};

/**
 * Give a register an image of the computer
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.uploadPicto = function() {
  if (!this.files.length) {
    return;
  }
  var data = new FormData();
  data.append('action', 'uploadPicto');
  data.append('picto', this.files[0]);
  window.digiriskdolibarr.ticketSetup.send(data, true);
};

/**
 * Delete a register, or one of its choices
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.deleteCategory = function() {
  if (window.confirm($(this).data('confirm'))) {
    window.digiriskdolibarr.ticketSetup.send({action: 'deleteCategory'}, true);
  }
};

/**
 * Copy the address of the public interface
 *
 * @memberof DigiriskDolibarr_TicketSetup
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetup.copyUrl = function() {
  var $label = $(this).find('span');
  var text   = $label.text();
  var $input = $('<input type="text" readonly>').val($(this).data('copy')).appendTo('body');

  // The clipboard API only answers on HTTPS, which an intranet does not always have
  $input[0].select();
  document.execCommand('copy');
  $input.remove();

  if (text !== $(this).data('copied-text')) {
    $label.text($(this).data('copied-text'));
    setTimeout(function() {
      $label.text(text);
    }, 1500);
  }
};
