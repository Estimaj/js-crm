---
covers:
    - lint/PHPStan/**
    - phpstan.neon
    - app/Providers/**
    - routes/**
---

# Architecture

How the app is laid out: layers, areas and how requests flow.

js-crm is a Laravel app with an Inertia and React frontend. It serves one salon ([ADR 0001](adr/0001-single-salon.md)).

## Layers

Backend, under `app/`:

| Layer       | Folder                 | Holds                                                                    |
| ----------- | ---------------------- | ------------------------------------------------------------------------ |
| Controllers | `app/Http/Controllers` | HTTP work only: read the request, call a service, return a page, or JSON |
| Requests    | `app/Http/Requests`    | Validation at the boundary                                               |
| Middleware  | `app/Http/Middleware`  | Cross-cutting request handling                                           |
| Services    | `app/Services/<Area>`  | Business rules, queries and writes, on plain values                      |
| Policies    | `app/Policies`         | Access decisions from the model                                          |
| Models      | `app/Models`           | Relations and casts                                                      |
| Rules       | `app/Rules`            | Validation rules that check one value                                    |
| Concerns    | `app/Concerns`         | Traits that share behaviour                                              |
| Enums       | `app/Enums`            | Values and their labels                                                  |
| Support     | `app/Support`          | Standalone helpers that import no models, services, policies or HTTP     |
| Contracts   | `app/Contracts`        | Interfaces that describe a shape only (created when first needed)        |
| Providers   | `app/Providers`        | Service container and framework bootstrapping                            |
| Console     | `app/Console/Review`   | The `review:` commands, registered only in local and testing             |

Frontend, under `resources/js`: `pages` (one per Inertia route), `components`, `layouts`, `hooks`, `lib` and `types`.

Service areas are the folders under `app/Services`: Activity, Appointments, Business, Clients, Dashboard, Payments, Services and Stock. Business holds the NEGÓCIO modules: Finance, Obligations and Reports. The `ExpensesService` there records, edits, marks paid and deletes Expenses, and `ExpensesController` only calls it. The `ObligationsService` keeps the Obligation reminders, orders them and works out each one's tone from its status and due date (the one place the Dashboard reuses); `ObligationsController` only calls it. When an Obligation is saved with an amount, `ObligationRequest` carries the optional offer and `ObligationsService` creates the linked Expense (the Despesa associada) through `ExpensesService` in the same transaction. The same offer can arrive on the mark-done action: `ObligationDoneRequest` carries it, and `ObligationsService::markDone` creates a paid Linked expense, dated on the due date, when the Obligation has an amount and none yet (the user can skip it). Deleting an Obligation, or clearing its amount, while it has a Linked expense asks first (`DeleteLinkedExpenseDialog`): `ObligationRequest` and `ObligationDeleteRequest` carry the answer `delete_expense`, and `ObligationsService` deletes the Expense in the same transaction only when it is true (on a save, only when the amount was cleared); keep is the default. Every later save of that Obligation mirrors its description, amount, due date and status onto the Expense, and never its VAT or kind. Because of that new dependency, `DashboardService` resolves `ObligationsService` from the container instead of calling `new`. The `BalanceService` also builds the Reports report (paid Expenses grouped by kind, the confirmed Purchases' total and the partial flag); `ReportsController` only formats it with each line's share of faturação. `BalanceService::servicesByCategory` totals the Completed Appointments per Service category for the Serviços section (revenue, Visit cost and Visit margin; the cost is rounded to the cent per Service in the service, the margin is revenue minus that rounded cost, and each category carries its Service rows, which add up to it). Use the terms in [`GLOSSARY.md`](../GLOSSARY.md) for names inside them.

The Clients area uses English names (ADR 0007). `ClientsController` serves the list and the create, edit and archive pages at `/clients`, and its `show` action renders the client history page, the React page `clients/history`, at `/clients/{client}`. `ClientFilesController` serves a client's files at `/clients/{client}/files`, under the route names `clients.files.store`, `clients.files.show` and `clients.files.destroy`. The history figures come from `ClientFiguresService::historyFigures()` and each history row from `AppointmentRowService::historyRow()`. The Client form's duplicate warning posts to `ClientsController::duplicateCheck` at `POST /clients/duplicate-check` (route name `clients.duplicate-check`), and `DuplicateClientService` answers with two JSON flags, one for the name and one for the phone, and never says which Client matched. The new-Client fields of the appointment dialog use the same check and endpoint. The old Portuguese addresses do not redirect. Its tests live in `tests/Feature/Clients`, with the history tests in `ClientHistoryTest`.

The Stock area uses English names too (ADR 0007). `ProductsController` serves the product pages at `/products`, with the product's movements and cost history on `/products/{product}` (the React page `products/show`). `StockMovementsController` records a movement at `/products/{product}/movements` and reverses one at `/products/{product}/movements/{movement}/reverse`, under the route names `products.movements.store` and `products.movements.reverse`. `PurchasesController` serves the purchase pages at `/purchases`, confirms a purchase at `/purchases/{purchase}/confirm` and filters the list through the `status` query name. `SuppliersController` serves the supplier pages at `/suppliers`, and a supplier's link to a new purchase opens `/purchases/create?supplier={id}`. The header tabs keep their Portuguese labels (Produtos, Compras) and open the renamed pages. The old Portuguese addresses do not redirect. Its tests live in `tests/Feature/Products`, `tests/Feature/Purchases` and `tests/Feature/Suppliers`.

The Services area uses English names too (ADR 0007). `ServicesController` serves the services and prices pages at `/services`, with the create, edit and archive pages under it, as the React pages `services/index` and `services/form`, under the route names `services.*`. The sidebar title stays Portuguese (Serviços e preços) and opens `/services`. The list takes a `category` query name that narrows it to one active Service category, and a `search` query name that keeps the Services whose name contains the text, ignoring case; the two combine, and both live in the address. An archived or unknown `category` shows every Service. A searchable select above the list offers "Todas" and the active categories, and `ServiceFiguresService::rows` builds the filtered, name-sorted list. The old Portuguese address does not redirect. `ServiceCategoriesController` serves the categories page at `/service-categories` (the React page `service-categories/index`), with the create action at `POST /service-categories`, the rename at `PUT /service-categories/{category}` and the delete at `DELETE /service-categories/{category}`, under the route names `service-categories.index`, `service-categories.store`, `service-categories.update` and `service-categories.destroy`. The delete is refused for a category with any active Service, by `ServiceCategoryService::delete`, which checks inside a transaction that locks the category row and throws a `ValidationException`: it redirects back with a `category` error, `Não é possível apagar "{categoria}": tem {n} serviços ativos.` (`tem 1 serviço ativo.` for one), which the page shows on that category's row. Otherwise it removes a category that no Service (archived or not) and no Appointment (any status) holds, and archives one that only archived Services or Appointments hold, flashing a `notice` the page shows (shared as `flash.notice`). An archived category leaves the Service form's select, while its Services and Appointments keep it. Its restore is `POST /service-categories/{category}/restore` (route name `service-categories.restore`), which also binds archived categories and is refused while an active category has the same name. The services page header links to it under the Portuguese label Categorias. There is no action that moves Services between categories: a Service changes category on its own form. Each category has a `background_colour` and a `text_colour` (hex), both required. `ServiceCategoryService` assigns them when a category is created (`create` for the form, `assignColour` for `ServiceCategoryFactory`, which the seeders use), from the 40-colour palette in `App\Support\CategoryPalette`: the first colour in palette order that no category uses, archived ones included, and once all 40 are used the colour the fewest categories use, ties to the earlier one. `CategoryPalette::next` is that rule, on plain values. The stored hex values are copied, so changing the palette never recolours a category, and the backfill migration keeps its own frozen copy of the palette for the same reason. Renaming or restoring leaves the colour alone. The services list sends each row `category_name`, `category_background` and `category_text`, and the page holds no palette. A Service has an optional `description` (text, up to 5000 characters, trimmed, a blank one stored as null) that `ServiceRequest` validates and the form saves; the list does not show it yet. Its tests live in `tests/Feature/Services`.

The Appointments area uses English names too (ADR 0007). `AppointmentsController` serves the appointments page at `/appointments` (the React page `appointments/index`), with booking at `POST /appointments`, a change at `/appointments/{appointment}` and the status action at `/appointments/{appointment}/status`. Payments sit under `/appointments/{appointment}/payments/{payment}` and Time blocks under `/appointments/time-blocks/{timeBlock}`, with the route names `appointments.index`, `appointments.status`, `appointments.payments.store` and `appointments.time-blocks.store`. The `AppointmentView` enum holds the Day and Week views, and `AppointmentRowService::gridRow` shapes a grid row. `AppointmentsController` also sends `grey_ranges` (from `GreyTimeService`): per shown day, the minute ranges outside Client hours, or the whole day when the salon is closed. The page only paints them, and an Appointment can still be made in them. It also sends `grid_start` (from `GridStartService`): the minute where the grid starts, the earlier of the morning opening and the earliest counted item on the shown days. A counted item is any Appointment of the Staff member, whatever its status, or a timed Time block; an all-day block, or a part lasting 24 hours, does not count. The week view has one start for all seven days, and the grid always ends at midnight. The Dashboard's new-appointment link opens `/appointments?new=1`. The sidebar title stays Agenda. The old `/agenda` addresses do not redirect. Its tests live in `tests/Feature/Appointments`.

The Configuration page uses English names too (ADR 0007). `ConfigurationController` serves the page that shows and saves the Hourly rate at `/configuration` (the React page `configuration`), under the route names `configuration.edit` and `configuration.update`. The Client hours are saved by their own form at `PUT /configuration/client-hours` (route name `configuration.client-hours.update`, `ClientHoursUpdateRequest`), so saving one setting never touches the other. They live on the single `settings` row: four `HH:MM` text columns and an `operating_<weekday>` flag per day, with the first-run hours as column defaults. The sidebar title stays Definições and the page header links to `/configuration`. The old `/definicoes` address does not redirect. Its tests live in `tests/Feature/Configuration`.

The NEGÓCIO pages use English names too (ADR 0007). `FinanceController` serves the Finance page at `/finance` (the React page `finance`, route name `finance`), with expenses at `/finance/expenses` and `/finance/expenses/{expense}` (plus `/pay`), under the route names `finance.expenses.store`, `finance.expenses.update`, `finance.expenses.pay` and `finance.expenses.destroy`. The index action of `ObligationsController` serves the Obligations page at `/obligations` (the React page `obligations`, route name `obligations.index`), and its add, edit, mark-done (`/obligations/{obligation}/done`) and remove actions sit at the same address, under `obligations.store`, `obligations.update`, `obligations.done` and `obligations.destroy`. `ReportsController` serves the Reports page at `/reports` (the React page `reports`, route name `reports`). The sidebar titles stay Financeiro, Obrigações and Relatórios. The old Portuguese addresses do not redirect. Their tests live in `tests/Feature/Finance`, `tests/Feature/Obligations` and `tests/Feature/Reports`.

## Dependency direction

Dependencies point down this list. A layer may import the layers below it and never the ones above.

1. Controllers and requests (HTTP)
2. Services
3. Policies, rules, concerns and models
4. Support and enums (support may import enums, enums never import support)

Services never import HTTP classes (`App\Http`, `Illuminate\Http`, `Inertia`). Support helpers import no models, services, policies or HTTP classes. Enums import no models, services, support or HTTP classes. PHPStan enforces this ([ADR 0006](adr/0006-structure-enforced-by-phpstan.md)). The exact tables are in `lint/PHPStan/Structure.php`. Every service already ends in `Service`, so `phpstan.neon` has no baseline: a violation fails the analysis.

## Where new code goes

- A business rule goes in a service in the matching area, and its class name ends in `Service` (the check is case-sensitive). Money, stock and payment rules follow [ADR 0002](adr/0002-money-and-quantities-in-thousandths.md), [ADR 0003](adr/0003-stock-as-movement-ledger.md) and [ADR 0004](adr/0004-payments-as-rows.md).
- Request validation goes in a form request.
- Row locks and database transactions go in a service, next to the write they guard. The one exception is `review:create`, which opens a transaction itself so a failed factory leaves nothing written.
- A pure helper that needs no models or services goes in `app/Support`.
- A page goes in `resources/js/pages`, and what several pages share goes in `components`, `hooks` or `lib`.

## How a request flows

Route, middleware, controller, form request, service, then an Inertia response that renders a React page. A write may end in a redirect back to the page instead, and a check that a page calls in place, such as the Client form's duplicate check, returns JSON. The root `/` is also a closure in `routes/web.php` with no controller or page: it sends signed-in users to the dashboard and everyone else to the login page.

## Activity entries

Every request a Staff member makes is stored as an Activity entry ([ADR 0012](adr/0012-activity-entries-in-our-database.md)), in the `activity_entries` table. There is no screen: the maintainer reads the table in the database. A request is stored only when a Staff member is signed in before or after it is handled, so a successful sign-in and a sign-out are stored and nothing from someone not signed in is. Addresses the app does not have and the health check `/up` are outside the `web` group, so they are never stored.

- `RecordActivity`, a middleware on the `web` group, reads the request and the response. Its place in the priority list is right after `StartSession`, so it also sees what the CSRF check and the rate limiters answer. It reads the input before the controller runs, and writes the entry after the response is sent.
- The output depends on the response: an Inertia page gives its component and props (without the shared `name` and `quote`), JSON gives its body, a redirect gives its target, validation errors and flash messages, a download gives the file's name, type and size, and a status of 400 or more gives nothing. Uploads appear in the input as name, type and size. No cookie and no header but the browser string is stored.
- `ActivityEntryService` (`app/Services/Activity`) writes the `ActivityEntry`. `App\Support\ActivityBody` is the one rule for input and output: mask the secret fields and the password reset token (both lists come from `SentryScrubber`), trim every list to 50 entries with the total noted, and cut at 64 KB. `trimmed` and `truncated` mark an entry that lost something.
- A failure is reported to Sentry and never changes the response. `ACTIVITY_LOG_ENABLED=false` turns recording off (`config/activity.php`).
- Entries are kept for 30 days. `ActivityEntry` is prunable, and `routes/console.php` schedules `model:prune` for it daily.
- The IP address is the visitor's. `bootstrap/app.php` trusts Cloudflare's ranges (`App\Support\CloudflareRanges`) as proxies, for `X-Forwarded-For` only, so `$request->ip()` is the visitor's everywhere, the sign-in limits included.
- Links prefetch on hover, so a row can be a page that was only hovered over, not clicked. The log can show a visit that did not happen.

The ready-made queries are in [`deployment.md`](deployment.md#queries).

## Sign-in protection

`LoginRequest` counts failed sign-ins three ways: per email and IP, per IP and per account (per email when no account has it). Anyone who knows an email can fill the hourly count, so a browser that has signed in to the account, or reset its password, carries a cookie that lets it past that count (`App\Support\SignInThrottle`). The forgot-password and reset-password posts carry the `throttle:forgot-password` and `throttle:reset-password` limiters, defined in `AppServiceProvider`, which count by IP. `NewPasswordController` answers an unknown email as it answers a bad token, so the form does not tell which emails have an account.

## Monitoring

Both sides report errors, traces and logs to Sentry. The server adds the signed-in Staff member's id in `AppServiceProvider` and removes it on sign-out. The browser does the same from the page's props, and names each visit by its Inertia page (`resources/js/lib/sentry-pages.ts`). What is sent and what is filtered out is in [`deployment.md`](deployment.md#what-sentry-receives).

## Dependency choices

- Choose boring, well-known dependencies. Prefer what Laravel and React already ship.
- Reach for a shared helper in `app/Support` or `resources/js/lib` before adding a library.
- Add a new library only when no existing helper fits, and say why in the PR.
