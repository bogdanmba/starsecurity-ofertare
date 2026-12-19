<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowDown, CheckCircle2, CircleAlert, FileSearch, FileText, Info, PackageCheck, Send, Upload, XCircle } from 'lucide-vue-next';
import { onMounted } from 'vue';

// Ghidul pentru începători: ce face platforma și cum faci o ofertă, pas cu pas, fără cunoștințe tehnice.
const cuprins: [string, string][] = [
    ['ce-face', 'Ce face platforma'],
    ['cuvinte', 'Cuvinte de știut'],
    ['o-singura-data', 'Înainte de prima ofertă'],
    ['prima-oferta', 'Prima ta ofertă, pas cu pas'],
    ['cine-ce-face', 'Ce face platforma și ce faci tu'],
    ['culori', 'Culori și stări'],
    ['probleme', 'Ce fac dacă…'],
    ['configurare', 'Adaptarea la firmă'],
];

const flux = [
    { icon: Upload, titlu: 'Încarci documentele licitației', text: 'caietul de sarcini, fișa de date, anunțul, clarificările' },
    { icon: FileSearch, titlu: 'Platforma le citește', text: 'găsește datele licitației și îți arată de unde le-a luat' },
    { icon: CheckCircle2, titlu: 'Tu verifici și completezi', text: 'datele importante, textele despre obiectiv, prețul' },
    { icon: FileText, titlu: 'Platforma face documentele', text: 'propunerea tehnică, financiară, formularele, ghidul' },
    { icon: PackageCheck, titlu: 'Verificare și aprobare', text: 'aplicația caută greșelile, un coleg aprobă' },
    { icon: Send, titlu: 'Tu semnezi și depui în SEAP', text: 'în afara platformei, cu semnătura electronică' },
];

const cuvinte: [string, string][] = [
    [
        'Licitație (procedură de achiziție)',
        'Concursul prin care o instituție publică alege firma care îi va păzi clădirile. Fiecare are un număr unic, ex. RO11054545_2026_PAAPD1584008.',
    ],
    [
        'SEAP (e-licitatie.ro)',
        'Site-ul statului pe care se publică licitațiile și unde se depun ofertele. licitatiipublice.ro e un site privat care adună aceleași licitații.',
    ],
    ['Autoritatea contractantă', 'Instituția care organizează licitația și va plăti contractul (primărie, spital, CFR etc.).'],
    [
        'Caietul de sarcini',
        'Documentul autorității care descrie CE trebuie făcut: ce se păzește, câte posturi, ce program, ce obligații are agentul.',
    ],
    [
        'Fișa de date / anunțul',
        'Documentul cu REGULILE licitației: numărul procedurii, valoarea estimată, termenul de depunere, garanția, criteriul de câștig.',
    ],
    [
        'Clarificări',
        'Răspunsurile autorității la întrebări, publicate după anunț. Pot schimba valori (termen, preț maxim). Contează ultima variantă.',
    ],
    [
        'Valoarea estimată și plafonul',
        'Suma maximă pe care o plătește autoritatea. Împărțită la numărul de ore dă prețul maxim pe oră (plafonul): nu ai voie să-l depășești.',
    ],
    [
        'Garanția de participare',
        'O sumă (de obicei 1–2% din valoarea estimată) pe care firma o blochează la bancă sau o virează, ca dovadă că e serioasă. Se restituie după licitație.',
    ],
    ['Propunerea tehnică', 'Partea din ofertă care explică CUM veți păzi: organizare, posturi, consemne, dotări, intervenție.'],
    ['Propunerea financiară', 'Prețul ofertat (lei pe oră și totalul), cu nota care arată din ce e format (salariu, contribuții, costuri, profit).'],
    [
        'Formulare',
        'Declarații tip cerute de autoritate (ex. Formular 4 – accepți contractul, Formular 10 – nu ai conflict de interese). Platforma le completează.',
    ],
    ['DUAE', 'Declarația standard europeană despre firmă, completată direct în SEAP. Nu o face platforma.'],
    ['Opis', 'Lista tuturor documentelor din ofertă, în ordinea în care se încarcă în SEAP.'],
    [
        'Semnătura electronică extinsă',
        'Semnătura digitală (token sau cloud) cu care reprezentantul firmei semnează documentele înainte de încărcare în SEAP.',
    ],
    [
        'Document scanat / OCR',
        'Un PDF făcut prin scanare e o poză, fără text. Platforma îl „citește” cu recunoaștere de text (OCR); cifrele pot ieși greșit, așa că se verifică.',
    ],
];

