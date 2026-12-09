<script setup>
defineProps({
    signatories: {
        type: Array,
        default: () => [],
    },
});
</script>

<template>
    <div class="flex items-end justify-center gap-8">
        <div
            v-for="(sig, idx) in signatories"
            :key="sig.id || sig.role_key || idx"
            class="inline-flex items-end gap-[7px]"
            :class="{ 'flex-row-reverse': sig.seal_position === 'right' }"
        >
            <img
                v-if="sig.seal_src || sig.seal_url"
                :src="sig.seal_src || sig.seal_url"
                :alt="`Sello ${sig.title}`"
                class="w-[96px] h-[96px] object-contain shrink-0 mix-blend-multiply"
            />
            <div class="cert-sig-meta relative border-t-[1.5px] border-dotted border-slate-800 w-[132px] mb-[8px] pt-[2.5px] text-center shrink-0">
                <img
                    v-if="sig.signature_src || sig.signature_url"
                    :src="sig.signature_src || sig.signature_url"
                    :alt="`Firma ${sig.name}`"
                    class="absolute bottom-full left-1/2 -translate-x-1/2 object-contain pointer-events-none mix-blend-multiply"
                    :class="sig.role_key === 'coordinator' ? 'h-[87px] max-w-[82px] -mb-[33px]' : (sig.role_key === 'director' ? 'h-[58px] max-w-[70px] -mb-[3px]' : 'h-[61px] max-w-[82px] -mb-[6.5px]')"
                />
                <div class="flex justify-center w-full overflow-visible font-serif italic font-bold text-[13.5px] leading-[1.08] tracking-tight text-slate-900">
                    <span class="inline-block whitespace-nowrap origin-center" data-sig-fit>{{ sig.name }}</span>
                </div>
                <div class="flex justify-center w-full overflow-visible font-bold text-[9.2px] leading-[1.15] text-slate-900 uppercase mt-[2px]">
                    <span class="inline-block whitespace-nowrap origin-center" data-sig-fit>{{ sig.title }}</span>
                </div>
                <div v-if="sig.institution" class="flex justify-center w-full overflow-visible font-medium text-[9.2px] leading-[1.15] text-slate-900 mt-[1.5px]">
                    <span class="inline-block whitespace-nowrap origin-center" data-sig-fit>{{ sig.institution }}</span>
                </div>
            </div>
        </div>
    </div>
</template>
