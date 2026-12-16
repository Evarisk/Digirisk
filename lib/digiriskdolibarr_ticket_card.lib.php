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
 * \file    lib/digiriskdolibarr_ticket_card.lib.php
 * \ingroup digiriskdolibarr
 * \brief   Functions of the Digirisk ticket card and of its tabs (#6173): access, tabs, recipients and sending of the
 *          mails, conversation
 */

/**
 * Pages of the Digirisk ticket card, by key of the native tab each one stands for
 *
 * @param  int   $ticketId Ticket ID
 * @return array           URL by tab key of ticket_prepare_head()
 */
function digiriskdolibarr_ticket_tab_urls(int $ticketId): array
{
    $pages = [
        'tabTicket'         => 'ticket_card.php',
        'contact'           => 'ticket_contact.php',
        'note'              => 'ticket_note.php',
        'tabTicketDocument' => 'ticket_document.php',
        'tabTicketLogs'     => 'ticket_agenda.php',
    ];

    $urls = [];
    foreach ($pages as $tabKey => $page) {
        $urls[$tabKey] = dol_buildpath('/digiriskdolibarr/view/ticket/' . $page, 1) . '?id=' . $ticketId;
    }

    return $urls;
}

/**
 * Lead the native tabs of a ticket to their Digirisk page: going through them keeps the same design and comes back to
 * the Digirisk card
 *
 * @param  array $head     Tabs of the ticket, from ticket_prepare_head()
 * @param  int   $ticketId Ticket ID
 * @return void
 */
function digiriskdolibarr_ticket_rewrite_tabs(array &$head, int $ticketId): void
{
    $urls = digiriskdolibarr_ticket_tab_urls($ticketId);
    foreach ($head as $key => $tab) {
        if (isset($urls[$tab[2] ?? ''])) {
            $head[$key][0] = $urls[$tab[2]];
        }
    }
}

/**
 * Tell whether the tickets are browsed with the Digirisk card: from the Digirisk menu, or from any other one once the
 * Digirisk card of a ticket has been opened or when the setup makes it the default one, until the Dolibarr card is asked
 * for (digiriskcard=0)
 *
 * @return bool
 */
function digiriskdolibarr_ticket_card_in_use(): bool
{
    if (isset($_SESSION['digiriskdolibarr_ticket_card'])) {
        return (bool) $_SESSION['digiriskdolibarr_ticket_card'];
    }

    return ($_SESSION['mainmenu'] ?? '') === 'digiriskdolibarr' || getDolGlobalInt('DIGIRISKDOLIBARR_TICKET_CARD_BY_DEFAULT') > 0;
}

/**
 * Tell whether the user manages the tickets of everybody: the right the core asks to see the tickets assigned to
 * somebody else (TICKET_LIMIT_VIEW_ASSIGNED_ONLY) and to reopen one
 *
 * @param  User $user User
 * @return bool
 */
function digiriskdolibarr_ticket_can_manage(User $user): bool
{
    // Dolibarr 24 made it an advanced right: writing is enough as long as the advanced rights are off
    if (version_compare(DOL_VERSION, '24.0.0-alpha', '>=')) {
        return (bool) (getDolGlobalString('MAIN_USE_ADVANCED_PERMS') ? $user->hasRight('ticket', 'manage_advance') : $user->hasRight('ticket', 'write'));
    }

    return (bool) $user->hasRight('ticket', 'manage');
}

/**
 * Tell whether the user may see a ticket, with the rules of the native ticket card
 *
 * @param  Ticket $ticket Ticket
 * @return bool
 */
function digiriskdolibarr_ticket_can_read(Ticket $ticket): bool
{
    global $user;

    if (!$user->hasRight('ticket', 'read') || $ticket->id <= 0) {
        return false;
    }
    if ($user->socid > 0) {
        return (int) $ticket->fk_soc === (int) $user->socid;
    }

    return !getDolGlobalString('TICKET_LIMIT_VIEW_ASSIGNED_ONLY') || (int) $ticket->fk_user_assign === (int) $user->id || digiriskdolibarr_ticket_can_manage($user);
}

/**
 * Refuse the page of a ticket to whoever may not see it, with the rules of the native ticket card
 *
 * @param  Ticket $ticket Ticket of the page
 * @return void
 */
function digiriskdolibarr_ticket_check_access(Ticket $ticket): void
{
    global $user;

    if (!$user->hasRight('ticket', 'read')) {
        accessforbidden();
    }
    if ($ticket->id <= 0) {
        accessforbidden('ErrorRecordNotFound');
    }

    restrictedArea($user, 'ticket', $ticket->id);

    if (!digiriskdolibarr_ticket_can_read($ticket)) {
        accessforbidden();
    }
}

/**
 * Bare address of a recipient written "Name <address>" or "address"
 *
 * @param  string $recipient Recipient
 * @return string            Address, empty when it is not a valid one
 */
function digiriskdolibarr_ticket_mail_address(string $recipient): string
{
    $recipient = trim($recipient);
    if (preg_match('/<([^<>]+)>\s*$/', $recipient, $matches)) {
        $recipient = trim($matches[1]);
    }

    return isValidEmail($recipient) ? $recipient : '';
}

/**
 * Recipients of the mail of a ticket, offered in the composer of its card: the ones the core gives it, and the other
 * addresses the fields suggest
 *
 * The mail goes to the contacts of the ticket, inside and outside, to whoever opened it and, when nobody outside is
 * known, to the third party. The current user never writes to themselves
 *
 * @param  Ticket $ticket Ticket
 * @return array          [to => [address => name], cc => [address => name], suggestions => [address => name]]
 */
function digiriskdolibarr_ticket_mail_recipients(Ticket $ticket): array
{
    global $db, $user;

    $recipients = ['to' => [], 'cc' => [], 'suggestions' => []];
    $ownAddress = dol_strtolower((string) $user->email);
    $add        = static function (string $target, string $recipient, string $name) use (&$recipients, $ownAddress): bool {
        $address = digiriskdolibarr_ticket_mail_address($recipient);
        if ($address === '' || dol_strtolower($address) === $ownAddress) {
            return false;
        }

        $knownAddresses = array_map('dol_strtolower', array_map('strval', array_keys($recipients[$target])));
        if (!in_array(dol_strtolower($address), $knownAddresses, true)) {
            $recipients[$target][$address] = trim($name) !== '' ? trim($name) : $address;
        }

        return true;
    };

    foreach ($ticket->getInfosTicketInternalContact(1) as $contact) {
        $add('to', (string) $contact['email'], $contact['firstname'] . ' ' . $contact['lastname']);
    }

    $hasOutsider = false;
    foreach ($ticket->getInfosTicketExternalContact(1) as $contact) {
        $hasOutsider = $add('to', (string) $contact['email'], $contact['firstname'] . ' ' . $contact['lastname']) || $hasOutsider;
    }
    $hasOutsider = $add('to', (string) ($ticket->origin_replyto ?: $ticket->origin_email), '') || $hasOutsider;

    $thirdparty = (int) $ticket->fk_soc > 0 && $ticket->fetch_thirdparty() > 0 ? $ticket->thirdparty : null;
    if ($thirdparty !== null && !$hasOutsider) {
        $add('to', (string) $thirdparty->email, (string) $thirdparty->name);
    }
    if (getDolGlobalString('TICKET_NOTIFICATION_ALSO_MAIN_ADDRESS')) {
        $add('to', getDolGlobalString('TICKET_NOTIFICATION_EMAIL_TO'), '');
    }
    foreach (explode(',', getDolGlobalString('TICKET_SEND_INTERNAL_CC')) as $recipient) {
        $add('cc', $recipient, '');
    }

    // The third party and its contacts first, then the colleagues
    if ($thirdparty !== null) {
        $add('suggestions', (string) $thirdparty->email, (string) $thirdparty->name);
        foreach ($thirdparty->thirdparty_and_contact_email_array() as $recipient) {
            $add('suggestions', (string) $recipient, (string) preg_replace('/<[^<>]*>\s*$/', '', (string) $recipient));
        }
    }
    $sql   = 'SELECT firstname, lastname, email FROM ' . MAIN_DB_PREFIX . 'user';
    $sql  .= " WHERE statut = 1 AND (fk_soc IS NULL OR fk_soc = 0) AND email <> '' AND entity IN (" . getEntity('user') . ')';
    $sql  .= $db->order('lastname,firstname', 'ASC,ASC');
    $resql = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $add('suggestions', (string) $obj->email, $obj->firstname . ' ' . $obj->lastname);
        }
        $db->free($resql);
    }

    return $recipients;
}

