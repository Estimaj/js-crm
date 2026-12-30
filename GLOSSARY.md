# js-crm

js-crm is a CRM for a single salon. It is the internal tool the salon's staff use to manage their clients. The app speaks European Portuguese, so each term gives the Portuguese word the app uses.

## Language

**Salon**:
The business that uses js-crm. The app serves exactly one salon, so there is no salon selection or tenant scoping.
_Avoid_: Tenant, branch, location, account

### People

**Staff member**:
A person who logs into js-crm to work at the salon. Every staff member is a login account and has the same permissions as every other staff member.
_Avoid_: Employee, user, professional, stylist
_Portuguese_: Profissional

**Client**:
A person the salon serves. Only the name is required, and two clients may share a name.
_Avoid_: Customer, patient, guest
_Portuguese_: Cliente

**Client history**:
A Client's history at the salon: their visits, colour formulas, notes and attached files.
_Avoid_: Client file, Profile, record
_Portuguese_: Ficha de cliente

### Activity

**Activity entry**:
A record of one request a Staff member made to js-crm and the answer it got. Everything a Staff member requests is recorded, including a successful sign-in and the sign-out. Nothing from someone who is not signed in is recorded, such as a failed sign-in. It shows what was sent and returned, not what a record held before.
_Avoid_: Audit log, movement, history

### Appointments

**Appointment**:
A booking of one Service for one Client with one Staff member at a set time. An Appointment is Pending (booked by the salon but not yet confirmed by the Client), Confirmed, Completed, Cancelled or No-show. Appointments may overlap, including for the same Staff member.
_Avoid_: Booking, reservation, event, session
_Portuguese_: Marcação (Pendente, Confirmada, Realizada, Cancelada, Faltou)

**Visit**:
A Completed Appointment. A Client's visit history is the list of their Completed Appointments.
_Avoid_: Attendance, session
_Portuguese_: Visita

**Returning client**:
Of the Clients with a Visit in the last 90 days, one who also had an earlier Visit.
_Avoid_: Loyal client, repeat customer
_Portuguese_: Cliente recorrente

**Time block**:
A period when a Staff member is unavailable for Appointments, for reasons such as training, medical appointments or personal matters. It is internal to the salon and is not an Appointment.
_Avoid_: Blocked appointment, lock, unavailability
_Portuguese_: Bloqueio de horário

**Client hours**:
The hours the salon serves Clients, set once on the Definições page and the same for every Staff member. They hold a morning opening time, a lunch start, a lunch end and a closing time, kept to the minute, and a flag for each weekday saying whether the salon operates that day. The same four times apply to every operating day. Changing them never moves, cancels or re-validates existing Appointments or Time blocks.
_Avoid_: Opening hours, business hours, working hours, shifts
_Portuguese_: Horário de atendimento

### Services

**Service**:
A treatment the salon offers, such as a haircut or a colour. Each Appointment has exactly one Service.
_Avoid_: Treatment, procedure
_Portuguese_: Serviço

**Service category**:
A grouping of Services for reporting, such as cuts or colours. Each Service has exactly one. Each Appointment copies its Service's category when it is booked, and again when its Service changes. Categories are flat for now. Each category is given a background colour and a text colour from the Category palette when it is created. Staff never choose them, and renaming or restoring keeps them. On the Serviços e preços page, the category's name shows above each Service's name, and its background colour fills the band at the top of every card for a Service in it.
_Avoid_: Type, group, family
_Portuguese_: Categoria de serviço

**Active Service**:
A Service that is not Archived. Only active Services stop their Service category from being removed.
_Portuguese_: Serviço ativo

**Archived**:
A Service or Service category taken off the lists, with its links and history kept. Restoring it brings it back.
_Avoid_: Deleted, inactive
_Portuguese_: Arquivado

**Category colour**:
The background and text colour, as hex values, that a Service category is given once, when it is created. Staff never choose it, and renaming or restoring keeps it. It is not the Colour formula.

**Category palette**:
The fixed list of 40 colours, in ten families of four shades (base, deep, light and dark), in assignment order, that a new Service category takes its colour from. An archived category's colour still counts as in use when the next colour is picked. In code, it is `CategoryPalette`.

**Colour formula**:
A special note on an Appointment, with the products and amounts used in a colouring. Some Services use it, and their card on the Serviços e preços page is marked with a droplet in its band.
_Avoid_: Recipe, mix
_Portuguese_: Fórmula de cor

**Client colour formula**:
The colour formula a Client currently has. It comes from the most recent Completed Appointment that changed it, and a new Appointment starts with it.
_Avoid_: Current recipe, saved formula

### Stock

**Product**:
An item the salon buys and uses in its Services, such as colour or shampoo.
_Avoid_: Item, material, supply
_Portuguese_: Produto

**Stock movement**:
A recorded change to a Product's stock: an inbound (goods received in a Purchase), an outbound (goods used in a Completed Appointment) or a manual adjustment.
_Avoid_: Transaction, log entry
_Portuguese_: Movimento de stock

**Reversal**:
A Stock movement that cancels an earlier one. It is linked to the original, which is never changed.
_Avoid_: Correction, undo
_Portuguese_: Reversão

**Supplier**:
A business the salon buys Products from.
_Avoid_: Vendor, provider
_Portuguese_: Fornecedor

