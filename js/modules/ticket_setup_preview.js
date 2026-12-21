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
 * \file    js/modules/ticket_setup_preview.js
 * \ingroup digiriskdolibarr
 * \brief   Preview of the guided setup of the public ticket interface: the public interface itself, in a frame where
 *          nothing can be sent
 */

'use strict';

/**
 * Init ticket setup preview JS
 *
 * @memberof DigiriskDolibarr_TicketSetupPreview
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @type {Object}
 */
window.digiriskdolibarr.ticketSetupPreview = {};

/**
 * Width the public interface is drawn at: above 1000 pixels it has its three columns
 *
 * @memberof DigiriskDolibarr_TicketSetupPreview
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @type {Object}
 */
window.digiriskdolibarr.ticketSetupPreview.widths = {desktop: 1024, mobile: 390};

/**
 * Ticket setup preview init
 *
 * @memberof DigiriskDolibarr_TicketSetupPreview
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetupPreview.init = function() {
  if ($('.ticket-setup-preview').length) {
    window.digiriskdolibarr.ticketSetupPreview.event();
  }
};

/**
 * Ticket setup preview events
 *
 * @memberof DigiriskDolibarr_TicketSetupPreview
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetupPreview.event = function() {
  $(document).on('click', '.ticket-setup-modes button', window.digiriskdolibarr.ticketSetupPreview.changeMode);
  $(window).on('resize', window.digiriskdolibarr.ticketSetupPreview.fit);
};

/**
 * Show the form to set up, or its preview on a computer or on a phone
 *
 * @memberof DigiriskDolibarr_TicketSetupPreview
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetupPreview.changeMode = function() {
  var preview = window.digiriskdolibarr.ticketSetupPreview;

  $('.ticket-setup-modes button').attr('aria-pressed', 'false');
  $(this).attr('aria-pressed', 'true');
  $('.ticket-setup').attr('data-mode', $(this).data('mode'));

  if ($(this).data('mode') !== 'edit') {
    // The setting just left is saved first: its answer loads the page again
    preview.load();
    preview.fit();
  }
};

/**
 * Follow a change saved, or another register picked
 *
 * @memberof DigiriskDolibarr_TicketSetupPreview
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @param  {Object} response previewUrl and after
 * @return {void}
 */
window.digiriskdolibarr.ticketSetupPreview.update = function(response) {
  $('.ticket-setup-preview').data('url', response.previewUrl);
  $('.ticket-setup-preview__after').html(response.after);
  if ($('.ticket-setup').attr('data-mode') !== 'edit') {
    window.digiriskdolibarr.ticketSetupPreview.load();
  }
};

/**
 * Load the public interface. The frame shown stays until the new one is ready: the page does not blink at each change
 *
 * @memberof DigiriskDolibarr_TicketSetupPreview
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetupPreview.load = function() {
  var preview  = window.digiriskdolibarr.ticketSetupPreview;
  var $preview = $('.ticket-setup-preview');
  var $screen  = $preview.find('.ticket-setup-preview__screen');

  $screen.find('.ticket-setup-preview__frame--waiting').remove();
  $('<iframe class="ticket-setup-preview__frame ticket-setup-preview__frame--waiting" tabindex="-1"></iframe>')
    .attr('title', $preview.data('title'))
    .css('width', preview.widths[$('.ticket-setup').attr('data-mode')])
    .on('load', preview.loaded)
    .attr('src', $preview.data('url'))
    .appendTo($screen);
};

/**
 * Show the public interface once loaded, and keep it from sending anything
 *
 * @memberof DigiriskDolibarr_TicketSetupPreview
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetupPreview.loaded = function() {
  var preview = window.digiriskdolibarr.ticketSetupPreview;
  var frame   = this;
  var page    = frame.contentDocument;
  if (!page || !page.body) {
    return;
  }

  // The access code is typed here as the declarant does. The page it opens is the first one: back to the register shown
  if ($(page).find('.public-ticket-pin').length) {
    $(frame).data('pin', true);
  } else if ($(frame).data('pin')) {
    $(frame).removeData('pin').attr('src', $('.ticket-setup-preview').data('url'));
    return;
  } else {
    preview.guard(page);
  }

  $(frame).siblings('.ticket-setup-preview__frame').remove();
  $(frame).removeClass('ticket-setup-preview__frame--waiting');
  preview.fit();

  // The form still grows after its loading: lists, images, signature
  if (window.ResizeObserver) {
    var observer = new window.ResizeObserver(preview.fit);
    $(page).find('.ticketpublicarea').each(function() {
      observer.observe(this);
    });
  }
};

/**
 * Take every event of the public interface before its own scripts: a click on a register picks it in the setup, the
 * others do nothing. jQuery does not listen to this phase
 *
 * @memberof DigiriskDolibarr_TicketSetupPreview
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @param  {Document} page Document of the public interface
 * @return {void}
 */
window.digiriskdolibarr.ticketSetupPreview.guard = function(page) {
  $.each(['click', 'dblclick', 'submit', 'mousedown', 'pointerdown', 'touchstart', 'keydown'], function(index, name) {
    page.addEventListener(name, function(event) {
      event.stopImmediatePropagation();
      if (event.cancelable && name !== 'pointerdown' && name !== 'touchstart') {
        event.preventDefault();
      }

      var categoryId = name === 'click' ? $(event.target).closest('.ticket-parentCategory, .ticket-subCategory').data('rowid') : 0;
      if (categoryId) {
        window.digiriskdolibarr.ticketSetup.send({action: 'select', id: categoryId}, true);
      }
    }, true);
  });
};

/**
 * Give the frame the height of its page, and the scale that makes it hold in the column
 *
 * @memberof DigiriskDolibarr_TicketSetupPreview
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.ticketSetupPreview.fit = function() {
  var $screen = $('.ticket-setup-preview__screen');
  var $frame  = $screen.find('.ticket-setup-preview__frame').not('.ticket-setup-preview__frame--waiting');
  var width   = window.digiriskdolibarr.ticketSetupPreview.widths[$('.ticket-setup').attr('data-mode')];
  if (!$frame.length || !width || !$frame[0].contentDocument) {
    return;
  }

  $frame.css('width', width);
  var area   = $($frame[0].contentDocument).find('.ticketpublicarea')[0];
  var height = area ? Math.ceil(area.getBoundingClientRect().bottom + $frame[0].contentWindow.scrollY) + 32 : 160;
  var scale  = Math.min(1, $screen.width() / width);

  $frame.css({height: height, transform: 'scale(' + scale + ')', left: Math.max(0, ($screen.width() - width * scale) / 2)});
  $screen.css('height', Math.ceil(height * scale));
};
