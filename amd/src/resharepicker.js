// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful to
// you but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Lazy file picker for the US-3 re-share form: renders the items of the
 * collaborative folder (as seen by the student) as expandable rows, so a
 * student can re-share the whole folder and/or single files/sub-folders with
 * another student (S30 file granularity, ONE combined list).
 *
 * Same row pattern as the teacher's filepicker.js (div rows, not a table):
 * an expand toggle (folders), a checkbox, the indented name, and a
 * per-item permission select (folders: read / read+edit, files: read /
 * read+edit - the share permission is NEVER offered, one-level resharing).
 *
 * The JSON endpoint is fileread.php in student mode (the student's own
 * WebDAV view of the shared folder), so only what the student can see is
 * selectable.
 *
 * @package    mod_collaborativefolders
 * @copyright  2026 Learnweb, University of Münster
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(['core/ajax', 'core/notification'], function(ajax, notification) {
    /**
     * Initialise the picker (js_call_amd passes the config array's elements
     * as POSITIONAL arguments, not as a single cfg object).
     *
     * @param {string} formid Form element identifier (kept for compatibility).
     * @param {number} cmid Course module id (for the JSON endpoint).
     * @param {number} groupid Group id (0 = course folder).
     * @param {number} startindex Index of the first tree row (the 'whole folder'
     *        row rendered by PHP uses index 0).
     * @param {object} strings Localised strings (item, permissions,
     *        permissions_read, permissions_readwrite, selectall, loading,
     *        error, empty).
     */
    const init = function(formid, cmid, groupid, startindex, strings) {
        const cfg = {formid, cmid, groupid, startindex, strings};
        // Locate the tree container of THIS form (one per rendered widget).
        const container = Array.prototype.find.call(
            document.querySelectorAll('.collabfolders-resharetree'),
            (el) => el.dataset.cmid == cfg.cmid && el.dataset.groupid == cfg.groupid
        );
        if (!container) {
            return;
        }

        const ctx = {
            cmid: cfg.cmid,
            groupid: cfg.groupid,
            nextindex: cfg.startindex || 1,
            strings: cfg.strings,
            container: container
        };

        const loading = document.createElement('div');
        loading.className = 'form-help cf-tree-loading';
        loading.textContent = cfg.strings['loading'];
        container.appendChild(loading);

        fetchTree(ctx, '').then((nodes) => {
            loading.remove();
            if (!nodes || nodes.length === 0) {
                container.textContent = cfg.strings['empty'];
                return;
            }
            nodes.forEach((node) => {
                container.appendChild(buildRow(node, 0, ctx));
            });
        }).catch(() => {
            loading.remove();
            container.textContent = cfg.strings['error'];
        });
    };

    /**
     * Fetch the (lazy) children of a folder from the student-mode JSON endpoint.
     *
     * @param {object} ctx Picker context.
     * @param {string} path '' for the top level, otherwise the folder-relative path.
     * @return {Promise<Array<{name:string, path:string, isdir:boolean}>>}
     */
    function fetchTree(ctx, path) {
        let url = `/mod/collaborativefolders/fileread.php?id=${ctx.cmid}&groupid=${ctx.groupid}`
            + `&mode=student&sesskey=${encodeURIComponent(M.cfg.sesskey)}`;
        if (path !== '') {
            url += `&path=${encodeURIComponent(path)}`;
        }
        return fetch(url, {credentials: 'same-origin'})
            .then((response) => response.json())
            .then((data) => {
                if (!data.success) {
                    throw new Error(data.error || 'fileread failed');
                }
                return Array.isArray(data.nodes) ? data.nodes : [];
            });
    }

    /**
     * Build one expandable row for a node.
     *
     * @param {object} node {name, path, isdir}
     * @param {number} depth Nesting depth (0 = top level, indentation basis).
     * @param {object} ctx Picker context.
     * @return {HTMLElement}
     */
    function buildRow(node, depth, ctx) {
        const row = document.createElement('div');
        row.className = 'cf-tree-row d-flex align-items-center gap-2 mb-1';
        row.dataset.path = node.path;
        row.dataset.isdir = node.isdir ? '1' : '0';
        row.dataset.depth = String(depth);

        // Column: expand toggle (folders only) / spacer (files).
        const togglecell = document.createElement('span');
        togglecell.className = 'cf-tree-toggle text-center flex-shrink-0';
        togglecell.style.width = '1.2rem';
        if (node.isdir) {
            const toggle = document.createElement('button');
            toggle.type = 'button';
            toggle.className = 'btn btn-sm btn-link p-0 text-decoration-none';
            toggle.setAttribute('aria-label', ctx.strings['item']);
            toggle.textContent = '\u25B8';
            toggle.style.padding = '0';
            toggle.addEventListener('click', () => toggleFolder(row, node, depth, ctx, toggle));
            togglecell.appendChild(toggle);
        } else {
            togglecell.innerHTML = '&nbsp;';
        }
        row.appendChild(togglecell);

        // Column: checkbox (files: own checkbox, folders: select-all).
        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.className = node.isdir ? 'form-check-input cfeval' : 'form-check-input cfitem';
        checkbox.name = 'paths[' + ctx.nextindex + ']';
        checkbox.value = node.path;
        row.appendChild(checkbox);

        // Column: indented name.
        const name = document.createElement('span');
        name.className = 'cf-tree-name flex-grow-1 text-truncate';
        name.style.paddingLeft = (depth * 18) + 'px';
        name.title = node.name;
        name.textContent = (node.isdir ? '\uD83D\uDCC1 ' : '\uD83D\uDCC4 ') + node.name;
        row.appendChild(name);

        // Column: permission select (US-3: never the share permission - one level).
        row.appendChild(buildPermSelect(ctx.nextindex, node.isdir, ctx));

        ctx.nextindex++;
        return row;
    }

    /**
     * Expand or collapse a folder row: loads (once) and inserts the child rows.
     *
     * @param {HTMLElement} row The folder row.
     * @param {object} node {name, path, isdir}
     * @param {number} depth Nesting depth of the row.
     * @param {object} ctx Picker context.
     * @param {HTMLElement} toggle The toggle button (rotated when expanded).
     */
    function toggleFolder(row, node, depth, ctx, toggle) {
        const expanded = row.classList.toggle('cf-expanded');
        toggle.style.transform = expanded ? 'rotate(90deg)' : '';
        if (!expanded) {
            return;
        }
        if (row.dataset.loaded === '1') {
            return;
        }
        row.dataset.loaded = '1';

        const placeholder = document.createElement('div');
        placeholder.className = 'form-help cf-tree-loading';
        placeholder.textContent = ctx.strings['loading'];
        row.after(placeholder);

        fetchTree(ctx, node.path)
            .then((nodes) => {
                placeholder.remove();
                if (!nodes.length) {
                    return;
                }
                let anchor = row;
                nodes.forEach((child) => {
                    const childrow = buildRow(child, depth + 1, ctx);
                    anchor.after(childrow);
                    anchor = childrow;
                });
            })
            .catch(() => {
                placeholder.remove();
                placeholder.textContent = ctx.strings['error'];
                placeholder.className = 'form-help';
                row.after(placeholder);
            });
    }

    /**
     * Build the per-row permission select. US-3 one-level rule: files offer
     * 1/3, sub-folders offer 1/15 - the share permission (bit 16) is never
     * offered, so recipients cannot re-share again.
     *
     * @param {number} index Row index (shared with the checkbox paths[index]).
     * @param {boolean} isdir Folder (true) or file (false).
     * @param {object} ctx Picker context.
     * @return {HTMLElement}
     */
    function buildPermSelect(index, isdir, ctx) {
        const s = ctx.strings;
        const sel = document.createElement('select');
        sel.name = 'perms[' + index + ']';
        sel.className = 'custom-select custom-select-sm form-control form-control-sm w-auto flex-shrink-0';
        const opts = isdir
            ? [[1, 'permissions_read'], [15, 'permissions_readwrite']]
            : [[1, 'permissions_read'], [3, 'permissions_readwrite']];
        opts.forEach((opt) => {
            const o = document.createElement('option');
            o.value = String(opt[0]);
            o.textContent = s[opt[1]];
            sel.appendChild(o);
        });
        return sel;
    }

    let wired = false;

    // Wire select-all behaviour for THIS picker only (scoped to its container):
    // a folder's select-all checkbox toggles every row nested below it.
    if (!wired) {
        wired = true;
        document.addEventListener('change', function(e) {
            const target = e.target;
            if (!target.classList || !target.classList.contains('cfeval')) {
                return;
            }
            const row = target.closest('.cf-tree-row');
            if (!row || !row.closest('.collabfolders-resharetree')) {
                return;
            }
            const own = parseInt(row.dataset.depth || '0', 10);
            let sibling = row.nextElementSibling;
            while (sibling) {
                if (sibling.classList && sibling.classList.contains('cf-tree-row')) {
                    const depth = parseInt(sibling.dataset.depth || '0', 10);
                    if (depth <= own) {
                        break;
                    }
                    const cb = sibling.querySelector('input.cfeval, input.cfitem');
                    if (cb) {
                        cb.checked = target.checked;
                    }
                } else {
                    if (sibling.classList.contains('cf-tree-loading')) {
                        sibling = sibling.nextElementSibling;
                        continue;
                    }
                    break;
                }
                sibling = sibling.nextElementSibling;
            }
        });
    }

    return {init};
});
