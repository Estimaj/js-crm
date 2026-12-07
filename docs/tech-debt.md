# Tech debt

Known shortcuts and the format for recording them.

Each entry is a level-three heading with the short title, followed by these lines:

- **Where**: the files or area the shortcut touches.
- **Shortcut**: what was done instead of the proper fix.
- **Why**: the reason it was taken.
- **Fix**: what the proper fix is, and the issue that tracks it if one exists.

Remove the entry in the PR that pays the debt.

## Entries

### Client search rules have no unit tests

- **Where**: `resources/js/lib/client-search.ts` (the Cliente field's search), `resources/js/components/appointments/client-field.tsx` (the list's highlight and the "+ Novo cliente" pick) and `tests/Browser/AppointmentClientSearchTest.php`.
- **Shortcut**: The picker is covered by two browser tests: one (a name part typed, then Enter; then a name with no match, where "+ Novo cliente" is the row Enter picks and opens the new-Client fields filled in; then a digits-only search picks it and fills Telefone), and one that runs only on an empty database, where "+ Novo cliente" opens chosen and a search fills Nome. The phone-digit rule, the word-order rule, the rule that a search mixing letters and digits never matches by phone, and the rule that the list opens on the chosen Client (and returns to it when the search is cleared) have no test. The rule that the list opens with no row highlighted when no Client is chosen has only the Enter guard in the browser test. So do the rules that a search of spaces alone fills nothing into "+ Novo cliente" and that it takes the search without its surrounding spaces as the name.
- **Why**: Issue #323 rules out adding a JavaScript test runner, and the repo has no other test layer for the frontend.
- **Fix**: Give `resources/js` a test layer, which needs its own decision about a runner, then move these rules under test. No issue tracks it yet.

### eslint-plugin-react is forced onto ESLint 10

- **Where**: `package.json` (the `overrides` block), and `eslint.config.js`, which spreads `react.configs.flat.recommended` and `react.configs.flat['jsx-runtime']`. The plugin's rules run on every lint.
- **Shortcut**: An npm override tells npm to resolve `eslint-plugin-react`'s `eslint` peer against the root `eslint` (10.x). The plugin's declared peer range stops at `^9.7`, so the override is a peer-range workaround, not a declared compatibility. Lint passes with the plugin's rules active.
- **Why**: `eslint-plugin-react` 7.37.5, its latest release, declares no ESLint 10 peer, so `npm ci` fails with ERESOLVE without the override.
- **Fix**: Delete the override once a release of `eslint-plugin-react` lists ESLint 10 in its peer range (`npm view eslint-plugin-react peerDependencies`), or drop the plugin if the React rules are no longer needed. No issue tracks it yet.
