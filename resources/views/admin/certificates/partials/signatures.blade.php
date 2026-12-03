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
                    <div class="cert-sig-name">{{ $sig['name'] }}</div>
                    <div class="cert-sig-title">{{ $sig['title'] }}</div>
                    @if (!empty($sig['institution']))
                        <div class="cert-sig-inst">{{ $sig['institution'] }}</div>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
@endif
