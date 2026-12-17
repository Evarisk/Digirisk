/* Copyright (C) 2025 EVARISK <technique@evarisk.com>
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
 * \file    js/modules/mobile-quick-create.js
 * \ingroup digiriskdolibarr
 * \brief   JavaScript of the mobile fire permit interface (creation form and success screen).
 *          Everything is driven by data attributes on .digirisk-mobile-form, and the rows are cloned
 *          from the <template> fragments the server renders, so both stay identical.
 */

'use strict';

/**
 * Init the mobilequickcreate object and its mandatory "init" method.
 */
window.digiriskdolibarr.mobilequickcreate = {};

/**
 * The current SignaturePad instance (null until the drawing canvas is initialised).
 */
window.digiriskdolibarr.mobilequickcreate.signaturePad = null;

/**
 * Monotonic index used to key type of work blocks (kept unique across deletions).
 */
window.digiriskdolibarr.mobilequickcreate.riskIndex = 0;

/**
 * Monotonic index used to key certification rows (kept unique across deletions).
 */
window.digiriskdolibarr.mobilequickcreate.certIndex = 0;

/**
 * Timer polling the signature state on the success screen (null while nothing is watched).
 */
window.digiriskdolibarr.mobilequickcreate.signatureStateTimer = null;

/**
 * Guard so the delegated events are attached exactly once (framework init OR the DOM-ready fallback).
 */
window.digiriskdolibarr.mobilequickcreate.bound = false;

