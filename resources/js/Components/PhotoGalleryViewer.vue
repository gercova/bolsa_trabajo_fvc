<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    images: {
        type: Array,
        default: () => [],
    },
    altPrefix: {
        type: String,
        default: 'Imagen',
    },
});

const gallery = computed(() => {
    return (props.images || [])
        .map((img) => ({
            id: img.id ?? img.url ?? img.path,
            url: img.url || (img.path ? `/storage/${img.path}` : null),
            is_main: Boolean(img.is_main),
        }))
        .filter((img) => Boolean(img.url));
});

const activeSlide = ref(0);
const isModalOpen = ref(false);
const modalSlide = ref(0);

watch(
    () => gallery.value.length,
    (len) => {
        if (activeSlide.value >= len) {
            activeSlide.value = 0;
        }
        if (modalSlide.value >= len) {
            modalSlide.value = 0;
        }
    }
);

const prevSlide = () => {
    if (gallery.value.length <= 1) return;
    activeSlide.value = (activeSlide.value - 1 + gallery.value.length) % gallery.value.length;
};

const nextSlide = () => {
    if (gallery.value.length <= 1) return;
    activeSlide.value = (activeSlide.value + 1) % gallery.value.length;
};

const openModal = (index = activeSlide.value) => {
    if (gallery.value.length === 0) return;
    modalSlide.value = Math.max(0, Math.min(index, gallery.value.length - 1));
    isModalOpen.value = true;
};

const closeModal = () => {
    isModalOpen.value = false;
};

const prevModalSlide = () => {
    if (gallery.value.length <= 1) return;
    modalSlide.value = (modalSlide.value - 1 + gallery.value.length) % gallery.value.length;
};

const nextModalSlide = () => {
    if (gallery.value.length <= 1) return;
    modalSlide.value = (modalSlide.value + 1) % gallery.value.length;
};

const handleKeyDown = (e) => {
    if (!isModalOpen.value) return;
    if (e.key === 'Escape') {
        closeModal();
    } else if (e.key === 'ArrowLeft') {
        prevModalSlide();
    } else if (e.key === 'ArrowRight') {
        nextModalSlide();
    }
};

watch(isModalOpen, (open) => {
    if (typeof document !== 'undefined') {
        document.body.style.overflow = open ? 'hidden' : '';
    }
});

onMounted(() => {
    window.addEventListener('keydown', handleKeyDown);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeyDown);
    if (typeof document !== 'undefined') {
        document.body.style.overflow = '';
    }
});
</script>

