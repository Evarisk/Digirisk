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
 * \file    core/tpl/ticket/ticket_setup_panel.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Guided setup of the public ticket interface: the settings of the register picked, or the ones common to every
 *          register. Each setting is a switch that unfolds what it needs, saved as soon as it changes
 *
 * Variables expected from view/ticket/ticket_setup.php and core/ajax/ticket_setup.php:
 *   $langs, $setup, $permissionToDelete, $permissionToWriteGlobal
 */

if (empty($langs) || empty($setup)) {
    print 'Error: missing variables for ticket_setup_panel.tpl.php';
    return;
}

$config    = $setup['config'];
$inherited = $setup['inherited'];
$isMain    = $setup['depth'] == 0;
$category  = $setup['selected'];
// The form of a register with choices comes once a choice is picked, with the instruction of that choice only
// (create_ticket.php): the one of the register would never be read
$isInfoUnused = $setup['depth'] == 1 && !empty($setup['choices']);

// What the category holds of its own: the category configuration page also saves the default message as typed
$plainText      = static function (string $html): string {
    return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
};
$successMessage = (string) ($config['success_message'] ?? '');
if ($plainText($successMessage) === $plainText($inherited['success_message'])) {
    $successMessage = '';
}
$successTitle = (string) ($config['success_title'] ?? '');

$sections = [];
if ($isMain) {
    $sections['email'] = [
        'picto'  => 'fa-envelope',
        'title'  => 'TicketSetupEmail',
        'help'   => 'TicketSetupEmailCommonHelp',
        'global' => 'send_email',
        'on'     => getDolGlobalInt('DIGIRISKDOLIBARR_SEND_EMAIL_ON_TICKET_SUBMIT') > 0
    ];
    $sections['declarant'] = [
        'picto'  => 'fa-reply',
        'title'  => 'TicketSetupDeclarantMail',
        'help'   => 'TicketSetupDeclarantMailHelp',
        'global' => 'declarant_mail',
        'on'     => getDolGlobalInt('DIGIRISKDOLIBARR_TICKET_DECLARANT_MAIL') > 0
    ];
    $sections['pin'] = [
        'picto'  => 'fa-lock',
        'title'  => 'TicketSetupPin',
        'help'   => 'TicketSetupPinHelp',
        'clear'  => 'pin',
        'on'     => getDolGlobalString('DIGIRISKDOLIBARR_TICKET_PUBLIC_INTERFACE_PIN') !== '',
        'common' => true
    ];
    $sections['logo'] = [
        'picto'  => 'fa-building',
        'title'  => 'TicketSetupLogo',
        'help'   => 'TicketSetupLogoHelp',
        'global' => 'show_logo',
        'on'     => getDolGlobalInt('DIGIRISKDOLIBARR_TICKET_SHOW_COMPANY_LOGO') > 0
    ];
} else {
    $sections['recipients'] = [
        'picto' => 'fa-envelope',
        'title' => 'TicketSetupEmail',
        'help'  => $setup['depth'] == 1 ? 'TicketSetupEmailHelp' : 'TicketSetupEmailHelpChoice',
        'clear' => 'recipients',
        'on'    => !empty($config['recipients']) || (int) ($config['mail_template'] ?? 0) > 0
    ];
    $sections['info'] = [
        'picto'  => 'fa-info-circle',
        'title'  => 'TicketSetupInfo',
        'help'   => $isInfoUnused ? 'TicketSetupInfoHelpWithChoices' : 'TicketSetupInfoHelp',
        'option' => 'show_description',
        'on'     => !$isInfoUnused && !empty($config['show_description']),
        'locked' => !$isInfoUnused && isset($inherited['flags']['show_description']),
        'unused' => $isInfoUnused
    ];
}
$sections['signature'] = [
    'picto'  => 'fa-signature',
    'title'  => 'TicketSetupSignature',
    'help'   => 'TicketSetupSignatureHelp',
    'option' => 'use_signatory',
    'on'     => !empty($config['use_signatory']),
    'locked' => isset($inherited['flags']['use_signatory'])
];
$sections['success'] = [
    'picto' => 'fa-check-circle',
    'title' => 'TicketSetupSuccess',
    'help'  => 'TicketSetupSuccessHelp',
    'clear' => 'success_title,success_message',
    'on'    => $successTitle !== '' || $successMessage !== ''
];
if (!$isMain) {
    $sections['link'] = [
        'picto' => 'fa-external-link-alt',
        'title' => 'TicketSetupLink',
        'help'  => 'TicketSetupLinkHelp',
        'clear' => 'external_link',
        'on'    => !empty($config['external_link'])
    ];
}
?>

