import { router } from '@inertiajs/vue3';
import { reactive } from 'vue';

// Indicatorul global „se lucrează”: orice acțiune care durează (salvare, încărcare de fișiere,
// schimbarea paginii, calcule) apare jos-dreapta, cu un mesaj despre ce se întâmplă.
interface Lucru {
    id: number;
    mesaj: string;
    procent: number | null;
    start: number;
}
export const incarcare = reactive<{ lucrari: Lucru[] }>({ lucrari: [] });

let urm = 1;
export function incepe(mesaj: string): number {
    const id = urm++;
    incarcare.lucrari.push({ id, mesaj, procent: null, start: Date.now() });
    return id;
}
export function actualizeaza(id: number, mesaj?: string, procent?: number | null) {
    const l = incarcare.lucrari.find((x) => x.id === id);
    if (!l) return;
    if (mesaj !== undefined) l.mesaj = mesaj;
    if (procent !== undefined) l.procent = procent;
}
export function termina(id: number) {
    incarcare.lucrari = incarcare.lucrari.filter((x) => x.id !== id);
}

// Mesajul specific pentru următoarea acțiune (ex. „Caut licitații noi…”), în locul celui generic.
let mesajUrmator: string | null = null;
export function cuMesaj(mesaj: string) {
    mesajUrmator = mesaj;
}

/** Leagă indicatorul de navigările Inertia (o singură dată, la pornirea aplicației). */
export function urmaresteInertia() {
    let curent: number | null = null;
    router.on('start', (e) => {
        const v = e.detail.visit;
        // reîncărcările automate (ex. progresul extragerii) nu afișează nimic
        // paginile cu propriul indicator (ex. încărcarea documentelor) trimit antetul X-Indicator-Propriu
        if (v.only.length || v.prefetch || v.headers?.['X-Indicator-Propriu']) return;
        const cuFisiere =
            v.data instanceof FormData || Object.values(v.data ?? {}).some((x) => x instanceof File || (Array.isArray(x) && x[0] instanceof File));
        const mesaj = cuFisiere
            ? 'Se trimit fișierele…'
            : ((
                  { get: 'Se încarcă pagina…', post: 'Se trimite…', put: 'Se salvează…', patch: 'Se salvează…', delete: 'Se șterge…' } as Record<
                      string,
                      string
                  >
              )[v.method] ?? 'Se lucrează…');
        curent = incepe(mesajUrmator ?? mesaj);
        mesajUrmator = null;
    });
    router.on('progress', (e) => {
        const p = e.detail.progress?.percentage;
        if (curent !== null && p !== undefined)
            actualizeaza(curent, p < 100 ? `Se trimit fișierele: ${p}%` : 'Fișierele au ajuns. Le salvez…', p < 100 ? p : null);
    });
    router.on('finish', () => {
        if (curent !== null) termina(curent);
        curent = null;
    });
}
