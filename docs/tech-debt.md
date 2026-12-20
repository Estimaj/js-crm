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

- **Where**: the `->pause(300)` after `waitFor('#service')` (or `#client`) in `tests/Browser/AppointmentServicePickTest.php`, `tests/Browser/AppointmentServiceSearchTest.php`, `tests/Browser/AppointmentClientSearchTest.php` and `tests/Browser/AppointmentOpenClientHistoryTest.php` (after `waitFor` on the Client link) and `tests/Browser/AppointmentAddServiceFromEditTest.php` (in `openEditDialog`), and `tests/Browser/AppointmentsDayPhoneTest.php` (after the booking, Appointment and Time block dialogs open).
- **Shortcut**: The Appointment dialog animates in, and a click on a field while it is still moving can miss the field. The tests pause for 300 ms instead of waiting on a condition.
- **Why**: Nothing on the page says the animation has ended, and a fixed pause is the shortest thing that works.
- **Fix**: Wait on a condition, such as the dialog having no running animation, in one shared helper that the browser tests call. No issue tracks it yet.

### Browser tests repeat the sign-in steps

- **Where**: `openNewPurchaseForm` in `tests/Browser/PurchaseFormSearchTest.php`, `openNewServiceForm` in `tests/Browser/ServiceFormSearchTest.php`, and the same login steps in `tests/Browser/AppointmentServicePickTest.php`, `tests/Browser/AppointmentClientSearchTest.php`, `tests/Browser/AppointmentServiceSearchTest.php`, `tests/Browser/AppointmentOpenClientHistoryTest.php`, `tests/Browser/AppointmentAddServiceFromEditTest.php` (in `openEditDialog`) `tests/Browser/PageScreenshotsTest.php`, and `signIn` in `tests/Browser/AppointmentsDayPhoneTest.php`, the same login steps in `tests/Browser/ServiceArchiveConfirmationTest.php`, the same login steps in `tests/Browser/ServiceCategoryDeleteRefusalTest.php`, and the same login steps in `tests/Browser/ServiceFiltersTest.php`.
- **Shortcut**: Each test types the testing login into the sign-in screen itself, then visits its own page.
- **Why**: Each test was written on its own and copied the steps of the one before.
- **Fix**: Add one sign-in helper to the `CreatesAppointments` trait and have the browser tests call it. No issue tracks it yet.

### Saving a Service takes no lock on its category

- **Where**: `ServiceCategoryService::delete` in `app/Services/Services/ServiceCategoryService.php`, and `create` and `update` in `app/Services/Services/ServiceDeskService.php`.
- **Shortcut**: Archiving a category checks for active Services and archives it in one transaction that locks the category row. Saving a Service takes no lock on that row, so a Service saved into the category while it is being archived can land after the check and leave an active Service in an archived category.
- **Why**: The window is a few milliseconds in a one-salon install, and locking the category on every Service save is more than #477 set out to change.
- **Fix**: Lock the category row (`lockForUpdate`) in `ServiceDeskService::create` and `update` too, and have them refuse an archived category. No issue tracks it yet.

### Two categories created at once can take the same colour

- **Where**: `ServiceCategoryService::create` and `assignColour` in `app/Services/Services/ServiceCategoryService.php`, and `ServiceCategoryFactory::store`.
- **Shortcut**: `assignColour` reads the colours in use and the category is saved afterwards, with no lock or transaction around the two. Two categories created at the same moment can both read the same free colour and both take it.
- **Why**: The window is a few milliseconds in a one-salon install where one person creates categories by hand, the colour is cosmetic, and a table lock to serialise creates is more than #478 set out to change. The next create prefers the colour the fewest categories use, so a shared colour does not spread.
- **Fix**: Serialise the create, for example a named lock or a lock on a one-row table taken inside a transaction that covers `assignColour` and the save. Or record the race as accepted in the spec. No issue tracks it yet.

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

