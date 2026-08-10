/**
 * Admin SPA i18n — re-exports @wordpress/i18n.
 * Always pass the literal domain as the second argument so `wp i18n make-pot` can extract strings:
 *   __('Dashboard', 'ncdlabs-site-access-policies')
 * Runtime: Vite external → window.wp.i18n (enqueue dep wp-i18n + wp_set_script_translations).
 */
export { __, _n, _x, sprintf } from '@wordpress/i18n';

/** @deprecated Prefer the string literal in gettext calls for pot extraction. */
export const TEXT_DOMAIN = 'ncdlabs-site-access-policies';
