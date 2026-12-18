"""Construiește șabloanele DOCX pentru setul „Pază umană – licitație" din modelul Star Systems Security.

Câmpurile sunt în sintaxa PhpWord TemplateProcessor: ${camp}; blocurile repetabile sunt
${bloc} ... ${/bloc} pe paragrafe separate; rândurile repetabile de tabel au un câmp ${rand_*}
în prima celulă (cloneRow).

Rulare: python3 build_templates.py <director_iesire>
"""
import sys
from pathlib import Path

from docx import Document
from docx.enum.section import WD_ORIENT  # noqa: F401
from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Pt, RGBColor

NAVY = RGBColor(0x00, 0x19, 0x35)
GREY = RGBColor(0x55, 0x5B, 0x66)
FONT = "Arial"


# ---------------------------------------------------------------- utilitare
def new_doc(footer_text: str) -> Document:
    d = Document()
    sec = d.sections[0]
    sec.page_height, sec.page_width = Cm(29.7), Cm(21.0)
    sec.left_margin = sec.right_margin = Cm(2.2)
    sec.top_margin, sec.bottom_margin = Cm(2.0), Cm(2.0)

    st = d.styles["Normal"]
    st.font.name = FONT
    st.font.size = Pt(11)
    st.element.rPr.rFonts.set(qn("w:eastAsia"), FONT)
    pf = st.paragraph_format
    pf.space_after = Pt(6)
    pf.line_spacing = 1.15

    for name, size in (("Heading 1", 14), ("Heading 2", 12), ("Heading 3", 11)):
        h = d.styles[name]
        h.font.name = FONT
        h.font.size = Pt(size)
        h.font.bold = True
        h.font.color.rgb = NAVY
        h.element.rPr.rFonts.set(qn("w:eastAsia"), FONT)
        h.paragraph_format.space_before = Pt(12 if name != "Heading 3" else 8)
        h.paragraph_format.space_after = Pt(4)
        h.paragraph_format.keep_with_next = True

    # antet cu datele ofertantului
    hp = sec.header.paragraphs[0]
    hp.alignment = WD_ALIGN_PARAGRAPH.CENTER
    r = hp.add_run("OFERTANT: ${firma_denumire} • C.U.I. ${firma_cui} • Nr. O.R.C. ${firma_orc}")
    r.font.size, r.font.color.rgb, r.font.name = Pt(8), GREY, FONT

    # subsol: text + Pag. X / Y
    fp = sec.footer.paragraphs[0]
    fp.alignment = WD_ALIGN_PARAGRAPH.CENTER
    r = fp.add_run(footer_text + " | Pag. ")
    r.font.size, r.font.color.rgb, r.font.name = Pt(8), GREY, FONT
    _field(fp, "PAGE")
    r = fp.add_run(" / ")
    r.font.size, r.font.color.rgb = Pt(8), GREY
    _field(fp, "NUMPAGES")
    return d


def _field(paragraph, code):
    run = paragraph.add_run()
    run.font.size, run.font.color.rgb = Pt(8), GREY
    for tag, text in (("begin", None), (None, code), ("end", None)):
        if tag:
            el = OxmlElement("w:fldChar")
            el.set(qn("w:fldCharType"), tag)
        else:
            el = OxmlElement("w:instrText")
            el.set(qn("xml:space"), "preserve")
            el.text = text
        run._r.append(el)


def p(d, text="", bold=False, italic=False, size=None, align=None, after=None, color=None):
    par = d.add_paragraph()
    if text:
        add_runs(par, text, bold=bold, italic=italic, size=size, color=color)
    if align == "center":
        par.alignment = WD_ALIGN_PARAGRAPH.CENTER
    elif align == "justify":
        par.alignment = WD_ALIGN_PARAGRAPH.JUSTIFY
    elif align == "right":
        par.alignment = WD_ALIGN_PARAGRAPH.RIGHT
    if after is not None:
        par.paragraph_format.space_after = Pt(after)
    return par


def add_runs(par, text, bold=False, italic=False, size=None, color=None):
    """**text** = îngroșat. Câmpurile ${...} rămân întregi într-un singur run."""
    parts = text.split("**")
    for i, part in enumerate(parts):
        if not part:
            continue
        r = par.add_run(part)
        r.bold = bold or (i % 2 == 1)
        r.italic = italic
        if size:
            r.font.size = Pt(size)
        if color:
            r.font.color.rgb = color
    return par


def bullet(d, text):
    par = d.add_paragraph(style="List Bullet")
    add_runs(par, text)
    par.paragraph_format.space_after = Pt(3)
    return par


def numbered(d, text):
    par = d.add_paragraph(style="List Number")
    add_runs(par, text)
    par.paragraph_format.space_after = Pt(3)
    return par


def block(d, name, item_text, style="List Bullet"):
    """Bloc repetabil: ${name} / un paragraf cu item / ${/name}."""
    p(d, "${" + name + "}", after=0)
    par = d.add_paragraph(style=style) if style else d.add_paragraph()
    add_runs(par, item_text)
    par.paragraph_format.space_after = Pt(3)
    p(d, "${/" + name + "}", after=0)


def h(d, text, level=1):
    return d.add_heading(text, level=level)


def shade(cell, hex_fill):
    tcPr = cell._tc.get_or_add_tcPr()
    shd = OxmlElement("w:shd")
    shd.set(qn("w:val"), "clear")
    shd.set(qn("w:color"), "auto")
    shd.set(qn("w:fill"), hex_fill)
    tcPr.append(shd)


