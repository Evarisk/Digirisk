<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    view/ticket/ticket_card.php
 * \ingroup digiriskdolibarr
 * \brief   Ticket card with native Dolibarr layout — Issue #4443.
 */

// Force-load CKEditor so the rich-text editor is available for the initial message.
if (!defined('FORCE_CKEDITOR')) {
    define('FORCE_CKEDITOR', 1);
}

// Load Digirisk (and Dolibarr) environment — from custom/digiriskdolibarr/view/ticket/
if (file_exists('../digiriskdolibarr.main.inc.php')) {
    require_once __DIR__ . '/../digiriskdolibarr.main.inc.php';
} elseif (file_exists('../../digiriskdolibarr.main.inc.php')) {
    require_once __DIR__ . '/../../digiriskdolibarr.main.inc.php';
} else {
    die('Include of digiriskdolibarr main fails');
}

require_once DOL_DOCUMENT_ROOT . '/ticket/class/ticket.class.php';
require_once DOL_DOCUMENT_ROOT . '/ticket/class/actions_ticket.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/ticket.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_ticket.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_ticket_card.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_action.lib.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_task.lib.php';
require_once DOL_DOCUMENT_ROOT . '/user/class/user.class.php';
require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/html.formprojet.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/html.formticket.class.php';
require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';
require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';
require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';

global $conf, $db, $hookmanager, $langs, $moduleNameLowerCase, $user;

saturne_load_langs(['ticket', 'companies', 'projects', 'categories', 'interventions', 'mails', 'other']);

$action  = GETPOST('action', 'aZ09');
// The progress of a task is sent under the id of that task, the ticket of the page comes next to it
$id      = $action === 'set_task_progress_ajax' ? GETPOSTINT('ticket_id') : GETPOSTINT('id');
$ref     = GETPOST('ref', 'alpha');
$trackId = GETPOST('track_id', 'alpha');

$now = dol_now();

$object = new Ticket($db);
// The previous / next arrows of the banner (dol_banner_tab) open the card by its ref
if ($id > 0 || !empty($ref) || !empty($trackId)) {
    $object->fetch($id, $ref, $trackId);
    if ($object->id > 0) {
        $object->fetch_optionals();
    }
}

// Every action below works on the ticket of the page, whether it was opened by its id, its ref or its track id
$id = (int) $object->id;

// Security
digiriskdolibarr_ticket_check_access($object);

$permissionToWrite  = $user->hasRight('ticket', 'write') && !$user->socid;
$permissionToReopen = digiriskdolibarr_ticket_can_manage($user) && !$user->socid;
$permissionToDelete = $user->hasRight('ticket', 'delete') && !$user->socid;
// Same right as the actions tab (view/ticket/ticket_actions.php), which saves the actions added from this card
$permissionToAddAction = $permissionToWrite && isModEnabled('project') && $user->hasRight('projet', 'creer');
$url_page_current  = dol_buildpath('/digiriskdolibarr/view/ticket/ticket_card.php', 1);
// Kanban AJAX endpoint (reused for on-the-fly tags & assignee — same server behaviour, incl. kanban event logging).
$kanbanAjaxUrl     = dol_buildpath('/digiriskdolibarr/view/ticket/ticket_action_card.php', 1);
// Traceability (#4885) — constant gating the agenda event written on every edit made from this card.
$ticketLogConst    = 'DIGIRISKDOLIBARR_TICKET_LOG_MODIFICATIONS';

/*
 * Actions
 */

// AJAX: inline (on-the-fly) subject save
if ($action === 'setsubject_ajax' && $permissionToWrite) {
    $newSubject      = GETPOST('subject', 'alphanohtml');
    $object->fetch($id);
    $oldSubject      = $object->subject;
    $object->subject = $newSubject;
    if ($object->update($user) > 0) {
        digiriskdolibarr_ticket_log_field_change($object, $langs->transnoentities('Subject'), $oldSubject, $newSubject, $ticketLogConst);
    }
    header('Content-Type: application/json');
    print json_encode(['success' => 1, 'subject' => $object->subject]);
    exit;
}

// AJAX: inline (on-the-fly) initial message save — returns both renderings (card section + conversation bubble)
if ($action === 'setmessage_ajax' && $permissionToWrite) {
    $object->fetch($id);
    $oldMessage      = (string) $object->message;
    $object->message = GETPOST('message', 'restricthtml');
    $res             = $object->update($user);
    if ($res > 0) {
        digiriskdolibarr_ticket_log_field_change(
            $object,
            $langs->transnoentities('TicketInitialMessage'),
            dol_trunc(dol_string_nohtmltag($oldMessage), 250),
            dol_trunc(dol_string_nohtmltag((string) $object->message), 250),
            $ticketLogConst
        );
    }
    header('Content-Type: application/json');
    print json_encode([
        'success'      => ($res > 0 ? 1 : 0),
        'message_html' => dol_htmlentitiesbr((string) $object->message),
        'bubble_html'  => dolPrintHTML((string) $object->message),
    ]);
    exit;
}

// AJAX: inline (on-the-fly) extrafield save
if ($action === 'setextrafield_ajax' && $permissionToWrite) {
    $field = GETPOST('field', 'alpha');
    $value = GETPOST('value', 'none');
    $object->fetch($id);
    $object->fetch_optionals();

    // A date of a field added from the category configuration (#6008) comes from the native picker, at its hour in the
    // timezone of the user: stored as the date selector of Dolibarr stores it, then sent back as the card prints it
    require_once DOL_DOCUMENT_ROOT . '/core/class/extrafields.class.php';
    $ticketExtraFields = new ExtraFields($db);
    $ticketExtraFields->fetch_name_optionals_label($object->table_element);
    $fieldType   = (string) ($ticketExtraFields->attributes['ticket']['type'][$field] ?? '');
    $isDateField = digiriskdolibarr_ticket_is_custom_extrafield($ticketExtraFields, $field) && in_array($fieldType, ['date', 'datetime'], true);
    if ($isDateField) {
        $value = digiriskdolibarr_ticket_card_date_from_input((string) $value, $fieldType);
        if ($value === false) {
            http_response_code(400);
            header('Content-Type: application/json');
            print json_encode(['success' => false, 'field' => $field]);
            exit;
        }
    }

    $oldValue = $object->array_options['options_' . $field] ?? '';
    $object->array_options['options_' . $field] = $value;
    $res = $object->insertExtraFields();
    if ($res >= 0) {
        [$logLabel, $logOld] = digiriskdolibarr_ticket_extrafield_log_parts($field, $oldValue);
        [, $logNew]          = digiriskdolibarr_ticket_extrafield_log_parts($field, $value);
        digiriskdolibarr_ticket_log_field_change($object, $logLabel, $logOld, $logNew, $ticketLogConst);
    }
    $response = ['success' => ($res >= 0), 'field' => $field, 'value' => $value];
    if ($isDateField && $res >= 0) {
        $response['display'] = $value === '' ? '' : dol_string_nohtmltag(digiriskdolibarr_ticket_card_custom_field_output($ticketExtraFields, $field, $value));
    }
    header('Content-Type: application/json');
    print json_encode($response);
    exit;
}

// AJAX: inline (on-the-fly) assignee save — returns getNomUrl so the display stays a proper user link
if ($action === 'setassignee_ajax' && $permissionToWrite) {
    $newUserId = GETPOSTINT('user_id');
    $object->fetch($id);
    $oldUserId = (int) $object->fk_user_assign;
    $object->fk_user_assign = $newUserId;
    $object->update($user);
    if ($newUserId > 0) {
        $assignee = new User($db);
        $assignee->fetch($newUserId);
        $nomUrl = $assignee->getNomUrl(-1);
    } else {
        $nomUrl = '<span class="opacitymedium">' . $langs->trans('NotAssigned') . '</span>';
    }
    $userLogName = static function (int $userId) use ($db, $langs): string {
        if ($userId <= 0) {
            return '';
        }
        $logUser = new User($db);

        return $logUser->fetch($userId) > 0 ? $logUser->getFullName($langs) : (string) $userId;
    };
    digiriskdolibarr_ticket_log_field_change($object, $langs->transnoentities('AssignedTo'), $userLogName($oldUserId), $userLogName($newUserId), $ticketLogConst);
    header('Content-Type: application/json');
    print json_encode(['success' => 1, 'nomurl' => $nomUrl]);
    exit;
}

// AJAX: inline (on-the-fly) thirdparty save — returns structured data to rebuild the badge
if ($action === 'setthirdparty_ajax' && $permissionToWrite) {
    $newSocId = GETPOSTINT('socid');
    $object->fetch($id);
    $oldSocName = '';
    if ((int) $object->socid > 0) {
        $oldSoc = new Societe($db);
        if ($oldSoc->fetch((int) $object->socid) > 0) {
            $oldSocName = trim($oldSoc->name);
        }
    }
    $object->setCustomer($newSocId);
    $socName    = '';
    $cardUrl    = '';
    $historyUrl = '';
    if ($newSocId > 0) {
        $soc = new Societe($db);
        $soc->fetch($newSocId);
        $socName    = trim($soc->name);
        $cardUrl    = DOL_URL_ROOT . '/societe/card.php?socid=' . $newSocId;
        $historyUrl = DOL_URL_ROOT . '/ticket/list.php?socid=' . $newSocId . '&sortfield=t.datec&sortorder=desc';
    }
    digiriskdolibarr_ticket_log_field_change($object, $langs->transnoentities('ThirdParty'), $oldSocName, $socName, $ticketLogConst);
    header('Content-Type: application/json');
    print json_encode(['success' => 1, 'id' => $newSocId, 'name' => $socName, 'cardurl' => $cardUrl, 'historyurl' => $historyUrl]);
    exit;
}

// AJAX: inline (on-the-fly) project save — returns structured data to rebuild the badge
if ($action === 'setproject_ajax' && $permissionToWrite) {
    $newProjectId = GETPOSTINT('projectid');
    $object->fetch($id);
    $oldProjRef = '';
    if ((int) $object->fk_project > 0) {
        $oldProj = new Project($db);
        if ($oldProj->fetch((int) $object->fk_project) > 0) {
            $oldProjRef = trim($oldProj->ref);
        }
    }
    $object->setProject($newProjectId);
    $projRef   = '';
    $projLabel = '';
    $cardUrl   = '';
    if ($newProjectId > 0) {
        $proj = new Project($db);
        $proj->fetch($newProjectId);
        $projRef   = trim($proj->ref);
        $projLabel = $projRef . ($proj->title ? ' - ' . $proj->title : '');
        $cardUrl   = DOL_URL_ROOT . '/projet/card.php?id=' . $newProjectId;
    }
    digiriskdolibarr_ticket_log_field_change($object, $langs->transnoentities('Project'), $oldProjRef, $projRef, $ticketLogConst);
    header('Content-Type: application/json');
    print json_encode(['success' => 1, 'id' => $newProjectId, 'name' => $projLabel, 'cardurl' => $cardUrl]);
    exit;
}

// AJAX: inline (on-the-fly) progress save
if ($action === 'setprogress_ajax' && $permissionToWrite) {
    $newProgress = GETPOSTINT('progress');
    if ($newProgress < 0) {
        $newProgress = 0;
    }
    if ($newProgress > 100) {
        $newProgress = 100;
    }
    $object->fetch($id);
    $oldProgress      = (int) $object->progress;
    $object->progress = $newProgress;
    $object->update($user);
    digiriskdolibarr_ticket_log_field_change($object, $langs->transnoentities('Progression'), $oldProgress . ' %', $newProgress . ' %', $ticketLogConst);
    header('Content-Type: application/json');
    print json_encode(['success' => 1, 'progress' => (int) $object->progress]);
    exit;
}

// AJAX: inline (on-the-fly) progress save for tasks
if ($action === 'set_task_progress_ajax' && $permissionToWrite) {
    require_once DOL_DOCUMENT_ROOT . '/projet/class/task.class.php';
    $taskObj = new Task($db);
    $taskObj->fetch(GETPOSTINT('id'));
    $newProgress = GETPOSTINT('progress');
    if ($newProgress < 0) {
        $newProgress = 0;
    }
    if ($newProgress > 100) {
        $newProgress = 100;
    }
    $oldProgress       = (int) $taskObj->progress;
    $taskObj->progress = $newProgress;
    $taskObj->update($user);
    // "id" carries the task id here, so the ticket to log against is passed separately.
    $logTicket = new Ticket($db);
    if ($logTicket->fetch(GETPOSTINT('ticket_id')) > 0) {
        digiriskdolibarr_ticket_log_field_change(
            $logTicket,
            $langs->transnoentities('Progression') . ' — ' . $taskObj->ref,
            $oldProgress . ' %',
            $newProgress . ' %',
            $ticketLogConst
        );
    }
    header('Content-Type: application/json');
    print json_encode(['success' => 1, 'progress' => (int) $taskObj->progress]);
    exit;
}

