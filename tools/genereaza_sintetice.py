#!/usr/bin/env python3
"""
Generează documentație de licitație FICTIVĂ pentru testarea extragerii (fișă de date, caiet de sarcini,
clarificări), în stiluri și formate diferite, plus `asteptat.json` cu valorile corecte.

    python3 tools/genereaza_sintetice.py tests/sintetice

Autoritățile, numerele și persoanele sunt inventate; fiecare document poartă mențiunea
„DOCUMENT FICTIV – GENERAT PENTRU TESTARE”. Necesită python-docx și LibreOffice (pentru PDF);
pentru varianta scanată: pdftoppm și Pillow.
"""
import json
import os
import shutil
import subprocess
import sys
import tempfile

from docx import Document
from docx.shared import Pt

FICTIV = 'DOCUMENT FICTIV – GENERAT PENTRU TESTARE. Autoritatea, numerele și datele sunt inventate.'


def docx(path, titlu, paragrafe, tabele=None):
    d = Document()
    st = d.styles['Normal']
    st.font.name = 'Arial'
    st.font.size = Pt(10.5)
    d.add_paragraph(FICTIV).runs[0].italic = True
    d.add_heading(titlu, level=1)
    for p in paragrafe:
        if isinstance(p, tuple) and p[0] == 'h':
            d.add_heading(p[1], level=2)
        elif isinstance(p, tuple) and p[0] == 'tabel':
            rows = p[1]
            t = d.add_table(rows=len(rows), cols=len(rows[0]))
            t.style = 'Table Grid'
            for i, r in enumerate(rows):
                for j, c in enumerate(r):
                    t.cell(i, j).text = c
        else:
            d.add_paragraph(p)
    d.save(path)


def pdf(docx_path, out_dir):
    subprocess.run(['soffice', '--headless', '--convert-to', 'pdf', '--outdir', out_dir, docx_path],
                   check=True, capture_output=True)
    return os.path.join(out_dir, os.path.splitext(os.path.basename(docx_path))[0] + '.pdf')


def scanat(pdf_path, out_path):
    """PDF doar cu imagini (fără strat de text), ca un document scanat."""
    from PIL import Image
    tmp = tempfile.mkdtemp()
    subprocess.run(['pdftoppm', '-r', '110', '-png', pdf_path, os.path.join(tmp, 'p')], check=True)
    pagini = sorted(f for f in os.listdir(tmp) if f.endswith('.png'))
    imgs = [Image.open(os.path.join(tmp, f)).convert('L').convert('RGB') for f in pagini]
    imgs[0].save(out_path, save_all=True, append_images=imgs[1:])
    shutil.rmtree(tmp)


# ---------------------------------------------------------------- scenariile

S = []

