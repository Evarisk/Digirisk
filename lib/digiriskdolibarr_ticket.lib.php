<?php
/* Copyright (C) 2021-2023 EVARISK <technique@evarisk.com>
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
 * \file    lib/digiriskdolibarr_ticket.lib.php
 * \ingroup digiriskdolibarr
 * \brief   Library files with common functions for Ticket
 */
include_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';
require_once __DIR__ . '/digiriskdolibarr_ticket_card.lib.php';

/**
 * Create category
 *
 * @param	Categorie 	$category Category
 * @return 	string		Success or fail
 */
function createTicketCategory($label, $description, $color, $visible, $type, $fk_parent = 0, $photo_name = '')
{
	global $db, $user, $conf, $langs;
	$upload_dir = $conf->categorie->multidir_output[$conf->entity?:1];

	$category     = new Categorie($db);

	$category->label       = $label;
	$category->description = $description;
	$category->color       = $color;
	$category->visible     = $visible;
	$category->type        = $type;
	$category->fk_parent   = $fk_parent;
	$result                = $category->create($user);

	if ($result < 0) {
		return 0;
	}

	if (dol_strlen($photo_name) > 0) {
		global $maxwidthmini, $maxheightmini, $maxwidthsmall, $maxheightsmall;

		$dir = $upload_dir . '/' . get_exdir($result, 2, 0, 0, $category, 'category') . $result . "/";
		$dir .= "photos/";
		if (!file_exists($dir)) {
			dol_mkdir($dir);
		}
		$origin_file = '../../img/picto_tickets/'.$photo_name;
		dol_copy($origin_file, $dir . $photo_name);
		vignette($dir . $photo_name, $maxwidthsmall, $maxheightsmall, '_small', 50, "thumbs");
		vignette($dir . $photo_name, $maxwidthmini, $maxheightmini, '_mini', 50, "thumbs");
	}
	return $result;
}

/**
 * Prepare ticket card header — issue #4443.
 *
 * Reuses the native Dolibarr ticket tabs (so the Digirisk hook tabs stay) but leads each
 * of them to its Digirisk page (#6173). This keeps navigation inside the custom UI instead
 * of falling back to native Dolibarr.
 *
 * @param  Ticket $object Ticket object
 * @return array          Array of tabs
 */
function digiriskdolibarr_ticket_prepare_head(Ticket $object): array
{
    require_once DOL_DOCUMENT_ROOT . '/core/lib/ticket.lib.php';

    $head = ticket_prepare_head($object);
    digiriskdolibarr_ticket_rewrite_tabs($head, (int) $object->id);

    return $head;
}

/**
 * Return the ticket a task belongs to: the one of the parent task "TKP-<ref>" (#4881), the task itself or one it hangs
 * under, directly or through the container of an action (#5549)
 *
 * @param  DoliDB      $db   Database handler
 * @param  Task        $task Task
 * @return Ticket|null       Ticket, null when the task belongs to none
 */
function digiriskdolibarr_ticket_get_task_ticket(DoliDB $db, Task $task): ?Ticket
{
    require_once DOL_DOCUMENT_ROOT . '/ticket/class/ticket.class.php';

    // The parent task is at most three levels up, above the container of an action and the action itself
    $ref          = (string) $task->ref;
    $parentTaskId = (int) $task->fk_task_parent;
    for ($level = 0; $level < 4; $level++) {
        if (strpos($ref, 'TKP-') === 0) {
            $ticket = new Ticket($db);
            // The parent task lives in the project of its ticket, see digiriskdolibarr_ticket_get_parent_task()
            if ($ticket->fetch(0, substr($ref, 4)) > 0 && (int) $ticket->fk_project == (int) $task->fk_project) {
                return $ticket;
            }
            return null;
        }
        if ($parentTaskId <= 0) {
            return null;
        }

        $resql = $db->query('SELECT ref, fk_task_parent FROM ' . MAIN_DB_PREFIX . 'projet_task WHERE rowid = ' . $parentTaskId);
        $obj   = $resql ? $db->fetch_object($resql) : null;
        if (empty($obj)) {
            return null;
        }
        $ref          = (string) $obj->ref;
        $parentTaskId = (int) $obj->fk_task_parent;
    }

    return null;
}

/**
 * Flatten a field value into the one-line, tag-free text used by the traceability log.
 *
 * @param  mixed $value Raw value (may be HTML, an array, a null or a scalar)
 * @return string       Single-line text, or the translated "None" when empty
 */
function digiriskdolibarr_ticket_log_value($value): string
{
    global $langs;

    if (is_array($value)) {
        $value = implode(', ', $value);
    }

    $text = trim(preg_replace('/\s+/', ' ', dol_string_nohtmltag((string) $value)));

    return $text !== '' ? $text : $langs->transnoentities('None');
}

/**
 * Log a ticket modification as an automatic agenda event — issue #4885.
 *
 * The event is written by hand rather than left to the native TICKET_MODIFY trigger: that
 * trigger only fires when the matching MAIN_AGENDA_ACTIONAUTO_* option is on, and it never
 * says which field changed. The ActionComm is attached to the ticket, so it shows up both in
 * the "5 derniers événements" widget and in the card conversation timeline.
 *
 * @param  Ticket $ticket       Ticket the change belongs to
 * @param  string $label        Short event title (actioncomm.label, shown in the widget)
 * @param  string $note         Full detail (actioncomm.note_private); falls back to $label
 * @param  string $constName    Constant gating the log; an empty name always logs
 * @param  int    $constDefault Value assumed when the constant has never been set
 * @return int                  <0 KO, 0 not logged, >0 id of the created event
 */
function digiriskdolibarr_ticket_log_event(Ticket $ticket, string $label, string $note = '', string $constName = '', int $constDefault = 1): int
{
    global $db, $user;

    if (empty($ticket->id) || trim($label) === '') {
        return 0;
    }
    if ($constName !== '' && getDolGlobalInt($constName, $constDefault) <= 0) {
        return 0;
    }

    require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';

    $actioncomm = new ActionComm($db);
    $actioncomm->type_code = 'AC_OTH_AUTO';
    $actioncomm->code      = 'AC_TICKET_MODIFY';
    // actioncomm.label is a varchar(255): keep the title short, the full detail lives in the note.
    $actioncomm->label        = dol_trunc($label, 250);
    $actioncomm->note_private = $note !== '' ? $note : $label;
    $actioncomm->fk_element   = $ticket->id;
    $actioncomm->elementtype  = 'ticket';
    $actioncomm->fk_project   = (int) ($ticket->fk_project ?? 0);
    $actioncomm->socid        = (int) ($ticket->socid ?? 0);
    $actioncomm->datep        = dol_now();
    $actioncomm->userownerid  = $user->id;
    $actioncomm->percentage   = -1;

    return $actioncomm->create($user);
}

/**
 * Resolve a ticket extrafield's translated label and printable value for the traceability log.
 *
 * Ids stored by sellist/chkbxlst/link fields (GP/UT, …) are resolved to their human label, and
 * timestamps to a formatted date, so the history reads "GP/UT : GP1 - Siège → GP4 - Atelier"
 * instead of "12 → 15".
 *
 * @param  string $key   Extrafield key, without the "options_" prefix
 * @param  mixed  $value Raw stored value
 * @return array         [translated label, printable value]
 */
function digiriskdolibarr_ticket_extrafield_log_parts(string $key, $value): array
{
    global $db, $langs;

    require_once DOL_DOCUMENT_ROOT . '/core/class/extrafields.class.php';

    static $extrafields = null;
    if ($extrafields === null) {
        $extrafields = new ExtraFields($db);
        $extrafields->fetch_name_optionals_label('ticket');
    }

    $attributes = $extrafields->attributes['ticket'] ?? [];
    $label      = $langs->transnoentities($attributes['label'][$key] ?? $key);
    $type       = (string) ($attributes['type'][$key] ?? 'varchar');

    if (in_array($type, ['date', 'datetime'], true)) {
        $timestamp = is_numeric($value) ? (int) $value : (int) strtotime((string) $value);

        return [$label, $timestamp > 0 ? dol_print_date($timestamp, $type === 'date' ? 'day' : 'dayhour', 'tzuserrel') : ''];
    }

    // Dolibarr prints a boolean as a checkbox and stars as icons: no text once the tags are stripped, the change would
    // have read « None → None » and been left out (#6008)
    if ($type === 'boolean') {
        return [$label, (string) $value === '' ? '' : yn(empty($value) ? 0 : 1)];
    }
    if ($type === 'stars') {
        return [$label, digiriskdolibarr_ticket_stars_text((int) $value, max(1, (int) ($attributes['size'][$key] ?? 5)))];
    }

    if (in_array($type, ['sellist', 'chkbxlst', 'link', 'select', 'checkbox', 'radio'], true)) {
        return [$label, $extrafields->showOutputField($key, $value, '', 'ticket')];
    }

    return [$label, $value];
}

/**
 * Log a "field : old value -> new value" ticket modification — issue #4885.
 *
 * Nothing is written when the flattened values match, so a save that did not actually change
 * anything (re-opening an inline editor and leaving it) never pollutes the history.
 *
 * @param  Ticket $ticket       Ticket the change belongs to
 * @param  string $fieldLabel   Translated field name
 * @param  mixed  $oldValue     Value before the change
 * @param  mixed  $newValue     Value after the change
 * @param  string $constName    Constant gating the log; an empty name always logs
 * @param  int    $constDefault Value assumed when the constant has never been set
 * @return int                  <0 KO, 0 not logged, >0 id of the created event
 */
function digiriskdolibarr_ticket_log_field_change(Ticket $ticket, string $fieldLabel, $oldValue, $newValue, string $constName = '', int $constDefault = 1): int
{
    $old = digiriskdolibarr_ticket_log_value($oldValue);
    $new = digiriskdolibarr_ticket_log_value($newValue);

    if ($old === $new) {
        return 0;
    }

    $detail = $fieldLabel . ' : ' . $old . ' → ' . $new;

    return digiriskdolibarr_ticket_log_event($ticket, $detail, $detail, $constName, $constDefault);
}

/**
 * Log the creation of a curative, corrective or preventive action of a ticket - issue #5998
 *
 * The title gives the type, the ref and the start of the label, enough to tell the actions apart in the agenda and in
 * the timeline of the ticket. The description holds the whole action as entered: label, assignee, budget, dates, tags
 *
 * @param  Ticket $ticket    Ticket the action belongs to
 * @param  Task   $task      Action just created, with its assignee and its tags
 * @param  int    $type      digirisk_action_type of the action, a key of digiriskdolibarr_ticket_action_sections()
 * @param  string $constName Constant gating the log; an empty name always logs
 * @return int               ID of the created event, 0 when not logged, negative if KO
 * @throws Exception
 */
function digiriskdolibarr_ticket_log_action_created(Ticket $ticket, Task $task, int $type, string $constName = ''): int
{
    global $conf, $db, $langs;

    require_once __DIR__ . '/digiriskdolibarr_action.lib.php';

    $section = digiriskdolibarr_ticket_action_sections()[$type];
    $title   = $langs->transnoentities($section['shortKey']) . ' - ' . $task->ref . ' - ' . dol_trunc($task->label, 80);

    $assignees = [];
    $contacts  = $task->liste_contact(-1, 'internal', 0, 'TASKEXECUTIVE');
    foreach (is_array($contacts) ? $contacts : [] as $contact) {
        $assignees[] = dolGetFirstLastname($contact['firstname'], $contact['lastname']);
    }
    $tags = digiriskdolibarr_get_actions_tags($db, [(int) $task->id]);

    // Left empty in the form, the budget and the deadline are told as such rather than as zero or as a date of 1970
    $details = [
        $langs->transnoentities($section['titleKey']) => $task->label,
        $langs->transnoentities('DigiriskActionAssignedTo') => $assignees,
        $langs->transnoentities('Budget') => ($task->budget_amount !== null && $task->budget_amount !== '') ? price($task->budget_amount, 0, $langs, 1, -1, -1, $conf->currency) : '',
        $langs->transnoentities('DateStart') => isDolTms($task->date_start) ? dol_print_date($task->date_start, 'day') : '',
        $langs->transnoentities('ActionDeadline') => isDolTms($task->date_end) ? dol_print_date($task->date_end, 'day') : '',
    ];
    if (!empty($tags[$task->id])) {
        $details[$langs->transnoentities('Categories')] = array_column($tags[$task->id], 'label');
    }

    $lines = [];
    foreach ($details as $fieldLabel => $value) {
        $lines[] = $fieldLabel . ' : ' . digiriskdolibarr_ticket_log_value($value);
    }

    return digiriskdolibarr_ticket_log_event($ticket, $title, implode("\n", $lines), $constName);
}

/**
 * Return the parent task "TKP-<ref>" the tasks and the actions of a ticket hang under (#4881)
 *
 * @param  DoliDB $db     Database handler
 * @param  Ticket $ticket Ticket
 * @return int            ID of the parent task, 0 when the ticket has no project or no parent task yet
 */
function digiriskdolibarr_ticket_get_parent_task(DoliDB $db, Ticket $ticket): int
{
    if (empty($ticket->fk_project)) {
        return 0;
    }

    $resql = $db->query('SELECT rowid FROM ' . MAIN_DB_PREFIX . "projet_task WHERE ref = '" . $db->escape('TKP-' . $ticket->ref) . "' AND fk_projet = " . (int) $ticket->fk_project);
    $obj   = $resql ? $db->fetch_object($resql) : null;

    return $obj ? (int) $obj->rowid : 0;
}

/**
 * Create the parent task "TKP-<ref>" of a ticket, along with the first task or action added to it
 *
 * On failure the error is shown to the user, the caller only has to redirect.
 *
 * @param  Ticket $ticket   Ticket, linked to a project
 * @param  User   $user     User creating the task
 * @param  string $logConst Constant gating the traceability event
 * @return int              ID of the parent task, <= 0 on error
 */
function digiriskdolibarr_ticket_create_parent_task(Ticket $ticket, User $user, string $logConst = ''): int
{
    global $db, $langs;

    require_once DOL_DOCUMENT_ROOT . '/projet/class/task.class.php';

    $parentTask             = new Task($db);
    $parentTask->fk_project = $ticket->fk_project;
    $parentTask->ref        = 'TKP-' . $ticket->ref;
    $parentTask->label      = $langs->trans('Ticket') . ' ' . $ticket->ref;
    $parentTask->progress   = 0;

    $parentTaskId = (int) $parentTask->create($user);
    if ($parentTaskId <= 0) {
        setEventMessages($parentTask->error, $parentTask->errors, 'errors');
        return $parentTaskId;
    }

    $db->query('UPDATE ' . MAIN_DB_PREFIX . "projet_task SET ref = '" . $db->escape($parentTask->ref) . "' WHERE rowid = " . $parentTaskId);
    digiriskdolibarr_ticket_log_event($ticket, $langs->transnoentities('TicketTaskCreated', $parentTask->ref), $parentTask->label, $logConst);

    return $parentTaskId;
}

