# Ofertare Star Security – pilot (etapa 1)

Aplicație web internă care transformă documentația unei licitații de pază în pachetul de ofertă al
Star Systems Security: fișa procedurii extrasă de AI (cu pagina-sursă), textele specifice obiectivului,
calculatorul de preț, documentele completate din șabloanele firmei (DOCX + PDF), verificările automate
și arhiva ZIP. Aplicația **nu** semnează și **nu** depune oferta.

Stack: Laravel 12 + Vue 3 (Inertia), PostgreSQL, cozi Laravel, Claude API, PhpWord, LibreOffice.

În aplicație, pagina **Ajutor** (meniul din stânga) explică modul de folosire și cum funcționează sistemul, logic și tehnic, cu starea curentă (AI sau reguli, LibreOffice, parametri legali).

## Ce face pilotul

| Pas | Unde | Cine |
|---|---|---|
| 1. Încărcare documentație (PDF, DOC/DOCX, ZIP) | Licitații → Licitație nouă | om |
| 2. Extragere fișă procedură + sursa fiecărei valori | `ExtrageLicitatie` (coadă) | AI |
| 3. Redactare capitole variabile (amplasament, vulnerabilități, consemne, Formular 2) | același job | AI |
| 4. Confirmarea valorilor critice, corecturi | tab „Fișa procedurii”, „Texte” | om |
| 5. Calculator de preț, alegerea prețului | tab „Preț” | om decide |
| 6. Generare DOCX/PDF, verificări, ZIP | `GenereazaPachet` (coadă) | automat |

Fluxul de aprobare cu roluri, emailul și WhatsApp sunt în etapa 2.

## Pornire rapidă pe Windows (pentru verificare)

1. Instalează [Laravel Herd](https://herd.laravel.com/windows) (gratuit; aduce PHP, Composer și Node).
   Opțional: [LibreOffice](https://www.libreoffice.org/download/), ca pachetul să conțină și PDF-uri.
2. Dublu-click pe `porneste.bat`. Prima dată instalează dependențele (câteva minute), creează baza de date
   SQLite și afișează **o singură dată** parola contului `ofertare@starsecurity.ro`.
3. Se deschide http://127.0.0.1:8000. Închide fereastra neagră ca să oprești aplicația.

Local, extragerea merge prin reguli (fără cheie API); fără LibreOffice, pachetul conține doar DOCX.

## Cerințe server

- PHP 8.2+ (extensii: pgsql, zip, xml, mbstring, intl), Composer, Node 20+
- PostgreSQL 15+ (merge și SQLite pentru test local)
- `libreoffice` (headless) și `poppler-utils` (`pdftotext`)
- Redis sau coadă `database` + un `php artisan queue:work` permanent (supervisor/systemd)

## Instalare

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env && php artisan key:generate
# completează DB_*, ANTHROPIC_API_KEY, OFERTARE_ADMIN_PASSWORD în .env
php artisan migrate --seed          # profilul firmei + setul de șabloane „Pază umană”
php artisan ofertare:utilizator nume@starsecurity.ro "Nume Prenume"   # conturi noi
php artisan queue:work --timeout=900
```

## Autentificare

Toată aplicația e în spatele login-ului (email + parolă); fără cont nu se vede nicio pagină.

- Contul inițial: `OFERTARE_ADMIN_EMAIL` și `OFERTARE_ADMIN_PASSWORD` din `.env` (minim 12 caractere).
  Dacă parola lipsește, `php artisan db:seed` generează una aleatorie și o afișează o singură dată.
  Codul e public, deci **nu există parolă implicită**.
- Conturi noi: `php artisan ofertare:utilizator email@firma.ro "Nume Prenume"` (parola se cere interactiv).
- Înregistrarea publică e dezactivată. Parola se schimbă din Setări → Parolă; resetarea prin email
  funcționează după configurarea `MAIL_*` în `.env`.
- După 5 încercări greșite, autentificarea se blochează temporar.

## Demo fără cheie API

`ANTHROPIC_FAKE=true` folosește răspunsurile salvate în `storage/app/fixtures/` (modelul Depoul CF Pitești).
Pentru un test complet din linia de comandă, cronometrat:

```bash
php artisan ofertare:test tests/fixtures/*.pdf --pret=29.90 --confirma
```

Pe o licitație reală (cu cheie API), comanda afișează și tokenii consumați: costul AI pe ofertă.

## Parametri legali

Salariul minim, actul normativ, CAM și TVA se schimbă din `.env` (`OFERTARE_*`), fără cod.
Parametrii de cost (sporuri, cote, echipament, dispecerat, management, profit) au valori implicite în
`config/ofertare.php` și se modifică pe fiecare licitație, în calculator.

## Șabloane

Documente Word cu câmpuri `${camp}`; blocuri repetabile `${bloc_x}` … `${/bloc_x}` pe paragrafe separate;
rânduri repetabile de tabel cu `${rand_*}` în prima celulă. Se descarcă din pagina „Șabloane”, se editează în
Word și se încarcă înapoi ca versiune nouă. `tools/build_templates.py` reconstruiește setul inițial.

## Verificări

Blocante: câmpuri critice goale sau neconfirmate, preț lipsă, peste plafon, sub costul minim legal
(salariu minim + spor de noapte + CAM), sub costul complet (nota de fundamentare ar avea profit negativ),
total greșit, total peste valoarea estimată, termen depășit, document al firmei expirat la termen,
câmpuri necompletate în documente, date inconsecvente între documente.
Avertismente: garanția de participare, documente lipsă din profil sau care expiră în perioada de
valabilitate, certificat ONRC mai vechi de 30 de zile, sub 48 de ore până la termen, cerințe din caiet fără
răspuns vizibil, pasaje de 15+ cuvinte identice cu caietul de sarcini.

## Securitate și date

- IBAN-ul e criptat în baza de date; nu se afișează în formular.
- La AI se trimite doar documentația licitației; datele firmei se completează local, în document.
- Pachetele și documentația stau pe discul `local` (`storage/app/private`), neservite public.

## Teste

```bash
./vendor/bin/pest
```
