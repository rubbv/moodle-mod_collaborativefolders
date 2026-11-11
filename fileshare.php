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
 * POST handler for the US-4 file granularity widget (teachers grant/change/remove
 * single-file or sub-folder shares of a collaborative folder to a student).
 *
 * Actions:
 *  - add:    create new file shares for the checked paths[] with perms[] (dedup-aware).
 *  - update: change the permissions of an existing tracked file share (PUT primary,
 *            delete + re-create fallback, S25 design decision).
 *  - remove: delete a tracked file share and its DB row.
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
use mod_collaborativefolders\local\sharing\share_not_found_exception;
use mod_collaborativefolders\toolbox;

/**
 * Insert or update a fileshare tracking row keyed by (cmid, groupid, userid, path).
 *
 * @param int $cmid
 * @param int $groupid
 * @param int $userid Recipient Moodle user id.
 * @param string $relpath Folder-relative path of the item.
 * @param int $shareid NC share id.
 * @param int $permissions Permission bitmask (1 or 3).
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

$cmid = required_param('id', PARAM_INT);
$groupid = optional_param('groupid', 0, PARAM_INT);
$username = optional_param('username', '', PARAM_RAW);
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

if ($username === '' || !in_array($action, ['add', 'update', 'remove'], true)) {
    $fail('fileshare_failed');
}

// Resolve the recipient's link record (owncloudusername must match; this is the student
// the file shares are granted to). The teacher acts via the system account (owner).
$linkrec = $DB->get_record('collaborativefolders_link', ['cmid' => $cmid, 'groupid' => $groupid,
    'owncloudusername' => $username]);
if (!$linkrec || empty($linkrec->owncloudusername)) {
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
    // The tree picker posts parallel arrays: paths[] (folder-relative) and perms[] (1 or 3).
    $paths = optional_param_array('paths', [], PARAM_RAW);
    $perms = optional_param_array('perms', [], PARAM_INT);

    $created = 0;
    $skipped = 0;
    $failed = 0;
    $paths = array_values(array_filter(array_map('trim', $paths), fn($p) => $p !== ''));
    foreach ($paths as $i => $relpath) {
        $perm = (int)($perms[$i] ?? 1);
        if ($perm !== 1 && $perm !== 3) {
            $perm = 1;
        }
        // NC home-relative path as seen by the system account (folder path + relative).
        $fullpath = rtrim($sharepath, '/') . '/' . ltrim($relpath, '/');
        try {
            $share = $systemclient->generate_file_share($fullpath, (string)$linkrec->owncloudusername, $perm);
            // Store (or update) the tracking row keyed by (cmid, groupid, userid, path).
            self_store_fileshare($cmid, $groupid, (int)$linkrec->userid, $relpath,
                (int)$share->id, $perm);
            $created++;
        } catch (share_exists_exception $e) {
            // Already shared (dedup): refresh the tracked permissions from the live share.
            $existing = $systemclient->get_existing_share($fullpath, (string)$linkrec->owncloudusername);
            if ($existing !== null) {
                self_store_fileshare($cmid, $groupid, (int)$linkrec->userid, $relpath,
                    (int)$existing->id, $perm);
                $created++;
            } else {
                $skipped++;
            }
        } catch (share_failed_exception $e) {
            $failed++;
        }
    }

    \mod_collaborativefolders\event\share_permissions_changed::create([
        'context' => $context,
        'objectid' => $cm->instance,
        'other' => [
            'cmid' => $cmid,
            'groupid' => $groupid,
            'username' => $username,
            'permissions' => 0,
            'action' => 'fileshare_create',
            'count' => $created,
        ],
    ])->trigger();

    $msg = $failed > 0 ? 'fileshare_add_partial' : 'fileshare_add_done';
    $noticelevel = $failed > 0
        ? \core\output\notification::NOTIFY_WARNING
        : \core\output\notification::NOTIFY_SUCCESS;
    redirect($nextpage, get_string($msg, 'mod_collaborativefolders', (object)['count' => $created]),
        null, $noticelevel);

} else if ($action === 'update') {
    $shareid = required_param('shareid', PARAM_INT);
    $newperm = required_param('perm', PARAM_INT);
    if ($newperm !== 1 && $newperm !== 3) {
        $fail('fileshare_failed');
    }
    $row = $DB->get_record('collaborativefolders_fileshare', ['id' => $shareid, 'cmid' => $cmid,
        'groupid' => $groupid, 'userid' => (int)$linkrec->userid]);
    if (!$row) {
        $fail('fileshare_failed');
    }
    // S25 decision: PUT is the primary path; if NC refuses, fall back to delete + re-create.
    try {
        $systemclient->update_file_share_by_id((int)$row->shareid, $newperm);
    } catch (share_failed_exception $e) {
        $fullpath = rtrim($sharepath, '/') . '/' . ltrim((string)$row->path, '/');
        try {
            $systemclient->delete_share_by_id((int)$row->shareid);
            $share = $systemclient->generate_file_share($fullpath, (string)$linkrec->owncloudusername, $newperm);
            $DB->set_field('collaborativefolders_fileshare', 'shareid', (int)$share->id, ['id' => $row->id]);
        } catch (\moodle_exception $e2) {
            $fail('fileshare_failed');
        }
    }
    $DB->set_field('collaborativefolders_fileshare', 'permissions', $newperm, ['id' => $row->id]);

    \mod_collaborativefolders\event\share_permissions_changed::create([
        'context' => $context,
        'objectid' => $cm->instance,
        'other' => [
            'cmid' => $cmid,
            'groupid' => $groupid,
            'username' => $username,
            'permissions' => $newperm,
            'action' => 'fileshare_update',
            'path' => (string)$row->path,
        ],
    ])->trigger();

    redirect($nextpage, get_string('fileshare_update_done', 'mod_collaborativefolders'),
        null, \core\output\notification::NOTIFY_SUCCESS);

} else if ($action === 'remove') {
    $shareid = required_param('shareid', PARAM_INT);
    $row = $DB->get_record('collaborativefolders_fileshare', ['id' => $shareid, 'cmid' => $cmid,
        'groupid' => $groupid, 'userid' => (int)$linkrec->userid]);
    if (!$row) {
        $fail('fileshare_failed');
    }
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
