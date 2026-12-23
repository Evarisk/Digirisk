<?php
/* Copyright (C) 2024 EVARISK <technique@evarisk.com>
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
 * \file    view/ticket/category_config.php
 * \ingroup digiriskdolibarr
 * \brief   Page to manage the category configuration of the ticket
 */

// Load DigiriskDolibarr environment
if (file_exists('../digiriskdolibarr.main.inc.php')) {
    require_once __DIR__ . '/../digiriskdolibarr.main.inc.php';
} elseif (file_exists('../../digiriskdolibarr.main.inc.php')) {
    require_once __DIR__ . '/../../digiriskdolibarr.main.inc.php';
} else {
    die('Include of digiriskdolibarr main fails');
}

// load Dolibarr libraries
require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/categories.lib.php';
require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/html.formmail.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/doleditor.class.php';
require_once DOL_DOCUMENT_ROOT . '/ticket/class/ticket.class.php';

// load DigiriskDolibarr libraries
require_once __DIR__ . '/../../lib/digiriskdolibarr_ticket.lib.php';

// Global variables definitions
global $conf, $db, $hookmanager, $langs, $user;

// Load translation files required by the page
saturne_load_langs(['admin', 'errors', 'users', 'ticket']);

// Get parameters
$id          = GETPOST('id', 'int');
$ref         = GETPOST('ref', 'alpha');
$action      = GETPOST('action', 'aZ09');
$cancel      = GETPOST('cancel', 'aZ09');
$contextpage = GETPOST('contextpage', 'aZ') ? GETPOST('contextpage', 'aZ') : 'digiriskelementcard'; // To manage different context of search
$backtopage  = GETPOST('backtopage', 'alpha');

// Ticket field edited or deleted from this page (#5986)
$extraFieldName = GETPOST('attrname', 'aZ09');

// Initialize technical objects
$object      = new Categorie($db);
$extraFields = new ExtraFields($db);
$userTmp     = new User($db);

// Initialize view objects
$form     = new Form($db);
$formMail = new FormMail($db);

$hookmanager->initHooks(['digiriskelementcard', 'globalcard']); // Note that conf->hooks_modules contains array

// Fetch optionals attributes and labels
$extraFields->fetch_name_optionals_label('ticket');

// Initialize array of search criterias
if (empty($action) && empty($id) && empty($ref)) {
    $action = 'view';
}

// Load object
require_once DOL_DOCUMENT_ROOT . '/core/actions_fetchobject.inc.php'; // Must be included, not include_once

// Security check - Protection if external user
$permissionToRead = $user->hasRight('categorie', 'creer') && $user->hasRight('digiriskdolibarr', 'ticket', 'categoryconfig');
saturne_check_access($permissionToRead, $object);

// Photos and voice notes of the public interface were one field: split before reading the category when the module was
// not activated again since, a save would otherwise hide its voice notes (#5985)
if (digiriskdolibarr_ticket_split_voice_notes_config() > 0) {
    $object->fetch($object->id);
}

/*
 * Actions
 */

