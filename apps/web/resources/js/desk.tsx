import { createRoot } from 'react-dom/client';
import { DeskProgram } from './desk/DeskProgram';
import { applyTheme } from './kit/theme';

applyTheme();
const at = document.getElementById('desk');
if (at) createRoot(at).render(<DeskProgram />);
void navigator.serviceWorker?.register('/desk-helper.js', { scope: '/desk' }).catch(() => null);
