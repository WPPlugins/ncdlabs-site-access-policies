/**
 * Public challenge page client (password / passkey / recovery).
 * Config from window.wpapmChallenge (wp_localize_script).
 */

import {
  credentialToJson,
  preparePublicKeyRequestOptions,
} from '../admin/lib/webauthn';

type ChallengeConfig = {
  policyId: number;
  returnUrl: string;
  passwordAction: string;
  passkeyOptionsAction: string;
  passkeyAction: string;
  recoveryAction: string;
  nonce: string;
  hidePasswordLabel: string;
  showPasswordLabel: string;
  authFailed: string;
  passkeysUnavailable: string;
  passkeyStartFailed: string;
  passkeyCancelled: string;
  passkeyFailed: string;
  recoveryFailed: string;
};

declare global {
  interface Window {
    wpapmChallenge?: Partial<ChallengeConfig>;
  }
}

function boot(): void {
  const cfg = window.wpapmChallenge || {};
  const policyId = cfg.policyId;
  const returnUrl = cfg.returnUrl || '/';
  const passwordAction = cfg.passwordAction || '';
  const passkeyOptionsAction = cfg.passkeyOptionsAction || '';
  const passkeyAction = cfg.passkeyAction || '';
  const recoveryAction = cfg.recoveryAction || '';
  const nonce = cfg.nonce || '';
  const authFailed = cfg.authFailed || 'Authentication failed';
  const passkeysUnavailable = cfg.passkeysUnavailable || 'Passkeys are not available in this browser.';
  const passkeyStartFailed = cfg.passkeyStartFailed || 'Unable to start passkey login';
  const passkeyCancelled = cfg.passkeyCancelled || 'Passkey ceremony cancelled';
  const passkeyFailed = cfg.passkeyFailed || 'Passkey authentication failed';
  const recoveryFailed = cfg.recoveryFailed || 'Recovery failed';
  const hidePasswordLabel = cfg.hidePasswordLabel || 'Hide password';
  const showPasswordLabel = cfg.showPasswordLabel || 'Show password';
  const err = document.getElementById('wpapm-err');
  const showErr = (m: string | undefined) => {
    if (!err) {
      return;
    }
    err.textContent = m || authFailed;
    (err as HTMLElement).style.display = 'block';
  };

  const finish = (data: { partial?: boolean } | null) => {
    if (data && data.partial) {
      location.reload();
      return;
    }
    location.href = returnUrl;
  };

  const form = document.getElementById('wpapm-pw');
  if (form) {
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (err) {
        (err as HTMLElement).style.display = 'none';
      }
      const password = (document.getElementById('pw') as HTMLInputElement | null)?.value ?? '';
      try {
        const res = await fetch(passwordAction, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
          body: JSON.stringify({ policy_id: policyId, password, return_url: returnUrl }),
        });
        const data = (await res.json().catch(() => ({}))) as { message?: string; partial?: boolean };
        if (res.ok) {
          finish(data);
          return;
        }
        showErr(data.message);
      } catch {
        showErr(authFailed);
      }
    });
  }

  const pwToggle = document.getElementById('wpapm-pw-toggle');
  const pwInput = document.getElementById('pw') as HTMLInputElement | null;
  if (pwToggle && pwInput) {
    pwToggle.addEventListener('click', () => {
      const show = pwInput.type === 'password';
      pwInput.type = show ? 'text' : 'password';
      pwToggle.setAttribute('aria-pressed', show ? 'true' : 'false');
      pwToggle.setAttribute('aria-label', show ? hidePasswordLabel : showPasswordLabel);
      const eye = pwToggle.querySelector('.wpapm-password-input__icon--show');
      const eyeOff = pwToggle.querySelector('.wpapm-password-input__icon--hide');
      if (eye instanceof HTMLElement) {
        eye.hidden = show;
      }
      if (eyeOff instanceof HTMLElement) {
        eyeOff.hidden = !show;
      }
    });
  }

  const pkBtn = document.getElementById('wpapm-passkey');
  if (pkBtn) {
    pkBtn.addEventListener('click', async () => {
      if (err) {
        (err as HTMLElement).style.display = 'none';
      }
      try {
        if (!window.PublicKeyCredential) {
          showErr(passkeysUnavailable);
          return;
        }
        const optRes = await fetch(passkeyOptionsAction, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
          body: JSON.stringify({ policy_id: policyId }),
        });
        const optData = (await optRes.json().catch(() => ({}))) as {
          message?: string;
          publicKey?: Record<string, unknown>;
          challenge_key?: string;
        };
        if (!optRes.ok) {
          showErr(optData.message || passkeyStartFailed);
          return;
        }
        const assertion = (await navigator.credentials.get({
          publicKey: preparePublicKeyRequestOptions(optData.publicKey || {}),
        })) as PublicKeyCredential | null;
        if (!assertion) {
          showErr(passkeyCancelled);
          return;
        }
        const credential = await credentialToJson(assertion);
        const res = await fetch(passkeyAction, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
          body: JSON.stringify({
            policy_id: policyId,
            challenge_key: optData.challenge_key,
            credential,
            return_url: returnUrl,
          }),
        });
        const data = (await res.json().catch(() => ({}))) as { message?: string; partial?: boolean };
        if (res.ok) {
          finish(data);
          return;
        }
        showErr(data.message);
      } catch (e) {
        const message = e instanceof Error ? e.message : passkeyFailed;
        showErr(message);
      }
    });
  }

  const rf = document.getElementById('wpapm-recovery');
  if (rf) {
    rf.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (err) {
        (err as HTMLElement).style.display = 'none';
      }
      const code = (document.getElementById('rc') as HTMLInputElement | null)?.value ?? '';
      try {
        const res = await fetch(recoveryAction, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
          body: JSON.stringify({ code, return_url: returnUrl }),
        });
        const data = (await res.json().catch(() => ({}))) as { message?: string };
        if (res.ok) {
          location.href = returnUrl;
          return;
        }
        showErr(data.message || recoveryFailed);
      } catch {
        showErr(recoveryFailed);
      }
    });
  }
}

boot();
