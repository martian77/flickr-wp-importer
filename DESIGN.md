# Flickr → WordPress Importer Plugin

## Goal

A WordPress plugin that polls Flickr for photos tagged with a configurable tag and creates one WordPress post per photo, using the `image` post format.

---

## Configuration (Admin Settings Page)

All settings live under **Settings → Flickr Importer** in wp-admin.

| Setting | Description |
|---------|-------------|
| Flickr API Key | Non-commercial key from flickr.com/services/apps |
| Flickr User ID | Your Flickr NSID (e.g. `12345678@N00`) |
| Watch Tag | Single tag to filter on (e.g. `toblog`) |
| Default Post Status | `published` or `draft` |
| Post Author | WP user to assign imported posts to |
| Photo Size | Which Flickr size to sideload. Options: Medium (800px), Large (1024px), X-Large (2048px), Original. Default: Large. |
| WordPress Tag | Optional tag applied to all imported posts (e.g. `flickr`). Leave blank to skip. |

No API secret needed — read-only access to public photos uses the API key alone. Private photo support requires OAuth and is deferred to v2 (see below).

---

## Data Flow

```
WP Cron (hourly)
  → flickr.photos.search (user_id + tag + min_upload_date)
  → for each photo not yet imported:
      flickr.photos.getInfo       (title, description, date taken)
      flickr.photos.getSizes      (image URL at configured size)
      media_sideload_image()      (pulls image into WP media library)
      wp_insert_post()            (creates the post)
      update_post_meta()          (stores flickr_photo_id)
```

`min_upload_date` is set to the timestamp of the last successful poll, stored in a WP option. This avoids paginating through all historic photos on every run.

---

## Post Structure

| WordPress field | Source |
|-----------------|--------|
| Post title | Flickr photo title |
| Post content | Flickr photo description (HTML-safe) |
| Post date | Flickr `datetaken` (EXIF capture date); falls back to `dateuploaded` if `datetaken` is missing or implausible (e.g. 1970-01-01) |
| Post status | Per admin setting |
| Post format | `image` |
| Featured image | Sideloaded from Flickr at configured size |
| `flickr_photo_id` (post meta) | Flickr photo ID — used for duplicate detection |
| `flickr_photo_url` (post meta) | Canonical Flickr URL (e.g. `flickr.com/photos/…`) |
| Tags | WordPress tag from the settings page, if configured |

The photo is set as the featured image only. Post content holds the description. The image post format lets the theme render it photo-first without the plugin needing to inject `<img>` tags into content.

---

## Duplicate Detection

Before creating a post, query for any existing post with `meta_key = flickr_photo_id` and `meta_value = {photo_id}`. If found, skip. This makes each poll run fully idempotent — safe to re-run or backfill.

---

## Scheduling

Uses `wp_schedule_event` with the built-in `hourly` interval, registered on plugin activation. Deregistered on deactivation. The cron callback stores the current timestamp in `flickr_importer_last_poll` after each successful run.

---

## Backfill

A manual "Import all" button in the settings page triggers a one-time backfill of all historic photos with the watch tag. Not run on activation.

The backfill UI exposes two optional filters:

| Filter | Description |
|--------|-------------|
| Limit | Maximum number of photos to import (e.g. 50). Leave blank for all. |
| Date from | Only import photos taken on or after this date. |

Backfill uses the same import logic as the regular cron job — duplicate detection applies, so it's safe to run multiple times.

Post dates during backfill follow the same rule as regular imports: `datetaken` with `dateuploaded` fallback. This means backfilled posts will appear in your archive at their original capture dates rather than clustering at the import date.

---

## Deletions

Out of scope. If a photo is deleted from Flickr the WP post is left untouched.

---

## Out of Scope (v1)

- Multiple watch tags (single tag only)
- Multiple Flickr accounts
- Updating existing posts when a Flickr photo is edited
- Private/friends-only Flickr photos (would need OAuth)
- Sets / albums
- Video
- Private / friends-only photos (requires OAuth 1.0a — deferred to v2)

---

## V2: Private Photo Support

Importing non-public photos requires Flickr OAuth 1.0a. The settings page would gain an "Authorise with Flickr" button that completes the OAuth dance and stores an access token. Once authenticated, a visibility filter setting (`public`, `public + friends`, `all`) would control what gets imported.

Scoped out of v1 to keep the initial build focused — the OAuth flow adds meaningful complexity to both the settings UI and the API wrapper.

A useful side effect of OAuth: the authenticated user ID can be derived from the access token rather than entered manually, which means the plugin can enforce that imports only ever pull from the authenticated account. This removes the ambiguity of the API key approach, where the user ID field could technically be pointed at any public account.

---

## File Structure

```
flickr-wp-importer/
├── flickr-wp-importer.php   # Plugin header, activation/deactivation hooks
├── includes/
│   ├── class-flickr-api.php     # Thin wrapper around Flickr REST API
│   ├── class-importer.php       # Core import logic
│   └── class-settings.php      # Admin settings page
└── readme.txt
```

---

## Error Logging

When the Flickr API returns a rate-limit error (or any other API failure), the plugin:

1. Stores the error message as a WP transient (`flickr_importer_last_error`)
2. Surfaces it as an admin notice on Settings → Flickr Importer on next visit
3. Also writes to the PHP error log via `error_log()` as a belt-and-braces backup

The transient is cleared on the next successful poll.
- **Rate limits**: Flickr allows 3,600 requests/hour per key. Not a concern for personal use, but worth logging when the API returns a rate-limit error.