const statusuri: [string, string, string][] = [
    ['bg-zinc-100 text-zinc-800', 'Ciornă', 'În lucru, sau pachetul are încă erori care trebuie corectate.'],
    [
        'bg-blue-100 text-blue-800',
        'Extragere în curs',
        'Platforma citește documentele. Caseta albastră arată pasul curent (ex. „Documentul 2 din 3 … OCR, pagina 4 din 7”); pagina se actualizează singură.',
    ],
    ['bg-amber-100 text-amber-800', 'De aprobat', 'Pachetul e generat fără erori și așteaptă aprobarea unui coleg.'],
    ['bg-green-100 text-green-800', 'Validată', 'Aprobat. Arhiva se numește „Oferta_VALIDATA_…” și e gata de semnat și depus.'],
];

const probleme: [string, string][] = [
    [
        'Am încărcat documentele și unele câmpuri din fișă sunt goale.',
        'Normal: nu toate licitațiile scriu totul la fel. Caută valoarea în document (fișa de date, de obicei) și scrie-o tu în câmp, apoi bifează „Verificat” și salvează. Dacă lipsește fișa de date, cere-o sau descarc-o din SEAP și adaug-o în tabul 1.',
    ],
    [
        'O valoare din fișă e greșită.',
        'Uită-te la fragmentul citat în coloana „Sursa”: arată exact de unde a luat-o platforma. Corectează valoarea în câmp, bifează „Verificat” și apasă „Salvează fișa”.',
    ],
    [
        'Documentul apare „scanat”.',
        'E o poză, nu text. Platforma l-a citit prin OCR: verifică mai atent cifrele luate din el (sume, date, ore), pentru că recunoașterea poate greși.',
    ],
    [
        'A apărut o clarificare nouă după ce am început.',
        'Tabul 1 → „Adaugă documente (ex. clarificări)”. Apoi fie corectezi de mână valorile schimbate în fișă, fie apeși „Extrage din nou” (atenție: refaci și verificările și textele).',
    ],
    [
        'Pachetul rămâne „Ciornă”.',
        'Are erori blocante (roșu) în tabul 5. Lângă fiecare eroare e un buton „→ …” care te duce exact la locul de corectat. Corectezi și apeși din nou „Generează pachetul”.',
    ],
    [
        'Apare „[de completat: …]” în documente.',
        'Lipsește o informație: fie din fișa licitației, fie din Profilul firmei (ex. IBAN, reprezentant). Butonul de lângă eroare te duce la câmpul respectiv.',
    ],
    [
        'Prețul e „sub costul complet” sau „peste plafon”.',
        'Plafonul îl impune autoritatea; costul îl calculează platforma din salariul minim și costurile firmei. Dacă nu încape între ele, verifică în tabul 4 costurile (poate sunt prea mari pentru firma ta) sau decide dacă merită să participi.',
    ],
    ['Un document al firmei a expirat.', 'Profilul firmei → Documentele oficiale: încarcă versiunea nouă cu noua dată de expirare.'],
];
onMounted(() => {
    if (location.hash) document.getElementById(location.hash.slice(1))?.scrollIntoView();
});
</script>

