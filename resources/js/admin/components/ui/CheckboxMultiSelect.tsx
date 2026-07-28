export type CheckboxOption = {
  value: string;
  title: string;
  meta?: string;
};

type Props = {
  id?: string;
  label: string;
  options: CheckboxOption[];
  value: string[];
  onChange: (values: string[]) => void;
  loading?: boolean;
  error?: string;
  emptyMessage?: string;
  loadingMessage?: string;
  hint?: string;
  /** Keep the legend for a11y but hide it visually (e.g. when a parent already labels the control). */
  labelHidden?: boolean;
};

export function CheckboxMultiSelect({
  id,
  label,
  options,
  value,
  onChange,
  loading = false,
  error = '',
  emptyMessage = 'No options available.',
  loadingMessage = 'Loading…',
  hint,
  labelHidden = false,
}: Props) {
  const toggle = (optionValue: string) => {
    onChange(value.includes(optionValue) ? value.filter((v) => v !== optionValue) : [...value, optionValue]);
  };

  return (
    <fieldset className={`wpapm-field${labelHidden ? ' wpapm-field--legend-sr' : ''}`} id={id}>
      <legend className={labelHidden ? 'wpapm-sr-only' : undefined}>{label}</legend>
      {loading ? <p className="wpapm-field-hint">{loadingMessage}</p> : null}
      {error ? <p className="wpapm-field-error">{error}</p> : null}
      {!loading && !error && options.length === 0 ? <p className="wpapm-field-hint">{emptyMessage}</p> : null}
      {options.length > 0 ? (
        <div className="wpapm-checkbox-stack wpapm-entity-multiselect" role="group" aria-label={label}>
          {options.map((option) => {
            const checkboxId = id ? `${id}-${option.value}` : undefined;
            return (
              <label key={option.value} className="wpapm-checkbox" htmlFor={checkboxId}>
                <input
                  id={checkboxId}
                  type="checkbox"
                  checked={value.includes(option.value)}
                  onChange={() => toggle(option.value)}
                />
                <span>
                  <span className="wpapm-entity-multiselect__name">{option.title}</span>
                  {option.meta ? <span className="wpapm-entity-multiselect__meta">{option.meta}</span> : null}
                </span>
              </label>
            );
          })}
        </div>
      ) : null}
      {hint ? <p className="wpapm-field-hint">{hint}</p> : null}
    </fieldset>
  );
}