/**
 * Sections of the actions tab of a ticket, by digirisk_action_type, in the order the problem is dealt with: the
 * curative action treats the finding at once (#6050), the corrective one removes its cause, the preventive one keeps
 * it from happening elsewhere
 *
 * @return array<int, array{titleKey: string, addKey: string, tabKey: string, shortKey: string}> Title, add-button, tab
 *                                                                                                and abbreviation keys
 */
function digiriskdolibarr_ticket_action_sections(): array
{
    return [
        1 => ['titleKey' => 'CurativeActions',   'addKey' => 'AddCurativeAction',   'tabKey' => 'TicketActionsTabCurative',   'shortKey' => 'CurativeActionShort'],
        2 => ['titleKey' => 'CorrectiveActions', 'addKey' => 'AddCorrectiveAction', 'tabKey' => 'TicketActionsTabCorrective', 'shortKey' => 'CorrectiveActionShort'],
        3 => ['titleKey' => 'PreventiveActions', 'addKey' => 'AddPreventiveAction', 'tabKey' => 'TicketActionsTabPreventive', 'shortKey' => 'PreventiveActionShort'],
    ];
}

/**
 * Return the curative, corrective and preventive actions of a ticket (#5549, #6050)
 *
 * They are project tasks typed by digirisk_action_type, under one container task per type, itself a child of the
 * parent task "TKP-<ref>" of the ticket.
 *
 * @param  DoliDB $db           Database handler
 * @param  int    $parentTaskId Parent task of the ticket, from digiriskdolibarr_ticket_get_parent_task()
 * @return array<int, array<int, stdClass>> Actions of each type
 */
function digiriskdolibarr_ticket_get_actions(DoliDB $db, int $parentTaskId): array
{
    require_once __DIR__ . '/digiriskdolibarr_action.lib.php';

    $actionsByType = [];
    foreach (array_keys(digiriskdolibarr_ticket_action_sections()) as $type) {
        $actionsByType[$type] = digiriskdolibarr_get_actions_by_type($db, $parentTaskId, $type);
    }

    return $actionsByType;
}

/**
 * Count the actions of a ticket, done and in total, for each type
 *
 * @param  array<int, array<int, stdClass>> $actionsByType Actions of each type, from digiriskdolibarr_ticket_get_actions()
 * @return array<int, array{done: int, total: int}>        Counters of each type
 */
function digiriskdolibarr_ticket_count_actions(array $actionsByType): array
{
    $counters = [];
    foreach ($actionsByType as $type => $actions) {
        $done = 0;
        foreach ($actions as $action) {
            if ((int) $action->progress >= 100) {
                $done++;
            }
        }
        $counters[$type] = ['done' => $done, 'total' => count($actions)];
    }

    return $counters;
}

/**
 * Return the tasks of a ticket that are no curative, corrective or preventive action: the tasks added under its
 * parent task "TKP-<ref>" before the actions existed (#4881)
 *
 * The rows have the columns of digiriskdolibarr_get_actions_by_type(), so that the ticket card lists both the same way.
 *
 * @param  DoliDB                           $db            Database handler
 * @param  int                              $parentTaskId  Parent task of the ticket, from digiriskdolibarr_ticket_get_parent_task()
 * @param  array<int, array<int, stdClass>> $actionsByType Actions of each type, from digiriskdolibarr_ticket_get_actions()
 * @return array<int, stdClass>                            Other tasks of the ticket
 */
function digiriskdolibarr_ticket_get_other_tasks(DoliDB $db, int $parentTaskId, array $actionsByType): array
{
    require_once __DIR__ . '/digiriskdolibarr_action.lib.php';

    $results = [];
    if ($parentTaskId <= 0) {
        return $results;
    }

    // The containers of the actions and the actions themselves, even those left directly under the parent task
    $excludedIds = [0];
    foreach ($actionsByType as $type => $actions) {
        $excludedIds[] = digiriskdolibarr_get_action_container_task($db, $parentTaskId, (int) $type);
        foreach ($actions as $action) {
            $excludedIds[] = (int) $action->rowid;
        }
    }

    $sql  = 'SELECT t.rowid, t.ref, t.label, t.datec, t.dateo, t.datee, t.progress, t.fk_statut, t.budget_amount,';
    $sql .= ' u2.rowid AS user_id, CONCAT(u2.firstname, \' \', u2.lastname) AS user_fullname';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'projet_task t';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'user u2 ON u2.rowid = (';
    $sql .= '  SELECT ec2.fk_socpeople FROM ' . MAIN_DB_PREFIX . 'element_contact ec2';
    $sql .= '  INNER JOIN ' . MAIN_DB_PREFIX . 'c_type_contact ctc2';
    $sql .= '   ON ctc2.rowid = ec2.fk_c_type_contact';
    $sql .= '   AND ctc2.code = \'TASKEXECUTIVE\' AND ctc2.element = \'project_task\'';
    $sql .= '  WHERE ec2.element_id = t.rowid ORDER BY ec2.rowid ASC LIMIT 1)';
    $sql .= ' WHERE t.fk_task_parent = ' . $parentTaskId;
    $sql .= '   AND t.rowid NOT IN (' . implode(',', array_unique($excludedIds)) . ')';
    $sql .= ' ORDER BY t.datee ASC, t.rowid ASC';

    $resql = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $results[] = $obj;
        }
        $db->free($resql);
    } else {
        dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_ERR);
    }

    return $results;
}

/**
 * Fields of the QQOQCCP analysis of a ticket (#5549): ticket extrafields, hidden from the native card, shown by the
 * QQOQCCP tab and its document, in the order of the method. Who is a list of users, the six others are free text.
 *
 * @return array<string, array{label: string, help: string, picto: string}> Definition of each field, by extrafield key
 */
function digiriskdolibarr_ticket_qqoqcp_fields(): array
{
    return [
        'digiriskdolibarr_qqoqcp_what'    => ['label' => 'QQOQCPWhat',    'help' => 'QQOQCPWhatHelp',    'picto' => 'fa-question'],
        'digiriskdolibarr_qqoqcp_who'     => ['label' => 'QQOQCPWho',     'help' => 'QQOQCPWhoHelp',     'picto' => 'fa-users'],
        'digiriskdolibarr_qqoqcp_where'   => ['label' => 'QQOQCPWhere',   'help' => 'QQOQCPWhereHelp',   'picto' => 'fa-map-marker-alt'],
        'digiriskdolibarr_qqoqcp_when'    => ['label' => 'QQOQCPWhen',    'help' => 'QQOQCPWhenHelp',    'picto' => 'fa-calendar-alt'],
        'digiriskdolibarr_qqoqcp_how'     => ['label' => 'QQOQCPHow',     'help' => 'QQOQCPHowHelp',     'picto' => 'fa-cogs'],
        'digiriskdolibarr_qqoqcp_howmuch' => ['label' => 'QQOQCPHowMuch', 'help' => 'QQOQCPHowMuchHelp', 'picto' => 'fa-calculator'],
        'digiriskdolibarr_qqoqcp_why'     => ['label' => 'QQOQCPWhy',     'help' => 'QQOQCPWhyHelp',     'picto' => 'fa-lightbulb'],
    ];
}

/**
 * Full names of the users of the Who field of the QQOQCP analysis
 *
 * @param  string $userIds Comma separated user ids, as stored by the chkbxlst extrafield
 * @return string[]        Full names, sorted by last name
 */
function digiriskdolibarr_ticket_qqoqcp_who_names(string $userIds): array
{
    global $db;

    $ids = array_filter(array_map('intval', explode(',', $userIds)));
    if (empty($ids)) {
        return [];
    }

    $names = [];
    $resql = $db->query('SELECT firstname, lastname, login FROM ' . MAIN_DB_PREFIX . 'user WHERE rowid IN (' . implode(',', $ids) . ') ORDER BY lastname, firstname');
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $names[] = trim($obj->firstname . ' ' . $obj->lastname) ?: (string) $obj->login;
        }
        $db->free($resql);
    }

    return $names;
}

/**
 * Number of the filled fields of the QQOQCP analysis of a ticket, for the badge of its tab
 *
 * @param  Ticket $ticket Ticket, its extrafields fetched
 * @return int            Filled fields, out of seven
 */
function digiriskdolibarr_ticket_qqoqcp_filled_count(Ticket $ticket): int
{
    $filled = 0;
    foreach (array_keys(digiriskdolibarr_ticket_qqoqcp_fields()) as $key) {
        if (trim((string) ($ticket->array_options['options_' . $key] ?? '')) !== '') {
            $filled++;
        }
    }

    return $filled;
}

/**
 * Prepare ticket statistics pages header
 *
 * @return array $head   Array of tabs
 */
function ticketstats_prepare_head(): array
{
    // Global variables definitions
    global $conf, $langs, $user;

    // Load translation files required by the page
    saturne_load_langs();

    // Initialize values
    $h    = 0;
    $head = [];

    if ($user->hasRight('ticket', 'read')) {
        $head[$h][0] = dol_buildpath('/digiriskdolibarr/view/ticket/ticket_management_dashboard.php', 1);
        $head[$h][1] = $conf->browser->layout == 'classic' ? '<i class="fas fa-chart-line pictofixedwidth"></i>' . $langs->transnoentities('TicketManagementDashboard') : '<i class="fas fa-chart-line"></i>';
        $head[$h][2] = 'dashboard';
        $h++;

        $head[$h][0] = dol_buildpath('/digiriskdolibarr/view/ticket/ticketstats.php', 1);
        $head[$h][1] = $conf->browser->layout == 'classic' ? '<i class="fas fa-calendar-alt pictofixedwidth"></i>'  . $langs->trans('ByMonthYear') : '<i class="fas fa-calendar-alt"></i>';
        $head[$h][2] = 'byyear';
        $h++;

        $head[$h][0] = dol_buildpath('/digiriskdolibarr/view/ticket/ticketstatscsv.php', 1);
        $head[$h][1] = $conf->browser->layout == 'classic' ? '<i class="fas fa-file-csv pictofixedwidth"></i>' . $langs->trans('ExportCSV') : '<i class="fas fa-file-csv"></i>';
        $head[$h][2] = 'exportcsv';
    }

    return $head;
}

/**
 * Load ticket infos
 *
 * The GP/UT a ticket belongs to used to be resolved with an INNER JOIN on the
 * digiriskdolibarr_ticket_service extrafield. That field is a chkbxlst, so it holds a
 * comma-separated list of ids: the join silently dropped every ticket carrying several
 * GP/UT and every ticket carrying none. Combined with the "d.status = validated"
 * condition, a ticket whose GP/UT had been deleted disappeared too. The elements are now
 * resolved in PHP, so a register is always listed whatever its GP/UT — issue #4459.
 *
 * The documents leave out the registers digiriskdolibarr_ticket_filter_documents() tells, a report of the activity
 * asks for all of them (everyTicket) — issue #4344.
 *
 * @param  array     $moreParam More param (filterTicket, everyTicket)
 * @return array     $array     Array of tickets
 * @throws Exception
 */
function load_ticket_infos(array $moreParam = []): array
{
    $array = [];

    $filter           = 't.fk_project = ' . getDolGlobalInt('DIGIRISKDOLIBARR_TICKET_PROJECT') . ($moreParam['filterTicket'] ?? '');
    $array['tickets'] = saturne_fetch_all_object_type('Ticket', '', '', 0, 0, ['customsql' => $filter], 'AND', true, true);
    if (!is_array($array['tickets']) || empty($array['tickets'])) {
        $array['tickets'] = [];
    }

    digiriskdolibarr_ticket_set_status($array['tickets']);
    if (empty($moreParam['everyTicket'])) {
        $array['tickets'] = digiriskdolibarr_ticket_filter_documents($array['tickets']);
    }
    digiriskdolibarr_ticket_set_digirisk_elements($array['tickets']);
    digiriskdolibarr_ticket_set_assigned_users($array['tickets']);

    $array['nbTickets'] = count($array['tickets']);

    return $array;
}

/**
 * Registers printed in the documents — issue #4344
 *
 * A closed or abandoned register stays in the documents, unless the setup leaves it out. The register itself may tell
 * otherwise, whatever its status: always printed, or never. Done on the tickets and not in the request, which would
 * find no register at all as long as the extrafield is not created by the activation of the module.
 *
 * @param  array $tickets Tickets, with their status and extrafields
 * @return array          Tickets to print
 */
function digiriskdolibarr_ticket_filter_documents(array $tickets): array
{
    $hideClosed = getDolGlobalInt('DIGIRISKDOLIBARR_DOCUMENT_HIDE_CLOSED_TICKETS') > 0;

    return array_filter($tickets, function ($ticket) use ($hideClosed): bool {
        $visibility = $ticket->array_options['options_digiriskdolibarr_document_visibility'] ?? '';
        if (in_array($visibility, ['always', 'never'], true)) {
            return $visibility == 'always';
        }

        return !$hideClosed || !in_array((int) $ticket->status, [Ticket::STATUS_CLOSED, Ticket::STATUS_CANCELED], true);
    });
}

/**
 * Filter of the registers declared over a period, to append to the one of load_ticket_infos() - issue #2817
 *
 * The risk listing and the risk assessment document bound their registers with the same range, chosen when they are
 * generated. dol_print_date() rather than DoliDB::idate(), that it only wraps: PHPStan does not resolve the method on
 * the abstract DoliDB it sees
 *
 * @param  array  $moreParam More param (registerDateStart, registerDateEnd: timestamps, either may be empty)
 * @return string            SQL filter, empty without a period
 */
function digiriskdolibarr_ticket_period_filter(array $moreParam): string
{
    $filter = '';
    if (!empty($moreParam['registerDateStart'])) {
        $filter .= " AND t.datec >= '" . dol_print_date($moreParam['registerDateStart'], '%Y-%m-%d %H:%M:%S', 'tzserver') . "'";
    }
    if (!empty($moreParam['registerDateEnd'])) {
        $filter .= " AND t.datec <= '" . dol_print_date($moreParam['registerDateEnd'], '%Y-%m-%d %H:%M:%S', 'tzserver') . "'";
    }

    return $filter;
}

/**
 * Period of the registers of a document, as printed above their table - issue #2817
 *
 * The bounds are printed in the time zone of the server, the one dol_mktime() built them in: in the one of the user,
 * an end of day at 23:59:59 tips over to the next day, as the risk listing found out
 *
 * @param  array     $moreParam   More param (registerDateStart, registerDateEnd: timestamps)
 * @param  Translate $outputLangs Language of the document
 * @return string                 "Registers declared from ... to ...", empty without a period
 */
