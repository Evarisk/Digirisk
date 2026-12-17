<?php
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
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    core/tpl/ticket/ticket_setup_canvas.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Guided setup of the public ticket interface: the form as the declarant gets it. A click on a register opens
 *          its settings, the fields are added, taken away, required and moved in place
 *
 * Variables expected from view/ticket/ticket_setup.php and core/ajax/ticket_setup.php:
 *   $langs, $setup, see digiriskdolibarr_ticket_setup_load()
 */

if (empty($langs) || empty($setup)) {
    print 'Error: missing variables for ticket_setup_canvas.tpl.php';
    return;
}

$selectedId    = (int) $setup['selected']->id;
$selectedLabel = dol_escape_htmltag($setup['selected']->label);
$externalLink  = $setup['depth'] > 0 ? (string) ($setup['config']['external_link'] ?? '') : '';
// The instruction of a register with choices is never shown: each choice has its own (create_ticket.php)
$showInfo      = ($setup['depth'] == 2 || ($setup['depth'] == 1 && empty($setup['choices']))) && (!empty($setup['config']['show_description']) || isset($setup['inherited']['flags']['show_description'])) && dol_strlen((string) $setup['selected']->description);
$useSignatory  = !empty($setup['config']['use_signatory']) || isset($setup['inherited']['flags']['use_signatory']);

// The two questions of the public interface, the second one once a register is picked
$levels = [[
    'title'      => digiriskdolibarr_ticket_public_label_setting('DIGIRISKDOLIBARR_TICKET_PARENT_CATEGORY_LABEL', 'TicketPublicParentCategoryLabel'),
    'required'   => true,
    'parent'     => (int) $setup['main']->id,
    'categories' => $setup['registers'],
    'add'        => 'TicketSetupAddRegister'
]];
if ($setup['register']) {
    $levels[] = [
        'title'      => digiriskdolibarr_ticket_public_label_setting('DIGIRISKDOLIBARR_TICKET_CHILD_CATEGORY_LABEL', 'TicketPublicChildCategoryLabel'),
        'required'   => false,
        'parent'     => (int) $setup['register']->id,
        'categories' => $setup['choices'],
        'add'        => 'TicketSetupAddChoice'
    ];
}
?>

<button type="button" class="ticket-setup-common<?php print $setup['depth'] == 0 ? ' ticket-setup-common--selected' : ''; ?>" data-category="<?php print (int) $setup['main']->id; ?>">
    <i class="fas fa-layer-group"></i>
    <span class="ticket-setup-common__title"><?php print $langs->transnoentities('TicketSetupAllRegisters'); ?></span>
    <span class="ticket-setup-common__help"><?php print $langs->transnoentities('TicketSetupAllRegistersHelp'); ?></span>
</button>

