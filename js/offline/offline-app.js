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
 * \file    js/offline/offline-app.js
 * \ingroup digiriskdolibarr
 * \brief   Screens of the offline field application, drawn from the data kept on the device.
 *
 * Routes (hash). A risk or an action created on the phone and not yet sent has the key l-{uid}
 * instead of its Dolibarr ID:
 * - #/                              groupments and work units, with the synchronisation card;
 * - #/element/{id}                  risks of an element;
 * - #/element/{id}/add              new risk;
 * - #/risk/{key}                    risk with its action plan;
 * - #/risk/{key}/edit               change of the risk;
 * - #/risk/{key}/evaluate           new rating of the risk;
 * - #/risk/{key}/task               new action;
 * - #/risk/{key}/task/{taskKey}     change of an action;
 * - #/outbox                        entries waiting to be sent.
 */

'use strict';

window.digiriskOffline = window.digiriskOffline || {};

window.digiriskOffline.app = (function () {
    const db   = window.digiriskOffline.db;
    const api  = window.digiriskOffline.api;
    const sync = window.digiriskOffline.sync;

    const ASSET_CACHE    = 'digirisk-offline-assets';
    const PHOTO_MAX      = 1600;
    const PROGRESS_PICKS = [0, 25, 50, 75, 100];
    const FORM_ROUTES    = ['add', 'riskEdit', 'evaluate', 'taskAdd', 'taskEdit'];

    const state = {
        config: null,
        options: null,
        outbox: [],
        online: navigator.onLine,
        syncing: false,
        blocked: '',
        authLost: false,
        form: null,
        objectUrls: [],
        // Dolibarr ID => identifier of the device, by kind: a card keeps its identity once sent
        sentFrom: { risk: {}, task: {} },
        // Hash drawn last: a redraw of the same screen keeps its scroll and animates what moved
        lastHash: null,
        // data-flip key of the card to show after a saving
        highlight: ''
    };

    function reducedMotion() {
        return window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    }

    function wait(delay) {
        return new Promise(resolve => setTimeout(resolve, reducedMotion() ? 0 : delay));
    }

    /*
     * Helpers
     */

    function root() {
        return document.getElementById('digirisk-offline-app');
    }

    /**
     * Translation, %s replaced in order.
     *
     * @param  {string} key Translation key
     * @return {string}
     */
    function t(key) {
        let text = (state.config && state.config.i18n[key]) || key;
        for (let index = 1; index < arguments.length; index++) {
            text = text.replace('%s', arguments[index]);
        }

        return text;
    }

    function escapeHtml(value) {
        return String(value === undefined || value === null ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    /**
     * The API stores descriptions HTML-escaped: decode them before escaping again for display.
     *
     * @param  {string} value Stored text
     * @return {string}
     */
    function plainText(value) {
        const decoder     = document.createElement('textarea');
        decoder.innerHTML = String(value || '').replace(/<br\s*\/?>/gi, '\n').replace(/<[^>]+>/g, '');

        return decoder.value;
    }

    function normalize(value) {
        return String(value || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    }

    function pad(number) {
        return (number < 10 ? '0' : '') + number;
    }

    function formatDate(timestampSeconds) {
        return timestampSeconds ? new Date(timestampSeconds * 1000).toLocaleDateString(state.config.lang) : '';
    }

    function formatDateTime(timestampMs) {
        return new Date(timestampMs).toLocaleString(state.config.lang, { dateStyle: 'short', timeStyle: 'short' });
    }

    /**
     * Day of a Dolibarr timestamp as YYYY-MM-DD, the value of a date field.
     *
     * @param  {number} timestampSeconds Timestamp
     * @return {string}
     */
    function isoDay(timestampSeconds) {
        if (!timestampSeconds) {
            return '';
        }
        const date = new Date(timestampSeconds * 1000);

        return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate());
    }

    function formatIsoDay(day) {
        const parts = String(day || '').split('-');
        return parts.length === 3 ? new Date(parts[0], parts[1] - 1, parts[2]).toLocaleDateString(state.config.lang) : '';
    }

    function formatAmount(amount) {
        try {
            return Number(amount).toLocaleString(state.config.lang, { style: 'currency', currency: state.config.currency || 'EUR', maximumFractionDigits: 0 });
        } catch (error) {
            return String(amount);
        }
    }

    function objectUrl(blob) {
        const url = URL.createObjectURL(blob);
        state.objectUrls.push(url);

        return url;
    }

    function categoryOf(position) {
        const categories = (state.options && state.options.categories) || [];
        return categories.find(category => parseInt(category.position, 10) === parseInt(position, 10)) || { name: '', thumbnail_name: '' };
    }

    function dangerImage(position) {
        const category = categoryOf(position);
        return category.thumbnail_name ? state.config.dangerImgUrl + category.thumbnail_name + '.png' : '';
    }

    function scaleOf(cotation) {
        if (cotation === null || cotation === undefined) {
            return 0;
        }
        const scales = (state.options && state.options.scales) || [];
        const match  = scales.find(scale => cotation >= scale.min && cotation <= scale.max);

        return match ? match.scale : 1;
    }

    function cotationChip(cotation, extraClass) {
        const label = cotation === null || cotation === undefined ? '-' : cotation;
        return '<span class="dro-cotation ' + (extraClass || '') + '" data-scale="' + scaleOf(cotation) + '">' + escapeHtml(label) + '</span>';
    }

    function showToast(message, type) {
        const toast = document.querySelector('.dro-toast');
        if (!toast) {
            return;
        }
        toast.textContent = message;
        toast.className   = 'dro-toast is-visible dro-toast--' + (type || 'info');
        clearTimeout(showToast.timer);
        showToast.timer = setTimeout(() => {
            toast.className = 'dro-toast';
        }, 4000);
    }

    /*
     * Views: the data of Dolibarr with the changes still waiting in the outbox laid over it
     */

    function isLocalKey(key) {
        return String(key).indexOf('l-') === 0;
    }

    function pendingOf(kind, field, value) {
        return state.outbox.filter(item => item.kind === kind && item[field] === value);
    }

    /**
     * Risk created on the phone, still in the outbox.
     *
     * @param  {Object} item Outbox entry of kind risk
     * @return {Object}
     */
    function localRiskView(item) {
        return {
            local: true,
            key: 'l-' + item.uid,
            uid: item.uid,
            id: 0,
            ref: '',
            elementId: item.elementId,
            category: item.category,
            description: item.description,
            cotation: item.cotation,
            dateEval: Math.floor(item.createdAt / 1000),
            photos: item.photos || [],
            entry: item,
            pendingEdit: null,
            pendingEval: null
        };
    }

    /**
     * Risk of Dolibarr with its change and its new rating waiting on the phone.
     *
     * @param  {Object} risk Row of the risks store
     * @return {Object}
     */
    function riskView(risk) {
        const edit       = pendingOf('riskEdit', 'riskId', risk.id).pop() || null;
        const evaluation = pendingOf('evaluation', 'riskId', risk.id).pop() || null;

        return {
            local: false,
            key: String(risk.id),
            uid: '',
            id: risk.id,
            ref: risk.ref,
            elementId: risk.fk_element,
            category: edit ? edit.category : risk.category,
            description: edit ? edit.description : plainText(risk.description),
            cotation: evaluation ? evaluation.cotation : risk.cotation,
            dateEval: risk.date_eval,
            photos: [],
            entry: null,
            pendingEdit: edit,
            pendingEval: evaluation
        };
    }

    /**
     * Risk of a route key, null when it is neither on the phone nor waiting in the outbox.
     *
     * @param  {string} key Dolibarr ID or l-{uid}
     * @return {Promise<Object|null>}
     */
    async function findRisk(key) {
        if (isLocalKey(key)) {
            const item = state.outbox.find(entry => entry.kind === 'risk' && entry.uid === key.slice(2));
            return item ? localRiskView(item) : null;
        }
        const risk = await db.get('risks', parseInt(key, 10));

        return risk ? riskView(risk) : null;
    }

    /**
     * Action plan of a risk: actions of Dolibarr (with their waiting change) and actions created on the
     * phone, the ones to do first, by deadline.
     *
     * @param  {Object} risk Risk view
     * @return {Promise<Array>}
     */
    async function tasksOf(risk) {
        let tasks = [];
        if (!risk.local) {
            tasks = (await db.tasksOfRisk(risk.id)).map(task => {
                const edit = pendingOf('taskEdit', 'taskId', task.id).pop() || null;
                return {
                    local: false,
                    key: String(task.id),
                    id: task.id,
                    ref: task.ref,
                    label: edit ? edit.label : plainText(task.label),
                    dateEnd: edit ? edit.dateEnd : isoDay(task.date_end),
                    budget: edit ? edit.budget : task.budget_amount,
                    progress: edit ? edit.progress : task.progress,
                    entry: edit
                };
            });
        }
        const created = state.outbox
            .filter(item => item.kind === 'task' && (risk.local ? item.riskUid === risk.uid : item.riskId === risk.id))
            .map(item => ({
                local: true,
                key: 'l-' + item.uid,
                id: 0,
                ref: '',
                label: item.label,
                dateEnd: item.dateEnd,
                budget: item.budget,
                progress: item.progress,
                entry: item
            }));

        return created.concat(tasks).sort((a, b) => {
            const doneA = a.progress >= 100 ? 1 : 0;
            const doneB = b.progress >= 100 ? 1 : 0;
            if (doneA !== doneB) {
                return doneA - doneB;
            }
            return (a.dateEnd || '9999') < (b.dateEnd || '9999') ? -1 : 1;
        });
    }

    /*
     * Device: service worker, files kept for offline use, access to the API
     */

    function registerServiceWorker() {
        if (!('serviceWorker' in navigator) || !window.isSecureContext) {
            console.warn('Digirisk offline: no service worker (HTTPS required)');
            return;
        }
        navigator.serviceWorker.register(state.config.swUrl).catch(error => console.warn('Digirisk offline: service worker', error));
    }

    /**
     * Keep the files of the application in the cache the service worker reads, and drop the ones of
     * the previous versions.
     *
     * @return {Promise<void>}
     */
    async function cacheAssets() {
        if (!('caches' in window) || !state.online) {
            return;
        }
        try {
            const cache   = await caches.open(ASSET_CACHE);
            const wanted  = new Set(state.config.precache.map(url => new URL(url, location.href).href));
            const entries = await cache.keys();
            const known   = new Set();
            await Promise.all(entries.map(request => {
                known.add(request.url);
                return wanted.has(request.url) ? null : cache.delete(request);
            }));
            for (const url of wanted) {
                if (!known.has(url)) {
                    const response = await fetch(url, { credentials: 'same-origin' });
                    if (response.ok) {
                        await cache.put(url, response);
                    }
                }
            }
        } catch (error) {
            console.warn('Digirisk offline: assets cache', error);
        }
    }

    /**
     * Get the API key of the user, once, while the session is open.
     *
     * @return {Promise<void>}
     */
    async function ensureAccess() {
        const owner  = state.config.login + '@' + state.config.entity;
        const access = await db.getMeta('access');
        if (access && access.owner === owner) {
            api.setup(state.config, access);
            return;
        }

        const outbox = await db.getAll('outbox');
        if (access && outbox.length) {
            state.blocked = t('OfflineOtherUser', access.login);
            return;
        }
        if (!state.online) {
            state.blocked = t('OfflineConnectFirst');
            return;
        }

        try {
            await renewAccess(access);
        } catch (error) {
            state.blocked = error.kind === 'auth' ? t('OfflineErrorAuth') : error.message;
        }
    }

    async function renewAccess(previous) {
        const answer = await api.fetchAccess();
        const access = {
            owner: answer.login + '@' + answer.entity,
            login: answer.login,
            entity: answer.entity,
            token: answer.token
        };
        if (previous && previous.owner !== access.owner) {
            await db.clearData();
        }
        await db.setMeta('access', access);
        api.setup(state.config, access);
        state.authLost = false;
    }

    /**
     * Send what waits and download again.
     *
     * @param  {boolean} manual        Asked by the user: report every outcome
     * @param  {boolean} accessRenewed The API key was just asked again: do not loop on a refused key
     * @return {Promise<void>}
     */
    async function syncNow(manual, accessRenewed) {
        if (state.blocked || sync.isRunning()) {
            return;
        }
        if (!state.online) {
            if (manual) {
                showToast(t('OfflineErrorNetwork'), 'error');
            }
            return;
        }

        state.syncing = true;
        refreshChrome();
        try {
            const result = await sync.run();
            if (result.sent) {
                showToast(t('OfflineSent', result.sent), 'success');
            } else if (manual) {
                showToast(t('OfflineSyncDone'), 'success');
            }
            if (result.failed) {
                showToast(t('OfflineSendError'), 'error');
            }
            if ('storage' in navigator && navigator.storage.persist) {
                navigator.storage.persist();
            }
        } catch (error) {
            if (error.kind === 'auth') {
                // The key was revoked or reset: the session, if still open, gives the new one
                let renewed = false;
                if (!accessRenewed) {
                    try {
                        await renewAccess(await db.getMeta('access'));
                        renewed = true;
                    } catch (renewError) {
                        renewed = false;
                    }
                }
                if (renewed) {
                    state.syncing = false;
                    return syncNow(manual, true);
                }
                state.authLost = true;
                showToast(t('OfflineErrorAuth'), 'error');
            } else if (error.kind === 'network') {
                if (manual) {
                    showToast(t('OfflineErrorNetwork'), 'error');
                }
            } else {
                showToast(error.message, 'error');
            }
        } finally {
            state.syncing = false;
        }

        // Never redraw a form being filled: only the header and the menu
        if (isFormRoute()) {
            await loadState();
            refreshChrome();
        } else {
            await render();
        }
    }

    /*
     * Routing and drawing
     */

    function parseRoute() {
        const parts = location.hash.replace(/^#\/?/, '').split('/').filter(Boolean);
        if (parts[0] === 'element' && parts[1]) {
            return { name: parts[2] === 'add' ? 'add' : 'element', id: parseInt(parts[1], 10) };
        }
        if (parts[0] === 'risk' && parts[1]) {
            const route = { name: 'risk', key: parts[1] };
            if (parts[2] === 'edit') {
                route.name = 'riskEdit';
            } else if (parts[2] === 'evaluate') {
                route.name = 'evaluate';
            } else if (parts[2] === 'task') {
                route.name    = parts[3] ? 'taskEdit' : 'taskAdd';
                route.taskKey = parts[3] || '';
            }
            return route;
        }
        if (parts[0] === 'outbox') {
            return { name: 'outbox' };
        }

        return { name: 'home' };
    }

    function isFormRoute() {
        return FORM_ROUTES.indexOf(parseRoute().name) !== -1;
    }

    async function loadState() {
        state.options = await db.getMeta('options');
        state.outbox  = (await db.getAll('outbox')).sort((a, b) => a.createdAt - b.createdAt);

        const idmap   = (await db.getMeta('idmap')) || {};
        const idkinds = (await db.getMeta('idkinds')) || {};
        state.sentFrom = { risk: {}, task: {} };
        Object.keys(idmap).forEach(uid => {
            if (state.sentFrom[idkinds[uid]]) {
                state.sentFrom[idkinds[uid]][idmap[uid]] = uid;
            }
        });
    }

    /**
     * Key of a card that survives its sending: a risk or an action created on the phone keeps the
     * identifier of the device once Dolibarr gave it an ID, so the redraw after the sending finds it.
     *
     * @param  {string}  kind  risk or task
     * @param  {Object}  item  Risk or action view
     * @return {string}
     */
    function flipKey(kind, item) {
        if (item.local) {
            return kind + ':l-' + item.entry.uid;
        }
        const uid = state.sentFrom[kind][item.id];

        return kind + ':' + (uid ? 'l-' + uid : item.id);
    }

    function renderStatus() {
        if (state.syncing) {
            return '<span class="dro-status dro-status--syncing"><i class="fas fa-sync-alt fa-spin"></i> ' + escapeHtml(t('OfflineSyncing')) + '</span>';
        }

        return state.online
            ? '<span class="dro-status dro-status--online"><i class="fas fa-wifi"></i> ' + escapeHtml(t('OfflineStatusOnline')) + '</span>'
            : '<span class="dro-status dro-status--offline"><i class="fas fa-plane"></i> ' + escapeHtml(t('OfflineStatusOffline')) + '</span>';
    }

    function renderHeader(title, backUrl) {
        const logo = state.options && state.options.entityLogo
            ? '<img class="dro-header__logo" src="' + escapeHtml(state.options.entityLogo) + '" alt="">'
            : '<i class="fas fa-shield-alt dro-header__logo dro-header__logo--icon"></i>';
        const back = backUrl
            ? '<a class="dro-header__back" href="' + escapeHtml(backUrl) + '" aria-label="' + escapeHtml(t('OfflineCancel')) + '"><i class="fas fa-arrow-left"></i></a>'
            : logo;

        return '<header class="dro-header">' + back +
            '<span class="dro-header__title">' + escapeHtml(title) + '</span>' +
            '<span class="dro-header__status">' + renderStatus() + '</span>' +
            '</header>';
    }

    function renderNav(route) {
        const count  = state.outbox.length;
        const active = name => (route.name === name || (name === 'home' && route.name !== 'outbox')) ? ' is-active' : '';

        return '<nav class="dro-nav">' +
            '<a class="dro-nav__item' + active('home') + '" href="#/"><i class="fas fa-sitemap"></i><span>' + escapeHtml(t('OfflineHome')) + '</span></a>' +
            '<a class="dro-nav__item' + active('outbox') + '" href="#/outbox"><i class="fas fa-cloud-upload-alt"></i><span>' + escapeHtml(t('OfflineOutbox')) + '</span>' +
            (count ? '<b class="dro-nav__badge">' + count + '</b>' : '') + '</a>' +
            '<a class="dro-nav__item' + (state.online ? '' : ' is-disabled') + '" href="' + escapeHtml(state.config.digiriskUrl) + '"><i class="fas fa-external-link-alt"></i><span>' + escapeHtml(t('OfflineBackToDigirisk')) + '</span></a>' +
            '</nav>';
    }

    /**
     * Update the status and the outbox counter without redrawing the screen.
     */
    function refreshChrome() {
        const status = document.querySelector('.dro-header__status');
        if (status) {
            status.innerHTML = renderStatus();
        }
        const nav = document.querySelector('.dro-nav');
        if (nav) {
            nav.outerHTML = renderNav(parseRoute());
        }
        document.querySelectorAll('[data-action="sync"]').forEach(button => {
            button.disabled = state.syncing || !state.online;
            button.querySelector('i').classList.toggle('fa-spin', state.syncing);
        });
    }

    function renderEmpty(icon, text) {
        return '<div class="dro-empty"><i class="fas ' + icon + '"></i><p>' + escapeHtml(text) + '</p></div>';
    }

    function renderSyncButton(extraClass) {
        return '<button type="button" class="dro-btn dro-btn--primary ' + (extraClass || '') + '" data-action="sync"' + (state.syncing || !state.online ? ' disabled' : '') + '>' +
            '<i class="fas fa-sync-alt' + (state.syncing ? ' fa-spin' : '') + '"></i> ' + escapeHtml(t('OfflineSync')) + '</button>';
    }

    async function renderHome() {
        const lastSync = await db.getMeta('lastSync');
        const elements = (await db.getAll('elements')).sort((a, b) => a.order - b.order);
        const risks    = await db.getAll('risks');

        const riskCount    = new Map();
        const pendingCount = new Map();
        risks.forEach(risk => riskCount.set(risk.fk_element, (riskCount.get(risk.fk_element) || 0) + 1));
        pendingOf('risk', 'status', 'pending').concat(pendingOf('risk', 'status', 'error'))
            .forEach(item => pendingCount.set(item.elementId, (pendingCount.get(item.elementId) || 0) + 1));

        let html = '<section class="dro-card dro-sync-card">' +
            '<div class="dro-sync-card__text"><strong>' + escapeHtml(lastSync ? t('OfflineLastSync', formatDateTime(lastSync)) : t('OfflineNeverSynced')) + '</strong>' +
            '<span>' + escapeHtml(t('OfflinePendingCount', state.outbox.length)) + '</span></div>' +
            renderSyncButton() +
            '</section>';

        if (state.authLost) {
            html += '<a class="dro-banner dro-banner--error" href="' + escapeHtml(state.config.loginUrl) + '"><i class="fas fa-user-lock"></i> ' + escapeHtml(t('OfflineErrorAuth')) + '</a>';
        }

        if (!elements.length) {
            return html + renderEmpty('fa-mobile-alt', t('OfflineNeverSyncedHelp'));
        }

        html += '<label class="dro-search"><i class="fas fa-search"></i><input type="search" data-role="element-search" placeholder="' + escapeHtml(t('OfflineSearchElement')) + '"></label>';
        html += '<ul class="dro-tree">';
        elements.forEach(element => {
            const pending = pendingCount.get(element.id) || 0;
            html += '<li class="dro-tree__item dro-depth-' + Math.min(element.depth, 8) + '" data-search="' + escapeHtml(normalize(element.ref + ' ' + element.label)) + '">' +
                '<a class="dro-tree__link" href="#/element/' + element.id + '">' +
                '<i class="fas ' + (element.element_type === 'groupment' ? 'fa-layer-group' : 'fa-map-marker-alt') + ' dro-tree__icon"></i>' +
                '<span class="dro-tree__name"><b>' + escapeHtml(element.ref) + '</b> ' + escapeHtml(element.label) + '</span>' +
                '<span class="dro-count">' + (riskCount.get(element.id) || 0) + '</span>' +
                (pending ? '<span class="dro-count dro-count--pending">+' + pending + '</span>' : '') +
                '<i class="fas fa-chevron-right dro-tree__chevron"></i>' +
                '</a></li>';
        });

        return html + '</ul>';
    }

    /**
     * Badge of an entry waiting in the outbox.
     *
     * @param  {Object} item Outbox entry
     * @return {string}
     */
    function renderOutboxBadge(item) {
        if (item.status === 'error') {
            return '<span class="dro-badge dro-badge--error"><i class="fas fa-exclamation-triangle"></i> ' + escapeHtml(t('OfflineSendError')) + '</span>';
        }
        if (item.riskUid && state.outbox.some(entry => entry.uid === item.riskUid && entry.status === 'error')) {
            return '<span class="dro-badge dro-badge--error"><i class="fas fa-link"></i> ' + escapeHtml(t('OfflineWaitingForRisk')) + '</span>';
        }
        const labels = {
            risk: 'OfflinePending',
            evaluation: 'OfflinePendingEvaluation',
            riskEdit: 'OfflinePendingEdit',
            task: 'OfflinePendingTask',
            taskEdit: 'OfflinePendingTaskEdit'
        };

        return '<span class="dro-badge dro-badge--pending"><i class="fas fa-clock"></i> ' + escapeHtml(t(labels[item.kind] || 'OfflinePending')) + '</span>';
    }

    function renderRiskBadges(risk) {
        return [risk.entry, risk.pendingEdit, risk.pendingEval].filter(Boolean).map(renderOutboxBadge).join('');
    }

    function renderTasksSummary(tasks) {
        if (!tasks.length) {
            return '';
        }
        const done = tasks.filter(task => task.progress >= 100).length;

        return '<span class="dro-risk__tasks"><i class="fas fa-tasks"></i> ' + escapeHtml(t('OfflineTasksCount', tasks.length, done)) + '</span>';
    }

    async function renderElement(route) {
        const element = await db.get('elements', route.id);
        if (!element) {
            return renderEmpty('fa-question-circle', t('OfflineNoResult'));
        }

        const risks = pendingOf('risk', 'elementId', element.id).map(localRiskView)
            .concat((await db.risksOfElement(element.id)).map(riskView).sort((a, b) => (b.cotation || 0) - (a.cotation || 0)));

        let html = '<section class="dro-element-head">' +
            '<span class="dro-badge">' + escapeHtml(element.element_type === 'groupment' ? 'GP' : 'UT') + '</span>' +
            '<h1>' + escapeHtml(element.ref + ' - ' + element.label) + '</h1></section>';

        if (state.config.canWrite) {
            html += '<a class="dro-btn dro-btn--success dro-btn--block" href="#/element/' + element.id + '/add"><i class="fas fa-plus"></i> ' + escapeHtml(t('OfflineAddRisk')) + '</a>';
        }
        if (!risks.length) {
            return html + renderEmpty('fa-check-circle', t('OfflineNoRisk'));
        }

        html += '<ul class="dro-risks">';
        for (const risk of risks) {
            const tasks = await tasksOf(risk);
            const photo = risk.photos.length ? '<img class="dro-risk__photo" src="' + objectUrl(risk.photos[0]) + '" alt="">' : '';
            const pending = risk.entry || risk.pendingEdit || risk.pendingEval || tasks.some(task => task.entry) ? 1 : 0;
            html += '<li data-flip="' + escapeHtml(flipKey('risk', risk)) + '" data-pending="' + pending + '"><a class="dro-card dro-risk dro-risk--link' + (risk.local ? ' dro-risk--pending' : '') + '" href="#/risk/' + escapeHtml(risk.key) + '">' +
                cotationChip(risk.cotation) +
                '<img class="dro-risk__picto" src="' + escapeHtml(dangerImage(risk.category)) + '" alt="">' +
                '<span class="dro-risk__body"><span class="dro-risk__ref">' + escapeHtml((risk.ref ? risk.ref + ' · ' : '') + categoryOf(risk.category).name) + '</span>' +
                '<span class="dro-risk__desc">' + escapeHtml(risk.description) + '</span>' +
                (risk.dateEval && !risk.local ? '<span class="dro-risk__meta">' + escapeHtml(t('OfflineEvaluatedOn', formatDate(risk.dateEval))) + '</span>' : '') +
                renderTasksSummary(tasks) + renderRiskBadges(risk) + '</span>' +
                photo + '<i class="fas fa-chevron-right dro-risk__chevron"></i></a></li>';
        }

        return html + '</ul>';
    }

    function renderTask(risk, task) {
        const done     = task.progress >= 100;
        const today    = isoDay(Date.now() / 1000);
        const overdue  = !done && task.dateEnd && task.dateEnd < today;
        const meta     = [];
        if (task.ref) {
            meta.push(escapeHtml(task.ref));
        }
        if (task.dateEnd) {
            meta.push('<span class="' + (overdue ? 'dro-overdue' : '') + '">' + escapeHtml(t('OfflineDeadlineOn', formatIsoDay(task.dateEnd))) + (overdue ? ' · ' + escapeHtml(t('OfflineOverdue')) : '') + '</span>');
        }
        if (task.budget !== null && task.budget !== undefined && task.budget !== '') {
            meta.push(escapeHtml(formatAmount(task.budget)));
        }
        const checkLabel = t(done ? 'OfflineMarkNotDone' : 'OfflineMarkDone');
        const progress   = Math.min(100, Math.max(0, parseInt(task.progress, 10) || 0));

        return '<li class="dro-card dro-task' + (done ? ' is-done' : '') + (task.local ? ' dro-task--pending' : '') + '" data-flip="' + escapeHtml(flipKey('task', task)) + '" data-pending="' + (task.entry ? 1 : 0) + '">' +
            (state.config.canWrite ? '<button type="button" class="dro-task__check" data-action="task-done" data-risk="' + escapeHtml(risk.key) + '" data-task="' + escapeHtml(task.key) + '" aria-pressed="' + (done ? 'true' : 'false') + '" aria-label="' + escapeHtml(checkLabel) + '" title="' + escapeHtml(checkLabel) + '"><i class="fas fa-check"></i></button>' : '') +
            '<a class="dro-task__body" href="' + (state.config.canWrite ? '#/risk/' + escapeHtml(risk.key) + '/task/' + escapeHtml(task.key) : '#/risk/' + escapeHtml(risk.key)) + '">' +
            '<span class="dro-task__label"><span class="dro-task__label-text">' + escapeHtml(task.label) + '</span></span>' +
            (meta.length ? '<span class="dro-task__meta">' + meta.join(' · ') + '</span>' : '') +
            '<span class="dro-task__progress"><span class="dro-bar"><span class="dro-bar__fill" data-progress="' + progress + '"></span></span><b class="dro-bar__value">' + progress + ' %</b></span>' +
            (task.entry ? renderOutboxBadge(task.entry) : '') +
            '</a></li>';
    }

    async function renderRisk(risk) {
        const tasks  = await tasksOf(risk);
        const photos = risk.photos.map(photo => '<img src="' + objectUrl(photo) + '" alt="">').join('');

        const pending = risk.entry || risk.pendingEdit || risk.pendingEval ? 1 : 0;
        let html = '<section class="dro-card dro-risk-detail" data-flip="' + escapeHtml(flipKey('risk', risk)) + '" data-pending="' + pending + '">' +
            '<div class="dro-risk-detail__head">' + cotationChip(risk.cotation) +
            '<img class="dro-risk__picto" src="' + escapeHtml(dangerImage(risk.category)) + '" alt="">' +
            '<div class="dro-risk__body"><span class="dro-risk__ref">' + escapeHtml((risk.ref ? risk.ref + ' · ' : '') + categoryOf(risk.category).name) + '</span>' +
            (risk.dateEval && !risk.local ? '<span class="dro-risk__meta">' + escapeHtml(t('OfflineEvaluatedOn', formatDate(risk.dateEval))) + '</span>' : '') +
            '</div></div>' +
            '<p class="dro-risk-detail__desc">' + escapeHtml(risk.description) + '</p>' +
            (photos ? '<div class="dro-photos">' + photos + '</div>' : '') +
            renderRiskBadges(risk);

        if (state.config.canWrite) {
            html += '<div class="dro-actions-row">' +
                '<a class="dro-btn dro-btn--light" href="#/risk/' + escapeHtml(risk.key) + '/edit"><i class="fas fa-pen"></i> ' + escapeHtml(t('OfflineEdit')) + '</a>' +
                (risk.local ? '' : '<a class="dro-btn dro-btn--light" href="#/risk/' + escapeHtml(risk.key) + '/evaluate"><i class="fas fa-chart-line"></i> ' + escapeHtml(t('OfflineNewEvaluation')) + '</a>') +
                '</div>';
        }
        html += '</section>';

        html += '<section class="dro-section"><h2 class="dro-section__title"><i class="fas fa-tasks"></i> ' + escapeHtml(t('OfflineActionPlan')) + ' <span class="dro-count">' + tasks.length + '</span></h2>';
        if (state.config.canWrite) {
            html += '<a class="dro-btn dro-btn--success dro-btn--block" href="#/risk/' + escapeHtml(risk.key) + '/task"><i class="fas fa-plus"></i> ' + escapeHtml(t('OfflineAddTask')) + '</a>';
        }
        html += tasks.length
            ? '<ul class="dro-tasks">' + tasks.map(task => renderTask(risk, task)).join('') + '</ul>'
            : '<p class="dro-section__empty">' + escapeHtml(t('OfflineNoTask')) + '</p>';

        return html + '</section>';
    }

    /*
     * Forms
     */

    function startForm(key, values) {
        if (!state.form || state.form.key !== key) {
            state.form = Object.assign({ key: key, category: null, cotation: null, description: '', comment: '', photos: [], label: '', dateEnd: '', budget: '', progress: 0 }, values);
        }
    }

    function renderCotationPicker() {
        const cotations = (state.options && state.options.cotations) || [0, 48, 51, 100];
        return '<div class="dro-field"><span class="dro-field__label">' + escapeHtml(t('OfflineCotation')) + ' <b class="dro-required">*</b></span>' +
            '<div class="dro-cotations">' + cotations.map(cotation => '<button type="button" class="dro-cotation dro-cotation--pick' + (state.form.cotation === cotation ? ' is-selected' : '') + '" data-action="pick-cotation" data-cotation="' + cotation + '" data-scale="' + scaleOf(cotation) + '">' + cotation + '</button>').join('') + '</div></div>';
    }

    function renderDangerPicker() {
        const categories = (state.options && state.options.categories) || [];
        const selected   = state.form.category !== null ? categoryOf(state.form.category).name : '';

        return '<div class="dro-field"><span class="dro-field__label">' + escapeHtml(t('OfflineChooseDanger')) + ' <b class="dro-required">*</b></span>' +
            '<p class="dro-selected-danger" data-role="selected-danger">' + escapeHtml(selected) + '</p>' +
            '<label class="dro-search"><i class="fas fa-search"></i><input type="search" data-role="danger-search" placeholder="' + escapeHtml(t('OfflineSearchDanger')) + '"></label>' +
            '<div class="dro-dangers">' + categories.map(category => '<button type="button" class="dro-danger' + (state.form.category === parseInt(category.position, 10) ? ' is-selected' : '') + '" data-action="pick-danger" data-position="' + parseInt(category.position, 10) + '" data-search="' + escapeHtml(normalize(category.name)) + '" title="' + escapeHtml(category.name) + '">' +
                '<img src="' + escapeHtml(state.config.dangerImgUrl + category.thumbnail_name + '.png') + '" alt="' + escapeHtml(category.name) + '"></button>').join('') + '</div></div>';
    }

    function renderDescriptionField() {
        return '<div class="dro-field"><label class="dro-field__label" for="dro-description">' + escapeHtml(t('OfflineDescription')) + ' <b class="dro-required">*</b></label>' +
            '<textarea id="dro-description" rows="4" data-role="description">' + escapeHtml(state.form.description) + '</textarea></div>';
    }

    function renderPhotos() {
        return state.form.photos.map((photo, index) => '<span class="dro-photo"><img src="' + objectUrl(photo) + '" alt="">' +
            '<button type="button" class="dro-photo__remove" data-action="remove-photo" data-index="' + index + '" aria-label="' + escapeHtml(t('OfflineDelete')) + '"><i class="fas fa-times"></i></button></span>').join('');
    }

    function renderPhotoField() {
        return '<div class="dro-field"><span class="dro-field__label">' + escapeHtml(t('OfflinePhotos')) + '</span>' +
            '<div class="dro-photos" data-role="photos">' + renderPhotos() + '</div>' +
            '<label class="dro-btn dro-btn--light"><i class="fas fa-camera"></i> ' + escapeHtml(t('OfflineAddPhoto')) +
            '<input type="file" accept="image/*" multiple class="dro-hidden-input" data-role="photo-input"></label></div>';
    }

    function renderFormActions(cancelUrl) {
        return '<p class="dro-form-error" data-role="form-error" hidden></p>' +
            '<div class="dro-form-actions"><a class="dro-btn dro-btn--light" href="' + escapeHtml(cancelUrl) + '">' + escapeHtml(t('OfflineCancel')) + '</a>' +
            '<button type="submit" class="dro-btn dro-btn--primary"><i class="fas fa-save"></i> ' + escapeHtml(t('OfflineSave')) + '</button></div>';
    }

    function renderRiskContext(risk) {
        return '<p class="dro-form__context"><img class="dro-form__picto" src="' + escapeHtml(dangerImage(risk.category)) + '" alt=""> ' +
            escapeHtml((risk.ref ? risk.ref + ' · ' : '') + categoryOf(risk.category).name) + '</p>';
    }

    async function renderAdd(route) {
        const element = await db.get('elements', route.id);
        if (!element) {
            return renderEmpty('fa-question-circle', t('OfflineNoResult'));
        }
        startForm('add-' + element.id, { kind: 'risk', elementId: element.id });

        return '<form class="dro-form" data-form="risk" novalidate>' +
            '<p class="dro-form__context"><i class="fas fa-map-marker-alt"></i> ' + escapeHtml(element.ref + ' - ' + element.label) + '</p>' +
            renderDangerPicker() + renderCotationPicker() + renderDescriptionField() + renderPhotoField() +
            renderFormActions('#/element/' + element.id) +
            '</form>';
    }

    async function renderRiskEdit(risk) {
        // A risk still on the phone is changed as a whole, rating and photos included; a risk of
        // Dolibarr changes its category and description, its rating goes through a new rating
        if (risk.local) {
            startForm('edit-' + risk.key, { kind: 'localRisk', uid: risk.uid, elementId: risk.elementId, category: risk.category, cotation: risk.cotation, description: risk.description, photos: risk.photos.slice() });

            return '<form class="dro-form" data-form="risk" novalidate>' +
                renderDangerPicker() + renderCotationPicker() + renderDescriptionField() + renderPhotoField() +
                renderFormActions('#/risk/' + risk.key) + '</form>';
        }
        startForm('edit-' + risk.key, { kind: 'riskEdit', riskId: risk.id, riskRef: risk.ref, elementId: risk.elementId, category: risk.category, description: risk.description });

        return '<form class="dro-form" data-form="risk" novalidate>' +
            renderDangerPicker() + renderDescriptionField() +
            renderFormActions('#/risk/' + risk.key) + '</form>';
    }

    function renderEvaluate(risk) {
        if (risk.local) {
            return renderEmpty('fa-clock', t('OfflineRiskNotSentYet'));
        }
        startForm('evaluate-' + risk.key, { kind: 'evaluation', riskId: risk.id, riskRef: risk.ref, elementId: risk.elementId, category: risk.category });

        return '<form class="dro-form" data-form="evaluation" novalidate>' +
            '<div class="dro-card dro-risk">' + cotationChip(risk.cotation) +
            '<img class="dro-risk__picto" src="' + escapeHtml(dangerImage(risk.category)) + '" alt="">' +
            '<div class="dro-risk__body"><span class="dro-risk__ref">' + escapeHtml(risk.ref + ' · ' + categoryOf(risk.category).name) + '</span>' +
            '<span class="dro-risk__desc">' + escapeHtml(risk.description) + '</span>' +
            '<span class="dro-risk__meta">' + escapeHtml(t('OfflineCurrentCotation')) + '</span></div></div>' +
            renderCotationPicker() +
            '<div class="dro-field"><label class="dro-field__label" for="dro-comment">' + escapeHtml(t('OfflineComment')) + '</label>' +
            '<textarea id="dro-comment" rows="3" data-role="comment">' + escapeHtml(state.form.comment) + '</textarea></div>' +
            renderPhotoField() +
            renderFormActions('#/risk/' + risk.key) +
            '</form>';
    }

    async function renderTaskForm(risk, route) {
        if (route.name === 'taskEdit') {
            const task = (await tasksOf(risk)).find(candidate => candidate.key === route.taskKey);
            if (!task) {
                return renderEmpty('fa-question-circle', t('OfflineNoResult'));
            }
            startForm('task-' + task.key, {
                kind: task.local ? 'localTask' : 'taskEdit',
                uid: task.local ? task.entry.uid : '',
                taskId: task.id,
                taskRef: task.ref,
                label: task.label,
                dateEnd: task.dateEnd || '',
                budget: task.budget === null || task.budget === undefined ? '' : task.budget,
                progress: parseInt(task.progress, 10) || 0
            });
        } else {
            startForm('task-new-' + risk.key, { kind: 'task' });
        }
        Object.assign(state.form, { riskKey: risk.key, riskId: risk.id, riskUid: risk.uid, riskRef: risk.ref, elementId: risk.elementId, category: risk.category });

        return '<form class="dro-form" data-form="task" novalidate>' +
            renderRiskContext(risk) +
            '<div class="dro-field"><label class="dro-field__label" for="dro-task-label">' + escapeHtml(t('OfflineTaskLabel')) + ' <b class="dro-required">*</b></label>' +
            '<input id="dro-task-label" class="dro-input" type="text" maxlength="255" data-role="task-label" value="' + escapeHtml(state.form.label) + '"></div>' +
            '<div class="dro-field-row">' +
            '<div class="dro-field"><label class="dro-field__label" for="dro-task-end">' + escapeHtml(t('OfflineTaskDeadline')) + '</label>' +
            '<input id="dro-task-end" class="dro-input" type="date" data-role="task-date-end" value="' + escapeHtml(state.form.dateEnd) + '"></div>' +
            '<div class="dro-field"><label class="dro-field__label" for="dro-task-budget">' + escapeHtml(t('OfflineTaskBudget')) + '</label>' +
            '<input id="dro-task-budget" class="dro-input" type="number" min="0" step="1" inputmode="decimal" data-role="task-budget" value="' + escapeHtml(state.form.budget) + '"></div>' +
            '</div>' +
            '<div class="dro-field"><span class="dro-field__label">' + escapeHtml(t('OfflineTaskProgress')) + '</span>' +
            '<div class="dro-progress-picks">' + PROGRESS_PICKS.map(value => '<button type="button" class="dro-pick' + (state.form.progress === value ? ' is-selected' : '') + '" data-action="pick-progress" data-progress="' + value + '">' + value + ' %</button>').join('') + '</div></div>' +
            renderFormActions('#/risk/' + risk.key) +
            '</form>';
    }

    async function renderOutbox() {
        if (!state.outbox.length) {
            return renderEmpty('fa-check-circle', t('OfflineOutboxEmpty'));
        }

        const elements = new Map((await db.getAll('elements')).map(element => [element.id, element]));
        const kinds    = { risk: 'OfflineKindRisk', evaluation: 'OfflineKindEvaluation', riskEdit: 'OfflineKindRiskEdit', task: 'OfflineKindTask', taskEdit: 'OfflineKindTaskEdit' };

        let html = '<ul class="dro-outbox">';
        state.outbox.forEach(item => {
            const element  = elements.get(item.elementId);
            const isTask   = item.kind === 'task' || item.kind === 'taskEdit';
            const lead     = isTask
                ? '<span class="dro-kind-icon"><i class="fas fa-tasks"></i></span>'
                : (item.kind === 'riskEdit' ? '<span class="dro-kind-icon"><i class="fas fa-pen"></i></span>' : cotationChip(item.cotation));
            const subject  = isTask ? item.label : (element ? element.ref + ' - ' + element.label : '');
            const context  = item.riskRef ? item.riskRef + (isTask && element ? ' · ' + element.ref : '') : '';
            html += '<li class="dro-card dro-outbox__item' + (item.status === 'error' ? ' is-error' : '') + '" data-flip="out:' + escapeHtml(item.uid) + '" data-pending="0">' +
                '<div class="dro-outbox__main">' + lead +
                '<img class="dro-risk__picto" src="' + escapeHtml(dangerImage(item.category)) + '" alt="">' +
                '<div class="dro-risk__body"><span class="dro-risk__ref">' + escapeHtml(t(kinds[item.kind] || 'OfflineKindRisk')) + (context ? ' · ' + escapeHtml(context) : '') + '</span>' +
                '<span class="dro-risk__desc">' + escapeHtml(subject) + '</span>' +
                '<span class="dro-risk__meta">' + escapeHtml(formatDateTime(item.createdAt)) + (item.photos && item.photos.length ? ' · <i class="fas fa-camera"></i> ' + item.photos.length : '') + '</span>' +
                renderOutboxBadge(item) +
                (item.error ? '<p class="dro-outbox__error">' + escapeHtml(item.error) + '</p>' : '') +
                '</div></div>' +
                '<div class="dro-outbox__actions">' +
                (item.status === 'error' ? '<button type="button" class="dro-btn dro-btn--light" data-action="retry" data-uid="' + escapeHtml(item.uid) + '"><i class="fas fa-redo"></i> ' + escapeHtml(t('OfflineRetry')) + '</button>' : '') +
                '<button type="button" class="dro-btn dro-btn--danger-light" data-action="delete" data-uid="' + escapeHtml(item.uid) + '"><i class="fas fa-trash-alt"></i> ' + escapeHtml(t('OfflineDelete')) + '</button>' +
                '</div></li>';
        });

        return html + '</ul>' + renderSyncButton('dro-btn--block');
    }

    /**
     * A risk or an action created on the phone was sent meanwhile: its route key l-{uid} is gone, follow
     * it to its Dolibarr ID.
     *
     * @param  {Object} route Route
     * @return {Promise<boolean>} True when the route was replaced
     */
    async function followSentKeys(route) {
        const idmap   = (await db.getMeta('idmap')) || {};
        let   hash    = location.hash;
        let   changed = false;
        [route.key, route.taskKey].forEach(key => {
            if (key && isLocalKey(key) && idmap[key.slice(2)] && !state.outbox.some(item => item.uid === key.slice(2))) {
                hash    = hash.replace('/' + key, '/' + idmap[key.slice(2)]);
                changed = true;
            }
        });
        if (changed) {
            // Same screen under its new address: keep the scroll and the cards in place
            state.lastHash = hash;
            location.replace(hash);
        }

        return changed;
    }

    async function render() {
        state.objectUrls.forEach(url => URL.revokeObjectURL(url));
        state.objectUrls = [];
        await loadState();

        const route = parseRoute();
        if (FORM_ROUTES.indexOf(route.name) === -1) {
            state.form = null;
        }
        if (route.key && await followSentKeys(route)) {
            return;
        }

        let title   = (state.options && state.options.entityName) || t('OfflineAppTitle');
        let backUrl = '';
        let body;
        if (state.blocked) {
            body = renderEmpty('fa-user-lock', state.blocked) + '<a class="dro-btn dro-btn--primary dro-btn--block" href="' + escapeHtml(state.config.loginUrl) + '">' + escapeHtml(t('OfflineReconnect')) + '</a>';
        } else if (route.name === 'element') {
            const element = await db.get('elements', route.id);
            title   = element ? element.ref : title;
            backUrl = '#/';
            body    = await renderElement(route);
        } else if (route.name === 'add') {
            title   = t('OfflineAddRisk');
            backUrl = '#/element/' + route.id;
            body    = await renderAdd(route);
        } else if (route.key) {
            const risk = await findRisk(route.key);
            if (!risk) {
                backUrl = '#/';
                body    = renderEmpty('fa-question-circle', t('OfflineNoResult'));
            } else if (route.name === 'risk') {
                title   = risk.ref || t('OfflineKindRisk');
                backUrl = '#/element/' + risk.elementId;
                body    = await renderRisk(risk);
            } else {
                backUrl = '#/risk/' + risk.key;
                if (route.name === 'riskEdit') {
                    title = t('OfflineEditRisk');
                    body  = await renderRiskEdit(risk);
                } else if (route.name === 'evaluate') {
                    title = t('OfflineNewEvaluation');
                    body  = renderEvaluate(risk);
                } else {
                    title = t(route.name === 'taskAdd' ? 'OfflineAddTask' : 'OfflineEditTask');
                    body  = await renderTaskForm(risk, route);
                }
            }
        } else if (route.name === 'outbox') {
            title = t('OfflineOutbox');
            body  = await renderOutbox();
        } else {
            body = await renderHome();
        }

        const sameScreen = location.hash === state.lastHash;
        const before     = sameScreen ? captureLayout() : null;

        root().innerHTML = renderHeader(title, backUrl) + '<main class="dro-main">' + body + '</main>' + renderNav(route);
        state.lastHash   = location.hash;
        afterRender(route, before);
    }

    /*
     * Motion: the screen is drawn again as a whole, these keep the eye on what changed
     */

    /**
     * Where the cards of the screen are, before it is drawn again.
     *
     * @return {Object} { tops, bars, pending }
     */
    function captureLayout() {
        const layout = { tops: new Map(), bars: new Map(), pending: new Set() };
        document.querySelectorAll('[data-flip]').forEach(node => {
            layout.tops.set(node.dataset.flip, node.getBoundingClientRect().top);
            if (node.dataset.pending === '1') {
                layout.pending.add(node.dataset.flip);
            }
            const fill = node.querySelector('.dro-bar__fill');
            if (fill) {
                layout.bars.set(node.dataset.flip, parseFloat(fill.dataset.progress) || 0);
            }
        });

        return layout;
    }

    /**
     * Progress bars grow from their previous value (from 0 on a new screen).
     *
     * @param {Map} previous data-flip key => previous progress
     */
    function animateBars(previous) {
        const fills = Array.from(document.querySelectorAll('.dro-bar__fill'));
        fills.forEach(fill => {
            const holder     = fill.closest('[data-flip]');
            const start      = holder && previous.has(holder.dataset.flip) ? previous.get(holder.dataset.flip) : 0;
            fill.style.transition = 'none';
            fill.style.width      = start + '%';
        });
        // Commit the starting widths before moving to the final ones
        void document.body.offsetWidth;
        requestAnimationFrame(() => fills.forEach(fill => {
            fill.style.transition = '';
            fill.style.width      = fill.dataset.progress + '%';
        }));
    }

    /**
     * A card whose entries just reached Dolibarr says so for a moment.
     *
     * @param {Element} node Card
     */
    function markSent(node) {
        const host  = node.querySelector('.dro-task__body, .dro-risk__body') || node;
        const badge = document.createElement('span');
        badge.className = 'dro-badge dro-badge--sent';
        badge.innerHTML = '<i class="fas fa-check-circle"></i> ' + escapeHtml(t('OfflineSentBadge'));
        host.appendChild(badge);
        node.classList.add('is-just-sent');
        setTimeout(() => {
            badge.remove();
            node.classList.remove('is-just-sent');
        }, reducedMotion() ? 2500 : 3200);
    }

    /**
     * After drawing: new screen = enter and go to the top; same screen = keep the scroll, slide the
     * cards that moved (FLIP), show the new ones and the ones just sent.
     *
     * @param {Object}      route  Route
     * @param {Object|null} before Layout before drawing, null on a new screen
     */
    function afterRender(route, before) {
        const main   = document.querySelector('.dro-main');
        const motion = !reducedMotion();

        if (!before) {
            if (route.name !== 'home') {
                window.scrollTo(0, 0);
            }
            if (motion && main) {
                main.classList.add('is-entering');
            }
        } else {
            document.querySelectorAll('[data-flip]').forEach(node => {
                const key = node.dataset.flip;
                if (!before.tops.has(key)) {
                    node.classList.add('is-appearing');
                    return;
                }
                const shift = before.tops.get(key) - node.getBoundingClientRect().top;
                if (motion && Math.abs(shift) > 1 && node.animate) {
                    node.animate([{ transform: 'translateY(' + shift + 'px)' }, { transform: 'translateY(0)' }], { duration: 420, easing: 'cubic-bezier(.2, .8, .2, 1)' });
                }
                if (node.dataset.pending === '0' && before.pending.has(key)) {
                    markSent(node);
                } else if (node.dataset.pending === '1' && !before.pending.has(key)) {
                    node.classList.add('is-now-pending');
                }
            });
        }

        animateBars(before ? before.bars : new Map());

        if (state.highlight) {
            const target = Array.from(document.querySelectorAll('[data-flip]')).find(node => node.dataset.flip === state.highlight);
            state.highlight = '';
            if (target) {
                target.classList.add('is-highlighted');
                target.scrollIntoView({ block: 'center', behavior: motion ? 'smooth' : 'auto' });
            }
        }
    }

    /*
     * Saving
     */

    async function compressPhoto(file) {
        try {
            const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
            const ratio  = Math.min(1, PHOTO_MAX / Math.max(bitmap.width, bitmap.height));
            const canvas = document.createElement('canvas');
            canvas.width  = Math.round(bitmap.width * ratio);
            canvas.height = Math.round(bitmap.height * ratio);
            canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
            bitmap.close();

            return await new Promise(resolve => canvas.toBlob(blob => resolve(blob || file), 'image/jpeg', 0.82));
        } catch (error) {
            return file;
        }
    }

    async function addPhotos(input) {
        const files = Array.from(input.files || []);
        input.value = '';
        for (const file of files) {
            state.form.photos.push(await compressPhoto(file));
        }
        document.querySelector('[data-role="photos"]').innerHTML = renderPhotos();
    }

    function formError(message) {
        const box = document.querySelector('[data-role="form-error"]');
        box.textContent = message;
        box.hidden      = false;
        box.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    /**
     * Queue a change of something of Dolibarr, or replace the change of it already waiting.
     *
     * @param  {string} kind   riskEdit or taskEdit
     * @param  {string} field  riskId or taskId
     * @param  {Object} values Entry
     * @return {Promise<void>}
     */
    async function queueOrMerge(kind, field, values) {
        const waiting = pendingOf(kind, field, values[field]).filter(item => item.status === 'pending').pop();
        if (waiting) {
            await sync.update(Object.assign(waiting, values));
        } else {
            await sync.queue(Object.assign({ kind: kind }, values));
        }
    }

    /**
     * Change an entry created on the phone. When it was sent meanwhile, the change becomes a change of
     * the Dolibarr object it became.
     *
     * @param  {string}   uid      Entry
     * @param  {Object}   values   New values
     * @param  {Function} fallback Receives the Dolibarr ID when the entry is gone
     * @return {Promise<void>}
     */
    async function updateLocal(uid, values, fallback) {
        const entry = await db.get('outbox', uid);
        if (entry) {
            await sync.update(Object.assign(entry, values));
            return;
        }
        const idmap = (await db.getMeta('idmap')) || {};
        if (idmap[uid]) {
            await fallback(idmap[uid]);
        }
    }

    async function submitForm(form) {
        const entry = state.form;
        const kind  = entry.kind;

        if ((kind === 'risk' || kind === 'localRisk' || kind === 'riskEdit') && entry.category === null) {
            return formError(t('OfflineMissingDanger'));
        }
        if ((kind === 'risk' || kind === 'localRisk' || kind === 'evaluation') && entry.cotation === null) {
            return formError(t('OfflineMissingCotation'));
        }
        if ((kind === 'risk' || kind === 'localRisk' || kind === 'riskEdit') && !entry.description.trim()) {
            return formError(t('OfflineMissingDescription'));
        }
        if ((kind === 'task' || kind === 'localTask' || kind === 'taskEdit') && !entry.label.trim()) {
            return formError(t('OfflineMissingTaskLabel'));
        }

        const submit = form.querySelector('[type="submit"]');
        submit.disabled  = true;
        submit.innerHTML = '<i class="fas fa-circle-notch fa-spin"></i> ' + escapeHtml(t('OfflineSaving'));
        // A sending in progress could take the entry being changed: let it end first
        if (sync.isRunning()) {
            await sync.run().catch(() => null);
            await loadState();
        }

        const description = entry.description.trim();
        const task        = { label: entry.label.trim(), dateEnd: entry.dateEnd, budget: entry.budget === '' ? '' : Number(entry.budget), progress: entry.progress };
        let   target      = '#/risk/' + entry.riskKey;

        // The card of what was saved is shown and lit once back on the list
        let highlight = '';
        if (kind === 'risk') {
            const item = await sync.queue({ kind: 'risk', elementId: entry.elementId, category: entry.category, cotation: entry.cotation, description: description, photos: entry.photos });
            target    = '#/element/' + entry.elementId;
            highlight = 'risk:l-' + item.uid;
        } else if (kind === 'localRisk') {
            await updateLocal(entry.uid, { category: entry.category, cotation: entry.cotation, description: description, photos: entry.photos }, riskId =>
                queueOrMerge('riskEdit', 'riskId', { riskId: riskId, elementId: entry.elementId, category: entry.category, description: description }));
            target    = '#/risk/l-' + entry.uid;
            highlight = 'risk:l-' + entry.uid;
        } else if (kind === 'riskEdit') {
            await queueOrMerge('riskEdit', 'riskId', { riskId: entry.riskId, riskRef: entry.riskRef, elementId: entry.elementId, category: entry.category, description: description });
            target    = '#/risk/' + entry.riskId;
            highlight = flipKey('risk', { local: false, id: entry.riskId });
        } else if (kind === 'evaluation') {
            await sync.queue({ kind: 'evaluation', riskId: entry.riskId, riskRef: entry.riskRef, elementId: entry.elementId, category: entry.category, cotation: entry.cotation, comment: entry.comment.trim(), photos: entry.photos });
            target    = '#/risk/' + entry.riskId;
            highlight = flipKey('risk', { local: false, id: entry.riskId });
        } else if (kind === 'task') {
            const item = await sync.queue(Object.assign({ kind: 'task', riskId: entry.riskId || 0, riskUid: entry.riskUid || '', riskRef: entry.riskRef, elementId: entry.elementId, category: entry.category }, task));
            highlight = 'task:l-' + item.uid;
        } else if (kind === 'localTask') {
            await updateLocal(entry.uid, task, taskId =>
                queueOrMerge('taskEdit', 'taskId', Object.assign({ taskId: taskId, riskId: entry.riskId, riskRef: entry.riskRef, elementId: entry.elementId, category: entry.category }, task)));
            highlight = 'task:l-' + entry.uid;
        } else if (kind === 'taskEdit') {
            await queueOrMerge('taskEdit', 'taskId', Object.assign({ taskId: entry.taskId, taskRef: entry.taskRef, riskId: entry.riskId, riskRef: entry.riskRef, elementId: entry.elementId, category: entry.category }, task));
            highlight = flipKey('task', { local: false, id: entry.taskId });
        }

        state.highlight = highlight;
        state.form      = null;
        showToast(t('OfflineSavedLocally'), 'success');
        location.hash = target;
        syncNow(false);
    }

    /**
     * Tick or untick an action from the risk screen: the card answers at once (check, strike, bar),
     * then the change is saved and the list redrawn, the done actions sliding to the bottom.
     *
     * @param  {Element} button Check button of the card
     * @return {Promise<void>}
     */
    async function onTaskCheck(button) {
        const card = button.closest('.dro-task');
        if (!card || card.classList.contains('is-busy')) {
            return;
        }
        card.classList.add('is-busy');

        const done     = !card.classList.contains('is-done');
        const progress = await toggleTaskDone(button.dataset.risk, button.dataset.task);
        if (progress === null) {
            card.classList.remove('is-busy');
            return;
        }

        card.classList.toggle('is-done', done);
        card.classList.add(done ? 'is-completing' : 'is-reopening');
        button.setAttribute('aria-pressed', done ? 'true' : 'false');
        const fill = card.querySelector('.dro-bar__fill');
        if (fill) {
            fill.dataset.progress = progress;
            fill.style.width      = progress + '%';
        }
        const value = card.querySelector('.dro-bar__value');
        if (value) {
            value.textContent = progress + ' %';
        }
        if (done && navigator.vibrate) {
            navigator.vibrate(12);
        }

        await wait(650);
        await render();
        syncNow(false);
    }

    /**
     * Save the tick or untick of an action: done is 100 %, undone gives back the progress it had.
     *
     * @param  {string} riskKey Risk
     * @param  {string} taskKey Action
     * @return {Promise<number|null>} New progress, null when the action is not found
     */
    async function toggleTaskDone(riskKey, taskKey) {
        const risk = await findRisk(riskKey);
        const task = risk ? (await tasksOf(risk)).find(candidate => candidate.key === taskKey) : null;
        if (!task) {
            return null;
        }
        const done     = task.progress >= 100;
        const previous = task.entry && task.entry.progressBefore !== undefined ? task.entry.progressBefore : 0;
        const values   = {
            label: task.label,
            dateEnd: task.dateEnd || '',
            budget: task.budget === null || task.budget === undefined ? '' : task.budget,
            progress: done ? previous : 100,
            progressBefore: done ? 0 : (parseInt(task.progress, 10) || 0)
        };

        if (task.local) {
            await sync.update(Object.assign(task.entry, values));
        } else {
            await queueOrMerge('taskEdit', 'taskId', Object.assign({ taskId: task.id, taskRef: task.ref, riskId: risk.id, riskRef: risk.ref, elementId: risk.elementId, category: risk.category }, values));
        }

        return values.progress;
    }

    /*
     * Events
     */

    async function onClick(event) {
        const target = event.target.closest('[data-action]');
        if (!target) {
            if (event.target.closest('.dro-nav__item.is-disabled')) {
                event.preventDefault();
            }
            return;
        }
        const action = target.dataset.action;
        if (action.indexOf('pick-') === 0) {
            hideFormError();
        }

        if (action === 'sync') {
            syncNow(true);
        } else if (action === 'pick-danger') {
            state.form.category = parseInt(target.dataset.position, 10);
            document.querySelectorAll('.dro-danger').forEach(button => button.classList.toggle('is-selected', button === target));
            document.querySelector('[data-role="selected-danger"]').textContent = target.title;
        } else if (action === 'pick-cotation') {
            state.form.cotation = parseInt(target.dataset.cotation, 10);
            document.querySelectorAll('.dro-cotation--pick').forEach(button => button.classList.toggle('is-selected', button === target));
        } else if (action === 'pick-progress') {
            state.form.progress = parseInt(target.dataset.progress, 10);
            document.querySelectorAll('.dro-pick').forEach(button => button.classList.toggle('is-selected', button === target));
        } else if (action === 'remove-photo') {
            state.form.photos.splice(parseInt(target.dataset.index, 10), 1);
            document.querySelector('[data-role="photos"]').innerHTML = renderPhotos();
        } else if (action === 'task-done') {
            await onTaskCheck(target);
        } else if (action === 'retry') {
            await sync.retry(target.dataset.uid);
            await render();
            syncNow(true);
        } else if (action === 'delete') {
            if (window.confirm(t('OfflineDeleteConfirm'))) {
                const card = target.closest('.dro-outbox__item');
                if (card && card.animate && !reducedMotion()) {
                    await card.animate([{ opacity: 1, transform: 'none' }, { opacity: 0, transform: 'translateX(48px)' }], { duration: 220, easing: 'ease-in', fill: 'forwards' }).finished;
                }
                await sync.remove(target.dataset.uid);
                await render();
            }
        }
    }

    /**
     * The error of the last saving goes as soon as the form is changed.
     */
    function hideFormError() {
        const box = document.querySelector('[data-role="form-error"]');
        if (box) {
            box.hidden = true;
        }
    }

    function onInput(event) {
        const role = event.target.dataset.role;
        if (event.target.closest('[data-form]') && role !== 'danger-search') {
            hideFormError();
        }
        if (role === 'element-search' || role === 'danger-search') {
            const query    = normalize(event.target.value.trim());
            const selector = role === 'element-search' ? '.dro-tree__item' : '.dro-danger';
            document.querySelectorAll(selector).forEach(node => {
                node.hidden = query !== '' && node.dataset.search.indexOf(query) === -1;
            });
        } else if (role === 'description' || role === 'comment') {
            state.form[role] = event.target.value;
        } else if (role === 'task-label') {
            state.form.label = event.target.value;
        } else if (role === 'task-date-end') {
            state.form.dateEnd = event.target.value;
        } else if (role === 'task-budget') {
            state.form.budget = event.target.value;
        }
    }

    function onChange(event) {
        if (event.target.dataset.role === 'photo-input') {
            addPhotos(event.target);
        } else {
            onInput(event);
        }
    }

    function onSubmit(event) {
        const form = event.target.closest('[data-form]');
        if (form) {
            event.preventDefault();
            submitForm(form);
        }
    }

    function onConnectivity() {
        state.online = navigator.onLine;
        refreshChrome();
        if (state.online) {
            cacheAssets();
            syncNow(false);
        }
    }

    async function boot() {
        state.config = JSON.parse(document.getElementById('digirisk-offline-config').textContent);

        const container = root();
        container.addEventListener('click', onClick);
        container.addEventListener('input', onInput);
        container.addEventListener('change', onChange);
        container.addEventListener('submit', onSubmit);
        window.addEventListener('hashchange', render);
        window.addEventListener('online', onConnectivity);
        window.addEventListener('offline', onConnectivity);

        registerServiceWorker();
        cacheAssets();
        api.setup(state.config, null);
        await ensureAccess();
        await render();
        syncNow(false);
    }

    document.addEventListener('DOMContentLoaded', () => {
        boot().catch(error => {
            console.error(error);
            root().innerHTML = '<div class="dro-empty"><i class="fas fa-exclamation-triangle"></i><p>' + escapeHtml(error.message) + '</p></div>';
        });
    });

    return { state: state, syncNow: syncNow, render: render };
})();
