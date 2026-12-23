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
 * \file    js/modules/safetytalkCalendar.js
 * \ingroup digiriskdolibarr
 * \brief   Planning of the safety talks: a talk opens in a window, is dragged to another day, and a day that is
 *          touched opens a new talk. Months, years and tabs are plain links.
 */

'use strict';

/**
 * Init the safetytalkCalendar object and its mandatory "init" method.
 */
window.digiriskdolibarr.safetytalkCalendar = {};

/**
 * Guard so the delegated events are attached exactly once.
 */
window.digiriskdolibarr.safetytalkCalendar.bound = false;

/**
 * Talk shown in its window, or being dragged, as given by the server.
 *
 * @type {Object|null}
 */
window.digiriskdolibarr.safetytalkCalendar.talk = null;

/**
 * What had the focus before a window opened, to give it back.
 *
 * @type {HTMLElement|null}
 */
window.digiriskdolibarr.safetytalkCalendar.opener = null;

/**
 * Automatically called by the DigiriskDolibarr library.
 *
 * @return {void}
 */
window.digiriskdolibarr.safetytalkCalendar.init = function() {
    window.digiriskdolibarr.safetytalkCalendar.event();
};

/**
 * All the events of the planning.
 *
 * @return {void}
 */
window.digiriskdolibarr.safetytalkCalendar.event = function() {
    const calendar = window.digiriskdolibarr.safetytalkCalendar;
    if (calendar.bound) {
        return;
    }
    calendar.bound = true;
    calendar.showCurrentMonth();

    $(document).on('click', '.digirisk-safetytalk-calendar [data-talk]', calendar.openTalk);
    $(document).on('click', '.digirisk-safetytalk-day-add', calendar.openCreate);
    $(document).on('click', '.digirisk-safetytalk-day--open', calendar.openCreate);
    $(document).on('click', '.digirisk-safetytalk-window__close', calendar.close);
    $(document).on('keydown', '.digirisk-safetytalk-window', calendar.keys);
    $(document).on('click', '.digirisk-safetytalk-window__save', calendar.saveDate);
    $(document).on('submit', '.digirisk-safetytalk-window form', calendar.sendOnce);

    $(document).on('dragstart', '.digirisk-safetytalk-event--movable', calendar.dragStart);
    $(document).on('dragend', '.digirisk-safetytalk-event--movable', calendar.dragEnd);
    $(document).on('dragover', '.digirisk-safetytalk-day', calendar.dragOver);
    $(document).on('dragleave', '.digirisk-safetytalk-day', calendar.dragLeave);
    $(document).on('drop', '.digirisk-safetytalk-day', calendar.drop);
};

/**
 * On a phone the months of the year are one under the other: start on the current one.
 *
 * @return {void}
 */
window.digiriskdolibarr.safetytalkCalendar.showCurrentMonth = function() {
    const month = document.querySelector('.digirisk-safetytalk-mini--current');

    if (month && window.matchMedia('(max-width: 767px)').matches) {
        month.scrollIntoView({block: 'center'});
    }
};

/**
 * Open a talk in its window. A click that asks for a new tab keeps following the link.
 *
 * @param  {MouseEvent} event Click
 * @return {void}
 */
window.digiriskdolibarr.safetytalkCalendar.openTalk = function(event) {
    event.stopPropagation();
    if (event.ctrlKey || event.metaKey || event.shiftKey) {
        return;
    }
    event.preventDefault();

    const calendar = window.digiriskdolibarr.safetytalkCalendar;
    const talk     = $(this).data('talk');
    const modal    = $('.digirisk-safetytalk-window--talk');
    const counter  = modal.find('.digirisk-safetytalk-window__signatures');
    calendar.talk  = talk;

    modal.find('[data-field]').each(function() {
        $(this).text(talk[$(this).data('field')]);
    });
    modal.find('.digirisk-safetytalk-pill').attr('class', 'digirisk-safetytalk-pill digirisk-safetytalk-pill--' + talk.state);
    modal.find('.digirisk-safetytalk-window__picto img').attr('src', talk.picto || 'data:,').toggleClass('hidden', !talk.picto);
    modal.find('.digirisk-safetytalk-window__picto i').toggleClass('hidden', !!talk.picto);
    counter.toggleClass('hidden', talk.total === 0);
    counter.find('progress').attr('max', Math.max(1, talk.total)).val(talk.signed);
    counter.find('span').text(counter.find('span').attr('data-template').replace('__SIGNED__', talk.signed).replace('__TOTAL__', talk.total));
    modal.find('.digirisk-safetytalk-window__move').toggleClass('hidden', !talk.movable);
    modal.find('.digirisk-safetytalk-window__date').val(talk.date + 'T' + talk.time);
    modal.find('.digirisk-safetytalk-window__open').attr('href', talk.url);

    calendar.open(modal, this, '.digirisk-safetytalk-window__open');
};

/**
 * Open the window of a new talk on the day that is touched.
 *
 * @param  {MouseEvent} event Click
 * @return {void}
 */
window.digiriskdolibarr.safetytalkCalendar.openCreate = function(event) {
    const calendar = window.digiriskdolibarr.safetytalkCalendar;
    const modal    = $('.digirisk-safetytalk-window--create');
    const time     = $('.digirisk-safetytalk-calendar').attr('data-default-time');

    // The button of a day is inside the day, which listens too
    event.stopPropagation();
    modal.find('.digirisk-safetytalk-window__date').val($(this).attr('data-date') + 'T' + time);
    modal.find('.digirisk-safetytalk-theme-search input').val('').trigger('input');
    calendar.open(modal, this, '.digirisk-safetytalk-label');
};

