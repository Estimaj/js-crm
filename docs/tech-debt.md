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
- **Shortcut**: The picker is covered by one browser test (a name part typed, then Enter). The phone-digit rule, the word-order rule, the rule that a search mixing letters and digits never matches by phone, and the rule that the list opens on the chosen Client (and returns to it when the search is cleared) have no test. The rule that the list opens with no row highlighted when no Client is chosen has only the Enter guard in the browser test.
- **Why**: Issue #323 rules out adding a JavaScript test runner, and the repo has no other test layer for the frontend.
- **Fix**: Give `resources/js` a test layer, which needs its own decision about a runner, then move these rules under test. No issue tracks it yet.

### Cliente error stays after a pick

- **Where**: `resources/js/components/appointments/appointment-dialog.tsx` (`pickClient`) and the Cliente field in `resources/js/components/appointments/client-field.tsx`.
- **Shortcut**: Picking a Client or "+ Novo cliente" does not clear the errors the last save left on the Cliente field, so "Escolha um cliente ou indique o nome de um novo." stays on screen until the next save. The base branch's select behaves the same way.
- **Why**: Issue #323 is about the picker. Clearing the dialog's errors on every pick changes behaviour the issue does not ask for.
- **Fix**: Clear the errors a pick resolves, in `pickClient`, under its own issue. No issue tracks it yet.