/**
 * Addresses, among the ones of a mail, of the active users of the company: their mail links to the ticket in Dolibarr,
 * the one of the others to the public interface
 *
 * @param  string[] $addresses Addresses
 * @return string[]            Addresses of users
 */
function digiriskdolibarr_ticket_internal_addresses(array $addresses): array
{
    global $db;

    if (empty($addresses)) {
        return [];
    }

    $escapedAddresses = [];
    foreach ($addresses as $address) {
        $escapedAddresses[] = "'" . $db->escape(dol_strtolower($address)) . "'";
    }

    $sql   = 'SELECT LOWER(email) as email FROM ' . MAIN_DB_PREFIX . 'user';
    $sql  .= ' WHERE statut = 1 AND (fk_soc IS NULL OR fk_soc = 0) AND entity IN (' . getEntity('user') . ')';
    $sql  .= ' AND LOWER(email) IN (' . implode(',', $escapedAddresses) . ')';
    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        return [];
    }

    $userAddresses = [];
    while ($obj = $db->fetch_object($resql)) {
        $userAddresses[] = $obj->email;
    }
    $db->free($resql);

    return array_values(array_filter($addresses, static function (string $address) use ($userAddresses): bool {
        return in_array(dol_strtolower($address), $userAddresses, true);
    }));
}

