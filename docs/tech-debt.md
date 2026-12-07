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

### Duplicate warning has no unit tests

- **Where**: `resources/js/hooks/use-duplicate-client-check.ts` (when a field is checked and which reply is kept), `resources/js/components/duplicate-client-warning.tsx` and the Nome and Telefone hints in `resources/js/pages/clients/form.tsx`.
- **Shortcut**: The hook's rules have no test. A field is checked only when it is left after a change, a reply for a value the field no longer holds is dropped, a failed check shows nothing, and no check runs when the form opens. Nothing tests that a hint gives way to a required error, or that Editar cliente shows no hint. `tests/Feature/Clients/DuplicateClientCheckTest.php` covers the endpoint only.
- **Why**: Issue #323 rules out adding a JavaScript test runner, and the repo has no other test layer for the frontend. Issue #368 checked the form by hand in the browser instead.
- **Fix**: The same as the entry above: give `resources/js` a test layer, then move these rules under test. No issue tracks it yet.

### Name folding in PHP differs from the picker's search

- **Where**: `app/Support/PersonName.php` (the duplicate check's name rule) and `foldSearch` in `resources/js/lib/client-search.ts` (the Cliente field's search).
- **Shortcut**: The duplicate check folds a name with Laravel's `Str::ascii`, which also turns ø, ß, æ and ł into plain letters. `foldSearch` only removes combining accent marks, so it leaves those letters alone. The two rules disagree on them: "Straße" and "strasse" trigger the duplicate warning, but the picker does not find "Straße" when "strasse" is typed.
- **Why**: The duplicate check needs one name rule for both the stored and the typed name, and PHP cannot import the TypeScript. PHP can fold closely to `foldSearch` with `Normalizer` (NFD, then strip the combining marks), but `ext-intl` is not declared in `composer.json`.
- **Fix**: Either declare `ext-intl` and fold with `Normalizer` as above, or move both rules to one place. No issue tracks it yet.
