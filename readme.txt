=== Image Metadata ===
Contributors: poseidonas
Tags: alt text, accessibility, media library, ai, images
Requires at least: 7.0
Tested up to: 7.0
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Writes the alt text, caption and title of images using the AI provider already configured in WordPress. Existing values are never overwritten.

== Description ==

Alt text is both an accessibility requirement and text that search engines read, and almost no media library has it.

WordPress 7.0 added an AI client to core. Providers and their keys are configured once by the site owner under Settings, Connectors. This plugin never asks for a key of its own and never sells a subscription: it calls the provider the site already has, so every request is on your own account.

Three fields are written, each only when it is empty: alt text when there is none, caption when it is empty, and title only while the title is still the one WordPress made from the file name. A title someone typed is never replaced.

All three come from one request. The plugin asks for a JSON object holding only the fields that are actually missing, which costs a third of what three separate requests would and keeps the texts consistent.

Three ways to run it: automatically 30 seconds after an upload, one image at a time from a row action in the media list, or across the whole library through a scheduled task that handles a batch and then schedules the next one.

Limits you control: images per day, images per run, and the smallest image worth describing. Skipped images cost nothing and never count against the daily limit.

No JavaScript is used anywhere.

Honest limits: every image is one request billed to your own provider account, a model can describe an image incorrectly, and decorative images should have empty alt text rather than a description.

The plugin reports its installation URL to the author on activation, on deactivation and once a week for support and update purposes. The reporting address is empty by default, so nothing is sent. No content, user data, personal data or images are ever sent to the author. Define ICXCNIKA_REGISTRY_DISABLE as true in wp-config.php to turn the reporting off.

Updates are delivered from GitHub Releases.

== Installation ==

1. Upload the plugin folder to wp-content/plugins or install the zip from Plugins > Add New > Upload Plugin.
2. Activate the plugin.
3. Add a provider key under Settings > Connectors if there is not one already.
4. Open Settings > Image Metadata and start with the existing library.

== Frequently Asked Questions ==

= Do I need an API key from you? =

No. Keys belong to WordPress, under Settings > Connectors, and the plugin uses whatever is there.

= Will it overwrite alt text I wrote myself? =

No. Each field is written only when it is empty, and a title someone typed is never replaced.

= What does it cost? =

One request per image on your own provider account. The daily limit exists so that cost stays predictable.

= Are my images sent to the plugin author? =

No. Images go only to the AI provider you configured. The author receives nothing but the installation URL, and only if a reporting address is set.

= Does it need JavaScript? =

No.

== Changelog ==

= 1.0.0 =
* Initial release.
