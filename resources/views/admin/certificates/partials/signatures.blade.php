@php
    $signatories = $certificate->getSignatoriesData();
@endphp
@if (!empty($signatories))
    <div class="cert-signatures-group {{ count($signatories) > 2 ? 'cert-signatures-group--multi' : '' }}" data-cert-signatures style="{{ !($includeSignatures ?? true) ? 'display: none;' : '' }}">
        @foreach ($signatories as $sig)
            @php
                $sealPosition = ($sig['seal_position'] ?? 'left') === 'right' ? 'right' : 'left';
            @endphp
            <div class="cert-signature-block cert-signature-block--{{ $sig['role_key'] }} cert-signature-block--seal-{{ $sealPosition }}">
                @if (!empty($sig['seal_src']))
                    <img
                        src="{{ $sig['seal_src'] }}"
                        alt="Sello {{ $sig['title'] }}"
                        class="cert-seal-img cert-seal-img--{{ $sig['role_key'] }}"
                    >
                @endif
                <div class="cert-sig-meta">
                    @if (!empty($sig['signature_src']))
                        <img
                            src="{{ $sig['signature_src'] }}"
                            alt="Firma {{ $sig['name'] }}"
                            class="cert-sig-img cert-sig-img--{{ $sig['role_key'] }}"
                        >
                    @endif
                    <div class="cert-sig-line-row cert-sig-name">
                        <span class="cert-sig-fit-text" data-sig-fit>{{ $sig['name'] }}</span>
                    </div>
                    <div class="cert-sig-line-row cert-sig-title">
                        <span class="cert-sig-fit-text" data-sig-fit>{{ $sig['title'] }}</span>
                    </div>
                    @if (!empty($sig['institution']))
                        <div class="cert-sig-line-row cert-sig-inst">
                            <span class="cert-sig-fit-text" data-sig-fit>{{ $sig['institution'] }}</span>
                        </div>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
    @once
        <script>
            (function () {
                if (window.__certSigTextFitBound) {
                    return;
                }
                window.__certSigTextFitBound = true;

                function fitAllSignatureTexts() {
                    document.querySelectorAll('.cert-sig-meta').forEach(function (meta) {
                        var maxWidth = meta.clientWidth;
                        if (!maxWidth) {
                            return;
                        }
                        meta.querySelectorAll('[data-sig-fit]').forEach(function (span) {
                            span.style.transform = '';
                            var naturalWidth = span.scrollWidth;
                            if (naturalWidth > maxWidth) {
                                var ratio = Math.max(0.55, (maxWidth - 1) / naturalWidth);
                                span.style.transform = 'scaleX(' + ratio.toFixed(4) + ')';
                            }
                        });
                    });
                }

                window.fitCertSignatureTexts = fitAllSignatureTexts;

                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', fitAllSignatureTexts);
                } else {
                    fitAllSignatureTexts();
                }

                if (document.fonts && document.fonts.ready) {
                    document.fonts.ready.then(fitAllSignatureTexts);
                }

                window.addEventListener('beforeprint', fitAllSignatureTexts);
            })();
        </script>
    @endonce
@endif
