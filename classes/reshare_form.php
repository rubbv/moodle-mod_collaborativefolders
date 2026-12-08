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
        global $PAGE;

        $mform = $this->_form;

        $cmid = (int)$this->_customdata['cmid'];
        $groupid = (int)$this->_customdata['groupid'];
        $folderpath = (string)$this->_customdata['folderpath'];
        $formkey = (string)$this->_customdata['formkey'];
        $shareid = isset($this->_customdata['shareid']) ? (int)$this->_customdata['shareid'] : 0;

        // Hidden context (the controller re-derives everything server-side; these only
        // identify which form and which share was submitted).
        $mform->addElement('hidden', 'groupid', $groupid);
        $mform->setType('groupid', PARAM_INT);
        $mform->addElement('hidden', 'formkey', $formkey);
        $mform->setType('formkey', PARAM_RAW);
        $mform->addElement('hidden', 'shareid', $shareid);
        $mform->setType('shareid', PARAM_INT);
        $mform->addElement('hidden', 'sesskey', sesskey());
        $mform->setType('sesskey', PARAM_RAW);

        if ($shareid > 0) {
            // Existing re-share (folder or file/sub-folder, S30 combined list): manage it
            // (change permissions or delete). The item type decides the offered levels:
            // folders 1/15, files 1/3 (NC clamps file permissions to max 3, verified S25).
            $canreshare = $this->_customdata['canreshare'] ?? true;
            $isfile = ($this->_customdata['itemtype'] ?? 'folder') === 'file';
            $currentpermissions = (int)($this->_customdata['currentpermissions'] ?? 0);
            if ($canreshare) {
                $options = [];
                if ($isfile) {
                    $options[\mod_collaborativefolders\event\share_permissions_changed::PERMISSIONS_READ] =
                        get_string('permissions_readonly', 'mod_collaborativefolders');
                    $options[3] = get_string('permissions_readwrite', 'mod_collaborativefolders');
                } else {
                    $options[\mod_collaborativefolders\event\share_permissions_changed::PERMISSIONS_READ_WRITE] =
                        get_string('permissions_readwrite', 'mod_collaborativefolders');
                    $options[\mod_collaborativefolders\event\share_permissions_changed::PERMISSIONS_READ] =
                        get_string('permissions_readonly', 'mod_collaborativefolders');
                }
                $options[\mod_collaborativefolders\event\share_permissions_changed::PERMISSIONS_DELETED] =
                    get_string('permissions_deleted', 'mod_collaborativefolders');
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
            // New re-share (S30 extension, file granularity, ONE combined result list):
            // choose the recipient and the ITEMS - the whole folder (fixed row, index 0)
            // and/or single files/sub-folders (lazy tree, populated by the AMD reshare
            // picker, starting at index 1) - each with its permission level. The share
            // permission is never offered (one-level resharing, S23 decision): folders
            // max 15, files max 3.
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

            // The 'whole folder' row (index 0) is rendered by PHP; the tree rows start at 1.
            $folderrow = $this->render_item_row(0, get_string('reshare_folderitem', 'mod_collaborativefolders'),
                ['ROOT'], [15, 1]);
            $html = '<fieldset class="mb-2"><legend class="h6 mb-1">'
                . get_string('reshare_items', 'mod_collaborativefolders') . '</legend>'
                . $folderrow
                . '<div class="collabfolders-resharetree" data-cmid="' . $cmid . '" data-groupid="' . $groupid . '"></div>'
                . '</fieldset>';
            $mform->addElement('html', $html);

            // Load the AMD re-share picker; it lazy-loads and populates the tree container
            // (student view of the shared folder, so only what the student sees is selectable).
            $PAGE->requires->js_call_amd('mod_collaborativefolders/resharepicker', 'init', [
                'formid' => $this->_formname,
                'cmid' => $cmid,
                'groupid' => $groupid,
                'startindex' => 1,
                'strings' => [
                    'item' => get_string('reshare_item', 'mod_collaborativefolders'),
                    'permissions_read' => get_string('permissions_readonly', 'mod_collaborativefolders'),
                    'permissions_readwrite' => get_string('permissions_readwrite', 'mod_collaborativefolders'),
                    'loading' => get_string('fileshare_loading', 'mod_collaborativefolders'),
                    'error' => get_string('fileshare_load_error', 'mod_collaborativefolders'),
                    'empty' => get_string('fileshare_empty', 'mod_collaborativefolders'),
                ],
            ]);

            $mform->addElement('submit', 'enter', get_string('btnaddstudent', 'mod_collaborativefolders'));
            $mform->closeHeaderBefore('recipient');
        }
    }

    /**
     * Render one item row of the add form: checkbox + item name + permission select.
     * The checkbox value is the item path ('ROOT' for the whole folder); the index
     * addresses the parallel perms[] field (same pattern as the US-4 grant form).
     *
     * @param int $index Row index (paths[index] / perms[index]).
     * @param string $label Item display name.
     * @param string[] $values Checkbox value(s).
     * @param int[] $options Permission options (US-3: 15/1 for the folder row).
     * @return string
     */
    private function render_item_row(int $index, string $label, array $values, array $options): string {
        $id = 'cfreshpath-' . $index;
        $permoptions = [];
        foreach ($options as $opt) {
            $permoptions[$opt] = ($opt === 1)
                ? get_string('permissions_readonly', 'mod_collaborativefolders')
                : get_string('permissions_readwrite', 'mod_collaborativefolders');
        }
        $select = \core\output\html_writer::select($permoptions, 'perms[' . $index . ']', $options[0], false,
            ['class' => 'custom-select custom-select-sm form-control form-control-sm d-inline-block']);
        return '<div class="form-check d-flex align-items-center mb-1 gap-2">'
            . \core\output\html_writer::empty_tag('input', [
                // Indexed name (NOT paths[]): the server reads the POST keys to pair each
                // selected path with its perms[index] - a plain paths[] list would drift
                // out of sync with the perm selects when non-contiguous rows are selected.
                'type' => 'checkbox', 'name' => 'paths[' . $index . ']', 'value' => $values[0],
                'id' => $id, 'class' => 'form-check-input', 'checked' => true,
            ])
            . \core\output\html_writer::label($label, $id, false, ['class' => 'form-check-label flex-grow-1'])
            . $select
            . '</div>';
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
