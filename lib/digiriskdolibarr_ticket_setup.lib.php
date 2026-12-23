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
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    lib/digiriskdolibarr_ticket_setup.lib.php
 * \ingroup digiriskdolibarr
 * \brief   Guided setup of the public ticket interface: one page in place of the tags, their tabs and the module setup
 *
 * Nothing is stored in a new place: the registers stay ticket categories, their settings stay in the
 * ticket_category_config extrafield and the common ones in the constants of Configuration -> Tickets. The former pages
 * and the public interface read what is saved here, and the other way round.
 */

require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/extrafields.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/images.lib.php';

require_once __DIR__ . '/digiriskdolibarr_ticket.lib.php';

/**
 * Colors offered for a register, without the #
 *
 * @return string[] Hexadecimal colors
 */
function digiriskdolibarr_ticket_setup_colors(): array
{
    return ['e96a6a', 'ffa660', 'ffdf77', '5cd264', '2bb5a0', '7594f6', '9b7be0', '8a94a6'];
}

/**
 * Kinds of field that can be added from the guided setup, the usual ones only: the ticket category configuration
 * keeps the whole list of Dolibarr
 *
 * @return array Extrafield type => label
 */
function digiriskdolibarr_ticket_setup_field_types(): array
{
    global $langs;

    return [
        'varchar' => $langs->transnoentities('TicketSetupTypeText'),
        'text'    => $langs->transnoentities('TicketSetupTypeLongText'),
        'select'  => $langs->transnoentities('TicketSetupTypeList'),
        'date'    => $langs->transnoentities('TicketSetupTypeDate'),
        'int'     => $langs->transnoentities('TicketSetupTypeNumber'),
        'boolean' => $langs->transnoentities('TicketSetupTypeCheckbox')
    ];
}

/**
 * Configuration saved on a ticket category
 *
 * @param  Categorie $category Ticket category, fetched
 * @return array               Configuration, empty when the category was never configured
 */
function digiriskdolibarr_ticket_setup_config(Categorie $category): array
{
    $config = json_decode($category->array_options['options_ticket_category_config'] ?? '', true);

    return is_array($config) ? $config : [];
}

/**
 * Save some values of the configuration of a ticket category, the others are kept
 *
 * @param  Categorie $category Ticket category, fetched
 * @param  array     $values   Values to change
 * @return int                 > 0 if saved, <= 0 on error
 */
function digiriskdolibarr_ticket_setup_save_config(Categorie $category, array $values): int
{
    $category->table_element = 'categorie';
    $category->array_options['options_ticket_category_config'] = json_encode(array_merge(digiriskdolibarr_ticket_setup_config($category), $values));

    return $category->updateExtraField('ticket_category_config');
}

/**
 * Address of the pictogram of a ticket category
 *
 * @param  Categorie $category Ticket category, fetched
 * @return string              URL, empty when the category has none
 */
function digiriskdolibarr_ticket_setup_picto_url(Categorie $category): string
{
    $photoDir = digiriskdolibarr_ticket_setup_photo_dir($category);
    $photos   = $category->liste_photos($photoDir['path'], 1);
    if (empty($photos)) {
        return '';
    }

    $file = $photos[0]['photo_vignette'] ?: $photos[0]['photo'];

    // File date in the URL: the browser shows the pictogram just changed, not its cached copy
    return dol_buildpath('/digiriskdolibarr/documents/viewimage.php', 1) . '?modulepart=category&entity=' . $category->entity . '&file=' . urlencode($photoDir['relative'] . $file) . '&t=' . dol_filemtime($photoDir['path'] . $file);
}

/**
 * Directory of the photos of a ticket category, where the public interface reads its pictogram
 *
 * @param  Categorie $category Ticket category, fetched
 * @return array               relative to the documents of the categories, and full path
 */
function digiriskdolibarr_ticket_setup_photo_dir(Categorie $category): array
{
    global $conf;

    $relativeDir = get_exdir($category->id, 2, 0, 0, $category, 'category') . $category->id . '/photos/';

    return ['relative' => $relativeDir, 'path' => $conf->categorie->multidir_output[$category->entity ?: $conf->entity] . '/' . $relativeDir];
}

/**
 * Pictograms shipped with the module, without the two copies of the same image
 *
 * @return string[] File names
 */