function digiriskdolibarr_ticket_period_label(array $moreParam, Translate $outputLangs): string
{
    if (empty($moreParam['registerDateStart']) || empty($moreParam['registerDateEnd'])) {
        return '';
    }

    return $outputLangs->transnoentities('RegistersDeclaredFromTo', dol_print_date($moreParam['registerDateStart'], 'day', 'tzserver', $outputLangs), dol_print_date($moreParam['registerDateEnd'], 'day', 'tzserver', $outputLangs));
}

/**
 * Mirror the fk_statut column onto the status property of each ticket — issue #5235
 *
 * Ticket declares its status column as fk_statut but reads it from $status everywhere,
 * Ticket::fetch() being the only place that copies one onto the other. A ticket loaded
 * through the generic setVarsFromFetchObj() of saturne_fetch_all_object_type() therefore
 * keeps a null $status, Ticket::LibStatut() matches its case 0 on that null, returns an
 * empty label, and the register lists of the documents print "N/A" in their status column.
 *
 * @param  array $tickets Tickets to complete, each one gets its status property set
 * @return void
 */
function digiriskdolibarr_ticket_set_status(array $tickets): void
{
    foreach ($tickets as $ticket) {
        if (!isset($ticket->status) && isset($ticket->fk_statut)) {
            $ticket->status = (int) $ticket->fk_statut;
        }
    }
}

/**
 * Set on each ticket the name of the user it is assigned to, its responsible in the documents — issue #3998
 *
 * Every assigned user is read in a single query: a document lists all the registers of the
 * company. A ticket assigned to nobody, or to a user deleted since, gets an empty name.
 *
 * @param  array $tickets Tickets to complete, each one gets an assignedUserName property
 * @return void
 */
function digiriskdolibarr_ticket_set_assigned_users(array $tickets): void
{
    global $db;

    $userIds = [];
    foreach ($tickets as $ticket) {
        $ticket->assignedUserName = '';
        if ((int) ($ticket->fk_user_assign ?? 0) > 0) {
            $userIds[(int) $ticket->fk_user_assign] = (int) $ticket->fk_user_assign;
        }
    }
    if (empty($userIds)) {
        return;
    }

    $userNames = [];
    $resql     = $db->query('SELECT rowid, firstname, lastname FROM ' . MAIN_DB_PREFIX . 'user WHERE rowid IN (' . implode(',', $userIds) . ')');
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        return;
    }
    while ($obj = $db->fetch_object($resql)) {
        $userNames[(int) $obj->rowid] = dolGetFirstLastname((string) $obj->firstname, (string) $obj->lastname);
    }
    $db->free($resql);

    foreach ($tickets as $ticket) {
        $ticket->assignedUserName = $userNames[(int) ($ticket->fk_user_assign ?? 0)] ?? '';
    }
}

/**
 * Set on each ticket the "REF - Label" list of the GP/UT it is attached to — issue #4459
 *
 * The digiriskdolibarr_ticket_service extrafield is a chkbxlst, so its raw value is a
 * comma-separated list of digirisk element ids. Every element is read in a single query,
 * deleted ones included: a register must keep naming where the event happened even once
 * the GP/UT is gone.
 *
 * @param  array $tickets Tickets to complete, each one gets a digiriskElementRefLabel property
 * @return void
 */
function digiriskdolibarr_ticket_set_digirisk_elements(array $tickets): void
{
    global $db;

    $elementIds = [];
    foreach ($tickets as $ticket) {
        $ticket->digiriskElementRefLabel = '';
        foreach (digiriskdolibarr_ticket_service_ids($ticket) as $elementId) {
            $elementIds[$elementId] = $elementId;
        }
    }

    if (empty($elementIds)) {
        return;
    }

    $sql   = 'SELECT rowid, ref, label FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_digiriskelement';
    $sql  .= ' WHERE rowid IN (' . $db->sanitize(implode(',', $elementIds)) . ')';
    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        return;
    }

    $elements = [];
    while ($obj = $db->fetch_object($resql)) {
        $elements[(int) $obj->rowid] = $obj->ref . ' - ' . $obj->label;
    }
    $db->free($resql);

    foreach ($tickets as $ticket) {
        $refLabels = [];
        foreach (digiriskdolibarr_ticket_service_ids($ticket) as $elementId) {
            if (!empty($elements[$elementId])) {
                $refLabels[] = $elements[$elementId];
            }
        }

        $ticket->digiriskElementRefLabel = implode(', ', $refLabels);
    }
}

/**
 * SQL filter of the registers of a GP/UT. The extrafield is a chkbxlst: it holds a list of ids, and a register attached to
 * several GP/UT was missing from the sheet of each of them with an equality (#4379)
 *
 * @param  int    $elementId Digirisk element id
 * @return string            SQL filter, starting with AND
 */
function digiriskdolibarr_ticket_service_filter(int $elementId): string
{
    return ' AND FIND_IN_SET(' . $elementId . ', eft.digiriskdolibarr_ticket_service)';
}

/**
 * Read the digirisk element ids stored in the chkbxlst ticket_service extrafield
 *
 * @param  object $ticket Ticket carrying the extrafield
 * @return int[]          Digirisk element ids, empty when no GP/UT is set
 */
function digiriskdolibarr_ticket_service_ids($ticket): array
{
    $rawValue = $ticket->array_options['options_digiriskdolibarr_ticket_service'] ?? '';
    if (is_array($rawValue)) {
        $rawValue = implode(',', $rawValue);
    }

    $elementIds = [];
    foreach (explode(',', (string) $rawValue) as $elementId) {
        if ((int) $elementId > 0) {
            $elementIds[] = (int) $elementId;
        }
    }

    return $elementIds;
}

/**
 * Render one conversation bubble (<li>) for the ticket card thread (V2 style).
 *
 * Shared by the initial server render and the AJAX post_message response so both
 * produce identical markup.
 *
 * @param  Translate $langs Lang object.
 * @param  Conf      $conf  Conf object.
 * @param  stdClass  $m     Normalized message: id(int), type(initial|internal|public|received),
 *                          mine(bool), author(string), av_uid, av_first, av_last, av_login,
 *                          av_photo, ts(int), subject(string), body_html(string),
 *                          sent_mail(bool), to(array), cc(array), files([name, url][]).
 * @param  int       $now   Current timestamp (dol_now()).
 * @return string           The <li> HTML.
 */
function digiriskdolibarr_ticket_conversation_bubble($langs, $conf, stdClass $m, int $now): string
{
    $diff = $now - (int) $m->ts;
    if ($diff < 60) {
        $rel = $langs->trans('JustNow');
    } elseif ($diff < 3600) {
        $rel = round($diff / 60) . ' min';
    } elseif ($diff < 86400) {
        $rel = round($diff / 3600) . ' h';
    } elseif ($diff < 172800) {
        $rel = $langs->trans('Yesterday');
    } else {
        $rel = dol_print_date((int) $m->ts, 'day', 'tzuser');
    }

    $initials = strtoupper(dol_substr((string) ($m->av_first ?: ($m->av_last ?: ($m->av_login ?: '?'))), 0, 1));
    if (!empty($m->av_photo) && (int) $m->av_uid > 0 && file_exists(DOL_DATA_ROOT . '/users/' . (int) $m->av_uid . '/' . $m->av_photo)) {
        $photoUrl = DOL_URL_ROOT . '/viewimage.php?modulepart=userphoto&entity=' . (int) $conf->entity . '&file=' . urlencode((int) $m->av_uid . '/' . $m->av_photo) . '&cache=' . (int) $m->av_uid;
        $avatar   = '<img class="dtc-msg__avatar" src="' . dol_escape_htmltag($photoUrl) . '" alt="' . dol_escape_htmltag($initials) . '">';
    } else {
        $avatar   = '<span class="dtc-msg__avatar">' . dol_escape_htmltag($initials) . '</span>';
    }

    $type = in_array($m->type, ['initial', 'internal', 'public', 'received'], true) ? $m->type : 'public';
    if ($type === 'internal') {
        $typeLabel = '<i class="fas fa-lock"></i> ' . $langs->trans('PrivateMessage');
    } elseif ($type === 'initial') {
        $typeLabel = '<i class="fas fa-flag"></i> ' . $langs->trans('OriginalMessage');
    } elseif ($type === 'received') {
        $typeLabel = '<i class="fas fa-inbox"></i> ' . $langs->trans('TicketMailReceived');
    } else {
        $typeLabel = '<i class="fas fa-share"></i> ' . $langs->trans('PublicMessage');
    }

    $cls = 'dtc-msg dtc-msg--' . $type . (!empty($m->mine) ? ' dtc-msg--mine' : '');
    $out = '<li class="' . $cls . '" data-msg-id="' . (int) $m->id . '" data-msg-mine="' . (!empty($m->mine) ? '1' : '0') . '">';
    $out .= $avatar;
    $out .= '<div class="dtc-msg__card">';
    $out .= '<div class="dtc-msg__head">';
    $out .= '<span class="dtc-msg__author">' . dol_escape_htmltag((string) $m->author) . '</span>';
    $out .= '<span class="dtc-msg__type">' . $typeLabel . '</span>';
    $out .= '<span class="dtc-msg__time" title="' . dol_escape_htmltag(dol_print_date((int) $m->ts, 'dayhour', 'tzuser')) . '">' . dol_escape_htmltag($rel) . '</span>';
    $out .= '</div>';
    if (in_array($type, ['public', 'received'], true) && (!empty($m->to) || !empty($m->cc))) {
        $out .= '<div class="dtc-msg__to">';
        if (!empty($m->to)) {
            $out .= dol_escape_htmltag($langs->trans('ConvTo')) . ' : ';
            foreach ($m->to as $recipient) {
                if (trim((string) $recipient) !== '') {
                    $out .= '<span class="dtc-pill">' . dol_escape_htmltag(trim((string) $recipient)) . '</span> ';
                }
            }
        }
        if (!empty($m->cc)) {
            $out .= ' ' . dol_escape_htmltag($langs->trans('ConvCc')) . ' : ';
            foreach ($m->cc as $recipient) {
                if (trim((string) $recipient) !== '') {
                    $out .= '<span class="dtc-pill">' . dol_escape_htmltag(trim((string) $recipient)) . '</span> ';
                }
            }
        }
        $out .= '</div>';
    }
    if ($type === 'internal' && !empty($m->mentions)) {
        $out .= '<div class="dtc-msg__to dtc-msg__mentions"><i class="fas fa-bell"></i> ' . dol_escape_htmltag($langs->trans('Mentioned')) . ' : ';
        foreach ($m->mentions as $mentionName) {
            if (trim((string) $mentionName) !== '') {
                $out .= '<span class="dtc-pill">' . dol_escape_htmltag(trim((string) $mentionName)) . '</span> ';
            }
        }
        $out .= '</div>';
    }
    if (!empty($m->subject)) {
        $out .= '<div class="dtc-msg__subject">' . dol_escape_htmltag((string) $m->subject) . '</div>';
    }
    $out .= '<div class="dtc-msg__body" data-msg-body>' . $m->body_html . '</div>';
    if (!empty($m->files)) {
        $out .= '<div class="dtc-msg__files">';
        foreach ($m->files as $file) {
            $out .= '<a class="dtc-msg__file" href="' . dol_escape_htmltag($file['url']) . '" target="_blank" rel="noopener"><i class="fas fa-paperclip"></i> ' . dol_escape_htmltag($file['name']) . '</a> ';
        }
        $out .= '</div>';
    }
    if (!empty($m->sent_mail)) {
        $out .= '<div class="dtc-msg__sent"><i class="fas fa-check"></i> ' . $langs->trans('SentByMail') . '</div>';
    }
    $out .= '<div class="dtc-msg__actions">';
    $out .= '<button type="button" class="dtc-msg__act" data-dtc-quote title="' . dol_escape_htmltag($langs->trans('Quote')) . '"><i class="fas fa-quote-right"></i></button>';
    if (!empty($m->mine) && $type !== 'initial') {
        $out .= '<button type="button" class="dtc-msg__act" data-dtc-edit title="' . dol_escape_htmltag($langs->trans('Modify')) . '"><i class="fas fa-pen"></i></button>';
        $out .= '<button type="button" class="dtc-msg__act dtc-msg__act--danger" data-dtc-delete title="' . dol_escape_htmltag($langs->trans('Delete')) . '"><i class="fas fa-trash"></i></button>';
    }
    $out .= '</div>';
    $out .= '</div></li>';

    return $out;
}

/**
 * Input mode of the Location field on the register form (issue #4732)
 *
 * @return string free : free text (historical behaviour), list : dictionary only,
 *                listfree : dictionary plus an "Other" entry opening a free text field
 */
function digiriskdolibarr_ticket_location_input_mode(): string
{
    $mode = getDolGlobalString('DIGIRISKDOLIBARR_TICKET_LOCATION_INPUT_MODE', 'free');

    return in_array($mode, ['free', 'list', 'listfree']) ? $mode : 'free';
}

/**
 * Locations offered by the register form, read from the c_digiriskdolibarr_ticket_location dictionary
 *
 * The declared ticket stores the label as plain text, never the row id : renaming or
 * deactivating a row must not rewrite the locations already recorded in the register.
 * The array is therefore keyed by label, which is also the posted value.
 *
 * @return array<string,string> Labels of the active rows of the entity, ordered by position
 */
function digiriskdolibarr_ticket_location_dictionary(): array
{
    global $langs;

    $locations = [];
    foreach (digiriskdolibarr_ticket_location_records() as $record) {
        // A row seeded with a translation key shows up translated, a row typed by the customer stays as typed
        $label             = $langs->transnoentities($record->label);
        $locations[$label] = $label;
    }

    return $locations;
}

/**
 * Active rows of the location dictionary, ordered by position
 *
 * saturne_fetch_dictionary() selects a fixed list of columns that leaves out fk_digiriskelement,
 * the column the GP/UT filtering of the register form is built on, hence this reader (issue #5176)
 *
 * @return stdClass[] Rows carrying rowid, label and fk_digiriskelement
 */
function digiriskdolibarr_ticket_location_records(): array
{
    global $db;

    $sql  = 'SELECT t.rowid, t.label, t.fk_digiriskelement';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'c_digiriskdolibarr_ticket_location as t';
    $sql .= ' WHERE t.active = 1';
    $sql .= ' AND t.entity IN (0, ' . getEntity('c_digiriskdolibarr_ticket_location') . ')';
    $sql .= $db->order('t.position', 'ASC');

    $resql = $db->query($sql);
    if (!$resql) {
        return [];
    }

    $records = [];
    while ($obj = $db->fetch_object($resql)) {
        if (!dol_strlen($obj->label)) {
            continue;
        }

        $records[] = $obj;
    }
    $db->free($resql);

    return $records;
}

/**
 * GP/UT each location of the dictionary is offered on (issue #5176)
 *
 * A location attached to a site or to a GP stays offered on everything underneath, otherwise it
 * would have to be declared again on each work unit. A location attached to nothing, or attached
 * to an element of another entity, is offered everywhere and carries an empty list.
 *
 * @return array<string,int[]> Label => digirisk element ids, empty array when offered everywhere
 */
