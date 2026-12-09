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
 * English strings for collaborativefolders module.
 *
 * @package    mod_collaborativefolders
 * @copyright  2017 Project seminar (Learnweb, University of Münster)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['accessfolders'] = 'Folder access';
$string['activityoverview'] = 'Collaborative folder';
$string['btnlogin'] = 'Login';
$string['btnlogout'] = 'Logout ({$a})';
$string['cachedef_token'] = 'OAuth system client token';
$string['cachedef_userinfo'] = 'OAuth user client user info';
$string['cannotaccess'] = 'If the above link does not work, and you cannot find the folder, click the button on the left to reset the share. This helps you regain access without making changes to the files within that folder.';
$string['cannotaccessheader'] = 'No access?';
$string['chooseissuer'] = 'Issuer';
$string['collaborativefolders'] = 'Collaborative folder';
$string['collaborativefolders:addinstance'] = 'Add a new collaborative folder';
$string['collaborativefolders:isteacher'] = 'When viewing, be considered a non-student (with restricted access)';
$string['collaborativefolders:view'] = 'View a collaborative folder';
$string['collaborativefoldersname'] = 'Collaborative folder name';
$string['collaborativefoldersname_help'] = 'Enter a new name that will be shown in the course homepage.';
$string['configuration_exception'] = 'An error in the configuration of the OAuth 2 client occurred: {$a}';
$string['creationstatus'] = 'Folder status';
$string['creationstatus_created'] = 'Folder(s) created';
$string['creationstatus_pending'] = 'Folder(s) will be created soon';
$string['edit_after_creation'] = 'Please consider that teacher access and group-related settings cannot be changed after this activity is created.';
$string['error_illegalpathchars'] = 'A valid folder or path name must be entered. Use \'/\' (slash) to delimit directories of a path.';
$string['eventlinkgenerated'] = 'A user-specific share to a collaborative folder was created successfully.';
$string['folder'] = 'Folder';
$string['foldershared'] = 'The folder was successfully shared to your {$a}.';
$string['getaccess'] = 'Get access';
$string['grouplabel'] = 'Group: {$a}';
$string['groupmode'] = 'Mode';
$string['groupmode_off'] = 'One folder for the entire course';
$string['groupmode_on'] = 'One folder per group';
$string['groups'] = 'Groups';
$string['incompletedata'] = 'Please check the module settings. Either no OAuth 2 issuer is selected or no corresponding system account is connected.';
$string['issuer_choice_unconfigured'] = '(unconfigured)';
$string['issuervalidation_invalid'] = 'Currently the {$a} issuer is active, however it does not implement all necessary endpoints. The plugin will not work. Please choose a valid issuer.';
$string['issuervalidation_notconnected'] = 'Currently the valid {$a} issuer is active, but no system account is connected. The plugin will not work. Please connect a system account.';
$string['issuervalidation_valid'] = 'Currently the {$a} issuer is valid and active.';
$string['issuervalidation_without'] = 'You have not selected an OAuth 2 issuer yet.';
$string['loginfailure'] = 'A problem occurred: Not authorised to connect to {$a}.';
$string['loginfailure_usermismatch'] = '{$a->service} reports you as "{$a->remote}", but in Moodle you are logged in as "{$a->local}". For security, the connection was refused. Please <a href="{$a->logout}" target="_blank" rel="noopener">log out of {$a->service} in your browser</a>, then log in as "{$a->local}" there and connect again.';
$string['loginsuccess'] = 'Successfully authorised to connect to {$a}.';
$string['logoutsuccess'] = 'Successfully logged out from {$a}. Note: your browser remains logged in to {$a}; if you are sharing this computer, please log out of {$a} in the browser as well.';
$string['modulename'] = 'Collaborative folder';
$string['modulename_help'] = 'Use collaborative folders to create folders in the cloud (ownCloud, Nextcloud) for students for collaborative work. The folder is shared individually with members of the chosen groups as soon as they like. You do not need to collect any email addresses from your participants, everything is automated!';
$string['modulenameplural'] = 'Collaborative folders';
$string['namefield'] = 'Name';
$string['namefield_explanation'] = 'Choose a name under which the shared folder will be stored in your {$a}.';
$string['namemismatch'] = 'Warning: this folder was shared with \'{$a->link}\' but you are logged in as \'{$a->current}\' - you may need to switch logins to access the files.';
$string['no_right_issuers'] = 'None of the existing issuers implement all required endpoints. Please register an appropriate issuer.';
$string['nocollaborativefolders'] = 'There are no collaborative folders in this course.';
$string['nogroups'] = 'No groups';
$string['notcreated'] = 'Folder {$a} not created. ';
$string['notingroup'] = 'You are not in any groups, so you do not have access to any folders.';
$string['oauth2serviceslink'] = '<a href="{$a}" title="Link to OAuth 2 services configuration">OAuth 2 services configuration</a>';
$string['ocserror'] = 'An error with the OCS sharing API occurred.';
$string['openinowncloud'] = 'Open in {$a}';
$string['permissions'] = 'Permissions';
$string['permissions_all'] = 'Read, edit, share (all)';
$string['permissions_header'] = 'Folder access of users';
$string['permissions_deleted'] = 'Remove access (delete share)';
$string['permissions_readonly'] = 'Read only';
$string['permissions_readwrite'] = 'Read and edit';
$string['permissions_read'] = 'Read only';
$string['fileshare_header'] = 'File access of users';
$string['fileshare_hint'] = 'Grant or manage access to single files or sub-folders (in addition to the folder access above). Note: items inside the shared folder cannot be hidden from a user who has full folder access - use the folder permissions above to restrict overall access.';
$string['access_header'] = 'Access to the course folder and its files';
$string['access_current'] = 'Current accesses';
$string['fileshare_grant'] = 'Grant access';
$string['fileshare_folderitem'] = 'Whole course folder';
$string['fileshare_users'] = 'Grant access to:';
$string['fileshare_usersplaceholder'] = 'Search and select users…';
$string['fileshare_nonc'] = 'no SciEbo connection';
$string['fileshare_userunconnected'] = 'User {$a} (no Moodle profile)';
$string['fileshare_files'] = 'Files';
$string['fileshare_btnupdate'] = 'Apply';
$string['fileshare_removeaccess'] = 'No access';
$string['fileshare_removal_done'] = 'The access was removed.';
$string['access_folder'] = 'Course folder';
$string['fileshare_nothidden'] = '–';
$string['access_filter'] = 'Filter users';
$string['access_filternone'] = 'No user matches the filter.';
$string['access_folderlevel'] = 'Folder:';
$string['fileshare_items'] = 'To what (each with its permission level):';
$string['selectall'] = 'All';
$string['fileshare_folderrequired'] = 'Please select the whole course folder as well - file access is granted on top of the folder access.';
$string['fileshare_noselection'] = 'Please select at least one user and one item.';
$string['fileshare_student'] = 'Student: {$a}';
$string['fileshare_item'] = 'Item (relative to the course folder)';
$string['fileshare_actions'] = 'Actions';
$string['fileshare_select'] = 'Select';
$string['fileshare_nonexistent'] = 'No file shares yet.';
$string['fileshare_btnadd'] = 'Add file/sub-folder shares…';
$string['fileshare_btnremove'] = 'Remove';
$string['fileshare_btnapply'] = 'Apply selected files';
$string['fileshare_loading'] = 'Loading folder contents…';
$string['fileshare_load_error'] = 'The folder contents could not be loaded. Please try again.';
$string['fileshare_empty'] = 'The course folder contains no files yet.';
$string['fileshare_add_done'] = '{$a->count} file share(s) granted.';
$string['fileshare_add_partial'] = 'Some file shares were granted, but a few failed - please check the remote system.';
$string['fileshare_update_done'] = 'The permissions of the file share were updated.';
$string['fileshare_remove_done'] = 'The file share was removed.';
$string['fileshare_failed'] = 'The file share operation failed. Please try again.';
$string['fileshare_notfound'] = 'The file does not exist in the course folder (it may have been renamed).';
$string['btnapplyfileshares'] = 'Apply';
$string['privacy:metadata:collaborativefolders_fileshare'] = 'Information about file/sub-folder shares that a teacher granted to the user';
$string['privacy:metadata:collaborativefolders_fileshare:cmid'] = 'The course module this file share is associated with';
$string['privacy:metadata:collaborativefolders_fileshare:groupid'] = 'The Moodle course group the file share relates to';
$string['privacy:metadata:collaborativefolders_fileshare:permissions'] = 'The permissions (access rights) of the file share';
$string['privacy:metadata:collaborativefolders_fileshare:path'] = 'The path of the shared file or sub-folder within the course folder';
$string['privacy:metadata:collaborativefolders_fileshare:shareid'] = 'The identifier of the file share in the remote system';
$string['privacy:metadata:collaborativefolders_fileshare:userid'] = 'The Moodle user the file is shared with';
$string['privacy:metadata:collaborativefolders_reshare:path'] = 'The path of the re-shared item within the folder (NULL = the folder itself)';
$string['permissions_user'] = 'User';
$string['permissions_none'] = 'No access';
$string['permissions_folder'] = 'Folder name';
$string['permission_change_failed'] = 'The permissions could not be changed in {$a}. The remote system rejected the change; the share remains as it was.';
$string['permission_deleted_done'] = 'The user\'s access to the folder was removed in {$a}. Files in the folder are not affected.';
$string['permission_edit_done'] = 'The user\'s access to the folder now includes editing in {$a}.';
$string['permission_readonly_done'] = 'The user\'s access to the folder is now read-only in {$a}. Editing was revoked.';
$string['permission_sync_failed'] = 'Note: some re-shares created by the user could not be adjusted in the remote system and need to be checked by an administrator.';
$string['privacy:metadata:collaborativefolders_link:permissions'] = 'The permissions (access rights) of the folder share';
$string['reshare_added_done'] = 'The other student was granted access to your folder.';
$string['reshare_added_partial'] = 'Most of the selection was shared; a few items failed (the remote system refused them).';
$string['reshare_added_some'] = 'The new items were shared; the student already had access to the rest of the selection.';
$string['reshare_already_shared'] = 'This student already has access to the folder, so nothing new was shared.';
$string['reshare_current'] = 'Your re-shares';
$string['reshare_deleted_done'] = 'The other student was removed from your folder. Files in the folder are not affected.';
$string['reshare_failed'] = 'The re-share could not be changed. The remote system rejected the change; nothing was changed.';
$string['reshare_filter'] = 'Filter re-shares';
$string['reshare_folderitem'] = 'Whole course folder';
$string['reshare_folderrequired'] = 'Please select the whole course folder as well - file access is shared on top of the folder access.';
$string['reshare_header'] = 'Share this folder with another student';
$string['reshare_item'] = 'Item (relative to the course folder)';
$string['reshare_item_label'] = 'Item';
$string['reshare_items'] = 'To what (each with its permission level):';
$string['reshare_norecipients'] = 'No other student with access to this folder is available as a recipient yet.';
$string['reshare_no_access'] = 'Re-sharing is not available: you do not have the permission to share this folder.';
$string['reshare_manage_only'] = 'You currently do not have the permission to share this folder, so you can only remove your re-shares here. New re-shares and permission changes are not possible.';
$string['reshare_permissions_label'] = 'Permissions';
$string['reshare_recipient_label'] = 'Student';
$string['reshare_updated_done'] = 'The other student\'s permissions for your folder were updated.';
$string['btnaddstudent'] = 'Add student';
$string['btnapplypermissions'] = 'Apply';
$string['btnapplyreshare'] = 'Apply';
$string['overview'] = 'Overview';
$string['pluginadministration'] = 'Collaborative folder administration';
$string['pluginname'] = 'Collaborative folder';
$string['privacy:metadata:collaborativefolders_link'] = 'Information about folders that have been shared to users';
$string['privacy:metadata:collaborativefolders_link:cmid'] = 'The course module this folder share is associated with';
$string['privacy:metadata:collaborativefolders_link:groupid'] = 'The Moodle course group the shared folder relates to';
$string['privacy:metadata:collaborativefolders_link:link'] = 'The name given to the folder when it was shared';
$string['privacy:metadata:collaborativefolders_link:owncloudusername'] = 'The OwnCloud user that the folder was shared with';
$string['privacy:metadata:collaborativefolders_link:userid'] = 'The Moodle user the folder was shared with';
$string['privacy:metadata:collaborativefolders_reshare'] = 'Information about folder re-shares that users created themselves for other students';
$string['privacy:metadata:collaborativefolders_reshare:cmid'] = 'The course module this re-share is associated with';
$string['privacy:metadata:collaborativefolders_reshare:groupid'] = 'The Moodle course group the re-shared folder relates to';
$string['privacy:metadata:collaborativefolders_reshare:permissions'] = 'The permissions (access rights) of the re-share';
$string['privacy:metadata:collaborativefolders_reshare:recipient'] = 'The remote-system user the folder was re-shared with';
$string['privacy:metadata:collaborativefolders_reshare:shareid'] = 'The identifier of the re-share in the remote system';
$string['privacy:metadata:collaborativefolders_reshare:userid'] = 'The Moodle user who created the re-share';
$string['problem_misconfiguration'] = 'The plugin is not configured correctly or the server is not reachable. Please contact your administrator to resolve this issue.';
$string['problem_nosystemconnection'] = 'The system account is unable to connect to {$a}, so folders for this activity will not be created. Please inform the administrator about this.';
$string['problem_sharessuppressed'] = 'The system account is unable to connect to {$a->servicename}, so {$a->sharessuppressed} folders were not displayed. Please inform the administrator about this.';
$string['remotesystem'] = 'Connection to {$a}';
$string['resetpressed'] = 'Share reset. You can now obtain access to your folder again.';
$string['right_issuers'] = 'The following issuers implement the required endpoints: {$a}';
$string['servicename'] = 'Service display name';
$string['share_exists_exception'] = 'The folder is already shared with you. {$a}';
$string['share_failed_exception'] = 'Unable to share the folder with you: {$a}';
$string['share_not_found_exception'] = 'The folder is not shared with {$a} right now.';
$string['sharedtoowncloud'] = 'This folder has already been shared to your {$a}.';
$string['socketerror'] = 'The WebDAV socket could not be opened.';
$string['solveproblems'] = 'Solve problems';
$string['teacher_access'] = 'Teacher access';
$string['teacher_mode'] = 'Enable the teacher to have access to the folder.';
$string['teacher_mode_help'] = 'Usually only students have access to their folders. However, if this checkbox is checked, teachers will also be granted access. Note that this setting cannot be changed after creation.';
$string['teacheraccess_no'] = 'Folders remain private from teachers';
$string['teacheraccess_yes'] = 'Teachers have access to all folders';
$string['teachersnotallowed'] = 'Sorry, teachers are not allowed to view this content.';
$string['technicalnotloggedin'] = 'The system account is not logged in or does not have authorisation in the remote system.';
$string['unexpectedcode'] = 'An unexpected response status code ({$a}) was received.';
$string['usernotloggedin'] = 'You are currently not logged in at the remote system.';
$string['webdav_response_exception'] = 'WebDAV responded with an error: {$a}';
$string['webdaverror'] = 'WebDAV error code {$a}';
