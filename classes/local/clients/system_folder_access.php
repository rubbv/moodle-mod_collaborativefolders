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
 * ownCloud client wrapper, intended for operations on a system account.
 * No interaction for login is supported; instead it assumes that the system account
 * was connected by an administrator in the "OAuth 2 services" settings page.
 *
 * @package    mod_collaborativefolders
 * @copyright  2017 Jan Dageförde (Learnweb, University of Münster)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_collaborativefolders\local\clients;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/webdavlib.php');
use mod_collaborativefolders\configuration_exception;
use mod_collaborativefolders\issuer_management;
use mod_collaborativefolders\local\sharing\share_exists_exception;
use mod_collaborativefolders\local\sharing\share_failed_exception;
use mod_collaborativefolders\local\sharing\share_not_found_exception;
use repository_nextcloud\ocs_client;
use mod_collaborativefolders\local\clients\cf_ocs_client;

/**
 * ownCloud client wrapper, intended for operations on a system account.
 * No interaction for login is supported; instead it assumes that the system account
 * was connected by an administrator in the "OAuth 2 services" settings page.
 *
 * @package    mod_collaborativefolders
 * @copyright  2017 Jan Dageförde (Learnweb, University of Münster)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class system_folder_access {
    use webdav_client_trait;

    /**
     * client instance for server access using the system account
     * @var \webdav_client
     */
    private $webdav = null;

    /**
     * Basepath for WebDAV operations
     * @var string
     */
    private $davbasepath;

    /**
     * OCS Rest client for a system account
     * @var \mod_collaborativefolders\local\clients\cf_ocs_client
     */
    private $ocsclient = null;

    /**
     * OAuth 2 system account client
     * @var \core\oauth2\client
     */
    private $systemclient;

    /**
     * OAuth 2 issuer
     * @var \core\oauth2\issuer
     */
    private $issuer;

    /**
     * Additional scopes needed by the system account. Currently, ownCloud does not actually support/use scopes, so
     * this is intended as a hint at required functionality and will help declare future scopes.
     */
    const SCOPES = 'files ocs';

    /**
     * Construct the wrapper and initialise the clients.
     * @throws \mod_collaborativefolders\configuration_exception if essential data is missing.
     */
    public function __construct() {
        // Get issuer and system account client. Fail early, if needed.
        $selectedissuer = get_config("collaborativefolders", "issuerid");
        if (empty($selectedissuer)) {
            throw new configuration_exception(get_string('incompletedata', 'mod_collaborativefolders'));
        }
        try {
            $this->issuer = \core\oauth2\api::get_issuer($selectedissuer);
        } catch (\dml_missing_record_exception $e) {
            // Issuer does not exist anymore.
            throw new configuration_exception(get_string('incompletedata', 'mod_collaborativefolders'));
        }

        if (!issuer_management::is_valid_issuer($this->issuer)) {
            throw new configuration_exception(get_string('incompletedata', 'mod_collaborativefolders'));
        }

        if (!$this->issuer->is_system_account_connected()) {
            throw new configuration_exception(get_string('incompletedata', 'mod_collaborativefolders'));
        }

        try {
            // Returns a client if access token valid (or successfully redeems refresh token), otherwise false/exception.
            $this->systemclient = self::get_system_oauth_client($this->issuer);
        } catch (\moodle_exception $e) {
            $this->systemclient = false;
        }
        if (!$this->systemclient) {
            throw new configuration_exception(get_string('technicalnotloggedin', 'mod_collaborativefolders'));
        }

        $this->ocsclient = new cf_ocs_client($this->systemclient);
    }

    /**
     * Get an authenticated oauth2 client using the system account.
     * This call uses the refresh token to get an access token.
     *
     * Modified from \core\oauth2\api::get_system_oauth_client() to create a
     * \mod_collaborateivefolders\local\client\system_client() instance, that stores the access token in the
     * application cache, to be shared by all users (not just linked to the current user).
     *
     * @param \core\oauth2\issuer $issuer
     * @return \core\oauth2\client|false An authenticated client (or false if the token could not be upgraded)
     * @throws \moodle_exception Request for token upgrade failed for technical reasons
     */
    private static function get_system_oauth_client(\core\oauth2\issuer $issuer) {
        $systemaccount = \core\oauth2\api::get_system_account($issuer);
        if (empty($systemaccount)) {
            return false;
        }
        // Get all the scopes!
        $scopes = \core\oauth2\api::get_system_scopes_for_issuer($issuer);

        $client = new system_client($issuer, null, $scopes, true);

        if (!$client->is_logged_in()) {
            if (!$client->upgrade_refresh_token($systemaccount)) {
                return false;
            }
        }
        return $client;
    }

    /**
     * The cron process may have refreshed the system token in the background without telling us,
     * so check to see if we need to generate a new token.
     */
    private function verify_system_access() {
        $response = $this->ocsclient->call('get_shares', [
            'path' => '/',
            'reshares' => false,
            'subfiles' => false,
        ]);
        $xml = simplexml_load_string($response);
        if ($xml === false || (string)$xml->meta->status !== 'ok') {
            // Connection not working - try refreshing the token.
            $systemaccount = \core\oauth2\api::get_system_account($this->issuer);
            $this->systemclient->upgrade_refresh_token($systemaccount);
        }
    }

    /**
     * Get the existing share of the given path to the given user.
     * The share is expected to live directly on the folder (as created by generate_share()).
     *
     * @param string $path
     * @param string $username
     * @return \SimpleXMLElement|null Share element of the user (or null if not found)
     */
    public function get_existing_share(string $path, string $username): ?\SimpleXMLElement {
        return $this->get_folder_shares($path)[$username] ?? null;
    }

    /**
     * List ALL direct user shares of the given folder in ONE OCS call, keyed by the
     * recipient's username (share_with).
     *
     * Needed by the access widget: it renders one row per folder user, and calling
     * get_existing_share() per user would issue the same get_shares(path) request N
     * times per page load (200 users = 200 identical remote calls).
     *
     * @param string $path Folder path as owned by the system account.
     * @return array<string, \SimpleXMLElement> username => share element (empty on remote error).
     */
    public function get_folder_shares(string $path): array {
        $result = [];
        try {
            $response = $this->ocsclient->call('get_shares', [
                'path' => $path,
                'reshares' => false,
                'subfiles' => false,
            ]);
        } catch (\moodle_exception $e) {
            return $result;
        }
        $xml = simplexml_load_string($response);
        if ($xml === false || (string)$xml->meta->status !== 'ok' || $xml->data === null) {
            return $result;
        }
        foreach ($xml->data->element as $share) {
            $username = (string)$share->share_with;
            if ($username !== '' && !isset($result[$username])) {
                $result[$username] = $share;
            }
        }
        return $result;
    }

    /**
     * Find a user's share element within a `data` node of a get_shares response.
     * @param \SimpleXMLElement|null $data
     * @param string $username
     * @return \SimpleXMLElement|null
     */
    private static function find_share_element(\SimpleXMLElement $data, string $username): ?\SimpleXMLElement {
        if ($data === null) {
            return null;
        }
        foreach ($data->element as $share) {
            if ((string)$share->share_with === $username) {
                return $share;
            }
        }
        return null;
    }

    /**
     * Change the permissions of an existing user share of a folder (US-4).
     * Permissions are the OCS bitmask: 1=read, 2=update, 4=create, 8=delete, 16=share
     * (e.g. 31=all, 15=read/update/create/delete, 1=read-only).
     *
     * @param string $path path of the folder as owned by the system account.
     * @param string $username Receiving user of the share.
     * @param int $permissions New permissions bitmask.
     * @throws share_not_found_exception If no share of $username to $path exists.
     * @throws share_failed_exception If the OCS API call failed.
     */
    public function update_share_permissions(string $path, string $username, int $permissions): void {
        $share = $this->get_existing_share($path, $username);
        if ($share === null) {
            throw new share_not_found_exception(get_string('share_not_found_exception', 'mod_collaborativefolders', $username));
        }
        $shareid = (int)$share->id;
        // Use the dedicated update_share() wrapper: it sends the permissions as a raw
        // url-encoded body with an explicit x-www-form-urlencoded content type. The core
        // call() default (multipart/form-data with an array body) is rejected by NC 34
        // for PUT (400: no update parameter found).
        $response = $this->ocsclient->update_share($shareid, $permissions);
        $xml = simplexml_load_string($response);
        if ($xml === false || (string)$xml->meta->status !== 'ok') {
            throw new share_failed_exception(get_string('ocserror', 'mod_collaborativefolders'));
        }
    }

    /**
     * Delete the existing user share of a folder (fallback for permission changes
     * that the remote system refuses, e.g. downgrading below the required minimum).
     *
     * @param string $path path of the folder as owned by the system account.
     * @param string $username Receiving user of the share.
     * @throws share_not_found_exception If no share of $username to $path exists.
     * @throws share_failed_exception If the OCS API call failed.
     */
    public function delete_share(string $path, string $username): void {
        $share = $this->get_existing_share($path, $username);
        if ($share === null) {
            throw new share_not_found_exception(get_string('share_not_found_exception', 'mod_collaborativefolders', $username));
        }
        $response = $this->ocsclient->call('delete_share', [
            'share_id' => (int)$share->id,
        ]);
        $xml = simplexml_load_string($response);
        if ($xml === false || (string)$xml->meta->status !== 'ok') {
            throw new share_failed_exception(get_string('ocserror', 'mod_collaborativefolders'));
        }
    }

    /**
     * Change the permissions of a user share by its NC share id (US-4 sync of student
     * re-shares: the id from the re-share table addresses the exact share, unlike
     * path+recipient matching which would be ambiguous when the same user also holds a
     * direct share of the folder).
     *
     * @param int $shareid Id of the share to change.
     * @param int $permissions New permissions bitmask.
     * @throws share_failed_exception If the OCS call failed.
     */
    public function update_share_permissions_by_id(int $shareid, int $permissions): void {
        // Same content-type constraint as update_share_permissions(): NC 34 rejects the
        // multipart default for PUT.
        $response = $this->ocsclient->update_share($shareid, $permissions);
        $xml = simplexml_load_string($response);
        if ($xml === false || (string)$xml->meta->status !== 'ok') {
            throw new share_failed_exception(get_string('ocserror', 'mod_collaborativefolders'));
        }
    }

    /**
     * Delete a user share of a folder by its NC share id (US-4 sync of student re-shares and
     * the US-3 heal path: the OCS response of a get_shares listing does not expose the
     * share's initiator, so the plugin tracks its re-shares in the DB and addresses them
     * by id). The share must be visible to the system account (owner of the folder).
     *
     * @param int $shareid Id of the share to delete.
     * @throws share_failed_exception If the OCS call failed.
     */
    public function delete_share_by_id(int $shareid): void {
        $response = $this->ocsclient->call('delete_share', [
            'share_id' => $shareid,
        ]);
        $xml = simplexml_load_string($response);
        if ($xml === false || (string)$xml->meta->status !== 'ok') {
            throw new share_failed_exception(get_string('ocserror', 'mod_collaborativefolders'));
        }
    }

    /**
     * Create a share of a FILE or SUBFOLDER inside the collaborative folder with a specific
     * user (US-4, file granularity). Unlike generate_share() (which creates the folder first
     * via WebDAV), the item must already exist.
     *
     * Permission bits: NC clamps file shares to max 7 (no create/delete bits), so the plugin
     * only offers 1 (read) and 3 (read+update) for files (verified on dev NC 34.0.5, S25).
     *
     * @param string $path Path of the file/sub-folder as owned by the system account
     *        (home-relative, e.g. '/ (site)/Course (id X)/mod_collaborativefolders/…').
     * @param string $username Receiving user's NC/SciEbo username.
     * @param int $permissions New permissions bitmask (1 or 3 for files, 15/31 for folders).
     * @return \SimpleXMLElement The share element returned by OCS. NOTE: if the recipient
     *        already holds access to the item, NC returns status "ok" together with the
     *        EXISTING share (dedup) - the caller must verify via get_existing_share().
     * @throws share_failed_exception If calling the OCS API resulted in an unknown state.
     */
    public function generate_file_share(string $path, string $username, int $permissions): \SimpleXMLElement {
        $this->verify_system_access();

        $params = [
            'path' => $path,
            'shareType' => ocs_client::SHARE_TYPE_USER,
            'shareWith' => $username,
            'permissions' => $permissions,
        ];
        $response = $this->ocsclient->call('create_share', $params);

        $xml = simplexml_load_string($response);

        if ($xml === false) {
            throw new share_failed_exception(get_string('ocserror', 'mod_collaborativefolders'));
        }

        if ((string)$xml->meta->status === 'ok') {
            return $xml->data;
        }

        if ((string)$xml->meta->statuscode === '404') {
            // The item does not exist (e.g. renamed by the recipient in the meantime -
            // stale view, see S25 finding P4).
            throw new share_failed_exception(get_string('fileshare_notfound', 'mod_collaborativefolders'));
        }

        if ((string)$xml->meta->statuscode === '403') {
            // Already shared with the specific user (dedup); require calling code to find out its state.
            throw new share_exists_exception();
        }

        throw new share_failed_exception(get_string('ocserror', 'mod_collaborativefolders'));
    }

    /**
     * Change the permissions of a tracked file share (US-4, file granularity) by its NC share id.
     * S25 design decision: PUT is the primary path (verified functional on dev NC 34.0.5,
     * incl. foreign re-shares); if NC refuses (e.g. the S22 403 situation that could not be
     * reproduced), the caller falls back to delete + re-create.
     *
     * @param int $shareid Id of the share to change.
     * @param int $permissions New permissions bitmask (1 or 3 for files).
     * @throws share_failed_exception If the OCS call failed.
     */
    public function update_file_share_by_id(int $shareid, int $permissions): void {
        $this->update_share_permissions_by_id($shareid, $permissions);
    }

    /**
     * List the items (files and sub-folders) of the collaborative folder for the
     * teacher's file picker (US-4, file granularity) via WebDAV PROPFIND.
     *
     * Two modes:
     *  - recursive (default): the whole tree in one PROPFIND (S25 finding P5: ~100 files
     *    take ~0.5 s - acceptable for small folders).
     *  - lazy (recursive = false): ONLY the direct children of the folder - used by the
     *    lazy file picker, which expands sub-folders on demand (scales to thousands of
     *    files; each request stays tiny).
     *
     * @param string $path Path of the folder as owned by the system account (no leading '/').
     * @param int $maxnodes Safety cap on the number of returned nodes.
     * @param bool $recursive Whether to descend into sub-folders (false = direct children only).
     * @return array[] Flat list of ['name' => short name, 'path' => folder-relative path (no
     *         leading '/', '/'-separated; append to the folder path for OCS calls), 'isdir' => bool].
     *         Order: depth-first (recursive) or listing order (lazy).
     * @throws \moodle_exception on connection error.
     */
    public function list_folder_tree(string $path, int $maxnodes = 1000, bool $recursive = true): array {
        $this->initiate_webdavclient($this->systemclient);
        if (!$this->webdav->open()) {
            throw new \moodle_exception(get_string('socketerror', 'mod_collaborativefolders'));
        }

        $base = rtrim($this->davbasepath, '/');
        $root = $base . '/' . ltrim($path, '/');
        // Folder-relative prefix to strip from the DAV-absolute paths (caller operates relative
        // to the (group) folder, so returned paths can be appended to the folder path for OCS).
        $rootrel = ltrim(substr($root, strlen($base) + 1), '/');
        $result = [];
        $count = 0;

        // Iterative depth-first traversal (avoids recursion limits on deep trees).
        $queue = [$root];
        while ($queue !== []) {
            $current = array_pop($queue);
            $entries = $this->webdav->ls($current);
            if ($entries === false || !is_array($entries)) {
                // Listing failed (transient error or permissions): skip this subtree.
                continue;
            }
            foreach ($entries as $entry) {
                if (!isset($entry['href'])) {
                    continue;
                }
                // ls() returns URL-encoded hrefs; decode them so comparisons against the
                // (unencoded) WebDAV paths work, then re-strip the DAV base prefix.
                $href = urldecode(rtrim((string)$entry['href'], '/'));
                // ls() returns the requested folder itself plus its children; skip the folder.
                if ($href === $root || $href === $current) {
                    continue;
                }
                $relative = substr($href, strlen($base) + 1);
                $relative = ltrim($relative, '/');
                if ($rootrel !== '' && strpos($relative, $rootrel . '/') === 0) {
                    $relative = substr($relative, strlen($rootrel) + 1);
                }
                if ($relative === '') {
                    continue;
                }
                $isdir = !empty($entry['resourcetype']) && strpos((string)$entry['resourcetype'], 'collection') !== false;
                $result[] = ['name' => basename($href), 'path' => $relative, 'isdir' => $isdir];
                if ($isdir && $recursive) {
                    $queue[] = $href;
                }
                if (++$count >= $maxnodes) {
                    $this->webdav->close();
                    return $result;
                }
            }
        }

        $this->webdav->close();
        return $result;
    }

    /**
     * Method for share creation in ownCloud. A folder is shared privately with a specific user.
     *
     * @param string $path path to the folder (relative to sharing private storage).
     * @param string $username Receiving ownCloud username.
     * @param string|null $chosenname (optional) the name of the shared folder within the user's ownCloud
     * @param int $permissions (optional) permissions bitmask, defaults to all permissions.
     * @return \SimpleXMLElement Excerpt from the XML response on success.
     * @throws share_exists_exception If the folder had already been shared prior.
     * @throws share_failed_exception If calling the OCS API resulted in an unknown state.
     */
    public function generate_share(string $path, string $username, string|null $chosenname = null, int $permissions = ocs_client::SHARE_PERMISSION_ALL) {
        $this->verify_system_access();

        if (!$this->make_folder($path)) {
            throw new share_failed_exception('webdaverror', 'mod_collaborativefolders');
        }

        $params = [
            'path' => $path,
            'shareType' => ocs_client::SHARE_TYPE_USER,
            'shareWith' => $username,
            'permissions' => $permissions,
        ];
        if ($chosenname !== null) {
            $chosenname = \core_text::substr($chosenname, 0, 64); // Make sure the name is <= 64 characters.
            $params['name'] = $chosenname;
        }
        $response = $this->ocsclient->call('create_share', $params);

        $xml = simplexml_load_string($response);

        if ($xml === false) {
            throw new share_failed_exception(get_string('ocserror', 'mod_collaborativefolders'));
        }

        if ((string)$xml->meta->status === 'ok') {
            // Share successfully created.
            return $xml->data;
        }

        if ((string)$xml->meta->statuscode === '403') {
            // Already shared with the specific user; require calling code to find out its name.
            throw new share_exists_exception();
        }

        throw new share_failed_exception(get_string('ocserror', 'mod_collaborativefolders'));
    }

    /**
     * Get the existing share for the given path to the given user
     * @param string $path
     * @param string $username
     * @return string|null
     */
    public function get_existing_share_path(string $path, string $username) {
        $share = $this->get_existing_share($path, $username);
        if ($share === null) {
            return null;
        }
        return (string)$share->file_target;
    }

    /**
     * Method for creation of folders for collaborative work. It is only meant to be called by the
     * concerning ad hoc task from collaborativefolders.
     *
     * @param string $path specific path of the groupfolder.
     * @param bool $recursive set to true to check + create all folders in the path
     * @return int status code received from the client.
     * @throws \moodle_exception on connection error.
     */
    public function make_folder($path, $recursive = true): int {
        $this->initiate_webdavclient($this->systemclient);
        if (!$this->webdav->open()) {
            throw new \moodle_exception(get_string('socketerror', 'mod_collaborativefolders'));
        }
        if ($recursive) {
            $result = true;
            $parts = array_filter(explode('/', $path));
            $currpath = rtrim($this->davbasepath, '/');
            foreach ($parts as $part) {
                $currpath .= '/' . $part;
                if (!$this->webdav->is_dir($currpath)) {
                    // Folder doesn't already exist.
                    if (!$this->rename_by_id($currpath)) {
                        // Couldn't fix by renaming an existing folder - create a new folder.
                        $result = $result && $this->webdav->mkcol($currpath);
                    }
                }
            }
        } else {
            $result = $this->webdav->mkcol($this->davbasepath . $path);
        }
        $this->webdav->close();
        return $result;
    }

    /**
     * See if the given folder does exist, but the course / activity has been renamed.
     * If it has been renamed, then rename the webdav folder.
     * @param string $path the path to check
     * @return bool true if we managed to locate a suitable folder
     */
    public function rename_by_id($path) {
        $idregex = '| \(id (\d+)\)$|';
        if (!preg_match($idregex, $path, $matches)) {
            return false;
        }
        [, $id] = $matches;
        $idmatch = '| \(id ' . $id . '\)$|';
        $legacyidmatch = '|_id_' . $id . '$|'; // For folders created with earlier versions of mod_collaborativefolders.
        $dir = dirname($path);
        $files = $this->webdav->ls($dir);
        if (!$files) {
            return false;
        }
        foreach ($files as $file) {
            $filepath = urldecode(rtrim($file['href'], '/'));
            if ($filepath === $dir) {
                continue;
            }
            if ($file['resourcetype'] !== 'collection') {
                continue;
            }

            if (
                substr($filepath, -strlen($idmatch)) === $idmatch ||
                substr($filepath, -strlen($legacyidmatch)) === $legacyidmatch
            ) {
                // We've found a folder with the same id, but a different name - rename the folder.
                if (!$this->webdav->move($filepath, $path, false)) {
                    return false;
                }
                return true;
            }
        }

        return false;
    }
}
