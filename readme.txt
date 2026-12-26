=== YubinBango for Snow Monkey Forms ===
Contributors: mypacecreator
Tags: snow monkey forms, postal code, address, japan, yubinbango
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Fills in the prefecture, city and town of a Snow Monkey Forms form from a Japanese postal code, using YubinBango data.

== Description ==

This is an add-on for Snow Monkey Forms. When a visitor enters a 7-digit postal code, the prefecture, city and town fields are filled in automatically.

* No external requests by default. The postal code data is bundled with the plugin and served from your own site.
* A button under Tools > YubinBango Data fetches the latest data when you want it (nothing is fetched automatically).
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

* `ybsmf_overwrite`: set to `true` to overwrite values the visitor has already entered. Default `false`.
* `ybsmf_strip_notes`: set to `false` to keep parenthesized notes in the town name. Default `true`.
* `ybsmf_messages`: filters the messages shown below the postal code field (`notFound` and `error`).

= Constants =

* `YBSMF_UPSTREAM_ZIP_URL`: define this in `wp-config.php` to change the archive downloaded by the "Fetch the latest data" button (for example, to use a mirror or an archive of a specific commit). The archive must have the layout `<folder>/data/NNN.js`. The default is the `gh-pages` archive of the `yubinbango-data` repository on GitHub.

= Third party services =

By default this plugin makes no external requests, and visitors' browsers never connect to any other site.

The only external request is made when an administrator presses the "Fetch the latest data" button under Tools > YubinBango Data. Your server then downloads an archive of the YubinBango postal code data once from `https://github.com/yubinbango/yubinbango-data` (GitHub, operated by GitHub, Inc.; the download is redirected to `codeload.github.com`). The request does not include postal codes, visitor information or your site URL; its user agent is `YubinBango-for-SMF`. As with any request, your server's IP address is visible to GitHub. The downloaded files are read as data and are never executed as scripts. Nothing is downloaded at any other time. See the [GitHub Privacy Statement](https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement) and the [yubinbango-data repository](https://github.com/yubinbango/yubinbango-data).

= Data and licenses =

* Postal code data: from the postal code data of Japan Post Co., Ltd., via the YubinBango project (https://github.com/yubinbango/yubinbango-data). Japan Post does not claim copyright on the postal code data.
* The data format and lookup approach come from YubinBango (https://github.com/yubinbango/yubinbango), released under the MIT license. See `third-party-licenses.txt`.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install it from the Plugins screen.
2. Activate the plugin. Snow Monkey Forms must be installed and active.
3. Add the CSS classes described above to your form controls.

== Frequently Asked Questions ==

= Does it send postal codes to another server? =

No. Postal codes are looked up in data stored on your own site. The only external request is the data download that an administrator starts with a button (see "Third party services").

= What happens when postal codes change (for example, municipal mergers)? =

The bundled data is a snapshot, so changes are not applied automatically. Until the data is updated, a renamed town may be filled in with its old name, and a newly created postal code shows "No matching address was found." (the form can still be submitted).

To update, go to Tools > YubinBango Data and press "Fetch the latest data". The downloaded data is stored in the uploads folder, survives plugin updates, and is used when it is newer than the bundled data. You can also update the plugin when a release with updated data is available. Changes that have not yet reached the upstream YubinBango data (updated roughly monthly) are not applied by either method.

= The address is not filled in. =

Check that the CSS classes are set on the controls, and that the postal code exists in the data. See the previous question to update the data.

= The address is not filled in on a site protected by Basic authentication. =

The data files are requested from the browser with the visitor's credentials, so Basic authentication works as long as the data is served from the same domain as the page (the default). If you serve `wp-content` (`WP_CONTENT_URL`) from a different domain, such as a CDN, and that domain is also protected by Basic authentication, the browser does not send the credentials and the lookup fails with a 401 error. Remove the authentication from that domain, or exclude the plugin's `data` folder and the `uploads/yubinbango-for-smf` folder from it.

== Changelog ==

= 0.1.1 =
* Fixed the postal code lookup failing on sites protected by Basic authentication.

= 0.1.0 =
* Initial development version.
* Added Tools > YubinBango Data to fetch the latest postal code data on demand.
