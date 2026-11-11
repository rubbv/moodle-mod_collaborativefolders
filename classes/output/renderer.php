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

/**
 * Renderer for the Web interface of collaborativefolders module.
 *
 * @package    mod_collaborativefolders
 * @copyright  2017 Project seminar (Learnweb, University of Münster)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_collaborativefolders\output;

use core\exception\coding_exception;
use core\exception\moodle_exception;
use core\output\html_writer;
use core\output\notification;
use core\output\pix_icon;
use core\output\plugin_renderer_base;
use mod_collaborativefolders\fileshare_form;
use mod_collaborativefolders\name_form;
use mod_collaborativefolders\output\statusinfo;
use mod_collaborativefolders\permissions_form;
use mod_collaborativefolders\reshare_form;
use mod_collaborativefolders\toolbox;
use mod_collaborativefolders\local\clients\system_folder_access;
use mod_collaborativefolders\local\clients\user_folder_access;
use stdClass;

/**
 * Class of the mod_collaborativefolders renderer.
 *
 * @package    mod_collaborativefolders
 * @copyright  2017 Project seminar (Learnweb, University of Münster)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class renderer extends plugin_renderer_base {
    /**
     * Render a status table that is the intro to user-facing pages of collaborative folder instances.
     *
     * @param statusinfo $statusinfo
     * @return string
     * @throws moodle_exception
     */
    public function render_statusinfo(statusinfo $statusinfo) {
        $exported = $statusinfo->export_for_template($this);
        return $this->render_from_template('mod_collaborativefolders/statusinfo', $exported);
    }

    /**
     * Render a login button (needed because of MDL-59902)
     *
     * @param \moodle_url $loginurl URL of the remote system that handles login
     * @return string
     * @throws \coding_exception
     */
    public function render_widget_login(\moodle_url $loginurl) {
        /* TODO change to the following line as soon as MDL-59902 is resolved.
         * $this->render(new \single_button($loginurl, '@login'));
         * ... Maybe this function can even be inlined and removed then.
         */
        return html_writer::link($loginurl, get_string('btnlogin', 'mod_collaborativefolders'), ['class' => 'btn btn-primary']);
    }

    /**
     * Render teachersnotallowed notification.
     */
    public function render_widget_teachermaynotaccess() {
        $notification = new notification(
            get_string('teachersnotallowed', 'mod_collaborativefolders'),
            notification::NOTIFY_INFO
        );
        $notification->set_show_closebutton(false);
        return $this->render($notification);
    }

    /**
     * Render notingroup notification.
     */
    public function render_widget_nogroups(): string {
        $notification = new notification(
            get_string('notingroup', 'mod_collaborativefolders'),
            notification::NOTIFY_INFO
        );
        $notification->set_show_closebutton(false);
        return $this->render($notification);
    }

    /**
     * Render problem_nosystemconnection notification.
     */
    public function render_widget_nosystemconnection() {
        $servicename = get_config('collaborativefolders', 'servicename');
        $notification = new notification(
            get_string('problem_nosystemconnection', 'mod_collaborativefolders', $servicename),
            notification::NOTIFY_WARNING
        );
        $notification->set_show_closebutton(false);
        return $this->render($notification);
    }

    /**
     * Render problem_misconfiguration notification.
     */
    public function render_widget_misconfiguration() {
        $notification = new notification(
            get_string('problem_misconfiguration', 'mod_collaborativefolders'),
            notification::NOTIFY_WARNING
        );
        $notification->set_show_closebutton(false);
        return $this->render($notification);
    }

    /**
     * Render problem_sharessuppressed notification.
     * @param int $sharessuppressed sharesuppressed option
     * @return string
     */
    public function render_widget_noconnection_suppressed_share(int $sharessuppressed) {
        $info = (object)[
            'sharessuppressed' => $sharessuppressed,
            'servicename' => get_config('collaborativefolders', 'servicename'),
        ];

        $notification = new notification(
            get_string('problem_sharessuppressed', 'mod_collaborativefolders', $info),
            notification::NOTIFY_WARNING
        );
        $notification->set_show_closebutton(false);
        return $this->render($notification);
    }

    /**
     * Render the name form.
     * @param \stdClass $group group record
     * @param name_form $form the name form
     * @throws \coding_exception
     * @throws \dml_exception|coding_exception
     */
    public function output_name_form($group, name_form $form) {
        if ($group->id !== toolbox::fake_course_group('')->id) {
            echo $this->output->heading(
                get_string('grouplabel', 'mod_collaborativefolders', $group->name),
                4,
                null,
                'folder-' . $group->id
            );
        }
        $servicename = get_config('collaborativefolders', 'servicename');
        echo $this->output->box(get_string('namefield_explanation', 'mod_collaborativefolders', $servicename));
        $form->display();
    }

    /**
     * Render information about a folder that had been shared successfully.
     * For teachers, also shows the permission management widget (US-4): for every user that has
     * a share of the folder, a form to change (or delete) the share's permissions.
     *
     * @param stdClass $group Group object containing ID and name
     * @param int $cmid Course module ID
     * @param string $foldername Chosen (and assumed) name of the folder
     * @param string $folderlink Link into ownCloud instance
     * @param string|null $warning (optional) warning message to display beside folder details
     * @param bool $isteacher (optional) whether the viewing user is a teacher
     * @param bool $systemclientcanshare (optional) whether a system client is connected
     * @param \mod_collaborativefolders\local\clients\system_folder_access|null $systemclient (optional) system client
     * @param \mod_collaborativefolders\local\clients\user_folder_access|null $userclient (optional) the viewer's own client
     * @return bool|string rendered template.
     * @throws moodle_exception
     */
    public function output_shared_folder($group, $cmid, $foldername, $folderlink, $warning = null, bool $isteacher = false,
            bool $systemclientcanshare = false, ?system_folder_access $systemclient = null, ?user_folder_access $userclient = null) {
        $solveproblemsurl = new \moodle_url('/mod/collaborativefolders/resetshare.php', [
                'id' => $cmid,
                'groupid' => $group->id,
                'sesskey' => sesskey(),
            ]);
        $solveproblems = html_writer::link(
            $solveproblemsurl,
            get_string('solveproblems', 'mod_collaborativefolders'),
            ['class' => 'btn']
        );
        $servicename = get_config('collaborativefolders', 'servicename');
        $openfolder = html_writer::link(
            $folderlink,
            get_string('openinowncloud', 'mod_collaborativefolders', $servicename),
            ['class' => 'btn btn-primary']
        );

        $groupfolderinfo = new \stdClass();
        $groupfolderinfo->foldername = $foldername;
        $groupfolderinfo->folderlink = $folderlink;
        $groupfolderinfo->group = $group;
        $groupfolderinfo->cmid = $cmid;
        $groupfolderinfo->solveproblems = $solveproblems;
        $groupfolderinfo->openfolder = $openfolder;
        $groupfolderinfo->icon = $this->render(new pix_icon('i/folder', get_string('folder', 'mod_collaborativefolders')));
        $groupfolderinfo->warning = $warning;
        $groupfolderinfo->servicename = get_config('collaborativefolders', 'servicename');

        // Permission management widget for teachers (US-4).
        $groupfolderinfo->permissions = $this->output_permissions_widget($group, $cmid, $isteacher, $systemclientcanshare, $systemclient);

        // File-granularity widget for teachers (US-4, file granularity): grant/change/remove
        // single file or sub-folder shares per student.
        $groupfolderinfo->fileshare = $this->output_fileshare_widget($group, $cmid, $isteacher, $systemclientcanshare);

        // Re-share widget for students (US-3).
        $groupfolderinfo->reshare = $this->output_reshare_widget($group, $cmid, $isteacher, $userclient);

        return $this->render_from_template('mod_collaborativefolders/groupfolderinfo', $groupfolderinfo);
    }

    /**
     * Render the US-3 re-share widget for students: the list of the user's own re-shares of
     * their folder (each with a form to change the permissions or delete the share) and a form
     * to add another student.
     *
     * Graceful degradation (all checked live against the remote system, no DB involved):
     * # Only rendered for students (never for teachers).
     * # Stage 1: the remote server must advertise the 'resharing' capability.
     * # Stage 2: the user's incoming share must exist (the widget renders in MANAGE MODE if
     *   the share lacks the share permission bit - e.g. after the teacher downgraded the
     *   user to read-only: the user can then still REMOVE their re-shares, but not add new
     *   ones or change their permissions - which NC would refuse anyway with 403).
     * If a check fails, an empty string is returned (the widget simply is not shown).
     *
     * @param stdClass $group Group object containing ID and name
     * @param int $cmid Course module ID
     * @param bool $isteacher whether the viewing user is a teacher
     * @param user_folder_access|null $userclient the viewer's own client
     * @return string Rendered widget (or empty string)
     */
    private function output_reshare_widget($group, int $cmid, bool $isteacher, ?user_folder_access $userclient): string {
        global $USER;

        if ($isteacher || $userclient === null || !$userclient->check_login()) {
            return '';
        }

        // Stage 1: server capability 'resharing' must be advertised.
        if (!$userclient->resharing_supported()) {
            return '';
        }

        // Stage 2: the user must hold the incoming share of this folder. The incoming share
        // also provides the actual NC folder name used for all re-share calls. Without the
        // share permission (bit 16) the widget renders in manage mode: existing re-shares can
        // be listed and REMOVED, but no new re-share can be created (NC refuses with 403).
        $incoming = $userclient->get_incoming_share();
        if ($incoming === null) {
            return '';
        }
        $canreshare = !!(((int)$incoming->permissions & 16) === 16);
        $folderpath = ltrim((string)$incoming->path, '/');

        $reshares = [];
        try {
            foreach ($userclient->get_reshares($folderpath) as $share) {
                $reshares[] = [
                    'username' => (string)$share->share_with,
                    'permissions' => (int)$share->permissions,
                    'manage' => $canreshare,
                    'form' => $this->render_reshare_form_html($cmid, $group->id, $folderpath,
                        's' . $share->id, (int)$share->id, (int)$share->permissions, [], $canreshare),
                ];
            }
        } catch (\moodle_exception $e) {
            // Listing failed (transient remote error): show the add form only.
        }

        // Recipients for the add form: the NC usernames of the other students that already have
        // access to this folder (from the local link records). The NC user directory is only
        // accessible to (sub)administrators, so a local list is the deterministic alternative.
        $recipients = $canreshare
            ? toolbox::get_reshare_recipients($cmid, $group->id, (int)$USER->id)
            : [];

        return $this->render_from_template('mod_collaborativefolders/reshare', [
            'canreshare' => $canreshare,
            'reshares' => $reshares,
            'addform' => $canreshare ? $this->render_reshare_form_html($cmid, $group->id, $folderpath, 'new', 0,
                0, $recipients) : '',
        ]);
    }

    /**
     * Render the US-3 re-share form as HTML (moodleform is not renderable; buffer its display()).
     *
     * @param int $cmid Course module ID
     * @param int $groupid Group ID (0 = course folder)
     * @param string $folderpath Actual NC folder name in the user's home (no leading '/')
     * @param string $formkey Distinguishes the several forms on one page
     * @param int $shareid 0 = new re-share, otherwise the id of the re-share to manage
     * @param int $currentpermissions Current permissions (manage form)
     * @param array $recipients NC usernames selectable as recipients (add form)
     * @param bool $canreshare Whether the user may (re)create/change re-shares (manage form: false = delete only)
     * @return string Rendered form HTML
     */
    private function render_reshare_form_html(int $cmid, int $groupid, string $folderpath, string $formkey,
            int $shareid, int $currentpermissions, array $recipients = [], bool $canreshare = true): string {
        $formaction = new \moodle_url('/mod/collaborativefolders/view.php', [
            'id' => $cmid,
            'groupid' => $groupid,
            'formkey' => $formkey,
            'shareid' => $shareid,
        ]);
        $form = new reshare_form($formaction, [
            'cmid' => $cmid,
            'groupid' => $groupid,
            'folderpath' => $folderpath,
            'formkey' => $formkey,
            'shareid' => $shareid,
            'currentpermissions' => $currentpermissions,
            'recipients' => $recipients,
            'canreshare' => $canreshare,
        ]);
        ob_start();
        $form->display();
        return (string)ob_get_clean();
    }

    /**
     * Render the permission management widget (US-4): for each user with a share of the folder,
     * a form to change the share's permissions (read-only, read/write, or delete).
     * Returns an empty string for non-teachers or if no system client is available.
     *
     * @param stdClass $group Group object containing ID and name
     * @param int $cmid Course module ID
     * @param bool $isteacher whether the viewing user is a teacher
     * @param bool $systemclientcanshare whether a system client is connected
     * @param system_folder_access|null $systemclient system client
     * @return string Rendered widget (or empty string)
     */
    private function output_permissions_widget($group, int $cmid, bool $isteacher, bool $systemclientcanshare, ?system_folder_access $systemclient): string {
        global $DB;

        if (!$isteacher || !$systemclientcanshare || $systemclient === null) {
            return '';
        }

        // List all user shares of the folder (from the local link records).
        $records = $DB->get_records('collaborativefolders_link', ['cmid' => $cmid, 'groupid' => $group->id], '', 'id, owncloudusername, link, permissions');
        $entries = [];
        foreach ($records as $record) {
            if (empty($record->owncloudusername)) {
                continue;
            }
            // Read the current permissions live from the share (falls back to the stored value).
            $share = $systemclient->get_existing_share($this->get_share_path($cmid, $group->id), (string)$record->owncloudusername);
            $permissions = $share !== null ? (int)$share->permissions
                : (array_key_exists('permissions', (array)$record) ? (int)$record->permissions
                    : \mod_collaborativefolders\event\share_permissions_changed::PERMISSIONS_ALL);
            $entries[] = [
                'username' => (string)$record->owncloudusername,
                'foldername' => (string)$record->link,
                'permissions' => $permissions,
                'form' => $this->render_permissions_form_html($cmid, $group->id, (string)$record->owncloudusername),
            ];
        }
        if (!$entries) {
            return '';
        }

        $templatecontext = [
            'entries' => $entries,
        ];
        return $this->render_from_template('mod_collaborativefolders/permissions', $templatecontext);
    }

    /**
     * Render the US-4 permissions form as HTML (moodleform is not renderable; buffer its display()).
     *
     * @param int $cmid Course module ID
     * @param int $groupid Group ID (0 = course folder)
     * @param string $username Receiving user of the share
     * @return string Rendered form HTML
     */
    private function render_permissions_form_html(int $cmid, int $groupid, string $username): string {
        $formaction = new \moodle_url('/mod/collaborativefolders/view.php', [
            'id' => $cmid,
            'groupid' => $groupid,
            'username' => $username,
        ]);
        $form = new permissions_form($formaction, [
            'cmid' => $cmid,
            'groupid' => $groupid,
            'username' => $username,
        ]);
        ob_start();
        $form->display();
        return (string)ob_get_clean();
    }

    /**
     * Render the US-4 file-granularity widget for teachers: per student, the list of
     * existing file shares (with per-share update/remove forms) and a form with the folder
     * tree picker to create new file/sub-folder shares (multi-select, per-path permission).
     * Returns an empty string for non-teachers or if no system client is available.
     *
     * @param stdClass $group Group object containing ID and name
     * @param int $cmid Course module ID
     * @param bool $isteacher whether the viewing user is a teacher
     * @param bool $systemclientcanshare whether a system client is connected
     * @return string Rendered widget (or empty string)
     */
    private function output_fileshare_widget($group, int $cmid, bool $isteacher, bool $systemclientcanshare): string {
        global $DB;

        if (!$isteacher || !$systemclientcanshare) {
            return '';
        }

        // The widget is shown per student that has a link record (a share of the folder).
        $records = $DB->get_records('collaborativefolders_link', ['cmid' => $cmid, 'groupid' => $group->id],
            '', 'id, owncloudusername, link');
        $entries = [];
        foreach ($records as $record) {
            if (empty($record->owncloudusername)) {
                continue;
            }
            $username = (string)$record->owncloudusername;

            // Existing file shares of this student for this (group) folder.
            $fileshares = $DB->get_records('collaborativefolders_fileshare',
                ['cmid' => $cmid, 'groupid' => $group->id, 'userid' => (int)$record->userid], 'timecreated ASC',
                'id, path, permissions, shareid');
            $shares = [];
            foreach ($fileshares as $fs) {
                $shares[] = [
                    'id' => (int)$fs->id,
                    'path' => (string)$fs->path,
                    'permissions' => (int)$fs->permissions,
                    'update' => $this->render_fileshare_manage_form_html($cmid, $group->id, $username, (int)$fs->id,
                        (int)$fs->permissions),
                    'remove' => $this->render_fileshare_remove_form_html($cmid, $group->id, $username, (int)$fs->id),
                ];
            }

            $entries[] = [
                'username' => $username,
                'shares' => $shares,
                'addform' => $this->render_fileshare_form_html($cmid, $group->id, $username),
            ];
        }
        if (!$entries) {
            return '';
        }

        return $this->render_from_template('mod_collaborativefolders/fileshare', [
            'entries' => $entries,
        ]);
    }

    /**
     * Render the US-4 file-share add form (tree picker) as HTML.
     *
     * @param int $cmid Course module ID
     * @param int $groupid Group ID (0 = course folder)
     * @param string $username Recipient's NC username
     * @return string Rendered form HTML
     */
    private function render_fileshare_form_html(int $cmid, int $groupid, string $username): string {
        $formaction = new \moodle_url('/mod/collaborativefolders/fileshare.php', [
            'id' => $cmid,
            'groupid' => $groupid,
        ]);
        $form = new fileshare_form($formaction, [
            'cmid' => $cmid,
            'groupid' => $groupid,
            'username' => $username,
        ]);
        ob_start();
        $form->display();
        return (string)ob_get_clean();
    }

    /**
     * Render a plain HTML form that changes the permissions of one tracked file share
     * (POST to fileshare.php, action=update).
     *
     * @param int $cmid Course module ID
     * @param int $groupid Group ID (0 = course folder)
     * @param string $username Recipient's NC username
     * @param int $rowid Id of the fileshare tracking row
     * @param int $currentpermissions Current permissions (1 or 3)
     * @return string Rendered form HTML
     */
    private function render_fileshare_manage_form_html(int $cmid, int $groupid, string $username, int $rowid,
            int $currentpermissions): string {
        $action = new \moodle_url('/mod/collaborativefolders/fileshare.php', [
            'id' => $cmid,
            'groupid' => $groupid,
            'username' => $username,
            'action' => 'update',
            'shareid' => $rowid,
        ]);
        $formid = 'fileshare-update-' . $rowid;
        $html = html_writer::start_tag('form', [
            'method' => 'post',
            'action' => $action->out(false),
            'id' => $formid,
            'class' => 'd-inline',
        ]);
        $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        $options = [
            1 => get_string('permissions_readonly', 'mod_collaborativefolders'),
            3 => get_string('permissions_readwrite', 'mod_collaborativefolders'),
        ];
        $html .= html_writer::select($options, 'perm', $currentpermissions, false, ['class' => 'custom-select custom-select-sm form-control form-control-sm']);
        $html .= html_writer::empty_tag('input', [
            'type' => 'submit', 'value' => get_string('btnapplypermissions', 'mod_collaborativefolders'),
            'class' => 'btn btn-sm btn-secondary',
        ]);
        $html .= html_writer::end_tag('form');
        return $html;
    }

    /**
     * Render a plain HTML form that deletes one tracked file share (POST to fileshare.php,
     * action=remove).
     *
     * @param int $cmid Course module ID
     * @param int $groupid Group ID (0 = course folder)
     * @param string $username Recipient's NC username
     * @param int $rowid Id of the fileshare tracking row
     * @return string Rendered form HTML
     */
    private function render_fileshare_remove_form_html(int $cmid, int $groupid, string $username, int $rowid): string {
        $action = new \moodle_url('/mod/collaborativefolders/fileshare.php', [
            'id' => $cmid,
            'groupid' => $groupid,
            'username' => $username,
            'action' => 'remove',
            'shareid' => $rowid,
        ]);
        $html = html_writer::start_tag('form', [
            'method' => 'post',
            'action' => $action->out(false),
            'id' => 'fileshare-remove-' . $rowid,
            'class' => 'd-inline',
        ]);
        $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        $html .= html_writer::empty_tag('input', [
            'type' => 'submit', 'value' => get_string('fileshare_btnremove', 'mod_collaborativefolders'),
            'class' => 'btn btn-sm btn-outline-danger',
        ]);
        $html .= html_writer::end_tag('form');
        return $html;
    }

    /**
     * Compute the system-side path of the (group) folder of a course module.
     * @param int $cmid Course module ID
     * @param int $groupid Group ID (0 = course folder)
     * @return string
     */
    private function get_share_path(int $cmid, int $groupid): string {
        $sharepath = toolbox::get_base_path($cmid);
        if ($groupid !== 0) {
            $sharepath .= '/' . toolbox::get_group_folder($groupid);
        }
        return $sharepath;
    }
}
