<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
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
 * \file    lib/digiriskdolibarr_safetytalk_calendar.lib.php
 * \ingroup digiriskdolibarr
 * \brief   Planning of the safety talks: a real calendar, by month or by year, of one plan or of all of them.
 *
 * Days are handled as "YYYY-MM-DD" strings, read in the time zone of the user, the one the dates of the talks
 * are typed and shown in: no timestamp of a day, which daylight saving time or the server would shift.
 */

require_once __DIR__ . '/digiriskdolibarr_safetytalk.lib.php';

// Hour offered for a talk created from a day of the planning
const DIGIRISKDOLIBARR_SAFETYTALK_DEFAULT_TIME = '08:00';

/**
 * Where a talk stands, signatures included: a talk held that people have not all signed is not over yet.
 *
 * @param  string $period Period, from digiriskSafetyTalkGetPeriod()
 * @param  int    $signed Number of signatures
 * @param  int    $total  Number of people of the spread
 * @return string         upcoming, today, unsigned, done or undated
 */
function digiriskSafetyTalkGetState(string $period, int $signed, int $total): string
{
    return ($period === 'done' && $signed < $total) ? 'unsigned' : $period;
}

/**
 * Label of each state of a talk.
 *
 * @return array<string, string> State => translation key
 */
function digiriskSafetyTalkStateLabels(): array
{
    return [
        'upcoming' => 'SafetyTalkPeriodUpcoming',
        'today'    => 'SafetyTalkPeriodToday',
        'unsigned' => 'SafetyTalkPeriodUnsigned',
        'done'     => 'SafetyTalkPeriodDone',
        'undated'  => 'SafetyTalkPeriodUndated',
    ];
}

/**
 * Date written in a sentence, in the time zone of the user: French writes the day and the month in small letters.
 *
 * @param  int            $date        Timestamp
 * @param  string         $format      Format of dol_print_date()
 * @param  Translate|null $outputLangs Lang object, the one of the screen by default
 * @return string
 */
function digiriskSafetyTalkDateText(int $date, string $format, ?Translate $outputLangs = null): string
{
    global $langs;

    $outputLangs = $outputLangs ?? $langs;
    // Names of the months come back with HTML entities: plain text here, escaped where it is printed
    $text        = dol_html_entity_decode(dol_print_date($date, $format, 'tzuserrel', $outputLangs), ENT_QUOTES);

    return strpos($outputLangs->defaultlang, 'fr') === 0 ? dol_strtolower($text) : $text;
}

/**
 * Name of a month, with its year.
 *
 * @param  int       $year  Year
 * @param  int       $month Month, 1 to 12
 * @param  Translate $langs Lang object
 * @return string
 */
function digiriskSafetyTalkMonthLabel(int $year, int $month, Translate $langs): string
{
    return $langs->transnoentities('Month' . sprintf('%02d', $month)) . ' ' . $year;
}

/**
 * Signatures of several talks at once, with the same people as digiriskSafetyTalkGetSignatories().
 *
 * @param  DoliDB $db      Database handler
 * @param  int[]  $talkIds IDs of the talks
 * @return array           ID of the talk => ['signed' => int, 'total' => int], nothing for a talk without spread
 */
function digiriskSafetyTalkCountSignatures(DoliDB $db, array $talkIds): array
{
    $talkIds = array_filter(array_map('intval', $talkIds));
    if (empty($talkIds) || !digiriskSafetyTalkSpreadAvailable()) {
        return [];
    }

    $sql  = 'SELECT a.fk_object, COUNT(s.rowid) as total,';
    $sql .= ' SUM(CASE WHEN s.status = ' . SaturneSignature::STATUS_SIGNED . " OR s.signature <> '' THEN 1 ELSE 0 END) as signed";
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'doliletter_attendance_sheet as a';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . "saturne_object_signature as s ON s.fk_object = a.rowid AND s.object_type = 'doliletter_attendance_sheet' AND s.status > 0";
    $sql .= " WHERE a.object_type = '" . DIGIRISKDOLIBARR_SAFETYTALK_SPREAD_TYPE . "' AND a.status > " . DoliletterAttendanceSheet::STATUS_DELETED;
    $sql .= ' AND a.fk_object IN (' . implode(',', $talkIds) . ') GROUP BY a.fk_object';

    $counts = [];
    $resql  = $db->query($sql);
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $counts[(int) $obj->fk_object] = ['signed' => (int) $obj->signed, 'total' => (int) $obj->total];
    }

    return $counts;
}

