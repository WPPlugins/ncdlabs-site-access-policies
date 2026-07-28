/**
 * Browser WebAuthn helpers: convert server JSON (base64url) to ArrayBuffers and back.
 */

import { b64urlToBuffer, bufferToB64url } from '../../shared/webauthn-codec';

export function preparePublicKeyCreationOptions(
  options: Record<string, unknown>,
): PublicKeyCredentialCreationOptions {
  const user = options.user as Record<string, unknown>;
  const pub: PublicKeyCredentialCreationOptions = {
    ...(options as unknown as PublicKeyCredentialCreationOptions),
    challenge: b64urlToBuffer(String(options.challenge)),
    user: {
      name: String(user.name ?? ''),
      displayName: String(user.displayName ?? user.name ?? ''),
      id: b64urlToBuffer(String(user.id)),
    },
  };

  if (Array.isArray(options.excludeCredentials)) {
    pub.excludeCredentials = (options.excludeCredentials as Array<Record<string, unknown>>).map((c) => ({
      type: 'public-key' as const,
      id: b64urlToBuffer(String(c.id)),
      transports: c.transports as AuthenticatorTransport[] | undefined,
    }));
  }

  return pub;
}

export function preparePublicKeyRequestOptions(
  options: Record<string, unknown>,
): PublicKeyCredentialRequestOptions {
  const pub: PublicKeyCredentialRequestOptions = {
    ...(options as unknown as PublicKeyCredentialRequestOptions),
    challenge: b64urlToBuffer(String(options.challenge)),
  };

  if (Array.isArray(options.allowCredentials)) {
    pub.allowCredentials = (options.allowCredentials as Array<Record<string, unknown>>).map((c) => ({
      type: 'public-key' as const,
      id: b64urlToBuffer(String(c.id)),
      transports: c.transports as AuthenticatorTransport[] | undefined,
    }));
  }

  return pub;
}

export async function credentialToJson(credential: PublicKeyCredential): Promise<Record<string, unknown>> {
  const response = credential.response;
  const out: Record<string, unknown> = {
    id: credential.id,
    rawId: bufferToB64url(credential.rawId),
    type: credential.type,
    response: {
      clientDataJSON: bufferToB64url(response.clientDataJSON),
    },
  };

  const res = out.response as Record<string, unknown>;

  if ('attestationObject' in response) {
    const attestation = response as AuthenticatorAttestationResponse;
    res.attestationObject = bufferToB64url(attestation.attestationObject);
    if (typeof attestation.getTransports === 'function') {
      res.transports = attestation.getTransports();
    }
  }

  if ('authenticatorData' in response) {
    const assertion = response as AuthenticatorAssertionResponse;
    res.authenticatorData = bufferToB64url(assertion.authenticatorData);
    res.signature = bufferToB64url(assertion.signature);
    res.userHandle = assertion.userHandle ? bufferToB64url(assertion.userHandle) : null;
  }

  return out;
}
