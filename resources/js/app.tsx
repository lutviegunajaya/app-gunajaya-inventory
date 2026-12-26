import '../css/app.css';

import { createInertiaApp, router } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { route as routeFn } from 'ziggy-js';
import { applyTheme, initializeTheme, type Appearance } from './hooks/use-appearance';

declare global {
    const route: typeof routeFn;
}

const appName = import.meta.env.VITE_APP_NAME || 'GUNAJAYA MEDIA INVENTORY KIT';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) => resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob('./pages/**/*.tsx')),
    setup({ el, App, props }) {
        const root = createRoot(el);

        root.render(<App {...props} />);
    },
    progress: {
        color: '#4B5563',
    },
});

// Clear any legacy localStorage theme and sync theme on every Inertia navigation
initializeTheme();

router.on('navigate', (event) => {
    const user = (event.detail.page.props as { auth?: { user?: { theme?: Appearance } | null } })?.auth?.user;
    applyTheme(user?.theme === 'dark' ? 'dark' : 'light');
});