/**
 * Automatically called by the DigiriskDolibarr library.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.init = function() {
    // The prevention plan interface shares every selector of this one, and both modules delegate on
    // document: bind only when the fire permit form or success screen is the one on screen.
    var form         = $('.digirisk-mobile-form--firepermit');
    var successBlock = $('.digirisk-mobile-extsign--firepermit');
    // A permit locked from Dolibarr may have no exterior signatory block, it can still be closed here
    var archiveModal = $('.digirisk-mobile-archive-modal--firepermit');

    if (!form.length && !successBlock.length && !archiveModal.length) {
        return;
    }

    window.digiriskdolibarr.mobilequickcreate.event();

    // Initialise the drawing canvas straight away if it is visible.
    if (form.find('.digirisk-mobile-signature-draw').length && !form.find('.digirisk-mobile-signature-draw').hasClass('hidden')) {
        window.digiriskdolibarr.mobilequickcreate.initCanvas();
    }
    // The certification picker is turned into select2 by Dolibarr's ajax_combobox() (printed in the tpl).

    // Edit mode: rows already rendered server-side occupy the first indexes, so keep counting after them
    if (form.length) {
        window.digiriskdolibarr.mobilequickcreate.riskIndex = parseInt(form.data('risk-start-index'), 10) || 0;
        window.digiriskdolibarr.mobilequickcreate.certIndex = parseInt(form.data('cert-start-index'), 10) || 0;
        window.digiriskdolibarr.mobilequickcreate.refreshCertificationPicker();
    }

    if (successBlock.length) {
        window.digiriskdolibarr.mobilequickcreate.startSignatureStateWatch();
    }
};

/**
 * All the events of the mobilequickcreate interface.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.event = function() {
    if (window.digiriskdolibarr.mobilequickcreate.bound) {
        return;
    }
    window.digiriskdolibarr.mobilequickcreate.bound = true;
    $(document).on('click', '.digirisk-mobile-signature-clear', window.digiriskdolibarr.mobilequickcreate.clearSignature);
    $(document).on('click', '.digirisk-mobile-signature-save', window.digiriskdolibarr.mobilequickcreate.saveSignature);
    $(document).on('click', '.digirisk-mobile-signature-show', window.digiriskdolibarr.mobilequickcreate.openSignaturePreview);
    $(document).on('click', '.digirisk-mobile-signature-preview-close', window.digiriskdolibarr.mobilequickcreate.closeSignaturePreview);
    $(document).on('click', '.digirisk-mobile-signature-edit', window.digiriskdolibarr.mobilequickcreate.editSignature);
    $(document).on('click', '.digirisk-mobile-siren-search', window.digiriskdolibarr.mobilequickcreate.searchSiren);
    // Bound on the id: select_company renders either a select or, on big databases, an ajax
    // autocompleter whose hidden input carries that same id
    $(document).on('change', '#ext_society_picker', window.digiriskdolibarr.mobilequickcreate.selectSociety);
    $(document).on('change', '.digirisk-mobile-contact-select', window.digiriskdolibarr.mobilequickcreate.selectContact);
    $(document).on('change', '.digirisk-mobile-preventionplan-select', window.digiriskdolibarr.mobilequickcreate.selectPreventionPlan);
    $(document).on('change', '.digirisk-mobile-sign-with-plan input[type="checkbox"]', window.digiriskdolibarr.mobilequickcreate.checkSignWithPlan);
    $(document).on('change', '.digirisk-mobile-date-start, .digirisk-mobile-date-end', window.digiriskdolibarr.mobilequickcreate.checkDates);
    $(document).on('click', '.digirisk-mobile-risk-add', window.digiriskdolibarr.mobilequickcreate.openRiskModal);
    $(document).on('click', '.digirisk-mobile-risk-modal-close, .digirisk-mobile-risk-modal__overlay', window.digiriskdolibarr.mobilequickcreate.closeRiskModal);
    $(document).on('click', '.digirisk-mobile-risk-option', window.digiriskdolibarr.mobilequickcreate.addRisk);
    $(document).on('click', '.digirisk-mobile-risk-block__delete', window.digiriskdolibarr.mobilequickcreate.confirmRemoveRisk);
    $(document).on('click', '.digirisk-mobile-confirm-cancel', window.digiriskdolibarr.mobilequickcreate.closeConfirmModal);
    $(document).on('click', '.digirisk-mobile-confirm-delete', window.digiriskdolibarr.mobilequickcreate.removeRisk);
    $(document).on('click', '.digirisk-mobile-archive-open', window.digiriskdolibarr.mobilequickcreate.confirmArchive);
    $(document).on('click', '.digirisk-mobile-protection-add', window.digiriskdolibarr.mobilequickcreate.openProtectionModal);
    $(document).on('click', '.digirisk-mobile-protection-modal-close, .digirisk-mobile-protection-modal__overlay', window.digiriskdolibarr.mobilequickcreate.closeProtectionModal);
    $(document).on('click', '.digirisk-mobile-protection-option', window.digiriskdolibarr.mobilequickcreate.addProtection);
    $(document).on('click', '.digirisk-mobile-protection-item-delete', window.digiriskdolibarr.mobilequickcreate.removeProtection);
    $(document).on('click', '.digirisk-mobile-cert-add', window.digiriskdolibarr.mobilequickcreate.addCertification);
    $(document).on('click', '.digirisk-mobile-cert-item-delete', window.digiriskdolibarr.mobilequickcreate.removeCertification);
    $(document).on('submit', '.digirisk-mobile-form', window.digiriskdolibarr.mobilequickcreate.submitForm);
    $(document).on('click', '.digirisk-mobile-submit', window.digiriskdolibarr.mobilequickcreate.clickSubmit);
    $(window).on('pageshow', window.digiriskdolibarr.mobilequickcreate.reloadFromCache);
    $(document).on('click', '.digirisk-mobile-extsign__resend', window.digiriskdolibarr.mobilequickcreate.resendExtSignatureEmail);
    $(document).on('input blur', '.digirisk-mobile-form input', window.digiriskdolibarr.mobilequickcreate.checkRealTimeValidity);
    // Coming back from the tag creation tab
    $(document).on('visibilitychange', window.digiriskdolibarr.mobilequickcreate.refreshTags);
    // Coming back from the third party creation tab
    $(document).on('visibilitychange', window.digiriskdolibarr.mobilequickcreate.refreshThirdparties);
};

/**
 * Pick up the third parties created in another tab (the "+" next to the picker opens one) as soon as
 * the form is back on screen: the list is built with the page, and reloading it would lose what was
 * typed. A single new third party is the one just created: it is selected, which fills the company and
 * its contacts like a manual choice. Otherwise the current choice stays, without refilling the fields.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.refreshThirdparties = function() {
    var row    = $('.digirisk-mobile-picker-row[data-thirdparties-url]');
    var select = row.find('select#ext_society_picker');

    // With COMPANY_USE_SEARCH_TO_SELECT the picker is a live search: a new third party is found at once
    if (document.visibilityState !== 'visible' || !select.length) {
        return;
    }

    $.ajax({
        url: row.data('thirdparties-url'),
        type: 'GET',
        dataType: 'json',
        success: function(resp) {
            if (!resp || !resp.success) {
                return;
            }

            var known = select.find('option').filter(function() { return parseInt(this.value, 10) > 0; }).map(function() { return this.value; }).get();
            var fresh = $.map(resp.thirdparties, function(thirdparty) { return String(thirdparty.id); });
            if (known.join(',') === fresh.join(',')) {
                return;
            }

            var added    = fresh.filter(function(id) { return known.indexOf(id) === -1; });
            var selected = select.val();

            // The empty choice stays first, the third parties follow in the server order
            select.find('option').filter(function() { return parseInt(this.value, 10) > 0; }).remove();
            $.each(resp.thirdparties, function(index, thirdparty) {
                $(new Option(thirdparty.label, thirdparty.id)).attr('data-html', thirdparty.labelhtml).appendTo(select);
            });

            if (added.length === 1) {
                select.val(added[0]).trigger('change');
            } else {
                select.val(fresh.indexOf(String(selected)) !== -1 ? selected : '-1').trigger('change.select2');
            }
        }
    });
};

/**
 * Pick up the tags created in another tab (the "Create a tag" link opens one) as soon as the form is
 * back on screen: the list is built with the page, and reloading it would lose what was typed.
 * The list is rebuilt in the server order, the tags already selected staying selected.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.refreshTags = function() {
    var card = $('.digirisk-mobile-tags');

    if (document.visibilityState !== 'visible' || !card.length) {
        return;
    }

    $.ajax({
        url: card.data('tags-url'),
        type: 'GET',
        dataType: 'json',
        success: function(resp) {
            if (!resp || !resp.success) {
                return;
            }

            var select   = card.find('select.digirisk-mobile-tags-select');
            var selected = select.val() || [];
            var current  = select.find('option').map(function() { return this.value; }).get().join(',');
            var fresh    = $.map(resp.tags, function(tag) { return String(tag.id); }).join(',');

            if (current !== fresh) {
                select.empty();
                $.each(resp.tags, function(index, tag) {
                    var isSelected = selected.indexOf(String(tag.id)) !== -1;
                    select.append(new Option(tag.label, tag.id, isSelected, isSelected));
                });
                // select2 rebuilds its dropdown and its chips from the options
                select.trigger('change');
            }

            card.find('.digirisk-mobile-tags__empty').toggleClass('hidden', resp.tags.length > 0);
        }
    });
};

/**
 * Handle real-time visual feedback on form fields (orange KO / green OK).
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.checkRealTimeValidity = function() {
    var el = this;

    if (el.value === '' && !el.required) {
        $(el).removeClass('is-valid is-invalid');
        return;
    }
    if (el.type === 'email' || el.pattern || el.required) {
        if (el.checkValidity && el.checkValidity()) {
            $(el).removeClass('is-invalid').addClass('is-valid');
        } else if (el.checkValidity && !el.checkValidity()) {
            $(el).removeClass('is-valid').addClass('is-invalid');
        }
    }
};

/**
 * (Re)initialise the signature drawing pad and size the canvas to its container.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.initCanvas = function() {
    var canvas = document.querySelector('.digirisk-mobile-form--firepermit .digirisk-mobile-signature-canvas');
    if (!canvas || typeof SignaturePad === 'undefined' || window.digiriskdolibarr.mobilequickcreate.signaturePad) {
        return;
    }
    var ratio = Math.max(window.devicePixelRatio || 1, 1);
    canvas.width  = canvas.offsetWidth * ratio;
    canvas.height = canvas.offsetHeight * ratio;
    canvas.getContext('2d').scale(ratio, ratio);
    window.digiriskdolibarr.mobilequickcreate.signaturePad = new SignaturePad(canvas, { penColor: 'rgb(0, 0, 0)' });
};

/**
 * Clear the drawing pad.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.clearSignature = function() {
    if (window.digiriskdolibarr.mobilequickcreate.signaturePad) {
        window.digiriskdolibarr.mobilequickcreate.signaturePad.clear();
    }
};

/**
 * Show the signature already saved, so it can be checked before it is reused.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.openSignaturePreview = function() {
    $('#modal-signature-preview').addClass('modal-active');
};

/**
 * Close the saved signature preview.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.closeSignaturePreview = function() {
    $('#modal-signature-preview').removeClass('modal-active');
};

/**
 * Draw a new signature over the saved one.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.editSignature = function() {
    $('#modal-signature-preview').removeClass('modal-active');
    $('.digirisk-mobile-signature-saved').addClass('hidden');
    $('.digirisk-mobile-signature-draw').removeClass('hidden');
    // The canvas had no size while it was hidden: it can only be sized now
    window.digiriskdolibarr.mobilequickcreate.initCanvas();
};

/**
 * Save the drawn signature for the current user (reusable across permits).
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.saveSignature = function() {
    var pad    = window.digiriskdolibarr.mobilequickcreate.signaturePad;
    var form   = $('.digirisk-mobile-form');
    var status = $('.digirisk-mobile-signature-status');

    if (!pad || pad.isEmpty()) {
        status.removeClass('success').addClass('error').text(form.data('empty-signature-label') || '');
        return;
    }

    var signature = pad.toDataURL('image/png');

    $.ajax({
        // The payload travels as raw JSON, so the anti CSRF token has to go in the URL:
        // without it Dolibarr answers 403 to every POST (MAIN_SECURITY_CSRF_WITH_TOKEN)
        url: form.data('save-signature-url') + '?action=save&token=' + window.saturne.toolbox.getToken(),
        type: 'POST',
        processData: false,
        contentType: 'application/json',
        data: JSON.stringify({ signature: signature }),
        success: function(resp) {
            if (resp && resp.success) {
                form.attr('data-has-signature', '1');
                $('.digirisk-mobile-signature-preview-img').attr('src', signature);
                $('.digirisk-mobile-signature-draw').addClass('hidden');
                $('.digirisk-mobile-signature-saved').removeClass('hidden');
                status.removeClass('error').addClass('success').text('');
            } else {
                status.removeClass('success').addClass('error').text((resp && resp.error) ? resp.error : 'KO');
            }
        },
        error: function(jqXHR) {
            status.removeClass('success').addClass('error').text('KO (HTTP ' + jqXHR.status + ')');
        }
    });
};

/**
 * Look up an existing third party by SIREN or SIRET and pre-fill the exterior company block.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.searchSiren = function() {
    var form   = $('.digirisk-mobile-form');
    var siren  = $('.digirisk-mobile-siren-input').val().replace(/[^0-9]/g, '');
    var result = $('.digirisk-mobile-siren-result');

    // Either a 9 digit SIREN or a 14 digit SIRET.
    if (siren.length !== 9 && siren.length !== 14) {
        result.removeClass('success').addClass('error').text(form.data('invalid-siren-label') || '');
        return;
    }

    window.saturne.loader.display($('.digirisk-mobile-siren-search'));

    // Le nom part avec l'identifiant : une entreprise deja en base dont le SIREN n'est pas
    // renseigne se retrouve par sa raison sociale au lieu d'etre annoncee comme a creer
    var companyName = $('.digirisk-mobile-ext-society-name').val() || '';

    $.ajax({
        url: form.data('siren-lookup-url') + '?siren=' + encodeURIComponent(siren) + '&name=' + encodeURIComponent(companyName),
        type: 'GET',
        dataType: 'json',
        success: function(resp) {
            $('.digirisk-mobile-siren-search').removeClass('wpeo-loader');
            if (!resp || !resp.success) {
                result.removeClass('success').addClass('error').text((resp && resp.error) ? resp.error : 'KO');
                return;
            }
            if (resp.found) {
                window.digiriskdolibarr.mobilequickcreate.fillFoundCompany(resp);
            } else {
                window.digiriskdolibarr.mobilequickcreate.resetFoundCompany();
                result.removeClass('error').addClass('success').text(form.data('company-not-found-label') || '');
            }
        },
        error: function() {
            $('.digirisk-mobile-siren-search').removeClass('wpeo-loader');
            result.removeClass('success').addClass('error').text('KO');
        }
    });
};

/**
 * Fill the exterior company block from the third party picked in the list. Clearing the picker
 * only drops the link to the existing company: what was typed stays, so the same fields can be
 * used to describe a company to create.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.selectSociety = function() {
    var form  = $('.digirisk-mobile-form');
    var socid = parseInt($(this).val(), 10) || 0;

    if (socid <= 0) {
        window.digiriskdolibarr.mobilequickcreate.resetFoundCompany();
        $('.digirisk-mobile-siren-result').removeClass('error success').text('');
        return;
    }

    $.ajax({
        url: form.data('siren-lookup-url') + '?socid=' + encodeURIComponent(socid),
        type: 'GET',
        dataType: 'json',
        success: function(resp) {
            if (!resp || !resp.success || !resp.found) {
                return;
            }
            window.digiriskdolibarr.mobilequickcreate.fillFoundCompany(resp);
        }
    });
};

/**
 * Fill the exterior company block from a found third party and populate its contacts.
 *
 * @param  {Object} resp Ajax response
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.fillFoundCompany = function(resp) {
    var form = $('.digirisk-mobile-form');

    $('.digirisk-mobile-ext-society-id').val(resp.societe.id);
    $('.digirisk-mobile-ext-society-name').val(resp.societe.name);
    if (resp.societe.email) {
        $('.digirisk-mobile-ext-society-email').val(resp.societe.email);
    }
    // L'adresse est celle du tiers resolu : elle n'ecrase pas une saisie en cours quand la fiche
    // du tiers ne la renseigne pas
    if (resp.societe.address) {
        $('.digirisk-mobile-ext-society-address').val(resp.societe.address);
    }
    if (resp.societe.zip) {
        $('.digirisk-mobile-ext-society-zip').val(resp.societe.zip);
    }
    if (resp.societe.town) {
        $('.digirisk-mobile-ext-society-town').val(resp.societe.town);
    }
    // Show back the identifier the company actually has on file, SIRET first.
    if (resp.societe.siret || resp.societe.siren) {
        $('.digirisk-mobile-siren-input').val(resp.societe.siret || resp.societe.siren);
    }
    $('.digirisk-mobile-siren-result').removeClass('error').addClass('success').text((form.data('company-found-label') || '') + ' ' + resp.societe.name);

    var select = $('.digirisk-mobile-contact-select');
    select.find('option:not(:first)').remove();
    if (resp.contacts && resp.contacts.length) {
        $.each(resp.contacts, function(index, contact) {
            var label = ((contact.lastname || '') + ' ' + (contact.firstname || '')).trim();
            select.append($('<option>', {
                value: contact.id,
                text: label + (contact.email ? ' (' + contact.email + ')' : ''),
                'data-lastname': contact.lastname || '',
                'data-firstname': contact.firstname || '',
                'data-email': contact.email || ''
            }));
        });
        $('.digirisk-mobile-contact-picker').removeClass('hidden');
    } else {
        $('.digirisk-mobile-contact-picker').addClass('hidden');
    }
};

/**
 * Reset the exterior company id/contact when no company matches the SIREN (a new one will be created).
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.resetFoundCompany = function() {
    $('.digirisk-mobile-ext-society-id').val('');
    $('.digirisk-mobile-resp-contact-id').val('');
    $('.digirisk-mobile-contact-picker').addClass('hidden');
    $('.digirisk-mobile-contact-select').val('');
};

/**
 * When picking an existing contact, fill the responsible fields and lock them.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.selectContact = function() {
    var option = $(this).find('option:selected');
    var id     = $(this).val();

    if (id) {
        var contactEmail = option.data('email') || '';

        $('.digirisk-mobile-resp-contact-id').val(id);
        $('.digirisk-mobile-resp-lastname').val(option.data('lastname')).prop('readonly', true);
        $('.digirisk-mobile-resp-firstname').val(option.data('firstname')).prop('readonly', true);
        // L'email est obligatoire : le verrouiller alors que la fiche du contact n'en a pas
        // enfermerait l'utilisateur devant une erreur qu'il ne peut pas corriger
        $('.digirisk-mobile-resp-email').val(contactEmail).prop('readonly', false);
    } else {
        $('.digirisk-mobile-resp-contact-id').val('');
        $('.digirisk-mobile-resp-lastname').val('').prop('readonly', false);
        $('.digirisk-mobile-resp-firstname').val('').prop('readonly', false);
        $('.digirisk-mobile-resp-email').val('').prop('readonly', false);
    }
};

/**
 * Picking the parent prevention plan pre-fills the exterior company, its responsible and the
 * intervention period, so the same data is not typed twice.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.selectPreventionPlan = function() {
    var form = $('.digirisk-mobile-form');
    var url  = form.data('preventionplan-lookup-url');
    var id   = $(this).val();

    if (!url || !id || id <= 0) {
        window.digiriskdolibarr.mobilequickcreate.toggleSignWithPlan(null);
        return;
    }

    $.ajax({
        url: url + '?id=' + encodeURIComponent(id),
        type: 'GET',
        dataType: 'json',
        success: function(resp) {
            if (!resp || !resp.success) {
                window.digiriskdolibarr.mobilequickcreate.toggleSignWithPlan(null);
                return;
            }
            window.digiriskdolibarr.mobilequickcreate.toggleSignWithPlan(resp);
            if (resp.societe && resp.societe.id) {
                $('.digirisk-mobile-ext-society-id').val(resp.societe.id);
                $('.digirisk-mobile-ext-society-name').val(resp.societe.name || '');
                $('.digirisk-mobile-ext-society-email').val(resp.societe.email || '');
                $('.digirisk-mobile-siren-input').val(resp.societe.siret || resp.societe.siren || '');
            }
            if (resp.responsible && resp.responsible.id) {
                $('.digirisk-mobile-resp-contact-id').val(resp.responsible.id);
                $('.digirisk-mobile-resp-lastname').val(resp.responsible.lastname || '');
                $('.digirisk-mobile-resp-firstname').val(resp.responsible.firstname || '');
                $('.digirisk-mobile-resp-email').val(resp.responsible.email || '');
                $('.digirisk-mobile-resp-phone').val(resp.responsible.phone || '');
            }
            // Only suggest the plan period when the user has not entered one yet.
            if (resp.date_start && !$('.digirisk-mobile-date-start').val()) {
                $('.digirisk-mobile-date-start').val(resp.date_start);
            }
            if (resp.date_end && !$('.digirisk-mobile-date-end').val()) {
                // A plan runs much longer than a permit: past the maximum duration, the latest accepted end is offered
                var planEnd     = resp.date_end;
                var permitStart = $('.digirisk-mobile-date-start').val();
                if (permitStart) {
                    var latestEnd = window.digiriskdolibarr.mobilequickcreate.getMaxEnd(new Date(permitStart));
                    if (new Date(planEnd) > latestEnd) {
                        planEnd = window.digiriskdolibarr.mobilequickcreate.formatForInput(latestEnd, true);
                    }
                }
                $('.digirisk-mobile-date-end').val(planEnd);
            }
            window.digiriskdolibarr.mobilequickcreate.checkDates();
        }
    });
};

/**
 * Show the "sign directly" box of the fire permit when the responsible of the exterior company has
 * already signed the picked prevention plan: their signature can then be taken for the permit.
 * Hidden, and unticked, for a plan they have not signed or a permit they have already signed.
 *
 * @param  {Object|null} resp Answer of the prevention plan lookup
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.toggleSignWithPlan = function(resp) {
    var box = $('.digirisk-mobile-sign-with-plan');
    if (!box.length) {
        return;
    }

    var signed = resp ? resp.signed_responsible : null;
    // The responsible pre-filled from the plan is the one who signed it
    var sameResponsible = signed && resp.responsible && String(resp.responsible.id) === String(signed.id);
    if (!sameResponsible || String(box.data('ext-signed')) === '1') {
        box.addClass('hidden').removeClass('is-checked').find('input[type="checkbox"]').prop('checked', false);
        return;
    }

    box.find('.digirisk-mobile-sign-with-plan__name').text(signed.name);
    box.find('.digirisk-mobile-sign-with-plan__date').text(String(box.data('signed-label')).replace('%s', signed.date));
    box.removeClass('hidden');
};

/**
 * Ticked "sign directly" box: drawn like a picked option. A class rather than :has(), whose cost on
 * this page is felt at each change.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.checkSignWithPlan = function() {
    $(this).closest('.digirisk-mobile-sign-with-plan').toggleClass('is-checked', this.checked);
};

/**
 * Maximum accepted span between the start and the end date, in days.
 *
 * @return {number} Span in days
 */
