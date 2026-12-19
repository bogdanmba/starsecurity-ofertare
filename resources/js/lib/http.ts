import { incepe, termina } from '@/lib/incarcare';

/** Cereri JSON către Laravel, cu tokenul CSRF din cookie (pentru calculatorul de preț). */
function xsrf(): string {
    const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
}

/** `mesaj` apare în indicatorul de lucru dacă cererea durează (ex. „Recalculez prețul…”). */
export async function postJson<T>(url: string, body: unknown, mesaj = 'Se lucrează…'): Promise<T> {
    const id = incepe(mesaj);
    try {
        const r = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() },
            body: JSON.stringify(body),
            credentials: 'same-origin',
        });
        if (!r.ok) {
            const j = await r.json().catch(() => null);
            throw new Error(j?.eroare ?? j?.message ?? `HTTP ${r.status}`);
        }
        return r.json();
    } finally {
        termina(id);
    }
}

export async function getJson<T>(url: string, mesaj = 'Se încarcă…'): Promise<T> {
    const id = incepe(mesaj);
    try {
        const r = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!r.ok) throw new Error(`HTTP ${r.status}`);
        return r.json();
    } finally {
        termina(id);
    }
}

export const lei = (x: number | string | null | undefined, z = 2) =>
    x === null || x === undefined || x === '' ? '—' : Number(x).toLocaleString('ro-RO', { minimumFractionDigits: z, maximumFractionDigits: z });
