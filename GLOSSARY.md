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

**Client file**:
A Client's history at the salon: their visits, colour formulas, notes and attached files.
_Avoid_: Profile, record
_Portuguese_: Ficha de cliente

### Scheduling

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

### Services

**Service**:
A treatment the salon offers, such as a haircut or a colour. Each Appointment has exactly one Service.
_Avoid_: Treatment, procedure
_Portuguese_: Serviço

**Colour formula**:
A special note on an Appointment, with the products and amounts used in a colouring. Some Services use it and are marked as such.
_Avoid_: Recipe, mix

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

**Supplier**:
A business the salon buys Products from.
_Avoid_: Vendor, provider
_Portuguese_: Fornecedor

**Purchase**:
A delivery of Products from one Supplier, recorded with the units received and the total paid for each Product. A Purchase is reviewed before its Products enter stock. Deleting a confirmed Purchase reverses the stock it added. The Dashboard shows confirmed Purchases, counted on their purchase date, as the salon's expenses (_Despesas_).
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

**Visit margin**:
What a Visit earned after its costs: its price, minus its duration at the Hourly rate the Appointment kept, minus the cost of the stock its completion used (net of Reversals). Unlike the Estimated margin, it uses the costs that applied to that Visit.
_Avoid_: Profit, takings
_Portuguese_: Margem da visita
