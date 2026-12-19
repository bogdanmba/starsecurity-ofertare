<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { Head } from '@inertiajs/vue3';
import { CheckCircle2, XCircle } from 'lucide-vue-next';

const props = defineProps<{
    stare: {
        extragere: 'ai' | 'reguli' | 'demo'; model_ai: string; libreoffice: boolean; pdftotext: boolean;
        baza_date: string; coada: string; php: string; laravel: string; sabloane: string[];
    };
    legal: { salariu_minim: number; salariu_minim_act: string; cam_pct: number; tva_pct: number; numerar_garantie_max: number };
    parametri: Record<string, number>;
    critice: string[];
    campuri: Record<string, string>;
}>();

const cuprins = [
    ['pe-scurt', 'Pe scurt'],
    ['stare', 'Starea sistemului'],
    ['primii-pasi', 'Primii pași (o singură dată)'],
    ['oferta', 'O ofertă, pas cu pas'],
    ['adaptare', 'Adaptarea la firma ta'],
    ['logic', 'Cum funcționează: logica'],
    ['extragere', '· Extragerea datelor'],
    ['pret', '· Calculul prețului'],
    ['verificari', '· Verificările automate'],
    ['pachet', '· Pachetul și aprobarea'],
    ['tehnic', 'Cum funcționează: tehnic'],
    ['sabloane', '· Șabloanele Word'],
    ['configurare', '· Configurare și comenzi'],
    ['securitate', '· Date și securitate'],
    ['probleme', 'Probleme frecvente'],
];

const metoda = {
    ai: `Claude API (${props.stare.model_ai}): fișa procedurii și textele tehnice sunt completate de AI.`,
    reguli: 'Reguli (fără AI): se extrag datele cu format fix; textele tehnice le scrii tu. Pentru AI, setează ANTHROPIC_API_KEY în .env.',
    demo: 'Mod demo (ANTHROPIC_FAKE=true): se folosesc răspunsuri AI salvate pentru modelul Pitești, oricare ar fi documentele încărcate.',
}[props.stare.extragere];

const p = props.parametri;
const n = (x: number, z = 2) => Number(x).toLocaleString('ro-RO', { maximumFractionDigits: z });

const verificari: [string, string, string][] = [
    ['blocant', 'Câmpuri critice goale sau neconfirmate', 'Fiecare valoare critică trebuie bifată „Verificat” după ce o compari cu sursa.'],
    ['blocant', 'Secțiuni ale propunerii tehnice necompletate', 'Amplasament, vulnerabilități, obiective, posturi, consemne, normare, Formularul 2.'],
    ['blocant', 'Preț lipsă', 'Prețul unitar îl alege omul în tabul Preț.'],
    ['blocant', 'Preț peste plafon', 'Plafon = valoarea estimată ÷ numărul de ore, rotunjit în jos la 2 zecimale.'],
    ['blocant', 'Preț sub costul minim legal', 'Salariu minim pe oră + spor de noapte + CAM. Sub el, oferta ar fi „preț neobișnuit de scăzut”.'],
    ['blocant', 'Preț sub costul complet', 'Nota de fundamentare s-ar depune cu profit negativ. Ajustează costurile reale sau prețul.'],
    ['blocant', 'Total greșit / peste valoarea estimată', 'Preț × ore se recalculează independent, inclusiv suma în litere.'],
    ['blocant', 'Termen de depunere depășit', 'Din câmpul termen_depunere.'],
    ['blocant', 'Document al firmei expirat la termen', 'ONRC, licența IGPR, ROF dispecerat, din Profilul firmei.'],
    ['blocant', 'Câmpuri necompletate în documente', 'Orice „[de completat: …]” rămas în documentele generate; spune ce câmp lipsește și în câte documente.'],
    ['blocant', 'Date inconsecvente între documente', 'Numărul procedurii trebuie să apară identic în fiecare document.'],
    ['avertisment', 'Garanție de participare', 'Valoarea, peste 2% din valoarea estimată, valabilitate mai mică decât a ofertei.'],
    ['avertisment', 'Document lipsă din profil / expiră în valabilitatea ofertei', 'ONRC mai vechi de 30 de zile e semnalat separat.'],
    ['avertisment', 'Sub 48 de ore până la depunere', ''],
    ['avertisment', 'Cerință din caiet fără răspuns vizibil', 'Cuvântul-cheie al cerinței (ex. „5 minute”) nu apare în propunerea tehnică.'],
    ['avertisment', 'Pasaje copiate din caietul de sarcini', '15+ cuvinte consecutive identice între textele redactate și documentație.'],
    ['avertisment', 'PDF-uri negenerate', 'LibreOffice nu e instalat: pachetul conține doar DOCX.'],
];