/**
 * What the planning and the list of talks show of a talk.
 *
 * @param  Task    $talk     Talk, fetched with its extra fields
 * @param  Project $cycle    Plan of the talk
 * @param  array   $count    ['signed' => int, 'total' => int], from digiriskSafetyTalkCountSignatures()
 * @param  bool    $canWrite Whether the user may change the talks of the plan
 * @return array
 */
function digiriskSafetyTalkToEvent(Task $talk, Project $cycle, array $count, bool $canWrite): array
{
    global $langs;

    $date   = (int) $talk->date_start;
    $period = digiriskSafetyTalkGetPeriod($talk);
    $signed = (int) ($count['signed'] ?? 0);
    $total  = (int) ($count['total'] ?? 0);
    $state  = digiriskSafetyTalkGetState($period, $signed, $total);
    $theme  = digiriskSafetyTalkGetTheme((string) ($talk->array_options['options_' . DIGIRISKDOLIBARR_SAFETYTALK_THEME_FIELD] ?? ''));

    return [
        'id'         => (int) $talk->id,
        'label'      => (string) $talk->label,
        'url'        => dol_buildpath('/digiriskdolibarr/view/safetytalk/safetytalk_card.php', 1) . '?id=' . $talk->id,
        'date'       => $date > 0 ? dol_print_date($date, '%Y-%m-%d', 'tzuserrel') : '',
        'time'       => $date > 0 ? dol_print_date($date, '%H:%M', 'tzuserrel') : '',
        'dateText'   => $date > 0 ? digiriskSafetyTalkDateText($date, '%A %d %B %Y') : $langs->transnoentities('SafetyTalkPeriodUndated'),
        'state'      => $state,
        'stateLabel' => $langs->transnoentities(digiriskSafetyTalkStateLabels()[$state]),
        'picto'      => $theme !== null ? $theme['src'] : '',
        'theme'      => $theme !== null ? $theme['name'] : '',
        'cycle'      => (string) $cycle->title,
        'signed'     => $signed,
        'total'      => $total,
        // A signature proves a presence at a date: the date of a signed talk is no longer moved
        'movable'    => $canWrite && $date > 0 && $signed === 0,
    ];
}

/**
 * State that colours a day: of several talks, the one that needs somebody first.
 *
 * @param  array  $events Talks of the day (digiriskSafetyTalkToEvent())
 * @return string
 */
function digiriskSafetyTalkDayState(array $events): string
{
    foreach (['unsigned', 'today', 'upcoming'] as $state) {
        if (in_array($state, array_column($events, 'state'), true)) {
            return $state;
        }
    }

    return 'done';
}

/**
 * Talks of one plan as events, in the order they are held.
 *
 * @param  DoliDB  $db       Database handler
 * @param  Project $cycle    Plan, fetched
 * @param  bool    $canWrite Whether the user may change the talks of the plan
 * @return array
 */
function digiriskSafetyTalkCycleEvents(DoliDB $db, Project $cycle, bool $canWrite): array
{
    $talks  = digiriskSafetyTalkFetchTalks($db, $cycle);
    $counts = digiriskSafetyTalkCountSignatures($db, array_column($talks, 'id'));

    return array_map(fn ($talk) => digiriskSafetyTalkToEvent($talk, $cycle, $counts[$talk->id] ?? [], $canWrite), $talks);
}

/**
 * SQL giving the talks the user may see: of one plan, or of every plan of the entity.
 *
 * @param  DoliDB       $db    Database handler
 * @param  User         $user  Connected user
 * @param  Project|null $cycle Plan, null for all of them
 * @return string              FROM and WHERE, t being the talk and p its plan. Empty when no plan exists yet
 */