function digiriskdolibarr_ticket_setup_pictos(): array
{
    $pictos = [];
    foreach (dol_dir_list(dol_buildpath('/digiriskdolibarr/img/picto_tickets', 0), 'files', 0, '\.png$', '', 'name', SORT_ASC) as $file) {
        $pictos[md5_file($file['fullname'])] = $file['name'];
    }

    return array_values($pictos);
}

/**
 * Take the pictogram of a ticket category away: the public interface shows every photo of the category, so a new
 * pictogram replaces them
 *
 * @param  Categorie $category Ticket category, fetched
 * @param  string    $keepFile File name to keep
 * @return void
 */
function digiriskdolibarr_ticket_setup_remove_picto(Categorie $category, string $keepFile = ''): void
{
    $photoDir = digiriskdolibarr_ticket_setup_photo_dir($category);
    foreach ($category->liste_photos($photoDir['path']) as $photo) {
        if ($photo['photo'] !== $keepFile) {
            $category->delete_photo($photoDir['path'] . $photo['photo']);
        }
    }
}

/**
 * Give a ticket category one of the pictograms shipped with the module
 *
 * @param  Categorie $category  Ticket category, fetched
 * @param  string    $pictoName File name, see digiriskdolibarr_ticket_setup_pictos()
 * @return int                  1 if done, -1 when the pictogram is not one of the module or can not be copied
 */
function digiriskdolibarr_ticket_setup_set_picto(Categorie $category, string $pictoName): int
{
    if (!in_array($pictoName, digiriskdolibarr_ticket_setup_pictos(), true)) {
        return -1;
    }

    $photoDir = digiriskdolibarr_ticket_setup_photo_dir($category);
    dol_mkdir($photoDir['path']);
    // The name on disk goes without accent: one of the shipped files has one
    $fileName = dol_sanitizeFileName(dol_string_unaccent($pictoName));
    if (dol_copy(dol_buildpath('/digiriskdolibarr/img/picto_tickets/' . $pictoName, 0), $photoDir['path'] . $fileName) < 0) {
        return -1;
    }
    $category->addThumbs($photoDir['path'] . $fileName);
    digiriskdolibarr_ticket_setup_remove_picto($category, $fileName);

    return 1;
}

/**
 * Number of tickets filed in a ticket category or in one under it
 *
 * @param  Categorie $category Ticket category, fetched
 * @return int                 Number of tickets, -1 on error
 */
function digiriskdolibarr_ticket_setup_count_tickets(Categorie $category): int
{
    global $db;

    $categoryIds = [(int) $category->id];
    foreach ($category->get_filles() as $childCategory) {
        $categoryIds[] = (int) $childCategory->id;
    }

    $sql   = 'SELECT COUNT(DISTINCT fk_ticket) as nb FROM ' . MAIN_DB_PREFIX . 'categorie_ticket';
    $sql  .= ' WHERE fk_categorie IN (' . $db->sanitize(implode(',', $categoryIds)) . ')';
    $resql = $db->query($sql);
    if (!$resql) {
        return -1;
    }

    return (int) $db->fetch_object($resql)->nb;
}

/**
 * What the guided setup shows for a ticket category: the public interface as the declarant gets it, and the settings
 * of the category
 *
 * @param  int        $categoryId Ticket category picked, the main one when it is not in its tree
 * @return array|null             main, selected, depth (0 for the main category, 1 for a register, 2 for a choice
 *                                under it), register, registers, choices, config, inherited, fields, hiddenFields,
 *                                inheritedMail (see digiriskdolibarr_ticket_category_mail());
 *                                null without main category
 */
