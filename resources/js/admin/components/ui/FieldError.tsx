type Props = {
  id?: string;
  children?: string | null;
};

export function FieldError({ id, children }: Props) {
  if (!children) {
    return null;
  }
  return (
    <p id={id} className="wpapm-field-error" role="alert">
      {children}
    </p>
  );
}
