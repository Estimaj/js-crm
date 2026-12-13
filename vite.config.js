import { sentryVitePlugin } from '@sentry/bundler-plugins/vite';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import process from 'node:process';
import { defineConfig } from 'vite';
import { configDefaults } from 'vitest/config';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            ssr: 'resources/js/ssr.jsx',
            refresh: true,
        }),
        react(),
        tailwindcss(),
        // Last, as Sentry asks. With SENTRY_AUTH_TOKEN set (the deploy workflow sets it), the build makes hidden
        // source maps, uploads them to the js-crm-frontend project and deletes them, so none are served.
        // Without the token it does nothing.
        sentryVitePlugin({
            org: 'estima-6n',
            project: 'js-crm-frontend',
            authToken: process.env.SENTRY_AUTH_TOKEN,
            release: { name: process.env.VITE_SENTRY_RELEASE },
            telemetry: false,
        }),
    ],
    server: {
        watch: {
            // The runner's build worktree and state live inside the repo. Vite adds these to its own
            // defaults (.git, node_modules), so the watcher does not walk another full checkout.
            ignored: ['**/.claude/worktrees/**', '**/.runner/**'],
        },
    },
    test: {
        // Worktrees and the runner's build live inside this checkout (ADR 0009), so their copies of the tests are left out.
        exclude: [...configDefaults.exclude, '**/.claude/worktrees/**', '**/.runner/**'],
    },
});
