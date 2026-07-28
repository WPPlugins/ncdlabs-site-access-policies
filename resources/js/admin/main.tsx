import { createRoot } from 'react-dom/client';
import { App } from './App';
import { ThemeProvider } from './components/providers/ThemeProvider';
import { ToastProvider } from './components/providers/ToastProvider';
import { StyleGuideApp } from './components/style-guide/StyleGuideApp';
import '../../css/admin.css';

const adminRoot = document.getElementById('wpapm-admin-root');
if (adminRoot) {
  createRoot(adminRoot).render(<App />);
}

const styleGuideRoot = document.getElementById('wpapm-style-guide-root');
if (styleGuideRoot) {
  createRoot(styleGuideRoot).render(
    <ThemeProvider>
      <ToastProvider>
        <StyleGuideApp />
      </ToastProvider>
    </ThemeProvider>
  );
}