<div class="ticket-setup-panel__head">
    <?php if ($isMain) : ?>
        <span class="ticket-setup-panel__scope"><?php print $langs->transnoentities('TicketSetupScopeAll'); ?></span>
    <?php else : // The way back, also there while the preview hides the registers or once the page is scrolled ?>
        <div class="ticket-setup-panel__path">
            <button type="button" data-category="<?php print (int) $setup['main']->id; ?>"><i class="fas fa-arrow-left"></i><?php print $langs->transnoentities('TicketSetupAllRegisters'); ?></button>
            <?php if ($setup['depth'] == 2) : ?>
                <span>/</span>
                <button type="button" data-category="<?php print (int) $setup['register']->id; ?>"><?php print dol_escape_htmltag($setup['register']->label); ?></button>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <span class="ticket-setup-panel__title"><?php print $isMain ? $langs->transnoentities('TicketSetupAllRegisters') : dol_escape_htmltag($category->label); ?></span>
</div>

<?php if ($isMain) : ?>
    <div class="ticket-setup-block">
        <label><?php print $langs->transnoentities('TicketSetupFirstQuestion'); ?>
            <input type="text" data-global-option="parent_label" value="<?php print dol_escape_htmltag(getDolGlobalString('DIGIRISKDOLIBARR_TICKET_PARENT_CATEGORY_LABEL')); ?>" placeholder="<?php print dol_escape_htmltag($langs->transnoentities('TicketPublicParentCategoryLabel')); ?>"<?php print $permissionToWriteGlobal ? '' : ' disabled'; ?>>
        </label>
        <label><?php print $langs->transnoentities('TicketSetupSecondQuestion'); ?>
            <input type="text" data-global-option="child_label" value="<?php print dol_escape_htmltag(getDolGlobalString('DIGIRISKDOLIBARR_TICKET_CHILD_CATEGORY_LABEL')); ?>" placeholder="<?php print dol_escape_htmltag($langs->transnoentities('TicketPublicChildCategoryLabel')); ?>"<?php print $permissionToWriteGlobal ? '' : ' disabled'; ?>>
        </label>
    </div>
