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
 * \file    core/tpl/ticket/ticket_card_banner.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Top of every page of a ticket in Digirisk (#6173): opens the block of the design of the card
 *          (.digirisk-ticket-card) and the one of the tabs, then prints the tabs and the banner. The page closes both
 *          with ticket_card_end.tpl.php.
 *
 * The third party and the project are edited in place from any tab: the fields post to the card.
 *
 * Variables expected:
 *   $conf, $db, $langs, $user
 *   $form          Form   Form
 *   $object        Ticket Ticket
 *   $ticketTabName string Key of the tab of the page
 */

require_once DOL_DOCUMENT_ROOT . '/core/class/html.formprojet.class.php';
require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
require_once __DIR__ . '/../../../lib/digiriskdolibarr_action.lib.php';
require_once __DIR__ . '/../../../lib/digiriskdolibarr_task.lib.php';
require_once __DIR__ . '/../../../lib/digiriskdolibarr_ticket.lib.php';

$langs->loadLangs(['companies', 'mails', 'other', 'projects', 'ticket', 'users']);

// From now on, the tabs and the links of the tickets lead to the Digirisk card, see digiriskdolibarr_ticket_card_in_use()
$_SESSION['digiriskdolibarr_ticket_card'] = 1;

$ticketCardUrl        = dol_buildpath('/digiriskdolibarr/view/ticket/ticket_card.php', 1);
$ticketBannerCanWrite = $user->hasRight('ticket', 'write') && empty($user->socid);

if ($object->socid > 0) {
    $object->fetch_thirdparty();
}

print '<div class="digirisk-ticket-card">';

print dol_get_fiche_head(digiriskdolibarr_ticket_prepare_head($object), $ticketTabName, $langs->trans('Ticket'), -1, 'ticket');

// The arrows of the banner only lead to the tickets the user may see
if (!empty($user->socid)) {
    $object->next_prev_filter = 'te.fk_soc:=:' . (int) $user->socid;
} elseif (getDolGlobalString('TICKET_LIMIT_VIEW_ASSIGNED_ONLY') && !digiriskdolibarr_ticket_can_manage($user)) {
    $object->next_prev_filter = 'te.fk_user_assign:=:' . (int) $user->id;
}

// ---- Build morehtmlref (native Dolibarr banner style) ----
$morehtmlref = '<div class="refidno">';

// Tracking id
$morehtmlref .= '<span class="opacitymedium">' . $langs->trans('TicketTrackId') . ' : </span>' . dolPrintLabel($object->track_id);

// Author, then whoever opened the ticket from outside: by the public interface, or by a mail the collector turned into a
// ticket, told apart as the native ticket card does
$ticketAuthors = [];
if ($object->fk_user_create > 0) {
    $fuser = new User($db);
    $fuser->fetch($object->fk_user_create);
    $ticketAuthors[] = $fuser->getNomUrl(-1);
}
if (!empty($object->origin_email)) {
    $isFromCollector = !empty($object->email_msgid) && !preg_match('/dolibarr\-tic\d+/', $object->email_msgid);
    if ($isFromCollector) {
        $originDetails = [
            $langs->trans('EmailMsgID') . ' : ' . dol_escape_htmltag($object->email_msgid),
            $langs->trans('EmailDate') . ' : ' . dol_print_date($object->email_date, 'dayhour', 'tzuser'),
            $langs->trans('MailFrom') . ' : ' . dol_escape_htmltag($object->origin_email),
            $langs->trans('MailReply') . ' : ' . dol_escape_htmltag((string) $object->origin_replyto),
        ];
    } else {
        $originDetails = [
            $langs->trans('OriginEmail') . ' : ' . dol_escape_htmltag($object->origin_email),
            $langs->trans('IP') . ' : ' . dol_escape_htmltag((string) $object->ip),
        ];
    }
    $originLabel     = $langs->trans($isFromCollector ? 'CreatedByEmailCollector' : 'CreatedByPublicPortal');
    $ticketAuthors[] = img_picto('', 'email', 'class="paddingrightonly"') . dol_escape_htmltag($object->origin_email) . ' <small class="hideonsmartphone opacitymedium">' . $form->textwithpicto($originLabel, implode('<br>', $originDetails)) . '</small>';
}
if (!empty($ticketAuthors)) {
    $morehtmlref .= '<br>' . implode(' - ', $ticketAuthors);
}

// Thirdparty (reedcrm-style inline badge: logo + nav icon + editable name + hidden select2)
if (isModEnabled('societe')) {
    $morehtmlref .= '<br>';
    $hasSoc    = ($object->socid > 0 && is_object($object->thirdparty));
    $socUrl    = $hasSoc ? DOL_URL_ROOT . '/societe/card.php?socid=' . (int) $object->socid : '#';
    $histUrl   = $hasSoc ? DOL_URL_ROOT . '/ticket/list.php?socid=' . (int) $object->socid . '&sortfield=t.datec&sortorder=desc' : '';
    $emptyLabel = $langs->trans('SetThirdParty');
    $morehtmlref .= '<span class="dtc-inline-badge dtc-thirdparty" data-ticket-id="' . (int) $object->id . '" data-url="' . dol_escape_htmltag($ticketCardUrl) . '" data-empty-label="' . dol_escape_htmltag($emptyLabel) . '">';
    $morehtmlref .= img_picto('', 'digiriskdolibarr_color@digiriskdolibarr', 'class="dtc-badge-logo"');
    $morehtmlref .= '<a class="dtc-badge-nav" href="' . dol_escape_htmltag($socUrl) . '" title="' . dol_escape_htmltag($langs->trans('ThirdParty')) . '"' . ($hasSoc ? '' : ' style="display:none;"') . '><i class="fas fa-building"></i></a>';
    $nameClass = 'dtc-thirdparty-name dtc-badge-name' . ($ticketBannerCanWrite ? ' dtc-inline-edit' : '') . ($hasSoc ? '' : ' is-empty');
    $nameText  = $hasSoc ? dol_escape_htmltag($object->thirdparty->name) : dol_escape_htmltag($emptyLabel);
    $nameTitle = $ticketBannerCanWrite ? $langs->trans('SetThirdParty') : $langs->trans('ThirdParty');
    $morehtmlref .= '<a class="' . $nameClass . '" href="' . dol_escape_htmltag($socUrl) . '" title="' . dol_escape_htmltag($nameTitle) . '">' . $nameText . '</a>';
    $morehtmlref .= '<a class="dtc-badge-history" href="' . dol_escape_htmltag($histUrl) . '" title="' . dol_escape_htmltag($langs->trans('TicketHistory')) . '"' . ($hasSoc ? '' : ' style="display:none;"') . '><i class="fas fa-ticket-alt"></i></a>';
    if ($ticketBannerCanWrite) {
        $morehtmlref .= '<span class="dtc-thirdparty-selector dtc-inline-selector" style="display:none;">';
        $morehtmlref .= $form->select_company((int) $object->socid, 'dtc_thirdparty_select', '', 1, 0, 1, [], 0, 'dtc-inline-select minwidth200');
        $morehtmlref .= '</span>';
    }
    $morehtmlref .= '</span>';
}

// Project (reedcrm-style inline badge: logo + nav icon + editable name + hidden select2)
if (isModEnabled('project')) {
    $morehtmlref .= '<br>';
    $object->fetchProject();
    $hasProject      = (!empty($object->fk_project) && is_object($object->project));
    $projUrl         = $hasProject ? DOL_URL_ROOT . '/projet/card.php?id=' . (int) $object->fk_project : '#';
    $emptyProjLabel  = $langs->trans('SetProject');
    $morehtmlref .= '<span class="dtc-inline-badge dtc-project" data-ticket-id="' . (int) $object->id . '" data-url="' . dol_escape_htmltag($ticketCardUrl) . '" data-empty-label="' . dol_escape_htmltag($emptyProjLabel) . '">';
    $morehtmlref .= img_picto('', 'digiriskdolibarr_color@digiriskdolibarr', 'class="dtc-badge-logo"');
    $morehtmlref .= '<a class="dtc-badge-nav" href="' . dol_escape_htmltag($projUrl) . '" title="' . dol_escape_htmltag($langs->trans('Project')) . '"' . ($hasProject ? '' : ' style="display:none;"') . '><i class="fas fa-project-diagram"></i></a>';
    $projNameClass = 'dtc-project-name dtc-badge-name' . ($ticketBannerCanWrite ? ' dtc-inline-edit' : '') . ($hasProject ? '' : ' is-empty');
    $projNameText  = $hasProject ? dol_escape_htmltag($object->project->ref . ($object->project->title ? ' - ' . $object->project->title : '')) : dol_escape_htmltag($emptyProjLabel);
    $projNameTitle = $ticketBannerCanWrite ? $langs->trans('SetProject') : $langs->trans('Project');
    $morehtmlref .= '<a class="' . $projNameClass . '" href="' . dol_escape_htmltag($projUrl) . '" title="' . dol_escape_htmltag($projNameTitle) . '">' . $projNameText . '</a>';
    if ($ticketBannerCanWrite) {
        $formproject = new FormProjets($db);
        // mode=1 → array; we build a plain <select> (avoids the search-to-select autocompleter), select2-ified by JS on reveal.
        // Untruncated title (maxlength 0) so the select2 search also matches the end of long titles.
        $projectArray = $formproject->select_projects_list((int) $object->socid, (string) $object->fk_project, 'dtc_project_select', 0, 0, 0, 0, 0, 0, 1, '', 1, 0, '', '', '');
        $morehtmlref .= '<span class="dtc-project-selector dtc-inline-selector" style="display:none;">';
        $morehtmlref .= '<select class="dtc-inline-select minwidth200" id="dtc_project_select" name="dtc_project_select">';
        $morehtmlref .= '<option value="0"' . (empty($object->fk_project) ? ' selected' : '') . '></option>';
        if (is_array($projectArray)) {
            foreach ($projectArray as $projLine) {
                $projId = (int) $projLine['key'];
                if ($projId <= 0) {
                    continue;
                }
                $selectedAttr = ($projId === (int) $object->fk_project) ? ' selected' : '';
                // labelx = "ref, title - thirdparty"; value only holds the ref
                $morehtmlref .= '<option value="' . $projId . '"' . $selectedAttr . '>' . dol_escape_htmltag($projLine['labelx']) . '</option>';
            }
        }
        $morehtmlref .= '</select>';
        $morehtmlref .= '</span>';
    }
    $morehtmlref .= '</span>';
}

$morehtmlref .= '</div>';

$linkback = '<a href="' . dol_buildpath('/digiriskdolibarr/view/ticket/ticket_action_card.php', 1) . '"><strong>' . $langs->trans('BackToList') . '</strong></a></span>';
// The other way round of the link the native card shows under its ref (actions_digiriskdolibarr.class.php, moreHtmlRef())
$linkback = '<span class="dtc-back-links"><a class="paddingright" href="' . DOL_URL_ROOT . '/ticket/card.php?id=' . (int) $object->id . '&digiriskcard=0">' . $langs->trans('TicketOpenDolibarrCard') . '</a> ' . $linkback;

// Summary of the curative, corrective and preventive actions under the status (#5549, #6050), each counter leads to
// the actions tab
$morehtmlstatus = '';
if (isModEnabled('project') && !empty($object->fk_project) && $user->hasRight('projet', 'lire')) {
    $actionsCounters = digiriskdolibarr_ticket_count_actions(digiriskdolibarr_ticket_get_actions($db, digiriskdolibarr_ticket_get_parent_task($db, $object)));
    $actionsUrl      = dol_buildpath('/digiriskdolibarr/view/ticket/ticket_actions.php', 1) . '?id=' . (int) $object->id;

    $morehtmlstatus .= '<div class="dtc-actions-summary">';
    $morehtmlstatus .= '<span class="dtc-actions-summary__title">' . $langs->trans('TicketActionsSummary') . '</span>';
    foreach (digiriskdolibarr_ticket_action_sections() as $actionType => $actionSection) {
        $actionsDone  = $actionsCounters[$actionType]['done'];
        $actionsTotal = $actionsCounters[$actionType]['total'];
        $actionsState = $actionsTotal == 0 ? 'none' : ($actionsDone == $actionsTotal ? 'done' : 'open');
        $actionsTitle = $langs->trans($actionSection['titleKey']) . ' : ' . $langs->trans('XActionsOfY', (string) $actionsDone, (string) $actionsTotal);

        $morehtmlstatus .= '<a class="dtc-actions-summary__item dtc-actions-summary__item--' . $actionsState . '" href="' . dol_escape_htmltag($actionsUrl) . '" title="' . dol_escape_htmltag($actionsTitle) . '">';
        $morehtmlstatus .= dol_escape_htmltag($langs->trans($actionSection['titleKey']));
        $morehtmlstatus .= '<span class="dtc-actions-summary__count">' . $actionsDone . ' / ' . $actionsTotal . '</span>';
        $morehtmlstatus .= '</a>';
    }
    $morehtmlstatus .= '</div>';
}

dol_banner_tab($object, 'ref', $linkback, ($user->socid ? 0 : 1), 'ref', 'ref', $morehtmlref, '', 0, '', $morehtmlstatus);
