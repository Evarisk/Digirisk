/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    js/modules/psychosocialScope.js
 * \ingroup digiriskdolibarr
 * \brief   Risques psychosociaux : qualification des unités de travail au niveau 0 (onglet de la
 *          société) ou sur la liste des risques de l'unité, évaluation et plan d'action d'une unité
 *          concernée dans sa liste des risques.
 *          Balisage : core/tpl/riskanalysis/risk/digiriskdolibarr_rps_*.tpl.php
 */

/**
 * Initialise l'objet "psychosocialScope" ainsi que la méthode "init" obligatoire pour la bibliothèque DigiriskDolibarr.
 *
 * @since   23.5.1
 * @version 23.5.1
 */
window.digiriskdolibarr.psychosocialScope = {};

/**
 * La méthode appelée automatiquement par la bibliothèque DigiriskDolibarr.
 *
 * @since   23.5.1
 * @version 23.7.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.init = function() {
  window.digiriskdolibarr.psychosocialScope.event();
  window.digiriskdolibarr.psychosocialScope.initStateSelects();
  window.digiriskdolibarr.psychosocialScope.restoreDetail();
  window.digiriskdolibarr.psychosocialScope.detachFilesModals();
  window.digiriskdolibarr.psychosocialScope.bindAnswers();
  window.digiriskdolibarr.psychosocialScope.openFromHash();
};

/**
 * Passe les pastilles de qualification en select2, comme les autres listes de Dolibarr : sans
 * recherche pour trois états, à la largeur de leur libellé, chaque état proposé dans sa pastille.
 * Le select natif reste dessous : son événement change qualifie toujours l'unité.
 *
 * @since   23.7.1
 * @version 23.7.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.initStateSelects = function() {
  if (!$.fn.select2) {
    return;
  }

  // Par lots, quand la page est libre : 2 à 3 ms par liste, les dizaines d'unités du niveau 0
  // retardaient son chargement. D'ici là, la liste native, dessinée de la même façon, qualifie déjà.
  const selects = $('select.rps-state-input:not(.select2-hidden-accessible)').get();
  const later   = function(callback) {
    return window.requestIdleCallback ? window.requestIdleCallback(callback) : setTimeout(callback);
  };
  const next    = function() {
    // Une liste relue entre-temps a pu être prise par un appel suivant
    $(selects.splice(0, 10)).not('.select2-hidden-accessible').select2({
      width: 'auto',
      dropdownAutoWidth: true,
      minimumResultsForSearch: Infinity,
      dropdownCssClass: 'rps-state-dropdown',
      templateResult: function(option) {
        return option.id === undefined ? option.text : $('<span class="rps-state-option"></span>').attr('data-state', option.id).text(option.text);
      }
    }).on('select2:open', function(event) {
      // Le gestionnaire select2:open de Dolibarr donne le focus au champ de recherche, absent ici :
      // sans id ni name, son sélecteur "input[aria-controls*=]" lève une erreur
      event.stopPropagation();
    });
    if (selects.length) {
      later(next);
    }
  };

  if (selects.length) {
    later(next);
  }
};

/**
 * Élément visible d'une pastille de qualification : le select2, ou le select natif sans lui.
 *
 * @since   23.7.1
 * @version 23.7.1
 *
 * @param  {jQuery} select Select natif de la pastille
 * @return {jQuery}        Élément sous lequel demander le motif
 */
window.digiriskdolibarr.psychosocialScope.stateAnchor = function(select) {
  const container = select.next('.select2-container');
  return container.length ? container : select;
};

/**
 * Écoute les réponses de la grille une fois pour toute la page, et garde leur clic pour elle.
 *
 * La fenêtre d'évaluation est rendue avec la liste des risques : l'ajout, la modification ou
 * l'évaluation d'un risque relisent cette liste, et un écouteur posé sur l'ancienne fenêtre partait
 * avec elle. Les réponses ne réagissaient alors plus jusqu'au rechargement de la page.
 *
 * Écouté en capture et arrêté dès le document, le clic ne passe pas non plus par les quelque 200
 * gestionnaires délégués des modules de la page, que jQuery teste un par un : 30 ms par réponse
 * cochée, 2 ms ainsi. jQuery ne sait pas écouter en capture, d'où l'écouteur natif.
 *
 * @since   23.5.1
 * @version 23.10.0
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.bindAnswers = function() {
  document.addEventListener('click', function(event) {
    const answer = event.target.closest ? event.target.closest('#rps_eval_modal .rps-grid-answer') : null;
    if (!answer) {
      return;
    }
    event.stopPropagation();
    window.digiriskdolibarr.psychosocialScope.pickAnswer.call(answer);
  }, true);
};

/**
 * Sort dans la page les fenêtres des fichiers du rapport. Rendues à côté de leur bloc, elles restaient
 * prises dans la ligne de l'unité (son conteneur de requêtes les rogne) ou dans la fenêtre d'évaluation,
 * qu'un clic sur leur fond ou leur croix fermait avec elles. Rafraîchies par leur id après un envoi,
 * elles restent où elles sont.
 *
 * @since   23.5.1
 * @version 23.7.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.detachFilesModals = function() {
  // Marquées pour être retirées quand la liste des risques est relue (refreshUnit)
  $('.rps-unit-card .saturne-files-modal, #rps_eval_modal .saturne-files-modal').addClass('rps-detached-modal').appendTo(document.body);
};

/**
 * Relit la liste des risques de l'unité, comme après l'ajout d'un risque (risk.js) : sa ligne
 * psychosociale, sa fenêtre d'évaluation et le risque psychosocial de la liste suivent sa
 * qualification. Le reste de la page ne bouge pas.
 *
 * @since   23.7.1
 * @version 23.10.0
 *
 * @return {Promise} Résolue une fois la liste remplacée
 */
window.digiriskdolibarr.psychosocialScope.refreshUnit = function() {
  const scope = window.digiriskdolibarr.psychosocialScope;
  const list  = $('.fichecenter.risklist');

  list.addClass('wpeo-loader');
  return Promise.resolve($.get(document.URL)).then(function(resp) {
    $('body > .rps-detached-modal').remove();
    list.html($(resp).find('#searchFormListRisks'));
    scope.initStateSelects();
    scope.detachFilesModals();
    scope.restoreDetail();
  }).catch(function() {
    // Liste illisible : la page entière, qui porte déjà la qualification enregistrée
    window.location.reload();
  }).finally(function() {
    list.removeClass('wpeo-loader');
  });
};

/**
 * La méthode contenant tous les événements des risques psychosociaux.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.event = function() {
  const scope = window.digiriskdolibarr.psychosocialScope;

  // Qualification des unités, au niveau 0
  $(document).on('click', '.rps-scope-table .rps-tab', scope.selectTab);
  $(document).on('input', '.rps-scope-table .rps-search-input', scope.filter);
  $(document).on('keydown', '.rps-scope-table .rps-search-input', scope.keepEnter);
  $(document).on('change', '.rps-scope-table .rps-group-input', scope.filter);
  $(document).on('change', '.rps-scope-table .rps-select', scope.selectRow);
  $(document).on('change', '.rps-scope-table .rps-select-group', scope.selectGroup);
  $(document).on('change', '.rps-scope-table .rps-select-all', scope.selectAll);
  $(document).on('click', '.rps-scope-table .rps-bulk-clear', scope.clearSelection);
  $(document).on('click', '.rps-scope-table .rps-bulk-apply', scope.bulkApply);
  $(document).on('change', '.rps-scope-table .rps-state-input', scope.qualifyRow);
  $(document).on('click', '.rps-scope-table .rps-reason', scope.editReason);
  $(document).on('mousedown', scope.closeReasonOutside);
  $(document).on('keydown', scope.closeReasonOnEscape);

  // Qualification de l'unité consultée, depuis sa liste des risques
  $(document).on('change', '.rps-unit-notice .rps-state-input, .rps-unit-card .rps-state-input', scope.qualifyUnit);
  $(document).on('click', '.rps-unit-notice .rps-reason', scope.editUnitReason);

  // Ligne de l'unité : détail des facteurs et des actions
  $(document).on('click', '.rps-detail-toggle', scope.toggleDetail);
  $(document).on('click', '.rps-task-add-submit', scope.addTask);
  $(document).on('keydown', '.rps-task-add-label', scope.addTaskOnEnter);
  $(document).on('input', '.rps-task-add-label', scope.clearInvalid);

  // Fenêtre d'évaluation d'une unité, ouverte par la modale Saturne
  $(document).on('click', '.rps-open-eval, .rps-open-actions', scope.openAssessment);
  $(document).on('click', '#rps_eval_modal .rps-method', scope.switchMethod);
  $(document).on('click', '#rps-actions-more', scope.toggleActions);
  $(document).on('click', '#rps-eval-save', scope.saveAssessment);
  $(document).on('change', '#rps_eval_modal .rps-grid-import-file', scope.importGrid);
  $(document).on('click', '.rps-consolidate', scope.consolidate);
  $(document).on('click', '.rps-scope-table .rps-consolidate-all, .rps-scope-table .rps-bulk-consolidate', scope.consolidateUnits);

  // Plan d'action de l'unité, tenu depuis le bloc
  $(document).on('change', '.rps-action-item .rps-task-done', scope.saveTaskDone);
  $(document).on('change', '.rps-action-item .rps-task-owner', scope.saveTaskOwner);
  $(document).on('change', '.rps-action-item .rps-task-due', scope.saveTaskDue);
  $(document).on('click', '.rps-action-item .rps-task-delete', scope.deleteTask);
  $(document).on('click', '.rps-action-item .rps-task-unlink', scope.unlinkTask);
  $(document).on('input focus', '.rps-task-link-input', scope.searchLinkableTasks);
  $(document).on('keydown', '.rps-task-link-input', scope.keepEnter);
  $(document).on('click', '.rps-task-link-pick', scope.linkTask);
  $(document).on('click', scope.closeLinkResults);

  // Questions complémentaires de l'entité, dans la fenêtre des critères
  $(document).on('click', '#rps_dict_modal .rps-dict-add', scope.newCriterion);
  $(document).on('click', '#rps_dict_modal .rps-dict-edit-button', scope.editCriterion);
  $(document).on('click', '#rps_dict_modal .rps-dict-cancel', scope.closeCriterionForm);
  $(document).on('click', '#rps_dict_modal .rps-dict-save', scope.saveCriterion);
  $(document).on('click', '#rps_dict_modal .rps-dict-delete', scope.deleteCriterion);
  $(document).on('change', '#rps_dict_modal .rps-dict-toggle', scope.toggleCriterion);
  $(document).on('click', '#rps_dict_modal .rps-dict-reword-button', scope.rewordCriterion);
  $(document).on('click', '#rps_dict_modal .rps-dict-reword-save', scope.saveRewording);
  $(document).on('click', '#rps_dict_modal .rps-dict-restore', scope.restoreRewording);

  // Fenêtre de confirmation, commune aux actions du bloc et de ses fenêtres (#6229)
  $(document).on('click', '#rps_confirm_modal .rps-confirm-ok', scope.acceptConfirm);
  $(document).on('click', '#rps_confirm_modal .rps-confirm-cancel', scope.cancelConfirm);
  $(document).on('mousedown', '#rps_confirm_modal', scope.pressConfirmBackdrop);
  $(document).on('click', '#rps_confirm_modal', scope.clickConfirmBackdrop);
  $(document).on('keydown', '#rps_confirm_modal', scope.confirmKeys);
};

/**
 * Libellé d'un palier de cotation ("51-79 · Elevé"), rendu par le PHP sur le bloc.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @param  {number} level Palier de 1 à 4
 * @return {string}       Libellé du palier
 */
