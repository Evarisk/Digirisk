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
 * \file    core/tpl/offline/digiriskdolibarr_offline_app.tpl.php
 * \ingroup digiriskdolibarr
 * \brief   Shell of the offline field application: an empty page the scripts of js/offline/ fill.
 *
 * Variables expected:
 * @var array     $offlineAssets URLs of the files of the shell
 * @var array     $offlineConfig Settings read by the scripts (digiriskOfflineShellConfig())
 * @var Translate $langs
 */

?>
<!DOCTYPE html>
<html lang="<?php echo dol_escape_htmltag($offlineConfig['lang']); ?>">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<meta name="theme-color" content="#2b7de9">
	<meta name="robots" content="noindex,nofollow">
	<title><?php echo dol_escape_htmltag($langs->transnoentities('OfflineAppTitle')); ?></title>
	<link rel="manifest" href="<?php echo dol_escape_htmltag($offlineAssets['manifest']); ?>">
	<link rel="icon" type="image/png" href="<?php echo dol_escape_htmltag($offlineAssets['icon192']); ?>">
	<link rel="apple-touch-icon" href="<?php echo dol_escape_htmltag($offlineAssets['icon192']); ?>">
	<link rel="stylesheet" href="<?php echo dol_escape_htmltag($offlineAssets['fontawesome']); ?>">
	<link rel="stylesheet" href="<?php echo dol_escape_htmltag($offlineAssets['css']); ?>">
</head>
<body class="dro-body">
	<div id="digirisk-offline-app" class="dro-app">
		<div class="dro-boot"><i class="fas fa-circle-notch fa-spin"></i></div>
	</div>
	<div class="dro-toast" role="status" aria-live="polite"></div>
	<script type="application/json" id="digirisk-offline-config"><?php echo json_encode($offlineConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?></script>
	<script src="<?php echo dol_escape_htmltag($offlineAssets['jsDb']); ?>"></script>
	<script src="<?php echo dol_escape_htmltag($offlineAssets['jsApi']); ?>"></script>
	<script src="<?php echo dol_escape_htmltag($offlineAssets['jsSync']); ?>"></script>
	<script src="<?php echo dol_escape_htmltag($offlineAssets['jsApp']); ?>"></script>
</body>
</html>