// AJAX: inline (on-the-fly) type, group or severity save
if ($action === 'setproperty_ajax' && $permissionToWrite) {
    // Property => prefix of the labels of its dictionary, name of the property on the card
    $ticketProperties = [
        'type_code'     => ['TicketTypeShort', 'c_ticket_type', 'Type'],
        'category_code' => ['TicketCategoryShort', 'c_ticket_category', 'TicketCategory'],
        'severity_code' => ['TicketSeverityShort', 'c_ticket_severity', 'TicketSeverity'],
    ];
    $property = GETPOST('property', 'aZ09');
    $newCode  = GETPOST('value', 'aZ09');
    header('Content-Type: application/json');
    if (!isset($ticketProperties[$property])) {
        http_response_code(400);
        print json_encode(['success' => 0, 'message' => $langs->trans('ErrorBadParameters')]);
        exit;
    }

    [$labelPrefix, $dictionary, $propertyLabel] = $ticketProperties[$property];
    $codeLabel = static function (string $code) use ($db, $dictionary, $labelPrefix, $langs): string {
        return $code === '' ? '' : (string) $langs->getLabelFromKey($db, $labelPrefix . $code, $dictionary, 'code', 'label', $code);
    };

    $oldCode           = (string) $object->$property;
    $object->$property = $newCode;
    $result            = $object->update($user);
    if ($result > 0) {
        digiriskdolibarr_ticket_log_field_change($object, $langs->transnoentities($propertyLabel), $codeLabel($oldCode), $codeLabel($newCode), $ticketLogConst);
    }
    print json_encode(['success' => ($result > 0 ? 1 : 0), 'message' => (string) $object->error]);
    exit;
}

// AJAX: mail template picked in the composer, its variables replaced: it fills the subject, the text and the copy
if ($action === 'load_mail_model_ajax' && $permissionToWrite) {
    $mailTemplate = digiriskdolibarr_ticket_mail_template($object, GETPOSTINT('model_id'));
    header('Content-Type: application/json');
    print json_encode($mailTemplate !== null ? ['success' => 1] + $mailTemplate : ['success' => 0, 'message' => $langs->trans('ErrorRecordNotFound')]);
    exit;
}

// AJAX: post a conversation message, an internal note or a public answer sent by mail to the recipients
if ($action === 'post_message_ajax' && $permissionToWrite) {
    header('Content-Type: application/json');

    $body    = trim(GETPOST('body', 'restricthtml'));
    $subject = trim(GETPOST('subject', 'alphanohtml'));
    $private = GETPOSTINT('private');
    if ($body === '') {
        print json_encode(['success' => 0, 'message' => $langs->trans('ErrorFieldRequired', $langs->transnoentities('Message'))]);
        exit;
    }

    // An address mistyped stops the message: it was dropped, and the mail left without it
    $mailRecipients = ['to' => [], 'cc' => []];
    foreach (array_keys($mailRecipients) as $recipientField) {
        foreach ($private ? [] : (GETPOST($recipientField, 'array') ?: []) as $recipient) {
            $recipientAddress = digiriskdolibarr_ticket_mail_address((string) $recipient);
            if ($recipientAddress === '') {
                $langs->load('errors');
                print json_encode(['success' => 0, 'message' => $langs->trans('ErrorBadEMail', dol_escape_htmltag((string) $recipient))]);
                exit;
            }
            $mailRecipients[$recipientField][] = $recipientAddress;
        }
        $mailRecipients[$recipientField] = array_values(array_unique($mailRecipients[$recipientField]));
    }
    // A copy alone is a mail without recipient
    if (empty($mailRecipients['to']) && !empty($mailRecipients['cc'])) {
        $mailRecipients = ['to' => $mailRecipients['cc'], 'cc' => []];
    }

    $willMail = !empty($mailRecipients['to']) && !getDolGlobalString('TICKET_DISABLE_ALL_MAILS');
    // Files of the ticket picked in the composer (#4650): attached to the mail, or sent as download links. The
    // links go in the message itself, so the thread keeps them.
    $linkedFiles      = $willMail ? digiriskdolibarr_ticket_linked_files($object, GETPOST('linked_files', 'array') ?: []) : [];
    $linkedFilesLinks = !empty($linkedFiles) && GETPOSTINT('linked_files_as_links');
    if ($linkedFilesLinks) {
        $body .= digiriskdolibarr_ticket_files_share_block($linkedFiles, digiriskdolibarr_ticket_files_share_links($object, $linkedFiles));
    }

    // On a ticket of its own: the core records the subject and the message of the ticket it is given
    $messageTicket = new Ticket($db);
    $messageTicket->fetch($object->id);
    $messageTicket->subject = $subject ?: (string) $object->subject;
    $messageTicket->message = $body;
    $messageTicket->private = $private;

    $newMsgId = (int) $messageTicket->createTicketMessage($user, 0, [], [], [], $willMail);
    if ($newMsgId <= 0) {
        print json_encode(['success' => 0, 'message' => $messageTicket->error ?: $langs->trans('Error')]);
        exit;
    }

    $uploads     = digiriskdolibarr_ticket_attach_uploads($object, $newMsgId);
    $notice      = $langs->transnoentities('MessagePosted');
    $noticeType  = 'mesgs';
    $isMailSent  = false;
    if ($willMail) {
        // Files of the ticket attached to the mail (#4650): they already live in the ticket directory, they only
        // travel with the mail. One uploaded under the same name has just replaced it: already in the list.
        $mailFiles       = $uploads;
        $linkedFileNames = [];
        foreach ($linkedFilesLinks ? [] : $linkedFiles as $ticketFile) {
            if (!in_array($ticketFile['name'], $mailFiles['names'], true)) {
                $mailFiles['paths'][] = $ticketFile['fullname'];
                $mailFiles['mimes'][] = dol_mimetype($ticketFile['name']);
                $mailFiles['names'][] = $ticketFile['name'];
                $linkedFileNames[]    = $ticketFile['name'];
            }
        }

        $mailResult = digiriskdolibarr_ticket_send_message($object, $newMsgId, [
            'subject'     => $subject,
            'body'        => $body,
            'to'          => $mailRecipients['to'],
            'cc'          => $mailRecipients['cc'],
            'files'       => $mailFiles['paths'],
            'mimes'       => $mailFiles['mimes'],
            'names'       => $mailFiles['names'],
            'hasTemplate' => GETPOSTINT('model_id') > 0,
        ]);
        $isMailSent = $mailResult['sent'] > 0;
        // The files of the ticket are not attached to the message itself: the thread keeps their names in an event.
        if ($isMailSent && !empty($linkedFileNames)) {
            digiriskdolibarr_ticket_log_event($object, $langs->transnoentities('TicketFilesSentByMail', implode(', ', $linkedFileNames)), implode("\n", $linkedFileNames), $ticketLogConst);
        }
        if ($isMailSent) {
            $notice .= ' — ' . $langs->transnoentities('MailSentToNRecipients', (string) $mailResult['sent']);
        }
        if (!$isMailSent || !empty($mailResult['errors'])) {
            $notice    .= ' — ' . $langs->transnoentities('MailNotSent') . (empty($mailResult['errors']) ? '' : ' : ' . implode(' ', $mailResult['errors']));
            $noticeType = 'errors';
        }
    } elseif (!empty($mailRecipients['to'])) {
        $notice    .= ' — ' . $langs->transnoentities('TicketMailsDisabled');
        $noticeType = 'warnings';
    } elseif (!$private) {
        $notice    .= ' — ' . $langs->transnoentities('NoRecipientFound');
        $noticeType = 'warnings';
    }

    // Notify mentioned agents (@mentions on internal notes) + record them on the message.
    $mentionNames = [];
    if ($private) {
        require_once DOL_DOCUMENT_ROOT . '/core/class/CMailFile.class.php';
        $ticketUrlAbs = dol_buildpath('/digiriskdolibarr/view/ticket/ticket_card.php', 2) . '?id=' . (int) $object->id;
        $mentionFrom  = getDolGlobalString('TICKET_NOTIFICATION_EMAIL_FROM', getDolGlobalString('MAIN_MAIL_EMAIL_FROM'));
        foreach (GETPOST('mentions', 'array') ?: [] as $mentionUid) {
            $mentionUser = new User($db);
            if ((int) $mentionUid <= 0 || $mentionUser->fetch((int) $mentionUid) <= 0) {
                continue;
            }
            $mentionNames[] = $mentionUser->getFullName($langs) ?: $mentionUser->login;
            if ((int) $mentionUid !== (int) $user->id && !empty($mentionUser->email) && !getDolGlobalString('TICKET_DISABLE_ALL_MAILS')) {
                $mentionSubject = $langs->transnoentities('YouWereMentionedOnTicket', $object->ref);
                $mentionBody    = $langs->trans('YouWereMentionedOnTicketBody', $user->getFullName($langs), $object->ref) . '<br><br>' . $body . '<br><br><a href="' . $ticketUrlAbs . '">' . dol_escape_htmltag($object->ref) . '</a>';
                $mentionMail    = new CMailFile($mentionSubject, $mentionUser->email, $mentionFrom, $mentionBody, $uploads['paths'], $uploads['mimes'], $uploads['names'], '', '', 0, 1);
                if (!$mentionMail->sendfile()) {
                    $notice    .= ' — ' . $langs->transnoentities('ErrorFailedToSendMail', $mentionFrom, $mentionUser->email);
                    $noticeType = 'errors';
                }
            }
        }
        // Record the mentioned names on the private note (email_to is free for notes).
        if (!empty($mentionNames)) {
            $db->query('UPDATE ' . MAIN_DB_PREFIX . "actioncomm SET email_to = '" . $db->escape(dol_substr(implode(', ', $mentionNames), 0, 255)) . "' WHERE id = " . $newMsgId);
        }
    }

    // The answer moves the ticket on: the page is read again, its status, its dates and its buttons have changed
    $oldStatus = $object->getLibStatut(1);
    if (!$private && digiriskdolibarr_ticket_set_answered($object, $user)) {
        $object->fetch($object->id);
        digiriskdolibarr_ticket_log_field_change($object, $langs->transnoentities('Status'), $oldStatus, $object->getLibStatut(1), $ticketLogConst);
        setEventMessages($notice, [], $noticeType);
        print json_encode(['success' => 1, 'reload' => 1]);
        exit;
    }

    // Build the V2 bubble via the shared lib helper so it matches the initial render.
    $bubbleItem            = new stdClass();
    $bubbleItem->id        = $newMsgId;
    $bubbleItem->type      = $private ? 'internal' : 'public';
    $bubbleItem->mine      = true;
    $bubbleItem->author    = $user->getFullName($langs) ?: $user->login;
    $bubbleItem->av_uid    = $user->id;
    $bubbleItem->av_first  = $user->firstname;
    $bubbleItem->av_last   = $user->lastname;
    $bubbleItem->av_login  = $user->login;
    $bubbleItem->av_photo  = $user->photo;
    $bubbleItem->ts        = (int) dol_now();
    $bubbleItem->subject   = $subject;
    $bubbleItem->body_html = dolPrintHTML($body);
    $bubbleItem->sent_mail = $isMailSent;
    $bubbleItem->to        = $isMailSent ? $mailRecipients['to'] : [];
    $bubbleItem->cc        = $isMailSent ? $mailRecipients['cc'] : [];
    $bubbleItem->mentions  = $mentionNames;
    $bubbleItem->files     = digiriskdolibarr_ticket_message_files($object, [$newMsgId])[$newMsgId] ?? [];
    print json_encode([
        'success'    => 1,
        'message'    => $notice,
        'type'       => $noticeType,
        'message_id' => $newMsgId,
        'bubble'     => digiriskdolibarr_ticket_conversation_bubble($langs, $conf, $bubbleItem, (int) dol_now()),
    ]);
    exit;
}

