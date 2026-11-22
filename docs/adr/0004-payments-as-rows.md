# Payments are recorded as rows, not as a paid flag

An appointment can be paid in parts or by several methods. The salon needs the amount received, the outstanding balance and the payment method, and revenue (the price of completed appointments) must stay separate from money received. So each payment is its own row, linked to its appointment. A paid flag on the appointment would be simpler, but it cannot record a partial or split payment, and it would merge revenue with cash received. Retail sales will link to payments the same way when they are designed.
