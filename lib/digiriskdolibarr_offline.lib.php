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
 * \file    lib/digiriskdolibarr_offline.lib.php
 * \ingroup digiriskdolibarr
 * \brief   Library of the offline field application: API key handed to the device and settings of the
 *          application shell (URLs, translations, files to keep on the device).
 */

/**
 * Translation keys used by the JavaScript of the offline application.
 *
 * @return string[]
 */
function digiriskOfflineTranslationKeys(): array
{
	return [
		'OfflineAppTitle', 'OfflineStatusOnline', 'OfflineStatusOffline', 'OfflineSync', 'OfflineSyncing', 'OfflineLastSync',
		'OfflineNeverSynced', 'OfflineNeverSyncedHelp', 'OfflineSearchElement', 'OfflineRisksCount', 'OfflinePendingCount',
		'OfflineAddRisk', 'OfflineNewEvaluation', 'OfflineChooseDanger', 'OfflineSearchDanger', 'OfflineCotation',
		'OfflineDescription', 'OfflineComment', 'OfflinePhotos', 'OfflineAddPhoto', 'OfflineSave', 'OfflineCancel',
		'OfflineSavedLocally', 'OfflineSavedAndSent', 'OfflineSent', 'OfflinePending', 'OfflinePendingEvaluation',
		'OfflineSendError', 'OfflineOutbox', 'OfflineOutboxEmpty', 'OfflineRetry', 'OfflineDelete', 'OfflineDeleteConfirm',
		'OfflineNoRisk', 'OfflineMissingDanger', 'OfflineMissingCotation', 'OfflineMissingDescription', 'OfflineErrorAuth',
		'OfflineErrorNetwork', 'OfflineConnectFirst', 'OfflineHome', 'OfflineBackToDigirisk', 'OfflineOtherUser',
		'OfflineRiskNotSentYet', 'OfflineSyncDone', 'OfflineEvaluatedOn', 'OfflineKindRisk', 'OfflineKindEvaluation',
		'OfflineSaving', 'OfflineNoResult', 'OfflineCurrentCotation', 'OfflineReconnect',
		'OfflineEdit', 'OfflineEditRisk', 'OfflineActionPlan', 'OfflineAddTask', 'OfflineEditTask', 'OfflineTaskLabel',
		'OfflineTaskDeadline', 'OfflineTaskBudget', 'OfflineTaskProgress', 'OfflineNoTask', 'OfflineTasksCount',
		'OfflineDeadlineOn', 'OfflineOverdue', 'OfflineMarkDone', 'OfflineMarkNotDone', 'OfflineMissingTaskLabel',
		'OfflinePendingEdit', 'OfflinePendingTask', 'OfflinePendingTaskEdit', 'OfflineKindRiskEdit', 'OfflineKindTask',
		'OfflineKindTaskEdit', 'OfflineWaitingForRisk',
	];
}

/**
 * Hand the API key of the connected user to the offline application.
 *
 * The device keeps it to reach the REST API without the Dolibarr session, which expires long before a
 * day of field work ends. A user without key gets one, as the login API would give him, if he may
 * edit his own user.
 *
 * @param  User  $user Connected user
 * @return array       ['token', 'login', 'user_id'] or ['error' => message]
 */
