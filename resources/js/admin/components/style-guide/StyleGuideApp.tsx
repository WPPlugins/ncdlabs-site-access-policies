import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { Button } from '../ui/Button';
import { PasswordInput } from '../ui/PasswordInput';
import { Alert } from '../feedback/Alert';
import { HelpTooltip } from '../feedback/HelpTooltip';
import { EmptyState } from '../feedback/EmptyState';
import { Skeleton, TableSkeleton } from '../feedback/Skeleton';
import { PageHeader } from '../layout/PageHeader';
import { Dialog } from '../overlays/Dialog';
import { Drawer } from '../overlays/Drawer';
import { PepperMascot } from '../pepper/PepperMascot';
import {
  PEPPER_ALIASED_POSES,
  PEPPER_POSE_FILES,
  type PepperPose,
} from '../pepper/poses';
import { useTheme } from '../providers/ThemeProvider';
import { useToast } from '../providers/ToastProvider';

const SECTIONS = [
  { id: 'sg-overview', label: 'Overview' },
  { id: 'sg-dashboard', label: 'Security Dashboard' },
  { id: 'sg-colors', label: 'Colors' },
  { id: 'sg-typography', label: 'Typography' },
  { id: 'sg-buttons', label: 'Buttons' },
  { id: 'sg-forms', label: 'Forms' },
  { id: 'sg-help', label: 'Contextual help' },
  { id: 'sg-alerts', label: 'Alerts' },
  { id: 'sg-status', label: 'Status' },
  { id: 'sg-cards', label: 'Cards' },
  { id: 'sg-tables', label: 'Tables' },
  { id: 'sg-overlays', label: 'Overlays' },
  { id: 'sg-empty', label: 'Empty & loading' },
  { id: 'sg-shell', label: 'Shell & nav' },
  { id: 'sg-pepper', label: 'PePper' },
  { id: 'sg-a11y', label: 'Accessibility' },
  { id: 'sg-deprecations', label: 'Deprecations' },
] as const;

function Section({
  id,
  title,
  lead,
  path,
  children,
}: {
  id: string;
  title: string;
  lead: string;
  path?: string;
  children: ReactNode;
}) {
  return (
    <section id={id} className="sg-section" data-testid={id}>
      <h2>{title}</h2>
      <p className="sg-lead">{lead}</p>
      {path ? <code className="sg-path">{path}</code> : null}
      {children}
    </section>
  );
}

function Swatch({ name, varName }: { name: string; varName: string }) {
  return (
    <div className="sg-swatch">
      <div className="sg-swatch__chip" style={{ background: `var(${varName})` }} />
      <div>
        <strong>{name}</strong>
        <code>{varName}</code>
      </div>
    </div>
  );
}