/**
 * Show a window and put the cursor in it.
 *
 * @param  {jQuery}      modal  Window
 * @param  {HTMLElement} opener What it was opened from
 * @param  {string}      focus  Selector of what gets the cursor
 * @return {void}
 */
window.digiriskdolibarr.safetytalkCalendar.open = function(modal, opener, focus) {
    window.digiriskdolibarr.safetytalkCalendar.opener = opener;
    modal.removeClass('hidden');
    modal.find(focus).first().trigger('focus');
};

/**
 * Close the window, and go back to where it was opened from.
 *
 * @return {void}
 */
window.digiriskdolibarr.safetytalkCalendar.close = function() {
    $('.digirisk-safetytalk-window').addClass('hidden');
    $(window.digiriskdolibarr.safetytalkCalendar.opener).trigger('focus');
};

/**
 * Keyboard of a window: Escape closes it, Tab stays inside.
 *
 * @param  {KeyboardEvent} event Key pressed
 * @return {void}
 */
window.digiriskdolibarr.safetytalkCalendar.keys = function(event) {
    if (event.key === 'Escape') {
        window.digiriskdolibarr.safetytalkCalendar.close();
        return;
    }
    if (event.key !== 'Tab') {
        return;
    }

    const fields = $(this).find('a, button, input, select').filter(':visible:enabled, a:visible');
    const edge   = event.shiftKey ? fields.first() : fields.last();
    if (edge.is(document.activeElement)) {
        event.preventDefault();
        (event.shiftKey ? fields.last() : fields.first()).trigger('focus');
    }
};

/**
 * Send the new date of a talk: the page comes back with the planning up to date.
 *
 * @param  {number} talkId ID of the talk
 * @param  {string} date   Date and hour, YYYY-MM-DDTHH:MM
 * @return {void}
 */
window.digiriskdolibarr.safetytalkCalendar.move = function(talkId, date) {
    const form = $('.digirisk-safetytalk-move-form');

    form.find('[name="id"]').val(talkId);
    form.find('[name="date_start"]').val(date);
    form.trigger('submit');
};

/**
 * Save the date typed in the window of a talk.
 *
 * @return {void}
 */
window.digiriskdolibarr.safetytalkCalendar.saveDate = function() {
    const calendar = window.digiriskdolibarr.safetytalkCalendar;
    const input    = $(this).closest('.digirisk-safetytalk-window').find('.digirisk-safetytalk-window__date');

    if (!input.val()) {
        input.trigger('focus');
        return;
    }
    if (input.val() === calendar.talk.date + 'T' + calendar.talk.time) {
        calendar.close();
        return;
    }
    $(this).prop('disabled', true);
    calendar.move(calendar.talk.id, input.val());
};

/**
 * A new talk is sent once, however many times its button is touched.
 *
 * @return {void}
 */
window.digiriskdolibarr.safetytalkCalendar.sendOnce = function() {
    $(this).find('button[type="submit"]').prop('disabled', true);
};

/**
 * Take a talk: the days show they can receive it.
 *
 * @param  {Event} event Drag start
 * @return {void}
 */
window.digiriskdolibarr.safetytalkCalendar.dragStart = function(event) {
    const transfer = event.originalEvent.dataTransfer;

    window.digiriskdolibarr.safetytalkCalendar.talk = $(this).data('talk');
    transfer.effectAllowed = 'move';
    // Firefox drags nothing without data
    transfer.setData('text/plain', window.digiriskdolibarr.safetytalkCalendar.talk.label);
    $(this).addClass('digirisk-safetytalk-event--dragged');
};

/**
 * Talk let go, wherever it is.
 *
 * @return {void}
 */
window.digiriskdolibarr.safetytalkCalendar.dragEnd = function() {
    window.digiriskdolibarr.safetytalkCalendar.talk = null;
    $(this).removeClass('digirisk-safetytalk-event--dragged');
    $('.digirisk-safetytalk-day--target').removeClass('digirisk-safetytalk-day--target');
};

/**
 * A talk passes over a day: it can be dropped there.
 *
 * @param  {Event} event Drag over
 * @return {void}
 */
window.digiriskdolibarr.safetytalkCalendar.dragOver = function(event) {
    if (!window.digiriskdolibarr.safetytalkCalendar.talk) {
        return;
    }
    event.preventDefault();
    event.originalEvent.dataTransfer.dropEffect = 'move';
    $(this).addClass('digirisk-safetytalk-day--target');
};

/**
 * A talk leaves a day, and not only for something inside it.
 *
 * @param  {Event} event Drag leave
 * @return {void}
 */
window.digiriskdolibarr.safetytalkCalendar.dragLeave = function(event) {
    if (!this.contains(event.originalEvent.relatedTarget)) {
        $(this).removeClass('digirisk-safetytalk-day--target');
    }
};

/**
 * Talk dropped on a day: it keeps its hour.
 *
 * @param  {Event} event Drop
 * @return {void}
 */
window.digiriskdolibarr.safetytalkCalendar.drop = function(event) {
    const calendar = window.digiriskdolibarr.safetytalkCalendar;
    const talk     = calendar.talk;
    const date     = $(this).attr('data-date');

    if (!talk) {
        return;
    }
    event.preventDefault();
    if (date !== talk.date) {
        calendar.move(talk.id, date + 'T' + talk.time);
    }
};
