<?php

namespace Database\Seeders;

use App\Models\CompanyProfile;
use App\Models\Setare;
use App\Models\TemplateSet;
use App\Models\TextBlock;
use App\Services\Ofertare\Sabloane;
use Illuminate\Database\Seeder;

/**
 * Datele inițiale ale pilotului: profilul Star Systems Security (doar datele confirmate din
 * documentele publice; restul rămân de completat în aplicație) și setul de șabloane
 * „Pază umană – licitație”, construit din oferta Depoul CF Pitești.
 */
class OfertareSeeder extends Seeder
{
    /** Ordinea documentelor adăugate după primele instalări (se adaugă și în seturile existente). */
    public const ADAUGATE_ULTERIOR = [2, 5];

    public const FISIERE = [
        ['00_Ghid_Completare_Depunere.docx', 0, 'Ghid de completare și depunere (intern)', null, false, null],
        ['01_Propunere_Tehnica.docx', 1, 'Propunerea tehnică și Formularul 2', 'Documente de ofertă tehnică', true, null],
        ['02_Formular_1_Garantie_de_participare_model_banca.docx', 2, 'Formular 1 – Scrisoare de garanție de participare (model pentru bancă)', 'Garanția de participare (dovada)', false, 'garantie_participare'],
        ['03_Propunere_Financiara.docx', 3, 'Propunerea financiară – Formular 3, anexă și notă de fundamentare', 'Ofertă financiară (preț criptat)', true, null],
        ['04_Formular_4_Acceptare_conditii_contractuale.docx', 4, 'Formular 4 – Acceptarea condițiilor contractuale', 'Documente de calificare', true, null],
        ['05_Formular_5_Restituire_garantie_de_participare.docx', 5, 'Formular 5 – Cerere de restituire a garanției de participare (după procedură)', null, false, 'garantie_participare'],
        ['06_Formular_6_Obligatii_mediu_social_munca.docx', 6, 'Formular 6 – Obligații de mediu, social și muncă', 'Documente de ofertă tehnică', true, null],
        ['10_Formular_10_Conflict_de_interese.docx', 10, 'Formular 10 – Declarație privind conflictul de interese', 'Documente de calificare', true, null],
        ['11_Formular_11_Angajament_nesubcontractare.docx', 11, 'Formular 11 – Angajament de nesubcontractare', 'Documente de ofertă tehnică', true, null],
        ['12_Formular_12_Acord_date_personale.docx', 12, 'Formular 12 – Acord privind prelucrarea datelor personale', 'Documente de calificare', true, null],
    ];

    public function run(): void
    {
        CompanyProfile::query()->firstOrCreate([], [
            'denumire' => 'S.C. STAR SISTEMS SECURITY S.R.L.',
            'cui' => 'RO 17810427',
            'orc' => 'J40/12980/2005',
            'functie' => 'administrator',
            'caen' => '8001 – Activități de protecție și gardă',
            'prezentare' => 'Societatea activează din anul 2005 în domeniul securității private și oferă servicii de pază și protecție cu agenți proprii, '
                .'sisteme de alarmă și supraveghere video (CCTV), monitorizare prin dispecerat propriu cu echipaje de intervenție rapidă și service. '
                .'Are puncte de lucru în București, Ilfov, Dâmbovița, Argeș și Călărași și monitorizează aproximativ 1.000 de abonați.',
            'acoperire' => 'Ofertantul dispune de dispecerat de monitorizare propriu, funcțional permanent, și de echipaje proprii de intervenție '
                .'rapidă în județele Argeș, Dâmbovița, Ilfov și în municipiul București, dotate cu autospeciale și mijloace de comunicare radio/telefon. '
                .'Traseele de intervenție și resursele alocate sunt detaliate în Regulamentul de organizare și funcționare a dispeceratului.',
        ]);

        $set = TemplateSet::query()->firstOrCreate(['slug' => 'paza-umana-licitatie'], [
            'nume' => 'Pază umană – licitație (Legea 98/99)',
            'tip_procedura' => 'Licitație deschisă / procedură simplificată',
            'model_cost' => 'ora',
            'descriere' => 'Construit din oferta „Servicii de Pază la Depoul CF Pitești” (2026).',
        ]);

        $this->biblioteca();

        // Setul nou primește toate documentele. Unul existent primește o singură dată documentele adăugate
        // ulterior în aplicație (Formularele 1 și 5, decembrie 2026), ca să nu le readucem dacă firma le șterge.
        $sabloane = app(Sabloane::class);
        $nou = $set->files()->count() === 0;
        foreach (self::FISIERE as [$fisier, $ordine, $document, $sectiune, $seDepune, $conditie]) {
            $adaugat = 'seeder.sablon.'.$set->slug.'.'.$fisier;
            if (! $nou && (Setare::query()->whereKey($adaugat)->exists() || $set->files()->where('ordine', $ordine)->exists()
                || ! in_array($ordine, self::ADAUGATE_ULTERIOR, true))) {
                continue;
            }
            $sabloane->adaugaFisier($set, database_path("seeders/sabloane/paza-umana/$fisier"), [
                'ordine' => $ordine, 'document' => $document, 'sectiune_seap' => $sectiune,
                'se_depune' => $seDepune, 'nume_fisier' => $fisier, 'conditie' => $conditie,
            ]);
            Setare::query()->updateOrCreate(['cheie' => $adaugat], ['valoare' => now()->toDateString()]);
        }
    }