# 1. Licitație deschisă clasică, Legea 98, PDF cu text, formulări standard.
S.append(dict(
    dir='01_licitatie_deschisa_L98_pdf',
    descriere='Licitație deschisă, Legea 98, pază umană 3 posturi 24/7, PDF cu text, formulări standard',
    format='pdf',
    asteptat=dict(procedura_nr='RO41234567_2026_PAAPD1601001', anunt_nr='CN1101234/02.12.2026', cpv='79713000-5',
                  valoare_estimata=1141200, ore_total=26280, nr_posturi=3, durata_luni=12,
                  garantie_participare=11412, garantie_valabilitate_zile=120, garantie_buna_executie_pct=10,
                  valabilitate_oferta_zile=120, termen_depunere='21.12.2026 10:00', criteriu='Prețul cel mai scăzut',
                  lege_principala='Legea nr. 98/2016', procedura_tip='Licitație deschisă', autoritate_cif='RO41234567',
                  interventie_minute=10),
    fisiere=[
        ('Fisa_de_date', 'FIȘA DE DATE A ACHIZIȚIEI', [
            ('h', 'Secțiunea I: Autoritatea contractantă'),
            'Denumire: Spitalul Județean de Urgență Valea Verde, cod fiscal: RO41234567, adresa: Str. Teilor nr. 10, Valea Verde.',
            ('h', 'Secțiunea II: Obiectul contractului'),
            'Titlu: Servicii de pază și protecție pentru Spitalul Județean de Urgență Valea Verde.',
            'Cod CPV principal: 79713000-5 – Servicii de pază (Rev.2).',
            'Procedura de atribuire: licitație deschisă, conform Legii nr. 98/2016 privind achizițiile publice, cu modificările și completările ulterioare.',
            'Număr procedură SEAP: RO41234567_2026_PAAPD1601001. Anunț de participare nr. CN1101234/02.12.2026.',
            'Valoarea totală estimată a achiziției este de 1.141.200,00 lei fără TVA.',
            'Durata contractului: 12 luni de la data semnării.',
            ('h', 'Secțiunea III: Garanții'),
            'Garanția de participare: 11.412,00 lei, reprezentând 1% din valoarea estimată. Perioada de valabilitate a garanției de participare: 120 de zile de la termenul-limită de depunere a ofertelor.',
            'Garanția de bună execuție: 10% din valoarea contractului fără TVA.',
            ('h', 'Secțiunea IV: Procedura'),
            'Criteriul de atribuire: prețul cel mai scăzut.',
            'Perioada de valabilitate a ofertei: 120 de zile de la termenul-limită de depunere a ofertelor.',
            'Termenul-limită de depunere a ofertelor: 21.12.2026, ora 10:00.',
        ]),
        ('Caiet_de_sarcini', 'CAIET DE SARCINI', [
            ('h', 'Cap. I – Obiectul serviciului'),
            'Serviciul constă în paza imobilelor și bunurilor spitalului cu agenți de securitate atestați, în 3 posturi de pază fixe, permanente, 24 ore din 24, 7 zile din 7.',
            'Total ore de pază pe durata contractului: 26.280 ore (3 posturi × 8.760 ore).',
            ('h', 'Cap. II – Cerințe minime'),
            'Prestatorul va asigura intervenția echipajului mobil în maximum 10 minute de la alertare.',
            'Agenții vor fi verificați privind sobrietatea la intrarea în serviciu.',
        ]),
    ]))

# 2. Cerere de ofertă / procedură simplificată, alte formulări, RON, valoare cu zecimale.
S.append(dict(
    dir='02_procedura_simplificata_formulari_diferite',
    descriere='Procedură simplificată, RON, „Valoare estimată:” pe rând separat, termen cu ora după virgulă',
    format='pdf',
    asteptat=dict(procedura_nr='RO22446688_2026_PAAPD1602117', anunt_nr='SCN1105555/08.12.2026', cpv='79713000-5',
                  valoare_estimata=697636, ore_total=17520, nr_posturi=2, durata_luni=12,
                  garantie_participare=6976.36, valabilitate_oferta_zile=90, termen_depunere='14.12.2026 15:00',
                  criteriu='Prețul cel mai scăzut', lege_principala='Legea nr. 98/2016', procedura_tip='Procedură simplificată',
                  autoritate_cif='22446688'),
    fisiere=[
        ('Anunt_de_participare', 'ANUNȚ DE PARTICIPARE SIMPLIFICAT', [
            'Autoritatea contractantă: Direcția de Asistență Socială Râul Lin, CIF 22446688.',
            'Anunț de participare simplificat SCN1105555 din 08.12.2026, procedura RO22446688_2026_PAAPD1602117.',
            'Tipul procedurii: procedură simplificată (art. 7 alin. (2) din Legea nr. 98/2016).',
            'Obiectul achiziției: Servicii de pază umană la sediile Direcției de Asistență Socială Râul Lin',
            'Cod CPV: 79713000-5',
            'Valoare estimată:',
            '697.636,00 RON (fără TVA)',
            'Durata: 12 (douăsprezece) luni.',
            'Criteriu de atribuire: Prețul cel mai scăzut',
            'Data limită pentru depunerea ofertelor: 14.12.2026, ora 15:00',
            'Ofertele trebuie să rămână valabile 90 de zile.',
            'Garanție de participare în cuantum de 6.976,36 RON.',
        ]),
        ('Caiet_de_sarcini', 'CAIET DE SARCINI – PAZĂ UMANĂ', [
            'Se solicită 2 posturi de pază, fiecare 24/24 h, 365 de zile, în total 17.520 de ore pe an.',
            'Prestatorul are obligația de a deține licență de funcționare emisă de I.G.P.R.',
        ]),
    ]))