- **Where**: `digitsOf` and `foldSearch` in `resources/js/lib/option-search.ts` (the picker), and `Phone::normalised` and `PersonName::folded` in `app/Support` (the duplicate check, through `app/Services/Clients/DuplicateClientService.php`). The decision table is `tests/Fixtures/matching-rules.json`. `resources/js/lib/matching-rules.test.ts` checks the picker's column against it, and `tests/Feature/Clients/MatchingRulesTableTest.php` checks the server's column through `POST /clients/duplicate-check`.
- **Shortcut**: The picker and the duplicate check keep their own rules, one in TypeScript and one in PHP, on purpose, and no code is shared between them. The table holds every difference with a reason. The known gaps, where the two sides disagree or agree only by accident: the picker does not strip a typed +351 or 00351 prefix, so `+351 912 345 678` and `00351 912 345 678` do not find the stored `912 345 678`, and `00351 912 345 678` does not find `+351 912 345 678`; the typed `+351` and the stored `00351` forms agree only because the picker sees the same prefix digits in both; the picker keeps ß, ø, ł and Cyrillic letters while the server folds them, so the server matches `Straße Müller` with `Strasse Müller` and the picker does not (the same for `Søren`/`Soren`, `Łukasz`/`Lukasz` and `Иван`/`Ivan`); and for the search `+351` the picker matches every +351 Client, while the server finds no duplicate for it. The known bugs, where the server answers wrongly: `PersonName::folded` drops characters it cannot map, so `王 Silva` and `张 Silva`, and `Ana 💅` and `Ana 💖`, fold to the same name. The other differences in the table are intended: the picker is a substring filter and the duplicate check is an equality test, the server needs nine digits and keeps a bare 351, and the picker treats a search with letters as text only.
- **Why**: The picker needs a substring search and the duplicate check needs an equality test, so one function cannot serve both. The project no longer requires ext-intl, so the server cannot fold accents with `Normalizer` and uses `Str::ascii` instead. Both sides keep only the digits of a phone ([#361](https://github.com/Estimaj/js-crm/issues/361)), so a dot does not stop a phone match on either side. A word does stop a match in the picker: a search with letters is a text search only, so `912345678 (casa)` finds no phone there. Only the server ignores the word.
- **Fix**: Decided: keep both implementations, and record their differences in `tests/Fixtures/matching-rules.json`, which both test suites read. The sides are aligned only when a known-gap row starts to matter. When a fix flips a row's verdict, the two tests fail until the row is updated in the same change, and a known bug is fixed that way too. No issue tracks the known gaps or the known bugs yet.

### TypeScript 6 stays behind the `typescript` name

- **Where**: `package.json` (`typescript` is an alias of `@typescript/typescript6`, and `@typescript/native` is an alias of `typescript` 7), `tsconfig.json`, and the tools that import `typescript`: typescript-eslint (the typed rules in `eslint.config.js`) and `prettier-plugin-organize-imports` (`.prettierrc`).
- **Shortcut**: `npm run typecheck` runs the TypeScript 7 `tsc` from `@typescript/native`. Every tool that needs the compiler API gets TypeScript 6.0 through the `typescript` alias, the setup the TypeScript 7 announcement recommends, because 7.0 ships no programmatic API. `npx tsc6 --noEmit` runs the same check on TypeScript 6.
- **Why**: typescript-eslint 8 declares `typescript <6.1.0`, so a plain `typescript` 7.0.2 failed `npm ci` with ERESOLVE (PR #366), and `prettier-plugin-organize-imports` drives the compiler API.
- **Fix**: Once TypeScript 7.1 and its new API are stable and typescript-eslint's tsgo backend (it needs `@typescript/native` 7.1) is no longer experimental, move `@typescript/native` to 7.1, switch the typed lint to that backend, and make `typescript` plain 7.x again. Remove this entry in that PR. No issue tracks it yet.

### React lint rules are off for React 19 modernisation

- **Where**: `eslint.config.js` (the `@eslint-react` overrides), `resources/js/components/ui/` (the shadcn primitives' `forwardRef`), `resources/js/components/ui/toggle-group.tsx` (`useContext` and `Context.Provider`), the rows of `resources/js/pages/purchases/form.tsx`, `resources/js/pages/services/form.tsx`, `resources/js/pages/reports.tsx`, `resources/js/components/breadcrumbs.tsx` and `resources/js/components/app-topbar.tsx` (array index keys), `resources/js/hooks/use-mobile.tsx`, `resources/js/layouts/app/app-sidebar-layout.tsx` and `resources/js/pages/services/index.tsx` (`setState` in an effect), and `resources/js/hooks/use-initials.tsx` (the `use` prefix on a hook that calls none).
- **Shortcut**: The rules `no-forward-ref`, `no-use-context`, `no-context-provider`, `no-array-index-key`, `set-state-in-effect` and `no-unnecessary-use-prefix` are off in `eslint.config.js`, so the code keeps `forwardRef`, `useContext`, `Context.Provider`, index keys, three effects that sync state, and the `useInitials` name. The `@eslint-react` hook rules are off too, because `eslint-plugin-react-hooks` runs the same checks.
- **Why**: The shadcn primitives are vendored, and React 19 still supports these APIs. The form, report and breadcrumb rows have no ids, and the form lines are controlled by state. Changing them would touch screens or payloads, and the change that turned the rules on was lint hygiene only.
- **Fix**: Move the primitives to ref as a prop and `use()`, give the form and report rows client-side ids, and decide whether the three effects should derive their state. Then turn the rules back on in `eslint.config.js`. Remove this entry in that PR. No issue tracks it yet.

### An `overrides` pin keeps nightly TypeScript 7 builds out of the lock

- **Where**: `package.json` (`overrides`), `package-lock.json`.
- **Shortcut**: `@typescript-eslint/typescript-estree` is overridden to take `@typescript/native` as `npm:typescript@7.0.2`, the same build the root `@typescript/native` resolves to. Nothing selects the native backend, so the override only decides which build npm records for that optional peer.
- **Why**: `@typescript-eslint/typescript-estree` 8.75.0 declares `@typescript/native` as an optional peer whose range starts at `7.1.0-dev.20261009.1`. The stable 7.0.2 is outside it, so without the override npm nested a nightly build under each of four copies of the package: 32 lock entries. The `7.1.0-dev` text still appears once in the lock, as that declared range.
- **Fix**: Drop the `overrides` entry once a typescript-eslint release accepts a stable TypeScript 7 in its peer range. Run `npm dedupe` on Node 22 and check that no `@typescript/native` is installed outside the root. Remove this entry in that PR. No issue tracks it yet.

### The Agenda's Time block shaping sits in the controller

- **Where**: `AppointmentsController::timeBlocks()` in `app/Http/Controllers/AppointmentsController.php`, with `services()`, `date()` and `minutes()` beside it.
- **Shortcut**: The controller clips each Time block to the days it covers, shapes the rows the page reads and maps a timed block that ends at midnight to `end_time` 23:59 on its own day.
- **Why**: The method was already there when #462 added the midnight mapping, and moving it would have widened that ticket past its acceptance criteria.
- **Fix**: Move `timeBlocks()` into a service in `app/Services/Appointments/` beside `GridStartService`, keep `tests/Feature/Appointments/TimeBlocksTest.php` as its tests, and have the controller call it. No issue tracks it yet.
