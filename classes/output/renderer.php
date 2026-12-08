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

        // Unified access widget for teachers (US-4 + file granularity): grant folder and/or
        // file access in one form + overview of the current access.
        $groupfolderinfo->access = $this->output_access_widget($group, $cmid, $isteacher, $systemclientcanshare, $systemclient);

        // Re-share widget for students (US-3).
        $groupfolderinfo->reshare = $this->output_reshare_widget($group, $cmid, $isteacher, $userclient);

        return $this->render_from_template('mod_collaborativefolders/groupfolderinfo', $groupfolderinfo);
    }

    /**
     * Render the unified US-4 access widget for teachers: (1) the grant form (user
     * checkboxes + item tree with the 'whole folder' row, per-item permissions) and
     * (2) the table of current accesses (folder share per user + file shares, each with
     * a remove form). Returns an empty string for non-teachers or without a system client.
     *
     * @param stdClass $group Group object containing ID and name
     * @param int $cmid Course module ID
     * @param bool $isteacher whether the viewing user is a teacher
     * @param bool $systemclientcanshare whether a system client is connected
     * @param system_folder_access|null $systemclient system client
     * @return string Rendered widget (or empty string)
     */
    private function output_access_widget($group, int $cmid, bool $isteacher, bool $systemclientcanshare,
            ?system_folder_access $systemclient): string {
        global $DB;

        if (!$isteacher || !$systemclientcanshare || $systemclient === null) {
            return '';
        }

        // Users selectable in the grant form: everyone with a link record of this folder
        // (NC username + Moodle user id, for the autocomplete user picker).
        $records = $DB->get_records('collaborativefolders_link', ['cmid' => $cmid, 'groupid' => $group->id],
            'id ASC', 'id, userid, owncloudusername, link, permissions');
        if (!$records) {
            return '';
        }
        $users = [];
        // Moodle users of this folder, for the autocomplete picker (name + id).
        $linkeduserids = array_unique(array_filter(array_map(static fn($r) => (int)$r->userid, array_values($records))));
        $moodusers = $linkeduserids
            ? $DB->get_records_sql(
                'SELECT * FROM {user} WHERE id IN (' . implode(',', array_map('intval', $linkeduserids)) . ')',
                []
            )
            : [];
        $picker = [];
        $users = [];
        $current = [];
        // ALL direct folder shares in ONE OCS call (one per page load, not one per user).
        $foldershares = $systemclient->get_folder_shares($this->get_share_path($cmid, $group->id));
        // ALL tracked file shares of the folder in ONE query, keyed by recipient user id.
        $fileshares = $DB->get_records('collaborativefolders_fileshare',
            ['cmid' => $cmid, 'groupid' => $group->id], 'path ASC', 'id, userid, path, permissions, shareid');
        $filesharesbyuser = [];
        foreach ($fileshares as $fs) {
            $filesharesbyuser[(int)$fs->userid][] = $fs;
        }
        foreach ($records as $record) {
            if (empty($record->owncloudusername)) {
                continue;
            }
            $username = (string)$record->owncloudusername;
            $users[] = $username;
            $mu = $moodusers[(int)$record->userid] ?? null;
            $fullname = $mu ? fullname($mu)
                : get_string('fileshare_userunconnected', 'mod_collaborativefolders', $username);
            $picker[] = [
                'id' => (int)$record->userid,
                'label' => $fullname,
                'hasnc' => true,
            ];

            // Folder share row: live permissions straight from the OCS share listing. The
            // link table row is display metadata (name/NC username) only - never a source
            // for permissions: a stale row must not render as an access (the OCS listing
            // is the single source of truth; S30: a user whose direct share was removed
            // must not show up with the old stored permissions).
            $share = $foldershares[$username] ?? null;
            $folderperm = $share !== null ? (int)$share->permissions : 0;

            $files = [];
            foreach ($filesharesbyuser[(int)$record->userid] ?? [] as $fs) {
                // A file share can never grant MORE than the folder level (NC permissions are
                // the union of all shares): display + offer the effective level.
                $effperm = (int)$fs->permissions;
                if ($folderperm === 1) {
                    $effperm = 1;
                }
                $files[] = [
                    'path' => (string)$fs->path,
                    'permissions' => $effperm,
                    'permoptions' => $this->access_perm_select_html($cmid, $group->id, $username, 'file', (int)$fs->id, $effperm),
                ];
            }

            // The current-access list only shows users that ACTUALLY hold a DIRECT access
            // (folder share or at least one file share). In a 200-participant course
            // listing every linked account would be 200 "No access" rows; those users
            // belong in the grant form above instead. Users reached only via another
            // student's re-share hold no direct access and are not listed here either.
            if ($share === null && $files === []) {
                continue;
            }

            $current[] = [
                'rowid' => 'cfs' . substr(md5((string)$record->userid . '|' . $cmid . '|' . $group->id), 0, 8),
                'username' => $username,
                'fullname' => $fullname,
                'folderperm' => $folderperm,
                'folderpermoptions' => $this->access_perm_select_html($cmid, $group->id, $username, 'folder', 0, $folderperm),
                'files' => $files,
                'filecount' => count($files),
            ];
        }
        if (!$users) {
            return '';
        }
        usort($current, static fn($a, $b) => strcmp((string)$a['fullname'], (string)$b['fullname']));

        // Client-side name filter for the current-access rows (large courses).
        $this->page->requires->js_call_amd('mod_collaborativefolders/accessfilter', 'init', [
            'containerid' => 'collabfolders-access',
            'strings' => [
                'filternone' => get_string('access_filternone', 'mod_collaborativefolders'),
            ],
        ]);

        return $this->render_from_template('mod_collaborativefolders/access', [
            'grantform' => $this->render_fileshare_form_html($cmid, $group->id, $users, $picker),
            'current' => $current,
            'hascurrent' => !empty($current),
            'currentcount' => count($current),
        ]);
    }

    /**
     * Render the inline permission select for one current access (folder share or one
     * tracked file share). The select AUTOSUBMITS on change (core pattern for compact
     * single-control rows - no separate apply button): value 0 removes the access
     * (the handler treats 0 as a deletion), any other value updates the permission.
     *
     * @param int $cmid Course module ID.
     * @param int $groupid Group ID (0 = course folder).
     * @param string $username Recipient's NC username.
     * @param string $sharetype 'folder' or 'file'.
     * @param int $rowid Fileshare tracking row id (0 for folder shares).
     * @param int $selected Currently selected permission.
     * @return string Rendered <form> containing the auto-submitting select (HTML).
     */
    private function access_perm_select_html(int $cmid, int $groupid, string $username, string $sharetype,
            int $rowid, int $selected): string {
        $action = new \moodle_url('/mod/collaborativefolders/fileshare.php', [
            'id' => $cmid,
            'groupid' => $groupid,
            'username' => $username,
            'action' => 'update',
            'sharetype' => $sharetype,
            'shareid' => $rowid,
        ]);
        if ($sharetype === 'folder') {
            $permoptions = [
                1 => get_string('permissions_readonly', 'mod_collaborativefolders'),
                15 => get_string('permissions_readwrite', 'mod_collaborativefolders'),
                31 => get_string('permissions_all', 'mod_collaborativefolders'),
            ];
        } else {
            $permoptions = [
                1 => get_string('permissions_readonly', 'mod_collaborativefolders'),
                3 => get_string('permissions_readwrite', 'mod_collaborativefolders'),
            ];
        }
        // Keep a non-standard live value selectable (rendered as its raw label).
        if (!array_key_exists($selected, $permoptions) && $selected !== 0) {
            $permoptions[$selected] = $this->permission_label($selected);
        }
        $permoptions[0] = get_string('fileshare_removeaccess', 'mod_collaborativefolders');
        $html = html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        $html .= html_writer::select($permoptions, 'perm', $selected, false,
            ['class' => 'form-select form-select-sm w-auto cf-permselect']);
        return html_writer::start_tag('form', [
            'method' => 'post',
            'action' => $action->out(false),
            'class' => 'd-inline',
            'data-autosubmit' => '1',
        ]) . $html . html_writer::end_tag('form');
    }

    /**
     * Permission label for a bitmask (folder or file context).
     * @param int $perm
     * @return string
     */
    private function permission_label(int $perm): string {
        switch ($perm) {
            case 0:
                return get_string('permissions_none', 'mod_collaborativefolders');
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

    /**
     * Render the grant form (fileshare_form, action=add) as HTML.
     *
     * @param int $cmid Course module ID
     * @param int $groupid Group ID (0 = course folder)
     * @param string[] $users NC usernames selectable as recipients
     * @param array[] $picker Moodle users (id/label/hasnc) for the autocomplete user picker
     * @return string Rendered form HTML
     */
    private function render_fileshare_form_html(int $cmid, int $groupid, array $users, array $picker = []): string {
        $formaction = new \moodle_url('/mod/collaborativefolders/fileshare.php', [
            'id' => $cmid,
            'groupid' => $groupid,
        ]);
        $form = new fileshare_form($formaction, [
            'cmid' => $cmid,
            'groupid' => $groupid,
            'users' => $users,
            'picker' => $picker,
        ]);
        ob_start();
        $form->display();
        return (string)ob_get_clean();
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
        global $USER, $DB;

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
        $folderdisplay = basename($folderpath);

        // ONE combined list (S30): all of the user's own re-shares of the folder AND of
        // files/sub-folders inside it (get_shares?reshares=true lists exactly the shares
        // initiated by the current user; the incoming share is not included). Rows are
        // enriched with the tracking data (the remote path of a file re-share is NOT
        // folder-relative - e.g. a file re-share shows as just the file name - so the
        // display path comes from the tracking table when available).
        $rows = [];
        try {
            $shares = $userclient->get_own_reshares();
            // Only re-shares of THIS folder (or items inside it) belong to this widget.
            $prefix = $folderpath . '/';
            $tracked = $DB->get_records('collaborativefolders_reshare', [
                'cmid' => $cmid, 'groupid' => $group->id, 'userid' => (int)$USER->id,
            ]);
            $trackedbyshareid = [];
            foreach ($tracked as $t) {
                $trackedbyshareid[(int)$t->shareid] = $t;
            }
            foreach ($shares as $share) {
                $remoteitem = ltrim((string)$share->path, '/');
                $isfile = ((string)$share->item_type === 'file');
                if ($isfile) {
                    // NOTE (verified on NC 34): a FILE re-share's remote path is relative to
                    // the file's PARENT folder ('test_d.txt', not 'mod_collaborativefolders/
                    // test_d.txt'), so it cannot be recognised from the path alone. File
                    // re-shares belong here only when tracked (plugin-created).
                    if (!isset($trackedbyshareid[(int)$share->id])) {
                        continue;
                    }
                } else if ($remoteitem !== $folderpath && strpos($remoteitem, $prefix) !== 0) {
                    // Folder re-share of something outside this widget (or an unrelated
                    // folder): not shown here.
                    continue;
                }
                $t = $trackedbyshareid[(int)$share->id] ?? null;
                if ($t !== null) {
                    $display = ($t->path === null || $t->path === '') ? $folderdisplay : (string)$t->path;
                } else if ($remoteitem === $folderpath) {
                    $display = $folderdisplay;
                } else {
                    // Untracked sub-folder re-share: show the remote name.
                    $display = basename($remoteitem);
                }
                $rows[] = [
                    'rowid' => 'cfr' . substr(md5((int)$share->id . '|' . $cmid . '|' . $group->id), 0, 8),
                    'shareid' => (int)$share->id,
                    'display' => $display,
                    'isfile' => $isfile,
                    'fullname' => ((string)$share->displayname_with) !== ''
                        ? (string)$share->displayname_with
                        : (string)$share->share_with,
                    'permissions' => (int)$share->permissions,
                    'manage' => $canreshare,
                    'form' => $this->render_reshare_manage_select($cmid, $group->id, (int)$share->id,
                        (int)$share->permissions, $isfile, $canreshare),
                ];
            }
        } catch (\moodle_exception $e) {
            // Listing failed (transient remote error): show the add form only.
        }
        usort($rows, static fn($a, $b) => strcmp((string)$a['display'], (string)$b['display']));

        // Client-side name filter + auto-submit wiring for the combined re-share list
        // (same pattern as the US-4 access widget; large courses: several re-share rows).
        $this->page->requires->js_call_amd('mod_collaborativefolders/accessfilter', 'initreshare', [
            'containerid' => 'collabfolders-reshare',
            'strings' => [
                'filternone' => get_string('access_filternone', 'mod_collaborativefolders'),
            ],
        ]);

        // Recipients for the add form: the NC usernames of the other students that already have
        // access to this folder (from the local link records). The NC user directory is only
        // accessible to (sub)administrators, so a local list is the deterministic alternative.
        $recipients = $canreshare
            ? toolbox::get_reshare_recipients($cmid, $group->id, (int)$USER->id)
            : [];

        return $this->render_from_template('mod_collaborativefolders/reshare', [
            'canreshare' => $canreshare,
            'rows' => $rows,
            'hasrows' => !empty($rows),
            'rowcount' => count($rows),
            'addform' => $canreshare ? $this->render_reshare_form_html($cmid, $group->id, $folderpath, 'new', 0,
                0, $recipients) : '',
        ]);
    }

    /**
     * Render the auto-submitting permission select of ONE row of the combined re-share
     * list (same pattern as the US-4 current-access table: 0 = "remove access", any
     * other value updates; the filter JS wires change -> submit on the form).
     *
     * @param int $cmid Course module ID.
     * @param int $groupid Group ID (0 = course folder).
     * @param int $shareid NC share id of the re-share.
     * @param int $current Current permissions of the re-share.
     * @param bool $isfile File (1/3) or folder/sub-folder (1/15) re-share.
     * @param bool $canreshare Manage mode: false = only "Remove access" offered.
     * @return string Rendered <form> containing the auto-submitting select (HTML).
     */
    private function render_reshare_manage_select(int $cmid, int $groupid, int $shareid, int $current,
            bool $isfile, bool $canreshare): string {
        $formkey = 's' . $shareid;
        $action = new \moodle_url('/mod/collaborativefolders/view.php', [
            'id' => $cmid,
            'groupid' => $groupid,
            'formkey' => $formkey,
            'shareid' => $shareid,
        ]);
        $permoptions = [];
        if ($canreshare) {
            if ($isfile) {
                $permoptions = [
                    1 => get_string('permissions_readonly', 'mod_collaborativefolders'),
                    3 => get_string('permissions_readwrite', 'mod_collaborativefolders'),
                ];
            } else {
                $permoptions = [
                    15 => get_string('permissions_readwrite', 'mod_collaborativefolders'),
                    1 => get_string('permissions_readonly', 'mod_collaborativefolders'),
                ];
            }
            // Keep a non-standard live value selectable (rendered as its raw label).
            if (!array_key_exists($current, $permoptions) && $current !== 0) {
                $permoptions[$current] = (string)$current;
            }
        }
        $permoptions[0] = get_string('fileshare_removeaccess', 'mod_collaborativefolders');
        $selected = $canreshare ? $current : 0;
        // The select posts the moodleform protocol of the matching manage form (the same
        // QuickForm is re-instantiated server-side in handle_reshare_submission): the form
        // marker (_qf__) plus the hidden fields and the 'permissions' value.
        $identifier = 'mod_collaborativefolders_reshare_' . $groupid . '_' . $formkey;
        $html = \core\output\html_writer::empty_tag('input', ['type' => 'hidden', 'name' => '_qf__' . $identifier, 'value' => '1']);
        $html .= \core\output\html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'groupid', 'value' => (string)$groupid]);
        $html .= \core\output\html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'formkey', 'value' => $formkey]);
        $html .= \core\output\html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'shareid', 'value' => (string)$shareid]);
        $html .= \core\output\html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        $html .= \core\output\html_writer::select($permoptions, 'permissions', $selected, false,
            ['class' => 'form-select form-select-sm w-auto cf-permselect']);
        return \core\output\html_writer::start_tag('form', [
            'method' => 'post',
            'action' => $action->out(false),
            'class' => 'd-inline',
            'data-autosubmit' => '1',
        ]) . $html . \core\output\html_writer::end_tag('form');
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
        // The ADD form posts to reshare.php (the paths[]/perms[] tree rows are not part of
        // the moodleform element list); manage forms post back to view.php as before.
        if ($shareid === 0) {
            $formaction = new \moodle_url('/mod/collaborativefolders/reshare.php', [
                'id' => $cmid,
                'groupid' => $groupid,
                'formkey' => $formkey,
            ]);
        } else {
            $formaction = new \moodle_url('/mod/collaborativefolders/view.php', [
                'id' => $cmid,
                'groupid' => $groupid,
                'formkey' => $formkey,
                'shareid' => $shareid,
            ]);
        }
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