function digiriskdolibarr_ticket_setup_load(int $categoryId): ?array
{
    global $db, $langs;

    $mainCategory = new Categorie($db);
    $mainId       = getDolGlobalInt('DIGIRISKDOLIBARR_TICKET_MAIN_CATEGORY');
    if ($mainId <= 0 || $mainCategory->fetch($mainId) <= 0) {
        return null;
    }

    $setup = ['main' => $mainCategory, 'selected' => $mainCategory, 'depth' => 0, 'register' => null, 'registers' => [], 'choices' => []];

    foreach ($mainCategory->get_filles() as $register) {
        $setup['registers'][$register->id] = $register;
    }
    if ($categoryId > 0 && $categoryId != $mainId) {
        $category = new Categorie($db);
        if (isset($setup['registers'][$categoryId])) {
            $setup['register'] = $setup['selected'] = $setup['registers'][$categoryId];
            $setup['depth']    = 1;
        } elseif ($category->fetch($categoryId) > 0 && isset($setup['registers'][$category->fk_parent])) {
            $setup['register'] = $setup['registers'][$category->fk_parent];
            $setup['selected'] = $category;
            $setup['depth']    = 2;
        }
    }
    if ($setup['register']) {
        foreach ($setup['register']->get_filles() as $choice) {
            $setup['choices'][$choice->id] = $choice;
        }
    }

    // What the categories above set: the public interface adds up their fields, and takes the deepest texts
    $path      = array_slice([$mainCategory, $setup['register'], $setup['selected']], 0, $setup['depth']);
    $pathIds   = array_map(static function (Categorie $pathCategory) {
        return (int) $pathCategory->id;
    }, $path);
    $pathIds[] = (int) $setup['selected']->id;
    $inherited = [
        'flags'           => [],
        'order'           => [],
        'validate_text'   => '',
        'success_title'   => digiriskdolibarr_ticket_default_success_title(),
        'success_message' => $langs->transnoentities('YouMustNotifyYourHierarchy')
    ];
    foreach ($path as $pathCategory) {
        foreach (digiriskdolibarr_ticket_setup_config($pathCategory) as $configKey => $configValue) {
            if ($configKey === 'order' && is_array($configValue)) {
                $inherited['order'] = $configValue;
            } elseif (in_array($configKey, ['validate_text', 'success_title', 'success_message']) && !empty($configValue)) {
                $inherited[$configKey] = $configValue;
            } elseif (!empty($configValue) && (in_array($configKey, ['use_signatory', 'show_description']) || preg_match('/_(visible|required)$/', $configKey))) {
                // The highest category that sets it: the page names it and leads to it
                $inherited['flags'][$configKey] = $inherited['flags'][$configKey] ?? (int) $pathCategory->id;
            }
        }
    }
    $setup['config']    = digiriskdolibarr_ticket_setup_config($setup['selected']);
    $setup['inherited'] = $inherited;
    // The mail of the categories above, taken when this one sets nothing and replaced otherwise (#5898)
    $setup['inheritedMail'] = digiriskdolibarr_ticket_category_mail($path);

    $setup += digiriskdolibarr_ticket_setup_fields($setup['config'], $inherited, $pathIds);

    return $setup;
}

/**
 * What the preview shows for a ticket category: the address of the public interface on it, and the page that follows
 * the sending of a declaration
 *
 * @param  array $setup See digiriskdolibarr_ticket_setup_load()
 * @return array        url, successTitle and successMessage, both HTML and empty when no declaration can be sent
 */
function digiriskdolibarr_ticket_setup_preview(array $setup): array
{
    global $conf, $db, $langs;

    require_once DOL_DOCUMENT_ROOT . '/ticket/class/ticket.class.php';

    // The button of a category that opens another site never leads to its form: the page stops at the step before
    $hasLink = $setup['depth'] > 0 && !empty($setup['config']['external_link']);
    $url     = dol_buildpath('/digiriskdolibarr/public/ticket/create_ticket.php', 1) . '?entity=' . $conf->entity;
    if ($setup['depth'] == 2 || ($setup['depth'] == 1 && !$hasLink)) {
        $url .= '&parentCategory=' . $setup['register']->id;
    }
    if ($setup['depth'] == 2 && !$hasLink) {
        $url .= '&subCategory=' . $setup['selected']->id;
    }

    $preview = ['url' => $url, 'successTitle' => '', 'successMessage' => ''];
    if ($hasLink) {
        return $preview;
    }

    // The variables of the texts are read on an example, as no ticket is sent
    $ticket = new Ticket($db);
    $ticket->initAsSpecimen();
    $substitutions = getCommonSubstitutionArray($langs, 0, null, $ticket);
    complete_substitutions_array($substitutions, $langs, $ticket);

    $preview['successTitle']   = digiriskdolibarr_ticket_success_title((string) (($setup['config']['success_title'] ?? '') ?: $setup['inherited']['success_title']), $substitutions, dol_escape_htmltag($ticket->ref));
    $preview['successMessage'] = make_substitutions((string) (($setup['config']['success_message'] ?? '') ?: $setup['inherited']['success_message']), $substitutions, $langs);

    return $preview;
}

