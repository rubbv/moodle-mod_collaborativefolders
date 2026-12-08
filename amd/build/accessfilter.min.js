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
 * Client-side filter for the US-4 "current accesses" user table: a plain
 * case-insensitive name filter (standard Core pattern, no server round-trip)
 * that hides non-matching user rows, plus the collapse icon rotation for the
 * per-user file-share details.
 *
 * @package    mod_collaborativefolders
 * @copyright  2026 Learnweb, University of Münster
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(['core/ajax', 'core/notification'], function(ajax, notification) {
    /**
     * Wire the filter input inside the given container (js_call_amd passes the
     * config array's elements as POSITIONAL arguments, not as a single cfg object).
     *
     * @param {string} containerid Id of the .collaborativefolders-access container.
     * @param {object} strings Localised strings (filternone).
     */
    const init = function(containerid, strings) {
        const cfg = {containerid, strings};
        const container = document.getElementById(cfg.containerid);
        if (!container) {
            return;
        }
        const input = container.querySelector('input[data-region="accessfilter"]');
        const table = container.querySelector('table[data-region="currentaccess"]');
        const info = container.querySelector('.cf-filterinfo');
        if (!input || !table) {
            return;
        }
        const rows = Array.from(table.querySelectorAll('tbody tr'));

        input.addEventListener('input', function() {
            const needle = input.value.trim().toLowerCase();
            let visible = 0;
            rows.forEach((row) => {
                const name = (row.dataset.fullname || '') + ' ' + (row.dataset.username || '');
                const match = needle === '' || name.toLowerCase().indexOf(needle) !== -1;
                row.hidden = !match;
                if (match) {
                    visible++;
                }
            });
            if (info) {
                info.hidden = visible !== 0;
            }
        });

        // Rotate the file-share detail arrow when its collapse toggles (Bootstrap 5
        // dispatches show/hide events on the target element).
        table.querySelectorAll('.cf-filestoggle').forEach((btn) => {
            const target = document.getElementById(btn.getAttribute('aria-controls'));
            if (!target) {
                return;
            }
            const icon = btn.querySelector('.cf-filestoggle-icon');
            target.addEventListener('shown.bs.collapse', () => {
                if (icon) {
                    icon.innerHTML = '&#9660;';
                }
            });
            target.addEventListener('hidden.bs.collapse', () => {
                if (icon) {
                    icon.innerHTML = '&#9656;';
                }
            });
        });

        // Auto-submit the compact permission selects (change -> form submit). Each select
        // lives in its own tiny inline <form data-autosubmit>, so one change submits it.
        // This covers BOTH the US-4 current-access table and the US-3 combined re-share
        // list (S30), which uses the same row pattern.
        container.querySelectorAll('form[data-autosubmit]').forEach((form) => {
            const sel = form.querySelector('select.cf-permselect');
            if (!sel) {
                return;
            }
            sel.addEventListener('change', () => {
                form.submit();
            });
        });
    };

    /**
     * Initialise the combined re-share list filter (US-3, S30): the same plain
     * case-insensitive name filter as the US-4 access table, scoped to the
     * .collaborativefolders-reshare container; also wires the auto-submit selects
     * of the re-share rows.
     *
     * @param {string} containerid Id of the .collaborativefolders-reshare container.
     * @param {object} strings Localised strings (filternone).
     */
    const initreshare = function(containerid, strings) {
        const cfg = {containerid, strings};
        const container = document.getElementById(cfg.containerid);
        if (!container) {
            return;
        }
        const input = container.querySelector('input[data-region="resharefilter"]');
        const table = container.querySelector('table[data-region="resharelist"]');
        const info = container.querySelector('.cf-filterinfo');
        if (input && table) {
            const rows = Array.from(table.querySelectorAll('tbody tr'));
            input.addEventListener('input', function() {
                const needle = input.value.trim().toLowerCase();
                let visible = 0;
                rows.forEach((row) => {
                    const name = (row.dataset.fullname || '') + ' ' + (row.dataset.item || '');
                    const match = needle === '' || name.toLowerCase().indexOf(needle) !== -1;
                    row.hidden = !match;
                    if (match) {
                        visible++;
                    }
                });
                if (info) {
                    info.hidden = visible !== 0;
                }
            });
        }
        container.querySelectorAll('form[data-autosubmit]').forEach((form) => {
            const sel = form.querySelector('select.cf-permselect');
            if (!sel) {
                return;
            }
            sel.addEventListener('change', () => {
                form.submit();
            });
        });
    };

    return {init, initreshare};
});