def table(d, header, rows, widths=None, font=9.5):
    t = d.add_table(rows=1 + len(rows), cols=len(header))
    t.style = "Table Grid"
    t.alignment = WD_TABLE_ALIGNMENT.CENTER
    for i, txt in enumerate(header):
        c = t.rows[0].cells[i]
        c.text = ""
        add_runs(c.paragraphs[0], txt, bold=True, size=font, color=RGBColor(0xFF, 0xFF, 0xFF))
        shade(c, "001935")
    for ri, row in enumerate(rows, start=1):
        for ci, txt in enumerate(row):
            c = t.rows[ri].cells[ci]
            c.text = ""
            add_runs(c.paragraphs[0], txt, size=font)
            c.paragraphs[0].paragraph_format.space_after = Pt(2)
    if widths:
        for row in t.rows:
            for i, w in enumerate(widths):
                row.cells[i].width = Cm(w)
    # repetă antetul pe fiecare pagină
    trPr = t.rows[0]._tr.get_or_add_trPr()
    th = OxmlElement("w:tblHeader")
    th.set(qn("w:val"), "true")
    trPr.append(th)
    d.add_paragraph().paragraph_format.space_after = Pt(2)
    return t


def signature(d, with_stamp=True):
    p(d, "")
    p(d, "Data: ${data_oferta}", after=2)
    p(d, "Ofertant: ${firma_denumire}", after=2)
    p(d, "Reprezentant legal: ${firma_reprezentant}, ${firma_functie}", after=2)
    p(d, "Semnătura (electronică extinsă)" + (" și ștampila" if with_stamp else "") + ": _______________________")


def page_break(d):
    d.add_page_break()


def cover(d, title, subtitle_lines, note):
    for _ in range(3):
        p(d, "")
    p(d, "OFERTANT: ${firma_denumire}", bold=True, align="center", after=2)
    p(d, "C.U.I. ${firma_cui} • Nr. O.R.C. ${firma_orc} • Sediu: ${firma_sediu}", size=9, align="center", color=GREY)
    for _ in range(3):
        p(d, "")
    p(d, title, bold=True, size=22, align="center", color=NAVY, after=4)
    for line in subtitle_lines:
        p(d, line, align="center", after=3)
    for _ in range(4):
        p(d, "")
    p(d, note, italic=True, size=9, align="justify", color=GREY)
    page_break(d)


HEAD_LINES = [
    "pentru atribuirea contractului având ca obiect:",
    "**„${obiect}”**",
    "Cod CPV: ${cpv} – ${cpv_denumire}",
    "Autoritate/entitate contractantă: ${autoritate}",
    "Procedură: ${procedura_tip} • Nr. procedură: ${procedura_nr}",
    "Anunț de participare nr. ${anunt_nr} • Caiet de sarcini nr. ${caiet_nr}",
]


