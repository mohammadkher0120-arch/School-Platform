import { useEffect, useState } from 'react';
import { api, type Page } from './api/client';

/**
 * Loads every page of a small catalog (departments, positions, subjects, users…) once, for name lookups and selects.
 * Loads nothing when `enabled` is false (the user lacks the permission) and reports `unavailable`.
 */
export function useCatalog<T extends { id: string | number }>(path: string, enabled = true, query: Record<string, string> = {}) {
  const [items, setItems] = useState<T[]>([]);
  const [status, setStatus] = useState<'loading' | 'ready' | 'error' | 'unavailable'>(enabled ? 'loading' : 'unavailable');
  const queryKey = JSON.stringify(query);

  useEffect(() => {
    if (!enabled) {
      setStatus('unavailable');
      return;
    }
    const controller = new AbortController();
    setStatus('loading');
    (async () => {
      const rows: T[] = [];
      let after: string | null = null;
      do {
        const page: Page<T> = await api.get<Page<T>>(path, { ...(JSON.parse(queryKey) as Record<string, string>), after_id: after ?? undefined }, controller.signal);
        rows.push(...page.data);
        after = page.meta.next_after_id;
      } while (after);
      if (controller.signal.aborted) return;
      setItems(rows);
      setStatus('ready');
    })().catch(() => {
      if (!controller.signal.aborted) setStatus('error');
    });
    return () => controller.abort();
  }, [path, enabled, queryKey]);

  const byId = new Map(items.map((item) => [String(item.id), item]));
  return { items, byId, status };
}
