/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    js/modules/ticket_conversation.js
 * \ingroup digiriskdolibarr
 * \brief   Ticket conversation thread + composer (card ticket_card.php).
 */

'use strict';

window.digiriskdolibarr.ticketConversation = {};

/**
 * Init.
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.init = function() {
  window.digiriskdolibarr.ticketConversation.event();
  $(window.digiriskdolibarr.ticketConversation.openAskedComposer);
};

/**
 * Event bindings (delegated).
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.event = function() {
  $(document).on('click',   '.dtc-conversation .dtc-composer__tab', window.digiriskdolibarr.ticketConversation.switchMode);
  $(document).on('click',   '.dtc-conversation [data-thread-send]', window.digiriskdolibarr.ticketConversation.send);
  $(document).on('click',   '.digirisk-ticket-card [data-dtc-composer]', window.digiriskdolibarr.ticketConversation.openComposerButton);
  $(document).on('keydown', '.dtc-conversation .dtc-chip-input',    window.digiriskdolibarr.ticketConversation.chipKeydown);
  $(document).on('change',  '.dtc-conversation .dtc-chip-input',    window.digiriskdolibarr.ticketConversation.chipChange);
  $(document).on('change',  '.dtc-conversation .dtc-model-select',  window.digiriskdolibarr.ticketConversation.changeTemplate);
  $(document).on('change',  '.digirisk-ticket-card .dtc-property-select', window.digiriskdolibarr.ticketConversation.saveProperty);
  $(document).on('saturne:ticketCardRefreshed',                     window.digiriskdolibarr.ticketConversation.reloadCard);
  $(document).on('click',   '.dtc-conversation [data-chip-remove]', window.digiriskdolibarr.ticketConversation.chipRemove);
  $(document).on('click',   '.dtc-conversation .dtc-attach-btn',    window.digiriskdolibarr.ticketConversation.openFilePicker);
  $(document).on('change',  '.dtc-conversation .dtc-file-input',    window.digiriskdolibarr.ticketConversation.onFileInput);
  $(document).on('click',   '.dtc-conversation [data-file-remove]', window.digiriskdolibarr.ticketConversation.removeFile);
  $(document).on('dragover', '.dtc-composer',                       window.digiriskdolibarr.ticketConversation.onDragOver);
  $(document).on('dragleave', '.dtc-composer',                      window.digiriskdolibarr.ticketConversation.onDragLeave);
  $(document).on('drop',    '.dtc-composer',                        window.digiriskdolibarr.ticketConversation.onDrop);
  $(document).on('click',   '.dtc-conversation [data-dtc-edit]',    window.digiriskdolibarr.ticketConversation.editMessage);
  $(document).on('click',   '.dtc-conversation [data-dtc-delete]',  window.digiriskdolibarr.ticketConversation.deleteMessage);
  $(document).on('click',   '.dtc-conversation [data-dtc-quote]',   window.digiriskdolibarr.ticketConversation.quoteMessage);
  $(document).on('click',   '.dtc-conversation .dtc-edit-save',     window.digiriskdolibarr.ticketConversation.saveEdit);
  $(document).on('click',   '.dtc-conversation .dtc-edit-cancel',   window.digiriskdolibarr.ticketConversation.cancelEdit);
  $(document).on('keydown', '.dtc-conversation',                    window.digiriskdolibarr.ticketConversation.ctrlEnter);
};

/**
 * Inline-edit a message (author-only): swap the body for a textarea.
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.editMessage = function() {
  var $body = $(this).closest('.dtc-msg').find('.dtc-msg__body');
  if ($body.find('textarea').length) {
    return;
  }
  var current = $body.text().trim();
  $body.data('orig', $body.html());
  $body.html('<textarea class="dtc-edit-area"></textarea><div class="dtc-edit-actions"><button type="button" class="dtc-edit-save"><i class="fas fa-check"></i></button><button type="button" class="dtc-edit-cancel"><i class="fas fa-times"></i></button></div>');
  $body.find('textarea').val(current).trigger('focus');
};

/**
 * Save an inline message edit.
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.saveEdit = function() {
  var $card = $('.dtc-conversation');
  var $msg  = $(this).closest('.dtc-msg');
  var $body = $msg.find('.dtc-msg__body');
  var val   = $body.find('textarea').val();
  $.ajax({
    url: $card.data('url') + '?action=edit_message_ajax&id=' + $card.data('ticket-id') + '&token=' + window.saturne.toolbox.getToken(),
    type: 'POST',
    dataType: 'json',
    data: { message_id: $msg.data('msg-id'), body: val },
    success: function(resp) {
      if (resp && resp.success) {
        $body.html(resp.body_html);
      } else {
        $body.html($body.data('orig'));
        $.jnotify((resp && resp.message) || 'Error', 'error');
      }
    },
    error: function() {
      $body.html($body.data('orig'));
    }
  });
};

/**
 * Cancel an inline message edit.
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.cancelEdit = function() {
  var $body = $(this).closest('.dtc-msg__body');
  $body.html($body.data('orig'));
};

/**
 * Delete a message (author-only, confirmed).
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.deleteMessage = function() {
  var $card = $('.dtc-conversation');
  var $msg  = $(this).closest('.dtc-msg');
  if (!window.confirm($card.data('lang-confirm-delete') || 'Supprimer ce message ?')) {
    return;
  }
  $.ajax({
    url: $card.data('url') + '?action=delete_message_ajax&id=' + $card.data('ticket-id') + '&token=' + window.saturne.toolbox.getToken(),
    type: 'POST',
    dataType: 'json',
    data: { message_id: $msg.data('msg-id') },
    success: function(resp) {
      if (resp && resp.success) {
        $msg.slideUp(150, function() { $(this).remove(); });
      } else {
        $.jnotify((resp && resp.message) || 'Error', 'error');
      }
    }
  });
};

/**
 * Quote a message into the composer.
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.quoteMessage = function() {
  var $msg   = $(this).closest('.dtc-msg');
  var text   = $msg.find('.dtc-msg__body').text().trim();
  var author = $msg.find('.dtc-msg__author').text().trim();
  var safe   = $('<div>').text('« ' + author + ' : ' + text + ' »').html();
  var quoteHtml = '<p><em>' + safe + '</em></p><p><br></p>';
  if (typeof CKEDITOR !== 'undefined' && CKEDITOR.instances && CKEDITOR.instances.dtc_body) {
    var ed = CKEDITOR.instances.dtc_body;
    ed.setData(ed.getData() + quoteHtml);
    ed.focus();
  } else {
    var $ta = $('#dtc_body');
    $ta.val('> ' + author + ' : ' + text + '\n' + ($ta.val() || ''));
  }
};

/**
 * Open the hidden file picker.
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.openFilePicker = function() {
  $(this).closest('.dtc-composer').find('.dtc-file-input').trigger('click');
};

/**
 * Handle file input selection.
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.onFileInput = function() {
  var $form = $(this).closest('.dtc-composer');
  window.digiriskdolibarr.ticketConversation.addFiles($form, this.files);
  $(this).val('');
};

/**
 * Drag helpers.
 *
 * @param  {Object} event Drag event.
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.onDragOver = function(event) {
  event.preventDefault();
  $(this).addClass('dtc-composer--dragover');
};
window.digiriskdolibarr.ticketConversation.onDragLeave = function() {
  $(this).removeClass('dtc-composer--dragover');
};
window.digiriskdolibarr.ticketConversation.onDrop = function(event) {
  event.preventDefault();
  $(this).removeClass('dtc-composer--dragover');
  var dt = event.originalEvent && event.originalEvent.dataTransfer;
  if (dt && dt.files && dt.files.length) {
    window.digiriskdolibarr.ticketConversation.addFiles($(this), dt.files);
  }
};

/**
 * Append files to the composer's pending list.
 *
 * @param  {jQuery}   $form    Composer form.
 * @param  {FileList} fileList Files to add.
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.addFiles = function($form, fileList) {
  var files = $form.data('dtcFiles') || [];
  for (var i = 0; i < fileList.length; i++) {
    files.push(fileList[i]);
  }
  $form.data('dtcFiles', files);
  window.digiriskdolibarr.ticketConversation.renderFiles($form);
};

/**
 * Render the pending file list.
 *
 * @param  {jQuery} $form Composer form.
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.renderFiles = function($form) {
  var files = $form.data('dtcFiles') || [];
  var $list = $form.find('.dtc-file-list');
  $list.empty();
  files.forEach(function(f, idx) {
    $list.append('<span class="dtc-file"><i class="fas fa-paperclip"></i> ' + $('<div>').text(f.name).html() + ' <button type="button" data-file-remove="' + idx + '">&times;</button></span>');
  });
};

/**
 * Remove a pending file.
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.removeFile = function() {
  var $form = $(this).closest('.dtc-composer');
  var idx = parseInt($(this).data('file-remove'), 10);
  var files = $form.data('dtcFiles') || [];
  files.splice(idx, 1);
  $form.data('dtcFiles', files);
  window.digiriskdolibarr.ticketConversation.renderFiles($form);
};

/**
 * Open the composer asked for by the page: by the address (composer=public|internal), or on the mail by the setup.
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.openAskedComposer = function() {
  var $form = $('.dtc-conversation .dtc-composer');
  if (!$form.length) {
    return;
  }
  if ($form.attr('data-dtc-asked')) {
    window.digiriskdolibarr.ticketConversation.openComposer($form.attr('data-dtc-asked'));
  } else if ($form.attr('data-mode') === 'public') {
    window.digiriskdolibarr.ticketConversation.loadDefaultTemplate($form);
  }
};

/**
 * Open the composer from a button of the card.
 *
 * @param  {Object} event Click event.
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.openComposerButton = function(event) {
  if (!$('.dtc-conversation .dtc-composer').length) {
    return;
  }
  event.preventDefault();
  window.digiriskdolibarr.ticketConversation.openComposer($(this).attr('data-dtc-composer'));
};

/**
 * Switch the composer to a mode, bring it on screen and put the cursor in the message.
 *
 * @param  {string} mode 'internal' or 'public'.
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.openComposer = function(mode) {
  var $form = $('.dtc-conversation .dtc-composer');
  $form.find('.dtc-composer__tab[data-mode="' + mode + '"]').trigger('click');
  $form[0].scrollIntoView({ block: 'center' });

  var editor = window.digiriskdolibarr.ticketConversation.getEditor();
  if (editor && editor.status === 'ready') {
    editor.focus();
  } else if (editor) {
    editor.on('instanceReady', function() { editor.focus(); });
  } else {
    $('#dtc_body').trigger('focus');
  }
};

/**
 * Bare address of a recipient typed "Name <address>" or "address".
 *
 * @param  {string} recipient Recipient.
 * @return {string}           Address, empty when it does not look like one.
 */
