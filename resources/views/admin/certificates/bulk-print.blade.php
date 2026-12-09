@php
    $logoSrc = $enterprise?->logo_path
        ? asset(ltrim($enterprise->logo_path, '/'))
        : asset('storage/enterprise/favicons/logo-iestpfvc.png');
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Exportación de Certificados en Lote ({{ $certificates->count() }}) — IESTP FVC</title>
    <link rel="icon" type="image/png" href="{{ $logoSrc }}">

    <!-- Google Fonts for High-Fidelity Official Printing -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Alex+Brush&family=Cinzel:wght@600;700;800;900&family=Cormorant+Garamond:ital,wght@0,400;0,600;0,700;1,400;1,600;1,700&family=Great+Vibes&family=Inter:wght@400;500;600;700;800&family=Montserrat:wght@600;700;800;900&family=Playfair+Display:ital,wght@0,400;0,600;0,700;0,800;0,900;1,400;1,600;1,700;1,800&display=swap"
        rel="stylesheet">

    <style>
        /* ── Reset & Page Setup ── */
        *,
        *::before,
        *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        :root {
            --cert-gold: #c99e3a;
            --cert-gold-light: #e6c86e;
            --cert-gold-dark: #9a7620;
            --cert-blue: #1e3a8a;
            --cert-red: #dc2626;
            --cert-black: #0f1115;
            --cert-slate: #334155;
        }

        body {
            background-color: #0b0f19;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            color: #111827;
            -webkit-font-smoothing: antialiased;
            margin: 0;
            padding: 0;
            min-height: 100vh;
        }

        /* ── Floating Admin Toolbar (No-Print) ── */
        .toolbar {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            height: 60px;
            background: rgba(15, 23, 42, 0.92);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 24px;
            z-index: 1000;
            color: #f8fafc;
        }

        .toolbar-info {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .toolbar-badge {
            background: rgba(201, 158, 58, 0.2);
            border: 1px solid rgba(201, 158, 58, 0.4);
            color: #f3d789;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            padding: 4px 10px;
            border-radius: 9999px;
            letter-spacing: 0.5px;
        }

        .toolbar-code {
            font-family: monospace;
            font-weight: 800;
            color: #ffffff;
            font-size: 14px;
        }

        .toolbar-actions {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.2s ease;
            border: none;
        }

        .btn-primary {
            background: linear-gradient(135deg, #c99e3a 0%, #b38927 100%);
            color: #ffffff;
            box-shadow: 0 4px 12px rgba(201, 158, 58, 0.35);
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, #d8ac44 0%, #c4982f 100%);
            transform: translateY(-1px);
        }

        .btn-secondary {
            background: rgba(255, 255, 255, 0.1);
            color: #f1f5f9;
            border: 1px solid rgba(255, 255, 255, 0.15);
        }

        .btn-secondary:hover {
            background: rgba(255, 255, 255, 0.2);
        }

        .btn-tab {
            background: rgba(255, 255, 255, 0.08);
            color: #94a3b8;
            border: 1px solid rgba(255, 255, 255, 0.12);
            padding: 5px 12px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-tab:hover {
            background: rgba(255, 255, 255, 0.15);
            color: #ffffff;
        }

        .btn-tab.active {
            background: #2563eb;
            color: #ffffff;
            border-color: #3b82f6;
        }

        .view-switch-group {
            display: flex;
            align-items: center;
            gap: 4px;
            background: rgba(0, 0, 0, 0.25);
            padding: 3px;
            border-radius: 8px;
            margin-right: 8px;
        }

        /* ── Certificate Preview Stage ── */
        .stage {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 36px;
            padding: 85px 20px 60px;
            min-height: 100vh;
        }

        /* ── Exact A4 Landscape Certificate Canvas (297mm x 210mm) ── */
        .certificate-sheet {
            width: 297mm;
            height: 210mm;
            position: relative;
            background: #ffffff;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5), 0 0 0 1px rgba(255, 255, 255, 0.05);
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 12mm 18mm 12mm 18mm;
            box-sizing: border-box;
            page-break-after: always;
            break-after: page;
        }

        /* ── Geometric Ribbon Accents (Top-Right & Bottom-Left) ── */
        .ribbon-svg {
            position: absolute;
            pointer-events: none;
            z-index: 10;
        }

        .ribbon-top-right {
            top: 0;
            right: 0;
            width: 82mm;
            height: 60mm;
        }

        .ribbon-bottom-left {
            bottom: 0;
            left: 0;
            width: 82mm;
            height: 60mm;
        }

        /* ── Watermark ── */
        .watermark {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 140mm;
            height: 140mm;
            opacity: 0.11;
            pointer-events: none;
            z-index: 1;
            object-fit: contain;
            filter: grayscale(10%);
        }

        /* ── Top Header Section ── */
        .cert-header {
            position: relative;
            z-index: 5;
            display: flex;
            align-items: center;
            gap: 16px;
            width: 100%;
            margin-bottom: 4mm;
        }

        .cert-logo {
            width: 25mm;
            height: auto;
            max-height: 27mm;
            object-fit: contain;
            flex-shrink: 0;
        }

        .cert-institution-titles {
            flex: 1;
            text-align: center;
            padding-right: 18mm;
        }

        .inst-title-1 {
            font-family: 'Montserrat', 'Arial', sans-serif;
            font-size: 11pt;
            font-weight: 800;
            letter-spacing: 0.8px;
            color: #0f172a;
            text-transform: uppercase;
            line-height: 1.2;
        }

        .inst-title-2 {
            font-family: 'Cinzel', 'Times New Roman', serif;
            font-size: 23pt;
            font-weight: 900;
            letter-spacing: 1.5px;
            color: #1e3a8a;
            text-shadow: 1px 1px 0px rgba(0, 0, 0, 0.08);
            text-transform: uppercase;
            line-height: 1.15;
            margin: 1.5mm 0;
        }

        .inst-subtitle-row {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 14px;
            margin-top: 1mm;
        }

        .inst-program-title {
            font-family: 'Montserrat', 'Arial', sans-serif;
            font-size: 9.5pt;
            font-weight: 800;
            color: #dc2626;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .inst-city-calligraphy {
            font-family: 'Alex Brush', 'Great Vibes', cursive;
            font-size: 23pt;
            color: #c99e3a;
            line-height: 0.8;
            padding-top: 2px;
            font-weight: normal;
        }

        /* ── Main Certificate Title ── */
        .cert-main-title {
            position: relative;
            z-index: 5;
            text-align: center;
            margin: 2mm 0 4mm;
        }

        .cert-main-title h1 {
            font-family: 'Cinzel', 'Times New Roman', serif;
            font-size: 29pt;
            font-weight: 900;
            letter-spacing: 5px;
            color: #0f172a;
            text-shadow: 1px 1px 0 rgba(201, 158, 58, 0.25);
            text-transform: uppercase;
            margin: 0;
            line-height: 1;
        }

        /* ── Body: Two Columns (Narrative & Temario) ── */
        .cert-body-grid {
            position: relative;
            z-index: 5;
            display: grid;
            grid-template-columns: 1fr 92mm;
            gap: 20px;
            align-items: start;
            flex: 1;
        }

        .narrative-col {
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
        }

        .granted-to-label {
            font-family: 'Cormorant Garamond', serif;
            font-size: 14.5pt;
            font-style: italic;
            font-weight: 600;
            color: #475569;
            margin-bottom: 2mm;
        }

        .recipient-box {
            margin-bottom: 4mm;
            border-bottom: 2px solid #c99e3a;
            padding-bottom: 2mm;
            display: inline-block;
        }

        .recipient-name {
            font-family: 'Montserrat', Arial, sans-serif;
            font-size: 17pt;
            font-weight: 900;
            color: #1e3a8a;
            letter-spacing: 1.2px;
            text-transform: uppercase;
            line-height: 1.2;
        }

        .narrative-paragraph {
            font-family: 'Inter', Arial, sans-serif;
            font-size: 10pt;
            line-height: 1.6;
            color: #1e293b;
            text-align: justify;
            text-justify: inter-word;
            margin-bottom: 4mm;
        }

        .narrative-date-location {
            font-family: 'Inter', Arial, sans-serif;
            font-size: 10pt;
            font-weight: 700;
            color: #0f172a;
            margin-top: 3mm;
        }

        /* ── Temario Card ── */
        .temario-col {
            position: relative;
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        .temario-badge {
            background: linear-gradient(180deg, #c5cad3 0%, #858b97 45%, #636974 55%, #4f5560 100%);
            border: 1.5px solid #3e444f;
            box-shadow: 0 3px 6px rgba(0, 0, 0, 0.22), inset 0 1px 0 rgba(255, 255, 255, 0.7);
            border-radius: 9999px;
            padding: 5px 28px;
            color: #ffffff;
            font-family: 'Montserrat', Arial, sans-serif;
            font-size: 10.5pt;
            font-weight: 900;
            letter-spacing: 2.5px;
            text-transform: uppercase;
            z-index: 2;
            margin-bottom: -11px;
            text-shadow: 0 1px 2px rgba(0, 0, 0, 0.5);
        }

        .temario-card {
            width: 100%;
            background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
            border: 2px solid #858b97;
            border-radius: 16px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08), inset 0 1px 0 rgba(255, 255, 255, 0.9);
            padding: 16px 14px 14px 16px;
            z-index: 1;
        }

        .temario-list {
            list-style: none;
            display: flex;
            flex-direction: column;
            gap: 6.5px;
        }

        .temario-item {
            display: flex;
            align-items: flex-start;
            gap: 7px;
            font-family: 'Inter', Arial, sans-serif;
            font-size: 8.5pt;
            line-height: 1.35;
            color: #0f172a;
            font-weight: 500;
        }

        .temario-bullet {
            font-size: 10pt;
            line-height: 1;
            color: #000000;
            flex-shrink: 0;
            margin-top: 1px;
        }

        /* ── Bottom Section: QR Code in Bottom-Right Corner ── */
        .cert-bottom-bar {
            position: relative;
            z-index: 15;
            display: flex;
            align-items: flex-end;
            justify-content: flex-end;
            margin-top: 2mm;
        }

        .qr-corner-container {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 3px;
            text-align: center;
            background: rgba(255, 255, 255, 0.95);
            padding: 4px;
            border-radius: 6px;
        }

        .qr-svg-wrapper {
            width: 50mm;
            height: 50mm;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .qr-svg-wrapper svg {
            width: 100% !important;
            height: 100% !important;
            display: block;
        }

        .cert-serial-code {
            font-family: 'Montserrat', monospace, sans-serif;
            font-size: 7.5pt;
            font-weight: 800;
            color: #000000;
            letter-spacing: 0.8px;
        }

        /* ── Modular Certificate Fallback Styling ── */
        .modular-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9pt;
            margin: 4mm 0;
        }

        .modular-table th {
            background: #1e3a8a;
            color: #ffffff;
            font-weight: 700;
            padding: 5px 8px;
            border: 1px solid #1e3a8a;
            text-align: left;
        }

        .modular-table td {
            padding: 5px 8px;
            border: 1px solid #cbd5e1;
            color: #0f172a;
        }

        .modular-table tr:nth-child(even) {
            background: #f8fafc;
        }

        /* ── Basic English Certificate Custom Styles ── */
        .english-sheet {
            width: 297mm;
            height: 210mm;
            position: relative;
            background: #ffffff;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5), 0 0 0 1px rgba(255, 255, 255, 0.05);
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
            padding: 0;
            box-sizing: border-box;
        }

        .english-wave {
            position: absolute;
            pointer-events: none;
            z-index: 10;
        }

        .english-wave-tl {
            top: 0;
            left: 0;
            width: 115mm;
            height: 70mm;
        }

        .english-wave-br {
            bottom: 0;
            right: 0;
            width: 120mm;
            height: 75mm;
        }

        .english-watermark {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 155mm;
            height: 155mm;
            opacity: 0.14;
            pointer-events: none;
            z-index: 1;
            object-fit: contain;
        }

        .english-header-logo-container {
            position: absolute;
            top: 6mm;
            right: 8mm;
            z-index: 20;
            display: flex;
            align-items: center;
        }

        .english-top-logo {
            width: 26mm;
            height: auto;
            max-height: 28mm;
            object-fit: contain;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.12));
        }

        .english-rosette-container {
            position: absolute;
            top: 52%;
            left: 6mm;
            transform: translateY(-50%);
            z-index: 20;
            pointer-events: none;
        }

        .english-rosette-svg {
            width: 38mm;
            height: auto;
            filter: drop-shadow(2px 5px 8px rgba(0, 0, 0, 0.28));
        }

        .english-content-container {
            position: relative;
            z-index: 15;
            width: 100%;
            height: 100%;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 10mm 35mm 12mm 35mm;
            box-sizing: border-box;
        }

        .english-main-title {
            font-family: 'Montserrat', 'Arial Black', sans-serif;
            font-size: 40pt;
            font-weight: 800;
            color: #102a54;
            letter-spacing: 2.5px;
            line-height: 1;
            margin: 0;
            text-transform: uppercase;
        }

        .english-cert-granted {
            font-family: 'Cinzel', 'Times New Roman', serif;
            font-size: 15pt;
            font-weight: 700;
            color: #b88628;
            letter-spacing: 4px;
            line-height: 1;
            margin: 3.5mm 0 2mm 0;
            text-transform: uppercase;
        }

        .english-recipient-name {
            font-family: 'Playfair Display', 'Cormorant Garamond', 'Georgia', serif;
            font-style: italic;
            font-weight: 700;
            font-size: 26pt;
            color: #143360;
            line-height: 1.2;
            margin: 1.5mm 0 3.5mm 0;
            max-width: 215mm;
            letter-spacing: 0.5px;
        }

        .english-intro-text {
            font-family: 'Inter', sans-serif;
            font-size: 15pt;
            font-weight: 400;
            color: #1e293b;
            line-height: 1.4;
            margin: 0;
        }

        .english-course-title {
            font-family: 'Montserrat', sans-serif;
            font-size: 20pt;
            font-weight: 800;
            color: #0d2852;
            letter-spacing: 1.5px;
            line-height: 1.3;
            margin: 2mm 0 3.5mm 0;
            text-transform: uppercase;
        }

        .english-narrative-box {
            width: 100%;
            max-width: 190mm;
            font-family: 'Inter', sans-serif;
            font-size: 15pt;
            font-weight: 400;
            color: #1e293b;
            line-height: 1.6;
            margin: 0 auto;
        }

        .english-narrative-line {
            margin: 0;
        }

        .english-closing {
            margin-top: 3.5mm !important;
        }

        .english-date-location {
            margin-top: 8mm;
            align-self: flex-end;
            padding-right: 22mm;
            font-family: 'Inter', sans-serif;
            font-size: 15pt;
            font-weight: 700;
            color: #0f2347;
            text-align: right;
        }

        /* ── Back Page (Reverso) ── */
        .english-sheet-back {
            padding: 14mm 16mm 14mm 16mm;
            justify-content: center;
            background: #ffffff;
        }

        .english-back-grid {
            position: relative;
            z-index: 5;
            display: flex;
            align-items: center;
            justify-content: space-between;
            width: 100%;
            height: 100%;
            gap: 12mm;
        }

        .english-qr-column {
            width: 44mm;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .english-qr-card {
            border: 1.5px solid #000000;
            padding: 3mm;
            background: #ffffff;
            text-align: center;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            width: 44mm;
            box-sizing: border-box;
        }

        .english-qr-svg-wrapper svg {
            width: 36mm;
            height: 36mm;
            display: block;
            margin: 0 auto;
        }

        .english-qr-code-text {
            font-family: 'Inter', monospace;
            font-size: 7.5pt;
            font-weight: 800;
            color: #000000;
            margin-top: 2mm;
            letter-spacing: 0.5px;
        }

        .english-qr-caption {
            font-family: 'Montserrat', sans-serif;
            font-size: 6pt;
            font-weight: 800;
            color: #475569;
            letter-spacing: 1px;
            margin-top: 1mm;
            text-transform: uppercase;
        }

        .english-table-column {
            position: relative;
            flex: 1;
            height: 100%;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
        }

        .english-table-watermark {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 140mm;
            height: 140mm;
            opacity: 0.16;
            pointer-events: none;
            z-index: 1;
            object-fit: contain;
        }

        .english-academic-table {
            position: relative;
            z-index: 2;
            width: 100%;
            border-collapse: collapse;
            border: 1.5px solid #000000;
            background: transparent;
        }

        .english-academic-table th,
        .english-academic-table td {
            border: 1px solid #000000;
            padding: 2.2mm 2.8mm;
        }

        .english-academic-table thead th {
            font-family: 'Montserrat', sans-serif;
            font-size: 8.5pt;
            font-weight: 800;
            color: #000000;
            text-align: center;
            vertical-align: middle;
            background: rgba(255, 255, 255, 0.40);
            line-height: 1.25;
            text-transform: uppercase;
        }

        .english-academic-table tbody td {
            background: rgba(255, 255, 255, 0.30);
        }

        .english-academic-table .col-modulos {
            width: 48%;
        }

        .english-academic-table .col-creditos {
            width: 12%;
        }

        .english-academic-table .col-calificacion {
            width: 22%;
        }

        .english-academic-table .col-sub-numero {
            width: 10%;
        }

        .english-academic-table .col-sub-letras {
            width: 12%;
        }

        .english-academic-table .col-ano {
            width: 9%;
        }

        .english-academic-table .col-observacion {
            width: 9%;
        }

        .english-academic-table .mod-heading {
            font-family: 'Montserrat', sans-serif;
            font-size: 8.5pt;
            font-weight: 800;
            text-decoration: underline;
            margin-bottom: 1.5mm;
            color: #000000;
        }

        .english-academic-table .mod-items-list {
            list-style: none;
            padding: 0;
            margin: 0;
            font-family: 'Inter', sans-serif;
            font-size: 7.2pt;
            line-height: 1.34;
            color: #000000;
            font-weight: 500;
        }

        .english-academic-table .mod-items-list li {
            margin-bottom: 0.3mm;
            display: flex;
            align-items: baseline;
            gap: 1.5mm;
        }

        .english-academic-table .chk-mark {
            font-weight: 800;
            font-size: 8pt;
            color: #000000;
        }

        .english-academic-table .cell-center {
            text-align: center;
            vertical-align: middle;
            font-family: 'Inter', sans-serif;
            font-size: 8.5pt;
            color: #000000;
        }

        /* ── Print Media Optimization ── */
        @media print {
            @page {
                size: A4 landscape;
                margin: 0;
            }

            html,
            body {
                width: 297mm;
                margin: 0 !important;
                padding: 0 !important;
                background: #ffffff !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            .no-print,
            .toolbar {
                display: none !important;
            }

            .stage {
                padding: 0 !important;
                margin: 0 !important;
                width: 297mm !important;
                display: block !important;
                min-height: auto !important;
                gap: 0 !important;
            }

            .certificate-sheet {
                box-shadow: none !important;
                border: none !important;
                margin: 0 !important;
                width: 297mm !important;
                height: 210mm !important;
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }

            .page-break {
                page-break-after: always !important;
                break-after: page !important;
            }

            .certificate-sheet:last-child {
                page-break-after: auto !important;
                break-after: auto !important;
            }

            /* Per-face selective printing support */
            body.print-front-only .sheet-reverso {
                display: none !important;
            }

            body.print-front-only .sheet-anverso {
                display: flex !important;
                page-break-after: always !important;
                break-after: page !important;
            }

            body.print-back-only .sheet-anverso {
                display: none !important;
            }

            body.print-back-only .sheet-reverso {
                display: flex !important;
                page-break-after: always !important;
                break-after: page !important;
            }
        }

        /* ── Smart Administrative Office 4.0 Certificate Styles ── */
        .smart-sheet {
            width: 297mm;
            height: 210mm;
            position: relative;
            background: #ffffff;
            border: none;
            box-sizing: border-box;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
            padding: 0;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5), 0 0 0 1px rgba(255, 255, 255, 0.05);
        }

        @media print {
            .smart-sheet {
                box-shadow: none !important;
                border: none !important;
            }
        }

        .smart-outer-frame {
            position: absolute;
            top: 4mm;
            left: 4mm;
            right: 4mm;
            bottom: 4mm;
            border: 3.5mm solid #16395b;
            pointer-events: none;
            z-index: 4;
            box-sizing: border-box;
        }

        .smart-inner-border {
            position: absolute;
            top: 9.5mm;
            left: 9.5mm;
            right: 9.5mm;
            bottom: 9.5mm;
            border: 2px solid #cda043;
            border-radius: 0;
            pointer-events: none;
            z-index: 10;
            box-sizing: border-box;
        }

        .smart-watermark {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 145mm;
            height: 145mm;
            opacity: 0.10;
            pointer-events: none;
            z-index: 1;
            object-fit: contain;
            filter: grayscale(10%);
        }

        .smart-ribbon {
            position: absolute;
            pointer-events: none;
            z-index: 6;
        }

        .smart-ribbon-tl {
            top: 4mm;
            left: 4mm;
            width: 70mm;
            height: 70mm;
        }

        .smart-ribbon-br {
            bottom: 4mm;
            right: 4mm;
            width: 60mm;
            height: 60mm;
        }

        .smart-logo-left {
            position: absolute;
            top: 11mm;
            left: 12.5mm;
            width: 42mm;
            max-height: 38mm;
            object-fit: contain;
            z-index: 15;
        }

        .smart-logo-right {
            position: absolute;
            top: 11mm;
            right: 12.5mm;
            width: 44mm;
            max-height: 38mm;
            object-fit: contain;
            z-index: 15;
        }

        .smart-header-center {
            position: relative;
            z-index: 12;
            width: 100%;
            text-align: center;
            margin-top: 11mm;
            margin-bottom: 2mm;
            padding: 0 46mm;
            box-sizing: border-box;
        }

        .smart-inst-name {
            font-family: 'Montserrat', Arial, sans-serif;
            font-size: 11.5pt;
            font-weight: 800;
            color: #000000;
            letter-spacing: 0.6px;
            text-transform: uppercase;
            line-height: 1.2;
            margin: 0;
        }

        .smart-inst-quote {
            font-family: 'Cinzel', 'Times New Roman', serif;
            font-size: 23pt;
            font-weight: 900;
            color: #0e4660;
            letter-spacing: 1.2px;
            text-transform: uppercase;
            line-height: 1.15;
            margin: 1.5mm 0 2mm 0;
        }

        .smart-cert-word {
            font-family: 'Cinzel', 'Times New Roman', serif;
            font-size: 33pt;
            font-weight: 900;
            color: #000000;
            letter-spacing: 7px;
            text-transform: uppercase;
            line-height: 1;
            margin: 0;
        }

        .smart-granted-to {
            font-family: 'Times New Roman', Georgia, serif;
            font-size: 13.5pt;
            font-weight: 700;
            font-style: normal;
            color: #000000;
            margin: 2mm 0 1mm 0;
            line-height: 1;
            text-align: center;
        }

        .smart-recipient-wrap {
            position: relative;
            z-index: 12;
            text-align: center;
            margin: 1mm auto 2.5mm auto;
            width: 100%;
        }

        .smart-recipient-name {
            font-family: 'Playfair Display', Georgia, 'Times New Roman', serif;
            font-size: 31pt;
            font-weight: 800;
            font-style: normal;
            color: #091d2f;
            line-height: 1.15;
            letter-spacing: 0.5px;
            margin: 0 auto;
        }

        .smart-flourish-wrap {
            display: flex;
            justify-content: center;
            align-items: center;
            margin-top: 1.5mm;
            width: 100%;
        }

        .smart-flourish {
            width: 246mm;
            height: 9mm;
            display: block;
        }

        .smart-narrative {
            position: relative;
            z-index: 12;
            width: 236mm;
            margin: 0 auto 4mm auto;
            font-family: 'Times New Roman', Georgia, serif;
            font-size: 15pt;
            font-style: normal;
            line-height: 1.7;
            word-spacing: 1.5px;
            color: #000000;
            text-align: justify;
            text-justify: inter-word;
            box-sizing: border-box;
        }

        .smart-narrative strong {
            font-weight: 900;
            color: #000000;
        }

        .smart-bottom-grid {
            top: 3mm;
            position: relative;
            z-index: 50;
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            width: 240mm;
            margin: 0 auto;
            box-sizing: border-box;
        }

        .smart-temario-box {
            top: 10mm;
            position: relative;
            width: 150mm;
            border: 2px solid #cda043;
            border-radius: 6px;
            padding: 5mm 6mm 4mm 6mm;
            box-sizing: border-box;
        }

        .smart-temario-badge {
            position: absolute;
            top: -3.8mm;
            left: 50%;
            transform: translateX(-50%);
            background: linear-gradient(180deg, #f7cb68 0%, #e6a73c 50%, #d89628 100%);
            border: 1.5px solid #a37318;
            border-radius: 9999px;
            padding: 1.5px 24px;
            font-family: 'Montserrat', sans-serif;
            font-size: 15pt;
            font-weight: 900;
            color: #000000;
            letter-spacing: 1px;
            text-transform: uppercase;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.15);
        }

        .smart-temario-list {
            list-style: none;
            margin: 0;
            padding: 0;
            display: flex;
            flex-direction: column;
            gap: 3mm;
        }

        .smart-temario-list li {
            display: flex;
            align-items: flex-start;
            gap: 6px;
            font-family: 'Inter', Arial, sans-serif;
            font-size: 12pt;
            line-height: 1.35;
            color: #000000;
            font-weight: 600;
        }

        .smart-bullet {
            font-size: 11pt;
            line-height: 1;
            color: #000000;
            flex-shrink: 0;
            margin-top: -1px;
        }

        .smart-meta-col {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            justify-content: flex-start;
            gap: 3mm;
            margin-right: 1mm;
            padding-top: 0.5mm;
        }

        .smart-date-place {
            font-family: 'Times New Roman', Georgia, serif;
            font-size: 13.5pt;
            font-weight: 700;
            font-style: normal;
            color: #000000;
            text-align: right;
            white-space: nowrap;
            letter-spacing: 0.2px;
        }

        .smart-qr-block {
            display: flex;
            flex-direction: column;
            align-items: center;
            background: #ffffff;
            padding: 1.5mm;
            border: 1.2px solid #cda043;
            border-radius: 4px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.08);
        }

        .smart-qr-link {
            display: block;
            line-height: 0;
            text-decoration: none;
        }

        .smart-qr-link svg {
            width: 50mm;
            height: 50mm;
            display: block;
        }

        .smart-serial-code {
            margin-top: 1mm;
            font-family: 'Montserrat', monospace, sans-serif;
            font-size: 10pt;
            font-weight: 800;
            color: #111827;
            letter-spacing: 0.5px;
            text-align: center;
        }
    </style>
    @include('admin.certificates.partials.signatures-styles')
</head>

<body class="{{ $faces === 'front' ? 'print-front-only' : ($faces === 'back' ? 'print-back-only' : '') }} {{ !($includeSignatures ?? true) ? 'hide-signatures' : '' }}">

    <!-- Floating Toolbar for Screen View -->
    <header class="toolbar no-print">
        <div class="toolbar-info">
            <span class="toolbar-badge">
                Lote de {{ $certificates->count() }} {{ $certificates->count() === 1 ? 'Certificado' : 'Certificados' }}
            </span>
            <span class="toolbar-code">EXPORTACIÓN MASIVA PDF</span>
        </div>
        <div class="toolbar-actions">
            @if ($certificates->contains(fn ($c) => $c->hasSignatories()))
                <label class="sig-toolbar-toggle no-print" title="Incluir u omitir firmas y sellos oficiales configurados">
                    <input type="checkbox" {{ ($includeSignatures ?? true) ? 'checked' : '' }}
                        onchange="toggleCertSignatures(this.checked)">
                    <span>Firmas y Sellos</span>
                </label>
            @endif
            <div class="view-switch-group no-print">
                <button type="button" class="btn btn-tab {{ $faces === 'all' ? 'active' : '' }}"
                    onclick="switchCertView('all', this)">Ambas Caras</button>
                <button type="button" class="btn btn-tab {{ $faces === 'front' ? 'active' : '' }}"
                    onclick="switchCertView('front', this)">Solo Frente</button>
                <button type="button" class="btn btn-tab {{ $faces === 'back' ? 'active' : '' }}"
                    onclick="switchCertView('back', this)">Solo Reverso</button>
            </div>
            <button type="button" onclick="window.print()" class="btn btn-primary" title="Imprimir o Guardar como PDF">
                <svg width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                    <path d="M2.5 8a.5.5 0 1 0 0-1 .5.5 0 0 0 0 1z" />
                    <path
                        d="M5 1a2 2 0 0 0-2 2v2H2a2 2 0 0 0-2 2v3a2 2 0 0 0 2 2h1v1a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2v-1h1a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-1V3a2 2 0 0 0-2-2H5zM4 3a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2H4V3zm1 5a2 2 0 0 0-2 2v1H2a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h12a1 1 0 0 1 1 1v3a1 1 0 0 1-1 1h-1v-1a2 2 0 0 0-2-2H5zm7 2v3a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-3a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1z" />
                </svg>
                Guardar como PDF / Imprimir
            </button>
            <a href="{{ route('admin.certificates.index') }}" class="btn btn-secondary">
                <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                Volver
            </a>
        </div>
    </header>

    <main class="stage">
        @foreach ($certificates as $index => $certificate)
            @if ($certificate->isBasicEnglish())
                {{-- CERTIFICADO DE INGLÉS A NIVEL BÁSICO: ANVERSO (FRENTE) --}}
                <article class="certificate-sheet english-sheet page-break sheet-anverso"
                    id="sheet-anverso-{{ $certificate->id }}" style="{{ $faces === 'back' ? 'display: none;' : '' }}">
                    <!-- ── Top-Left Flowing Corner Wave SVG ── -->
                    <svg class="english-wave english-wave-tl" viewBox="0 0 520 280" fill="none"
                        preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
                        <defs>
                            <pattern id="dotPatternTL-{{ $certificate->id }}" x="0" y="0" width="8" height="8"
                                patternUnits="userSpaceOnUse">
                                <circle cx="2" cy="2" r="1.2" fill="#2b477d" opacity="0.35" />
                            </pattern>
                            <linearGradient id="engNavyGradTL-{{ $certificate->id }}" x1="0%" y1="0%"
                                x2="100%" y2="100%">
                                <stop offset="0%" stop-color="#0a1832" />
                                <stop offset="50%" stop-color="#122a56" />
                                <stop offset="100%" stop-color="#1b3d7a" />
                            </linearGradient>
                            <linearGradient id="engGoldGradTL-{{ $certificate->id }}" x1="0%" y1="100%"
                                x2="100%" y2="0%">
                                <stop offset="0%" stop-color="#9d741c" />
                                <stop offset="35%" stop-color="#dfb957" />
                                <stop offset="65%" stop-color="#fae79d" />
                                <stop offset="100%" stop-color="#b68926" />
                            </linearGradient>
                            <linearGradient id="engRoyalGradTL-{{ $certificate->id }}" x1="0%" y1="0%"
                                x2="100%" y2="100%">
                                <stop offset="0%" stop-color="#1a3d78" />
                                <stop offset="100%" stop-color="#2c5aa0" />
                            </linearGradient>
                        </defs>
                        <!-- Outer large deep navy wave -->
                        <path d="M0,0 L340,0 C280,95 200,180 0,225 Z"
                            fill="url(#engNavyGradTL-{{ $certificate->id }})" />
                        <path d="M0,0 L340,0 C280,95 200,180 0,225 Z"
                            fill="url(#dotPatternTL-{{ $certificate->id }})" />
                        <!-- First gold ribbon stripe -->
                        <path d="M0,185 C190,150 285,75 350,0 L370,0 C305,85 205,165 0,205 Z"
                            fill="url(#engGoldGradTL-{{ $certificate->id }})" />
                        <!-- Inner royal navy wave -->
                        <path d="M0,0 L195,0 C130,75 75,120 0,155 Z"
                            fill="url(#engRoyalGradTL-{{ $certificate->id }})" />
                        <!-- Second gold contour line -->
                        <path d="M0,155 C70,118 122,75 190,0 L200,0 C132,80 77,122 0,162 Z"
                            fill="url(#engGoldGradTL-{{ $certificate->id }})" />
                        <!-- Accent swoosh extending outward -->
                        <path d="M0,225 C170,190 300,105 445,0 L465,0 C310,115 180,205 0,245 Z"
                            fill="url(#engNavyGradTL-{{ $certificate->id }})" />
                        <path d="M0,245 C180,205 320,110 475,0 L490,0 C325,120 190,220 0,265 Z"
                            fill="url(#engGoldGradTL-{{ $certificate->id }})" />
                    </svg>

                    <!-- ── Bottom-Right Flowing Corner Wave SVG ── -->
                    <svg class="english-wave english-wave-br" viewBox="0 0 520 280" fill="none"
                        preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
                        <defs>
                            <pattern id="dotPatternBR-{{ $certificate->id }}" x="0" y="0" width="8"
                                height="8" patternUnits="userSpaceOnUse">
                                <circle cx="2" cy="2" r="1.2" fill="#2b477d" opacity="0.35" />
                            </pattern>
                            <linearGradient id="engNavyGradBR-{{ $certificate->id }}" x1="100%" y1="100%"
                                x2="0%" y2="0%">
                                <stop offset="0%" stop-color="#0a1832" />
                                <stop offset="50%" stop-color="#122a56" />
                                <stop offset="100%" stop-color="#1b3d7a" />
                            </linearGradient>
                            <linearGradient id="engGoldGradBR-{{ $certificate->id }}" x1="100%" y1="0%"
                                x2="0%" y2="100%">
                                <stop offset="0%" stop-color="#9d741c" />
                                <stop offset="35%" stop-color="#dfb957" />
                                <stop offset="65%" stop-color="#fae79d" />
                                <stop offset="100%" stop-color="#b68926" />
                            </linearGradient>
                            <linearGradient id="engRoyalGradBR-{{ $certificate->id }}" x1="100%" y1="100%"
                                x2="0%" y2="0%">
                                <stop offset="0%" stop-color="#1a3d78" />
                                <stop offset="100%" stop-color="#2c5aa0" />
                            </linearGradient>
                        </defs>
                        <!-- Outer deep navy wave from bottom-right -->
                        <path d="M520,280 L180,280 C240,185 320,100 520,55 Z"
                            fill="url(#engNavyGradBR-{{ $certificate->id }})" />
                        <path d="M520,280 L180,280 C240,185 320,100 520,55 Z"
                            fill="url(#dotPatternBR-{{ $certificate->id }})" />
                        <!-- Gold ribbon stripe -->
                        <path d="M520,95 C330,130 235,205 170,280 L150,280 C215,195 315,115 520,75 Z"
                            fill="url(#engGoldGradBR-{{ $certificate->id }})" />
                        <!-- Inner royal navy wave -->
                        <path d="M520,280 L325,280 C390,205 445,160 520,125 Z"
                            fill="url(#engRoyalGradBR-{{ $certificate->id }})" />
                        <!-- Gold contour ribbon -->
                        <path d="M520,125 C450,162 398,205 330,280 L320,280 C388,200 443,158 520,118 Z"
                            fill="url(#engGoldGradBR-{{ $certificate->id }})" />
                        <!-- Outer extending swoosh -->
                        <path d="M520,55 C350,90 220,175 75,280 L55,280 C210,165 340,75 520,35 Z"
                            fill="url(#engNavyGradBR-{{ $certificate->id }})" />
                        <path d="M520,35 C340,75 200,170 45,280 L30,280 C195,160 330,60 520,15 Z"
                            fill="url(#engGoldGradBR-{{ $certificate->id }})" />
                    </svg>

                    <!-- ── Center Institutional Logo Watermark ── -->
                    <img src="{{ $logoSrc }}" alt="Marca de agua institucional"
                        class="english-watermark english-front-watermark">

                    <!-- ── Top-Right Institutional Crest / Shield ── -->
                    <div class="english-header-logo-container">
                        <img src="{{ $logoSrc }}" alt="Logo IESTP FVC" class="english-top-logo">
                    </div>

                    <!-- ── Mid-Left Metallic Golden Rosette / Seal with Ribbons ── -->
                    <div class="english-rosette-container">
                        <svg class="english-rosette-svg" viewBox="0 0 160 210" fill="none"
                            xmlns="http://www.w3.org/2000/svg">
                            <defs>
                                <linearGradient id="ribbonGoldGrad1-{{ $certificate->id }}" x1="0%"
                                    y1="0%" x2="100%" y2="100%">
                                    <stop offset="0%" stop-color="#dfb957" />
                                    <stop offset="50%" stop-color="#b88924" />
                                    <stop offset="100%" stop-color="#80590c" />
                                </linearGradient>
                                <linearGradient id="ribbonGoldGrad2-{{ $certificate->id }}" x1="100%"
                                    y1="0%" x2="0%" y2="100%">
                                    <stop offset="0%" stop-color="#f5e197" />
                                    <stop offset="50%" stop-color="#c99e3a" />
                                    <stop offset="100%" stop-color="#8a610f" />
                                </linearGradient>
                                <radialGradient id="medalRadial-{{ $certificate->id }}" cx="38%"
                                    cy="32%" r="65%">
                                    <stop offset="0%" stop-color="#fffbe8" />
                                    <stop offset="25%" stop-color="#f7e4a3" />
                                    <stop offset="55%" stop-color="#d4aa3b" />
                                    <stop offset="85%" stop-color="#a47519" />
                                    <stop offset="100%" stop-color="#6e4c08" />
                                </radialGradient>
                                <radialGradient id="innerMedalRadial-{{ $certificate->id }}" cx="45%"
                                    cy="40%" r="55%">
                                    <stop offset="0%" stop-color="#fff8db" />
                                    <stop offset="40%" stop-color="#e8c25f" />
                                    <stop offset="80%" stop-color="#b8871f" />
                                    <stop offset="100%" stop-color="#825a0a" />
                                </radialGradient>
                            </defs>
                            <!-- Ribbon Tails (Left) -->
                            <polygon points="52,110 32,195 56,182 80,195 68,110"
                                fill="url(#ribbonGoldGrad1-{{ $certificate->id }})" />
                            <!-- Ribbon Tails (Right) -->
                            <polygon points="92,110 80,195 104,182 128,195 108,110"
                                fill="url(#ribbonGoldGrad2-{{ $certificate->id }})" />

                            <!-- Rosette Star / Serrated Polygon (24 points) -->
                            <g transform="translate(80, 75)">
                                <path
                                    d="M0,-65 L8,-58 L18,-63 L24,-53 L35,-56 L38,-44 L50,-44 L50,-31 L60,-28 L57,-15 L65,-10 L58,3 L63,14 L53,19 L56,31 L44,34 L44,46 L31,46 L28,56 L15,53 L10,61 L-3,54 L-14,59 L-19,49 L-31,52 L-34,40 L-46,40 L-46,27 L-56,24 L-53,11 L-61,6 L-54,-7 L-59,-18 L-49,-23 L-52,-35 L-40,-38 L-40,-50 L-27,-50 L-24,-60 L-11,-57 L-6,-65 Z"
                                    fill="url(#medalRadial-{{ $certificate->id }})" />
                                <circle cx="0" cy="0" r="46"
                                    fill="url(#innerMedalRadial-{{ $certificate->id }})" />
                                <circle cx="0" cy="0" r="41" fill="none" stroke="#714e08"
                                    stroke-width="1.8" stroke-dasharray="3,2" />
                                <circle cx="0" cy="0" r="37" fill="#0d254c" />
                                <text x="0" y="-12" text-anchor="middle" font-family="'Cinzel', serif"
                                    font-weight="800" font-size="8.5" fill="#f8e59e"
                                    letter-spacing="1.5">NIVEL</text>
                                <text x="0" y="3" text-anchor="middle" font-family="'Montserrat', sans-serif"
                                    font-weight="900" font-size="12" fill="#ffffff" letter-spacing="2">BÁSICO</text>
                                <text x="0" y="15" text-anchor="middle" font-family="'Cinzel', serif"
                                    font-weight="700" font-size="6.5" fill="#f5db8b"
                                    letter-spacing="1">OFICIAL</text>
                                <circle cx="0" cy="23" r="2" fill="#e9c35b" />
                            </g>
                        </svg>
                    </div>

                    <!-- ── Main Typography Area ── -->
                    <div class="english-content-container">
                        <h1 class="english-main-title">CERTIFICADO</h1>
                        <p class="english-cert-granted">OTORGADO A:</p>
                        <h2 class="english-recipient-name">
                            {{ mb_strtoupper($certificate->user->names ?? 'ESTUDIANTE REGISTRADO', 'UTF-8') }}
                        </h2>
                        <p class="english-intro-text">
                            Por haber culminado y aprobado satisfactoriamente el curso extracurricular de:
                        </p>
                        <h3 class="english-course-title">
                            {{ mb_strtoupper($certificate->course?->name ?? 'INGLÉS A NIVEL BÁSICO', 'UTF-8') }}
                        </h3>
                        <div class="english-narrative-box">
                            <p class="english-narrative-line">
                                Desarrollado del {{ $certificate->formatted_date_range }}, con una duración de
                                {{ $certificate->duration ?? '120 Horas Académicas y 04 Créditos' }}.
                            </p>
                            <p class="english-narrative-line english-closing">
                                En fe de lo cual se expide el presente certificado para los fines pertinentes.
                            </p>
                        </div>
                        @php
                            $issueDateObj = $certificate->issue_date
                                ? \Carbon\Carbon::parse($certificate->issue_date)
                                : null;
                            $mesesCap = [
                                1 => 'Enero',
                                2 => 'Febrero',
                                3 => 'Marzo',
                                4 => 'Abril',
                                5 => 'Mayo',
                                6 => 'Junio',
                                7 => 'Julio',
                                8 => 'Agosto',
                                9 => 'Setiembre',
                                10 => 'Octubre',
                                11 => 'Noviembre',
                                12 => 'Diciembre',
                            ];
                            $issueDay = $issueDateObj ? $issueDateObj->day : '29';
                            $issueMonth = $issueDateObj
                                ? $mesesCap[$issueDateObj->month] ?? $issueDateObj->format('F')
                                : 'Diciembre';
                            $issueYear = $issueDateObj ? $issueDateObj->year : '2025';
                            $issueCity = $certificate->city ?: 'Uchiza';
                        @endphp
                        <div class="english-date-location">
                            {{ $issueCity }} {{ $issueDay }} de {{ $issueMonth }} del {{ $issueYear }}
                        </div>
                        <div class="english-signatures-slot">
                            @include('admin.certificates.partials.signatures', ['certificate' => $certificate, 'includeSignatures' => $includeSignatures ?? true])
                        </div>
                    </div>
                </article>

                {{-- CERTIFICADO DE INGLÉS A NIVEL BÁSICO: REVERSO (CALIFICACIONES & QR) --}}
                <article class="certificate-sheet english-sheet english-sheet-back page-break sheet-reverso"
                    id="sheet-reverso-{{ $certificate->id }}"
                    style="{{ $faces === 'front' ? 'display: none;' : '' }}">

                    <!-- ── Back Grid: Left QR & Right Academic Table ── -->
                    <div class="english-back-grid">

                        <!-- Left Column: Official Verification QR Code -->
                        <div class="english-qr-column">
                            <div class="english-qr-card">
                                <a href="{{ $certificate->validation_url }}" target="_blank"
                                    class="english-qr-svg-wrapper block"
                                    style="text-decoration: none; color: inherit;"
                                    title="Escanear o hacer clic para verificar certificado">
                                    {!! $certificate->qr_code_svg !!}
                                </a>
                                <div class="english-qr-code-text">{{ $certificate->certificate_code }}</div>
                                <div class="english-qr-caption">ESCANEAR PARA VALIDAR</div>
                            </div>
                        </div>

                        <!-- Right Column: Academic Evaluation & Syllabus Table -->
                        <div class="english-table-column">
                            <!-- Institutional Shield Watermark Behind Table -->
                            <img src="{{ $logoSrc }}" alt="Marca de agua institucional"
                                class="english-table-watermark">

                            <!-- The Academic Official Evaluation Matrix -->
                            <table class="english-academic-table">
                                <thead>
                                    <tr>
                                        <th rowspan="2" class="col-modulos">MÓDULOS</th>
                                        <th rowspan="2" class="col-creditos">CRÉDITOS</th>
                                        <th colspan="2" class="col-calificacion">CALIFICACIÓN</th>
                                        <th rowspan="2" class="col-ano">AÑO</th>
                                        <th rowspan="2" class="col-observacion">OBSERVACIÓN</th>
                                    </tr>
                                    <tr>
                                        <th class="col-sub-numero">N°</th>
                                        <th class="col-sub-letras">LETRAS</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @php
                                        $allModules = $certificate->course?->modules ?? collect([]);
                                        $detailsMap = $certificate->details->keyBy('module_id');
                                        $evalYear = $certificate->issue_date
                                            ? \Carbon\Carbon::parse($certificate->issue_date)->year
                                            : '2025';
                                    @endphp
                                    @forelse($allModules as $mod)
                                        @php
                                            $detail = $detailsMap->get($mod->id);
                                            $scoreNum = $detail?->score ?? 16;
                                            $scoreLetras =
                                                $detail?->score_letters ??
                                                ($scoreNum == 16 ? 'Dieciséis' : (string) $scoreNum);
                                            $credits = $mod->credits ?? 1;
                                            $itineraries = $mod->itineraries ?? collect([]);
                                        @endphp
                                        <tr>
                                            <td class="col-modulos">
                                                <div class="mod-heading">{{ mb_strtoupper($mod->name, 'UTF-8') }}
                                                </div>
                                                @if ($itineraries->isNotEmpty())
                                                    <ul class="mod-items-list">
                                                        @foreach ($itineraries as $it)
                                                            <li>
                                                                <span class="chk-mark">✓</span>
                                                                <span>{{ $it->name }}</span>
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                @endif
                                            </td>
                                            <td class="col-creditos cell-center" style="font-weight: 700;">
                                                {{ str_pad($credits, 2, '0', STR_PAD_LEFT) }}
                                            </td>
                                            <td class="col-sub-numero cell-center" style="font-weight: 700;">
                                                {{ str_pad($scoreNum, 2, '0', STR_PAD_LEFT) }}
                                            </td>
                                            <td class="col-sub-letras cell-center">
                                                {{ $scoreLetras }}
                                            </td>
                                            <td class="col-ano cell-center">
                                                {{ $evalYear }}
                                            </td>
                                            <td class="col-observacion cell-center">
                                                APROBADO
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="cell-center"
                                                style="padding: 10mm; font-style: italic;">
                                                Detalles académicos registrados en el sistema oficial del IESTP
                                                Francisco Vigo Caballero.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </article>
            @elseif ($certificate->isSmartOffice())
                {{-- CERTIFICADO OFICINA ADMINISTRATIVA INTELIGENTE 4.0 --}}
                <article class="certificate-sheet smart-sheet page-break {{ $certificate->hasSignatories() ? 'smart-sheet--with-signatures' : '' }} sheet-anverso"
                    id="sheet-smart-{{ $certificate->id }}" style="{{ $faces === 'back' ? 'display: none;' : '' }}">
                    <!-- ── Outer Navy Frame ── -->
                    <div class="smart-outer-frame"></div>
                    <!-- ── Inner Gold Border ── -->
                    <div class="smart-inner-border"></div>
                    <!-- ── Centered Watermark Shield ── -->
                    <img src="{{ $logoSrc }}" alt="Marca de agua institucional" class="smart-watermark">
                    <!-- ── Institutional & Program Logos ── -->
                    <img src="{{ $logoSrc }}" alt="IESTP Francisco Vigo Caballero" class="smart-logo-left">
                    <img src="{{ $certificate->program_logo_src }}" alt="Asistencia Administrativa"
                        class="smart-logo-right"
                        onerror="if(!this.dataset.tried){this.dataset.tried=1;this.src='{{ asset('storage/programs/vgCgVP6hhWcjXnlmTeI8KOJvhaKDkrBBqmJqzEux.png') }}';}">
                    <!-- ── Header Section ── -->
                    <header class="smart-header-center">
                        <h3 class="smart-inst-name">INSTITUTO DE EDUCACIÓN SUPERIOR TECNOLÓGICO PÚBLICO</h3>
                        <h1 class="smart-inst-quote">“FRANCISCO VIGO CABALLERO”</h1>
                        <h2 class="smart-cert-word">CERTIFICADO</h2>
                        <p class="smart-granted-to">Otorgado a:</p>
                    </header>
                    <!-- ── Recipient Name & Gold Ornate Flourish ── -->
                    <div class="smart-recipient-wrap">
                        <div class="smart-recipient-name">
                            {{ mb_convert_case($certificate->user->names ?? 'Estudiante Registrado', MB_CASE_TITLE, 'UTF-8') }}
                        </div>
                        <div class="smart-flourish-wrap">
                            <svg class="smart-flourish" viewBox="0 0 950 36" fill="none"
                                xmlns="http://www.w3.org/2000/svg">
                                <!-- Center diamonds -->
                                <polygon points="475,8 485,18 475,28 465,18" fill="#cda043" />
                                <polygon points="458,13 463,18 458,23 453,18" fill="#cda043" />
                                <polygon points="492,13 497,18 492,23 487,18" fill="#cda043" />
                                <!-- Left and right gold bars -->
                                <path d="M 125,18 L 445,18" stroke="#cda043" stroke-width="4.5"
                                    stroke-linecap="round" />
                                <path d="M 505,18 L 825,18" stroke="#cda043" stroke-width="4.5"
                                    stroke-linecap="round" />
                                <!-- Left finial -->
                                <g id="smart-finial-bulk">
                                    <!-- Curled scrolls -->
                                    <path d="M 112,18 C 112,8 98,3 90,9 C 83,14 89,21 95,19 C 100,17 98,12 94,12"
                                        stroke="#cda043" stroke-width="2.5" fill="none" stroke-linecap="round" />
                                    <path d="M 112,18 C 112,28 98,33 90,27 C 83,22 89,15 95,17 C 100,19 98,24 94,24"
                                        stroke="#cda043" stroke-width="2.5" fill="none" stroke-linecap="round" />
                                    <circle cx="102" cy="18" r="3.5" fill="#cda043" />
                                    <!-- Center pointed leaf with slit -->
                                    <path d="M 95,18 C 75,12 55,13 38,18 C 55,23 75,24 95,18 Z" fill="#cda043" />
                                    <path d="M 55,18 L 78,18" stroke="#ffffff" stroke-width="2"
                                        stroke-linecap="round" />

                                    <!-- Upper and lower leaves -->
                                    <path d="M 88,16 C 76,8 62,2 54,8 C 49,12 56,17 74,18 Z" fill="#cda043" />
                                    <path d="M 65,10 C 62,12 66,15 72,16" stroke="#ffffff" stroke-width="1.2"
                                        fill="none" stroke-linecap="round" />

                                    <path d="M 88,20 C 76,28 62,34 54,28 C 49,24 56,19 74,18 Z" fill="#cda043" />
                                    <path d="M 65,26 C 62,24 66,21 72,20" stroke="#ffffff" stroke-width="1.2"
                                        fill="none" stroke-linecap="round" />
                                </g>
                                <!-- Right finial (mirror) -->
                                <use href="#smart-finial-bulk" transform="translate(950, 0) scale(-1, 1)" />
                            </svg>
                        </div>
                    </div>
                    <!-- ── Narrative Paragraph ── -->
                    <div class="smart-narrative">
                        Por haber participado en la calidad de
                        <strong>{{ mb_strtoupper($certificate->participation_type ?: 'PONENTE', 'UTF-8') }}</strong>
                        exitosamente en la capacitación
                        <strong>{{ mb_strtoupper($certificate->description ?: $certificate->course?->name ?? 'OFICINA ADMINISTRATIVA INTELIGENTE 4.0', 'UTF-8') }}</strong>
                        por {{ $certificate->event_name ?: 'Semana Técnica' }} del IESTP “Francisco Vigo Caballero”,
                        desarrollado {{ $certificate->formatted_date_range }}, con una duración de
                        <strong>{{ $certificate->clean_duration }}</strong>.
                    </div>
                    <!-- ── Bottom Grid: Temario Card & Date / Verification QR ── -->
                    <div class="smart-bottom-grid">
                        <!-- Left: Golden Framed Temario Card -->
                        <div class="smart-temario-box">
                            <div class="smart-temario-badge">TEMARIO</div>
                            <ul class="smart-temario-list">
                                @foreach ($certificate->smart_office_topics as $topic)
                                    <li>
                                        <span class="smart-bullet">•</span>
                                        <span>{{ $topic }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                        <!-- Right: Date and Verification QR Code Block -->
                        <div class="smart-meta-col">
                            <div class="smart-date-place">
                                {{ $certificate->smart_office_issue_date }}
                            </div>
                            <div class="smart-qr-block">
                                <a href="{{ $certificate->direct_validation_url }}" target="_blank"
                                    class="smart-qr-link" title="Escanear con cámara para validar certificado">
                                    {!! $certificate->smart_qr_code_svg !!}
                                </a>
                                <span
                                    class="smart-serial-code">{{ $certificate->code ?: $certificate->certificate_code }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="smart-signatures-slot">
                        @include('admin.certificates.partials.signatures', ['certificate' => $certificate, 'includeSignatures' => $includeSignatures ?? true])
                    </div>
                </article>
            @else
                {{-- FORMATO ESTÁNDAR: CAPACITACIÓN / SEMANA TÉCNICA / MODULAR --}}
                <article class="certificate-sheet page-break sheet-anverso" id="sheet-anverso-{{ $certificate->id }}"
                    style="{{ $faces === 'back' ? 'display: none;' : '' }}">
                    <!-- ── Top-Right Geometric Ribbon Accent ── -->
                    <svg class="ribbon-svg ribbon-top-right" viewBox="0 0 320 240" fill="none"
                        preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
                        <defs>
                            <linearGradient id="goldGradientTop-{{ $certificate->id }}" x1="0%"
                                y1="100%" x2="100%" y2="0%">
                                <stop offset="0%" stop-color="#dfbc69" />
                                <stop offset="30%" stop-color="#f5e197" />
                                <stop offset="60%" stop-color="#c99e3a" />
                                <stop offset="100%" stop-color="#a17a1e" />
                            </linearGradient>
                        </defs>
                        <polygon points="120,0 320,180 320,240 60,0"
                            fill="url(#goldGradientTop-{{ $certificate->id }})" />
                        <polygon points="190,0 320,0 320,130" fill="#0f1115" />
                    </svg>
                    <!-- ── Bottom-Left Geometric Ribbon Accent ── -->
                    <svg class="ribbon-svg ribbon-bottom-left" viewBox="0 0 320 240" fill="none"
                        preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
                        <defs>
                            <linearGradient id="goldGradientBottom-{{ $certificate->id }}" x1="100%"
                                y1="0%" x2="0%" y2="100%">
                                <stop offset="0%" stop-color="#dfbc69" />
                                <stop offset="30%" stop-color="#f5e197" />
                                <stop offset="60%" stop-color="#c99e3a" />
                                <stop offset="100%" stop-color="#a17a1e" />
                            </linearGradient>
                        </defs>
                        <polygon points="0,50 220,240 140,240 0,110"
                            fill="url(#goldGradientBottom-{{ $certificate->id }})" />
                        <polygon points="0,130 0,240 120,240" fill="#0f1115" />
                    </svg>
                    <!-- ── Centered Watermark Shield ── -->
                    <img src="{{ $logoSrc }}" alt="Marca de agua institucional" class="watermark">
                    <!-- ── Header Section ── -->
                    <header class="cert-header">
                        <img src="{{ $logoSrc }}" alt="Logo IESTP FVC" class="cert-logo">
                        <div class="cert-institution-titles">
                            <p class="inst-title-1">INSTITUTO DE EDUCACIÓN SUPERIOR TECNOLÓGICO PÚBLICO</p>
                            <h2 class="inst-title-2">“FRANCISCO VIGO CABALLERO”</h2>
                            <div class="inst-subtitle-row">
                                <span class="inst-program-title">
                                    PROGRAMA DE ESTUDIOS DE
                                    {{ mb_strtoupper($certificate->effective_study_program?->name ?? 'ADMINISTRACIÓN DE REDES Y COMUNICACIONES', 'UTF-8') }}
                                </span>
                                <span class="inst-city-calligraphy">Uchiza</span>
                            </div>
                        </div>
                    </header>
                    <!-- ── Title ── -->
                    <div class="cert-main-title">
                        <h1>{{ $certificate->isTraining() ? 'CERTIFICADO' : 'CERTIFICADO MODULAR' }}</h1>
                    </div>
                    <!-- ── Body Area: Narrative & Temario ── -->
                    <div class="cert-body-grid">
                        <!-- Left Narrative Column -->
                        <div class="narrative-col">
                            <p class="granted-to-label">Otorgado a:</p>
                            <div class="recipient-box">
                                <div class="recipient-name">
                                    {{ mb_strtoupper($certificate->user->names ?? 'ESTUDIANTE REGISTRADO', 'UTF-8') }}
                                </div>
                            </div>
                            @if ($certificate->isTraining())
                                <p class="narrative-paragraph">
                                    Por su participación en la calidad de
                                    <strong>{{ mb_strtoupper($certificate->participation_type ?? 'ASISTENTE', 'UTF-8') }}</strong>
                                    en el curso de capacitación en
                                    “<strong>{{ $certificate->description ?: $certificate->course->name ?? 'Tecnologías de Información y Comunicación' }}</strong>”;
                                    organizado por el Programa de Estudios de
                                    {{ $certificate->effective_study_program?->name ?? 'Administración de Redes y Comunicaciones' }}
                                    del
                                    {{ $certificate->institution_name ?? 'Instituto de Educación Superior Tecnológico Público “Francisco Vigo Caballero”' }}
                                    de Uchiza, con motivo de celebrarse la
                                    {{ $certificate->event_name ?? ($certificate->course?->event_name ?? 'Semana Técnica 2026') }},
                                    realizado {{ $certificate->formatted_date_range }}, con una duración de
                                    {{ $certificate->duration ?? '90 horas pedagógicas' }}.
                                </p>
                            @else
                                <p class="narrative-paragraph">
                                    Por haber aprobado satisfactoriamente los módulos técnico-profesionales
                                    correspondientes
                                    al plan curricular de <strong>{{ $certificate->course->name }}</strong>, en el
                                    Programa
                                    de Estudios de
                                    {{ $certificate->effective_study_program?->name ?? 'Administración de Redes y Comunicaciones' }}
                                    del
                                    {{ $certificate->institution_name ?? 'Instituto de Educación Superior Tecnológico Público “Francisco Vigo Caballero”' }}
                                    de Uchiza, realizado {{ $certificate->formatted_date_range }}, con una duración de
                                    {{ $certificate->duration ?? 'Horas pedagógicas curriculares' }}.
                                </p>
                                <table class="modular-table">
                                    <thead>
                                        <tr>
                                            <th>Módulo Formativo</th>
                                            <th style="width: 70px; text-align: center;">Créditos</th>
                                            <th style="width: 70px; text-align: center;">Nota</th>
                                            <th style="width: 90px; text-align: center;">Condición</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($certificate->details as $det)
                                            <tr>
                                                <td>{{ $det->title }}</td>
                                                <td style="text-align: center;">{{ $det->module?->credits ?? '3' }}
                                                </td>
                                                <td style="text-align: center; font-weight: bold;">
                                                    {{ $det->score ?? '16' }}</td>
                                                <td style="text-align: center; color: #166534; font-weight: bold;">
                                                    Aprobado</td>
                                            </tr>
                                        @empty
                                            @foreach ($certificate->course?->modules ?? [] as $mod)
                                                <tr>
                                                    <td>{{ $mod->name }}</td>
                                                    <td style="text-align: center;">{{ $mod->credits ?? '3' }}</td>
                                                    <td style="text-align: center; font-weight: bold;">16</td>
                                                    <td style="text-align: center; color: #166534; font-weight: bold;">
                                                        Aprobado</td>
                                                </tr>
                                            @endforeach
                                        @endforelse
                                    </tbody>
                                </table>
                            @endif
                            <div class="narrative-date-location">
                                {{ $certificate->formatted_issue_date }}
                            </div>
                        </div>
                        <!-- Right Temario Column -->
                        <div class="temario-col">
                            <div class="temario-badge">TEMARIO</div>
                            <div class="temario-card">
                                <ul class="temario-list">
                                    @php
                                        $topics = $certificate->topics_list;
                                    @endphp
                                    @forelse($topics as $topic)
                                        <li class="temario-item">
                                            <span class="temario-bullet">•</span>
                                            <span>{{ $topic }}</span>
                                        </li>
                                    @empty
                                    @endforelse
                                </ul>
                            </div>
                        </div>
                    </div>
                    <!-- ── Bottom Area: Signatories, QR in Bottom-Right Corner & Certificate Code ── -->
                    <footer class="cert-bottom-bar">
                        <div class="cert-signatures-slot">
                            @include('admin.certificates.partials.signatures', ['certificate' => $certificate, 'includeSignatures' => $includeSignatures ?? true])
                        </div>
                        <div class="qr-corner-container">
                            <a href="{{ $certificate->validation_url }}" target="_blank"
                                class="qr-svg-wrapper block" style="text-decoration: none; color: inherit;"
                                title="Escanear o hacer clic para verificar certificado">
                                {!! $certificate->qr_code_svg !!}
                            </a>
                            <span class="cert-serial-code">{{ $certificate->certificate_code }}</span>
                        </div>
                    </footer>
                </article>
            @endif
        @endforeach
    </main>
    <script>
        function switchCertView(view, btn) {
            const frontSheets = document.querySelectorAll('.sheet-anverso');
            const backSheets = document.querySelectorAll('.sheet-reverso');
            const btns = document.querySelectorAll('.btn-tab');
            btns.forEach(b => b.classList.remove('active'));
            if (btn) btn.classList.add('active');

            document.body.classList.remove('print-front-only', 'print-back-only');

            if (view === 'front') {
                document.body.classList.add('print-front-only');
                frontSheets.forEach(el => el.style.display = 'flex');
                backSheets.forEach(el => el.style.display = 'none');
            } else if (view === 'back') {
                document.body.classList.add('print-back-only');
                frontSheets.forEach(el => el.style.display = 'none');
                backSheets.forEach(el => el.style.display = 'flex');
            } else {
                frontSheets.forEach(el => el.style.display = 'flex');
                backSheets.forEach(el => el.style.display = 'flex');
            }
        }

        function toggleCertSignatures(include) {
            document.body.classList.toggle('hide-signatures', !include);
            document.querySelectorAll('[data-cert-signatures]').forEach(function (el) {
                el.style.display = include ? 'flex' : 'none';
            });
        }

        @if (!empty($autoPrint))
            window.addEventListener('load', () => {
                setTimeout(() => {
                    window.print();
                }, 500);
            });
        @endif
    </script>
</body>

</html>