    /** Textele standard inițiale ale bibliotecii; firma le editează și adaugă altele din Configurare. */
    private function biblioteca(): void
    {
        if (TextBlock::query()->exists()) {
            return;
        }
        $texte = [
            ['amplasament', 'Obiectiv industrial / depou – schelet', 'Obiectivul {obiectiv_denumire}, aparținând {autoritate}, este situat la [adresa], ocupă o suprafață de aproximativ [suprafața] și este împrejmuit cu [tipul împrejmuirii, înălțimea]. Se învecinează la nord cu [...], la sud cu [...], la est cu [...] și la vest cu [...]. Activitatea principală desfășurată în incintă este [activitatea]. Serviciul de pază acoperă: [clădirile, depozitele, utilajele și bunurile păzite].'],
            ['amplasament', 'Clădire de birouri – schelet', 'Obiectivul {obiectiv_denumire}, aparținând {autoritate}, este o clădire de birouri cu [număr] niveluri, situată la [adresa], cu acces pentru public prin [intrări] și acces auto prin [poartă/parcare]. Serviciul de pază acoperă controlul accesului, holurile, căile de evacuare, parcarea și bunurile din incintă.'],
            ['vulnerabilitate', 'Perimetru neîmprejmuit', 'Porțiunile de perimetru fără împrejmuire sau cu împrejmuire deteriorată – risc de acces neautorizat și sustrageri; se includ în itinerarul postului mobil, cu verificări mai dese pe timp de noapte, iar deteriorările se raportează beneficiarului.'],
            ['vulnerabilitate', 'Depozite de carburanți și lubrifianți', 'Zona rezervoarelor de carburant, a stației de alimentare și a magaziei de uleiuri – risc de sustragere și de incendiu; se asigură patrulare permanentă, interdicția surselor de foc deschis și aplicarea procedurilor P.S.I.'],
            ['vulnerabilitate', 'Iluminat insuficient', 'Zonele cu vizibilitate redusă pe timp de noapte – risc de pătrundere neobservată; se verifică iluminatul la intrarea în tură, se semnalează defecțiunile și se intensifică patrularea în aceste zone.'],
            ['vulnerabilitate', 'Materiale feroase și neferoase', 'Depozitele de metale feroase și neferoase și echipamentele staționate – ținte frecvente pentru sustrageri; se includ în traseele de patrulare și în pânde, iar ieșirea materialelor se permite doar cu documente legale.'],
            ['vulnerabilitate', 'Acces auto și persoane neautorizate', 'Porțile de acces auto și pietonal – risc de intrare neautorizată și de scoatere a bunurilor fără forme legale; se controlează documentele, autovehiculele și bagajele la intrare și la ieșire.'],
            ['obiectiv', 'Integritatea bunurilor', 'integritatea clădirilor, instalațiilor, utilajelor și a celorlalte bunuri din incintă;'],
            ['obiectiv', 'Prevenirea sustragerilor', 'prevenirea sustragerilor de bunuri, materiale, carburanți și piese;'],
            ['obiectiv', 'Paza persoanelor', 'paza bunurilor și protecția persoanelor aflate în incintă;'],
            ['obiectiv', 'Controlul accesului', 'controlul accesului persoanelor și al autovehiculelor la intrare și la ieșire;'],
            ['obiectiv', 'Cooperarea cu poliția', 'prevenirea și limitarea pagubelor produse prin infracțiuni sau contravenții, în cooperare cu {politie_competenta};'],
            ['consemn', 'Post fix – control acces', 'Postul nr. [n] – Control acces: agentul permite intrarea personalului numai pe baza legitimației de serviciu sau a tabelului nominal aprobat, verifică bagajele la intrare și la ieșire, înregistrează vizitatorii și autovehiculele și verifică documentele care însoțesc bunurile scoase din incintă.'],
            ['consemn', 'Post mobil – patrulare', 'Postul nr. [n] – Mobil: agentul patrulează permanent pe itinerarul din planul de pază, cu accent pe punctele vulnerabile, execută pânde în locurile expuse sustragerilor și anunță imediat dispeceratul la orice eveniment; în caz de nevoie, echipajul de intervenție ajunge în cel mult {interventie_minute} minute.'],
            ['consemn', 'Post fix – recepție / clădire', 'Postul nr. [n] – Recepție: agentul primește vizitatorii, verifică identitatea și programările, eliberează ecusoanele de vizitator, supraveghează sistemele de alarmă și supraveghere video și asigură evacuarea în situații de urgență.'],
            ['normare', 'Posturi permanente 24/7', 'fiecare post funcționează 24 h/zi × 365 zile = 8.760 ore/an, în total {ore_total} ore pentru {nr_posturi} posturi, în ture succesive, cu sobrietatea verificată la intrarea în tură.'],
        ];
        foreach ($texte as $i => [$cat, $titlu, $continut]) {
            TextBlock::create(['categorie' => $cat, 'titlu' => $titlu, 'continut' => $continut, 'ordine' => $i]);
        }
    }
}
