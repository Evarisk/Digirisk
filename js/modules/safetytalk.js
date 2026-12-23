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
 * \file    js/modules/safetytalk.js
 * \ingroup digiriskdolibarr
 * \brief   Safety talks of the mobile application: theme tiles, people of a cycle, and around the media
 *          block of Saturne, the videos and documents sent in pieces and the content of the spread refreshed.
 */

'use strict';

/**
 * Init the safetytalk object and its mandatory "init" method.
 */
window.digiriskdolibarr.safetytalk = {};

/**
 * Guard so the delegated events are attached exactly once.
 */
window.digiriskdolibarr.safetytalk.bound = false;

/**
 * Files waiting to be sent in pieces, and whether a sending is running, from the first piece to the refreshed
 * block.
 */
window.digiriskdolibarr.safetytalk.uploadQueue = [];
window.digiriskdolibarr.safetytalk.uploading   = false;

/**
 * Automatically called by the DigiriskDolibarr library.
 *
 * @return {void}
 */
window.digiriskdolibarr.safetytalk.init = function() {
    window.digiriskdolibarr.safetytalk.event();
};

/**
 * All the events of the safety talk screens.
 *
 * @return {void}
 */
window.digiriskdolibarr.safetytalk.event = function() {
    if (window.digiriskdolibarr.safetytalk.bound) {
        return;
    }
    window.digiriskdolibarr.safetytalk.bound = true;

    $(document).on('click', '.digirisk-safetytalk-theme', window.digiriskdolibarr.safetytalk.selectTheme);
    $(document).on('input', '.digirisk-safetytalk-theme-search input', window.digiriskdolibarr.safetytalk.filterThemes);
    $(document).on('keydown', '.digirisk-safetytalk-theme-search input', window.digiriskdolibarr.safetytalk.searchThemeKeys);
    $(document).on('click', '.digirisk-safetytalk-guest-add', window.digiriskdolibarr.safetytalk.addGuest);
    $(document).on('click', '.digirisk-safetytalk-guest-remove', window.digiriskdolibarr.safetytalk.removeGuest);
    $(document).on('input focusout', '.digirisk-safetytalk-email', window.digiriskdolibarr.safetytalk.checkEmail);
    $(document).on('submit', '.digirisk-safetytalk-form, .digirisk-safetytalk-person-form', window.digiriskdolibarr.safetytalk.checkEmails);
    $(document).on('submit', '.digirisk-safetytalk-form', window.digiriskdolibarr.safetytalk.waitForUploads);
    $(document).on('submit', '.digirisk-safetytalk-confirm', window.digiriskdolibarr.safetytalk.confirm);
    $(document).on('click', '.digirisk-safetytalk-modal__accept', window.digiriskdolibarr.safetytalk.acceptConfirm);
    $(document).on('click', '.digirisk-safetytalk-modal__cancel', window.digiriskdolibarr.safetytalk.closeConfirm);
    $(document).on('keydown', '.digirisk-safetytalk-modal', window.digiriskdolibarr.safetytalk.confirmKeys);
    $(document).on('click', '.digirisk-safetytalk-topbar__action--blocked', window.digiriskdolibarr.safetytalk.tellBlocked);
    $(document).ajaxComplete(window.digiriskdolibarr.safetytalk.refreshMedia);
    // Before the media block, which listens on the document: the videos and documents must not reach it
    window.addEventListener('click', window.digiriskdolibarr.safetytalk.widenGallery, true);
    window.addEventListener('change', window.digiriskdolibarr.safetytalk.pickFiles, true);
    window.addEventListener('beforeunload', window.digiriskdolibarr.safetytalk.warnBeforeLeaving);
};

/**
 * Pick the theme of the talk. The title follows the theme as long as it was not typed by hand.
 *
 * @return {void}
 */
window.digiriskdolibarr.safetytalk.selectTheme = function() {
    const tile  = $(this);
    const form  = tile.closest('form');
    const label = form.find('.digirisk-safetytalk-label');
    const previousName = form.find('.digirisk-safetytalk-theme.active').data('name') || '';

    form.find('.digirisk-safetytalk-theme').removeClass('active');
    tile.addClass('active');
    form.find('.digirisk-safetytalk-theme-input').val(tile.data('theme'));

    if (label.val().trim() === '' || label.val() === previousName) {
        label.val(tile.data('name') || '');
    }
};

