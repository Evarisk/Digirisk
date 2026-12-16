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
 * \file    view/offline/offline-sw.js
 * \ingroup digiriskdolibarr
 * \brief   Service worker of the offline field application.
 *
 * It lives next to offline_app.php because a service worker only controls the pages of its own
 * folder. It does two things:
 * - the shell (offline_app.php): network first, the last good copy when there is no network or
 *   when Dolibarr answers its login page instead (session expired);
 * - the files the page put in the assets cache (scripts, styles, fonts, danger pictures): from
 *   that cache, their address changes with each version.
 * The REST API is never cached: the application keeps its data in IndexedDB.
 */

'use strict';

const SHELL_CACHE     = 'digirisk-offline-shell-v1';
const ASSET_CACHE     = 'digirisk-offline-assets';
const SHELL_MARKER    = 'X-Digirisk-Offline';
const NETWORK_TIMEOUT = 4000;

// The page that registers the worker was loaded before it existed: no navigation went through it
// yet, so fetch the shell now, or the first opening without network would find nothing
self.addEventListener('install', event => {
    event.waitUntil((async () => {
        try {
            const url      = new URL('offline_app.php', self.registration.scope).href;
            const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store' });
            if (response.ok && response.headers.get(SHELL_MARKER) === 'shell') {
                await (await caches.open(SHELL_CACHE)).put(url, response);
            }
        } catch (error) {
            // No network or no session: the next navigation keeps the shell
        }
        await self.skipWaiting();
    })());
});

self.addEventListener('activate', event => {
    event.waitUntil((async () => {
        const names = await caches.keys();
        await Promise.all(names
            .filter(name => name.indexOf('digirisk-offline-shell-') === 0 && name !== SHELL_CACHE)
            .map(name => caches.delete(name)));
        await self.clients.claim();
    })());
});

/**
 * Fetch with a deadline: a phone with one bar of network waits forever otherwise.
 *
 * @param  {Request} request Request
 * @param  {number}  delay   Milliseconds
 * @return {Promise<Response>}
 */
function fetchWithTimeout(request, delay) {
    const controller = new AbortController();
    const timer      = setTimeout(() => controller.abort(), delay);

    return fetch(request, { signal: controller.signal }).finally(() => clearTimeout(timer));
}

/**
 * Key of the shell in the cache: its address without the query string.
 *
 * @param  {string} url Address of the page
 * @return {string}
 */
function shellKey(url) {
    const key  = new URL(url);
    key.search = '';
    key.hash   = '';

    return key.href;
}

/**
 * Serve the shell: from the network when it answers with the real shell, from the cache otherwise.
 *
 * @param  {Request} request Navigation request
 * @return {Promise<Response>}
 */
async function serveShell(request) {
    const cache = await caches.open(SHELL_CACHE);
    const key   = shellKey(request.url);

    try {
        const response = await fetchWithTimeout(request, NETWORK_TIMEOUT);
        if (response.ok && response.headers.get(SHELL_MARKER) === 'shell') {
            await cache.put(key, response.clone());
            return response;
        }

        // Login page of an expired session, or an error: the application works with its API key,
        // keep it usable
        const cached = await cache.match(key);
        return cached || response;
    } catch (error) {
        const cached = await cache.match(key);
        if (cached) {
            return cached;
        }

        return new Response('<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><p style="font-family:sans-serif;padding:24px">Digirisk : connexion requise pour la première ouverture.</p>', {
            status: 503,
            headers: { 'Content-Type': 'text/html; charset=utf-8' }
        });
    }
}

self.addEventListener('fetch', event => {
    const request = event.request;
    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);
    if (url.origin !== self.location.origin || url.pathname.indexOf('/api/index.php') !== -1) {
        return;
    }

    if (request.mode === 'navigate') {
        if (/\/offline_app\.php$/.test(url.pathname) && !url.searchParams.has('action')) {
            event.respondWith(serveShell(request));
        }
        return;
    }

    event.respondWith((async () => {
        const cache  = await caches.open(ASSET_CACHE);
        const cached = await cache.match(request);
        return cached || fetch(request);
    })());
});
