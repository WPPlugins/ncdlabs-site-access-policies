declare global {
  interface Window {
    wpapmAdmin: {
      root: string;
      nonce: string;
      adminUrl: string;
      pluginUrl: string;
      version: string;
      wiki: string;
      upgradeUrl?: string;
      features?: string[];
      canManage?: boolean;
      assets?: { pepperBase: string };
      pepper?: {
        guidanceEnabled?: boolean;
        messages?: Record<string, string>;
        poses?: Record<string, string>;
      };
      user: { id: number; name: string };
    };
  }
}

export type ApiError = { message?: string; upgrade?: string };

export async function api<T>(
  path: string,
  options: RequestInit = {}
): Promise<T> {
  const res = await fetch(`${window.wpapmAdmin.root}${path}`, {
    ...options,
    headers: {
      'Content-Type': 'application/json',
      'X-WP-Nonce': window.wpapmAdmin.nonce,
      ...(options.headers || {}),
    },
  });

  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    const err = data as ApiError;
    throw new Error(err.message || `Request failed (${res.status})`);
  }

  return data as T;
}
