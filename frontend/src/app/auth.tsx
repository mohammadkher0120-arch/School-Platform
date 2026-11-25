import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { api, ApiError, ensureCsrfCookie, onUnauthenticated, type Envelope } from '../lib/api/client';
import type { CurrentUser } from '../lib/api/types';

type AuthStatus = 'loading' | 'guest' | 'authenticated';

interface AuthContextValue {
  status: AuthStatus;
  user: CurrentUser | null;
  /** True when the last session ended on a 401 from the server (not a manual logout). */
  sessionExpired: boolean;
  login: (email: string, password: string) => Promise<CurrentUser>;
  logout: () => Promise<void>;
  can: (permission: string) => boolean;
  canAny: (permissions: readonly string[]) => boolean;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [status, setStatus] = useState<AuthStatus>('loading');
  const [user, setUser] = useState<CurrentUser | null>(null);
  const [sessionExpired, setSessionExpired] = useState(false);

  useEffect(() => {
    let cancelled = false;
    ensureCsrfCookie()
      .catch(() => undefined)
      .then(() => api.get<Envelope<CurrentUser>>('/api/auth/me'))
      .then((response) => {
        if (cancelled) return;
        setUser(response.data);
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
    await ensureCsrfCookie();
    const response = await api.post<Envelope<CurrentUser>>('/api/auth/login', { email, password });
    // The session id and the CSRF token rotate on login; the client reads the new cookie on the next write.
    setUser(response.data);
    setSessionExpired(false);
    setStatus('authenticated');
    return response.data;
  }, []);

  const logout = useCallback(async () => {
    try {
      await api.post('/api/auth/logout');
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
  school_admin: 'مدير المدرسة',
  registrar: 'مسجّل',
  accountant: 'محاسب',
  teacher: 'معلم',
  guardian: 'ولي أمر',
  student: 'طالب',
};

/** Arabic label of the user's first known role; custom roles keep their name. */
export function roleLabel(roles: readonly string[]): string {
  for (const role of roles) if (ROLE_LABELS[role]) return ROLE_LABELS[role]!;
  return roles[0] ?? '';
}
