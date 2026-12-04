=== Flickr WP Importer ===
Contributors: elliemartin
Tags: flickr, photos, import, image
Requires at least: 6.0
Tested up to: 6.5
Stable tag: 1.0.3
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Imports Flickr photos tagged with a configurable tag and creates WordPress image posts.

== Description ==

Polls Flickr hourly for photos tagged with a configurable watch tag and creates one WordPress post per photo using the `image` post format. Photos are sideloaded into the media library and set as the featured image.

Features:

* Hourly WP Cron poll — only fetches photos uploaded since the last run
* Duplicate detection via post meta — safe to re-run or backfill
* Post date set from EXIF capture date (falls back to upload date)
* Manual backfill with optional limit and date-from filters
* Admin notices for API errors

== Installation ==

1. Upload the `flickr-wp-importer` folder to `/wp-content/plugins/`.
2. Activate the plugin through the Plugins screen in WordPress.
3. Go to Settings → Flickr Importer and enter your API key, User ID, and watch tag.

== Frequently Asked Questions ==

= Where do I get a Flickr API key? =

Visit flickr.com/services/apps/create and apply for a non-commercial key.

= How do I find my Flickr User ID (NSID)? =

Your NSID (e.g. 12345678@N00) appears in your Flickr profile URL, or use a tool like idGettr.

= Does this support private photos? =

No. v1 imports public photos only. OAuth-based private photo support is planned for v2.

= Is it safe to run the backfill multiple times? =

Yes. Each import checks for an existing post with the same Flickr photo ID before creating anything.

== Changelog ==

= 1.0.3 =
* Wrap imported Flickr descriptions in paragraph blocks.
* Restrict the post template setting to templates that apply to posts.

= 1.0.2 =
* Added the option to add a default category for the posts created by the import. 
* Added an option to add a default template for the posts in block themes.

= 1.0.1 =
* Fix post date using wrong Flickr API key (`dates.taken` instead of `dates.datetaken`) and guard against padded dates when takengranularity is non-zero.
* Import Flickr photo tags onto posts, excluding machine tags and deduplicating against the configured wp_tag value.
* Add Flickr source link block automatically appended to imported posts, rendering "Originally posted at: [URL]" server-side via a dynamic block.
* Add PHPUnit test suite covering date resolution and tag resolution.

= 1.0.0 =
* Initial release.
