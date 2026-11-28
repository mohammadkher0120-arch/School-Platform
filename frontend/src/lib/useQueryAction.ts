import { useEffect } from 'react';
import { useSearchParams } from 'react-router-dom';

/**
 * Opens a creation dialog from a link: `?new=<value>` (the dashboard's quick actions). The parameter is removed at
 * once (history replaced), so closing the dialog or reloading does not open it again.
 */
export function useQueryAction(value: string, open: () => void, enabled = true) {
  const [params, setParams] = useSearchParams();
  const requested = params.get('new') === value;

  useEffect(() => {
    if (!requested || !enabled) return;
    open();
    setParams(
      (current) => {
        const next = new URLSearchParams(current);
        next.delete('new');
        return next;
      },
      { replace: true },
    );
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [requested, enabled]);
}
