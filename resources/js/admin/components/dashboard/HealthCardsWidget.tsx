import { Button } from '../ui/Button';
import type { HealthCard, StatusTone } from './types';

const TONE_LABEL: Record<StatusTone, string> = {
  ok: 'Healthy',
  warn: 'Needs attention',
  fail: 'Critical',
  info: 'Info',
};

function StatusLight({ tone }: { tone: StatusTone }) {
  return (
    <span
      className={`wpapm-status-light wpapm-status-light--${tone}`}
      role="img"
      aria-label={TONE_LABEL[tone]}
    />
  );
}

type Props = {
  cards: HealthCard[];
  onAction: (href: string) => void;
};

export function HealthCardsWidget({ cards, onAction }: Props) {
  return (
    <section aria-label="Health summaries" data-widget-id="health_cards">
      <h2 className="wpapm-section-title">Health</h2>
      <p className="wpapm-section-lead">Protection, identity, sessions, and site readiness at a glance.</p>
      <div className="wpapm-dash-health-grid">
        {cards.map((card) => (
          <article
            key={card.id}
            className={`wpapm-card wpapm-status-card wpapm-status-card--${card.tone}`}
          >
            <div className="wpapm-status-card__header">
              <h3 className="wpapm-status-card__title">{card.title}</h3>
              <StatusLight tone={card.tone} />
            </div>
            <p className="wpapm-status-card__state">{card.status}</p>
            <p className="wpapm-status-card__detail">{card.detail}</p>
            <div className="wpapm-status-card__action">
              <Button variant="tertiary" onClick={() => onAction(card.action.href)}>
                {card.action.label}
              </Button>
            </div>
          </article>
        ))}
      </div>
    </section>
  );
}
