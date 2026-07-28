import { Alert } from '../../components/feedback/Alert';

export type Notice = {
  message: string;
  variant: 'info' | 'success' | 'danger';
};

export function NoticeAlert({
  notice,
  onDismiss,
}: {
  notice: Notice | null;
  onDismiss: () => void;
}) {
  return notice ? (
    <Alert
      variant={notice.variant}
      role={notice.variant === 'danger' ? 'alert' : 'status'}
      onDismiss={onDismiss}
    >
      {notice.message}
    </Alert>
  ) : null;
}
