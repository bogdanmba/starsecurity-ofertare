# Date de limbă pentru OCR

`ron.traineddata` – modelul pentru limba română al Tesseract (varianta „fast”), din
https://github.com/tesseract-ocr/tessdata_fast, licență Apache 2.0.

E inclus în aplicație ca OCR-ul să meargă și când Tesseract a fost instalat fără limba română
(instalatorul de Windows pune implicit doar engleza). Aplicația îl folosește prin `--tessdata-dir`;
altă locație se poate seta cu `OFERTARE_TESSDATA` în `.env`.
