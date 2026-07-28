import type { ReactNode, SVGProps } from 'react';

type IconProps = SVGProps<SVGSVGElement> & { title?: string };

function base(props: IconProps, path: ReactNode) {
  const { title, ...rest } = props;
  return (
    <svg
      width="18"
      height="18"
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.75"
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden={title ? undefined : true}
      role={title ? 'img' : undefined}
      {...rest}
    >
      {title ? <title>{title}</title> : null}
      {path}
    </svg>
  );
}

export const Icons = {
  overview: (p: IconProps) =>
    base(p, <><rect x="3" y="3" width="7" height="7" rx="1" /><rect x="14" y="3" width="7" height="7" rx="1" /><rect x="3" y="14" width="7" height="7" rx="1" /><rect x="14" y="14" width="7" height="7" rx="1" /></>),
  policies: (p: IconProps) =>
    base(p, <><path d="M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7l8-4z" /><path d="M9 12l2 2 4-4" /></>),
  groups: (p: IconProps) =>
    base(p, <><circle cx="9" cy="8" r="3" /><circle cx="16" cy="9" r="2.5" /><path d="M3 19c0-3 2.5-5 6-5s6 2 6 5" /><path d="M16 14c2.5.2 5 1.8 5 5" /></>),
  users: (p: IconProps) =>
    base(p, <><circle cx="12" cy="8" r="3.5" /><path d="M5 19c0-3.5 3-6 7-6s7 2.5 7 6" /></>),
  lock: (p: IconProps) =>
    base(p, <><rect x="5" y="11" width="14" height="10" rx="2" /><path d="M8 11V8a4 4 0 018 0v3" /></>),
  key: (p: IconProps) =>
    base(p, <><circle cx="8" cy="14" r="3" /><path d="M10.5 12.5L19 4m0 0h-4m4 0v4" /></>),
  mail: (p: IconProps) =>
    base(p, <><rect x="3" y="5" width="18" height="14" rx="2" /><path d="M3 7l9 7 9-7" /></>),
  sessions: (p: IconProps) =>
    base(p, <><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" /></>),
  audit: (p: IconProps) =>
    base(p, <><path d="M8 6h11M8 12h11M8 18h11" /><path d="M4 6h.01M4 12h.01M4 18h.01" /></>),
  diagnostics: (p: IconProps) =>
    base(p, <><path d="M12 3v3M12 18v3M3 12h3M18 12h3" /><circle cx="12" cy="12" r="4" /></>),
  simulator: (p: IconProps) =>
    base(p, <><path d="M9 3h6v4l3 5v7a2 2 0 01-2 2H8a2 2 0 01-2-2v-7l3-5V3z" /><path d="M9 3h6M10 14h4" /></>),
  appearance: (p: IconProps) =>
    base(p, <><circle cx="12" cy="12" r="4" /><path d="M12 2v2M12 20v2M2 12h2M20 12h2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" /></>),
  bell: (p: IconProps) =>
    base(p, <><path d="M6 9a6 6 0 0112 0c0 7 2 7 2 9H4c0-2 2-2 2-9" /><path d="M10 20a2 2 0 004 0" /></>),
  export: (p: IconProps) =>
    base(p, <><path d="M12 3v12" /><path d="M8 11l4 4 4-4" /><path d="M4 19h16" /></>),
  settings: (p: IconProps) =>
    base(p, <><circle cx="12" cy="12" r="3" /><path d="M12 2v2M12 20v2M2 12h2M20 12h2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" /></>),
  search: (p: IconProps) =>
    base(p, <><circle cx="11" cy="11" r="6" /><path d="M20 20l-3.5-3.5" /></>),
  filter: (p: IconProps) =>
    base(p, <path d="M4 5h16l-6.5 7.5V19l-3 1.5v-8L4 5z" />),
  columns: (p: IconProps) =>
    base(
      p,
      <>
        <rect x="3" y="4" width="18" height="16" rx="2" />
        <path d="M9 4v16M15 4v16" />
      </>
    ),
  chevronUp: (p: IconProps) => base(p, <path d="M6 14l6-6 6 6" />),
  chevronDown: (p: IconProps) => base(p, <path d="M6 10l6 6 6-6" />),
  menu: (p: IconProps) =>
    base(p, <><path d="M4 7h16M4 12h16M4 17h16" /></>),
  panel: (p: IconProps) =>
    base(p, <><rect x="3" y="4" width="18" height="16" rx="2" /><path d="M9 4v16" /></>),
  enterprise: (p: IconProps) =>
    base(p, <><path d="M4 20h16M6 20V8l6-4 6 4v12" /><path d="M10 20v-5h4v5" /></>),
  multisite: (p: IconProps) =>
    base(p, <><circle cx="8" cy="10" r="3" /><circle cx="16" cy="10" r="3" /><path d="M4 19c0-2.5 1.8-4 4-4s4 1.5 4 4M12 19c0-2.5 1.8-4 4-4s4 1.5 4 4" /></>),
  close: (p: IconProps) =>
    base(p, <><path d="M6 6l12 12M18 6L6 18" /></>),
  edit: (p: IconProps) =>
    base(
      p,
      <>
        <path d="M12 20h9" />
        <path d="M16.5 3.5a2.1 2.1 0 013 3L7 19l-4 1 1-4 12.5-12.5z" />
      </>
    ),
  trash: (p: IconProps) =>
    base(
      p,
      <>
        <path d="M4 7h16" />
        <path d="M9 7V5a1 1 0 011-1h4a1 1 0 011 1v2" />
        <path d="M6.5 7l1 12a2 2 0 002 2h5a2 2 0 002-2l1-12" />
        <path d="M10 11v6M14 11v6" />
      </>
    ),
  check: (p: IconProps) => base(p, <path d="M5 12l5 5L20 7" />),
  sun: (p: IconProps) =>
    base(p, <><circle cx="12" cy="12" r="4" /><path d="M12 2v2M12 20v2M2 12h2M20 12h2" /></>),
  moon: (p: IconProps) =>
    base(p, <><path d="M20 14.5A7.5 7.5 0 019.5 4 7.5 7.5 0 0012 19.5 7.5 7.5 0 0020 14.5z" /></>),
  eye: (p: IconProps) =>
    base(
      p,
      <>
        <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z" />
        <circle cx="12" cy="12" r="3" />
      </>
    ),
  eyeOff: (p: IconProps) =>
    base(
      p,
      <>
        <path d="M3 3l18 18" />
        <path d="M10.7 10.7A3 3 0 0012 15a3 3 0 002.3-1.3" />
        <path d="M9.9 5.1A11 11 0 0112 5c6.5 0 10 7 10 7a18 18 0 01-4.2 4.8" />
        <path d="M6.1 6.1C3.8 7.8 2 12 2 12s3.5 7 10 7c1.4 0 2.7-.3 3.9-.7" />
      </>
    ),
};