/**
 * Language of the mails of a ticket: the one of its third party, as on the native ticket card
 *
 * @param  Ticket    $ticket Ticket
 * @return Translate         Language
 */
function digiriskdolibarr_ticket_mail_langs(Ticket $ticket): Translate
{
    global $conf, $langs;

    if (!getDolGlobalInt('MAIN_MULTILANGS') || (int) $ticket->fk_soc <= 0 || $ticket->fetch_thirdparty() <= 0 || empty($ticket->thirdparty->default_lang)) {
        return $langs;
    }

    $outputLangs = new Translate('', $conf);
    $outputLangs->setDefaultLang($ticket->thirdparty->default_lang);
    $outputLangs->loadLangs(['main', 'other', 'ticket', 'digiriskdolibarr@digiriskdolibarr']);

    return $outputLangs;
}

/**
 * Values of the variables Digirisk offers to the mail templates of a ticket, in the mail of its declaration (#5282) as
 * in the ones sent from its card (#6186)
 *
 * The __TICKET_* keys are the ones of the core, completed by the fields of the declaration form. The GP/UT is a
 * chkbxlst: a declaration may carry several ones, all of them are given
 *
 * @param  CommonObject $ticket      Ticket
 * @param  Translate    $outputLangs Language of the mail
 * @return array                     Value by variable
 */
function digiriskdolibarr_ticket_declaration_substitutions(CommonObject $ticket, Translate $outputLangs): array
{
    global $db;

    require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';
    require_once __DIR__ . '/digiriskdolibarr_ticket.lib.php';
    require_once __DIR__ . '/../class/digiriskelement.class.php';

    $elementLabels = [];
    foreach (digiriskdolibarr_ticket_service_ids($ticket) as $elementId) {
        // A new object for each element: a failed fetch leaves the data of the previous one
        $digiriskElement = new DigiriskElement($db);
        if ($digiriskElement->fetch($elementId) > 0) {
            $elementLabels[] = $digiriskElement->ref . ' - ' . $digiriskElement->label;
        }
    }

    $lastname  = (string) ($ticket->array_options['options_digiriskdolibarr_ticket_lastname'] ?? '');
    $firstname = (string) ($ticket->array_options['options_digiriskdolibarr_ticket_firstname'] ?? '');

    // The form asks for the time, which matters for a serious and imminent danger (#5628). Left empty it comes as 00:00,
    // which is no time of declaration: only the day is given then. tzuserrel: the card may send the mail months later, in
    // the other time of the year
    $date       = $ticket->array_options['options_digiriskdolibarr_ticket_date'] ?? 0;
    $dateFormat = !empty($date) && dol_print_date($date, '%H:%M', 'tzuserrel') == '00:00' ? 'daytext' : 'dayhourtext';

    // Tags of the ticket, the name of its register among them: __TICKET_CATEGORY__ of the core is the dictionary of the
    // ticket categories. containing() answers -1 on a SQL error
    $category = new Categorie($db);
    $tags     = $category->containing($ticket->id, Categorie::TYPE_TICKET, 'label');

    return [
        '__TICKET_REF__'              => (string) $ticket->ref,
        '__TICKET_TRACK_ID__'         => (string) $ticket->track_id,
        '__TICKET_SUBJECT__'          => (string) $ticket->subject,
        '__TICKET_MESSAGE__'          => (string) $ticket->message,
        '__TICKET_DIGIRISK_ELEMENT__' => implode(', ', $elementLabels),
        '__TICKET_DECLARANT__'        => trim(dol_strtoupper($lastname) . ' ' . $firstname),
        '__TICKET_DECLARATION_DATE__' => !empty($date) ? dol_print_date($date, $dateFormat, 'tzuserrel', $outputLangs) : '',
        '__TICKET_LOCATION__'         => (string) ($ticket->array_options['options_digiriskdolibarr_ticket_location'] ?? ''),
        '__TICKET_TAGS__'             => is_array($tags) ? implode(', ', $tags) : '',
        '__TICKET_MANAGEMENT_URL__'   => dol_buildpath('/digiriskdolibarr/view/ticket/ticket_card.php', 2) . '?id=' . $ticket->id,
    ];
}

/**
 * Values of the substitution variables (__REF__, __TICKET_SUBJECT__...) in the mails of a ticket
 *
 * @param  Ticket    $ticket      Ticket
 * @param  Translate $outputLangs Language of the mail
 * @return array                  Value by variable
 */