// AJAX: edit own conversation message (author-only)
if ($action === 'edit_message_ajax' && $permissionToWrite) {
    $msgId   = GETPOSTINT('message_id');
    $newBody = trim(GETPOST('body', 'restricthtml'));
    require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';
    $ac = new ActionComm($db);
    $ac->fetch($msgId);
    header('Content-Type: application/json');
    if ($ac->id > 0 && (int) $ac->userownerid === (int) $user->id && strpos((string) $ac->code, 'TICKET_MSG') === 0 && $newBody !== '') {
        $oldBody          = (string) $ac->note_private;
        $ac->note_private = $newBody;
        $ac->note         = $newBody;
        if ($ac->update($user) > 0) {
            // The message before and after, as for the initial message of the ticket - issue #5999
            digiriskdolibarr_ticket_log_field_change(
                $object,
                $langs->transnoentities('TicketMessageEdited'),
                dol_trunc(dol_string_nohtmltag($oldBody), 250),
                dol_trunc(dol_string_nohtmltag($newBody), 250),
                $ticketLogConst
            );
            print json_encode(['success' => 1, 'body_html' => dolPrintHTML($newBody)]);
            exit;
        }
    }
    print json_encode(['success' => 0, 'message' => $langs->trans('NotAllowed')]);
    exit;
}

// AJAX: delete own conversation message (author-only)
if ($action === 'delete_message_ajax' && $permissionToWrite) {
    $msgId = GETPOSTINT('message_id');
    require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';
    $ac = new ActionComm($db);
    $ac->fetch($msgId);
    header('Content-Type: application/json');
    if ($ac->id > 0 && (int) $ac->userownerid === (int) $user->id && strpos((string) $ac->code, 'TICKET_MSG') === 0) {
        $deletedBody = dol_trunc(dol_string_nohtmltag((string) $ac->note_private), 500);
        if ($ac->delete($user) > 0) {
            digiriskdolibarr_ticket_log_event($object, $langs->transnoentities('TicketMessageDeleted'), $deletedBody, $ticketLogConst);
            print json_encode(['success' => 1]);
            exit;
        }
    }
    print json_encode(['success' => 0, 'message' => $langs->trans('NotAllowed')]);
    exit;
}

// Action: set initial message
if ($action === 'setmessage' && $permissionToWrite) {
    if (GETPOST('cancel', 'alpha')) {
        header('Location: ' . $url_page_current . '?id=' . $id);
        exit;
    } else {
        $object->fetch($id);
        $oldMessage      = (string) $object->message;
        $object->message = GETPOST('message', 'restricthtml');
        $object->update($user);
        digiriskdolibarr_ticket_log_field_change(
            $object,
            $langs->transnoentities('TicketInitialMessage'),
            dol_trunc(dol_string_nohtmltag($oldMessage), 250),
            dol_trunc(dol_string_nohtmltag((string) $object->message), 250),
            $ticketLogConst
        );
        header('Location: ' . $url_page_current . '?id=' . $object->id);
        exit;
    }
}

// Action: mark ticket as read
if ($action === 'set_read' && $permissionToWrite) {
    $object->fetch(0, '', GETPOST('track_id', 'alpha'));
    if ($object->markAsRead($user) > 0) {
        setEventMessages($langs->trans('TicketMarkedAsRead'), null, 'mesgs');
    } else {
        setEventMessages($object->error, $object->errors, 'errors');
    }
    header('Location: ' . $url_page_current . '?track_id=' . urlencode($object->track_id));
    exit;
}

// Action: change ticket status (native status navbar buttons)
if ($action === 'confirm_set_status' && $permissionToWrite && !GETPOST('cancel')) {
    $newStatus = GETPOSTINT('new_status');
    $oldStatus = $object->getLibStatut(1);
    if ($object->setStatut($newStatus, null, '', 'TICKET_MODIFY')) {
        digiriskdolibarr_ticket_sync_read_date($object, $newStatus);
        $object->fetch($object->id);
        digiriskdolibarr_ticket_log_field_change($object, $langs->transnoentities('Status'), $oldStatus, $object->getLibStatut(1), $ticketLogConst);
        header('Location: ' . $url_page_current . '?track_id=' . urlencode($object->track_id));
        exit;
    }
    setEventMessages($object->error, $object->errors, 'errors');
}

// Action: close the ticket as the native ticket card does it (#5788): closing date, progress 100, TICKET_CLOSE trigger with
// its notifications, the third party told as chosen in the confirmation. The status buttons leave this status out, as it
// needs Ticket::close(). Abandoning it (#6173) is the same closing, under the status "Canceled"
if (in_array($action, ['confirm_close', 'confirm_abandon'], true) && GETPOST('confirm', 'alpha') === 'yes' && $permissionToWrite && $object->id > 0 && $object->status < Ticket::STATUS_CLOSED) {
    if (GETPOSTISSET('contactid')) {
        $object->context['contact_id'] = GETPOSTINT('contactid');
    }
    $oldStatus = $object->getLibStatut(1);
    if ($object->close($user, $action === 'confirm_abandon' ? 1 : 0) > 0) {
        $object->fetch($object->id);
        digiriskdolibarr_ticket_log_field_change($object, $langs->transnoentities('Status'), $oldStatus, $object->getLibStatut(1), $ticketLogConst);
        setEventMessages($langs->trans('TicketMarkedAsClosed'), []);
        header('Location: ' . $url_page_current . '?track_id=' . urlencode($object->track_id));
        exit;
    }
    setEventMessages($object->error, $object->errors, 'errors');
}

// Action: reopen a closed or abandoned ticket (#6173), as the native ticket card does: assigned again when it has an
// assignee, not read otherwise
if ($action === 'confirm_reopen' && GETPOST('confirm', 'alpha') === 'yes' && $permissionToReopen && $object->id > 0 && $object->status >= Ticket::STATUS_CLOSED) {
    $oldStatus = $object->getLibStatut(1);
    if ($object->setStatut((int) $object->fk_user_assign > 0 ? Ticket::STATUS_ASSIGNED : Ticket::STATUS_NOT_READ, null, '', 'TICKET_MODIFY') > 0) {
        $object->fetch($object->id);
        digiriskdolibarr_ticket_log_field_change($object, $langs->transnoentities('Status'), $oldStatus, $object->getLibStatut(1), $ticketLogConst);
        header('Location: ' . $url_page_current . '?id=' . $id);
        exit;
    }
    setEventMessages($object->error, $object->errors, 'errors');
}

// Action: clone the ticket (#6173), the card of the copy opens
if ($action === 'confirm_clone' && GETPOST('confirm', 'alpha') === 'yes' && $permissionToWrite && $object->id > 0) {
    $cloneId = $object->createFromClone($user, $id);
    if ($cloneId > 0) {
        header('Location: ' . $url_page_current . '?id=' . $cloneId);
        exit;
    }
    setEventMessages($object->error, $object->errors, 'errors');
}

// Action: delete the ticket (#6173), back to the action plan of the tickets
if ($action === 'confirm_delete_ticket' && GETPOST('confirm', 'alpha') === 'yes' && $permissionToDelete && $object->id > 0) {
    if ($object->delete($user) > 0) {
        setEventMessages($langs->trans('TicketDeletedSuccess'), []);
        header('Location: ' . $kanbanAjaxUrl);
        exit;
    }
    setEventMessages($object->error, $object->errors, 'errors');
}

// Objects linked to the ticket (#6173): "Link to" and the removal of a link
$permissiondellink = $permissionToWrite ? 1 : 0;
include DOL_DOCUMENT_ROOT . '/core/actions_dellink.inc.php';

// Ticket attached-files boxes, as on the native ticket card: the native one (files of the ticket) and the Digirisk one (TicketDocument, #5593).
$permissiontoadd     = $permissionToWrite ? 1 : 0;
$permissiontodelete  = $permissionToWrite ? 1 : 0;
$ticketFile          = (string) GETPOST('file', 'alpha');
// The Digirisk box only lists ticketdocument/<ref> and its models carry the ticketdocument template directory
$digiriskDocumentDir = 'ticketdocument/' . dol_sanitizeFileName($object->ref);
$isDigiriskDocument  = $object->id > 0 && (($action == 'builddoc' && preg_match('/\bticketdocument\b/', GETPOST('model')))
    || (in_array($action, ['remove_file', 'pdfGeneration'], true) && strpos($ticketFile, $digiriskDocumentDir . '/') === 0));
$upload_dir          = $isDigiriskDocument ? $conf->digiriskdolibarr->multidir_output[$object->entity ?? 1] : $conf->ticket->dir_output;

// Traceability (#4885) — both deletions redirect and exit once done, so the event is written before.
require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
if ($object->id > 0 && $permissionToWrite && $action == 'remove_file' && $ticketFile !== '' && dol_is_file($upload_dir . '/' . $ticketFile)) {
    digiriskdolibarr_ticket_log_event($object, $langs->transnoentities('TicketFileDeleted'), basename($ticketFile), $ticketLogConst);
}

if ($isDigiriskDocument) {
    if ($action == 'pdfGeneration' && $permissionToWrite) {
        $error = 0;
        require dol_buildpath('/saturne/core/tpl/documents/saturne_manual_pdf_generation_action.tpl.php');

        $pdfName = dol_sanitizeFileName(pathinfo($ticketFile, PATHINFO_FILENAME) . '.pdf');
        if (empty($error) && dol_is_file($upload_dir . '/' . dirname($ticketFile) . '/' . $pdfName)) {
            digiriskdolibarr_ticket_log_event($object, $langs->transnoentities('TicketDocumentGenerated'), $pdfName, $ticketLogConst);
        }
        header('Location: ' . $url_page_current . '?track_id=' . urlencode($object->track_id));
        exit;
    }

    require_once __DIR__ . '/../../class/digiriskdolibarrdocuments/ticketdocument.class.php';

    $document = new TicketDocument($db);
    // The ticket belongs to the Dolibarr core and carries no module : without this,
    // documents_action.tpl.php builds its download link on an empty modulepart
    $object->module = $moduleNameLowerCase;
    // Redirected below, once the generation is traced
    $shouldRedirect = false;
    require dol_buildpath('/saturne/core/tpl/documents/documents_action.tpl.php');

    // documents_action.tpl.php empties $action when the generation fails
    if ($action == 'builddoc' && $permissionToWrite) {
        digiriskdolibarr_ticket_log_event($object, $langs->transnoentities('TicketDocumentGenerated'), basename((string) $document->last_main_doc), $ticketLogConst);
        header('Location: ' . $url_page_current . '?track_id=' . urlencode($object->track_id));
        exit;
    }
} else {
    include DOL_DOCUMENT_ROOT . '/core/actions_builddoc.inc.php';

    // actions_builddoc.inc.php empties $action when the generation fails, but not when no model is picked
    if ($object->id > 0 && $action == 'builddoc' && $permissionToWrite && !is_numeric(GETPOST('model', 'alpha'))) {
        digiriskdolibarr_ticket_log_event($object, $langs->transnoentities('TicketDocumentGenerated'), (string) $object->model_pdf, $ticketLogConst);
    }
}

/*
 * View
 */

// Load thirdparty if linked
if ($object->socid > 0) {
    $object->fetch_thirdparty();
}

$form     = new Form($db);
$userstat = new User($db);

$title   = $langs->trans('Ticket') . ' ' . $object->ref;
$helpUrl = 'FR:Module_Digirisk';
saturne_header(0, '', $title, $helpUrl);

$ticketTabName = 'tabTicket';
require __DIR__ . '/../../core/tpl/ticket/ticket_card_banner.tpl.php';

// Confirmation of the closing, as on the native ticket card: whom of the third party to tell
if ($action === 'close' && $permissionToWrite && $object->status < Ticket::STATUS_CLOSED) {
    $contactsSelect = [
        '-2' => $langs->trans('TicketNotifyAllTiersAtClose'),
        '-3' => $langs->trans('TicketNotNotifyTiersAtClose'),
    ];
    foreach ($object->getInfosTicketExternalContact(1) as $thirdpartyContact) {
        $contactsSelect[$thirdpartyContact['id']] = trim($thirdpartyContact['civility'] . ' ' . $thirdpartyContact['lastname'] . ' ' . $thirdpartyContact['firstname']);
    }
    $formQuestion = [
        [
            'name'    => 'contactid',
            'type'    => 'select',
            'label'   => $langs->trans('NotifyThirdpartyOnTicketClosing'),
            'values'  => $contactsSelect,
            'default' => getDolGlobalString('TICKET_NOTIFY_AT_CLOSING') ? '-2' : '-3',
        ],
    ];
    print $form->formconfirm($url_page_current . '?track_id=' . urlencode($object->track_id), $langs->trans('CloseATicket'), $langs->trans('ConfirmCloseAticket'), 'confirm_close', $formQuestion, '', 1);
}

