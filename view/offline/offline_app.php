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
 * \file    view/offline/offline_app.php
 * \ingroup digiriskdolibarr
 * \brief   Field application working without network: the groupments, work units and risks are kept
 *          on the phone, the risks added or rated there are sent to Dolibarr through the REST API
 *          when the network comes back.
 *
 * This page only serves the shell of the application (and the API key of the user). The screens
 * are drawn by js/offline/ from the data kept on the device, and the service worker of
 * view/offline/offline-sw.js serves this shell again when there is no network.
 */

if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', 1);
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', 1);
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', 1);
}

// Load DigiriskDolibarr environment
if (file_exists('../digiriskdolibarr.main.inc.php')) {
	require_once __DIR__ . '/../digiriskdolibarr.main.inc.php';
} elseif (file_exists('../../digiriskdolibarr.main.inc.php')) {
	require_once __DIR__ . '/../../digiriskdolibarr.main.inc.php';
} else {
	die('Include of digiriskdolibarr main fails');
}

// Load DigiriskDolibarr libraries
require_once __DIR__ . '/../../class/riskanalysis/risk.class.php';
require_once __DIR__ . '/../../lib/digiriskdolibarr_offline.lib.php';

// Global variables definitions
global $conf, $db, $langs, $user;

saturne_load_langs();

// Get parameters
$action = GETPOST('action', 'aZ09');

// Security check
saturne_check_access($user->hasRight('digiriskdolibarr', 'risk', 'read'));

/*
 * Actions
 */

// The device asks once for the API key it will use without the session
if ($action == 'get_api_token') {
	top_httphead('application/json');
	if ($_SERVER['REQUEST_METHOD'] !== 'POST' || GETPOST('token', 'alpha') !== currentToken()) {
		http_response_code(403);
		echo json_encode(['error' => $langs->transnoentities('ErrorBadValueForParameter', 'token', 'token')]);
		exit;
	}

	$answer = digiriskOfflineGetApiToken($user);
	if (!empty($answer['error'])) {
		http_response_code(409);
	}
	$answer['entity'] = (int) $conf->entity;
	echo json_encode($answer);
	exit;
}

/*
 * View
 */

$assetVersion = static function (string $relativePath): string {
	$url  = dol_buildpath('/digiriskdolibarr/' . $relativePath, 1);
	$file = dol_buildpath('/digiriskdolibarr/' . $relativePath, 0);

	return $url . '?v=' . (is_file($file) ? filemtime($file) : 0);
};

$offlineAssets = [
	'manifest'    => dol_buildpath('/digiriskdolibarr/view/offline/manifest_offline.json', 1),
	'icon192'     => dol_buildpath('/digiriskdolibarr/img/digiriskdolibarr_color_192.png', 1),
	'icon512'     => dol_buildpath('/digiriskdolibarr/img/digiriskdolibarr_color_512.png', 1),
	'fontawesome' => DOL_URL_ROOT . '/theme/common/fontawesome-5/css/all.min.css',
	'css'         => $assetVersion('css/offline/digirisk-offline.css'),
	'jsDb'        => $assetVersion('js/offline/offline-db.js'),
	'jsApi'       => $assetVersion('js/offline/offline-api.js'),
	'jsSync'      => $assetVersion('js/offline/offline-sync.js'),
	'jsApp'       => $assetVersion('js/offline/offline-app.js'),
];

$offlineConfig = digiriskOfflineShellConfig($user, $offlineAssets);

top_httphead();
// The service worker keeps this answer as the shell to serve without network, and only this one: the
// login page Dolibarr shows instead when the session has expired must never replace it.
header('X-Digirisk-Offline: shell');
header('Cache-Control: no-cache');

require __DIR__ . '/../../core/tpl/offline/digiriskdolibarr_offline_app.tpl.php';

$db->close();
