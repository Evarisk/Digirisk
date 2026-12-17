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
 * \file    core/tpl/digiriskdocuments/digiriskdolibarr_escelection_notice.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Warning on the dates of the ESC elections set less than 30 days after their announcement
 */

/**
 * The following vars must be defined:
 * Global   : $conf, $langs
 */

// Protection to avoid direct call of template
if (empty($conf) || ! is_object($conf)) {
	print "Error, template page can't be called as URL";
	exit;
}

$escElectionWarnings = DigiriskResources::getEscElectionWarnings($langs);

if (!empty($escElectionWarnings)) {
	print '<div class="wpeo-notice notice-warning">';
	print '<div class="notice-content"><div class="notice-subtitle">' . implode('<br>', $escElectionWarnings) . '</div></div>';
	print '</div>';
}