# 3. Monitorizare și intervenție, abonament lunar, fără ore.
S.append(dict(
    dir='03_monitorizare_interventie_abonament',
    descriere='Monitorizare și intervenție (abonament), fără ore/posturi, intervenție 15 minute, DOCX',
    format='docx',
    asteptat=dict(procedura_nr='RO33557799_2026_PAAPD1603009', cpv='79711000-1', valoare_estimata=72000, durata_luni=24,
                  valabilitate_oferta_zile=60, termen_depunere='14.12.2026 12:00', interventie_minute=15,
                  lege_principala='Legea nr. 98/2016', autoritate_cif='RO33557799', criteriu='Prețul cel mai scăzut'),
    fisiere=[
        ('Fisa_de_date', 'FIȘA DE DATE', [
            'Autoritate contractantă: Școala Gimnazială nr. 4 Dealu Mare (CUI RO33557799).',
            'Obiectul contractului: Servicii de monitorizare a sistemelor de alarmă și intervenție rapidă la 6 obiective.',
            'CPV 79711000-1 Servicii de monitorizare a sistemelor de alarmă.',
            'Număr procedură: RO33557799_2026_PAAPD1603009. Legislație aplicabilă: Legea nr. 98/2016.',
            'Valoarea estimată a contractului este 72.000 lei, exclusiv TVA, pentru întreaga durată de 24 de luni (abonament lunar).',
            'Criteriul de atribuire: prețul cel mai scăzut.',
            'Valabilitatea ofertei: 60 de zile.',
            'Termen limită de primire a ofertelor: 14.12.2026 ora 12:00.',
            'Intervenția echipajului se va realiza în cel mult 15 minute de la semnalizarea alarmei.',
        ]),
    ]))

# 4. Acord-cadru 24 luni, Legea 99 (sectorial), valoare minimă/maximă, garanție procentuală.
S.append(dict(
    dir='04_acord_cadru_24_luni_L99',
    descriere='Acord-cadru 24 luni, Legea 99, valoare minimă/maximă (estimată = maximă), spații ca separator de mii',
    format='pdf',
    asteptat=dict(procedura_nr='RO15151515_2026_PAAPD1604042', anunt_nr='CN1102020/04.12.2026', cpv='79713000-5',
                  valoare_estimata=1066493, ore_total=35040, nr_posturi=2, durata_luni=24,
                  garantie_participare=10664.93, garantie_buna_executie_pct=5, valabilitate_oferta_zile=150,
                  termen_depunere='14.12.2026 11:00', lege_principala='Legea nr. 99/2016', autoritate_cif='RO15151515',
                  criteriu='Prețul cel mai scăzut'),
    fisiere=[
        ('Fisa_de_date', 'FIȘA DE DATE A ACHIZIȚIEI SECTORIALE', [
            'Entitatea contractantă: Compania de Apă Râul Lin S.A., CIF RO15151515.',
            'Obiectul: Acord-cadru pe 24 de luni pentru servicii de pază la stațiile de pompare.',
            'Procedura: licitație deschisă conform Legii nr. 99/2016 privind achizițiile sectoriale. Procedura SEAP RO15151515_2026_PAAPD1604042, anunț CN1102020/04.12.2026.',
            'CPV: 79713000-5.',
            'Valoarea estimată minimă a acordului-cadru: 533 246 lei; valoarea estimată maximă a acordului-cadru: 1 066 493 lei, fără TVA.',
            'Garanția de participare: 1% din valoarea estimată maximă, adică 10 664,93 lei.',
            'Garanția de bună execuție: 5% din valoarea fiecărui contract subsecvent, fără TVA.',
            'Durata acordului-cadru: 24 luni.',
            'Oferta va fi valabilă cel puțin 150 de zile.',
            'Data-limită de depunere a ofertelor: 14.12.2026, ora 11:00.',
            'Criteriul de atribuire: prețul cel mai scăzut.',
        ]),
        ('Caiet_de_sarcini', 'CAIET DE SARCINI', [
            'Se vor asigura 2 posturi de pază permanente (24/24), pe toată durata acordului-cadru: 35.040 de ore în total.',
        ]),
    ]))

