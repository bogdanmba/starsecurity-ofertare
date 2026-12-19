// Ajutorul contextual din butonul „Ajutor” din bara de sus: ce e pagina curentă și ce faci pe ea, pas cu pas.
// Cheia e numele paginii Inertia (ex. 'licitatii/Show'); „ancora” duce la secțiunea din ghidul complet.

export interface AjutorPagina {
    titlu: string;
    ceEste: string;
    pasi: string[];
    atentie?: string[];
    ancora?: string;
}

export const ajutorPagini: Record<string, AjutorPagina> = {
    'licitatii/Index': {
        titlu: 'Lista licitațiilor',
        ceEste: 'Aici sunt toate ofertele la care lucrezi sau ai lucrat. Fiecare rând e o licitație: numele, starea și când a fost modificată ultima dată.',
        pasi: [
            'Pentru o ofertă nouă apasă „Licitație nouă” (dreapta sus).',
            'Ca să continui o ofertă începută, apasă pe numele ei.',
            'Starea arată unde ai rămas: „Ciornă” = în lucru sau cu erori; „De aprobat” = gata, așteaptă aprobarea; „Validată” = aprobată, gata de depus.',
            'Licitațiile cu eticheta „test” sunt exemple folosite la verificarea aplicației; le poți ignora.',
        ],
        ancora: 'oferta',
    },
    'licitatii/Create': {
        titlu: 'Licitație nouă',
        ceEste: 'Încarci documentele licitației, primite de la autoritate (din SEAP sau de pe licitatiipublice.ro), iar aplicația le citește și completează singură fișa procedurii.',
        pasi: [
            'Apasă „Alege fișierele” și selectează TOATE documentele licitației: fișa de date / anunțul, caietul de sarcini, clarificările, modelul de contract. Poți încărca și arhiva ZIP descărcată, așa cum e.',
            'Lasă tipul ofertei „Pază umană” (sau alege alt tip, dacă firma a creat).',
            'Denumirea internă e opțională: dacă o lași goală, se completează cu obiectul contractului.',
            'Apasă „Încarcă și extrage datele” și așteaptă. Durează de la câteva secunde la 1–2 minute (PDF-urile scanate se citesc mai greu). Nu închide pagina.',
        ],
        atentie: [
            'Fără fișa de date sau anunț, aplicația nu poate găsi numărul procedurii, valoarea estimată, garanția și termenul: le vei completa de mână.',
        ],
        ancora: 'pas-incarcare',
    },
    'licitatii/Show': {
        titlu: 'Pagina unei licitații',
        ceEste: 'Aici pregătești oferta, în 5 pași, de la stânga la dreapta, cu taburile de sus. Lucrează-le în ordine.',
        pasi: [
            '1. Documentație – verifici că s-au citit toate fișierele și citești observațiile (ex. „luate din clarificări”). Aici adaugi documente venite ulterior.',
            '2. Fișa procedurii – datele licitației găsite în documente. Rândurile GALBENE sunt importante: compară valoarea cu fragmentul citat din dreapta, corectează dacă e greșit, bifează „Verificat”. Completează și câmpurile goale marcate cu roșu „Apare în documentele ofertei”. Apoi „Salvează fișa”.',
            '3. Texte propunere tehnică – descrierea obiectivului păzit (amplasament, puncte vulnerabile, posturi, consemne). Folosește „Din bibliotecă” pentru textele standard și înlocuiește tot ce e între [paranteze drepte].',
            '4. Preț – alegi prețul pe oră. Aplicația îți arată minimul legal, costul complet și plafonul autorității: prețul trebuie să fie între cost și plafon.',
            '5. Generare și descărcare – apeși „Generează pachetul”, citești verificările și descarci arhiva ZIP cu toate documentele.',
        ],
        atentie: [
            'La verificări, roșu = blocant (trebuie corectat), portocaliu = avertisment (citește și decide). Butoanele „→ …” te duc exact la câmpul de corectat.',
            '„Extrage din nou” înlocuiește fișa și textele, inclusiv corecturile tale.',
        ],
        ancora: 'pas-fisa',
    },
    'profil/Edit': {
        titlu: 'Profilul firmei',
        ceEste: 'Datele firmei care apar în toate ofertele: denumirea, CUI, sediul, reprezentantul, IBAN-ul, licențele, documentele oficiale și experiența. Se completează o singură dată și se actualizează când se schimbă ceva.',
        pasi: [
            'Completează „Datele fixe ale firmei” exact ca în certificatul ONRC și apasă „Salvează”.',
            'La „Documentele oficiale” încarcă certificatul ONRC, licența IGPR (cu vize), regulamentul dispeceratului, cu data emiterii și a expirării.',
            'La „Experiența similară” adaugă contractele de pază din ultimii 3 ani.',
        ],
        atentie: [
            'Un câmp gol aici apare în documente ca „[de completat: …]” și oprește pachetul.',
            'Aplicația te avertizează dacă un document expiră înainte de termenul de depunere sau în perioada de valabilitate a ofertei.',
        ],
        ancora: 'o-singura-data',
    },
    'radar/Index': {
        titlu: 'Radar licitații',
        ceEste: 'Lista licitațiilor de pază și securitate noi, citită zilnic de pe licitatiipublice.ro, ca să nu ratezi nicio oportunitate.',
        pasi: [
            'Uită-te în „De analizat”: termenul (câte zile mai sunt), valoarea, județul.',
            'Ce te interesează marchezi „Urmăresc”; ce nu, „Ignoră”.',
            'Când te hotărăști să ofertezi, descarci documentația de pe site și apeși „Preia în ofertare”, care deschide o licitație nouă legată de anunț.',
        ],
        ancora: 'pas-gasire',
    },
    'sabloane/Index': {
        titlu: 'Tipuri de ofertă și șabloane',
        ceEste: 'Documentele Word din care se fac ofertele (propunerea tehnică, financiară, formularele). Fiecare tip de ofertă are setul lui de documente.',
        pasi: [
            'De regulă nu trebuie să schimbi nimic aici.',
            'Dacă vrei alt fel de ofertă (ex. monitorizare), creezi un tip nou copiat din „Pază umană” și îi modifici documentele.',
            'Ca să schimbi textul fix al unui document, descarci șablonul Word, îl modifici fără să atingi câmpurile ${...} și încarci o versiune nouă.',
        ],
        ancora: 'configurare',
    },
    'configurare/Biblioteca': {
        titlu: 'Biblioteca de texte',
        ceEste: 'Paragrafe standard pe care le refolosești în propunerea tehnică (consemne, puncte vulnerabile, normare). Le inserezi dintr-o licitație cu butonul „Din bibliotecă”.',
        pasi: [
            'Adaugă un text, alege categoria (unde se folosește) și scrie-l o dată, bine.',
            '{obiectiv_denumire} sau {interventie_minute} se completează automat din fișa licitației.',
            'Ce scrii între [paranteze drepte] trebuie completat de mână la fiecare ofertă; aplicația nu lasă pachetul să treacă până atunci.',
        ],
        ancora: 'configurare',
    },
    'configurare/Campuri': {
        titlu: 'Câmpuri și extragere',
        ceEste: 'Câmpuri proprii în fișa procedurii și „etichete” care ajută aplicația să găsească o valoare în documente fără AI.',
        pasi: [
            'Câmp propriu: o informație în plus pe care vrei s-o ai în fișă și s-o folosești în documente ca ${cheie}.',
            'Etichetă de extragere: „valoarea câmpului X vine după textul Y”. Ex.: garantie_participare după „Cuantumul garanției de participare”.',
        ],
        ancora: 'configurare',
    },
    'configurare/Verificari': {
        titlu: 'Verificări proprii',
        ceEste: 'Reguli pe care aplicația le verifică la fiecare ofertă, pe lângă cele predefinite.',
        pasi: [
            'Alegi câmpul, condiția (ex. „cel puțin”, „să conțină”) și valoarea.',
            '„Blocant” oprește pachetul; „Avertisment” doar te atenționează.',
        ],
        ancora: 'configurare',
    },
    'configurare/Setari': {
        titlu: 'Setări',
        ceEste: 'Parametrii care se schimbă rar: salariul minim, CAM, TVA, costurile pe oră ale firmei și pragurile verificărilor.',
        pasi: [
            'Actualizează salariul minim când apare o hotărâre nouă de guvern.',
            'Pune costurile reale ale firmei (echipament, dispecerat, management, profit), ca nota de fundamentare a prețului să fie corectă.',
        ],
        ancora: 'configurare',
    },
    'teste/Index': {
        titlu: 'Teste extragere',
        ceEste: 'Licitații-exemplu cu valorile corecte verificate de om, folosite ca să vezi cât de bine citește aplicația documentele.',
        pasi: [
            'Apasă „Importă toate”: fiecare exemplu devine o licitație „TEST” în listă, cu scorul alături (ex. 10/10).',
            'În fișa unei licitații de test vezi valoarea corectă sub fiecare câmp.',
        ],
    },
    'ajutor/Ghid': {
        titlu: 'Ghidul de utilizare',
        ceEste: 'Explicația completă a platformei, pentru cineva care o folosește prima dată.',
        pasi: [
            'Citește o dată „Ce face platforma” și „Cuvinte de știut”.',
            'Apoi urmează „Prima ta ofertă, pas cu pas”, cu aplicația deschisă alături.',
        ],
    },
    'ajutor/Index': {
        titlu: 'Detalii tehnice',
        ceEste: 'Cum calculează aplicația prețul, ce verifică, cum sunt făcute șabloanele și starea instalării.',
        pasi: ['Pentru utilizare de zi cu zi, „Ghidul de utilizare” e suficient.'],
    },
};

export const ajutorImplicit: AjutorPagina = {
    titlu: 'Ajutor',
    ceEste: 'Platforma pregătește ofertele firmei la licitațiile publice de pază: citește documentele licitației și completează automat toate documentele ofertei.',
    pasi: ['Pentru o explicație completă, pas cu pas, deschide ghidul de utilizare.'],
};