# ---------------------------------------------------------------- 01 Propunere tehnică
def propunere_tehnica(out: Path):
    d = new_doc("Propunere Tehnică – ${obiect_scurt}")
    cover(d, "PROPUNERE TEHNICĂ", HEAD_LINES,
          "Notă privind semnătura: prezentul document se semnează cu semnătură electronică extinsă, bazată pe "
          "certificat calificat, de către reprezentantul legal al ofertantului și se depune în S.E.A.P. în secțiunea "
          "„Documente de ofertă tehnică”. Se va depune și în format editabil, cu conținut identic.")

    h(d, "1. Introducere și prezentarea ofertantului")
    p(d, "Prezenta Propunere Tehnică este elaborată de ${firma_denumire} (denumită în continuare „Prestatorul” sau "
         "„Ofertantul”), societate specializată în furnizarea de servicii de pază și protecție, având ca obiect principal "
         "de activitate cod CAEN ${firma_caen}, în concordanță cu obiectul contractului și cu codul CPV ${cpv}.", align="justify")
    p(d, "${firma_prezentare}", align="justify")
    p(d, "Ofertantul deține Licența de funcționare nr. ${firma_licenta_igpr} emisă de I.G.P.R. în temeiul Legii nr. "
         "333/2003 privind paza obiectivelor, bunurilor, valorilor și protecția persoanelor, cu vize valabile la termen, "
         "și dispune de resursele umane, materiale și organizatorice necesare prestării serviciilor de pază la "
         "${obiectiv_denumire}.", align="justify")
    p(d, "Propunerea Tehnică detaliază și demonstrează îndeplinirea tuturor cerințelor din Caietul de sarcini nr. "
         "${caiet_nr} și din Fișa de date a achiziției, urmărind capitolele acestora. Nu s-a procedat la copierea "
         "Caietului de sarcini: pentru fiecare cerință este prezentată abordarea, metodologia și resursele proprii ale "
         "Prestatorului. Corespondența dintre cerințe și capitolele prezentei propuneri este redată în Formularul 2, "
         "anexat la final.", align="justify")

    h(d, "2. Înțelegerea obiectului contractului și a obiectivului păzit")
    h(d, "2.1. Amplasamentul și caracteristicile obiectivului", 2)
    p(d, "${amplasament}", align="justify")
    h(d, "2.2. Identificarea și tratarea punctelor vulnerabile", 2)
    p(d, "Pe baza analizei de risc la securitatea fizică, Ofertantul a identificat următoarele puncte vulnerabile, pe "
         "care dispozitivul de pază propus le tratează prioritar:", align="justify")
    block(d, "bloc_vulnerabilitati", "${vulnerabilitate}")

    h(d, "3. Obiectivele serviciului de pază")
    p(d, "Prin serviciul de pază prestat, Ofertantul asigură îndeplinirea obiectivelor stabilite de autoritatea contractantă:")
    block(d, "bloc_obiective", "${obiectiv}")

    h(d, "4. Organizarea dispozitivului de pază")
    h(d, "4.1. Structura dispozitivului", 2)
    p(d, "Paza obiectivului se asigură prin ${nr_posturi} posturi, prin agenți de pază care se succed în ture, cu "
         "asigurarea continuității neîntrerupte a serviciului:", align="justify")
    table(d, ["Post", "Tip / amplasare", "Program", "Rol principal"],
          [["${rand_post_nume}", "${rand_post_tip}", "${rand_post_program}", "${rand_post_rol}"]],
          widths=[2.4, 4.6, 3.0, 6.6])
    p(d, "**Program și normare:** ${normare_text}", align="justify")
    h(d, "4.2. Consemnele particulare ale posturilor", 2)
    block(d, "bloc_consemne", "${consemn}")
    h(d, "4.3. Prevederi comune posturilor", 2)
    p(d, "La toate posturile, agenții acționează pentru prevenirea, depistarea și limitarea pagubelor produse prin "
         "infracțiuni și contravenții, inclusiv conducerea la organele de poliție a persoanelor prinse în flagrant și "
         "cooperarea cu ${politie_competenta} pentru păstrarea ordinii. Dispozitivul de pază poate fi adaptat, la "
         "solicitarea autorității și cu aprobarea organelor de poliție competente, pentru protejarea unor puncte "
         "vulnerabile, fără influențarea prețului prestației.", align="justify")

    h(d, "5. Resurse umane. Personalul de pază")
    p(d, "Serviciul se prestează cu personal de pază propriu, calificat și avizat, selectat și pregătit în conformitate "
         "cu Legea nr. 333/2003 și cu normele de aplicare. Fiecare agent de pază repartizat la obiectiv:", align="justify")
    for t in ("deține atestat profesional de agent de pază eliberat de I.G.P.R., în termen de valabilitate;",
              "deține aviz psihologic valabil și este apt medical pentru exercitarea profesiei;",
              "prezintă cazier judiciar fără antecedente care să împiedice exercitarea profesiei;",
              "a parcurs instructajul introductiv-general și la locul de muncă (SSM, situații de urgență, protecția mediului) "
              "și instruirea privind regulile specifice obiectivului."):
        bullet(d, t)
    p(d, "**Dimensionarea echipei:** pentru acoperirea neîntreruptă a celor ${nr_posturi} posturi pe durata de "
         "${durata_luni} luni, Ofertantul asigură un număr suficient de agenți organizați în ture, plus rezervă pentru "
         "înlocuiri (concedii de odihnă, concedii medicale, învoiri). Numărul de salariați asigurat prin prezenta "
         "propunere se menține pe toată durata contractului.", align="justify")
    p(d, "**Coordonare:** un șef de obiectiv desemnat de Prestator organizează, conduce și controlează dispozitivul de "
         "pază, verifică dotarea și ținuta, instruiește personalul, coordonează intervenția în situații deosebite și "
         "ține evidența evenimentelor.", align="justify")
    p(d, "**Verificarea la intrarea în serviciu:** la fiecare preluare a serviciului personalul este verificat privind "
         "dotarea, echipamentul și starea de sobrietate, cu consemnare în registrul special; agenții găsiți "
         "necorespunzători sunt înlocuiți de urgență.", align="justify")

    h(d, "6. Dotarea și echipamentul agenților")
    table(d, ["Categorie", "Dotare asigurată"], [
        ["Ținută", "Uniformă recunoscută de M.A.I., cu însemnele distinctive ale societății; ecuson cu număr și "
                   "denumirea societății; legitimație de serviciu."],
        ["Mijloace de autoapărare și intervenție", "Baston de cauciuc (tonfa), spray iritant-lacrimogen, cătușe, fluier; "
                                                   "alte mijloace admise de lege."],
        ["Comunicații", "Stație radio de emisie-recepție și/sau telefon mobil pentru fiecare agent, cu legătură "
                        "permanentă cu dispeceratul și cu șeful de obiectiv."],
        ["Iluminat / vizibilitate", "Lanternă și mijloace de semnalizare."],
    ], widths=[5.0, 11.6])
    p(d, "**Licența de utilizare a frecvențelor radio:** în măsura în care se utilizează stații de emisie-recepție, "
         "Ofertantul deține și prezintă dovada licenței/autorizației de utilizare a frecvențelor radio (ANCOM): "
         "${firma_licenta_ancom}.", align="justify")

    h(d, "7. Dispecerat de monitorizare și intervenție rapidă")
    p(d, "**Timp de intervenție: maximum ${interventie_minute} minute.** Ofertantul dispune de un dispecerat de "
         "monitorizare funcțional permanent și de echipaje mobile de intervenție care acționează pe raza "
         "${interventie_zona}, astfel încât echipajul să ajungă la obiectiv în cel mult ${interventie_minute} minute de "
         "la avizarea de către agentul de pază.", align="justify")
    p(d, "${firma_acoperire}", align="justify")
    p(d, "Documente justificative prezentate: (i) Licența de funcționare emisă de I.G.P.R.; (ii) Regulamentul de "
         "organizare și funcționare a dispeceratului, cu anexele aferente.", align="justify")

    h(d, "8. Licența de funcționare și Planul de pază")
    p(d, "Ofertantul deține Licența de funcționare nr. ${firma_licenta_igpr} emisă de I.G.P.R., în temeiul Legii nr. "
         "333/2003, cu vize valabile în termen. În cazul expirării licenței pe durata contractului, Ofertantul se "
         "angajează să o prelungească în termen util și să informeze autoritatea cu cel puțin 30 de zile înainte.",
      align="justify")
    p(d, "**Planul de pază:** în termen de 15 zile de la semnarea contractului, Ofertantul întocmește, împreună cu "
         "beneficiarul, Planul de pază al obiectivului și obține avizul organelor de poliție competente, conform Legii "
         "nr. 333/2003.", align="justify")

    h(d, "9. Proceduri operaționale")
    h(d, "9.1. Controlul accesului și evidențele", 2)
    p(d, "Accesul se realizează exclusiv pe baza documentelor de acces stabilite de beneficiar. Ofertantul asigură "
         "ținerea la zi a registrelor (acces persoane, acces auto, predare-primire a serviciului și a cheilor, "
         "evenimente), controlul bagajelor și al mijloacelor de transport și verificarea documentelor de însoțire a "
         "bunurilor.", align="justify")
    h(d, "9.2. Managementul evenimentelor și al situațiilor de urgență", 2)
    for t in ("**Infracțiune flagrantă:** oprirea și legitimarea persoanei, reținerea făptuitorului și a bunurilor, "
              "conservarea locului, întocmirea procesului-verbal și predarea la poliție, cu informarea beneficiarului.",
              "**Avarii:** anunțarea de îndată a factorilor responsabili și luarea primelor măsuri de limitare.",
              "**Incendii:** alarmarea, utilizarea mijloacelor de primă intervenție, sesizarea pompierilor și a "
              "conducerii beneficiarului.",
              "**Calamități:** primele măsuri pentru salvarea persoanelor, bunurilor și valorilor și anunțarea "
              "factorilor competenți."):
        bullet(d, t)

    h(d, "10. SSM, situații de urgență, protecția mediului și protecția datelor")
    for t in ("**Securitate și sănătate în muncă** (Legea nr. 319/2006): instruirea personalului, echipament individual "
              "de protecție, interdicția consumului de alcool.",
              "**Situații de urgență** (Legea nr. 307/2006, Legea nr. 481/2004): instructaj periodic, colaborare la "
              "localizarea și stingerea incendiilor.",
              "**Protecția mediului** (OUG nr. 195/2005): respectarea normelor de mediu și răspunderea pentru "
              "evenimentele produse din vina personalului propriu.",
              "**Protecția datelor** (Regulamentul UE 2016/679): prelucrarea datelor din registre exclusiv în scopul "
              "contractului, cu măsuri tehnice și organizatorice adecvate."):
        bullet(d, t)

    h(d, "11. Instruirea personalului și continuitatea serviciului")
    p(d, "Ofertantul asigură instruirea inițială și periodică a personalului (consemn general și particular, acces și "
         "control, situații deosebite, SSM, SU/PSI, mediu). Continuitatea serviciului este asigurată prin sistemul de "
         "ture și prin personal de rezervă; niciun agent nu părăsește postul până la sosirea schimbului.",
      align="justify")

    h(d, "12. Cooperarea cu beneficiarul și controlul calității")
    p(d, "Ofertantul cooperează permanent cu reprezentantul desemnat de beneficiar și cu ${politie_competenta}. "
         "Verificarea calității se realizează conform documentației de atribuire, iar Ofertantul își asumă grila de "
         "penalizare prevăzută de aceasta:", align="justify")
    table(d, ["Diminuare", "Situație"], [["${rand_dim_procent}", "${rand_dim_situatie}"]], widths=[3.0, 13.6])

    h(d, "13. Managementul riscurilor Prestatorului")
    table(d, ["Risc identificat", "Măsuri de prevenire / control"], [
        ["Indisponibilitatea temporară a unui agent", "Personal de rezervă; grafic de ture cu acoperire; înlocuire de "
                                                       "urgență prin șeful de obiectiv."],
        ["Depășirea timpului de intervenție de ${interventie_minute} minute", "Dispecerat și echipaje mobile pe raza "
                                                                              "${interventie_zona}; trasee prestabilite."],
        ["Expirarea licenței / atestatelor / avizelor", "Monitorizarea termenelor; reînnoire din timp; notificarea "
                                                        "autorității cu minimum 30 de zile înainte."],
        ["Sustrageri în zonele vulnerabile", "Patrulare intensificată; pânde; vizibilitate nocturnă."],
        ["Incident SSM / incendiu", "Instruire periodică; mijloace de primă intervenție; colaborare cu ISU."],
    ], widths=[6.0, 10.6])

    h(d, "14. Experiența similară – lista principalelor servicii din ultimii 3 ani")
    table(d, ["Nr.", "Obiect contract / beneficiar", "Nr./dată contract", "Valoare (lei fără TVA)", "Perioadă", "Calitate"],
          [["${rand_exp_nr}", "${rand_exp_obiect}", "${rand_exp_contract}", "${rand_exp_valoare}", "${rand_exp_perioada}",
            "${rand_exp_calitate}"]], widths=[1.0, 5.6, 2.8, 2.6, 2.4, 2.2], font=9)

    h(d, "15. Asumarea documentelor și concluzii")
    p(d, "Ofertantul declară că a analizat și acceptă integral modelul de contract și documentele-anexă ale acestuia, "
         "inclusiv obligația constituirii garanției de bună execuție de ${garantie_buna_executie_pct}% din valoarea "
         "contractului fără TVA. Serviciile ofertate satisfac toate cerințele minime prevăzute în Caietul de sarcini nr. "
         "${caiet_nr}, în Fișa de date și în legislația aplicabilă.", align="justify")
    signature(d)

    page_break(d)
    h(d, "Formular 2 – Formular de Propunere Tehnică")
    p(d, "Obiect: „${obiect}”. Tabelul face corespondența dintre cerințele Caietului de sarcini și capitolele "
         "Propunerii Tehnice unde acestea sunt tratate.", align="justify")
    table(d, ["Nr.", "Cerința solicitată", "Referința din Caietul de sarcini", "Modul de îndeplinire – capitolul din Propunerea Tehnică"],
          [["${rand_f2_nr}", "${rand_f2_cerinta}", "${rand_f2_referinta}", "${rand_f2_capitol}"]],
          widths=[1.0, 5.0, 3.2, 7.4])
    signature(d, with_stamp=False)
    d.save(out / "01_Propunere_Tehnica.docx")