function digiriskdolibarr_ticket_location_element_map(): array
{
    global $db, $langs;

    $records = digiriskdolibarr_ticket_location_records();
    if (empty($records)) {
        return [];
    }

    require_once __DIR__ . '/../class/digiriskelement.class.php';

    $digiriskElement  = new DigiriskElement($db);
    $digiriskElements = $digiriskElement->getActiveDigiriskElements();
    if (!is_array($digiriskElements)) {
        $digiriskElements = [];
    }

    $childrenByParent = [];
    foreach ($digiriskElements as $element) {
        $childrenByParent[(int) $element->fk_parent][] = (int) $element->id;
    }

    $map = [];
    foreach ($records as $record) {
        $label     = $langs->transnoentities($record->label);
        $elementID = (int) $record->fk_digiriskelement;

        // An element that the current entity cannot see leaves the location offered everywhere,
        // rather than filtered out of every GP/UT of that entity
        $map[$label] = isset($digiriskElements[$elementID]) ? digiriskdolibarr_element_with_descendants($elementID, $childrenByParent) : [];
    }

    return $map;
}

/**
 * An element id followed by the ids of everything below it
 *
 * @param  int               $elementID        Digirisk element to walk down from
 * @param  array<int,int[]>  $childrenByParent Element ids indexed by their parent id
 * @return int[]                               The element id and its descendants
 */
function digiriskdolibarr_element_with_descendants(int $elementID, array $childrenByParent): array
{
    $elementIDs = [$elementID];
    $toVisit    = [$elementID];

    // Walked iteratively and guarded against ids already seen : a corrupted parent chain
    // must not turn into an infinite loop on the public form
    while (!empty($toVisit)) {
        $currentID = array_pop($toVisit);
        foreach ($childrenByParent[$currentID] ?? [] as $childID) {
            if (in_array($childID, $elementIDs)) {
                continue;
            }

            $elementIDs[] = $childID;
            $toVisit[]    = $childID;
        }
    }

    return $elementIDs;
}

/**
 * Tell whether the register form must offer the dictionary for the Location field
 *
 * An empty dictionary falls back to the free text field : a list mode must never
 * leave the declarant with no way to fill a required field.
 *
 * @param  array<string,string> $locations Result of digiriskdolibarr_ticket_location_dictionary()
 * @return bool                            True when the select must be rendered
 */
function digiriskdolibarr_ticket_location_use_list(array $locations): bool
{
    return !empty($locations) && digiriskdolibarr_ticket_location_input_mode() !== 'free';
}

/**
 * User a declarant is, from the e-mail typed on the public form (#3110)
 *
 * @param  string $email E-mail of the declarant
 * @return int           User id, 0 when no active user has this e-mail or when several do: nobody is picked at random
 */
function digiriskdolibarr_ticket_declarant_user_id(string $email): int
{
    global $db;

    $email = trim($email);
    if ($email === '') {
        return 0;
    }

    $sql  = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'user';
    $sql .= " WHERE email = '" . $db->escape($email) . "'";
    $sql .= ' AND statut = 1 AND entity IN (' . getEntity('user') . ')';
    $sql .= $db->plimit(2);

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        return 0;
    }

    $userId = $db->num_rows($resql) == 1 ? (int) $db->fetch_object($resql)->rowid : 0;
    $db->free($resql);

    return $userId;
}

/**
 * Modèles d'email utilisables pour un ticket, pour un sélecteur de configuration — issue #5235
 *
 * Même périmètre que le socle : les types de modèle ticket, ticket_send et all, actifs et
 * visibles depuis l'entité courante. L'entrée vide est celle qui conserve le contenu écrit
 * en dur, de sorte qu'une configuration jamais touchée ne change rien aux envois en place.
 *
 * @return array Libellé du modèle en clé, libellé affiché en valeur
 */
function digiriskdolibarr_ticket_mail_models(): array
{
    global $db, $langs;

    $mailModels = ['' => $langs->transnoentities('TicketSubmittedMailModelDefault')];

    $sql  = 'SELECT label, lang FROM ' . MAIN_DB_PREFIX . 'c_email_templates';
    $sql .= " WHERE type_template IN ('ticket', 'ticket_send', 'all')";
    $sql .= ' AND entity IN (' . getEntity('c_email_templates') . ')';
    $sql .= ' AND active = 1';
    $sql .= $db->order('position, label', 'ASC, ASC');

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        return $mailModels;
    }

    while ($obj = $db->fetch_object($resql)) {
        if (empty($obj->label)) {
            continue;
        }
        $mailModels[$obj->label] = digiriskdolibarr_mail_template_label($obj->label) . (!empty($obj->lang) ? ' (' . $obj->lang . ')' : '');
    }
    $db->free($resql);

    return $mailModels;
}

/**
 * Libellé affiché d'un modèle d'email — issue #5282
 *
 * Un modèle livré par un module enregistre une clé de traduction entre parenthèses, que le
 * cœur traduit dans ses propres sélecteurs. Affichée telle quelle, « (TicketSeriousImminentDangerMail) »
 * ne dit rien à la personne qui configure.
 *
 * @param  string $label Libellé enregistré du modèle
 * @return string        Libellé à afficher
 */
function digiriskdolibarr_mail_template_label(string $label): string
{
    global $langs;

    if (preg_match('/^\((.+)\)$/', $label, $matches)) {
        return $langs->transnoentities($matches[1]);
    }

    return $label;
}

/**
 * Pose un modèle d'email livré par le module sur une catégorie de ticket — issue #5282
 *
 * Seul le modèle est posé : le mail d'une catégorie ne part qu'avec des destinataires, que la
 * personne qui configure choisit ensuite sur la configuration de cette catégorie.
 *
 * @param  int    $categoryId    Catégorie de ticket
 * @param  string $templateLabel Libellé enregistré du modèle
 * @return int                   Négatif si KO, 0 si le modèle est introuvable, positif si OK
 */
function digiriskdolibarr_ticket_set_category_mail_template(int $categoryId, string $templateLabel): int
{
    global $db, $langs, $user;

    require_once DOL_DOCUMENT_ROOT . '/core/class/html.formmail.class.php';

    // getEMailTemplate() rend l'entier -1 sur erreur SQL et un modèle vide quand le libellé ne
    // correspond à rien, ce qui arrive tant que le module n'a pas été réactivé
    $formMail     = new FormMail($db);
    $mailTemplate = $formMail->getEMailTemplate($db, 'ticket_send', $user, $langs, 0, 1, $templateLabel);
    if (!is_object($mailTemplate) || $mailTemplate->id <= 0) {
        return 0;
    }

    $category = new Categorie($db);
    if ($category->fetch($categoryId) <= 0) {
        return -1;
    }

    $config = json_decode($category->array_options['options_ticket_category_config'] ?? '', true);
    $config = is_array($config) ? $config : [];

    $config['mail_template'] = $mailTemplate->id;

    $category->array_options['options_ticket_category_config'] = json_encode($config);

    return $category->updateExtraField('ticket_category_config');
}

/**
 * Default configuration of the main ticket category: the fields of the public interface shown, and those required
 *
 * The same for every entity: the categories generated by an entity created after the first one got neither the
 * email nor the photos (#5710)
 *
 * @return array Configuration, as stored in the ticket_category_config extrafield
 */
function digiriskdolibarr_ticket_default_category_config(): array
{
    return [
        'digiriskdolibarr_ticket_lastname_visible'   => 'on',
        'digiriskdolibarr_ticket_lastname_required'  => 'on',
        'digiriskdolibarr_ticket_firstname_visible'  => 'on',
        'digiriskdolibarr_ticket_firstname_required' => 'on',
        'digiriskdolibarr_ticket_phone_visible'      => 'on',
        'digiriskdolibarr_ticket_phone_required'     => '',
        'digiriskdolibarr_ticket_service_visible'    => 'on',
        'digiriskdolibarr_ticket_service_required'   => 'on',
        'digiriskdolibarr_ticket_location_visible'   => 'on',
        'digiriskdolibarr_ticket_location_required'  => '',
        'digiriskdolibarr_ticket_date_visible'       => 'on',
        'digiriskdolibarr_ticket_date_required'      => 'on',
        'digiriskdolibarr_ticket_email_visible'      => 'on',
        'photo_visible'                              => 'on',
        'audio_visible'                              => 'on',
    ];
}

/**
 * Give the voice notes of the public interface the visibility the photos have, in every ticket category (#5985)
 *
 * Photos and voice notes used to be one field of the configuration, photo: a category showing the photos showed the
 * voice notes too. Each one now has its own field, the voice notes coming right after the photos in the order of the
 * fields, so that the public interface stays as it was. The photos keep their required flag alone: a voice note no
 * longer stands for a photo. A category already holding a setting of the voice notes is left as it is.
 *
 * Done once per entity, by the activation of the module or by the category configuration page if it comes first: a
 * category saved before would lose its voice notes.
 *
 * @return int Number of categories updated, 0 when already done, -1 on error
 */
function digiriskdolibarr_ticket_split_voice_notes_config(): int
{
    global $conf, $db;

    if (getDolGlobalInt('DIGIRISKDOLIBARR_TICKET_VOICE_NOTES_BACKWARD_COMPATIBILITY')) {
        return 0;
    }

    require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
    require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';

    $category   = new Categorie($db);
    $categories = $category->get_all_categories($category->MAP_ID[Categorie::TYPE_TICKET]);
    if (!is_array($categories)) {
        return -1;
    }

    $updated = 0;
    foreach ($categories as $ticketCategory) {
        $config = json_decode($ticketCategory->array_options['options_ticket_category_config'] ?? '', true);
        if (!is_array($config) || !array_key_exists('photo_visible', $config) || array_key_exists('audio_visible', $config)) {
            continue;
        }

        $config['audio_visible']  = $config['photo_visible'];
        $config['audio_required'] = '';

        $order         = is_array($config['order'] ?? null) ? $config['order'] : [];
        $photoPosition = array_search('photo', $order, true);
        if ($photoPosition !== false && !in_array('audio', $order, true)) {
            array_splice($order, $photoPosition + 1, 0, ['audio']);
            $config['order'] = $order;
        }

        $ticketCategory->table_element = 'categorie';
        $ticketCategory->array_options['options_ticket_category_config'] = json_encode($config);
        // A failure leaves the constant unset, so the next call tries again
        if ($ticketCategory->updateExtraField('ticket_category_config') <= 0) {
            return -1;
        }
        $updated++;
    }

    dolibarr_set_const($db, 'DIGIRISKDOLIBARR_TICKET_VOICE_NOTES_BACKWARD_COMPATIBILITY', 1, 'integer', 0, '', $conf->entity);

    return $updated;
}

/**
 * Give a ticket category the default value of the configuration keys it never had (#5710)
 *
 * A key already there is kept, even empty: the category configuration page writes the visibility of every
 * field each time it saves, so an empty value is a choice, while a missing one never was.
 *
 * @param  int   $categoryId Ticket category
 * @param  array $defaults   Default values, see digiriskdolibarr_ticket_default_category_config()
 * @return int               1 if keys were added, 0 if none was missing, -1 on error
 */
function digiriskdolibarr_ticket_complete_category_config(int $categoryId, array $defaults): int
{
    global $db;

    require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';

    $category = new Categorie($db);
    if ($categoryId <= 0 || $category->fetch($categoryId) <= 0) {
        return -1;
    }

    $config = json_decode($category->array_options['options_ticket_category_config'] ?? '', true);
    $config = is_array($config) ? $config : [];

    $missingConfig = array_diff_key($defaults, $config);
    if (empty($missingConfig)) {
        return 0;
    }

    $category->table_element = 'categorie';
    $category->array_options['options_ticket_category_config'] = json_encode(array_merge($config, $missingConfig));

    return $category->updateExtraField('ticket_category_config') > 0 ? 1 : -1;
}

/**
 * Speak the language of the browser on the public ticket interface (#2577)
 *
 * With the multilingual support enabled, the declarant reads the interface, and the categories translated on their
 * card, in the language of the browser rather than in the default language of the instance. A language forced on
 * the URL keeps priority, as everywhere in Dolibarr. Without the multilingual support, nothing changes.
 *
 * To be called once the entity of the interface is loaded: its own setup decides.
 *
 * @param  string[] $domains Language files the page needs besides those of the modules
 * @return void
 */
