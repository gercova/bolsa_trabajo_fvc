<style>
    /* ── Official Signatories & Seals (shared by every certificate template) ── */
    .cert-bottom-bar {
        justify-content: space-between;
        width: 100%;
    }

    .cert-signatures-slot {
        flex: 1;
        min-width: 0;
        padding-left: 22mm;
        padding-right: 6mm;
        display: flex;
        align-items: flex-end;
        justify-content: center;
    }

    .cert-signatures-group {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        width: 100%;
        max-width: 158mm;
        gap: 8mm;
        padding-bottom: 1.5mm;
    }

    .cert-signatures-group--multi {
        max-width: 175mm;
        gap: 4mm;
    }

    .cert-signatures-group--multi .cert-sig-meta {
        width: 29.5mm;
        margin-bottom: 1.2mm;
    }

    .cert-signatures-group--multi .cert-seal-img,
    .cert-signatures-group--multi .cert-seal-img--director,
    .cert-signatures-group--multi .cert-seal-img--coordinator {
        width: 22mm;
        height: 22mm;
    }

    .cert-signatures-group--multi .cert-sig-img {
        height: 15mm;
        max-width: 20mm;
        margin-bottom: -1.8mm;
    }

    .cert-signatures-group--multi .cert-sig-img--director {
        height: 13.3mm;
        max-width: 17mm;
        margin-bottom: -0.8mm;
    }

    .cert-signatures-group--multi .cert-sig-img--coordinator {
        height: 20mm;
        max-width: 19mm;
        margin-bottom: -7.5mm;
    }

    /* ── Signatories on the Basic English certificate (front, bottom-left, clear of the corner wave) ── */
    .english-signatures-slot {
        margin-top: auto;
        margin-left: -16mm;
        margin-bottom: -4mm;
        align-self: flex-start;
        display: flex;
        align-items: flex-end;
        justify-content: flex-start;
        text-align: left;
    }

    .english-signatures-slot .cert-signatures-group {
        width: auto;
        justify-content: flex-start;
    }

    /* ── Signatories on the Smart Administrative Office 4.0 certificate (below the temario, left of the QR) ── */
    .smart-sheet--with-signatures .smart-bottom-grid {
        top: 0;
    }

    .smart-sheet--with-signatures .smart-temario-box {
        top: 4mm;
        padding-top: 4.5mm;
        padding-bottom: 3mm;
    }

    .smart-sheet--with-signatures .smart-temario-list {
        gap: 1.6mm;
    }

    .smart-signatures-slot {
        position: absolute;
        left: 16mm;
        bottom: 11mm;
        width: 190mm;
        z-index: 60;
        display: flex;
        align-items: flex-end;
        justify-content: center;
    }

    .smart-signatures-slot .cert-signatures-group {
        justify-content: space-evenly;
        max-width: 190mm;
        gap: 4mm;
    }

    .smart-signatures-slot .cert-seal-img {
        width: 22mm;
        height: 22mm;
    }

    .smart-signatures-slot .cert-sig-meta {
        width: 33mm;
        margin-bottom: 1.2mm;
    }

    .smart-signatures-slot .cert-sig-img {
        height: 14mm;
        max-width: 20mm;
    }

    .smart-signatures-slot .cert-sig-img--director {
        height: 13.3mm;
        max-width: 17mm;
        margin-bottom: -0.8mm;
    }

    .smart-signatures-slot .cert-sig-img--coordinator {
        height: 20mm;
        max-width: 19mm;
        margin-bottom: -7.5mm;
    }

    body.hide-signatures [data-cert-signatures] {
        display: none !important;
    }

    .cert-signature-block {
        display: inline-flex;
        align-items: flex-end;
        gap: 2mm;
        position: relative;
        flex-shrink: 0;
    }

    .cert-signature-block--seal-right {
        flex-direction: row-reverse;
    }

    .cert-seal-img,
    .cert-seal-img--director,
    .cert-seal-img--coordinator {
        width: 27.5mm;
        height: 27.5mm;
        object-fit: contain;
        flex-shrink: 0;
        margin-bottom: 0;
        mix-blend-mode: multiply;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    .cert-sig-meta {
        position: relative;
        border-top: 1.5px dotted #1e293b;
        width: 37.5mm;
        margin-bottom: 2.2mm;
        padding-top: 0.7mm;
        text-align: center;
        flex-shrink: 0;
    }

    .cert-sig-img {
        position: absolute;
        bottom: 100%;
        left: 50%;
        transform: translateX(-50%);
        width: auto;
        height: 17.5mm;
        max-width: 24mm;
        margin-bottom: -1.8mm;
        object-fit: contain;
        mix-blend-mode: multiply;
        pointer-events: none;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    .cert-sig-img--director {
        height: 16.6mm;
        max-width: 21mm;
        margin-bottom: -0.9mm;
    }

    .cert-sig-img--coordinator {
        height: 25mm;
        max-width: 24mm;
        margin-bottom: -9.5mm;
    }

    .cert-sig-line-row {
        display: flex;
        justify-content: center;
        align-items: baseline;
        width: 100%;
        overflow: visible;
    }

    .cert-sig-fit-text {
        display: inline-block;
        white-space: nowrap;
        transform-origin: center center;
    }

    .cert-sig-name {
        font-family: 'Playfair Display', 'Times New Roman', Georgia, serif;
        font-style: italic;
        font-weight: 700;
        font-size: 10.8pt;
        letter-spacing: -0.25px;
        color: #0f172a;
        line-height: 1.08;
    }

    .cert-sig-title {
        font-family: 'Inter', 'Montserrat', Arial, sans-serif;
        font-weight: 700;
        font-size: 7.4pt;
        letter-spacing: 0.05px;
        color: #0f172a;
        line-height: 1.15;
        text-transform: uppercase;
        margin-top: 0.65mm;
    }

    .cert-sig-inst {
        font-family: 'Inter', 'Montserrat', Arial, sans-serif;
        font-weight: 500;
        font-size: 7.4pt;
        color: #0f172a;
        line-height: 1.15;
        margin-top: 0.45mm;
    }

    .sig-toolbar-toggle {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 6px 12px;
        border-radius: 8px;
        background: rgba(255, 255, 255, 0.1);
        border: 1px solid rgba(255, 255, 255, 0.18);
        color: #f8fafc;
        font-size: 12px;
        font-weight: 600;
        cursor: pointer;
        user-select: none;
        transition: background 0.15s ease;
    }

    .sig-toolbar-toggle:hover {
        background: rgba(255, 255, 255, 0.18);
    }

    .sig-toolbar-toggle input[type="checkbox"] {
        accent-color: #c99e3a;
        width: 14px;
        height: 14px;
        cursor: pointer;
    }
</style>
