import { useCallback, useEffect, useRef, useState } from 'react';
import { isAbort, type Page } from './api/client';

/*
 * Keyset ("تحميل المزيد") list state (constitution §5): append pages, keep loaded rows when a later page fails,
 * reset the cursor whenever the filter key changes, and drop responses that belong to an older filter.
 */

export type ListStatus = 'loading' | 'ready' | 'error';

export interface KeysetState<T> {
  items: T[];
  status: ListStatus;
  error: unknown;
  hasMore: boolean;
  loadingMore: boolean;
  loadMoreError: unknown;
  loadMore: () => void;
  reload: () => void;
  update: (updater: (items: T[]) => T[]) => void;
}

export function useKeyset<T>(fetchPage: (afterId: string | null, signal: AbortSignal) => Promise<Page<T>>, filterKey: string): KeysetState<T> {
  const [items, setItems] = useState<T[]>([]);
  const [status, setStatus] = useState<ListStatus>('loading');
  const [error, setError] = useState<unknown>(null);
  const [cursor, setCursor] = useState<string | null>(null);
  const [loadingMore, setLoadingMore] = useState(false);
  const [loadMoreError, setLoadMoreError] = useState<unknown>(null);
  const [generation, setGeneration] = useState(0);

  const fetchRef = useRef(fetchPage);
  fetchRef.current = fetchPage;
  const controllerRef = useRef<AbortController | null>(null);

  useEffect(() => {
    controllerRef.current?.abort();
    const controller = new AbortController();
    controllerRef.current = controller;
    setStatus('loading');
    setError(null);
    setLoadMoreError(null);
    setLoadingMore(false);
    fetchRef
      .current(null, controller.signal)
      .then((page) => {
        if (controller.signal.aborted) return;
        setItems(page.data);
        setCursor(page.meta.next_after_id);
        setStatus('ready');
      })
      .catch((reason: unknown) => {
        if (controller.signal.aborted || isAbort(reason)) return;
        setError(reason);
        setStatus('error');
      });
    return () => controller.abort();
  }, [filterKey, generation]);

  const loadMore = useCallback(() => {
    if (!cursor || loadingMore) return;
    const controller = controllerRef.current;
    if (!controller) return;
    setLoadingMore(true);
    setLoadMoreError(null);
    fetchRef
      .current(cursor, controller.signal)
      .then((page) => {
        if (controller.signal.aborted) return;
        setItems((current) => [...current, ...page.data]);
        setCursor(page.meta.next_after_id);
      })
      .catch((reason: unknown) => {
        if (controller.signal.aborted || isAbort(reason)) return;
        setLoadMoreError(reason);
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoadingMore(false);
      });
  }, [cursor, loadingMore]);

  const reload = useCallback(() => setGeneration((value) => value + 1), []);
  const update = useCallback((updater: (items: T[]) => T[]) => setItems((current) => updater(current)), []);

  return { items, status, error, hasMore: cursor !== null, loadingMore, loadMoreError, loadMore, reload, update };
}

/** Loads a single resource with cancellation of stale responses. */
export function useResource<T>(load: (signal: AbortSignal) => Promise<T>, key: string) {
  const [data, setData] = useState<T | null>(null);
  const [status, setStatus] = useState<ListStatus>('loading');
  const [error, setError] = useState<unknown>(null);
  const [generation, setGeneration] = useState(0);
  const loadRef = useRef(load);
  loadRef.current = load;

  useEffect(() => {
    const controller = new AbortController();
    setStatus('loading');
    setError(null);
    loadRef
      .current(controller.signal)
      .then((value) => {
        if (controller.signal.aborted) return;
        setData(value);
        setStatus('ready');
      })
      .catch((reason: unknown) => {
        if (controller.signal.aborted || isAbort(reason)) return;
        setError(reason);
        setStatus('error');
      });
    return () => controller.abort();
  }, [key, generation]);

  const reload = useCallback(() => setGeneration((value) => value + 1), []);
  return { data, status, error, reload, setData };
}