function digiriskdolibarr_ticket_public_set_browser_lang(array $domains = []): void
{
    global $conf, $langs;

    if (!getDolGlobalInt('MAIN_MULTILANGS') || GETPOST('lang', 'aZ09') || empty($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
        return;
    }

    $browserLangs = new Translate('', $conf);
    $browserLangs->setDefaultLang('auto');
    if ($browserLangs->getDefaultLang() === $langs->getDefaultLang()) {
        return;
    }

    // The files already loaded stay in the former language: a new object loads them again, the core ones first as
    // main.inc.php does, so the same definition wins as before
    $langs = $browserLangs;
    $langs->loadLangs(['main', 'dict']);
    saturne_load_langs($domains);
}

/**
 * Label or description of a ticket category, in the language of the page (#2577)
 *
 * Categorie::fetch() already swaps them for their translation, but on the exact language code only: a browser in
 * en_US would miss a category translated in en_GB. The first translation in the same language is taken then, the
 * value of the card when there is none.
 *
 * @param  Categorie $category Category fetched with its translations
 * @param  string    $field    'label' or 'description'
 * @return string              Text to show
 */
function digiriskdolibarr_ticket_category_translation(Categorie $category, string $field): string
{
    global $langs;

    $value = (string) ($field === 'description' ? $category->description : $category->label);

    $translations = is_array($category->multilangs) ? $category->multilangs : [];
    if (!empty($translations[$langs->getDefaultLang()][$field])) {
        return $value;
    }

    foreach ($translations as $lang => $translation) {
        if (strpos((string) $lang, $langs->shortlang . '_') === 0 && !empty($translation[$field])) {
            return (string) $translation[$field];
        }
    }

    return $value;
}

/**
 * Whether a label of the public ticket interface set in Configuration → Tickets is left to its default (#5909)
 *
 * These settings are saved once for every language. A label is left to its default when it is empty, or when it holds
 * the default text as the setup page saved it: in the language of whoever saved it, whichever language that was.
 *
 * @param  string $value   Value of the setting
 * @param  string $langKey Translation key of its default, in the language file of Digirisk
 * @return bool            True when the label is to be shown through its translation key
 */
function digiriskdolibarr_ticket_public_label_is_default(string $value, string $langKey): bool
{
    global $conf;

    // Text without the markup the editor of the setup page may add
    $toText = static function (string $label): string {
        return trim(html_entity_decode(strip_tags($label), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    };

    $text = $toText($value);
    if ($text === '' || $text === $langKey) {
        return true;
    }

    // The default text in each language of the module, read once per page
    static $defaults = [];
    if (!isset($defaults[$langKey])) {
        $defaults[$langKey] = [];
        foreach (glob(__DIR__ . '/../langs/*', GLOB_ONLYDIR) ?: [] as $langDir) {
            $langsOfDir = new Translate('', $conf);
            $langsOfDir->setDefaultLang(basename($langDir));
            $langsOfDir->load('digiriskdolibarr@digiriskdolibarr');
            $defaults[$langKey][] = $toText($langsOfDir->transnoentitiesnoconv($langKey));
        }
    }

    return in_array($text, $defaults[$langKey], true);
}

/**
 * A label of the public ticket interface set in Configuration → Tickets, in the language of the page (#5909)
 *
 * Left to its default, the label is translated like the rest of the page; a label of its own is shown as typed, or
 * translated when it is itself a translation key.
 *
 * @param  string $value   Value of the setting
 * @param  string $langKey Translation key of its default, in the language file of Digirisk
 * @return string          Label to show, not escaped, like the setting it replaces
 */
function digiriskdolibarr_ticket_public_label(string $value, string $langKey): string
{
    global $langs;

    return $langs->transnoentities(digiriskdolibarr_ticket_public_label_is_default($value, $langKey) ? $langKey : $value);
}

/**
 * Languages a label of the public ticket interface may be typed in: those of the module, one per directory of its
 * langs folder (#5921)
 *
 * @return string[] Language codes, as en_US, in alphabetical order
 */
function digiriskdolibarr_ticket_public_label_languages(): array
{
    static $languages = null;

    if ($languages === null) {
        $languages = array_map('basename', glob(__DIR__ . '/../langs/*_*', GLOB_ONLYDIR) ?: []);
        sort($languages);
    }

    return $languages;
}

/**
 * Value of a label setting of the public ticket interface (#5921)
 *
 * @param  string $constName Name of the setting
 * @param  bool   $global    True for a setting saved for every entity (entity 0), false for one of the current entity
 * @return string            Value of the setting, '' when not set
 */
function digiriskdolibarr_ticket_public_label_read(string $constName, bool $global = false): string
{
    global $db;

    return $global ? (string) dolibarr_get_const($db, $constName, 0) : getDolGlobalString($constName);
}

/**
 * A label of the public ticket interface as typed for the language of the page (#5921)
 *
 * Each label of Configuration → Tickets may be typed language by language, in the setting suffixed by the language
 * code (DIGIRISKDOLIBARR_TICKET_PARENT_CATEGORY_LABEL_en_US). The page takes its own language, else the language of
 * the module of the same family: en_GB takes the en_US label, fr_BE the fr_FR one.
 *
 * @param  string $constName Setting of the label, as DIGIRISKDOLIBARR_TICKET_PARENT_CATEGORY_LABEL
 * @param  bool   $global    True for a setting saved for every entity (entity 0), false for one of the current entity
 * @return string            Label typed for the language of the page, '' when none was typed
 */
function digiriskdolibarr_ticket_public_label_of_language(string $constName, bool $global = false): string
{
    global $langs;

    $pageLanguage = (string) $langs->defaultlang;
    $candidates   = [$pageLanguage];
    foreach (digiriskdolibarr_ticket_public_label_languages() as $moduleLanguage) {
        if ($moduleLanguage !== $pageLanguage && explode('_', $moduleLanguage)[0] === explode('_', $pageLanguage)[0]) {
            $candidates[] = $moduleLanguage;
        }
    }

    foreach ($candidates as $candidate) {
        $value = trim(digiriskdolibarr_ticket_public_label_read($constName . '_' . $candidate, $global));
        if ($value !== '') {
            return $value;
        }
    }

    return '';
}

/**
 * A label of the public ticket interface set in Configuration → Tickets, in the language of the page (#5921)
 *
 * The label typed for the language of the page comes first (see digiriskdolibarr_ticket_public_label_of_language());
 * without one, the value common to every language, translated when left to its default (#5909).
 *
 * @param  string $constName Setting of the label, as DIGIRISKDOLIBARR_TICKET_PARENT_CATEGORY_LABEL
 * @param  string $langKey   Translation key of its default, in the language file of Digirisk
 * @param  bool   $global    True for a setting saved for every entity (entity 0), false for one of the current entity
 * @return string            Label to show, not escaped, like the setting it replaces
 */
function digiriskdolibarr_ticket_public_label_setting(string $constName, string $langKey, bool $global = false): string
{
    $ofLanguage = digiriskdolibarr_ticket_public_label_of_language($constName, $global);

    return $ofLanguage !== '' ? $ofLanguage : digiriskdolibarr_ticket_public_label(digiriskdolibarr_ticket_public_label_read($constName, $global), $langKey);
}

/**
 * Saves the values of a label of the public ticket interface typed language by language on the setup page (#5921)
 *
 * One input per language of the module, named after the input of the common value and the language code
 * (parentCategoryLabel_en_US). An emptied input removes the setting: that language takes the common value again.
 *
 * @param  string $constName Setting of the label, as DIGIRISKDOLIBARR_TICKET_PARENT_CATEGORY_LABEL
 * @param  string $inputName Name of the input of the common value
 * @param  string $check     Check applied to the posted values (see GETPOST)
 * @param  int    $entity    Entity of the settings, 0 for every entity
 * @return void
 */
function digiriskdolibarr_ticket_public_label_save_languages(string $constName, string $inputName, string $check, int $entity): void
{
    global $db;

    foreach (digiriskdolibarr_ticket_public_label_languages() as $language) {
        $value = trim((string) GETPOST($inputName . '_' . $language, $check));
        if ($value === '') {
            dolibarr_del_const($db, $constName . '_' . $language, $entity);
        } else {
            dolibarr_set_const($db, $constName . '_' . $language, $value, 'chaine', 0, '', $entity);
        }
    }
}

/**
 * Inputs of a label of the public ticket interface, one per language of the module, for the setup page (#5921)
 *
 * Folded under the input of the common value, unfolded once a language has its own label.
 *
 * @param  string $constName Setting of the label, as DIGIRISKDOLIBARR_TICKET_PARENT_CATEGORY_LABEL
 * @param  string $inputName Name of the input of the common value
 * @param  bool   $global    True for a setting saved for every entity (entity 0), false for one of the current entity
 * @return string            HTML of the inputs
 */
function digiriskdolibarr_ticket_public_label_languages_inputs(string $constName, string $inputName, bool $global = false): string
{
    global $langs;

    $langs->load('languages');

    $rows   = '';
    $filled = 0;
    foreach (digiriskdolibarr_ticket_public_label_languages() as $language) {
        $value   = digiriskdolibarr_ticket_public_label_read($constName . '_' . $language, $global);
        $filled += (trim($value) !== '' ? 1 : 0);
        $inputId = $inputName . '_' . $language;
        $rows   .= '<tr><td class="nowraponall"><label for="' . $inputId . '">' . $langs->trans('Language_' . $language) . '</label></td>';
        $rows   .= '<td><input type="text" class="minwidth300" id="' . $inputId . '" name="' . $inputId . '" value="' . dol_escape_htmltag($value) . '"></td></tr>';
    }

    $out  = '<details class="left"' . ($filled > 0 ? ' open' : '') . '>';
    $out .= '<summary>' . $langs->trans('TicketPublicLabelPerLanguage', $filled) . '</summary>';
    $out .= '<table class="nobordernopadding">' . $rows . '</table>';
    $out .= '<div class="opacitymedium">' . $langs->trans('TicketPublicLabelPerLanguageHelp') . '</div>';
    $out .= '</details>';

    return $out;
}

/**
 * Value of the native picker of the ticket card for a date extrafield (#4585)
 *
 * A date is picked by an input of type date, a datetime by an input of type datetime-local whose hour is the one of
 * the timezone of the user, as the date selector of Dolibarr shows it.
 *
 * @param  int|string|null $value Timestamp stored in the extrafield
 * @param  string          $type  Type of the extrafield: date or datetime
 * @return string                 Y-m-d, or Y-m-dTH:i for a datetime, empty without date
 */
function digiriskdolibarr_ticket_card_date_input_value($value, string $type): string
{
    if (!is_numeric($value) || (int) $value == 0) {
        return '';
    }

    return $type == 'datetime' ? dol_print_date((int) $value, '%Y-%m-%dT%H:%M', 'tzuserrel') : dol_print_date((int) $value, '%Y-%m-%d');
}

/**
 * Timestamp of a date extrafield picked on the ticket card (#4585)
 *
 * Read as the date selector of Dolibarr stores it: a datetime at its hour in the timezone of the user, a date at noon.
 *
 * @param  string           $value Value of the native picker: Y-m-d, or Y-m-dTH:i for a datetime
 * @param  string           $type  Type of the extrafield: date or datetime
 * @return int|string|false        Timestamp, empty string when the date is cleared, false when the value is not a date
 */
function digiriskdolibarr_ticket_card_date_from_input(string $value, string $type)
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?$/', $value, $matches)) {
        return false;
    }

    if ($type == 'datetime') {
        $timestamp = dol_mktime((int) ($matches[4] ?? 0), (int) ($matches[5] ?? 0), 0, (int) $matches[2], (int) $matches[3], (int) $matches[1], 'tzuserrel');
    } else {
        $timestamp = dol_mktime(12, 0, 0, (int) $matches[2], (int) $matches[3], (int) $matches[1]);
    }

    return is_numeric($timestamp) ? (int) $timestamp : false;
}

/**
 * Fields added from the ticket category configuration that the Digirisk card of a ticket shows (#6008)
 *
 * The ones offered on all the categories or on one of the ticket, and holding a value, in the order of their position.
 * The ticket keeps the category and the subcategory picked on the public interface: a field offered on a parent of
 * them was offered by the form too
 *
 * @param  ExtraFields $extraFields Extrafields of the ticket, fetched
 * @param  Ticket      $ticket      Ticket, with its extrafields
 * @return string[]                 Field keys
 * @throws Exception
 */
function digiriskdolibarr_ticket_card_custom_fields(ExtraFields $extraFields, Ticket $ticket): array
{
    global $db;

    require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';

    $ticketCategoryIds = [];
    $categoryIds       = (new Categorie($db))->containing($ticket->id, Categorie::TYPE_TICKET, 'id');
    foreach (is_array($categoryIds) ? $categoryIds : [] as $categoryId) {
        $ticketCategoryIds[(int) $categoryId] = true;

        $category     = new Categorie($db);
        $category->id = (int) $categoryId;
        foreach ($category->get_all_ways() as $way) {
            foreach ($way as $wayCategory) {
                $ticketCategoryIds[(int) $wayCategory->id] = true;
            }
        }
    }

    $fields = [];
    foreach (array_keys($extraFields->attributes['ticket']['label'] ?? []) as $key) {
        if (!digiriskdolibarr_ticket_is_custom_extrafield($extraFields, $key)) {
            continue;
        }
        $value = $ticket->array_options['options_' . $key] ?? null;
        if ($value === null || (string) $value === '') {
            continue;
        }
        $fieldCategories = digiriskdolibarr_ticket_extrafield_categories($extraFields->attributes['ticket']['param'][$key] ?? '');
        if (!empty($fieldCategories) && empty(array_intersect_key(array_flip($fieldCategories), $ticketCategoryIds))) {
            continue;
        }
        $fields[$key] = (int) ($extraFields->attributes['ticket']['pos'][$key] ?? 0);
    }
    asort($fields);

    return array_keys($fields);
}

/**
 * Value of a field added from the ticket category configuration, as the Digirisk card of a ticket prints it (#6008)
 *
 * A list prints the label of the choice, a date its date and hour, a boolean Yes or No. Stars are printed as characters:
 * the output of Dolibarr would save a click on them by its own request, out of the history of the ticket
 *
 * @param  ExtraFields $extraFields Extrafields of the ticket, fetched
 * @param  string      $key         Field key
 * @param  mixed       $value       Value stored
 * @return string                   HTML
 */
function digiriskdolibarr_ticket_card_custom_field_output(ExtraFields $extraFields, string $key, $value): string
{
    $type = $extraFields->attributes['ticket']['type'][$key] ?? '';
    if ($type == 'stars') {
        $size = max(1, (int) ($extraFields->attributes['ticket']['size'][$key] ?? 5));

        return dol_escape_htmltag(digiriskdolibarr_ticket_stars_text((int) $value, $size));
    }
    // Yes or No, as its editor offers it, rather than the disabled checkbox of Dolibarr
    if ($type == 'boolean') {
        return dol_escape_htmltag(yn(empty($value) ? 0 : 1));
    }

    return $extraFields->showOutputField($key, $value, '', 'ticket');
}

/**
 * Stars as characters: the filled ones, then the empty ones
 *
 * @param  int    $count Filled stars
 * @param  int    $size  Stars in all
 * @return string        Characters
 */
function digiriskdolibarr_ticket_stars_text(int $count, int $size): string
{
    $count = min(max(0, $count), $size);

    return str_repeat('★', $count) . str_repeat('☆', $size - $count);
}

/**
 * How the Digirisk card of a ticket edits in place a field added from the ticket category configuration (#6008)
 *
 * With the editor of the other fields of its registers block (js/modules/ticket.js): a text, a number, a date, a
 * list. A field from a table, a link or several choices is only shown, as that editor has no input for it
 *
 * @param  ExtraFields $extraFields Extrafields of the ticket, fetched
 * @param  string      $key         Field key
 * @param  mixed       $value       Value stored
 * @return array{type: string, raw: string, options: array<string, string>}|null Editor input, value it starts from and
 *                                                                               choices of a list ; null when only shown
 */
function digiriskdolibarr_ticket_card_custom_field_editor(ExtraFields $extraFields, string $key, $value): ?array
{
    global $langs;

    $type    = (string) ($extraFields->attributes['ticket']['type'][$key] ?? '');
    $raw     = is_array($value) ? '' : (string) $value;
    $options = [];

    switch ($type) {
        case 'varchar':
        case 'phone':
        case 'mail':
        case 'url':
        case 'ip':
        case 'double':
        case 'price':
            $inputType = 'text';
            break;
        case 'int':
            $inputType = 'number';
            break;
        case 'text':
        case 'html':
            $inputType = 'textarea';
            break;
        case 'date':
        case 'datetime':
            $inputType = $type == 'datetime' ? 'datetime-local' : 'date';
            $raw       = digiriskdolibarr_ticket_card_date_input_value($value, $type);
            break;
        case 'select':
        case 'radio':
            $inputType = 'select';
            $options   = ['' => ''];
            $choices   = $extraFields->attributes['ticket']['param'][$key]['options'] ?? [];
            // The categories a field created before #5986 kept among its values are no choice of it
            unset($choices['categories']);
            foreach (is_array($choices) ? $choices : [] as $choiceKey => $choiceLabel) {
                $options[(string) $choiceKey] = $langs->transnoentities((string) $choiceLabel);
            }
            break;
        case 'boolean':
            $inputType = 'select';
            $options   = ['0' => $langs->transnoentities('No'), '1' => $langs->transnoentities('Yes')];
            $raw       = empty($value) ? '0' : '1';
            break;
        case 'stars':
            $inputType = 'select';
            $size      = max(1, (int) ($extraFields->attributes['ticket']['size'][$key] ?? 5));
            for ($i = 0; $i <= $size; $i++) {
                $options[(string) $i] = digiriskdolibarr_ticket_stars_text($i, $size);
            }
            $raw = (string) (int) $value;
            break;
        default:
            return null;
    }

    return ['type' => $inputType, 'raw' => $raw, 'options' => $options];
}

/**
 * Type, group and assigned user of the tickets declared on the public interface (#3158, #2954)
 *
 * The declarant is asked for none of them. Without any setup of the entity, they stay what they have always been:
 * type and group « Other », and nobody assigned.
 *
 * @return array{type_code: string, category_code: string, fk_user_assign: int} Values to set on the ticket
 */
function digiriskdolibarr_ticket_public_defaults(): array
{
    global $db;

    $assignedUserID = getDolGlobalInt('DIGIRISKDOLIBARR_TICKET_PUBLIC_USER_ASSIGN');
    if ($assignedUserID > 0) {
        // Someone who left keeps no declaration: it would wait for a person who no longer signs in
        $assignedUser = new User($db);
        if ($assignedUser->fetch($assignedUserID) <= 0 || (int) $assignedUser->status !== User::STATUS_ENABLED) {
            $assignedUserID = 0;
        }
    }

    return [
        'type_code'      => getDolGlobalString('DIGIRISKDOLIBARR_TICKET_PUBLIC_TYPE_CODE') ?: 'OTHER',
        'category_code'  => getDolGlobalString('DIGIRISKDOLIBARR_TICKET_PUBLIC_GROUP_CODE') ?: 'OTHER',
        'fk_user_assign' => max(0, $assignedUserID),
    ];
}

/**
 * Whether the public ticket interface of the entity may be used by the visitor (#5549)
 *
 * Without a PIN code set for the entity, everyone may declare. With one, only the session that typed it: the
 * session keeps a hash of the code it unlocked, so changing the code locks the interface again for everyone.
 *
 * @param  int  $entity Entity of the public interface
 * @return bool         True when the declaration form may be shown and its actions processed
 */
function digiriskdolibarr_ticket_public_pin_unlocked(int $entity): bool
{
    $pin = getDolGlobalString('DIGIRISKDOLIBARR_TICKET_PUBLIC_INTERFACE_PIN');
    if ($pin === '') {
        return true;
    }

    return hash_equals(hash('sha256', $pin), (string) ($_SESSION['digiriskdolibarr_ticket_public_pin'][$entity] ?? ''));
}

/**
 * Check the PIN code typed on the public ticket interface, and unlock it for the session when it matches
 *
 * At most five wrong codes per quarter of an hour and per session, each one answered a second later, so the code
 * cannot be found by trying them all.
 *
 * @param  string $pin    Code typed by the visitor
 * @param  int    $entity Entity of the public interface
 * @return int            1 unlocked, 0 wrong code, < 0 too many attempts: minutes left to wait, as a negative
 */
function digiriskdolibarr_ticket_public_pin_check(string $pin, int $entity): int
{
    $now         = dol_now();
    $lockSeconds = 900;
    $attempts    = array_values(array_filter((array) ($_SESSION['digiriskdolibarr_ticket_public_pin_attempts'] ?? []), static function ($attempt) use ($now, $lockSeconds): bool {
        return (int) $attempt > $now - $lockSeconds;
    }));
    if (count($attempts) >= 5) {
        $_SESSION['digiriskdolibarr_ticket_public_pin_attempts'] = $attempts;

        return -max(1, (int) ceil((min($attempts) + $lockSeconds - $now) / 60));
    }

    $expected = getDolGlobalString('DIGIRISKDOLIBARR_TICKET_PUBLIC_INTERFACE_PIN');
    if ($expected !== '' && hash_equals($expected, $pin)) {
        $_SESSION['digiriskdolibarr_ticket_public_pin'][$entity] = hash('sha256', $expected);
        unset($_SESSION['digiriskdolibarr_ticket_public_pin_attempts']);

        return 1;
    }

    $attempts[] = $now;
    $_SESSION['digiriskdolibarr_ticket_public_pin_attempts'] = $attempts;
    sleep(1);

    return 0;
}

/**
 * Fingerprint of a declaration posted by the public ticket interface (#5988)
 *
 * The security token and the captcha code are left out: they change from one display of the form to the next,
 * the declaration staying the same. To be taken before the page completes $_POST for the extrafields (location,
 * date), which would give another fingerprint to the ticket it creates.
 *
 * @param  array  $post Data posted by the declaration form
 * @return string       SHA-256 of the declaration
 */
function digiriskdolibarr_ticket_public_post_fingerprint(array $post): string
{
    unset($post['token'], $post['code']);
    ksort($post);

    return hash('sha256', (string) json_encode($post));
}

/**
 * Tracking ID of the ticket the session already created from the same declaration, within the last hour (#5988)
 *
 * Clicks on the button while the form is sent, or the form sent again from the history of the browser, post the same
 * declaration a second time. The requests of a session are processed one after the other (its file stays locked until
 * the end of the page), so the second one finds the first ticket remembered.
 *
 * @param  string $fingerprint Fingerprint of the declaration posted, see digiriskdolibarr_ticket_public_post_fingerprint()
 * @return string              Tracking ID of the ticket already created, empty when the declaration is a new one
 */
function digiriskdolibarr_ticket_public_sent_track_id(string $fingerprint): string
{
    $since = dol_now() - 3600;
    $sent  = array_filter((array) ($_SESSION['digiriskdolibarr_ticket_public_sent'] ?? []), static function ($declaration) use ($since): bool {
        return is_array($declaration) && (int) ($declaration['date'] ?? 0) > $since;
    });
    $_SESSION['digiriskdolibarr_ticket_public_sent'] = $sent;

    return (string) ($sent[$fingerprint]['track_id'] ?? '');
}

/**
 * Remember for the session the ticket just created from a declaration of the public interface (#5988)
 *
 * @param  string $fingerprint Fingerprint of the declaration posted, see digiriskdolibarr_ticket_public_post_fingerprint()
 * @param  string $trackId     Tracking ID of the ticket created from it
 * @return void
 */
function digiriskdolibarr_ticket_public_remember_sent(string $fingerprint, string $trackId): void
{
    $_SESSION['digiriskdolibarr_ticket_public_sent'][$fingerprint] = ['track_id' => $trackId, 'date' => dol_now()];
}

/**
 * Address of the public ticket interface the documents send people to
 *
 * The interface shared between entities comes first when Multicompany is enabled, the one of the entity
 * otherwise, the order the documents always picked their QR code in. Within an interface, the address
 * chosen in the configuration of the tickets (origin, short or external) is used, the origin one when the
 * chosen one is empty, and the address of this server when nothing was ever saved.
 *
 * @return string Full URL
 */
function digiriskdolibarr_ticket_public_interface_url(): string
{
    global $conf;

    $publicInterfaceTypes = isModEnabled('multicompany') ? ['multicompany', 'current'] : ['current'];
    foreach ($publicInterfaceTypes as $publicInterfaceType) {
        $url = digiriskdolibarr_ticket_public_interface_type_url($publicInterfaceType, false);
        if ($url !== '') {
            return $url;
        }
    }

    return dol_buildpath('/digiriskdolibarr/public/ticket/create_ticket.php', 2) . '?entity=' . $conf->entity;
}

/**
 * Address of one public ticket interface, the one its QR code of the configuration of the tickets encodes (#4460)
 *
 * The address chosen in the configuration of the tickets (origin, short or external), the origin one when the chosen
 * one is empty, and the address of this server when nothing was ever saved: with the entity for the interface of the
 * entity, without for the one shared between entities, that asks for the entity.
 *
 * @param  string $publicInterfaceType current for the interface of the entity, multicompany for the shared one
 * @param  bool   $serverFallback      False to get an empty string when nothing was ever saved
 * @return string                      Full URL
 */
function digiriskdolibarr_ticket_public_interface_type_url(string $publicInterfaceType, bool $serverFallback = true): string
{
    global $conf;

    $constPrefix = 'DIGIRISKDOLIBARR_TICKET_' . dol_strtoupper($publicInterfaceType) . '_PUBLIC_INTERFACE_';
    foreach (['origin', 'short', 'external'] as $urlType) {
        $url = getDolGlobalString($constPrefix . 'URL_' . dol_strtoupper($urlType));
        if (getDolGlobalString($constPrefix . 'RADIO') == $urlType . dol_ucfirst($publicInterfaceType) . 'TicketPublicInterfaceURL' && dol_strlen($url)) {
            return $url;
        }
    }
    if (getDolGlobalString($constPrefix . 'URL_ORIGIN')) {
        return getDolGlobalString($constPrefix . 'URL_ORIGIN');
    }
    if (!$serverFallback) {
        return '';
    }

    return dol_buildpath('/digiriskdolibarr/public/ticket/create_ticket.php', 2) . ($publicInterfaceType == 'multicompany' ? '' : '?entity=' . $conf->entity);
}

/**
 * QR code of the public ticket interface, for the document being generated
 *
 * Follows the address configured at that moment: a code stored once kept pointing to an address changed
 * since, and a document generated before anyone pressed the button of the configuration printed N/A in its
 * place. Drawing it takes about half a second though, and the archive of the risk assessment document draws
 * one per groupment and work unit, all for the same address. So the code is drawn once per address, and
 * per version of the drawing, under a name made from both, then copied for each document: the ODT
 * templates resize the image in place to fit their cell, the copy keeps the drawn one intact. The drawn
 * code stays out of temp/, which Saturne empties after each ODT document.
 *
 * The copy goes under a name of its own: ticketqrcode.png was shared by the generations running at the same time, one
 * took the code of another or lost it. Given a generator, the copy is one of its temporary files, deleted when the
 * generation ends; without, the caller deletes it once drawn. For the same reason the code is drawn under a name of
 * its own, then renamed: a generation never copies a code another one is still drawing.
 *
 * @param  string                    $url       Address to encode
 * @param  SaturneDocumentModel|null $generator ODT generator running, null for a file the caller deletes
 * @return string                               Path of the PNG image, empty when it could not be drawn
 * @throws Exception
 */
function digiriskdolibarr_ticket_qrcode_file(string $url, ?SaturneDocumentModel $generator = null): string
{
    global $conf;

    require_once __DIR__ . '/digiriskdolibarr_mobile.lib.php';

    $outputDir = $conf->digiriskdolibarr->multidir_output[$conf->entity ?: 1];
    $tempDir   = $outputDir . '/temp/';
    if ($generator !== null) {
        $filePath = $generator->getTempFilePath($tempDir, 'ticketqrcode', 'png');
    } else {
        $filePath = $tempDir . 'ticketqrcode_' . uniqid() . bin2hex(random_bytes(4)) . '.png';
    }
    $drawnDir = $outputDir . '/qrcodecache';
    $drawn    = $drawnDir . '/ticketqrcode_' . md5($url . '|' . (int) @filemtime(__DIR__ . '/digiriskdolibarr_mobile.lib.php')) . '.png';

    if (!is_file($drawn)) {
        // Codes of an address or a drawing replaced since
        foreach (glob($drawnDir . '/ticketqrcode_*.png') ?: [] as $staleFile) {
            @unlink($staleFile);
        }
        $drawing = $drawnDir . '/drawing_' . uniqid() . bin2hex(random_bytes(4)) . '.png';
        if (!digiriskGetQrCodePng($url, $drawing) || !@rename($drawing, $drawn)) {
            @unlink($drawing);
            if (!is_file($drawn)) {
                return '';
            }
        }
    }

    dol_mkdir(dirname($filePath));

    return @copy($drawn, $filePath) ? $filePath : '';
}

/**
 * Files of the ticket directory a mail can carry (#4650): public interface photos, generated documents,
 * attachments of earlier messages. Most recent first
 *
 * @param  Ticket $ticket Ticket
 * @return array          dol_dir_list() entries, size included
 */
function digiriskdolibarr_ticket_files(Ticket $ticket): array
{
    global $conf;

    require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';

    return dol_dir_list($conf->ticket->dir_output . '/' . dol_sanitizeFileName($ticket->ref), 'files', 0, '', ['(\.meta|_preview.*\.png)$', '^\.'], 'date', SORT_DESC, 1);
}

/**
 * Copy a document generated elsewhere (QQOQCCP, #5591) among the files of the ticket, where its "Attached files" tab
 * and the "Attach ticket files" selector of its mail offer it
 *
 * @param  Ticket $ticket   Ticket
 * @param  string $filePath Full path of the document
 * @return int              1 if OK, -1 if KO
 */
function digiriskdolibarr_ticket_attach_file(Ticket $ticket, string $filePath): int
{
    global $conf, $db;

    require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
    require_once DOL_DOCUMENT_ROOT . '/ecm/class/ecmfiles.class.php';

    $ticketDir = $conf->ticket->dir_output . '/' . dol_sanitizeFileName($ticket->ref);
    $fileName  = basename($filePath);
    if (dol_mkdir($ticketDir) < 0 || dol_copy($filePath, $ticketDir . '/' . $fileName) <= 0) {
        return -1;
    }

    // Indexed as a file of the ticket, unless a copy of the same name already was
    $ecmFile = new EcmFiles($db);
    if ($ecmFile->fetch(0, '', ltrim(preg_replace('/^' . preg_quote(DOL_DATA_ROOT, '/') . '/', '', $ticketDir), '/\\') . '/' . $fileName) > 0) {
        return 1;
    }

    return addFileIntoDatabaseIndex($ticketDir, $fileName, $filePath, 'generated', 0, $ticket) > 0 ? 1 : -1;
}

/**
 * Options of the "Attach ticket files" selector, for Form::multiselectarray()
 *
 * @param  array $files Files of the ticket, from digiriskdolibarr_ticket_files()
 * @return array        Options, the escaped file name as id
 */
function digiriskdolibarr_ticket_files_options(array $files): array
{
    $options = [];
    foreach ($files as $file) {
        $fileSize  = dol_print_size($file['size'], 1, 1);
        $options[] = [
            'id'        => dol_escape_htmltag($file['name']),
            'label'     => $file['name'] . ' (' . $fileSize . ')',
            // A span, not the <i> of img_mime(): the data-html of the option only keeps a few tags.
            'labelhtml' => '<span class="fa fa-' . dol_mimetype($file['name'], '', 4) . ' pictofixedwidth"></span>' . dol_escape_htmltag($file['name']) . ' <span class="opacitymedium">' . $fileSize . '</span>',
        ];
    }

    return $options;
}

/**
 * Files of the ticket picked in the "Attach ticket files" selector
 *
 * A name is only accepted if it is in the listing of the ticket directory, so nothing outside of it can
 * be attached. The listing is keyed by the same filter GETPOST applies: it alters some names (double
 * spaces), which would otherwise drop the file without a word.
 *
 * @param  Ticket $ticket Ticket
 * @param  array  $names  Names posted by the selector, read with GETPOST(..., 'array')
 * @return array          dol_dir_list() entries of the picked files, each one once
 */
function digiriskdolibarr_ticket_linked_files(Ticket $ticket, array $names): array
{
    if (empty($names)) {
        return [];
    }

    $ticketFiles = [];
    foreach (digiriskdolibarr_ticket_files($ticket) as $ticketFile) {
        $ticketFiles[sanitizeVal($ticketFile['name'], 'alphanohtml')] = $ticketFile;
    }

    $linkedFiles = [];
    foreach ($names as $name) {
        if (is_string($name) && isset($ticketFiles[$name])) {
            $linkedFiles[$name] = $ticketFiles[$name];
        }
    }

    return array_values($linkedFiles);
}

/**
 * Public download links of files of the ticket, to send them by mail instead of attaching them (#4650)
 *
 * Each file gets the share key of the core (llx_ecm_files.share, the "Share" box of the file list), created
 * when missing, along with the index of the file when it has none. The link stays valid until the share is
 * removed from that list.
 *
 * @param  Ticket $ticket Ticket the files belong to
 * @param  array  $files  dol_dir_list() entries, from digiriskdolibarr_ticket_linked_files()
 * @return array          Links keyed by file name; a file whose index could not be written is left out
 */
function digiriskdolibarr_ticket_files_share_links(Ticket $ticket, array $files): array
{
    global $db, $dolibarr_main_url_root, $user;

    require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
    require_once DOL_DOCUMENT_ROOT . '/core/lib/security2.lib.php';
    require_once DOL_DOCUMENT_ROOT . '/ecm/class/ecmfiles.class.php';

    // As the file list of the core: the address of the configuration file, not the one of the current request
    $urlWithoutUrlRoot = preg_replace('/' . preg_quote(DOL_URL_ROOT, '/') . '$/i', '', trim($dolibarr_main_url_root));
    $urlWithRoot       = $urlWithoutUrlRoot . DOL_URL_ROOT;

    $links = [];
    foreach ($files as $file) {
        // The index keeps the directory relative to the documents root, entity included ("2/ticket/..."),
        // computed as addFileIntoDatabaseIndex() does
        $relativePath = ltrim(preg_replace('/^' . preg_quote(DOL_DATA_ROOT, '/') . '/', '', $file['path']), '/\\') . '/' . $file['name'];

        $ecmFile = new EcmFiles($db);
        if ($ecmFile->fetch(0, '', $relativePath) <= 0) {
            if (addFileIntoDatabaseIndex($file['path'], $file['name'], $file['name'], 'uploaded', 1, $ticket) <= 0 || $ecmFile->fetch(0, '', $relativePath) <= 0) {
                dol_syslog('digiriskdolibarr_ticket_files_share_links: no index for ' . $file['fullname'], LOG_WARNING);
                continue;
            }
        }
        if (empty($ecmFile->share)) {
            $ecmFile->share = getRandomPassword(true);
            if ($ecmFile->update($user) <= 0) {
                dol_syslog('digiriskdolibarr_ticket_files_share_links: share key not saved for ' . $file['fullname'] . ': ' . $ecmFile->error, LOG_WARNING);
                continue;
            }
        }

        $links[$file['name']] = $urlWithRoot . '/document.php?hashp=' . $ecmFile->share;
    }

    return $links;
}

/**
 * List of download links to put at the end of a ticket message (#4650)
 *
 * @param  array $files Files of the ticket, dol_dir_list() entries
 * @param  array $links Links keyed by file name, from digiriskdolibarr_ticket_files_share_links()
 * @return string       HTML block, empty when no file has a link
 */
function digiriskdolibarr_ticket_files_share_block(array $files, array $links): string
{
    global $langs;

    $items = '';
    foreach ($files as $file) {
        if (!empty($links[$file['name']])) {
            $items .= '<li><a href="' . dol_escape_htmltag($links[$file['name']]) . '">' . dol_escape_htmltag($file['name']) . '</a> (' . dol_print_size($file['size'], 1, 1) . ')</li>';
        }
    }

    return $items === '' ? '' : '<p><b>' . $langs->transnoentities('TicketFilesShareLinksTitle') . '</b></p><ul>' . $items . '</ul>';
}

/**
 * Subject of a ticket declared without one, taken from the start of its message (#5588)
 *
 * The public interface asks for no subject, which left an empty cell in the lists and the selectors. The
 * message is flattened to one line and cut on a word boundary; the full text stays in the message.
 *
 * @param  string $message   Ticket message, plain text or HTML
 * @param  int    $maxLength Longest subject, ellipsis included
 * @return string            Subject, empty when the message holds no text
 */
function digiriskdolibarr_ticket_subject_from_message(string $message, int $maxLength = 80): string
{
    // A closing block tag ends a line, or two paragraphs would be glued into one word
    $text = preg_replace('/<\/(p|div|li|tr|h[1-6])>/i', ' ', $message) ?? $message;
    // dol_string_nohtmltag() decodes without the single quotes and leaves tabs and non-breaking spaces
    $text = dol_html_entity_decode(dol_string_nohtmltag($text), ENT_QUOTES | ENT_HTML5);
    $text = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text) ?? $text);
    if (dol_strlen($text) <= $maxLength) {
        return $text;
    }

    // Cut after the last whole word, unless that word alone fills most of the room (a long URL)
    $excerpt   = dol_substr($text, 0, $maxLength - 1);
    $lastSpace = mb_strrpos($excerpt, ' ', 0, 'UTF-8');
    if ($lastSpace !== false && $lastSpace >= $maxLength / 2) {
        $excerpt = mb_substr($excerpt, 0, $lastSpace, 'UTF-8');
    }

    return rtrim($excerpt, ' ,;:.-') . '…';
}

