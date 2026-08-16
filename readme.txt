=== ncdLabs Site Access Policies ===
Contributors: ncdlou
Tags: access-control, authentication, passkeys, authorization, staging
Requires at least: 6.8
Tested up to: 7.0
Requires PHP: 8.3
Stable tag: 1.0.8
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Modern Identity and Access Management for WordPress — policy-based site, domain name, and path protection.

== Description ==

ncdLabs Site Access Policies is a policy-based access layer for WordPress. Protect entire sites, domain names, and URL paths with passwords and WordPress users — without server configuration. Passkeys (WebAuthn) are included in the optional Premium companion (Pro).

= Included in Free =

* Unlimited policies with drag-and-drop ordering
* Exact and wildcard domain name/path matching
* Password and WordPress login authentication
* User, role, and capability authorization (boolean authz trees)
* Secure sessions, audit log, simulator, analyzer, and recovery

= Optional Premium companion (sold separately) =

Advanced capabilities (passkeys, access groups, custom appearance profiles, SSO/IdP, SCIM, agency multisite tools, and more) are provided by a **separate Premium plugin** you download from ncdLabs after purchase. The Free plugin never locks included code behind a license key.

Product page: https://ncdlabs.com/ncdlabs-site-access-policies/

= Privacy =

By default this plugin does **not** contact external servers. Language packs are handled by WordPress’s normal translation updates — this plugin does not call WordPress.org on activation. Optional integrations you configure yourself (identity providers, SIEM webhooks, cloud backups) send only the data required for that service. Password hashes and private keys are never transmitted to cloud backups.

WordPress Tools → Export / Erase Personal Data includes plugin records linked to the requested user (sessions, passkeys, authorized-user links, access-group memberships, and audit events). Audit events are anonymized rather than deleted so security retention remains intact. Shared policies and vault credentials belonging to other users are never erased.

Full notice: https://ncdlabs.com/products/ncdlabs-site-access-policies/privacy/

== Installation ==

1. Upload the plugin to `/wp-content/plugins/ncdlabs-site-access-policies`
2. Activate through the Plugins screen
3. Open Access Policies in WP Admin and create your first policy

== Frequently Asked Questions ==

= Does Free require a license key? =

No. Every feature shipped in the Free plugin works without payment. Premium is a separate download.

= How do I unlock Premium after purchase? =

Install the Premium companion zip, then add `define('WPAPM_PREMIUM_SKU', 'pro');` (or `agency` / `enterprise`) to wp-config.php. The plugin does not phone home for license checks — entitlement is explicit configuration only. Your purchase confirmation email includes the exact line for your edition.

= Does the plugin contact external servers? =

Not by default. WordPress core handles translation updates; this plugin does not fetch language packs on activation. Optional Premium features you configure (identity providers, SIEM webhooks, cloud backups) send data only to endpoints you choose.

= Where is the source for the admin JavaScript? =

Unminified sources live in `resources/js/`. Build with `npm install && npm run build`. Development repository: https://git.ncdlabs.com/ncdlabs/ncdlabs-site-access-policies

= Is this plugin GPLv2 compatible? =

Yes. The plugin is licensed GPLv2 or later. Bundled production libraries are GPL-compatible (MIT/BSD). Self-hosted IBM Plex fonts use the SIL Open Font License.

== Screenshots ==

1. Security Dashboard — protection status, recommendations, and quick actions.
2. Policies — ordered first-match rules for site, domain name, and path protection.
3. Policy Simulator — try sample requests through the live decision pipeline safely.

== Changelog ==

= 1.0.8 =
* Fix: WordPress admin escape hatch opens /wp-admin/ (via admin_url()) instead of bare admin.php.

= 1.0.7 =
* Fix: alert coach heading now shows a normal apostrophe in “What's going on”.

= 1.0.6 =
* Fix: whitelist confirmed WordPress login URL (auto-detect via wp_login_url) so path protection policies requiring login do not redirect-loop.
* Policy and Setup wizards ask admins to confirm or enter the site login address; exact-path exemption plus runtime fallback for existing policies.

= 1.0.5 =
* Security: fail closed on configuration errors without a presentation policy; Premium entitlement defaults fail closed (explicit SKU); truthful cloud backup results.
* Fix: auth_mode=all shared completion for WordPress login, password, passkey, IdP, and verified email.
* Fix: genuine privacy export/erase; remove plugin-initiated language-pack downloads.
* Feature: persist and evaluate scheduled policy starts_at/ends_at (UTC) with admin UI.

= 1.0.4 =
* WordPress-login-only challenges redirect to wp-login.php (with safe return URL) instead of the HTML challenge page
* Policies whose authorization needs a WordPress user automatically include wordpress_login among auth methods
* More reliable wp-login.php exemption detection via is_login() / script name (not only REQUEST_URI basename)

= 1.0.3 =
* Scope UI uses “domain name” wording (exact/wildcard/domain name and path) instead of hostname
* Domain / Path Protection setup recipe naming and description
* Public challenge password field layout overflow fix
* Hardened enforcement exemptions (exact wp-login.php / wp-admin path matching)
* Multisite network actions require network admin; safer email-domain JIT roles and IdP outbound URL checks

= 1.0.2 =
* WordPress.org review follow-up: dbDelta via require_once + immediate call helper; no wholesale $_GET/$_SERVER/$_COOKIE assignment in request context factory
* Removed RequestVars get/request helpers; recovery/email-verify use registered query_vars; admin screen detection via get_current_screen; AJAX allowlist uses heartbeat nonce / caps
* Custom-table services/migrations declare justified DirectDatabaseQuery phpcs:disable (TableNames allowlist; prepared queries / %i)

= 1.0.1 =
* WordPress.org review remediations: dbDelta upgrade.php guard, prepared DDL migrations (%i), challenge assets enqueue static fallbacks (no inline CSS/JS)
* Clarified read-only request adapters (RequestVars / RequestContextFactory); mutations remain REST + caps + wp_rest nonce

= 1.0.0 =
* Initial WordPress.org Free release with Premium companion model
* Production Decision Engine pipeline (Conditions, Authentication, Authorization, Challenge)
* Authorization uses boolean AuthzTree (legacy flat OR migrates on read/write)
* Password vault: policies reference vault credentials via `password_id` (one password, many policies)
* Policy Simulator and Evaluation Trace; Support Mode live-trace auto-expires after 1 hour
* PePper contextual guidance; design-system admin SPA
* Idempotent DB migrations; no required wipe on upgrade
