import './instrument';

import '../css/app.css';

import { createInertiaApp } from '@inertiajs/react';
import * as Sentry from '@sentry/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { route as routeFn } from 'ziggy-js';
import { trackPageVisits } from './lib/sentry-pages';

declare global {
    const route: typeof routeFn;
}

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) => resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob(['./pages/**/*.tsx', '!./pages/**/*.test.tsx'])),
    setup({ el, App, props }) {
        trackPageVisits(props.initialPage);

        const root = createRoot(el, {
            onUncaughtError: Sentry.reactErrorHandler(),
            onCaughtError: Sentry.reactErrorHandler(),
            onRecoverableError: Sentry.reactErrorHandler(),
        });

        root.render(<App {...props} />);
    },
    progress: {
        color: '#4B5563',
    },
});
