=== YubinBango for Snow Monkey Forms ===
Contributors: mypacecreator
Tags: snow monkey forms, postal code, address, japan, yubinbango
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Fills in the prefecture, city and town of a Snow Monkey Forms form from a Japanese postal code, using YubinBango data.

== Description ==

This is an add-on for Snow Monkey Forms. When a visitor enters a 7-digit postal code, the prefecture, city and town fields are filled in automatically.

* No external requests by default. The postal code data is bundled with the plugin and served from your own site.
* Accepts `1000001`, `100-0001` and full-width digits.
* Works with text inputs and select boxes for the prefecture.
* Loads its script and style only on pages that contain a Snow Monkey Forms form.
* Never blocks form submission, even when a lookup fails.
* Messages are translatable. A Japanese translation is included.

= How to use =

In the Snow Monkey Forms editor, add the following CSS classes to the controls (the "class" field in the block sidebar, separated by spaces):

* Postal code: `ybsmf-postal`
* Prefecture: `ybsmf-region`
* City: `ybsmf-locality`
* Town: `ybsmf-street`
* Rest of the address (offices with their own postal code): `ybsmf-extended`
* Prefecture code (1-47): `ybsmf-region-id`

Like yubinbango.js, you can put several classes on one control. The values are joined in the order prefecture, city, town, rest of the address. For a single full-address field, use `ybsmf-region ybsmf-locality ybsmf-street ybsmf-extended`. A select box only receives the prefecture.

If the visitor types more text after an automatically filled value (for example a street number), that text is kept when the postal code is changed.

= Filters =

* `ybsmf_data_source`: `bundled` (default) or `github`.
* `ybsmf_overwrite`: set to `true` to overwrite values the visitor has already entered. Default `false`.
* `ybsmf_strip_notes`: set to `false` to keep parenthesized notes in the town name. Default `true`.
* `ybsmf_messages`: filters the messages shown below the postal code field (`notFound` and `error`).

= Third party services =

By default this plugin makes no external requests.

If you set the `ybsmf_data_source` filter to `github`, the visitor's browser loads postal code data files from `https://yubinbango.github.io/yubinbango-data/` (GitHub Pages, operated by GitHub, Inc.). Only the first 3 digits of the postal code are part of the requested file name. The files are read as text data and are not executed as scripts. See the [GitHub Privacy Statement](https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement) and the [yubinbango-data repository](https://github.com/yubinbango/yubinbango-data).

= Data and licenses =

* Postal code data: from the postal code data of Japan Post Co., Ltd., via the YubinBango project (https://github.com/yubinbango/yubinbango-data). Japan Post does not claim copyright on the postal code data.
* The data format and lookup approach come from YubinBango (https://github.com/yubinbango/yubinbango), released under the MIT license. See `third-party-licenses.txt`.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install it from the Plugins screen.
2. Activate the plugin. Snow Monkey Forms must be installed and active.
3. Add the CSS classes described above to your form controls.

== Frequently Asked Questions ==

= Does it send postal codes to another server? =

Not by default. Everything is served from your own site.

= What happens when postal codes change (for example, municipal mergers)? =

The bundled data is a snapshot, so changes are not applied automatically. Until the data is updated, a renamed town may be filled in with its old name, and a newly created postal code shows "No matching address was found." (the form can still be submitted). Update the plugin when a release with updated data is available, switch the data source to `github` with the `ybsmf_data_source` filter to always use the latest upstream data, or rebuild the data yourself with `bin/build-data.php` from the GitHub repository (the script is not included in the distributed plugin package). Changes that have not yet reached the upstream YubinBango data (updated roughly monthly) are not applied by any of these methods.

= The address is not filled in. =

Check that the CSS classes are set on the controls, and that the postal code exists in the bundled data. The data is updated with plugin releases.

== Changelog ==

= 0.1.0 =
* Initial development version.
