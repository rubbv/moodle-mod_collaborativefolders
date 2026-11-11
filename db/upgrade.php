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
 * DB upgrade steps
 *
 * @package   mod_collaborativefolders
 * @copyright 2018 Davo Smith, Synergy Learning
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Execute mod_collaborativefolders upgrade from the given old version.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_collaborativefolders_upgrade($oldversion = 0) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2018110200) {
        // Define field owncloudusername to be added to collaborativefolders_link.
        $table = new xmldb_table('collaborativefolders_link');
        $field = new xmldb_field('owncloudusername', XMLDB_TYPE_CHAR, '254', null, null, null, null, 'link');

        // Conditionally launch add field owncloudusername.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Collaborativefolders savepoint reached.
        upgrade_mod_savepoint(true, 2018110200, 'collaborativefolders');
    }

    if ($oldversion < 2018110201) {
        // Changing type of field teacher on table collaborativefolders to int.
        $table = new xmldb_table('collaborativefolders');
        $field = new xmldb_field('teacher', XMLDB_TYPE_INTEGER, '2', null, null, null, null, 'timemodified');

        // Launch change of type for field teacher.
        $dbman->change_field_type($table, $field);

        // Collaborativefolders savepoint reached.
        upgrade_mod_savepoint(true, 2018110201, 'collaborativefolders');
    }

    if ($oldversion < 2026102500) {
        // US-4: store the permissions bitmask of each user's share in the link record.
        $table = new xmldb_table('collaborativefolders_link');
        $field = new xmldb_field('permissions', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '31', 'owncloudusername');

        // Conditionally launch add field permissions.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Collaborativefolders savepoint reached.
        upgrade_mod_savepoint(true, 2026102500, 'collaborativefolders');
    }

    if ($oldversion < 2026110900) {
        // US-3/US-4: track student re-shares so they can be maintained when the student's
        // own access changes (NC keeps orphan re-shares after the parent share is removed).
        $table = new xmldb_table('collaborativefolders_reshare');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('groupid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('recipient', XMLDB_TYPE_CHAR, '254', null, null, null, null);
        $table->add_field('shareid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('permissions', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '15');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('usercmgroup', XMLDB_INDEX_NOTUNIQUE, ['userid', 'cmid', 'groupid']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Collaborativefolders savepoint reached.
        upgrade_mod_savepoint(true, 2026110900, 'collaborativefolders');
    }

    if ($oldversion < 2026111000) {
        // US-3/US-4/US-7 (file granularity): store the NC path of each tracked re-share so the
        // same user can hold a folder re-share and file re-shares. NULL = main folder (legacy rows).
        $table = new xmldb_table('collaborativefolders_reshare');
        $field = new xmldb_field('path', XMLDB_TYPE_CHAR, '512', null, null, null, null, 'permissions');

        // Conditionally launch add field path.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // US-4 (file granularity): track the direct file/sub-folder shares that the teacher
        // grants to students on top of (or instead of) the main folder share.
        $table = new xmldb_table('collaborativefolders_fileshare');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('groupid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('path', XMLDB_TYPE_CHAR, '512', null, XMLDB_NOTNULL, null, null);
        $table->add_field('shareid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('permissions', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '1');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('usercmgroup', XMLDB_INDEX_NOTUNIQUE, ['userid', 'cmid', 'groupid']);
        $table->add_index('cminfo', XMLDB_INDEX_NOTUNIQUE, ['cmid', 'groupid']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Collaborativefolders savepoint reached.
        upgrade_mod_savepoint(true, 2026111000, 'collaborativefolders');
    }

    return true;
}
