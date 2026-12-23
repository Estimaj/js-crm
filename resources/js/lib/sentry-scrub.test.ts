import { describe, expect, it } from 'vitest';
import { scrubEnvelope, scrubText } from './sentry-scrub';

describe('scrubText', () => {
    it.each([
        ['https://crm.test/clients?search=Ana%20Silva&page=2', 'https://crm.test/clients?search=[Filtered]&page=2'],
        ['search=912345678', 'search=[Filtered]'],
        ['/reports?topic=fixas&q[fixas]=renda', '/reports?topic=fixas&q[fixas]=[Filtered]'],
        ['/reports?q%5Bfixas%5D=renda#top', '/reports?q%5Bfixas%5D=[Filtered]#top'],
        ['/reset-password/abc?email=ana@example.test', '/reset-password/[Filtered]?email=[Filtered]'],
        ['/reset-password/{token}', '/reset-password/{token}'],
        ['/appointments?view=week&research=1', '/appointments?view=week&research=1'],
    ])('filters %s', (text, expected) => {
        expect(scrubText(text)).toBe(expected);
    });
});

describe('scrubEnvelope', () => {
    it('filters a replay recording and keeps it valid JSON of the stated size', () => {
        const recording = `{"segment_id":0}\n${JSON.stringify([{ href: '/clients?search=João', node: '<a href="/clients?search=Ana">' }])}`;
        const [, [[headers, payload]]] = scrubEnvelope([{}, [[{ type: 'replay_recording', length: 999 }, recording]]] as [
            object,
            [{ type: string; length: number }, string][],
        ]);

        expect(payload).not.toMatch(/João|Ana/);
        expect(JSON.parse(payload.split('\n')[1])).toHaveLength(1);
        expect(headers.length).toBe(new TextEncoder().encode(payload).length);
    });

    it('filters every text in an object payload', () => {
        const [, [[, payload]]] = scrubEnvelope([{}, [[{ type: 'event' }, { request: { url: '/clients?search=Ana' }, level: 'error' }]]]);

        expect(payload).toEqual({ request: { url: '/clients?search=[Filtered]' }, level: 'error' });
    });

    it('passes on no bytes it cannot read', () => {
        const [, [[, payload]]] = scrubEnvelope([{}, [[{ type: 'attachment' }, new Uint8Array([1, 2, 3])]]]);

        expect(payload).toBe('');
    });
});