window.digiriskdolibarr.mobilequickcreate.getMaxSpanDays = function() {
    return parseInt($('.digirisk-mobile-form').data('max-span-days'), 10) || 31;
};

/**
 * Latest accepted end date for a start date: the span in hours when the form gives one (fire permit,
 * maximum duration of the setup), in days otherwise (prevention plan).
 *
 * @param  {Date} start Start date
 * @return {Date}       Latest accepted end date
 */
window.digiriskdolibarr.mobilequickcreate.getMaxEnd = function(start) {
    var maxEnd = new Date(start);
    var hours  = parseInt($('.digirisk-mobile-form').data('max-span-hours'), 10);

    if (hours > 0) {
        maxEnd.setTime(maxEnd.getTime() + hours * 3600 * 1000);
    } else {
        maxEnd.setDate(maxEnd.getDate() + window.digiriskdolibarr.mobilequickcreate.getMaxSpanDays());
    }

    return maxEnd;
};

/**
 * Format a date for a native date / datetime-local input.
 * Built from the local parts on purpose: toISOString() would shift to UTC and could move the day.
 *
 * @param  {Date}    date       Date to format
 * @param  {boolean} withTime   True for a datetime-local input
 * @return {string}             "YYYY-MM-DD" or "YYYY-MM-DDTHH:MM"
 */
