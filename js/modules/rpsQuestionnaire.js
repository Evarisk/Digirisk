/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    js/modules/rpsQuestionnaire.js
 * \ingroup digiriskdolibarr
 * \brief   Questionnaires RPS (#5324).
 *          Page publique : compte les réponses données et, à l'envoi, pointe la première question sans réponse
 *          (le serveur refuse aussi une réponse incomplète, la page marche sans JavaScript) ; commentaire de chaque question.
 *          Onglet de gestion : copie du lien public, unités et nombre de réponses de chaque unité proposés d'après la
 *          catégorie de poste choisie, détail, lien et QR code d'une unité, détail rouvert d'après l'ancre de l'adresse.
 *          Balisage : core/tpl/riskanalysis/rpsquestionnaire/*.tpl.php
 */

/**
 * Initialise l'objet "rpsQuestionnaire" ainsi que la méthode "init" obligatoire pour la bibliothèque DigiriskDolibarr.
 *
 * @since   23.10.0
 * @version 23.10.0
 */
window.digiriskdolibarr.rpsQuestionnaire = {};

/**
 * La méthode appelée automatiquement par la bibliothèque DigiriskDolibarr.
 *
 * @since   23.10.0
 * @version 23.10.0
 *
 * @return {void}
 */
window.digiriskdolibarr.rpsQuestionnaire.init = function() {
  window.digiriskdolibarr.rpsQuestionnaire.event();
  // Une réponse refusée revient avec ses choix : la progression part de là
  $('.rps-questionnaire__form').each(window.digiriskdolibarr.rpsQuestionnaire.refreshProgress);
  window.digiriskdolibarr.rpsQuestionnaire.openFromHash();
};

/**
 * Onglet de gestion : l'ancre de l'adresse ouvre ce qu'elle désigne dans une ligne repliée, le détail d'une unité
 * ou la liste de ses réponses (retour après la suppression d'une réponse).
 *
 * @since   23.12.0
 * @version 23.12.0
 *
 * @return {void}
 */
window.digiriskdolibarr.rpsQuestionnaire.openFromHash = function() {
  const hash = window.location.hash.slice(1);
  if (!/^rps-session-\d+-unit-\d+(-answers)?$/.test(hash)) {
    return;
  }

  // Une unité qui n'a plus de réponse n'a plus de détail : sa session à la place
  const target = document.getElementById(hash) || document.getElementById(hash.replace(/-unit-.*$/, ''));
  if (!target) {
    return;
  }

  const row = $(target).closest('.rps-session__detail');
  if (row.length && row.prop('hidden')) {
    $('.rps-session-unit-toggle[aria-controls="' + row.attr('id') + '"]').trigger('click');
  }
  if (target.tagName === 'DETAILS') {
    target.open = true;
  }
  target.scrollIntoView({ block: 'start' });
};

/**
 * Les événements de la page publique et de l'onglet de gestion.
 *
 * @since   23.10.0
 * @version 23.10.0
 *
 * @return {void}
 */
window.digiriskdolibarr.rpsQuestionnaire.event = function() {
  $(document).on('change', '.rps-questionnaire__form input[type="radio"]', window.digiriskdolibarr.rpsQuestionnaire.pickAnswer);
  $(document).on('submit', '.rps-questionnaire__form', window.digiriskdolibarr.rpsQuestionnaire.checkBeforeSend);
  $(document).on('click', '.rps-questionnaire__question-comment > summary', window.digiriskdolibarr.rpsQuestionnaire.focusQuestionComment);
  $(document).on('input', '.rps-questionnaire__question-comment textarea', window.digiriskdolibarr.rpsQuestionnaire.markQuestionComment);
  $(document).on('click', '.rps-session-copy', window.digiriskdolibarr.rpsQuestionnaire.copyLink);
  $(document).on('change', '.rps-session-form select[name="fk_exposuregroup"]', window.digiriskdolibarr.rpsQuestionnaire.proposeUnits);
  $(document).on('change', '.rps-session-form select.rps-session-units', window.digiriskdolibarr.rpsQuestionnaire.refreshLimits);
  $(document).on('click', '.rps-session-unit-toggle', window.digiriskdolibarr.rpsQuestionnaire.toggleUnitDetail);
};

/**
 * Une réponse donnée : la question n'est plus signalée et la progression avance.
 *
 * @since   23.10.0
 * @version 23.10.0
 *
 * @return {void}
 */
window.digiriskdolibarr.rpsQuestionnaire.pickAnswer = function() {
  $(this).closest('.rps-questionnaire__question').removeClass('is-missing');
  window.digiriskdolibarr.rpsQuestionnaire.refreshProgress.call($(this).closest('.rps-questionnaire__form')[0]);
};

/**
 * Commentaire d'une question déplié : on peut écrire tout de suite.
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.rpsQuestionnaire.focusQuestionComment = function() {
  const block = this.parentElement;

  // Le navigateur ne déplie le bloc qu'après le clic
  setTimeout(function() {
    if (block.open) {
      block.querySelector('textarea').focus();
    }
  }, 0);
};

/**
 * Commentaire d'une question rempli : son titre le montre, même replié.
 *
 * @since   23.14.0
 * @version 23.14.0
 *
 * @return {void}
 */
window.digiriskdolibarr.rpsQuestionnaire.markQuestionComment = function() {
  $(this).closest('.rps-questionnaire__question-comment').toggleClass('is-filled', this.value.trim() !== '');
};

/**
 * Questions sans réponse du formulaire.
 *
 * @since   23.10.0
 * @version 23.10.0
 *
 * @param  {jQuery} form Formulaire du questionnaire
 * @return {jQuery}      Blocs des questions sans réponse
 */
window.digiriskdolibarr.rpsQuestionnaire.missingQuestions = function(form) {
  return form.find('.rps-questionnaire__question').filter(function() {
    return $(this).find('input[type="radio"]:checked').length === 0;
  });
};

/**
 * Compteur et barre de progression des réponses.
 *
 * @since   23.10.0
 * @version 23.10.0
 *
 * @return {void}
 */
window.digiriskdolibarr.rpsQuestionnaire.refreshProgress = function() {
  const form     = $(this);
  const total    = parseInt(form.data('total'), 10) || 1;
  const answered = total - window.digiriskdolibarr.rpsQuestionnaire.missingQuestions(form).length;

  form.find('.rps-questionnaire__answered').text(answered);
  form.find('.rps-questionnaire__progress-fill').css('width', Math.round(100 * answered / total) + '%');
  form.toggleClass('is-complete', answered === total);
};

/**
 * À l'envoi : une unité choisie et toutes les questions répondues, sinon la première question manquante
 * est montrée, avec le nombre de réponses qui restent.
 *
 * @since   23.10.0
 * @version 23.10.0
 *
 * @param  {Event} event Envoi du formulaire
 * @return {void}
 */
window.digiriskdolibarr.rpsQuestionnaire.checkBeforeSend = function(event) {
  const form    = $(this);
  const errors  = form.find('.rps-questionnaire__errors--live');
  const units   = form.find('input[name="unit"][type="radio"]');
  const missing = window.digiriskdolibarr.rpsQuestionnaire.missingQuestions(form);

  let message = '';
  let target  = null;
  if (units.length && !units.filter(':checked').length) {
    message = form.data('label-unit');
    target  = form.find('.rps-questionnaire__step--unit');
  } else if (missing.length) {
    message = String(form.data('label-missing')).replace('%s', missing.length);
    target  = missing.first();
    missing.addClass('is-missing');
  }

  if (!target) {
    form.find('.rps-questionnaire__send').prop('disabled', true);
    return;
  }

  event.preventDefault();
  errors.text(message).prop('hidden', false);
  target[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
};

/**
 * Copie le lien public d'une session dans le presse-papiers.
 *
 * @since   23.10.0
 * @version 23.10.0
 *
 * @return {void}
 */
window.digiriskdolibarr.rpsQuestionnaire.copyLink = function() {
  const button = $(this);
  const input  = button.closest('.rps-session-link').find('.rps-session-url');
  const done   = function() {
    button.addClass('is-copied');
    setTimeout(function() {
      button.removeClass('is-copied');
    }, 1600);
  };

  input.trigger('select');
  if (navigator.clipboard && window.isSecureContext) {
    navigator.clipboard.writeText(input.val()).then(done);
  } else {
    document.execCommand('copy');
    done();
  }
};

/**
 * Catégorie de poste choisie dans le formulaire d'une session : ses unités de travail (celles où le groupe
 * d'exposition a une part) sont proposées, et le nombre de réponses de chaque unité suit son effectif exposé.
 *
 * @since   23.10.0
 * @version 23.12.0
 *
 * @return {void}
 */
window.digiriskdolibarr.rpsQuestionnaire.proposeUnits = function() {
  const select = $(this);
  const form   = select.closest('.rps-session-form');
  const units  = select.find('option:selected').data('units') || [];
  const field  = form.find('select.rps-session-units');

  if (units.length) {
    field.val(units.map(String)).trigger('change');
  }
  window.digiriskdolibarr.rpsQuestionnaire.refreshLimits.call(field[0], true);
};

/**
 * Une ligne par unité choisie dans le tableau des réponses attendues : l'effectif exposé de la catégorie dans l'unité
 * et le nombre de réponses accepté, proposé d'après cet effectif. Un nombre saisi est gardé quand d'autres unités
 * sont ajoutées ; un changement de catégorie repropose tous les nombres.
 *
 * @since   23.12.0
 * @version 23.12.0
 *
 * @param  {boolean} reset Vrai pour reproposer les nombres déjà saisis (changement de catégorie)
 * @return {void}
 */
window.digiriskdolibarr.rpsQuestionnaire.refreshLimits = function(reset) {
  const field    = $(this);
  const form     = field.closest('.rps-session-form');
  const block    = form.find('.rps-session-limits');
  const body     = block.find('tbody');
  const group    = String(form.find('select[name="fk_exposuregroup"]').val() || '0');
  const proposed = (block.data('proposed') || {})[group] || {};
  const units    = (field.val() || []).map(String);
  const typed    = {};

  body.find('tr[data-unit]').each(function() {
    typed[$(this).attr('data-unit')] = $(this).find('input').val();
  });

  body.empty();
  units.forEach(function(unitId) {
    const people = proposed[unitId];
    const label  = field.find('option[value="' + unitId + '"]').text();
    const value  = (reset !== true && typed[unitId] !== undefined) ? typed[unitId] : (people !== undefined ? String(people) : '');
    const input  = $('<input type="number" min="0" step="1" class="width75">')
      .attr('name', 'unit_max[' + unitId + ']')
      .attr('placeholder', block.data('label-no-limit'))
      .attr('aria-label', block.data('label-max') + ' - ' + label)
      .val(value);

    body.append($('<tr>').attr('data-unit', unitId).append(
      $('<td class="rps-session-limits__unit">').text(label),
      $('<td class="center rps-session-limits__people">').text(people !== undefined ? people : '-'),
      $('<td class="center">').append(input)
    ));
  });
  block.find('.rps-session-limits__empty').prop('hidden', units.length > 0);
};

/**
 * Déplie ou replie une ligne sous une unité de travail : le détail de ses moyennes, ou son lien et son QR code.
 *
 * @since   23.10.0
 * @version 23.12.0
 *
 * @return {void}
 */
window.digiriskdolibarr.rpsQuestionnaire.toggleUnitDetail = function() {
  const button = $(this);
  const detail = $('#' + button.attr('aria-controls'));
  const open   = button.attr('aria-expanded') !== 'true';

  button.attr('aria-expanded', open ? 'true' : 'false');
  detail.prop('hidden', !open);
};