// Confirmations of the other buttons of the native ticket card (#6173)
$ticketConfirms = [
    'abandon' => [$permissionToWrite && $object->status < Ticket::STATUS_CLOSED, 'AbandonTicket', $langs->trans('ConfirmAbandonTicket'), 'confirm_abandon'],
    'reopen'  => [$permissionToReopen && $object->status >= Ticket::STATUS_CLOSED, 'ReOpen', $langs->trans('ConfirmReOpenTicket'), 'confirm_reopen'],
    'clone'   => [$permissionToWrite, 'ToClone', $langs->trans('ConfirmCloneAsk', $object->ref), 'confirm_clone'],
    'delete'  => [$permissionToDelete, 'Delete', $langs->trans('ConfirmDeleteTicket'), 'confirm_delete_ticket'],
];
if (!empty($ticketConfirms[$action][0])) {
    [, $confirmTitle, $confirmQuestion, $confirmAction] = $ticketConfirms[$action];
    print $form->formconfirm($url_page_current . '?id=' . $id, $langs->trans($confirmTitle), $confirmQuestion, $confirmAction, '', '', 1);
}

print '<div class="fichecenter">';

/*
 * Left column
 */
print '<div class="fichehalfleft" style="overflow: hidden; min-width: 0;">';
print '<div class="underbanner clearboth"></div>';

// ---- Titre du message (label + subject on the same line, inline on-the-fly edit) ----
$subjectRaw = (string) ($object->subject ?? '');
print '<table class="border centpercent tableforfield"><tbody>';
print '<tr class="liste_titre trforfield"><td colspan="2"><div class="dtc-head">';
print '<span class="dtc-head-label"><i class="fas fa-heading dtc-field-picto"></i>' . $langs->trans('Subject') . '</span>';
print '<span class="dtc-subject" data-value="' . dol_escape_htmltag($subjectRaw) . '">';
if ($subjectRaw !== '') {
    print '<span class="dtc-subject-value dtc-tabfield" tabindex="0">' . dolPrintLabel($subjectRaw) . '</span>';
} else {
    print '<span class="dtc-subject-value dtc-tabfield opacitymedium" tabindex="0">' . $langs->trans('NoSubject') . '</span>';
}
print '</span>';
print '</div></td></tr>';
print '</tbody></table>';

// ---- Message initial (editable rich text) ----
print '<form method="POST" action="' . dol_escape_htmltag($url_page_current . '?id=' . $object->id) . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="setmessage">';
print '<input type="hidden" name="id" value="' . (int) $object->id . '">';
print '<table class="border centpercent tableforfield"><tbody>';
$editMessageUrl = $url_page_current . '?id=' . $object->id . '&action=editmessage&token=' . newToken();
print '<tr class="liste_titre trforfield"><td colspan="2"><div class="dtc-head">';
print '<i class="fas fa-comment-alt dtc-field-picto"></i>' . $langs->trans('TicketInitialMessage');
if ($permissionToWrite && $action !== 'editmessage') {
    // Edited on the spot by js/modules/ticket.js; the link only serves without JS.
    print '<a class="dtc-head-edit editfielda dtc-message-edit" href="' . dol_escape_htmltag($editMessageUrl) . '" title="' . dol_escape_htmltag($langs->trans('Modify')) . '">' . img_edit($langs->trans('Modify'), 0) . '</a>';
}
print '</div></td></tr>';
print '<tr><td colspan="2">';
if ($action === 'editmessage' && $permissionToWrite) {
    require_once DOL_DOCUMENT_ROOT . '/core/class/doleditor.class.php';
    $doleditor = new DolEditor('message', $object->message, '', 120, 'dolibarr_details', 'In', false, true, getDolGlobalString('FCKEDITOR_ENABLE_TICKET'), ROWS_9, '95%');
    $doleditor->Create();
    print '<br>';
    print '<input type="submit" class="button button-edit smallpaddingimp" value="' . $langs->trans('Modify') . '"> ';
    print '<input type="submit" class="button button-cancel smallpaddingimp" name="cancel" value="' . $langs->trans('Cancel') . '">';
} else {
    $msgClass = '';
    if ($permissionToWrite) {
        $msgClass = ' class="dtc-message-value edit-message-on-click"'
            . ' data-raw="' . dol_escape_htmltag(dol_htmlentitiesbr((string) $object->message), 0, 1) . '"'
            . ' data-url="' . dol_escape_htmltag($url_page_current . '?id=' . $object->id) . '"'
            . ' data-empty="' . dol_escape_htmltag('<span class="opacitymedium">' . $langs->trans('None') . '</span>') . '"'
            . ' data-lang-save="' . dol_escape_htmltag($langs->transnoentities('Save')) . '"'
            . ' data-lang-cancel="' . dol_escape_htmltag($langs->transnoentities('Cancel')) . '"';
    }
    print '<div' . $msgClass . '>';
    print !empty($object->message) ? dol_htmlentitiesbr($object->message) : '<span class="opacitymedium">' . $langs->trans('None') . '</span>';
    print '</div>';
}
print '</td></tr>';
print '</tbody></table>';
print '</form>';

// ---- Informations registres (Digirisk ticket extrafields) ----
$extra = [];
foreach (($object->array_options ?? []) as $rawKey => $val) {
    $cleanKey = (strpos($rawKey, 'options_') === 0) ? substr($rawKey, strlen('options_')) : $rawKey;
    $extra[$cleanKey] = $val;
}

$regLastname  = (string) ($extra['digiriskdolibarr_ticket_lastname'] ?? '');
$regFirstname = (string) ($extra['digiriskdolibarr_ticket_firstname'] ?? '');
$regPhone     = (string) ($extra['digiriskdolibarr_ticket_phone'] ?? '');
$regLocation  = (string) ($extra['digiriskdolibarr_ticket_location'] ?? '');
$regGps       = (string) ($extra['digiriskdolibarr_location_gps'] ?? '');
$regDateRaw   = $extra['digiriskdolibarr_ticket_date'] ?? null;
$regDate      = !empty($regDateRaw) ? dol_print_date((int) $regDateRaw, 'day', 'tzuserrel') : '';
$regCondition = (string) ($extra['digiriskdolibarr_condition_message'] ?? '');

// GP/UT — linked DigiriskElement (chkbxlst stores comma-separated ids; keep the first).
$regServiceRaw  = $extra['digiriskdolibarr_ticket_service'] ?? '';
$firstServiceId = (int) (is_string($regServiceRaw) ? strtok($regServiceRaw, ',') : $regServiceRaw);
$regService     = '';
dol_include_once('/digiriskdolibarr/class/digiriskelement.class.php');
if ($firstServiceId > 0) {
    $digiriskElement = new DigiriskElement($db);
    if ($digiriskElement->fetch($firstServiceId) > 0) {
        $regService = $digiriskElement->getNomUrl(1, '', 0, '', -1, 1);
    }
}

// Helper to render an inline editable field.
// tabindex="0" (never a positive value, which would hijack the tab order of the whole page):
// the fields are chained in DOM order by the "dtc-tabfield" class, see js/modules/ticket.js.
$renderInlineEditable = static function (string $field, string $type, string $val, string $placeholder, string $rawVal = '', array $options = []) use ($langs, $permissionToWrite, $url_page_current, $object): string {
    if (!$permissionToWrite) {
        return $val === '' ? '<span class="opacitymedium">' . dol_escape_htmltag($placeholder) . '</span>' : $val;
    }
    $isEmpty = ($val === '');
    $displayVal = $isEmpty ? dol_escape_htmltag($placeholder) : $val;
    $rawValAttr = ' data-raw="' . dol_escape_htmltag($rawVal === '' && $type !== 'select' ? $val : $rawVal) . '"';
    $optionsAttr = !empty($options) ? ' data-options="' . dol_escape_htmltag(json_encode($options)) . '"' : '';
    $classes = 'dtc-extrafield-value dtc-inline-editable dtc-tabfield' . ($isEmpty ? ' is-empty' : '');

    return '<span class="' . $classes . '" tabindex="0" title="' . dol_escape_htmltag($langs->trans('Modify')) . '" data-placeholder="' . dol_escape_htmltag($placeholder) . '" data-field="' . dol_escape_htmltag($field) . '" data-type="' . dol_escape_htmltag($type) . '" data-ticket-id="' . (int) $object->id . '" data-url="' . dol_escape_htmltag($url_page_current) . '"' . $rawValAttr . $optionsAttr . '>' . $displayVal . '</span>';
};

// Field pictos (#4885) — one meaningful icon per field instead of the module logo repeated on every row.
$fieldPicto = static function (string $icon): string {
    return '<i class="fas fa-' . $icon . ' dtc-field-picto"></i>';
};

// Fetch all GP/UT options for select
$serviceOptions = ['' => '']; // Empty option
dol_include_once('/digiriskdolibarr/class/digiriskelement.class.php');
$digiriskElementTmp = new DigiriskElement($db);
$elementList = $digiriskElementTmp->fetchDigiriskElementFlat(0);
if (is_array($elementList)) {
    foreach ($elementList as $el) {
        $obj = $el['object'] ?? null;
        if ($obj && isset($obj->id)) {
            $depth = (int)($el['depth'] ?? 0);
            $indent = str_repeat('&nbsp;&nbsp;&nbsp;&nbsp;', $depth);
            $serviceOptions[$obj->id] = $indent . dol_escape_htmltag($obj->ref . ' - ' . $obj->label);
        }
    }
}

// Build the direct select HTML for GP/UT
$serviceSelectHtml = '';
if (!$permissionToWrite) {
    $serviceSelectHtml = $regService !== '' ? $regService : '<span class="opacitymedium">' . $langs->trans('None') . '</span>';
} else {
    $serviceSelectHtml = '<select class="dtc-direct-select dtc-tabfield flat" data-field="digiriskdolibarr_ticket_service" tabindex="0">';
    foreach ($serviceOptions as $optVal => $optText) {
        $selected = ((string)$optVal === (string)$firstServiceId) ? ' selected="selected"' : '';
        // optText is already escaped and contains HTML (&nbsp;), so we don't escape it here
        $serviceSelectHtml .= '<option value="' . dol_escape_htmltag((string)$optVal) . '"' . $selected . '>' . $optText . '</option>';
    }
    $serviceSelectHtml .= '</select>';
}

// Location (#4732) — a select when the register form itself offers the dictionary, free text otherwise.
// The value already recorded is always kept in the options: switching to the dictionary must never
// let a save silently rewrite a location declared before the switch.
$locationOptions = [];
$locationType    = 'text';
if (digiriskdolibarr_ticket_location_input_mode() == 'list') {
    $locationOptions = digiriskdolibarr_ticket_location_dictionary();
    if (!empty($locationOptions)) {
        $locationOptions = array_merge(['' => ''], $locationOptions);
        if (dol_strlen($regLocation) && !isset($locationOptions[$regLocation])) {
            $locationOptions[$regLocation] = $regLocation;
        }
        $locationType = 'select';
    }
}

$locationValue = $renderInlineEditable('digiriskdolibarr_ticket_location', $locationType, dol_escape_htmltag($regLocation), $langs->trans('Location'), $regLocation, $locationOptions);
if (preg_match('/^(-?\d{1,3}(?:\.\d+)?),(-?\d{1,3}(?:\.\d+)?)$/', $regGps, $gpsCoordinates)) {
    $locationValue .= ' <a href="https://www.openstreetmap.org/?mlat=' . $gpsCoordinates[1] . '&mlon=' . $gpsCoordinates[2] . '#map=18/' . $gpsCoordinates[1] . '/' . $gpsCoordinates[2] . '" target="_blank" rel="noopener" class="wpeo-tooltip-event" aria-label="' . dol_escape_htmltag($langs->trans('GPSCoordinates') . ' : ' . $regGps) . '"><i class="fas fa-map-marked-alt"></i></a>';
}