window.digiriskdolibarr.mobilequickcreate.formatForInput = function(date, withTime) {
    var pad   = function(number) { return (number < 10 ? '0' : '') + number; };
    var value = date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate());
    if (withTime) {
        value += 'T' + pad(date.getHours()) + ':' + pad(date.getMinutes());
    }
    return value;
};

/**
 * Validate that end date is after start date and within the accepted span.
 *
 * @return {boolean} True if dates are valid or incomplete, false if invalid
 */
window.digiriskdolibarr.mobilequickcreate.checkDates = function() {
    var form     = $('.digirisk-mobile-form');
    var endEl    = $('.digirisk-mobile-date-end');
    var startVal = $('.digirisk-mobile-date-start').val();
    var endVal   = endEl.val();
    var errorBox = $('.digirisk-mobile-date-error');

    if (!startVal) {
        return true;
    }

    var start  = new Date(startVal);
    var maxEnd = window.digiriskdolibarr.mobilequickcreate.getMaxEnd(start);

    // Native min/max on the end input so the picker itself refuses out-of-range values.
    var withTime = endEl.attr('type') === 'datetime-local';
    endEl.attr('min', startVal).attr('max', window.digiriskdolibarr.mobilequickcreate.formatForInput(maxEnd, withTime));

    if (!endVal) {
        errorBox.addClass('hidden').text('');
        return true;
    }

    var end = new Date(endVal);
    if (end < start) {
        errorBox.removeClass('hidden').text(form.data('end-before-start-label') || '');
        return false;
    }
    if (end > maxEnd) {
        errorBox.removeClass('hidden').text(form.data('max-span-label') || '');
        return false;
    }

    errorBox.addClass('hidden').text('');
    return true;
};