export function StyleGuideApp() {
  const { theme, setTheme, resolved } = useTheme();
  const toast = useToast();
  const [query, setQuery] = useState('');
  const [drawerOpen, setDrawerOpen] = useState(false);
  const [dialogOpen, setDialogOpen] = useState(false);

  useEffect(() => {
    const hash = window.location.hash.replace(/^#/, '');
    if (hash) {
      document.getElementById(hash)?.scrollIntoView();
    }
  }, []);

  const sections = useMemo(() => {
    const q = query.trim().toLowerCase();
    if (!q) {
      return SECTIONS;
    }
    return SECTIONS.filter((s) => s.label.toLowerCase().includes(q) || s.id.includes(q));
  }, [query]);

  const poses = Object.keys(PEPPER_POSE_FILES) as PepperPose[];

  return (
    <div className="sg-app" data-theme={resolved}>
      <a className="wpapm-skip-link" href="#sg-main">
        Skip to style guide content
      </a>
      <aside className="sg-nav" aria-label="Style guide sections">
        <div className="sg-nav__brand">
          <strong>Style guide</strong>
          <small>Internal · not menu-linked</small>
        </div>
        <label className="wpapm-field" style={{ padding: '0 12px' }}>
          <span className="wpapm-sr-only">Search sections</span>
          <input
            className="wpapm-input"
            placeholder="Search sections…"
            value={query}
            onChange={(e) => setQuery(e.target.value)}
          />
        </label>
        <nav>
          {sections.map((s) => (
            <a key={s.id} href={`#${s.id}`}>
              {s.label}
            </a>
          ))}
        </nav>
        <div className="sg-nav__footer">
          <label>
            Theme
            <select
              value={theme}
              onChange={(e) => setTheme(e.target.value as 'light' | 'dark' | 'system')}
            >
              <option value="system">System</option>
              <option value="light">Light</option>
              <option value="dark">Dark</option>
            </select>
          </label>
        </div>
      </aside>
      <main id="sg-main" className="sg-main" role="main">
        <header className="sg-header">
          <p className="sg-eyebrow">ncdLabs Site Access Policies · Internal</p>
          <h1>Design system workbench</h1>
          <p>
            Living source of truth. Demos render production React components and shared CSS tokens.
            Quiet URL: <code>admin.php?page=wpapm-style-guide</code>
          </p>
        </header>

        <Section
          id="sg-overview"
          title="Overview"
          lead="Admin UI tokens and shared components for ncdLabs Site Access Policies. Prefer shared primitives over page-local styling."
          path="resources/css/ · resources/js/admin/components/"
        >
          <Alert variant="info" title="Compliance rule">
            New UI must reuse tokens and components shown here. Do not advertise this page in product navigation.
          </Alert>
        </Section>

        <Section
          id="sg-dashboard"
          title="Security Dashboard"
          lead="Widget-composed #/ surface: status hero, health cards, recommendations, checklist, timeline, tip. Prefer dashboard widgets over page-local chrome."
          path="components/dashboard/ · css/components/dashboard.css"
        >
          <section className="wpapm-dash-hero wpapm-dash-hero--ok" aria-label="Status hero example">
            <div className="wpapm-dash-hero__copy">
              <p className="wpapm-dash-hero__status">Protected</p>
              <div className="wpapm-dash-hero__meta">
                <span className="wpapm-badge wpapm-badge--success">Posture: Excellent</span>
                <span className="wpapm-badge wpapm-badge--neutral">Score 100</span>
              </div>
              <p className="wpapm-dash-hero__pepper-msg">
                Protection is active. I’ll keep tips short unless something needs attention.
              </p>
              <p className="wpapm-dash-hero__primary">
                Your site looks protected. Keep reviewing activity and run the simulator when you change rules.
              </p>
              <Button>Create Policy</Button>
            </div>
            <div className="wpapm-dash-hero__media">
              <PepperMascot pose="protected" size="large" decorative />
            </div>
          </section>
          <div className="wpapm-dash-health-grid" style={{ marginTop: 16 }}>
            <article className="wpapm-card wpapm-status-card wpapm-status-card--ok">
              <div className="wpapm-status-card__header">
                <h3 className="wpapm-status-card__title">Protection</h3>
                <span className="wpapm-status-light wpapm-status-light--ok" role="img" aria-label="Healthy" />
              </div>
              <p className="wpapm-status-card__state">Enforcing</p>
              <p className="wpapm-status-card__detail">2 of 3 policies enabled.</p>
            </article>
            <article className="wpapm-card wpapm-status-card wpapm-status-card--warn">
              <div className="wpapm-status-card__header">
                <h3 className="wpapm-status-card__title">Site Health</h3>
                <span className="wpapm-status-light wpapm-status-light--warn" role="img" aria-label="Needs attention" />
              </div>
              <p className="wpapm-status-card__state">Review recommended</p>
              <p className="wpapm-status-card__detail">HTTPS on · Recovery missing.</p>
            </article>
          </div>
          <div className="wpapm-panel" style={{ marginTop: 16 }}>
            <h2 className="wpapm-section-title">Activity timeline</h2>
            <ol className="wpapm-dash-timeline">
              <li className="wpapm-dash-timeline__item">
                <p className="wpapm-dash-timeline__label">Policy updated</p>
                <p className="wpapm-dash-timeline__meta">2026-07-14 12:00:00 · admin · ok</p>
              </li>
              <li className="wpapm-dash-timeline__item">
                <p className="wpapm-dash-timeline__label">Successful authentication</p>
                <p className="wpapm-dash-timeline__meta">2026-07-14 11:42:00 · visitor · ok</p>
              </li>
            </ol>
          </div>
        </Section>

        <Section
          id="sg-colors"
          title="Colors"
          lead="Semantic color tokens for light and dark themes."
          path="resources/css/tokens/color.css"
        >
          <div className="sg-swatch-grid">
            <Swatch name="Canvas" varName="--wpapm-canvas" />
            <Swatch name="Panel" varName="--wpapm-panel" />
            <Swatch name="Text" varName="--wpapm-text" />
            <Swatch name="Text secondary" varName="--wpapm-text-secondary" />
            <Swatch name="Accent" varName="--wpapm-accent" />
            <Swatch name="Success" varName="--wpapm-success" />
            <Swatch name="Warning" varName="--wpapm-warning" />
            <Swatch name="Danger" varName="--wpapm-danger" />
            <Swatch name="Border" varName="--wpapm-border" />
            <Swatch name="Nav" varName="--wpapm-nav-bg" />
          </div>
        </Section>

        <Section
          id="sg-typography"
          title="Typography"
          lead="IBM Plex Sans (self-hosted) with readable hierarchy. Page titles must stay high-contrast in light and dark themes."
          path="resources/css/tokens/typography.css · layouts/page-header.css · components/base.css"
        >
          <PageHeader
            title="Setup Assistant"
            description="Choose how you want to protect this site. Everything can be changed later."
            secondaryActions={<Button variant="secondary">Skip for now</Button>}
          />
          <div className="wpapm-panel">
            <p className="wpapm-page-header__title" style={{ fontSize: 'var(--wpapm-text-page-title)', margin: '0 0 8px' }}>
              Page title · 32px · --wpapm-text
            </p>
            <h2 className="wpapm-section-title">Section title · 22px · --wpapm-text</h2>
            <p style={{ fontSize: 'var(--wpapm-text-body)', margin: '0 0 8px', color: 'var(--wpapm-text-secondary)' }}>
              Body · 15px — Protect routes with policies, access groups, and strong authentication.
            </p>
            <p style={{ fontSize: 'var(--wpapm-text-caption)', color: 'var(--wpapm-text-tertiary)', margin: 0 }}>
              Caption / help · 13px
            </p>
            <p style={{ fontFamily: 'var(--wpapm-font-mono)', marginTop: 12, color: 'var(--wpapm-text)' }}>
              Mono · policy_id = 42
            </p>
          </div>
          <Alert variant="warning" title="WordPress admin heading override" className="sg-typo-note">
            Core wp-admin paints <code>h1</code>–<code>h4</code> with dark gray (~#1d2327). That crushes dark-theme
            contrast. Always set heading color with <code>var(--wpapm-text)</code> (or use{' '}
            <code>PageHeader</code> / <code>.wpapm-section-title</code> / <code>.wpapm-empty__title</code>). The admin
            root resets headings in <code>components/base.css</code> — do not rely on inheritance alone.
          </Alert>
        </Section>

        <Section id="sg-buttons" title="Buttons" lead="Complete action system." path="components/ui/Button.tsx">
          <div className="wpapm-actions" style={{ marginBottom: 12 }}>
            <Button>Primary</Button>
            <Button variant="secondary">Secondary</Button>
            <Button variant="tertiary">Tertiary</Button>
            <Button variant="ghost">Ghost</Button>
            <Button variant="danger">Danger</Button>
            <Button variant="danger-secondary">Danger secondary</Button>
            <Button variant="link">Link</Button>
          </div>
          <div className="wpapm-actions">
            <Button size="compact">Compact</Button>
            <Button size="large">Large</Button>
            <Button loading>Loading</Button>
            <Button disabled>Disabled</Button>
          </div>
          <p className="wpapm-field-hint" style={{ marginTop: 12 }}>
            Forms (<code>.wpapm-actions--form</code>): destructive Reset left. Dialogs / <code>ConfirmDialog</code>{' '}
            (<code>.wpapm-actions--dialog</code>): Cancel left of Confirm/Revoke.
          </p>
        </Section>

        <Section
          id="sg-forms"
          title="Forms"
          lead="Labeled fields, stacked checkboxes, hints, and errors."
          path="css/components/form.css"
        >
          <div className="wpapm-panel" style={{ maxWidth: 420 }}>
            <h3 className="wpapm-section-title">Staging Gate</h3>
            <p className="wpapm-section-lead">
              Password-protect the whole site — ideal for staging and client previews.
            </p>
            <div className="wpapm-field">
              <label>
                Policy name <HelpTooltip>Shown to administrators only.</HelpTooltip>
              </label>
              <input className="wpapm-input" defaultValue="Staff intranet" />
              <p className="wpapm-field-hint">Use a human-readable name.</p>
            </div>
            <div className="wpapm-field wpapm-field--error">
              <label>Path pattern</label>
              <input className="wpapm-input" defaultValue="/staff/*" />
              <p className="wpapm-field-error">Patterns must start with /</p>
            </div>
            <div className="wpapm-field">
              <label htmlFor="sg-password-demo">
                Shared password <span className="wpapm-field__optional">(optional now)</span>
              </label>
              <PasswordInput id="sg-password-demo" defaultValue="staging-preview" autoComplete="off" />
              <p className="wpapm-field-hint">
                Always use <code>PasswordInput</code> — eye toggle show/hide is required for every password box.
              </p>
            </div>
            <div className="wpapm-field-row">
              <div className="wpapm-field wpapm-field--narrow">
                <label htmlFor="sg-session">Session duration (seconds)</label>
                <input id="sg-session" className="wpapm-input" type="number" defaultValue={86400} min={60} step={60} />
              </div>
              <div className="wpapm-field wpapm-field--narrow">
                <label htmlFor="sg-idle">Idle timeout (seconds)</label>
                <input id="sg-idle" className="wpapm-input" type="number" defaultValue={3600} min={60} step={60} />
              </div>
            </div>
            <p className="wpapm-field-hint" style={{ marginTop: 0 }}>
              Section copy under a title uses <code>.wpapm-section-lead</code> (not <code>.wpapm-field-hint</code>).
              Short numbers use <code>.wpapm-field--narrow</code> in <code>.wpapm-field-row</code>. Optional labels use{' '}
              <code>.wpapm-field__optional</code>.
            </p>
            <fieldset className="wpapm-field">
              <legend>Options</legend>
              <div className="wpapm-checkbox-stack">
                <label className="wpapm-checkbox">
                  <input type="checkbox" defaultChecked />
                  Set Default Policy to Deny for unmatched requests
                </label>
                <label className="wpapm-checkbox">
                  <input type="checkbox" />
                  Also allow passkeys
                </label>
              </div>
            </fieldset>
            <p className="wpapm-field-hint" style={{ marginTop: 0 }}>
              Stack checkboxes with <code>.wpapm-checkbox-stack</code> (never bare inline siblings). Use{' '}
              <code>.wpapm-checkbox-row</code> only when a horizontal group is intentional.
            </p>
            <div className="wpapm-actions wpapm-actions--form">
              <Button variant="danger" className="wpapm-actions__destructive" onClick={() => undefined}>
                Reset form
              </Button>
              <Button variant="secondary" onClick={() => undefined}>
                Back
              </Button>
              <Button onClick={() => undefined}>Review changes</Button>
            </div>
            <p className="wpapm-field-hint" style={{ marginTop: 8 }}>
              Form footers use <code>.wpapm-actions--form</code>: destructive Reset left; Cancel/Back left of primary;
              primary rightmost.
            </p>
          </div>
        </Section>

        <Section
          id="sg-help"
          title="Contextual help"
          lead="Instant hover/focus help. No native title attributes."
          path="components/feedback/HelpTooltip.tsx"
        >
          <p>
            Policy priority{' '}
            <HelpTooltip>
              <h4>Evaluation order</h4>
              <p>Policies are evaluated top-to-bottom. Drag to reorder. Default Policy stays last.</p>
            </HelpTooltip>
          </p>
        </Section>

        <Section id="sg-alerts" title="Alerts & toasts" lead="Shared feedback primitives." path="components/feedback/Alert.tsx">
          <div style={{ display: 'grid', gap: 12 }}>
            <Alert variant="success" title="Saved">
              Policy changes are live.
            </Alert>
            <Alert variant="warning" title="Observe mode">
              Requests are logged but not blocked.
            </Alert>
            <Alert variant="danger" title="Conflict" role="alert">
              Two policies claim the same path with different sign-in methods.
            </Alert>
            <section className="wpapm-overview-hero" aria-label="Security recommendations example">
              <div className="wpapm-overview-hero__header">
                <div>
                  <h2 className="wpapm-section-title">Security recommendations</h2>
                  <p className="wpapm-section-lead">1 item needs attention before access enforcement is reliable.</p>
                </div>
                <Button variant="secondary">Open diagnostics</Button>
              </div>
              <div className="wpapm-grid wpapm-alert-card-grid">
                <button type="button" className="wpapm-card wpapm-card--interactive wpapm-alert-card">
                  <div className="wpapm-alert-card__meta">
                    <span className="wpapm-badge wpapm-badge--danger">Critical</span>
                    <span className="wpapm-badge wpapm-badge--info">Auto-fix</span>
                  </div>
                  <h3 className="wpapm-alert-card__title">Invalid redirect</h3>
                  <p className="wpapm-alert-card__summary">
                    This policy’s post-auth redirect is unsafe or may loop.
                  </p>
                  <p className="wpapm-alert-card__meta-line">Policy #12</p>
                  <span className="wpapm-alert-card__cta">Review &amp; fix</span>
                </button>
              </div>
            </section>
            <article className="wpapm-alert-coach" aria-label="Alert coach example" style={{ maxWidth: '100%' }}>
              <div className="wpapm-alert-coach__stage">
                <PepperMascot pose="concerned" size="large" decorative />
                <div className="wpapm-alert-coach__intro">
                  <p className="wpapm-alert-coach__eyebrow">PePper found a problem</p>
                  <h1 className="wpapm-alert-coach__title">Invalid redirect</h1>
                  <p className="wpapm-alert-coach__lead">
                    This policy’s post-auth redirect is unsafe or may loop.
                  </p>
                </div>
              </div>
              <footer className="wpapm-alert-coach__footer">
                <div className="wpapm-actions wpapm-actions--spread">
                  <Button variant="secondary">Cancel</Button>
                  <Button>Fix</Button>
                </div>
              </footer>
            </article>
            <Button
              variant="secondary"
              onClick={() => toast.push({ title: 'Saved', message: 'Settings updated.', variant: 'success' })}
            >
              Trigger toast
            </Button>
          </div>
        </Section>

        <Section id="sg-status" title="Status badges & lights" lead="Never color alone — pair lights and badges with labels." path="css/components/badge.css · css/components/status-light.css">
          <div className="wpapm-actions">
            <span className="wpapm-badge">Active</span>
            <span className="wpapm-badge warn">Needs attention</span>
            <span className="wpapm-badge wpapm-badge--success">Protected</span>
            <span className="wpapm-badge wpapm-badge--danger">Denied</span>
            <span className="wpapm-badge wpapm-badge--neutral">Draft</span>
            <span className="wpapm-badge wpapm-badge--info">Pro</span>
          </div>
          <div className="wpapm-grid" style={{ marginTop: 16 }}>
            {(
              [
                ['ok', 'Healthy'],
                ['warn', 'Warning'],
                ['fail', 'Critical'],
                ['info', 'Info'],
              ] as const
            ).map(([tone, label]) => (
              <div key={tone} className={`wpapm-card wpapm-status-card wpapm-status-card--${tone}`}>
                <div className="wpapm-status-card__header">
                  <h3 className="wpapm-status-card__title">Check</h3>
                  <span
                    className={`wpapm-status-light wpapm-status-light--${tone}`}
                    role="img"
                    aria-label={label}
                  />
                </div>
                <p className="wpapm-status-card__state">{label}</p>
                <p className="wpapm-status-card__detail">Monitoring indicator for Diagnostics.</p>
              </div>
            ))}
          </div>
        </Section>

        <Section id="sg-cards" title="Cards & panels" lead="Surfaces with clear jobs." path="css/components/card.css">
          <div className="wpapm-grid">
            <div className="wpapm-card">
              <div className="label">Active policies</div>
              <div className="value">4</div>
            </div>
            <div className="wpapm-card wpapm-card--warning">
              <div className="label">Warnings</div>
              <div className="value" style={{ fontSize: 18 }}>
                Default Policy is observe-only
              </div>
            </div>
          </div>
        </Section>

        <Section id="sg-tables" title="Tables" lead="Operational data views with responsive cards." path="css/components/table.css">
          <div className="wpapm-panel">
            <table className="wpapm-table wpapm-table--responsive">
              <thead>
                <tr>
                  <th>Policy</th>
                  <th>Scope</th>
                  <th>State</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td data-label="Policy">Staff intranet</td>
                  <td data-label="Scope">/staff/*</td>
                  <td data-label="State">
                    <span className="wpapm-badge wpapm-badge--success">Enabled</span>
                  </td>
                </tr>
                <tr>
                  <td data-label="Policy">Default Policy</td>
                  <td data-label="Scope">Entire site</td>
                  <td data-label="State">
                    <span className="wpapm-badge">Default</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </Section>

        <Section id="sg-overlays" title="Overlays" lead="Drawer, dialog, command palette." path="components/overlays/">
          <div className="wpapm-actions">
            <Button variant="secondary" onClick={() => setDrawerOpen(true)}>
              Open drawer
            </Button>
            <Button variant="secondary" onClick={() => setDialogOpen(true)}>
              Open dialog
            </Button>
          </div>
          <Drawer open={drawerOpen} title="Audit event" onClose={() => setDrawerOpen(false)}>
            <p>Drawers keep list context while inspecting a row.</p>
          </Drawer>
          <Dialog
            open={dialogOpen}
            title="Revoke session?"
            onClose={() => setDialogOpen(false)}
            footer={
              <div className="wpapm-actions wpapm-actions--dialog wpapm-actions--spread">
                <Button variant="secondary" onClick={() => setDialogOpen(false)}>
                  Cancel
                </Button>
                <Button variant="danger" onClick={() => setDialogOpen(false)}>
                  Revoke
                </Button>
              </div>
            }
          >
            <p>The user will need to authenticate again. This cannot be undone.</p>
            <p className="wpapm-field-hint">PePper is not used in destructive dialogs.</p>
          </Dialog>
        </Section>

        <Section id="sg-empty" title="Empty & loading" lead="Empty states and loading placeholders." path="components/feedback/">
          <EmptyState
            pose="checklist"
            title="No policies yet"
            primaryAction={{ label: 'Create policy', onClick: () => undefined }}
          >
            Create your first policy to protect routes and content.
          </EmptyState>
          <div style={{ marginTop: 24 }}>
            <Skeleton variant="title" />
            <TableSkeleton rows={3} />
          </div>
        </Section>

        <Section
          id="sg-shell"
          title="Application shell"
          lead="Compact right rail, expandable labels, WP menu auto-folded on plugin screens."
          path="components/Shell.tsx"
        >
          <Alert variant="neutral">
            Plugin navigation is a compact right rail (56px) expanding to 220px, so it does not compete with the
            WordPress admin menu. WP admin menu is auto-folded on
            <code> page=wpapm</code>. Escape hatch: “WordPress admin” in the top bar. Command palette: ⌘/Ctrl+K.
          </Alert>
          <PageHeader
            eyebrow="Product pattern"
            title="Policies"
            description="Ordered evaluation with a fixed Default Policy."
            status={<span className="wpapm-badge">Example</span>}
            primaryAction={<Button>New policy</Button>}
            secondaryActions={<Button variant="secondary">Import</Button>}
            help="Policies are evaluated top to bottom."
          />
        </Section>

        <Section
          id="sg-pepper"
          title="PePper mascot"
          lead="Only approved sliced assets. Do not generate, redraw, or recolor artwork."
          path="resources/images/pepper/ · components/pepper/"
        >
          <Alert variant="warning" title="No image generation">
            Missing poses are documented and aliased — never fabricated.
          </Alert>
          <div className="sg-pepper-grid">
            {poses.map((pose) => (
              <div key={pose} className="wpapm-panel" style={{ textAlign: 'center' }}>
                <PepperMascot pose={pose} size="medium" alt={`PePper pose ${pose}`} />
                <code>{pose}</code>
                <div className="wpapm-field-hint">{PEPPER_POSE_FILES[pose]}</div>
                {PEPPER_ALIASED_POSES.includes(pose) ? (
                  <span className="wpapm-badge warn">Aliased</span>
                ) : null}
              </div>
            ))}
          </div>
          <ul className="wpapm-field-hint">
            <li>Use for Setup, important empty states, success, recommendations, long waits.</li>
            <li>Do not use in dense tables, audit rows, destructive dialogs, or every toast.</li>
            <li>Pages request semantic poses — never raw file paths.</li>
          </ul>
        </Section>

        <Section
          id="sg-a11y"
          title="Accessibility"
          lead="WCAG AA built into primitives."
          path="css/components/base.css"
        >
          <ul>
            <li>Visible <code>:focus-visible</code> ring via <code>--wpapm-focus-ring</code>.</li>
            <li>Skip links, <code>role=&quot;main&quot;</code>, drawer/dialog focus restore.</li>
            <li>
              <code>role=&quot;alert&quot;</code> only for immediate interruption.
            </li>
            <li>
              <code>prefers-reduced-motion</code> zeroes motion tokens.
            </li>
            <li>
              Headings use <code>color: var(--wpapm-text)</code> so dark theme stays readable against wp-admin defaults.
              Toggle Theme → Dark and check page titles, section titles, empty states, and dialog titles.
            </li>
          </ul>
        </Section>

        <Section
          id="sg-deprecations"
          title="Deprecations"
          lead="Deprecated class names and their replacements."
        >
          <table className="wpapm-table">
            <thead>
              <tr>
                <th>Old</th>
                <th>Replacement</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td>
                  <code>--wpapm-bg</code>
                </td>
                <td>
                  <code>--wpapm-canvas</code>
                </td>
                <td>
                  <span className="wpapm-badge warn">Alias</span>
                </td>
              </tr>
              <tr>
                <td>
                  <code>.wpapm-help</code> (dual meaning)
                </td>
                <td>
                  <code>.wpapm-help-trigger</code> / <code>.wpapm-field-hint</code>
                </td>
                <td>
                  <span className="wpapm-badge wpapm-badge--success">Migrating</span>
                </td>
              </tr>
              <tr>
                <td>Geometric SVG Pepper</td>
                <td>
                  <code>PepperMascot</code> + sliced PNGs
                </td>
                <td>
                  <span className="wpapm-badge wpapm-badge--success">Replaced</span>
                </td>
              </tr>
              <tr>
                <td>240px always-open sidebar</td>
                <td>Compact rail + expand</td>
                <td>
                  <span className="wpapm-badge wpapm-badge--success">Replaced</span>
                </td>
              </tr>
            </tbody>
          </table>
        </Section>
      </main>
      <style>{`
        .sg-app{display:grid;grid-template-columns:240px 1fr;min-height:100vh;background:var(--wpapm-canvas);color:var(--wpapm-text);font-family:var(--wpapm-font)}
        .sg-nav{position:sticky;top:0;height:100vh;overflow:auto;border-right:1px solid var(--wpapm-border);background:var(--wpapm-panel);padding:16px 0;display:flex;flex-direction:column;gap:8px}
        .sg-nav__brand{padding:8px 16px 16px}
        .sg-nav__brand small{display:block;color:var(--wpapm-text-tertiary);margin-top:4px}
        .sg-nav a{display:block;padding:8px 16px;color:var(--wpapm-text-secondary);text-decoration:none;font-size:13px}
        .sg-nav a:hover{background:var(--wpapm-canvas-subtle);color:var(--wpapm-text)}
        .sg-nav__footer{margin-top:auto;padding:16px;border-top:1px solid var(--wpapm-border)}
        .sg-nav__footer select{width:100%;margin-top:6px}
        .sg-main{padding:32px 40px 80px;max-width:920px}
        .sg-eyebrow{margin:0;font-size:12px;letter-spacing:.04em;text-transform:uppercase;color:var(--wpapm-text-tertiary)}
        .sg-header h1{margin:6px 0 8px;font-size:var(--wpapm-text-page-title);font-weight:var(--wpapm-weight-bold);letter-spacing:var(--wpapm-tracking-tight);color:var(--wpapm-text)}
        .sg-header p{margin:0;color:var(--wpapm-text-secondary);line-height:1.5}
        .sg-section{margin:48px 0 0;padding-top:28px;border-top:1px solid var(--wpapm-border);scroll-margin-top:24px}
        .sg-section h2{margin:0 0 8px;font-size:var(--wpapm-text-section);font-weight:var(--wpapm-weight-semibold);color:var(--wpapm-text)}
        .sg-lead{margin:0 0 12px;color:var(--wpapm-text-secondary)}
        .sg-path{display:inline-block;margin-bottom:16px;font-size:12px}
        .sg-typo-note{margin-top:16px}
        .sg-swatch-grid,.sg-pepper-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:12px}
        .sg-swatch{display:flex;gap:10px;align-items:center;padding:10px;border:1px solid var(--wpapm-border);border-radius:12px;background:var(--wpapm-panel)}
        .sg-swatch__chip{width:40px;height:40px;border-radius:8px;border:1px solid var(--wpapm-border);flex-shrink:0}
        .sg-swatch code{display:block;font-size:11px;color:var(--wpapm-text-tertiary)}
        @media(max-width:960px){.sg-app{grid-template-columns:1fr}.sg-nav{position:relative;height:auto}}
      `}</style>
    </div>
  );
}
