# Staff activity is recorded in our database, with what was sent and returned

Debugging production needs to know what a Staff member sent and what they got back. Sentry gets no request bodies except with a server error, so it cannot answer that. So each request a Staff member makes is stored in our MySQL database as an Activity entry, with its input, its output and the Sentry trace id. Errors, traces and page visits stay in Sentry. Grafana Cloud was considered and left out: the free Sentry plan already includes logs and metrics, and a second service would add a tool to watch without holding these bodies.

A table of changed fields, old and new, would be smaller and easier to query. It is left for later, because knowing when something was sent and with what data is usually enough to debug.

Only Staff requests are recorded: a request is stored when a Staff member is signed in before or after it is handled. A successful sign-in and a sign-out leave an entry. A failed sign-in, a password reset request and anything else from someone not signed in leave none.

Consequences:

- It shows what was sent and returned, not what a record held before. An old value can only be found in an earlier entry's output, if that page was opened.
- Lists are trimmed to 50 entries and each body is cut at 64 KB, so an entry is not always complete.
- It is best effort: a failed write is dropped, and anyone with database access can change an entry.
- It holds personal data about Clients and Staff, so entries are deleted after 30 days.
