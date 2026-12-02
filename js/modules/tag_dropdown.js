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
 * \file    js/modules/tag_dropdown.js
 * \ingroup digiriskdolibarr
 * \brief   Search field of the "add a tag" dropdowns: ticket card, task card, action plan and ticket kanbans (#5924)
 */

'use strict';

/**
 * Init tag dropdown JS
 *
 * @memberof DigiriskDolibarr_TagDropdown
 *
 * @since   23.12.0
 * @version 23.12.0
 *
 * @type {Object}
 */
window.digiriskdolibarr.tagDropdown = {};

/**
 * Number of tags from which the dropdown offers its search field: below it, the whole list fits without scrolling
 *
 * @memberof DigiriskDolibarr_TagDropdown
 *
 * @since   23.12.0
 * @version 23.12.0
 *
 * @type {number}
 */
window.digiriskdolibarr.tagDropdown.searchThreshold = 8;

/**
 * Tag dropdown init
 *
 * @memberof DigiriskDolibarr_TagDropdown
 *
 * @since   23.12.0
 * @version 23.12.0
 *
 * @return {void}
 */
window.digiriskdolibarr.tagDropdown.init = function() {
  window.digiriskdolibarr.tagDropdown.event();
};

/**
 * Tag dropdown events. Each page opens its dropdown with its own handler, which then calls open()
 *
 * @memberof DigiriskDolibarr_TagDropdown
 *
 * @since   23.12.0
 * @version 23.12.0
 *
 * @return {void}
 */
window.digiriskdolibarr.tagDropdown.event = function() {
  $(document).on('input', '.kanban-tag-search', window.digiriskdolibarr.tagDropdown.filter);
  $(document).on('keydown', '.kanban-tag-search', window.digiriskdolibarr.tagDropdown.keydown);
};

/**
 * Prepare a dropdown that has just been toggled: an emptied search field, shown and focused when the tags are many
 *
 * @memberof DigiriskDolibarr_TagDropdown
 *
 * @since   23.12.0
 * @version 23.12.0
 *
 * @param  {jQuery} $dropdown The .kanban-tag-dropdown element
 * @return {void}
 */
window.digiriskdolibarr.tagDropdown.open = function($dropdown) {
  var $search = $dropdown.find('.kanban-tag-search');
  if (!$search.length || !$dropdown.hasClass('visible')) {
    return;
  }

  var many = $dropdown.find('.kanban-tag-option').length > window.digiriskdolibarr.tagDropdown.searchThreshold;
  $search.val('').toggleClass('hidden', !many);
  window.digiriskdolibarr.tagDropdown.filter.call($search[0]);
  $dropdown.scrollTop(0);

  // On a touch screen the focus would open the keyboard over the list before the user asks for it
  if (many && !window.matchMedia('(pointer: coarse)').matches) {
    $search.trigger('focus');
  }
};

/**
 * Lower case and without accents, so that "incivilite" finds "Incivilités"
 *
 * @memberof DigiriskDolibarr_TagDropdown
 *
 * @since   23.12.0
 * @version 23.12.0
 *
 * @param  {string} text Text to normalize
 * @return {string}
 */
window.digiriskdolibarr.tagDropdown.normalize = function(text) {
  return String(text).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
};

/**
 * Show only the tags whose label contains the search
 *
 * @memberof DigiriskDolibarr_TagDropdown
 *
 * @since   23.12.0
 * @version 23.12.0
 *
 * @return {void}
 */
window.digiriskdolibarr.tagDropdown.filter = function() {
  var $dropdown = $(this).closest('.kanban-tag-dropdown');
  var query     = window.digiriskdolibarr.tagDropdown.normalize($(this).val());
  var shown     = 0;

  $dropdown.find('.kanban-tag-option').each(function() {
    var match = query === '' || window.digiriskdolibarr.tagDropdown.normalize($(this).text()).indexOf(query) !== -1;
    $(this).toggleClass('hidden', !match);
    if (match) {
      shown++;
    }
  });
  $dropdown.find('.kanban-tag-no-result').toggleClass('hidden', shown > 0);
};

/**
 * Enter adds the first tag found, Escape closes the dropdown
 *
 * @memberof DigiriskDolibarr_TagDropdown
 *
 * @since   23.12.0
 * @version 23.12.0
 *
 * @param  {Object} event Keydown event
 * @return {void}
 */
window.digiriskdolibarr.tagDropdown.keydown = function(event) {
  var $dropdown = $(this).closest('.kanban-tag-dropdown');

  if (event.key === 'Enter') {
    // Also keeps the field from submitting the form around the card
    event.preventDefault();
    $dropdown.find('.kanban-tag-option').not('.hidden, .assigned').first().trigger('click');
  } else if (event.key === 'Escape') {
    event.preventDefault();
    $dropdown.removeClass('visible');
    $dropdown.closest('.kanban-card, .tac-picker-card').removeClass('kanban-card-dropdown-open');
    $dropdown.siblings('.kanban-add-tag-btn').trigger('focus');
  }
};