/**
 * Keep the themes whose name holds the search, whatever the accents and the case.
 *
 * @return {void}
 */
window.digiriskdolibarr.safetytalk.filterThemes = function() {
    const normalize = window.digiriskdolibarr.riskAddStepper.normalize;
    const form      = $(this).closest('form');
    const search    = normalize($(this).val());
    let found       = 0;

    form.find('.digirisk-safetytalk-theme').each(function() {
        const match = normalize($(this).find('.digirisk-safetytalk-theme__label').text()).includes(search);
        $(this).toggleClass('digirisk-safetytalk-theme--out', !match);
        found += match ? 1 : 0;
    });
    form.find('.digirisk-safetytalk-themes').scrollTop(0);
    form.find('.digirisk-safetytalk-themes__empty').toggleClass('hidden', found > 0);
};

/**
 * Enter in the search picks the theme when only one is left, and never sends the form.
 *
 * @param  {KeyboardEvent} event Key pressed
 * @return {void}
 */
window.digiriskdolibarr.safetytalk.searchThemeKeys = function(event) {
    if (event.key !== 'Enter') {
        return;
    }
    event.preventDefault();

    const themes = $(this).closest('form').find('.digirisk-safetytalk-theme:not(.digirisk-safetytalk-theme--out)');
    if (themes.length === 1) {
        themes.trigger('click');
    }
};

/**
 * Add a row for a person without Dolibarr account in the form of a cycle, and put the cursor in it.
 *
 * @return {void}
 */
window.digiriskdolibarr.safetytalk.addGuest = function() {
    const block = $(this).closest('.digirisk-safetytalk-guests');
    const row   = $(block.find('.digirisk-safetytalk-guest-template').html());

    block.find('.digirisk-safetytalk-guests__list').append(row);
    row.find('input').first().trigger('focus');
};

/**
 * Take a person without Dolibarr account out of the form of a cycle.
 *
 * @return {void}
 */
window.digiriskdolibarr.safetytalk.removeGuest = function() {
    $(this).closest('.digirisk-safetytalk-guest').remove();
};

/**
 * Whether an email is one the server takes (isValidEmail(), the FILTER_VALIDATE_EMAIL of PHP): words split
 * by single dots before the @, then a domain of two labels at least, none starting or ending with a dash,
 * the last one starting with a letter.
 *
 * @param  {string}  email Email, trimmed
 * @return {boolean}
 */
