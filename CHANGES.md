CHANGELOG
=========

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
