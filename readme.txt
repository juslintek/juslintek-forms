=== Juslintek Forms ===
Contributors: juslintek
Tags: forms, contact form, form builder, recaptcha, spam
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Drag-and-drop form builder with conditional fields, anti-spam, and submission storage.

== Description ==

Juslintek Forms provides a drag-and-drop form builder with conditional fields, anti-spam protection, and submission storage in a dedicated database table.

**Features:**

* Drag-and-drop builder with seven field types
* Conditional show/hide field rules
* Honeypot and optional reCAPTCHA v3 anti-spam
* Submission storage in a dedicated table
* Admin notification email and CSV export
* Shortcode embedding via `[juslintek_form id="123"]` or `[juslintek-form id="123"]`

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Create a form under **Forms** in the WordPress admin and embed it with its shortcode.

== Frequently Asked Questions ==

= Does this plugin make external HTTP requests? =

No, unless you explicitly configure Google reCAPTCHA v3 keys in the plugin settings.

= Does it work with page caching? =

Yes. The front-end submission handler refreshes its security nonce via a non-cacheable REST endpoint before submitting.

= Where do I get support? =

Open an issue on the plugin's GitHub repository.

== Third-Party Services ==

This plugin optionally integrates with Google reCAPTCHA v3 for spam protection when you enter a Site Key and Secret Key in the settings.

= Google reCAPTCHA v3 =

When configured, the plugin loads the reCAPTCHA script (`https://www.google.com/recaptcha/api.js`) on pages containing a form and verifies submission tokens with `https://www.google.com/recaptcha/api/siteverify`.

* [Google Terms of Service](https://policies.google.com/terms)
* [Google Privacy Policy](https://policies.google.com/privacy)

No requests are sent to Google unless you configure reCAPTCHA keys.

== Changelog ==

= 1.0.0 =
* Initial public release.

== Upgrade Notice ==

= 1.0.0 =
Initial public release.
