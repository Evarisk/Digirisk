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
 * \file    core/tpl/ticket/ticket_card_banner_module_tab.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Banner of the Digirisk ticket card on a tab of another module (#6179): the content of the card, then what the
 *          module puts under the ref. Included by the formDolBanner hook (actions_digiriskdolibarr.class.php), prints
 *          nothing.
 *
 * Variables expected:
 *   $db, $langs, $user
 *   $form               Form   Form
 *   $object             Ticket Ticket
 *   $parameters         array  Parts of the banner given by dol_banner_tab(), by reference
 *   $ticketBannerMarker string Where Saturne starts adding the third party and the project
 */

$moduleHtmlRef = (string) $parameters['morehtmlref'];

// After the HTML of the module, Saturne adds the third party and the project on plain lines, up to the end of its block:
// the banner of the card already shows both
$markerPosition = strpos($moduleHtmlRef, $ticketBannerMarker);
$blockEnd       = $markerPosition !== false ? strpos($moduleHtmlRef, '</div>', $markerPosition) : false;
if ($blockEnd !== false) {
    $moduleHtmlRef = substr($moduleHtmlRef, 0, $markerPosition) . substr($moduleHtmlRef, $blockEnd);
    $moduleHtmlRef = str_replace('<div class="refidno"></div>', '', $moduleHtmlRef);
}

require __DIR__ . '/ticket_card_banner_content.tpl.php';

// The class of the card brings the styles and the behaviour of its banner, without reaching the page of the module
$parameters['morehtmlref']    = '<div class="digirisk-ticket-card">' . $morehtmlref . '</div>' . $moduleHtmlRef;
$parameters['morehtmlright'] .= '<div class="digirisk-ticket-card">' . $linkback . '</div>';
if ($morehtmlstatus !== '') {
    $parameters['morehtmlstatus'] = '<div class="digirisk-ticket-card">' . $morehtmlstatus . '</div>' . $parameters['morehtmlstatus'];
}
