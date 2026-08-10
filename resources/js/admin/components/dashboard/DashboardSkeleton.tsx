import { PageHeader } from '../layout/PageHeader';
import { Skeleton } from '../feedback/Skeleton';
import { __ } from '../../lib/i18n';

export function DashboardSkeleton() {
  return (
    <>
      <PageHeader
        title={__('Security Dashboard', 'ncdlabs-site-access-policies')}
        description={__('Protection status, recommendations, and what to do next.', 'ncdlabs-site-access-policies')}
      />
      <div className="wpapm-dashboard" aria-busy="true" aria-label={__('Loading dashboard', 'ncdlabs-site-access-policies')}>
        <div className="wpapm-dashboard__top">
          <Skeleton variant="card" />
          <Skeleton variant="card" />
        </div>
        <Skeleton variant="card" />
        <div className="wpapm-dash-skeleton-grid">
          <Skeleton variant="card" />
          <Skeleton variant="card" />
          <Skeleton variant="card" />
          <Skeleton variant="card" />
        </div>
        <Skeleton variant="row" />
        <Skeleton variant="row" />
        <Skeleton variant="row" />
      </div>
    </>
  );
}
