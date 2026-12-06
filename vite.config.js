import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';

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
});
