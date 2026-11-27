import { createRoot } from 'react-dom/client';
import { App } from './App';
import '../../css/admin.css';

const adminRoot = document.getElementById('wpapm-admin-root');
if (adminRoot) {
  createRoot(adminRoot).render(<App />);
}