function digiriskdolibarr_ticket_mail_substitutions(Ticket $ticket, Translate $outputLangs): array
{
    if (!is_object($ticket->thirdparty)) {
        $ticket->fetch_thirdparty();
    }
    $substitutions = getCommonSubstitutionArray($outputLangs, 0, ['objectamount'], $ticket);
    complete_substitutions_array($substitutions, $outputLangs, $ticket);

    // Without a value the core leaves the name of the variable in the text, a ticket without third party for instance
    foreach (array_keys(getCommonSubstitutionArray($outputLangs, 1, ['objectamount'], $ticket)) as $variable) {
        if (!isset($substitutions[$variable]) && !isset($substitutions[$variable . '@lazyload'])) {
            $substitutions[$variable] = '';
        }
    }

    if (empty($ticket->array_options)) {
        $ticket->fetch_optionals();
    }
    $substitutions = array_merge($substitutions, digiriskdolibarr_ticket_declaration_substitutions($ticket, $outputLangs));

    // The mails are in HTML, the signature of a user may be plain text
    if (isset($substitutions['__USER_SIGNATURE__']) && !dol_textishtml($substitutions['__USER_SIGNATURE__'])) {
        $substitutions['__USER_SIGNATURE__'] = dol_nl2br($substitutions['__USER_SIGNATURE__']);
    }

    return $substitutions;
}

/**
 * Text of a mail setting of the tickets (introduction, signature), in HTML with its variables replaced
 *
 * @param  string $constName     Setting
 * @param  array  $substitutions Value by variable
 * @return string                HTML, empty when the setting is
 */
function digiriskdolibarr_ticket_mail_setting(string $constName, array $substitutions): string
{
    $text = trim(make_substitutions(getDolGlobalString($constName), $substitutions));

    return dol_textishtml($text) ? $text : dol_nl2br($text);
}

/**
 * Mail templates of the tickets the user may use
 *
 * @param  Translate $outputLangs Language of the mail
 * @return array                  [id => label]
 */
function digiriskdolibarr_ticket_mail_template_list(Translate $outputLangs): array
{
    global $db, $user;

    require_once DOL_DOCUMENT_ROOT . '/core/class/html.formmail.class.php';

    $formMail = new FormMail($db);
    if ($formMail->fetchAllEMailTemplate('ticket_send', $user, $outputLangs) < 0) {
        dol_syslog(__FUNCTION__ . ' ' . $formMail->error, LOG_ERR);
        return [];
    }

    $templates = [];
    foreach ($formMail->lines_model as $template) {
        $templates[(int) $template->id] = digiriskdolibarr_mail_template_label((string) $template->label);
    }

    return $templates;
}

/**
 * Mail template of the tickets, its variables replaced by the values of the ticket
 *
 * @param  Ticket     $ticket     Ticket
 * @param  int        $templateId Template, 0 for the one marked as default, if any
 * @return array|null             [id, subject, body, cc], null when there is none
 */
function digiriskdolibarr_ticket_mail_template(Ticket $ticket, int $templateId): ?array
{
    global $db, $user;

    require_once DOL_DOCUMENT_ROOT . '/core/class/html.formmail.class.php';

    $outputLangs = digiriskdolibarr_ticket_mail_langs($ticket);
    $formMail    = new FormMail($db);
    $template    = $formMail->getEMailTemplate($db, 'ticket_send', $user, $outputLangs, $templateId, 1, '', $templateId > 0 ? -1 : 1);

    // Without any match, the core answers a generic message that carries no id
    if (!is_object($template) || empty($template->id)) {
        return null;
    }

    $substitutions = digiriskdolibarr_ticket_mail_substitutions($ticket, $outputLangs);
    $body          = make_substitutions(str_replace('\n', "\n", (string) $template->content), $substitutions);

    $ccAddresses = [];
    foreach (explode(',', (string) $template->email_tocc) as $recipient) {
        $address = digiriskdolibarr_ticket_mail_address(make_substitutions($recipient, $substitutions));
        if ($address !== '') {
            $ccAddresses[] = $address;
        }
    }

    return [
        'id'      => (int) $template->id,
        'subject' => trim(make_substitutions((string) $template->topic, $substitutions)),
        'body'    => dol_textishtml($body) ? $body : dol_nl2br($body),
        'cc'      => $ccAddresses,
    ];
}

/**
 * Send the mail of a message of the conversation, then record on the message what was sent
 *
 * The users of the company and the others get a mail of their own, as from the native ticket card: the first ones with
 * a link to the ticket in Dolibarr, the others with the link to the public interface when the setting asks for it. The
 * copy goes with the mail to the others
 *
 * @param  Ticket $ticket    Ticket
 * @param  int    $messageId Event of the message
 * @param  array  $mail      [subject, body, to => string[], cc => string[], files => string[] (paths), mimes => string[], names => string[], hasTemplate => bool]
 * @return array             [sent => int (number of recipients served), errors => string[]]
 */
