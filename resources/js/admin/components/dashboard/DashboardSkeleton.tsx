import { PageHeader } from '../layout/PageHeader';
import { Skeleton } from '../feedback/Skeleton';

export function DashboardSkeleton() {
  return (
    <>
      <PageHeader
        title="Security Dashboard"
        description="Protection status, recommendations, and what to do next."
      />
      <div className="wpapm-dashboard" aria-busy="true" aria-label="Loading dashboard">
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
