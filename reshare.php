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
 * POST endpoint for the US-3 re-share ADD form (S30 extension, file
 * granularity): the student selects a recipient and one or more items (the
 * whole course folder and/or single files/sub-folders, each with a
 * permission level) via the re-share picker; this endpoint validates the
 * selection (server-side, re-deriving everything from the live remote state)
 * and creates the re-shares.
 *
 * The form posts the recipient NC username plus parallel paths[]/perms[]
 * arrays (the tree rows are built client-side by the AMD reshare picker and
 * are not part of the moodleform element list, hence the dedicated endpoint,
 * mirroring the US-4 fileshare.php pattern).
 *
 * @package    mod_collaborativefolders
 * @copyright  2026 Learnweb, University of Münster
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

$cmid = required_param('id', PARAM_INT);
$groupid = optional_param('groupid', 0, PARAM_INT);
$formkey = optional_param('formkey', '', PARAM_ALPHANUM);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'collaborativefolders');
$context = context_module::instance($cmid);

// Re-shares are a student feature; teachers manage access via the US-4 widget.
$isteacher = has_capability('mod/collaborativefolders:isteacher', $context, null, false);
if ($isteacher) {
    print_error('accessdenied', 'error');
}
require_sesskey();

// In group mode the student's own group applies.
$group = groups_get_activity_group($cm);
if ($groupid !== 0 && (int)$group !== $groupid) {
    $groupid = (int)$group;
}

$fail = function(string $lang) use ($cmid, $groupid) {
    redirect(new moodle_url('/mod/collaborativefolders/view.php#folder-' . $groupid, ['id' => $cmid]),
        get_string($lang, 'mod_collaborativefolders'), null,
        \core\output\notification::NOTIFY_ERROR);
};

if ($formkey !== 'new') {
    // Manage forms (existing re-shares) post to view.php; only the add form belongs here.
    $fail('reshare_failed');
}

try {
    $userclient = new \mod_collaborativefolders\local\clients\user_folder_access(
        new \moodle_url('/mod/collaborativefolders/authorise.php', [
            'action' => 'login',
            'id' => $cmid,
            'sesskey' => sesskey(),
        ])
    );
} catch (\mod_collaborativefolders\configuration_exception $e) {
    $fail('problem_nosystemconnection');
}
try {
    $systemclient = new \mod_collaborativefolders\local\clients\system_folder_access();
} catch (\mod_collaborativefolders\configuration_exception $e) {
    $systemclient = null;
}

\mod_collaborativefolders\view_controller::handle_reshare_add($cm, $context, $userclient, $systemclient);
