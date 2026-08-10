import { useEffect, useMemo, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { __ } from '../../lib/i18n';

export type CommandItem = {
  id: string;
  label: string;
  group: string;
  to?: string;
  action?: () => void;
};

type Props = {
  open: boolean;
  onClose: () => void;
  commands: CommandItem[];
};

export function CommandPalette({ open, onClose, commands }: Props) {
  const [query, setQuery] = useState('');
  const [active, setActive] = useState(0);
  const [wasOpen, setWasOpen] = useState(open);
  const navigate = useNavigate();

  if (open !== wasOpen) {
    setWasOpen(open);
    if (open) {
      setQuery('');
      setActive(0);
    }
  }

  const filtered = useMemo(() => {
    const q = query.trim().toLowerCase();
    if (!q) {
      return commands;
    }
    return commands.filter((c) => c.label.toLowerCase().includes(q) || c.group.toLowerCase().includes(q));
  }, [commands, query]);

  const run = (item: CommandItem) => {
    onClose();
    if (item.to) {
      navigate(item.to);
    }
    item.action?.();
  };

  useEffect(() => {
    if (!open) {
      return;
    }
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        onClose();
      }
      if (event.key === 'ArrowDown') {
        event.preventDefault();
        setActive((i) => Math.min(i + 1, Math.max(filtered.length - 1, 0)));
      }
      if (event.key === 'ArrowUp') {
        event.preventDefault();
        setActive((i) => Math.max(i - 1, 0));
      }
      if (event.key === 'Enter') {
        const item = filtered[active];
        if (item) {
          run(item);
        }
      }
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
    // run closes the palette; including it would rebind on every render.
    // eslint-disable-next-line react-hooks/exhaustive-deps -- stable navigate/onClose + filtered/active
  }, [open, filtered, active, onClose, navigate]);

  if (!open) {
    return null;
  }

  const groups = [...new Set(filtered.map((c) => c.group))];

  return (
    <>
      <div className="wpapm-backdrop" onClick={onClose} aria-hidden="true" />
      <div className="wpapm-command-palette" role="dialog" aria-modal="true" aria-label={__('Command palette', 'ncdlabs-site-access-policies')}>
        <input
          className="wpapm-command-palette__input"
          autoFocus
          placeholder={__('Search commands…', 'ncdlabs-site-access-policies')}
          value={query}
          onChange={(e) => {
            setQuery(e.target.value);
            setActive(0);
          }}
        />
        <div className="wpapm-command-palette__list" role="listbox">
          {filtered.length === 0 ? (
            <p className="wpapm-field-hint" style={{ padding: 12 }}>
              {__('No matching commands.', 'ncdlabs-site-access-policies')}
            </p>
          ) : (
            groups.map((group) => (
              <div key={group}>
                <div className="wpapm-command-palette__group">{group}</div>
                {filtered
                  .filter((c) => c.group === group)
                  .map((item) => {
                    const index = filtered.indexOf(item);
                    return (
                      <button
                        key={item.id}
                        type="button"
                        role="option"
                        aria-selected={index === active}
                        className="wpapm-command-palette__item"
                        onMouseEnter={() => setActive(index)}
                        onClick={() => run(item)}
                      >
                        <span>{item.label}</span>
                      </button>
                    );
                  })}
              </div>
            ))
          )}
        </div>
      </div>
    </>
  );
}
