<?php

namespace App\Http\Controllers\Ofertare;

use App\Http\Controllers\Controller;
use App\Models\CompanyDocument;
use App\Models\CompanyProfile;
use App\Models\ExperienceContract;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfilFirmaController extends Controller
{
    public function edit(): Response
    {
        $p = CompanyProfile::current();

        return Inertia::render('profil/Edit', [
            'profil' => array_merge($p->only([
                'denumire', 'cui', 'orc', 'sediu', 'reprezentant', 'functie', 'banca', 'email', 'telefon',
                'caen', 'licenta_igpr', 'licenta_ancom', 'prezentare', 'acoperire', 'persoane_decizie',
            ]), ['iban_setat' => (bool) $p->iban, 'iban_final' => $p->iban ? '…'.substr(str_replace(' ', '', $p->iban), -4) : null]),
            'documente' => CompanyDocument::query()->orderBy('tip')->get()->map(fn ($d) => [
                'id' => $d->id, 'tip' => $d->tip, 'tip_eticheta' => CompanyDocument::TIPURI[$d->tip] ?? $d->tip,
                'denumire' => $d->denumire, 'are_fisier' => (bool) $d->path,
                'emis_la' => $d->emis_la?->format('d.m.Y'), 'expira_la' => $d->expira_la?->format('d.m.Y'),
                'expirat' => $d->expira_la?->isPast() ?? false,
                'expira_curand' => $d->expira_la ? ($d->expira_la->isFuture() && now()->diffInDays($d->expira_la) < (int) config('ofertare.praguri.expira_curand_zile', 60)) : false,
            ]),
            'tipuri' => CompanyDocument::TIPURI,
            'experienta' => ExperienceContract::query()->orderByDesc('id')->get(),
        ]);
    }

    public function update(Request $r): RedirectResponse
    {
        $data = $r->validate([
            'denumire' => ['required', 'string', 'max:255'],
            'cui' => ['required', 'string', 'max:30'],
            'orc' => ['nullable', 'string', 'max:50'],
            'sediu' => ['nullable', 'string', 'max:500'],
            'reprezentant' => ['nullable', 'string', 'max:255'],
            'functie' => ['nullable', 'string', 'max:100'],
            'iban' => ['nullable', 'string', 'regex:/^RO\d{2}[A-Z]{4}[A-Z0-9]{16}$/'],
            'banca' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email'],
            'telefon' => ['nullable', 'string', 'max:50'],
            'caen' => ['nullable', 'string', 'max:255'],
            'licenta_igpr' => ['nullable', 'string', 'max:255'],
            'licenta_ancom' => ['nullable', 'string', 'max:255'],
            'prezentare' => ['nullable', 'string', 'max:5000'],
            'acoperire' => ['nullable', 'string', 'max:5000'],
            'persoane_decizie' => ['nullable', 'string', 'max:2000'],
        ], ['iban.regex' => 'IBAN-ul trebuie să fie de forma RO49AAAA1B31007593840000, fără spații.']);

        if (empty($data['iban'])) {
            unset($data['iban']); // gol = păstrează IBAN-ul existent (nu se afișează în formular)
        }
        CompanyProfile::current()->update($data);

        return back()->with('success', 'Profilul a fost salvat.');
    }

    public function adaugaDocument(Request $r): RedirectResponse
    {
        $data = $r->validate([
            'tip' => ['required', 'in:'.implode(',', array_keys(CompanyDocument::TIPURI))],
            'denumire' => ['required', 'string', 'max:255'],
            'emis_la' => ['nullable', 'date'],
            'expira_la' => ['nullable', 'date'],
            'fisier' => ['nullable', 'file', 'max:20480', 'mimes:pdf,jpg,jpeg,png,doc,docx'],
        ]);
        if ($r->hasFile('fisier')) {
            $data['path'] = $r->file('fisier')->store('firma/documente', config('ofertare.storage_disk'));
        }
        unset($data['fisier']);
        CompanyDocument::create($data);

        return back()->with('success', 'Documentul a fost adăugat.');
    }

    public function descarcaDocument(CompanyDocument $document): StreamedResponse
    {
        abort_unless($document->path, 404);

        return Storage::disk(config('ofertare.storage_disk'))->download($document->path);
    }

    public function stergeDocument(CompanyDocument $document): RedirectResponse
    {
        if ($document->path) {
            Storage::disk(config('ofertare.storage_disk'))->delete($document->path);
        }
        $document->delete();

        return back();
    }

    public function adaugaExperienta(Request $r): RedirectResponse
    {
        ExperienceContract::create($r->validate([
            'obiect' => ['required', 'string', 'max:255'],
            'beneficiar' => ['required', 'string', 'max:255'],
            'contract_nr' => ['nullable', 'string', 'max:100'],
            'valoare' => ['nullable', 'numeric', 'min:0'],
            'perioada' => ['nullable', 'string', 'max:100'],
            'calitate' => ['nullable', 'string', 'max:100'],
        ]));

        return back()->with('success', 'Contractul a fost adăugat.');
    }

    public function stergeExperienta(ExperienceContract $contract): RedirectResponse
    {
        $contract->delete();

        return back();
    }
}