window.digiriskdolibarr.ticketConversation.recipientAddress = function(recipient) {
  var match   = /<([^<>]+)>\s*$/.exec(recipient);
  var address = $.trim(match ? match[1] : recipient);
  return /^[^\s@<>,;]+@[^\s@<>,;]+\.[^\s@<>,;]+$/.test(address) ? address : '';
};

/**
 * Add a recipient to a field, unless it is already there.
 *
 * @param  {jQuery} $field    Recipient field (.dtc-recipients).
 * @param  {string} recipient Recipient, "Name <address>" or "address".
 * @return {boolean}          False when the recipient is not a valid address.
 */
window.digiriskdolibarr.ticketConversation.addChip = function($field, recipient) {
  var address = window.digiriskdolibarr.ticketConversation.recipientAddress(recipient);
  if (address === '') {
    return false;
  }
  var isKnown = $field.find('.dtc-chip').filter(function() {
    return String($(this).attr('data-value')).toLowerCase() === address.toLowerCase();
  }).length > 0;
  if (!isKnown) {
    var $chip = $('<span class="dtc-chip"></span>').attr({ 'data-value': address, title: address }).text(recipient + ' ');
    $chip.append('<button type="button" data-chip-remove>&times;</button>');
    $field.find('.dtc-chips').append($chip);
  }
  return true;
};

