import type { ReactNode } from 'react';
import { Button } from '../ui/Button';
import { HelpTooltip } from '../feedback/HelpTooltip';
import { __ } from '../../lib/i18n';

type Crumb = { label: string; to?: string };

type Props = {
  eyebrow?: string;
  title: string;
  description?: ReactNode;
  breadcrumbs?: Crumb[];
  status?: ReactNode;
  primaryAction?: ReactNode;
  secondaryActions?: ReactNode;
  help?: ReactNode;
  children?: ReactNode;
};

export function PageHeader({
  eyebrow,
  title,
  description,
  breadcrumbs,
  status,
  primaryAction,
  secondaryActions,
  help,
  children,
}: Props) {
  return (
    <header className="wpapm-page-header">
      <div>
        {breadcrumbs && breadcrumbs.length > 0 ? (
          <nav className="wpapm-breadcrumbs" aria-label={__('Breadcrumb', 'ncdlabs-site-access-policies')}>
            {breadcrumbs.map((c, i) => (
              <span key={`${c.label}-${i}`}>
                {i > 0 ? ' / ' : null}
                {c.to ? <a href={c.to}>{c.label}</a> : c.label}
              </span>
            ))}
          </nav>
        ) : null}
        {eyebrow ? <p className="wpapm-page-header__eyebrow">{eyebrow}</p> : null}
        <div className="wpapm-page-header__title-row">
          <h1 className="wpapm-page-header__title">{title}</h1>
          {help ? <HelpTooltip>{help}</HelpTooltip> : null}
        </div>
        {description ? <p className="wpapm-page-header__description">{description}</p> : null}
        {status || children ? (
          <div className="wpapm-page-header__meta">
            {status}
            {children}
          </div>
        ) : null}
      </div>
      {(primaryAction || secondaryActions) && (
        <div className="wpapm-page-header__actions">
          {secondaryActions}
          {primaryAction}
        </div>
      )}
    </header>
  );
}

export function PageHeaderPrimaryLink({
  href,
  children,
}: {
  href: string;
  children: ReactNode;
}) {
  return (
    <a className="wpapm-btn" href={href}>
      {children}
    </a>
  );
}

export { Button };
