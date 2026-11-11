// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * File picker for the US-4 file granularity widget: loads the (group) folder tree
 * from the fileread.php JSON endpoint and renders a nested tree with a checkbox
 * and a per-node permission select into the form.
 *
 * @package    mod_collaborativefolders
 * @copyright  2026 Learnweb, University of Münster
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(['core/ajax', 'core/notification'], function(ajax, notification) {
    /**
     * Initialise the picker inside the given form.
     *
     * @param {object} cfg
     * @param {string} cfg.formid Id of the form element that submits the selection.
     * @param {number} cfg.cmid Course module id (for the JSON endpoint).
     * @param {number} cfg.groupid Group id (0 = course folder).
     * @param {object} cfg.strings Localised strings (select, item, permissions,
     *        permissions_read, permissions_readwrite, loading, error, empty).
     */
    const init = function(cfg) {
        const form = document.getElementById(cfg.formid);
        if (!form) {
            return;
        }
        const container = form.querySelector('.collabfolders-filetree');
        if (!container) {
            return;
        }
        const url = `/mod/collaborativefolders/fileread.php?id=${cfg.cmid}&groupid=${cfg.groupid}&sesskey=${M.cfg.sesskey}`;

        const loading = document.createElement('div');
        loading.className = 'form-help';
        loading.textContent = cfg.strings['loading'];
        container.appendChild(loading);

        fetch(url, {credentials: 'same-origin'})
            .then((response) => response.json())
            .then((data) => {
                loading.remove();
                if (!data.success) {
                    container.textContent = cfg.strings['error'];
                    return;
                }
                if (!data.nodes || data.nodes.length === 0) {
                    container.textContent = cfg.strings['empty'];
                    return;
                }
                renderTree(container, data.nodes, cfg);
            })
            .catch(() => {
                loading.remove();
                container.textContent = cfg.strings['error'];
            });
    };

    /**
     * Render the flat node list as a nested tree with a checkbox and a permission
     * select per row. Sub-folders are represented by their children; every row
     * (file or folder) is individually selectable.
     *
     * @param {HTMLElement} container
     * @param {Array<{name:string, path:string, isdir:boolean}>} nodes
     * @param {object} cfg
     */
    function renderTree(container, nodes, cfg) {
        // Build a nested structure from the flat (path-addressed) list.
        const root = {children: {}, node: null};
        for (const node of nodes) {
            const parts = node.path.split('/');
            let cursor = root;
            for (let i = 0; i < parts.length; i++) {
                const name = parts[i];
                const islast = i === parts.length - 1;
                if (!cursor.children[name]) {
                    cursor.children[name] = {name, children: {}, node: null, isdir: true};
                }
                if (islast) {
                    cursor.children[name].node = node;
                }
                cursor = cursor.children[name];
            }
        }

        let index = 0;
        const table = document.createElement('table');
        table.className = 'generaltable';
        const thead = document.createElement('thead');
        const theadtr = document.createElement('tr');
        const th1 = document.createElement('th');
        th1.textContent = cfg.strings['select'];
        const th2 = document.createElement('th');
        th2.textContent = cfg.strings['item'];
        const th3 = document.createElement('th');
        th3.textContent = cfg.strings['permissions'];
        theadtr.appendChild(th1);
        theadtr.appendChild(th2);
        theadtr.appendChild(th3);
        thead.appendChild(theadtr);
        table.appendChild(thead);
        const tbody = document.createElement('tbody');

        function addRow(entry, depth) {
            // A row is only meaningful when it corresponds to a real NC item
            // (entry.node set). Implicit intermediate folders without a node are
            // expanded transparently (their children are rendered below).
            const keys = Object.keys(entry.children);
            keys.sort((a, b) => a.localeCompare(b));

            if (entry.node !== null) {
                const tr = document.createElement('tr');

                const td1 = document.createElement('td');
                const checkbox = document.createElement('input');
                checkbox.type = 'checkbox';
                checkbox.name = 'paths[' + index + ']';
                checkbox.value = entry.node.path;
                td1.appendChild(checkbox);

                const td2 = document.createElement('td');
                const pad = document.createElement('span');
                pad.style.paddingLeft = (depth * 18) + 'px';
                pad.textContent = (entry.node.isdir ? '\uD83D\uDCC1 ' : '\uD83D\uDCC4 ') + entry.name;
                td2.appendChild(pad);

                const td3 = document.createElement('td');
                const perm = document.createElement('select');
                perm.name = 'perms[' + index + ']';
                const opt1 = document.createElement('option');
                opt1.value = '1';
                opt1.textContent = cfg.strings['permissions_read'];
                const opt3 = document.createElement('option');
                opt3.value = '3';
                opt3.textContent = cfg.strings['permissions_readwrite'];
                perm.appendChild(opt1);
                perm.appendChild(opt3);
                td3.appendChild(perm);

                tr.appendChild(td1);
                tr.appendChild(td2);
                tr.appendChild(td3);
                tbody.appendChild(tr);
                index++;
            }
            for (const key of keys) {
                addRow(entry.children[key], depth + (entry.node !== null ? 1 : 0));
            }
        }

        const rootkeys = Object.keys(root.children);
        rootkeys.sort((a, b) => a.localeCompare(b));
        for (const key of rootkeys) {
            addRow(root.children[key], 0);
        }
        table.appendChild(tbody);
        container.appendChild(table);

        if (index === 0) {
            container.textContent = cfg.strings['empty'];
        }
    };

    return {init};
});
