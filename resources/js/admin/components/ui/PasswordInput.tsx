import { useId, useState, type InputHTMLAttributes } from 'react';
import { Icons } from './icons';

type Props = Omit<InputHTMLAttributes<HTMLInputElement>, 'type'> & {
  /** Extra class on the outer wrapper (not the input). */
  wrapperClassName?: string;
};

export function PasswordInput({
  className = '',
  wrapperClassName = '',
  id,
  disabled,
  ...rest
}: Props) {
  const [visible, setVisible] = useState(false);
  const autoId = useId();
  const inputId = id ?? autoId;

  return (
    <div className={['wpapm-password-input', wrapperClassName].filter(Boolean).join(' ')}>
      <input
        {...rest}
        id={inputId}
        type={visible ? 'text' : 'password'}
        className={['wpapm-input', className].filter(Boolean).join(' ')}
        disabled={disabled}
      />
      <button
        type="button"
        className="wpapm-password-input__toggle"
        aria-label={visible ? 'Hide password' : 'Show password'}
        aria-pressed={visible}
        aria-controls={inputId}
        disabled={disabled}
        onClick={() => setVisible((current) => !current)}
      >
        {visible ? <Icons.eyeOff /> : <Icons.eye />}
      </button>
    </div>
  );
}
