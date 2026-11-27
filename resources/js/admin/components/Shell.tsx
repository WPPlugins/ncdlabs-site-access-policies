import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { NavLink, useLocation } from 'react-router-dom';
import { __, sprintf } from '../lib/i18n';
import { CommandPalette, type CommandItem } from './overlays/CommandPalette';
import { WelcomeFlow } from './overlays/WelcomeFlow';
import { ReviewPromptBanner } from './feedback/ReviewPromptBanner';
import { featureTier, hasAnyFeature, hasFeature } from '../lib/features';
import { useTheme } from './providers/ThemeProvider';
import { Button } from './ui/Button';
import { EditionBadge } from './ui/EditionBadge';
import { Icons } from './ui/icons';

type NavItem = {
  to: string;
  label: string;
  icon: keyof typeof Icons;
  end?: boolean;
  /** Premium feature(s) required; when missing, a tier badge is shown in the nav. */
  requiresFeature?: string | string[];
  badge?: string;
};

type NavGroup = {
  id: string;
  label?: string;
  items: NavItem[];
};

function getNav(): NavGroup[] {
  return [
    {
      id: 'overview',
      items: [{ to: '/', label: __('Dashboard', 'ncdlabs-site-access-policies'), icon: 'overview', end: true }],
    },
    {
      id: 'policies',
      items: [{ to: '/policies', label: __('Policies', 'ncdlabs-site-access-policies'), icon: 'policies' }],
    },
    {
      id: 'groups',
      items: [
        {
          to: '/access-groups',
          label: __('Access Groups', 'ncdlabs-site-access-policies'),
          icon: 'groups',
          requiresFeature: 'access_groups',
          badge: __('Pro', 'ncdlabs-site-access-policies'),
        },
      ],
    },
    {
      id: 'identity',
      label: __('Identity', 'ncdlabs-site-access-policies'),
      items: [
        { to: '/users', label: __('Users', 'ncdlabs-site-access-policies'), icon: 'users' },
        { to: '/passwords', label: __('Passwords', 'ncdlabs-site-access-policies'), icon: 'lock' },
        { to: '/passkeys', label: __('Passkeys', 'ncdlabs-site-access-policies'), icon: 'key', requiresFeature: 'passkeys', badge: __('Pro', 'ncdlabs-site-access-policies') },
        {
          to: '/email-domains',
          label: __('Email Domains', 'ncdlabs-site-access-policies'),
          icon: 'mail',
          requiresFeature: 'email_domains',
          badge: __('Pro', 'ncdlabs-site-access-policies'),
        },
      ],
    },
    {
      id: 'monitoring',
      label: __('Monitoring', 'ncdlabs-site-access-policies'),
      items: [
        { to: '/sessions', label: __('Sessions', 'ncdlabs-site-access-policies'), icon: 'sessions' },
        { to: '/audit', label: __('Audit Log', 'ncdlabs-site-access-policies'), icon: 'audit' },
        { to: '/simulator', label: __('Simulator', 'ncdlabs-site-access-policies'), icon: 'simulator' },
        { to: '/diagnostics', label: __('Diagnostics', 'ncdlabs-site-access-policies'), icon: 'diagnostics' },
      ],
    },
    {
      id: 'customization',
      label: __('Customization', 'ncdlabs-site-access-policies'),
      items: [
        {
          to: '/appearance',
          label: __('Appearance', 'ncdlabs-site-access-policies'),
          icon: 'appearance',
          requiresFeature: 'appearance_profiles',
          badge: __('Pro', 'ncdlabs-site-access-policies'),
        },
        { to: '/notifications', label: __('Notifications', 'ncdlabs-site-access-policies'), icon: 'bell' },
      ],
    },
    {
      id: 'system',
      label: __('System', 'ncdlabs-site-access-policies'),
      items: [
        { to: '/import-export', label: __('Import / Export', 'ncdlabs-site-access-policies'), icon: 'export' },
        {
          to: '/enterprise',
          label: __('Enterprise', 'ncdlabs-site-access-policies'),
          icon: 'enterprise',
          requiresFeature: ['identity_providers', 'scim', 'compliance', 'siem'],
          badge: __('Ent', 'ncdlabs-site-access-policies'),
        },
        {
          to: '/multisite',
          label: __('Multisite', 'ncdlabs-site-access-policies'),
          icon: 'multisite',
          requiresFeature: 'policy_templates',
          badge: __('Agency', 'ncdlabs-site-access-policies'),
        },
        { to: '/settings', label: __('Settings', 'ncdlabs-site-access-policies'), icon: 'settings' },
      ],
    },
  ];
}