/**
 * Give a subject to the tickets of an entity saved without one, from their message (#5588)
 *
 * Written straight in the table: Ticket::update() would run TICKET_MODIFY, which logs an event and may
 * notify for each ticket of the backlog. The modification date is kept, the ticket was not edited.
 *
 * @param  DoliDB $db     Database handler
 * @param  int    $entity Entity whose tickets are filled
 * @return int            Number of tickets given a subject, -1 on a database error
 */
function digiriskdolibarr_ticket_fill_empty_subjects(DoliDB $db, int $entity): int
{
    $sql  = 'SELECT t.rowid, t.message FROM ' . MAIN_DB_PREFIX . 'ticket AS t';
    $sql .= " WHERE (t.subject IS NULL OR TRIM(t.subject) = '')";
    $sql .= ' AND t.entity = ' . $entity;

    $resql = $db->query($sql);
    if (!$resql) {
        return -1;
    }

    $subjects = [];
    while ($obj = $db->fetch_object($resql)) {
        $subject = digiriskdolibarr_ticket_subject_from_message((string) $obj->message);
        if ($subject !== '') {
            $subjects[(int) $obj->rowid] = $subject;
        }
    }
    $db->free($resql);

    foreach ($subjects as $ticketId => $subject) {
        $sql = 'UPDATE ' . MAIN_DB_PREFIX . "ticket SET subject = '" . $db->escape($subject) . "', tms = tms WHERE rowid = " . $ticketId;
        if (!$db->query($sql)) {
            return -1;
        }
    }

    return count($subjects);
}

