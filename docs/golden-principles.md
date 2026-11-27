# Golden principles

The rules every change follows.

1. **Money and quantities are stored in thousandths.** Amounts are integers, never floats. See [ADR 0002](adr/0002-money-and-quantities-in-thousandths.md).
2. **Stock changes only through movements.** Stock on hand is the sum of the ledger, never an edited number. See [ADR 0003](adr/0003-stock-as-movement-ledger.md).
3. **Payments are rows, separate from revenue.** Each payment is its own record. See [ADR 0004](adr/0004-payments-as-rows.md).
4. **One salon, no tenant scoping.** Do not add tenant or salon columns or scopes. See [ADR 0001](adr/0001-single-salon.md).
5. **Shared utilities over hand-rolled helpers.** Look in `app/Support` and `resources/js/lib` before writing a new helper.
6. **Validate at the boundary.** Check input in form requests, so services work with values that are already valid.
7. **Boring, well-known dependencies.** See the dependency choices in [`architecture.md`](architecture.md).
8. **Code is English, UI is Portuguese.** Names in code, routes, URLs, the database and tests are English. Screen text is Portuguese. NIF is the one Portuguese name kept in code. See [ADR 0007](adr/0007-code-is-english-ui-is-portuguese.md).