/**
 * Name of the category a setting is inherited from, as the page shows it
 *
 * @param  array  $setup    See digiriskdolibarr_ticket_setup_load()
 * @param  int    $sourceId Category that holds the setting: the main one, or the register of the choice picked
 * @return string           Name, not escaped
 */
function digiriskdolibarr_ticket_setup_source_label(array $setup, int $sourceId): string
{
    global $langs;

    return $sourceId == $setup['main']->id ? $langs->transnoentities('TicketSetupAllRegisters') : (string) $setup['register']->label;
}

/**
 * Fields of the public interface for a ticket category, the shown ones in their order and the ones that may be added
 *
 * @param  array $config    Configuration of the category
 * @param  array $inherited What the categories above set, see digiriskdolibarr_ticket_setup_load()
 * @param  int[] $pathIds   The category and the ones above it
 * @return array            fields and hiddenFields, each one a list of key, label, picto, required, lockedVisible,
 *                          lockedRequired, source (category that shows the field when it is one above, or 0), custom
 */
function digiriskdolibarr_ticket_setup_fields(array $config, array $inherited, array $pathIds): array
{
    global $db, $langs;

    $extraFields = new ExtraFields($db);
    $extraFields->fetch_name_optionals_label('ticket');

    // The order the public interface starts from before it applies the one saved (create_ticket.php)
    $labels = [
        'photo'                         => $langs->transnoentities('FilesLinked'),
        'audio'                         => $langs->transnoentities('TicketPublicVoiceNotes'),
        'digiriskdolibarr_ticket_email' => $langs->transnoentities('Email')
    ];
    if (dolibarr_get_const($db, 'DIGIRISKDOLIBARR_TICKET_EXTRAFIELDS', 0)) {
        foreach ($extraFields->attributes['ticket']['label'] ?? [] as $fieldKey => $fieldLabel) {
            if (strpos($fieldKey, 'digiriskdolibarr_ticket') === 0) {
                $labels[$fieldKey] = $langs->transnoentities($fieldLabel);
            }
        }
    } else {
        unset($labels['digiriskdolibarr_ticket_email']);
    }

    $pictos = [
        'photo'                                   => 'fa-camera',
        'audio'                                   => 'fa-microphone',
        'digiriskdolibarr_ticket_email'           => 'fa-envelope',
        'digiriskdolibarr_ticket_service'         => 'fa-network-wired',
        'digiriskdolibarr_ticket_firstname'       => 'fa-user',
        'digiriskdolibarr_ticket_lastname'        => 'fa-user',
        'digiriskdolibarr_ticket_phone'           => 'fa-phone',
        'digiriskdolibarr_ticket_location'        => 'fa-map-marker-alt',
        'digiriskdolibarr_ticket_date'            => 'fa-calendar-alt',
        'digiriskdolibarr_ticket_danger_category' => 'fa-exclamation-triangle'
    ];
    $typePictos = ['select' => 'fa-list-ul', 'date' => 'fa-calendar-alt', 'datetime' => 'fa-calendar-alt', 'int' => 'fa-hashtag', 'boolean' => 'fa-check-square', 'text' => 'fa-align-left'];

    $order = array_flip(array_values(array_filter(!empty($config['order']) ? $config['order'] : $inherited['order'], 'is_string')));
    uksort($labels, static function ($keyA, $keyB) use ($order) {
        return ($order[$keyA] ?? PHP_INT_MAX) <=> ($order[$keyB] ?? PHP_INT_MAX);
    });

    $fields = ['fields' => [], 'hiddenFields' => []];
    foreach ($labels as $fieldKey => $fieldLabel) {
        $fieldCategories = digiriskdolibarr_ticket_extrafield_categories($extraFields->attributes['ticket']['param'][$fieldKey] ?? '');
        if (!empty($fieldCategories) && !array_intersect($pathIds, $fieldCategories)) {
            continue;
        }

        $lockedVisible  = isset($inherited['flags'][$fieldKey . '_visible']);
        $lockedRequired = isset($inherited['flags'][$fieldKey . '_required']);
        $isVisible      = $lockedVisible || !empty($config[$fieldKey . '_visible']);
        $fieldType      = $extraFields->attributes['ticket']['type'][$fieldKey] ?? '';

        $fields[$isVisible ? 'fields' : 'hiddenFields'][] = [
            'key'            => $fieldKey,
            'label'          => $fieldLabel,
            'picto'          => $pictos[$fieldKey] ?? $typePictos[$fieldType] ?? 'fa-pen',
            'required'       => $isVisible && ($lockedRequired || !empty($config[$fieldKey . '_required'])),
            'lockedVisible'  => $lockedVisible,
            'lockedRequired' => $lockedVisible && $lockedRequired,
            'source'         => $inherited['flags'][$fieldKey . '_visible'] ?? 0,
            'custom'         => digiriskdolibarr_ticket_is_editable_extrafield($extraFields, $fieldKey)
        ];
    }

    return $fields;
}

