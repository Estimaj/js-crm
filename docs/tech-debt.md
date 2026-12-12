# Tech debt

Known shortcuts and the format for recording them.

Each entry is a level-three heading with the short title, followed by these lines:

- **Where**: the files or area the shortcut touches.
- **Shortcut**: what was done instead of the proper fix.
- **Why**: the reason it was taken.
- **Fix**: what the proper fix is, and the issue that tracks it if one exists.

Remove the entry in the PR that pays the debt.

## Entries

### Browser tests wait out the dialog's animation with a fixed pause

- **Where**: the `->pause(300)` after `waitFor('#service')` (or `#client`) in `tests/Browser/AppointmentServicePickTest.php`, `tests/Browser/AppointmentServiceSearchTest.php` and `tests/Browser/AppointmentClientSearchTest.php`.
- **Shortcut**: The Appointment dialog animates in, and a click on a field while it is still moving can miss the field. The tests pause for 300 ms instead of waiting on a condition.
- **Why**: Nothing on the page says the animation has ended, and a fixed pause is the shortest thing that works.
- **Fix**: Wait on a condition, such as the dialog having no running animation, in one shared helper that the browser tests call. No issue tracks it yet.

### Browser tests repeat the sign-in steps

- **Where**: `openNewPurchaseForm` in `tests/Browser/PurchaseFormSearchTest.php`, `openNewServiceForm` in `tests/Browser/ServiceFormSearchTest.php`, and the same login steps in `tests/Browser/AppointmentServicePickTest.php`, `tests/Browser/AppointmentClientSearchTest.php`, `tests/Browser/AppointmentServiceSearchTest.php` and `tests/Browser/PageScreenshotsTest.php`.
- **Shortcut**: Each test types the testing login into the sign-in screen itself, then visits its own page.
- **Why**: Each test was written on its own and copied the steps of the one before.
- **Fix**: Add one sign-in helper to the `CreatesAppointments` trait and have the browser tests call it. No issue tracks it yet.

### Client search rules have no unit tests

