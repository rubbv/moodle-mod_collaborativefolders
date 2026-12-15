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
//

/**
 * Controller for view.php
 *
 * @package    mod_collaborativefolders
 * @copyright  2017 Jan Dageförde (Learnweb, University of Münster)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_collaborativefolders;

use mod_collaborativefolders\local\clients\system_folder_access;
use mod_collaborativefolders\local\clients\user_folder_access;
use mod_collaborativefolders\local\sharing\share_failed_exception;
use mod_collaborativefolders\local\sharing\share_not_found_exception;
use mod_collaborativefolders\local\sharing\share_exists_exception;
use mod_collaborativefolders\output\statusinfo;
use mod_collaborativefolders\output\renderer;

/**
 * Controller for view.php
 *
 * @package    mod_collaborativefolders
 * @copyright  2017 Jan Dageförde (Learnweb, University of Münster)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class view_controller {
    /**
     * Handle an incoming request
     *
     * @param \stdClass $collaborativefolder Collaborativefolder instance
     * @param \cm_info $cm Corresponding course module
     * @param \context_module $context Module context
     * @param mod_collaborativefolders\output\renderer $renderer Plugin-specific renderer
     */
    public static function handle_request(
        $collaborativefolder,
        \cm_info $cm,
        \context_module $context,
        renderer $renderer
    ) {
        global $OUTPUT;

        \mod_collaborativefolders\toolbox::coursemodule_viewed($context, $cm);

        // Check whether viewer is considered as non-student, because their access may be restricted. Admin override is ignored.
        // Note: This is a restriction, not a capability. Don't use for deciding what someone MAY do, consider as MAY NOT instead.
        $isteacher = has_capability('mod/collaborativefolders:isteacher', $context, null, false);

        $statusinfo = self::get_instance_status($collaborativefolder, $cm, $isteacher);
        $userfolders = self::obtain_folders($statusinfo, $cm, $isteacher);
        try {
            $userclient = new user_folder_access(new \moodle_url('/mod/collaborativefolders/authorise.php', [
                    'action' => 'login',
                    'id' => $cm->id,
                    'sesskey' => sesskey(),
                ]));
        } catch (configuration_exception $e) {
            $userclient = null;
        }
        try {
            $systemclient = new system_folder_access();
        } catch (configuration_exception $e) {
            $systemclient = null;
        }

        if ($systemclient !== null) {
            // If a folder form (that is inside $userfolders) is submitted, validate it and maybe create the share.
            // Redirects to self if something interesting has happened.
            self::handle_folder_form_submitted($userfolders, $cm, $userclient, $systemclient, $context);
        }

        // If a re-share form is submitted, (de)create a student's re-share of their folder (US-3).
        // The (nullable) system client is needed for the heal path of stale re-shares.
        if ($userclient !== null) {
            self::handle_reshare_submission($cm, $context, $isteacher, $userclient, $systemclient);
        }

        // Start output.
        echo $OUTPUT->header();
        echo $OUTPUT->heading(get_string('activityoverview', 'mod_collaborativefolders'));
        if (!empty($collaborativefolder->intro)) {
            echo $OUTPUT->box(format_module_intro('collaborativefolders', $collaborativefolder, $cm->id), 'generalbox', 'intro');
        }

        // Show notice if the plugin is not configured correctly.
        if ($userclient === null) {
            echo $renderer->render_widget_misconfiguration();
            echo $OUTPUT->footer();
            return;
        }

        // Show notice if there is a general problem with the system account.
        // Show to someone who can add/configure this instance (i.e. teachers).
        if ($systemclient === null && has_capability('mod/collaborativefolders:addinstance', $context)) {
            echo $renderer->render_widget_nosystemconnection();
        }

        // Show status info table.
        echo $renderer->render($statusinfo);

        // Login / logout form.
        $servicename = get_config('collaborativefolders', 'servicename');
        echo $OUTPUT->heading(get_string('remotesystem', 'mod_collaborativefolders', $servicename), 3);
        if ($userclient->check_login()) {
            $username = $userclient->get_username();
            echo $renderer->render(new \single_button(
                new \moodle_url('/mod/collaborativefolders/authorise.php', [
                    'action' => 'logout',
                    'id' => $cm->id,
                    'sesskey' => sesskey(),
                ]),
                get_string('btnlogout', 'mod_collaborativefolders', $username)
            ));
        } else {
            echo $renderer->render_widget_login($userclient->get_login_url());
        }

        // Interaction with instance.
        if ($userclient->check_login()) {
            echo $OUTPUT->heading(get_string('accessfolders', 'mod_collaborativefolders'), 3);
                echo self::share_and_view_folders(
                    $cm,
                    $userfolders,
                    $statusinfo,
                    $renderer,
                    $isteacher,
                    $systemclient !== null,
                    $userclient,
                    $systemclient
                );
        }

        echo $OUTPUT->footer();
    }

    /**
     * Aggregate information about the current instance. Focus on information that is relevant to the current user.
     *
     * @param \stdClass $collaborativefolder Collaborativefolder instance
     * @param \cm_info $cm Corresponding course module
     * @param bool $asteacher Assume a teacher's perspective (additional output).
     * @return statusinfo
     */
    private static function get_instance_status($collaborativefolder, \cm_info $cm, $asteacher) {
        global $USER;

        // Check if folders are per-group.
        $groupmode = groups_get_activity_groupmode($cm) != 0;

        $groups = [];
        // If in groupmode, find out which groups are relevant (own groups, except if teacher, then all groups).
        if ($groupmode) {
            if ($asteacher) {
                $groups = groups_get_all_groups($cm->course, 0, $cm->groupingid);
            } else {
                $groups = groups_get_all_groups($cm->course, $USER->id, $cm->groupingid);
            }
        }

        // Determine whether teachers may also access the share.
        $teachermayaccess = $collaborativefolder->teacher;

        return new statusinfo($teachermayaccess, $groupmode, $groups);
    }

    /**
     * Render the view that is used for interactions with folders. Per applicable folder:
     * # Defining a user-local name and generating a share
     * # Display the selected name, a link, and a button for problem solving (aka re-share).
     *
     * @param cm_info $cm Course module info
     * @param array $folderforms list of folder forms
     * @param statusinfo $statusinfo status information
     * @param mod_collaborativefolders\output\renderer $renderer plugin renderer
     * @param bool $isteacher true if the viewing user is a teacher
     * @param bool $systemclientcanshare true if there is a connected system account that could create a share
     * @param user_folder_access $userclient connected client for the current user.
     * @param system_folder_access|null $systemclient connected system client (for the US-4 permissions widget)
     * @return string Rendered view
     */
    private static function share_and_view_folders(
        \cm_info $cm,
        $folderforms,
        statusinfo $statusinfo,
        renderer $renderer,
        bool $isteacher,
        bool $systemclientcanshare,
        user_folder_access $userclient,
        ?system_folder_access $systemclient = null
    ) {
        global $USER;

        if ($isteacher && !$statusinfo->teachermayaccess) {
            return $renderer->render_widget_teachermaynotaccess();
        }

        $out = '';

        // Counter for sharing forms that were suppressed because no sysaccount was connected.
        $sharessuppressed = 0;
        $currentusername = $userclient->get_username();

        // Per group/folder: Either define user-local name or access share.
        if (!$folderforms) {
            return $renderer->render_widget_nogroups();
        }

        foreach ($folderforms as $groupid => $form) {
            $link = $userclient->get_link($cm->id, $groupid, $USER->id);
            $group = $groupid === 0 ? toolbox::fake_course_group($cm->get_course()->shortname) : $statusinfo->groups[$groupid];
            // S30: a stored link alone is not an access - if the incoming share of the
            // folder is gone (e.g. the teacher removed the student's access), the old
            // "already been shared" block with a dead link would render (stale link table).
            // Treat that like "no share yet": show the name form so the student can create
            // a fresh share (or see the access-revocation instead of a broken link).
            $hasliveaccess = false;
            if (!empty($link->link)) {
                try {
                    $hasliveaccess = $userclient->get_incoming_share() !== null;
                } catch (\moodle_exception $e) {
                    $hasliveaccess = false;
                }
            }
            if (!$hasliveaccess) {
                // User does not have a share yet; create it now.
                // Show notice if there is a general problem with the system account (and skip form).
                if (!$systemclientcanshare) {
                    $sharessuppressed++;
                    continue;
                }

                // Show form to define user-local name.
                $renderer->output_name_form($group, $form);
            } else {
                // XOR Access share.
                $warning = null;
                if ($link->owncloudusername && $currentusername !== $link->owncloudusername) {
                    $info = (object)['current' => $currentusername, 'link' => $link->owncloudusername];
                    $warning = get_string('namemismatch', 'mod_collaborativefolders', $info);
                }
                $out .= $renderer->output_shared_folder(
                    $group,
                    $cm->id,
                    $link->link,
                    $userclient->link_from_foldername($link->link),
                    $warning,
                    $isteacher,
                    $systemclientcanshare,
                    $systemclient,
                    $userclient
                );
            }
        }

        // Show notice if there is a general problem with the system account.
        if ($sharessuppressed > 0) {
            $out .= $renderer->render_widget_noconnection_suppressed_share($sharessuppressed);
        }

        return $out;
    }

    /**
     * Obtain the folders.
     * @param statusinfo $statusinfo status information.
     * @param cm_info $cm course module information
     * @param bool $isteacher whether a teacher
     */
    private static function obtain_folders(statusinfo $statusinfo, \cm_info $cm, bool $isteacher) {
        // Get applicable groups from $statusinfo.
        if ($isteacher && !$statusinfo->teachermayaccess) {
            // Refuse access for teacher because user config says so.
            return [];
        }

        if ($isteacher || !$statusinfo->groupmode) {
            // One folder for the entire course.
            $fakegroup = toolbox::fake_course_group($cm->get_course()->shortname);
            $folders = [$fakegroup];
        } else {
            // Student; one folder per applicable group.
            $folders = $statusinfo->groups;
        }

        $forms = [];
        // Per group: Either define user-local name or access share.
        foreach ($folders as $f) {
            $form = new name_form(qualified_me(), [
                    'id' => $f->id,
                    'namefield' => sprintf("%s (%s)", $cm->name, $f->name),
                ]);
            $forms[$f->id] = $form;
        }
        return $forms;
    }

    /**
     * Apply a folder-level access change for one user (US-4 core logic, shared by the view.php
     * permissions form and fileshare.php): create/update/delete the OCS folder share, update
     * the link record, sync the student's re-shares (US-3) and file shares (file granularity)
     * and trigger the event. Does NOT redirect - the caller decides the notification.
     *
     * @param int $cmid Course module ID.
     * @param int $groupid Group ID (0 = course folder).
     * @param string $username NC/SciEbo username of the user.
     * @param int $permlevel New permission level (0=delete, 1=read, 15=read/write, 31=all).
     * @param system_folder_access $systemclient Connected system client.
     * @param \context_module $context Context of the course module.
     * @return array|false ['ok' => true, 'syncfailed' => int, 'synctext' => string] on success,
     *         false if the remote system refused or an unexpected error occurred (state left
     *         as it was).
     */
    public static function apply_folder_share(int $cmid, int $groupid, string $username, int $permlevel,
            system_folder_access $systemclient, \context_module $context) {
        global $DB;

        $cm = get_coursemodule_from_id('collaborativefolders', $cmid);
        if (!$cm) {
            return false;
        }

        $sharepath = toolbox::get_base_path($cmid);
        if ($groupid !== 0) {
            $sharepath .= '/' . toolbox::get_group_folder($groupid);
        }

        $linkrec = $DB->get_record('collaborativefolders_link', ['cmid' => $cmid, 'groupid' => $groupid,
            'owncloudusername' => $username]);

        try {
            if ($permlevel === 0) {
                // Delete the share entirely.
                $systemclient->delete_share($sharepath, $username);
            } else if ($systemclient->get_existing_share($sharepath, $username) !== null) {
                $systemclient->update_share_permissions($sharepath, $username, $permlevel);
            } else {
                // No active share (e.g. access was removed earlier): create it fresh.
                $chosenname = $linkrec && !empty($linkrec->link) ? (string)$linkrec->link : $username;
                $systemclient->generate_share($sharepath, $username, $chosenname, $permlevel);
            }
        } catch (share_failed_exception $e) {
            if ($permlevel === 0) {
                // Nothing to fall back to for deletions.
                return false;
            }
            // Fallback: the remote state does not match what the operation expected (share missing
            // or permission change refused, e.g. downgrading below the minimum). Reconcile: drop the
            // share if it exists, then recreate it with the new permissions; files remain in the folder.
            try {
                $chosenname = $linkrec && !empty($linkrec->link) ? (string)$linkrec->link : $username;
                if ($systemclient->get_existing_share($sharepath, $username) !== null) {
                    $systemclient->delete_share($sharepath, $username);
                }
                $systemclient->generate_share($sharepath, $username, $chosenname, $permlevel);
            } catch (\moodle_exception $e2) {
                return false;
            }
        } catch (\moodle_exception $e) {
            // Unexpected error (e.g. share not found for a deletion): keep the old state.
            return false;
        }

        // Update the link record (permissions and share id).
        if ($linkrec) {
            $DB->set_field('collaborativefolders_link', 'permissions', $permlevel, ['id' => $linkrec->id]);
        }

        // Keep the student's own re-shares (US-3) consistent with the new permission level. NC
        // does not cascade a permission change or removal of a user's share to the user's
        // re-shares - without this sync, recipients would keep the student's old rights after
        // a downgrade, and a full removal would leave orphaned re-shares behind.
        $syncfailed = 0;
        if ($linkrec) {
            $syncfailed = self::sync_student_reshares($cm->id, $groupid, (int)$linkrec->userid, $permlevel, $systemclient);
        }

        // Keep the direct file/sub-folder shares (US-4, file granularity) consistent as well:
        // S25 finding P3 - file shares of the owner do NOT become orphans when the folder share
        // is removed, so the recipient would keep access to them. Removal must delete them too;
        // a downgrade must not leave file shares that grant more than the new folder level.
        if ($linkrec) {
            $syncfailed += self::sync_student_fileshares($cm->id, $groupid, (int)$linkrec->userid, $permlevel, $systemclient);
        }
        $synctext = $syncfailed > 0 ? ' ' . get_string('permission_sync_failed', 'mod_collaborativefolders') : '';

        $event = \mod_collaborativefolders\event\share_permissions_changed::create([
            'context' => $context,
            'objectid' => $cm->instance,
            'other' => [
                'cmid' => $cm->id,
                'groupid' => $groupid,
                'username' => $username,
                'permissions' => $permlevel,
            ],
        ]);
        $event->trigger();

        return ['ok' => true, 'syncfailed' => $syncfailed, 'synctext' => $synctext];
    }

    /**
     * Sync a student's own re-shares (US-3) with the student's new permission level (US-4).
     * NC keeps a student's re-shares when the student's own share of the folder is changed or
     * removed, so the plugin maintains them via the system account (the owner of the folder,
     * which is allowed to delete/update those shares - verified on dev NC 34.0.5):
     * - level 0 (access removed): ALL of the student's re-shares are deleted - the folder
     *   re-share AND every file/sub-folder re-share (S30: file shares of the initiator never
     *   become orphans, S25 P3, so a recipient would keep access via them);
     * - level below the share bit (1 read-only / 15 read+write): every re-share that GRANTS
     *   MORE than the student may now keep is deleted; re-shares granting no more than the new
     *   level are kept (a file re-share at 3 stays when the student drops to 15, a sub-folder
     *   re-share at 15 stays too). PUT-clamping is impossible on NC 34: the system account may
     *   update a user's re-share via OCS PUT only while the user still holds the share bit
     *   (bit 16), and delete+recreate as system account would change the share's owner
     *   (uid_owner -> sysaccount), dropping it from the student's re-share list (S30, verified
     *   dev NC 34.0.5);
     * - level with the share bit (31): the student's re-shares stay as the student chose them.
     * Failures of single shares do not abort the main operation; they are reported (the DB
     * records are kept so a later sync can retry).
     *
     * @param int $cmid Course module ID.
     * @param int $groupid Group ID (0 = course folder).
     * @param int $userid Moodle user id of the student whose access was changed.
     * @param int $permlevel The student's new permissions bitmask.
     * @param system_folder_access $systemclient Connected system client.
     * @return int Number of re-share sync operations that failed.
     */
    private static function sync_student_reshares(int $cmid, int $groupid, int $userid, int $permlevel,
            system_folder_access $systemclient): int {
        global $DB;
        $records = $DB->get_records('collaborativefolders_reshare', [
            'cmid' => $cmid,
            'groupid' => $groupid,
            'userid' => $userid,
        ]);
        if (empty($records)) {
            return 0;
        }
        $failed = 0;
        if ($permlevel === \mod_collaborativefolders\event\share_permissions_changed::PERMISSIONS_DELETED) {
            foreach ($records as $record) {
                try {
                    $systemclient->delete_share_by_id((int)$record->shareid);
                    $DB->delete_records('collaborativefolders_reshare', ['id' => $record->id]);
                } catch (\moodle_exception $e) {
                    // Remote failure (e.g. share already gone, token expired): keep the record
                    // so the next sync can retry; report the failure.
                    $failed++;
                }
            }
        } else if ($permlevel < 16) {
            // Downgrade: a re-share that GRANTS MORE than the student may now keep must go
            // away; one that grants no more stays. S30 covers the folder re-share (path NULL)
            // AND every file/sub-folder re-share (path set); the tracked permission is the
            // NC-effective level at creation (files clamped to max 3, sub-folders 15, folder up
            // to 31), so a simple compare is enough for all item types.
            //
            // Why DELETE and not clamp (PUT) or delete+recreate (both rejected after testing
            // on dev NC 34.0.5):
            //  - PUT: the system account (parent folder owner) may update a user's re-share via
            //    OCS PUT ONLY while that user still holds the share bit (bit 16). Once the user
            //    is bitless NC returns "Du darfst <item> nicht teilen" even for a downgrade -
            //    so a clamp after the downgrade is impossible.
            //  - delete + recreate as system account: works, but the recreated share is owned
            //    by the system account (uid_owner/uid_initiator = sysaccount). The student's
            //    re-share list (get_own_reshares, OCS reshares=true, which lists only shares
            //    the student themselves initiated) then no longer shows it - the widget row and
            //    its management (remove/change) would break.
            // Deleting by id always succeeds (regardless of the bit) and leaves the student's
            // remaining re-shares untouched and still student-owned, so the widget and manage
            // mode keep working. A re-share that grants no more than the new level (e.g. a file
            // re-share at 3 when the student drops to 15, or any re-share at 1) is legitimate
            // and stays.
            foreach ($records as $record) {
                if ((int)$record->permissions <= $permlevel) {
                    // Grants no more than the student now holds: keep as-is.
                    continue;
                }
                try {
                    $systemclient->delete_share_by_id((int)$record->shareid);
                    $DB->delete_records('collaborativefolders_reshare', ['id' => $record->id]);
                } catch (\moodle_exception $e) {
                    // Remote failure (e.g. share already gone): keep the record so the next
                    // sync can retry; report the failure.
                    $failed++;
                }
            }
        }
        return $failed;
    }

    /**
     * Sync the direct file/sub-folder shares (US-4, file granularity) of a student with the
     * student's new folder permission level. NC keeps a student's file shares when the student's
     * folder share is changed or removed (S25 finding P3: owner file shares never become
     * orphans), so the plugin maintains them via the system account:
     * - level 0 (access removed): all file shares are deleted (otherwise the student keeps
     *   access to the individual files);
     * - level below the share bit: file shares holding MORE permissions than the new folder
     *   level are downgraded (PUT primary; delete as fallback, S25 design decision).
     * Failures of single shares do not abort the main operation; they are reported (the DB
     * records are kept so a later sync can retry).
     *
     * @param int $cmid Course module ID.
     * @param int $groupid Group ID (0 = course folder).
     * @param int $userid Moodle user id of the student whose access was changed.
     * @param int $permlevel The student's new permissions bitmask.
     * @param system_folder_access $systemclient Connected system client.
     * @return int Number of file share sync operations that failed.
     */
    private static function sync_student_fileshares(int $cmid, int $groupid, int $userid, int $permlevel,
            system_folder_access $systemclient): int {
        global $DB;
        $records = $DB->get_records('collaborativefolders_fileshare', [
            'cmid' => $cmid,
            'groupid' => $groupid,
            'userid' => $userid,
        ]);
        if (empty($records)) {
            return 0;
        }
        $failed = 0;
        if ($permlevel === \mod_collaborativefolders\event\share_permissions_changed::PERMISSIONS_DELETED) {
            foreach ($records as $record) {
                try {
                    $systemclient->delete_share_by_id((int)$record->shareid);
                    $DB->delete_records('collaborativefolders_fileshare', ['id' => $record->id]);
                } catch (\moodle_exception $e) {
                    // Remote failure: keep the record so the next sync can retry.
                    $failed++;
                }
            }
        } else {
            // Downgrade file shares that grant more than the student may keep (1 = read only).
            foreach ($records as $record) {
                if ((int)$record->permissions <= max($permlevel, 1)) {
                    continue;
                }
                try {
                    // S25 decision: PUT is the primary path; delete + re-create is the fallback.
                    $systemclient->update_file_share_by_id((int)$record->shareid, max($permlevel, 1));
                    $DB->set_field('collaborativefolders_fileshare', 'permissions', max($permlevel, 1),
                        ['id' => $record->id]);
                } catch (\moodle_exception $e) {
                    $sharepath = \mod_collaborativefolders\toolbox::get_base_path($cmid);
                    if ($groupid !== 0) {
                        $sharepath .= '/' . \mod_collaborativefolders\toolbox::get_group_folder($groupid);
                    }
                    $fullpath = rtrim($sharepath, '/') . '/' . ltrim((string)$record->path, '/');
                    $username = (string)$DB->get_field('collaborativefolders_link', 'owncloudusername', [
                        'cmid' => $cmid, 'groupid' => $groupid, 'userid' => $userid,
                    ]);
                    try {
                        $systemclient->delete_share_by_id((int)$record->shareid);
                        $share = $systemclient->generate_file_share($fullpath, $username, max($permlevel, 1));
                        $DB->set_field('collaborativefolders_fileshare', 'shareid', (int)$share->id, ['id' => $record->id]);
                        $DB->set_field('collaborativefolders_fileshare', 'permissions', max($permlevel, 1),
                            ['id' => $record->id]);
                    } catch (\moodle_exception $e2) {
                        $failed++;
                    }
                }
            }
        }
        return $failed;
    }

    /**
     * Handle the re-share ADD form (S30 extension, file granularity): a student shares
     * the collaborative folder and/or single files/sub-folders inside it with another
     * student (ONE combined result list, the S30 design decision). The form posts the
     * recipient plus parallel paths[]/perms[] arrays (RAW, not exported by the
     * moodleform element list - the tree rows are built by the AMD picker). Everything
     * else (folder name, the student's own access) is re-derived server-side.
     *
     * Rules (S23/S24/S25, binding): the whole folder (ROOT) is always part of the
     * selection (a recipient without folder access could not reach nested items);
     * permissions are capped per item type (folder/sub-folder max 15, file max 3 -
     * NC clamps file permissions to 7 anyway, and the share bit is never offered).
     *
     * @param \cm_info $cm current coursemodule
     * @param \context_module $context context of the current coursemodule
     * @param user_folder_access $userclient connected client of the current user
     * @param system_folder_access|null $systemclient connected system client (heal path)
     */
    public static function handle_reshare_add(
        \cm_info $cm,
        \context_module $context,
        user_folder_access $userclient,
        ?system_folder_access $systemclient = null
    ) {
        global $USER, $DB;

        $groupid = (int)optional_param('groupid', 0, PARAM_INT);
        $formkey = optional_param('formkey', '', PARAM_ALPHANUM);
        if ($formkey !== 'new' || !$userclient->check_login()) {
            return;
        }
        $nextpage = new \moodle_url('/mod/collaborativefolders/view.php#folder-' . $groupid, ['id' => $cm->id]);
        require_sesskey();

        // Re-derive the incoming share (stage 2 of the graceful degradation): the student
        // must hold the folder share WITH the share permission (bit 16) to create re-shares.
        $link = $userclient->get_link($cm->id, $groupid, $USER->id);
        $incoming = $userclient->get_incoming_share();
        if ($link === false || empty($link->link) || $incoming === null
                || !(((int)$incoming->permissions & 16) === 16)) {
            redirect($nextpage, get_string('reshare_no_access', 'mod_collaborativefolders'),
                null, \core\output\notification::NOTIFY_ERROR);
        }
        $folderpath = ltrim((string)$incoming->path, '/');

        // Recipient: NC username from the local link records only (never trusted from input).
        $recipient = trim((string)optional_param('recipient', '', PARAM_RAW));
        $allowed = \mod_collaborativefolders\toolbox::get_reshare_recipients($cm->id, $groupid, (int)$USER->id);
        if ($recipient === '' || !in_array($recipient, $allowed, true)) {
            redirect($nextpage, get_string('reshare_failed', 'mod_collaborativefolders'),
                null, \core\output\notification::NOTIFY_ERROR);
        }

        // Items: parallel paths[INDEX]/perms[INDEX] - the POST keys pair each selected path
        // with its permission level (unchecked rows post no paths[INDEX] key). ROOT = the
        // whole folder, required (a recipient without folder access could not reach nested
        // items).
        $pathsraw = optional_param_array('paths', [], PARAM_RAW);
        $perms = optional_param_array('perms', [], PARAM_INT);
        $paths = [];
        foreach ($pathsraw as $idx => $p) {
            $p = trim((string)$p);
            if ($p !== '') {
                $paths[(int)$idx] = [$p, (int)($perms[(int)$idx] ?? 1)];
            }
        }
        if (!$paths) {
            redirect($nextpage, get_string('reshare_folderrequired', 'mod_collaborativefolders'),
                null, \core\output\notification::NOTIFY_ERROR);
        }
        $hasroot = false;
        foreach ($paths as [$p, $q]) {
            if ($p === 'ROOT') {
                $hasroot = true;
                continue;
            }
            // Traversal guard: item paths are folder-relative, no empty/./.. segments.
            foreach (explode('/', $p) as $segment) {
                if ($segment === '' || $segment === '.' || $segment === '..') {
                    redirect($nextpage, get_string('reshare_failed', 'mod_collaborativefolders'),
                        null, \core\output\notification::NOTIFY_ERROR);
                }
            }
        }
        if (!$hasroot) {
            // Without folder access nested items are unreachable for the recipient; refuse
            // the selection instead of creating shares that grant nothing usable.
            redirect($nextpage, get_string('reshare_folderrequired', 'mod_collaborativefolders'),
                null, \core\output\notification::NOTIFY_ERROR);
        }

        $applied = 0;
        $skipped = 0;
        $failed = 0;
        // One listing per submission: the student's own re-shares (dedup + heal detection).
        $ownbyid = [];
        foreach ($userclient->get_own_reshares() as $own) {
            $ownbyid[(int)$own->id] = $own;
        }

        foreach ($paths as $item) {
            [$relpath, $perm] = $item;
            $isfile = ($relpath !== 'ROOT') && self::is_reshare_file_path($userclient, $folderpath, $relpath);
            // Cap per item type (US-3 one-level rule: the share bit is never granted).
            $max = $isfile ? 3 : \mod_collaborativefolders\event\share_permissions_changed::PERMISSIONS_READ_WRITE;
            if ($perm < 1 || $perm > $max) {
                $perm = $isfile ? 1 : $max;
            }
            try {
                $ocsitempath = ($relpath === 'ROOT') ? $folderpath : $folderpath . '/' . $relpath;
                $created = $userclient->create_reshare($ocsitempath, $recipient, $perm);
            } catch (\moodle_exception $e) {
                // Stage 3: the remote refused this item (403 cap exceeded, path gone, ...).
                $failed++;
                continue;
            }
            // NC 34 dedup: if the recipient already holds a share of this exact item, the
            // OCS create returns that EXISTING share without inserting (old stime). Three
            // cases: (1) the returned share is one of this student's OWN re-shares (from the
            // pre-listing) - it is already valid, nothing to do; (2) it is the recipient's
            // LIVE DIRECT share of the teacher/system account (folder items always carry bit
            // 16) - nothing to create or heal: skip; (3) for FILE/sub-folder items the
            // returned share may be a STALE ORPHAN of this student's earlier re-share (no
            // bit 16, either tracked or older than the student's incoming share): heal it
            // (delete + recreate).
            if ((int)$created->stime < time() - 60) {
                if (isset($ownbyid[(int)$created->id])) {
                    // Already shared (valid, own): nothing new to create.
                    $skipped++;
                    continue;
                }
                $isroot = ($relpath === 'ROOT');
                $healed = null;
                if (!$isroot && !((int)$created->permissions & 16)) {
                    $healed = self::heal_stale_reshare($cm, $groupid, (int)$USER->id, $folderpath, $relpath,
                        $recipient, $perm, $userclient, $systemclient, $created, $incoming);
                }
                if ($healed !== null) {
                    $created = $healed;
                } else {
                    $skipped++;
                    continue;
                }
            }
            $ownbyid[(int)$created->id] = $created;
            // Track with the EFFECTIVE permissions NC actually granted (file shares are
            // clamped to max 3, so the stored value must come from the share element, not
            // the requested level - S30 finding). ROOT is stored as the folder itself ('' → NULL).
            $trackpath = ($relpath === 'ROOT') ? '' : $relpath;
            self::store_reshare_record($cm->id, $groupid, (int)$USER->id, $recipient,
                (int)$created->id, (int)$created->permissions, $trackpath);
            \mod_collaborativefolders\event\share_permissions_changed::create([
                'context' => $context,
                'objectid' => $cm->instance,
                'other' => [
                    'cmid' => $cm->id,
                    'groupid' => $groupid,
                    'username' => $recipient,
                    'permissions' => (int)$created->permissions,
                    'action' => 'reshare_create',
                    'path' => $relpath,
                ],
            ])->trigger();
            $applied++;
        }

        if ($applied > 0 && $failed === 0 && $skipped === 0) {
            redirect($nextpage, get_string('reshare_added_done', 'mod_collaborativefolders'),
                null, \core\output\notification::NOTIFY_SUCCESS);
        } else if ($applied > 0 && $failed === 0) {
            // New items were created, but some were already shared (dedup) - no error.
            redirect($nextpage, get_string('reshare_added_some', 'mod_collaborativefolders'),
                null, \core\output\notification::NOTIFY_INFO);
        } else if ($applied > 0) {
            redirect($nextpage, get_string('reshare_added_partial', 'mod_collaborativefolders'),
                null, \core\output\notification::NOTIFY_WARNING);
        } else if ($skipped > 0) {
            redirect($nextpage, get_string('reshare_already_shared', 'mod_collaborativefolders'),
                null, \core\output\notification::NOTIFY_INFO);
        }
        redirect($nextpage, get_string('reshare_failed', 'mod_collaborativefolders'),
            null, \core\output\notification::NOTIFY_ERROR);
    }

    /**
     * Decide whether a re-share item path (folder-relative) points at a FILE (vs a
     * sub-folder), using the student's own WebDAV view (the picker only offers what
     * the student can see). Falls back to "file" when the item cannot be listed
     * (renamed/deleted in the meantime): the file cap (max 3) is the safer side.
     *
     * @param user_folder_access $userclient The student's client.
     * @param string $folderpath Actual NC folder name in the student's home.
     * @param string $relpath Folder-relative item path.
     * @return bool True if the item is a file.
     */
    private static function is_reshare_file_path(user_folder_access $userclient, string $folderpath, string $relpath): bool {
        try {
            $parent = dirname($relpath);
            // dirname() of a top-level item is '.' - list the folder itself then.
            $listpath = ($parent === '.') ? $folderpath : rtrim($folderpath, '/') . '/' . $parent;
            $children = $userclient->list_folder_tree($listpath, 1000, false);
        } catch (\moodle_exception $e) {
            return true;
        }
        $name = basename($relpath);
        foreach ($children as $node) {
            if ($node['name'] === $name) {
                return !$node['isdir'];
            }
        }
        return true;
    }

    /**
     * Heal a stale re-share (US-3 heal path, discovered in S20; extended to file
     * granularity in S30): when the OCS create of a new re-share returns status "ok"
     * together with an EXISTING share that is not one of the user's own re-shares,
     * that share is either (a) a live direct share of the recipient created by the
     * teacher/system account, or (b) a STALE ORPHAN: the user's earlier re-share of
     * the SAME item that NC kept as an unusable row after the user's own access was
     * removed (NC does not cascade the removal of a user's share to their re-shares;
     * the orphan then blocks new creates - OCS returns it instead of inserting).
     * Orphan recognition (all must hold): the share's permissions carry NO share bit
     * (a live direct share of the teacher always carries the teacher's level, typically
     * 31 for folders; direct file shares of the teacher are 1/3, also without the share
     * bit - disambiguated by the tracking table and the stime check below), and it is
     * either tracked in the local re-share table (same recipient AND same item path, then
     * it is ours by definition) or OLDER than the student's current incoming share (an
     * orphan can only predate the re-grant; a direct share created by the teacher AFTER
     * the re-grant is newer and stays untouched).
     * On success the orphan is deleted by the system account (owner of the folder,
     * verified able to delete such shares on dev NC 34.0.5) and the re-share is
     * recreated by the student; the recreated share element is returned. Otherwise
     * null is returned and the caller reports "already shared" info with the remote
     * state untouched.
     *
     * @param \cm_info $cm Course module.
     * @param int $groupid Group ID (0 = course folder).
     * @param int $userid Moodle user id of the acting student.
     * @param string $folderpath Actual NC folder name in the user's home.
     * @param string $relpath Folder-relative item path ('' = the folder itself).
     * @param string $recipient NC username of the re-share recipient.
     * @param int $permlevel Requested permissions bitmask (1/3/15).
     * @param user_folder_access $userclient The student's client.
     * @param system_folder_access|null $systemclient System client (or null if not connected).
     * @param \SimpleXMLElement $created The share element returned by the OCS create call.
     * @param \SimpleXMLElement $incoming The student's own incoming share of the folder.
     * @return \SimpleXMLElement|null The recreated share element, or null if not a healable orphan.
     */
    private static function heal_stale_reshare(\cm_info $cm, int $groupid, int $userid, string $folderpath,
            string $relpath, string $recipient, int $permlevel, user_folder_access $userclient,
            ?system_folder_access $systemclient, \SimpleXMLElement $created,
            \SimpleXMLElement $incoming): ?\SimpleXMLElement {
        global $DB;
        if ($systemclient === null) {
            return null;
        }
        $orphanid = (int)$created->id;
        // A live direct FOLDER share of the teacher/system account always carries the share
        // bit; a student re-share of the folder never does. Direct FILE shares of the
        // teacher (1/3) also lack the share bit, so the tracking/stime checks decide for files.
        if ((int)$created->permissions & 16) {
            return null;
        }
        $tracked = $DB->get_record_sql(
            'SELECT * FROM {collaborativefolders_reshare}
             WHERE cmid = :cmid AND groupid = :groupid AND userid = :userid AND recipient = :recipient'
            . ($relpath === '' ? ' AND path IS NULL' : ' AND path = :path'),
            $relpath === ''
                ? ['cmid' => $cm->id, 'groupid' => $groupid, 'userid' => $userid, 'recipient' => $recipient]
                : ['cmid' => $cm->id, 'groupid' => $groupid, 'userid' => $userid, 'recipient' => $recipient, 'path' => $relpath]
        );
        if (!$tracked && (int)$created->stime >= (int)$incoming->stime) {
            return null;
        }
        $ocsitempath = ($relpath === '') ? $folderpath : $folderpath . '/' . $relpath;
        try {
            $systemclient->delete_share_by_id($orphanid);
            $created = $userclient->create_reshare($ocsitempath, $recipient, $permlevel);
            // Verify the create really inserted a new share of the user (not deduped again).
            foreach ($userclient->get_own_reshares() as $reshare) {
                if ((int)$reshare->id === (int)$created->id) {
                    return $created;
                }
            }
            return null;
        } catch (\moodle_exception $e) {
            // Heal failed (e.g. token expired): leave the remote state untouched; the caller
            // reports "already shared" info and the tracking record stays for the next attempt.
            return null;
        }
    }

    /**
     * Store (or update) the tracking record of a student re-share (used by the US-4 sync and
     * the US-3 heal path; the NC OCS listing does not expose the initiator of a share).
     * One row per (student, recipient, ITEM): the same recipient may hold the folder re-share
     * AND file re-shares of the same student (S30 combined list, dedup key includes path;
     * NULL path = the folder itself, legacy rows from before S30).
     *
     * @param int $cmid Course module ID.
     * @param int $groupid Group ID (0 = course folder).
     * @param int $userid Moodle user id of the student who created the re-share.
     * @param string $recipient NC username of the re-share recipient.
     * @param int $shareid NC share id of the re-share.
     * @param int $permissions Effective permissions bitmask of the re-share (as granted by NC).
     * @param string|null $path Folder-relative item path ('' = the folder itself).
     * @return int Id of the tracking record.
     */
    private static function store_reshare_record(int $cmid, int $groupid, int $userid, string $recipient,
            int $shareid, int $permissions, ?string $path = ''): int {
        global $DB;
        $path = ($path === null || $path === '') ? null : $path;
        // NULL-safe dedup lookup ('path = :param' with a NULL parameter would never match).
        $sql = 'SELECT * FROM {collaborativefolders_reshare}
                WHERE cmid = :cmid AND groupid = :groupid AND userid = :userid AND recipient = :recipient';
        $params = ['cmid' => $cmid, 'groupid' => $groupid, 'userid' => $userid, 'recipient' => $recipient];
        if ($path === null) {
            $sql .= ' AND path IS NULL';
        } else {
            $sql .= ' AND path = :path';
            $params['path'] = $path;
        }
        $record = $DB->get_record_sql($sql, $params);
        $data = (object)[
            'cmid' => $cmid,
            'groupid' => $groupid,
            'userid' => $userid,
            'recipient' => $recipient,
            'shareid' => $shareid,
            'permissions' => $permissions,
            'path' => $path,
        ];
        if ($record) {
            // Same recipient + same item re-shared (e.g. after a heal): replace the tracked
            // share id and the effective permissions.
            $data->id = $record->id;
            $DB->update_record('collaborativefolders_reshare', $data);
            return (int)$record->id;
        }
        $data->timecreated = time();
        return $DB->insert_record('collaborativefolders_reshare', $data);
    }

    /**
     * Handle a re-share form submission by a student (US-3: re-share the folder the student
     * received with another student). The form posts the course module, the group, a form key
     * (distinguishing the several forms on one page) and - for an existing re-share - its id.
     * Everything else (the actual NC folder name, permissions) is re-derived server-side from
     * the live remote state, never trusted from the form.
     *
     * @param \cm_info $cm current coursemodule
     * @param \context_module $context context of the current coursemodule
     * @param bool $isteacher true if the viewing user is a teacher (re-shares are student-only)
     * @param user_folder_access $userclient connected client of the current user
     * @param system_folder_access|null $systemclient connected system client (needed for the heal path)
     */
    public static function handle_reshare_submission(
        \cm_info $cm,
        \context_module $context,
        bool $isteacher,
        user_folder_access $userclient,
        ?system_folder_access $systemclient = null
    ) {
        global $USER;

        $recipient = '';
        $permlevel = 0;

        // The re-share forms are only rendered (and thus submittable) with explicit
        // groupid/formkey params; if they are missing, nothing was submitted.
        $groupid = optional_param('groupid', -1, PARAM_INT);
        $formkey = optional_param('formkey', '', PARAM_ALPHANUM);
        $shareid = optional_param('shareid', 0, PARAM_INT);
        if ($groupid < 0 || $formkey === '' || $isteacher || !$userclient->check_login()) {
            return;
        }

        // Only act on an actual form submission (POST to the form action), not on a plain page view.
        $formaction = new \moodle_url('/mod/collaborativefolders/view.php', [
            'id' => $cm->id,
            'groupid' => $groupid,
            'formkey' => $formkey,
            'shareid' => $shareid,
        ]);
        $form = new \mod_collaborativefolders\reshare_form($formaction, [
            'cmid' => $cm->id,
            'groupid' => $groupid,
            'folderpath' => '',
            'formkey' => $formkey,
            'shareid' => $shareid,
            // The add form must contain the recipient select; without the list the form renders
            // the "no recipients" variant and the posted recipient value would be dropped by
            // QuickForm (exportValues only returns values of existing elements) -> validation fails.
            'recipients' => \mod_collaborativefolders\toolbox::get_reshare_recipients($cm->id, $groupid, (int)$USER->id),
        ]);
        if (!$form->is_submitted()) {
            return;
        }
        // The ADD form (formkey 'new', S30 file granularity: parallel paths[]/perms[]
        // posted by the AMD picker, not by the moodleform element list) is handled by a
        // dedicated entry point that posts to reshare.php (US-4 fileshare.php pattern).
        if ($shareid === 0) {
            self::handle_reshare_add($cm, $context, $userclient, $systemclient);
            return;
        }
        // The form posts a hidden sesskey field (see permissions_form::definition()); verify it so
        // the form cannot be submitted/replayed without a fresh session token.
        // NOTE: use require_sesskey(), NOT confirm_sesskey(): in Moodle 5.3 confirm_sesskey()
        // only RETURNS true/false (verified in lib/sessionlib.php) - calling it without
        // checking the result is a no-op. require_sesskey() throws 'invalidsesskey' (404).
        require_sesskey();

        if (!($fromform = $form->get_data())) {
            return;
        }

        // Re-derive the actual NC folder name from the live incoming share (stage 2 of the
        // graceful degradation). If the student has no (recognisable) incoming share, refuse
        // gracefully instead of guessing a path.
        $link = $userclient->get_link($cm->id, $groupid, $USER->id);
        $nextpage = new \moodle_url('/mod/collaborativefolders/view.php#folder-' . $groupid, ['id' => $cm->id]);
        if ($link === false || empty($link->link)) {
            redirect($nextpage, get_string('reshare_no_access', 'mod_collaborativefolders'),
                null, \core\output\notification::NOTIFY_ERROR);
        }
        $incoming = $userclient->get_incoming_share();
        if ($incoming === null) {
            redirect($nextpage, get_string('reshare_no_access', 'mod_collaborativefolders'),
                null, \core\output\notification::NOTIFY_ERROR);
        }
        // Removing an existing re-share is always allowed (manage mode, see renderer);
        // changing it needs the share permission (bit 16).
        if (!((int)$incoming->permissions & 16)
                && (int)$fromform->permissions !== \mod_collaborativefolders\event\share_permissions_changed::PERMISSIONS_DELETED) {
            redirect($nextpage, get_string('reshare_no_access', 'mod_collaborativefolders'),
                null, \core\output\notification::NOTIFY_ERROR);
        }

        try {
            if ($shareid > 0) {
                // Manage an existing re-share (folder OR file/sub-folder, S30 combined list):
                // it must belong to this user. The item type is re-derived from the tracking
                // record (never trusted from the form).
                $isownshare = false;
                $recipusername = '';
                $trackedpath = null;
                foreach ($userclient->get_own_reshares() as $reshare) {
                    if ((int)$reshare->id === $shareid) {
                        $isownshare = true;
                        $recipusername = (string)$reshare->share_with;
                        break;
                    }
                }
                if (!$isownshare) {
                    redirect($nextpage, get_string('reshare_failed', 'mod_collaborativefolders'),
                        null, \core\output\notification::NOTIFY_ERROR);
                }
                global $DB;
                $tracked = $DB->get_record('collaborativefolders_reshare', [
                    'cmid' => $cm->id, 'groupid' => $groupid, 'userid' => $USER->id, 'shareid' => $shareid,
                ]);
                if ($tracked) {
                    $trackedpath = $tracked->path;
                }
                $isfile = ($trackedpath !== null && $trackedpath !== '');
                $permlevel = (int)$fromform->permissions;
                if ($permlevel === \mod_collaborativefolders\event\share_permissions_changed::PERMISSIONS_DELETED) {
                    $userclient->delete_reshare($shareid);
                } else {
                    // Permission levels per item type (one-level rule: no share bit; NC clamps
                    // file permissions to max 3 anyway - S25 P1).
                    if ($isfile) {
                        if (!in_array($permlevel, [1, 3], true)) {
                            redirect($nextpage, get_string('reshare_failed', 'mod_collaborativefolders'),
                                null, \core\output\notification::NOTIFY_ERROR);
                        }
                    } else if (!in_array($permlevel, [1, 15], true)) {
                        redirect($nextpage, get_string('reshare_failed', 'mod_collaborativefolders'),
                            null, \core\output\notification::NOTIFY_ERROR);
                    }
                    $userclient->update_reshare_permissions($shareid, $permlevel);
                }
            } else {
                // Unreachable: the add form (shareid 0) is handled by handle_reshare_add()
                // (S30). Kept as a safe refusal in case the flow ever changes.
                redirect($nextpage, get_string('reshare_failed', 'mod_collaborativefolders'),
                    null, \core\output\notification::NOTIFY_ERROR);
            }
        } catch (share_failed_exception $e) {
            // Stage 3 of the graceful degradation: the remote system refused (e.g. no resharing
            // permission, recipient not found, permission cap exceeded) - report cleanly, no exception.
            redirect($nextpage, get_string('reshare_failed', 'mod_collaborativefolders'),
                null, \core\output\notification::NOTIFY_ERROR);
        } catch (\moodle_exception $e) {
            redirect($nextpage, get_string('reshare_failed', 'mod_collaborativefolders'),
                null, \core\output\notification::NOTIFY_ERROR);
        }

        \mod_collaborativefolders\event\share_permissions_changed::create([
            'context' => $context,
            'objectid' => $cm->instance,
            'other' => [
                'cmid' => $cm->id,
                'groupid' => $groupid,
                'username' => $recipusername,
                'permissions' => $permlevel,
                'action' => ($permlevel === \mod_collaborativefolders\event\share_permissions_changed::PERMISSIONS_DELETED
                    ? 'reshare_delete' : 'reshare_update'),
                'path' => $trackedpath,
            ],
        ])->trigger();

        if ($permlevel === 0) {
            // Forget the tracked re-share; the remote share is gone.
            $DB->delete_records('collaborativefolders_reshare',
                ['shareid' => $shareid, 'userid' => $USER->id, 'cmid' => $cm->id, 'groupid' => $groupid]);
            redirect($nextpage, get_string('reshare_deleted_done', 'mod_collaborativefolders'),
                null, \core\output\notification::NOTIFY_SUCCESS);
        }
        // Keep the tracked permission level up to date (the effective level NC granted;
        // for file re-shares NC may clamp below the requested level - S30 finding).
        $DB->set_field('collaborativefolders_reshare', 'permissions', $permlevel,
            ['shareid' => $shareid, 'userid' => $USER->id, 'cmid' => $cm->id, 'groupid' => $groupid]);
        redirect($nextpage, get_string('reshare_updated_done', 'mod_collaborativefolders'),
            null, \core\output\notification::NOTIFY_SUCCESS);
    }

    /**
     * Handle folder form submission.
     * @param array $userfolders array of folders applicable for the user
     * @param \cm_info $cm current coursemodule
     * @param user_folder_access $userclient connected client of the user
     * @param system_folder_access $systemclient connected system client
     * @param \context_module $context context of the current coursemodule
     */
    public static function handle_folder_form_submitted(
        $userfolders,
        \cm_info $cm,
        user_folder_access $userclient,
        system_folder_access $systemclient,
        \context_module $context
    ) {
        foreach ($userfolders as $groupid => $form) {
            // Iterate over forms to find the submitted one (is_submitted() is implicit in get_data()).
            if ($fromform = $form->get_data()) {
                // TODO handle exception cases properly!
                self::share_folder_with_user(
                    $groupid,
                    $fromform->namefield,
                    $systemclient,
                    $userclient,
                    $cm->id
                );

                $generatedevent = \mod_collaborativefolders\event\link_generated::create([
                    'context' => $context,
                    'objectid' => $cm->instance,
                ]);
                $generatedevent->trigger();

                $servicename = get_config('collaborativefolders', 'servicename');
                redirect(
                    new \moodle_url('/mod/collaborativefolders/view.php#folder-' . $groupid, [
                    'id' => $cm->id,
                    ]),
                    get_string('foldershared', 'mod_collaborativefolders', $servicename),
                    null,
                    \core\output\notification::NOTIFY_SUCCESS
                );
                // Intentional exit; to make sure that other methods/scripts don't continue execution.
                exit;
            }
        }
    }

    /**
     * Create a share of a specific folder to the current user, and rename it to the name the user choses.
     *
     * @param int $groupid ID of the group whose folder is being shared
     * @param string $chosenname Name that the folder is supposed to have, from the user point of view.
     * @param system_folder_access $systemclient ownCloud client for the system user
     * @param user_folder_access $userclient ownCloud client in the user's name
     * @param int $cmid ID of the coursemodule of this activity
     * @throws share_failed_exception An error occurred when using the ownCloud API
     */
    private static function share_folder_with_user(
        int $groupid,
        string $chosenname,
        system_folder_access $systemclient,
        user_folder_access $userclient,
        int $cmid
    ) {
        global $USER;

        // Derive $sharepath (original path) from $groupid.
        $sharepath = toolbox::get_base_path($cmid);
        if ($groupid !== toolbox::fake_course_group('')->id) {
            $sharepath .= '/' . toolbox::get_group_folder($groupid);
        }

        // Share from system to user.
        $userinfo = $userclient->get_userinfo();
        // TODO handle case if $userinfo is null or false (= API error!).
        $shareusername = $userinfo['username'];

        try {
            // Either $shared contains the `data` part of the response, or the method throws an exception.
            // The only exception we handle is `share_exists_exception, because we can recover from that.
            $shared = $systemclient->generate_share($sharepath, $shareusername, $chosenname);
            $finalpath = (string)$shared->file_target;
        } catch (share_exists_exception $e) {
            $finalpath = $systemclient->get_existing_share_path($sharepath, $shareusername);
        }

        // Get newly created share (in user space) and move it to the chosen location.
        if (ltrim($finalpath, '/') !== $chosenname) {
            $renamed = $userclient->rename($finalpath, $chosenname);
            if ($renamed['status'] === false) {
                // Rename was unsuccessful.
                throw new share_failed_exception($renamed['content']);
            }
        }
        // Sharing and renaming operations were successful.
        // Store resulting path for future reference.
        $userclient->store_link($cmid, $groupid, $USER->id, $chosenname);
    }
}