$parameters = [];
$resHook    = $hookmanager->executeHooks('doActions', $parameters, $object, $action); // Note that $action and $object may have been modified by some hooks
if ($resHook < 0) {
    setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

if (empty($resHook)) {
    if ($action == 'set_ticket_category_config') {

        $data['use_signatory']         = GETPOST('use_signatory');
        $data['show_description']      = GETPOST('show_description');
        $data['mail_template']         = GETPOST('mail_template');
        $data['recipients']            = implode(',', GETPOST('recipients', 'array'));
        $data['external_link']         = GETPOST('external_link');
        $data['external_link_new_tab'] = GETPOST('external_link_new_tab') ? 1 : 0;
        $data['validate_text']         = GETPOST('validate_text', 'restricthtml');
        $data['success_message']       = GETPOST('success_message', 'restricthtml');
        $data['success_title']         = GETPOST('success_title', 'alphanohtml');

        // The mail of a category goes out only with a template and recipients (#4595): one without the other is
        // refused rather than saved as a setting that never sends anything, unless a category above gives the other one
        // (#5898). The empty template is posted as -1
        $inheritedMail = digiriskdolibarr_ticket_category_mail(array_slice($object->get_all_ways()[0], 0, -1));
        $hasTemplate   = (int) $data['mail_template'] > 0;
        $hasRecipients = $data['recipients'] !== '';
        if (($hasTemplate && !$hasRecipients && empty($inheritedMail['recipients'])) || ($hasRecipients && !$hasTemplate && $inheritedMail['mail_template'] <= 0)) {
            setEventMessages($langs->transnoentities('TicketCategoryMailTemplateAndRecipients'), [], 'errors');
            header('Location: ' . $_SERVER['PHP_SELF'] . '?id=' . $id . '&type=ticket');
            exit;
        }

        // A field made visible by another category of the path is rendered as a disabled checkbox, so the
        // browser never posts it: its inherited visibility must be known before clearing the required flag
        $inheritedConfig = [];
        $categoryWays    = $object->get_all_ways();
        foreach ($categoryWays[0] as $category) {
            if ($category->id == $id) {
                continue;
            }
            $categoryConfig = json_decode($category->array_options['options_ticket_category_config'] ?? '', true);
            foreach (is_array($categoryConfig) ? $categoryConfig : [] as $configKey => $configValue) {
                if ($configValue === 'on') {
                    $inheritedConfig[$configKey] = true;
                }
            }
        }

        // The photos and the voice notes of the public interface are saved like a field each: visible, then required
        // only when visible (#5709, #5985)
        $extraFields->attributes['ticket']['label']['digiriskdolibarr_ticket_email'] = $langs->trans('Email');
        $extraFields->attributes['ticket']['label']['photo']                         = $langs->trans('Photo');
        $extraFields->attributes['ticket']['label']['audio']                         = $langs->trans('TicketPublicVoiceNotes');
        foreach ($extraFields->attributes['ticket']['label'] as $key => $field) {
            $extraFieldVisible  = $key . '_visible';
            $extraFieldRequired = $key . '_required';

            $data[$extraFieldVisible] = GETPOST($extraFieldVisible);

            // A field hidden from the public interface can not be required on it
            $isVisible                 = !empty($data[$extraFieldVisible]) || !empty($inheritedConfig[$extraFieldVisible]);
            $data[$extraFieldRequired] = $isVisible ? GETPOST($extraFieldRequired) : '';
        }
        $config = json_decode($object->array_options['options_ticket_category_config'] ?? '', true);
        if (empty($config)) {
            $config = [];
        }

        $object->table_element = 'categorie';
        $object->array_options['options_ticket_category_config'] = json_encode(array_merge($config, $data));
        $object->updateExtraField('ticket_category_config');

        setEventMessage('SavedConfig');
        header('Location: ' . $_SERVER['PHP_SELF'] . '?id=' . $id . '&type=ticket');
        exit;
    }

    // A field added from this page is edited and deleted from it (#5986), never one of the module
    if (in_array($action, ['editExtraField', 'updateExtraField', 'deleteExtraField', 'confirm_deleteExtraField']) && !digiriskdolibarr_ticket_is_editable_extrafield($extraFields, $extraFieldName)) {
        setEventMessages($langs->transnoentities('ErrorRecordNotFound'), [], 'errors');
        header('Location: ' . $_SERVER['PHP_SELF'] . '?id=' . $id . '&type=ticket');
        exit;
    }

    if ($action == 'addExtraField' || $action == 'updateExtraField') {
        $isNewExtraField = $action == 'addExtraField';
        $label           = trim(GETPOST('extrafieldlabel', 'alphanohtml'));
        $categories      = array_values(array_filter(array_map('intval', GETPOST('extrafieldcategories', 'array'))));
        if ($isNewExtraField) {
            $type           = GETPOST('extrafieldtype', 'aZ09');
            $extraFieldName = digiriskdolibarr_ticket_extrafield_name($label);
        } else {
            // The type is kept: changing it would rewrite, or lose, what the tickets already hold
            $type = $extraFields->attributes['ticket']['type'][$extraFieldName];
        }

        $errors = [];
        if ($label === '') {
            $errors[] = $langs->transnoentities('ErrorFieldRequired', $langs->transnoentities('LabelOrTranslationKey'));
        } elseif ($isNewExtraField && $extraFieldName === '') {
            $errors[] = $langs->transnoentities('ErrorFieldCanNotContainSpecialCharacters', $langs->transnoentities('LabelOrTranslationKey'));
        } elseif ($isNewExtraField && (!empty($extraFields->attributes['ticket']['type'][$extraFieldName]) || in_array($extraFieldName, digiriskdolibarr_ticket_native_fields()))) {
            // A label already used would have overwritten that field, one of the module included
            $errors[] = $langs->transnoentities('TicketExtrafieldAlreadyExists', $label);
        }
        if (!array_key_exists($type, ExtraFields::$type2label) || $type === '') {
            $errors[] = $langs->transnoentities('ErrorFieldRequired', $langs->transnoentities('Type'));
        }

        // The choices of a list, or the source of a list from a table or of a link, as the extrafields setup reads them
        $values = [];
        if (empty($errors) && digiriskdolibarr_ticket_extrafield_has_values($type)) {
            $badLine = '';
            $values  = digiriskdolibarr_ticket_extrafield_values_from_text($type, GETPOST('extrafieldvalues', 'alphanohtml'), $badLine);
            if ($values === null) {
                $errors[] = $langs->transnoentities('TicketExtrafieldBadValue', dol_escape_htmltag($badLine));
            } elseif (empty($values)) {
                $errors[] = $langs->transnoentities('ErrorFieldRequired', $langs->transnoentities('TicketExtrafieldValues'));
            }
        }

        if (empty($errors)) {
            // The categories go beside the values, never among them (see digiriskdolibarr_ticket_extrafield_categories())
            $param = ['options' => $values];
            if (!empty($categories)) {
                $param['categories'] = $categories;
            }

            if ($isNewExtraField) {
                // On all the entities, and visible everywhere (1): the public interface fills it through
                // setOptionalsFromPost(), which leaves out a field kept for the list and the card (5) (#6003)
                $result = $extraFields->addExtraField($extraFieldName, $label, $type, 1000, digiriskdolibarr_ticket_extrafield_size($type), 'ticket', 0, 0, '', $param, 1, '', '1', '', '', '0', 'digiriskdolibarr@digiriskdolibarr', "isModEnabled('digiriskdolibarr') && isModEnabled('categorie') && isModEnabled('ticket')");
            } else {
                // Everything but the label, the values and the categories stays as it is, its entity included. A field
                // created before #6003 kept for the list and the card (5) becomes visible everywhere, so the public
                // interface saves it
                $definition = digiriskdolibarr_ticket_extrafield_definition($extraFields, $extraFieldName);
                $visibility = abs((int) $definition['list']) == 5 ? '1' : $definition['list'];
                $result     = $extraFields->update(
                    $extraFieldName,
                    $label,
                    $type,
                    digiriskdolibarr_ticket_extrafield_size($type, $definition['size']),
                    'ticket',
                    $definition['unique'],
                    $definition['required'],
                    $definition['pos'],
                    $param,
                    $definition['alwayseditable'],
                    $definition['perms'],
                    $visibility,
                    $definition['help'],
                    $definition['default'],
                    $definition['computed'],
                    $definition['entityid'],
                    $definition['langfile'],
                    $definition['enabled'],
                    $definition['totalizable'],
                    $definition['printable'],
                    ['css' => $definition['css'], 'cssview' => $definition['cssview'], 'csslist' => $definition['csslist']]
                );
            }

            if ($result > 0) {
                setEventMessages($langs->transnoentities('SavedConfig'), []);
                header('Location: ' . $_SERVER['PHP_SELF'] . '?id=' . $id . '&type=ticket');
                exit;
            }
            $errors[] = $langs->transnoentities('TicketExtrafieldSaveFailed', $label, $extraFields->error);
        }

        // The form comes back with what was typed
        setEventMessages('', $errors, 'errors');
        $action = $isNewExtraField ? 'createExtra' : 'editExtraField';
    }

    if ($action == 'confirm_deleteExtraField' && GETPOST('confirm', 'alpha') == 'yes') {
        $label  = $langs->transnoentities($extraFields->attributes['ticket']['label'][$extraFieldName]);
        $result = $extraFields->delete($extraFieldName, 'ticket');
        if ($result >= 0) {
            digiriskdolibarr_ticket_forget_field_in_categories($extraFieldName);
            setEventMessages($langs->transnoentities('TicketExtrafieldDeleted', $label), []);
        } else {
            setEventMessages($langs->transnoentities('TicketExtrafieldSaveFailed', $label, $extraFields->error), [], 'errors');
        }
        header('Location: ' . $_SERVER['PHP_SELF'] . '?id=' . $id . '&type=ticket');
        exit;
    }

    if ($action == 'dragableSubmit') {
        $data = json_decode(file_get_contents('php://input'), true);

        if (empty($data)) {
            exit;
        }

        $config = json_decode($object->array_options['options_ticket_category_config'] ?? '', true);
        if (empty($config)) {
            $config = [];
        }

        $object->table_element = 'categorie';
        $object->array_options['options_ticket_category_config'] = json_encode(array_merge($config, [
            'order' => $data
        ]));
        $object->updateExtraField('ticket_category_config');
        $action = '';
    }
}

/*
 * View
 */

$title   = $langs->trans(ucfirst($object->element));
$helpUrl = 'FR:Module_Digirisk';

saturne_header(0, '', $title, $helpUrl);

$object->fetch_optionals();
// A category never configured has no stored value, and one configured by an older version only
// carries the keys that version knew about : the page always reads an object, never null
$ticketCategoryConfig = json_decode($object->array_options['options_ticket_category_config'] ?? '');
if (!$ticketCategoryConfig instanceof stdClass) {
    $ticketCategoryConfig = new stdClass();
}

$head = categories_prepare_head($object, 'ticket');
print dol_get_fiche_head($head, 'config', $langs->trans($title), -1, 'category');

$backurlforlist = dol_buildpath('categories/index.php?type=ticket&mainmenu=ticket', 1);
$linkback = '<a href="' . dol_sanitizeUrl($backurlforlist) . '">' . $langs->trans('BackToList') . '</a>';
$object->next_prev_filter = 'type:=:'.((int) $object->type);
$object->ref = $object->label;
$morehtmlref = '<br><div class="refidno"><a href="' . dol_sanitizeUrl($backurlforlist) . '">' . $langs->trans('Root') . '</a> >> ';
$ways = $object->print_all_ways(" &gt;&gt; ", '', 1);
foreach ($ways as $way) {
    $morehtmlref .= $way."<br>\n";
}
$morehtmlref .= '</div>';

dol_banner_tab($object, 'id', $linkback, ($user->socid ? 0 : 1), 'rowid', 'ref', $morehtmlref, '&type=ticket');

// The deletion of a field added from this page takes its column, and what the tickets hold in it, away (#5986)
if ($action == 'deleteExtraField') {
    $extraFieldLabel = $langs->transnoentities($extraFields->attributes['ticket']['label'][$extraFieldName]);
    print $form->formconfirm($_SERVER['PHP_SELF'] . '?id=' . $id . '&type=ticket&attrname=' . urlencode($extraFieldName), $langs->transnoentities('DeleteExtraField'), $langs->transnoentities('ConfirmDeleteExtraField', dol_escape_htmltag($extraFieldLabel)), 'confirm_deleteExtraField', '', 'no', 1);
}

print '<div class="fichecenter">';
print '<div class="underbanner clearboth"></div>';

// A field of the public interface is added and edited in a form of its own, in place of the settings (#5986)
$extraFieldFormMode = in_array($action, ['createExtra', 'editExtraField']);

// The settings, and beside them the preview of the public interface they make (#5711)
$showPreview = !$extraFieldFormMode && getDolGlobalInt('DIGIRISKDOLIBARR_TICKET_ENABLE_PUBLIC_INTERFACE') && dolibarr_get_const($db, 'DIGIRISKDOLIBARR_TICKET_EXTRAFIELDS', 0);
print '<div class="ticket-category-config' . ($showPreview ? ' ticket-category-config--preview' : '') . '">';
print '<div class="ticket-category-config__settings">';

if (!$extraFieldFormMode) {
$link = img_picto('', 'fa-cog', 'class="paddingrightonly"') . '<a href="' . dol_buildpath('digiriskdolibarr/admin/ticket/ticket.php', 1). '" target="_blank">' . $langs->transnoentities('GeneralConfig') . '</a>';
$link = '<a class="butAction marginrightonly" href="' . dol_buildpath('digiriskdolibarr/view/ticket/ticket_setup.php', 1) . '?id=' . $id . '"><i class="fas fa-edit pictofixedwidth"></i>' . $langs->transnoentities('TicketSetupGoTo') . '</a>' . $link;
print load_fiche_titre($langs->transnoentities('CategorieManagement'), $link, '');

print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '?id=' . $id . '&type=ticket">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="set_ticket_category_config">';

print '<table class="noborder centpercent param-table" data-btn="savebtn-1">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans('Parameters') . '</td>';
print '<td class="center">' . $langs->trans('Value') . '</td>';
print '</tr>';

// Get all categories and their configuration
$categories = $object->get_all_ways();
$categoriesConfig = [];
// The order saved on this category, else the one of its nearest parent that has one (the way runs from the root down).
// The parents came after it and their order replaced its own: a field moved here was back at its place once the page
// reloaded (#5984)
$order          = $ticketCategoryConfig->order ?? [];
$inheritedOrder = [];
foreach ($categories[0] as $category) {
    if ($category->id == $id) {
        continue;
    }
    $categoriesConfig[$category->label] = json_decode($category->array_options['options_ticket_category_config'] ?? '', true);
    if (isset($categoriesConfig[$category->label]['order'])) {
        $inheritedOrder = $categoriesConfig[$category->label]['order'];
    }
}
if (empty($order)) {
    $order = $inheritedOrder;
}

// A signature asked by a category above is asked for this one too
$inheritedSignatory = !empty(array_filter($categoriesConfig, function ($categoryConfig) {
    return !empty($categoryConfig['use_signatory']);
}));

// Use signatory + Validate text: the conditions to accept are only asked with the signature, their text is out of
// the way until then (#4510)
$showValidateText = !empty($ticketCategoryConfig->use_signatory) || $inheritedSignatory;
print '<tr class="oddeven"><td>';
print img_picto('', 'fa-signature', 'class="paddingrightonly"') . $form->textwithpicto($langs->transnoentities('PublicInterfaceUseSignatory'), $langs->transnoentities('PublicInterfaceUseSignatoryDescription'), 1, 'info');
print '</td><td class="center">';
print '<input type="checkbox" id="use_signatory" name="use_signatory" data-inherited="' . ($inheritedSignatory ? 1 : 0) . '"' . (!empty($ticketCategoryConfig->use_signatory) ? ' checked=""' : '') . '>';
print '<div class="ticket-category-config__validate-text"' . ($showValidateText ? '' : ' hidden') . '>';
print '<label for="validate_text">' . $langs->transnoentities('ValidateText') . '</label>';
$doleditor = new DolEditor('validate_text', $ticketCategoryConfig->validate_text ?? '', '100%', 120, 'dolibarr_details', '', false, true, $conf->global->FCKEDITOR_ENABLE_MAIL, ROWS_2, 70);
$doleditor->Create();
print '</div>';
print '</td></tr>';

// Show category description
print '<tr class="oddeven"><td>';
print img_picto('', 'fa-font', 'class="paddingrightonly"') . $form->textwithpicto($langs->transnoentities('TicketPublicInterfaceShowCategory'), $langs->transnoentities('TicketPublicInterfaceShowCategoryDescriptionHelp'), 1, 'info') . '</td>';
print '</td><td class="center">';
print '<input type="checkbox" id="show_description" name="show_description"' . (!empty($ticketCategoryConfig->show_description) ? ' checked=""' : '') . '> ';
print '</td></tr>';

// What the categories above set for the mail: taken when this one sets nothing, replaced otherwise (#5898)
$inheritedMail = digiriskdolibarr_ticket_category_mail(array_slice($categories[0], 0, -1));

// Email template
print '<tr class="oddeven"><td>';
print img_picto('', 'fa-envelope', 'class="paddingrightonly"') . $form->textwithpicto($langs->transnoentities('EmailTemplate'), $langs->transnoentities('EmailTemplateDescription'), 1, 'info') . '</td>';
print '</td><td class="center">';
$formMail->fetchAllEMailTemplate('ticket_send', $user, $langs);
$emailTemplateLabels = [];
foreach ($formMail->lines_model as $emailTemplateLine) {
    $emailTemplateLabels[$emailTemplateLine->id] = digiriskdolibarr_mail_template_label((string) $emailTemplateLine->label);
}
if (!empty($emailTemplateLabels)) {
    print Form::selectarray('mail_template', $emailTemplateLabels, $ticketCategoryConfig->mail_template ?? '', 1);
    if (isset($emailTemplateLabels[$inheritedMail['mail_template']])) {
        print '<div class="opacitymedium small">' . dol_escape_htmltag($langs->transnoentities('TicketCategoryMailInherited', $inheritedMail['mail_template_source'], $emailTemplateLabels[$inheritedMail['mail_template']])) . '</div>';
    }
} else {
    print $langs->transnoentities('NoEmailTemplate');
}
print '</td></tr>';

// Recipient
print '<tr class="oddeven"><td>';
print img_picto('', 'fa-user', 'class="paddingrightonly"') . $form->textwithpicto($langs->transnoentities('Recipient'), $langs->transnoentities('RecipientDescription') . '<br><br>' . $langs->transnoentities('TicketCategoryMailReplaced'), 1, 'info') . '</td>';
print '</td><td class="center">';
$userTmp->fetchAll('ASC', 't.lastname', 0, 0, "(t.statut:=:1) AND (t.employee:=:1) AND (t.email:isnot:NULL) AND (t.email:!=:'')", 'AND', true);
if (is_array($userTmp->users) && !empty($userTmp->users)) {
    $recipients = [];
    foreach ($userTmp->users as $recipient) {
        $recipients[$recipient->id] = dolGetFirstLastname($recipient->firstname, $recipient->lastname) . ' (' . $recipient->email . ')';
    }
    print Form::multiselectarray('recipients', $recipients, explode(',', $ticketCategoryConfig->recipients ?? ''));
    $inheritedRecipients = array_intersect_key($recipients, array_flip($inheritedMail['recipients']));
    if (!empty($inheritedRecipients)) {
        print '<div class="opacitymedium small">' . dol_escape_htmltag($langs->transnoentities('TicketCategoryMailInherited', $inheritedMail['recipients_source'], implode(', ', $inheritedRecipients))) . '</div>';
    }
} else {
    print $langs->transnoentities('NoRecipient');
}
print '</td></tr>';

// External link
print '<tr class="oddeven"><td>';
print img_picto('', 'fa-external-link-alt', 'class="paddingrightonly"') . $form->textwithpicto($langs->transnoentities('ExternalURL'), $langs->transnoentities('ExternalLinkDescription'), 1, 'info') . '</td>';
print '</td><td class="center">';
print '<input type="url" name="external_link" id="external_link" class="marginleftonly" placeholder="https://demo.digirisk.com/ticket" pattern="https?://.*" value="' . dol_escape_htmltag($ticketCategoryConfig->external_link ?? '') . '" />';
print '<input type="checkbox" id="external_link_new_tab" name="external_link_new_tab" class="marginleftonly" ' . (!empty($ticketCategoryConfig->external_link_new_tab) ? ' checked=""' : '') . '> ';
print '<label for="external_link_new_tab">' . $langs->transnoentities('OpenInNewTab') . '</label>';
print '</td></tr>';

$parentCategoryIds = [];
foreach ($categories[0] as $category) {
    if ($category->id != $id) {
        $parentCategoryIds[] = $category->id;
    }
}

// The deepest category above this one that sets a message, or a title (#4596), gives it while this one sets none
$successMessage = $langs->transnoentities('YouMustNotifyYourHierarchy');
$successTitle   = digiriskdolibarr_ticket_default_success_title();
foreach ($categoriesConfig as $categoryLabel => $categoryConfig) {
    if (!empty($categoryConfig['success_message'])) {
        $successMessage = $categoryConfig['success_message'];
    }
    if (!empty($categoryConfig['success_title'])) {
        $successTitle = $categoryConfig['success_title'];
    }
}

// The success page runs the title and the message through make_substitutions with the ticket created
// (public/ticket/ticket_success.php, #4396, #4596): their help lists those keys (#4595), but those of the user, as the
// declarant is not logged in
$helpSubstitution = $langs->trans('AvailableVariables') . ' :<br>';
foreach (getCommonSubstitutionArray($langs, 2, ['user'], new Ticket($db)) as $substitutionKey => $substitutionValue) {
    $helpSubstitution .= $substitutionKey . ' -> ' . dol_escape_htmltag((string) $substitutionValue) . '<br>';
}

// Success title: plain text, left empty for the one of a category above, else the default one (#4596)
print '<tr class="oddeven">';
print '<td>' . $form->textwithpicto($langs->transnoentities('TicketSuccessTitle'), $langs->transnoentities('TicketSuccessTitleHelp') . '<br><br>' . $helpSubstitution, 1, 'help', '', 0, 2, 'substittooltiptitle') . '</td>';
print '<td class="center">';
print '<input type="text" name="success_title" id="success_title" class="centpercent" maxlength="255" placeholder="' . dol_escape_htmltag($successTitle) . '" value="' . dol_escape_htmltag($ticketCategoryConfig->success_title ?? '') . '">';
print '</td></tr>';

// Success Message
print '<tr class="oddeven">';
print '<td>' . $form->textwithpicto($langs->transnoentities('TicketSuccessMessage'), $helpSubstitution, 1, 'help', '', 0, 2, 'substittooltip') . '</td>';
print '<td class="center">';
$doleditor = new DolEditor('success_message', $ticketCategoryConfig->success_message ?? $successMessage, '100%', 120, 'dolibarr_details', '', false, true, $conf->global->FCKEDITOR_ENABLE_MAIL, ROWS_2, 70);
$doleditor->Create();
print '</td></tr>';

print '</table>';

print '<div class="center" bis_skin_checked="1">';
print '<input type="submit" class="button button-save savebtn-1" name="save" value="' . $langs->trans('Save') . '" disabled>';
print '</div>';
} // end if (!$extraFieldFormMode)

if (getDolGlobalInt('DIGIRISKDOLIBARR_TICKET_ENABLE_PUBLIC_INTERFACE')) {
    if (dolibarr_get_const($db, 'DIGIRISKDOLIBARR_TICKET_EXTRAFIELDS', 0)) {
        if (!$extraFieldFormMode) {
            $createExtraUrl = $_SERVER['PHP_SELF'] . '?id=' . $id . '&type=ticket&action=createExtra&token=' . newToken();
            print '<div class="tabsAction">';
            print '<a class="butAction" href="' . dol_sanitizeUrl($createExtraUrl) . '">' . img_picto('', 'add', 'class="paddingright"') . $langs->transnoentities('AddExtraField') . '</a>';
            print '</div>';
        }

        if ($extraFieldFormMode) {
            $isNewExtraField = $action == 'createExtra';
            $extraFieldParam = $isNewExtraField ? [] : $extraFields->attributes['ticket']['param'][$extraFieldName];
            $extraFieldType  = $isNewExtraField ? GETPOST('extrafieldtype', 'aZ09') : $extraFields->attributes['ticket']['type'][$extraFieldName];

            // What was typed when the form comes back refused, else what the field holds
            if (GETPOSTISSET('extrafieldlabel')) {
                $extraFieldLabel      = GETPOST('extrafieldlabel', 'alphanohtml');
                $extraFieldValues     = GETPOST('extrafieldvalues', 'alphanohtml');
                $extraFieldCategories = GETPOST('extrafieldcategories', 'array');
            } else {
                $extraFieldLabel      = $isNewExtraField ? '' : $extraFields->attributes['ticket']['label'][$extraFieldName];
                $extraFieldValues     = digiriskdolibarr_ticket_extrafield_values_text($extraFieldType, $extraFieldParam);
                $extraFieldCategories = $isNewExtraField ? [$id] : digiriskdolibarr_ticket_extrafield_categories($extraFieldParam);
            }

            print load_fiche_titre($langs->transnoentities($isNewExtraField ? 'AddExtraField' : 'EditExtraField'), '', '');

            // Fetch all ticket categories for the Categories field
            $allTicketCategories = new Categorie($db);
            $ticketCategoriesList = $allTicketCategories->get_full_arbo('ticket');

            print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '?id=' . $id . '&type=ticket">';
            print '<input type="hidden" name="token" value="' . newToken() . '">';
            print '<input type="hidden" name="action" value="' . ($isNewExtraField ? 'addExtraField' : 'updateExtraField') . '">';
            if (!$isNewExtraField) {
                print '<input type="hidden" name="attrname" value="' . dol_escape_htmltag($extraFieldName) . '">';
            }
            print '<table class="noborder centpercent">';
            print '<tbody>';

            // Label
            print '<tr>';
            print '<td class="titlefieldcreate fieldrequired">' . $langs->transnoentities('LabelOrTranslationKey') . '</td>';
            print '<td class="valeur"><input type="text" name="extrafieldlabel" id="label" class="width200" value="' . dol_escape_htmltag($extraFieldLabel) . '" autofocus="" spellcheck="false"></td>';
            print '</tr>';

            // Type
            print '<tr>';
            print '<td class="fieldrequired">' . $langs->transnoentities('Type') . '</td>';
            print '<td class="valeur">';
            if ($isNewExtraField) {
                if (empty($formadmin)) {
                    include_once DOL_DOCUMENT_ROOT . '/core/class/html.formadmin.class.php';
                    $formadmin = new FormAdmin($db);
                }
                print $formadmin->selectTypeOfFields('extrafieldtype', $extraFieldType);
            } else {
                print getPictoForType($extraFieldType) . $form->textwithpicto($langs->transnoentities(ExtraFields::$type2label[$extraFieldType] ?? $extraFieldType), $langs->transnoentities('TicketExtrafieldTypeKept'), 1, 'info');
            }
            print '</td>';
            print '</tr>';

            // Values: the choices of a list, or the source of a list from a table or of a link. Whatever the type is
            // when the field is added, as there is no script to follow the choice of its type
            if ($isNewExtraField || digiriskdolibarr_ticket_extrafield_has_values($extraFieldType)) {
                $valuesHelp = $langs->transnoentities('TicketExtrafieldValuesHelp');
                if (in_array($extraFieldType, ['sellist', 'chkbxlst'])) {
                    $valuesHelp = $langs->transnoentities('ExtrafieldParamHelpsellist');
                } elseif ($extraFieldType == 'link') {
                    $valuesHelp = $langs->transnoentities('ExtrafieldParamHelplink');
                }
                print '<tr>';
                print '<td class="tdtop">' . $form->textwithpicto($langs->transnoentities('TicketExtrafieldValues'), $valuesHelp, 1, 'info') . '</td>';
                print '<td class="valeur">';
                print '<textarea name="extrafieldvalues" id="extrafieldvalues" class="quatrevingtpercent" rows="' . ROWS_6 . '" spellcheck="false">' . dol_escape_htmltag($extraFieldValues, 0, 1) . '</textarea>';
                if ($isNewExtraField) {
                    print '<br><span class="opacitymedium">' . $langs->transnoentities('TicketExtrafieldValuesOnlyForLists') . '</span>';
                }
                print '</td>';
                print '</tr>';
            }

            // Categories
            print '<tr>';
            print '<td>' . $form->textwithpicto($langs->transnoentities('Categories'), $langs->transnoentities('IfEmptyVisibleAllCategories'), 1, 'info') . '</td>';
            print '<td class="valeur">';
            if (!empty($ticketCategoriesList)) {
                $categoriesOptions = [];
                foreach ($ticketCategoriesList as $cat) {
                    $categoriesOptions[$cat['id']] = $cat['fulllabel'];
                }
                print Form::multiselectarray('extrafieldcategories', $categoriesOptions, $extraFieldCategories, 0, 0, 'minwidth200');
            } else {
                print $langs->transnoentities('NoCategories');
            }
            print ' <span class="opacitymedium">(' . $langs->transnoentities('IfEmptyVisibleAllCategories') . ')</span>';
            print '</td>';
            print '</tr>';

            print '</tbody>';
            print '</table>';

            print '<div class="center">';
            print '<input type="submit" class="button button-save" name="save" value="' . $langs->trans('Save') . '">';
            print '&nbsp;';
            print '<a class="button button-cancel" href="' . dol_sanitizeUrl($_SERVER['PHP_SELF'] . '?id=' . $id . '&type=ticket') . '">' . $langs->trans('Cancel') . '</a>';
            print '</div>';
            print '</form>';
        } else {
            print '<table class="noborder centpercent dragable-container param-table" data-loader="default" data-success-message="' . $langs->transnoentities('SavedConfig') . '" data-error-message="' . $langs->transnoentities('Error') . '" data-btn="savebtn-2">';
            ?>
            <script>
            $(document).ready(function(){
                $(".config-move-line").css("background-image",'url(<?php echo DOL_URL_ROOT.'/theme/'.$conf->theme.'/img/grip.png'; ?>)');
                $(".config-move-line").css("background-repeat","no-repeat");
                $(".config-move-line").css("background-position","center center");
            });
            </script>
            <?php
            print '<tr class="liste_titre">';
            print '<td>' . $langs->trans('Parameters') . '</td>';
            print '<td class="center">' . $langs->transnoentities('Visible') . '</td>';
            print '<td class="center">' . $langs->transnoentities('Required') . '</td>';
            print '<td></td>';
            print '<td></td>';
            print '</tr>';

            $keysWithValueOn = [];
            $fields          = [
                'digiriskdolibarr_ticket_service'   => ['picto' => 'fa-network-wired'],
                'digiriskdolibarr_ticket_email'     => ['picto' => 'fa-envelope'],
                'digiriskdolibarr_ticket_firstname' => ['picto' => 'fa-user'],
                'digiriskdolibarr_ticket_lastname'  => ['picto' => 'fa-user'],
                'digiriskdolibarr_ticket_phone'     => ['picto' => 'fa-phone'],
                'digiriskdolibarr_ticket_location'  => ['picto' => 'fa-map-marker'],
                'digiriskdolibarr_ticket_date'      => ['picto' => 'fa-calendar-alt'],
                'photo'                             => ['picto' => 'fa-image'],
                'audio'                             => ['picto' => 'fa-microphone']
            ];


            $extraFields->attributes['ticket']['label']['digiriskdolibarr_ticket_email'] = $langs->trans('Email');
            $extraFields->attributes['ticket']['label']['photo'] = $langs->trans('Photo');
            $extraFields->attributes['ticket']['label']['audio'] = $langs->trans('TicketPublicVoiceNotes');

            uksort($extraFields->attributes['ticket']['label'], function($a, $b) use ($order) {
                $indexA = array_search($a, $order);
                $indexB = array_search($b, $order);

                $indexA = ($indexA === false) ? PHP_INT_MAX : $indexA;
                $indexB = ($indexB === false) ? PHP_INT_MAX : $indexB;

                return $indexA <=> $indexB;
            });
            foreach ($extraFields->attributes['ticket']['label'] as $key => $field) {
                $label = str_replace('digiriskdolibarr_ticket_', '', $key);
                $fieldCategories = digiriskdolibarr_ticket_extrafield_categories($extraFields->attributes['ticket']['param'][$key] ?? '');
                $categoryOrParentInList = !empty($fieldCategories) && (
                    in_array($id, $fieldCategories) ||
                    !empty(array_filter($parentCategoryIds, function($parentId) use ($fieldCategories) { return in_array($parentId, $fieldCategories); }))
                );
                if ((strpos($key, 'digiriskdolibarr_ticket') === false && !in_array($key, ['photo', 'audio'], true)) ||
                    (!empty($fieldCategories) && !$categoryOrParentInList)) {
                    continue; // Goes to the next element if 'digiriskdolibarr_ticket' is not found
                }

                $extraFieldVisible  = $key . '_visible';
                $extraFieldRequired = $key . '_required';

                // Check if the field is visible or required in the other categories
                foreach ($categoriesConfig as $category) {
                    if (isset($category[$extraFieldVisible]) && $category[$extraFieldVisible] === 'on') {
                        $keysWithValueOn[$extraFieldVisible] = true;
                    }
                    if (isset($category[$extraFieldRequired]) && $category[$extraFieldRequired] === 'on') {
                        $keysWithValueOn[$extraFieldRequired] = true;
                    }
                }

                $visibleInherited  = !empty($keysWithValueOn[$extraFieldVisible]);
                $requiredInherited = !empty($keysWithValueOn[$extraFieldRequired]);

                // A field hidden from the public interface can not be required on it
                $isVisible  = $visibleInherited || !empty($ticketCategoryConfig->$extraFieldVisible);
                $isRequired = $isVisible && ($requiredInherited || !empty($ticketCategoryConfig->$extraFieldRequired));

                // An extrafield created from this page has no label key of its own: its name goes in the generic one
                $fieldLabelKey = 'Ticket' . ucfirst($label) . 'Visible';
                $fieldLabel    = $langs->transnoentities($fieldLabelKey);
                $fieldHelp     = $langs->transnoentities($fieldLabelKey . 'Help');
                if ($fieldLabel == $fieldLabelKey) {
                    $fieldLabel = $langs->transnoentities('TicketExtrafieldVisible', $langs->transnoentities($field));
                    $fieldHelp  = $langs->transnoentities('TicketExtrafieldVisibleHelp', $langs->transnoentities($field));
                }

                // What the preview draws for the field: its label and its input on the public interface (#5711)
                $previewLabelKeys = ['photo' => 'FilesLinked', 'audio' => 'TicketPublicVoiceNotes'];
                $previewLabel     = $langs->transnoentities($previewLabelKeys[$key] ?? $field);
                $previewType  = digiriskdolibarr_ticket_preview_field_type($key, (string) ($extraFields->attributes['ticket']['type'][$key] ?? ''));

                // Extra field visible and required
                print '<tr class="oddeven dragable-item" data-name="' . $key . '" data-preview-label="' . dol_escape_htmltag($previewLabel) . '" data-preview-type="' . $previewType . '"><td>';
                print (!empty($fields[$key]['picto']) ? img_picto('', $fields[$key]['picto'], 'class="paddingrightonly"') : getPictoForType($extraFields->attributes['ticket']['type'][$key])) . $form->textwithpicto($fieldLabel, $fieldHelp, 1, 'info') . '</td>';
                print '</td><td class="center">';
                print '<input type="checkbox" id="' . $extraFieldVisible . '" name="' . $extraFieldVisible . '"' . ($isVisible ? ' checked' : '') . ($visibleInherited ? ' disabled' : '') . '>';
                if ($visibleInherited) {
                    print $form->textwithtooltip($langs->transnoentities('Inherited'), $langs->transnoentities('PermissionInheritedFromConfig'));
                }
                print '</td><td class="center">';
                print '<input type="checkbox" id="' . $extraFieldRequired . '" name="' . $extraFieldRequired . '"' . ($isRequired ? ' checked=""' : '') . ($requiredInherited || !$isVisible ? ' disabled' : '') . ($requiredInherited ? ' data-inherited="1"' : '') . '>';
                if ($requiredInherited) {
                    print $form->textwithtooltip($langs->transnoentities('Inherited'), $langs->transnoentities('PermissionInheritedFromConfig'));
                }
                print '</td>';

                // A field added from this page is edited and deleted from it, never one of the module (#5986)
                print '<td class="right nowraponall">';
                if (digiriskdolibarr_ticket_is_editable_extrafield($extraFields, $key)) {
                    $extraFieldUrl = $_SERVER['PHP_SELF'] . '?id=' . $id . '&type=ticket&attrname=' . urlencode($key) . '&token=' . newToken();
                    print '<a class="editfielda paddingright" href="' . dol_sanitizeUrl($extraFieldUrl . '&action=editExtraField') . '">' . img_edit($langs->transnoentities('EditExtraField')) . '</a>';
                    print '<a class="paddingleft" href="' . dol_sanitizeUrl($extraFieldUrl . '&action=deleteExtraField') . '">' . img_delete($langs->transnoentities('DeleteExtraField')) . '</a>';
                }
                print '</td>';
                print '<td class="config-move-line"></td>';
                print '</tr>';
            }

            print '</table>';
        }
    }
}

if (!$extraFieldFormMode) {
    print '<div class="center" bis_skin_checked="1">';
    print '<input type="submit" class="button button-save savebtn-2" name="save" value="' . $langs->trans('Save') . '" disabled>';
    print '</div>';
    print '</form>';
}
print '</div>';

if ($showPreview) {
    $categoryPreview = digiriskdolibarr_ticket_category_preview($object);
    include __DIR__ . '/../../core/tpl/ticket/ticket_category_preview.tpl.php';
}
print '</div>';

// End of page
print dol_get_fiche_end();
llxFooter();
$db->close();
