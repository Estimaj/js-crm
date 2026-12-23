// @vitest-environment jsdom
// The real SDK, set up by instrument.ts, with `fetch` standing in for Sentry: what is asserted is what would be sent.
import type { Page } from '@inertiajs/core';
import * as Sentry from '@sentry/react';
import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest';

const sent: string[] = [];
let stop: () => void;

const page = (component: string, url: string, userId: number | null = 7): Page =>
    ({
        component,
        url,
        version: '1',
        props: { auth: { user: userId === null ? null : { id: userId, name: 'Zulmira Staff', email: 'zulmira@example.test' } }, errors: {} },
    }) as unknown as Page;

/** Ends the running visit, sends what is waiting and returns it. */
async function flushed(): Promise<string> {
    Sentry.getActiveSpan()?.end();
    await Sentry.flush(2000);

    return sent.splice(0).join('\n');
}

/** What Inertia does on a visit: it changes the address, then raises its `navigate` event. */
function visit(next: Page) {
    window.history.pushState({}, '', next.url);
    document.dispatchEvent(new CustomEvent('inertia:navigate', { detail: { page: next } }));
}

beforeAll(async () => {
    vi.stubEnv('VITE_SENTRY_DSN', 'https://public@sentry.invalid/1');
    vi.stubGlobal('fetch', (_url: string, request: { body: string | Uint8Array }) => {
        sent.push(typeof request.body === 'string' ? request.body : new TextDecoder().decode(request.body));

        return Promise.resolve(new Response(null, { status: 200 }));
    });

    const first = page('clients/index', '/clients?search=Benedita');
    window.history.replaceState({}, '', first.url);
    const root = document.createElement('div');
    root.id = 'app';
    root.dataset.page = JSON.stringify(first);
    document.body.append(root);

    await import('./instrument');
    const { trackPageVisits } = await import('./lib/sentry-pages');
    stop = trackPageVisits(first);
});

afterAll(async () => {
    stop();
    await Sentry.close();
    vi.unstubAllEnvs();
    vi.unstubAllGlobals();
});

describe('what the browser sends to Sentry', () => {
    it('names the page load by its page and carries the Staff id alone', async () => {
        const out = await flushed();

        expect(out).toContain('"name":"clients/index"');
        expect(out).toContain('"user.id":{"value":7');
        expect(out).not.toMatch(/zulmira|Benedita|user\.email|user\.name|user\.ip_address/i);
        expect(out).toContain('search=[Filtered]');
    });

    it('names a visit by its page, not by its address', async () => {
        visit(page('clients/history', '/clients/41'));

        const out = await flushed();

        expect(out).toContain('"name":"clients/history"');
        expect(out).not.toContain('"name":"/clients/41"');
    });

    it('does not count a search on the same page as a visit', async () => {
        visit(page('products/index', '/products'));
        await flushed();

        visit(page('products/index', '/products?search=Benedita'));
        const out = await flushed();

        expect(out).not.toContain('"sentry.op":{"value":"navigation"');
        expect(out).not.toContain('Benedita');
    });

    it('takes search text out of errors and breadcrumbs', async () => {
        Sentry.addBreadcrumb({ category: 'xhr', data: { method: 'GET', url: '/clients?page=2&search=Benedita' } });
        Sentry.captureException(new Error('Request to /clients?search=Benedita failed'));

        const out = await flushed();

        expect(out).toContain('Request to /clients?search=[Filtered] failed');
        expect(out).toContain('/clients?page=2&search=[Filtered]');
        expect(out).toContain('"user":{"id":7}');
        // Without this Sentry would fill in the address the event came from.
        expect(out).toContain('"infer_ip":"never"');
        expect(out).not.toContain('Benedita');
    });

    it('removes the Staff id on a signed-out page', async () => {
        visit(page('auth/login', '/login', null));
        await flushed();

        Sentry.captureMessage('after signing out');
        const out = await flushed();

        expect(out).toContain('after signing out');
        expect(out).not.toContain('"user":{"id"');
    });
});
