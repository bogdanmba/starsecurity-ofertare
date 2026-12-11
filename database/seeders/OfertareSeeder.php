<?php

namespace Database\Seeders;

use App\Models\CompanyProfile;
use App\Models\TemplateSet;
use App\Services\Ofertare\Sabloane;
use Illuminate\Database\Seeder;

/**
 * Datele inițiale ale pilotului: profilul Star Systems Security (doar datele confirmate din
 * documentele publice; restul rămân de completat în aplicație) și setul de șabloane
 * „Pază umană – licitație”, construit din oferta Depoul CF Pitești.
 */
class OfertareSeeder extends Seeder
{
    public const FISIERE = [
        ['00_Ghid_Completare_Depunere.docx', 0, 'Ghid de completare și depunere (intern)', null, false],
        ['01_Propunere_Tehnica.docx', 1, 'Propunerea tehnică și Formularul 2', 'Documente de ofertă tehnică', true],
        ['03_Propunere_Financiara.docx', 3, 'Propunerea financiară – Formular 3, anexă și notă de fundamentare', 'Ofertă financiară (preț criptat)', true],
        ['04_Formular_4_Acceptare_conditii_contractuale.docx', 4, 'Formular 4 – Acceptarea condițiilor contractuale', 'Documente de calificare', true],
        ['06_Formular_6_Obligatii_mediu_social_munca.docx', 6, 'Formular 6 – Obligații de mediu, social și muncă', 'Documente de ofertă tehnică', true],
        ['10_Formular_10_Conflict_de_interese.docx', 10, 'Formular 10 – Declarație privind conflictul de interese', 'Documente de calificare', true],
        ['11_Formular_11_Angajament_nesubcontractare.docx', 11, 'Formular 11 – Angajament de nesubcontractare', 'Documente de ofertă tehnică', true],
        ['12_Formular_12_Acord_date_personale.docx', 12, 'Formular 12 – Acord privind prelucrarea datelor personale', 'Documente de calificare', true],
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

        if ($set->files()->count() === 0) {
            $sabloane = app(Sabloane::class);
            foreach (self::FISIERE as [$fisier, $ordine, $document, $sectiune, $seDepune]) {
                $sabloane->adaugaFisier($set, database_path("seeders/sabloane/paza-umana/$fisier"), [
                    'ordine' => $ordine, 'document' => $document, 'sectiune_seap' => $sectiune,
                    'se_depune' => $seDepune, 'nume_fisier' => $fisier,
                ]);
            }
        }
    }
}