/**
 * Turn what is typed in a recipient field into chips, the ones that are no address stay in the field.
 *
 * @param  {jQuery}  $input Recipient input.
 * @return {boolean}        False when something typed is not a valid address.
 */
window.digiriskdolibarr.ticketConversation.flushChipInput = function($input) {
  var invalid = [];
  String($input.val() || '').split(/[,;]/).forEach(function(recipient) {
    recipient = $.trim(recipient);
    if (recipient !== '' && !window.digiriskdolibarr.ticketConversation.addChip($input.closest('.dtc-recipients'), recipient)) {
      invalid.push(recipient);
    }
  });
  $input.val(invalid.join(', '));
  if (invalid.length) {
    var message = String($input.closest('.dtc-composer').attr('data-dtc-invalid-recipient')) + ' ' + invalid.join(', ');
    $.jnotify($('<div>').text(message).html(), 'error');
  }
  return invalid.length === 0;
};

/**
 * Add the recipient typed on Enter, comma or semicolon.
 *
 * @param  {Object} event Keydown event.
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.chipKeydown = function(event) {
  if (event.key === 'Enter' || event.key === ',' || event.key === ';') {
    event.preventDefault();
    event.stopPropagation();
    window.digiriskdolibarr.ticketConversation.flushChipInput($(this));
  }
};

/**
 * Add the recipient picked in the suggestions, or typed, when the field is left.
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.chipChange = function() {
  window.digiriskdolibarr.ticketConversation.flushChipInput($(this));
};

/**
 * Remove a recipient chip.
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.chipRemove = function() {
  $(this).closest('.dtc-chip').remove();
};

/**
 * Collect the recipient chip values for a given target (to/cc).
 *
 * @param  {jQuery} $form  Composer form.
 * @param  {string} target 'to' or 'cc'.
 * @return {Array}         Recipient strings.
 */
