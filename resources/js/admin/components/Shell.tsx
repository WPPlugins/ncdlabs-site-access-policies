import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { NavLink, useLocation } from 'react-router-dom';
import { CommandPalette, type CommandItem } from './overlays/CommandPalette';
import { WelcomeFlow } from './overlays/WelcomeFlow';
import { hasAnyFeature, hasFeature } from '../lib/features';
import { useTheme } from './providers/ThemeProvider';
import { Button } from './ui/Button';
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

const NAV: NavGroup[] = [
  {
    id: 'overview',
    items: [{ to: '/', label: 'Dashboard', icon: 'overview', end: true }],
  },
  {
    id: 'policies',
    items: [{ to: '/policies', label: 'Policies', icon: 'policies' }],
  },
  {
    id: 'groups',
    items: [
      {
        to: '/access-groups',
        label: 'Access Groups',
        icon: 'groups',
        requiresFeature: 'access_groups',
        badge: 'Pro',
      },
    ],
  },
  {
    id: 'identity',
    label: 'Identity',
    items: [
      { to: '/users', label: 'Users', icon: 'users' },
      { to: '/passwords', label: 'Passwords', icon: 'lock' },
      { to: '/passkeys', label: 'Passkeys', icon: 'key' },
      {
        to: '/email-domains',
        label: 'Email Domains',
        icon: 'mail',
        requiresFeature: 'email_domains',
        badge: 'Pro',
      },
    ],
  },
  {
    id: 'monitoring',
    label: 'Monitoring',
    items: [
      { to: '/sessions', label: 'Sessions', icon: 'sessions' },
      { to: '/audit', label: 'Audit Log', icon: 'audit' },
      { to: '/simulator', label: 'Simulator', icon: 'simulator' },
      { to: '/diagnostics', label: 'Diagnostics', icon: 'diagnostics' },
    ],
  },
  {
    id: 'customization',
    label: 'Customization',
    items: [
      {
        to: '/appearance',
        label: 'Appearance',
        icon: 'appearance',
        requiresFeature: 'appearance_profiles',
        badge: 'Pro',
      },
      { to: '/notifications', label: 'Notifications', icon: 'bell' },
    ],
  },
  {
    id: 'system',
    label: 'System',
    items: [
      { to: '/import-export', label: 'Import / Export', icon: 'export' },
      {
        to: '/enterprise',
        label: 'Enterprise',
        icon: 'enterprise',
        requiresFeature: ['identity_providers', 'scim', 'compliance', 'siem'],
        badge: 'Ent',
      },
      {
        to: '/multisite',
        label: 'Multisite',
        icon: 'multisite',
        requiresFeature: 'policy_templates',
        badge: 'Agency',
      },
      { to: '/settings', label: 'Settings', icon: 'settings' },
    ],
  },
];

const NAV_STORAGE = 'wpapm-nav-expanded';

export function Shell({ children }: { children: ReactNode }) {
  const location = useLocation();
  const isSetup = location.pathname.startsWith('/setup');
  const { theme, setTheme, resolved } = useTheme();
  const [expanded, setExpanded] = useState(() => localStorage.getItem(NAV_STORAGE) !== '0');
  const [mobileOpen, setMobileOpen] = useState(false);
  const [paletteOpen, setPaletteOpen] = useState(false);
  const [navPath, setNavPath] = useState(location.pathname);
  if (location.pathname !== navPath) {
    setNavPath(location.pathname);
    setMobileOpen(false);
  }

  useEffect(() => {
    localStorage.setItem(NAV_STORAGE, expanded ? '1' : '0');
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
      ...NAV.flatMap((g) =>
        g.items.map((item) => ({
          id: item.to,
          label: item.label,
          group: g.label ?? 'Navigate',
          to: item.to,
        }))
      ),
      { id: 'new-policy', label: 'Create Policy', group: 'Actions', to: '/policies/new' },
      { id: 'simulator', label: 'Open Policy Simulator', group: 'Actions', to: '/simulator' },
      { id: 'setup', label: 'Re-run Setup Assistant', group: 'Actions', to: '/setup' },
      {
        id: 'theme',
        label: `Theme: ${theme}`,
        group: 'Preferences',
        action: () => setTheme(theme === 'dark' ? 'light' : theme === 'light' ? 'system' : 'dark'),
      },
    ],
    [theme, setTheme]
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
        Skip to content
      </a>
      <div className="wpapm-content-frame">
        <div className="wpapm-topbar">
          <div className="wpapm-topbar__actions">
            {!isSetup ? (
              <button
                type="button"
                className="wpapm-icon-btn wpapm-nav-mobile-only"
                aria-label="Open navigation"
                onClick={() => setMobileOpen(true)}
              >
                <Icons.menu />
              </button>
            ) : (
              <strong className="wpapm-topbar__title">ncdLabs Site Access Policies</strong>
            )}
          </div>
          <div className="wpapm-topbar__actions">
            <Button variant="secondary" size="compact" onClick={() => setPaletteOpen(true)}>
              <Icons.search />
              <span>Search</span>
              <kbd className="wpapm-kbd">⌘K</kbd>
            </Button>
            <button
              type="button"
              className="wpapm-icon-btn"
              aria-label="Toggle theme"
              onClick={() => setTheme(resolved === 'dark' ? 'light' : 'dark')}
            >
              {resolved === 'dark' ? <Icons.sun /> : <Icons.moon />}
            </button>
            <a className="wpapm-btn secondary wpapm-btn--compact" href="admin.php">
              WordPress admin
            </a>
          </div>
        </div>
        <main id="wpapm-main" className="wpapm-main" role="main">
          {children}
        </main>
      </div>
      {!isSetup ? (
        <>
          <div className="wpapm-mobile-nav-backdrop" onClick={() => setMobileOpen(false)} />
          <aside className="wpapm-nav" aria-label="Plugin navigation">
            <div className="wpapm-nav__header">
              <div className="wpapm-nav__brand">
                <span>Access Policies</span>
                <small>ncdLabs</small>
              </div>
              <button
                type="button"
                className="wpapm-icon-btn wpapm-nav__toggle wpapm-nav-desktop-only"
                aria-label={expanded ? 'Collapse navigation' : 'Expand navigation'}
                aria-expanded={expanded}
                onClick={() => setExpanded((v) => !v)}
              >
                <Icons.panel />
              </button>
            </div>
            {NAV.map((group) => (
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
                  return (
                    <NavLink
                      key={item.to}
                      to={item.to}
                      end={item.end}
                      title={locked && item.badge ? `${item.label} (${item.badge})` : item.label}
                      className={({ isActive }) => (isActive ? 'active' : undefined)}
                      {...tourAttr}
                    >
                      <Icon className="wpapm-nav__icon" />
                      <span className="wpapm-nav__label">{item.label}</span>
                      {locked && item.badge ? (
                        <span className="wpapm-nav__badge">{item.badge}</span>
                      ) : null}
                    </NavLink>
                  );
                })}
              </div>
            ))}
          </aside>
        </>
      ) : null}
      <CommandPalette open={paletteOpen} onClose={() => setPaletteOpen(false)} commands={commands} />
      {!isSetup ? (
        <WelcomeFlow setNavExpanded={setExpanded} setMobileOpen={setMobileOpen} />
      ) : null}
    </div>
  );
}