function digiriskSafetyTalkEventsSql(DoliDB $db, User $user, ?Project $cycle): string
{
    $sql = ' FROM ' . MAIN_DB_PREFIX . 'projet_task as t INNER JOIN ' . MAIN_DB_PREFIX . 'projet as p ON p.rowid = t.fk_projet';
    if ($cycle !== null) {
        return $sql . ' WHERE t.fk_projet = ' . ((int) $cycle->id);
    }

    $tagId = digiriskSafetyTalkGetTagId($db, $user);
    if ($tagId <= 0) {
        return '';
    }

    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'categorie_project as cp ON cp.fk_project = p.rowid AND cp.fk_categorie = ' . $tagId;
    $sql .= ' WHERE p.entity IN (' . getEntity('project') . ')';
    // Without the right to read every project, only the ones the user is a contact of (or public)
    if (!$user->hasRight('projet', 'all', 'lire')) {
        $authorizedProjects = (new Project($db))->getProjectsAuthorizedForUser($user, 0, 1);
        $sql               .= ' AND p.rowid IN (' . (dol_strlen($authorizedProjects) ? $db->sanitize($authorizedProjects) : '0') . ')';
    }

    return $sql;
}

/**
 * Events of a span of days, by day.
 *
 * @param  DoliDB       $db    Database handler
 * @param  User         $user  Connected user
 * @param  Project|null $cycle Plan, null for all of them
 * @param  string       $from  First day, YYYY-MM-DD
 * @param  string       $to    Last day, YYYY-MM-DD
 * @return array               Day => events, in the order of their hour
 */
function digiriskSafetyTalkFetchEvents(DoliDB $db, User $user, ?Project $cycle, string $from, string $to): array
{
    $sql = digiriskSafetyTalkEventsSql($db, $user, $cycle);
    if (!dol_strlen($sql)) {
        return [];
    }

    // One day more on each side: the days of the user are not the ones of the server
    $start = (new DateTimeImmutable($from . ' 00:00:00', new DateTimeZone('UTC')))->getTimestamp() - 86400;
    $end   = (new DateTimeImmutable($to . ' 23:59:59', new DateTimeZone('UTC')))->getTimestamp() + 86400;
    $resql = $db->query('SELECT t.rowid' . $sql . " AND t.dateo BETWEEN '" . $db->idate($start) . "' AND '" . $db->idate($end) . "' ORDER BY t.dateo ASC, t.rowid ASC");

    $talks = [];
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $talk = new Task($db);
        if ($talk->fetch($obj->rowid) > 0) {
            $talk->fetch_optionals();
            $talks[] = $talk;
        }
    }

    $counts = digiriskSafetyTalkCountSignatures($db, array_column($talks, 'id'));
    $cycles = [];
    $events = [];
    foreach ($talks as $talk) {
        $cycleId = (int) $talk->fk_project;
        if (!isset($cycles[$cycleId])) {
            $talkCycle = $cycle;
            if ($talkCycle === null) {
                $talkCycle = new Project($db);
                $talkCycle->fetch($cycleId);
            }
            $cycles[$cycleId] = ['project' => $talkCycle, 'write' => digiriskSafetyTalkCanWrite($talkCycle, $user)];
        }

        $event = digiriskSafetyTalkToEvent($talk, $cycles[$cycleId]['project'], $counts[$talk->id] ?? [], $cycles[$cycleId]['write']);
        if ($event['date'] >= $from && $event['date'] <= $to) {
            $events[$event['date']][] = $event;
        }
    }

    return $events;
}

/**
 * Whether the user may add and change the talks of a plan.
 *
 * @param  Project $cycle Plan, fetched
 * @param  User    $user  Connected user
 * @return bool
 */
function digiriskSafetyTalkCanWrite(Project $cycle, User $user): bool
{
    return $user->hasRight('projet', 'creer') && $cycle->restrictedProjectArea($user, 'write') > 0;
}

/**
 * Date of the next talk, today included.
 *
 * @param  DoliDB       $db    Database handler
 * @param  User         $user  Connected user
 * @param  Project|null $cycle Plan, null for all of them
 * @return int                 Timestamp, 0 when nothing is planned
 */
