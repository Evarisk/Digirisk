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
 * \file    js/offline/offline-api.js
 * \ingroup digiriskdolibarr
 * \brief   Calls of the offline application to the Dolibarr REST API, with the API key of the user
 *          (DOLAPIKEY header) and not the session: the key does not expire during a day of field work.
 */

'use strict';

window.digiriskOffline = window.digiriskOffline || {};

window.digiriskOffline.api = (function () {
    /**
     * Failure of a call, sorted by what the application can do about it:
     * - network: no answer, try again later;
     * - server:  5xx, try again later;
     * - auth:    401, the key is no longer valid, the user must reconnect;
     * - client:  4xx, the data is refused, retrying changes nothing.
     */
    class ApiError extends Error {
        constructor(message, kind, status) {
            super(message);
            this.kind   = kind;
            this.status = status || 0;
        }
    }

    let settings = null;
    let access   = null;

    /**
     * Read the error message of a Dolibarr REST answer.
     *
     * @param  {Response} response Answer
     * @return {Promise<string>}
     */
    async function errorMessage(response) {
        try {
            const body = await response.json();
            if (body && body.error && body.error.message) {
                return body.error.message;
            }
        } catch (error) {
            // Not JSON: keep the status text
        }

        return response.status + ' ' + response.statusText;
    }

    return {
        ApiError: ApiError,

        /**
         * @param {Object} config    Settings of the shell
         * @param {Object} apiAccess { token, entity }
         */
        setup(config, apiAccess) {
            settings = config;
            access   = apiAccess;
        },

        /**
         * Call the REST API.
         *
         * @param  {string} method  HTTP method
         * @param  {string} path    Route after api/index.php/, query string included
         * @param  {Object} body    JSON body
         * @param  {number} timeout Milliseconds
         * @return {Promise<*>}     Decoded answer
         */
        async request(method, path, body, timeout) {
            if (!access || !access.token) {
                throw new ApiError('No API key', 'auth', 401);
            }

            const controller = new AbortController();
            const timer      = setTimeout(() => controller.abort(), timeout || 30000);
            const headers    = { 'Accept': 'application/json', 'DOLAPIKEY': access.token, 'DOLAPIENTITY': String(access.entity) };
            if (body !== undefined) {
                headers['Content-Type'] = 'application/json';
            }

            let response;
            try {
                response = await fetch(settings.apiUrl + '/' + path, {
                    method: method,
                    headers: headers,
                    body: body !== undefined ? JSON.stringify(body) : undefined,
                    credentials: 'omit',
                    cache: 'no-store',
                    signal: controller.signal
                });
            } catch (error) {
                throw new ApiError(error.message, 'network');
            } finally {
                clearTimeout(timer);
            }

            if (response.ok) {
                return response.json();
            }

            const message = await errorMessage(response);
            if (response.status === 401) {
                throw new ApiError(message, 'auth', 401);
            }
            if (response.status >= 500) {
                throw new ApiError(message, 'server', response.status);
            }
            throw new ApiError(message, 'client', response.status);
        },

        /**
         * Read every page of a list route.
         *
         * @param  {string} path   Route
         * @param  {Object} params Other query parameters (sortfield, sqlfilters...)
         * @return {Promise<Array>}
         */
        async listAll(path, params) {
            const limit = 500;
            let rows    = [];
            for (let page = 0; page < 200; page++) {
                let query = path + '?limit=' + limit + '&page=' + page;
                Object.keys(params || {}).forEach(name => {
                    query += '&' + name + '=' + encodeURIComponent(params[name]);
                });

                let chunk;
                try {
                    chunk = await this.request('GET', query);
                } catch (error) {
                    // Some list routes answer 404 past the last row
                    if (error.kind === 'client' && error.status === 404) {
                        break;
                    }
                    throw error;
                }
                if (!Array.isArray(chunk) || !chunk.length) {
                    break;
                }
                rows = rows.concat(chunk);
                if (chunk.length < limit) {
                    break;
                }
            }

            return rows;
        },

        /**
         * Ask the shell, with the session, for the API key of the connected user.
         *
         * @return {Promise<Object>} { token, login, user_id, entity }
         */
        async fetchAccess() {
            const form = new FormData();
            form.append('token', settings.token);

            let response;
            try {
                response = await fetch(settings.shellUrl + '?action=get_api_token', {
                    method: 'POST',
                    body: form,
                    credentials: 'same-origin',
                    cache: 'no-store'
                });
            } catch (error) {
                throw new ApiError(error.message, 'network');
            }

            let answer = null;
            try {
                answer = await response.json();
            } catch (error) {
                // The login page of an expired session is not JSON
                throw new ApiError('Session expired', 'auth', response.status);
            }
            if (!response.ok || !answer || !answer.token) {
                throw new ApiError(answer && answer.error ? answer.error : 'No API key', 'client', response.status);
            }

            return answer;
        }
    };
})();