# 5. Clarificări care schimbă valoarea estimată și termenul.
S.append(dict(
    dir='05_clarificari_modifica_valori',
    descriere='Clarificare care modifică valoarea estimată și prelungește termenul (valorile corecte sunt cele noi)',
    format='pdf',
    asteptat=dict(procedura_nr='RO27272727_2026_PAAPD1605555', cpv='79713000-5', valoare_estimata=331272, ore_total=8760,
                  nr_posturi=1, durata_luni=12, termen_depunere='19.12.2026 10:00', valabilitate_oferta_zile=90,
                  autoritate_cif='RO27272727', lege_principala='Legea nr. 98/2016'),
    fisiere=[
        ('Fisa_de_date', 'FIȘA DE DATE', [
            'Autoritatea contractantă: Primăria Orașului Lunca Mică, CIF RO27272727.',
            'Procedura RO27272727_2026_PAAPD1605555, Legea nr. 98/2016. CPV 79713000-5.',
            'Valoarea estimată a contractului: 314.484 lei fără TVA (calculată la salariul minim anterior).',
            'Un post de pază 24/24, 8.760 ore pe an, durata 12 luni.',
            'Termenul-limită de depunere a ofertelor: 15.12.2026, ora 10:00.',
            'Valabilitatea ofertei: 90 de zile.',
        ]),
        ('Raspuns_la_clarificari_nr_1', 'RĂSPUNS LA SOLICITAREA DE CLARIFICĂRI NR. 1', [
            'Întrebare: Valoarea estimată acoperă salariul minim în vigoare de la 1 iulie 2026?',
            'Răspuns: Autoritatea contractantă a recalculat valoarea estimată. Noua valoare estimată a contractului este de 331.272 lei fără TVA.',
            'De asemenea, termenul-limită de depunere a ofertelor se prelungește până la data de 19.12.2026, ora 10:00.',
        ]),
    ]))

# 6. Valori într-un tabel (fișă de date tabelară, DOCX).
S.append(dict(
    dir='06_fisa_de_date_tabel_docx',
    descriere='Fișă de date în tabel (etichetă într-o celulă, valoare în cea de alături), DOCX',
    format='docx',
    asteptat=dict(procedura_nr='RO18181818_2026_PAAPD1606060', cpv='79713000-5', valoare_estimata=314484,
                  durata_luni=12, garantie_participare=3144.84, valabilitate_oferta_zile=120,
                  termen_depunere='15.12.2026 14:00', autoritate_cif='RO18181818', nr_posturi=1),
    fisiere=[
        ('Fisa_de_date', 'FIȘA DE DATE', [
            ('tabel', [
                ['Rubrica', 'Informație'],
                ['Autoritate contractantă', 'Liceul Tehnologic Câmpia Verde'],
                ['Cod fiscal', 'RO18181818'],
                ['Număr procedură', 'RO18181818_2026_PAAPD1606060'],
                ['Cod CPV', '79713000-5'],
                ['Valoare estimată (lei, fără TVA)', '314.484,00'],
                ['Durata contractului', '12 luni'],
                ['Număr posturi', '1 post permanent'],
                ['Garanție de participare', '3.144,84 lei'],
                ['Valabilitatea ofertei', '120 zile'],
                ['Termen depunere oferte', '15.12.2026, ora 14:00'],
            ]),
        ]),
    ]))

# 7. Document scanat (fără text): fără AI nu se poate citi.
S.append(dict(
    dir='07_document_scanat',
    descriere='Fișa de date este un PDF scanat (doar imagini): fără AI trebuie semnalat, nu ghicit',
    format='scanat',
    asteptat=dict(procedura_nr='RO36363636_2026_PAAPD1607007', valoare_estimata=262800, termen_depunere='14.12.2026 10:00'),
    fisiere=[
        ('Fisa_de_date_scanata', 'FIȘA DE DATE', [
            'Autoritatea contractantă: Muzeul Județean Dealul Florilor, CIF RO36363636.',
            'Procedura RO36363636_2026_PAAPD1607007.',
            'Valoarea estimată: 262.800 lei fără TVA.',
            'Termenul-limită de depunere a ofertelor: 14.12.2026, ora 10:00.',
        ]),
    ]))

# 8. Formate neobișnuite: dată în litere, valoare fără separator, „RON” înainte de sumă.
S.append(dict(
    dir='08_formate_neobisnuite',
    descriere='Dată scrisă în litere, sumă fără separatori, „RON” înaintea sumei, ora cu punct',
    format='pdf',
    asteptat=dict(procedura_nr='RO45454545_2026_PAAPD1608808', cpv='79713000-5', valoare_estimata=946944,
                  durata_luni=12, termen_depunere='12.01.2027 10:00', garantie_participare=9469,
                  valabilitate_oferta_zile=90, autoritate_cif='45454545', interventie_minute=5),
    fisiere=[
        ('Documentatie', 'DOCUMENTAȚIA DE ATRIBUIRE', [
            'Autoritate contractantă: Consiliul Local Valea Lungă, cod de identificare fiscală 45454545.',
            'Procedură: RO45454545_2026_PAAPD1608808; CPV 79713000-5 (servicii de pază).',
            'Valoarea estimată fără TVA: RON 946944.',
            'Contractul se derulează pe o perioadă de 12 luni.',
            'Garanția de participare este în valoare de 9469 RON.',
            'Ofertele se depun până la data de 12 ianuarie 2027, ora 10.00.',
            'Perioada minimă de valabilitate a ofertei este de 90 zile calendaristice.',
            'Echipajul de intervenție va ajunge la obiectiv în termen de maximum 5 (cinci) minute.',
        ]),
    ]))