function digiriskSafetyTalkNextDate(DoliDB $db, User $user, ?Project $cycle): int
{
    $sql = digiriskSafetyTalkEventsSql($db, $user, $cycle);
    if (!dol_strlen($sql)) {
        return 0;
    }

    $today = digiriskSafetyTalkParseDate(dol_print_date(dol_now(), '%Y-%m-%d', 'tzuserrel') . 'T00:00');
    $resql = $db->query('SELECT MIN(t.dateo) as next' . $sql . " AND t.dateo >= '" . $db->idate($today) . "'");
    $obj   = $resql ? $db->fetch_object($resql) : null;

    return !empty($obj->next) ? (int) $db->jdate($obj->next) : 0;
}

/**
 * Plans a talk can be added to from the planning of all of them: open, and that the user may change.
 *
 * @param  DoliDB    $db   Database handler
 * @param  User      $user Connected user
 * @return Project[]
 */
function digiriskSafetyTalkWritableCycles(DoliDB $db, User $user): array
{
    list($cycles) = digiriskSafetyTalkFetchCycles($db, $user, '', (string) Project::STATUS_VALIDATED, 0, 100);

    return array_values(array_filter($cycles, fn ($cycle) => digiriskSafetyTalkCanWrite($cycle, $user)));
}

/**
 * Weeks of a month, full ones: the days of the months around are given too, marked as outside.
 *
 * @param  int $year  Year
 * @param  int $month Month, 1 to 12
 * @return array      Each week: ['number' => ISO week, 'days' => [['date', 'day', 'outside', 'weekend', 'today']]]
 */
function digiriskSafetyTalkMonthWeeks(int $year, int $month): array
{
    $utc       = new DateTimeZone('UTC');
    $today     = dol_print_date(dol_now(), '%Y-%m-%d', 'tzuserrel');
    $weekStart = getDolGlobalInt('MAIN_START_WEEK', 1);
    $first     = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), $utc);
    $last      = $first->modify('last day of this month');
    $day       = $first->modify('-' . (((int) $first->format('w') - $weekStart + 7) % 7) . ' days');

    $weeks = [];
    while ($day <= $last) {
        // The ISO week is the one of its Thursday, whatever the day the weeks start on
        $week = ['number' => (int) $day->modify('+' . ((4 - $weekStart + 7) % 7) . ' days')->format('W'), 'days' => []];
        for ($index = 0; $index < 7; $index++) {
            $week['days'][] = [
                'date'    => $day->format('Y-m-d'),
                'day'     => (int) $day->format('j'),
                'outside' => (int) $day->format('n') !== $month,
                'weekend' => (int) $day->format('N') >= 6,
                'today'   => $day->format('Y-m-d') === $today,
            ];
            $day = $day->modify('+1 day');
        }
        $weeks[] = $week;
    }

    return $weeks;
}

/**
 * Translation keys of the days of the week, in the order of the columns of the calendar.
 *
 * @return string[] Monday, Tuesday... or from Sunday, as MAIN_START_WEEK tells
 */
function digiriskSafetyTalkWeekDays(): array
{
    $days  = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    $start = getDolGlobalInt('MAIN_START_WEEK', 1);

    return array_merge(array_slice($days, $start), array_slice($days, 0, $start));
}

/**
 * Address of the planning.
 *
 * @param  int    $cycleId Plan, 0 for the planning of all of them
 * @param  string $view    month or year
 * @param  string $month   Month shown, YYYY-MM
 * @return string
 */
function digiriskSafetyTalkPlanningUrl(int $cycleId, string $view, string $month): string
{
    $page = $cycleId > 0 ? '/digiriskdolibarr/view/safetytalk/safetytalk_project.php' : '/digiriskdolibarr/view/frontend/pwa_safetytalk_list.php';

    return dol_buildpath($page, 1) . '?' . http_build_query(($cycleId > 0 ? ['id' => $cycleId] : []) + ['tab' => 'planning', 'view' => $view, 'month' => $month]);
}

