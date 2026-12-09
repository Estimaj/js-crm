// POST a JSON body to a route of this app and read the JSON reply. Laravel expects the XSRF-TOKEN cookie back as a header.
export async function postJson<T>(url: string, body: unknown): Promise<T> {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: JSON.stringify(body),
    });

    if (!response.ok) {
        throw new Error(`POST ${url} failed with status ${response.status}`);
    }

    return (await response.json()) as T;
}

// The XSRF-TOKEN cookie, decoded, or an empty string when the browser has none.
function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}
