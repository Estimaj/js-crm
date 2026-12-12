import { afterEach, beforeEach, describe, expect, it, vi, type Mock } from 'vitest';
import { postJson } from './post-json';

function reply(status: number, body: unknown = {}): Response {
    return { ok: status >= 200 && status < 300, status, json: () => Promise.resolve(body) } as Response;
}

// Not covered on purpose: a malformed percent sequence in the XSRF-TOKEN cookie (for example `%E0%A4%A`).
// `decodeURIComponent` throws on it, so `postJson` rejects before it calls `fetch`. The tests do not pin that.
describe('postJson', () => {
    let fetchMock: Mock<typeof fetch>;

    function stubCookie(cookie: string) {
        vi.stubGlobal('document', { cookie });
    }

    function sentInit(): RequestInit {
        return fetchMock.mock.calls[0][1] as RequestInit;
    }

    function sentHeaders(): Record<string, string> {
        return sentInit().headers as Record<string, string>;
    }

    beforeEach(() => {
        fetchMock = vi.fn<typeof fetch>().mockResolvedValue(reply(200));
        vi.stubGlobal('fetch', fetchMock);
        stubCookie('');
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('sends a POST with a JSON body and the JSON headers', async () => {
        await postJson('/clients/duplicate-check', { name: 'Maria' });

        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(fetchMock.mock.calls[0][0]).toBe('/clients/duplicate-check');
        expect(sentInit().method).toBe('POST');
        expect(sentInit().body).toBe(JSON.stringify({ name: 'Maria' }));
        expect(sentHeaders()).toMatchObject({
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        });
    });

    it('sends the XSRF-TOKEN cookie, percent-decoded, as X-XSRF-TOKEN', async () => {
        stubCookie('XSRF-TOKEN=abc%3D');

        await postJson('/x', {});

        expect(sentHeaders()['X-XSRF-TOKEN']).toBe('abc=');
    });

    it('finds the XSRF-TOKEN cookie among other cookies', async () => {
        stubCookie('theme=dark; XSRF-TOKEN=tok%2Fen; other=1');

        await postJson('/x', {});

        expect(sentHeaders()['X-XSRF-TOKEN']).toBe('tok/en');
    });

    it('does not use a cookie named NOT-XSRF-TOKEN', async () => {
        stubCookie('NOT-XSRF-TOKEN=nope');

        await postJson('/x', {});

        expect(sentHeaders()['X-XSRF-TOKEN']).toBe('');
    });

    it('sends an empty X-XSRF-TOKEN when there is no cookie', async () => {
        stubCookie('');

        await postJson('/x', {});

        expect(sentHeaders()['X-XSRF-TOKEN']).toBe('');
    });

    it('rejects with an error naming the URL and the status on a 419 reply', async () => {
        fetchMock.mockResolvedValue(reply(419));

        const error = await postJson('/clients/duplicate-check', {}).catch((e: unknown) => e);

        expect(error).toBeInstanceOf(Error);
        expect((error as Error).message).toContain('/clients/duplicate-check');
        expect((error as Error).message).toContain('419');
    });

    it('resolves with the parsed JSON body on a successful reply', async () => {
        fetchMock.mockResolvedValue(reply(200, { matches: [{ id: 1 }] }));

        await expect(postJson('/x', {})).resolves.toEqual({ matches: [{ id: 1 }] });
    });
});
