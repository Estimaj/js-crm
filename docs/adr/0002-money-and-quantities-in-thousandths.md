# Money and quantities are integers in thousandths

Every money and quantity value is stored as an integer in thousandths, so 1 € is stored as 1000 and 6 ml as 6000, and the system follows this one rule everywhere. Integer cents were the first choice, but a product's unit cost (for example 1.000 € per ml from a 6 € package) needs three decimals, and keeping two rules in step would be easy to get wrong. Integer arithmetic also keeps the calculations exact.
