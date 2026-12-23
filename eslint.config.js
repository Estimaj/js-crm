import eslintReact from '@eslint-react/eslint-plugin';
import js from '@eslint/js';
import prettier from 'eslint-config-prettier';
import reactHooks from 'eslint-plugin-react-hooks';
import globals from 'globals';
import typescript from 'typescript-eslint';

// Application source that is part of tsconfig.json; only these files get type-aware linting.
const typeCheckedFiles = ['resources/js/**/*.{ts,tsx}'];

/** @type {import('eslint').Linter.Config[]} */
export default [
    js.configs.recommended,
    ...typescript.configs.recommendedTypeChecked,
    {
        files: typeCheckedFiles,
        languageOptions: {
            parserOptions: {
                projectService: true,
                tsconfigRootDir: import.meta.dirname,
            },
        },
    },
    {
        // Config files and resources/js/ssr.jsx are not part of the tsconfig project.
        ...typescript.configs.disableTypeChecked,
        ignores: typeCheckedFiles,
    },
    // React rules from @eslint-react. The preset is an entry of its own, never merged with other settings.
    eslintReact.configs['recommended-type-checked'],
    {
        // Same split as typescript-eslint above: type-aware React rules run only on type-checked files.
        ...eslintReact.configs['disable-type-checked'],
        ignores: typeCheckedFiles,
    },
    {
        // Old react/* rules with no @eslint-react counterpart, so there is nothing to switch off for them:
        // react-in-jsx-scope: the automatic JSX runtime (tsconfig "jsx": "react-jsx") does not need React in scope.
        // prop-types: props are typed with TypeScript.
        // no-unescaped-entities: no @eslint-react rule checks for unescaped entities, and the UI copy is Portuguese with quotes and apostrophes.
        rules: {
            // eslint-plugin-react-hooks, below, runs the same two hook rules; these copies are off so each finding is reported once.
            '@eslint-react/rules-of-hooks': 'off',
            '@eslint-react/exhaustive-deps': 'off',
            // React 19 style nudges. The shadcn/ui toggle-group in components/ui uses useContext and Context.Provider,
            // which React 19 still supports.
            '@eslint-react/no-context-provider': 'off',
            '@eslint-react/no-use-context': 'off',
            // Breadcrumbs, the report and the purchase and service forms have no row ids: their lines are a fixed trail
            // or controlled by state.
            '@eslint-react/no-array-index-key': 'off',
            // These uses sync state from outside React on purpose (the media query, closing the mobile menu on
            // navigation, and the Services search box following the address after Back); moving them changes timing.
            '@eslint-react/set-state-in-effect': 'off',
            // useInitials returns a formatter and calls no hooks; it keeps its name because two screens call it.
            '@eslint-react/no-unnecessary-use-prefix': 'off',
        },
    },
    {
        // Rules the old react/* setup ran that the preset leaves out. Each is on at error, as before.
        rules: {
            '@eslint-react/no-missing-component-display-name': 'error',
            '@eslint-react/dom-no-unsafe-target-blank': 'error',
            '@eslint-react/dom-no-unknown-property': 'error',
        },
    },
    {
        // The preset only warns, which does not fail the lint job. A sync of components/ui must not bring forwardRef back (ADR 0011).
        rules: {
            '@eslint-react/no-forward-ref': 'error',
        },
    },
    {
        languageOptions: {
            globals: {
                ...globals.browser,
            },
        },
    },
    {
        plugins: {
            'react-hooks': reactHooks,
        },
        rules: {
            'react-hooks/rules-of-hooks': 'error',
            'react-hooks/exhaustive-deps': 'warn',
        },
    },
    {
        ignores: ['vendor', 'node_modules', 'public', 'bootstrap/ssr', 'tailwind.config.js', '.claude/worktrees/**', '.runner/**'],
    },
    prettier, // Turn off all rules that might conflict with Prettier
];
