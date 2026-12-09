<?php
/* Copyright (C) 2021-2026 EVARISK <technique@evarisk.com>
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
 * \file    core/tpl/riskanalysis/risk/digiriskdolibarr_riskreassessproposal_view.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Offer to assess a risk again, under the header of the assessment cell of its row
 *
 * Shown by task.js once a task of the risk is checked done (#5644), and by the list itself for a risk with an action
 * done since its last assessment (#6017). Its buttons are handled by task.js.
 *
 * Variables expected from calling PHP:
 * - $reassessRiskId int       Risk the offer is about, 0 for the <template> task.js clones
 * - $langs          Translate Translation object
 */

?>
<div class="risk-reassess-proposal"<?php echo ($reassessRiskId > 0 ? ' data-risk-id="' . ((int) $reassessRiskId) . '"' : ''); ?>>
    <i class="fas fa-check-circle risk-reassess-proposal__icon"></i>
    <span class="risk-reassess-proposal__text"><?php echo $langs->trans('RiskReassessProposal'); ?></span>
    <button type="button" class="wpeo-button button-blue button-radius-2 risk-reassess-proposal__open"><?php echo $langs->trans('RiskReassessProposalButton'); ?></button>
    <button type="button" class="risk-reassess-proposal__dismiss" aria-label="<?php echo dol_escape_htmltag($langs->trans('Close')); ?>"><i class="fas fa-times"></i></button>
</div>
