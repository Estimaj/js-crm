import * as Sentry from '@sentry/react';
import { identifyStaff, readInitialPage } from './lib/sentry-pages';
import { scrubEnvelope, SENSITIVE_PARAMS } from './lib/sentry-scrub';

const initialPage = readInitialPage();

// Sends browser errors, traces, logs (on by default) and replays to the js-crm-frontend Sentry project.
// With no VITE_SENTRY_DSN the SDK stays off and sends nothing.
Sentry.init({
    dsn: import.meta.env.VITE_SENTRY_DSN,
    environment: import.meta.env.MODE,
    release: import.meta.env.VITE_SENTRY_RELEASE,
    integrations: [
        Sentry.browserTracingIntegration({
            // trackPageVisits (app.tsx) starts the navigation spans, once Inertia has said which page it is.
            instrumentNavigation: false,
            beforeStartSpan: (span) => (span.op === 'pageload' && initialPage ? { ...span, name: initialPage.component } : span),
        }),
        // Replays mask all text and inputs by default. `data-page` is the attribute Inertia reads the whole page's data
        // from, so it is masked too. Compression is off so the transport below can read the recording.
        Sentry.replayIntegration({
            maskAttributes: ['title', 'placeholder', 'aria-label', 'data-page'],
            useCompression: false,
        }),
    ],

    // What the SDK collects on its own, kept to the minimum: an unset option here collects everything.
    // The Staff member's id is set below.
    dataCollection: {
        userInfo: false,
        cookies: false,
        httpHeaders: { request: { allow: ['user-agent'] }, response: false },
        httpBodies: [],
        urlQueryParams: { deny: SENSITIVE_PARAMS },
        graphQL: { document: false, variables: false },
        genAI: { inputs: false, outputs: false },
        mcp: { inputs: false, outputs: false },
        databaseQueryData: false,
        queues: false,
        stackFrameVariables: false,
    },

    // Every trace, so that every page visit is counted. One salon is far below the plan's monthly span quota.
    tracesSampleRate: 1.0,
    // Same-origin requests carry trace headers, so a page's trace continues into Laravel.
    tracePropagationTargets: [/^\//, window.location.origin],

    // Keep one in ten sessions, and every session with an error.
    replaysSessionSampleRate: 0.1,
    replaysOnErrorSampleRate: 1.0,

    // The last step before the network, where search text is taken out of everything sent.
    transport: (options) => {
        const transport = Sentry.makeFetchTransport(options);

        return { ...transport, send: (envelope) => transport.send(scrubEnvelope(envelope)) };
    },
});

if (initialPage) {
    identifyStaff(initialPage);
}