<?php foreach ($levels as $levelIndex => $level) : ?>
    <div class="ticket-setup-title"><?php print dol_escape_htmltag($level['title']) . ($level['required'] ? ' <span class="ticket-setup-star">*</span>' : ''); ?></div>
    <div class="ticket-setup-tiles<?php print $levelIndex > 0 ? ' ticket-setup-tiles--choices' : ''; ?>">
        <?php foreach ($level['categories'] as $tile) :
            $tileClasses = 'ticket-setup-tile';
            $tileClasses .= $tile->id == $selectedId ? ' ticket-setup-tile--selected' : '';
            $tileClasses .= ($setup['depth'] == 2 && $tile->id == $setup['register']->id) ? ' ticket-setup-tile--parent' : '';
            $tileColor    = preg_match('/^[0-9a-f]{6}$/i', (string) $tile->color) ? $tile->color : '';
            $tilePicto    = digiriskdolibarr_ticket_setup_picto_url($tile);
            ?>
            <button type="button" class="<?php print $tileClasses; ?>" data-category="<?php print (int) $tile->id; ?>"<?php print ($levelIndex == 0 && $tileColor) ? ' style="--ticket-setup-tile-color: #' . $tileColor . '"' : ''; ?>>
                <?php if ($tilePicto !== '') : ?>
                    <img src="<?php print dol_escape_htmltag($tilePicto); ?>" alt="">
                <?php endif; ?>
                <span class="ticket-setup-tile__label"><?php print dol_escape_htmltag($tile->label); ?></span>
                <?php if (!empty(digiriskdolibarr_ticket_setup_config($tile)['external_link'])) : ?>
                    <i class="fas fa-external-link-alt ticket-setup-tile__link" title="<?php print dol_escape_htmltag($langs->transnoentities('TicketSetupLink')); ?>"></i>
                <?php endif; ?>
            </button>
        <?php endforeach; ?>

        <div class="ticket-setup-add" data-parent="<?php print $level['parent']; ?>">
            <button type="button" class="ticket-setup-add__open"><i class="fas fa-plus"></i><span><?php print $langs->transnoentities($level['add']); ?></span></button>
            <div class="ticket-setup-add__form" hidden>
                <input type="text" class="ticket-setup-add__input" maxlength="180" placeholder="<?php print dol_escape_htmltag($langs->transnoentities('TicketSetupName')); ?>" aria-label="<?php print dol_escape_htmltag($langs->transnoentities('TicketSetupName')); ?>">
                <button type="button" class="ticket-setup-add__save" title="<?php print dol_escape_htmltag($langs->transnoentities('Add')); ?>"><i class="fas fa-check"></i></button>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<div class="ticket-setup-form">
    <div class="ticket-setup-title">
        <?php print $setup['depth'] == 0 ? $langs->transnoentities('TicketSetupCommonFields') : $langs->transnoentities('TicketSetupFieldsOf', $selectedLabel); ?>
    </div>

    <?php if ($externalLink !== '') : ?>
        <div class="ticket-setup-notice"><i class="fas fa-external-link-alt"></i><span><?php print $langs->transnoentities('TicketSetupLinkNotice', dol_escape_htmltag($externalLink)); ?></span></div>
    <?php else : ?>
        <?php if ($showInfo) : ?>
            <div class="ticket-setup-notice"><i class="fas fa-info-circle"></i><div><?php print dolPrintHTML((string) $setup['selected']->description); ?></div></div>
        <?php endif; ?>

        <div class="ticket-setup-fields">
            <div class="ticket-setup-field ticket-setup-field--locked">
                <span class="ticket-setup-field__grip"></span>
                <i class="fas fa-comment-alt ticket-setup-field__picto"></i>
                <span class="ticket-setup-field__label"><?php print $langs->transnoentities('Message'); ?> <span class="ticket-setup-star">*</span></span>
                <span class="ticket-setup-field__lock"><?php print $langs->transnoentities('TicketSetupAlwaysAsked'); ?></span>
            </div>

            <?php foreach ($setup['fields'] as $field) : ?>
                <div class="ticket-setup-field" data-key="<?php print dol_escape_htmltag($field['key']); ?>">
                    <span class="ticket-setup-field__grip" title="<?php print dol_escape_htmltag($langs->transnoentities('TicketSetupMove')); ?>"><i class="fas fa-grip-vertical"></i></span>
                    <i class="fas <?php print $field['picto']; ?> ticket-setup-field__picto"></i>
                    <span class="ticket-setup-field__label">
                        <?php print dol_escape_htmltag($field['label']) . ($field['required'] ? ' <span class="ticket-setup-star">*</span>' : ''); ?>
                        <?php if ($field['custom']) : ?>
                            <a class="ticket-setup-field__edit" href="<?php print dol_escape_htmltag(dol_buildpath('/digiriskdolibarr/view/ticket/category_config.php', 1) . '?id=' . $selectedId . '&type=ticket&action=editExtraField&attrname=' . urlencode($field['key']) . '&token=' . newToken()); ?>" title="<?php print dol_escape_htmltag($langs->transnoentities('EditExtraField')); ?>"><i class="fas fa-pen"></i></a>
                        <?php endif; ?>
                        <?php if ($field['lockedVisible']) :
                            $sourceLabel = digiriskdolibarr_ticket_setup_source_label($setup, $field['source']);
                            ?>
                            <button type="button" class="ticket-setup-field__source" data-category="<?php print (int) $field['source']; ?>" title="<?php print dol_escape_htmltag($langs->transnoentities('TicketSetupInheritedFieldHelp', $sourceLabel)); ?>"><?php print dol_escape_htmltag($langs->transnoentities('TicketSetupInheritedFrom', $sourceLabel)); ?></button>
                        <?php endif; ?>
                    </span>

                    <?php if ($field['lockedRequired']) : ?>
                        <span class="ticket-setup-field__lock"><?php print $langs->transnoentities('TicketSetupRequired'); ?></span>
                    <?php else : ?>
                        <span class="ticket-setup-choice" role="group">
                            <button type="button" data-state="optional" aria-pressed="<?php print $field['required'] ? 'false' : 'true'; ?>"><?php print $langs->transnoentities('TicketSetupOptional'); ?></button>
                            <button type="button" data-state="required" aria-pressed="<?php print $field['required'] ? 'true' : 'false'; ?>"><?php print $langs->transnoentities('TicketSetupRequired'); ?></button>
                        </span>
                    <?php endif; ?>

                    <?php if ($field['lockedVisible']) : ?>
                        <span class="ticket-setup-field__slot"></span>
                    <?php else : ?>
                        <button type="button" class="ticket-setup-field__remove" title="<?php print dol_escape_htmltag($langs->transnoentities('TicketSetupRemoveField')); ?>"><i class="fas fa-times"></i></button>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>

            <?php if ($useSignatory) : ?>
                <div class="ticket-setup-field ticket-setup-field--locked">
                    <span class="ticket-setup-field__grip"></span>
                    <i class="fas fa-signature ticket-setup-field__picto"></i>
                    <span class="ticket-setup-field__label"><?php print $langs->transnoentities('Signature'); ?> <span class="ticket-setup-star">*</span></span>
                </div>
            <?php endif; ?>
        </div>

        <div class="ticket-setup-more">
            <span class="ticket-setup-more__title"><?php print $langs->transnoentities('TicketSetupAddField'); ?></span>
            <?php foreach ($setup['hiddenFields'] as $field) : ?>
                <button type="button" class="ticket-setup-chip" data-key="<?php print dol_escape_htmltag($field['key']); ?>"><i class="fas fa-plus"></i><?php print dol_escape_htmltag($field['label']); ?></button>
            <?php endforeach; ?>
            <button type="button" class="ticket-setup-chip ticket-setup-chip--new"><i class="fas fa-magic"></i><?php print $langs->transnoentities('TicketSetupNewField'); ?></button>
        </div>

        <div class="ticket-setup-newfield" hidden>
            <label><?php print $langs->transnoentities('TicketSetupFieldName'); ?>
                <input type="text" class="ticket-setup-newfield__label" maxlength="100">
            </label>
            <label><?php print $langs->transnoentities('TicketSetupFieldType'); ?>
                <select class="ticket-setup-newfield__type">
                    <?php foreach (digiriskdolibarr_ticket_setup_field_types() as $typeKey => $typeLabel) : ?>
                        <option value="<?php print $typeKey; ?>"><?php print dol_escape_htmltag($typeLabel); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="ticket-setup-newfield__choices" hidden><?php print $langs->transnoentities('TicketSetupFieldChoices'); ?>
                <textarea class="ticket-setup-newfield__values" rows="4"></textarea>
            </label>
            <div class="ticket-setup-newfield__actions">
                <button type="button" class="ticket-setup-button ticket-setup-newfield__save"><?php print $langs->transnoentities('Add'); ?></button>
                <button type="button" class="ticket-setup-link ticket-setup-newfield__cancel"><?php print $langs->transnoentities('Cancel'); ?></button>
            </div>
        </div>

        <div class="ticket-setup-send"><span><i class="fas fa-paper-plane"></i><?php print $langs->transnoentities('Send'); ?></span></div>
    <?php endif; ?>
</div>