// A colgroup + table-layout:fixed (SCSS) keeps the two label/value column pairs aligned, whatever
// the content length and whatever the colspan used by the full-width rows below.
print '<table class="border centpercent tableforfield dtc-registres-table">';
print '<colgroup><col class="dtc-reg-col-label"><col class="dtc-reg-col-value"><col class="dtc-reg-col-label"><col class="dtc-reg-col-value"></colgroup>';
print '<tbody>';
print '<tr class="liste_titre trforfield"><td colspan="4"><div class="dtc-head">' . img_picto('', 'digiriskdolibarr_color@digiriskdolibarr', 'class="pictoModule"') . ' ' . $langs->trans('TicketActionCardRegistresSection') . '</div></td></tr>';

print '<tr>';
print '<td class="dtc-reg-label">' . $fieldPicto('user') . $langs->trans('LastName') . '</td><td>' . $renderInlineEditable('digiriskdolibarr_ticket_lastname', 'text', dol_escape_htmltag($regLastname), $langs->trans('LastName')) . '</td>';
print '<td class="dtc-reg-label">' . $fieldPicto('id-card') . $langs->trans('FirstName') . '</td><td>' . $renderInlineEditable('digiriskdolibarr_ticket_firstname', 'text', dol_escape_htmltag($regFirstname), $langs->trans('FirstName')) . '</td>';
print '</tr>';

print '<tr>';
print '<td class="dtc-reg-label">' . $fieldPicto('phone') . $langs->trans('Phone') . '</td><td>' . $renderInlineEditable('digiriskdolibarr_ticket_phone', 'text', dol_print_phone($regPhone), $langs->trans('Phone'), $regPhone) . '</td>';
print '<td class="dtc-reg-label">' . $fieldPicto('calendar-day') . $langs->trans('DeclarationDate') . '</td><td>' . $renderInlineEditable('digiriskdolibarr_ticket_date', 'date', $regDate, $langs->trans('DeclarationDate'), (string) $regDateRaw) . '</td>';
print '</tr>';

print '<tr>';
print '<td class="dtc-reg-label">' . $fieldPicto('sitemap') . $langs->trans('GP/UT') . '</td><td>' . $serviceSelectHtml . '</td>';
print '<td class="dtc-reg-label">' . $fieldPicto('map-marker-alt') . $langs->trans('Location') . '</td><td>' . $locationValue . '</td>';
print '</tr>';

print '<tr><td class="dtc-reg-label">' . $fieldPicto('comment-dots') . $langs->trans('Condition') . '</td><td colspan="3">' . $renderInlineEditable('digiriskdolibarr_condition_message', 'textarea', ($regCondition !== '' ? dolPrintHTML($regCondition) : ''), $langs->trans('ConditionMessage'), $regCondition) . '</td></tr>';

// Fields added from the category configuration (#6008), after the ones of the module: the answers the declarant gave
// to the questions of the category, edited in place like the others when the editor has an input for their type
require_once DOL_DOCUMENT_ROOT . '/core/class/extrafields.class.php';
$ticketExtraFields = new ExtraFields($db);
$ticketExtraFields->fetch_name_optionals_label($object->table_element);
foreach (digiriskdolibarr_ticket_card_custom_fields($ticketExtraFields, $object) as $customKey) {
    $customLabel  = $langs->transnoentities($ticketExtraFields->attributes['ticket']['label'][$customKey]);
    $customValue  = $object->array_options['options_' . $customKey];
    $customOutput = digiriskdolibarr_ticket_card_custom_field_output($ticketExtraFields, $customKey, $customValue);
    $customEditor = digiriskdolibarr_ticket_card_custom_field_editor($ticketExtraFields, $customKey, $customValue);
    if ($customEditor !== null) {
        $customOutput = $renderInlineEditable($customKey, $customEditor['type'], $customOutput, $customLabel, $customEditor['raw'], $customEditor['options']);
    }
    // A long label is cut by the width of its column: it shows whole on hover
    print '<tr><td class="dtc-reg-label" title="' . dol_escape_htmltag($customLabel) . '">' . $fieldPicto('clipboard-list') . dol_escape_htmltag($customLabel) . '</td><td colspan="3">' . $customOutput . '</td></tr>';
}

// Whether the documents print the ticket, whatever its status (#4344): missing until the module is activated again
if (isset($ticketExtraFields->attributes['ticket']['label']['digiriskdolibarr_document_visibility'])) {
    $visibilityOptions = ['' => $langs->transnoentities('TicketDocumentVisibilityDefault')];
    foreach (($ticketExtraFields->attributes['ticket']['param']['digiriskdolibarr_document_visibility']['options'] ?? []) as $visibilityKey => $visibilityLabel) {
        $visibilityOptions[$visibilityKey] = $langs->transnoentities($visibilityLabel);
    }
    $regVisibility  = (string) ($extra['digiriskdolibarr_document_visibility'] ?? '');
    $visibilityName = $regVisibility === '' ? '' : dol_escape_htmltag($visibilityOptions[$regVisibility] ?? $regVisibility);
    print '<tr><td class="dtc-reg-label" title="' . dol_escape_htmltag($langs->transnoentities('TicketDocumentVisibility') . ' : ' . $langs->transnoentities('TicketDocumentVisibilityHelp')) . '">' . $fieldPicto('print') . $langs->trans('TicketDocumentVisibilityShort') . '</td>';
    print '<td colspan="3">' . $renderInlineEditable('digiriskdolibarr_document_visibility', 'select', $visibilityName, $visibilityOptions[''], $regVisibility, $visibilityOptions) . '</td></tr>';
}

// "Registre signé": disabled indicator. TODO (#4443 step 2): reflect real SaturneSignature state
// and add the "Conditions à accepter pour la signature" (ValidateText) + category-scoped
// "Date de départ anticipé" rows (see actions_digiriskdolibarr.class.php printCommonFooter:324-337 / 291-310).
print '<tr><td class="dtc-reg-label">' . $fieldPicto('file-signature') . $langs->trans('RegisterSigned') . '</td><td colspan="3"><input type="checkbox" disabled></td></tr>';

print '</tbody></table>';

// ---- Attached files box (native Dolibarr showdocuments widget: generate + list + preview + delete), same as the native ticket card ----
require_once DOL_DOCUMENT_ROOT . '/core/class/html.formfile.class.php';
$formfileTicket  = new FormFile($db);
$ticketFilesName = dol_sanitizeFileName($object->ref);
$ticketFilesDir  = $conf->ticket->dir_output . '/' . $ticketFilesName;
$genallowed      = $permissionToWrite ? 1 : 0;
$delallowed      = $permissionToWrite ? 1 : 0;
print '<div class="dtc-files-box">';
print $formfileTicket->showdocuments('ticket', $ticketFilesName, $ticketFilesDir, $url_page_current . '?id=' . $object->id, $genallowed, $delallowed, $object->model_pdf, 1, 0, 0, 28, 0, '', '', '', '');

// ---- Digirisk documents box (TicketDocument), below the native one as the hook adds it on the native ticket card (#5593) ----
dol_include_once('/saturne/lib/documents.lib.php');
print saturne_show_documents('digiriskdolibarr:TicketDocument', $digiriskDocumentDir, $conf->digiriskdolibarr->multidir_output[$object->entity ?? 1] . '/' . $digiriskDocumentDir, $url_page_current . '?id=' . $object->id, $genallowed, $delallowed, getDolGlobalString('DIGIRISKDOLIBARR_TICKETDOCUMENT_DEFAULT_MODEL'), 1, 0, 0, 0, '', '', '', '', '', $object);
print '</div>';

// ---- Objects linked to the ticket and link to its page of the public interface, as on the native ticket card (#6173) ----
print '<div class="dtc-links-box">';
$linkToElement = '';
if ($permissionToWrite) {
    $linkToObject  = $form->showLinkToObjectBlock($object, [], ['ticket'], 1);
    $linkToElement = $linkToObject['linktoelem'];
    print $linkToObject['htmltoenteralink'];
}
$form->showLinkedObjectBlock($object, $linkToElement);
if (getDolGlobalInt('TICKET_ENABLE_PUBLIC_INTERFACE')) {
    print '<div class="dtc-public-link">' . showDirectPublicLink($object) . '</div>';
}
print '</div>';

print '</div>'; // fichehalfleft

/*
 * Right column
 */
print '<div class="fichehalfright">';
print '<div class="underbanner clearboth"></div>';

// ---- Prepare parent task info ----
$parentTaskId = 0;
$parentTask   = null;
if (isModEnabled('project')) {
    require_once DOL_DOCUMENT_ROOT . '/projet/class/task.class.php';
    $parentTaskId = digiriskdolibarr_ticket_get_parent_task($db, $object);
    if ($parentTaskId > 0) {
        $parentTask = new Task($db);
        $parentTask->fetch($parentTaskId);
    }
}

// ---- Responsable et avancement ----
print '<table class="border centpercent tableforfield"><tbody>';
print '<tr class="liste_titre trforfield"><td colspan="2"><div class="dtc-head">' . $fieldPicto('user-clock') . $langs->trans('TicketResponsibleAndProgress') . '</div></td></tr>';

// Assigned user (inline, on-the-fly editable)
print '<tr><td class="titlefieldmiddle">' . $fieldPicto('user-tie') . $langs->trans('AssignedTo') . '</td>';
print '<td class="dtc-assignee" data-ticket-id="' . (int) $object->id . '" data-assign-url="' . dol_escape_htmltag($url_page_current) . '">';
print '<span class="dtc-assignee-value' . ($permissionToWrite ? ' dtc-editable dtc-tabfield' : '') . '"' . ($permissionToWrite ? ' tabindex="0"' : '') . '>';
if ($object->fk_user_assign > 0) {
    $userstat->fetch($object->fk_user_assign);
    print $userstat->getNomUrl(-1);
} else {
    print '<span class="opacitymedium">' . $langs->trans('NotAssigned') . '</span>';
}
print '</span>';
if ($permissionToWrite) {
    print '<span class="dtc-assignee-editor" style="display:none;">';
    // forcecombo = 1 → plain <select> (no select2) so the native "change" event fires reliably.
    print $form->select_dolusers($object->fk_user_assign, 'dtc_assignee_select', 1, null, 0, '', '', '0', 0, 0, '', 0, '', 'dtc-assignee-select maxwidth200', 0, 0, false, 1);
    print '</span>';
}
print '</td></tr>';

// Progression (inline editable — modifying PARENT TASK if it exists)
print '<tr><td class="titlefieldmiddle">' . $fieldPicto('tasks') . $langs->trans('Progression') . '</td>';
if ($parentTask) {
    print '<td class="dtc-progress" data-ticket-id="' . (int) $parentTask->id . '" data-action="set_task_progress_ajax" data-log-ticket-id="' . (int) $object->id . '" data-progress-url="' . dol_escape_htmltag($url_page_current) . '" data-value="' . (int) $parentTask->progress . '">';
    print '<span class="dtc-progress-value' . ($permissionToWrite ? ' dtc-editable dtc-tabfield' : '') . '"' . ($permissionToWrite ? ' contenteditable="true" tabindex="0"' : '') . '>' . ((int) $parentTask->progress) . '</span> %';
    print '</td></tr>';
} else {
    // Without any action, the progress is the one of the ticket itself
    print '<td class="dtc-progress" data-ticket-id="' . (int) $object->id . '" data-action="setprogress_ajax" data-progress-url="' . dol_escape_htmltag($url_page_current) . '" data-value="' . (int) $object->progress . '">';
    print '<span class="dtc-progress-value' . ($permissionToWrite ? ' dtc-editable dtc-tabfield' : '') . '"' . ($permissionToWrite ? ' contenteditable="true" tabindex="0"' : '') . '>' . ((int) $object->progress) . '</span> %';
    print '</td></tr>';
}

// Time spent by the interventions linked to the ticket (#6173)
if (isModEnabled('intervention')) {
    $object->fetchObjectLinked();
    $interventions        = $object->linkedObjects['fichinter'] ?? [];
    $interventionDuration = 0;
    foreach ($interventions as $intervention) {
        $interventionDuration += (int) $intervention->duration;
    }
    print '<tr><td class="titlefieldmiddle">' . $fieldPicto('stopwatch') . $form->textwithpicto($langs->trans('TicketDurationAuto'), $langs->trans('TicketDurationAutoInfos')) . '</td>';
    print '<td>' . (empty($interventions) ? '' : convertSecondToTime($interventionDuration, 'all', getDolGlobalInt('MAIN_DURATION_OF_WORKDAY'))) . '</td></tr>';
}
print '</tbody></table>';