function digiriskdolibarr_ticket_send_message(Ticket $ticket, int $messageId, array $mail): array
{
    global $db, $langs, $mysoc;

    $outputLangs   = digiriskdolibarr_ticket_mail_langs($ticket);
    $substitutions = digiriskdolibarr_ticket_mail_substitutions($ticket, $outputLangs);
    $from          = getDolGlobalString('TICKET_NOTIFICATION_EMAIL_FROM');
    $replyTo       = getDolGlobalString('TICKET_NOTIFICATION_EMAIL_REPLYTO');
    $subject       = $mail['subject'];
    if ($subject === '') {
        $subject = '[' . getDolGlobalString('MAIN_APPLICATION_TITLE', (string) $mysoc->name) . ' - ' . $outputLangs->transnoentities('Ticket') . ' #' . $ticket->track_id . '] ' . $outputLangs->transnoentities('TicketNewMessage');
    }

    // The introduction stands above a raw message: a template brings its own, both made two greetings in a row (#5281)
    $introduction = $mail['hasTemplate'] ? '' : digiriskdolibarr_ticket_mail_setting('TICKET_MESSAGE_MAIL_INTRO', $substitutions);
    $signature    = digiriskdolibarr_ticket_mail_setting('TICKET_MESSAGE_MAIL_SIGNATURE', $substitutions);
    $buildBody    = static function (string $link) use ($introduction, $mail, $signature): string {
        $parts = array_filter([$introduction, $mail['body'], $link, $signature], static function (string $part): bool {
            return $part !== '';
        });

        return implode('<br><br>', $parts);
    };

    $internalTo = digiriskdolibarr_ticket_internal_addresses($mail['to']);
    $externalTo = array_values(array_diff($mail['to'], $internalTo));
    $parts      = [];
    if (!empty($externalTo)) {
        $publicLink = '';
        if (getDolGlobalInt('TICKET_INCLUDE_LINK_TO_PUBLIC_INTERFACE_IN_MESSAGE') && getDolGlobalInt('TICKET_ENABLE_PUBLIC_INTERFACE')) {
            $publicUrl  = getDolGlobalString('TICKET_URL_PUBLIC_INTERFACE');
            $publicUrl  = ($publicUrl !== '' ? rtrim($publicUrl, '/') . '/view.php' : dol_buildpath('/public/ticket/view.php', 2)) . '?track_id=' . urlencode($ticket->track_id);
            $publicLink = $outputLangs->transnoentities('TicketNewEmailBodyInfosTrackUrlCustomer') . ' : <a href="' . dol_escape_htmltag($publicUrl) . '">' . $ticket->track_id . '</a>';
        }
        $parts[] = ['to' => $externalTo, 'cc' => $mail['cc'], 'body' => $buildBody($publicLink)];
    }
    if (!empty($internalTo)) {
        $cardUrl = dol_buildpath('/digiriskdolibarr/view/ticket/ticket_card.php', 2) . '?id=' . (int) $ticket->id;
        $parts[] = [
            'to'   => $internalTo,
            'cc'   => empty($externalTo) ? $mail['cc'] : [],
            'body' => $buildBody($langs->transnoentities('TicketNotificationEmailBodyInfosTrackUrlinternal') . ' : <a href="' . $cardUrl . '">' . $ticket->ref . '</a>'),
        ];
    }

    // The core leaves the result of each sending in the messages of the next page: taken back for the answer of the card
    $pendingEvents = $_SESSION['dol_events'] ?? null;
    unset($_SESSION['dol_events']);

    $sent       = 0;
    $mailMsgIds = [];
    foreach ($parts as $part) {
        // A ticket of its own for each sending: the id of the mail sent takes the place of the one it replies to
        $sender = new Ticket($db);
        $sender->fetch($ticket->id);
        if ($sender->sendTicketMessageByEmail($subject, $part['body'], 0, $part['to'], $mail['files'], $mail['mimes'], $mail['names'], $part['cc'], $from, $replyTo)) {
            $sent        += count($part['to']);
            $mailMsgIds[] = (string) $sender->email_msgid;
        }
    }

    $errors = [];
    foreach (['errors', 'warnings'] as $eventType) {
        foreach ($_SESSION['dol_events'][$eventType] ?? [] as $eventMessage) {
            $errors[] = dol_string_nohtmltag((string) $eventMessage);
        }
    }
    unset($_SESSION['dol_events']);
    if ($pendingEvents !== null) {
        $_SESSION['dol_events'] = $pendingEvents;
    }

    if ($sent > 0) {
        $mailFields = [
            'email_msgid'   => $mailMsgIds[0],
            'email_subject' => $subject,
            'email_from'    => $from,
            'email_to'      => implode(',', $mail['to']),
            'email_tocc'    => implode(',', $mail['cc']),
            'reply_to'      => $replyTo,
        ];

        $updates = [];
        foreach ($mailFields as $field => $value) {
            $updates[] = $field . " = '" . $db->escape(dol_substr($value, 0, 255)) . "'";
        }
        if (!$db->query('UPDATE ' . MAIN_DB_PREFIX . 'actioncomm SET ' . implode(', ', $updates) . ' WHERE id = ' . $messageId)) {
            dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        }

        // Shown by the list of the tickets, where the delay since the last answer turns to a warning
        $ticket->setValueFrom('date_last_msg_sent', dol_now(), '', null, 'date');
    } elseif (!$db->query('UPDATE ' . MAIN_DB_PREFIX . "actioncomm SET code = 'TICKET_MSG' WHERE id = " . $messageId)) {
        // Recorded as sent by mail before the sending: it stays a message of the conversation
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
    }

    return ['sent' => $sent, 'errors' => array_values(array_unique($errors))];
}