window.digiriskdolibarr.ticketConversation.collectRecipients = function($form, target) {
  return $form.find('.dtc-recipients[data-target="' + target + '"] .dtc-chip').map(function() {
    return $(this).attr('data-value');
  }).get();
};

/**
 * Template picked in the list of the composer.
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.changeTemplate = function() {
  var $select    = $(this);
  var $form      = $select.closest('.dtc-composer');
  var templateId = parseInt($select.val(), 10) || 0;
  // The text of the last template, left as it was, is replaced without asking
  var isOwnText  = !window.digiriskdolibarr.ticketConversation.isBodyEmpty() && window.digiriskdolibarr.ticketConversation.getBody() !== $form.data('dtcTemplateBody');
  if (templateId > 0 && isOwnText && !window.confirm($form.attr('data-dtc-replace-by-template'))) {
    $select.val(String($form.data('dtcTemplateId') || 0));
    return;
  }
  window.digiriskdolibarr.ticketConversation.loadTemplate($form, templateId);
};

/**
 * Fill an empty message with the template marked as default, as the native mail form does.
 *
 * @param  {jQuery} $form Composer form.
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.loadDefaultTemplate = function($form) {
  var templateId = parseInt($form.attr('data-dtc-default-template'), 10) || 0;
  if (templateId <= 0 || $form.data('dtcDefaultLoaded') || !window.digiriskdolibarr.ticketConversation.isBodyEmpty()) {
    return;
  }
  $form.data('dtcDefaultLoaded', true);
  $form.find('.dtc-model-select').val(String(templateId));
  window.digiriskdolibarr.ticketConversation.loadTemplate($form, templateId);
};

/**
 * Read a template, its variables replaced by the values of the ticket, and fill the mail with it.
 *
 * @param  {jQuery} $form      Composer form.
 * @param  {number} templateId Template, 0 for none.
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.loadTemplate = function($form, templateId) {
  // A template brings its own introduction, the one of the setup is left out of the mail
  $form.data('dtcTemplateId', templateId);
  $form.find('.dtc-mail-frame--intro').toggle(templateId === 0);
  if (templateId === 0) {
    return;
  }

  var $card = $form.closest('.dtc-conversation');
  $.ajax({
    url: $card.data('url') + '?action=load_mail_model_ajax&id=' + $card.data('ticket-id') + '&token=' + window.saturne.toolbox.getToken(),
    type: 'POST',
    dataType: 'json',
    data: { model_id: templateId },
    success: function(resp) {
      if (!resp || !resp.success) {
        $.jnotify((resp && resp.message) || 'Error', 'error');
        return;
      }
      if (resp.subject) {
        $form.find('[name="subject"]').val(resp.subject);
      }
      (resp.cc || []).forEach(function(address) {
        window.digiriskdolibarr.ticketConversation.addChip($form.find('.dtc-recipients[data-target="cc"]'), address);
      });
      window.digiriskdolibarr.ticketConversation.setBody(resp.body, function() {
        $form.data('dtcTemplateBody', window.digiriskdolibarr.ticketConversation.getBody());
      });
    },
    error: function() {
      $.jnotify('Error', 'error');
    }
  });
};

/**
 * Save the type, the group or the severity picked on the card.
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.saveProperty = function() {
  var $select   = $(this);
  var $property = $select.closest('.dtc-property');
  $select.prop('disabled', true);
  $.ajax({
    url: $property.attr('data-url') + '&action=setproperty_ajax&token=' + window.saturne.toolbox.getToken(),
    type: 'POST',
    dataType: 'json',
    data: { property: $property.attr('data-property'), value: $select.val() },
    success: function(resp) {
      $select.prop('disabled', false);
      if (!resp || !resp.success) {
        $.jnotify((resp && resp.message) || 'Error', 'error');
        return;
      }
      $property.addClass('is-saved');
      window.setTimeout(function() { $property.removeClass('is-saved'); }, 1200);
    },
    error: function() {
      $select.prop('disabled', false);
      $.jnotify('Error', 'error');
    }
  });
};

/**
 * Read the card again once Saturne has traced a quick event: the conversation and the recent events show it.
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.reloadCard = function() {
  if ($('.digirisk-ticket-card .dtc-conversation').length) {
    window.location.reload();
  }
};

/**
 * Toggle the composer between internal note and public message.
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.switchMode = function() {
  var $tab  = $(this);
  var $form = $tab.closest('.dtc-composer');
  var mode  = $tab.data('mode');
  $form.attr('data-mode', mode).removeClass('dtc-composer--internal dtc-composer--public').addClass('dtc-composer--' + mode);
  $form.find('.dtc-composer__tab').removeClass('is-active');
  $tab.addClass('is-active');
  $form.find('.dtc-composer__public').toggle(mode === 'public');
  // select2 sized the placeholder of the ticket files while the panel was hidden: 0 px, the empty field showed nothing
  $form.find('#dtc_linked_files').trigger('change.select2');
  $form.find('.dtc-composer__mentions').toggle(mode === 'internal');
  var label = (mode === 'public') ? ($form.data('lang-send') || 'Send') : ($form.data('lang-savenote') || 'Save');
  $form.find('.dtc-composer__send-label').text(label);
  if (mode === 'public') {
    window.digiriskdolibarr.ticketConversation.loadDefaultTemplate($form);
  }
};

/**
 * Rich text editor of the message.
 *
 * @return {Object|null} CKEditor instance, null when the message is a plain textarea.
 */
