import { HashRouter, Navigate, Route, Routes } from 'react-router-dom';
import { Shell } from './components/Shell';
import { ThemeProvider } from './components/providers/ThemeProvider';
import { ToastProvider } from './components/providers/ToastProvider';
import { DashboardPage } from './pages/DashboardPage';
import { AlertDetailPage } from './pages/AlertDetailPage';
import { PoliciesPage } from './pages/PoliciesPage';
import { PolicyWizardPage } from './pages/PolicyWizardPage';
import { PasswordsPage } from './pages/PasswordsPage';
import { SetupWizardPage } from './pages/SetupWizardPage';
import { DiagnosticsPage } from './pages/DiagnosticsPage';
import { SimulatorPage } from './pages/SimulatorPage';
import {
  AccessGroupsPage,
  AppearancePage,
  AuditPage,
  EmailDomainsPage,
  EnterprisePage,
  ImportExportPage,
  MultisitePage,
  NotificationsPage,
  PasskeysPage,
  SessionsPage,
  SettingsPage,
  UsersPage,
} from './pages/MiscPages';

export function App() {
  return (
    <ThemeProvider>
      <ToastProvider>
        <HashRouter>
          <Shell>
            <Routes>
              <Route path="/" element={<DashboardPage />} />
              <Route path="/alerts/:id" element={<AlertDetailPage />} />
              <Route path="/setup" element={<SetupWizardPage />} />
              <Route path="/policies" element={<PoliciesPage />} />
              <Route path="/policies/new" element={<PolicyWizardPage />} />
              <Route path="/policies/:id" element={<PolicyWizardPage />} />
              <Route path="/access-groups" element={<AccessGroupsPage />} />
              <Route path="/email-domains" element={<EmailDomainsPage />} />
              <Route path="/users" element={<UsersPage />} />
              <Route path="/passwords" element={<PasswordsPage />} />
              <Route path="/passkeys" element={<PasskeysPage />} />
              <Route path="/sessions" element={<SessionsPage />} />
              <Route path="/audit" element={<AuditPage />} />
              <Route path="/appearance" element={<AppearancePage />} />
              <Route path="/notifications" element={<NotificationsPage />} />
              <Route path="/import-export" element={<ImportExportPage />} />
              <Route path="/simulator" element={<SimulatorPage />} />
              <Route path="/diagnostics" element={<DiagnosticsPage />} />
              <Route path="/enterprise" element={<EnterprisePage />} />
              <Route path="/multisite" element={<MultisitePage />} />
              <Route path="/settings" element={<SettingsPage />} />
              <Route path="*" element={<Navigate to="/" replace />} />
            </Routes>
          </Shell>
        </HashRouter>
      </ToastProvider>
    </ThemeProvider>
  );
}