/**
 * Keep the files sent with a message of the conversation: moved to the files of the ticket, indexed with their message
 *
 * @param  Ticket $ticket    Ticket
 * @param  int    $messageId Event of the message
 * @return array             [paths => string[], mimes => string[], names => string[]]
 */
function digiriskdolibarr_ticket_attach_uploads(Ticket $ticket, int $messageId): array
{
    global $conf, $db, $user;

    $uploads = ['paths' => [], 'mimes' => [], 'names' => []];
    if (empty($_FILES['files']['name'])) {
        return $uploads;
    }

    require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
    require_once DOL_DOCUMENT_ROOT . '/ecm/class/ecmfiles.class.php';

    $ticketDir = $conf->ticket->dir_output . '/' . dol_sanitizeFileName($ticket->ref);
    // Directory of the index, below the one of the data: the tickets of another entity are not filed under "ticket"
    $indexDir  = trim((string) preg_replace('/^' . preg_quote(DOL_DATA_ROOT, '/') . '/', '', $ticketDir), '/\\');
    $fileTmps  = (array) $_FILES['files']['tmp_name'];
    dol_mkdir($ticketDir);

    foreach ((array) $_FILES['files']['name'] as $index => $fileName) {
        $safeName = dol_sanitizeFileName((string) $fileName);
        $filePath = $ticketDir . '/' . $safeName;
        if ($safeName === '' || empty($fileTmps[$index]) || dol_move_uploaded_file($fileTmps[$index], $filePath, 1) !== 1) {
            dol_syslog(__FUNCTION__ . ' file not kept: ' . $safeName, LOG_WARNING);
            continue;
        }

        $uploads['paths'][] = $filePath;
        $uploads['mimes'][] = dol_mimetype($filePath);
        $uploads['names'][] = $safeName;

        // Label is NOT NULL: the core fills it with the checksum of the file (addFileIntoDatabaseIndex()). Without it the
        // index was never created, and the message lost its files on reload (#5568)
        $checksum = (string) md5_file(dol_osencode($filePath));
        $ecmFile  = new EcmFiles($db);
        // A file uploaded under the name of a file of the ticket replaces it: its index already exists
        if ($ecmFile->fetch(0, '', $indexDir . '/' . $safeName) > 0) {
            $ecmFile->label     = $checksum;
            $ecmFile->agenda_id = $messageId;
            $result             = $ecmFile->update($user);
        } else {
            $ecmFile->filepath        = $indexDir;
            $ecmFile->filename        = $safeName;
            $ecmFile->fullpath_orig   = $safeName;
            $ecmFile->label           = $checksum;
            $ecmFile->gen_or_uploaded = 'uploaded';
            $ecmFile->entity          = $conf->entity;
            $ecmFile->src_object_type = 'ticket';
            $ecmFile->src_object_id   = (int) $ticket->id;
            $ecmFile->agenda_id       = $messageId;
            $result                   = $ecmFile->create($user);
        }
        if ($result <= 0) {
            dol_syslog(__FUNCTION__ . ' index failed for ' . $filePath . ': ' . implode(', ', $ecmFile->errors), LOG_WARNING);
        }
    }

    return $uploads;
}

/**
 * Keep the reading date of a ticket in line with the status it is moved to by hand, as Dolibarr 24 does: a ticket that
 * leaves "Not read" has been read, one that gets back to it has not
 *
 * @param  Ticket $ticket    Ticket
 * @param  int    $newStatus Status the ticket is moved to
 * @return void
 */
function digiriskdolibarr_ticket_sync_read_date(Ticket $ticket, int $newStatus): void
{
    global $db;

    if ($newStatus === Ticket::STATUS_NOT_READ) {
        $set = 'date_read = NULL WHERE rowid = ' . (int) $ticket->id;
    } else {
        $set = "date_read = '" . $db->idate(dol_now()) . "' WHERE date_read IS NULL AND rowid = " . (int) $ticket->id;
    }
    if (!$db->query('UPDATE ' . MAIN_DB_PREFIX . 'ticket SET ' . $set)) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
    }
}

/**
 * Buttons the other modules add to the native ticket card (quick event of Saturne, proposal of GMAO...)
 *
 * They print them for that card, whose address they lead back to: the hook runs under it
 *
 * @param  Ticket $ticket Ticket
 * @return string         HTML, empty when no module adds any
 */
