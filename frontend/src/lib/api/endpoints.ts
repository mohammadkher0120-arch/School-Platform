import { api, type Envelope, type Page, type Query } from './client';

/** A payload built by the form model from field specs (create: no blanks; edit: changed fields only). */
export type FormPayload = Record<string, unknown>;

/** Shared helpers for the endpoint modules: unwrap `{data}` and pass the keyset cursor. */
export async function getData<T>(path: string, query?: Query, signal?: AbortSignal): Promise<T> {
  return (await api.get<Envelope<T>>(path, query, signal)).data;
}

export function getPage<T, M extends object = Record<never, never>>(path: string, afterId: string | null, query: Query = {}, signal?: AbortSignal): Promise<Page<T, M>> {
  return api.get<Page<T, M>>(path, { ...query, after_id: afterId ?? undefined }, signal);
}

export async function postData<T>(path: string, body?: unknown): Promise<T> {
  return (await api.post<Envelope<T>>(path, body)).data;
}

export async function patchData<T>(path: string, body: unknown): Promise<T> {
  return (await api.patch<Envelope<T>>(path, body)).data;
}

export async function putData<T>(path: string, body: unknown): Promise<T> {
  return (await api.put<Envelope<T>>(path, body)).data;
}

export async function uploadData<T>(path: string, form: FormData, method: 'POST' | 'PUT' = 'POST'): Promise<T> {
  return (await api.upload<Envelope<T>>(path, form, method)).data;
}

/**
 * Every page of a keyset list, for option lists (courses and teachers in a form). Stops after `maxPages` so a
 * runaway list can never hang the form; callers show what was loaded.
 */
export async function getAllPages<T>(fetchPage: (afterId: string | null, signal?: AbortSignal) => Promise<Page<T>>, signal?: AbortSignal, maxPages = 20): Promise<T[]> {
  const items: T[] = [];
  let cursor: string | null = null;
  for (let page = 0; page < maxPages; page += 1) {
    const result: Page<T> = await fetchPage(cursor, signal);
    items.push(...result.data);
    cursor = result.meta.next_after_id;
    if (cursor === null) break;
  }
  return items;
}
