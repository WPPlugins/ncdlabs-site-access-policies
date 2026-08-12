import type { PepperMessageKey } from '../../lib/pepper/messages';
import type { PepperPose } from '../pepper/poses';

export type StatusTone = 'ok' | 'warn' | 'fail' | 'info';

export type DashboardRecommendation = {
  id: string;
  code: string;
  kind?: string;
  title: string;
  summary: string;
  message?: string;
  why?: string;
  severity: string;
  policy_id?: number | null;
  autofix_available?: boolean;
  docs_url?: string | null;
  href?: string;
};

export type DashboardAction = {
  id?: string;
  label: string;
  href: string;
};

export type HealthCard = {
  id: string;
  title: string;
  tone: StatusTone;
  status: string;
  detail: string;
  action: DashboardAction;
};

export type ChecklistItem = {
  id: string;
  label: string;
  status: 'ok' | 'missing' | string;
  tone: StatusTone;
  detail: string;
  action?: DashboardAction;
};

export type ActivityItem = {
  id: number;
  event_type: string;
  label: string;
  created_at: string;
  result?: string | null;
  user_login?: string | null;
  user_id?: number | null;
};

export type DashboardData = {
  active_policies: number;
  total_policies: number;
  active_sessions: number;
  recent_audit: Array<{
    id: number;
    event_type: string;
    created_at: string;
    result?: string;
    user_id?: number | null;
    user_login?: string | null;
  }>;
  license: { edition: string; upgrade_url?: string };
  onboarding: boolean;
  welcome_seen?: boolean;
  critical_alerts?: DashboardRecommendation[];
  maturity: string;
  protection_status: { label: string; tone: StatusTone; code: string };
  posture: { label: string; score: number; checks_passed: number; checks_total: number };
  primary_action: DashboardAction;
  primary_recommendation: string;
  hero_pepper: { pose: PepperPose | string; message_key: PepperMessageKey | string };
  health_cards: HealthCard[];
  recommendations: DashboardRecommendation[];
  checklist: ChecklistItem[];
  activity: ActivityItem[];
  tip: { message_key: PepperMessageKey | string; action?: DashboardAction | null };
  upgrade: {
    title: string;
    body: string;
    href: string;
    message_key: string;
  } | null;
  widget_ids: string[];
  widget_prefs_key: string;
};

/** Reserved for future widget reorder/hide UI. */
export const DASHBOARD_WIDGET_PREFS_KEY = 'wpapm-dashboard-widgets';

export const DASHBOARD_WIDGET_ORDER = [
  'status_hero',
  'health_cards',
  'recommendations',
  'checklist',
  'activity',
  'security_tip',
] as const;

export type DashboardWidgetId = (typeof DASHBOARD_WIDGET_ORDER)[number];