**Purchase**:
A delivery of Products from one Supplier, recorded with the units received and the total paid for each Product. A Purchase is reviewed before its Products enter stock. Deleting a confirmed Purchase reverses the stock it added. Confirmed Purchases are already paid and count, on their purchase date, among the salon's expenses (_Despesas_) together with paid Expenses.
_Avoid_: Order, bill
_Portuguese_: Compra

### Payments

**Payment**:
An amount a Client pays towards an Appointment, with its method (cash, card, bank transfer or other) and the date it was received. An Appointment may have several Payments, for example a partial payment and then the rest.
_Avoid_: Charge, transaction, receipt
_Portuguese_: Pagamento

**Outstanding balance**:
The price of an Appointment minus the Payments made towards it.
_Avoid_: Debt, due amount

**Revenue**:
The price of Completed Appointments, counted when they are completed, whether or not they have been paid. It is not the same as the Payments received.
_Avoid_: Income, takings

### Costs

**Hourly rate**:
The salon's labour cost per hour, set once in the configuration. Each Appointment keeps the hourly rate that applied when it was created.
_Avoid_: Wage, pay rate

**Cost history**:
The unit costs a Product was bought for over time, taken from its Purchases.
_Avoid_: Price history

**Product cost**:
The full cost of one package of a Product, such as 6 ml for 6 €, set by the salon. Its cost per unit is the package cost divided by the package content.
_Avoid_: Buying cost, price

**Service cost**:
The estimated cost of one Service: the Product cost of each Product it uses, for the quantity it uses, plus its duration at the Hourly rate.
_Avoid_: Service price, material cost

**Estimated margin**:
A Service's price minus its Service cost.
_Avoid_: Profit, markup

**Visit cost**:
What a Visit cost to deliver: its duration at the Hourly rate the Appointment kept, plus the cost of the stock its completion used (net of Reversals). Visit margin is its price minus its Visit cost.
_Avoid_: Actual cost, visit expense
_Portuguese_: Custo da visita

**Visit margin**:
What a Visit earned after its costs: its price, minus its duration at the Hourly rate the Appointment kept, minus the cost of the stock its completion used (net of Reversals). Unlike the Estimated margin, it uses the costs that applied to that Visit.
_Avoid_: Profit, takings
_Portuguese_: Margem da visita

### Expenses

**Expense**:
A cost the salon records that is not a Purchase, such as rent or software, either by hand or as an Obligation's **Linked expense**, with a description, amount, date, VAT rate (23% or 0%), kind (fixed, variable or other) and status (paid or pending). A pending Expense is a cost still to pay. It counts in Expected balance, but not in Profit, until it is paid. Once paid, it counts on its own date, not on the day it was marked paid, and it keeps when it was marked paid.
_Avoid_: Cost, bill, outgoing
_Portuguese_: Despesa

**Obligation**:
A task the salon must do for the tax or social-security authorities by a due date, such as an IVA declaration or a Segurança Social contribution. It has a type (IVA, Segurança Social, IRS or other), a description, an optional amount and a status (to do or done). An Obligation with no amount yet is still to be confirmed. Its amount never counts in the salon's figures. Its **Linked expense**, if it has one, counts as any Expense does.
_Avoid_: Tax, deadline, reminder
_Portuguese_: Obrigação

**Linked expense**:
The Expense recorded for an Obligation, at most one each. It is created only when the user accepts the offer made when an Obligation with an amount and no Linked expense is saved or marked done, and is dated on the Obligation's due date. It follows the Obligation's description, amount, due date and status (to do means pending, done means paid), overwriting edits made to those fields on the Expense. Its VAT and kind are not followed. Deleting the Obligation keeps the Expense, unlinked, and clearing the Obligation's amount keeps it linked at its last amount; either way the user may choose to delete the Expense too.
_Avoid_: Obligation expense, payment
_Portuguese_: Despesa associada

**VAT**:
The 23% tax included in the salon's prices and in most of its costs (some costs, such as government fees, have none). The salon is outside the VAT regime, so VAT is shown for reference only and never counts in its figures: the VAT in its Revenue, the VAT in its paid Expenses and confirmed Purchases, and the difference, which the salon would owe if its Revenue holds more.
_Avoid_: Tax
_Portuguese_: IVA

### Results

In code, the page for this section is `Finance`.

**Profit**:
What the salon keeps over a period: its Revenue minus its paid Expenses and its confirmed Purchases. Only confirmed figures count, so pending Expenses, Appointments not yet Completed, Obligations and VAT are left out.
_Avoid_: Margin, earnings, balance
_Portuguese_: Lucro

**Expected balance**:
What the salon expects to keep over a period: its Revenue plus the price of its Pending and Confirmed Appointments, minus all its Expenses (paid and pending) and its confirmed Purchases. Unlike Profit, it counts what is not settled yet.
_Avoid_: Forecast, projection, estimated profit
_Portuguese_: Saldo estimado

**Share of revenue**:
A figure's amount as a percentage of Revenue for the same period. It has no value when Revenue is zero, and it can be negative (a loss) or above 100 (costs larger than Revenue).
_Avoid_: Weight, ratio, margin
_Portuguese_: % da faturação
