import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { notificationsApi } from '../lib/api/notifications';
import { settingsApi } from '../lib/api/settings';
import type { InstituteProfile } from '../lib/api/types';
import { setSchoolTimeZone } from '../lib/format';
import { useAuth } from './auth';

/*
 * Data the shell shows on every authenticated screen: the institute's name, logo and currency (every role may read
 * the profile) and the unread notification count of the bell.
 */

interface ShellData {
  profile: InstituteProfile | null;
  /** The institute currency for money formatting; null until the profile is read. */
  currency: string | null;
  refreshProfile: () => void;
  setProfile: (profile: InstituteProfile) => void;
  unreadNotifications: number | null;
  refreshUnread: () => void;
}

const ShellContext = createContext<ShellData | null>(null);

export function ShellDataProvider({ children }: { children: ReactNode }) {
  const { user } = useAuth();
  const [profile, setProfile] = useState<InstituteProfile | null>(null);
  const [profileVersion, setProfileVersion] = useState(0);
  const [unreadNotifications, setUnread] = useState<number | null>(null);
  const [unreadVersion, setUnreadVersion] = useState(0);

  useEffect(() => {
    if (!user) return;
    const controller = new AbortController();
    settingsApi
      .profile(controller.signal)
      .then((loaded) => {
        setSchoolTimeZone(loaded.time_zone);
        setProfile(loaded);
      })
      .catch(() => {
        // The shell keeps working without the name and logo; pages show their own errors.
      });
    return () => controller.abort();
  }, [user, profileVersion]);

  useEffect(() => {
    if (!user) return;
    const controller = new AbortController();
    notificationsApi
      .page('unread', null, controller.signal)
      .then((page) => setUnread(page.meta.unread_count))
      .catch(() => setUnread(null));
    return () => controller.abort();
  }, [user, unreadVersion]);

  const refreshProfile = useCallback(() => setProfileVersion((value) => value + 1), []);
  const refreshUnread = useCallback(() => setUnreadVersion((value) => value + 1), []);

  const value = useMemo<ShellData>(
    () => ({ profile, currency: profile?.currency_code ?? null, refreshProfile, setProfile, unreadNotifications, refreshUnread }),
    [profile, refreshProfile, unreadNotifications, refreshUnread],
  );

  return <ShellContext.Provider value={value}>{children}</ShellContext.Provider>;
}

export function useShellData(): ShellData {
  const context = useContext(ShellContext);
  if (!context) throw new Error('useShellData must be used inside ShellDataProvider');
  return context;
}
