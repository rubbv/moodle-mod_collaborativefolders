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
 * Event, which gets triggered when a teacher changes the permissions (or deletes)
 * a user's share of a collaborative folder (US-4).
 *
 * @package    mod_collaborativefolders
 * @copyright  2026 Learnweb, University of Münster
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_collaborativefolders\event;

/**
 * Describes the change of a folder share's permissions.
 *
 * @package    mod_collaborativefolders
 * @copyright  2026 Learnweb, University of Münster
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class share_permissions_changed extends \core\event\base {
    /**
     * Read-only share.
     */
    const PERMISSIONS_READ = 1;

    /**
     * Read, write (update), create (new files), delete. No resharing.
     * Note: NC permission bits - 1=read, 2=update, 4=create, 8=delete, 16=share.
     * "Read and write" must include CREATE (bit 4), otherwise the recipient can only
     * modify EXISTING files but not upload new ones (verified live on NC 34, S18).
     */
    const PERMISSIONS_READ_WRITE = 15;

    /**
     * All permissions (read, write, create, delete, share).
     */
    const PERMISSIONS_ALL = 31;

    /**
     * The share was deleted.
     */
    const PERMISSIONS_DELETED = 0;

    /**
     * Init method.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'collaborativefolders';
    }

    /**
     * Returns description of what happened.
     *
     * @return string
     */
    public function get_description() {
        $permissions = $this->otherdata['permissions'] ?? 0;
        $username = $this->otherdata['username'] ?? '';
        $cmid = $this->otherdata['cmid'] ?? 0;
        return "The user with id '$this->userid' changed the permissions ($permissions) of the share of '$username' "
            . "in course module '$cmid' of the collaborativefolders instance '$this->contextinstanceid'.";
    }

    /**
     * Return localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventsharepermissionschanged', 'mod_collaborativefolders');
    }

    /**
     * Get URL related to the action
     *
     * @return \moodle_url
     */
    public function get_url() {
        $cmid = $this->otherdata['cmid'] ?? 0;
        return new \moodle_url('/mod/collaborativefolders/view.php', ['id' => $cmid]);
    }
}