# 9. Structura anunțului de participare din SEAP: secțiuni numerotate, fără diacritice, valabilitate în luni.
S.append(dict(
    dir='09_anunt_seap_fara_diacritice',
    descriere='Anunț de participare în structura SEAP (II.1.5, IV.2.2…), fără diacritice, valabilitatea ofertei în luni',
    format='pdf',
    asteptat=dict(procedura_nr='RO50505050_2026_PAAPD1609999', anunt_nr='CN1106060/09.12.2026', cpv='79713000-5',
                  valoare_estimata=270000, durata_luni=12, valabilitate_oferta_zile=120,
                  termen_depunere='16.12.2026 16:00', lege_principala='Legea nr. 98/2016', autoritate_cif='50505050',
                  criteriu='Pretul cel mai scazut', garantie_participare=2700),
    fisiere=[
        ('Anunt_de_participare_CN1106060', 'ANUNT DE PARTICIPARE CN1106060/09.12.2026', [
            'SECTIUNEA I: AUTORITATEA CONTRACTANTA',
            'I.1) Denumire si adrese: Spitalul Orasenesc Codrii Noi, Cod de identificare fiscala: 50505050, Localitate: Codrii Noi',
            'SECTIUNEA II: OBIECT',
            'II.1.1) Titlu: Servicii de paza si protectie la Spitalul Orasenesc Codrii Noi. Numar de referinta: RO50505050_2026_PAAPD1609999',
            'II.1.2) Cod CPV principal: 79713000-5 - Servicii de paza (Rev.2)',
            'II.1.3) Tipul contractului: Servicii',
            'II.1.5) Valoarea totala estimata',
            'Valoarea fara TVA: 270.000,00 RON',
            'II.2.5) Criterii de atribuire: Pretul cel mai scazut',
            'II.2.7) Durata contractului, a acordului-cadru sau a sistemului dinamic de achizitii',
            'Durata in luni: 12',
            'SECTIUNEA III: INFORMATII JURIDICE, ECONOMICE, FINANCIARE SI TEHNICE',
            'III.1.6.a) Garantia de participare: 2.700,00 RON',
            'SECTIUNEA IV: PROCEDURA',
            'IV.1.1) Tipul procedurii: Procedura simplificata, conform Legii 98/2016',
            'IV.2.2) Termen limita de primire a ofertelor sau a cererilor de participare: 16.12.2026 16:00',
            'IV.2.6) Perioada minima pe parcursul careia ofertantul trebuie sa isi mentina oferta: Durata in luni: 4 (de la termenul limita de primire a ofertelor)',
        ]),
    ]))


def main(out_root):
    os.makedirs(out_root, exist_ok=True)
    for s in S:
        d = os.path.join(out_root, s['dir'])
        shutil.rmtree(d, ignore_errors=True)
        os.makedirs(d)
        tmp = tempfile.mkdtemp()
        for nume, titlu, paragrafe in s['fisiere']:
            dx = os.path.join(tmp, nume + '.docx')
            docx(dx, titlu, paragrafe)
            if s['format'] == 'docx':
                shutil.copy(dx, os.path.join(d, nume + '.docx'))
            else:
                p = pdf(dx, tmp)
                if s['format'] == 'scanat':
                    scanat(p, os.path.join(d, nume + '.pdf'))
                else:
                    shutil.copy(p, os.path.join(d, nume + '.pdf'))
        shutil.rmtree(tmp)
        with open(os.path.join(d, 'asteptat.json'), 'w', encoding='utf-8') as f:
            json.dump({'descriere': s['descriere'], 'campuri': s['asteptat']}, f, ensure_ascii=False, indent=1)
        print('generat', s['dir'], sorted(os.listdir(d)))


if __name__ == '__main__':
    main(sys.argv[1] if len(sys.argv) > 1 else 'tests/sintetice')
