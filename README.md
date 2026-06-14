# RML Gallery Block Converter

Converts Real Media Library Gallery blocks into native WordPress Gallery blocks.

This plugin is intended for one-time content migration when a site wants to stop using Real Media Library galleries and manage images directly in the WordPress block editor.

## What It Converts

The converter scans post content for:

```html
<!-- wp:real-media-library/gallery {"fid":123} /-->
```

It replaces each RML Gallery block with a native core Gallery block containing nested core Image blocks.

The generated Gallery block:

- Uses standard WordPress `core/gallery` and `core/image` blocks.
- Links images to their media files.
- Preserves the RML gallery image order where available.
- Uses the original attachment ID when an RML row is a shortcut.
- Preserves image alt text and captions from the WordPress attachment.

## Requirements

- WordPress 6.0 or newer.
- PHP 7.4 or newer.
- Real Media Library must still be active, or at least its database table must still exist, while conversion runs.

## Admin Tool

After activation, go to:

**Tools -> RML Gallery Converter**

The tool provides:

- Post type selection.
- Dry run mode.
- Conversion mode.
- Rollback for posts that were converted by this plugin.
- Per-post conversion report.

## Recommended Workflow

1. Back up the database.
2. Keep Real Media Library active.
3. Run a dry run.
4. Review the listed posts and warnings.
5. Run conversion.
6. Review converted posts in the editor and on the front end.
7. Deactivate Real Media Library only after verification.
8. Keep this plugin available until rollback is no longer needed.

## Rollback

Before updating a post, the converter stores the original `post_content` in post meta.

Rollback restores that original content for selected post types. It does not delete the stored backup meta, so rollback can be repeated if needed.

## Notes

- The plugin does not delete Real Media Library folders, galleries, shortcuts, or database tables.
- The plugin only changes post content when conversion is explicitly run.
- The plugin is most useful as a temporary migration utility, but it can remain installed while converted content is being reviewed.

## Release Process

1. Update the version in `rml-gallery-block-converter.php`.
2. Commit changes.
3. Create and push a version tag, for example:

```bash
git tag v1.0.0
git push origin main
git push origin v1.0.0
```

The GitHub Actions release workflow builds a plugin zip from the tag.