window.digiriskdolibarr.psychosocialScope.scaleLabel = function(level) {
  const labels = $('.rps-scope').first().data('scale-labels') || {};
  return labels[level] || '';
};

/**
 * Message traduit, rendu par le PHP sur le bloc (data-labels) ; chaque %s prend l'argument suivant.
 *
 * @since   23.7.1
 * @version 23.7.1
 *
 * @param  {string} key Clé du message (voir $rpsJsLabels dans digiriskdolibarr_rps_scope_data.tpl.php)
 * @return {string}     Message traduit
 */
window.digiriskdolibarr.psychosocialScope.label = function(key) {
  const labels = $('.rps-scope[data-labels]').first().data('labels') || {};
  const args   = Array.prototype.slice.call(arguments, 1);

  return String(labels[key] || key).replace(/%s/g, function() {
    return args.length ? String(args.shift()) : '';
  });
};

/**
 * Palier de cotation d'une moyenne de facteurs, avec les bornes de rps_scope_band().
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @param  {number} average Moyenne des facteurs cotés
 * @return {number}         Palier de 1 à 4
 */
window.digiriskdolibarr.psychosocialScope.bandOf = function(average) {
  if (average >= 3.5) {
    return 4;
  }
  if (average >= 2.5) {
    return 3;
  }
  if (average >= 1.5) {
    return 2;
  }
  return 1;
};

/**
 * Valeur de niveaux de 1 à 4, comme Risk::getPsychosocialRatingValue() : leur moyenne, ou le plus
 * élevé quand la configuration le demande (data-rating="worst" sur le bloc ou la fenêtre).
 *
 * @since   23.12.0
 * @version 23.12.0
 *
 * @param  {number[]} levels Niveaux de 1 à 4
 * @param  {jQuery}   holder Élément qui porte data-rating, ou l'un de ses descendants
 * @return {?number}         Moyenne ou niveau le plus élevé, null sans niveau
 */
window.digiriskdolibarr.psychosocialScope.rate = function(levels, holder) {
  if (!levels.length) {
    return null;
  }
  if (holder.closest('[data-rating]').attr('data-rating') === 'worst') {
    return Math.max.apply(null, levels);
  }
  return levels.reduce((sum, value) => sum + value, 0) / levels.length;
};

/**
 * Affiche une cotation sur une pastille .rps-band, ou "non cotée" au palier 0.
 *
 * @since   23.5.1
 * @version 23.7.1
 *
 * @param  {jQuery} band  Pastille de cotation
 * @param  {number} level Palier de 0 à 4
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.setBand = function(band, level) {
  const scope = window.digiriskdolibarr.psychosocialScope;

  band.attr('data-scale', level);
  scope.setText(band, level > 0 ? scope.scaleLabel(level) : scope.label('notRated'));
};

/**
 * Affiche un niveau dans une case de facteur de la fenêtre d'évaluation, ou la vide au niveau 0.
 * Le chiffre est affiché par le CSS depuis data-scale : écrire du texte dans une case rendue vide
 * y insérerait un nœud (voir setText).
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @param  {jQuery} cell  Case de facteur
 * @param  {number} level Niveau de 0 à 4
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.setCell = function(cell, level) {
  cell.attr('data-scale', level || 0);
};

/**
 * Remplace le texte d'éléments en réécrivant leur nœud texte, sans rien faire quand il est déjà
 * le bon. jQuery .text() vide l'élément et y insère un nouveau nœud : toute insertion réveille les
 * règles :has() de la page (thème, autres modules), qui restylent alors des milliers d'éléments,
 * une trentaine de millisecondes à chaque fois sur la liste des risques.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @param  {jQuery}        elements Éléments à mettre à jour
 * @param  {string|number} text     Nouveau texte
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.setText = function(elements, text) {
  text = String(text);
  elements.each(function() {
    const node = this.firstChild;
    if (node && node.nodeType === Node.TEXT_NODE && !node.nextSibling) {
      if (node.data !== text) {
        node.data = text;
      }
    } else if (this.textContent !== text) {
      this.textContent = text;
    }
  });
};

/**
 * Envoie une requête à core/ajax/save_rps_assessment.php.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @param  {Object} payload Données envoyées en JSON
 * @return {Promise}        Réponse décodée : {ok, body}
 */