<template>
    <Head title="Ghid de utilizare" />
    <AppLayout :breadcrumbs="[{ title: 'Ghid de utilizare', href: '/ajutor/ghid' }]">
        <div class="flex gap-8 p-4 md:p-6">
            <nav class="sticky top-4 hidden h-fit w-56 shrink-0 flex-col gap-1 text-sm lg:flex">
                <a
                    v-for="[id, t] in cuprins"
                    :key="id"
                    :href="'#' + id"
                    class="rounded px-2 py-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                    >{{ t }}</a
                >
                <Link :href="route('ajutor')" class="mt-3 rounded px-2 py-1 text-xs text-muted-foreground hover:bg-muted">Detalii tehnice →</Link>
            </nav>

            <div class="flex max-w-3xl flex-col gap-10 leading-relaxed">
                <!-- 1 -->
                <section id="ce-face" class="flex flex-col gap-3">
                    <h1 class="text-2xl font-semibold">Ghid de utilizare</h1>
                    <p class="text-lg">
                        Platforma te ajută să pregătești <b>oferta firmei la o licitație publică de pază</b>, mult mai repede decât de mână.
                    </p>
                    <p>
                        La o licitație, autoritatea publică niște documente (ce trebuie păzit, în ce condiții, până când se depune oferta). Firma
                        trebuie să răspundă cu un set de documente: propunerea tehnică, propunerea financiară, formulare și declarații. Majoritatea
                        textului e același de la o licitație la alta; se schimbă doar datele licitației și prețul. Exact asta face platforma:
                        <b>citește documentele licitației și completează singură documentele ofertei</b>, iar tu verifici și decizi.
                    </p>
                    <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        <div v-for="(f, i) in flux" :key="i" class="relative flex gap-3 rounded-xl border p-3">
                            <div
                                class="flex size-8 shrink-0 items-center justify-center rounded-full bg-blue-100 text-sm font-semibold text-blue-800"
                            >
                                {{ i + 1 }}
                            </div>
                            <div>
                                <div class="flex items-center gap-1 font-medium">
                                    <component :is="f.icon" class="size-4 text-blue-700" /> {{ f.titlu }}
                                </div>
                                <div class="text-sm text-muted-foreground">{{ f.text }}</div>
                            </div>
                        </div>
                    </div>
                    <p class="flex items-start gap-2 rounded-lg border border-blue-200 bg-blue-50 p-3 text-sm text-blue-900">
                        <Info class="mt-0.5 size-4 shrink-0" />
                        <span
                            >Pe orice pagină, butonul albastru <b>„Ajutor”</b> din dreapta sus îți spune ce e pagina respectivă și ce ai de făcut pe
                            ea, pas cu pas.</span
                        >
                    </p>
                </section>

                <!-- 2 -->
                <section id="cuvinte" class="flex flex-col gap-3">
                    <h2 class="text-xl font-semibold">Cuvinte de știut</h2>
                    <p>Le vei întâlni în documente și în platformă. Nu trebuie învățate pe de rost: revino aici când nu ești sigur.</p>
                    <dl class="divide-y rounded-xl border">
                        <div v-for="[t, d] in cuvinte" :key="t" class="grid gap-1 p-3 sm:grid-cols-[14rem_1fr]">
                            <dt class="font-medium">{{ t }}</dt>
                            <dd class="text-sm">{{ d }}</dd>
                        </div>
                    </dl>
                </section>

                <!-- 3 -->
                <section id="o-singura-data" class="flex flex-col gap-3">
                    <h2 class="text-xl font-semibold">Înainte de prima ofertă (o singură dată)</h2>
                    <p>
                        Datele firmei apar în toate documentele. Se completează o dată, în
                        <Link :href="route('profil.edit')" class="text-blue-700 underline">Profilul firmei</Link>, și se actualizează când se schimbă
                        ceva.
                    </p>
                    <ol class="flex flex-col gap-3">
                        <li class="rounded-xl border p-3">
                            <b>1. Datele fixe ale firmei.</b> Denumirea exact ca în certificatul ONRC, CUI, numărul de la Registrul Comerțului,
                            sediul, reprezentantul legal și funcția lui, IBAN-ul și banca, licența IGPR, persoanele cu funcții de decizie. Apasă
                            „Salvează”.
                        </li>
                        <li class="rounded-xl border p-3">
                            <b>2. Documentele oficiale.</b> Certificatul constatator ONRC, licența de funcționare IGPR (cu vize), regulamentul
                            dispeceratului, fiecare cu data emiterii și data expirării. Platforma te anunță dacă unul expiră înainte de termenul unei
                            licitații.
                        </li>
                        <li class="rounded-xl border p-3">
                            <b>3. Experiența similară.</b> Contractele de pază din ultimii 3 ani (obiectul, beneficiarul, numărul și data, valoarea,
                            perioada). Apar în propunerea tehnică.
                        </li>
                    </ol>
                    <p class="text-sm text-muted-foreground">
                        Dacă un câmp rămâne gol, în documente apare „[de completat: …]” și platforma nu lasă oferta să treacă până nu îl completezi.
                    </p>
                </section>

                <!-- 4 -->
                <section id="prima-oferta" class="flex flex-col gap-4">
                    <h2 class="text-xl font-semibold">Prima ta ofertă, pas cu pas</h2>
                    <p>
                        Deschide platforma alături de acest ghid și urmează pașii în ordine. Prima dată durează mai mult; după 2–3 oferte devine
                        rutină.
                    </p>

                    <div id="pas-gasire" class="rounded-xl border p-4">
                        <h3 class="mb-1 font-semibold">Pasul 1 – Alegi licitația</h3>
                        <p>
                            În <Link :href="route('radar.index')" class="text-blue-700 underline">Radar licitații</Link> găsești licitațiile de pază
                            noi, cu termenul, valoarea și județul. Le marchezi pe cele care te interesează. Alege o licitație la care mai sunt cel
                            puțin câteva zile până la termen.
                        </p>
                    </div>

                    <div id="pas-descarcare" class="rounded-xl border p-4">
                        <h3 class="mb-1 font-semibold">Pasul 2 – Descarci documentația</h3>
                        <p>
                            De pe SEAP (e-licitatie.ro) sau de pe licitatiipublice.ro descarci <b>toate</b> documentele licitației: fișa de date sau
                            anunțul, caietul de sarcini, clarificările, modelul de contract, formularele. Dacă site-ul îți dă o arhivă ZIP, o păstrezi
                            așa.
                        </p>
                        <p class="mt-2 text-sm text-amber-800">
                            Cel mai important e <b>fișa de date / anunțul</b>: fără el, platforma nu găsește valoarea estimată, termenul și garanția.
                        </p>
                    </div>

                    <div id="pas-incarcare" class="rounded-xl border p-4">
                        <h3 class="mb-1 font-semibold">Pasul 3 – Creezi licitația în platformă</h3>
                        <ol class="list-decimal space-y-1 pl-5">
                            <li>Meniul <b>Licitații</b> → butonul <b>„Licitație nouă”</b>.</li>
                            <li><b>„Alege fișierele”</b> → selectezi toate documentele descărcate (sau arhiva ZIP).</li>
                            <li>Tipul ofertei rămâne „Pază umană”, dacă nu ai creat altul.</li>
                            <li>
                                Apeși <b>„Încarcă și extrage datele”</b> și aștepți: de la câteva secunde la 1–2 minute, mai mult dacă documentele
                                sunt scanate.
                            </li>
                        </ol>
                        <p class="mt-2 text-sm">
                            Se deschide pagina licitației, cu 5 taburi sus, direct pe tabul 2 (Fișa procedurii). Aruncă întâi o privire în tabul 1,
                            apoi le parcurgi de la stânga la dreapta.
                        </p>
                    </div>

                    <div class="flex justify-center text-muted-foreground"><ArrowDown class="size-5" /></div>

                    <div id="pas-documentatie" class="rounded-xl border p-4">
                        <h3 class="mb-1 font-semibold">Pasul 4 – Tabul „1. Documentație”</h3>
                        <p>
                            Verifici că apar toate fișierele încărcate. Citește <b>observațiile</b>: de exemplu „valori luate din clarificări” sau
                            „document scanat, citit prin OCR – verifică cifrele”.
                        </p>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Dacă primești mai târziu o clarificare, o adaugi tot de aici, cu „Adaugă documente”.
                        </p>
                    </div>

                    <div id="pas-fisa" class="rounded-xl border-2 border-blue-300 p-4">
                        <h3 class="mb-1 font-semibold">Pasul 5 – Tabul „2. Fișa procedurii” (cel mai important)</h3>
                        <p>Aici sunt datele licitației găsite de platformă. Fiecare rând are 4 coloane:</p>
                        <ul class="mt-1 list-disc space-y-1 pl-5">
                            <li><b>Câmp</b> – ce informație e (cu o explicație scurtă dedesubt);</li>
                            <li><b>Valoare</b> – ce a găsit platforma (o poți modifica);</li>
                            <li><b>Sursa</b> – documentul, pagina și fragmentul exact din care a luat valoarea;</li>
                            <li><b>Verificat</b> – bifa ta, după ce ai confirmat valoarea.</li>
                        </ul>
                        <p class="mt-2"><b>Ce faci:</b></p>
                        <ol class="list-decimal space-y-1 pl-5">
                            <li>
                                Te uiți la rândurile <span class="rounded bg-yellow-100 px-1">galbene</span>: sunt cele critice (număr procedură,
                                valoare, termen, ore, garanție…).
                            </li>
                            <li>Pentru fiecare, compari valoarea cu fragmentul din „Sursa”. Dacă e greșită sau lipsește, o scrii corect.</li>
                            <li>Bifezi „Verificat”.</li>
                            <li>
                                Completezi și câmpurile goale care au dedesubt mesajul roșu <i>„Apare în documentele ofertei”</i>: chiar dacă nu sunt
                                galbene, fără ele pachetul nu trece. Dacă informația nu există în documentație (ex. numărul caietului de sarcini),
                                scrie ce se potrivește, de exemplu „publicat în SEAP odată cu anunțul”.
                            </li>
                            <li>La final apeși <b>„Salvează fișa”</b>.</li>
                        </ol>
                        <p class="mt-2 text-sm text-amber-800">
                            Nu bifa „Verificat” fără să te uiți: aceste valori ajung în documentele oficiale și o greșeală poate descalifica oferta.
                        </p>
                    </div>

                    <div id="pas-texte" class="rounded-xl border p-4">
                        <h3 class="mb-1 font-semibold">Pasul 6 – Tabul „3. Texte propunere tehnică”</h3>
                        <p>
                            Propunerea tehnică are o parte standard (aceeași la toate ofertele, vine automat) și o parte despre
                            <b>obiectivul acestei licitații</b>, pe care o completezi aici:
                        </p>
                        <ul class="mt-1 list-disc space-y-1 pl-5">
                            <li>amplasamentul (unde e și cum arată obiectivul), punctele vulnerabile, obiectivele pazei;</li>
                            <li>posturile (câte, unde, ce program), consemnele posturilor, programul și normarea;</li>
                            <li>Formularul 2: fiecare cerință din caietul de sarcini și capitolul din propunere care îi răspunde.</li>
                        </ul>
                        <p class="mt-2">
                            Butonul <b>„Din bibliotecă”</b> inserează textele standard ale firmei. Tot ce e între <b>[paranteze drepte]</b>, ca
                            [adresa], trebuie înlocuit cu informația reală. Informațiile le iei din caietul de sarcini.
                        </p>
                    </div>

                    <div id="pas-pret" class="rounded-xl border p-4">
                        <h3 class="mb-1 font-semibold">Pasul 7 – Tabul „4. Preț”</h3>
                        <p>Platforma îți arată trei repere, în lei pe oră:</p>
                        <ul class="mt-1 list-disc space-y-1 pl-5">
                            <li>
                                <b>Costul minim legal</b> – salariul minim pe oră, cu sporul de noapte și contribuții. Sub el oferta e respinsă ca
                                nerealistă.
                            </li>
                            <li>
                                <b>Costul complet</b> – costul minim plus sărbători, concedii, echipament, dispecerat, management. Sub el firma pierde
                                bani.
                            </li>
                            <li><b>Plafonul</b> – maximul plătit de autoritate (valoarea estimată ÷ ore). Peste el oferta e respinsă.</li>
                        </ul>
                        <p class="mt-2">
                            Scrii <b>prețul pe oră</b> pe care îl oferi (între costul complet și plafon) și apeși „Salvează prețul și parametrii”.
                            Totalul și suma în litere se calculează singure.
                        </p>
                    </div>

                    <div id="pas-generare" class="rounded-xl border-2 border-blue-300 p-4">
                        <h3 class="mb-1 font-semibold">Pasul 8 – Tabul „5. Generare și descărcare”</h3>
                        <ol class="list-decimal space-y-1 pl-5">
                            <li>Sus vezi verificările făcute pe datele tale. Apeși <b>„Generează pachetul”</b>.</li>
                            <li>
                                Platforma face toate documentele (Word și PDF) și le verifică. Citește lista:
                                <span class="inline-flex items-center gap-0.5 text-red-700"><XCircle class="size-4" /> roșu</span> = blocant, trebuie
                                corectat;
                                <span class="inline-flex items-center gap-0.5 text-amber-700"><CircleAlert class="size-4" /> portocaliu</span> =
                                avertisment, citești și decizi;
                                <span class="inline-flex items-center gap-0.5 text-green-700"><CheckCircle2 class="size-4" /> verde</span> = în
                                regulă.
                            </li>
                            <li>
                                Lângă fiecare problemă e un buton <b>„→ …”</b> care te duce exact la câmpul de corectat. Corectezi, revii și generezi
                                din nou.
                            </li>
                            <li>
                                Când nu mai e nimic roșu, descarci <b>arhiva ZIP</b>: documentele Word (de modificat, dacă e nevoie) și PDF (de
                                semnat).
                            </li>
                        </ol>
                    </div>

                    <div id="pas-aprobare" class="rounded-xl border p-4">
                        <h3 class="mb-1 font-semibold">Pasul 9 – Aprobarea</h3>
                        <p>
                            Pachetul fără erori ajunge „De aprobat”. Un coleg (sau tu) deschide documentele din arhivă, le citește și apasă
                            <b>„Aprobă pachetul”</b> sau <b>„Respinge”</b> cu motivul. După aprobare, arhiva se numește „Oferta_VALIDATA_…”.
                        </p>
                    </div>

                    <div id="pas-depunere" class="rounded-xl border p-4">
                        <h3 class="mb-1 font-semibold">Pasul 10 – Depunerea (în afara platformei)</h3>
                        <ol class="list-decimal space-y-1 pl-5">
                            <li>Reprezentantul legal semnează PDF-urile cu semnătura electronică extinsă.</li>
                            <li>Constitui garanția de participare (bancă/asigurător, cu modelul din Formularul 1, sau virament).</li>
                            <li>Completezi DUAE în SEAP.</li>
                            <li>
                                Încarci documentele în SEAP, în ordinea din opis, <b>înainte de termen</b>. Ghidul intern din arhivă (documentul
                                „00_Ghid”) le listează pe toate.
                            </li>
                        </ol>
                    </div>
                </section>

                <!-- 5 -->
                <section id="cine-ce-face" class="flex flex-col gap-3">
                    <h2 class="text-xl font-semibold">Ce face platforma și ce faci tu</h2>
                    <div class="grid gap-3 md:grid-cols-2">
                        <div class="rounded-xl border border-green-300 bg-green-50 p-4 text-green-950">
                            <h3 class="mb-2 font-semibold">Platforma face singură</h3>
                            <ul class="list-disc space-y-1 pl-5 text-sm">
                                <li>citește documentele licitației, inclusiv cele scanate;</li>
                                <li>completează fișa procedurii, cu sursa fiecărei valori;</li>
                                <li>calculează costurile, plafonul, totalul și suma în litere;</li>
                                <li>completează toate documentele ofertei cu datele firmei și ale licitației;</li>
                                <li>verifică greșelile: câmpuri lipsă, preț greșit, documente expirate, termene;</li>
                                <li>face arhiva cu Word și PDF.</li>
                            </ul>
                        </div>
                        <div class="rounded-xl border border-blue-300 bg-blue-50 p-4 text-blue-950">
                            <h3 class="mb-2 font-semibold">Rămâne la tine</h3>
                            <ul class="list-disc space-y-1 pl-5 text-sm">
                                <li>alegerea licitației și descărcarea documentației;</li>
                                <li>verificarea valorilor importante (rândurile galbene);</li>
                                <li>textele despre obiectivul păzit;</li>
                                <li>prețul și decizia de a participa;</li>
                                <li>aprobarea, semnătura electronică, garanția, DUAE;</li>
                                <li>încărcarea ofertei în SEAP, la timp.</li>
                            </ul>
                        </div>
                    </div>
                </section>

                <!-- 6 -->
                <section id="culori" class="flex flex-col gap-3">
                    <h2 class="text-xl font-semibold">Culori și stări</h2>
                    <div class="grid gap-2 text-sm">
                        <div class="flex items-center gap-3">
                            <span class="w-28 rounded bg-yellow-100 px-2 py-1 text-center">galben</span> rând critic în fișă: trebuie verificat și
                            bifat
                        </div>
                        <div class="flex items-center gap-3">
                            <span class="w-28 rounded bg-red-100 px-2 py-1 text-center text-red-800">roșu</span> eroare blocantă: pachetul nu trece
                            până nu o corectezi
                        </div>
                        <div class="flex items-center gap-3">
                            <span class="w-28 rounded bg-amber-100 px-2 py-1 text-center text-amber-800">portocaliu</span> avertisment: citește și
                            decide
                        </div>
                        <div class="flex items-center gap-3">
                            <span class="w-28 rounded bg-green-100 px-2 py-1 text-center text-green-800">verde</span> verificare trecută
                        </div>
                    </div>
                    <h3 class="mt-2 font-semibold">Starea unei licitații</h3>
                    <div class="grid gap-2 text-sm">
                        <div v-for="[c, s, d] in statusuri" :key="s" class="flex items-center gap-3">
                            <span class="w-28 rounded px-2 py-1 text-center" :class="c">{{ s }}</span> {{ d }}
                        </div>
                    </div>
                </section>

                <!-- 7 -->
                <section id="probleme" class="flex flex-col gap-3">
                    <h2 class="text-xl font-semibold">Ce fac dacă…</h2>
                    <div class="divide-y rounded-xl border">
                        <details v-for="[q, r] in probleme" :key="q" class="group p-3">
                            <summary class="cursor-pointer font-medium">{{ q }}</summary>
                            <p class="mt-2 text-sm">{{ r }}</p>
                        </details>
                    </div>
                </section>

                <!-- 8 -->
                <section id="configurare" class="flex flex-col gap-3">
                    <h2 class="text-xl font-semibold">Adaptarea la firmă (meniul Configurare)</h2>
                    <p>Nu e nevoie de ea pentru o ofertă obișnuită. O folosești când vrei ca platforma să lucreze mai mult în locul tău:</p>
                    <ul class="list-disc space-y-1 pl-5">
                        <li>
                            <b>Biblioteca de texte</b> – scrii o dată paragrafele standard (consemne, puncte vulnerabile) și le inserezi apoi cu un
                            clic.
                        </li>
                        <li>
                            <b>Tipuri de ofertă și șabloane</b> – documentele Word din care se face oferta; aici le poți modifica sau poți crea alt
                            tip de ofertă.
                        </li>
                        <li><b>Câmpuri și extragere</b> – îi „arăți” platformei unde găsește o informație pe care n-o găsește singură.</li>
                        <li><b>Verificări</b> – reguli proprii (ex. „nu ofertăm sub 30 lei/oră”).</li>
                        <li><b>Setări</b> – salariul minim, contribuțiile, costurile firmei.</li>
                    </ul>
                    <p class="text-sm text-muted-foreground">
                        Pentru calculele exacte, lista completă a verificărilor și partea tehnică vezi
                        <Link :href="route('ajutor')" class="text-blue-700 underline">Detalii tehnice</Link>.
                    </p>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