/**
 * Everything the planning shows, from the view and the month asked in the address: the
 * current year when none is.
 *
 * @param  DoliDB       $db    Database handler
 * @param  User         $user  Connected user
 * @param  Project|null $cycle Plan, null for the planning of all of them
 * @return array               Data of core/tpl/frontend/safetytalk_calendar.tpl.php
 */
function digiriskSafetyTalkBuildCalendar(DoliDB $db, User $user, ?Project $cycle): array
{
    global $langs;

    $view         = GETPOST('view', 'aZ09') === 'month' ? 'month' : 'year';
    $currentMonth = dol_print_date(dol_now(), '%Y-%m', 'tzuserrel');
    $asked        = GETPOST('month', 'alphanohtml');
    if (!preg_match('/^(19|20|21)\d{2}-(0[1-9]|1[0-2])$/', $asked)) {
        $asked = $currentMonth;
    }
    list($year, $month) = array_map('intval', explode('-', $asked));

    $cycleId  = $cycle !== null ? (int) $cycle->id : 0;
    $isYear   = ($view === 'year');
    $previous = $isYear ? sprintf('%04d-%02d', $year - 1, $month) : date('Y-m', mktime(12, 0, 0, $month - 1, 1, $year));
    $next     = $isYear ? sprintf('%04d-%02d', $year + 1, $month) : date('Y-m', mktime(12, 0, 0, $month + 1, 1, $year));

    $months = [];
    foreach ($isYear ? range(1, 12) : [$month] as $shownMonth) {
        $months[] = [
            'key'   => sprintf('%04d-%02d', $year, $shownMonth),
            'label' => $isYear ? $langs->transnoentities('Month' . sprintf('%02d', $shownMonth)) : digiriskSafetyTalkMonthLabel($year, $shownMonth, $langs),
            'weeks' => digiriskSafetyTalkMonthWeeks($year, $shownMonth),
        ];
    }

    if ($isYear) {
        $from = $year . '-01-01';
        $to   = $year . '-12-31';
    } else {
        $from = $months[0]['weeks'][0]['days'][0]['date'];
        $to   = end($months[0]['weeks'])['days'][6]['date'];
    }

    $nextDate = digiriskSafetyTalkNextDate($db, $user, $cycle);

    return [
        'view'        => $view,
        'cycleId'     => $cycleId,
        'month'       => $asked,
        'title'       => $isYear ? (string) $year : $months[0]['label'],
        'months'      => $months,
        'events'      => digiriskSafetyTalkFetchEvents($db, $user, $cycle, $from, $to),
        'previousUrl' => digiriskSafetyTalkPlanningUrl($cycleId, $view, $previous),
        'nextUrl'     => digiriskSafetyTalkPlanningUrl($cycleId, $view, $next),
        'todayUrl'    => digiriskSafetyTalkPlanningUrl($cycleId, $view, $currentMonth),
        'viewUrls'    => [
            'month' => digiriskSafetyTalkPlanningUrl($cycleId, 'month', $asked),
            'year'  => digiriskSafetyTalkPlanningUrl($cycleId, 'year', $asked),
        ],
        // The way to the next talk, which may be months away from the one shown
        'comingText'  => $nextDate > 0 ? digiriskSafetyTalkDateText($nextDate, '%d %B %Y') : '',
        'comingUrl'   => $nextDate > 0 ? digiriskSafetyTalkPlanningUrl($cycleId, 'month', dol_print_date($nextDate, '%Y-%m', 'tzuserrel')) : '',
    ];
}

/**
 * Attributes of an event handing it over to the script of the planning. Without script, it stays a link.
 *
 * @param  array $event Event, from digiriskSafetyTalkToEvent()
 * @return string       HTML attributes
 */
function digiriskSafetyTalkEventAttributes(array $event): string
{
    // Not dol_escape_htmltag() for the JSON: it decodes the entities of a title first, and would break it
    return 'href="' . dol_escape_htmltag($event['url']) . '" data-talk="' . htmlspecialchars((string) json_encode($event), ENT_QUOTES) . '"';
}
