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
 * POST handler for the US-4 access widget (file granularity): the teacher selects
 * one or more items (the whole course folder and/or single files/sub-folders) and
 * one or more users, and applies per-item permissions.
 *
 * Actions:
 *  - add:    grant/change access for the selected items + users. The special item
 *            'ROOT' is the course folder itself (US-4 folder share, levels 1/15/31);
 *            files use 1 (read) / 3 (read+edit), sub-folders 1/15.
 *  - remove: delete one tracked file share (row id).
 *
 * Every action requires the isteacher capability and a fresh sesskey. On success the
 * request is redirected back to the module view (with a notification).
 *
 * @package    mod_collaborativefolders
 * @copyright  2026 Learnweb, University of Münster
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_collaborativefolders\local\clients\system_folder_access;
use mod_collaborativefolders\local\sharing\share_exists_exception;
use mod_collaborativefolders\local\sharing\share_failed_exception;
use mod_collaborativefolders\toolbox;

$cmid = required_param('id', PARAM_INT);
$groupid = optional_param('groupid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'collaborativefolders');
$context = context_module::instance($cmid);

require_capability('mod/collaborativefolders:isteacher', $context);
require_sesskey();

$nextpage = new moodle_url('/mod/collaborativefolders/view.php#folder-' . $groupid, ['id' => $cmid]);
$fail = function(string $lang) use ($nextpage) {
    redirect($nextpage, get_string($lang, 'mod_collaborativefolders'), null,
        \core\output\notification::NOTIFY_ERROR);
};

if (!in_array($action, ['add', 'remove', 'update'], true)) {
    $fail('fileshare_failed');
}

try {
    $systemclient = new system_folder_access();
} catch (\mod_collaborativefolders\configuration_exception $e) {
    $fail('problem_nosystemconnection');
}

$sharepath = toolbox::get_base_path($cmid);
if ($groupid !== 0) {
    $sharepath .= '/' . toolbox::get_group_folder($groupid);
}

if ($action === 'add') {
    // The grant form submits Moodle user ids (core autocomplete multi-select); the NC
    // username is resolved from the link record, never taken from client input. Items are
    // posted as paths[INDEX]/perms[INDEX] pairs - the POST keys pair each selected path
    // with its permission level (unchecked rows post no key).
    $userids = array_values(array_filter(array_map('intval',
        optional_param_array('userids', [], PARAM_INT)), fn($u) => $u > 0));
    $pathsraw = optional_param_array('paths', [], PARAM_RAW);
    $perms = optional_param_array('perms', [], PARAM_INT);
    $paths = [];
    foreach ($pathsraw as $idx => $p) {
        $p = trim((string)$p);
        if ($p !== '') {
            $paths[(int)$idx] = [$p, (int)($perms[(int)$idx] ?? 1)];
        }
    }
    if (!$userids || !$paths) {
        $fail('fileshare_noselection');
    }
    // Granting access to users always includes the folder itself (NC permissions are the
    // UNION of all shares, so file entries would be meaningless without a folder share).
    $hasroot = false;
    foreach ($paths as $item) {
        if ($item[0] === 'ROOT') {
            $hasroot = true;
        }
    }
    if (!$hasroot) {
        $fail('fileshare_folderrequired');
    }

    $applied = 0;
    $failed = 0;
    $syncfailed = 0;

    foreach ($userids as $userid) {
        $linkrec = $DB->get_record('collaborativefolders_link', ['cmid' => $cmid, 'groupid' => $groupid,
            'userid' => $userid]);
        if (!$linkrec || empty($linkrec->owncloudusername)) {
            $failed++;
            continue;
        }
        $username = (string)$linkrec->owncloudusername;
        foreach ($paths as $item) {
            [$relpath, $perm] = $item;
            if (!in_array($perm, [1, 3, 15, 31], true)) {
                $perm = 1;
            }
            if ($relpath === 'ROOT') {
                // The whole course folder: use the US-4 folder share logic (update/create,
                // sync of the student's re-shares and file shares, event).
                $result = \mod_collaborativefolders\view_controller::apply_folder_share(
                    $cmid, $groupid, (string)$linkrec->owncloudusername, $perm, $systemclient, $context);
                if ($result) {
                    $applied++;
                    $syncfailed += (int)($result['syncfailed'] ?? 0);
                } else {
                    $failed++;
                }
                continue;
            }
            // A file or sub-folder inside the course folder.
            $fullpath = rtrim($sharepath, '/') . '/' . ltrim($relpath, '/');
            try {
                $share = $systemclient->generate_file_share($fullpath, (string)$linkrec->owncloudusername, $perm);
                self_store_fileshare($cmid, $groupid, (int)$linkrec->userid, $relpath,
                    (int)$share->id, $perm);
                $applied++;
            } catch (share_exists_exception $e) {
                // Already shared (dedup): refresh the tracked permissions from the live share.
                $existing = $systemclient->get_existing_share($fullpath, (string)$linkrec->owncloudusername);
                if ($existing !== null) {
                    self_store_fileshare($cmid, $groupid, (int)$linkrec->userid, $relpath,
                        (int)$existing->id, $perm);
                    $applied++;
                } else {
                    $failed++;
                }
            } catch (share_failed_exception $e) {
                $failed++;
            }
        }
    }

    \mod_collaborativefolders\event\share_permissions_changed::create([
        'context' => $context,
        'objectid' => $cm->instance,
        'other' => [
            'cmid' => $cmid,
            'groupid' => $groupid,
            'username' => (string)$userid,
            'permissions' => 0,
            'action' => 'fileshare_create',
            'count' => $applied,
        ],
    ])->trigger();

    $synctext = $syncfailed > 0
        ? ' ' . get_string('permission_sync_failed', 'mod_collaborativefolders') : '';
    $msg = $failed > 0 ? 'fileshare_add_partial' : 'fileshare_add_done';
    $noticelevel = $failed > 0
        ? \core\output\notification::NOTIFY_WARNING
        : \core\output\notification::NOTIFY_SUCCESS;
    redirect($nextpage,
        get_string($msg, 'mod_collaborativefolders', (object)['count' => $applied]) . $synctext,
        null, $noticelevel);

} else if ($action === 'update') {
    // Change or REMOVE an existing access inline (current-access row, auto-submitting
    // select): value 0 = remove (folder share: US-4 deletion with the full re-share/file-
    // share sync cascade; file share: OCS delete). Any other value updates the permission
    // (folder: apply_folder_share with sync cascade; file: OCS PUT, verified S25).
    $sharetype = optional_param('sharetype', 'file', PARAM_ALPHA);
    $perm = optional_param('perm', -1, PARAM_INT);
    if (!in_array($perm, [0, 1, 3, 15, 31], true)) {
        $fail('fileshare_failed');
    }

    if ($sharetype === 'folder') {
        $username = optional_param('username', '', PARAM_RAW);
        if ($username === '') {
            $fail('fileshare_failed');
        }
        $linkrec = $DB->get_record('collaborativefolders_link', ['cmid' => $cmid, 'groupid' => $groupid,
            'owncloudusername' => $username]);
        if (!$linkrec) {
            $fail('fileshare_failed');
        }
        $result = \mod_collaborativefolders\view_controller::apply_folder_share(
            $cmid, $groupid, $username, $perm, $systemclient, $context);
        if (!$result) {
            $fail('fileshare_failed');
        }
        $synctext = $result['synctext'];
        $msg = $perm === 0 ? 'fileshare_removal_done' : 'fileshare_update_done';
        redirect($nextpage, get_string($msg, 'mod_collaborativefolders') . $synctext,
            null, \core\output\notification::NOTIFY_SUCCESS);
    }

    // One tracked file/sub-folder share.
    $shareid = required_param('shareid', PARAM_INT);
    $row = $DB->get_record('collaborativefolders_fileshare', ['id' => $shareid, 'cmid' => $cmid,
        'groupid' => $groupid]);
    if (!$row) {
        $fail('fileshare_failed');
    }
    $linkrec = $DB->get_record('collaborativefolders_link', ['cmid' => $cmid, 'groupid' => $groupid,
        'userid' => (int)$row->userid]);
    $username = $linkrec && !empty($linkrec->owncloudusername) ? (string)$linkrec->owncloudusername : '';
    if ($username === '') {
        $fail('fileshare_failed');
    }
    if ($perm === 0) {
        // Remove the file share (the select's 'remove access' value).
        try {
            $systemclient->delete_share_by_id((int)$row->shareid);
        } catch (\moodle_exception $e) {
            // Remote share already gone: still drop the stale DB row so the list stays honest.
        }
        $DB->delete_records('collaborativefolders_fileshare', ['id' => $row->id]);
        \mod_collaborativefolders\event\share_permissions_changed::create([
            'context' => $context,
            'objectid' => $cm->instance,
            'other' => [
                'cmid' => $cmid,
                'groupid' => $groupid,
                'username' => $username,
                'permissions' => 0,
                'action' => 'fileshare_delete',
                'path' => (string)$row->path,
            ],
        ])->trigger();
        redirect($nextpage, get_string('fileshare_remove_done', 'mod_collaborativefolders'),
            null, \core\output\notification::NOTIFY_SUCCESS);
    }
    // Clamp file permissions to the file bit set (NC clamps to max 7 anyway; keep 1/3).
    $fileperm = $perm === 3 ? 3 : 1;
    try {
        $systemclient->update_file_share_by_id((int)$row->shareid, $fileperm);
        $DB->set_field('collaborativefolders_fileshare', 'permissions', $fileperm, ['id' => $row->id]);
    } catch (\moodle_exception $e) {
        $fail('fileshare_failed');
    }

    \mod_collaborativefolders\event\share_permissions_changed::create([
        'context' => $context,
        'objectid' => $cm->instance,
        'other' => [
            'cmid' => $cmid,
            'groupid' => $groupid,
            'username' => $username,
            'permissions' => $fileperm,
            'action' => 'fileshare_update',
            'path' => (string)$row->path,
        ],
    ])->trigger();

    redirect($nextpage, get_string('fileshare_update_done', 'mod_collaborativefolders'),
        null, \core\output\notification::NOTIFY_SUCCESS);

} else if ($action === 'remove') {
    $sharetype = optional_param('sharetype', 'file', PARAM_ALPHA);
    $username = optional_param('username', '', PARAM_RAW);

    if ($sharetype === 'folder') {
        // Remove the user's access to the whole course folder (US-4 folder share, with the
        // sync of the user's re-shares and file shares).
        if ($username === '') {
            $fail('fileshare_failed');
        }
        $result = \mod_collaborativefolders\view_controller::apply_folder_share(
            $cmid, $groupid, $username, 0, $systemclient, $context);
        if (!$result) {
            redirect($nextpage, get_string('permission_change_failed', 'mod_collaborativefolders',
                get_config('collaborativefolders', 'servicename')),
                null, \core\output\notification::NOTIFY_ERROR);
        }
        $synctext = $result['synctext'];
        redirect($nextpage, get_string('permission_deleted_done', 'mod_collaborativefolders',
            get_config('collaborativefolders', 'servicename')) . $synctext,
            null, \core\output\notification::NOTIFY_SUCCESS);
    }

    // Remove a single tracked file/sub-folder share.
    $shareid = required_param('shareid', PARAM_INT);
    $row = $DB->get_record('collaborativefolders_fileshare', ['id' => $shareid, 'cmid' => $cmid,
        'groupid' => $groupid]);
    if (!$row) {
        $fail('fileshare_failed');
    }
    $linkrec = $DB->get_record('collaborativefolders_link', ['cmid' => $cmid, 'groupid' => $groupid,
        'userid' => (int)$row->userid]);
    $username = $linkrec && !empty($linkrec->owncloudusername) ? (string)$linkrec->owncloudusername : '';
    try {
        $systemclient->delete_share_by_id((int)$row->shareid);
    } catch (share_failed_exception $e) {
        // Remote share already gone: still drop the stale DB row so the list stays honest.
    }
    $DB->delete_records('collaborativefolders_fileshare', ['id' => $row->id]);

    \mod_collaborativefolders\event\share_permissions_changed::create([
        'context' => $context,
        'objectid' => $cm->instance,
        'other' => [
            'cmid' => $cmid,
            'groupid' => $groupid,
            'username' => $username,
            'permissions' => 0,
            'action' => 'fileshare_delete',
            'path' => (string)$row->path,
        ],
    ])->trigger();

    redirect($nextpage, get_string('fileshare_remove_done', 'mod_collaborativefolders'),
        null, \core\output\notification::NOTIFY_SUCCESS);
}

/**
 * Insert or update a fileshare tracking row keyed by (cmid, groupid, userid, path).
 *
 * @param int $cmid
 * @param int $groupid
 * @param int $userid Recipient Moodle user id.
 * @param string $relpath Folder-relative path of the item.
 * @param int $shareid NC share id.
 * @param int $permissions Permission bitmask (1, 3 or 15).
 */
function self_store_fileshare(int $cmid, int $groupid, int $userid, string $relpath, int $shareid,
        int $permissions): void {
    global $DB;
    $existing = $DB->get_record('collaborativefolders_fileshare', [
        'cmid' => $cmid, 'groupid' => $groupid, 'userid' => $userid, 'path' => $relpath,
    ]);
    if ($existing) {
        $DB->update_record('collaborativefolders_fileshare', (object)[
            'id' => $existing->id, 'shareid' => $shareid, 'permissions' => $permissions,
        ]);
    } else {
        $DB->insert_record('collaborativefolders_fileshare', (object)[
            'cmid' => $cmid, 'groupid' => $groupid, 'userid' => $userid, 'path' => $relpath,
            'shareid' => $shareid, 'permissions' => $permissions, 'timecreated' => time(),
        ]);
    }
}
