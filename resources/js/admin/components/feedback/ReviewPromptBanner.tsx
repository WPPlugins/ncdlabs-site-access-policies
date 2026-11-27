import { useCallback, useEffect, useState } from 'react';
import { __ } from '../../lib/i18n';
import { api } from '../../lib/api';
import { Alert } from './Alert';
import { Button } from '../ui/Button';

type ReviewPromptPayload = {
  show?: boolean;
  reviewUrl?: string;
};

export function ReviewPromptBanner() {
  const [visible, setVisible] = useState(false);
  const [reviewUrl, setReviewUrl] = useState('');
  const [busy, setBusy] = useState(false);
  const [actionError, setActionError] = useState('');

  useEffect(() => {
    if (!window.wpapmAdmin?.canManage) {
      return;
    }

    let cancelled = false;

    (async () => {
      try {
        const payload = await api<ReviewPromptPayload>('/review-prompt');
        if (cancelled) {
          return;
        }
        if (payload?.show && payload?.reviewUrl) {
          setReviewUrl(String(payload.reviewUrl));
          setVisible(true);
        }
      } catch {
        // Banner is optional; never block the admin UI.
      }
    })();

    return () => {
      cancelled = true;
    };
  }, []);

  const hide = useCallback(() => {
    setVisible(false);
  }, []);

  const postAction = useCallback(async (action: 'snooze' | 'dismiss') => {
    await api<ReviewPromptPayload>('/review-prompt', {
      method: 'POST',
      body: JSON.stringify({ action }),
    });
  }, []);

  const onMaybeLater = useCallback(async () => {
    if (busy) {
      return;
    }
    setBusy(true);
    setActionError('');
    try {
      await postAction('snooze');
      hide();
    } catch (e) {
      setActionError(e instanceof Error ? e.message : __('Could not save this choice.', 'ncdlabs-site-access-policies'));
    } finally {
      setBusy(false);
    }
  }, [busy, hide, postAction]);

  const onDontAskAgain = useCallback(async () => {
    if (busy) {
      return;
    }
    setBusy(true);
    setActionError('');
    try {
      await postAction('dismiss');
      hide();
    } catch (e) {
      setActionError(e instanceof Error ? e.message : __('Could not save this choice.', 'ncdlabs-site-access-policies'));
    } finally {
      setBusy(false);
    }
  }, [busy, hide, postAction]);

  const onLeaveReview = useCallback(async () => {
    if (busy) {
      return;
    }
    if (reviewUrl) {
      window.open(reviewUrl, '_blank', 'noopener,noreferrer');
    }
    setBusy(true);
    setActionError('');
    try {
      await postAction('dismiss');
      hide();
    } catch (e) {
      setActionError(e instanceof Error ? e.message : __('Could not save this choice.', 'ncdlabs-site-access-policies'));
    } finally {
      setBusy(false);
    }
  }, [busy, hide, postAction, reviewUrl]);

  if (!visible) {
    return null;
  }

  return (
    <div className="wpapm-review-prompt">
      <Alert
        variant="info"
        actions={
          <div className="wpapm-review-prompt__actions">
            <Button variant="primary" size="compact" disabled={busy} onClick={onLeaveReview}>
              {__('Leave a Review', 'ncdlabs-site-access-policies')}
            </Button>
            <Button variant="secondary" size="compact" disabled={busy} onClick={onMaybeLater}>
              {__('Maybe Later', 'ncdlabs-site-access-policies')}
            </Button>
            <Button variant="link" size="compact" disabled={busy} onClick={onDontAskAgain}>
              {__("Don't Ask Again", 'ncdlabs-site-access-policies')}
            </Button>
          </div>
        }
      >
        {actionError ? <p role="alert">{actionError}</p> : null}
        <p className="wpapm-review-prompt__copy">
          {__(
            'If ncdLabs Site Access Policies has been helpful, would you leave a quick review on WordPress.org? It helps other site owners find the plugin.',
            'ncdlabs-site-access-policies'
          )}
        </p>
      </Alert>
    </div>
  );
}
