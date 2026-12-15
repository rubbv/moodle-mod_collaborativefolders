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
 * ownCloud client wrapper, intended for operations on a user's private storage.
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
use mod_collaborativefolders\local\sharing\share_failed_exception;
use repository_nextcloud\ocs_client;

/**
 * ownCloud client wrapper, intended for operations on a user's private storage.
 *
 * @package    mod_collaborativefolders
 * @copyright  2017 Jan Dageförde (Learnweb, University of Münster)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class user_folder_access {
    use webdav_client_trait;

    /**
     * Additional scopes needed by the user account. Currently, ownCloud does not actually support/use scopes, so
     * this is intended as a hint at required functionality and will help declare future scopes.
     */
    const SCOPES = 'files';

    /**
     * User information cache key.
     */
    const USERINFO_CACHE_KEY = 1;

    /**
     * client instance for server access using the user's personal account
     * @var \webdav_client
     */
    private $webdav = null;

    /**
     * Basepath for WebDAV operations
     * @var string
     */
    private $davbasepath;

    /**
     * OAuth 2 user account client
     * @var \core\oauth2\client
     */
    private $userclient = null;

    /**
     * OAuth 2 issuer
     * @var \core\oauth2\issuer
     */
    private $issuer;

    /**
     * OCS client for the user account (US-3 re-shares).
     * @var \mod_collaborativefolders\local\clients\cf_ocs_client
     */
    private $ocsclient = null;

    /**
     * Construct the wrapper and initialise the user WebDAV client.
     * @param \moodle_url $oauthloginreturnurl URL that will be redirected to after the login callback has succeeded.
     * @throws configuration_exception If essential data is missing.
     */
    public function __construct(\moodle_url $oauthloginreturnurl) {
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

        $this->userclient = $this->get_user_oauth_client($oauthloginreturnurl);
        if (!$this->userclient) {
            throw new configuration_exception(get_string('incompletedata', 'mod_collaborativefolders'));
        }

        $this->ocsclient = new cf_ocs_client($this->userclient);
    }

    /**
     * Perform an OCS call and parse the XML response; throw on any non-ok status.
     * @param string $functionname Name of a function known to the OCS client.
     * @param array $functionargs Request parameters.
     * @return \SimpleXMLElement Parsed OCS response.
     * @throws share_failed_exception If the call failed or the response could not be parsed.
     */
    private function ocs_call_xml(string $functionname, array $functionargs): \SimpleXMLElement {
        $response = $this->ocsclient->call($functionname, $functionargs);
        $xml = simplexml_load_string($response);
        if ($xml === false || (string)$xml->meta->status !== 'ok') {
            throw new share_failed_exception(get_string('ocserror', 'mod_collaborativefolders'));
        }
        return $xml;
    }

    /**
     * Stage 1 of the US-3 graceful degradation: check whether the remote server advertises
     * the resharing capability (files_sharing.resharing = 1).
     * @return bool true if re-sharing is supported on the server at all.
     */
    public function resharing_supported(): bool {
        try {
            // The core client's share functions do not cover capabilities, so hit the v2 endpoint
            // directly with the same authentication.
            $xml = $this->user_ocs_get_xml('/ocs/v2.php/cloud/capabilities?format=xml');
        } catch (\moodle_exception $e) {
            return false;
        }
        if ($xml === false) {
            return false;
        }
        $resharing = $xml->data->capabilities->files_sharing->resharing;
        return $resharing !== null && (string)$resharing === '1';
    }

    /**
     * Perform a GET request against the OCS v2 API of the remote system using the user's
     * access token (the oauth2 client is a curl subclass; is_logged_in() attaches the Bearer header).
     * @param string $pathandquery Path and query string relative to the issuer base URL (e.g. '/ocs/v2.php/cloud/users?search=x&format=xml').
     * @return \SimpleXMLElement|null Parsed response (or null on request/parsing failure).
     */
    private function user_ocs_get_xml(string $pathandquery): ?\SimpleXMLElement {
        if (!$this->userclient->is_logged_in()) {
            return null;
        }
        $baseurl = rtrim($this->issuer->get('baseurl'), '/');
        $response = $this->userclient->get($baseurl . $pathandquery);
        if (empty($response) || $this->userclient->errno !== 0) {
            return null;
        }
        return simplexml_load_string($response) ?: null;
    }

    /**
     * Memo for get_incoming_share(): the page renders several widgets (folder info
     * block, re-share list, re-share form) that all need the same incoming share;
     * caching it avoids several identical OCS calls per page load.
     * @var bool
     */
    private $incoming_loaded = false;

    /**
     * Memoised incoming share result (see $incoming_loaded).
     * @var \SimpleXMLElement|null
     */
    private $incoming_cached = null;

    /**
     * Get the incoming share (from the system account) of the current user's collaborative folder.
     * The share's 'path' element is the NC folder name RELATIVE TO THE USER'S HOME and is the
     * exact value that must be used as the OCS 'path' parameter for re-shares (a leading '/'
     * results in 404, verified on NC 34). The query is run WITHOUT a path filter, because the
     * user-chosen Moodle-side folder name may differ from the actual NC name (S13 discrepancy)
     * and a wrong 'path' yields a 404 instead of a result.
     *
     * @return \SimpleXMLElement|null The incoming share element (or null if none found - stage 2 check fails).
     */
    public function get_incoming_share(): ?\SimpleXMLElement {
        if ($this->incoming_loaded) {
            return $this->incoming_cached;
        }
        try {
            // 'shared_with_me' must be true - it lists the shares the CURRENT user received, i.e.
            // the incoming share of the collaborative folder created by the system account.
            // (Verified on NC 34: 'reshares=true' is unreliable for this - it can also return
            // OTHER users' shares, 'reshares=false' returns none at all.)
            $xml = $this->ocs_call_xml('get_shares', [
                'shared_with_me' => 'true',
            ]);
        } catch (share_failed_exception $e) {
            // No such folder or remote error: treat as "no incoming share found"
            // (stage 2 check fails, widget stays hidden).
            $this->incoming_loaded = true;
            $this->incoming_cached = null;
            return null;
        }
        $username = $this->get_username();
        $candidates = [];
        foreach ($xml->data->element as $share) {
            if ((string)$share->share_type !== '0' || (string)$share->item_type !== 'folder') {
                continue;
            }
            // Prefer shares addressed to the current user.
            if ((string)$share->share_with === $username) {
                $this->incoming_loaded = true;
                $this->incoming_cached = $share;
                return $share;
            }
            $candidates[] = $share;
        }
        // Fallback: exactly one incoming folder share (some setups omit 'share_with').
        $this->incoming_loaded = true;
        $this->incoming_cached = (count($candidates) === 1) ? $candidates[0] : null;
        return $this->incoming_cached;
    }

    /**
     * List the current user's own re-shares of a folder (US-3 widget data).
     * @param string $folderpath Actual NC folder name in the user's home (from the incoming share's path).
     * @return \SimpleXMLElement[] List of share elements (id, share_with, permissions, ...).
     * @throws share_failed_exception
     */
    public function get_reshares(string $folderpath): array {
        $xml = $this->ocs_call_xml('get_shares', [
            'path' => $folderpath,
            'reshares' => false,
            'subfiles' => false,
        ]);
        $shares = [];
        // Verified on NC 34: 'reshares=false' + 'path' lists exactly the shares INITIATED by the
        // current user for that path - i.e. the own re-shares (the incoming share is not included).
        foreach ($xml->data->element as $share) {
            if ((string)$share->share_type === '0') {
                $shares[] = $share;
            }
        }
        return $shares;
    }

    /**
     * Create a re-share of a folder with another user (US-3).
     * NC enforces: the caller must hold the share permission (bit 16) on the folder and may not
     * grant more permissions than they hold themselves; both produce 403 (handled upstream).
     *
     * @param string $folderpath Actual NC folder name in the user's home (no leading '/').
     * @param string $username Receiving user's NC username.
     * @param int $permissions Permissions bitmask (1 read-only, 15 read+write+create+delete).
     * @return \SimpleXMLElement The created share element.
     * @throws share_failed_exception If the OCS call failed (incl. 403 'not allowed to reshare').
     */
    public function create_reshare(string $folderpath, string $username, int $permissions): \SimpleXMLElement {
        $xml = $this->ocs_call_xml('create_share', [
            'path' => $folderpath,
            'shareType' => ocs_client::SHARE_TYPE_USER,
            'shareWith' => $username,
            'permissions' => $permissions,
        ]);
        return $xml->data;
    }

    /**
     * Change the permissions of an existing re-share (US-3, uses the US-4 PUT mechanism).
     * @param int $shareid Id of the re-share.
     * @param int $permissions New permissions bitmask.
     * @throws share_failed_exception
     */
    public function update_reshare_permissions(int $shareid, int $permissions): void {
        $this->ocsclient->update_share($shareid, $permissions);
    }

    /**
     * Delete an existing re-share.
     * @param int $shareid Id of the re-share.
     * @throws share_failed_exception
     */
    public function delete_reshare(int $shareid): void {
        $this->ocs_call_xml('delete_share', ['share_id' => $shareid]);
    }

    /**
     * Delete the re-share (or any user share) with the given id using the current user's
     * own access token (US-3 heal path: NC does not cascade the removal of a user's parent
     * share to their re-shares, so an orphaned re-share must be dropped by its initiator).
     *
     * @param int $shareid Id of the share to delete.
     * @throws share_failed_exception
     */
    public function delete_share_by_id(int $shareid): void {
        $this->ocs_call_xml('delete_share', ['share_id' => $shareid]);
    }

    /**
     * List the current user's OWN re-shares of ALL items inside the collaborative
     * folder in ONE OCS call (S30 US-3 extension, combined list: the folder
     * re-share plus every file/sub-folder re-share).
     *
     * Verified on NC 34: 'get_shares?reshares=true' (without a path filter) lists
     * exactly the shares INITIATED by the current user for paths that are re-shares
     * (their incoming share is not included) - including re-shares of single files
     * and sub-folders (item_type file/folder, path home-relative). This is the
     * single source for the combined re-share list rendered to the student.
     *
     * @return \SimpleXMLElement[] List of share elements (id, share_with, permissions, path, item_type).
     * @throws share_failed_exception
     */
    public function get_own_reshares(): array {
        $xml = $this->ocs_call_xml('get_shares', [
            'reshares' => 'true',
        ]);
        $shares = [];
        foreach ($xml->data->element as $share) {
            if ((string)$share->share_type === '0') {
                $shares[] = $share;
            }
        }
        return $shares;
    }

    /**
     * List the items (files and sub-folders) of the user's collaborative folder from
     * the USER's OWN WebDAV view (S30 US-3 extension: the re-share picker). Only what
     * the student can see is selectable, so the picker uses this view instead of the
     * system account's view.
     *
     * @param string $path Path of the folder RELATIVE TO THE USER'S HOME (no leading '/').
     * @param int $maxnodes Safety cap on the number of returned nodes.
     * @param bool $recursive Whether to descend into sub-folders (false = direct children only).
     * @return array[] Flat list of ['name' => short name, 'path' => folder-relative path (no
     *         leading '/', '/'-separated; append to the folder path for OCS calls), 'isdir' => bool].
     * @throws \moodle_exception on connection error.
     */
    public function list_folder_tree(string $path, int $maxnodes = 1000, bool $recursive = true): array {
        $this->initiate_webdavclient($this->userclient);
        if (!$this->webdav->open()) {
            throw new \moodle_exception(get_string('socketerror', 'mod_collaborativefolders'));
        }

        $base = rtrim($this->davbasepath, '/');
        $root = $base . '/' . ltrim($path, '/');
        // Folder-relative prefix to strip from the DAV-absolute paths (caller operates
        // relative to the folder, so returned paths can be appended to the folder path
        // for OCS calls).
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
     * Get a cached user authenticated oauth client.
     * @param \moodle_url $oauthloginreturnurl URL that will be redirected to after the login callback has succeeded.
     * @return \core\oauth2\client
     */
    protected function get_user_oauth_client($oauthloginreturnurl) {
        if ($this->userclient !== null) {
            return $this->userclient;
        }

        $returnurl = clone($oauthloginreturnurl);
        $returnurl->param('sesskey', sesskey());

        $this->userclient = \core\oauth2\api::get_user_oauth_client($this->issuer, $returnurl, self::SCOPES);
        return $this->userclient;
    }

    /**
     * A method, which attempts to rename a given, privately shared, folder.
     *
     * @param string $pathtofolder path, which leads to the folder that needs to be renamed.
     * @param string $newname the name which needs to be set instead of the old.
     * @return array contains status (true means success, false failure) and content (generated
     *              link or error message) of the result.
     */
    public function rename($pathtofolder, $newname) {
        $this->initiate_webdavclient($this->userclient);

        $renamed = null;

        $ret = [];

        if ($this->webdav->open()) {
            // After the socket's opening, the WebDAV MOVE method has to be performed in
            // order to rename the folder.
            // TODO check number of slashes in `dst_path`.
            $renamed = $this->webdav->move($this->davbasepath . $pathtofolder, $this->davbasepath . '/' . $newname, false);
        } else {
            // If the socket could not be opened, a socket error needs to be returned.
            $ret['status'] = false;
            $ret['content'] = get_string('socketerror', 'mod_collaborativefolders');
            return $ret;
        }

        if ($renamed == 201) {
            // Folder successfully renamed. Name not returned because it is already known ($newname).
            $ret['status'] = true;
            return $ret;
        } else {
            // If the WebDAV operation failed, a error message, containing the specific response code,
            // is returned.
            $ret['status'] = false;
            $ret['content'] = get_string('webdaverror', 'mod_collaborativefolders', $renamed);
            return $ret;
        }
    }


    /**
     * Deletes the held access token.
     */
    public function log_out() {
        self::clear_userinfo_cache();
        $this->userclient->log_out();
    }

    /**
     * Returns the login link for this oauth request
     *
     * @return \moodle_url login url
     */
    public function get_login_url() {
        return $this->userclient->get_login_url();
    }

    /**
     * Function which checks whether the user is logged in on the ownCloud instance.
     *
     * @return bool false, if no Access Token is set or can be requested.
     */
    public function check_login(): bool {
        if (!$this->userclient->is_logged_in()) {
            self::clear_userinfo_cache();
            return false;
        }
        return true;
    }

    /**
     * This method is used to set a field for a specific user and course module in the collaborativefolders_link
     * database table. If the specific record already exists, it gets updated in the concerning field. Otherwise,
     * a new record is inserted into the table.
     *
     * @param int $cmid ID of the course module. Needed to specify the concrete activity instance.
     * @param int $groupid  the group ID to specify one particular folder.
     * @param string $userid ID of the user, which the value needs to be set for.
     * @param string $value the specific value, which needs to be set or updated.
     */
    public function store_link($cmid, $groupid, $userid, $value) {
        // TODO use persistent API instead.
        global $DB;

        $params = [
                'cmid' => $cmid,
                'groupid' => $groupid,
                'userid' => $userid,
        ];

        $record = $DB->get_record('collaborativefolders_link', $params);

        $params['link'] = $value;
        $params['owncloudusername'] = $this->get_username();
        $params = (object) $params;

        // If the record already exists, it gets updated. Otherwise, a new record is inserted.
        if (!$record) {
            $DB->insert_record('collaborativefolders_link', $params);
        } else {
            $params->id = $record->id;
            $DB->update_record('collaborativefolders_link', $params);
        }
    }

    /**
     * This method attempts to get a specific field from an entry in the collaborativefolders_link
     * database table. It is used to get a stored folder name or link for a specific user and course
     * module.
     *
     * @param int $cmid the course module ID. Needed to specify the concrete activity instance.
     * @param int $groupid the group ID to specify one particular folder.
     * @param string $userid ID of the user, which the value needs to be gotten for.
     * @return object|false
     */
    public function get_link($cmid, $groupid, $userid) {
        // TODO use persistent API instead.
        global $DB;

        $params = [
            'cmid' => $cmid,
            'groupid' => $groupid,
            'userid' => $userid,
        ];

        return $DB->get_record('collaborativefolders_link', $params);
    }

    /**
     * Get the session cache that stores the user info, to save on repeated webservice calls.
     * @return \cache
     */
    private static function get_userinfo_cache(): \cache {
        return \cache::make('mod_collaborativefolders', 'userinfo');
    }

    /**
     * Clear the cached user info.
     */
    private static function clear_userinfo_cache() {
        self::get_userinfo_cache()->delete(self::USERINFO_CACHE_KEY);
    }

    /**
     * Query ownCloud for information about the authorised user (cf. the /cloud/user endpoint of ownCloud OCS),
     * using the userinfo mappings defined in Moodle.
     * @return array|false Mapped information from the /cloud/user OCS endpoint (or false on error).
     */
    public function get_userinfo() {
        $cache = self::get_userinfo_cache();
        if ($user = $cache->get(self::USERINFO_CACHE_KEY)) {
            return $user;
        }
        $user = $this->userclient->get_userinfo();
        $cache->set(self::USERINFO_CACHE_KEY, $user);
        return $user;
    }

    /**
     * Return username.
     */
    public function get_username() {
        $userinfo = $this->get_userinfo();
        return $userinfo['username'];
    }

    /**
     * Returns the base URL of the remote system (with trailing slash),
     * e.g. for building the remote logout link in error messages.
     *
     * @return string Base URL with trailing slash.
     */
    public function get_remote_url(): string {
        return rtrim($this->issuer->get('baseurl'), '/') . '/';
    }

    /**
     * For a given folder name, generate an HTTP URL where a browser would find the folder.
     * It is not checked whether that folder would actually exist.
     * @param string $foldername Name of a folder
     * @return string URL where the folder should be found
     */
    public function link_from_foldername($foldername): string {
        $baseurl = rtrim($this->issuer->get('baseurl'), '/') . '/';
        return sprintf('%sindex.php/apps/files/?dir=/%s', $baseurl, urlencode($foldername));
    }
}