function digiriskdolibarr_ticket_module_buttons(Ticket $ticket): string
{
    global $db;

    require_once DOL_DOCUMENT_ROOT . '/core/class/hookmanager.class.php';

    // A manager of its own: the hooks of the page are not those of the native card
    $hookManager = new HookManager($db);
    $hookManager->initHooks(['ticketcard', 'globalcard']);

    $parameters = ['digiriskTicketCard' => 1];
    $hookAction = '';
    $currentUrl = $_SERVER['PHP_SELF'];

    ob_start();
    $_SERVER['PHP_SELF'] = DOL_URL_ROOT . '/ticket/card.php';
    $result              = $hookManager->executeHooks('addMoreActionsButtons', $parameters, $ticket, $hookAction);
    $_SERVER['PHP_SELF'] = $currentUrl;
    $buttons             = (string) ob_get_clean();

    if ($result < 0) {
        setEventMessages($hookManager->error, $hookManager->errors, 'errors');
    }

    return $buttons . $hookManager->resPrint;
}

/**
 * Move the ticket on once it has been answered, as the native ticket card does: to the status of the setting
 * TICKET_SET_STATUS_ON_ANSWER or, without it, to "In progress" when it was not started yet
 *
 * @param  Ticket $ticket Ticket answered
 * @param  User   $user   User who answers
 * @return bool           True when the status changed
 */
function digiriskdolibarr_ticket_set_answered(Ticket $ticket, User $user): bool
{
    global $db;

    $answered = new Ticket($db);
    if (!empty($user->socid) || $answered->fetch($ticket->id) <= 0 || (int) $answered->status >= Ticket::STATUS_CLOSED) {
        return false;
    }

    $newStatus = getDolGlobalInt('TICKET_SET_STATUS_ON_ANSWER', -1);
    if ($newStatus < 0) {
        $newStatus = max((int) $answered->status, Ticket::STATUS_IN_PROGRESS);
    }

    if ($newStatus === (int) $answered->status || $answered->setStatut($newStatus, null, '', 'TICKET_MODIFY') <= 0) {
        return false;
    }
    digiriskdolibarr_ticket_sync_read_date($answered, $newStatus);

    return true;
}

/**
 * Text of a mail recorded by the email collector: its note holds the headers of the mail, its text, then its raw headers
 *
 * @param  string $note Note of the event
 * @return string       Text of the mail, the whole note when it is not built that way
 */
function digiriskdolibarr_ticket_collected_mail_text(string $note): string
{
    $lineBreak = '(?:\r?\n|<br\s*\/?>)';
    $parts     = preg_split('/' . $lineBreak . '\s*-----\s*' . $lineBreak . '/i', $note, 2);
    $text      = preg_split('/(?:^|' . $lineBreak . ')\s*----- Header/i', $parts[1] ?? $note, 2)[0];

    return trim((string) $text);
}

/**
 * Files of the messages of a ticket, with the link that opens each one
 *
 * @param  Ticket $ticket     Ticket
 * @param  int[]  $messageIds Events of the messages
 * @return array              [event => [[name => string, url => string], ...]]
 */
function digiriskdolibarr_ticket_message_files(Ticket $ticket, array $messageIds): array
{
    global $conf, $db;

    if (empty($messageIds)) {
        return [];
    }

    $sql   = 'SELECT agenda_id, filename FROM ' . MAIN_DB_PREFIX . 'ecm_files';
    $sql  .= ' WHERE agenda_id IN (' . implode(',', array_map('intval', $messageIds)) . ')';
    $sql  .= $db->order('position,rowid', 'ASC,ASC');
    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        return [];
    }

    $files     = [];
    $ticketRef = dol_sanitizeFileName($ticket->ref);
    while ($obj = $db->fetch_object($resql)) {
        // The index of a file outlives it when it was removed from the directory itself
        if (!dol_is_file($conf->ticket->dir_output . '/' . $ticketRef . '/' . $obj->filename)) {
            continue;
        }
        $files[(int) $obj->agenda_id][] = [
            'name' => $obj->filename,
            'url'  => DOL_URL_ROOT . '/document.php?modulepart=ticket&entity=' . (int) $conf->entity . '&attachment=0&file=' . urlencode($ticketRef . '/' . $obj->filename),
        ];
    }
    $db->free($resql);

    return $files;
}

/**
 * Conversation of a ticket, oldest first: its initial message, the messages of both sides, the mails recorded by the
 * email collector, and one line for each other event
 *
 * @param  Ticket     $ticket Ticket
 * @return stdClass[]         Messages (kind message), as digiriskdolibarr_ticket_conversation_bubble() takes them, and events (kind event, with their text and their date ts)
 */
