=== ncdLabs Site Access Policies ===
Contributors: ncdlou
Tags: access-control, password-protection, private-site, content-restriction, staging
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 1.0.16
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Control who can access your WordPress site, domain names, and URL paths with passwords, logins, roles, and reusable policies.

== Description ==

Developed by [ncdLabs](https://ncdlabs.com).

Control access to a whole WordPress site or only the parts that need protection. Create ordered policies for domain names and URL paths, then decide whether visitors can enter with a shared password, a WordPress login, or both. Everything is managed in WordPress — no web-server rules required.

= A practical fit for =

* Staging sites and client previews
* Private company or team sites
* Protected sections within an otherwise public site
* Different access requirements for different domain names or URL paths

= How policies work =

Each request is checked against your enabled policies in order. The first matching policy decides what access is required, so broad rules and narrow exceptions can live together without custom code.

1. Choose what to protect: the entire site, an exact or wildcard domain name, or a URL path.
2. Choose how visitors enter: a shared password, their WordPress login, or both.
3. For WordPress users, optionally allow only selected accounts, roles, or capabilities.
4. Use the simulator and analyzer to check which policy will apply, then review activity in the audit log.

= Included in Free =

* Unlimited policies with drag-and-drop ordering and revision history
* Whole-site, exact domain name, wildcard domain name, and URL path matching
* Shared passwords kept in a reusable password vault
* WordPress login access for selected users, roles, and capabilities
* “Any” or “all” authentication requirements
* Scheduled start and end times, plus observe-only policies
* Secure access sessions, recovery codes, an audit log, a policy simulator, and an analyzer

= Premium is optional =

Premium is a separate companion plugin for organizations that need passkeys, access groups, custom sign-in screens, SSO/identity providers, SCIM, agency multisite tools, and other advanced controls. The Free plugin is fully usable on its own and does not lock included features behind a license key.

[Compare Free and Premium](https://ncdlabs.com/ncdlabs-site-access-policies/)

= Privacy and external services =

By default, the plugin does **not** contact external services. WordPress handles its normal translation updates. Optional integrations that you configure, such as identity providers, SIEM webhooks, and cloud backups, send only the data needed for that service. Saving SIEM endpoints enables forwarding audit event type, severity, result, reason, policy ID, user ID, site URL, and timestamp; leaving the endpoint list empty disables SIEM forwarding. Password hashes and private keys are never sent to cloud backups.

Optional deactivation feedback: if an administrator chooses to submit the optional survey when deactivating, the plugin emails the selected reason and comments to ncdLabs via the site’s WordPress mail. A separate unchecked checkbox can include plugin, WordPress, and PHP versions only — never the site URL or admin email. You can skip the survey and deactivate without sending anything.

The plugin supports WordPress’s personal-data export and erasure tools. Audit events are anonymized rather than deleted so the security record remains useful. Shared policies and credentials belonging to other users are not erased.

[Read the full privacy notice](https://ncdlabs.com/products/ncdlabs-site-access-policies/privacy/)

== Installation ==

1. In WordPress, go to Plugins → Add New.
2. Search for “ncdLabs Site Access Policies”, then select Install Now and Activate.
3. Open Access Policies in WP Admin and follow the setup guide.
4. Create a policy and use the simulator to confirm which requests it will match.

For a manual installation, upload the `ncdlabs-site-access-policies` folder to `/wp-content/plugins/`, then activate the plugin.

== Frequently Asked Questions ==

= Does Free require a license key? =

No. Every feature included in the Free plugin works without payment or a license key. Premium is a separate download.

= What happens when more than one policy matches? =

The first enabled policy that matches the request is used. You can drag policies into the order you want, place specific exceptions above broader rules, and use the simulator to confirm the result.

= Can I use the same password for several policies? =

Yes. Save a named password once in the password vault and assign it to as many policies as needed. If you rotate that password, every assigned policy uses the replacement.

= Does the plugin protect images, downloads, and other files? =

The plugin protects requests processed by WordPress. A web server or storage service may deliver static files, including files in the uploads directory, without loading WordPress. Protect sensitive files separately at the server or storage layer.

= Does full-page caching affect access policies? =

It can. A cached page may be served before WordPress runs the access check. Exclude protected domain names and paths from full-page caching, then clear any existing cached copies. Object caching does not bypass the request check.

= How do I unlock Premium after purchase? =

Install the Premium companion zip, then add `define('WPAPM_PREMIUM_SKU', 'pro');` (or `agency` / `enterprise`) to `wp-config.php`. The plugin does not contact a licensing server. Your purchase confirmation email includes the exact line for your edition.

= Does the plugin contact external servers? =

Not by default. WordPress handles its normal translation updates. Optional Premium features that you configure, such as identity providers, SIEM webhooks, and cloud backups, send data only to the endpoints you choose. Optional deactivation feedback is sent only if an administrator submits the survey (never required to deactivate).

= Where is the source for the admin JavaScript? =

Unminified sources live in `resources/js/`. Build with `npm install && npm run build`. Development repository: https://git.ncdlabs.com/ncdlabs/ncdlabs-site-access-policies

= Is this plugin GPLv2 compatible? =

Yes. The plugin is licensed GPLv2 or later. Bundled production libraries are GPL-compatible (MIT/BSD). Self-hosted IBM Plex fonts use the SIL Open Font License.

== Security ==

Please report suspected security vulnerabilities to security@ncdlabs.com. See [SECURITY.md](https://github.com/ncdLabs/ncdlabs-site-access-policies/blob/main/SECURITY.md) for reporting guidance and the ncdLabs security policy page.

== Screenshots ==

1. Visitor challenge — a clean password or WordPress sign-in screen for protected requests.
2. Policies — realistic ordered rules for a client preview, team area, and documentation path.
3. Policy wizard — choose scope, sign-in methods, authorized visitors, and behavior in one guided flow.
4. Policy Simulator — test a visitor request and see the matched policy and outcome before changing live access.
5. Security Dashboard — review protection health, recommendations, and recent activity from WordPress.

== Changelog ==

= 1.0.16 =
* Security: harden REST authorization boundaries, outbound URL validation, and sensitive data handling.
* Privacy: complete personal data exports across pages and honor IP anonymization for IPv4 and IPv6.
* Reliability: fail closed on database write errors and improve error handling across authentication and admin workflows.
* Accessibility: improve keyboard focus management, labels, live status announcements, and navigation semantics.
* Compatibility: support multisite activation, deactivation, and complete uninstall cleanup.

= 1.0.15 =
* Feature: optional public (no sign-in) policies for narrowly scoped routes, with admin guardrails and recovery validation.

= 1.0.14 =
* Feature: in-app WordPress.org review prompt after several admin visits and a successful setup apply or policy create (snooze / dismiss; never blocks plugin use).

= 1.0.13 =
* Fix: shared ncdLabs admin-menu created hook uses the wpapm_ prefix (wpapm_admin_menu_created).
* Maintenance: remove unused challenge presentation dependency; tighten timed re-enable status handling.
* Build: update @wordpress/i18n to v6 (admin SPA external).

= 1.0.12 =
* Fix: Premium companion IdP/SIEM classes no longer fatal under PHP 8.2+ (constructor property visibility/types aligned with Free stubs). Free version aligned for companion installs.

= 1.0.11 =
* Feature: optional shared ncdLabs WordPress admin menu folder (Settings + setup Confirm; nest under peer folder when present; admin reloads so the menu updates immediately).

= 1.0.10 =
* Feature: optional timed policy deactivation with automatic re-enable after N minutes (or permanent with confirmation).
* Feature: optional deactivation feedback survey on Plugins → Deactivate (skip anytime; diagnostics opt-in only).
* Privacy: product privacy notice documents optional deactivation feedback.

= 1.0.9 =
* Compatibility: support PHP 8.2 and newer.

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