/**
 * Full date validation on submit: both dates required (says which one is missing), end after
 * start, within the accepted span. Highlights the offending field.
 *
 * @return {boolean} True if valid
 */
window.digiriskdolibarr.mobilequickcreate.validateDatesForSubmit = function() {
    var form     = $('.digirisk-mobile-form');
    var startEl  = $('.digirisk-mobile-date-start');
    var endEl    = $('.digirisk-mobile-date-end');
    var errorBox = $('.digirisk-mobile-date-error');
    var startVal = startEl.val();
    var endVal   = endEl.val();
    var message  = '';

    startEl.removeClass('digirisk-mobile-field-error');
    endEl.removeClass('digirisk-mobile-field-error');

    if (!startVal && !endVal) {
        message = form.data('dates-required-label') || '';
        startEl.addClass('digirisk-mobile-field-error');
        endEl.addClass('digirisk-mobile-field-error');
    } else if (!startVal) {
        message = form.data('date-start-required-label') || '';
        startEl.addClass('digirisk-mobile-field-error');
    } else if (!endVal) {
        message = form.data('date-end-required-label') || '';
        endEl.addClass('digirisk-mobile-field-error');
    } else {
        var start  = new Date(startVal);
        var end    = new Date(endVal);
        var maxEnd = window.digiriskdolibarr.mobilequickcreate.getMaxEnd(start);
        if (end < start) {
            message = form.data('end-before-start-label') || '';
            endEl.addClass('digirisk-mobile-field-error');
        } else if (end > maxEnd) {
            message = form.data('max-span-label') || '';
            endEl.addClass('digirisk-mobile-field-error');
        }
    }

    if (message) {
        errorBox.removeClass('hidden').text(message);
        return false;
    }
    errorBox.addClass('hidden').text('');
    return true;
};

