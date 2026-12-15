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
 * File picker for the US-4 access widget: loads the (group) folder tree from the
 * fileread.php JSON endpoint and renders a table with a checkbox and a per-node
 * permission select for every file/sub-folder, plus a select-all column.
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
     * @param {number} cfg.startindex Index of the first tree row (the 'whole folder'
     *        row uses index 0).
     * @param {object} cfg.strings Localised strings (item, permissions,
     *        permissions_read, permissions_readwrite, permissions_all, selectall,
     *        loading, error, empty).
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
     * Render the flat node list as a nested table (checkbox + name + permission
     * select per row, with a select-all column per folder).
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

        let index = cfg.startindex || 1;
        const table = document.createElement('table');
        table.className = 'generaltable';
        const thead = document.createElement('thead');
        const theadtr = document.createElement('tr');
        const th0 = document.createElement('th');
        th0.textContent = '';
        const th1 = document.createElement('th');
        th1.textContent = cfg.strings['selectall'];
        const th2 = document.createElement('th');
        th2.textContent = cfg.strings['item'];
        const th3 = document.createElement('th');
        th3.textContent = cfg.strings['permissions'];
        theadtr.appendChild(th0);
        theadtr.appendChild(th1);
        theadtr.appendChild(th2);
        theadtr.appendChild(th3);
        thead.appendChild(theadtr);
        table.appendChild(thead);
        const tbody = document.createElement('tbody');

        function makeCheckbox(idx, value, extraClass) {
            const cb = document.createElement('input');
            cb.type = 'checkbox';
            cb.name = 'paths[' + idx + ']';
            cb.value = value;
            cb.className = 'form-check-input' + (extraClass ? ' ' + extraClass : '');
            return cb;
        }

        function makePermSelect(idx, isdir) {
            const sel = document.createElement('select');
            sel.name = 'perms[' + idx + ']';
            sel.className = 'custom-select custom-select-sm form-control form-control-sm d-inline-block';
            const opts = isdir ? [[1, 'permissions_read'], [15, 'permissions_readwrite'], [31, 'permissions_all']]
                : [[1, 'permissions_read'], [3, 'permissions_readwrite']];
            for (const opt of opts) {
                const o = document.createElement('option');
                o.value = String(opt[0]);
                o.textContent = cfg.strings[opt[1]];
                sel.appendChild(o);
            }
            return sel;
        }

        function addRow(entry, depth) {
            const keys = Object.keys(entry.children);
            keys.sort((a, b) => a.localeCompare(b));

            if (entry.node !== null) {
                const tr = document.createElement('tr');

                // Column 0: own checkbox (hidden for folders with children - they are
                // covered by the select-all column - visible for files).
                const td0 = document.createElement('td');
                td0.className = 'text-center';
                const haschildren = keys.length > 0;
                if (!haschildren) {
                    td0.appendChild(makeCheckbox(index, entry.node.path, 'cfitem'));
                } else {
                    td0.innerHTML = '&nbsp;';
                }
                // Column 1: select-all checkbox (folders) or spacer (files). Wiring of the
                // select-all behaviour happens below, after all rows exist (indent-based).
                const td1 = document.createElement('td');
                td1.className = 'text-center';
                if (haschildren) {
                    td1.appendChild(makeCheckbox(index, entry.node.path, 'cfeval'));
                } else {
                    td1.innerHTML = '&nbsp;';
                }
                // Column 2: name (indented).
                const td2 = document.createElement('td');
                const pad = document.createElement('span');
                pad.style.paddingLeft = (depth * 18) + 'px';
                pad.textContent = (entry.node.isdir ? '\uD83D\uDCC1 ' : '\uD83D\uDCC4 ') + entry.name;
                td2.appendChild(pad);
                // Column 3: permission select (folders only; files take their level
                // from the select - both keep one select per row for uniformity).
                const td3 = document.createElement('td');
                td3.appendChild(makePermSelect(index, entry.node.isdir));

                tr.appendChild(td0);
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

        // Wire the select-all columns properly (indent-based, computed after render).
        const rows = Array.from(tbody.rows);
        const indents = rows.map((tr) => {
            const span = tr.querySelector('td:nth-child(3) span');
            return span ? parseInt(span.style.paddingLeft || '0', 10) : 0;
        });
        rows.forEach((tr, i) => {
            const all = tr.querySelector('input.cfeval');
            if (!all) {
                return;
            }
            const own = indents[i];
            all.addEventListener('change', function() {
                for (let j = i + 1; j < rows.length; j++) {
                    if (indents[j] <= own) {
                        break;
                    }
                    const cb = rows[j].querySelector('input.cfeval, input.cfitem');
                    if (cb) {
                        cb.checked = all.checked;
                    }
                }
            });
        });

        container.appendChild(table);
    };

    return {init};
});
