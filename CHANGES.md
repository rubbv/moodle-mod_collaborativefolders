CHANGELOG
=========

v5.3-r4 (2026-11-11)
------------------
* US-4 (file granularity): teachers can now grant, change and remove access to SINGLE
  FILES AND SUB-FOLDERS of the collaborative folder (in addition to the folder-level
  access). A new widget lists, per student, the existing file shares (with a permission
  select and a remove action) and offers a folder tree picker (recursive WebDAV PROPFIND,
  multi-select, per-item permission read / read+edit) to create new file shares.
* New database table `collaborativefolders_fileshare` tracks the teacher's file/sub-folder
  shares (NC does not expose them in a queryable way per recipient); the
  `collaborativefolders_reshare` table gained a `path` column (NULL = the folder itself,
  legacy rows) so the same student can hold a folder re-share and file re-shares.
* US-4 sync extended to file shares: when a teacher removes a student's access, the
  student's direct file shares are deleted as well (NC keeps them - they are never
  orphans - so the student would otherwise keep access to individual files); on a
  downgrade, file shares that grant more than the new folder level are reduced (OCS PUT
  primary, delete + re-create fallback). Permission bits for file shares are clamped by
  Nextcloud to max 7, so the plugin offers only read (1) and read+edit (3).
* Privacy: the fileshare table is included in metadata, export and deletion.

v5.3-r3 (2026-11-09)
------------------
* US-3: Students can re-share their collaborative folder with other students of the same
  group (widget on the activity page, permissions limited to read-only / read+edit). The
  server capability `resharing` is checked live (no widget on servers without it).
* New database table `collaborativefolders_reshare` tracks the student re-shares (NC does
  not expose the initiator of a share via OCS). Used to keep re-shares consistent:
  * US-4: when a teacher changes or removes a student's access, the student's re-shares are
    synced via the system account - removed on a full removal; when the student no longer
    holds the share permission (NC does not cascade such changes), re-shares that grant more
    rights than the student keeps are deleted (NC does not allow the folder owner to update
    another user's re-share via OCS, and the student cannot re-share at all below the share
    permission, so deletion is the only consistent state).
  * US-3 heal path: when the OCS create of a re-share returns an existing share that is not
    one of the user's own re-shares, a stale orphan (a re-share NC kept after the user's
    access was removed and re-granted) is recognised, deleted by the system account and the
    re-share is recreated (previously: dead end "already shared").
* The re-share widget degrades to manage mode when the student no longer holds the share
  permission (e.g. downgraded to read-only by the teacher): existing re-shares remain
  visible and can be removed, new re-shares and permission changes are hidden.
* The re-share delete action is now logged as `reshare_delete` (was `reshare_update` with
  permission 0), consistent with the US-4 action naming.
* Privacy: the re-share table is included in metadata, export and deletion.

v5.3-r2 (2026-10-25)
------------------
* US-4: Teachers can now manage the access rights of user shares: a new permissions widget
  (viewable by users with the isteacher capability) lists all users with a share of the
  folder and allows changing the share's permissions (read-only / read+edit / all) or
  removing the share entirely, via the OCS sharing API (update share / delete share).
  A `permissions` field was added to the collaborativefolders_link table and new
  event `share_permissions_changed` was added.

v5.3-r1 (2026-10-23)
------------------
* Extended supported Moodle versions to 5.0 - 5.3 (no code changes required for
  5.2/5.3; only stable core APIs are used: core\oauth2, core\output, core\event)

v5.1-r1 (2026-02-27)
------------------
* Moodle 5.1 compatible version

v4.5-r1 (2025-03-06)
------------------
* Moodle 4.5 compatible version