/**
 * Open the type of work picker modal.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.openRiskModal = function() {
    var picked = $('.digirisk-mobile-risk-block').map(function() { return String($(this).attr('data-position')); }).get();

    window.digiriskdolibarr.mobilequickcreate.markTakenOptions($('.digirisk-mobile-risk-option'), picked);
    $('.digirisk-mobile-risk-modal').removeClass('hidden');
};

/**
 * Grey out the options of a picker modal already chosen: picking one again would add nothing, the
 * option has to read as unavailable instead of silently doing nothing.
 *
 * @param  {jQuery}   options Options of the picker, each carrying its data-position
 * @param  {string[]} picked  Positions already chosen
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.markTakenOptions = function(options, picked) {
    options.each(function() {
        var taken = picked.indexOf(String($(this).data('position'))) !== -1;
        $(this).toggleClass('digirisk-mobile-picker-option--taken', taken).attr('aria-disabled', taken ? 'true' : 'false');
    });
};

/**
 * Disable in the certification picker the certifications already listed: select2 greys them out.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.refreshCertificationPicker = function() {
    var picked = $('.digirisk-mobile-cert-item').map(function() { return String($(this).attr('data-code')); }).get();

    $('.digirisk-mobile-cert-picker option').each(function() {
        $(this).prop('disabled', this.value !== '' && picked.indexOf(this.value) !== -1);
    });
};

/**
 * Close the type of work picker modal.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.closeRiskModal = function() {
    $('.digirisk-mobile-risk-modal').addClass('hidden');
};

/**
 * Build a DOM fragment from one of the <template> elements printed by the form, with its
 * index placeholders resolved. Keeps the JS rows identical to the server-side ones.
 *
 * @param  {string} templateClass Class of the template element
 * @param  {Object} indexes       Placeholder name (without the underscores) => value
 * @return {Object}               jQuery object of the built row
 */
window.digiriskdolibarr.mobilequickcreate.buildFromTemplate = function(templateClass, indexes) {
    var markup = $('.' + templateClass).prop('innerHTML') || '';
    $.each(indexes, function(name, value) {
        markup = markup.split('__' + name + '__').join(value);
    });
    return $($.parseHTML($.trim(markup))).filter('div').first();
};