/**
 * Set a field of the public interface for a ticket category
 *
 * @param  array  $setup    See digiriskdolibarr_ticket_setup_load()
 * @param  string $fieldKey Field
 * @param  string $state    hidden, optional or required
 * @return int              > 0 if saved, <= 0 on error
 */
function digiriskdolibarr_ticket_setup_set_field(array $setup, string $fieldKey, string $state): int
{
    $knownKeys = array_column(array_merge($setup['fields'], $setup['hiddenFields']), 'key');
    if (!in_array($fieldKey, $knownKeys, true) || !in_array($state, ['hidden', 'optional', 'required'], true)) {
        return -1;
    }

    return digiriskdolibarr_ticket_setup_save_config($setup['selected'], [
        $fieldKey . '_visible'  => $state == 'hidden' ? '' : 'on',
        $fieldKey . '_required' => $state == 'required' ? 'on' : ''
    ]);
}

/**
 * Add a field to the public interface, shown at once for a ticket category. It may then be shown for the others
 *
 * @param  array  $setup  See digiriskdolibarr_ticket_setup_load()
 * @param  string $label  Label of the field
 * @param  string $type   See digiriskdolibarr_ticket_setup_field_types()
 * @param  string $values Choices of a list, one per line
 * @param  string $error  Filled with the reason of a refusal
 * @return int            > 0 if added, -1 on error
 */
function digiriskdolibarr_ticket_setup_add_field(array $setup, string $label, string $type, string $values, string &$error): int
{
    global $db, $langs;

    $label       = trim($label);
    $fieldKey    = digiriskdolibarr_ticket_extrafield_name($label);
    $extraFields = new ExtraFields($db);
    $extraFields->fetch_name_optionals_label('ticket');

    if ($fieldKey === '') {
        $error = $langs->transnoentities('ErrorFieldRequired', $langs->transnoentities('TicketSetupFieldName'));
        return -1;
    }
    if (!empty($extraFields->attributes['ticket']['type'][$fieldKey]) || in_array($fieldKey, digiriskdolibarr_ticket_native_fields())) {
        $error = $langs->transnoentities('TicketExtrafieldAlreadyExists', $label);
        return -1;
    }
    if (!array_key_exists($type, digiriskdolibarr_ticket_setup_field_types())) {
        $error = $langs->transnoentities('ErrorFieldRequired', $langs->transnoentities('Type'));
        return -1;
    }

    $choices = [];
    if ($type == 'select') {
        $badLine = '';
        $choices = digiriskdolibarr_ticket_extrafield_values_from_text($type, $values, $badLine);
        if (empty($choices)) {
            $error = $langs->transnoentities($badLine !== '' ? 'TicketExtrafieldBadValue' : 'ErrorFieldRequired', $badLine !== '' ? $badLine : $langs->transnoentities('TicketSetupFieldChoices'));
            return -1;
        }
    }

    // The same attributes as a field added from the ticket category configuration, offered on every category
    $result = $extraFields->addExtraField($fieldKey, $label, $type, 1000, digiriskdolibarr_ticket_extrafield_size($type), 'ticket', 0, 0, '', ['options' => $choices], 1, '', '1', '', '', '0', 'digiriskdolibarr@digiriskdolibarr', "isModEnabled('digiriskdolibarr') && isModEnabled('categorie') && isModEnabled('ticket')");
    if ($result <= 0) {
        $error = $langs->transnoentities('TicketExtrafieldSaveFailed', $label, $extraFields->error);
        return -1;
    }

    return digiriskdolibarr_ticket_setup_save_config($setup['selected'], [$fieldKey . '_visible' => 'on', $fieldKey . '_required' => '']);
}

/**
 * Save a setting of a ticket category
 *
 * @param  array  $setup  See digiriskdolibarr_ticket_setup_load()
 * @param  string $option Setting
 * @param  string $error  Filled with the reason of a refusal
 * @return int            > 0 if saved, <= 0 on error
 */
