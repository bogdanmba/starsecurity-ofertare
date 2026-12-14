<?php

/*
| Parametrii aplicației de ofertare. Valorile legale (salariu minim, CAM, TVA) se schimbă
| din .env, fără modificări de cod. Valorile implicite sunt cele în vigoare la 10.12.2026,
| conform modelului Depoul CF Pitești.
*/

return [

    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'base_url' => env('ANTHROPIC_API_URL', 'https://api.anthropic.com'),
        'model' => env('ANTHROPIC_MODEL', 'claude-sonnet-5-5'),
        'max_tokens' => (int) env('ANTHROPIC_MAX_TOKENS', 16000),
        'timeout' => (int) env('ANTHROPIC_TIMEOUT', 300),
        // Dacă e true, extragerea folosește răspunsuri salvate în storage/app/fixtures (teste, demo fără cheie).
        'fake' => (bool) env('ANTHROPIC_FAKE', false),
    ],

    'legal' => [
        'salariu_minim' => (float) env('OFERTARE_SALARIU_MINIM', 4325),
        'salariu_minim_act' => env('OFERTARE_SALARIU_MINIM_ACT', 'HG nr. 146/2026, în vigoare de la 1 iulie 2026'),
        'cam_pct' => (float) env('OFERTARE_CAM_PCT', 2.25),
        'tva_pct' => (float) env('OFERTARE_TVA_PCT', 21),
        'numerar_garantie_max' => 5000,
    ],

    // Parametrii impliciți ai calculatorului de preț pentru pază umană 24/7 (editabili pe fiecare licitație).
    'cost_paza' => [
        'ore_lunare_norma' => 168,      // ore lucrate/lună la normă întreagă
        'pondere_noapte_pct' => 33.33,  // 8 din 24 de ore (22:00–06:00)
        'spor_noapte_pct' => 25,
        'zile_sarbatori_an' => 17,      // sărbători legale nelucrătoare
        'spor_sarbatori_pct' => 100,
        'cota_concediu_inlocuiri_pct' => 10,
        'echipament_ora' => 0.35,
        'dispecerat_ora' => 0.60,
        'management_pct' => 4,
        'profit_pct' => 3,
    ],

    // Pragurile verificărilor automate.
    'praguri' => [
        'termen_ore' => 48,             // avertisment sub atâtea ore până la depunere
        'onrc_zile' => 30,              // certificatul ONRC mai vechi de atâtea zile
        'garantie_max_pct' => 2,        // garanția de participare peste acest % din valoarea estimată
        'copiere_cuvinte' => 15,        // secvențe identice cu caietul de sarcini
        'expira_curand_zile' => 60,     // documentele firmei marcate „expiră curând”
        'stale_minute' => 15,           // după cât timp o operație întreruptă se deblochează
    ],

    // Câmpurile fișei procedurii care trebuie confirmate de om înainte de generare.
    'campuri_critice' => [
        'procedura_nr', 'anunt_nr', 'autoritate', 'obiect', 'valoare_estimata',
        'ore_total', 'nr_posturi', 'termen_depunere', 'garantie_participare', 'valabilitate_oferta_zile',
    ],

    // Radar licitații: verificarea zilnică a licitatiipublice.ro pentru licitațiile noi potrivite firmei.
    'radar' => [
        'activ' => (bool) env('OFERTARE_RADAR_ACTIV', true),
        'url' => env('OFERTARE_RADAR_URL', 'https://www.licitatiipublice.ro/licitatiipublice/'),
        'ora' => env('OFERTARE_RADAR_ORA', '07:00'),         // ora verificării zilnice (ora României)
        // Domeniile predefinite ale site-ului, ca „id denumire” (id-ul apare în adresă: #SEARCH{idp:33}).
        'domenii' => ['33 Pază și protecție', '34 Echipamente de securitate'],
        // Licitațiile al căror titlu conține unul din aceste cuvinte sunt trecute direct la „Ignorate”.
        'cuvinte_excluse' => ['lucrari', 'lucrarii', 'lucrarilor', 'constructie', 'construire', 'executie', 'executia'],
        'email_alerta' => env('OFERTARE_RADAR_EMAIL'),        // adrese separate prin virgulă; gol = fără email
        'pauza_ms' => 1500,                                   // pauză între cereri, ca să nu încărcăm site-ul
        'max_pagini' => 10,                                   // 50 de anunțuri pe pagină
        'timeout' => 30,
    ],

    'storage_disk' => env('OFERTARE_DISK', 'local'),
    'soffice' => env('OFERTARE_SOFFICE', 'soffice'),
    'pdftotext' => env('OFERTARE_PDFTOTEXT', 'pdftotext'),
    'pdftoppm' => env('OFERTARE_PDFTOPPM', 'pdftoppm'),
    'tesseract' => env('OFERTARE_TESSERACT', 'tesseract'),

    // OCR pentru PDF-urile scanate (majoritatea caietelor de sarcini din SEAP sunt scanate).
    // Cere Tesseract cu limba română (ron) și pdftoppm (poppler).
    // Seturile de test ale extragerii (sursă => folder cu subfoldere documentație + asteptat.json).
    // „reale” e lângă aplicație, în folderul de lucru (documentele nu sunt în repo-ul public).
    'teste' => [
        'directoare' => [
            'reale' => env('OFERTARE_TESTE_REALE', base_path('../teste/reale')),
            'sintetice' => base_path('tests/sintetice'),
        ],
    ],

    'ocr' => [
        'activ' => env('OFERTARE_OCR', true),
        'limba' => env('OFERTARE_OCR_LIMBA', 'ron'),
        'dpi' => (int) env('OFERTARE_OCR_DPI', 200),
        // folderul cu ron.traineddata (inclus în aplicație)
        'tessdata' => env('OFERTARE_TESSDATA', resource_path('tessdata')),
    ],
];
