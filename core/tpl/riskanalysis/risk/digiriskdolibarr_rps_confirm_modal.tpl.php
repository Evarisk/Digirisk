<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       core/tpl/riskanalysis/risk/digiriskdolibarr_rps_confirm_modal.tpl.php
 * \ingroup    digiriskdolibarr
 * \brief      Fenetre de confirmation des risques psychosociaux, a la place des boites du navigateur (#6229) :
 *             consolider une ou plusieurs unites, evaluer une unite non concernee, supprimer ou delier une action,
 *             supprimer une question complementaire. Ouverte aussi par-dessus la fenetre d'evaluation ou celle des
 *             criteres. Le JS la remplit (titre, texte, liste, bouton) a chaque ouverture.
 *
 *             Le comportement est dans js/modules/psychosocialScope.js (confirm), le style dans css/scss/page/_page-rps.scss.
 *
 * Rendu par digiriskdolibarr_risklist_view.tpl.php (unite de travail) et view/digiriskstandard/digiriskstandard_psychosocial.php
 * (societe), hors du bloc : son conteneur de requetes retiendrait une fenetre fixe.
 */

global $langs;

?>
<div class="wpeo-modal modal-close-only-with-button" id="rps_confirm_modal" role="dialog" aria-modal="true" aria-labelledby="rps-confirm-title" aria-describedby="rps-confirm-text"
     data-rating="<?php echo Risk::isPsychosocialRatingWorst() ? 'worst' : 'average'; ?>">
    <div class="modal-container rps-modal-container rps-confirm-container" tabindex="-1">
        <div class="modal-header">
            <h2 class="modal-title"><i class="fas fa-question-circle"></i> <span id="rps-confirm-title"></span></h2>
            <button type="button" class="modal-close rps-confirm-cancel" aria-label="<?php echo dol_escape_htmltag($langs->transnoentities('Close')); ?>"><i class="fas fa-times"></i></button>
        </div>

        <div class="modal-content">
            <p class="rps-confirm-text" id="rps-confirm-text"></p>
            <ul class="rps-confirm-items" hidden></ul>
            <p class="rps-confirm-note" hidden></p>
            <p class="rps-confirm-warning" hidden><i class="fas fa-exclamation-triangle"></i> <span></span></p>
        </div>

        <div class="modal-footer">
            <button type="button" class="wpeo-button button-grey rps-confirm-cancel"><?php echo $langs->trans('Cancel'); ?></button>
            <button type="button" class="wpeo-button button-blue rps-confirm-ok"></button>
        </div>
    </div>
</div>
