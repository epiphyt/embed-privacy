=== Embed Privacy ===
Contributors: epiphyt, kittmedia, krafit
Tags: oembed, privacy, gutenberg, iframes, performance
Requires at least: 5.9
Stable tag: 1.14.3
Tested up to: 7.2
Requires PHP: 5.6
License: GPL2
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Embed Privacy prevents the loading of embedded external content and allows your site visitors to opt-in.

== Description ==

Content embedded from external sites such as YouTube or Twitter is loaded immediately when visitors access your site. Embed Privacy addresses this issue and prevents the loading of these contents until the visitor decides to allow loading of external content.
But Embed Privacy not only protects your visitor's privacy but also makes your site load faster.

All embeds will be replaced by placeholders, ready for you to apply style as you wish. With only a couple of lines of CSS. 

By clicking on the placeholder the respective content will then be loaded.

**Note: This plugins requires the PHP extension ["Document Object Model" (php-dom)](https://www.php.net/manual/en/book.dom.php).**

= Contribution =

Feel free to contribute. The code is available at [GitHub](https://github.com/epiphyt/embed-privacy).

= Documentation =

You can find the documentation for Embed Privacy at [docs.epiph.yt](https://docs.epiph.yt/embed-privacy/).

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/embed-privacy` directory, or install the plugin through the WordPress plugins screen directly.
1. Activate the plugin through the 'Plugins' screen in WordPress.
1. Embedded content will automatically be replaced by a placeholder and can be loaded on demand by your visitors. There are no additional settings.
1. To allow users to opt-out of embed providers that they set to always active, place the shortcode `[embed_privacy_opt_out]` into your privacy policy.


== Frequently Asked Questions ==

= Can Embed Privacy keep external services from tracking me/my visitors? =

Yes. As long as you don't opt in to load external content, you/your visitors can't be tracked by these services.

= Does Embed Privacy make embedding content privacy-friendly? =

The embedding process itself will be privacy-friendly with Embed Privacy. That means, that no third-party embed provider can track users without their explicit consent by clicking on the overlay to allow the embed to be loaded. However, to make sure everything is fine you need to expand your privacy policy for each embed provider you’re using or you want to use because you need to specify, where data will be sent to and what happens to them.

= Does Embed Privacy use cookies? =

If you use the opt-out functionality with the shortcode or the functionality to allow the user to always display content of certain embed providers, Embed Privacy creates a single cookie called `embed-privacy` with an expiration of 1 year to store the user’s choice.

= Does Embed Privacy support the block editor? =

Sure thing! We enjoy playing with the block editor and developed Embed Privacy with Gutenberg in mind, the plugin will work no matter the editor you use.

= Which embeds are currently supported? =

We currently support all oEmbed providers known to WordPress core by default. Want to know about them? Here you go:

* Amazon Kindle
* Anghami
* Animoto
* Bluesky
* Canva
* Cloudup
* DailyMotion
* Facebook
* Flickr
* Funny Or Die
* Imgur
* Instagram
* Issuu
* Kickstarter
* Meetup
* Mixcloud
* Photobucket
* Pocket Casts
* Polldaddy.com
* Reddit
* ReverbNation
* Scribd
* Sketchfab
* SlideShare
* SmugMug
* SoundCloud
* Speaker Deck
* Spotify
* TikTok
* TED
* Tumblr
* Twitter
* VideoPress
* Vimeo
* WordPress.org
* WordPress.tv
* YouTube

We also support Google Maps via iframe and Divi and the following plugins:

* BuddyPress activity stream
* Jetpack (Facebook posts)
* Maps Marker (Pro)
* Shortcodes Ultimate
* wpForo (with the plugin wpForo Embeds)

Additionally, we support the following custom content:

* Local Fediverse content
* Local X posts
* Facebook embed code (HTML)
* Instagram embed code (HTML)

Since version 1.2.0, you can also add custom embed providers by going to **Settings > Embed Privacy > Manage embeds**. Here you can also modify any existing embed provider, change its logo, add a background image, change the text displaying on the embed or disable the embed provider entirely.

= Can Embed Privacy automatically download thumbnails of the embedded content? =

Yes! Since version 1.5.0, Embed Privacy supports downloading and displaying thumbnails in posts for SlideShare, Vimeo and YouTube as background of Embed Privacy’s overlay.

= Can users opt-out of already opted in embed providers? =

Yes! You can use the shortcode `[embed_privacy_opt_out]` to add a list of embed providers anywhere you want (recommendation: add it to your privacy policy) to allow your users to opt-out.

= What parameters can be used in the shortcode? =

The shortcode `[embed_privacy_opt_out]` can be used to let users opt-out of embed providers that have been set to be always active by the user. It can have the following attributes:

<code>headline</code> – Add a custom headline (default: Embed providers)

`
[embed_privacy_opt_out headline="My custom headline"]
`

<code>headline_level</code> – Set the heading level of the headline, from 1 to 6 (default: 3)

`
[embed_privacy_opt_out headline_level="2"]
`

<code>subline</code> – Add a custom subline (default: Enable or disable embed providers globally. By enabling a provider, its embedded content will be displayed directly on every page without asking you anymore.)

`
[embed_privacy_opt_out subline="My custom subline"]
`

<code>show_all</code> – Whether to show all available embed providers or just the ones the user opted in (default: false)

`
[embed_privacy_opt_out show_all="1"]
`

You can also combine all of these attributes:

`
[embed_privacy_opt_out headline="My custom headline" subline="My custom subline" show_all="1"]
`

= Is this plugin compatible with my caching plugin? =

If you’re using a caching plugin, make sure you enable the "JavaScript detection for active providers" in **Settings > Embed Privacy > JavaScript detection**. Then, the plugin is fully compatible with your caching plugin.

= How can Embed Privacy be extended? =

Check out our documentation: [https://epiph.yt/en/embed-privacy/documentation/](https://epiph.yt/en/embed-privacy/documentation/)

= Is Embed Privacy accessible? =

Yes. During development, I test each feature against the Web Content Accessibility Guidelines (WCAG). You can find the [Accessibility Conformance Report](https://docs.epiph.yt/embed-privacy/acr.html) in the documentation.

If you find an issue, please don't hesitate to contact me via the support forums or via my [contact page](https://epiph.yt/en/contact/).

= Who are you, folks? =

We are [Epiphyt](https://epiph.yt/en/), your friendly neighborhood WordPress plugin shop from southern Germany.

= How can I report security bugs? =

You can report security bugs through the Patchstack Vulnerability Disclosure Program. The Patchstack team help validate, triage and handle any security vulnerabilities. [Report a security vulnerability.](https://patchstack.com/database/vdp/embed-privacy)

== Changelog ==

= 1.14.3 =
* Security: Square brackets in stored embeds can no longer be combined to a shortcode, which allowed injecting scripts ([CVE-2026-159744](https://www.cve.org/CVERecord?id=CVE-2026-159744))
* Security: Embeds in Divi dynamic content are now sanitized before they are stored in an overlay
* Security: Shortcodes in embed titles and local ActivityPub and X posts are no longer executed
* Security: The `post_id` attribute of Enfold videos is ignored, since it allowed disabling the overlay
* Security: Only editors and administrators can manage embed providers
* Security: Embeds are no longer replaced inside of comments and script, style and textarea elements, which allowed injecting scripts

= 1.4.2 =
* Security: The `post_id` parameter is no more allowed for official oEmbeds and is limited to the embed provider post type of Embed Privacy ([CVE-2026-152558](https://www.cve.org/CVERecord?id=CVE-2026-152558))

= 1.14.1 =
* Security: Validate Elementor YouTube URLs before embedding
* Security: Don't decode the whole content and replace the embeds safely ([CVE-2026-150852](https://www.cve.org/CVERecord?id=CVE-2026-150852), [CVE-2026-150853](https://www.cve.org/CVERecord?id=CVE-2026-150853))
* Security: Script elements in Divi dynamic content are no longer allowed, only the overlays of Embed Privacy itself are kept
* Security: Validate the IDs, domains and image files of downloaded thumbnails
* Security: Local ActivityPub posts only keep text formatting and don't load any remote resources anymore
* Security: Harden check for embed URL from the current site
* Fixed: Local ActivityPub posts with an invalid date or missing data don't cause a fatal error anymore
* Fixed: Bulk editing or restoring a revision of an embed provider removed its settings
* Fixed: Losing X/Twitter author names with ampersand
* Fixed: Embeds in BuddyPress activity replies are now replaced
* Fixed: Embeds in content loaded dynamically into nested elements can now be enabled
* Removed: Filter `embed_privacy_overlay_character_replacements`, since it doesn't serve a purpose anymore

= 1.14.0 =
* Added: New attribute `headline_level` for the opt-out shortcode
* Added: Notice that the link to the privacy policy opens in a new tab
* Added: Title for video iframes in Elementor
* Improved: Field descriptions are now programmatically associated with their form controls
* Improved: Overlay styles are now also applied while an element inside the overlay is focussed
* Improved: Reduced motion and forced colors preferences are now respected
* Improved: Support data can now be scrolled via keyboard
* Improved: The list of embed providers of the opt-out shortcode is now labelled by its headline
* Improved: The settings page now uses proper section headings
* Fixed: A stale, invisible button remained after activating an overlay with the mouse
* Fixed: Activating an overlay via keyboard loaded the embedded content twice and caused a JavaScript error
* Fixed: Focus was lost after loading an embedded content
* Fixed: Labelling and keyboard focus handling of the background image field in the admin

= 1.13.0 =
* Added: Support for cover block embed URLs
* Added: Support for Enfold's Avia Builder
* Added: Support for Elementor's Atomic 4.0 YouTube element
* Added: Notification for screen readers when embed is loaded
* Added: Information and direct link via noscript for users with disabled JavaScript
* Added: Unit tests
* Improved: Run replacements only once per content
* Improved: Caching queries for embed providers
* Improved: Caching of ignored blocks
* Fixed: Escaping for ActivityPub content
* Fixed: Escaping of embed titles
* Fixed: Overflowing or distorted embedded content
* Fixed: Check for ignored shortcodes
* Fixed: Handling embedded content without URL in feeds
* Fixed: Check for WPBackery Page Builder content
* Fixed: Loading assets in admin screens
* Fixed: Aspect ratio for WordPress.org embeds
* Fixed: Issues with the Elementor video module
* Fixed: Regular expression for X and WordPress.tv
* Fixed: Keyboard navigation for removing embed provider background images in the admin
* Fixed: Smaller bugs and shortcomings

= 1.12.4 =
* Fixed: Prevent deletion of non-thumbnails ([CVE-2026-57346](https://www.cve.org/CVERecord?id=CVE-2026-57346))

= 1.12.3 =
* Fixed: Saving embed fields for embed providers was not successful

= 1.12.2 =
* Improved: Dynamic content is now handled more performant
* Fixed: The current focussed element is no more changed to the first active embed after page load

= 1.12.1 =
* Fixed: Fatal error during activation and saving embed providers

= 1.12.0 =
* Added: Allow handling dynamic content (in combination with the setting "Force script loading")
* Improved: Performance for content with many blocks
* Improved: Overall performance through various caching mechanisms
* Changed: Renamed tweets to X posts
* Fixed: Default English descriptions are now automatically translated as soon as a translation is available, if it's missing during installation
* Fixed: Handling multiple Instagram/Facebook posts within the same content
* Fixed: Fatal error in combination with Sugar Calendar Lite and Elementor

For the full changelog, please visit [https://docs.epiph.yt/embed-privacy/changelog.html](https://docs.epiph.yt/embed-privacy/changelog.html).

== Screenshots ==
1. Add embeds using the classic editor or the block editor's embed blocks.
2. Embed Privacy will add an overlay to supported embeds automatically.
3. You can customize the overlays for each service individually.
4. Different settings allow you to adjust the functionality of Embed Privacy according to your needs.