<template>
    <div v-if="gallery.length > 0" class="mb-8">
        <!-- Main Cover / Inline Carousel Frame -->
        <div
            class="relative group rounded-2xl overflow-hidden shadow-lg bg-slate-900 cursor-zoom-in select-none"
            @click="openModal(activeSlide)"
        >
            <div class="relative w-full h-[280px] sm:h-[380px] md:h-[440px]">
                <img
                    :src="gallery[activeSlide]?.url"
                    :alt="`${altPrefix} - Foto ${activeSlide + 1}`"
                    class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-[1.015]"
                />
                <div class="absolute inset-0 bg-gradient-to-t from-black/50 via-transparent to-black/20 pointer-events-none"></div>
            </div>

            <!-- Photo count + Zoom hint -->
            <div class="absolute top-3.5 right-3.5 flex items-center gap-2 z-10">
                <span
                    v-if="gallery.length > 1"
                    class="px-3 py-1 rounded-full bg-black/60 backdrop-blur-md text-white text-xs font-bold tracking-wide"
                >
                    <i class="bi bi-images mr-1"></i>
                    {{ activeSlide + 1 }} / {{ gallery.length }}
                </span>
                <button
                    type="button"
                    @click.stop="openModal(activeSlide)"
                    class="w-9 h-9 rounded-full bg-black/60 hover:bg-black/80 backdrop-blur-md text-white flex items-center justify-center transition-colors cursor-pointer"
                    title="Ampliar imagen"
                    aria-label="Ampliar imagen"
                >
                    <i class="bi bi-arrows-fullscreen text-sm"></i>
                </button>
            </div>

            <!-- Carousel arrows when > 1 -->
            <template v-if="gallery.length > 1">
                <button
                    type="button"
                    @click.stop="prevSlide"
                    class="absolute left-3 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-black/55 hover:bg-black/80 text-white flex items-center justify-center backdrop-blur-md transition-all opacity-85 hover:opacity-100 cursor-pointer z-10"
                    aria-label="Foto anterior"
                >
                    <i class="bi bi-chevron-left text-lg"></i>
                </button>
                <button
                    type="button"
                    @click.stop="nextSlide"
                    class="absolute right-3 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-black/55 hover:bg-black/80 text-white flex items-center justify-center backdrop-blur-md transition-all opacity-85 hover:opacity-100 cursor-pointer z-10"
                    aria-label="Foto siguiente"
                >
                    <i class="bi bi-chevron-right text-lg"></i>
                </button>

                <!-- Bottom dot indicators -->
                <div class="absolute bottom-3.5 left-1/2 -translate-x-1/2 flex items-center gap-1.5 z-10" @click.stop>
                    <button
                        v-for="(img, idx) in gallery"
                        :key="img.id"
                        type="button"
                        @click="activeSlide = idx"
                        :class="[
                            'h-2 rounded-full transition-all cursor-pointer',
                            activeSlide === idx ? 'w-6 bg-white' : 'w-2 bg-white/55 hover:bg-white/80'
                        ]"
                        :aria-label="`Ir a foto ${idx + 1}`"
                    ></button>
                </div>
            </template>
        </div>

        <!-- Thumbnail strip when > 1 -->
        <div v-if="gallery.length > 1" class="mt-3 flex items-center gap-2.5 overflow-x-auto pb-1">
            <button
                v-for="(img, idx) in gallery"
                :key="img.id"
                type="button"
                @click="activeSlide = idx"
                :class="[
                    'relative shrink-0 w-20 h-14 rounded-xl overflow-hidden border-2 transition-all cursor-pointer',
                    activeSlide === idx
                        ? 'border-blue-600 ring-2 ring-blue-200 scale-[1.02]'
                        : 'border-transparent opacity-70 hover:opacity-100'
                ]"
                :aria-label="`Seleccionar miniatura ${idx + 1}`"
            >
                <img :src="img.url" :alt="`${altPrefix} - Miniatura ${idx + 1}`" class="w-full h-full object-cover" />
            </button>
        </div>

        <!-- Lightbox Modal -->
        <Teleport to="body">
            <div
                v-if="isModalOpen"
                class="fixed inset-0 z-50 bg-slate-950/92 backdrop-blur-sm flex flex-col items-center justify-center p-4 sm:p-6"
                role="dialog"
                aria-modal="true"
                aria-label="Visor de galería de imágenes"
                @click="closeModal"
            >
                <!-- Modal Top Bar -->
                <div class="w-full max-w-6xl flex items-center justify-between text-white mb-3" @click.stop>
                    <div class="text-sm font-semibold text-white/90 truncate pr-4">
                        <span v-if="gallery.length > 1" class="inline-flex items-center gap-2">
                            <span class="px-2.5 py-0.5 rounded-full bg-white/15 text-xs font-bold">
                                {{ modalSlide + 1 }} / {{ gallery.length }}
                            </span>
                            <span class="hidden sm:inline truncate">{{ altPrefix }}</span>
                        </span>
                        <span v-else class="truncate">{{ altPrefix }}</span>
                    </div>
                    <button
                        type="button"
                        @click="closeModal"
                        class="w-10 h-10 rounded-full bg-white/15 hover:bg-white/25 text-white flex items-center justify-center transition-colors cursor-pointer shrink-0"
                        aria-label="Cerrar visor"
                    >
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>

                <!-- Modal Main Image + Carousel Arrows -->
                <div class="relative w-full max-w-6xl flex-1 min-h-0 flex items-center justify-center" @click.stop>
                    <img
                        :src="gallery[modalSlide]?.url"
                        :alt="`${altPrefix} - Vista ampliada ${modalSlide + 1}`"
                        class="max-h-[75vh] max-w-full object-contain rounded-xl shadow-2xl select-none"
                    />

                    <template v-if="gallery.length > 1">
                        <button
                            type="button"
                            @click="prevModalSlide"
                            class="absolute left-2 sm:left-4 top-1/2 -translate-y-1/2 w-11 h-11 rounded-full bg-black/60 hover:bg-black/85 text-white flex items-center justify-center transition-colors cursor-pointer"
                            aria-label="Imagen anterior"
                        >
                            <i class="bi bi-chevron-left text-xl"></i>
                        </button>
                        <button
                            type="button"
                            @click="nextModalSlide"
                            class="absolute right-2 sm:right-4 top-1/2 -translate-y-1/2 w-11 h-11 rounded-full bg-black/60 hover:bg-black/85 text-white flex items-center justify-center transition-colors cursor-pointer"
                            aria-label="Imagen siguiente"
                        >
                            <i class="bi bi-chevron-right text-xl"></i>
                        </button>
                    </template>
                </div>

                <!-- Modal Thumbnails (when > 1) -->
                <div
                    v-if="gallery.length > 1"
                    class="w-full max-w-4xl mt-4 flex items-center justify-center gap-2 overflow-x-auto pb-1"
                    @click.stop
                >
                    <button
                        v-for="(img, idx) in gallery"
                        :key="img.id"
                        type="button"
                        @click="modalSlide = idx"
                        :class="[
                            'shrink-0 w-16 h-12 rounded-lg overflow-hidden border-2 transition-all cursor-pointer',
                            modalSlide === idx
                                ? 'border-white ring-2 ring-white/40 opacity-100'
                                : 'border-transparent opacity-55 hover:opacity-90'
                        ]"
                        :aria-label="`Ver imagen ${idx + 1} en modal`"
                    >
                        <img :src="img.url" :alt="`${altPrefix} - Miniatura modal ${idx + 1}`" class="w-full h-full object-cover" />
                    </button>
                </div>
            </div>
        </Teleport>
    </div>
</template>