window.digiriskdolibarr.ticketConversation.getEditor = function() {
  return (typeof CKEDITOR !== 'undefined' && CKEDITOR.instances && CKEDITOR.instances.dtc_body) || null;
};

/**
 * Read the CKEditor (or fallback textarea) body value.
 *
 * @return {string} HTML body.
 */
window.digiriskdolibarr.ticketConversation.getBody = function() {
  var editor = window.digiriskdolibarr.ticketConversation.getEditor();
  return editor ? editor.getData() : ($('#dtc_body').val() || '');
};

/**
 * Replace the body.
 *
 * @param  {string}   body     HTML body.
 * @param  {Function} callback Called once the editor has it, optional.
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.setBody = function(body, callback) {
  var editor = window.digiriskdolibarr.ticketConversation.getEditor();
  $('#dtc_body').val(body);
  if (editor) {
    editor.setData(body, { callback: callback });
  } else if (callback) {
    callback();
  }
};

/**
 * Tell whether the message holds neither text nor image.
 *
 * @return {boolean}
 */
window.digiriskdolibarr.ticketConversation.isBodyEmpty = function() {
  var $body = $('<div>').append($.parseHTML(window.digiriskdolibarr.ticketConversation.getBody()));
  return $.trim($body.text()) === '' && $body.find('img').length === 0;
};