// ---- Classification (categories) + key dates ----
print '<table class="border centpercent tableforfield"><tbody>';
print '<tr class="liste_titre trforfield"><td colspan="2"><div class="dtc-head">' . $fieldPicto('tags') . $langs->trans('TicketActionCardClassificationSection') . '</div></td></tr>';

if (isModEnabled('category')) {
    $catObj           = new Categorie($db);
    $ticketCategories = $catObj->containing($object->id, Categorie::TYPE_TICKET);
    if (!is_array($ticketCategories)) {
        $ticketCategories = [];
    }
    $allTicketCategories = $catObj->get_full_arbo(Categorie::TYPE_TICKET);
    if (!is_array($allTicketCategories)) {
        $allTicketCategories = [];
    }
    $assignedCategoryIds = array_map(static fn($c) => (int) $c->id, $ticketCategories);

    print '<tr><td class="titlefieldmiddle">' . $fieldPicto('tag') . $langs->trans('Categories') . '</td><td>';
    // Exact same markup as the ticket kanban (core/tpl/ticket/ticket_action_card_picker.tpl.php)
    // so it inherits the identical kanban tag styling (_page-actionplan.scss).
    print '<div class="kanban-card-tags" data-ticket-id="' . (int) $object->id . '" data-tag-url="' . dol_escape_htmltag($kanbanAjaxUrl) . '">';

    foreach ($ticketCategories as $cat) {
        $tagBg = !empty($cat->color) ? '#' . dol_escape_htmltag($cat->color) : '#8c8c8c';
        print '<span class="kanban-tag" data-cat-id="' . (int) $cat->id . '" style="background:' . $tagBg . '">';
        print dol_escape_htmltag($cat->label);
        if ($permissionToWrite) {
            print '<span class="kanban-tag-remove" title="' . dol_escape_htmltag($langs->trans('Remove')) . '">&times;</span>';
        }
        print '</span>';
    }

    if ($permissionToWrite) {
        print '<div class="kanban-tag-dropdown-wrapper">';
        print '<button class="kanban-add-tag-btn" title="' . dol_escape_htmltag($langs->trans('AddCategory')) . '"><i class="fas fa-tag"></i><i class="fas fa-plus" style="font-size:7px;margin-left:1px"></i></button>';
        print '<div class="kanban-tag-dropdown" data-ticket-id="' . (int) $object->id . '">';
        $searchLabel = dol_escape_htmltag($langs->trans('Search'));
        print '<input type="text" class="kanban-tag-search" placeholder="' . $searchLabel . '..." autocomplete="off">';
        foreach ($allTicketCategories as $ac) {
            $acId = (int) ($ac['rowid'] ?? 0);
            if ($acId <= 0) {
                continue;
            }
            $isAssigned = in_array($acId, $assignedCategoryIds, true);
            $dotColor   = !empty($ac['color']) ? '#' . dol_escape_htmltag($ac['color']) : '#8c8c8c';
            print '<div class="kanban-tag-option' . ($isAssigned ? ' assigned' : '') . '" data-value="' . $acId . '" data-color="' . dol_escape_htmltag((string) ($ac['color'] ?? '')) . '">';
            print '<span class="kanban-tag-dot" style="background:' . $dotColor . '"></span>';
            print dol_escape_htmltag($ac['label']);
            if ($isAssigned) {
                print '<i class="fas fa-check" style="margin-left:auto;font-size:9px;color:#28a745"></i>';
            }
            print '</div>';
        }
        print '<div class="kanban-tag-no-result hidden">' . $langs->trans('NoResults') . '</div>';
        print '</div>';
        print '</div>';
    }

    print '</div>';
    print '</td></tr>';
}

// Type, group and severity of the ticket (#6173), edited in place. A code no longer in its dictionary, or none at all,
// shows the empty choice instead of the default one the selectors would pick
$formTicket         = new FormTicket($db);
$canEditProperties  = $permissionToWrite && ($object->status < Ticket::STATUS_NEED_MORE_INFO || !getDolGlobalInt('TICKET_DISALLOW_CLASSIFICATION_MODIFICATION_EVEN_IF_CLOSED'));
$ticketPropertyRows = [
    'type_code'     => ['shapes', 'Type', 'TicketTypeShort', 'c_ticket_type', 'selectTypesTickets'],
    'category_code' => ['layer-group', 'TicketCategory', 'TicketCategoryShort', 'c_ticket_category', 'selectGroupTickets'],
    'severity_code' => ['thermometer-half', 'TicketSeverity', 'TicketSeverityShort', 'c_ticket_severity', 'selectSeveritiesTickets'],
];
foreach ($ticketPropertyRows as $property => [$propertyIcon, $propertyLabel, $labelPrefix, $dictionary, $propertySelector]) {
    $propertyCode = (string) $object->$property;
    print '<tr><td class="titlefieldmiddle">' . $fieldPicto($propertyIcon) . $langs->trans($propertyLabel) . '</td><td>';
    if ($canEditProperties) {
        print '<span class="dtc-property" data-property="' . $property . '" data-url="' . dol_escape_htmltag($url_page_current . '?id=' . $id) . '">';
        $formTicket->$propertySelector($propertyCode !== '' ? $propertyCode : '-1', 'dtc_' . $property, '', 2, 1, 1, 0, 'dtc-property-select minwidth200 maxwidth300');
        print '</span>';
    } elseif ($propertyCode !== '') {
        print dol_escape_htmltag((string) $langs->getLabelFromKey($db, $labelPrefix . $propertyCode, $dictionary, 'code', 'label', $propertyCode));
    }
    print '</td></tr>';
}

// Creation date + elapsed time
print '<tr><td class="titlefieldmiddle">' . $fieldPicto('calendar-plus') . $langs->trans('DateCreation') . '</td><td>';
print dol_print_date($object->datec, 'dayhour', 'tzuser');
print '<span class="opacitymedium"><span class="small"> - ' . $langs->trans('TimeElapsedSince') . ': <b><i>' . convertSecondToTime(roundUpToNextMultiple($now - $object->datec, 60)) . '</i></b></span></span>';
print '</td></tr>';

// Read date
print '<tr><td class="titlefieldmiddle">' . $fieldPicto('eye') . $langs->trans('TicketReadOn') . '</td><td>';
if (!empty($object->date_read)) {
    print dol_print_date($object->date_read, 'dayhour', 'tzuser');
    print '<span class="opacitymedium"><span class="small"> - ' . $langs->trans('TimeElapsedSince') . ': <b><i>' . convertSecondToTime(roundUpToNextMultiple($now - $object->date_read, 60)) . '</i></b></span></span>';
}
print '</td></tr>';

// Close date
print '<tr><td class="titlefieldmiddle">' . $fieldPicto('calendar-check') . $langs->trans('TicketCloseOn') . '</td><td>';
print !empty($object->date_close) ? dol_print_date($object->date_close, 'dayhour', 'tzuser') : '';
print '</td></tr>';

print '</tbody></table>';

// ---- Curative, corrective and preventive actions of the ticket (#5549, #6050), the same as on its actions tab (#5644) ----
// The block lists the actions of the tab and of the summary of the banner, by type, then the tasks left directly under
// the parent task "TKP-<ref>" before the actions existed (#4881)
if (isModEnabled('project') && $user->hasRight('projet', 'lire')) {
    $actionSections  = digiriskdolibarr_ticket_action_sections();
    $actionsByType   = digiriskdolibarr_ticket_get_actions($db, $parentTaskId);
    $actionsCounters = digiriskdolibarr_ticket_count_actions($actionsByType);
    $otherTasks      = digiriskdolibarr_ticket_get_other_tasks($db, $parentTaskId, $actionsByType);
    $actionsTabUrl   = dol_buildpath('/digiriskdolibarr/view/ticket/ticket_actions.php', 1) . '?id=' . (int) $object->id;

    $actionsTotal = count($otherTasks);
    foreach ($actionsCounters as $actionsCounter) {
        $actionsTotal += $actionsCounter['total'];
    }

    // Assignees shown as avatars, each user fetched once
    $actionUsers   = [];
    $actionTaskRow = static function (stdClass $row) use ($db, $langs, $object, $permissionToWrite, $url_page_current, &$actionUsers): string {
        $out  = '<tr>';
        $out .= '<td class="nowraponall"><a href="' . dol_escape_htmltag(digiriskdolibarr_task_card_url((int) $row->rowid)) . '">' . img_picto('', 'projecttask', 'class="pictofixedwidth"') . dol_escape_htmltag($row->ref) . '</a></td>';
        $out .= '<td>' . dol_escape_htmltag($row->label) . '</td>';
        foreach ([$row->dateo, $row->datee] as $dateValue) {
            $out .= '<td class="center nowraponall">' . (!empty($dateValue) ? dol_print_date($db->jdate($dateValue), 'day') : '') . '</td>';
        }

        // Progress edited in place, as before on this card
        $out .= '<td class="center dtc-progress" data-ticket-id="' . (int) $row->rowid . '" data-action="set_task_progress_ajax" data-log-ticket-id="' . (int) $object->id . '" data-progress-url="' . dol_escape_htmltag($url_page_current) . '" data-value="' . (int) $row->progress . '">';
        $out .= '<span class="dtc-progress-value' . ($permissionToWrite ? ' dtc-editable dtc-tabfield' : '') . '"' . ($permissionToWrite ? ' contenteditable="true" tabindex="0"' : '') . '>' . ((int) $row->progress) . '</span> %';
        $out .= '</td>';

        $out .= '<td class="right">';
        $userId = (int) $row->user_id;
        if ($userId > 0 && !isset($actionUsers[$userId])) {
            $actionUsers[$userId] = new User($db);
            $actionUsers[$userId]->fetch($userId);
        }
        if ($userId > 0 && $actionUsers[$userId]->id > 0) {
            $out .= $actionUsers[$userId]->getNomUrl(-2, '', 0, 0, 24, 0, 'paddingright');
        } else {
            $out .= '<span class="opacitymedium">' . $langs->trans('NotAssigned') . '</span>';
        }
        $out .= '</td>';
        $out .= '</tr>';

        return $out;
    };

    print '<table class="border centpercent tableforfield dtc-tasks-table"><tbody>';
    print '<tr class="liste_titre trforfield"><td colspan="6"><div class="dtc-head">' . $fieldPicto('tasks') . $langs->trans('TicketActionsTab') . ' <span class="opacitymedium">(' . $actionsTotal . ')</span>';
    if ($parentTask) {
        print '<span class="dtc-head-sub">' . digiriskdolibarr_task_get_nom_url($parentTask, 1) . '</span>';
    }
    print '<span class="dtc-head-edit"><a class="dtc-head-link" href="' . dol_escape_htmltag($actionsTabUrl) . '">' . $langs->trans('SeeAll') . '</a></span>';
    print '</div></td></tr>';

    $actionsColumns  = '<tr class="dtc-table-cols">';
    $actionsColumns .= '<td>' . $langs->trans('RefTask') . '</td>';
    $actionsColumns .= '<td>' . $langs->trans('Label') . '</td>';
    $actionsColumns .= '<td class="center">' . $langs->trans('DateStart') . '</td>';
    $actionsColumns .= '<td class="center">' . $langs->trans('Deadline') . '</td>';
    $actionsColumns .= '<td class="center">' . $langs->trans('Progress') . '</td>';
    $actionsColumns .= '<td class="right">' . $langs->trans('Resp') . '</td>';
    $actionsColumns .= '</tr>';

    foreach ($actionSections as $actionType => $actionSection) {
        $actionsDone  = $actionsCounters[$actionType]['done'];
        $actionsCount = $actionsCounters[$actionType]['total'];
        $actionsState = $actionsCount == 0 ? 'none' : ($actionsDone == $actionsCount ? 'done' : 'open');

        // Header of the type, with the counter of the banner summary and the add button of the tab
        print '<tr class="dtc-actions-group"><td colspan="6"><div class="dtc-actions-group__head">';
        print '<span class="dtc-actions-group__title">' . $langs->trans($actionSection['titleKey']) . '</span>';
        print '<span class="dtc-actions-summary__count dtc-actions-group__count--' . $actionsState . '">' . $actionsDone . ' / ' . $actionsCount . '</span>';
        if ($permissionToAddAction) {
            if (!empty($object->fk_project)) {
                print '<button type="button" class="dtc-head-add modal-open"><input type="hidden" class="modal-options" data-modal-to-open="ticket_action_add_modal_' . $actionType . '"><i class="fas fa-plus"></i> ' . $langs->trans($actionSection['addKey']) . '</button>';
            } else {
                // The actions live in the ticket project: without one there is nowhere to create them
                print '<span class="dtc-head-add is-disabled wpeo-tooltip-event" aria-label="' . dol_escape_htmltag($langs->trans('TicketActionsNeedProject')) . '"><i class="fas fa-plus"></i> ' . $langs->trans($actionSection['addKey']) . '</span>';
            }
        }
        print '</div></td></tr>';

        if (empty($actionsByType[$actionType])) {
            print '<tr><td colspan="6"><span class="opacitymedium">' . $langs->trans('NoActionsYet') . '</span></td></tr>';
            continue;
        }

        print $actionsColumns;
        foreach ($actionsByType[$actionType] as $actionRow) {
            print $actionTaskRow($actionRow);
        }
    }

    // Tasks of the ticket that are no action, still shown until they are done
    if (!empty($otherTasks)) {
        print '<tr class="dtc-actions-group"><td colspan="6"><div class="dtc-actions-group__head">';
        print '<span class="dtc-actions-group__title">' . $langs->trans('TicketOtherTasks') . '</span>';
        print '</div></td></tr>';
        print $actionsColumns;
        foreach ($otherTasks as $otherTask) {
            print $actionTaskRow($otherTask);
        }
    }

    print '</tbody></table>';
}

