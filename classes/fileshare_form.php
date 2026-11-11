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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * File-granularity widget form for US-4 (file granularity): the teacher sees the
 * folder tree (rendered by the AMD file picker) and submits the selected paths +
 * per-path permissions to fileshare.php (action=add). The per-path management
 * (update/remove) forms are plain HTML forms rendered by the renderer, not part
 * of this moodleform.
 *
 * @package    mod_collaborativefolders
 * @copyright  2026 Learnweb, University of Münster
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fileshare_form extends \moodleform {
    #[\Override]
    public function definition() {
        $mform = $this->_form;

        $cmid = (int)$this->_customdata['cmid'];
        $groupid = (int)$this->_customdata['groupid'];
        $username = (string)$this->_customdata['username'];

        // Load the AMD file picker; it populates the .collabfolders-filetree container.
        // The rendered <form> element carries the form identifier as both name and id.
        global $PAGE;
        $PAGE->requires->js_call_amd('mod_collaborativefolders/filepicker', 'init', [
            'formid' => $this->_formname,
            'cmid' => $cmid,
            'groupid' => $groupid,
            'strings' => [
                'select' => get_string('fileshare_select', 'mod_collaborativefolders'),
                'item' => get_string('fileshare_item', 'mod_collaborativefolders'),
                'permissions' => get_string('permissions', 'mod_collaborativefolders'),
                'permissions_read' => get_string('permissions_readonly', 'mod_collaborativefolders'),
                'permissions_readwrite' => get_string('permissions_readwrite', 'mod_collaborativefolders'),
                'loading' => get_string('fileshare_loading', 'mod_collaborativefolders'),
                'error' => get_string('fileshare_load_error', 'mod_collaborativefolders'),
                'empty' => get_string('fileshare_empty', 'mod_collaborativefolders'),
            ],
        ]);

        $mform->addElement('hidden', 'id', $cmid);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'groupid', $groupid);
        $mform->setType('groupid', PARAM_INT);
        $mform->addElement('hidden', 'username', $username);
        $mform->setType('username', PARAM_RAW);
        $mform->addElement('hidden', 'action', 'add');
        $mform->setType('action', PARAM_ALPHA);
        $mform->addElement('hidden', 'sesskey', sesskey());
        $mform->setType('sesskey', PARAM_RAW);

        // The file tree container: the AMD module populates it with checkboxes
        // (paths[i]) and permission selects (perms[i]) at runtime.
        $mform->addElement('html',
            '<div class="collabfolders-filetree" data-cmid="' . $cmid . '" data-groupid="' . $groupid . '"></div>');

        $mform->addElement('submit', 'enter', get_string('btnapplyfileshares', 'mod_collaborativefolders'));
        $mform->closeHeaderBefore('enter');
    }

    public function get_mapped_button_labels() {
        return [
            'submit' => get_string('btnapplyfileshares', 'mod_collaborativefolders'),
        ];
    }

    #[\Override]
    protected function get_form_identifier() {
        return 'mod_collaborativefolders_fileshare_' . $this->_customdata['groupid'] . '_' . $this->_customdata['username'];
    }
}
