import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { api, type Envelope, type Page } from '../lib/api/client';
import type { AcademicTerm, AcademicYear, DashboardData, SchoolProfile } from '../lib/api/types';
import { setSchoolTimeZone } from '../lib/format';
import { useAuth } from './auth';

/*
 * Data the shell shows on every authenticated screen. Each piece is loaded only when the user holds the permission
 * that opens it; nothing is invented when it is not readable.
 */

export interface YearWithTerms {
  year: AcademicYear;
  terms: AcademicTerm[];
}

export interface AcademicSelection {
  yearId: number;
  termId: number | null;
}

interface ShellData {
  schoolName: string | null;
  /** Years (latest first) with their terms; empty when the user cannot read years. */
  calendar: YearWithTerms[];
  calendarStatus: 'loading' | 'ready' | 'error' | 'unavailable';
  /** Display-only current year name for users without `academic.years.view` (from the dashboard). */
  currentYearName: string | null;
  selection: AcademicSelection | null;
  select: (selection: AcademicSelection) => void;
  unreadNotifications: number | null;
  refreshUnread: () => void;
  /** Reloads years/terms after the current year or term changed. */
  refreshCalendar: () => void;
}

const ShellContext = createContext<ShellData | null>(null);
const SELECTION_KEY = 'nasaq.academic-selection';
const YEARS_WITH_TERMS = 3;

function storedSelection(): AcademicSelection | null {
  try {
    const value = JSON.parse(sessionStorage.getItem(SELECTION_KEY) ?? 'null') as AcademicSelection | null;
    return value && typeof value.yearId === 'number' ? value : null;
  } catch {
    return null;
  }
}

export function ShellDataProvider({ children }: { children: ReactNode }) {
  const { user, can } = useAuth();
  const [schoolName, setSchoolName] = useState<string | null>(null);
  const [calendar, setCalendar] = useState<YearWithTerms[]>([]);
  const [calendarStatus, setCalendarStatus] = useState<ShellData['calendarStatus']>('loading');
  const [currentYearName, setCurrentYearName] = useState<string | null>(null);
  const [selection, setSelection] = useState<AcademicSelection | null>(storedSelection);
  const [unreadNotifications, setUnread] = useState<number | null>(null);
  const [calendarVersion, setCalendarVersion] = useState(0);

  const canProfile = can('school.profile.view');
  const canYears = can('academic.years.view');
  const canTerms = can('academic.terms.view');

  useEffect(() => {
    if (!canProfile) return;
    const controller = new AbortController();
    api
      .get<Envelope<SchoolProfile | null>>('/api/school/profile', undefined, controller.signal)
      .then((response) => {
        setSchoolName(response.data?.name ?? null);
        setSchoolTimeZone(response.data?.timezone);
      })
      .catch(() => undefined);
    return () => controller.abort();
  }, [canProfile, user?.id]);

  useEffect(() => {
    const controller = new AbortController();
    if (!canYears) {
      setCalendarStatus('unavailable');
      api
        .get<Envelope<DashboardData>>('/api/dashboard', undefined, controller.signal)
        .then((response) => setCurrentYearName(response.data.academic_year?.name ?? null))
        .catch(() => undefined);
      return () => controller.abort();
    }
    setCalendarStatus((current) => (current === 'ready' ? current : 'loading'));
    (async () => {
      const years = await api.get<Page<AcademicYear>>('/api/academic/years', undefined, controller.signal);
      const recent = years.data.slice(0, YEARS_WITH_TERMS);
      const withTerms = await Promise.all(
        recent.map(async (year) => {
          if (!canTerms) return { year, terms: [] };
          const terms = await api.get<Page<AcademicTerm>>(`/api/academic/years/${year.id}/terms`, undefined, controller.signal);
          return { year, terms: terms.data };
        }),
      );
      setCalendar(withTerms);
      setCalendarStatus('ready');
      setSelection((current) => {
        // Keep the user's choice while it still exists; a «whole year» choice moves to the current term once one is set.
        const known =
          current &&
          withTerms.some(
            ({ year, terms }) =>
              year.id === current.yearId &&
              (current.termId === null ? !terms.some((term) => term.is_current) : terms.some((term) => term.id === current.termId)),
          );
        if (known) return current;
        const currentYear = withTerms.find(({ year }) => year.is_current) ?? withTerms[0];
        if (!currentYear) return null;
        const currentTerm = currentYear.terms.find((term) => term.is_current) ?? null;
        return { yearId: currentYear.year.id, termId: currentTerm?.id ?? null };
      });
    })().catch((error: unknown) => {
      if (controller.signal.aborted) return;
      void error;
      setCalendarStatus('error');
    });
    return () => controller.abort();
  }, [canYears, canTerms, user?.id, calendarVersion]);

  const refreshUnread = useCallback(() => {
    api
      .get<Envelope<{ unread: number }>>('/api/notifications/unread-count')
      .then((response) => setUnread(response.data.unread))
      .catch(() => undefined);
  }, []);

  useEffect(() => {
    refreshUnread();
    const interval = window.setInterval(() => {
      if (document.visibilityState === 'visible') refreshUnread();
    }, 60_000);
    const onVisible = () => document.visibilityState === 'visible' && refreshUnread();
    document.addEventListener('visibilitychange', onVisible);
    return () => {
      window.clearInterval(interval);
      document.removeEventListener('visibilitychange', onVisible);
    };
  }, [refreshUnread, user?.id]);

  const select = useCallback((next: AcademicSelection) => {
    setSelection(next);
    try {
      sessionStorage.setItem(SELECTION_KEY, JSON.stringify(next));
    } catch {
      /* storage blocked */
    }
  }, []);

  const refreshCalendar = useCallback(() => setCalendarVersion((value) => value + 1), []);

  const value = useMemo<ShellData>(
    () => ({ schoolName, calendar, calendarStatus, currentYearName, selection, select, unreadNotifications, refreshUnread, refreshCalendar }),
    [schoolName, calendar, calendarStatus, currentYearName, selection, select, unreadNotifications, refreshUnread, refreshCalendar],
  );

  return <ShellContext.Provider value={value}>{children}</ShellContext.Provider>;
}

export function useShellData(): ShellData {
  const context = useContext(ShellContext);
  if (!context) throw new Error('useShellData must be used inside ShellDataProvider');
  return context;
}

/** The selected year/term objects, resolved from the calendar. */
export function useAcademicSelection(): { year: AcademicYear | null; term: AcademicTerm | null } {
  const { calendar, selection } = useShellData();
  const entry = calendar.find(({ year }) => year.id === selection?.yearId);
  return { year: entry?.year ?? null, term: entry?.terms.find((term) => term.id === selection?.termId) ?? null };
}