function digiriskdolibarr_ticket_thread(Ticket $ticket): array
{
    global $db, $langs, $user;

    require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';

    $items = [];
    if (!empty($ticket->message)) {
        $creator = new User($db);
        if ((int) $ticket->fk_user_create > 0) {
            $creator->fetch((int) $ticket->fk_user_create);
        }
        $hasCreator = $creator->id > 0;

        $item            = new stdClass();
        $item->kind      = 'message';
        $item->id        = 0;
        $item->type      = 'initial';
        $item->mine      = false;
        $item->author    = ($hasCreator ? ($creator->getFullName($langs) ?: $creator->login) : (string) $ticket->origin_email) ?: $langs->trans('Unknown');
        $item->av_uid    = $hasCreator ? (int) $creator->id : 0;
        $item->av_first  = (string) ($hasCreator ? $creator->firstname : $ticket->origin_email);
        $item->av_last   = (string) $creator->lastname;
        $item->av_login  = (string) $creator->login;
        $item->av_photo  = (string) $creator->photo;
        $item->ts        = (int) $ticket->datec;
        $item->subject   = '';
        $item->body_html = dolPrintHTML((string) $ticket->message);
        $item->sent_mail = false;
        $item->to        = [];
        $item->cc        = [];
        $items[]         = $item;
    }

    $sql  = 'SELECT a.id, a.code, a.label, a.note as note_private, a.datep, a.fk_user_author, a.email_from, a.email_to, a.email_tocc, a.email_subject,';
    $sql .= ' u.firstname, u.lastname, u.login, u.photo';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'actioncomm as a';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'user as u ON u.rowid = a.fk_user_author';
    $sql .= ' WHERE a.fk_element = ' . (int) $ticket->id . " AND a.elementtype = 'ticket'";
    // The private messages are not for the customer
    if (!empty($user->socid)) {
        $sql .= " AND a.code NOT LIKE '%PRIVATE%'";
    }
    $sql  .= $db->order('a.datep,a.id', 'ASC,ASC');
    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        return $items;
    }

    $messageIds = [];
    while ($obj = $db->fetch_object($resql)) {
        $code = (string) $obj->code;
        // Already there as the initial message
        if ($code === 'AC_TICKET_CREATE') {
            continue;
        }

        $item     = new stdClass();
        $item->ts = (int) $db->jdate($obj->datep);
        $userName = trim($obj->firstname . ' ' . $obj->lastname) ?: (string) $obj->login;
        $isMail   = in_array($code, ['AC_EMAIL_IN', 'AC_EMAIL'], true);
        if (strpos($code, 'TICKET_MSG') !== 0 && !$isMail) {
            $item->kind = 'event';
            $item->text = ($obj->label ?: $code) . ($userName !== '' ? ' · ' . $userName : '') . ' · ' . dol_print_date($item->ts, 'dayhour', 'tzuser');
            $items[]    = $item;
            continue;
        }

        // The author of a mail received is the user of the collector, a message of the public interface has none: both
        // are signed by their address
        $isPrivate  = strpos($code, 'PRIVATE') !== false;
        $hasUser    = $code !== 'AC_EMAIL_IN' && (int) $obj->fk_user_author > 0;
        $senderName = trim((string) $obj->email_from, " \"'");
        $recipients = !empty($obj->email_to) ? explode(',', (string) $obj->email_to) : [];

        $item->kind      = 'message';
        $item->id        = (int) $obj->id;
        $item->type      = $code === 'AC_EMAIL_IN' ? 'received' : ($isPrivate ? 'internal' : 'public');
        $item->mine      = !$isMail && (int) $obj->fk_user_author === (int) $user->id;
        $item->author    = ($hasUser ? $userName : $senderName) ?: $langs->trans('Unknown');
        $item->av_uid    = $hasUser ? (int) $obj->fk_user_author : 0;
        $item->av_first  = $hasUser ? (string) $obj->firstname : ltrim($senderName, '<');
        $item->av_last   = $hasUser ? (string) $obj->lastname : '';
        $item->av_login  = $hasUser ? (string) $obj->login : '';
        $item->av_photo  = $hasUser ? (string) $obj->photo : '';
        $item->subject   = (string) ($isMail && !empty($obj->email_subject) ? $obj->email_subject : $obj->label);
        $item->body_html = dolPrintHTML($isMail ? digiriskdolibarr_ticket_collected_mail_text((string) $obj->note_private) : (string) $obj->note_private);
        $item->sent_mail = $code === 'AC_EMAIL' || strpos($code, 'SENTBYMAIL') !== false;
        $item->to        = $isPrivate ? [] : $recipients;
        $item->cc        = !$isPrivate && !empty($obj->email_tocc) ? explode(',', (string) $obj->email_tocc) : [];
        $item->mentions  = $isPrivate ? $recipients : [];
        $items[]         = $item;
        $messageIds[]    = $item->id;
    }
    $db->free($resql);

    $messageFiles = digiriskdolibarr_ticket_message_files($ticket, $messageIds);
    foreach ($items as $item) {
        if ($item->kind === 'message') {
            $item->files = $messageFiles[$item->id] ?? [];
        }
    }

    return $items;
}
