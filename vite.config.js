import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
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
