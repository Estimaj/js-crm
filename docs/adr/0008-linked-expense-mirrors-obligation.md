# A linked Expense mirrors its Obligation

An Obligation can have at most one linked Expense, created when the user accepts the prompt. Every save copies the Obligation's description, amount, due date and status onto that Expense (to do means pending, done means paid), and VAT and kind are never copied. We chose this over two independent records that the user would have to reconcile by hand, which is where they drift apart.

Consequences:

- Edits made to those mirrored fields on the Expense in Despesas are overwritten the next time the Obligation is saved.
- Setting the Obligation back to to-do sets its Expense back to pending.
- A paid Expense keeps following the Obligation, so a later correction to the Obligation also corrects the record.
- Clearing the Obligation's amount keeps the Expense's last amount, because an Expense cannot have an empty one.