const statusuri: [string, string][] = [
    ['Ciornă', 'Licitație în lucru sau pachet generat cu erori blocante.'],
    ['Extragere în curs', 'Se citesc documentele și se completează fișa.'],
    ['De aprobat', 'Pachet generat fără erori blocante; așteaptă aprobarea.'],
    ['Validată', 'Aprobat: pachetul poartă numele aprobatorului și data. Orice modificare îl readuce la Ciornă.'],
];

const fisiereCod: [string, string][] = [
    ['app/Services/Ofertare/ExtractorText.php', 'Text pe pagini din PDF/DOCX (pdftotext sau smalot/pdfparser; DOCX → PDF cu LibreOffice).'],
    ['app/Services/Ofertare/ExtractorAI.php', 'Cererile către Claude API: fișa procedurii (cu sursă) și textele tehnice. Lista câmpurilor.'],
    ['app/Services/Ofertare/ExtractorReguli.php', 'Extragerea fără AI, prin expresii regulate, în același format ca AI-ul.'],
    ['app/Services/Ofertare/ClaudeClient.php', 'Apelul HTTP la Messages API, cu răspuns structurat (tool cu schemă JSON) și reîncercări.'],
    ['app/Services/Ofertare/CalculatorPret.php', 'Structura costului pe oră. Determinist, fără AI.'],
    ['app/Services/Ofertare/ValoriSablon.php', 'Toate valorile pentru șabloane: câmpuri, rânduri de tabel, blocuri.'],
    ['app/Services/Ofertare/Verificari.php', 'Regulile de verificare pe date și pe documentele generate.'],
    ['app/Services/Ofertare/GeneratorPachet.php', 'Completare DOCX (PhpWord), PDF (LibreOffice), ZIP și raportul de verificări.'],
    ['app/Services/Ofertare/SumaInLitere.php', 'Suma în litere în română („cinci sute douăzeci și trei de mii…”).'],
    ['app/Jobs/ExtrageLicitatie.php, GenereazaPachet.php', 'Pașii lungi, rulați în coadă (local: sincron).'],
    ['app/Http/Controllers/Ofertare/*', 'Paginile: licitații, profil firmă, șabloane, ajutor.'],
    ['resources/js/pages/*', 'Interfața (Vue 3 + Inertia).'],
    ['config/ofertare.php', 'Valorile implicite: parametri legali și de cost, praguri, câmpuri critice, setările AI.'],
    ['app/Services/Ofertare/Setari.php', 'Setările salvate din interfață (tabelul setari), aplicate peste config la pornire.'],
    ['app/Services/Ofertare/Campuri.php', 'Câmpurile predefinite plus câmpurile proprii și etichetele de extragere.'],
    ['app/Http/Controllers/Ofertare/ConfigurareController.php', 'Paginile de Configurare: setări, bibliotecă, câmpuri, etichete, verificări.'],
    ['database/seeders/sabloane/paza-umana/', 'Setul inițial de șabloane, construit din oferta Depoul CF Pitești.'],
];
</script>

