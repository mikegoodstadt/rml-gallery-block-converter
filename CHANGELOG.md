# Changelog

All notable changes to this plugin are documented in this file.

## [0.2.0] - 2026-06-15

### Added

- Pre-conversion WordPress revision capture for post types that support revisions.
- Conversion summary count for saved pre-conversion revisions.
- Cleanup action for deleting converter backup/report metadata after migration acceptance.

## [0.1.0] - 2026-06-14

### Added

- Initial admin tool for converting Real Media Library Gallery blocks to native WordPress Gallery blocks.
- Dry run support.
- Optional single post ID targeting for dry runs, conversion, and rollback.
- Optional conversion mode to keep original RML Gallery blocks after inserted core Gallery blocks.
- Conversion backups stored in post meta.
- Rollback support for converted posts.
- RML shortcut handling that maps shortcut rows back to original attachment IDs.
- GitHub Actions release workflow for tag-built plugin zip files.
