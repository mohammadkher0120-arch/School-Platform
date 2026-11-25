import { lazy, Suspense, type ReactNode } from 'react';
import { BrowserRouter, Navigate, Route, Routes, useLocation } from 'react-router-dom';
import { AuthProvider, useAuth } from './app/auth';
import { PENDING_MODULES } from './app/navigation';
import { ShellDataProvider } from './app/shell-data';
import { ThemeProvider } from './app/theme';
import { AppShell } from './components/layout/AppShell';
import { ToastProvider } from './components/ui/Toast';
import { LoginPage } from './features/auth/LoginPage';
import { ForgotPasswordPage } from './features/auth/ForgotPasswordPage';
import { ResetPasswordPage } from './features/auth/ResetPasswordPage';
import { OverviewPage } from './features/overview/OverviewPage';
import { NotificationsPage } from './features/notifications/NotificationsPage';
import { AnnouncementsPage } from './features/announcements/AnnouncementsPage';
import { StudentsPage } from './features/students/StudentsPage';
import { StudentProfilePage } from './features/students/StudentProfilePage';
import { StudentFormPage } from './features/students/StudentFormPage';
import { AcademicYearsPage } from './features/academic/AcademicYearsPage';
import { AcademicYearPage } from './features/academic/AcademicYearPage';
import { TeachersPage } from './features/people/TeachersPage';
import { TeacherProfilePage } from './features/people/TeacherProfilePage';
import { DepartmentsPage, PositionsPage, StaffPage } from './features/people/StaffPages';
import { GuardiansPage } from './features/people/GuardiansPage';
import { GuardianProfilePage } from './features/people/GuardianProfilePage';
import { AdmissionsPage } from './features/admissions/AdmissionsPage';
import { AdmissionPage } from './features/admissions/AdmissionPage';
import { NotFoundPage, PendingModulePage, Forbidden } from './features/system/SystemPages';

// Development-only component gallery; never part of a production build or the navigation.
const UiKitPage = import.meta.env.DEV ? lazy(() => import('./dev/UiKitPage')) : null;

function BootScreen() {
  return (
    <div role="status" aria-live="polite" className="visually-hidden">
      جارٍ التحميل…
    </div>
  );
}

function RequireAuth({ children }: { children: ReactNode }) {
  const { status } = useAuth();
  const location = useLocation();
  if (status === 'loading') return <BootScreen />;
  if (status === 'guest') return <Navigate to="/login" replace state={{ from: `${location.pathname}${location.search}` }} />;
  return <>{children}</>;
}

function GuestOnly({ children }: { children: ReactNode }) {
  const { status } = useAuth();
  if (status === 'loading') return <BootScreen />;
  if (status === 'authenticated') return <Navigate to="/" replace />;
  return <>{children}</>;
}

/** Route guard by permission; the backend still answers 403 on its own. */
function RequirePermission({ anyOf, children }: { anyOf: string[]; children: ReactNode }) {
  const { canAny } = useAuth();
  if (anyOf.length > 0 && !canAny(anyOf)) return <Forbidden />;
  return <>{children}</>;
}

export function App() {
  return (
    <ThemeProvider>
      <ToastProvider>
        <AuthProvider>
          <BrowserRouter>
            <Routes>
              <Route path="/login" element={<GuestOnly><LoginPage /></GuestOnly>} />
              <Route path="/forgot-password" element={<GuestOnly><ForgotPasswordPage /></GuestOnly>} />
              <Route path="/reset-password" element={<ResetPasswordPage />} />
              {UiKitPage ? (
                <Route
                  path="/dev/ui-kit"
                  element={
                    <Suspense fallback={<BootScreen />}>
                      <UiKitPage />
                    </Suspense>
                  }
                />
              ) : null}
              <Route
                element={
                  <RequireAuth>
                    <ShellDataProvider>
                      <AppShell />
                    </ShellDataProvider>
                  </RequireAuth>
                }
              >
                <Route index element={<OverviewPage />} />
                <Route path="notifications" element={<NotificationsPage />} />
                <Route path="announcements" element={<AnnouncementsPage />} />
                <Route path="students" element={<RequirePermission anyOf={['academic.students.view']}><StudentsPage /></RequirePermission>} />
                <Route path="students/new" element={<RequirePermission anyOf={['academic.students.manage']}><StudentFormPage /></RequirePermission>} />
                <Route path="students/:studentId" element={<RequirePermission anyOf={['academic.students.view']}><StudentProfilePage /></RequirePermission>} />
                <Route path="students/:studentId/edit" element={<RequirePermission anyOf={['academic.students.manage']}><StudentFormPage /></RequirePermission>} />
                <Route path="academic-years" element={<RequirePermission anyOf={['academic.years.view']}><AcademicYearsPage /></RequirePermission>} />
                <Route path="academic-years/:yearId" element={<RequirePermission anyOf={['academic.years.view']}><AcademicYearPage /></RequirePermission>} />
                <Route path="teachers" element={<RequirePermission anyOf={['academic.teachers.view']}><TeachersPage /></RequirePermission>} />
                <Route path="teachers/:teacherId" element={<RequirePermission anyOf={['academic.teachers.view']}><TeacherProfilePage /></RequirePermission>} />
                <Route path="staff" element={<RequirePermission anyOf={['academic.staff.view']}><StaffPage /></RequirePermission>} />
                <Route path="staff/departments" element={<RequirePermission anyOf={['academic.staff.view']}><DepartmentsPage /></RequirePermission>} />
                <Route path="staff/positions" element={<RequirePermission anyOf={['academic.staff.view']}><PositionsPage /></RequirePermission>} />
                <Route path="guardians" element={<RequirePermission anyOf={['academic.guardians.view']}><GuardiansPage /></RequirePermission>} />
                <Route path="guardians/:guardianId" element={<RequirePermission anyOf={['academic.guardians.view']}><GuardianProfilePage /></RequirePermission>} />
                <Route path="admissions" element={<RequirePermission anyOf={['academic.admissions.view']}><AdmissionsPage /></RequirePermission>} />
                <Route path="admissions/:applicationId" element={<RequirePermission anyOf={['academic.admissions.view']}><AdmissionPage /></RequirePermission>} />
                {PENDING_MODULES.map((module) => (
                  <Route
                    key={module.path}
                    path={module.path.slice(1)}
                    element={<RequirePermission anyOf={module.anyOf}><PendingModulePage title={module.title} /></RequirePermission>}
                  />
                ))}
                <Route path="*" element={<NotFoundPage />} />
              </Route>
            </Routes>
          </BrowserRouter>
        </AuthProvider>
      </ToastProvider>
    </ThemeProvider>
  );
}
