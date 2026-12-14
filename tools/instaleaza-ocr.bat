@echo off
chcp 65001 >nul
rem Instaleaza programele pentru citirea documentelor scanate (OCR):
rem  - Tesseract OCR (UB Mannheim)  - recunoasterea textului
rem  - Poppler (pdftoppm, pdftotext) - transformarea paginilor PDF in imagini si textul din PDF
rem Limba romana pentru Tesseract vine cu aplicatia (resources\tessdata), nu trebuie aleasa la instalare.
echo.
echo Instalez Tesseract OCR si Poppler cu winget (poate cere confirmare de administrator)...
echo.
winget install -e --id UB-Mannheim.TesseractOCR --accept-package-agreements --accept-source-agreements
winget install -e --id oschwartz10612.Poppler --accept-package-agreements --accept-source-agreements
echo.
echo Gata. Inchide aceasta fereastra si porneste din nou aplicatia cu porneste.bat.
pause
