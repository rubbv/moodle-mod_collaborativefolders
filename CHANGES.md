CHANGELOG
=========

v5.3-r13 (2026-12-15)
------------------
* Build: the files in amd/build/ are now real `grunt amd` (rollup) output
  instead of 1:1 copies of amd/src/. Lint clean against the Moodle 5.3
  AMD eslint rules (empty @package tag, unused define() imports removed,
  LF line endings). Source maps are committed alongside, as done for core.

v5.3-r12 (2026-12-09)
------------------
* Security fix: the login callback now verifies that the authorised remote
  (Nextcloud) account matches the current Moodle user. Nextcloud's OAuth2
  grant flow reuses an existing browser session without re-prompting for
  login, so a stale Nextcloud session of another user would otherwise be
  silently bound to this Moodle account. On a mismatch the token is
  discarded and the user is told (with a direct link) to log out of the
  remote service in their browser, log in with the matching account and
  connect again.

v5.3-r10 (2026-12-08)
------------------
* Fix: US-4 downgrade of a student's re-shares now DELETES every re-share
  that grants more than the student's new level and keeps the rest (verified
  E2E: 31->15 keeps a file re-share at 3 and a sub-folder re-share at 15;
  15->1 removes both). The previous PUT-clamp approach was impossible on NC
  34: the system account may update a user's re-share via OCS PUT only while
  the user still holds the share bit (bit 16), and delete+recreate as system
  account would change the share's owner (uid_owner -> sysaccount), dropping
  the item from the student's re-share list and breaking the widget's
  management. Delete by id always works and leaves the student's remaining
  re-shares untouched and still student-owned.
* The re-share ADD form always stores ROOT (the folder) as the dedup anchor:
  a re-submitted selection where the student already shares the folder is
  reported as info ("already had access") without touching the existing
  shares; items the student already re-shared are not re-created.
* Fix: the US-3 file picker rows post their permission select values
  correctly (index-based paths[INDEX]/perms[INDEX] pairing, also applied to
  the teacher file picker endpoint for consistency).

v5.3-r9 (2026-12-08)
------------------
* US-3 extension (file granularity, one combined re-share list): students can
  re-share the collaborative folder AND single files/sub-folders inside it with
  another student - the re-share form gained an item tree (lazy picker, student
  view of the folder, sub-folders max read+write, files max read+write, the
  share permission is never offered - one-level resharing stays binding), and
  the student's re-shares are now shown as ONE list (item, recipient,
  auto-submitting permission select incl. remove). The US-4 sync maintains
  file/sub-folder re-shares as well: they are removed together with the
  student's access, and on a downgrade every re-share granting more than the
  new level is deleted while the rest stays (see v5.3-r10 for why this is
  delete-based, not clamp-based, on NC 34).
* Tracking records now store the item path (NULL = folder, column exists
  since v5.3-r4) and the EFFECTIVE permissions NC granted (file shares are
  clamped to max 3), so sync and display work from the local data.
* Fix: students without live access (e.g. after the teacher removed their
  share) no longer see the stale "already been shared" block with a dead
  link - they get the name form again and can create a fresh share.

>>>>>>> 8f11726 (Security: refuse OAuth login when the remote account does not match the Moodle user)
v5.3-r8 (2026-12-08)
------------------
* Fix: the current-access list fell back to the permissions stored in the
  link table when no direct OCS folder share existed, so a user whose direct
  share had been removed (access left only via another student's re-share)
  was still listed with the old permissions. The OCS listing is now the
  single source of truth: without a direct folder share and without any
  tracked file share a user is not listed at all.

v5.3-r7 (2026-12-07)
------------------
* Fix: the file tree picker and the current-access filter/auto-submit never
  ran in the browser. Moodle's js_call_amd passes the config array's elements
  as positional arguments (amd.init(a, b, ...)), but both AMD modules declared
  init(cfg) - cfg was the first (string) argument, so every cfg.* property was
  undefined and both modules returned silently. filepicker now takes
  (formid, cmid, groupid, startindex, strings) and locates its tree container
  via the .collabfolders-filetree element (the rendered QuickForm form carries
  a random mform2_* id, so lookup by form id could never work); accessfilter
  takes (containerid, strings).
* Verified end-to-end in a real browser: the picker renders the folder tree
  with per-row checkboxes and permission selects, and the permission selects
  in the current-access table submit on change without a button click (folder
  update runs the full file-share sync cascade).

v5.3-r6 (2026-11-13)
------------------
* Current-access list now only shows users that ACTUALLY hold an access (folder
  share or at least one file share) - in a course with 200 participants the old
  table listed all 200 linked accounts as "No access" rows. Users without access
  are selected in the grant form instead.
* Performance: the folder shares are now fetched with ONE OCS call per page load
  (new system_folder_access::get_folder_shares()) and the file shares with one
  DB query - previously the widget issued one identical get_shares() request per
  folder user.

v5.3-r5 (2026-11-13)
------------------
* US-4 access widget made scale-friendly for large courses (20-200+ participants):
  * Grant form: user checkboxes replaced by the core autocomplete multi-select
    (search box + chips, the standard Moodle pattern for long user lists).
    Submissions carry Moodle user ids; the NC username is resolved server-side
    from the link record (no client username text is trusted).
  * Current accesses: one row PER USER instead of one row per user x item. The
    folder permission has an inline update (select + apply), the user's file
    shares collapse under a toggle, each with its own inline permission update
    and remove. A client-side name filter narrows the list; rows are sorted by
    user name.
  * New fileshare.php action `update` changes the permission of an existing
    folder share (full re-share/file-share sync cascade) or one tracked file
    share (OCS PUT) without removing and re-creating it.
  * File tree picker now LAZY-LOADS: only the top level is fetched; sub-folder
    children are loaded on demand when expanded (fileread.php accepts an
    optional `path` parameter, traversal-guarded). Scales to thousands of files.
  * Fixed: fileshare.php was missing its `<?php` opening tag since the
    v5.3-r4 unified-widget commit - every submission returned the raw source
    instead of running (the browser tests of S26 only checked rendering).
  * Fixed: the permission label for "no access" (0) now reads "No access"
    instead of the raw "0"; the missing amd/build/ directory broke the file
    picker AMD module (404, empty tree).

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
