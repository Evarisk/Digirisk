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
 * \file    core/tpl/digiriskdocuments/digiriskdolibarr_deficiencyreport_files_view.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   List of the deficiency report files of the ESC elections, with their preview and their removal
 */

/**
 * The following vars must be defined:
 * Global   : $conf, $db, $langs
 * Variable : $deficiencyReportDeleteUrl (optional: URL asking to confirm the removal, the file name is added to it)
 */

// Protection to avoid direct call of template
if (empty($conf) || ! is_object($conf)) {
	print "Error, template page can't be called as URL";
	exit;
}

require_once DOL_DOCUMENT_ROOT . '/core/class/html.formfile.class.php';

$formFile = new FormFile($db);

foreach (DigiriskResources::getDeficiencyReportFiles() as $deficiencyReportFile) {
	$relativePath = DigiriskResources::getDeficiencyReportDir() . '/' . $deficiencyReportFile['name'];

	print '<div class="paddingtop">';
	print '<a href="' . DOL_URL_ROOT . '/document.php?modulepart=digiriskdolibarr&entity=' . ((int) $conf->entity) . '&file=' . urlencode($relativePath) . '">';
	print img_mime($deficiencyReportFile['name'], $langs->trans('File') . ' : ' . $deficiencyReportFile['name'], 'pictofixedwidth') . dol_escape_htmltag($deficiencyReportFile['name']) . '</a> ';
	print $formFile->showPreview($deficiencyReportFile, 'digiriskdolibarr', $relativePath, 0, 'entity=' . ((int) $conf->entity));
	if (!empty($deficiencyReportDeleteUrl)) {
		print '<a href="' . $deficiencyReportDeleteUrl . '&file=' . urlencode($deficiencyReportFile['name']) . '">' . img_picto($langs->trans('DeleteFile'), 'delete') . '</a>';
	}
	print '</div>';
}
