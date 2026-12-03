<style>
    /* ── Official Signatories & Seals (Semana Técnica: Redes y Comunicaciones) ── */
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

    body.hide-signatures [data-cert-signatures] {
        display: none !important;
    }

    .cert-signature-block {
        display: inline-flex;
        align-items: flex-end;
        gap: 1.2mm;
        position: relative;
        flex-shrink: 0;
    }

    .cert-seal-img {
        object-fit: contain;
        flex-shrink: 0;
        margin-bottom: -0.5mm;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    .cert-seal-img--director {
        width: 23.5mm;
        height: 23.5mm;
    }

    .cert-seal-img--coordinator {
        width: 25mm;
        height: 25mm;
    }

    .cert-sig-meta {
        position: relative;
        border-top: 1.5px dotted #1e293b;
        width: 46mm;
        padding-top: 1.1mm;
        text-align: center;
        flex-shrink: 0;
    }

    .cert-sig-img {
        position: absolute;
        bottom: 100%;
        left: 50%;
        transform: translateX(-50%);
        width: auto;
        object-fit: contain;
        pointer-events: none;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    .cert-sig-img--director {
        height: 15mm;
        max-width: 36mm;
        margin-bottom: -1.5mm;
    }

    .cert-sig-img--coordinator {
        height: 22mm;
        max-width: 40mm;
        margin-bottom: -5mm;
    }

    .cert-sig-name {
        font-family: 'Cormorant Garamond', 'Playfair Display', Georgia, serif;
        font-style: italic;
        font-weight: 700;
        font-size: 9.5pt;
        color: #0f172a;
        line-height: 1.05;
        white-space: nowrap;
    }

    .cert-sig-title {
        font-family: 'Montserrat', Arial, sans-serif;
        font-weight: 700;
        font-size: 6pt;
        letter-spacing: 0.1px;
        color: #0f172a;
        line-height: 1.2;
        text-transform: uppercase;
        white-space: nowrap;
        margin-top: 0.4mm;
    }

    .cert-sig-inst {
        font-family: 'Montserrat', Arial, sans-serif;
        font-weight: 600;
        font-size: 6pt;
        color: #0f172a;
        line-height: 1.15;
        white-space: nowrap;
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