/**
 * Show the "no type of work yet" hint only while the list is empty.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.refreshRiskEmptyState = function() {
    $('.digirisk-mobile-risk-empty').toggleClass('hidden', $('.digirisk-mobile-risk-block').length > 0);
};

/**
 * Add the picked type of work as a new block: description, equipment, photos and its protections.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.addRisk = function() {
    var option   = $(this);
    var position = String(option.data('position'));

    if (option.hasClass('digirisk-mobile-picker-option--taken')) {
        return;
    }

    // Avoid adding the same type of work twice.
    var exists = false;
    $('.digirisk-mobile-risk-block').each(function() {
        if (String($(this).attr('data-position')) === position) {
            exists = true;
        }
    });
    if (exists) {
        window.digiriskdolibarr.mobilequickcreate.closeRiskModal();
        return;
    }

    var index  = window.digiriskdolibarr.mobilequickcreate.riskIndex++;
    var $block = window.digiriskdolibarr.mobilequickcreate.buildFromTemplate('digirisk-mobile-risk-block-template', { RISKINDEX: index });

    $block.attr('data-position', position);
    $block.find('.digirisk-mobile-risk-block__picto').attr('src', option.data('thumbnail')).attr('alt', option.data('name'));
    $block.find('.digirisk-mobile-risk-block__name').text(option.data('name'));
    $block.find('.digirisk-mobile-risk-block__category').val(position);

    $('.digirisk-mobile-risk-list').append($block);
    window.digiriskdolibarr.mobilequickcreate.refreshRiskEmptyState();
    window.digiriskdolibarr.mobilequickcreate.closeRiskModal();
    // Ready to describe the type of work just picked, without hunting for its field
    $block.find('.digirisk-mobile-risk-block__description').trigger('focus');
};

/**
 * Ask before dropping a type of work: the block carries its photos and its protections, and there
 * is no way back before the form is submitted.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.confirmRemoveRisk = function() {
    var $block  = $(this).closest('.digirisk-mobile-risk-block');
    var $modal  = $('.digirisk-mobile-confirm-modal');
    var message = $('.digirisk-mobile-form').data('delete-risk-label') || '';

    $modal.attr('data-risk-index', $block.attr('data-index'));
    $modal.find('.digirisk-mobile-confirm-modal__body').text(message.replace('%s', $block.find('.digirisk-mobile-risk-block__name').text()));
    $modal.removeClass('hidden');
};

/**
 * Ask before closing the permit from the success screen: the application offers no way back.
 * The button keeps its archive URL, so the permit is still closed when JavaScript is off.
 *
 * @param  {Event} event Click on the close button
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.confirmArchive = function(event) {
    event.preventDefault();
    $('.digirisk-mobile-archive-modal').removeClass('hidden');
};

/**
 * Close the delete confirmation without touching the type of work.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.closeConfirmModal = function() {
    $('.digirisk-mobile-confirm-modal').addClass('hidden').removeAttr('data-risk-index');
};

/**
 * Remove the confirmed type of work block, with everything it holds.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.removeRisk = function() {
    var riskIndex = $('.digirisk-mobile-confirm-modal').attr('data-risk-index');

    $('.digirisk-mobile-risk-block[data-index="' + riskIndex + '"]').remove();
    window.digiriskdolibarr.mobilequickcreate.closeConfirmModal();
    window.digiriskdolibarr.mobilequickcreate.refreshRiskEmptyState();
};

/**
 * Open the protection picker modal for the block the button belongs to.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.openProtectionModal = function() {
    var block     = $(this).closest('.digirisk-mobile-risk-block');
    var riskIndex = block.attr('data-index');
    var picked    = block.find('.digirisk-mobile-protection-item').map(function() { return String($(this).attr('data-position')); }).get();

    window.digiriskdolibarr.mobilequickcreate.markTakenOptions($('.digirisk-mobile-protection-option'), picked);
    $('.digirisk-mobile-protection-modal').attr('data-risk-index', riskIndex).removeClass('hidden');
};

/**
 * Close the protection picker modal.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.closeProtectionModal = function() {
    $('.digirisk-mobile-protection-modal').addClass('hidden').removeAttr('data-risk-index');
};

/**
 * Add the picked protection (EPI) to the type of work that opened the modal.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.addProtection = function() {
    var option    = $(this);
    var position  = String(option.data('position'));

    if (option.hasClass('digirisk-mobile-picker-option--taken')) {
        return;
    }
    var riskIndex = $('.digirisk-mobile-protection-modal').attr('data-risk-index');
    var $block    = $('.digirisk-mobile-risk-block[data-index="' + riskIndex + '"]');

    if (!$block.length) {
        window.digiriskdolibarr.mobilequickcreate.closeProtectionModal();
        return;
    }

    // Avoid adding the same protection twice on the same type of work.
    var exists = false;
    $block.find('.digirisk-mobile-protection-item').each(function() {
        if (String($(this).attr('data-position')) === position) {
            exists = true;
        }
    });
    if (exists) {
        window.digiriskdolibarr.mobilequickcreate.closeProtectionModal();
        return;
    }

    var index = parseInt($block.attr('data-protection-index'), 10) || 0;
    $block.attr('data-protection-index', index + 1);

    var $row = window.digiriskdolibarr.mobilequickcreate.buildFromTemplate('digirisk-mobile-protection-row-template', { RISKINDEX: riskIndex, INDEX: index });
    $row.attr('data-position', position);
    $row.find('.digirisk-mobile-protection-item-photo').attr('src', option.data('thumbnail')).attr('title', option.data('name'));
    $row.find('input[type="hidden"]').val(position);

    $block.find('.digirisk-mobile-protection-list').append($row);
    window.digiriskdolibarr.mobilequickcreate.closeProtectionModal();
    $row.find('.digirisk-mobile-protection-item-comment').trigger('focus');
};

/**
 * Remove a selected protection from its type of work.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.removeProtection = function() {
    $(this).closest('.digirisk-mobile-protection-item').remove();
};

/**
 * Add the certification currently selected in the picker to the list.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.addCertification = function() {
    var form   = $('.digirisk-mobile-form');
    var picker = $('.digirisk-mobile-cert-picker');
    var code   = picker.val();

    if (!code) {
        return;
    }

    var label = picker.find('option:selected').text();

    // Avoid adding the same certification twice.
    var exists = false;
    $('.digirisk-mobile-cert-item').each(function() {
        if ($(this).attr('data-code') === code) {
            exists = true;
        }
    });
    if (exists) {
        picker.val('').trigger('change');
        return;
    }

    var index          = window.digiriskdolibarr.mobilequickcreate.certIndex++;
    var mandatoryLabel = form.data('mandatory-label') || '';

    var $row = $('<div class="digirisk-mobile-cert-item"></div>').attr('data-code', code);
    $('<span class="digirisk-mobile-cert-item-label"></span>').text(label).appendTo($row);
    $('<input type="hidden" name="cert_code[' + index + ']">').val(code).appendTo($row);

    var $mandatory = $('<label class="digirisk-mobile-cert-item-mandatory"></label>');
    $('<input type="checkbox" value="1">').attr('name', 'cert_mandatory[' + index + ']').appendTo($mandatory);
    $('<span></span>').text(mandatoryLabel).appendTo($mandatory);
    $mandatory.appendTo($row);

    $('<button type="button" class="digirisk-mobile-cert-item-delete"><i class="fas fa-trash"></i></button>').appendTo($row);

    $('.digirisk-mobile-cert-list').append($row);
    window.digiriskdolibarr.mobilequickcreate.refreshCertificationPicker();

    // Reset the picker for the next pick.
    picker.val('').trigger('change');
};

/**
 * Remove a certification row.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.removeCertification = function() {
    $(this).closest('.digirisk-mobile-cert-item').remove();
    window.digiriskdolibarr.mobilequickcreate.refreshCertificationPicker();
};

/**
 * Guard the submit: require a saved signature and valid dates.
 *
 * @param  {Event} event Submit event
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.submitForm = function(event) {
    // Always submit through AJAX so a server-side error never wipes the typed data.
    event.preventDefault();
    var form      = $(this);
    var submitBtn = form.find('.digirisk-mobile-submit');

    // Saturne's global handler adds a spinner AND toggles the button to "button-disable" on click.
    // Fully restore the button whenever we don't navigate away, so it stays clickable.
    var resetSubmit = function() {
        if (window.saturne && window.saturne.loader && window.saturne.loader.remove) {
            window.saturne.loader.remove(submitBtn);
        }
        submitBtn.prop('disabled', false).removeClass('wpeo-loader button-disable').addClass('button-blue');
    };

    if (form[0].checkValidity && !form[0].checkValidity()) {
        form[0].reportValidity();
        resetSubmit();
        return;
    }

    if (form.attr('data-has-signature') !== '1') {
        resetSubmit();
        $('.digirisk-mobile-signature-status').removeClass('success').addClass('error').text(form.data('need-signature-label') || '');
        $('html, body').animate({ scrollTop: $('.digirisk-mobile-signature').offset().top - 80 }, 300);
        return;
    }

    if (!window.digiriskdolibarr.mobilequickcreate.validateDatesForSubmit()) {
        resetSubmit();
        $('html, body').animate({ scrollTop: $('.digirisk-mobile-date-error').offset().top - 80 }, 300);
        return;
    }

    var formData = new FormData(form[0]);
    formData.append('ajax', '1');

    var errorBox = $('.digirisk-mobile-form-errors');
    submitBtn.prop('disabled', true);
    errorBox.addClass('hidden').empty();

    $.ajax({
        url: form.attr('action') || document.URL,
        type: 'POST',
        data: formData,
        processData: false,
        contentType: false,
        dataType: 'json',
        success: function(resp) {
            if (resp && resp.success && resp.redirect) {
                // Chrome offers to save as the user's own address the one still typed in the form when
                // the page navigates away: empty it, the request has already carried it
                form.find('[name="ext_society_address"], [name="ext_society_zip"], [name="ext_society_town"]').val('');
                window.digiriskdolibarr.mobilequickcreate.addressCleared = true;
                window.location.href = resp.redirect; // keep the spinner during navigation
                return;
            }
            window.digiriskdolibarr.mobilequickcreate.showFormErrors((resp && resp.errors && resp.errors.length) ? resp.errors : ['KO']);
            resetSubmit();
        },
        error: function() {
            window.digiriskdolibarr.mobilequickcreate.showFormErrors(['KO']);
            resetSubmit();
        }
    });
};

/**
 * The submit button is a plain button (see the form template): hand the form to submitForm through a
 * jQuery submit, which dispatches no native submit event for Chrome to read the address from.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.clickSubmit = function() {
    $(this).closest('.digirisk-mobile-form').trigger('submit');
};

/**
 * The address fields are emptied when a save leaves the form (see submitForm): if the browser brings
 * that page back from its cache, reload it so the fields show the saved values again.
 *
 * @param  {Event} event pageshow event
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.reloadFromCache = function(event) {
    if (event.originalEvent && event.originalEvent.persisted && window.digiriskdolibarr.mobilequickcreate.addressCleared) {
        window.location.reload();
    }
};

/**
 * Display server-side validation errors above the form without touching the fields.
 *
 * @param  {Array} errors List of error messages
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.showFormErrors = function(errors) {
    var errorBox = $('.digirisk-mobile-form-errors');
    var $ul      = $('<ul></ul>');
    $.each(errors, function(index, message) {
        $('<li></li>').text(message).appendTo($ul);
    });
    errorBox.empty().append($ul).removeClass('hidden');
    if (errorBox.offset()) {
        $('html, body').animate({ scrollTop: errorBox.offset().top - 80 }, 300);
    }
};

/**
 * Send the signature link to the exterior company again from the success screen.
 *
 * The automatic email of the creation may have failed, or simply never reached its recipient: the
 * button reports what happened instead of leaving the user guessing.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.resendExtSignatureEmail = function() {
    var button = $(this);
    var card   = button.closest('.digirisk-mobile-extsign');
    var status = card.find('.digirisk-mobile-extsign__status');
    var planId = card.data('plan-id');

    if (button.hasClass('button-disable')) {
        return;
    }
    button.addClass('button-disable');

    $.ajax({
        url: document.URL.split('#')[0] + (document.URL.indexOf('?') >= 0 ? '&' : '?') + 'action=resend_ext_signature_email&token=' + window.saturne.toolbox.getToken(),
        type: 'POST',
        data: { plan_id: planId },
        dataType: 'json',
        success: function(resp) {
            button.removeClass('button-disable');
            if (!resp) {
                return;
            }
            status
                .removeClass('digirisk-mobile-extsign__status--pending digirisk-mobile-extsign__status--sent digirisk-mobile-extsign__status--error')
                .addClass(resp.success ? 'digirisk-mobile-extsign__status--sent' : 'digirisk-mobile-extsign__status--error')
                .find('span').text(resp.message ? resp.message : 'KO');
            status.find('i').attr('class', resp.success ? 'fas fa-paper-plane' : 'fas fa-exclamation-circle');
        },
        error: function(jqXHR) {
            button.removeClass('button-disable');

            var defaultError = 'KO (HTTP ' + jqXHR.status + ')';
            // Un 200 sans JSON exploitable vient du serveur de mail : le dire plutot que le code HTTP
            if (jqXHR.status === 200 && card.data('error-mail')) {
                defaultError = card.data('error-mail');
            }

            status
                .removeClass('digirisk-mobile-extsign__status--pending digirisk-mobile-extsign__status--sent digirisk-mobile-extsign__status--error')
                .addClass('digirisk-mobile-extsign__status--error')
                .find('span').text(defaultError);
            status.find('i').attr('class', 'fas fa-exclamation-circle');
        }
    });
};

/**
 * Watch the signature state of the permit shown by the success screen.
 *
 * La signature se donne le plus souvent ailleurs que sur cet ecran : telephone qui a scanne le QR
 * code, lien du mail ouvert sur un autre appareil. Recharger au retour d'onglet ne suffit donc pas,
 * la page restant visible pendant tout ce temps : on interroge l'etat et on ne recharge qu'au
 * changement.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.startSignatureStateWatch = function() {
    var card = $('.digirisk-mobile-extsign--firepermit');
    var url  = card.data('signature-state-url');

    if (!url || window.digiriskdolibarr.mobilequickcreate.signatureStateTimer !== null) {
        return;
    }

    window.digiriskdolibarr.mobilequickcreate.signatureStateTimer = setInterval(window.digiriskdolibarr.mobilequickcreate.checkSignatureState, 15000);

    $(document).on('visibilitychange', function() {
        if (document.visibilityState === 'visible') {
            window.digiriskdolibarr.mobilequickcreate.checkSignatureState();
            if (window.digiriskdolibarr.mobilequickcreate.signatureStateTimer === null) {
                window.digiriskdolibarr.mobilequickcreate.signatureStateTimer = setInterval(window.digiriskdolibarr.mobilequickcreate.checkSignatureState, 15000);
            }
        } else if (window.digiriskdolibarr.mobilequickcreate.signatureStateTimer !== null) {
            // Inutile d'interroger le serveur pour un ecran que personne ne regarde
            clearInterval(window.digiriskdolibarr.mobilequickcreate.signatureStateTimer);
            window.digiriskdolibarr.mobilequickcreate.signatureStateTimer = null;
        }
    });
};

/**
 * Reload the success screen once the signature state it was rendered with is out of date.
 *
 * @return {void}
 */
window.digiriskdolibarr.mobilequickcreate.checkSignatureState = function() {
    var card = $('.digirisk-mobile-extsign--firepermit');
    var url  = card.data('signature-state-url');

    if (!url) {
        return;
    }

    $.ajax({
        url: url + '?id=' + encodeURIComponent(card.data('plan-id')),
        type: 'GET',
        dataType: 'json',
        success: function(resp) {
            if (resp && resp.success && resp.state && resp.state !== String(card.data('signature-state'))) {
                location.reload();
            }
        }
        // Hors ligne ou session expiree : on retentera au prochain tour
    });
};

// Robust fallback: bind the mobile handlers on DOM ready, independently of the
// DigiriskDolibarr load_list_script chain (which has no try/catch, so another module's
// error could otherwise prevent this module from initialising and let the form POST natively).
// The `bound` guard in event() ensures the handlers are attached exactly once.
$(function() {
    window.digiriskdolibarr.mobilequickcreate.init();
});
