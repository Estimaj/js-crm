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

- **Where**: `resources/js/lib/client-search.ts` (the Cliente field's search) and `tests/Browser/AppointmentClientSearchTest.php`.
- **Shortcut**: The picker is covered by two browser tests (a name part typed, then a click; then Enter). The phone-digit rule, the word-order rule and the rule that a search mixing letters and digits never matches by phone have no test.
- **Why**: Issue #323 rules out adding a JavaScript test runner, and the repo has no other test layer for the frontend.
- **Fix**: Give `resources/js` a test layer, which needs its own decision about a runner, then move these rules under test. No issue tracks it yet.
