import { createRoot } from 'react-dom/client';
import { ThemeProvider } from './components/providers/ThemeProvider';
import { ToastProvider } from './components/providers/ToastProvider';
import { StyleGuideApp } from './components/style-guide/StyleGuideApp';

const root = document.getElementById('wpapm-style-guide-root');
if (root) {
  createRoot(root).render(
    <ThemeProvider>
      <ToastProvider>
        <StyleGuideApp />
      </ToastProvider>
    </ThemeProvider>
  );
}