/**
 * Title of the success page of the public interface when no category of the ticket sets one (#4596)
 *
 * @return string Title, plain text with its variables
 */
function digiriskdolibarr_ticket_default_success_title(): string
{
    global $langs;

    return $langs->transnoentities('TicketSuccess') . ' __REF__';
}

/**
 * Title of the success page of the public interface (#4596), plain text set on a ticket category: what it holds is
 * shown as text, its variables as well, but __REF__ that stays the reference of the ticket as the page shows it
 *
 * @param  string $titleTemplate     Title set on the category, its variables included, empty for the default one
 * @param  array  $substitutionArray Variables of the ticket, as getCommonSubstitutionArray() gives them
 * @param  string $ticketRefDisplay  Reference of the ticket as shown, HTML: a link for a user allowed to read the
 *                                   tickets (see getNomUrlTicketPublic())
 * @return string                    Title, HTML
 */
function digiriskdolibarr_ticket_success_title(string $titleTemplate, array $substitutionArray, string $ticketRefDisplay): string
{
    global $langs;

    if (trim($titleTemplate) === '') {
        $titleTemplate = digiriskdolibarr_ticket_default_success_title();
    }

    // A variable of the ticket can hold what the declarant typed: it is shown, never run
    foreach ($substitutionArray as $substitutionKey => $substitutionValue) {
        $substitutionArray[$substitutionKey] = is_scalar($substitutionValue) ? dol_escape_htmltag((string) $substitutionValue) : '';
    }
    $substitutionArray['__REF__'] = $ticketRefDisplay;

    return make_substitutions(dol_escape_htmltag($titleTemplate), $substitutionArray, $langs);
}

/**
 * Mail a declaration sends for a ticket category, once the categories above it are read (#5898)
 *
 * As the other settings of the ticket categories: the deepest category that sets a value gives it, the template and the
 * recipients each on their own. A register sends one mail, to the recipients of its deepest category that has some, and
 * no longer one mail for each category of the path.
 *
 * @param  Categorie[] $categoryPath Ticket categories, from the highest one to the deepest one
 * @return array                     mail_template (id, 0 without any) and recipients (ids of users), then the label of
 *                                   the category that gives each one, mail_template_source and recipients_source
 */
function digiriskdolibarr_ticket_category_mail(array $categoryPath): array
{
    $mail = ['mail_template' => 0, 'recipients' => [], 'mail_template_source' => '', 'recipients_source' => ''];

    foreach ($categoryPath as $category) {
        $config = json_decode($category->array_options['options_ticket_category_config'] ?? '', true);
        $config = is_array($config) ? $config : [];

        // The empty entry of the template selector is stored as -1
        if ((int) ($config['mail_template'] ?? 0) > 0) {
            $mail['mail_template']        = (int) $config['mail_template'];
            $mail['mail_template_source'] = (string) $category->label;
        }
        $recipients = array_values(array_filter(array_map('intval', explode(',', (string) ($config['recipients'] ?? '')))));
        if (!empty($recipients)) {
            $mail['recipients']        = $recipients;
            $mail['recipients_source'] = (string) $category->label;
        }
    }

    return $mail;
}

/**
 * Mails a declaration sends for the ticket categories it is linked to: one for each category that has none of the
 * others under it (#5898)
 *
 * @param  int[] $categoryIds Ids of the ticket categories
 * @return array              Mails that can go, see digiriskdolibarr_ticket_category_mail()
 */
function digiriskdolibarr_ticket_declaration_mails(array $categoryIds): array
{
    global $db;

    $paths = [];
    foreach ($categoryIds as $categoryId) {
        $category = new Categorie($db);
        if ($category->fetch($categoryId) > 0) {
            // From the root down to the category
            $paths[$categoryId] = $category->get_all_ways()[0] ?? [$category];
        }
    }

    $mails = [];
    foreach ($paths as $categoryId => $path) {
        foreach ($paths as $otherId => $otherPath) {
            if ($otherId != $categoryId && in_array($categoryId, array_column($otherPath, 'id'))) {
                // The category under this one sends the mail
                continue 2;
            }
        }

        $mail = digiriskdolibarr_ticket_category_mail($path);
        if ($mail['mail_template'] > 0 && !empty($mail['recipients'])) {
            $mails[] = $mail;
        }
    }

    return $mails;
}

/**
 * What the preview of the public interface needs to draw a ticket category the way a declarant gets it (#5711)
 *
 * The public interface offers the children of the main category, then the children of the one picked: any
 * other category of the tree is never offered there. Of the configuration, only what the categories above
 * this one set is read here, the page itself reads its own unsaved settings.
 *
 * @param  Categorie $category Ticket category being configured
 * @return array               offered, levels of category buttons, what the categories above set, own
 *                             description and address of the public interface on this category
 */
function digiriskdolibarr_ticket_category_preview(Categorie $category): array
{
    global $conf, $langs;

    $preview = [
        'offered'     => false,
        'levels'      => [],
        'inherited'   => ['show_description' => false, 'use_signatory' => false, 'validate_text' => '', 'success_message' => $langs->transnoentities('YouMustNotifyYourHierarchy'), 'success_title' => digiriskdolibarr_ticket_default_success_title()],
        'description' => '',
        'url'         => ''
    ];

    // From the main category down to this one: a category the main one is not above gets an empty path
    $categoryWays = $category->get_all_ways();
    $categoryPath = [];
    foreach ($categoryWays[0] ?? [] as $wayCategory) {
        if ($wayCategory->id == getDolGlobalInt('DIGIRISKDOLIBARR_TICKET_MAIN_CATEGORY') || !empty($categoryPath)) {
            $categoryPath[] = $wayCategory;
        }
    }
    $categoryDepth = count($categoryPath) - 1;
    if ($categoryDepth < 0 || $categoryDepth > 2) {
        return $preview;
    }
    $preview['offered'] = true;

    // The buttons of each level, the one of the path picked: the main category shows its children, none picked
    $levelTitles = [
        digiriskdolibarr_ticket_public_label_setting('DIGIRISKDOLIBARR_TICKET_PARENT_CATEGORY_LABEL', 'TicketPublicParentCategoryLabel'),
        digiriskdolibarr_ticket_public_label_setting('DIGIRISKDOLIBARR_TICKET_CHILD_CATEGORY_LABEL', 'TicketPublicChildCategoryLabel'),
    ];
    for ($level = 1; $level <= min(2, $categoryDepth + 1); $level++) {
        $levelCategories = $categoryPath[$level - 1]->get_filles();
        if (!is_array($levelCategories) || empty($levelCategories)) {
            break;
        }

        $levelButtons = [];
        foreach ($levelCategories as $levelCategory) {
            $levelButtons[] = [
                'label'    => $levelCategory->label,
                'color'    => preg_match('/^[0-9a-f]{6}$/i', (string) $levelCategory->color) ? $levelCategory->color : '',
                'selected' => isset($categoryPath[$level]) && $categoryPath[$level]->id == $levelCategory->id
            ];
        }
        $preview['levels'][] = ['title' => $levelTitles[$level - 1], 'required' => $level == 1, 'categories' => $levelButtons];
    }

    // The public interface adds up what each category of the path shows, and takes the deepest texts
    foreach (array_slice($categoryPath, 0, -1) as $parentCategory) {
        $parentConfig = json_decode($parentCategory->array_options['options_ticket_category_config'] ?? '', true);
        $parentConfig = is_array($parentConfig) ? $parentConfig : [];
        foreach (['show_description', 'use_signatory'] as $configKey) {
            $preview['inherited'][$configKey] = $preview['inherited'][$configKey] || !empty($parentConfig[$configKey]);
        }
        foreach (['validate_text', 'success_message', 'success_title'] as $configKey) {
            if (!empty($parentConfig[$configKey])) {
                $preview['inherited'][$configKey] = $parentConfig[$configKey];
            }
        }
    }

    // The main category is never picked, the description shown is the one of the category picked
    if ($categoryDepth > 0) {
        $preview['description'] = (string) $category->description;
    }

    $preview['url'] = dol_buildpath('/digiriskdolibarr/public/ticket/create_ticket.php', 1) . '?entity=' . $conf->entity;
    if ($categoryDepth > 0) {
        $preview['url'] .= '&parentCategory=' . $categoryPath[1]->id . ($categoryDepth == 2 ? '&subCategory=' . $categoryPath[2]->id : '');
    }

    return $preview;
}