// ---- Accidents linked to this ticket ----
$linkedAccidents = [];
dol_include_once('/digiriskdolibarr/class/accident.class.php');
$accident = new Accident($db);
$fetched  = $accident->fetchAll('', '', 0, 0, ['customsql' => 't.fk_ticket = ' . (int) $object->id]);
if (is_array($fetched)) {
    $linkedAccidents = $fetched;
}
print '<table class="border centpercent tableforfield"><tbody>';
print '<tr class="liste_titre trforfield"><td><div class="dtc-head">' . $fieldPicto('user-injured') . $langs->trans('Accidents') . ' <span class="opacitymedium">(' . count($linkedAccidents) . ')</span>';
if ($user->hasRight('digiriskdolibarr', 'accident', 'write')) {
    // The accident form comes prefilled with this ticket and its GP/UT as the accident location,
    // and its Cancel button leads back here instead of the accident list.
    $newAccidentUrl = dol_buildpath('/digiriskdolibarr/view/accident/accident_card.php', 1) . '?action=create&fk_ticket=' . (int) $object->id . ($firstServiceId > 0 ? '&fromid=' . $firstServiceId : '')
        . '&backtopageforcancel=' . urlencode($url_page_current . '?id=' . (int) $object->id);
    print '<span class="dtc-head-edit"><a class="dtc-head-add" href="' . dol_escape_htmltag($newAccidentUrl) . '"><i class="fas fa-plus"></i> ' . $langs->trans('NewAccident') . '</a></span>';
}
print '</div></td></tr>';
print '<tr><td>';
if (!empty($linkedAccidents)) {
    print '<ul class="nomargin">';
    foreach ($linkedAccidents as $acc) {
        print '<li>' . $acc->getNomUrl(1) . (!empty($acc->label) ? ' <span class="opacitymedium">' . dol_escape_htmltag($acc->label) . '</span>' : '') . '</li>';
    }
    print '</ul>';
} else {
    print '<span class="opacitymedium">' . $langs->trans('AccidentsLinked') . ' : ' . $langs->trans('None') . '</span>';
}
print '</td></tr>';
print '</tbody></table>';

// ---- Recent events (native Dolibarr widget) ----
require_once DOL_DOCUMENT_ROOT . '/core/class/html.formactions.class.php';
$formactions = new FormActions($db);
$ticketEventsUrl  = digiriskdolibarr_ticket_tab_urls($id)['tabTicketLogs'];
$ticketEventsLink = dolGetButtonTitle($langs->trans('FullConversation'), '', 'fa fa-comments imgforviewmode', $ticketEventsUrl . '&viewtype=messaging');
$ticketEventsLink .= dolGetButtonTitle($langs->trans('FullList'), '', 'fa fa-bars imgforviewmode', $ticketEventsUrl . '&viewtype=list');
$formactions->showactions($object, 'ticket', 0, 1, 'listactions', 5, '', '<div class="nowraponall">' . $ticketEventsLink . '</div>');

print '</div>'; // fichehalfright
print '</div>'; // fichecenter

/*
 * Every button of the ticket in one place (#6186): its status, then the actions of the native ticket card (#6173)
 */
$ticketButtonUrl = $url_page_current . '?id=' . $id . '&token=' . newToken() . '&action=';
print '<div class="tabsAction dtc-actions-bar">';
if ($permissionToWrite && isset($object->status) && $object->status < Ticket::STATUS_CLOSED) {
    print '<div class="dtc-actions-bar__status">';
    $actionobject = new ActionsTicket($db);
    $actionobject->viewStatusActions($object);
    print '</div>';
}
print '<div class="dtc-actions-bar__buttons">';
print digiriskdolibarr_ticket_module_buttons($object);
if ($permissionToWrite) {
    // Both open the composer of the conversation, on the spot with js/modules/ticket_conversation.js
    $composerUrl = $url_page_current . '?id=' . $id . '&composer=';
    print dolGetButtonAction('', '<i class="fas fa-paper-plane pictofixedwidth"></i>' . $langs->trans('SendMail'), 'default', $composerUrl . 'public', '', 1, ['attr' => ['data-dtc-composer' => 'public']]);
    print dolGetButtonAction('', '<i class="fas fa-lock pictofixedwidth"></i>' . $langs->trans('TicketAddPrivateMessage'), 'default', $composerUrl . 'internal', '', 1, ['attr' => ['data-dtc-composer' => 'internal']]);
}
if (isModEnabled('intervention') && $user->hasRight('ficheinter', 'creer') && $object->status < Ticket::STATUS_CLOSED) {
    // The form of the intervention asks for the third party, then forgets the ticket: it needs the one of the ticket
    $interventionUrl = DOL_URL_ROOT . '/fichinter/card.php?action=create&token=' . newToken() . '&socid=' . (int) $object->fk_soc . '&origin=ticket_ticket&originid=' . $id;
    print dolGetButtonAction($object->fk_soc > 0 ? '' : $langs->trans('UnableToCreateInterIfNoSocid'), $langs->trans('TicketAddIntervention'), 'default', $object->fk_soc > 0 ? $interventionUrl : '#', '', $object->fk_soc > 0);
}
// Closing, which the status buttons leave out (#5788): confirmed first, as on the native ticket card
if ($permissionToWrite && isset($object->status) && $object->status < Ticket::STATUS_CLOSED) {
    print dolGetButtonAction('', '<i class="fas fa-check-circle pictofixedwidth"></i>' . $langs->trans('TicketCardClose'), 'default', $url_page_current . '?action=close&token=' . newToken() . '&track_id=' . urlencode($object->track_id), 'ticket-close-button');
}
if ($permissionToWrite && $object->status > Ticket::STATUS_NOT_READ && $object->status < Ticket::STATUS_CLOSED) {
    print dolGetButtonAction('', $langs->trans('AbandonTicket'), 'default', $ticketButtonUrl . 'abandon');
}
if ($permissionToReopen && $object->status >= Ticket::STATUS_CLOSED) {
    print dolGetButtonAction('', $langs->trans('ReOpen'), 'default', $ticketButtonUrl . 'reopen');
}
if ($permissionToWrite) {
    print dolGetButtonAction('', $langs->trans('ToClone'), 'clone', $ticketButtonUrl . 'clone');
}
if ($permissionToDelete) {
    print dolGetButtonAction('', $langs->trans('Delete'), 'delete', $ticketButtonUrl . 'delete');
}
print '</div>'; // dtc-actions-bar__buttons
print '</div>'; // dtc-actions-bar

/*
 * Conversation (full-width) — ticket conversation system.
 */
$threadItems    = digiriskdolibarr_ticket_thread($object);
$threadMsgCount = 0;
foreach ($threadItems as $threadItem) {
    $threadMsgCount += $threadItem->kind === 'message' ? 1 : 0;
}

