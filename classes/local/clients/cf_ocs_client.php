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
 * OCS client for collaborativefolders: extends the core repository_nextcloud client
 * about the 'update_share' function (OCS v1 PUT .../shares/{id}), which is needed to
 * change the permissions of an existing user share (US-4).
 *
 * @package    mod_collaborativefolders
 * @copyright  2026 Learnweb, University of Münster
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace mod_collaborativefolders\local\clients;

use repository_nextcloud\ocs_client;

defined('MOODLE_INTERNAL') || die();

/**
 * OCS client with share update support (no core changes needed).
 *
 * @package    mod_collaborativefolders
 * @copyright  2026 Learnweb, University of Münster
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cf_ocs_client extends ocs_client {
    /**
     * Define relevant functions of the OCS API.
     *
     * Extends the core functions about 'update_share':
     * https://docs.nextcloud.com/server/latest/developer_manual/client_apis/OCS/ocs-share-api.html#update-share
     */
    public function get_api_functions() {
        $functions = parent::get_api_functions();
        // The core get_shares only knows 'path'/'reshares'/'subfiles'. Add 'shared_with_me',
        // which is needed to list the shares the current user RECEIVED (the incoming share of
        // the collaborative folder) - used by US-3 to resolve the actual NC folder name.
        $functions['get_shares']['args']['shared_with_me'] = PARAM_RAW;
        $functions['update_share'] = [
            'endpoint' => $this->build_share_url(),
            'method' => 'put',
            'args' => [
                'share_id' => PARAM_INT,
            ],
            'response' => 'text/xml'
        ];
        return $functions;
    }

    /**
     * Update the permissions of an existing user share (OCS v1: PUT .../shares/{id}).
     *
     * The share id is part of the URL; 'permissions' is passed as raw url-encoded body.
     *
     * Note: the core ocs_client::call() defaults to a 'multipart/form-data' content-type
     * header (with a url-encoded body), which NC 34 rejects for PUT (400: no update
     * parameter found). An explicit x-www-form-urlencoded content type is required.
     *
     * @param int $shareId Id of the share to update.
     * @param int $permissions New permissions bitmask (1 read, 15 read+write, 31 all).
     * @return string Raw OCS response.
     */
    public function update_share(int $shareId, int $permissions) {
        return $this->call('update_share', ['share_id' => $shareId],
            'permissions=' . $permissions, 'application/x-www-form-urlencoded');
    }

    /**
     * Build the share endpoint with a {share_id} placeholder in the path.
     *
     * The core class keeps its build_share_url() private; replicate it here via
     * reflection on the private ocs endpoint.
     * @return string
     */
    protected function build_share_url() {
        $endpoint = $this->get_private_ocs_endpoint();
        $querypos = strpos($endpoint, '?');
        $base = $querypos === false ? $endpoint : substr($endpoint, 0, $querypos);
        $query = $querypos === false ? '' : substr($endpoint, $querypos + 1);
        return $base . '/{share_id}?' . $query;
    }

    /**
     * Read the private ocs endpoint of the core class.
     * @return string
     */
    private function get_private_ocs_endpoint(): string {
        $property = new \ReflectionProperty(ocs_client::class, 'ocsendpoint');
        $property->setAccessible(true);
        /** @var \moodle_url $url */
        $url = $property->getValue($this);
        return $url->out(false);
    }
}
