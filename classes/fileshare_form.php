<?php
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

namespace mod_collaborativefolders;

use core\output\html_writer;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Unified access form for US-4 (file granularity): in ONE form the teacher selects
 * (a) the USERS to grant access to (via the core autocomplete multi-select) and
 * (b) the ITEMS (the whole course folder and/or single files/sub-folders, each with a
 * per-item permission level) and applies it to fileshare.php (action=add).
 *
 * The user multi-select is a core 'autocomplete' element (search box + chips, the
 * standard Moodle pattern for long user lists) whose values are the Moodle user ids;
 * the item tree is populated at runtime by the AMD file picker into
 * .collabfolders-filetree (lazy loaded).
 *
 * @package    mod_collaborativefolders
 * @copyright  2026 Learnweb, University of Münster
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fileshare_form extends \moodleform {
    #[\Override]
    public function definition() {
        global $PAGE;

        $mform = $this->_form;

        $cmid = (int)$this->_customdata['cmid'];
        $groupid = (int)$this->_customdata['groupid'];
        /** @var array[] $picker Moodle users of the folder: ['id', 'label', 'hasnc']. */
        $picker = $this->_customdata['picker'] ?? [];

        $mform->addElement('hidden', 'id', $cmid);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'groupid', $groupid);
        $mform->setType('groupid', PARAM_INT);
        $mform->addElement('hidden', 'action', 'add');
        $mform->setType('action', PARAM_ALPHA);
        $mform->addElement('hidden', 'sesskey', sesskey());
        $mform->setType('sesskey', PARAM_RAW);

        // (a) User selection: core autocomplete multi-select (search + chips). Values are
        // the Moodle user ids - the handler maps them to NC usernames, so no client-side
        // username text is ever trusted.
        $options = [];
        foreach ($picker as $p) {
            if (empty($p['hasnc'])) {
                // User without a SciEbo connection: shown but disabled.
                $options[(int)$p['id']] = $p['label'] . ' (' . get_string('fileshare_nonc', 'mod_collaborativefolders') . ')';
            } else {
                $options[(int)$p['id']] = $p['label'];
            }
        }
        $mform->addElement('autocomplete', 'userids[]',
            get_string('fileshare_users', 'mod_collaborativefolders'), $options,
            ['multiple' => true, 'placeholder' => get_string('fileshare_usersplaceholder', 'mod_collaborativefolders')]);

        // (b) Item selection: the whole folder (fixed row, index 0) + the file tree
        // (populated by the AMD module, starting at index 1).
        $itemslegend = get_string('fileshare_items', 'mod_collaborativefolders');
        $folderrow = $this->render_item_row(0, get_string('fileshare_folderitem', 'mod_collaborativefolders'),
            false, [1, 15, 31]);
        $html = '<fieldset class="mb-2"><legend class="h6 mb-1">' . $itemslegend . '</legend>'
            . $folderrow
            . '<div class="collabfolders-filetree" data-cmid="' . $cmid . '" data-groupid="' . $groupid . '"></div>'
            . '</fieldset>';
        $mform->addElement('html', $html);

        // Load the AMD file picker; it lazy-loads and populates the .collabfolders-filetree
        // container. The rendered <form> element carries the form identifier as its id.
        $PAGE->requires->js_call_amd('mod_collaborativefolders/filepicker', 'init', [
            'formid' => $this->_formname,
            'cmid' => $cmid,
            'groupid' => $groupid,
            'startindex' => 1,
            'strings' => [
                'item' => get_string('fileshare_item', 'mod_collaborativefolders'),
                'permissions' => get_string('permissions', 'mod_collaborativefolders'),
                'permissions_read' => get_string('permissions_readonly', 'mod_collaborativefolders'),
                'permissions_readwrite' => get_string('permissions_readwrite', 'mod_collaborativefolders'),
                'permissions_all' => get_string('permissions_all', 'mod_collaborativefolders'),
                'selectall' => get_string('fileshare_select', 'mod_collaborativefolders'),
                'loading' => get_string('fileshare_loading', 'mod_collaborativefolders'),
                'error' => get_string('fileshare_load_error', 'mod_collaborativefolders'),
                'empty' => get_string('fileshare_empty', 'mod_collaborativefolders'),
            ],
        ]);

        $mform->addElement('submit', 'enter', get_string('fileshare_btnapply', 'mod_collaborativefolders'));
        $mform->closeHeaderBefore('enter');
    }

    /**
     * Render one item row: checkbox + item name + permission select.
     *
     * @param int $index Row index (paths[index] / perms[index]).
     * @param string $label Item display name.
     * @param bool $isdir Whether the item is a folder (permission options 1/15/31 vs 1/3).
     * @param int[] $options Permission options.
     * @return string
     */
    private function render_item_row(int $index, string $label, bool $isdir, array $options): string {
        $id = 'cfpath-' . $index;
        $permoptions = [];
        foreach ($options as $opt) {
            $permoptions[$opt] = $this->permission_label($opt);
        }
        $select = html_writer::select($permoptions, 'perms[' . $index . ']', 1, false,
            ['class' => 'custom-select custom-select-sm form-control form-control-sm d-inline-block']);
        return '<div class="form-check d-flex align-items-center mb-1 gap-2">'
            . html_writer::empty_tag('input', [
                // Indexed name (NOT paths[]): the server pairs paths[INDEX] with perms[INDEX]
                // via the POST keys (the AMD tree rows use the same scheme, S30).
                'type' => 'checkbox', 'name' => 'paths[' . $index . ']', 'value' => $isdir ? 'FOLDER' : 'ROOT',
                'id' => $id, 'class' => 'form-check-input',
            ])
            . html_writer::label($label, $id, false, ['class' => 'form-check-label flex-grow-1'])
            . $select
            . '</div>';
    }

    /**
     * Permission label for a bitmask (folder or file context).
     * @param int $perm
     * @return string
     */
    private function permission_label(int $perm): string {
        switch ($perm) {
            case 1:
                return get_string('permissions_readonly', 'mod_collaborativefolders');
            case 3:
            case 15:
                return get_string('permissions_readwrite', 'mod_collaborativefolders');
            case 31:
                return get_string('permissions_all', 'mod_collaborativefolders');
        }
        return (string)$perm;
    }

    public function get_mapped_button_labels() {
        return [
            'submit' => get_string('fileshare_btnapply', 'mod_collaborativefolders'),
        ];
    }

    #[\Override]
    protected function get_form_identifier() {
        return 'mod_collaborativefolders_fileshare_' . $this->_customdata['groupid'];
    }
}
