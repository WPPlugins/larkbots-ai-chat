=== LarkBots AI Chat ===
Contributors: overidea
Tags: ai chat, live chat, customer support, chatbot, shared inbox
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add the LarkBots AI website chat to WordPress without editing your theme.

== Description ==

LarkBots AI Chat is a connector for the hosted LarkBots service. Its secure connection flow lets an administrator sign in or create a free account with Google, Apple, or email, confirm the website, and return to WordPress automatically. Manual code setup remains available as a fallback.

A LarkBots account is required. LarkBots offers free and paid plans. Pricing is available at https://www.larkbots.com/pricing.

The plugin does not run an AI model, store chat messages, or provide a WordPress-local inbox. Business users manage knowledge, conversations, human handoff, billing, and their merchant App through LarkBots.

= External service =

When the connector is configured and enabled, public pages load `widget.js` from `https://www.larkbots.com`. The visitor's browser then communicates directly with LarkBots. Depending on how the visitor uses the chat, the page URL, a generated visitor identifier, messages, and attachments are sent to LarkBots so the service can provide chat, AI responses, and human handoff.

When an administrator selects "Connect LarkBots," WordPress sends the public site origin, a randomly generated site instance ID, the WordPress and plugin versions, and a short-lived PKCE authorization challenge to `https://www.larkbots.com`. After the administrator signs in and confirms the site, WordPress exchanges a one-time code with `https://www.larkbots.com/api/public/integrations/wordpress/exchange`. Passwords and LarkBots session tokens are never sent to or stored by WordPress.

After secure connection, opening the plugin settings page makes a server-to-server request to `https://www.larkbots.com/api/public/integrations/wordpress/status` for business-wide AI reply usage. WordPress authenticates with a scoped installation credential that cannot sign in to the merchant account, access conversations, or change business settings. The response is cached locally for ten minutes.

If an administrator explicitly selects "Import this WordPress site" or "Update knowledge," WordPress makes a server-to-server request to `https://www.larkbots.com/api/public/integrations/wordpress/knowledge/import`. LarkBots uses the verified installation origin rather than a browser-supplied URL, reads only public pages, and stores their text as one business knowledge source. This action is never selected automatically. It does not send drafts, private pages, WordPress users, comments, or media library content.

When the plugin is not configured or is disabled, it does not load the LarkBots script on public pages.

Privacy Policy: https://www.larkbots.com/privacy
Terms of Service: https://www.larkbots.com/terms
Pricing: https://www.larkbots.com/pricing
Support: https://www.larkbots.com/help

Deactivating or uninstalling this WordPress plugin removes or stops the local connector only. It does not delete the LarkBots business, subscription, merchant App account, or cloud conversation history. Use the LarkBots account deletion process if you want to delete cloud data.

== Installation ==

1. Upload the plugin ZIP from Plugins > Add New, or install it from the WordPress plugin directory when available.
2. Activate LarkBots AI Chat.
3. Open Settings > LarkBots.
4. Select "Connect LarkBots."
5. Sign in or create a free account, confirm the WordPress site, and return automatically.
6. Select "Show LarkBots chat on public pages" and save.
7. Open a public page in a private browser window and verify that the chat launcher appears.

== Frequently Asked Questions ==

= Does this plugin store visitor messages in WordPress? =

No. Messages are sent directly from the visitor's browser to the hosted LarkBots service.

= Does deactivating the plugin delete my LarkBots account? =

No. Deactivation stops the WordPress connector and retains local settings. Uninstall removes this plugin's local settings. Neither action deletes LarkBots cloud data.

= Where do I reply to visitors? =

Use the LarkBots Web inbox or sign in to the LarkBots merchant App with the same business account.

= Does the plugin store or execute the HTML I paste? =

No. The plugin validates the official LarkBots embed code, extracts only the public business identifier and identifier type, and stores those two values. It never stores or executes the pasted HTML.

== Changelog ==

= 1.3.0 =
* Keep the administrator's language through WordPress setup, LarkBots account creation and site confirmation.
* Use the language of the public page for the hosted chat interface when supported.

= 1.2.1 =

* Replaced the temporary vector mark with the official PNG logo used by the LarkBots platform.
* Removed development tests and shell scripts from the WordPress.org submission ZIP.
* Corrected the plugin header metadata so the author homepage is not duplicated as a plugin-specific URL.
* Updated script loading and translation metadata for WordPress.org automated checks.

= 1.2.0 =

* Added the bundled LarkBots logo to the plugin settings header without making a remote image request.
* Added explicit one-click import and update for this site's public knowledge, with plan limits and secure installation scoping.
* Kept knowledge import optional and manual; the plugin never auto-imports or schedules content updates.

= 1.1.0 =

* Added business-wide AI reply usage, remaining allowance, reset date, and limit warnings.
* Added an authenticated read-only status check using a scoped installation credential rather than a merchant session.
* Clarified that AI reply allowance is shared across connected websites and the merchant App.

= 1.0.2 =

* Added a connected-site dashboard with accurate local status and connection details.
* Added direct Inbox, appearance, knowledge, preview, and test workflow actions.
* Moved reconnect and manual connection controls into an advanced section.

= 1.0.1 =

* Fixed saving a verified one-click connection after the authorization callback.

= 1.0.0 =

* Added secure one-click account creation and connection using a short-lived authorization code and PKCE.
* Added a persistent per-site WordPress identity and public installation identifier.
* Kept manual connection code setup as a fallback.

= 0.2.0 =

* Added a guided three-step onboarding screen.
* Accepts the complete code copied from LarkBots Chat settings and safely extracts either a tenant ID or slug.
* Migrates existing 0.1 Business slug settings without requiring reconfiguration.

= 0.1.0 =

* Initial Pilot connector with local Business slug configuration and conditional widget loading.