window.digiriskdolibarr.psychosocialScope.post = function(payload) {
  const endpoint = $('.rps-scope').first().data('endpoint');
  const token    = window.saturne.toolbox.getToken();

  return fetch(endpoint + '?token=' + token, {
    method: 'POST',
    headers: {'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
    body: JSON.stringify(payload),
    credentials: 'same-origin'
  }).then(function(response) {
    return response.json().then(function(body) {
      return {ok: response.ok && body && body.success, body: body};
    });
  });
};

/* ---------------------------------------------------------------------------
 * Qualification des unités de travail
 * ------------------------------------------------------------------------ */

/**
 * Libellé d'un état de qualification.
 *
 * @since   23.5.1
 * @version 23.7.1
 *
 * @param  {string} state État : 1, 0 ou -1
 * @return {string}       Libellé de l'état
 */
window.digiriskdolibarr.psychosocialScope.stateLabel = function(state) {
  const key = {'1': 'stateConcerned', '0': 'stateNotConcerned', '-1': 'stateToQualify'}[String(state)];
  return key ? window.digiriskdolibarr.psychosocialScope.label(key) : '';
};

/**
 * Texte comparé par la recherche, sans accents ni majuscules : « peinture » trouve « Peinture ».
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @param  {string} text Texte d'origine
 * @return {string}      Texte normalisé
 */
window.digiriskdolibarr.psychosocialScope.normalize = function(text) {
  return String(text || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
};

/**
 * Recalcule l'en-tête et les compteurs des onglets après un changement de qualification.
 * La cotation du bloc est la moyenne des unités évaluées, ou la plus exposée selon la configuration,
 * comme côté PHP ; la moyenne prend le séparateur décimal de la langue (data-decimal du bloc).
 *
 * @since   23.5.1
 * @version 23.12.0
 *
 * @param  {jQuery} block Bloc de qualification
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.refreshScope = function(block) {
  const scope  = window.digiriskdolibarr.psychosocialScope;
  const counts = {all: 0, '1': 0, '0': 0, '-1': 0};
  const values = [];
  let concerned = 0;

  block.find('.rps-row').each(function() {
    const state = $(this).attr('data-state');
    counts.all++;
    counts[state]++;
    if (state !== '1') {
      return;
    }
    concerned++;
    const average = parseFloat($(this).attr('data-average'));
    if (!isNaN(average)) {
      values.push(average);
    }
  });

  block.find('.rps-tab').each(function() {
    scope.setText($(this).find('.rps-tab-count'), counts[$(this).attr('data-filter')] || 0);
  });

  // Moyenne des unités évaluées, ou unité la plus exposée : le niveau le plus élevé est un palier entier
  const assessed = values.length;
  const value    = scope.rate(values, block);
  const worst    = block.closest('[data-rating]').attr('data-rating') === 'worst';
  scope.setText(block.find('#rps-average'), assessed > 0 ? value.toFixed(worst ? 0 : 2).replace('.', block.closest('.rps-scope').attr('data-decimal') || ',') : '—');
  scope.setText(block.find('#rps-done'), assessed);
  scope.setText(block.find('#rps-concerned'), concerned);
  block.find('#rps-bar').val(concerned > 0 ? Math.round(100 * assessed / concerned) : 0);
  scope.setBand(block.find('#rps-band'), assessed > 0 ? scope.bandOf(value) : 0);
};

/**
 * Applique l'onglet, la recherche et le regroupement : masque les unités écartées, et les
 * groupements dont aucune unité ne reste affichée.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @param  {jQuery} block Bloc de qualification
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.applyFilters = function(block) {
  const scope   = window.digiriskdolibarr.psychosocialScope;
  const filter  = block.find('.rps-tab.is-on').attr('data-filter') || 'all';
  const term    = scope.normalize(block.find('.rps-search-input').val()).trim();
  const grouped = block.find('.rps-group-input').is(':checked');
  const shown   = {};
  let visible   = 0;

  block.find('.rps-row').each(function() {
    const row  = $(this);
    const show = (filter === 'all' || row.attr('data-state') === filter)
      && (term === '' || scope.normalize(row.attr('data-search')).indexOf(term) !== -1);

    row.toggleClass('rps-hidden', !show);
    if (show) {
      visible++;
      shown[row.attr('data-group')] = true;
    }
  });

  block.find('.rps-group-row').each(function() {
    $(this).toggleClass('rps-hidden', !grouped || !shown[$(this).attr('data-group')]);
  });
  block.find('.rps-empty').toggleClass('rps-hidden', visible > 0);
  scope.refreshSelection(block);
};

/**
 * Change d'onglet : toutes les unités, ou celles d'un état.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.selectTab = function() {
  const block = $(this).closest('.rps-scope');

  block.find('.rps-tab').removeClass('is-on');
  $(this).addClass('is-on');
  window.digiriskdolibarr.psychosocialScope.applyFilters(block);
};

/**
 * Relance le filtre après une saisie dans la recherche ou un changement de regroupement.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.filter = function() {
  window.digiriskdolibarr.psychosocialScope.applyFilters($(this).closest('.rps-scope'));
};

/**
 * Unités cochées, affichées ou non par les filtres.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @param  {jQuery} block Bloc de qualification
 * @return {jQuery}       Lignes sélectionnées
 */
window.digiriskdolibarr.psychosocialScope.selectedRows = function(block) {
  return block.find('.rps-row').filter(function() {
    return $(this).find('.rps-select').is(':checked');
  });
};

/**
 * Met à jour les cases d'en-tête et la barre d'actions groupées : elle remplace le pied du bloc
 * tant qu'une unité est sélectionnée.
 *
 * @since   23.5.1
 * @version 23.7.1
 *
 * @param  {jQuery} block Bloc de qualification
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.refreshSelection = function(block) {
  const selected = window.digiriskdolibarr.psychosocialScope.selectedRows(block);
  const allTicked = function(rows) {
    return rows.length > 0 && rows.find('.rps-select:not(:checked)').length === 0;
  };

  block.find('.rps-row').each(function() {
    $(this).toggleClass('is-selected', $(this).find('.rps-select').is(':checked'));
  });
  block.find('.rps-group-row').each(function() {
    $(this).find('.rps-select-group').prop('checked', allTicked(block.find('.rps-row[data-group="' + $(this).attr('data-group') + '"]').not('.rps-hidden')));
  });
  block.find('.rps-select-all').prop('checked', allTicked(block.find('.rps-row').not('.rps-hidden')));

  block.find('.rps-bulk').toggleClass('rps-hidden', selected.length === 0);
  block.find('.rps-foot').toggleClass('rps-hidden', selected.length > 0);
  window.digiriskdolibarr.psychosocialScope.setText(block.find('.rps-bulk-count'), window.digiriskdolibarr.psychosocialScope.label(selected.length > 1 ? 'unitsSelected' : 'unitSelected', selected.length));
};

/**
 * Coche ou décoche une unité.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.selectRow = function() {
  window.digiriskdolibarr.psychosocialScope.refreshSelection($(this).closest('.rps-scope'));
};

/**
 * Coche ou décoche les unités affichées d'un groupement.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.selectGroup = function() {
  const block = $(this).closest('.rps-scope');
  const group = $(this).closest('.rps-group-row').attr('data-group');

  block.find('.rps-row[data-group="' + group + '"]').not('.rps-hidden').find('.rps-select').prop('checked', $(this).is(':checked'));
  window.digiriskdolibarr.psychosocialScope.refreshSelection(block);
};

/**
 * Coche ou décoche toutes les unités affichées.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.selectAll = function() {
  const block = $(this).closest('.rps-scope');

  block.find('.rps-row').not('.rps-hidden').find('.rps-select').prop('checked', $(this).is(':checked'));
  window.digiriskdolibarr.psychosocialScope.refreshSelection(block);
};

/**
 * Vide la sélection.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.clearSelection = function() {
  const block = $(this).closest('.rps-scope');

  block.find('.rps-select').prop('checked', false);
  window.digiriskdolibarr.psychosocialScope.refreshSelection(block);
};

/**
 * Affiche un état sur la ligne d'une unité : la feuille de style montre alors ses facteurs,
 * son motif ou le lien d'évaluation.
 *
 * @since   23.5.1
 * @version 23.7.1
 *
 * @param  {jQuery} row    Ligne de l'unité
 * @param  {string} state  État : 1, 0 ou -1
 * @param  {string} reason Motif de non-exposition
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.setRowState = function(row, state, reason) {
  row.attr('data-state', state);
  // change.select2 redessine la pastille sans qualifier l'unité une seconde fois
  row.find('.rps-state-input').val(state).trigger('change.select2');
  row.find('.rps-state-select').attr('data-state', state);
  window.digiriskdolibarr.psychosocialScope.setText(row.find('.rps-reason-text'), state === '0' ? reason : '');
};

/**
 * Enregistre la qualification d'une ou plusieurs unités, en un seul appel.
 *
 * @since   23.5.1
 * @version 23.7.1
 *
 * @param  {jQuery} rows   Lignes des unités
 * @param  {string} state  État : 1, 0 ou -1
 * @param  {string} reason Motif de non-exposition
 * @return {Promise}       Vrai une fois enregistré
 */
window.digiriskdolibarr.psychosocialScope.saveScope = function(rows, state, reason) {
  const scope = window.digiriskdolibarr.psychosocialScope;

  return scope.post({
    action: 'scope',
    fk_elements: rows.map(function() {
      return parseInt($(this).attr('data-element'), 10);
    }).get(),
    concerned: parseInt(state, 10),
    reason: (reason || '').trim()
  }).then(function(result) {
    if (!result.ok) {
      window.alert((result.body && result.body.error) ? result.body.error : scope.label('qualificationNotSaved'));
    }
    return result.ok;
  }).catch(function() {
    window.alert(scope.label('qualificationNotSaved'));
    return false;
  });
};

/**
 * Qualifie des unités : une unité non concernée doit porter un motif, demandé une seule fois
 * pour toute la sélection. Le changement se défait depuis la notification qui le confirme.
 *
 * @since   23.5.1
 * @version 23.7.1
 *
 * @param  {jQuery} block   Bloc de qualification
 * @param  {jQuery} rows    Lignes des unités
 * @param  {string} state   Nouvel état : 1, 0 ou -1
 * @param  {Object} options anchor : élément sous lequel demander le motif, onCancel : appelée si rien
 *                          n'est enregistré, onSaved : appelée une fois enregistré
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.qualifyRows = function(block, rows, state, options) {
  const scope = window.digiriskdolibarr.psychosocialScope;
  rows = rows.filter(function() {
    return $(this).attr('data-state') !== state;
  });
  if (!rows.length) {
    if (options.onCancel) {
      options.onCancel();
    }
    return;
  }

  const apply = function(reason) {
    const before = rows.map(function() {
      return {row: this, state: $(this).attr('data-state'), reason: $(this).find('.rps-reason-text').text().trim()};
    }).get();

    scope.saveScope(rows, state, reason).then(function(saved) {
      if (!saved) {
        if (options.onCancel) {
          options.onCancel();
        }
        return;
      }
      rows.each(function() {
        scope.setRowState($(this), state, reason);
      });
      if (options.onSaved) {
        options.onSaved();
      }
      scope.refreshScope(block);
      scope.applyFilters(block);

      const subject = rows.length === 1 ? rows.find('.rps-unit-ref').text().trim() + ' · ' + rows.find('.rps-unit-label').text().trim() : scope.label('unitsCount', rows.length);
      scope.toast(subject + ' → ' + scope.stateLabel(state), function() {
        scope.restoreStates(block, before);
      });
    });
  };

  if (state === '0') {
    scope.askReason(options.anchor, block, rows.length, rows.length === 1 ? rows.find('.rps-reason-text').text().trim() : '', apply, options.onCancel);
  } else {
    apply('');
  }
};

/**
 * Remet les unités dans l'état qu'elles avaient avant un changement, motif compris.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @param  {jQuery} block  Bloc de qualification
 * @param  {Array}  before État et motif de chaque unité avant le changement
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.restoreStates = function(block, before) {
  const scope   = window.digiriskdolibarr.psychosocialScope;
  const batches = {};

  // Un appel par couple état et motif : les unités qui le partagent repartent ensemble
  before.forEach(function(entry) {
    const key = entry.state + '|' + entry.reason;
    batches[key] = batches[key] || {state: entry.state, reason: entry.reason, rows: []};
    batches[key].rows.push(entry.row);
  });

  Object.values(batches).reduce(function(chain, batch) {
    return chain.then(function() {
      return scope.saveScope($(batch.rows), batch.state, batch.reason).then(function(saved) {
        if (saved) {
          $(batch.rows).each(function() {
            scope.setRowState($(this), batch.state, batch.reason);
          });
        }
      });
    });
  }, Promise.resolve()).then(function() {
    scope.refreshScope(block);
    scope.applyFilters(block);
  });
};

/**
 * Qualifie une unité depuis la liste déroulante de sa ligne.
 *
 * @since   23.5.1
 * @version 23.7.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.qualifyRow = function() {
  const scope    = window.digiriskdolibarr.psychosocialScope;
  const select   = $(this);
  const row      = select.closest('.rps-row');
  const previous = row.attr('data-state');

  scope.qualifyRows(row.closest('.rps-scope'), row, select.val(), {
    anchor: scope.stateAnchor(select),
    onCancel: function() {
      select.val(previous).trigger('change.select2');
    }
  });
};

/**
 * Qualifie toutes les unités sélectionnées.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.bulkApply = function() {
  const scope = window.digiriskdolibarr.psychosocialScope;
  const block = $(this).closest('.rps-scope');

  scope.qualifyRows(block, scope.selectedRows(block), $(this).attr('data-state'), {
    anchor: $(this),
    onSaved: function() {
      block.find('.rps-select').prop('checked', false);
    }
  });
};

/**
 * Consolide les anciens risques psychosociaux de plusieurs unités : toutes celles qui en portent (bouton de la
 * note), ou celles de la sélection du tableau. Un récapitulatif est confirmé avant de lancer (#6229), puis le
 * compte rendu du serveur s'affiche : unités consolidées, risques archivés, échecs (#5883).
 *
 * @since   23.10.1
 * @version 23.15.0
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.consolidateUnits = function() {
  const scope  = window.digiriskdolibarr.psychosocialScope;
  const button = $(this);
  const block  = button.closest('.rps-scope');
  const all    = button.hasClass('rps-consolidate-all');
  const rows   = (all ? block.find('.rps-row') : scope.selectedRows(block)).filter(function() {
    return parseInt($(this).attr('data-legacy'), 10) > 0;
  });

  if (!rows.length) {
    window.alert(scope.label('consolidateNoneSelected'));
    return;
  }

  const ids   = [];
  const units = [];
  let risks   = 0;
  rows.each(function() {
    const legacy = parseInt($(this).attr('data-legacy'), 10);
    ids.push(parseInt($(this).attr('data-element'), 10));
    units.push({
      label: $(this).find('.rps-unit-ref').text().trim(),
      detail: $(this).find('.rps-unit-label').text().trim() + ' · ' + scope.label('consolidateUnitRisks', legacy)
    });
    risks += legacy;
  });

  scope.confirm({
    title: scope.label('consolidateAllTitle', ids.length),
    text: scope.label('consolidateAllText', risks),
    items: units,
    note: scope.label($('#rps_confirm_modal').attr('data-rating') === 'worst' ? 'consolidateAllRatedWorst' : 'consolidateAllRatedAverage'),
    warning: scope.label('consolidateIrreversible'),
    confirm: scope.label('consolidate')
  }).then(function(confirmed) {
    if (!confirmed) {
      return;
    }

    const label = button.html();
    button.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> ').append(document.createTextNode(scope.label('consolidating')));
    scope.post({action: 'consolidate_all', fk_elements: ids}).then(function(result) {
      window.alert((result.body && (result.body.message || result.body.error)) ? (result.body.message || result.body.error) : scope.label('consolidationFailed'));
      window.location.reload();
    }).catch(function() {
      button.prop('disabled', false).html(label);
      window.alert(scope.label('consolidationFailed'));
    });
  });
};

/**
 * Modifie le motif d'une unité non concernée.
 *
 * @since   23.5.1
 * @version 23.7.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.editReason = function() {
  const scope = window.digiriskdolibarr.psychosocialScope;
  const row   = $(this).closest('.rps-row');
  const block = row.closest('.rps-scope');

  scope.askReason($(this), block, 1, row.find('.rps-reason-text').text().trim(), function(reason) {
    scope.saveScope(row, '0', reason).then(function(saved) {
      if (saved) {
        scope.setRowState(row, '0', reason);
        scope.toast(row.find('.rps-unit-ref').text().trim() + ' · ' + scope.label('reasonSaved'));
      }
    });
  });
};

/**
 * Qualifie l'unité consultée depuis la pastille de sa liste des risques, puis relit cette liste :
 * son état décide de la ligne psychosociale, de la fenêtre d'évaluation et du risque affiché.
 * Le changement se défait depuis la notification qui le confirme.
 *
 * @since   23.7.1
 * @version 23.7.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.qualifyUnit = function() {
  const scope    = window.digiriskdolibarr.psychosocialScope;
  const select   = $(this);
  const block    = select.closest('.rps-scope');
  const state    = select.val();
  const previous = select.closest('.rps-state-select').attr('data-state');
  const before   = block.find('.rps-reason').attr('data-reason') || '';
  const cancel   = function() {
    select.val(previous).trigger('change.select2');
  };
  // La ligne est remplacée par la relecture : on retrouve la nouvelle pour défaire
  const current = function() {
    return $('.rps-unit-notice, .rps-unit-card').first();
  };
  const save = function(reason) {
    select.prop('disabled', true);
    scope.saveScope(block, state, reason).then(function(saved) {
      if (!saved) {
        select.prop('disabled', false);
        cancel();
        return;
      }
      scope.refreshUnit().then(function() {
        scope.toast(block.attr('data-ref') + ' → ' + scope.stateLabel(state), function() {
          scope.saveScope(current(), previous, before).then(function(restored) {
            if (restored) {
              scope.refreshUnit();
            }
          });
        });
      });
    });
  };

  if (state === '0') {
    scope.askReason(scope.stateAnchor(select), block, 1, '', save, cancel);
  } else {
    save('');
  }
};

/**
 * Modifie le motif de l'unité consultée, déclarée non concernée.
 *
 * @since   23.7.1
 * @version 23.7.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.editUnitReason = function() {
  const scope  = window.digiriskdolibarr.psychosocialScope;
  const button = $(this);
  const block  = button.closest('.rps-scope');

  scope.askReason(button, block, 1, button.attr('data-reason') || '', function(reason) {
    scope.saveScope(block, '0', reason).then(function(saved) {
      if (saved) {
        button.attr('data-reason', reason);
        scope.setText(button.find('.rps-reason-text'), reason);
        scope.toast(block.attr('data-ref') + ' · ' + scope.label('reasonSaved'));
      }
    });
  });
};

/**
 * Demande le motif de non-exposition dans une bulle, sous l'élément qui l'a déclenchée. Les motifs
 * déjà donnés sur ce document unique sont proposés d'un clic : ceux des lignes du tableau au niveau 0,
 * ceux des autres unités (data-reasons) sur la page d'une unité.
 *
 * @since   23.5.1
 * @version 23.7.1
 *
 * @param  {jQuery}   anchor   Élément sous lequel placer la bulle
 * @param  {jQuery}   block    Bloc de qualification
 * @param  {number}   count    Nombre d'unités concernées par le motif
 * @param  {string}   current  Motif actuel
 * @param  {Function} onOk     Appelée avec le motif validé
 * @param  {Function} onCancel Appelée si la bulle est fermée sans motif
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.askReason = function(anchor, block, count, current, onOk, onCancel) {
  const scope   = window.digiriskdolibarr.psychosocialScope;
  const reasons = {};

  scope.closeReason();
  block.find('.rps-row[data-state="0"] .rps-reason-text').each(function() {
    const reason = $(this).text().trim();
    if (reason !== '') {
      reasons[reason] = true;
    }
  });
  (block.data('reasons') || []).forEach(function(reason) {
    reasons[reason] = true;
  });

  const popup = $('<div class="rps-pop" role="dialog"></div>');
  popup.append($('<div class="rps-pop-title"></div>').text(scope.label('reasonTitle') + (count > 1 ? ' · ' + scope.label('unitsCount', count) : '')));
  const chips = $('<div class="rps-pop-chips"></div>');
  Object.keys(reasons).slice(0, 6).forEach(function(reason) {
    chips.append($('<button type="button" class="rps-pop-chip"></button>').text(reason));
  });
  if (chips.children().length) {
    popup.append(chips);
  }
  const input = $('<input type="text" class="rps-pop-input">').attr('placeholder', scope.label('reasonPlaceholder')).val(current);
  popup.append(input);
  popup.append($('<div class="rps-pop-actions"></div>').append(
    $('<button type="button" class="wpeo-button button-grey button-size-small rps-pop-cancel"></button>').text(scope.label('cancel')),
    $('<button type="button" class="wpeo-button button-blue button-size-small rps-pop-ok"></button>').text(scope.label('validate'))
  ));
  $('body').append(popup);

  // Sous l'élément, ou au-dessus quand la place manque en bas de l'écran
  const rect = anchor[0].getBoundingClientRect();
  let top    = rect.bottom + 6;
  if (top + popup.outerHeight() > window.innerHeight - 8) {
    top = Math.max(8, rect.top - popup.outerHeight() - 6);
  }
  popup.css({
    top: top + window.scrollY,
    left: Math.min(Math.max(8, rect.left), window.innerWidth - popup.outerWidth() - 8) + window.scrollX
  });

  scope.reasonPopup = {element: popup, onCancel: onCancel};

  const validate = function() {
    const reason = input.val().trim();
    if (reason === '') {
      input.addClass('is-invalid').trigger('focus');
      return;
    }
    scope.reasonPopup.onCancel = null;
    scope.closeReason();
    onOk(reason);
  };

  popup.on('click', '.rps-pop-chip', function() {
    input.val($(this).text()).removeClass('is-invalid').trigger('focus');
  });
  popup.on('click', '.rps-pop-ok', validate);
  popup.on('click', '.rps-pop-cancel', scope.closeReason);
  input.on('keydown', function(event) {
    if (event.key === 'Enter') {
      event.preventDefault();
      validate();
    }
  });
  // Après coup : le select2 qui a demandé le motif reprend le focus en se refermant
  setTimeout(function() {
    input.trigger('focus');
  });
};

/**
 * Ferme la bulle du motif ; fermée sans motif, le changement est abandonné.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @return {boolean} Vrai si une bulle était ouverte
 */
window.digiriskdolibarr.psychosocialScope.closeReason = function() {
  const popup = window.digiriskdolibarr.psychosocialScope.reasonPopup;
  if (!popup) {
    return false;
  }

  window.digiriskdolibarr.psychosocialScope.reasonPopup = null;
  popup.element.remove();
  if (popup.onCancel) {
    popup.onCancel();
  }
  return true;
};

/**
 * Ferme la bulle du motif sur un clic en dehors.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @param  {Event} event Appui de la souris
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.closeReasonOutside = function(event) {
  if (window.digiriskdolibarr.psychosocialScope.reasonPopup && !$(event.target).closest('.rps-pop').length) {
    window.digiriskdolibarr.psychosocialScope.closeReason();
  }
};

/**
 * Ferme la bulle du motif sur Échap.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @param  {Event} event Touche enfoncée
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.closeReasonOnEscape = function(event) {
  if (event.key === 'Escape') {
    window.digiriskdolibarr.psychosocialScope.closeReason();
  }
};

/**
 * Confirme un enregistrement en bas de l'écran, avec de quoi le défaire.
 *
 * @since   23.5.1
 * @version 23.7.1
 *
 * @param  {string}   message Message affiché
 * @param  {Function} onUndo  Appelée par le bouton Annuler, absent sans elle
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.toast = function(message, onUndo) {
  const scope = window.digiriskdolibarr.psychosocialScope;
  const toast = $('<div class="rps-toast" role="status"></div>').append($('<span></span>').text(message));

  $('.rps-toast').remove();
  clearTimeout(scope.toastTimer);
  if (onUndo) {
    toast.append($('<button type="button" class="rps-toast-undo"></button>').text(scope.label('undo')).on('click', function() {
      toast.remove();
      onUndo();
    }));
  }
  $('body').append(toast);
  scope.toastTimer = setTimeout(function() {
    toast.remove();
  }, 6000);
};

/**
 * Demande une confirmation dans la fenêtre #rps_confirm_modal, à la place de window.confirm() (#6229) : un titre
 * qui nomme l'action, ce qu'elle va changer, et un bouton qui dit ce qu'il fait. Annuler, la croix, Échap et un
 * clic sur le fond répondent non. Ouverte par-dessus la fenêtre d'évaluation ou celle des critères, elle se ferme
 * seule.
 *
 * @since   23.15.0
 * @version 23.15.0
 *
 * @param  {Object}  options           Contenu de la fenêtre
 * @param  {string}  options.title     Titre
 * @param  {string}  options.text      Texte principal
 * @param  {Array}   [options.items]   Étiquettes listées sous le texte : {label, detail}
 * @param  {Node}    [options.rows]    Ou des lignes <li> déjà rendues par le TPL, une sous l'autre
 * @param  {string}  [options.note]    Paragraphe sous la liste
 * @param  {string}  [options.warning] Mise en garde, en dernier
 * @param  {string}  options.confirm   Libellé du bouton qui confirme
 * @param  {boolean} [options.danger]  Bouton rouge et focus sur Annuler, pour une suppression
 * @return {Promise<boolean>}          Vrai si l'utilisateur confirme
 */
window.digiriskdolibarr.psychosocialScope.confirm = function(options) {
  const scope = window.digiriskdolibarr.psychosocialScope;
  const modal = $('#rps_confirm_modal');
  const items = modal.find('.rps-confirm-items').empty();

  // Une fenêtre restée ouverte répond non avant d'être reprise
  scope.closeConfirm(false);

  (options.items || []).forEach(function(item) {
    items.append($('<li></li>').append($('<b></b>').text(item.label), $('<span class="rps-confirm-item-detail"></span>').text(item.detail)));
  });
  items.append(options.rows || []).toggleClass('rps-confirm-rows', !!options.rows);
  items.prop('hidden', !items.children().length);

  modal.find('#rps-confirm-title').text(options.title);
  modal.find('.rps-confirm-text').text(options.text);
  modal.find('.rps-confirm-note').prop('hidden', !options.note).text(options.note || '');
  modal.find('.rps-confirm-warning').prop('hidden', !options.warning).find('span').text(options.warning || '');
  modal.find('.rps-confirm-ok').text(options.confirm).toggleClass('button-red', !!options.danger).toggleClass('button-blue', !options.danger);

  return new Promise(function(resolve) {
    scope.confirmState = {resolve: resolve, opener: document.activeElement};
    modal.addClass('modal-active');
    modal.find(options.danger ? '.modal-footer .rps-confirm-cancel' : '.rps-confirm-ok').trigger('focus');
  });
};

/**
 * Ferme la fenêtre de confirmation avec sa réponse, et rend le focus à ce qui l'a ouverte.
 *
 * @since   23.15.0
 * @version 23.15.0
 *
 * @param  {boolean} answer Réponse donnée à la demande
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.closeConfirm = function(answer) {
  const scope = window.digiriskdolibarr.psychosocialScope;
  const state = scope.confirmState;

  if (!state) {
    return;
  }
  scope.confirmState = null;
  $('#rps_confirm_modal').removeClass('modal-active');
  if (state.opener && document.body.contains(state.opener)) {
    state.opener.focus();
  }
  state.resolve(answer);
};

/**
 * Bouton qui confirme.
 *
 * @since   23.15.0
 * @version 23.15.0
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.acceptConfirm = function() {
  window.digiriskdolibarr.psychosocialScope.closeConfirm(true);
};

/**
 * Annuler, ou la croix.
 *
 * @since   23.15.0
 * @version 23.15.0
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.cancelConfirm = function() {
  window.digiriskdolibarr.psychosocialScope.closeConfirm(false);
};

/**
 * Retient si l'appui commence sur le fond de la fenêtre : un texte sélectionné jusqu'au fond donne aussi un clic
 * sur lui, qui ne doit pas la fermer.
 *
 * @since   23.15.0
 * @version 23.15.0
 *
 * @param  {Event} event Appui de la souris
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.pressConfirmBackdrop = function(event) {
  window.digiriskdolibarr.psychosocialScope.confirmBackdropPressed = event.target === this;
};

/**
 * Un clic sur le fond répond non.
 *
 * @since   23.15.0
 * @version 23.15.0
 *
 * @param  {Event} event Clic
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.clickConfirmBackdrop = function(event) {
  const scope = window.digiriskdolibarr.psychosocialScope;

  if (event.target === this && scope.confirmBackdropPressed) {
    scope.closeConfirm(false);
  }
  scope.confirmBackdropPressed = false;
};

/**
 * Clavier de la fenêtre de confirmation : Échap répond non, Tab reste dans la fenêtre. Saturne ferme la première
 * fenêtre ouverte sur Échap et clique le premier bouton de son pied sur Entrée : par-dessus la fenêtre d'évaluation,
 * ce serait elle. Rien ne sort donc d'ici ; Entrée garde son effet natif sur le bouton qui a le focus.
 *
 * @since   23.15.0
 * @version 23.15.0
 *
 * @param  {Event} event Touche enfoncée
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.confirmKeys = function(event) {
  event.stopPropagation();

  if (event.key === 'Escape') {
    event.preventDefault();
    window.digiriskdolibarr.psychosocialScope.closeConfirm(false);
    return;
  }

  if (event.key === 'Tab') {
    const buttons = $(this).find('button');
    const first   = buttons.first()[0];
    const last    = buttons.last()[0];
    if (event.shiftKey && (document.activeElement === first || !buttons.is(document.activeElement))) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  }
};

/**
 * Suit les liens vers le bloc : #rps-unit-ID sur l'onglet du niveau 0 montre la ligne de l'unité,
 * #rps-eval sur une unité ouvre son évaluation.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.openFromHash = function() {
  const hash = window.location.hash;

  // Retour après l'enregistrement d'une question complémentaire : la fenêtre des critères se rouvre
  if (window.sessionStorage.getItem('digiriskRpsCriteria') && $('#rps_dict_modal').length) {
    window.sessionStorage.removeItem('digiriskRpsCriteria');
    $('#rps_dict_modal').addClass('modal-active');
    return;
  }

  if (hash === '#rps-eval') {
    // Retiré de l'adresse : recharger la page après l'enregistrement ne doit pas rouvrir l'évaluation
    window.history.replaceState(null, '', window.location.pathname + window.location.search);
    // Ouverte ici, sans passer par le clic du bouton : la modale Saturne peut ne pas encore l'écouter
    window.digiriskdolibarr.psychosocialScope.openAssessment.call($('.rps-open-eval').first());
    return;
  }

  const match = /^#rps-unit-(\d+)$/.exec(hash);
  const row   = match ? $('.rps-scope-table .rps-row[data-element="' + match[1] + '"]') : $();
  if (!row.length) {
    return;
  }

  const block = row.closest('.rps-scope');
  block.find('.rps-tab').removeClass('is-on').filter('[data-filter="all"]').addClass('is-on');
  block.find('.rps-search-input').val('');
  window.digiriskdolibarr.psychosocialScope.applyFilters(block);
  row[0].scrollIntoView({block: 'center'});
  row.addClass('rps-flash');
};

/* ---------------------------------------------------------------------------
 * Évaluation d'une unité de travail
 * ------------------------------------------------------------------------ */

/**
 * Volet de la méthode affichée dans la fenêtre d'évaluation.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @return {jQuery} Volet actif
 */
window.digiriskdolibarr.psychosocialScope.activePane = function() {
  const modal = $('#rps_eval_modal');
  return modal.find('.rps-pane[data-method="' + modal.attr('data-method') + '"]');
};

/**
 * Ouvre la fenêtre d'évaluation, ce que fait aussi la modale Saturne : elle est remise à jour, et
 * le bouton Actions l'amène directement sur sa section.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.openAssessment = function() {
  // La modale Saturne l'ouvre aussi : celui des deux scripts initialisé le premier suffit
  $('#rps_eval_modal').addClass('modal-active');
  window.digiriskdolibarr.psychosocialScope.refreshAssessment();

  if ($(this).hasClass('rps-open-actions')) {
    setTimeout(function() {
      const section = document.getElementById('rps-eval-actions');
      if (section) {
        section.scrollIntoView({block: 'start'});
      }
    }, 0);
  }
};

/**
 * Change de méthode : seul le volet affiché est lu et enregistré, celui qu'on quitte est remis à zéro.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.switchMethod = function() {
  const modal  = $('#rps_eval_modal');
  const method = $(this).attr('data-method');
  if (method === modal.attr('data-method')) {
    return;
  }

  window.digiriskdolibarr.psychosocialScope.activePane().find('.rps-grid-answer.is-picked').removeClass('is-picked');
  modal.attr('data-method', method);
  modal.find('.rps-method').removeClass('is-on');
  $(this).addClass('is-on');
  window.digiriskdolibarr.psychosocialScope.refreshAssessment();
};

/**
 * Retient une réponse, ou la retire si elle l'était déjà : un clic par erreur se rattrape.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.pickAnswer = function() {
  const wasPicked = $(this).hasClass('is-picked');

  $(this).siblings().addBack().removeClass('is-picked');
  $(this).toggleClass('is-picked', !wasPicked);
  // Un critère resté sans réponse dans la grille importée n'est plus signalé une fois répondu
  $(this).closest('.rps-grid-row').removeClass('is-import-missing');
  window.digiriskdolibarr.psychosocialScope.refreshAssessment();
};

/**
 * Recalcule la fenêtre d'évaluation : avancement, facteurs, cotation retenue et actions.
 * Un facteur prend la moyenne de ses critères et la cotation celle des facteurs, ou le niveau le
 * plus élevé à chaque étape si la configuration le demande (data-rating de la fenêtre).
 *
 * @since   23.5.1
 * @version 23.12.0
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.refreshAssessment = function() {
  const scope = window.digiriskdolibarr.psychosocialScope;
  const modal = $('#rps_eval_modal');
  const rows  = scope.activePane().find('.rps-grid-row');
  const criteria = {};
  const factors  = {};
  let answered   = 0;

  rows.each(function() {
    const picked = $(this).find('.rps-grid-answer.is-picked');
    if (!picked.length) {
      return;
    }
    answered++;
    const factor = parseInt($(this).attr('data-sub-category'), 10);
    // Les positions 6 et 7 décrivent le contexte et l'impact : hors cotation
    if (factor <= 5) {
      (criteria[factor] = criteria[factor] || []).push(parseInt(picked.attr('data-scale'), 10));
    }
  });

  Object.keys(criteria).forEach(function(factor) {
    factors[factor] = scope.bandOf(scope.rate(criteria[factor], modal));
  });

  scope.setText(modal.find('#rps-eval-answered'), answered);
  scope.setText(modal.find('#rps-eval-total'), rows.length);
  modal.find('.rps-grid-factors .rps-cell').each(function() {
    scope.setCell($(this), factors[$(this).attr('data-factor')]);
  });

  const levels = Object.values(factors);
  const level  = levels.length ? scope.bandOf(scope.rate(levels, modal)) : 0;
  scope.setBand(modal.find('#rps-eval-band'), level);
  modal.find('#rps-eval-save').prop('disabled', answered === 0);

  scope.refreshActions(factors);
};

/**
 * Seuls les facteurs à traiter (Élevé ou Extrême) ouvrent d'emblée leur champ d'action : les
 * autres restent accessibles d'un clic, et un facteur déjà renseigné ne se replie jamais.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @param  {Object} factors Niveau de chaque facteur coté
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.refreshActions = function(factors) {
  const modal    = $('#rps_eval_modal');
  const expanded = modal.hasClass('rps-actions-expanded');
  let foldable   = 0;

  modal.find('.rps-action-row').each(function() {
    const level  = factors[$(this).attr('data-factor')] || 0;
    const filled = $(this).find('.rps-action-input').val().trim() !== '';
    const always = level >= 3 || filled;

    $(this).toggleClass('is-to-treat', level >= 3).prop('hidden', !always && !expanded);
    if (!always) {
      foldable++;
    }
    window.digiriskdolibarr.psychosocialScope.setCell($(this).find('[data-action-cell]'), level);
  });

  // Le bouton reste là une fois les facteurs dépliés, pour les replier
  const more = modal.find('#rps-actions-more');
  more.prop('hidden', foldable === 0);
  window.digiriskdolibarr.psychosocialScope.setText(more.find('span'), expanded ? 'Masquer les facteurs en dessous du seuil' : 'Agir aussi sur un facteur en dessous du seuil (' + foldable + ')');
  more.find('i').toggleClass('fa-chevron-up', expanded).toggleClass('fa-chevron-down', !expanded);
};

/**
 * Déplie ou replie les facteurs en dessous du seuil.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.toggleActions = function() {
  $('#rps_eval_modal').toggleClass('rps-actions-expanded');
  window.digiriskdolibarr.psychosocialScope.refreshAssessment();
};

/**
 * Affiche une erreur dans le pied de la fenêtre d'évaluation.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @param  {string} message Message d'erreur
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.showError = function(message) {
  $('#rps-eval-error').text(message).prop('hidden', false);
};

/**
 * Enregistre l'évaluation : les réponses du volet actif, et les actions saisies, qui
 * deviennent des tâches du projet préfixées du facteur. Évaluer une unité non concernée demande
 * une confirmation : l'enregistrement la repasse concernée et efface son motif (#5881, #6229).
 *
 * @since   23.5.1
 * @version 23.15.0
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.saveAssessment = function() {
  const scope  = window.digiriskdolibarr.psychosocialScope;
  const modal  = $('#rps_eval_modal');
  const button = $(this);
  const answers = [];
  const tasks   = [];

  scope.activePane().find('.rps-grid-row').each(function() {
    const picked = $(this).find('.rps-grid-answer.is-picked');
    if (picked.length) {
      answers.push({
        criterion: parseInt($(this).attr('data-criterion'), 10),
        label: $(this).attr('data-label'),
        sub_category: parseInt($(this).attr('data-sub-category'), 10),
        scale: parseInt(picked.attr('data-scale'), 10),
        // Notes du groupe lues dans une grille importée
        comment: $(this).attr('data-comment') || ''
      });
    }
  });

  if (answers.length === 0) {
    scope.showError(scope.label('rateAtLeastOne'));
    return;
  }

  modal.find('.rps-action-row').each(function() {
    const input = $(this).find('.rps-action-input');
    const label = input.val().trim();
    if (label === '') {
      return;
    }
    tasks.push({
      label: input.attr('data-factor-label') + ' : ' + label,
      owner: parseInt($(this).find('.rps-action-owner').val(), 10) || 0,
      due: $(this).find('.rps-action-due').val()
    });
  });

  $('#rps-eval-error').prop('hidden', true);
  button.prop('disabled', true);

  const payload = {
    action: 'assessment',
    fk_element: parseInt(modal.attr('data-element'), 10),
    date: modal.find('#rps-eval-date').val(),
    comment: modal.find('#rps-eval-comment').val(),
    answers: answers,
    tasks: tasks
  };

  const send = function() {
    scope.post(payload).then(function(result) {
      if (result.ok) {
        window.location.reload();
        return;
      }
      // Une unité déclarée non concernée ne repasse concernée qu'avec l'accord explicite de l'utilisateur
      if (result.body && result.body.code === 'not_concerned' && !payload.confirm_concerned) {
        scope.confirm({
          title: scope.label('notConcernedTitle'),
          text: result.body.error,
          confirm: scope.label('notConcernedConfirm')
        }).then(function(confirmed) {
          if (confirmed) {
            payload.confirm_concerned = 1;
            send();
            return;
          }
          scope.showError(result.body.error);
          button.prop('disabled', false);
        });
        return;
      }
      scope.showError((result.body && result.body.error) ? result.body.error : scope.label('saveFailed'));
      button.prop('disabled', false);
    }).catch(function() {
      scope.showError(scope.label('saveFailed'));
      button.prop('disabled', false);
    });
  };
  send();
};

/**
 * Lit la grille RPS-DU de l'INRS remplie hors de Digirisk (le fichier Excel de l'ED 6403) : le serveur renvoie la
 * réponse de chaque critère et les notes du groupe, que la fenêtre affiche pour relecture avant l'enregistrement.
 * Le fichier rejoint le rapport de l'évaluation.
 *
 * @since   23.12.0
 * @version 23.12.0
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.importGrid = function() {
  const scope  = window.digiriskdolibarr.psychosocialScope;
  const input  = this;
  const file   = input.files && input.files[0];
  const block  = $(input).closest('.rps-grid-import');
  const result = block.find('.rps-grid-import-result');
  if (!file) {
    return;
  }

  const data = new FormData();
  data.append('token', window.saturne.toolbox.getToken());
  data.append('fk_element', $('#rps_eval_modal').attr('data-element'));
  data.append('grid', file);

  const fail = function(message) {
    block.removeClass('is-loading');
    result.addClass('is-error').prop('hidden', false).text(message || scope.label('gridImportFailed'));
  };

  block.addClass('is-loading');
  result.removeClass('is-error').prop('hidden', false).text(scope.label('gridImporting'));
  // Le même fichier, corrigé puis choisi à nouveau, doit relancer la lecture
  input.value = '';

  fetch(block.data('endpoint'), {
    method: 'POST',
    headers: {'X-Requested-With': 'XMLHttpRequest'},
    body: data,
    credentials: 'same-origin'
  }).then(function(response) {
    return response.json().then(function(body) {
      if (!response.ok || !body || !body.success) {
        fail(body && body.error);
        return;
      }
      block.removeClass('is-loading');
      scope.applyImportedGrid(body);
    });
  }).catch(function() {
    fail();
  });
};

/**
 * Coche dans le volet de la grille les réponses lues dans le fichier, montre les notes de chaque critère et
 * signale les critères restés sans réponse (ou cochés deux fois) : l'utilisateur les complète avant d'enregistrer.
 *
 * @since   23.12.0
 * @version 23.12.0
 *
 * @param  {Object} body Réponse de core/ajax/import_rps_grid.php
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.applyImportedGrid = function(body) {
  const scope  = window.digiriskdolibarr.psychosocialScope;
  const modal  = $('#rps_eval_modal');
  const result = modal.find('.rps-grid-import-result');

  // La grille importée est celle de l'INRS : la fenêtre passe sur sa méthode
  if (modal.attr('data-method') !== 'grid') {
    modal.find('.rps-method[data-method="grid"]').trigger('click');
  }

  modal.find('.rps-pane[data-method="grid"] .rps-grid-row').each(function() {
    const row     = $(this);
    const level   = body.answers[row.attr('data-criterion')];
    const comment = body.comments[row.attr('data-criterion')] || '';

    row.find('.rps-grid-answer').removeClass('is-picked');
    if (level) {
      row.find('.rps-grid-answer[data-scale="' + level + '"]').addClass('is-picked');
    }
    row.toggleClass('is-import-missing', !level);
    row.attr('data-comment', comment);
    row.find('.rps-grid-note-text').text(comment);
    row.find('.rps-grid-note').prop('hidden', comment === '');
  });

  result.removeClass('is-error').prop('hidden', false).empty().append($('<div>').text(body.message));
  if (body.unanswered && body.unanswered.length) {
    result.append($('<div class="rps-grid-import-warning">').text(scope.label('gridImportUnanswered', body.unanswered.join(' ; '))));
  }
  if (body.ambiguous && body.ambiguous.length) {
    result.append($('<div class="rps-grid-import-warning">').text(scope.label('gridImportAmbiguous', body.ambiguous.join(' ; '))));
  }

  // Le fichier a rejoint le rapport : le bloc des fichiers est relu, sa fenêtre des fichiers remplace l'ancienne
  if (body.report) {
    const report = $('<div>').html(body.report);
    report.find('.saturne-files-modal').each(function() {
      if (this.id) {
        $('body > .rps-detached-modal[id="' + this.id + '"]').remove();
      }
    });
    modal.find('.rps-report').empty().append(report.contents());
    scope.detachFilesModals();
  }

  scope.refreshAssessment();
};

/**
 * Consolide les risques psychosociaux éclatés d'une unité en une seule évaluation. Comme en lot, un
 * récapitulatif est confirmé avant de lancer : les anciens risques partent aux archives (#6084, #6229).
 *
 * @since   23.5.1
 * @version 23.15.0
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.consolidate = function() {
  const scope  = window.digiriskdolibarr.psychosocialScope;
  const button = $(this);
  const label  = button.html();

  scope.confirm({
    title: scope.label('consolidateTitle', button.closest('.rps-scope').data('ref')),
    text: scope.label('consolidateText'),
    rows: button.siblings('.rps-legacy-risks')[0].content.cloneNode(true),
    note: scope.label($('#rps_confirm_modal').attr('data-rating') === 'worst' ? 'consolidateRatedWorst' : 'consolidateRatedAverage'),
    warning: scope.label('consolidateIrreversible'),
    confirm: scope.label('consolidate')
  }).then(function(confirmed) {
    if (!confirmed) {
      return;
    }

    button.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> ').append(document.createTextNode(scope.label('consolidating')));
    scope.post({action: 'consolidate', fk_element: parseInt(button.attr('data-element'), 10)}).then(function(result) {
      if (result.ok) {
        window.location.reload();
        return;
      }
      button.prop('disabled', false).html(label);
      // « Rien à consolider » n'est pas une erreur : la réponse porte alors un message
      window.alert((result.body && (result.body.error || result.body.message)) ? (result.body.error || result.body.message) : scope.label('consolidationFailed'));
    }).catch(function() {
      button.prop('disabled', false).html(label);
      window.alert(scope.label('consolidationFailed'));
    });
  });
};

/* ---------------------------------------------------------------------------
 * Plan d'action de l'unité
 * ------------------------------------------------------------------------ */

/**
 * Enregistre aussitôt une modification d'action, sans recharger la page ni ouvrir la tâche.
 *
 * @since   23.5.1
 * @version 23.7.1
 *
 * @param  {jQuery}   item    Ligne de l'action
 * @param  {Object}   payload Champs modifiés
 * @param  {Function} onSaved Appelée une fois l'action enregistrée
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.saveTask = function(item, payload, onSaved) {
  const scope = window.digiriskdolibarr.psychosocialScope;

  payload.action     = payload.action || 'task_update';
  payload.task_id    = parseInt(item.attr('data-task'), 10);
  payload.fk_element = parseInt(item.closest('.rps-unit-card').attr('data-element'), 10);

  item.addClass('is-saving');
  scope.post(payload).then(function(result) {
    item.removeClass('is-saving');
    if (result.ok) {
      if (onSaved) {
        onSaved();
      }
      return;
    }
    window.alert((result.body && result.body.error) ? result.body.error : scope.label('updateFailed'));
  }).catch(function() {
    item.removeClass('is-saving');
    window.alert(scope.label('updateFailed'));
  });
};

/**
 * Recompte les actions faites d'une unité.
 *
 * @since   23.5.1
 * @version 23.7.1
 *
 * @param  {jQuery} card Bloc de l'unité
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.refreshTaskCount = function(card) {
  const scope = window.digiriskdolibarr.psychosocialScope;
  const items = card.find('.rps-action-item');
  const done  = items.filter('.is-done').length;

  scope.setText(card.find('.rps-detail-count'), items.length ? scope.label('actionsDone', done, items.length) : scope.label('actions'));
};

/**
 * Coche ou décoche une action comme faite.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.saveTaskDone = function() {
  const item = $(this).closest('.rps-action-item');
  const done = $(this).is(':checked');

  window.digiriskdolibarr.psychosocialScope.saveTask(item, {done: done ? 1 : 0}, function() {
    item.toggleClass('is-done', done);
    window.digiriskdolibarr.psychosocialScope.refreshTaskCount(item.closest('.rps-unit-card'));
  });
};

/**
 * Change le responsable d'une action.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.saveTaskOwner = function() {
  window.digiriskdolibarr.psychosocialScope.saveTask($(this).closest('.rps-action-item'), {owner: parseInt($(this).val(), 10) || 0});
};

/**
 * Change l'échéance d'une action.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.saveTaskDue = function() {
  window.digiriskdolibarr.psychosocialScope.saveTask($(this).closest('.rps-action-item'), {due: $(this).val()});
};

/**
 * Supprime une action, après confirmation (#6229).
 *
 * @since   23.5.1
 * @version 23.15.0
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.deleteTask = function() {
  const scope = window.digiriskdolibarr.psychosocialScope;
  const item  = $(this).closest('.rps-action-item');
  const card  = item.closest('.rps-unit-card');

  scope.confirm({
    title: scope.label('deleteActionTitle'),
    text: scope.label('confirmDeleteAction', item.find('.rps-action-label').text().trim()),
    confirm: scope.label('delete'),
    danger: true
  }).then(function(confirmed) {
    if (!confirmed) {
      return;
    }
    scope.saveTask(item, {action: 'task_delete'}, function() {
      item.remove();
      scope.refreshTaskCount(card);
    });
  });
};

/**
 * Délie une action liée au risque psychosocial de l'unité, après confirmation : l'action reste dans le plan
 * d'action du risque pour lequel elle a été créée (#5878, #6229).
 *
 * @since   23.10.1
 * @version 23.15.0
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.unlinkTask = function() {
  const scope = window.digiriskdolibarr.psychosocialScope;
  const item  = $(this).closest('.rps-action-item');
  const card  = item.closest('.rps-unit-card');

  scope.confirm({
    title: scope.label('unlinkActionTitle'),
    text: scope.label('confirmUnlinkAction', item.find('.rps-action-label').text().trim()),
    confirm: scope.label('unlink')
  }).then(function(confirmed) {
    if (!confirmed) {
      return;
    }
    scope.saveTask(item, {action: 'task_unlink'}, function() {
      item.remove();
      scope.refreshTaskCount(card);
    });
  });
};

/**
 * Cherche, parmi les actions du projet du document unique, celles qui peuvent être liées à l'unité : à la
 * saisie (après une courte pause) ou à l'entrée dans le champ, les plus récentes d'abord.
 *
 * @since   23.10.1
 * @version 23.10.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.searchLinkableTasks = function() {
  const scope   = window.digiriskdolibarr.psychosocialScope;
  const input   = $(this);
  const card    = input.closest('.rps-unit-card');
  const results = input.closest('.rps-task-link').find('.rps-task-link-results');

  window.clearTimeout(scope.linkSearchTimer);
  scope.linkSearchTimer = window.setTimeout(function() {
    scope.post({action: 'task_search', fk_element: parseInt(card.attr('data-element'), 10), search: input.val().trim()}).then(function(result) {
      results.empty();
      const tasks = (result.ok && result.body.tasks) ? result.body.tasks : [];
      if (!tasks.length) {
        results.append($('<div class="rps-task-link-empty"></div>').text(scope.label('noLinkableAction')));
      }
      tasks.forEach(function(task) {
        const pick = $('<button type="button" class="rps-task-link-pick"></button>').attr('data-task', task.id);
        pick.append($('<b></b>').text(task.ref)).append(document.createTextNode(' ' + task.label));
        if (task.element) {
          pick.append($('<span class="rps-task-link-element"></span>').text(task.element));
        }
        results.append(pick);
      });
      results.prop('hidden', false);
    });
  }, 250);
};

/**
 * Lie l'action choisie au risque psychosocial de l'unité, puis recharge la page, le détail déplié.
 *
 * @since   23.10.1
 * @version 23.10.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.linkTask = function() {
  const scope = window.digiriskdolibarr.psychosocialScope;
  const pick  = $(this);
  const card  = pick.closest('.rps-unit-card');

  pick.prop('disabled', true);
  scope.post({action: 'task_link', fk_element: parseInt(card.attr('data-element'), 10), task_id: parseInt(pick.attr('data-task'), 10)}).then(function(result) {
    if (result.ok) {
      scope.showDetail(card, true, true);
      scope.refreshTasks();
      return;
    }
    pick.prop('disabled', false);
    window.alert((result.body && result.body.error) ? result.body.error : scope.label('actionNotSaved'));
  }).catch(function() {
    pick.prop('disabled', false);
    window.alert(scope.label('actionNotSaved'));
  });
};

/**
 * Après l'ajout ou la liaison d'une action : la liste des risques de l'unité est relue (refreshUnit), le détail
 * reste déplié (showDetail l'a retenu) et la page ne remonte pas. Une page sans liste des risques est rechargée.
 *
 * @since   23.12.0
 * @version 23.12.0
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.refreshTasks = function() {
  if (!$('.fichecenter.risklist #searchFormListRisks').length) {
    window.location.reload();
    return;
  }
  window.digiriskdolibarr.psychosocialScope.refreshUnit();
};

/**
 * Referme la liste des actions proposées quand le clic tombe en dehors.
 *
 * @since   23.10.1
 * @version 23.10.1
 *
 * @param  {Event} event Clic
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.closeLinkResults = function(event) {
  if (!$(event.target).closest('.rps-task-link').length) {
    $('.rps-task-link-results').prop('hidden', true);
  }
};

/* ---------------------------------------------------------------------------
 * Détail de la ligne de l'unité
 * ------------------------------------------------------------------------ */

/**
 * Clé du stockage local qui retient le détail déplié d'une page à l'autre.
 *
 * @since   23.5.1
 * @version 23.5.1
 */
window.digiriskdolibarr.psychosocialScope.detailKey = 'digiriskdolibarr.rpsUnitDetail';

/**
 * Déplie ou replie le détail de la ligne : facteurs nommés et actions de prévention.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @param  {jQuery}  card     Bloc de l'unité
 * @param  {boolean} open     Vrai pour déplier
 * @param  {boolean} remember Vrai pour garder ce choix aux prochains affichages
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.showDetail = function(card, open, remember) {
  card.find('.rps-unit-detail').prop('hidden', !open);
  card.find('.rps-detail-toggle').attr('aria-expanded', open ? 'true' : 'false');
  card.find('.rps-detail-chevron').toggleClass('fa-chevron-up', open).toggleClass('fa-chevron-down', !open);

  if (remember) {
    try {
      window.localStorage.setItem(window.digiriskdolibarr.psychosocialScope.detailKey, open ? '1' : '0');
    } catch (error) {
      // Stockage indisponible : le détail se replie simplement au prochain affichage
    }
  }
};

/**
 * Bascule le détail depuis son bouton.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.toggleDetail = function() {
  window.digiriskdolibarr.psychosocialScope.showDetail($(this).closest('.rps-unit-card'), $(this).attr('aria-expanded') !== 'true', true);
};

/**
 * Redéplie le détail s'il l'était à la dernière visite.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.restoreDetail = function() {
  const card = $('.rps-unit-card');
  if (!card.length) {
    return;
  }

  try {
    if (window.localStorage.getItem(window.digiriskdolibarr.psychosocialScope.detailKey) === '1') {
      window.digiriskdolibarr.psychosocialScope.showDetail(card, true, false);
    }
  } catch (error) {
    // Stockage indisponible : le détail reste replié
  }
};

/**
 * Ajoute une action de prévention sur le facteur choisi, sans repasser par l'évaluation.
 *
 * @since   23.5.1
 * @version 23.7.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.addTask = function() {
  const scope  = window.digiriskdolibarr.psychosocialScope;
  const form   = $(this).closest('.rps-task-add');
  const card   = form.closest('.rps-unit-card');
  const input  = form.find('.rps-task-add-label');
  const button = form.find('.rps-task-add-submit');
  const label  = input.val().trim();

  if (label === '') {
    input.addClass('is-invalid').trigger('focus');
    return;
  }

  button.prop('disabled', true);
  scope.post({
    action: 'task_create',
    fk_element: parseInt(card.attr('data-element'), 10),
    factor: parseInt(form.find('.rps-task-add-factor').val(), 10),
    label: label
  }).then(function(result) {
    if (result.ok) {
      // La liste relue reprend l'action avec son responsable et son échéance modifiables
      scope.showDetail(card, true, true);
      scope.refreshTasks();
      return;
    }
    button.prop('disabled', false);
    window.alert((result.body && result.body.error) ? result.body.error : scope.label('actionNotSaved'));
  }).catch(function() {
    button.prop('disabled', false);
    window.alert(scope.label('actionNotSaved'));
  });
};

/**
 * Entrée dans le libellé ajoute l'action, au lieu d'envoyer le formulaire de la liste des risques
 * qui contient le bloc.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @param  {Event} event Touche enfoncée
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.addTaskOnEnter = function(event) {
  if (event.key === 'Enter') {
    event.preventDefault();
    window.digiriskdolibarr.psychosocialScope.addTask.call(this);
  }
};

/**
 * Entrée dans la recherche ne doit pas envoyer le formulaire de la liste des risques qui
 * contient le bloc : le filtre s'applique déjà à la saisie.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @param  {Event} event Touche enfoncée
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.keepEnter = function(event) {
  if (event.key === 'Enter') {
    event.preventDefault();
  }
};

/**
 * Retire la marque d'erreur d'un champ dès qu'il est saisi.
 *
 * @since   23.5.1
 * @version 23.5.1
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.clearInvalid = function() {
  $(this).removeClass('is-invalid');
};

/* ---------------------------------------------------------------------------
 * Questions complémentaires de l'entité (#5877)
 * ------------------------------------------------------------------------ */

/**
 * Envoie une requête à core/ajax/save_rps_criterion.php, l'adresse portée par la fenêtre des critères.
 *
 * @since   23.12.0
 * @version 23.12.0
 *
 * @param  {Object} payload Données envoyées en JSON
 * @return {Promise}        Réponse décodée : {ok, body}
 */
window.digiriskdolibarr.psychosocialScope.postCriterion = function(payload) {
  const endpoint = $('#rps_dict_modal').data('endpoint');

  return fetch(endpoint + '?token=' + window.saturne.toolbox.getToken(), {
    method: 'POST',
    headers: {'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
    body: JSON.stringify(payload),
    credentials: 'same-origin'
  }).then(function(response) {
    return response.json().then(function(body) {
      return {ok: response.ok && body && body.success, body: body};
    });
  });
};

/**
 * Message d'erreur de la fenêtre des critères ; un message vide le retire.
 *
 * @since   23.12.0
 * @version 23.12.0
 *
 * @param  {string} message Message
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.showCriterionError = function(message) {
  $('#rps_dict_modal .rps-dict-error').text(message || '').prop('hidden', !message);
};

/**
 * Ouvre le formulaire d'une question complémentaire, vide ou rempli d'après sa ligne.
 *
 * @since   23.12.0
 * @version 23.12.0
 *
 * @param  {jQuery|null} row Ligne de la question modifiée, null pour une nouvelle
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.openCriterionForm = function(row) {
  const form = $('#rps_dict_modal .rps-dict-form:not(.rps-dict-reword)');

  window.digiriskdolibarr.psychosocialScope.closeCriterionForm();

  form.find('.rps-dict-form-id').val(row ? row.attr('data-id') : 0);
  form.find('.rps-dict-form-label').val(row ? row.attr('data-label') : '');
  form.find('.rps-dict-form-question').val(row ? row.attr('data-question') : '');
  form.find('.rps-dict-form-factor').val(row ? row.attr('data-factor') : form.find('.rps-dict-form-factor option').first().val());
  form.find('.rps-dict-form-direction[value="' + (row ? row.attr('data-reversed') : '0') + '"]').prop('checked', true);
  form.find('.rps-dict-delete').prop('hidden', !row);
  window.digiriskdolibarr.psychosocialScope.showCriterionError('');

  form.prop('hidden', false);
  form[0].scrollIntoView({block: 'nearest'});
  form.find('.rps-dict-form-label').trigger('focus');
};

/**
 * Recharge la page après une modification des questions complémentaires : la fenêtre d'évaluation les pose dès lors,
 * et la fenêtre des critères se rouvre (openFromHash).
 *
 * @since   23.12.0
 * @version 23.12.0
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.reloadCriteria = function() {
  window.sessionStorage.setItem('digiriskRpsCriteria', '1');
  window.location.reload();
};

/**
 * Nouvelle question complémentaire.
 *
 * @since   23.12.0
 * @version 23.12.0
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.newCriterion = function() {
  window.digiriskdolibarr.psychosocialScope.openCriterionForm(null);
};

/**
 * Modification d'une question complémentaire depuis sa ligne.
 *
 * @since   23.12.0
 * @version 23.12.0
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.editCriterion = function() {
  window.digiriskdolibarr.psychosocialScope.openCriterionForm($(this).closest('.rps-dict-row'));
};

/**
 * Referme le formulaire sans rien enregistrer.
 *
 * @since   23.12.0
 * @version 23.12.0
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.closeCriterionForm = function() {
  $('#rps_dict_modal .rps-dict-form').prop('hidden', true);
  $('#rps_dict_modal .rps-dict-reword-row').prop('hidden', true);
  window.digiriskdolibarr.psychosocialScope.showCriterionError('');
};

/**
 * Enregistre la question du formulaire, puis recharge la page : la fenêtre d'évaluation et les questionnaires la
 * posent dès lors, et la fenêtre des critères se rouvre.
 *
 * @since   23.12.0
 * @version 23.12.0
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.saveCriterion = function() {
  const scope  = window.digiriskdolibarr.psychosocialScope;
  const modal  = $('#rps_dict_modal');
  const form   = modal.find('.rps-dict-form:not(.rps-dict-reword)');
  const button = $(this);
  const label    = form.find('.rps-dict-form-label').val().trim();
  const question = form.find('.rps-dict-form-question').val().trim();

  if (!label || !question) {
    scope.showCriterionError(modal.data('label-required'));
    return;
  }

  button.prop('disabled', true);
  scope.postCriterion({
    action: 'save',
    id: parseInt(form.find('.rps-dict-form-id').val(), 10) || 0,
    label: label,
    question: question,
    sub_category: parseInt(form.find('.rps-dict-form-factor').val(), 10),
    reversed: form.find('.rps-dict-form-direction:checked').val() === '1' ? 1 : 0
  }).then(function(result) {
    if (!result.ok) {
      button.prop('disabled', false);
      scope.showCriterionError((result.body && result.body.error) || '');
      return;
    }
    window.digiriskdolibarr.psychosocialScope.reloadCriteria();
  }).catch(function() {
    button.prop('disabled', false);
  });
};

/**
 * Supprime la question du formulaire, après confirmation (#6229). Une question qui a des réponses est refusée
 * par le serveur : elle se désactive à la place.
 *
 * @since   23.12.0
 * @version 23.15.0
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.deleteCriterion = function() {
  const scope = window.digiriskdolibarr.psychosocialScope;
  const modal = $('#rps_dict_modal');
  const id    = parseInt(modal.find('.rps-dict-form:not(.rps-dict-reword) .rps-dict-form-id').val(), 10) || 0;

  if (!id) {
    return;
  }

  // Le libellé enregistré, pas celui que le formulaire est peut-être en train de changer
  scope.confirm({
    title: scope.label('deleteCriterionTitle'),
    text: scope.label('confirmDeleteCriterion', modal.find('.rps-dict-row[data-id="' + id + '"]').attr('data-label') || ''),
    confirm: scope.label('delete'),
    danger: true
  }).then(function(confirmed) {
    if (!confirmed) {
      return;
    }
    scope.postCriterion({action: 'delete', id: id}).then(function(result) {
      if (!result.ok) {
        scope.showCriterionError((result.body && result.body.error) || '');
        return;
      }
      window.digiriskdolibarr.psychosocialScope.reloadCriteria();
    });
  });
};

/**
 * Pose une question complémentaire de nouveau, ou plus : ses réponses restent. Remise dans son état si le serveur
 * refuse.
 *
 * @since   23.12.0
 * @version 23.12.0
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.toggleCriterion = function() {
  const scope  = window.digiriskdolibarr.psychosocialScope;
  const input  = $(this);
  const row    = input.closest('.rps-dict-row');
  const active = input.prop('checked');

  input.prop('disabled', true);
  scope.postCriterion({action: 'active', id: parseInt(row.attr('data-id'), 10), active: active ? 1 : 0}).then(function(result) {
    input.prop('disabled', false);
    if (!result.ok) {
      input.prop('checked', !active);
      scope.showCriterionError((result.body && result.body.error) || '');
      return;
    }
    row.toggleClass('is-inactive', !active);
    scope.showCriterionError('');
  });
};

/**
 * Ouvre, sous la ligne d'un critère de l'INRS, le formulaire qui reformule ses deux questions : celle de
 * l'évaluation en groupe et celle du questionnaire du salarié, avec le sens dans lequel elles se lisent. Le texte
 * et le sens de l'INRS sont rappelés sous chacun.
 *
 * @since   23.12.0
 * @version 23.13.0
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.rewordCriterion = function() {
  const scope          = window.digiriskdolibarr.psychosocialScope;
  const modal          = $('#rps_dict_modal');
  const row            = $(this).closest('.rps-dict-inrs-row');
  const form           = modal.find('.rps-dict-reword');
  const label          = String(modal.data('label-original') || '%s');
  const labelDirection = String(modal.data('label-original-direction') || '%s');
  let holder           = modal.find('.rps-dict-reword-row');

  scope.closeCriterionForm();
  if (!holder.length) {
    holder = $('<tr class="rps-dict-reword-row"><td colspan="5"></td></tr>');
  }
  holder.find('td').append(form);
  row.after(holder);

  form.find('.rps-dict-reword-position').val(row.attr('data-position'));
  form.find('.rps-dict-reword-title').text(row.attr('data-name'));
  form.find('.rps-dict-reword-question').val(row.attr('data-question'));
  form.find('.rps-dict-reword-question-self').val(row.attr('data-question-self'));
  form.find('.rps-dict-reword-original').text(label.replace('%s', row.attr('data-inrs-question')));
  form.find('.rps-dict-reword-original-self').text(label.replace('%s', row.attr('data-inrs-question-self')));
  form.find('.rps-dict-reword-direction[value="' + (row.attr('data-reversed') === '1' ? '1' : '0') + '"]').prop('checked', true);
  form.find('.rps-dict-reword-original-direction').text(labelDirection.replace('%s', row.attr('data-inrs-direction')));
  form.find('.rps-dict-restore').prop('hidden', row.attr('data-reworded') !== '1');

  holder.prop('hidden', false);
  form.prop('hidden', false);
  form[0].scrollIntoView({block: 'nearest'});
  form.find('.rps-dict-reword-question').trigger('focus');
};

/**
 * Enregistre les deux questions reformulées d'un critère de l'INRS et leur sens. Reprendre les deux textes et le sens
 * de l'INRS revient à retirer la reformulation.
 *
 * @since   23.12.0
 * @version 23.13.0
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.saveRewording = function() {
  const scope  = window.digiriskdolibarr.psychosocialScope;
  const form   = $('#rps_dict_modal .rps-dict-reword');
  const button = $(this);
  const question     = form.find('.rps-dict-reword-question').val().trim();
  const questionSelf = form.find('.rps-dict-reword-question-self').val().trim();

  if (!question || !questionSelf) {
    scope.showCriterionError($('#rps_dict_modal').data('label-reword-required'));
    return;
  }

  button.prop('disabled', true);
  scope.postCriterion({
    action: 'reword',
    position: parseInt(form.find('.rps-dict-reword-position').val(), 10),
    question: question,
    question_self: questionSelf,
    reversed: form.find('.rps-dict-reword-direction:checked').val() === '1' ? 1 : 0
  }).then(function(result) {
    if (!result.ok) {
      button.prop('disabled', false);
      scope.showCriterionError((result.body && result.body.error) || '');
      return;
    }
    scope.reloadCriteria();
  }).catch(function() {
    button.prop('disabled', false);
  });
};

/**
 * Rend à un critère de l'INRS ses deux questions et son sens d'origine.
 *
 * @since   23.12.0
 * @version 23.12.0
 *
 * @return {void}
 */
window.digiriskdolibarr.psychosocialScope.restoreRewording = function() {
  const scope = window.digiriskdolibarr.psychosocialScope;
  const form  = $('#rps_dict_modal .rps-dict-reword');

  scope.postCriterion({action: 'restore', position: parseInt(form.find('.rps-dict-reword-position').val(), 10)}).then(function(result) {
    if (!result.ok) {
      scope.showCriterionError((result.body && result.body.error) || '');
      return;
    }
    scope.reloadCriteria();
  });
};