$nowConv = dol_now();
print '<div class="dtc-conversation" data-ticket-id="' . (int) $object->id . '" data-url="' . dol_escape_htmltag($url_page_current) . '" data-lang-confirm-delete="' . dol_escape_htmltag($langs->transnoentities('ConfirmDeleteMessage')) . '">';
print '<div class="dtc-conversation__head"><i class="fas fa-comments"></i> ' . $langs->trans('Conversation') . ' <span class="opacitymedium">(' . (int) $threadMsgCount . ')</span></div>';
print '<ul class="dtc-thread">';
$lastDay = '';
foreach ($threadItems as $threadItem) {
    $dayLabel = dol_print_date((int) $threadItem->ts, 'day', 'tzuser');
    if ($dayLabel !== $lastDay) {
        print '<li class="dtc-thread__daysep"><span>' . dol_escape_htmltag($dayLabel) . '</span></li>';
        $lastDay = $dayLabel;
    }
    if ($threadItem->kind === 'event') {
        print '<li class="dtc-event">' . dol_escape_htmltag($threadItem->text) . '</li>';
    } else {
        print digiriskdolibarr_ticket_conversation_bubble($langs, $conf, $threadItem, (int) $nowConv);
    }
}
if ($threadMsgCount === 0) {
    print '<li class="dtc-thread__empty"><i class="fas fa-comments"></i><div>' . $langs->trans('NoMessageYet') . '</div><div class="opacitymedium">' . $langs->trans('BeFirstToReply') . '</div></li>';
}
print '</ul>';
// Composer — note interne (public recipients/attachments/mentions added in later tasks).
if ($permissionToWrite) {
    require_once DOL_DOCUMENT_ROOT . '/core/class/doleditor.class.php';
    // The composer opens on the mail when a button of another page asks for it, or when the setup wants every message mailed
    $composerAsked = in_array(GETPOST('composer', 'aZ09'), ['internal', 'public'], true) ? GETPOST('composer', 'aZ09') : '';
    $composerMode  = $composerAsked ?: (getDolGlobalString('TICKETS_MESSAGE_FORCE_MAIL') ? 'public' : 'internal');

    // Recipients, sender and frame of the mail, as the core sets them in the mail form of the native ticket card (#6173)
    $mailRecipients      = digiriskdolibarr_ticket_mail_recipients($object);
    $mailLangs           = digiriskdolibarr_ticket_mail_langs($object);
    $mailSubstitutions   = digiriskdolibarr_ticket_mail_substitutions($object, $mailLangs);
    $mailFrames          = [
        'intro'     => ['TicketMessageMailIntro', digiriskdolibarr_ticket_mail_setting('TICKET_MESSAGE_MAIL_INTRO', $mailSubstitutions)],
        'signature' => ['TicketMessageMailFooter', digiriskdolibarr_ticket_mail_setting('TICKET_MESSAGE_MAIL_SIGNATURE', $mailSubstitutions)],
    ];
    $mailTemplates       = digiriskdolibarr_ticket_mail_template_list($mailLangs);
    $mailDefaultTemplate = digiriskdolibarr_ticket_mail_template($object, 0);
    $renderChips         = static function (array $recipients): string {
        $chips = '';
        foreach ($recipients as $address => $name) {
            $chips .= '<span class="dtc-chip" data-value="' . dol_escape_htmltag((string) $address) . '" title="' . dol_escape_htmltag((string) $address) . '">';
            $chips .= dol_escape_htmltag($name === (string) $address ? $name : $name . ' <' . $address . '>');
            $chips .= ' <button type="button" data-chip-remove>&times;</button></span>';
        }

        return $chips;
    };
    // Files of the ticket (public interface photos, generated documents, earlier attachments) the mail can carry (#4650).
    $convTicketFiles = digiriskdolibarr_ticket_files_options(digiriskdolibarr_ticket_files($object));
    // Internal agents for @mentions.
    $convAgents = [];
    $resConvAg = $db->query('SELECT rowid, firstname, lastname, login FROM ' . MAIN_DB_PREFIX . 'user WHERE statut = 1 AND entity IN (' . getEntity('user') . ') ORDER BY lastname, firstname');
    if ($resConvAg) {
        while ($objConvAg = $db->fetch_object($resConvAg)) {
            $convAgents[(int) $objConvAg->rowid] = trim(((string) $objConvAg->firstname) . ' ' . ((string) $objConvAg->lastname)) ?: (string) $objConvAg->login;
        }
        $db->free($resConvAg);
    }
    $composerTexts = [
        'lang-savenote'            => 'SaveNote',
        'lang-send'                => 'Send',
        'dtc-invalid-recipient'    => 'TicketMailInvalidRecipient',
        'dtc-no-recipient'         => 'TicketMailNoRecipientConfirm',
        'dtc-replace-by-template'  => 'TicketMailReplaceByTemplateConfirm',
    ];
    $composerData = '';
    foreach ($composerTexts as $composerAttribute => $composerText) {
        $composerData .= ' data-' . $composerAttribute . '="' . dol_escape_htmltag($langs->transnoentities($composerText)) . '"';
    }
    $isPublicMode = $composerMode === 'public';
    print '<form class="dtc-composer dtc-composer--' . $composerMode . '" id="dtc-composer" data-mode="' . $composerMode . '" data-dtc-asked="' . $composerAsked . '" data-dtc-default-template="' . (int) ($mailDefaultTemplate['id'] ?? 0) . '"' . $composerData . '>';
    print '<div class="dtc-composer__switch">';
    print '<button type="button" class="dtc-composer__tab' . ($isPublicMode ? '' : ' is-active') . '" data-mode="internal"><i class="fas fa-lock"></i> ' . $langs->trans('PrivateMessage') . '</button>';
    print '<button type="button" class="dtc-composer__tab' . ($isPublicMode ? ' is-active' : '') . '" data-mode="public"><i class="fas fa-share"></i> ' . $langs->trans('PublicMessage') . '</button>';
    print '</div>';
    print '<div class="dtc-composer__public"' . ($isPublicMode ? '' : ' style="display:none;"') . '>';
    print '<datalist id="dtc_recipient_suggestions">';
    foreach ($mailRecipients['suggestions'] as $recipientAddress => $recipientName) {
        print '<option value="' . dol_escape_htmltag($recipientName === (string) $recipientAddress ? $recipientName : $recipientName . ' <' . $recipientAddress . '>') . '"></option>';
    }
    print '</datalist>';

    // Who the mail comes from, read in the setup of the tickets: it is not chosen here
    if (getDolGlobalString('TICKET_DISABLE_ALL_MAILS')) {
        print '<div class="warning dtc-mail-warning">' . $langs->trans('TicketMailsDisabled') . '</div>';
    } elseif (!getDolGlobalString('TICKET_NOTIFICATION_EMAIL_FROM')) {
        print '<div class="warning dtc-mail-warning">' . $langs->trans('TicketMailNoSender') . '</div>';
    } else {
        print '<div class="dtc-recipients dtc-mail-sender"><span class="dtc-recipients__label">' . $langs->trans('MailFrom') . '</span><span>' . dol_escape_htmltag(getDolGlobalString('TICKET_NOTIFICATION_EMAIL_FROM')) . '</span>';
        if (getDolGlobalString('TICKET_NOTIFICATION_EMAIL_REPLYTO')) {
            print '<span class="opacitymedium">' . $langs->trans('MailReply') . ' : ' . dol_escape_htmltag(getDolGlobalString('TICKET_NOTIFICATION_EMAIL_REPLYTO')) . '</span>';
        }
        print '</div>';
    }
    print '<div class="dtc-recipients" data-target="to"><span class="dtc-recipients__label">' . $langs->trans('ConvTo') . '</span><span class="dtc-chips">' . $renderChips($mailRecipients['to']) . '</span><input type="text" class="dtc-chip-input" list="dtc_recipient_suggestions" placeholder="' . dol_escape_htmltag($langs->trans('AddRecipient')) . '"></div>';
    print '<div class="dtc-recipients" data-target="cc"><span class="dtc-recipients__label">' . $langs->trans('ConvCc') . '</span><span class="dtc-chips">' . $renderChips($mailRecipients['cc']) . '</span><input type="text" class="dtc-chip-input" list="dtc_recipient_suggestions" placeholder="' . dol_escape_htmltag($langs->trans('AddRecipient')) . '"></div>';
    print '<input type="text" class="dtc-composer__subject" name="subject" placeholder="' . dol_escape_htmltag($langs->trans('Subject')) . '" value="' . dol_escape_htmltag('Re: ' . (string) $object->subject . ' — ' . (string) $object->ref) . '">';
    if (!empty($mailTemplates)) {
        print '<select class="dtc-model-select" name="model_id"><option value="0">' . dol_escape_htmltag($langs->trans('EMailTemplates')) . '…</option>';
        foreach ($mailTemplates as $mailTemplateId => $mailTemplateLabel) {
            print '<option value="' . (int) $mailTemplateId . '">' . dol_escape_htmltag($mailTemplateLabel) . '</option>';
        }
        print '</select>';
    }
    if (!empty($convTicketFiles)) {
        print '<div class="dtc-composer__linked-files">';
        print '<span class="dtc-recipients__label" title="' . dol_escape_htmltag($langs->trans('AttachTicketFiles')) . '"><i class="fas fa-paperclip"></i></span>';
        print $form->multiselectarray('dtc_linked_files', $convTicketFiles, [], 0, 0, 'dtc-linked-files-select', 0, '100%', '', '', $langs->trans('AttachTicketFiles'));
        print '<label class="dtc-composer__share-links" title="' . dol_escape_htmltag($langs->trans('SendTicketFilesAsShareLinksHelp')) . '"><input type="checkbox" id="dtc_linked_files_as_links" value="1"><i class="fas fa-link"></i>' . $langs->trans('SendTicketFilesAsShareLinks') . '</label>';
        print '</div>';
    }

    // What the setup of the tickets adds around the message; a template brings its own introduction
    if ($mailFrames['intro'][1] !== '' || $mailFrames['signature'][1] !== '') {
        print '<details class="dtc-mail-frames"><summary>' . $langs->trans('TicketMailFrames') . '</summary>';
        foreach ($mailFrames as $mailFrameKey => [$mailFrameLabel, $mailFrameText]) {
            if ($mailFrameText !== '') {
                print '<div class="dtc-mail-frame dtc-mail-frame--' . $mailFrameKey . '"><div class="dtc-mail-frame__label">' . $langs->trans($mailFrameLabel) . '</div>' . dolPrintHTML($mailFrameText) . '</div>';
            }
        }
        print '</details>';
    }
    print '</div>';
    print '<div class="dtc-composer__mentions"' . ($isPublicMode ? ' style="display:none;"' : '') . '>';
    print '<span class="dtc-recipients__label" title="' . dol_escape_htmltag($langs->trans('MentionAgents')) . '"><i class="fas fa-at"></i></span>';
    print $form->multiselectarray('dtc_mentions', $convAgents, [], 0, 0, 'dtc-mention-select', 0, 0, '', '', $langs->trans('MentionAgents'));
    print '</div>';
    print '<div class="dtc-composer__editor">';
    $convEditor = new DolEditor('dtc_body', '', '', 320, 'dolibarr_notes', 'In', false, true, getDolGlobalString('FCKEDITOR_ENABLE_TICKET'), ROWS_9, '100%');
    $convEditor->Create();
    print '</div>';
    print '<div class="dtc-composer__attach">';
    print '<input type="file" class="dtc-file-input" multiple style="display:none;">';
    print '<button type="button" class="dtc-attach-btn"><i class="fas fa-paperclip"></i> ' . $langs->trans('AddFile') . '</button>';
    print '<span class="dtc-file-list"></span>';
    print '</div>';
    print '<div class="dtc-composer__foot">';
    print '<button type="button" class="dtc-composer__send" data-thread-send><i class="fas fa-paper-plane"></i> <span class="dtc-composer__send-label">' . $langs->trans($isPublicMode ? 'Send' : 'SaveNote') . '</span></button>';
    print '<span class="opacitymedium dtc-composer__hint"><kbd>Ctrl</kbd>+<kbd>Enter</kbd></span>';
    print '</div>';
    print '</form>';
}
print '</div>';

require __DIR__ . '/../../core/tpl/ticket/ticket_card_end.tpl.php';

// --- Modal of the quick event of Saturne, opened by the button it adds among the ones of the modules (#6173): it posts to
// the native card, which answers in JSON ---
$quickEventModal = dol_buildpath('/saturne/core/tpl/ticket/ticket_quick_event_modal.tpl.php');
if (is_file($quickEventModal) && is_file(dol_buildpath('/saturne/lib/ticket.lib.php'))) {
    dol_include_once('/saturne/lib/ticket.lib.php');
    if (saturne_ticket_can_add_quick_event($user, $object)) {
        $langs->load('saturne@saturne');
        $quickEventTypes = saturne_ticket_get_quick_event_types($langs);
        require $quickEventModal;
    }
}

// --- Modals adding a curative, corrective or preventive action (#5644, #6050) ---
// They post to the actions tab (view/ticket/ticket_actions.php), which creates the action as from its own form, the
// fields carry the same names, then comes back to this card
if (!empty($object->fk_project) && $permissionToAddAction) {
    $actionsFormUrl    = dol_buildpath('/digiriskdolibarr/view/ticket/ticket_actions.php', 1) . '?id=' . (int) $object->id;
    $actionsTagOptions = isModEnabled('category') ? digiriskdolibarr_get_action_tag_options($form) : [];

    foreach (digiriskdolibarr_ticket_action_sections() as $actionType => $actionSection) {
        print '<div class="wpeo-modal modal-flex modal-task dtc-action-modal" id="ticket_action_add_modal_' . $actionType . '">';
        print '<div class="modal-container wpeo-modal-event">';
        print '<form method="POST" action="' . dol_escape_htmltag($actionsFormUrl) . '">';
        print '<input type="hidden" name="token" value="' . newToken() . '">';
        print '<input type="hidden" name="action" value="addAction">';
        print '<input type="hidden" name="action_type" value="' . $actionType . '">';
        print '<input type="hidden" name="backtopage" value="' . dol_escape_htmltag($url_page_current . '?id=' . (int) $object->id) . '">';

        print '<div class="modal-header">';
        print '<h2 class="modal-title">' . $langs->trans($actionSection['addKey']) . '</h2>';
        print '<div class="modal-close"><i class="fas fa-times"></i></div>';
        print '</div>';

        print '<div class="modal-content">';
        print '<div class="dtc-action-modal__field">';
        print '<label for="action_label' . $actionType . '">' . $langs->trans('ActionLabel') . ' *</label>';
        print '<input type="text" id="action_label' . $actionType . '" name="action_label" required>';
        print '</div>';

        print '<div class="dtc-action-modal__row">';
        print '<div class="dtc-action-modal__field">';
        print '<label for="actionstart' . $actionType . '">' . $langs->trans('DateStart') . '</label>';
        print $form->selectDate(dol_now(), 'actionstart' . $actionType, 0, 0, 1, 'cardActionForm' . $actionType);
        print '</div>';
        print '<div class="dtc-action-modal__field">';
        print '<label for="actiondeadline' . $actionType . '">' . $langs->trans('ActionDeadline') . '</label>';
        print $form->selectDate('', 'actiondeadline' . $actionType, 0, 0, 1, 'cardActionForm' . $actionType);
        print '</div>';
        print '<div class="dtc-action-modal__field">';
        print '<label for="action_budget' . $actionType . '">' . $langs->trans('Budget') . '</label>';
        print '<input type="number" id="action_budget' . $actionType . '" name="action_budget" min="0" step="1">';
        print '</div>';
        print '</div>';

        print '<div class="dtc-action-modal__field">';
        print '<label for="assigned_user' . $actionType . '">' . $langs->trans('DigiriskActionAssignedTo') . '</label>';
        print $form->select_dolusers('', 'assigned_user' . $actionType, 1, null, 0, '', '', '0', 0, 0, '', 0, '', 'minwidth200 maxwidth300');
        print '</div>';

        if (isModEnabled('category')) {
            print '<div class="dtc-action-modal__field">';
            print '<label for="action_tags' . $actionType . '">' . $langs->trans('Categories') . '</label>';
            print $form->multiselectarray('action_tags' . $actionType, $actionsTagOptions, [], 0, 0, 'minwidth200', 0, '100%');
            print '</div>';
        }
        print '</div>';

        print '<div class="modal-footer">';
        print '<button type="submit" class="wpeo-button button-blue"><i class="fas fa-plus pictofixedwidth"></i>' . $langs->trans('Add') . '</button>';
        print '</div>';
        print '</form>';
        print '</div>';
        print '</div>';
    }
}

llxFooter();
$db->close();