# ---------------------------------------------------------------- 03 Propunere financiară
def propunere_financiara(out: Path):
    d = new_doc("Propunere Financiară – ${obiect_scurt}")
    p(d, "PROPUNERE FINANCIARĂ", bold=True, size=18, align="center", color=NAVY, after=2)
    p(d, "„${obiect}”", bold=True, align="center", after=2)
    p(d, "Cod CPV ${cpv} • Procedură nr. ${procedura_nr} • Criteriu: ${criteriu}", size=9.5, align="center", color=GREY)
    p(d, "")

    h(d, "Formular 3 – Formular de Ofertă (Propunere Financiară)")
    p(d, "Operatorul economic: ${firma_denumire}", after=2)
    p(d, "Data: ${data_oferta}  •  Anunț de participare: ${anunt_nr}", after=2)
    p(d, "Obiectul contractului: ${obiect}", after=2)
    p(d, "Către: ${autoritate}")
    p(d, "După examinarea Documentației de atribuire, subsemnații ne angajăm să semnăm Contractul ce rezultă din această "
         "procedură și să realizăm activitățile specificate în conformitate cu Documentația de atribuire și cu "
         "Propunerea noastră Tehnică și Financiară.", align="justify")
    p(d, "Ofertăm prețul total de **${valoare_totala} lei** (${valoare_totala_litere}), fără TVA, la care se adaugă "
         "TVA de ${valoare_tva} lei, potrivit anexei la prezentul formular.", align="justify")
    p(d, "**Datele de identificare financiară:**", after=2)
    p(d, "Titular cont: ${firma_denumire}, ${firma_sediu}", after=2)
    p(d, "Reprezentant: ${firma_reprezentant}, ${firma_telefon}, ${firma_email}", after=2)
    p(d, "Banca: ${firma_banca}", after=2)
    p(d, "IBAN: ${firma_iban}")
    p(d, "Subsemnatul, prin semnarea acestei Oferte, declar că:")
    for t in ("am examinat conținutul Documentației de atribuire, inclusiv amendamentele și răspunsurile la "
              "clarificări publicate pentru procedura nr. ${procedura_nr};",
              "am examinat, am înțeles și am acceptat prevederile legislației aplicabile, în special ${legislatie};",
              "acceptăm în totalitate, fără rezerve, cerințele privind forma, conținutul și condițiile din anunțul de "
              "participare și documentele achiziției;",
              "documentele achiziției au fost suficiente și adecvate pentru pregătirea unei Oferte exacte;",
              "Oferta rămâne valabilă pentru o perioadă de ${valabilitate_oferta_zile} zile de la data-limită de depunere "
              "și poate fi acceptată oricând înainte de expirarea acestei perioade;",
              "nu ne aflăm în nicio situație de conflict de interese și vom anunța imediat autoritatea la apariția unei "
              "astfel de situații;",
              "am citit și acceptăm modelul de Contract, inclusiv clauzele privind denunțarea unilaterală;",
              "nu depunem Ofertă alternativă și nu participăm în altă Ofertă la această procedură;",
              "dacă Oferta va fi acceptată, constituim garanția de bună execuție de ${garantie_buna_executie_pct}% din "
              "prețul Contractului fără TVA."):
        numbered(d, t)
    p(d, "**Informații confidențiale:** ${informatii_confidentiale}", align="justify")
    signature(d, with_stamp=False)

    page_break(d)
    h(d, "Anexă la Formularul de Propunere Financiară")
    p(d, "Structura prețului ofertat, în lei, fără TVA, pentru întreaga durată a contractului (${durata_luni} luni):")
    table(d, ["Denumire serviciu", "U.M.", "Preț unitar (lei/U.M.) fără TVA", "Nr. posturi", "Cantitate (ore)", "Valoare totală (lei fără TVA)"],
          [["${serviciu_denumire}", "${um}", "${pret_unitar}", "${nr_posturi}", "${ore_total}", "${valoare_totala}"]],
          widths=[3.4, 2.0, 3.0, 2.0, 2.6, 3.6])
    p(d, "**Mod de calcul:** Valoare totală = Preț unitar × ${ore_total} ore = ${valoare_totala} lei fără TVA. La "
         "valoarea totală se adaugă TVA ${tva_cota}% (${valoare_tva} lei). Prețul unitar cuprinde toate cheltuielile "
         "prestatorului: salarii și contribuții, sporuri legale, echipament și dotare, dispecerat și intervenție, "
         "management, alte cheltuieli și profit.", align="justify")

    page_break(d)
    h(d, "Notă de fundamentare a prețului ofertat")
    p(d, "Prezenta notă fundamentează prețul unitar ofertat și demonstrează că acesta acoperă integral costurile "
         "prestării serviciului la nivelul calitativ solicitat, prevenind riscul declarării ofertei drept „preț "
         "neobișnuit de scăzut”.", align="justify")
    p(d, "**Bază legală salarială:** salariul de bază minim brut pe țară garantat în plată este de ${salariu_minim} "
         "lei/lună (${salariu_minim_act}). Oferta se fundamentează pe acest nivel salarial.", align="justify")
    table(d, ["Element de cost", "Lei/oră fără TVA"], [["${rand_cost_element}", "${rand_cost_valoare}"]],
          widths=[12.0, 4.6])
    p(d, "**PREȚ UNITAR OFERTAT: ${pret_unitar} lei/oră fără TVA.**")
    p(d, "**Verificarea încadrării:** ${pret_unitar} lei/oră × ${ore_total} ore = ${valoare_totala} lei fără TVA ≤ "
         "${valoare_estimata} lei (valoarea estimată).", align="justify")
    signature(d, with_stamp=False)
    d.save(out / "03_Propunere_Financiara.docx")


