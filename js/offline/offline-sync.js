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
 * \file    js/offline/offline-sync.js
 * \ingroup digiriskdolibarr
 * \brief   Synchronisation of the offline application: the outbox is sent first, oldest first, then
 *          the elements, risks and action plans of Dolibarr are downloaded again.
 *
 * Kinds of entries:
 * - risk:       new risk (POST risks), with its first rating and its photos;
 * - evaluation: new rating of a risk (POST riskassessments);
 * - riskEdit:   new category or description of a risk (PUT risks/{id});
 * - task:       new action of the action plan of a risk (POST risktasks);
 * - taskEdit:   label, deadline, budget or progress of an action (PUT risktasks/{id}).
 *
 * Creations carry their own identifier, sent as ref_ext: when the network drops after Dolibarr created
 * the object but before the phone got the answer, sending it again returns the same object. An action
 * added to a risk created on the phone points at that risk by its identifier (riskUid): the risk is
 * sent first (oldest first), and the identifier Dolibarr gives it is kept in meta.idmap.
 */

'use strict';

window.digiriskOffline = window.digiriskOffline || {};

window.digiriskOffline.sync = (function () {
    const db  = window.digiriskOffline.db;
    const api = window.digiriskOffline.api;

    let running = null;

    /**
     * Identifier of an entry made on the device.
     *
     * @return {string}
     */
    function newUid() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }

        return Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
    }

    /**
     * Read a photo as a data URL, the format the REST API takes.
     *
     * @param  {Blob} blob Photo
     * @return {Promise<string>}
     */
    function blobToDataUrl(blob) {
        return new Promise((resolve, reject) => {
            const reader   = new FileReader();
            reader.onload  = () => resolve(reader.result);
            reader.onerror = () => reject(reader.error);
            reader.readAsDataURL(blob);
        });
    }

    /**
     * Photos of an entry, ready for the API.
     *
     * @param  {Object} item Outbox entry
     * @return {Promise<Array>}
     */
    async function photosPayload(item) {
        const photos = [];
        for (let index = 0; index < (item.photos || []).length; index++) {
            photos.push({
                photo_base64: await blobToDataUrl(item.photos[index]),
                filename: 'terrain_' + item.uid.slice(0, 8) + '_' + (index + 1) + '.jpg'
            });
        }

        return photos;
    }

    /**
     * End of a day (YYYY-MM-DD) at the time of the device, as the risk list ends a deadline at the
     * time of the user.
     *
     * @param  {string} day Day, empty for none
     * @return {number|string} Timestamp, '' for none
     */
    function endOfDay(day) {
        const parts = String(day || '').split('-');
        if (parts.length !== 3) {
            return '';
        }

        return Math.floor(new Date(parts[0], parts[1] - 1, parts[2], 23, 59, 59).getTime() / 1000);
    }

    /**
     * Dolibarr ID of the risk an entry is about, null while that risk waits in the outbox.
     *
     * @param  {Object} item  Outbox entry
     * @param  {Object} idmap Identifiers of the device => Dolibarr IDs
     * @return {number|null}
     */
    function riskIdOf(item, idmap) {
        if (item.riskId) {
            return item.riskId;
        }

        return item.riskUid && idmap[item.riskUid] ? idmap[item.riskUid] : null;
    }

    /**
     * Keep the Dolibarr ID a risk or an action created on the phone got. idkinds tells a risk from an
     * action, their IDs come from two tables: the screens follow an entry to its new ID with it.
     *
     * @param  {Object} idmap Identifiers of the device => Dolibarr IDs
     * @param  {string} uid   Identifier of the entry
     * @param  {number} id    Dolibarr ID
     * @param  {string} kind  risk or task
     * @return {Promise<void>}
     */
    async function rememberId(idmap, uid, id, kind) {
        const kinds = (await db.getMeta('idkinds')) || {};
        idmap[uid]  = id;
        kinds[uid]  = kind;
        await db.setMeta('idmap', idmap);
        await db.setMeta('idkinds', kinds);
    }

    /**
     * Send one outbox entry.
     *
     * @param  {Object} item  Outbox entry
     * @param  {Object} idmap Identifiers of the device => Dolibarr IDs, completed with the risks created
     * @return {Promise<void>}
     */
    async function send(item, idmap) {
        const refExt = 'offline:' + item.uid;

        if (item.kind === 'risk') {
            const created = await api.request('POST', 'digiriskdolibarr/risks', {
                fk_element: item.elementId,
                category: item.category,
                description: item.description,
                method: 'standard',
                cotation: item.cotation,
                date_riskassessment: Math.floor(item.createdAt / 1000),
                photos_base64: await photosPayload(item),
                ref_ext: refExt
            }, 120000);
            await rememberId(idmap, item.uid, created.risk_id, 'risk');
        } else if (item.kind === 'evaluation') {
            await api.request('POST', 'digiriskdolibarr/riskassessments', {
                fk_risk: riskIdOf(item, idmap),
                method: 'standard',
                cotation: item.cotation,
                comment: item.comment || '',
                date_riskassessment: Math.floor(item.createdAt / 1000),
                photos_base64: await photosPayload(item),
                ref_ext: refExt
            }, 120000);
        } else if (item.kind === 'riskEdit') {
            await api.request('PUT', 'digiriskdolibarr/risks/' + item.riskId, {
                category: item.category,
                description: item.description
            });
        } else if (item.kind === 'task') {
            const created = await api.request('POST', 'digiriskdolibarr/risktasks', {
                fk_risk: riskIdOf(item, idmap),
                label: item.label,
                date_start: Math.floor(item.createdAt / 1000),
                date_end: endOfDay(item.dateEnd),
                budget_amount: item.budget === '' || item.budget === null || item.budget === undefined ? null : item.budget,
                progress: item.progress || 0,
                ref_ext: refExt
            });
            await rememberId(idmap, item.uid, created.id, 'task');
        } else if (item.kind === 'taskEdit') {
            await api.request('PUT', 'digiriskdolibarr/risktasks/' + item.taskId, {
                label: item.label,
                date_end: endOfDay(item.dateEnd),
                budget_amount: item.budget === '' || item.budget === null || item.budget === undefined ? null : item.budget,
                progress: item.progress || 0
            });
        }
    }

    /**
     * Send the outbox, oldest first. Stops at the first failure that is not the entry's own fault
     * (network, server, access): the following entries would fail the same way. An entry about a risk
     * still waiting in the outbox (refused by Dolibarr, for instance) waits with it.
     *
     * @return {Promise<Object>} { sent, failed }
     */
    async function upload() {
        const items = (await db.getAll('outbox'))
            .filter(item => item.status !== 'error')
            .sort((a, b) => a.createdAt - b.createdAt);
        const idmap = (await db.getMeta('idmap')) || {};

        const result = { sent: 0, failed: 0 };
        for (const item of items) {
            if ((item.kind === 'task' || item.kind === 'evaluation') && !riskIdOf(item, idmap)) {
                continue;
            }
            try {
                await send(item, idmap);
                await db.delete('outbox', item.uid);
                result.sent++;
            } catch (error) {
                if (error.kind === 'client') {
                    item.status = 'error';
                    item.error  = error.message;
                    await db.put('outbox', item);
                    result.failed++;
                    continue;
                }
                throw error;
            }
        }

        return result;
    }

    /**
     * Download the elements, the risks with their current rating, and the action plans.
     *
     * @return {Promise<void>}
     */
    async function download() {
        const options = await api.request('GET', 'digiriskdolibarr/risks/creation-options');
        const tree    = await api.request('GET', 'digiriskdolibarr/digiriskelements/tree');
        // Risks of the DU only: the environmental and psychosocial risks have screens of their own
        const risks   = await api.listAll('digiriskdolibarr/risks', { sortfield: 't.rowid', sortorder: 'ASC', sqlfilters: "(t.status:=:1) AND (t.type:=:'risk')" });
        const ratings = await api.listAll('digiriskdolibarr/riskassessments', { sortfield: 't.rowid', sortorder: 'ASC', sqlfilters: '(t.status:=:1)' });
        const tasks   = await api.listAll('digiriskdolibarr/risktasks');

        const elements = (Array.isArray(tree) ? tree : []).map((element, index) => ({
            id: parseInt(element.id, 10),
            ref: element.ref,
            label: element.label,
            element_type: element.element_type,
            fk_parent: parseInt(element.fk_parent, 10) || 0,
            depth: parseInt(element.depth, 10) || 0,
            order: index
        }));
        const elementIds = new Set(elements.map(element => element.id));

        // Current rating of each risk: the most recent active assessment
        const ratingOfRisk = new Map();
        ratings.forEach(rating => {
            const riskId  = parseInt(rating.fk_risk, 10);
            const current = ratingOfRisk.get(riskId);
            if (!current || parseInt(rating.id, 10) > parseInt(current.id, 10)) {
                ratingOfRisk.set(riskId, rating);
            }
        });

        const riskRows = risks
            .filter(risk => elementIds.has(parseInt(risk.fk_element, 10)))
            .map(risk => {
                const rating = ratingOfRisk.get(parseInt(risk.id, 10)) || {};
                return {
                    id: parseInt(risk.id, 10),
                    ref: risk.ref,
                    fk_element: parseInt(risk.fk_element, 10),
                    category: parseInt(risk.category, 10),
                    description: risk.description || '',
                    cotation: rating.cotation !== undefined && rating.cotation !== null ? parseInt(rating.cotation, 10) : null,
                    date_eval: parseInt(rating.date_riskassessment, 10) || 0
                };
            });
        const riskIds = new Set(riskRows.map(risk => risk.id));

        await db.replaceAll('elements', elements);
        await db.replaceAll('risks', riskRows);
        await db.replaceAll('tasks', tasks.filter(task => riskIds.has(task.fk_risk)));
        await db.setMeta('options', {
            entityName: options.entity_name || '',
            entityLogo: options.entity_logo || '',
            categories: options.categories || [],
            cotations: options.cotations || [0, 48, 51, 100],
            scales: Object.values(options.cotation_scales || {})
        });
        await db.setMeta('lastSync', Date.now());
    }

    return {
        newUid: newUid,

        /**
         * Keep an entry on the device until it is sent.
         *
         * @param  {Object} entry kind and the fields of that kind (see the file comment)
         * @return {Promise<Object>} The saved entry
         */
        async queue(entry) {
            const item = Object.assign({ uid: newUid(), createdAt: Date.now(), status: 'pending', error: '' }, entry);
            await db.put('outbox', item);

            return item;
        },

        /**
         * Change an entry still waiting: a second change of the same risk or action replaces the
         * first one instead of queueing both.
         *
         * @param  {Object} item Outbox entry, changed
         * @return {Promise<void>}
         */
        async update(item) {
            item.status = 'pending';
            item.error  = '';
            await db.put('outbox', item);
        },

        /**
         * Put an entry refused by Dolibarr back in the queue.
         *
         * @param  {string} uid Entry
         * @return {Promise<void>}
         */
        async retry(uid) {
            const item = await db.get('outbox', uid);
            if (item) {
                await this.update(item);
            }
        },

        /**
         * Forget an entry, and the entries made on the risk it creates.
         *
         * @param  {string} uid Entry
         * @return {Promise<void>}
         */
        async remove(uid) {
            const items = await db.getAll('outbox');
            for (const item of items) {
                if (item.uid === uid || item.riskUid === uid) {
                    await db.delete('outbox', item.uid);
                }
            }
        },

        /**
         * Send the outbox then download again. A second call while one runs gets the same promise.
         *
         * @return {Promise<Object>} { sent, failed }
         */
        run() {
            if (!running) {
                running = (async () => {
                    const result = await upload();
                    await download();
                    return result;
                })().finally(() => {
                    running = null;
                });
            }

            return running;
        },

        isRunning: () => running !== null
    };
})();
