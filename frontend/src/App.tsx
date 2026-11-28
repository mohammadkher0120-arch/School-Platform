import { lazy, Suspense, type ReactNode } from 'react';
import { BrowserRouter, Navigate, Route, Routes, useLocation } from 'react-router-dom';
import { AuthProvider, useAuth } from './app/auth';
import { ShellDataProvider } from './app/shell-data';
import { ThemeProvider } from './app/theme';
import { AppShell } from './components/layout/AppShell';
import { ToastProvider } from './components/ui/Toast';
import { LoginPage } from './features/auth/LoginPage';
import { ForgotPasswordPage } from './features/auth/ForgotPasswordPage';
import { ResetPasswordPage } from './features/auth/ResetPasswordPage';
import { OverviewPage } from './features/overview/OverviewPage';
import { Forbidden, NotFoundPage } from './features/system/SystemPages';

/* Route screens load on first visit (code splitting); the dashboard and the sign-in screens ship in the main bundle. */
const NotificationsPage = lazy(() => import('./features/notifications/NotificationsPage').then((module) => ({ default: module.NotificationsPage })));
const GroupsPage = lazy(() => import('./features/groups/GroupsPage').then((module) => ({ default: module.GroupsPage })));
const ExamTakePage = lazy(() => import('./features/exams/ExamTakePage').then((module) => ({ default: module.ExamTakePage })));
const ExamsPage = lazy(() => import('./features/exams/ExamsPage').then((module) => ({ default: module.ExamsPage })));
const QuestionBankPage = lazy(() => import('./features/exams/QuestionBankPage').then((module) => ({ default: module.QuestionBankPage })));
const FinancePage = lazy(() => import('./features/finance/FinancePage').then((module) => ({ default: module.FinancePage })));
const MyFinancePage = lazy(() => import('./features/finance/MyFinancePage').then((module) => ({ default: module.MyFinancePage })));
const HomeworkPage = lazy(() => import('./features/homework/HomeworkPage').then((module) => ({ default: module.HomeworkPage })));
const MessagesPage = lazy(() => import('./features/messages/MessagesPage').then((module) => ({ default: module.MessagesPage })));
const CertificatePage = lazy(() => import('./features/reports/CertificatePage').then((module) => ({ default: module.CertificatePage })));
const AnnouncementsPage = lazy(() => import('./features/announcements/AnnouncementsPage').then((module) => ({ default: module.AnnouncementsPage })));
const GroupHubPage = lazy(() => import('./features/groups/hub/GroupHubPage').then((module) => ({ default: module.GroupHubPage })));
const StudentProfilePage = lazy(() => import('./features/people/StudentProfilePage').then((module) => ({ default: module.StudentProfilePage })));
const StudentsPage = lazy(() => import('./features/people/StudentsPage').then((module) => ({ default: module.StudentsPage })));
const SettingsPage = lazy(() => import('./features/settings/SettingsPage').then((module) => ({ default: module.SettingsPage })));
const TeacherProfilePage = lazy(() => import('./features/people/TeacherProfilePage').then((module) => ({ default: module.TeacherProfilePage })));
const TeachersPage = lazy(() => import('./features/people/TeachersPage').then((module) => ({ default: module.TeachersPage })));
const TimetablePage = lazy(() => import('./features/timetable/TimetablePage').then((module) => ({ default: module.TimetablePage })));
const MyTranscriptPage = lazy(() => import('./features/reports/TranscriptPages').then((module) => ({ default: module.MyTranscriptPage })));
const StudentTranscriptPage = lazy(() => import('./features/reports/TranscriptPages').then((module) => ({ default: module.StudentTranscriptPage })));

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

/** Route guard by permission; the backend still answers 403 or 404 on its own. */
function RequirePermission({ anyOf, children }: { anyOf: string[]; children: ReactNode }) {
  const { canAny } = useAuth();
  if (anyOf.length > 0 && !canAny(anyOf)) return <Forbidden />;
  return <>{children}</>;
}

function guarded(anyOf: string[], element: ReactNode): ReactNode {
  return <RequirePermission anyOf={anyOf}>{element}</RequirePermission>;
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
                <Route path="timetable" element={guarded(['groups.view'], <TimetablePage />)} />
                <Route path="announcements" element={<AnnouncementsPage />} />
                <Route path="groups" element={guarded(['groups.view'], <GroupsPage />)} />
                <Route path="groups/:groupId" element={guarded(['groups.view'], <GroupHubPage />)} />
                <Route path="students" element={guarded(['students.view'], <StudentsPage />)} />
                <Route path="students/:studentId" element={guarded(['students.view', 'finance.view_own'], <StudentProfilePage />)} />
                <Route path="students/:studentId/transcript" element={guarded(['students.view'], <StudentTranscriptPage />)} />
                <Route path="transcript" element={guarded(['homework.submit'], <MyTranscriptPage />)} />
                <Route path="certificates/:enrollmentId" element={guarded(['students.view', 'homework.submit'], <CertificatePage />)} />
                <Route path="teachers" element={guarded(['teachers.manage'], <TeachersPage />)} />
                <Route path="teachers/:teacherId" element={guarded(['teachers.manage'], <TeacherProfilePage />)} />
                <Route path="homework" element={guarded(['homework.manage', 'homework.submit'], <HomeworkPage />)} />
                <Route path="question-bank" element={guarded(['exams.manage'], <QuestionBankPage />)} />
                <Route path="exams" element={guarded(['exams.manage', 'exams.take'], <ExamsPage />)} />
                <Route path="exams/:examId" element={guarded(['exams.take'], <ExamTakePage />)} />
                <Route path="messages" element={guarded(['chat.use'], <MessagesPage />)} />
                <Route path="messages/:conversationId" element={guarded(['chat.use'], <MessagesPage />)} />
                <Route path="finance" element={guarded(['finance.manage'], <FinancePage />)} />
                <Route path="my-finance" element={guarded(['finance.view_own'], <MyFinancePage />)} />
                <Route path="settings" element={guarded(['settings.manage', 'users.manage'], <SettingsPage />)} />
                <Route path="*" element={<NotFoundPage />} />
              </Route>
            </Routes>
          </BrowserRouter>
        </AuthProvider>
      </ToastProvider>
    </ThemeProvider>
  );
}