# ---------------------------------------------------------------- formulare de declarații
def formular(out: Path, fname: str, number: str, title: str, body: list[str], numbered_items: list[str] | None = None):
    d = new_doc(f"Formular {number} – " + "${obiect_scurt}")
    p(d, "Operator economic: ${firma_denumire}", size=9.5, after=0)
    p(d, "C.U.I. ${firma_cui} • ${firma_sediu}", size=9.5, color=GREY)
    p(d, f"Formular {number}", bold=True, align="right")
    p(d, title, bold=True, size=13, align="center", color=NAVY)
    p(d, "")
    for para in body:
        p(d, para, align="justify")
    for t in numbered_items or []:
        numbered(d, t)
    signature(d, with_stamp=False)
    d.save(out / fname)


INTRO = ("Subsemnatul, ${firma_reprezentant}, reprezentant împuternicit al ${firma_denumire}, în calitate de ofertant "
         "la procedura nr. ${procedura_nr} pentru atribuirea contractului având ca obiect „${obiect}”, organizată de "
         "${autoritate}, ")


def formulare(out: Path):
    formular(out, "04_Formular_4_Acceptare_conditii_contractuale.docx", "4",
             "DECLARAȚIE PRIVIND ACCEPTAREA CONDIȚIILOR CONTRACTUALE", [
                 INTRO + "declar pe propria răspundere că am luat cunoștință de condițiile contractuale din modelul de "
                         "contract publicat odată cu documentația de atribuire și le accept integral, fără obiecțiuni.",
                 "Declar că, în cazul în care oferta noastră va fi desemnată câștigătoare, vom semna contractul în forma "
                 "publicată, cu respectarea propunerii tehnice și financiare depuse.",
             ])
    formular(out, "06_Formular_6_Obligatii_mediu_social_munca.docx", "6",
             "DECLARAȚIE PRIVIND RESPECTAREA OBLIGAȚIILOR DIN DOMENIUL MEDIULUI, SOCIAL ȘI AL RELAȚIILOR DE MUNCĂ", [
                 INTRO + "declar pe propria răspundere că, la elaborarea ofertei, am ținut cont de obligațiile relevante "
                         "din domeniile mediului, social și al relațiilor de muncă, stabilite prin legislația adoptată la "
                         "nivelul Uniunii Europene, legislația națională, acordurile colective sau prin tratatele, "
                         "convențiile și acordurile internaționale în aceste domenii.",
                 "Declar că pe durata contractului vom respecta reglementările privind condițiile de muncă și protecția "
                 "muncii, salariul minim brut pe țară garantat în plată și normele de securitate și sănătate în muncă.",
             ])
    formular(out, "10_Formular_10_Conflict_de_interese.docx", "10",
             "DECLARAȚIE PRIVIND NEÎNCADRAREA ÎN SITUAȚIILE DE CONFLICT DE INTERESE", [
                 INTRO + "declar pe propria răspundere, sub sancțiunea excluderii din procedură și a sancțiunilor "
                         "aplicate faptei de fals în declarații, că nu mă aflu în niciuna dintre situațiile de conflict "
                         "de interese prevăzute de ${lege_principala}.",
                 "Persoanele care dețin funcții de decizie în cadrul autorității contractante, în ceea ce privește "
                 "organizarea, derularea și finalizarea procedurii, sunt: ${persoane_decizie}.",
                 "Declar că nicio persoană dintre cele de mai sus nu are relații de rudenie, afinitate sau interese "
                 "comerciale cu ofertantul, cu membrii organelor de conducere ori cu acționarii/asociații acestuia.",
                 "Înțeleg că, în cazul în care această declarație nu este conformă cu realitatea, sunt pasibil de "
                 "încălcarea prevederilor legislației penale privind falsul în declarații.",
             ])
    formular(out, "11_Formular_11_Angajament_nesubcontractare.docx", "11",
             "DECLARAȚIE PRIVIND NESUBCONTRACTAREA", [
                 INTRO + "declar pe propria răspundere că serviciile care fac obiectul contractului vor fi prestate "
                         "integral cu resurse proprii, fără subcontractanți și fără sprijinul unui terț susținător.",
                 "Mă angajez ca, în situația în care pe durata contractului va fi necesară implicarea unui "
                 "subcontractant, să solicit în prealabil acordul autorității contractante, în condițiile legii.",
             ])
    formular(out, "12_Formular_12_Acord_date_personale.docx", "12",
             "DECLARAȚIE DE CONSIMȚĂMÂNT PRIVIND PRELUCRAREA DATELOR CU CARACTER PERSONAL", [
                 INTRO + "declar că am luat cunoștință de faptul că datele cu caracter personal furnizate în cadrul "
                         "ofertei vor fi prelucrate de autoritatea contractantă exclusiv în scopul derulării procedurii "
                         "de atribuire și al executării contractului, în conformitate cu Regulamentul (UE) 2016/679.",
                 "Îmi exprim acordul pentru prelucrarea acestor date în scopurile de mai sus și confirm că persoanele ale "
                 "căror date sunt incluse în ofertă au fost informate și și-au dat acordul, după caz.",
             ])


