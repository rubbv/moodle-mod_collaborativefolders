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
 * Form for a student to re-share the folder they received from the collaborative
 * folders activity with another student (US-3). The form is used for both actions:
 * adding a new recipient and changing/deleting an existing re-share (then the
 * hidden 'shareid' field is set and the recipient is fixed).
 *
 * @package    mod_collaborativefolders
 * @copyright  2026 Learnweb, University of Münster
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reshare_form extends \moodleform {
    #[\Override]
    public function definition() {
        $mform = $this->_form;

        $cmid = (int)$this->_customdata['cmid'];
        $groupid = (int)$this->_customdata['groupid'];
        $folderpath = (string)$this->_customdata['folderpath'];
        $formkey = (string)$this->_customdata['formkey'];
        $shareid = isset($this->_customdata['shareid']) ? (int)$this->_customdata['shareid'] : 0;

        $currentpermissions = \mod_collaborativefolders\event\share_permissions_changed::PERMISSIONS_READ_WRITE;
        if ($shareid > 0 && !empty($this->_customdata['currentpermissions'])) {
            $currentpermissions = (int)$this->_customdata['currentpermissions'];
        }

        // Hidden context (the controller re-derives everything server-side; these only
        // identify which form and which share was submitted).
        $mform->addElement('hidden', 'groupid', $groupid);
        $mform->setType('groupid', PARAM_INT);
        $mform->addElement('hidden', 'folderpath', $folderpath);
        $mform->setType('folderpath', PARAM_RAW);
        $mform->addElement('hidden', 'formkey', $formkey);
        $mform->setType('formkey', PARAM_RAW);
        $mform->addElement('hidden', 'shareid', $shareid);
        $mform->setType('shareid', PARAM_INT);
        $mform->addElement('hidden', 'sesskey', sesskey());
        $mform->setType('sesskey', PARAM_RAW);

        if ($shareid > 0) {
            // Existing re-share: manage it (change permissions or delete).
            $canreshare = $this->_customdata['canreshare'] ?? true;
            if ($canreshare) {
                $options = [
                    \mod_collaborativefolders\event\share_permissions_changed::PERMISSIONS_READ_WRITE =>
                        get_string('permissions_readwrite', 'mod_collaborativefolders'),
                    \mod_collaborativefolders\event\share_permissions_changed::PERMISSIONS_READ =>
                        get_string('permissions_readonly', 'mod_collaborativefolders'),
                    \mod_collaborativefolders\event\share_permissions_changed::PERMISSIONS_DELETED =>
                        get_string('permissions_deleted', 'mod_collaborativefolders'),
                ];
            } else {
                // Manage mode (the user no longer holds the share permission): only the
                // deletion of the re-share is offered - NC would refuse permission changes
                // and new re-shares with 403 anyway (the teacher controls the level).
                $options = [
                    \mod_collaborativefolders\event\share_permissions_changed::PERMISSIONS_DELETED =>
                        get_string('permissions_deleted', 'mod_collaborativefolders'),
                ];
            }
            $mform->addElement('select', 'permissions',
                get_string('reshare_permissions_label', 'mod_collaborativefolders'), $options);
            $mform->setDefault('permissions', $canreshare ? $currentpermissions
                : \mod_collaborativefolders\event\share_permissions_changed::PERMISSIONS_DELETED);
            $mform->setType('permissions', PARAM_INT);
            $mform->addElement('submit', 'enter', get_string('btnapplyreshare', 'mod_collaborativefolders'));
            $mform->closeHeaderBefore('permissions');
        } else {
            // New re-share: choose recipient and permissions.
            // The recipient list is built locally (from the link records of the same group/folder)
            // because the NC user-directory endpoints are only available to (sub)administrators
            // (verified on NC 34). The list contains the NC usernames of the other students that
            // already have access to this folder - exactly the intended audience for a re-share.
            $recipients = [];
            if (!empty($this->_customdata['recipients'])) {
                foreach ($this->_customdata['recipients'] as $username) {
                    $recipients[$username] = $username;
                }
            }
            $mform->addElement('select', 'recipient',
                get_string('reshare_recipient_label', 'mod_collaborativefolders'), $recipients);
            $mform->setType('recipient', PARAM_RAW);
            if (empty($recipients)) {
                // No other linked students: disable the form with an explanation.
                $mform->addElement('static', 'norecipients', '',
                    get_string('reshare_norecipients', 'mod_collaborativefolders'));
                $mform->addElement('submit', 'enter', get_string('btnaddstudent', 'mod_collaborativefolders'));
                $mform->disabledIf('enter', 'norecipients', 'equalto', '');
                $mform->closeHeaderBefore('norecipients');
                return;
            }

            $options = [
                \mod_collaborativefolders\event\share_permissions_changed::PERMISSIONS_READ_WRITE =>
                    get_string('permissions_readwrite', 'mod_collaborativefolders'),
                \mod_collaborativefolders\event\share_permissions_changed::PERMISSIONS_READ =>
                    get_string('permissions_readonly', 'mod_collaborativefolders'),
            ];
            $mform->addElement('select', 'permissions',
                get_string('reshare_permissions_label', 'mod_collaborativefolders'), $options);
            $mform->setDefault('permissions', $currentpermissions);
            $mform->setType('permissions', PARAM_INT);

            $mform->addElement('submit', 'enter', get_string('btnaddstudent', 'mod_collaborativefolders'));
            $mform->closeHeaderBefore('recipient');
        }
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (!isset($data['shareid']) || (int)$data['shareid'] === 0) {
            if (empty($data['recipient'])) {
                $errors['recipient'] = get_string('required');
            }
        }
        return $errors;
    }

    public function get_mapped_button_labels() {
        $shareid = isset($this->_customdata['shareid']) ? (int)$this->_customdata['shareid'] : 0;
        if ($shareid > 0) {
            return [
                'submit' => get_string('btnapplyreshare', 'mod_collaborativefolders'),
            ];
        }
        return [
            'submit' => get_string('btnaddstudent', 'mod_collaborativefolders'),
        ];
    }

    #[\Override]
    protected function get_form_identifier() {
        // Unique per folder (group) and form purpose, so several forms can coexist on one page.
        return 'mod_collaborativefolders_reshare_' . $this->_customdata['groupid'] . '_' . $this->_customdata['formkey'];
    }
}
