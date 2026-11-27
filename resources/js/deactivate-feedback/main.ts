import '../../css/deactivate-feedback.css';

type ReasonOption = { id: string; label: string };

type LocalizedConfig = {
  restUrl: string;
  nonce: string;
  pluginBasename: string;
  reasons: ReasonOption[];
  i18n: {
    title: string;
    lead: string;
    reasonLegend: string;
    optional: string;
    detailsLabel: string;
    detailsPlaceholder: string;
    diagnosticsLabel: string;
    diagnosticsHint: string;
    skip: string;
    submit: string;
    close: string;
    sending: string;
  };
};

declare global {
  interface Window {
    wpapmDeactivateFeedback?: LocalizedConfig;
  }
}

function qs(root: ParentNode, selector: string): HTMLElement | null {
  return root.querySelector(selector);
}

function createModal(config: LocalizedConfig): { root: HTMLElement; open: (deactivateUrl: string) => void; close: () => void } {
  const root = document.createElement('div');
  root.id = 'wpapm-deactivate-feedback-root';
  root.hidden = true;

  const reasonRadios = config.reasons
    .map(
      (reason) => `
      <label class="wpapm-radio">
        <input type="radio" name="wpapm-deact-reason" value="${escapeAttr(reason.id)}" />
        <span>${escapeHtml(reason.label)}</span>
      </label>`
    )
    .join('');

  root.innerHTML = `
    <div class="wpapm-backdrop" data-wpapm-deact-dismiss aria-hidden="true"></div>
    <div class="wpapm-dialog wpapm-dialog--md" role="dialog" aria-modal="true" aria-labelledby="wpapm-deact-title" tabindex="-1">
      <div class="wpapm-dialog__header">
        <h2 id="wpapm-deact-title" class="wpapm-dialog__title">${escapeHtml(config.i18n.title)}</h2>
        <button type="button" class="wpapm-icon-btn" data-wpapm-deact-dismiss aria-label="${escapeAttr(config.i18n.close)}">×</button>
      </div>
      <div class="wpapm-dialog__body">
        <p class="wpapm-section-lead">${escapeHtml(config.i18n.lead)}</p>
        <fieldset class="wpapm-field">
          <legend>
            ${escapeHtml(config.i18n.reasonLegend)}
            <span class="wpapm-field__optional">(${escapeHtml(config.i18n.optional)})</span>
          </legend>
          <div class="wpapm-radio-stack">
            ${reasonRadios}
          </div>
        </fieldset>
        <div class="wpapm-field">
          <label for="wpapm-deact-details">
            ${escapeHtml(config.i18n.detailsLabel)}
            <span class="wpapm-field__optional">(${escapeHtml(config.i18n.optional)})</span>
          </label>
          <textarea id="wpapm-deact-details" rows="3" maxlength="2000" placeholder="${escapeAttr(config.i18n.detailsPlaceholder)}"></textarea>
        </div>
        <div class="wpapm-field">
          <label class="wpapm-checkbox">
            <input type="checkbox" id="wpapm-deact-diagnostics" />
            <span>${escapeHtml(config.i18n.diagnosticsLabel)}</span>
          </label>
          <p class="wpapm-field-hint">${escapeHtml(config.i18n.diagnosticsHint)}</p>
        </div>
      </div>
      <div class="wpapm-dialog__footer">
        <div class="wpapm-actions wpapm-actions--dialog wpapm-actions--spread">
          <button type="button" class="wpapm-btn wpapm-btn--secondary" data-wpapm-deact-skip>${escapeHtml(config.i18n.skip)}</button>
          <button type="button" class="wpapm-btn" data-wpapm-deact-submit aria-live="polite" aria-busy="false">${escapeHtml(config.i18n.submit)}</button>
        </div>
      </div>
    </div>
  `;

  document.body.appendChild(root);

  let deactivateUrl = '';
  let busy = false;
  let previousFocus: HTMLElement | null = null;
  const dialog = qs(root, '.wpapm-dialog');
  const submitBtn = qs(root, '[data-wpapm-deact-submit]') as HTMLButtonElement | null;
  const skipBtn = qs(root, '[data-wpapm-deact-skip]') as HTMLButtonElement | null;

  const setBusy = (next: boolean) => {
    busy = next;
    if (submitBtn) {
      submitBtn.disabled = next;
      submitBtn.setAttribute('aria-busy', next ? 'true' : 'false');
      submitBtn.textContent = next ? config.i18n.sending : config.i18n.submit;
    }
    if (skipBtn) {
      skipBtn.disabled = next;
    }
  };

  const close = () => {
    if (busy) {
      return;
    }
    root.hidden = true;
    deactivateUrl = '';
    document.removeEventListener('keydown', onKey);
    document.removeEventListener('focusin', onFocusIn);
    previousFocus?.focus();
  };

  const proceed = () => {
    const url = deactivateUrl;
    close();
    if (url) {
      window.location.href = url;
    }
  };

  const onKey = (event: KeyboardEvent) => {
    if (event.key === 'Escape') {
      event.preventDefault();
      close();
      return;
    }
    if (event.key === 'Tab') {
      const focusable = Array.from(root.querySelectorAll<HTMLElement>(
        'a[href],button:not([disabled]),input:not([disabled]),textarea:not([disabled]),select:not([disabled]),[tabindex]:not([tabindex="-1"])'
      ));
      const first = focusable[0];
      const last = focusable[focusable.length - 1];
      if (!first || !last) {
        event.preventDefault();
        dialog?.focus();
      } else if (event.shiftKey && (document.activeElement === first || document.activeElement === dialog)) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    }
  };

  const onFocusIn = (event: FocusEvent) => {
    if (root.hidden || root.contains(event.target as Node)) return;
    const firstFocusable = root.querySelector<HTMLElement>(
      'a[href],button:not([disabled]),input:not([disabled]),textarea:not([disabled]),select:not([disabled]),[tabindex]:not([tabindex="-1"])'
    );
    (firstFocusable || dialog)?.focus();
  };

  const open = (url: string) => {
    previousFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    deactivateUrl = url;
    const details = qs(root, '#wpapm-deact-details') as HTMLTextAreaElement | null;
    const diagnostics = qs(root, '#wpapm-deact-diagnostics') as HTMLInputElement | null;
    root.querySelectorAll<HTMLInputElement>('input[name="wpapm-deact-reason"]').forEach((el) => {
      el.checked = false;
    });
    if (details) {
      details.value = '';
    }
    if (diagnostics) {
      diagnostics.checked = false;
    }
    root.hidden = false;
    document.addEventListener('keydown', onKey);
    document.addEventListener('focusin', onFocusIn);
    const firstFocusable = root.querySelector<HTMLElement>(
      'a[href],button:not([disabled]),input:not([disabled]),textarea:not([disabled]),select:not([disabled]),[tabindex]:not([tabindex="-1"])'
    );
    (firstFocusable || dialog)?.focus();
  };

  root.querySelectorAll('[data-wpapm-deact-dismiss]').forEach((el) => {
    el.addEventListener('click', () => close());
  });

  skipBtn?.addEventListener('click', () => proceed());

  submitBtn?.addEventListener('click', async () => {
    if (busy || !deactivateUrl) {
      return;
    }

    const reasonEl = root.querySelector<HTMLInputElement>('input[name="wpapm-deact-reason"]:checked');
    const detailsEl = qs(root, '#wpapm-deact-details') as HTMLTextAreaElement | null;
    const diagnosticsEl = qs(root, '#wpapm-deact-diagnostics') as HTMLInputElement | null;
    const reason = reasonEl?.value ?? '';
    const details = detailsEl?.value.trim() ?? '';
    const includeDiagnostics = Boolean(diagnosticsEl?.checked);

    if (reason === '' && details === '' && !includeDiagnostics) {
      proceed();
      return;
    }

    setBusy(true);
    try {
      await fetch(config.restUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'X-WP-Nonce': config.nonce,
        },
        body: JSON.stringify({
          reason,
          details,
          include_diagnostics: includeDiagnostics,
        }),
      });
    } catch {
      // Still deactivate — feedback must never block leaving.
    } finally {
      setBusy(false);
      proceed();
    }
  });

  return { root, open, close };
}

function escapeHtml(value: string): string {
  return value
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#39;');
}

function escapeAttr(value: string): string {
  return escapeHtml(value);
}

function init(): void {
  const config = window.wpapmDeactivateFeedback;
  if (!config?.pluginBasename || !config.restUrl) {
    return;
  }

  const modal = createModal(config);
  const selector = `tr[data-plugin="${CSS.escape(config.pluginBasename)}"] span.deactivate a`;

  document.addEventListener(
    'click',
    (event) => {
      const target = event.target;
      if (!(target instanceof Element)) {
        return;
      }
      const link = target.closest(selector);
      if (!(link instanceof HTMLAnchorElement)) {
        return;
      }
      event.preventDefault();
      event.stopPropagation();
      modal.open(link.href);
    },
    true
  );
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init);
} else {
  init();
}
