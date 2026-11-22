# Stock is a ledger of movements

Stock is never edited directly. Each change is a stock movement (inbound, outbound, adjustment or reversal), the current level is the sum of the movements, and movements are never deleted. A mistake is undone with a reversal that points at the original, so a deleted purchase or appointment leaves its history in place. Costs are copied onto each movement when it is created, so margins do not move when product costs change.
