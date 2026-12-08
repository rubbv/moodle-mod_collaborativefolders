<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful to
// you but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * AJAX endpoint: list the items (files and sub-folders) of a collaborative folder.
 *
 * Teacher mode (default): the teacher's file picker (US-4, file granularity) lists
 * the folder via the SYSTEM account. Student mode (mode=student, S30 US-3
 * extension): the student's re-share picker lists the SAME folder via the
 * STUDENT'S OWN WebDAV view, so only what the student can actually see is
 * selectable.
 *
 * Without the optional 'path' parameter the whole tree is returned (flat list
 * of {name, path, isdir}, path folder-relative). With 'path' (a folder-relative
 * sub-folder path) only the direct children of that sub-folder are returned -
 * the lazy picker expands sub-folders on demand. In lazy mode children keep
 * their FULL folder-relative path (so checkbox values stay stable), 'name' is
 * the short name.
 *
 * @package    mod_collaborativefolders
 * @copyright  2026 Learnweb, University of Münster
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

global $USER;

$cmid = required_param('id', PARAM_INT);
$groupid = optional_param('groupid', 0, PARAM_INT);
$subpath = optional_param('path', '', PARAM_RAW);
$mode = optional_param('mode', 'teacher', PARAM_ALPHA);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'collaborativefolders');
$context = context_module::instance($cmid);
$group = groups_get_activity_group($cm);

header('Content-Type: application/json; charset=utf-8');

$isteacher = has_capability('mod/collaborativefolders:isteacher', $context);

if ($mode === 'student') {
    // Student mode: list the folder from the student's own view (user client).
    // The student must hold the share permission (bit 16) - exactly the gate
    // the re-share form itself uses - otherwise the picker has nothing to
    // offer and returns an empty tree.
    require_sesskey();
    try {
        $userclient = new \mod_collaborativefolders\local\clients\user_folder_access(
            new \moodle_url('/mod/collaborativefolders/authorise.php', [
                'action' => 'login',
                'id' => $cmid,
                'sesskey' => sesskey(),
            ])
        );
    } catch (\mod_collaborativefolders\configuration_exception $e) {
        echo json_encode(['success' => false, 'error' => 'misconfigured']);
        die;
    }
    if (!$userclient->check_login()) {
        echo json_encode(['success' => false, 'error' => 'notconnected']);
        die;
    }
    $incoming = $userclient->get_incoming_share();
    if ($incoming === null || !(((int)$incoming->permissions & 16) === 16)) {
        // No (share-capable) access to the folder: nothing selectable.
        echo json_encode(['success' => true, 'nodes' => []]);
        die;
    }
    $folderpath = ltrim((string)$incoming->path, '/');
    // Lazy mode: the sub-path must be a plain relative path without traversal segments
    // (the listing is strictly limited to the shared folder by the user's own WebDAV view).
    if ($subpath !== '') {
        $subpath = ltrim($subpath, '/');
        foreach (explode('/', $subpath) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                echo json_encode(['success' => false, 'error' => 'invalidparameter']);
                die;
            }
        }
        $tree = $userclient->list_folder_tree($folderpath . '/' . $subpath, 1000, false);
        // The client returns paths relative to the requested sub-folder; re-base them to
        // the folder root so checkbox values stay stable.
        foreach ($tree as $i => $node) {
            $tree[$i]['path'] = $subpath . '/' . $node['path'];
        }
    } else {
        $tree = $userclient->list_folder_tree($folderpath, 1000, true);
    }
    echo json_encode(['success' => true, 'nodes' => $tree]);
    die;
}

// Teacher mode (US-4): require the same capability the rest of the interaction uses.
require_capability('mod/collaborativefolders:isteacher', $context);
require_sesskey();

// In group mode the teacher must select the group explicitly.
if ($groupid !== 0 && (int)$group !== $groupid) {
    $groupid = (int)$group;
}

try {
    $systemclient = new \mod_collaborativefolders\local\clients\system_folder_access();
    $sharepath = \mod_collaborativefolders\toolbox::get_base_path($cmid);
    if ($groupid !== 0) {
        $sharepath .= '/' . \mod_collaborativefolders\toolbox::get_group_folder($groupid);
    }
    // The sub-path (lazy mode) is validated against the folder itself: it must be a
    // plain relative path without path-traversal segments, and the resulting full path
    // must stay inside the (group) folder.
    if ($subpath !== '') {
        $subpath = ltrim($subpath, '/');
        $segments = explode('/', $subpath);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new \moodle_exception('invalidparameter');
            }
        }
        $fullpath = rtrim($sharepath, '/') . '/' . implode('/', $segments);
        if (strpos($fullpath, rtrim($sharepath, '/') . '/') !== 0) {
            throw new \moodle_exception('invalidparameter');
        }
        $tree = $systemclient->list_folder_tree($fullpath, 1000, false);
        // The client returns paths relative to the requested sub-folder; re-base them to the
        // (group) folder so checkbox values (paths[]) stay identical to the recursive mode.
        foreach ($tree as $i => $node) {
            $tree[$i]['path'] = $subpath . '/' . $node['path'];
        }
    } else {
        $tree = $systemclient->list_folder_tree($sharepath, 1000, true);
    }
    $json = json_encode([
        'success' => true,
        'nodes' => $tree,
    ]);
} catch (\moodle_exception $e) {
    $json = json_encode([
        'success' => false,
        'error' => $e->get_errorcode(),
    ]);
}
echo $json;
die;