- **Where**: `resources/js/lib/option-search.ts` (the shared select's matching, with the phone-digit rule), `resources/js/components/searchable-select.tsx` (the list's highlight and the keyboard), `resources/js/components/appointments/client-field.tsx` (the Cliente field's "+ Novo cliente" pick), `resources/js/components/appointments/appointment-dialog.tsx` (`pickNewClient`, which fills Telefone or Nome from the search text) and `tests/Browser/AppointmentClientSearchTest.php`.
- **Shortcut**: The picker is covered by two browser tests: one (a name part typed, then Enter; then a name with no match, where "+ Novo cliente" is the row Enter picks and opens the new-Client fields filled in; then a digits-only search picks it and fills Telefone), and one that runs only on an empty database, where "+ Novo cliente" opens chosen and a search fills Nome. The phone-digit rule, the word-order rule and the rule that a search mixing letters and digits never matches by phone are unit-tested in `resources/js/lib/option-search.test.ts`. The fill rules of `pickNewClient` are unit-tested in `resources/js/components/appointments/appointment-dialog.test.tsx`: a name search fills Nome, a phone search fills Telefone and keeps Nome, a search that mixes letters and digits fills Nome, and a re-pick keeps what staff typed. The same file tests that a Client pick (`pickClient`) clears both fields. The Cliente field's highlight and filter rules are unit-tested in `resources/js/components/appointments/client-field.test.tsx`: the list opens on "+ Novo cliente" when it is the chosen value, otherwise on the chosen Client (and returns to it when the search is cleared), or on no row when none is chosen; once staff type, the highlight rests on the first match, or on "+ Novo cliente" when none matches; the arrow keys reach "+ Novo cliente"; and the filter ignores accents and phone punctuation. The rules that a search of spaces alone fills nothing into "+ Novo cliente" and that it takes the search without its surrounding spaces as the name have no test.
- **Why**: Issue #323's acceptance criteria ruled out a JavaScript test runner, and the repo had no other test layer for the frontend. Vitest is now that layer, as [ADR 0010](adr/0010-frontend-tests-run-on-vitest.md) records.
- **Fix**: Move the rules that are still untested under test on the Vitest layer in [ADR 0010](adr/0010-frontend-tests-run-on-vitest.md), with jsdom for the components. [#413](https://github.com/Estimaj/js-crm/issues/413) tracks a bug in the keyboard highlight of a reopened Cliente list. That is a product fix and not a test, so no issue tracks the missing tests yet.

### Duplicate warning components have no unit tests

- **Where**: `resources/js/components/duplicate-client-warning.tsx`, the Nome and Telefone hints in `resources/js/pages/clients/form.tsx`, the new-Client fields in `resources/js/components/appointments/client-field.tsx`, and the dialog that sets their values and calls `resetTo` in `resources/js/components/appointments/appointment-dialog.tsx`.
- **Shortcut**: The hook's rules are unit-tested in `resources/js/hooks/use-duplicate-client-check.test.ts`, but the screens that use it are not. `resources/js/components/appointments/appointment-dialog.test.tsx` tests the `resetTo` call for a "+ Novo cliente" pick: no warning after an existing Client was picked, and no check for a Nome the search filled. The `resetTo` call in a Client pick has no test: staff cannot see its effect, because the warning shows only while "+ Novo cliente" is chosen and every way back to that row calls `resetTo` again. Nothing tests that the Appointment that "+ Adicionar serviço" books next clears them, that a hint gives way to a required error, or that Editar cliente sends its own id with each check so its own values never warn. `tests/Feature/Clients/DuplicateClientCheckTest.php` covers the endpoint only.
- **Why**: Issue #323's acceptance criteria ruled out a JavaScript test runner, and the repo had no other test layer for the frontend. Vitest is now that layer, as [ADR 0010](adr/0010-frontend-tests-run-on-vitest.md) records. Issue #368's acceptance criteria ask for a hand check in the browser instead.
- **Fix**: The same as the entry above: move these rules under test on the Vitest layer in [ADR 0010](adr/0010-frontend-tests-run-on-vitest.md), with jsdom for the components. No issue tracks it yet.

### Matching rules are written twice

- **Where**: `digitsOf` and `foldSearch` in `resources/js/lib/option-search.ts` (the shared searchable select), and `Phone::normalised` and `PersonName::folded` in `app/Support` (the duplicate check).
- **Shortcut**: Each pair holds the same idea under a different rule. The server strips an explicit +351 or 00351 prefix from a phone and the picker does not. The server folds names with `Str::ascii`, which also spells out letters such as ß as ss, and the picker only strips accents. Nothing ties the pairs together.
- **Why**: The picker needs a substring search and the duplicate check needs an equality test, so one function cannot serve both without changing one of them. Both keep only the digits of a phone, as issue #361's matching rules say, so a dot or a word does not stop a match.
- **Fix**: Decide whether the picker should drop the prefix, and whether ß should fold to ss, too. Then keep one shared rule for each concept, or record the differences as the intended behaviour here.

### The Lint unit suite of runner shell tests is slow

- **Where**: `tests/Unit/Lint/`, the tests that source `scripts/implement-stack.sh` and run its functions in throwaway git repos (`BrowserCheckTest`, `RoundDecisionTest`, `UiuxDryRunTest` and their neighbours).
- **Shortcut**: The tests start `bash` processes that run the runner's real functions in sandbox repos, against fake `claude`, `gh` and `docker` commands. The suite takes about 5 minutes on a local machine, which is almost all of the roughly 322 s a full PHPUnit run takes, so it is the main reason a full local run is slow. Nothing splits it from the rest of the tests.
- **Why**: The runner is a shell script, and these tests run its real functions, which is the only coverage of how they work together. Nobody has timed the tests one by one yet.
- **Fix**: Time the tests and find the slowest ones. Then cut the setup the slowest ones repeat, and move the suite to its own PHPUnit testsuite so a local run can leave it out. No issue tracks it yet.

### Ticking Dia inteiro keeps a typed end time in what the Time block dialog sends

- **Where**: `resources/js/components/appointments/time-block-dialog.tsx`, the `all_day` checkbox, and `resources/js/components/appointments/time-block-dialog.test.tsx`.
- **Shortcut**: The checkbox only hides the Início and Fim fields. A person who types a Fim on a new block and then ticks Dia inteiro still sends that end time with `all_day: true`. The server ignores it for an all-day block, so nothing is saved wrong. The tests cover a new or existing all-day block that was never given a Fim, and do not cover this path.
- **Why**: Issue #400 is test-only, so it could not change the dialog.
- **Fix**: Clear `end_time` when Dia inteiro is ticked, then add a test that types a Fim, ticks Dia inteiro and expects an empty end time. No issue tracks it yet.
