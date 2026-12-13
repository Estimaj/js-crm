import * as Sentry from '@sentry/react';

// Sends browser errors, traces, logs (on by default) and replays to the js-crm-frontend Sentry project.
// With no VITE_SENTRY_DSN the SDK stays off and sends nothing.
Sentry.init({
    dsn: import.meta.env.VITE_SENTRY_DSN,
    environment: import.meta.env.MODE,
    release: import.meta.env.VITE_SENTRY_RELEASE,
    integrations: [Sentry.browserTracingIntegration(), Sentry.replayIntegration()],

    // Every trace in development, a tenth of them in a production build.
    tracesSampleRate: import.meta.env.DEV ? 1.0 : 0.1,
    // Same-origin requests carry trace headers, so a page's trace continues into Laravel.
    tracePropagationTargets: [/^\//, window.location.origin],

    // Replays mask all text and inputs by default. Keep one in ten sessions, and every session with an error.
    replaysSessionSampleRate: 0.1,
    replaysOnErrorSampleRate: 1.0,
});
