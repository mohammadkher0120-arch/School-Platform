/*
 * Thin client for the Laravel session API (docs/api/00 §1–§4).
 * - Same-origin cookies; writes carry X-XSRF-TOKEN read from the XSRF-TOKEN cookie.
 * - A 419 refreshes the CSRF cookie and retries once (the request was rejected before it ran).
 * - A 401 outside the auth endpoints announces the end of the session.
 */

export type Query = Record<string, string | number | boolean | null | undefined>;

export class ApiError extends Error {
  readonly status: number;
  readonly fieldErrors: Record<string, string[]>;
  readonly retryAfter: number | null;
  readonly serverMessage: string | null;
  /** The stable machine-readable code of the error envelope (docs/api/00 §5); null for network failures. */
  readonly errorCode: string | null;

  constructor(
    status: number,
    serverMessage: string | null,
    fieldErrors: Record<string, string[]> = {},
    retryAfter: number | null = null,
    errorCode: string | null = null,
  ) {
    super(serverMessage ?? `HTTP ${status}`);
    this.name = 'ApiError';
    this.status = status;
    this.serverMessage = serverMessage;
    this.fieldErrors = fieldErrors;
    this.retryAfter = retryAfter;
    this.errorCode = errorCode;
  }

  get isNetwork(): boolean {
    return this.status === 0;
  }
}

export function isAbort(error: unknown): boolean {
  return error instanceof DOMException && error.name === 'AbortError';
}

const UNAUTHENTICATED_EVENT = 'nasaq:unauthenticated';
const SILENT_401_PATHS = ['/api/auth/login', '/api/auth/me', '/api/auth/logout'];

export function onUnauthenticated(listener: () => void): () => void {
  window.addEventListener(UNAUTHENTICATED_EVENT, listener);
  return () => window.removeEventListener(UNAUTHENTICATED_EVENT, listener);
}

function readCookie(name: string): string | null {
  const prefix = `${name}=`;
  for (const part of document.cookie.split(';')) {
    const cookie = part.trim();
    if (cookie.startsWith(prefix)) {
      try {
        return decodeURIComponent(cookie.slice(prefix.length));
      } catch {
        return null;
      }
    }
  }
  return null;
}

let csrfPromise: Promise<void> | null = null;

export function ensureCsrfCookie(force = false): Promise<void> {
  if (!force && csrfPromise) return csrfPromise;
  if (!force && readCookie('XSRF-TOKEN')) {
    csrfPromise = Promise.resolve();
    return csrfPromise;
  }
  csrfPromise = fetch('/api/auth/csrf-cookie', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
    .then((response) => {
      if (!response.ok && response.status !== 204) throw new ApiError(response.status, null);
    })
    .catch((error: unknown) => {
      csrfPromise = null;
      throw error instanceof ApiError ? error : new ApiError(0, null);
    });
  return csrfPromise;
}

export function buildUrl(path: string, query?: Query): string {
  if (!query) return path;
  const params = new URLSearchParams();
  for (const [key, value] of Object.entries(query)) {
    if (value === undefined || value === null || value === '') continue;
    params.append(key, String(value));
  }
  const text = params.toString();
  return text ? `${path}?${text}` : path;
}

interface RequestOptions {
  query?: Query;
  body?: unknown;
  signal?: AbortSignal;
}

async function toApiError(response: Response): Promise<ApiError> {
  let message: string | null = null;
  let code: string | null = null;
  let errors: Record<string, string[]> = {};
  try {
    const payload = (await response.json()) as { message?: unknown; error_code?: unknown; errors?: unknown };
    if (typeof payload.message === 'string') message = payload.message;
    if (typeof payload.error_code === 'string') code = payload.error_code;
    if (payload.errors && typeof payload.errors === 'object') errors = payload.errors as Record<string, string[]>;
  } catch {
    /* non-JSON body */
  }
  const retryHeader = response.headers.get('Retry-After');
  const retryAfter = retryHeader !== null && /^\d+$/.test(retryHeader) ? Number(retryHeader) : null;
  return new ApiError(response.status, message, errors, retryAfter, code);
}

async function send(method: string, path: string, options: RequestOptions, retried: boolean): Promise<Response> {
  const isWrite = method !== 'GET';
  if (isWrite) await ensureCsrfCookie();

  const headers: Record<string, string> = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
  if (isWrite) {
    const token = readCookie('XSRF-TOKEN');
    if (token) headers['X-XSRF-TOKEN'] = token;
  }
  let body: string | FormData | undefined;
  if (options.body instanceof FormData) {
    // The browser sets the multipart boundary itself.
    body = options.body;
  } else if (options.body !== undefined) {
    headers['Content-Type'] = 'application/json';
    body = JSON.stringify(options.body);
  }

  let response: Response;
  try {
    response = await fetch(buildUrl(path, options.query), {
      method,
      headers,
      body,
      credentials: 'same-origin',
      signal: options.signal,
    });
  } catch (error) {
    if (isAbort(error)) throw error;
    throw new ApiError(0, null);
  }

  if (response.status === 419 && !retried) {
    await ensureCsrfCookie(true);
    return send(method, path, options, true);
  }
  if (!response.ok) {
    const error = await toApiError(response);
    if (error.status === 401 && !SILENT_401_PATHS.includes(path)) {
      window.dispatchEvent(new Event(UNAUTHENTICATED_EVENT));
    }
    throw error;
  }
  return response;
}

export async function apiRequest<T>(method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE', path: string, options: RequestOptions = {}): Promise<T> {
  const response = await send(method, path, options, false);
  if (response.status === 204) return undefined as T;
  const text = await response.text();
  return (text ? JSON.parse(text) : undefined) as T;
}

export const api = {
  get: <T>(path: string, query?: Query, signal?: AbortSignal) => apiRequest<T>('GET', path, { query, signal }),
  post: <T>(path: string, body?: unknown) => apiRequest<T>('POST', path, { body }),
  patch: <T>(path: string, body: unknown) => apiRequest<T>('PATCH', path, { body }),
  put: <T>(path: string, body?: unknown) => apiRequest<T>('PUT', path, { body }),
  delete: <T>(path: string) => apiRequest<T>('DELETE', path),
  /** multipart/form-data upload. PHP parses multipart only on POST, so a PUT is sent with a `_method` field. */
  upload: <T>(path: string, form: FormData, method: 'POST' | 'PUT' = 'POST') => {
    if (method === 'PUT') form.set('_method', 'PUT');
    return apiRequest<T>('POST', path, { body: form });
  },
};

/** Downloads a private file endpoint with the session and hands it to the browser with the server's file name. */
export async function downloadFile(path: string, query?: Query): Promise<void> {
  const response = await send('GET', path, { query }, false);
  const blob = await response.blob();
  const disposition = response.headers.get('Content-Disposition') ?? '';
  // Prefer the RFC 5987 UTF-8 name (Arabic titles); fall back to the plain ASCII one.
  const encoded = /filename\*=UTF-8''([^;]+)/i.exec(disposition)?.[1];
  const plain = /filename="?([^";]+)"?/i.exec(disposition)?.[1];
  const fileName = encoded ? decodeURIComponent(encoded) : plain ?? 'download';
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = fileName;
  document.body.appendChild(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/** One keyset page; some lists add their own meta (an unread count, an account summary). */
export interface Page<T, M extends object = Record<never, never>> {
  data: T[];
  meta: { next_after_id: string | null } & M;
}

export interface Envelope<T> {
  data: T;
}
