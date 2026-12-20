import { BrowserRouter, Navigate, Outlet, Route, Routes } from 'react-router'
import { Calendar, Monitoring, Notices } from './features/overview/Overview'
import { AcademicPage } from './features/academic/AcademicPage'
import { GradesPage } from './features/learning/GradesPage'
import { LearningPage } from './features/learning/LearningPage'
import { DashboardPage } from './features/identity/DashboardPage'
import { LoginPage } from './features/identity/LoginPage'
import { ProfilePage } from './features/identity/ProfilePage'
import { RecoveryPage } from './features/identity/RecoveryPage'
import { SessionProvider } from './features/identity/Session'
import { HealthPage } from './features/health/HealthPage'
import { ClassesPage } from './features/students/ClassesPage'
import { ExistingStudentPage, StudentPage } from './features/students/StudentPage'
import { StudentsPage } from './features/students/StudentsPage'
import { AcademicLayout } from './layouts/AcademicLayout'
import { ReportsPage, ImportPage } from './features/reports/ReportsPage'

export function App() {
  return (
    <BrowserRouter>
      <Routes>
        <Route path="/status" element={<HealthPage />} />
        <Route element={<SessionProvider><Outlet /></SessionProvider>}>
          <Route path="/" element={<Navigate to="/login" replace />} />
          <Route path="/login" element={<LoginPage />} />
          <Route path="/forgot-password" element={<RecoveryPage key="request" />} />
          <Route path="/reset-password" element={<RecoveryPage key="reset" resetting />} />
          <Route path="/admin" element={<AcademicLayout role="admin" />}>
            <Route path="reports" element={<ReportsPage/>}/>
            <Route path="students/import" element={<ImportPage/>}/>
            <Route path="calendar" element={<Calendar />} />
            <Route path="notifications" element={<Notices />} />
            <Route path="monitoring" element={<Monitoring />} />
            <Route path="schedules" element={<AcademicPage key="admin-schedules" kind="schedules" admin />} />
            <Route path="attendance" element={<AcademicPage key="admin-attendance" kind="attendance" admin />} />
            <Route path="announcements" element={<AcademicPage key="admin-announcements" kind="announcements" admin />} />
            <Route path="materials" element={<LearningPage key="admin-materials" admin />} />
            <Route path="assignments" element={<LearningPage key="admin-tasks" admin tasks />} />
            <Route path="grades" element={<GradesPage key="admin-grades" admin />} />
            <Route index element={<Navigate to="dashboard" replace />} />
            <Route path="dashboard" element={<DashboardPage />} />
            <Route path="settings" element={<ProfilePage />} />
            <Route path="students" element={<StudentsPage />} />
            <Route path="students/new" element={<StudentPage />} />
            <Route path="students/:id" element={<ExistingStudentPage />} />
            <Route path="classes" element={<ClassesPage />} />
          </Route>
          <Route path="/student" element={<AcademicLayout role="student" />}>
            <Route path="calendar" element={<Calendar />} />
            <Route path="notifications" element={<Notices />} />
            <Route path="progress" element={<Monitoring />} />
            <Route path="schedules" element={<AcademicPage key="student-schedules" kind="schedules" />} />
            <Route path="attendance" element={<AcademicPage key="student-attendance" kind="attendance" />} />
            <Route path="announcements" element={<AcademicPage key="student-announcements" kind="announcements" />} />
            <Route path="materials" element={<LearningPage key="materials" />} />
            <Route path="assignments" element={<LearningPage key="tasks" tasks />} />
            <Route path="grades" element={<GradesPage key="student-grades" />} />
            <Route index element={<Navigate to="dashboard" replace />} />
            <Route path="dashboard" element={<DashboardPage />} />
            <Route path="settings" element={<ProfilePage />} />
          </Route>
          <Route path="*" element={<Navigate to="/" replace />} />
        </Route>
      </Routes>
    </BrowserRouter>
  )
}
