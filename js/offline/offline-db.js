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
 * \file    js/offline/offline-db.js
 * \ingroup digiriskdolibarr
 * \brief   Storage of the offline application on the device (IndexedDB, no library).
 *
 * Stores:
 * - meta:     key/value (access to the API, settings of the risks, date of the last download);
 * - elements: groupments and work units, in the order of the tree;
 * - risks:    risks of these elements with their current rating;
 * - tasks:    action plan, the tasks linked to these risks;
 * - outbox:   entries made on the device and not yet in Dolibarr, photos included.
 */

'use strict';

window.digiriskOffline = window.digiriskOffline || {};

window.digiriskOffline.db = (function () {
    const DB_NAME    = 'digirisk-offline';
    const DB_VERSION = 2;

    let openPromise = null;

    /**
     * Turn an IndexedDB request into a promise.
     *
     * @param  {IDBRequest} request Request
     * @return {Promise<*>}
     */
    function promisify(request) {
        return new Promise((resolve, reject) => {
            request.onsuccess = () => resolve(request.result);
            request.onerror   = () => reject(request.error);
        });
    }

    /**
     * Open (and create on the first use) the database.
     *
     * @return {Promise<IDBDatabase>}
     */
    function open() {
        if (!openPromise) {
            openPromise = new Promise((resolve, reject) => {
                const request = indexedDB.open(DB_NAME, DB_VERSION);
                request.onupgradeneeded = event => {
                    const database = request.result;
                    if (event.oldVersion < 1) {
                        database.createObjectStore('meta', { keyPath: 'key' });
                        database.createObjectStore('elements', { keyPath: 'id' });
                        database.createObjectStore('risks', { keyPath: 'id' }).createIndex('fk_element', 'fk_element');
                        database.createObjectStore('outbox', { keyPath: 'uid' }).createIndex('createdAt', 'createdAt');
                    }
                    if (event.oldVersion < 2) {
                        database.createObjectStore('tasks', { keyPath: 'id' }).createIndex('fk_risk', 'fk_risk');
                    }
                };
                request.onsuccess = () => resolve(request.result);
                request.onerror   = () => reject(request.error);
            });
        }

        return openPromise;
    }

    /**
     * Run a function in a transaction and wait for the transaction to be written.
     *
     * @param  {string|string[]} storeNames Stores
     * @param  {string}          mode       readonly or readwrite
     * @param  {Function}        work       Receives the transaction, may return a value or a promise
     * @return {Promise<*>}                 Value returned by work
     */
    async function transaction(storeNames, mode, work) {
        const database = await open();

        return new Promise((resolve, reject) => {
            const tx = database.transaction(storeNames, mode);
            let result;
            tx.oncomplete = () => resolve(result);
            tx.onerror    = () => reject(tx.error);
            tx.onabort    = () => reject(tx.error);
            Promise.resolve(work(tx)).then(value => {
                result = value;
            }, reject);
        });
    }

    return {
        get: (store, key) => transaction(store, 'readonly', tx => promisify(tx.objectStore(store).get(key))),
        getAll: (store) => transaction(store, 'readonly', tx => promisify(tx.objectStore(store).getAll())),
        put: (store, value) => transaction(store, 'readwrite', tx => promisify(tx.objectStore(store).put(value))),
        delete: (store, key) => transaction(store, 'readwrite', tx => promisify(tx.objectStore(store).delete(key))),

        /**
         * Replace the whole content of a store in one transaction: a download cut in the middle
         * leaves the previous data untouched.
         *
         * @param  {string} store  Store
         * @param  {Array}  values New content
         * @return {Promise<void>}
         */
        replaceAll(store, values) {
            return transaction(store, 'readwrite', tx => {
                const objectStore = tx.objectStore(store);
                objectStore.clear();
                values.forEach(value => objectStore.put(value));
            });
        },

        /**
         * Risks of one element.
         *
         * @param  {number} elementId Element ID
         * @return {Promise<Array>}
         */
        risksOfElement(elementId) {
            return transaction('risks', 'readonly', tx => promisify(tx.objectStore('risks').index('fk_element').getAll(elementId)));
        },

        /**
         * Tasks of the action plan of one risk.
         *
         * @param  {number} riskId Risk ID
         * @return {Promise<Array>}
         */
        tasksOfRisk(riskId) {
            return transaction('tasks', 'readonly', tx => promisify(tx.objectStore('tasks').index('fk_risk').getAll(riskId)));
        },

        async getMeta(key) {
            const row = await this.get('meta', key);
            return row ? row.value : null;
        },

        setMeta(key, value) {
            return this.put('meta', { key: key, value: value });
        },

        /**
         * Forget everything but the outbox (another user, another entity).
         *
         * @return {Promise<void>}
         */
        clearData() {
            const stores = ['meta', 'elements', 'risks', 'tasks'];
            return transaction(stores, 'readwrite', tx => {
                stores.forEach(store => tx.objectStore(store).clear());
            });
        }
    };
})();
