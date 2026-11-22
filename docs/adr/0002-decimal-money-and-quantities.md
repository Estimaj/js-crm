# One decimal rule for money and quantities

Every money and quantity column is `decimal(12,3)`, so the system follows one rule rather than integer cents for prices and decimals for costs. Integer cents were the obvious choice, but a product's unit cost (for example 1.000 per ml from a 6 € package) needs more precision than cents. Keeping two rules in step would be easy to get wrong.