function digiriskOfflineGetApiToken(User $user): array
{
	global $conf, $db, $langs;

	if (!isModEnabled('api')) {
		return ['error' => $langs->transnoentities('OfflineErrorApiDisabled')];
	}
	if (getDolGlobalString('API_IN_TOKEN_TABLE')) {
		return ['error' => $langs->transnoentities('OfflineErrorTokenTable')];
	}

	// Multicompany in transverse mode: the REST API only lets in a key whose user belongs to a group of
	// the entity asked (api_access.class.php), superadministrator included
	if (isModEnabled('multicompany') && getDolGlobalString('MULTICOMPANY_TRANSVERSE_MODE')) {
		$sql  = 'SELECT COUNT(*) as nb FROM ' . $db->prefix() . 'usergroup_user';
		$sql .= ' WHERE fk_user = ' . ((int) $user->id) . ' AND entity = ' . ((int) $conf->entity);
		$resql = $db->query($sql);
		$obj   = $resql ? $db->fetch_object($resql) : null;
		if (empty($obj->nb)) {
			return ['error' => $langs->transnoentities('OfflineErrorNoGroupInEntity')];
		}
	}

	$token = (string) $user->api_key;
	if ($token === '') {
		if (!$user->hasRight('user', 'self', 'creer')) {
			return ['error' => $langs->transnoentities('OfflineErrorNoApiKey')];
		}

		// Same generation as the login API of Dolibarr (api_login.class.php)
		$token = dol_hash($user->login . bin2hex(random_bytes(32)) . getDolGlobalString('MAIN_API_KEY'), 'hash');

		$sql  = 'UPDATE ' . $db->prefix() . 'user';
		$sql .= " SET api_key = '" . $db->escape(dolEncrypt($token, '', '', 'dolibarr')) . "'";
		$sql .= ' WHERE rowid = ' . ((int) $user->id);
		if (!$db->query($sql)) {
			dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_ERR);
			return ['error' => $langs->transnoentities('Error')];
		}
	}

	if (!ascii_check($token)) {
		return ['error' => $langs->transnoentities('OfflineErrorNoApiKey')];
	}

	return [
		'token'   => $token,
		'login'   => $user->login,
		'user_id' => (int) $user->id,
	];
}

/**
 * Settings of the offline application shell, read by its JavaScript.
 *
 * @param  User  $user     Connected user
 * @param  array $assetUrl URLs of the files of the shell (css, js, manifest, icons)
 * @return array
 */
function digiriskOfflineShellConfig(User $user, array $assetUrl): array
{
	global $conf, $langs;

	// trans() always runs sprintf: give the placeholders back to themselves, the scripts fill them
	$i18n = [];
	foreach (digiriskOfflineTranslationKeys() as $key) {
		$i18n[$key] = $langs->transnoentitiesnoconv($key, '%s', '%s');
	}

	// Files the device needs to open the application without network. The scripts and styles carry
	// their modification time, so a new version is a new address and the device fetches it again.
	$precache   = array_values($assetUrl);
	$fontRoot   = DOL_URL_ROOT . '/theme/common/fontawesome-5/webfonts/';
	$precache[] = $fontRoot . 'fa-solid-900.woff2';
	$precache[] = $fontRoot . 'fa-regular-400.woff2';
	foreach (Risk::getDangerCategories('risk') as $category) {
		if (!empty($category['thumbnail_name'])) {
			$precache[] = dol_buildpath('/digiriskdolibarr/img/categorieDangers/' . $category['thumbnail_name'] . '.png', 1);
		}
	}

	return [
		'apiUrl'       => DOL_URL_ROOT . '/api/index.php',
		'shellUrl'     => dol_buildpath('/digiriskdolibarr/view/offline/offline_app.php', 1),
		'swUrl'        => dol_buildpath('/digiriskdolibarr/view/offline/offline-sw.js', 1),
		'digiriskUrl'  => dol_buildpath('/digiriskdolibarr/view/frontend/pwa_home.php', 1),
		'loginUrl'     => DOL_URL_ROOT . '/index.php',
		'dangerImgUrl' => dol_buildpath('/digiriskdolibarr/img/categorieDangers/', 1),
		'entity'       => (int) $conf->entity,
		'login'        => $user->login,
		'userId'       => (int) $user->id,
		'token'        => newToken(),
		'canWrite'     => $user->hasRight('digiriskdolibarr', 'risk', 'write') ? 1 : 0,
		'lang'         => substr($langs->defaultlang, 0, 2),
		'currency'     => $conf->currency,
		'precache'     => array_values(array_unique($precache)),
		'i18n'         => $i18n,
	];
}