<template>
    <Head title="Detalii tehnice" />
    <AppLayout :breadcrumbs="[{ title: 'Detalii tehnice', href: '/ajutor' }]">
        <div class="flex gap-8 p-4">
            <nav class="sticky top-4 hidden h-fit w-56 shrink-0 text-sm lg:block">
                <p class="mb-2 font-semibold">Cuprins</p>
                <ul class="grid gap-1">
                    <li v-for="[id, t] in cuprins" :key="id"><a :href="`#${id}`" class="text-muted-foreground hover:text-foreground" :class="t.startsWith('·') ? 'pl-3' : ''">{{ t.replace('· ', '') }}</a></li>
                </ul>
            </nav>

            <article class="prose-sm flex max-w-3xl flex-col gap-8 text-sm leading-relaxed">
                <section id="pe-scurt" class="flex flex-col gap-2">
                    <h1 class="text-2xl font-semibold">Detalii tehnice – Ofertare Star Security</h1>
                    <p class="rounded-lg border border-blue-200 bg-blue-50 p-3 text-sm text-blue-900">
                        Folosești platforma prima dată? Începe cu <a :href="route('ajutor.ghid')" class="font-medium underline">Ghidul de utilizare</a>, explicat pas cu pas.
                        Pagina de față descrie calculele, verificările și partea tehnică.
                    </p>
                    <p>
                        Aplicația transformă documentația unei licitații de pază (caiet de sarcini, fișa de date, anunțul, clarificările) în pachetul de ofertă
                        al firmei: propunerea tehnică cu Formularul 2, propunerea financiară cu nota de fundamentare, formularele 4, 6, 10, 11, 12 și ghidul intern de depunere,
                        în DOCX editabil și PDF, verificate automat.
                    </p>
                    <div class="grid gap-2 md:grid-cols-2">
                        <div class="rounded-lg border p-3"><b>Face automat:</b> citirea documentației, fișa procedurii cu sursa fiecărei valori, calculul costului, completarea tuturor documentelor, verificările, arhiva ZIP.</div>
                        <div class="rounded-lg border p-3"><b>Rămâne la om:</b> alegerea licitației, verificarea valorilor critice, prețul final, aprobarea, semnătura electronică, DUAE, garanția de participare și încărcarea în SEAP.</div>
                    </div>
                </section>

                <section id="stare" class="flex flex-col gap-2">
                    <h2 class="text-xl font-semibold">Starea sistemului</h2>
                    <table class="w-full">
                        <tbody>
                            <tr class="border-b"><td class="w-48 py-1.5 font-medium">Extragere</td><td>{{ metoda }}</td></tr>
                            <tr class="border-b"><td class="py-1.5 font-medium">LibreOffice (PDF)</td><td><CheckCircle2 v-if="stare.libreoffice" class="inline size-4 text-green-700" /><XCircle v-else class="inline size-4 text-amber-700" /> {{ stare.libreoffice ? 'instalat – pachetul conține și PDF-uri' : 'lipsește – pachetul conține doar DOCX' }}</td></tr>
                            <tr class="border-b"><td class="py-1.5 font-medium">pdftotext</td><td>{{ stare.pdftotext ? 'instalat (citire rapidă, cu aranjarea în pagină)' : 'lipsește – PDF-urile se citesc cu biblioteca PHP (suficient pentru PDF-uri cu text)' }}</td></tr>
                            <tr class="border-b"><td class="py-1.5 font-medium">Șabloane</td><td>{{ stare.sabloane.join('; ') || 'niciun set' }}</td></tr>
                            <tr class="border-b"><td class="py-1.5 font-medium">Salariu minim</td><td>{{ n(legal.salariu_minim, 0) }} lei ({{ legal.salariu_minim_act }}) · CAM {{ n(legal.cam_pct) }}% · TVA {{ n(legal.tva_pct, 0) }}%</td></tr>
                            <tr><td class="py-1.5 font-medium">Tehnic</td><td>PHP {{ stare.php }} · Laravel {{ stare.laravel }} · baza de date {{ stare.baza_date }} · coadă {{ stare.coada }}</td></tr>
                        </tbody>
                    </table>
                </section>

                <section id="primii-pasi" class="flex flex-col gap-2">
                    <h2 class="text-xl font-semibold">Primii pași (o singură dată)</h2>
                    <ol class="list-decimal space-y-1 pl-5">
                        <li><b>Profilul firmei → Datele fixe.</b> Denumirea exact ca în ONRC, sediul, reprezentantul legal și funcția, IBAN și banca, licențele IGPR și ANCOM, persoanele cu funcții de decizie. Ele apar identic în toate documentele; un câmp gol apare ca „[de completat: …]” și blochează pachetul.</li>
                        <li><b>Profilul firmei → Documentele oficiale.</b> Certificatul ONRC, licența IGPR cu vize, ROF-ul dispeceratului, licența ANCOM, cu data emiterii și a expirării. Aplicația oprește oferta dacă un document expiră înainte de termenul de depunere.</li>
                        <li><b>Profilul firmei → Experiența similară.</b> Contractele din ultimii 3 ani: obiect, beneficiar, nr./dată, valoare, perioadă. Apar în tabelul de experiență din propunerea tehnică.</li>
                        <li><b>Conturi.</b> Fiecare utilizator are cont propriu, creat de administrator cu <code>php artisan ofertare:utilizator email@firma.ro "Nume"</code>. Parola se schimbă din Setări → Parolă.</li>
                    </ol>
                </section>

                <section id="oferta" class="flex flex-col gap-2">
                    <h2 class="text-xl font-semibold">O ofertă, pas cu pas</h2>
                    <ol class="list-decimal space-y-2 pl-5">
                        <li><b>Licitații → Licitație nouă.</b> Încarci documentația (PDF, DOC/DOCX, ODT, RTF sau un ZIP cu toate) și alegi tipul ofertei. După încărcare, aplicația citește documentele și completează fișa.</li>
                        <li><b>Tabul 1. Documentație.</b> Lista fișierelor citite, câte pagini are fiecare, observațiile extragerii (ex. valori schimbate prin clarificări) și cerințele de calificare găsite. Poți adăuga documente noi (clarificări) și apăsa „Extrage din nou”: atenție, asta înlocuiește fișa și textele, inclusiv corecturile tale.</li>
                        <li><b>Tabul 2. Fișa procedurii.</b> Fiecare câmp are valoarea, documentul și pagina de unde a fost luată și fragmentul citat. Rândurile galbene sunt critice: compară cu sursa, corectează dacă e cazul și bifează „Verificat”. Apasă „Salvează fișa”.</li>
                        <li><b>Tabul 3. Texte propunere tehnică.</b> Capitolele specifice obiectivului: amplasamentul, punctele vulnerabile, obiectivele, posturile, consemnele, normarea și Formularul 2 (cerință din caiet → capitolul din propunere, plus un cuvânt-cheie care trebuie să apară în text). Restul propunerii vine din șablonul firmei.</li>
                        <li><b>Tabul 4. Preț.</b> Ajustezi parametrii de cost la costurile reale ale firmei și vezi costul minim legal, costul complet și plafonul. Scrii prețul unitar ofertat și apeși „Salvează prețul și parametrii”.</li>
                        <li><b>Tabul 5. Generare și descărcare.</b> Vezi verificările pe date, apeși „Generează pachetul”, citești rezultatul verificărilor și descarci ZIP-ul. Corectezi ce e blocant și generezi din nou.</li>
                        <li><b>Aprobare.</b> Când pachetul e „De aprobat”, aprobatorul deschide documentele, apoi apasă „Aprobă pachetul” (pachetul se regenerează cu numele lui și devine „Validată”) sau „Respinge” cu un motiv.</li>
                        <li><b>Depunerea</b> se face în afara aplicației: semnezi PDF-urile cu semnătura electronică extinsă, completezi DUAE și încarci totul în SEAP, după opisul din ghid.</li>
                    </ol>
                </section>

                <section id="adaptare" class="flex flex-col gap-2">
                    <h2 class="text-xl font-semibold">Adaptarea la firma ta (Configurare)</h2>
                    <p>Tot ce se repetă de la o ofertă la alta se parametrează din meniul <b>Configurare</b>, fără programare. Orice utilizator poate face modificările; se aplică la licitațiile noi și la următoarea generare a celor existente.</p>
                    <table class="w-full">
                        <tbody>
                            <tr class="border-b align-top"><td class="w-56 py-1.5 font-medium">Tipuri de ofertă și șabloane</td><td>Tipuri noi de ofertă (ex. monitorizare, achiziție directă), create goale sau copiate dintr-unul existent; documentele Word ale fiecăruia, cu numărul din opis și secțiunea SEAP; versiuni noi ale șabloanelor; lista documentelor aduse de firmă din opis (garanție, DUAE, ONRC…).</td></tr>
                            <tr class="border-b align-top"><td class="py-1.5 font-medium">Biblioteca de texte</td><td>Paragrafele standard pentru amplasament, puncte vulnerabile, obiective, consemne și normare. În licitație, butonul „Din bibliotecă” le inserează cu câmpurile din fișă completate (<code>{obiectiv_denumire}</code>, <code>{interventie_minute}</code>…). Ce e între paranteze drepte, ca <code>[adresa]</code>, trebuie completat: aplicația blochează pachetul până atunci.</td></tr>
                            <tr class="border-b align-top"><td class="py-1.5 font-medium">Câmpuri și extragere</td><td>Câmpuri proprii în fișa procedurii (text, număr, sumă, dată), folosibile în șabloane ca <code>${cheie}</code>, opțional critice sau cu valoare implicită. Etichete de extragere: „valoarea câmpului X vine după textul Y din documente”, pentru extragerea fără AI; au prioritate față de regulile predefinite.</td></tr>
                            <tr class="border-b align-top"><td class="py-1.5 font-medium">Verificări</td><td>Reguli proprii: un câmp (sau prețul, plafonul, valoarea totală) trebuie să fie completat, cel puțin/cel mult o valoare, să conțină un text, să fie la cel puțin N zile de azi; blocant sau avertisment; pentru toate tipurile de ofertă sau doar pentru unul.</td></tr>
                            <tr class="align-top"><td class="py-1.5 font-medium">Setări</td><td>Salariul minim și actul normativ, CAM, TVA, costurile implicite pe oră, pragurile verificărilor predefinite (ore până la termen, vechimea ONRC, procentul garanției, lungimea pasajelor copiate) și lista câmpurilor critice.</td></tr>
                        </tbody>
                    </table>
                </section>

                <section id="logic" class="flex flex-col gap-3">
                    <h2 class="text-xl font-semibold">Cum funcționează: logica</h2>
                    <div class="flex flex-wrap items-center gap-1 text-xs">
                        <template v-for="(e, i) in ['Documentație', 'Text pe pagini', 'Fișa procedurii', 'Confirmare umană', 'Texte tehnice', 'Preț ales de om', 'Documente DOCX/PDF', 'Verificări', 'Aprobare', 'ZIP validat']" :key="e">
                            <span class="rounded-md border bg-muted/40 px-2 py-1">{{ e }}</span><span v-if="i < 9" class="text-muted-foreground">→</span>
                        </template>
                    </div>
                    <p>
                        Principiul: AI-ul (sau regulile) doar <b>citește</b> documentația și <b>redactează</b> textele variabile. Tot ce ține de cifre, formulare,
                        calcule și verificări se face prin cod, determinist: aceleași date dau mereu același document. Nicio valoare critică nu ajunge în ofertă
                        fără să fie confirmată de om, iar niciun pachet nu e „Validat” fără aprobare.
                    </p>
                    <h3 class="font-semibold">Statusurile unei licitații</h3>
                    <table class="w-full"><tbody><tr v-for="[s, d] in statusuri" :key="s" class="border-b"><td class="w-40 py-1.5 font-medium">{{ s }}</td><td>{{ d }}</td></tr></tbody></table>
                </section>

                <section id="extragere" class="flex flex-col gap-2">
                    <h3 class="text-lg font-semibold">Extragerea datelor</h3>
                    <p>Documentele se transformă în text pagină cu pagină, ca fiecare valoare să poată fi legată de pagina din care provine. Apoi:</p>
                    <ul class="list-disc space-y-1 pl-5">
                        <li><b>Cu AI (cheie Claude API):</b> o primă cerere completează fișa procedurii (cele {{ Object.keys(campuri).length }} de câmpuri, plus posturile, cerințele pentru Formularul 2, grila de penalități, cerințele de calificare și observațiile). Răspunsul e structurat: pentru fiecare valoare, documentul, pagina și citatul. A doua cerere redactează textele propunerii tehnice, reformulate, fără copiere din caiet. PDF-urile scanate se trimit AI-ului ca PDF, ca să le poată citi.</li>
                        <li><b>Fără AI (reguli):</b> expresii regulate găsesc datele cu format previzibil: numărul procedurii (RO…_2026_…), anunțul (CN…), CPV-ul, valoarea estimată, garanțiile, valabilitatea, termenele, numărul de posturi, orele, durata, criteriul, legea, CIF-ul, timpul de intervenție. Textele tehnice rămân de scris de om.</li>
                        <li><b>Documente scanate (OCR):</b> multe caiete de sarcini din SEAP sunt scanate, fără text. Dacă pe calculator e instalat Tesseract cu limba română, aplicația le citește prin OCR (1–2 secunde pe pagină, o singură dată per fișier). Valorile citite prin OCR se verifică: cifrele și diacriticele pot ieși greșit.</li>
                        <li><b>Datele personale ale firmei</b> (IBAN, reprezentant) nu se trimit niciodată la AI: se completează local, în document.</li>
                    </ul>
                    <p><b>Câmpuri critice</b> (trebuie confirmate de om): <code v-for="c in critice" :key="c" class="mr-1">{{ c }}</code></p>
                    <details class="rounded-lg border p-3"><summary class="cursor-pointer font-medium">Toate câmpurile fișei procedurii</summary>
                        <table class="mt-2 w-full"><tbody><tr v-for="(d, k) in campuri" :key="k" class="border-b align-top"><td class="w-48 py-1 font-mono text-xs">{{ k }}</td><td class="py-1">{{ d }}</td></tr></tbody></table>
                    </details>
                </section>

                <section id="pret" class="flex flex-col gap-2">
                    <h3 class="text-lg font-semibold">Calculul prețului (lei/oră, fără TVA)</h3>
                    <table class="w-full">
                        <tbody>
                            <tr class="border-b"><td class="w-56 py-1.5 font-medium">Salariu pe oră</td><td>salariul minim brut ({{ n(p.salariu_minim, 0) }} lei) ÷ {{ p.ore_lunare_norma }} ore/lună</td></tr>
                            <tr class="border-b"><td class="py-1.5 font-medium">Spor de noapte</td><td>salariu pe oră × {{ n(p.pondere_noapte_pct) }}% ore de noapte × {{ p.spor_noapte_pct }}%</td></tr>
                            <tr class="border-b"><td class="py-1.5 font-medium">CAM</td><td>{{ n(p.cam_pct) }}% din (salariu + spor de noapte)</td></tr>
                            <tr class="border-b bg-muted/30"><td class="py-1.5 font-semibold">= Cost minim legal</td><td>sub el, prețul e blocant</td></tr>
                            <tr class="border-b"><td class="py-1.5 font-medium">+ Sărbători legale</td><td>salariu pe oră × {{ p.zile_sarbatori_an }} zile ÷ 365 × {{ p.spor_sarbatori_pct }}%, cu CAM (0 dacă se compensează cu timp liber)</td></tr>
                            <tr class="border-b"><td class="py-1.5 font-medium">+ Concediu și înlocuiri</td><td>{{ p.cota_concediu_inlocuiri_pct }}% din costul minim legal</td></tr>
                            <tr class="border-b"><td class="py-1.5 font-medium">+ Echipament, dispecerat</td><td>{{ n(p.echipament_ora) }} + {{ n(p.dispecerat_ora) }} lei/oră</td></tr>
                            <tr class="border-b"><td class="py-1.5 font-medium">+ Management</td><td>{{ p.management_pct }}% din costurile directe</td></tr>
                            <tr class="border-b bg-muted/30"><td class="py-1.5 font-semibold">= Cost complet</td><td>sub el, nota de fundamentare ar avea profit negativ: blocant</td></tr>
                            <tr><td class="py-1.5 font-medium">+ Profit dorit</td><td>{{ p.profit_pct }}% → „prețul cu profitul dorit”, doar orientativ</td></tr>
                        </tbody>
                    </table>
                    <p>Valorile de mai sus sunt cele implicite; pe fiecare licitație le poți schimba în tabul Preț. Plafonul = valoarea estimată ÷ ore. Prețul final îl alegi tu; nota de fundamentare din propunerea financiară arată exact rândurile acestui calcul, iar profitul e diferența până la prețul ales.</p>
                </section>

                <section id="verificari" class="flex flex-col gap-2">
                    <h3 class="text-lg font-semibold">Verificările automate</h3>
                    <p>Rulează la fiecare generare, întâi pe date, apoi pe documentele generate. Un rezultat <b class="text-red-700">blocant</b> ține pachetul în Ciornă; un <b class="text-amber-700">avertisment</b> trebuie doar citit.</p>
                    <table class="w-full">
                        <tbody>
                            <tr v-for="[nivel, t, d] in verificari" :key="t" class="border-b align-top">
                                <td class="w-28 py-1.5" :class="nivel === 'blocant' ? 'text-red-700' : 'text-amber-700'">{{ nivel }}</td>
                                <td class="w-72 py-1.5 font-medium">{{ t }}</td><td class="py-1.5 text-muted-foreground">{{ d }}</td>
                            </tr>
                        </tbody>
                    </table>
                </section>

                <section id="pachet" class="flex flex-col gap-2">
                    <h3 class="text-lg font-semibold">Pachetul și aprobarea</h3>
                    <ul class="list-disc space-y-1 pl-5">
                        <li><b>ZIP-ul</b> conține <code>DOCX_editabile/</code> (pentru corecturi în Word), <code>PDF_de_semnat/</code> (pentru semnătura electronică) și <code>verificari.txt</code>. Fișierele sunt numerotate în ordinea din opis.</li>
                        <li><b>Numele</b> începe cu <code>CIORNA_</code> până la aprobare și cu <code>Oferta_VALIDATA_</code> după.</li>
                        <li><b>Ghidul de completare și depunere</b> (00) e intern: opisul cu secțiunea SEAP a fiecărui document, ce se completează unde, garanția, termenele și rezultatul verificărilor. Nu se depune.</li>
                        <li><b>După aprobare</b>, orice modificare a fișei, a textelor sau a prețului readuce licitația la Ciornă: pachetul trebuie generat și aprobat din nou.</li>
                    </ul>
                </section>

                <section id="tehnic" class="flex flex-col gap-2">
                    <h2 class="text-xl font-semibold">Cum funcționează: tehnic</h2>
                    <table class="w-full">
                        <tbody>
                            <tr class="border-b"><td class="w-48 py-1.5 font-medium">Aplicația</td><td>Laravel 12 (PHP) + Vue 3 cu Inertia; autentificare cu email și parolă</td></tr>
                            <tr class="border-b"><td class="py-1.5 font-medium">Baza de date</td><td>SQLite local (<code>database/database.sqlite</code>), PostgreSQL pe server</td></tr>
                            <tr class="border-b"><td class="py-1.5 font-medium">Pași lungi</td><td>Cozi Laravel: local sincron (în cerere), pe server un <code>queue:work</code> permanent</td></tr>
                            <tr class="border-b"><td class="py-1.5 font-medium">Citire documente</td><td>pdftotext (poppler) sau smalot/pdfparser; DOCX convertit în PDF cu LibreOffice, ca paginile să corespundă</td></tr>
                            <tr class="border-b"><td class="py-1.5 font-medium">AI</td><td>Claude Messages API, cu un tool cu schemă JSON impus, deci răspuns structurat și validat</td></tr>
                            <tr class="border-b"><td class="py-1.5 font-medium">Documente</td><td>PhpWord TemplateProcessor pe șabloane DOCX; PDF cu LibreOffice headless, într-o singură pornire pentru tot pachetul</td></tr>
                            <tr><td class="py-1.5 font-medium">Fișiere</td><td>Discul privat <code>storage/app/private</code>: documentația, pachetele, șabloanele, documentele firmei; nimic nu e servit public</td></tr>
                        </tbody>
                    </table>
                    <h3 class="font-semibold">Drumul datelor</h3>
                    <ol class="list-decimal space-y-1 pl-5">
                        <li>Fișierele încărcate se salvează în <code>licitatii/&lt;id&gt;/documentatie</code>; arhivele ZIP se despachetează.</li>
                        <li><code>ExtrageLicitatie</code> scoate textul (pagini separate prin caracterul de pagină nouă) și îl salvează în <code>tender_files</code>.</li>
                        <li>Extractorul (AI sau reguli) întoarce fișa: pentru fiecare câmp <code>{value, doc, page, quote, confirmed}</code>, salvată ca JSON în <code>tenders.fisa</code>; textele tehnice în <code>tenders.continut</code>.</li>
                        <li>Omul confirmă/corectează fișa, textele și prețul (<code>tenders.pret_unitar</code>, parametrii în <code>tenders.pret</code>).</li>
                        <li><code>GenereazaPachet</code>: <code>ValoriSablon</code> construiește valorile, <code>GeneratorPachet</code> completează fiecare șablon, rulează <code>Verificari</code>, convertește în PDF și face ZIP-ul în <code>pachete/&lt;id&gt;</code>.</li>
                    </ol>
                    <details class="rounded-lg border p-3"><summary class="cursor-pointer font-medium">Unde e codul</summary>
                        <table class="mt-2 w-full"><tbody><tr v-for="[f, d] in fisiereCod" :key="f" class="border-b align-top"><td class="w-80 py-1 font-mono text-xs">{{ f }}</td><td class="py-1">{{ d }}</td></tr></tbody></table>
                    </details>
                </section>

                <section id="sabloane" class="flex flex-col gap-2">
                    <h3 class="text-lg font-semibold">Șabloanele Word</h3>
                    <p>Un șablon e un document Word obișnuit, cu câmpuri pe care aplicația le înlocuiește. Se editează în Word și se încarcă din pagina Șabloane ca versiune nouă; versiunile vechi rămân pe disc.</p>
                    <table class="w-full">
                        <tbody>
                            <tr class="border-b"><td class="w-56 py-1.5 font-mono text-xs">${autoritate}</td><td>câmp simplu: orice câmp din fișă, <code>firma_*</code> din profil, <code>pret_unitar</code>, <code>valoare_totala</code>, <code>valoare_totala_litere</code>, <code>plafon_orar</code>, <code>data_oferta</code> etc.</td></tr>
                            <tr class="border-b"><td class="py-1.5 font-mono text-xs">${bloc_consemne} … ${/bloc_consemne}</td><td>bloc repetat pentru fiecare element (pe paragrafe separate), cu <code>${consemn}</code> în interior; la fel <code>bloc_vulnerabilitati</code>, <code>bloc_obiective</code>, <code>bloc_verificari</code></td></tr>
                            <tr><td class="py-1.5 font-mono text-xs">${rand_post_nume}</td><td>rând de tabel repetat: cheia <code>rand_*</code> în prima celulă, restul celulelor cu <code>rand_post_tip</code>, <code>rand_post_program</code>…; la fel pentru opis, experiență, Formularul 2, structura costului</td></tr>
                        </tbody>
                    </table>
                    <p>La încărcare, aplicația listează câmpurile găsite și le semnalează pe cele pe care nu le cunoaște. Un câmp pe care nu-l poate completa apare în document ca „[de completat: nume]” și e prins de verificări.</p>
                </section>

                <section id="configurare" class="flex flex-col gap-2">
                    <h3 class="text-lg font-semibold">Configurare și comenzi</h3>
                    <table class="w-full">
                        <tbody>
                            <tr class="border-b"><td class="w-64 py-1.5 font-mono text-xs">ANTHROPIC_API_KEY</td><td>cheia Claude API; fără ea, extragerea merge prin reguli</td></tr>
                            <tr class="border-b"><td class="py-1.5 font-mono text-xs">ANTHROPIC_FAKE=true</td><td>mod demo cu răspunsuri salvate (modelul Pitești)</td></tr>
                            <tr class="border-b"><td class="py-1.5 font-mono text-xs">OFERTARE_SALARIU_MINIM, _ACT, OFERTARE_CAM_PCT, OFERTARE_TVA_PCT</td><td>parametrii legali, schimbați fără programare</td></tr>
                            <tr class="border-b"><td class="py-1.5 font-mono text-xs">OFERTARE_SOFFICE, OFERTARE_PDFTOTEXT</td><td>căile programelor externe (porneste.bat le detectează pe Windows)</td></tr>
                            <tr class="border-b"><td class="py-1.5 font-mono text-xs">OFERTARE_ADMIN_EMAIL / _PASSWORD</td><td>contul inițial; fără parolă, se generează una și se afișează o dată</td></tr>
                            <tr class="border-b"><td class="py-1.5 font-mono text-xs">php artisan ofertare:utilizator</td><td>cont nou sau parolă nouă</td></tr>
                            <tr class="border-b"><td class="py-1.5 font-mono text-xs">php artisan ofertare:test fișiere… --pret= --confirma</td><td>tot fluxul din linia de comandă, cronometrat, cu tokenii AI consumați</td></tr>
                            <tr><td class="py-1.5 font-mono text-xs">porneste.bat</td><td>pornirea locală pe Windows: verifică PHP, instalează dependențele, pregătește baza de date, pornește serverul la 127.0.0.1:8000 și, minimizată, fereastra „Ofertare - lucrări în fundal” (coada de lucru: citire, OCR, generare)</td></tr>
                        </tbody>
                    </table>
                </section>

                <section id="securitate" class="flex flex-col gap-2">
                    <h3 class="text-lg font-semibold">Date și securitate</h3>
                    <ul class="list-disc space-y-1 pl-5">
                        <li>Toate paginile cer autentificare; înregistrarea publică e dezactivată; după 5 încercări greșite autentificarea se blochează temporar.</li>
                        <li>IBAN-ul e criptat în baza de date și nu se afișează în formular.</li>
                        <li>La AI se trimite doar documentația licitației, prin API-ul comercial; datele firmei se completează local.</li>
                        <li>Codul e public pe GitHub; datele reale (profilul, documentele, ofertele) stau doar în baza de date și în <code>storage</code>, care nu se urcă în repo.</li>
                    </ul>
                </section>

                <section id="probleme" class="flex flex-col gap-2">
                    <h2 class="text-xl font-semibold">Probleme frecvente</h2>
                    <dl class="grid gap-2">
                        <div><dt class="font-medium">Am pierdut parola.</dt><dd class="text-muted-foreground">În folderul aplicației: <code>php artisan ofertare:utilizator ofertare@starsecurity.ro "Administrator ofertare"</code> și alegi una nouă.</dd></div>
                        <div><dt class="font-medium">Caseta albastră rămâne la „Pregătesc…”.</dt><dd class="text-muted-foreground">Nu rulează fereastra „Ofertare - lucrări în fundal”. Închide aplicația și pornește din nou <code>porneste.bat</code>.</dd></div>
                        <div><dt class="font-medium">Pachetul nu are PDF-uri.</dt><dd class="text-muted-foreground">Instalează LibreOffice și repornește <code>porneste.bat</code>; îl găsește singur.</dd></div>
                        <div><dt class="font-medium">Fișa are multe câmpuri goale.</dt><dd class="text-muted-foreground">Fără AI, regulile găsesc doar datele cu format fix. Completează manual din documente (sursa e la îndemână în tabul Documentație) sau configurează cheia API.</dd></div>
                        <div><dt class="font-medium">Un document apare „scanat”.</dt><dd class="text-muted-foreground">Nu are text. Cu Tesseract instalat (vezi README) se citește prin OCR; cu AI se citește și ca imagine. Altfel, completează manual valorile din el.</dd></div>
                        <div><dt class="font-medium">Licitația a rămas „în lucru”.</dt><dd class="text-muted-foreground">Dacă serverul a fost oprit în timpul unei operații, după 15 minute se deblochează singură când deschizi licitația; pornește din nou operația.</dd></div>
                        <div><dt class="font-medium">„[de completat: …]” în documente.</dt><dd class="text-muted-foreground">Câmpul din paranteză lipsește: <code>firma_*</code> în Profilul firmei, restul în fișă sau în texte. Verificarea spune în câte documente apare.</dd></div>
                    </dl>
                </section>
            </article>
        </div>
    </AppLayout>
</template>