window.digiriskdolibarr.safetytalk.isEmail = function(email) {
    return email.length <= 254 && /^[A-Za-z0-9!#$%&'*+/=?^_`{|}~-]+(\.[A-Za-z0-9!#$%&'*+/=?^_`{|}~-]+)*@([A-Za-z0-9]([A-Za-z0-9-]*[A-Za-z0-9])?\.)+[A-Za-z]([A-Za-z0-9-]*[A-Za-z0-9])?$/.test(email);
};

/**
 * Show on an email field whether it is right or wrong: right as soon as it is, wrong once the domain is
 * being typed or the field was left. Left empty, it stays neutral, the email is optional.
 *
 * @param  {Event} event Input or focusout event
 * @return {void}
 */
window.digiriskdolibarr.safetytalk.checkEmail = function(event) {
    const input = $(this);
    const email = input.val().trim();
    // A flag in the DOM: jQuery data may be gone when the field is left
    if (event.type === 'focusout' && email !== '') {
        input.attr('data-touched', '1');
    }

    let state = '';
    if (email !== '') {
        if (window.digiriskdolibarr.safetytalk.isEmail(email)) {
            state = 'valid';
        } else if (input.attr('data-touched') || email.indexOf('@') !== -1) {
            state = 'invalid';
        }
    }
    window.digiriskdolibarr.safetytalk.markEmail(input, state);
};

/**
 * State of an email field: its colour and its hint.
 *
 * @param  {jQuery} input Email field
 * @param  {string} state 'valid', 'invalid', or '' for neutral
 * @return {void}
 */
window.digiriskdolibarr.safetytalk.markEmail = function(input, state) {
    input.toggleClass('digirisk-safetytalk-email--valid', state === 'valid');
    input.toggleClass('digirisk-safetytalk-email--invalid', state === 'invalid');
    input.attr('aria-invalid', state === 'invalid' ? 'true' : null);
    input.closest('.digirisk-safetytalk-guest').find('.digirisk-safetytalk-guest__hint').toggleClass('hidden', state !== 'invalid');
};

/**
 * Keep a form with a wrong email on the screen: every wrong one shown, the cursor in the first.
 *
 * @param  {Event} event Submit event
 * @return {void}
 */
window.digiriskdolibarr.safetytalk.checkEmails = function(event) {
    const wrong = $(this).find('.digirisk-safetytalk-email').filter(function() {
        const email = this.value.trim();
        return email !== '' && !window.digiriskdolibarr.safetytalk.isEmail(email);
    });
    if (!wrong.length) {
        return;
    }

    event.preventDefault();
    wrong.each(function() {
        $(this).attr('data-touched', '1');
        window.digiriskdolibarr.safetytalk.markEmail($(this), 'invalid');
    });
    wrong.first().trigger('focus');
};

/**
 * Whether a file field is the gallery of the media block of a talk (the photo field without camera).
 *
 * @param  {EventTarget} input Element
 * @return {boolean}
 */
window.digiriskdolibarr.safetytalk.isGallery = function(input) {
    return input instanceof HTMLInputElement && input.type === 'file' && input.classList.contains('saturne-photo-upload')
        && !input.hasAttribute('capture') && $(input).closest('.digirisk-safetytalk-media').length > 0;
};

/**
 * Let the gallery of the media block offer the videos too, before it opens: the block offers only photos there.
 * Its photos still go to the photo editor, its videos are sent in pieces (pickFiles()).
 *
 * @param  {Event} event Click event, caught before the field opens the picker
 * @return {void}
 */
window.digiriskdolibarr.safetytalk.widenGallery = function(event) {
    if (window.digiriskdolibarr.safetytalk.isGallery(event.target)) {
        event.target.accept = 'image/*,video/*';
    }
};

/**
 * Take the videos and documents picked in the media block before it sends them in one request: a film of a phone
 * is far bigger than what PHP takes, the request would reach the server empty. They are sent in pieces instead,
 * one file after the other; a file bigger than the setup takes is refused here. Photos picked in the gallery go on
 * to the photo editor of the block, which makes them lighter.
 *
 * @param  {Event} event Change event, caught before the media block
 * @return {void}
 */
window.digiriskdolibarr.safetytalk.pickFiles = function(event) {
    const safetytalk   = window.digiriskdolibarr.safetytalk;
    const input        = event.target;
    const media        = $(input).closest('.digirisk-safetytalk-media');
    const isFileButton = input instanceof HTMLInputElement && input.classList.contains('saturne-file-upload');
    if (!media.length || (!isFileButton && !safetytalk.isGallery(input))) {
        return;
    }

    const files  = Array.from(input.files || []);
    const pieces = files.filter(function(file) {
        return isFileButton || /^video\//.test(file.type);
    });
    if (!pieces.length) {
        return;
    }

    const photos = files.filter(function(file) {
        return pieces.indexOf(file) === -1;
    });
    if (photos.length) {
        const transfer = new DataTransfer();
        photos.forEach(function(file) {
            transfer.items.add(file);
        });
        input.files = transfer.files;
    } else {
        event.stopPropagation();
        // Picking the same file again must fire the event again
        input.value = '';
    }

    const maxSize = parseInt(media.data('max-upload'), 10) || 0;
    const tooBig  = pieces.filter(function(file) {
        return file.size > maxSize;
    });
    if (tooBig.length) {
        safetytalk.notify(tooBig.map(function(file) {
            return file.name;
        }).join(', ') + ' : ' + media.data('too-big-label'), 'error');
    }

    pieces.forEach(function(file) {
        if (file.size <= maxSize) {
            safetytalk.uploadQueue.push(file);
        }
    });
    safetytalk.sendQueue();
};

/**
 * Send the files waiting, one after the other, in pieces. Once all are in, the server puts them on the talk and
 * sends back the media block, as after a file sent at once (refreshMedia() puts the rest in place). Files picked
 * meanwhile go along.
 *
 * @return {Promise<void>}
 */
window.digiriskdolibarr.safetytalk.sendQueue = async function() {
    const safetytalk = window.digiriskdolibarr.safetytalk;
    if (safetytalk.uploading) {
        return;
    }
    safetytalk.uploading = true;

    const media = $('.digirisk-safetytalk-media').first();
    const sent  = [];
    while (safetytalk.uploadQueue.length) {
        const file = safetytalk.uploadQueue.shift();
        try {
            sent.push({ id: await safetytalk.sendFile(media, file), name: file.name });
        } catch (error) {
            safetytalk.notify(file.name + ' : ' + (error || media.data('failed-label')), 'error');
        }
    }

    if (!sent.length) {
        safetytalk.endSending();
        return;
    }

    const block    = media.find('.saturne-file-upload').closest('.linked-medias');
    const formData = safetytalk.blockData(block);
    sent.forEach(function(file) {
        formData.append('chunked_id[]', file.id);
        formData.append('chunked_name[]', file.name);
    });
    window.saturne.mediaBlock.submitFileForm(formData, 'uploadFile', block);
};

/**
 * Send a file in pieces, the progress shown under the buttons.
 *
 * @param  {jQuery} media Wrapper of the media block
 * @param  {File}   file  File to send
 * @return {Promise<string>} Id of the sending, to ask for the file once all its pieces are in
 */
window.digiriskdolibarr.safetytalk.sendFile = async function(media, file) {
    const safetytalk = window.digiriskdolibarr.safetytalk;
    const chunkSize  = parseInt(media.data('chunk-size'), 10) || 1024 * 1024;
    const block      = media.find('.saturne-file-upload').closest('.linked-medias');
    const url        = document.URL + window.saturne.toolbox.getQuerySeparator(document.URL) + 'action=uploadChunk&token=' + window.saturne.toolbox.getToken();
    const uploadId   = Array.from(window.crypto.getRandomValues(new Uint8Array(16)), function(byte) {
        return byte.toString(16).padStart(2, '0');
    }).join('');

    let offset = 0;
    do {
        safetytalk.showProgress(media, file, offset);
        const formData = safetytalk.blockData(block);
        formData.append('upload_id', uploadId);
        formData.append('offset', offset);
        formData.append('total', file.size);
        formData.append('chunk', file.slice(offset, offset + chunkSize), 'chunk');

        const answer = await safetytalk.sendChunk(url, formData);
        if (answer.error || !(answer.received > offset)) {
            throw answer.error || '';
        }
        offset = answer.received;
    } while (offset < file.size);
    safetytalk.showProgress(media, file, offset);

    return uploadId;
};

/**
 * Send a piece of a file. A cut connection, frequent on a phone, sends it again after a pause; an answer of the
 * server is final.
 *
 * @param  {string}   url      Address of the action uploadChunk
 * @param  {FormData} formData Piece and its place in the file
 * @return {Promise<Object>} Answer of the server: received, or error
 */
window.digiriskdolibarr.safetytalk.sendChunk = async function(url, formData) {
    for (let attempt = 1; ; attempt++) {
        try {
            return await $.ajax({ url: url, type: 'POST', data: formData, processData: false, contentType: false, dataType: 'json' });
        } catch (xhr) {
            if ((xhr.status > 0 && xhr.status < 500) || attempt >= 4) {
                throw (xhr.responseJSON && xhr.responseJSON.error) || '';
            }
            await new Promise(function(resolve) {
                setTimeout(resolve, 2000 * attempt);
            });
        }
    }
};

/**
 * What the server needs to know the folder of the media block: the same data the block sends with a file.
 *
 * @param  {jQuery} block Files part of the media block
 * @return {FormData}
 */
window.digiriskdolibarr.safetytalk.blockData = function(block) {
    const options  = block.find('.fast-upload-options');
    const formData = new FormData();
    formData.append('module_name', options.data('from-type'));
    formData.append('sub_dir', options.data('from-subdir') || '');
    window.saturne.mediaBlock.appendExtraData(formData, options.data('from-extra'));

    return formData;
};

/**
 * Show how far the sending of a file is, or hide it once there is nothing more to send.
 *
 * @param  {jQuery}    media Wrapper of the media block
 * @param  {File|null} file  File being sent, null to hide
 * @param  {number}    sent  Bytes sent
 * @return {void}
 */
window.digiriskdolibarr.safetytalk.showProgress = function(media, file, sent) {
    const progress = media.find('.digirisk-safetytalk-upload');
    if (!file) {
        progress.addClass('hidden');
        return;
    }

    const percent = file.size > 0 ? Math.floor(sent * 100 / file.size) : 100;
    progress.removeClass('hidden');
    progress.find('.digirisk-safetytalk-upload__name').text(file.name);
    progress.find('.digirisk-safetytalk-upload__percent').text(percent + ' %');
    progress.find('.digirisk-safetytalk-upload__bar').val(percent);
};

/**
 * The files sent in pieces are on the talk, or refused: the progress goes, the files picked meanwhile are sent.
 *
 * @return {void}
 */
window.digiriskdolibarr.safetytalk.endSending = function() {
    const safetytalk = window.digiriskdolibarr.safetytalk;
    safetytalk.uploading = false;
    safetytalk.showProgress($('.digirisk-safetytalk-media'), null, 0);
    if (safetytalk.uploadQueue.length) {
        safetytalk.sendQueue();
    }
};

/**
 * Keep the talk from being saved while its files are being sent: on the creation form, a file not yet in would
 * not come along.
 *
 * @param  {Event} event Submit event
 * @return {void}
 */
window.digiriskdolibarr.safetytalk.waitForUploads = function(event) {
    if (window.digiriskdolibarr.safetytalk.uploading) {
        event.preventDefault();
        window.digiriskdolibarr.safetytalk.notify($('.digirisk-safetytalk-media').data('wait-label'), 'error');
    }
};

/**
 * Ask before leaving the page while files are being sent: the sending would stop.
 *
 * @param  {Event} event Beforeunload event
 * @return {void}
 */
window.digiriskdolibarr.safetytalk.warnBeforeLeaving = function(event) {
    if (window.digiriskdolibarr.safetytalk.uploading) {
        event.preventDefault();
        event.returnValue = '';
    }
};

/**
 * Show a message, its text never read as HTML: a file name comes from the device.
 *
 * @param  {string} message Message
 * @param  {string} type    'error' or 'warning'
 * @return {void}
 */
window.digiriskdolibarr.safetytalk.notify = function(message, type) {
    $.jnotify($('<div>').text(message).html(), type, true);
};

/**
 * Once the media block has changed a talk, put in place what it does not refresh itself: the content of the
 * spread, and the files of the block after a photo, as the files list every one of them.
 *
 * @param  {Event}  event    AJAX complete event
 * @param  {Object} xhr      Request
 * @param  {Object} settings Settings of the request
 * @return {void}
 */
window.digiriskdolibarr.safetytalk.refreshMedia = function(event, xhr, settings) {
    // The block is back after files sent in pieces, or the request failed: the next files can go
    if (settings.data instanceof FormData && settings.data.has('chunked_id[]')) {
        window.digiriskdolibarr.safetytalk.endSending();
    }

    const match = /[?&]action=(uploadPhoto|deletePhoto|uploadFile|deleteFile)(&|$)/.exec(settings.url || '');
    if (!match || !$('.digirisk-safetytalk-media').length || !xhr.responseText) {
        return;
    }

    const response = $('<div>').html(xhr.responseText);
    const ids      = ['safetytalk-documents-list'];
    if (match[1] === 'uploadPhoto' || match[1] === 'deletePhoto') {
        $('.digirisk-safetytalk-media').find('.linked-medias[id$="master-media-row-container-file"], .saturne-files-modal').each(function() {
            ids.push(this.id);
        });
    }

    ids.forEach(function(id) {
        const current = $('#' + id);
        const updated = response.find('#' + id);
        if (current.length && updated.length) {
            const wasActive = current.hasClass('modal-active');
            current.replaceWith(updated);
            updated.toggleClass('modal-active', wasActive);
        }
    });

    // What the server refused comes back with the block, rather than on the next page
    (response.find('#safetytalk-media-errors').data('errors') || []).forEach(function(error) {
        window.digiriskdolibarr.safetytalk.notify(error, 'error');
    });
};

/**
 * Form waiting for the answer of the confirmation window.
 *
 * @type {HTMLFormElement|null}
 */
window.digiriskdolibarr.safetytalk.confirmedForm = null;

/**
 * Ask before a removal, there is no way back: open the confirmation window of the screen, filled in with
 * the texts of the form.
 *
 * @param  {Event} event Submit event
 * @return {void}
 */
window.digiriskdolibarr.safetytalk.confirm = function(event) {
    const form    = $(this);
    const modal   = $('.digirisk-safetytalk-modal');
    const accept  = modal.find('.digirisk-safetytalk-modal__accept');
    const warning = form.attr('data-confirm-warning') || '';

    event.preventDefault();
    window.digiriskdolibarr.safetytalk.confirmedForm = this;

    modal.find('.digirisk-safetytalk-modal__title').text(form.attr('data-confirm-title') || accept.attr('data-label'));
    modal.find('.digirisk-safetytalk-modal__text').text(form.attr('data-confirm'));
    modal.find('.digirisk-safetytalk-modal__warning').toggleClass('hidden', !warning).find('span').text(warning);
    accept.prop('disabled', false).find('span').text(form.attr('data-confirm-button') || accept.attr('data-label'));
    modal.removeClass('hidden');
    modal.find('.digirisk-safetytalk-modal__actions .digirisk-safetytalk-modal__cancel').trigger('focus');
};

/**
 * Removal confirmed: send the form, once.
 *
 * @return {void}
 */
window.digiriskdolibarr.safetytalk.acceptConfirm = function() {
    const form = window.digiriskdolibarr.safetytalk.confirmedForm;
    if (!form) {
        return;
    }
    $(this).prop('disabled', true);
    window.digiriskdolibarr.safetytalk.confirmedForm = null;
    // Sent straight to the server: the submit event would ask again
    HTMLFormElement.prototype.submit.call(form);
};

/**
 * Close the confirmation window, nothing removed, and go back to the button it came from.
 *
 * @return {void}
 */
window.digiriskdolibarr.safetytalk.closeConfirm = function() {
    const form = window.digiriskdolibarr.safetytalk.confirmedForm;

    window.digiriskdolibarr.safetytalk.confirmedForm = null;
    $('.digirisk-safetytalk-modal').addClass('hidden');
    $(form).find('button[type="submit"]').trigger('focus');
};

/**
 * Keyboard of the confirmation window: Escape closes it, Tab stays inside.
 *
 * @param  {KeyboardEvent} event Key pressed
 * @return {void}
 */
window.digiriskdolibarr.safetytalk.confirmKeys = function(event) {
    if (event.key === 'Escape') {
        window.digiriskdolibarr.safetytalk.closeConfirm();
        return;
    }
    if (event.key !== 'Tab') {
        return;
    }

    const buttons = $(this).find('button:enabled');
    const edge    = event.shiftKey ? buttons.first() : buttons.last();
    if (edge.is(document.activeElement)) {
        event.preventDefault();
        (event.shiftKey ? buttons.last() : buttons.first()).trigger('focus');
    }
};

/**
 * Tell why a removal is not possible: on a phone, the title of a button is never seen.
 *
 * @return {void}
 */
window.digiriskdolibarr.safetytalk.tellBlocked = function() {
    window.digiriskdolibarr.safetytalk.notify($(this).attr('data-reason'), 'warning');
};