/**
 * Kind of input the preview of the public interface draws for a field of the ticket category configuration (#5711)
 *
 * @param  string $fieldKey       Field, as named by the configuration: an extrafield, photo or audio
 * @param  string $extraFieldType Type of the extrafield, empty for photo and audio
 * @return string                 media, audio, select, date, textarea, checkbox, stars or text
 */
function digiriskdolibarr_ticket_preview_field_type(string $fieldKey, string $extraFieldType): string
{
    if ($fieldKey == 'photo') {
        return 'media';
    }
    if ($fieldKey == 'audio') {
        return 'audio';
    }
    if ($fieldKey == 'digiriskdolibarr_ticket_service') {
        return 'select';
    }
    if ($fieldKey == 'digiriskdolibarr_ticket_location') {
        return digiriskdolibarr_ticket_location_use_list(digiriskdolibarr_ticket_location_dictionary()) ? 'select' : 'text';
    }

    $previewTypes = [
        'date'     => 'date',
        'datetime' => 'date',
        'select'   => 'select',
        'sellist'  => 'select',
        'chkbxlst' => 'select',
        'checkbox' => 'select',
        'radio'    => 'select',
        'link'     => 'select',
        'text'     => 'textarea',
        'html'     => 'textarea',
        'boolean'  => 'checkbox',
        'stars'    => 'stars'
    ];

    return $previewTypes[$extraFieldType] ?? 'text';
}

/**
 * Fields of the public interface the module creates and renders itself, with the email and the photos that are no
 * extrafields: the ticket category configuration never edits nor deletes them (#5986)
 *
 * @return string[] Field keys
 */
function digiriskdolibarr_ticket_native_fields(): array
{
    return [
        'digiriskdolibarr_ticket_lastname',
        'digiriskdolibarr_ticket_firstname',
        'digiriskdolibarr_ticket_phone',
        'digiriskdolibarr_ticket_service',
        'digiriskdolibarr_ticket_location',
        'digiriskdolibarr_ticket_date',
        'digiriskdolibarr_ticket_email',
        'photo'
    ];
}

/**
 * Whether a ticket field was added from the ticket category configuration, which then edits and deletes it (#5986)
 *
 * @param  ExtraFields $extraFields Extrafields of the ticket, fetched
 * @param  string      $fieldKey    Field, as named by the configuration
 * @return bool                     True for an extrafield of the public interface that is not one of the module
 */
function digiriskdolibarr_ticket_is_custom_extrafield(ExtraFields $extraFields, string $fieldKey): bool
{
    return strpos($fieldKey, 'digiriskdolibarr_ticket_') === 0
        && !in_array($fieldKey, digiriskdolibarr_ticket_native_fields())
        && !empty($extraFields->attributes['ticket']['type'][$fieldKey]);
}

/**
 * Whether the ticket category configuration edits and deletes a field: the choices of the danger category are the ones of
 * the INRS reference list, set at each activation of the module (#4347)
 *
 * @param  ExtraFields $extraFields Extrafields of the ticket, fetched
 * @param  string      $fieldKey    Field, as named by the configuration
 * @return bool                     True for a field added from the configuration
 */
function digiriskdolibarr_ticket_is_editable_extrafield(ExtraFields $extraFields, string $fieldKey): bool
{
    return $fieldKey != 'digiriskdolibarr_ticket_danger_category' && digiriskdolibarr_ticket_is_custom_extrafield($extraFields, $fieldKey);
}

/**
 * Choices of the danger category of a register, taken from the INRS reference list (#4347)
 *
 * Dolibarr reads 0 as nothing chosen in a list, which is the position of the first category: the keys are prefixed.
 *
 * @return array<string, string> Names of the danger categories by key
 */
function digiriskdolibarr_ticket_danger_category_choices(): array
{
    require_once __DIR__ . '/../class/riskanalysis/risk.class.php';

    $choices = [];
    foreach (Risk::getDangerCategoryNames() as $position => $name) {
        $choices['category_' . $position] = $name;
    }

    return $choices;
}

/**
 * Danger category told by a register, as the accidents and the risks have it (#4347)
 *
 * @param  array<string, mixed> $ticketOptions Extrafields of the ticket
 * @return int|null                            Position of the danger category, null when the register does not tell it
 */
function digiriskdolibarr_ticket_danger_category(array $ticketOptions): ?int
{
    $choice = (string) ($ticketOptions['options_digiriskdolibarr_ticket_danger_category'] ?? '');

    return preg_match('/^category_(\d+)$/', $choice, $matches) ? (int) $matches[1] : null;
}

/**
 * Name of the extrafield created for a label typed in the ticket category configuration: the prefix the public
 * interface picks its fields with, then the label without accents, lowercase, only letters, digits and underscores,
 * short enough for a column name
 *
 * @param  string $label Label typed
 * @return string        Extrafield name, empty when the label has neither a letter nor a digit
 */
function digiriskdolibarr_ticket_extrafield_name(string $label): string
{
    $name = strtolower(dol_string_unaccent(trim($label)));
    $name = trim((string) preg_replace('/[^a-z0-9]+/', '_', $name), '_');
    $name = rtrim(substr($name, 0, 40), '_');

    return $name === '' ? '' : 'digiriskdolibarr_ticket_' . $name;
}

/**
 * Categories of the public interface an extrafield is offered on, none meaning all of them
 *
 * Kept beside the values of the field since #5986: among them, a select list showed them as one of its choices and
 * PHP 8 stopped on them. A field created before keeps them among its values until it is saved again.
 *
 * @param  mixed $param Param of the extrafield, as ExtraFields::fetch_name_optionals_label() reads it
 * @return int[]        Category ids
 */
function digiriskdolibarr_ticket_extrafield_categories($param): array
{
    $categories = $param['categories'] ?? $param['options']['categories'] ?? [];

    return is_array($categories) ? array_values(array_filter(array_map('intval', $categories))) : [];
}

/**
 * Whether an extrafield of this type takes values: the choices of a list, or the source of a list from a table or
 * of a link to an object
 *
 * @param  string $type Type of the extrafield
 * @return bool         True when the type takes values
 */
function digiriskdolibarr_ticket_extrafield_has_values(string $type): bool
{
    return in_array($type, ['select', 'radio', 'checkbox', 'sellist', 'chkbxlst', 'link']);
}

/**
 * Values of an extrafield as the ticket category configuration shows them to be edited, one per line: the label alone
 * when it is its own key, key,label otherwise, as the extrafields setup of Dolibarr writes them; the source alone for a
 * list from a table or a link
 *
 * @param  string $type  Type of the extrafield
 * @param  mixed  $param Param of the extrafield, as ExtraFields::fetch_name_optionals_label() reads it
 * @return string        Values, one per line
 */
function digiriskdolibarr_ticket_extrafield_values_text(string $type, $param): string
{
    $options = $param['options'] ?? [];
    if (!is_array($options) || !digiriskdolibarr_ticket_extrafield_has_values($type)) {
        return '';
    }

    // The categories of a field created before #5986 are no value of it
    unset($options['categories']);
    if (in_array($type, ['sellist', 'chkbxlst', 'link'])) {
        return (string) array_key_first($options);
    }

    $lines = [];
    foreach ($options as $key => $value) {
        if (is_scalar($value) || $value === null) {
            $lines[] = (string) $key === (string) $value ? (string) $value : $key . ',' . $value;
        }
    }

    return implode("\n", $lines);
}

/**
 * Values of an extrafield from what is typed in the ticket category configuration, as ExtraFields stores them
 *
 * A line of a list is key,label, or the label alone, then its own key, the value kept in the ticket. A list from a
 * table or a link keeps its first line, its source.
 *
 * @param  string $type    Type of the extrafield
 * @param  string $text    Values typed, one per line
 * @param  string $badLine Line refused, set when null is returned
 * @return array|null      Values keyed as ExtraFields stores them, null when a key is empty, 0, or the word categories
 */
function digiriskdolibarr_ticket_extrafield_values_from_text(string $type, string $text, string &$badLine = ''): ?array
{
    $lines = array_values(array_filter(array_map('trim', (array) preg_split('/\R/', $text)), function (string $line): bool {
        return $line !== '';
    }));
    if (in_array($type, ['sellist', 'chkbxlst', 'link'])) {
        return empty($lines) ? [] : [$lines[0] => null];
    }

    $values = [];
    foreach ($lines as $line) {
        $parts = array_map('trim', explode(',', $line, 2));
        $key   = $parts[0];
        $label = $parts[1] ?? $parts[0];
        // 0 is the empty choice of a list, and categories names the categories of a field created before #5986
        if ($key === '' || $key === '0' || $key === 'categories') {
            $badLine = $line;
            return null;
        }
        $values[$key] = $label;
    }

    return $values;
}

/**
 * Definition of a ticket extrafield, every attribute ExtraFields::fetch_name_optionals_label() read for it, the entity
 * it is saved on included: what ExtraFields::update() takes back when only its label, values and categories change
 *
 * @param  ExtraFields          $extraFields Extrafields of the ticket, fetched
 * @param  string               $fieldKey    Extrafield name
 * @return array<string, mixed>              Attributes of the field, by attribute name
 */
function digiriskdolibarr_ticket_extrafield_definition(ExtraFields $extraFields, string $fieldKey): array
{
    $definition = [];
    foreach ($extraFields->attributes['ticket'] ?? [] as $attribute => $valuesByField) {
        if (is_array($valuesByField)) {
            $definition[$attribute] = $valuesByField[$fieldKey] ?? '';
        }
    }

    return $definition;
}

/**
 * Forget a deleted field in the configuration of every ticket category, its place in their order included: a field
 * added again under the same name then starts hidden, as any new field (#5986)
 *
 * @param  string $fieldKey Extrafield name
 * @return int              Number of categories whose configuration changed, -1 on error
 */
function digiriskdolibarr_ticket_forget_field_in_categories(string $fieldKey): int
{
    global $db;

    $category   = new Categorie($db);
    $categories = $category->get_all_categories($category->MAP_ID['ticket']);
    if (!is_array($categories)) {
        return -1;
    }

    $changed = 0;
    foreach ($categories as $ticketCategory) {
        $config = json_decode($ticketCategory->array_options['options_ticket_category_config'] ?? '', true);
        if (!is_array($config)) {
            continue;
        }

        $cleanConfig = $config;
        unset($cleanConfig[$fieldKey . '_visible'], $cleanConfig[$fieldKey . '_required']);
        if (isset($cleanConfig['order']) && is_array($cleanConfig['order'])) {
            $cleanConfig['order'] = array_values(array_diff($cleanConfig['order'], [$fieldKey]));
        }
        if ($cleanConfig === $config) {
            continue;
        }

        $ticketCategory->table_element = 'categorie';
        $ticketCategory->array_options['options_ticket_category_config'] = json_encode($cleanConfig);
        if ($ticketCategory->updateExtraField('ticket_category_config') < 0) {
            return -1;
        }
        $changed++;
    }

    return $changed;
}

/**
 * Size of the column of an extrafield: the one it has, else the one the extrafields setup of Dolibarr proposes for
 * its type. A text field created without any made the column update fail on a varchar of no length (#5984)
 *
 * @param  string $type Type of the extrafield
 * @param  string $size Size it has, empty for a new field
 * @return string       Size of the column, empty for a type without
 */
function digiriskdolibarr_ticket_extrafield_size(string $type, string $size = ''): string
{
    $defaultSizes = ['varchar' => '255', 'int' => '10', 'double' => '24,8', 'stars' => '5'];
    if ($size !== '' || !isset($defaultSizes[$type])) {
        return $size;
    }

    return $defaultSizes[$type];
}

/**
 * Enabled users a ticket of the current entity can be assigned to, found as the user selectors of Dolibarr find them
 * (Form::select_dolusers()) (#5720)
 *
 * In the transverse mode of Multicompany every user belongs to entity 1 and reaches the other entities through the
 * groups they are member of there: filtering on the entity of the user, as UserGroup::listUsersForGroup() does, left
 * out everybody but the superadmins on any other entity.
 *
 * @param  int   $userGroupId Group whose members only are wanted, 0 for all the users of the entity
 * @return array              Users sorted by name, id => [firstname, lastname, photo]
 */
function digiriskdolibarr_ticket_assignable_users(int $userGroupId = 0): array
{
    global $conf, $db, $user;

    $groupFilter = $userGroupId > 0 ? ' AND ug.fk_usergroup = ' . $userGroupId : '';

    $sql  = 'SELECT u.rowid, u.firstname, u.lastname, u.photo FROM ' . $db->prefix() . 'user AS u';
    $sql .= ' WHERE u.statut = 1';
    if (isModEnabled('multicompany') && $conf->entity == 1 && !empty($user->admin) && empty($user->entity)) {
        // The superadmin on entity 1 sees the users of every entity
        $sql .= ' AND u.entity IS NOT NULL';
        $sql .= $userGroupId > 0 ? ' AND u.rowid IN (SELECT ug.fk_user FROM ' . $db->prefix() . 'usergroup_user AS ug WHERE 1 = 1' . $groupFilter . ')' : '';
    } elseif (isModEnabled('multicompany') && getDolGlobalInt('MULTICOMPANY_TRANSVERSE_MODE')) {
        // A user reaches the entity through the groups they are member of in it
        $sql .= ' AND u.rowid IN (SELECT ug.fk_user FROM ' . $db->prefix() . 'usergroup_user AS ug WHERE ug.entity IN (' . getEntity('usergroup') . ')' . $groupFilter . ')';
    } else {
        $sql .= ' AND u.entity IN (' . getEntity('user') . ')';
        $sql .= $userGroupId > 0 ? ' AND u.rowid IN (SELECT ug.fk_user FROM ' . $db->prefix() . 'usergroup_user AS ug WHERE 1 = 1' . $groupFilter . ')' : '';
    }
    $sql .= ' ORDER BY u.lastname, u.firstname';

    $users = [];
    $resql = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $users[(int) $obj->rowid] = ['firstname' => (string) $obj->firstname, 'lastname' => (string) $obj->lastname, 'photo' => (string) $obj->photo];
        }
        $db->free($resql);
    }

    return $users;
}