# ---------------------------------------------------------------- formulare pentru garanția de participare
def formulare_garantie(out: Path):
    """Formularul 1 (model de scrisoare de garanție, pentru bancă/asigurător) și Formularul 5 (cererea de
    restituire). Se generează doar dacă fișa are garanție de participare (condiția e pe fișierul de șablon)."""
    d = new_doc("Formular 1 – ${obiect_scurt}")
    p(d, "Formular 1", bold=True, align="right")
    p(d, "SCRISOARE DE GARANȚIE DE PARTICIPARE", bold=True, size=13, align="center", color=NAVY)
    p(d, "(model pentru banca sau societatea de asigurări care emite garanția)", italic=True, size=9.5, align="center", color=GREY)
    p(d, "")
    p(d, "Notă pentru ofertant: garanția de participare este de ${garantie_participare} lei și trebuie să fie valabilă "
         "cel puțin ${garantie_valabilitate_zile} zile de la termenul-limită de depunere a ofertelor (${termen_depunere}), "
         "adică cel puțin până la ${garantie_valabila_pana_la}. Alternativ, se poate constitui prin virament în "
         "${garantie_cont}; dovada se încarcă în S.E.A.P. până la termenul de depunere.", italic=True, size=9.5, align="justify")
    p(d, "")
    p(d, "Emitentul garanției: _______________________________ (denumire, sediu, telefon)", after=2)
    p(d, "Scrisoarea de garanție nr. ____________ din ____________", after=8)
    p(d, "Către: ${autoritate}, ${autoritate_adresa}", bold=True)
    p(d, "Cu privire la procedura nr. ${procedura_nr} pentru atribuirea contractului având ca obiect „${obiect}”, "
         "noi, _______________________________ (emitentul), ne obligăm față de ${autoritate} să plătim suma de "
         "${garantie_participare} lei, la prima sa cerere scrisă și fără ca aceasta să aibă obligația de a-și motiva "
         "cererea, în cazul în care declară că suma cerută îi este datorată din culpa ofertantului "
         "${firma_denumire}, C.U.I. ${firma_cui}, pentru oricare dintre situațiile următoare:", align="justify")
    for t in ("ofertantul își retrage oferta în perioada de valabilitate a acesteia;",
              "oferta sa fiind stabilită câștigătoare, ofertantul nu constituie garanția de bună execuție în termenul prevăzut;",
              "oferta sa fiind stabilită câștigătoare, ofertantul refuză să semneze contractul în perioada de valabilitate a ofertei."):
        bullet(d, t)
    p(d, "Prezenta garanție este irevocabilă și este valabilă până la data de ${garantie_valabila_pana_la}. "
         "Ea devine nulă dacă oferta nu este acceptată sau dacă contractul este atribuit altui ofertant. "
         "Condițiile de executare sunt cele prevăzute de ${legislatie}.", align="justify")
    p(d, "")
    p(d, "Data: ____________          Emitentul garanției (semnătura autorizată): _______________________")
    d.save(out / "02_Formular_1_Garantie_de_participare_model_banca.docx")

    d = new_doc("Formular 5 – ${obiect_scurt}")
    p(d, "Operator economic: ${firma_denumire}", size=9.5, after=0)
    p(d, "C.U.I. ${firma_cui} • ${firma_sediu}", size=9.5, color=GREY)
    p(d, "Formular 5", bold=True, align="right")
    p(d, "CERERE DE RESTITUIRE A GARANȚIEI DE PARTICIPARE", bold=True, size=13, align="center", color=NAVY)
    p(d, "(se folosește după încheierea procedurii)", italic=True, size=9.5, align="center", color=GREY)
    p(d, "")
    p(d, "Către: ${autoritate}, ${autoritate_adresa}", bold=True)
    p(d, "Subscrisa ${firma_denumire}, cu sediul în ${firma_sediu}, C.U.I. ${firma_cui}, reprezentată prin "
         "${firma_reprezentant}, în calitate de ${firma_functie}, solicităm restituirea garanției de participare în "
         "valoare de ${garantie_participare} lei, constituită pentru procedura nr. ${procedura_nr} privind atribuirea "
         "contractului având ca obiect „${obiect}”, prin:", align="justify")
    for t in ("scrisoarea de garanție nr. ____________ emisă de ______________________; sau",
              "ordinul de plată nr. ____________ din ____________ / chitanța nr. ____________ din ____________."):
        bullet(d, t)
    p(d, "Vă rugăm ca restituirea sumei constituite prin virament sau numerar să se facă în contul nostru "
         "${firma_iban}, deschis la ${firma_banca}.", align="justify")
    signature(d, with_stamp=False)
    d.save(out / "05_Formular_5_Restituire_garantie_de_participare.docx")


