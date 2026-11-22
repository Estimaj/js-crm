# Single salon, no tenant scoping

js-crm serves one salon, so tables do not carry a `salon_id` column and queries are not scoped by tenant. The original brief mentioned multi-salon data, but we deliberately deferred it to keep the schema simple. Supporting several salons later is a planned, explicit change (add `salon_id` and scope queries), not something the current code is built to handle.
