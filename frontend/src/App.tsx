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
import { NotificationsPage } from './features/notifications/NotificationsPage';
import { GroupsPage } from './features/groups/GroupsPage';
import { ExamTakePage } from './features/exams/ExamTakePage';
import { ExamsPage } from './features/exams/ExamsPage';
import { QuestionBankPage } from './features/exams/QuestionBankPage';
import { FinancePage } from './features/finance/FinancePage';
import { MyFinancePage } from './features/finance/MyFinancePage';
import { HomeworkPage } from './features/homework/HomeworkPage';
import { MessagesPage } from './features/messages/MessagesPage';
import { CertificatePage } from './features/reports/CertificatePage';
import { AnnouncementsPage } from './features/announcements/AnnouncementsPage';
import { MyTranscriptPage, StudentTranscriptPage } from './features/reports/TranscriptPages';
import { GroupHubPage } from './features/groups/hub/GroupHubPage';
import { StudentProfilePage } from './features/people/StudentProfilePage';
import { StudentsPage } from './features/people/StudentsPage';
import { SettingsPage } from './features/settings/SettingsPage';
import { TeacherProfilePage } from './features/people/TeacherProfilePage';
import { TeachersPage } from './features/people/TeachersPage';
import { TimetablePage } from './features/timetable/TimetablePage';
import { Forbidden, NotFoundPage } from './features/system/SystemPages';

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
