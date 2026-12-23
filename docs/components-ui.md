# Syncing components/ui with upstream

`resources/js/components/ui` holds shadcn/ui primitives that the project copied in and edits in place. They track the `radix-vega` style named in `components.json` ([ADR 0011](adr/0011-components-ui-tracks-radix-vega.md)). This page is how to bring a primitive up to date with upstream without losing local edits.

## Rules

- Never write upstream into the tree. Do not run `shadcn add --overwrite` or `shadcn add -y`: both replace files without showing a diff.
- Sync one component at a time, and review every hunk before it lands.

## 1. Fetch upstream into a scratch folder

Run these from the repo root. They print or download and write nothing under `resources/`:

- `npx shadcn add <component> --dry-run --view resources/js/components/ui/<component>.tsx` prints the upstream file as the CLI would write it, with its imports, icons and `'use client'` already resolved for this project. Save that output in a scratch folder outside the repo.
- `npx shadcn add <component> --dry-run --diff resources/js/components/ui/<component>.tsx` prints a quick diff against the file in the tree. The CLI rewrites our side before diffing, so use the next step for the review itself.
- The raw registry JSON (`https://ui.shadcn.com/r/styles/radix-vega/<component>.json`) still holds the CLI's placeholders (`IconPlaceholder`, `cn`, `@/registry/...`). Prefer the dry run.

## 2. Compare like with like

1. In the upstream copy, change `from 'radix-ui'` imports to the `@radix-ui/react-*` form the project uses (`import * as DialogPrimitive from '@radix-ui/react-dialog'`), and `from "cn"` to `from '@/lib/utils'`.
2. Copy the tree's file next to it. `.prettierignore` skips `components/ui`, so format both copies in the scratch folder with `npx prettier --config .prettierrc --write <scratch folder>`. The Tailwind plugin sorts classes, so class-order changes drop out.
3. Diff the two formatted copies. For a three-way view, also fetch the version the tree was last synced from, so you can tell a local edit from an upstream change.

## 3. Mark every hunk in the pull request

Each hunk is **keep**, **take upstream** or **drop**:

- **Keep:** design tokens, sizes, colours, Portuguese strings ([ADR 0007](adr/0007-code-is-english-ui-is-portuguese.md)), behaviour changes, the `@radix-ui/react-*` import lines, and local comments that explain a choice. The positioning defaults in ADR 0011 are kept too.
- **Take upstream:** bug fixes, accessibility changes, and upstream code on lines we never edited. A local edit that only translated Tailwind 3 syntax (`outline-none` to `outline-hidden`, `data-[disabled]:` to `data-disabled:`) is superseded when upstream already uses Tailwind 4 syntax.
- **Drop:** `'use client'` lines (`components.json` sets `"rsc": false`) and class-order-only changes.

When upstream starts using a variant or utility that `resources/css/app.css` does not define, say so in the pull request: adding it is a style change.

## 4. Check

- `grep -r forwardRef resources/js/components/ui` prints nothing.
- `npm run typecheck`, `npm run lint` (0 errors), `npm run test` and `npm run format:check` pass. The tests in `resources/js/components/ui-refs/` check that a `ref` reaches the DOM node in each portal or popper primitive.
- Screenshot the pages and open states that issue [Estimaj/js-crm#499](https://github.com/Estimaj/js-crm/issues/499) lists, before and after the sync. Use 1280×800 and 390×844, with the demo data from `php artisan review:reset demo` (local and testing only). Wait 1000 ms after opening a popup. The screenshot harness lives outside the repo, and screenshots never go into it. List every difference in the pull request for approval.
- A caller that overrides a prefixed upstream class needs the same prefix (see ADR 0011).
