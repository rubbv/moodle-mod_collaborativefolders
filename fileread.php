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
 * AJAX endpoint: list the items (files and sub-folders) of a collaborative folder
 * recursively, for the teacher's file picker (US-4, file granularity).
 *
 * Returns a flat JSON list of {name, path, isdir} (path is folder-relative).
 *
 * @package    mod_collaborativefolders
 * @copyright  2026 Learnweb, University of Münster
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

$cmid = required_param('id', PARAM_INT);
$groupid = optional_param('groupid', 0, PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'collaborativefolders');
$context = context_module::instance($cmid);
$group = groups_get_activity_group($cm);

// The file picker is a teacher feature: require the same capability the rest of the
// interaction uses, plus a fresh session token (the endpoint is callable via plain GET).
require_capability('mod/collaborativefolders:isteacher', $context);
require_sesskey();

// In group mode the teacher must select the group explicitly.
if ($groupid !== 0 && (int)$group !== $groupid) {
    $groupid = (int)$group;
}

header('Content-Type: application/json; charset=utf-8');

try {
    $systemclient = new \mod_collaborativefolders\local\clients\system_folder_access();
    $sharepath = \mod_collaborativefolders\toolbox::get_base_path($cmid);
    if ($groupid !== 0) {
        $sharepath .= '/' . \mod_collaborativefolders\toolbox::get_group_folder($groupid);
    }
    $tree = $systemclient->list_folder_tree($sharepath);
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