# ---------------------------------------------------------------- 00 Ghid
def ghid(out: Path):
    d = new_doc("Ghid completare și depunere – ${obiect_scurt}")
    p(d, "GHID DE COMPLETARE ȘI DEPUNERE A OFERTEI", bold=True, size=16, align="center", color=NAVY, after=2)
    p(d, "„${obiect}”", bold=True, align="center", after=2)
    p(d, "Ofertant: ${firma_denumire} • Procedură nr. ${procedura_nr}", size=9.5, align="center", color=GREY)
    p(d, "Document intern: nu se încarcă în S.E.A.P. Pachetul a fost generat de aplicație și validat de "
         "${aprobat_de} la ${aprobat_la}.", italic=True, size=9.5, align="center")

    h(d, "1. Datele esențiale ale procedurii")
    table(d, ["Element", "Valoare"], [
        ["Autoritate contractantă", "${autoritate}, ${autoritate_adresa}, CIF ${autoritate_cif}"],
        ["Obiect", "${obiect}"],
        ["Cod CPV", "${cpv} – ${cpv_denumire}"],
        ["Legislație", "${legislatie}"],
        ["Procedură", "${procedura_tip} – nr. ${procedura_nr}"],
        ["Anunț de participare", "${anunt_nr}"],
        ["Caiet de sarcini", "${caiet_nr}"],
        ["Criteriu de atribuire", "${criteriu}"],
        ["Valoare estimată (plafon)", "${valoare_estimata} lei fără TVA (≈ ${plafon_orar} lei/oră)"],
        ["Cantitate", "${ore_total} ore (${nr_posturi} posturi)"],
        ["Durată contract", "${durata_luni} luni"],
        ["Garanție de participare", "${garantie_participare} lei, valabilă ${garantie_valabilitate_zile} zile"],
        ["Garanție de bună execuție", "${garantie_buna_executie_pct}% din valoarea contractului fără TVA"],
        ["Valabilitate ofertă", "${valabilitate_oferta_zile} zile"],
        ["Termen clarificări", "${termen_clarificari}"],
        ["Termen depunere", "${termen_depunere}"],
    ], widths=[5.0, 11.6])

    h(d, "2. Structura ofertei (opis) și unde se încarcă în S.E.A.P.")
    p(d, "„P” = generat de aplicație; „F” = document propriu al firmei, atașat separat.", size=9.5, color=GREY)
    table(d, ["#", "Document", "Secțiunea S.E.A.P.", "Sursă"],
          [["${rand_opis_nr}", "${rand_opis_document}", "${rand_opis_sectiune}", "${rand_opis_sursa}"]],
          widths=[1.0, 8.6, 5.0, 2.0])

    h(d, "3. Prețul ofertat")
    p(d, "Preț unitar: **${pret_unitar} lei/oră fără TVA** • Valoare totală: **${valoare_totala} lei fără TVA** "
         "(${valoare_totala_litere}). Plafon: ${plafon_orar} lei/oră.", align="justify")

    h(d, "4. Garanția de participare")
    p(d, "${garantie_instructiuni}", align="justify")

    h(d, "5. Completarea DUAE și pașii de depunere în S.E.A.P.")
    for t in ("Autentificare în S.E.A.P. cu certificatul digital al firmei și înscriere la procedura ${anunt_nr}.",
              "Definirea modalității de participare (individual, fără subcontractanți, dacă este cazul).",
              "Completarea DUAE: motive de excludere – „NU”; criterii de calificare – „DA”; declarațiile finale.",
              "Încărcarea documentelor în secțiunile din opis, fiecare semnat cu semnătură electronică extinsă.",
              "Introducerea prețului în secțiunea „Ofertă financiară”, CRIPTAREA lui și salvarea.",
              "„Verifică oferta”, apoi transmiterea înainte de ${termen_depunere}."):
        numbered(d, t)

    h(d, "6. Rezultatul verificărilor automate")
    block(d, "bloc_verificari", "${verificare}")

    h(d, "7. Checklist final înainte de transmitere")
    for t in ("Garanția de participare constituită și dovada încărcată.",
              "DUAE completat în S.E.A.P.",
              "Documentele proprii ale firmei atașate (certificat O.N.R.C., licența I.G.P.R. cu vize valabile, "
              "regulament dispecerat).",
              "Propunerea Tehnică depusă și în format editabil.",
              "Toate documentele semnate cu semnătură electronică extinsă valabilă.",
              "Prețul introdus și CRIPTAT în S.E.A.P.; oferta transmisă înainte de termen."):
        par = d.add_paragraph()
        add_runs(par, "☐  " + t)
        par.paragraph_format.space_after = Pt(3)
    d.save(out / "00_Ghid_Completare_Depunere.docx")


if __name__ == "__main__":
    out = Path(sys.argv[1] if len(sys.argv) > 1 else "out")
    out.mkdir(parents=True, exist_ok=True)
    ghid(out)
    propunere_tehnica(out)
    propunere_financiara(out)
    formulare(out)
    formulare_garantie(out)
    print("\n".join(sorted(f.name for f in out.iterdir())))
