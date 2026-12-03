export function fitSignatureTexts(root = document) {
    if (typeof document === 'undefined' || !root) {
        return;
    }

    root.querySelectorAll('.cert-sig-meta').forEach((meta) => {
        const maxWidth = meta.clientWidth;
        if (!maxWidth) {
            return;
        }

        meta.querySelectorAll('[data-sig-fit]').forEach((span) => {
            span.style.transform = '';
            const naturalWidth = span.scrollWidth;
            if (naturalWidth > maxWidth) {
                const ratio = Math.max(0.55, (maxWidth - 1) / naturalWidth);
                span.style.transform = `scaleX(${ratio.toFixed(4)})`;
            }
        });
    });
}
