=== 400 West Toolkit ===
Contributors: 400west
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

White-label login and dashboard, menu access by role or user, PHP code snippets, and email address protection.

== Description ==

Open "400 West Toolkit" in the admin menu. Every feature is off until you turn it on under Features.

= White-label login and dashboard =
Set the logo, colors, background images and Google Fonts once under Branding. The login screen and the dashboard share them. The main area of screens that belong to other plugins keeps its own look.

= Custom login address =
Moves the login screen to an address you choose. Visitors who open wp-login.php or wp-admin see the "not found" page. If you lose the address, add this line to wp-config.php:

define( 'FWTK_DEFAULT_LOGIN', true );

Themes and widgets that show a login link to visitors will show the new address.

= Block xmlrpc.php =
Answers every request to xmlrpc.php with "Forbidden". Jetpack and some mobile apps need xmlrpc.php, so leave this off if you use them.

= Hide usernames =
Visitors can no longer read usernames from the REST API, author pages, comments, or error messages on the login screen. Author pages move from /author/username/ to /author/number/.

= User access =
Pick a role or a person, then clear the boxes of menu items to hide. Hidden pages are blocked as well. A person's own settings replace those of their role. This does not change WordPress permissions: the REST API and other plugins still follow the person's role.

= Code snippets =
Runs PHP on the whole website, on chosen pages or posts, or in the dashboard. A snippet that causes an error is switched off automatically. If a snippet ever locks you out, add this line to wp-config.php, then fix the snippet:

define( 'FWTK_SAFE_MODE', true );

= Email protection =
Scrambles email addresses in the page source and restores them in the visitor's browser. Visitors without JavaScript see a short note instead of the address. Content that loads later through AJAX is not covered.

== For developers ==

* fwtk_styled_screen: whether the main area of an admin screen is restyled.
* fwtk_list_types: post types whose lists get the Status and Actions columns.

Google Fonts are loaded from fonts.googleapis.com. Settings stay in the database when the plugin is deactivated, and are removed when it is deleted.

== Changelog ==

= 1.3.1 =
* The admin bar is now the same height on every screen and on the website.
* Fixed: icons from other plugins sat too high in the admin bar.

= 1.3.0 =
* New: updates come from GitHub and install automatically. To turn that off for a site, use the Automatic Updates column on the Plugins screen.

= 1.2.1 =
* The default colors are now shades of gray, with a black admin bar. Sites with saved colors keep them.
* New: the admin bar has its own color setting.
* New: a button that sets every color back to the default grays.

= 1.2.0 =
* New: a switch that blocks xmlrpc.php.
* New: a switch that hides usernames from visitors.

= 1.1.1 =
* Security: the sign-up and registration pages no longer reveal the custom login address.
* Fixed: the recovery link WordPress emails after a fatal error works with a custom login address.
* Fixed: the login address can no longer replace an archive page, such as /events/.

= 1.1.0 =
* New: custom login address.
* New: color and opacity of a layer over the login background image.

= 1.0.2 =
* Menus inside a pop-out menu, such as Elementor > Editor, match the rest of the sidebar.

= 1.0.1 =
* Security: a link planted in a post could run a script through the email protection.
* Security: visitors could make snippets skip a background request, or switch one off with odd input.
* Security: hidden sections could still be opened through a single comment, tag, user or file.
* Speed: smaller logo pattern, fewer lookups, and long text no longer slows email protection.

= 1.0.0 =
* First version.