const NAV_STORAGE = 'wpapm-nav-expanded';

function readNavExpanded(): boolean {
  try {
    return window.localStorage.getItem(NAV_STORAGE) !== '0';
  } catch {
    return true;
  }
}

function storeNavExpanded(expanded: boolean): void {
  try {
    window.localStorage.setItem(NAV_STORAGE, expanded ? '1' : '0');
  } catch {
    // Navigation remains usable for this page when storage is blocked.
  }
}

export function Shell({ children }: { children: ReactNode }) {
  const location = useLocation();
  const isSetup = location.pathname.startsWith('/setup');
  const { theme, setTheme, resolved } = useTheme();
  const [expanded, setExpanded] = useState(readNavExpanded);
  const [mobileOpen, setMobileOpen] = useState(false);
  const [paletteOpen, setPaletteOpen] = useState(false);
  const [navPath, setNavPath] = useState(location.pathname);
  const nav = useMemo(() => getNav(), []);
  if (location.pathname !== navPath) {
    setNavPath(location.pathname);
    setMobileOpen(false);
  }

  useEffect(() => {
    storeNavExpanded(expanded);
  }, [expanded]);

  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        setPaletteOpen(true);
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, []);

  const commands: CommandItem[] = useMemo(
    () => [
      ...nav.flatMap((g) =>
        g.items.map((item) => ({
          id: item.to,
          label: item.label,
          group: g.label ?? __('Navigate', 'ncdlabs-site-access-policies'),
          to: item.to,
        }))
      ),
      {
        id: 'new-policy',
        label: __('Create Policy', 'ncdlabs-site-access-policies'),
        group: __('Actions', 'ncdlabs-site-access-policies'),
        to: '/policies/new',
      },
      {
        id: 'simulator',
        label: __('Open Policy Simulator', 'ncdlabs-site-access-policies'),
        group: __('Actions', 'ncdlabs-site-access-policies'),
        to: '/simulator',
      },
      {
        id: 'setup',
        label: __('Re-run Setup Assistant', 'ncdlabs-site-access-policies'),
        group: __('Actions', 'ncdlabs-site-access-policies'),
        to: '/setup',
      },
      {
        id: 'theme',
        label: sprintf(
          /* translators: %s: current theme mode (dark/light/system) */
          __('Theme: %s', 'ncdlabs-site-access-policies'),
          theme
        ),
        group: __('Preferences', 'ncdlabs-site-access-policies'),
        action: () => setTheme(theme === 'dark' ? 'light' : theme === 'light' ? 'system' : 'dark'),
      },
    ],
    [nav, theme, setTheme]
  );

  const shellClass = [
    'wpapm-shell',
    expanded ? 'wpapm-shell--expanded' : '',
    mobileOpen ? 'wpapm-shell--mobile-open' : '',
    isSetup ? 'wpapm-shell--setup' : '',
  ]
    .filter(Boolean)
    .join(' ');

  return (
    <div className={shellClass} data-theme={resolved}>
      <a className="wpapm-skip-link" href="#wpapm-main">
        {__('Skip to content', 'ncdlabs-site-access-policies')}
      </a>
      <div className="wpapm-content-frame">
        <div className="wpapm-topbar">
          <div className="wpapm-topbar__actions">
            {!isSetup ? (
              <button
                type="button"
                className="wpapm-icon-btn wpapm-nav-mobile-only"
                aria-label={__('Open navigation', 'ncdlabs-site-access-policies')}
                onClick={() => setMobileOpen(true)}
              >
                <Icons.menu />
              </button>
            ) : (
              <strong className="wpapm-topbar__title">
                {__('ncdLabs Site Access Policies', 'ncdlabs-site-access-policies')}
              </strong>
            )}
          </div>
          <div className="wpapm-topbar__actions">
            <Button variant="secondary" size="compact" onClick={() => setPaletteOpen(true)}>
              <Icons.search />
              <span>{__('Search', 'ncdlabs-site-access-policies')}</span>
              <kbd className="wpapm-kbd">⌘K</kbd>
            </Button>
            <button
              type="button"
              className="wpapm-icon-btn"
              aria-label={__('Toggle theme', 'ncdlabs-site-access-policies')}
              onClick={() => setTheme(resolved === 'dark' ? 'light' : 'dark')}
            >
              {resolved === 'dark' ? <Icons.sun /> : <Icons.moon />}
            </button>
            <a className="wpapm-btn secondary wpapm-btn--compact" href={window.wpapmAdmin.adminUrl}>
              {__('WordPress admin', 'ncdlabs-site-access-policies')}
            </a>
          </div>
        </div>
        <main id="wpapm-main" className="wpapm-main" role="main">
          {!isSetup ? <ReviewPromptBanner /> : null}
          {children}
        </main>
      </div>
      {!isSetup ? (
        <>
          <button
            type="button"
            className="wpapm-mobile-nav-backdrop"
            aria-label={__('Close plugin navigation', 'ncdlabs-site-access-policies')}
            onClick={() => setMobileOpen(false)}
          />
          <nav className="wpapm-nav" aria-label={__('Plugin navigation', 'ncdlabs-site-access-policies')}>
            <div className="wpapm-nav__header">
              <div className="wpapm-nav__brand">
                <span>{__('Access Policies', 'ncdlabs-site-access-policies')}</span>
                <small>ncdLabs</small>
              </div>
              <button
                type="button"
                className="wpapm-icon-btn wpapm-nav__toggle wpapm-nav-desktop-only"
                aria-label={
                  expanded
                    ? __('Collapse navigation', 'ncdlabs-site-access-policies')
                    : __('Expand navigation', 'ncdlabs-site-access-policies')
                }
                aria-expanded={expanded}
                onClick={() => setExpanded((v) => !v)}
              >
                <Icons.panel />
              </button>
            </div>
            {nav.map((group) => (
              <div key={group.id} className="wpapm-nav__group">
                {group.label ? <div className="wpapm-nav__group-label">{group.label}</div> : null}
                {group.items.map((item) => {
                  const Icon = Icons[item.icon];
                  const required = item.requiresFeature;
                  const locked = Boolean(
                    required &&
                      !(Array.isArray(required)
                        ? hasAnyFeature(...required)
                        : hasFeature(required))
                  );
                  const tourAttr =
                    item.to === '/settings' ? ({ 'data-wpapm-tour': 'nav-settings' } as const) : {};
                  const requiredKey = Array.isArray(required) ? required[0] : required;
                  return (
                    <div key={item.to} className="wpapm-nav__row">
                      <NavLink
                        to={item.to}
                        end={item.end}
                        title={
                          locked && item.badge
                            ? sprintf(
                                /* translators: 1: nav item label, 2: edition badge */
                                __('%1$s (%2$s)', 'ncdlabs-site-access-policies'),
                                item.label,
                                item.badge
                              )
                            : item.label
                        }
                        className={({ isActive }) =>
                          ['wpapm-nav__link', isActive ? 'active' : ''].filter(Boolean).join(' ')
                        }
                        {...tourAttr}
                      >
                        <Icon className="wpapm-nav__icon" />
                        <span className="wpapm-nav__label">{item.label}</span>
                      </NavLink>
                      {locked && item.badge && requiredKey ? (
                        <EditionBadge edition={featureTier(requiredKey)} label={item.badge} compact />
                      ) : null}
                    </div>
                  );
                })}
              </div>
            ))}
          </nav>
        </>
      ) : null}
      <CommandPalette open={paletteOpen} onClose={() => setPaletteOpen(false)} commands={commands} />
      {!isSetup ? (
        <WelcomeFlow setNavExpanded={setExpanded} setMobileOpen={setMobileOpen} />
      ) : null}
    </div>
  );
}
