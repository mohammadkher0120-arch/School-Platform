import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { ApiError, ensureCsrfCookie, onUnauthenticated } from '../lib/api/client';
import { authApi } from '../lib/api/auth';
import type { CurrentUser } from '../lib/api/types';

type AuthStatus = 'loading' | 'guest' | 'authenticated';

/**
 * How the interface presents itself. Derived from the effective permissions and the linked profiles of `auth/me`,
 * exactly as the backend scopes data: `groups.manage` is the administrator, a teacher profile is a teacher, a student
 * profile is a student.
 */
export type Perspective = 'admin' | 'teacher' | 'student' | 'none';

interface AuthContextValue {
  status: AuthStatus;
  user: CurrentUser | null;
  perspective: Perspective;
  /** True when the last session ended on a 401 from the server (not a manual logout). */
  sessionExpired: boolean;
  login: (email: string, password: string) => Promise<CurrentUser>;
  logout: () => Promise<void>;
  can: (permission: string) => boolean;
  canAny: (permissions: readonly string[]) => boolean;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function perspectiveOf(user: CurrentUser | null): Perspective {
  if (!user) return 'none';
  if (user.permissions.includes('groups.manage')) return 'admin';
  if (user.teacher_id !== null) return 'teacher';
  if (user.student_id !== null) return 'student';
  return 'none';
}

export function AuthProvider({ children }: { children: ReactNode }) {
  const [status, setStatus] = useState<AuthStatus>('loading');
  const [user, setUser] = useState<CurrentUser | null>(null);
  const [sessionExpired, setSessionExpired] = useState(false);

  useEffect(() => {
    let cancelled = false;
    ensureCsrfCookie()
      .catch(() => undefined)
      .then(() => authApi.me())
      .then((current) => {
        if (cancelled) return;
        setUser(current);
        setStatus('authenticated');
      })
      .catch(() => {
        if (cancelled) return;
        setUser(null);
        setStatus('guest');
      });
    return () => {
      cancelled = true;
    };
  }, []);

  useEffect(
    () =>
      onUnauthenticated(() => {
        setUser((current) => {
          if (current) setSessionExpired(true);
          return null;
        });
        setStatus('guest');
      }),
    [],
  );

  const login = useCallback(async (email: string, password: string) => {
    // The session id and the CSRF token rotate on login; the client reads the new cookie on the next write.
    const current = await authApi.login(email, password);
    setUser(current);
    setSessionExpired(false);
    setStatus('authenticated');
    return current;
  }, []);

  const logout = useCallback(async () => {
    try {
      await authApi.logout();
    } catch (error) {
      if (!(error instanceof ApiError) || error.status !== 401) throw error;
    }
    setUser(null);
    setSessionExpired(false);
    setStatus('guest');
  }, []);

  const value = useMemo<AuthContextValue>(() => {
    const granted = new Set(user?.permissions ?? []);
    return {
      status,
      user,
      perspective: perspectiveOf(user),
      sessionExpired,
      login,
      logout,
      can: (permission) => granted.has(permission),
      canAny: (permissions) => permissions.some((permission) => granted.has(permission)),
    };
  }, [status, user, sessionExpired, login, logout]);

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthContextValue {
  const context = useContext(AuthContext);
  if (!context) throw new Error('useAuth must be used inside AuthProvider');
  return context;
}

const ROLE_LABELS: Record<string, string> = {
  institute_admin: 'مدير المعهد',
  teacher: 'مدرّس',
  student: 'طالب',
};

/** Arabic label of the user's first known role. */
export function roleLabel(roles: readonly string[]): string {
  for (const role of roles) {
    const label = ROLE_LABELS[role];
    if (label) return label;
  }
  return roles[0] ?? '';
}

export const ROLE_OPTIONS = Object.entries(ROLE_LABELS).map(([value, label]) => ({ value, label }));
