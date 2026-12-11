/** Cereri JSON către Laravel, cu tokenul CSRF din cookie (pentru calculatorul de preț). */
function xsrf(): string {
    const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
}

export async function postJson<T>(url: string, body: unknown): Promise<T> {
    const r = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() },
        body: JSON.stringify(body),
        credentials: 'same-origin',
    });
    if (!r.ok) throw new Error(`HTTP ${r.status}`);
    return r.json();
}

export async function getJson<T>(url: string): Promise<T> {
    const r = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (!r.ok) throw new Error(`HTTP ${r.status}`);
    return r.json();
}

export const lei = (x: number | string | null | undefined, z = 2) =>
    x === null || x === undefined || x === '' ? '—' : Number(x).toLocaleString('ro-RO', { minimumFractionDigits: z, maximumFractionDigits: z });
