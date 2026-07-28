export type PepperPose =
  | 'welcome'
  | 'wizard'
  | 'success'
  | 'celebrating'
  | 'protected'
  | 'inspect'
  | 'searching'
  | 'checklist'
  | 'working'
  | 'waiting'
  | 'explain'
  | 'thinking'
  | 'pointing'
  | 'concerned'
  | 'warning'
  | 'defending'
  | 'standingBy'
  | 'onTheWay';

/** Maps semantic poses to approved sliced asset filenames (no generation). */
export const PEPPER_POSE_FILES: Record<PepperPose, string> = {
  welcome: 'pose-01-wave.png',
  wizard: 'pose-13-wizard.png',
  success: 'pose-02-thumbs-up.png',
  celebrating: 'pose-02-thumbs-up.png',
  protected: 'pose-03-confident.png',
  inspect: 'pose-04-inspect.png',
  searching: 'pose-04-inspect.png',
  checklist: 'pose-05-checklist.png',
  working: 'pose-06-working.png',
  waiting: 'pose-06-working.png',
  explain: 'pose-07-idea.png',
  thinking: 'pose-07-idea.png',
  pointing: 'pose-08-pointing.png',
  concerned: 'pose-09-problem.png',
  warning: 'pose-09-problem.png',
  defending: 'pose-10-fighting.png',
  standingBy: 'pose-11-standing-by.png',
  onTheWay: 'pose-12-on-the-way.png',
};

/** Prompt poses without a dedicated unique slice (aliased above). */
export const PEPPER_ALIASED_POSES: PepperPose[] = [
  'celebrating',
  'searching',
  'waiting',
  'thinking',
  'warning',
];

export type PepperSize = 'small' | 'medium' | 'large' | 'hero';

export const PEPPER_SIZE_PX: Record<PepperSize, number> = {
  small: 48,
  medium: 72,
  large: 112,
  hero: 160,
};

export function pepperAssetUrl(filename: string, base?: string): string {
  const root =
    base ??
    (typeof window !== 'undefined' ? window.wpapmAdmin?.assets?.pepperBase : undefined) ??
    '';
  return `${root.replace(/\/?$/, '/')}${filename}`;
}
