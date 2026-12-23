// Keeps search text and password reset tokens out of what the browser sends to Sentry. It works on the envelope, the last step before the
// network, so errors, traces, breadcrumbs, logs and replay recordings all pass through it.
// app/Support/SentryScrubber.php does the same for the server.

/** The query parameters that hold typed text or an address: the search boxes (`search`, Reports' `q[topic]`) and `email`. */
export const SENSITIVE_PARAMS = ['search', 'email', 'q['];

// A value ends at `&`, `#`, a space, a quote or a backslash: a replay recording is one JSON string, which must stay valid.
const QUERY_PARAMETER = /((?:^|[?&;"])(?:search|email|q(?:\[|%5B)[^=&#\s"'\\]*)=)[^&#\s"'\\]*/gi;

// The password reset token in the address of the link that was emailed.
const RESET_TOKEN = /(reset-password(?:\/|\\\/))(?!\{)[^/?#\s"'\\]+/g;

export function scrubText(text: string): string {
    return text.replace(RESET_TOKEN, '$1[Filtered]').replace(QUERY_PARAMETER, '$1[Filtered]');
}

type Envelope = [object, [{ type?: string; length?: number }, unknown][]];

function scrubPayload(payload: unknown): unknown {
    if (typeof payload === 'string') {
        return scrubText(payload);
    }

    // Bytes are a compressed recording or a file, which cannot be read here. Replay compression is off (see
    // instrument.ts), so none is expected, and none is passed on.
    if (payload instanceof Uint8Array) {
        return '';
    }

    const json = JSON.stringify(payload, (_key, value: unknown) => (typeof value === 'string' ? scrubText(value) : value));

    return JSON.parse(json) as unknown;
}

export function scrubEnvelope<T>(envelope: T): T {
    const [headers, items] = envelope as Envelope;

    return [
        headers,
        items.map(([itemHeaders, payload]) => {
            const scrubbed = scrubPayload(payload);
            // A text payload states its size in bytes, which the scrubbing changes.
            const length = typeof scrubbed === 'string' ? { length: new TextEncoder().encode(scrubbed).length } : {};

            return [{ ...itemHeaders, ...(itemHeaders.length === undefined ? {} : length) }, scrubbed];
        }),
    ] as T;
}
