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
 * Form for changing the permissions of a user's share of a collaborative folder (US-4).
 * Used by teachers to e.g. revoke the right to edit (read-only) or delete the share.
 *
 * @package    mod_collaborativefolders
 * @copyright  2026 Learnweb, University of Münster
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class permissions_form extends \moodleform {
    #[\Override]
    public function definition() {
        global $DB;

        $mform = $this->_form;

        $cmid = (int)$this->_customdata['cmid'];
        $groupid = (int)$this->_customdata['groupid'];
        $username = (string)$this->_customdata['username'];

        $linkrec = $DB->get_record('collaborativefolders_link', ['cmid' => $cmid, 'groupid' => $groupid,
            'owncloudusername' => $username]);
        $currentpermissions = $linkrec && array_key_exists('permissions', (array)$linkrec)
            ? (int)$linkrec->permissions
            : \mod_collaborativefolders\event\share_permissions_changed::PERMISSIONS_ALL;

        $mform->addElement('hidden', 'groupid', $groupid);
        $mform->setType('groupid', PARAM_INT);
        $mform->addElement('hidden', 'username', $username);
        $mform->setType('username', PARAM_RAW);
        $mform->addElement('hidden', 'sesskey', sesskey());
        $mform->setType('sesskey', PARAM_RAW);

        $options = [
            \mod_collaborativefolders\event\share_permissions_changed::PERMISSIONS_ALL =>
                get_string('permissions_all', 'mod_collaborativefolders'),
            \mod_collaborativefolders\event\share_permissions_changed::PERMISSIONS_READ_WRITE =>
                get_string('permissions_readwrite', 'mod_collaborativefolders'),
            \mod_collaborativefolders\event\share_permissions_changed::PERMISSIONS_READ =>
                get_string('permissions_readonly', 'mod_collaborativefolders'),
            \mod_collaborativefolders\event\share_permissions_changed::PERMISSIONS_DELETED =>
                get_string('permissions_deleted', 'mod_collaborativefolders'),
        ];
        $mform->addElement('select', 'permissions', '', $options);
        $mform->setDefault('permissions', $currentpermissions);
        // The select is the only visible element - no field label.
        $mform->setType('permissions', PARAM_INT);

        $mform->addElement('submit', 'enter', get_string('btnapplypermissions', 'mod_collaborativefolders'));
        $mform->closeHeaderBefore('permissions');
    }

    #[\Override]
    public function get_mapped_button_labels() {
        return [
            'submit' => get_string('btnapplypermissions', 'mod_collaborativefolders'),
        ];
    }

    #[\Override]
    protected function get_form_attributes() {
        return 'class="form-inline" action="' . $this->get_action_url() . '" method="post"';
    }

    /**
     * The form posts back to the instance view with the group and user in the URL.
     * @return string
     */
    private function get_action_url(): string {
        $params = [
            'id' => (int)$this->_customdata['cmid'],
            'groupid' => (int)$this->_customdata['groupid'],
            'username' => (string)$this->_customdata['username'],
        ];
        return (new \moodle_url('/mod/collaborativefolders/view.php', $params))->out(false);
    }

    #[\Override]
    protected function get_form_identifier() {
        return 'mod_collaborativefolders_permissions_' . $this->_customdata['groupid'] . '_' . $this->_customdata['username'];
    }
}
