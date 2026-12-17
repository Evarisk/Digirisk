/* Copyright (C) 2026 EVARISK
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
 * \file    js/modules/feature.js
 * \ingroup digiriskdolibarr
 * \brief   Modules of Digirisk: the switches of admin/modules.php act without leaving the page, the menus beside them
 *          follow at once
 */

'use strict';

/**
 * Init feature JS
 *
 * @memberof DigiriskDolibarr_Feature
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @type {Object}
 */
window.digiriskdolibarr.feature = {};

/**
 * Parts of the page a switch changes: the cards, the left menu and the tabs of the settings
 *
 * @memberof DigiriskDolibarr_Feature
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @type {string[]}
 */
window.digiriskdolibarr.feature.parts = ['.digirisk-features', '#id-left .vmenu', '.fiche div.tabs'];

/**
 * Feature init
 *
 * @memberof DigiriskDolibarr_Feature
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.feature.init = function() {
  window.digiriskdolibarr.feature.event();
};

/**
 * Feature events
 *
 * @memberof DigiriskDolibarr_Feature
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.feature.event = function() {
  $(document).on('submit', '.digirisk-features form', window.digiriskdolibarr.feature.save);
};

/**
 * Send the form of a switch, or of a ready-made choice, and take the menus and the cards of the page it answers
 *
 * @memberof DigiriskDolibarr_Feature
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @param  {Event} event Submission of the form
 * @return {void}
 */
window.digiriskdolibarr.feature.save = function(event) {
  event.preventDefault();

  var $form    = $(this);
  var $page    = $('.digirisk-features');
  var question = $form.data('confirm');

  // One change at a time: the token of the forms is renewed by each answer
  if ($page.hasClass('digirisk-features--saving') || (question && !window.confirm(question))) {
    return;
  }

  var feature = $form.data('feature');
  var $switch = $form.find('.digirisk-feature__switch');
  $switch.attr('aria-checked', $switch.attr('aria-checked') === 'true' ? 'false' : 'true');
  $page.addClass('digirisk-features--saving');

  $.ajax({
    url: $form.attr('action'),
    type: 'POST',
    data: $form.serialize(),
    success: function(html) {
      window.digiriskdolibarr.feature.refresh(html);
      if (feature) {
        $('.digirisk-feature[data-feature="' + feature + '"] .digirisk-feature__switch').trigger('focus');
      }
    },
    error: function() {
      window.location.reload();
    }
  });
};

/**
 * Replace the parts of the page by the ones of the page received
 *
 * @memberof DigiriskDolibarr_Feature
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @param  {string} html Page received
 * @return {void}
 */
window.digiriskdolibarr.feature.refresh = function(html) {
  var received = new window.DOMParser().parseFromString(html, 'text/html');

  if (!$(received).find('.digirisk-features').length) {
    window.location.reload();
    return;
  }

  window.digiriskdolibarr.feature.parts.forEach(function(selector) {
    $(selector).first().replaceWith($(received).find(selector).first());
  });
};