<?php else :
    $currentColor = strtolower((string) $category->color);
    $pictoUrl     = digiriskdolibarr_ticket_setup_picto_url($category);
    ?>
    <div class="ticket-setup-block">
        <label><?php print $langs->transnoentities('TicketSetupName'); ?>
            <input type="text" data-option="label" maxlength="180" value="<?php print dol_escape_htmltag($category->label); ?>">
        </label>

        <?php if ($setup['depth'] == 1) : ?>
            <div class="ticket-setup-block__title"><?php print $langs->transnoentities('TicketSetupColor'); ?></div>
            <div class="ticket-setup-colors">
                <?php foreach (digiriskdolibarr_ticket_setup_colors() as $color) : ?>
                    <button type="button" class="ticket-setup-color<?php print $color == $currentColor ? ' ticket-setup-color--selected' : ''; ?>" data-color="<?php print $color; ?>" style="--ticket-setup-tile-color: #<?php print $color; ?>" aria-label="#<?php print $color; ?>"></button>
                <?php endforeach; ?>
                <label class="ticket-setup-color ticket-setup-color--custom<?php print ($currentColor !== '' && !in_array($currentColor, digiriskdolibarr_ticket_setup_colors())) ? ' ticket-setup-color--selected' : ''; ?>" title="<?php print dol_escape_htmltag($langs->transnoentities('TicketSetupOtherColor')); ?>">
                    <i class="fas fa-eye-dropper"></i>
                    <input type="color" data-option="color" value="#<?php print preg_match('/^[0-9a-f]{6}$/', $currentColor) ? $currentColor : '7594f6'; ?>">
                </label>
            </div>
        <?php endif; ?>

        <div class="ticket-setup-block__title"><?php print $langs->transnoentities('TicketSetupPicto'); ?></div>
        <div class="ticket-setup-pictos">
            <?php foreach (digiriskdolibarr_ticket_setup_pictos() as $picto) : ?>
                <button type="button" class="ticket-setup-picto" data-picto="<?php print dol_escape_htmltag($picto); ?>"><img src="<?php print dol_escape_htmltag(dol_buildpath('/digiriskdolibarr/img/picto_tickets', 1) . '/' . rawurlencode($picto)); ?>" alt="<?php print dol_escape_htmltag(str_replace(['pictogramme_', '_', '-', '.png'], ['', ' ', ' ', ''], $picto)); ?>" loading="lazy"></button>
            <?php endforeach; ?>
        </div>
        <div class="ticket-setup-pictos__actions">
            <label class="ticket-setup-link"><i class="fas fa-upload"></i><span><?php print $langs->transnoentities('TicketSetupPictoUpload'); ?></span><input type="file" class="ticket-setup-picto-file" accept="image/png,image/jpeg,image/gif"></label>
            <?php if ($pictoUrl !== '') : ?>
                <button type="button" class="ticket-setup-link ticket-setup-picto-none" data-picto=""><i class="fas fa-times"></i><span><?php print $langs->transnoentities('TicketSetupPictoNone'); ?></span></button>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php foreach ($sections as $sectionKey => $section) :
    $isLocked   = !empty($section['locked']);
    $isOn       = $isLocked || $section['on'];
    $isDisabled = $isLocked || !empty($section['unused']) || ((isset($section['global']) || !empty($section['common'])) && !$permissionToWriteGlobal);
    $switchData = isset($section['global']) ? ' data-global-option="' . $section['global'] . '"' : (isset($section['option']) ? ' data-option="' . $section['option'] . '"' : ' data-clear="' . $section['clear'] . '"');
    ?>
    <div class="ticket-setup-section<?php print $isOn ? ' ticket-setup-section--on' : ''; ?>" data-section="<?php print $sectionKey; ?>">
        <label class="ticket-setup-section__head">
            <i class="fas <?php print $section['picto']; ?> ticket-setup-section__picto"></i>
            <span class="ticket-setup-section__text">
                <span class="ticket-setup-section__title"><?php print $langs->transnoentities($section['title']); ?></span>
                <?php if ($sectionKey == 'recipients' && $setup['inheritedMail']['mail_template'] > 0 && !empty($setup['inheritedMail']['recipients'])) : // Hidden by the style sheet once the category has its own recipients ?>
                    <span class="ticket-setup-section__help ticket-setup-section__inherited"><?php print dol_escape_htmltag($langs->transnoentities('TicketSetupInheritedFrom', $setup['inheritedMail']['recipients_source'])); ?></span>
                <?php endif; ?>
                <span class="ticket-setup-section__help"><?php print $isLocked ? dol_escape_htmltag($langs->transnoentities('TicketSetupInheritedFrom', digiriskdolibarr_ticket_setup_source_label($setup, $inherited['flags'][$section['option']]))) : $langs->transnoentities($section['help']); ?></span>
            </span>
            <input type="checkbox" class="ticket-setup-switch" role="switch"<?php print $switchData . ($isOn ? ' checked' : '') . ($isDisabled ? ' disabled' : ''); ?>>
        </label>

        <?php if (!in_array($sectionKey, ['declarant', 'logo'], true)) : ?>
            <div class="ticket-setup-section__body">
                <?php if ($sectionKey == 'email') : ?>
                    <label><?php print $langs->transnoentities('TicketSetupEmailAddresses'); ?>
                        <textarea data-global-option="emails" rows="3" placeholder="prevention@exemple.fr"<?php print $permissionToWriteGlobal ? '' : ' disabled'; ?>><?php print dol_escape_htmltag(implode("\n", preg_split('/[;,\s]+/', getDolGlobalString('DIGIRISKDOLIBARR_TICKET_SUBMITTED_SEND_MAIL_TO'), -1, PREG_SPLIT_NO_EMPTY) ?: []), 0, 1); ?></textarea>
                    </label>
                <?php elseif ($sectionKey == 'pin') : ?>
                    <label><?php print $langs->transnoentities('TicketSetupPinCode'); ?>
                        <input type="text" data-global-option="pin" inputmode="numeric" maxlength="12" autocomplete="off" value="<?php print dol_escape_htmltag(getDolGlobalString('DIGIRISKDOLIBARR_TICKET_PUBLIC_INTERFACE_PIN')); ?>"<?php print $permissionToWriteGlobal ? '' : ' disabled'; ?>>
                    </label>
                <?php elseif ($sectionKey == 'recipients') :
                    $recipients    = digiriskdolibarr_ticket_setup_recipients();
                    $mailTemplates = digiriskdolibarr_ticket_setup_mail_templates();
                    // What the categories above send: taken when nothing is picked here, replaced otherwise (#5898)
                    $inheritedMail       = $setup['inheritedMail'];
                    $inheritedRecipients = array_intersect_key($recipients, array_flip($inheritedMail['recipients']));
                    ?>
                    <?php if (empty($recipients) || empty($mailTemplates)) : ?>
                        <span class="ticket-setup-section__help"><?php print $langs->transnoentities(empty($recipients) ? 'NoRecipient' : 'NoEmailTemplate'); ?></span>
                    <?php else : ?>
                        <div class="ticket-setup-block__title"><?php print $langs->transnoentities('TicketSetupEmailPeople'); ?></div>
                        <?php print Form::multiselectarray('ticket_setup_recipients', $recipients, explode(',', (string) ($config['recipients'] ?? '')), 0, 0, 'minwidth200 ticket-setup-recipients'); ?>
                        <?php if (!empty($inheritedRecipients)) : ?>
                            <span class="ticket-setup-section__help"><?php print dol_escape_htmltag($langs->transnoentities('TicketCategoryMailInherited', $inheritedMail['recipients_source'], implode(', ', $inheritedRecipients))); ?></span>
                        <?php endif; ?>
                        <label><?php print $langs->transnoentities('TicketSetupEmailTemplate'); ?>
                            <select data-option="mail_template">
                                <?php if (isset($mailTemplates[$inheritedMail['mail_template']])) : ?>
                                    <option value="0"><?php print dol_escape_htmltag($langs->transnoentities('TicketSetupInheritedFrom', $inheritedMail['mail_template_source'] . ' : ' . $mailTemplates[$inheritedMail['mail_template']])); ?></option>
                                <?php endif; ?>
                                <?php foreach ($mailTemplates as $templateId => $templateLabel) : ?>
                                    <option value="<?php print (int) $templateId; ?>"<?php print $templateId == ($config['mail_template'] ?? 0) ? ' selected' : ''; ?>><?php print dol_escape_htmltag($templateLabel); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    <?php endif; ?>
                <?php elseif ($sectionKey == 'info') : ?>
                    <div class="ticket-setup-editable" contenteditable="true" role="textbox" aria-multiline="true" data-option="description" data-placeholder="<?php print dol_escape_htmltag($langs->transnoentities('TicketSetupInfoPlaceholder')); ?>"><?php print dolPrintHTML((string) $category->description); ?></div>
                <?php elseif ($sectionKey == 'signature') : ?>
                    <div class="ticket-setup-block__title"><?php print $langs->transnoentities('TicketSetupSignatureText'); ?></div>
                    <div class="ticket-setup-editable" contenteditable="true" role="textbox" aria-multiline="true" data-option="validate_text" data-placeholder="<?php print dol_escape_htmltag($plainText($inherited['validate_text']) ?: $langs->transnoentities('TicketSetupSignaturePlaceholder')); ?>"><?php print dolPrintHTML((string) ($config['validate_text'] ?? '')); ?></div>
                <?php elseif ($sectionKey == 'success') : ?>
                    <label><?php print $langs->transnoentities('TicketSetupSuccessTitle'); ?>
                        <input type="text" data-option="success_title" maxlength="255" value="<?php print dol_escape_htmltag($successTitle); ?>" placeholder="<?php print dol_escape_htmltag($inherited['success_title']); ?>">
                    </label>
                    <div class="ticket-setup-block__title"><?php print $langs->transnoentities('Message'); ?></div>
                    <div class="ticket-setup-editable" contenteditable="true" role="textbox" aria-multiline="true" data-option="success_message" data-placeholder="<?php print dol_escape_htmltag($plainText($inherited['success_message'])); ?>"><?php print dolPrintHTML($successMessage); ?></div>
                <?php elseif ($sectionKey == 'link') : ?>
                    <label><?php print $langs->transnoentities('TicketSetupLinkUrl'); ?>
                        <input type="url" data-option="external_link" value="<?php print dol_escape_htmltag((string) ($config['external_link'] ?? '')); ?>" placeholder="https://">
                    </label>
                    <label class="ticket-setup-inline"><input type="checkbox" data-option="external_link_new_tab"<?php print !empty($config['external_link_new_tab']) ? ' checked' : ''; ?>><?php print $langs->transnoentities('OpenInNewTab'); ?></label>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endforeach; ?>

<?php if (!$isMain && $permissionToDelete) :
    $nbTickets = digiriskdolibarr_ticket_setup_count_tickets($category);
    ?>
    <div class="ticket-setup-delete">
        <?php if ($nbTickets != 0) : ?>
            <span class="ticket-setup-section__help"><?php print $langs->transnoentities('TicketSetupDeleteRefused', $nbTickets); ?></span>
        <?php else : ?>
            <button type="button" class="ticket-setup-link ticket-setup-delete__button" data-confirm="<?php print dol_escape_htmltag($langs->transnoentities($setup['depth'] == 1 && !empty($setup['choices']) ? 'TicketSetupDeleteWithChoicesConfirm' : 'TicketSetupDeleteConfirm', $category->label, count($setup['choices']))); ?>"><i class="fas fa-trash"></i><span><?php print $langs->transnoentities('TicketSetupDelete'); ?></span></button>
        <?php endif; ?>
    </div>
<?php endif; ?>