function digiriskdolibarr_ticket_setup_set_option(array $setup, string $option, string &$error): int
{
    global $db, $langs, $user;

    $category = $setup['selected'];

    switch ($option) {
        case 'label':
        case 'color':
        case 'description':
            // The main category is never shown to the declarant: none of these would change anything
            if ($setup['depth'] == 0) {
                return -1;
            }
            $value = $option == 'description' ? GETPOST('value', 'restricthtml') : trim(GETPOST('value', 'alphanohtml'));
            if ($option == 'label' && $value === '') {
                $error = $langs->transnoentities('ErrorFieldRequired', $langs->transnoentities('TicketSetupName'));
                return -1;
            }
            if ($option == 'color') {
                $value = strtolower(ltrim($value, '#'));
                if (!preg_match('/^[0-9a-f]{6}$/', $value)) {
                    return -1;
                }
            }
            $category->$option = $value;
            $result            = $category->update($user);
            $error             = $result > 0 ? '' : ($category->error ?: $langs->transnoentities('TicketSetupNameAlreadyUsed', $value));
            return $result;

        case 'show_description':
        case 'use_signatory':
            return digiriskdolibarr_ticket_setup_save_config($category, [$option => GETPOSTINT('value') ? 'on' : '']);

        case 'validate_text':
        case 'success_message':
            return digiriskdolibarr_ticket_setup_save_config($category, [$option => GETPOST('value', 'restricthtml')]);

        case 'success_title':
            return digiriskdolibarr_ticket_setup_save_config($category, [$option => trim(GETPOST('value', 'alphanohtml'))]);

        case 'external_link':
            $url = trim(GETPOST('value', 'custom', 0, FILTER_SANITIZE_URL));
            if ($url !== '' && !preg_match('/^https?:\/\/.+/i', $url)) {
                $error = $langs->transnoentities('TicketSetupLinkInvalid');
                return -1;
            }
            return digiriskdolibarr_ticket_setup_save_config($category, [$option => $url]);

        case 'external_link_new_tab':
            return digiriskdolibarr_ticket_setup_save_config($category, [$option => GETPOSTINT('value') ? 1 : 0]);

        case 'recipients':
            $recipients = array_filter(array_map('intval', GETPOST('value', 'array')));
            // The mail of a category goes out with a template only (#4595): the one of the category above (#5898), else the
            // first one available, stands for it until another one is picked, and it leaves with the last recipient
            $mailTemplate = (int) ($setup['config']['mail_template'] ?? 0);
            if (empty($recipients)) {
                $mailTemplate = '';
            } elseif ($mailTemplate <= 0 && $setup['inheritedMail']['mail_template'] > 0) {
                $mailTemplate = '';
            } elseif ($mailTemplate <= 0) {
                $mailTemplate = (int) array_key_first(digiriskdolibarr_ticket_setup_mail_templates());
                if ($mailTemplate <= 0) {
                    $error = $langs->transnoentities('NoEmailTemplate');
                    return -1;
                }
            }
            return digiriskdolibarr_ticket_setup_save_config($category, ['recipients' => implode(',', $recipients), 'mail_template' => (string) $mailTemplate]);

        case 'mail_template':
            $mailTemplate = GETPOSTINT('value');
            // The empty entry, only offered when a category above gives the template (#5898)
            $isInherited  = $mailTemplate == 0 && $setup['inheritedMail']['mail_template'] > 0;
            if (!$isInherited && !array_key_exists($mailTemplate, digiriskdolibarr_ticket_setup_mail_templates())) {
                return -1;
            }
            return digiriskdolibarr_ticket_setup_save_config($category, [$option => $isInherited ? '' : (string) $mailTemplate]);
    }

    return -1;
}

/**
 * Save a setting common to every register, one of Configuration -> Tickets
 *
 * @param  string $option Setting
 * @param  string $error  Filled with the reason of a refusal
 * @return int            > 0 if saved, <= 0 on error
 */