/**
 * Clear the composer body.
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.clearBody = function() {
  window.digiriskdolibarr.ticketConversation.setBody('');
};

/**
 * Post the composed message (AJAX), append the returned bubble.
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.send = function() {
  var $card = $('.dtc-conversation');
  var $form = $card.find('.dtc-composer');
  if ($form.length === 0) {
    return;
  }
  var mode = $form.attr('data-mode');
  var body = window.digiriskdolibarr.ticketConversation.getBody();
  if (window.digiriskdolibarr.ticketConversation.isBodyEmpty() || $form.find('[data-thread-send]').prop('disabled')) {
    return;
  }
  if (mode === 'public') {
    // A recipient typed but not confirmed is one of the mail, an address mistyped stops it
    var isValid = $form.find('.dtc-chip-input').map(function() {
      return window.digiriskdolibarr.ticketConversation.flushChipInput($(this));
    }).get().every(Boolean);
    if (!isValid || (!$form.find('.dtc-recipients .dtc-chip').length && !window.confirm($form.attr('data-dtc-no-recipient')))) {
      return;
    }
  }
  var data = {
    body: body,
    // The subject belongs to the mail: a note keeps the one of the ticket
    subject: (mode === 'public') ? ($form.find('[name="subject"]').val() || '') : '',
    private: (mode === 'public') ? 0 : 1
  };
  if (mode === 'public') {
    data.to = window.digiriskdolibarr.ticketConversation.collectRecipients($form, 'to');
    data.cc = window.digiriskdolibarr.ticketConversation.collectRecipients($form, 'cc');
    data.model_id = $form.find('[name="model_id"]').val() || 0;
    data.linked_files = $form.find('#dtc_linked_files').val() || [];
    data.linked_files_as_links = $form.find('#dtc_linked_files_as_links').is(':checked') ? 1 : 0;
  } else {
    data.mentions = $form.find('#dtc_mentions').val() || [];
  }
  var files = $form.data('dtcFiles') || [];
  var $btn  = $form.find('[data-thread-send]');
  var url   = $card.data('url') + '?action=post_message_ajax&id=' + $card.data('ticket-id') + '&token=' + window.saturne.toolbox.getToken();
  var ajaxOpts = {
    url: url,
    type: 'POST',
    dataType: 'json',
    success: function(resp) {
      if (resp && resp.success && resp.reload) {
        // The answer changed the status of the ticket: its message waits in the page read again
        window.location.href = $card.data('url') + '?id=' + $card.data('ticket-id');
        return;
      }
      $btn.prop('disabled', false);
      if (!resp || !resp.success) {
        $.jnotify((resp && resp.message) || 'Error', 'error');
        return;
      }
      $card.find('.dtc-thread__empty').remove();
      $card.find('.dtc-thread').append(resp.bubble);
      window.digiriskdolibarr.ticketConversation.clearBody();
      $form.removeData('dtcFiles');
      window.digiriskdolibarr.ticketConversation.renderFiles($form);
      $form.find('#dtc_linked_files').val(null).trigger('change');
      $form.find('#dtc_linked_files_as_links').prop('checked', false);
      $form.find('.dtc-model-select').val('0');
      window.digiriskdolibarr.ticketConversation.loadTemplate($form, 0);
      window.digiriskdolibarr.ticketConversation.scrollBottom();
      if (resp.type === 'errors') {
        $.jnotify(resp.message, 'error', true);
      } else {
        $.jnotify(resp.message, resp.type === 'warnings' ? 'warning' : 'success');
      }
    },
    error: function() {
      $btn.prop('disabled', false);
      $.jnotify('Error', 'error');
    }
  };
  if (files.length > 0) {
    var fd = new FormData();
    fd.append('body', data.body);
    fd.append('subject', data.subject);
    fd.append('private', data.private);
    (data.to || []).forEach(function(t) { fd.append('to[]', t); });
    (data.cc || []).forEach(function(c) { fd.append('cc[]', c); });
    (data.mentions || []).forEach(function(m) { fd.append('mentions[]', m); });
    (data.linked_files || []).forEach(function(l) { fd.append('linked_files[]', l); });
    fd.append('linked_files_as_links', data.linked_files_as_links || 0);
    fd.append('model_id', data.model_id || 0);
    files.forEach(function(f) { fd.append('files[]', f); });
    ajaxOpts.data = fd;
    ajaxOpts.processData = false;
    ajaxOpts.contentType = false;
  } else {
    ajaxOpts.data = data;
  }
  $btn.prop('disabled', true);
  $.ajax(ajaxOpts);
};

/**
 * Scroll the thread to the bottom (latest message).
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.scrollBottom = function() {
  var el = $('.dtc-conversation .dtc-thread')[0];
  if (el) {
    el.scrollTop = el.scrollHeight;
  }
};

/**
 * Ctrl/Cmd+Enter sends the message.
 *
 * @param  {Object} event Keydown event.
 * @return {void}
 */
window.digiriskdolibarr.ticketConversation.ctrlEnter = function(event) {
  if ((event.ctrlKey || event.metaKey) && (event.key === 'Enter' || event.keyCode === 13)) {
    event.preventDefault();
    window.digiriskdolibarr.ticketConversation.send();
  }
};
