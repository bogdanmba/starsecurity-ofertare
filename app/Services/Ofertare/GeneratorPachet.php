<?php

namespace App\Services\Ofertare;

use App\Models\CompanyProfile;
use App\Models\Tender;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\TemplateProcessor;
use RuntimeException;
use ZipArchive;

/**
 * Pasul 5: completează toate documentele setului de șabloane, le convertește în PDF,
 * rulează verificările și împachetează totul într-un ZIP, numit în ordinea din opis.
 */
class GeneratorPachet
{
    public function __construct(
        private ValoriSablon $valori,
        private Verificari $verificari,
        private ExtractorText $text,
    ) {}

    /** Primește mesaje despre ce face acum (pentru bara de progres din pagină). */
    public ?\Closure $progres = null;

    private function raporteaza(string $mesaj): void
    {
        if ($this->progres) {
            ($this->progres)($mesaj);
        }
    }

    /** @return array{zip: string, verificari: array} */
    public function genereaza(Tender $t, ?string $aprobatDe = null): array
    {
        $set = $t->templateSet ?? throw new RuntimeException('Licitația nu are un set de șabloane ales.');
        $firma = CompanyProfile::current();
        $disk = Storage::disk(config('ofertare.storage_disk'));
        Settings::setOutputEscapingEnabled(true);

        $lucru = storage_path('app/tmp/pachet-'.$t->id.'-'.Str::random(6));
        File::ensureDirectoryExists($lucru.'/docx');
        File::ensureDirectoryExists($lucru.'/pdf');

        $this->raporteaza('Verific datele licitației…');
        $verificari = $this->verificari->peDate($t);

        // 1. Documentele, cu ghidul la final (are nevoie de rezultatul tuturor verificărilor).
        $fisiere = $set->files->filter(fn ($f) => $f->seAplica($t))
            ->sortBy(fn ($f) => str_starts_with(basename($f->path), '00_') ? 999 : $f->ordine);
        $texte = [];
        $iesiri = [];
        $nr = 0;
        foreach ($fisiere as $f) {
            $this->raporteaza('Completez documentul '.(++$nr).' din '.$fisiere->count().': '.$f->document.'…');
            $esteGhid = str_starts_with(basename($f->path), '00_');
            if ($esteGhid) {
                $this->raporteaza('Verific documentele completate (câmpuri lipsă, prețuri, date)…');
                $verificari = array_merge($verificari, $this->verificari->peDocumente($t, $texte, $this->textDocumentatie($t)));
            }
            $v = $this->valori->construieste($t, $firma, $esteGhid ? $verificari : [], $aprobatDe);
            $nume = $this->numeFisier($f->ordine, $f->document);
            $dest = "$lucru/docx/$nume.docx";
            $this->completeaza($disk->path($f->path), $dest, $v);
            $texte[$nume] = $this->textDocx($dest);
            $iesiri[] = $nume;
        }

        // 2. PDF-uri (LibreOffice), aceeași ordine. Fără LibreOffice, pachetul conține doar DOCX.
        $cuPdf = Binare::exista('soffice');
        if ($cuPdf) {
            $this->raporteaza('Transform cele '.count($iesiri).' documente în PDF (LibreOffice) – durează de obicei 20–60 de secunde…');
            $this->text->toateInPdf(array_map(fn ($n) => "$lucru/docx/$n.docx", $iesiri), "$lucru/pdf");
        } else {
            $verificari[] = ['cod' => 'pdf', 'nivel' => 'avertisment', 'titlu' => 'PDF-urile nu au fost generate',
                'detaliu' => 'LibreOffice nu e instalat pe acest calculator; pachetul conține doar DOCX (instalează LibreOffice și setează OFERTARE_SOFFICE în .env).'];
        }

        // 3. ZIP: DOCX editabile + PDF-uri gata de semnat + fișa de verificări.
        // Doar pachetul validat de aprobator poartă numele final; restul sunt marcate CIORNA.
        $prefix = ($aprobatDe && ! Verificari::areBlocante($verificari)) ? 'Oferta_VALIDATA_' : 'CIORNA_Oferta_';
        $zipRel = 'pachete/'.$t->id.'/'.$prefix.Str::slug($t->field('obiect_scurt', $t->titlu), '_').'_'.now('Europe/Bucharest')->format('Ymd_His').'.zip';
        $zipAbs = $disk->path($zipRel);
        File::ensureDirectoryExists(dirname($zipAbs));
        $this->raporteaza('Creez arhiva ZIP…');
        $zip = new ZipArchive;
        if ($zip->open($zipAbs, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Nu pot crea arhiva ZIP.');
        }
        foreach ($iesiri as $nume) {
            $zip->addFile("$lucru/docx/$nume.docx", "DOCX_editabile/$nume.docx");
            if ($cuPdf) {
                $zip->addFile("$lucru/pdf/$nume.pdf", "PDF_de_semnat/$nume.pdf");
            }
        }
        $zip->addFromString('verificari.txt', $this->raportText($t, $verificari));
        $zip->close();
        File::deleteDirectory($lucru);

        return ['zip' => $zipRel, 'verificari' => $verificari];
    }

    private function completeaza(string $sursa, string $dest, array $v): void
    {
        $tp = new TemplateProcessor($sursa);
        $campuri = $tp->getVariables();

        foreach ($v['blocuri'] as $bloc => $elemente) {
            if (in_array($bloc, $campuri, true)) {
                if ($elemente) {
                    // cloneBlock nu escapează valorile (spre deosebire de setValue): „<”, „&” ar strica XML-ul.
                    $esc = array_map(fn ($e) => array_map(fn ($x) => htmlspecialchars((string) $x, ENT_XML1 | ENT_QUOTES, 'UTF-8'), $e), $elemente);
                    $tp->cloneBlock($bloc, 0, true, false, $esc);
                } else {
                    // Secțiune fără conținut: rămâne vizibil de completat (și e prinsă de verificări).
                    $tp->cloneBlock($bloc, 1, true, false, [[$this->campBloc($bloc) => '[de completat: '.str_replace('bloc_', '', $bloc).']']]);
                }
            }
        }
        foreach ($v['randuri'] as $cheie => $randuri) {
            if (in_array($cheie, $campuri, true)) {
                if ($randuri) {
                    $tp->cloneRowAndSetValues($cheie, $randuri);
                } else {
                    $tp->cloneRowAndSetValues($cheie, [[$cheie => "[de completat: $cheie]"]]);
                }
            }
        }
        // Câmpurile simple; cele fără valoare rămân vizibile ca „[de completat]” și sunt prinse de verificări.
        foreach ($tp->getVariables() as $camp) {
            $val = $v['simple'][$camp] ?? null;
            $tp->setValue($camp, ($val === null || $val === '') ? "[de completat: $camp]" : $val);
        }
        $tp->saveAs($dest);
    }

    private function campBloc(string $bloc): string
    {
        return ['bloc_vulnerabilitati' => 'vulnerabilitate', 'bloc_obiective' => 'obiectiv', 'bloc_consemne' => 'consemn', 'bloc_verificari' => 'verificare'][$bloc] ?? $bloc;
    }

    /** Textul unui DOCX (corp, antet, subsol), pentru verificări. */
    public function textDocx(string $path): string
    {
        $zip = new ZipArchive;
        $zip->open($path);
        $txt = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $n = $zip->getNameIndex($i);
            if (preg_match('#^word/(document|header\d*|footer\d*)\.xml$#', $n)) {
                $xml = $zip->getFromIndex($i);
                $xml = preg_replace('#</w:p>#', "\n", $xml);
                $xml = preg_replace('#<w:tab/>#', "\t", $xml);
                $txt .= html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8')."\n";
            }
        }
        $zip->close();

        return $txt;
    }

    private function textDocumentatie(Tender $t): string
    {
        return $t->files->map(fn ($f) => $f->text ?? '')->implode("\n");
    }

    private function numeFisier(int $ordine, string $document): string
    {
        $slug = Str::of($document)->ascii()->replaceMatches('/[^A-Za-z0-9]+/', '_')->trim('_')->limit(60, '');

        return sprintf('%02d_%s', $ordine, $slug);
    }

    private function raportText(Tender $t, array $verificari): string
    {
        $l = ["Verificări automate – {$t->titlu}", 'Generat: '.now('Europe/Bucharest')->format('d.m.Y H:i'), ''];
        foreach ($verificari as $v) {
            $l[] = '['.ValoriSablon::eticheta($v['nivel']).'] '.$v['titlu'].($v['detaliu'] ? ' – '.$v['detaliu'] : '');
        }
        $l[] = '';
        $l[] = Verificari::areBlocante($verificari)
            ? 'REZULTAT: există erori blocante. Pachetul NU poate fi validat până la corectare.'
            : 'REZULTAT: fără erori blocante. Pachetul poate merge la aprobare.';

        return implode("\n", $l)."\n";
    }
}
