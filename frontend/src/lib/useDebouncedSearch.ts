import { useEffect, useState } from 'react';

/** Remote search text debounced by 250 ms (constitution §4); clearing applies immediately. */
export function useDebouncedSearch(delay = 250) {
  const [search, setSearch] = useState('');
  const [query, setQuery] = useState('');

  useEffect(() => {
    if (search === '') {
      setQuery('');
      return;
    }
    const timer = window.setTimeout(() => setQuery(search.trim()), delay);
    return () => window.clearTimeout(timer);
  }, [search, delay]);

  const clear = () => {
    setSearch('');
    setQuery('');
  };

  return { search, setSearch, query, clear };
}

export const ACTIVE_FILTER_OPTIONS = [
  { value: 'all', label: 'جميع الحالات' },
  { value: 'true', label: 'نشط' },
  { value: 'false', label: 'غير نشط' },
];
