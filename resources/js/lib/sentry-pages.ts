// What Sentry knows about where the Staff member is: their id, and visits named by Inertia page (`clients/history`,
// not `/clients/7`). The "most visited pages" dashboard counts the pageload and navigation spans by that name.
import type { Page } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import * as Sentry from '@sentry/react';

/** The page data Laravel wrote into the HTML, which Inertia reads at boot. */
export function readInitialPage(): Page | null {
    const data = document.getElementById('app')?.dataset.page;

    return data ? (JSON.parse(data) as Page) : null;
}

/** Sends the signed-in Staff member's id and nothing else about them. A signed-out page removes it. */
export function identifyStaff(page: Page): void {
    const user = (page.props.auth as { user?: { id: number } | null } | undefined)?.user;

    Sentry.setUser(user ? { id: user.id } : null);
}

const pathOf = (url: string) => new URL(url, window.location.origin).pathname;

/**
 * Starts a navigation span for each page the Staff member moves to. The page load has its own span already. A search,
 * filter or period change reloads the same page under a new query string, so it is not counted as a visit.
 * Returns a function that stops the tracking.
 */
export function trackPageVisits(initialPage: Page): () => void {
    let component = initialPage.component;
    let path = pathOf(initialPage.url);

    Sentry.getCurrentScope().setTransactionName(component);

    return router.on('navigate', ({ detail: { page } }) => {
        identifyStaff(page);

        if (page.component === component && pathOf(page.url) === path) {
            return;
        }

        component = page.component;
        path = pathOf(page.url);

        const client = Sentry.getClient();

        if (client) {
            Sentry.startBrowserTracingNavigationSpan(client, { name: component }, { url: window.location.href });
        }
    });
}