function digiriskdolibarr_ticket_setup_set_global_option(string $option, string &$error): int
{
    global $conf, $db, $langs;

    $switches = [
        'public_interface' => 'DIGIRISKDOLIBARR_TICKET_ENABLE_PUBLIC_INTERFACE',
        'send_email'       => 'DIGIRISKDOLIBARR_SEND_EMAIL_ON_TICKET_SUBMIT',
        'declarant_mail'   => 'DIGIRISKDOLIBARR_TICKET_DECLARANT_MAIL',
        'show_logo'        => 'DIGIRISKDOLIBARR_TICKET_SHOW_COMPANY_LOGO'
    ];
    if (isset($switches[$option])) {
        return dolibarr_set_const($db, $switches[$option], GETPOSTINT('value') ? 1 : 0, 'integer', 0, '', $conf->entity);
    }

    switch ($option) {
        case 'parent_label':
        case 'child_label':
            $constName = $option == 'parent_label' ? 'DIGIRISKDOLIBARR_TICKET_PARENT_CATEGORY_LABEL' : 'DIGIRISKDOLIBARR_TICKET_CHILD_CATEGORY_LABEL';
            return dolibarr_set_const($db, $constName, trim(GETPOST('value', 'alphanohtml')), 'chaine', 0, '', $conf->entity);

        case 'emails':
            // The same list as Configuration -> Tickets, saved with ";" whatever separates the addresses typed (#3013)
            $emails        = array_values(array_unique(preg_split('/[;,\s]+/', GETPOST('value', 'alphanohtml'), -1, PREG_SPLIT_NO_EMPTY) ?: []));
            $invalidEmails = array_filter($emails, static function ($email) {
                return !isValidEmail($email);
            });
            if (!empty($invalidEmails)) {
                $langs->load('errors');
                $error = $langs->transnoentities('ErrorBadEMail', implode(', ', $invalidEmails));
                return -1;
            }
            return dolibarr_set_const($db, 'DIGIRISKDOLIBARR_TICKET_SUBMITTED_SEND_MAIL_TO', implode(';', $emails), 'chaine', 0, '', $conf->entity);

        case 'pin':
            $pin = trim(GETPOST('value', 'alphanohtml'));
            if ($pin !== '' && !preg_match('/^[0-9]{4,12}$/', $pin)) {
                $error = $langs->transnoentities('TicketPublicInterfacePinFormat');
                return -1;
            }
            return dolibarr_set_const($db, 'DIGIRISKDOLIBARR_TICKET_PUBLIC_INTERFACE_PIN', $pin, 'chaine', 0, '', $conf->entity);
    }

    return -1;
}

/**
 * Mail templates a register can use, the one of the module Ticket for a new ticket first
 *
 * @return array Template id => label
 */
function digiriskdolibarr_ticket_setup_mail_templates(): array
{
    global $db, $langs, $user;

    require_once DOL_DOCUMENT_ROOT . '/core/class/html.formmail.class.php';

    $langs->loadLangs(['mails', 'ticket']);

    $formMail = new FormMail($db);
    $formMail->fetchAllEMailTemplate('ticket_send', $user, $langs);

    $templates = [];
    foreach ($formMail->lines_model as $template) {
        $label = digiriskdolibarr_mail_template_label((string) $template->label);
        if ($template->label == '(TicketCreationSubject)') {
            $templates = [$template->id => $label] + $templates;
        } else {
            $templates[$template->id] = $label;
        }
    }

    return $templates;
}

/**
 * Users who may be told about the declarations of a register: the employees with an email, as on the ticket category
 * configuration
 *
 * @return array User id => full name
 */
function digiriskdolibarr_ticket_setup_recipients(): array
{
    global $db;

    $userTmp = new User($db);
    $userTmp->fetchAll('ASC', 't.lastname', 0, 0, "(t.statut:=:1) AND (t.employee:=:1) AND (t.email:isnot:NULL) AND (t.email:!=:'')", 'AND', true);

    $recipients = [];
    foreach (is_array($userTmp->users) ? $userTmp->users : [] as $recipient) {
        $recipients[$recipient->id] = dolGetFirstLastname($recipient->firstname, $recipient->lastname);
    }

    return $recipients;
}

/**
 * QR code of an address, drawn by the library Dolibarr prints its PDF with: no call to another site, and it always
 * follows the address configured
 *
 * @param  string $url Address
 * @return string      PNG image as a data URL, empty when it can not be drawn
 */
function digiriskdolibarr_ticket_setup_qrcode(string $url): string
{
    require_once TCPDF_PATH . 'tcpdf_barcodes_2d.php';

    $barcode = new TCPDF2DBarcode($url, 'QRCODE,M');
    $image   = $barcode->getBarcodePngData(8, 8);

    return is_string($image) && $image !== '' ? 'data:image/png;base64,' . base64_encode($image) : '';
}
