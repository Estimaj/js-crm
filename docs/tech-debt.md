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

### The Lint unit suite of runner shell tests is slow

- **Where**: `tests/Unit/Lint/`, the tests that source `scripts/implement-stack.sh` and run its functions in throwaway git repos (`BrowserCheckTest`, `RoundDecisionTest`, `UiuxDryRunTest` and their neighbours).
- **Shortcut**: The tests start `bash` processes that run the runner's real functions in sandbox repos, against fake `claude`, `gh` and `docker` commands. The suite takes about 5 minutes on a local machine, which is almost all of the roughly 322 s a full PHPUnit run takes, so it is the main reason a full local run is slow. Nothing splits it from the rest of the tests.
- **Why**: The runner is a shell script, and these tests run its real functions, which is the only coverage of how they work together. Nobody has timed the tests one by one yet.
- **Fix**: Time the tests and find the slowest ones. Then cut the setup the slowest ones repeat, and move the suite to its own PHPUnit testsuite so a local run can leave it out. No issue tracks it yet.
