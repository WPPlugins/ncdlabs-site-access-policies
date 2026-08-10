import type { ReactNode } from 'react';
import { Button } from '../ui/Button';
import { Dialog } from './Dialog';
import { __ } from '../../lib/i18n';

type Props = {
  open: boolean;
  title: string;
  children: ReactNode;
  confirmLabel?: string;
  busy?: boolean;
  onConfirm: () => void;
  onClose: () => void;
};

/** Destructive confirm: Cancel left, confirm/danger right. */
export function ConfirmDialog({
  open,
  title,
  children,
  confirmLabel = __('Confirm', 'ncdlabs-site-access-policies'),
  busy = false,
  onConfirm,
  onClose,
}: Props) {
  return (
    <Dialog
      open={open}
      title={title}
      onClose={onClose}
      size="sm"
      footer={
        <div className="wpapm-actions wpapm-actions--dialog wpapm-actions--spread">
          <Button variant="secondary" onClick={onClose} disabled={busy}>
            {__('Cancel', 'ncdlabs-site-access-policies')}
          </Button>
          <Button variant="danger" loading={busy} onClick={onConfirm}>
            {confirmLabel}
          </Button>
        </div>
      }
    >
      {children}
    </Dialog>
  );
}
