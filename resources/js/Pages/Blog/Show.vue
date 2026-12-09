<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';

const props = defineProps({
    blog: {
        type: Object,
        required: true,
    },
    relatedBlogs: {
        type: Array,
        default: () => [],
    },
});

const getImgUrl = (img) => {
    if (!img) return '';
    if (img.url) return img.url;
    if (img.path) {
        return img.path.startsWith('http') ? img.path : `/storage/${img.path.replace(/^\//, '')}`;
    }
    return '';
};

const galleryImages = computed(() => {
    const raw = Array.isArray(props.blog.images)
        ? props.blog.images.filter((img) => Boolean(getImgUrl(img)))
        : [];

    if (raw.length === 0 && props.blog.cover_image_url) {
        return [{ id: 'cover', url: props.blog.cover_image_url, is_main: true }];
    }

    // Ensure principal image appears first while preserving order of the rest
    return [...raw].sort((a, b) => Number(Boolean(b.is_main)) - Number(Boolean(a.is_main)));
});

const hasCarousel = computed(() => galleryImages.value.length > 1);

// Carousel state
const currentSlide = ref(0);
const isCarouselPaused = ref(false);
let autoplayTimer = null;
const AUTOPLAY_INTERVAL = 5500;

const nextSlide = () => {
    if (galleryImages.value.length <= 1) return;
    currentSlide.value = (currentSlide.value + 1) % galleryImages.value.length;
};

const prevSlide = () => {
    if (galleryImages.value.length <= 1) return;
    currentSlide.value = (currentSlide.value - 1 + galleryImages.value.length) % galleryImages.value.length;
};

const goToSlide = (idx) => {
    currentSlide.value = idx;
};

const startAutoplay = () => {
    stopAutoplay();
    if (!hasCarousel.value) return;
    autoplayTimer = setInterval(() => {
        if (!isCarouselPaused.value && !lightboxOpen.value) {
            nextSlide();
        }
    }, AUTOPLAY_INTERVAL);
};

const stopAutoplay = () => {
    if (autoplayTimer) {
        clearInterval(autoplayTimer);
        autoplayTimer = null;
    }
};

// Touch swipe support for carousel
let touchStartX = 0;
const onTouchStart = (e) => {
    if (e.changedTouches?.length) {
        touchStartX = e.changedTouches[0].screenX;
    }
    isCarouselPaused.value = true;
};

const onTouchEnd = (e) => {
    if (e.changedTouches?.length) {
        const diff = touchStartX - e.changedTouches[0].screenX;
        if (Math.abs(diff) > 40) {
            if (diff > 0) nextSlide();
            else prevSlide();
        }
    }
    isCarouselPaused.value = false;
};

// Lightbox modal state
const lightboxOpen = ref(false);
const activePhotoIndex = ref(0);

const openLightbox = (index = 0) => {
    if (galleryImages.value.length === 0) return;
    activePhotoIndex.value = Math.max(0, Math.min(index, galleryImages.value.length - 1));
    lightboxOpen.value = true;
};

const closeLightbox = () => {
    lightboxOpen.value = false;
};

const nextLightboxPhoto = () => {
    if (galleryImages.value.length <= 1) return;
    activePhotoIndex.value = (activePhotoIndex.value + 1) % galleryImages.value.length;
};

const prevLightboxPhoto = () => {
    if (galleryImages.value.length <= 1) return;
    activePhotoIndex.value = (activePhotoIndex.value - 1 + galleryImages.value.length) % galleryImages.value.length;
};

const handleKeyDown = (e) => {
    if (lightboxOpen.value) {
        if (e.key === 'Escape') closeLightbox();
        if (e.key === 'ArrowRight') nextLightboxPhoto();
        if (e.key === 'ArrowLeft') prevLightboxPhoto();
    } else if (hasCarousel.value) {
        if (e.key === 'ArrowRight') nextSlide();
        if (e.key === 'ArrowLeft') prevSlide();
    }
};

watch(lightboxOpen, (open) => {
    if (typeof document !== 'undefined') {
        document.body.style.overflow = open ? 'hidden' : '';
    }
});

watch(() => props.blog.id, () => {
    currentSlide.value = 0;
    activePhotoIndex.value = 0;
    lightboxOpen.value = false;
    startAutoplay();
});

onMounted(() => {
    startAutoplay();
    window.addEventListener('keydown', handleKeyDown);
});

onUnmounted(() => {
    stopAutoplay();
    window.removeEventListener('keydown', handleKeyDown);
    if (typeof document !== 'undefined') {
        document.body.style.overflow = '';
    }
});

const formattedFullDate = computed(() => {
    if (!props.blog.created_at) return props.blog.formatted_date || '';
    try {
        return new Date(props.blog.created_at).toLocaleDateString('es-PE', {
            weekday: 'long',
            year: 'numeric',
            month: 'long',
            day: 'numeric',
        });
    } catch {
        return props.blog.formatted_date || '';
    }
});

const metaDescription = computed(() => {
    return props.blog.excerpt_text || props.blog.title || 'Noticia institucional IESTP Francisco Vigo Caballero';
});

function shareArticle() {
    if (typeof window === 'undefined') return;
    if (navigator.share) {
        navigator.share({
            title: props.blog.title,
            text: metaDescription.value,
            url: window.location.href,
        }).catch(() => {});
    } else if (navigator.clipboard) {
        navigator.clipboard.writeText(window.location.href).catch(() => {});
    }
}
</script>

<template>
    <Head>
        <title>{{ blog.title }} — IESTP Francisco Vigo Caballero</title>
        <meta name="description" :content="metaDescription" />
        <meta name="robots" content="index, follow" />
        <meta property="og:type" content="article" />
        <meta property="og:title" :content="blog.title" />
        <meta property="og:description" :content="metaDescription" />
        <meta v-if="galleryImages.length > 0" property="og:image" :content="getImgUrl(galleryImages[0])" />
    </Head>

    <PublicLayout :title="blog.title">
        <!-- Hero Header -->
        <section class="relative bg-blue-900 text-white pt-14 pb-16 lg:pt-20 lg:pb-24 border-b border-blue-700 overflow-hidden">
            <div class="h-1.5 w-full bg-amber-400 absolute top-0 left-0"></div>
            <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10 space-y-6">
                <!-- Breadcrumb -->
                <nav class="flex flex-wrap items-center gap-2 text-xs font-semibold text-blue-200" aria-label="Breadcrumb">
                    <Link href="/" class="hover:text-amber-300 transition-colors">Inicio</Link>
                    <i class="bi bi-chevron-right text-[10px]"></i>
                    <Link :href="route('blog.index')" class="hover:text-amber-300 transition-colors">Blog y Noticias</Link>
                    <i class="bi bi-chevron-right text-[10px]"></i>
                    <span class="text-white line-clamp-1 max-w-xs sm:max-w-md">{{ blog.title }}</span>
                </nav>

                <!-- Badges & Meta -->
                <div class="flex flex-wrap items-center gap-3 text-xs">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-amber-400 text-slate-950 font-extrabold uppercase tracking-wider">
                        <i class="bi bi-newspaper"></i> Publicación Institucional
                    </span>
                    <span v-if="formattedFullDate" class="inline-flex items-center gap-1.5 text-blue-100 capitalize">
                        <i class="bi bi-calendar3 text-cyan-300"></i> {{ formattedFullDate }}
                    </span>
                    <span v-if="blog.reading_time" class="inline-flex items-center gap-1.5 text-blue-100">
                        <i class="bi bi-clock text-cyan-300"></i> {{ blog.reading_time }} min de lectura
                    </span>
                    <span v-if="hasCarousel" class="inline-flex items-center gap-1.5 text-blue-100">
                        <i class="bi bi-images text-cyan-300"></i> {{ galleryImages.length }} fotos
                    </span>
                </div>

                <!-- Title -->
                <h1 class="text-3xl sm:text-4xl lg:text-5xl font-black tracking-tight leading-tight text-white">
                    {{ blog.title }}
                </h1>
            </div>
        </section>

        <!-- Article Body -->
        <article class="bg-sky-50/70 py-12 lg:py-16">
            <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
                <!-- Gallery Showcase (Carousel if >1 photo, single clickable card if 1 photo) -->
                <div
                    v-if="galleryImages.length > 0"
                    class="-mt-20 lg:-mt-24 relative z-20 rounded-3xl overflow-hidden shadow-2xl border-4 border-white bg-slate-900"
                >
                    <!-- Multi-Image Carousel -->
                    <div
                        v-if="hasCarousel"
                        class="relative select-none"
                        @mouseenter="isCarouselPaused = true"
                        @mouseleave="isCarouselPaused = false"
                        @touchstart="onTouchStart"
                        @touchend="onTouchEnd"
                    >
                        <div class="relative aspect-[16/10] sm:h-[460px] w-full overflow-hidden bg-slate-950">
                            <button
                                v-for="(img, idx) in galleryImages"
                                :key="img.id || idx"
                                type="button"
                                @click="openLightbox(idx)"
                                class="absolute inset-0 w-full h-full transition-opacity duration-500 ease-in-out cursor-zoom-in focus:outline-none"
                                :class="currentSlide === idx ? 'opacity-100 z-10' : 'opacity-0 z-0 pointer-events-none'"
                                :aria-label="`Ampliar foto ${idx + 1} de ${galleryImages.length}`"
                            >
                                <img
                                    :src="getImgUrl(img)"
                                    :alt="`${blog.title} - Foto ${idx + 1}`"
                                    class="w-full h-full object-cover"
                                />
                            </button>

                            <!-- Carousel Top Counter & Expand Button -->
                            <div class="absolute top-4 left-4 right-4 z-20 flex items-center justify-between pointer-events-none">
                                <span class="px-3 py-1 rounded-full bg-slate-950/70 backdrop-blur-md text-white text-xs font-bold border border-white/15">
                                    {{ currentSlide + 1 }} / {{ galleryImages.length }}
                                </span>
                                <button
                                    type="button"
                                    @click.stop="openLightbox(currentSlide)"
                                    class="pointer-events-auto inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-slate-950/75 hover:bg-slate-900 text-white text-xs font-bold backdrop-blur-md border border-white/15 transition cursor-pointer"
                                    title="Ver imagen en modal"
                                >
                                    <i class="bi bi-arrows-fullscreen"></i>
                                    <span>Ampliar</span>
                                </button>
                            </div>

                            <!-- Prev / Next Carousel Buttons -->
                            <button
                                type="button"
                                @click.stop="prevSlide"
                                class="absolute left-3 sm:left-4 top-1/2 -translate-y-1/2 z-20 w-10 h-10 sm:w-11 sm:h-11 rounded-full bg-slate-950/65 hover:bg-slate-900/90 text-white flex items-center justify-center backdrop-blur-md border border-white/15 transition cursor-pointer"
                                aria-label="Foto anterior"
                            >
                                <i class="bi bi-chevron-left text-lg"></i>
                            </button>
                            <button
                                type="button"
                                @click.stop="nextSlide"
                                class="absolute right-3 sm:right-4 top-1/2 -translate-y-1/2 z-20 w-10 h-10 sm:w-11 sm:h-11 rounded-full bg-slate-950/65 hover:bg-slate-900/90 text-white flex items-center justify-center backdrop-blur-md border border-white/15 transition cursor-pointer"
                                aria-label="Siguiente foto"
                            >
                                <i class="bi bi-chevron-right text-lg"></i>
                            </button>
                        </div>

                        <!-- Carousel Thumbnail Strip & Dots -->
                        <div class="bg-slate-900/95 px-4 py-3 border-t border-slate-800 flex items-center justify-between gap-4 overflow-x-auto">
                            <div class="flex items-center gap-2">
                                <button
                                    v-for="(img, idx) in galleryImages"
                                    :key="`thumb-${img.id || idx}`"
                                    type="button"
                                    @click="goToSlide(idx)"
                                    @dblclick="openLightbox(idx)"
                                    class="relative w-14 h-10 rounded-lg overflow-hidden border-2 transition-all shrink-0 cursor-pointer"
                                    :class="currentSlide === idx ? 'border-sky-400 scale-105 shadow-md shadow-sky-500/20' : 'border-transparent opacity-60 hover:opacity-100'"
                                    :aria-label="`Ir a foto ${idx + 1}`"
                                >
                                    <img :src="getImgUrl(img)" :alt="`Miniatura ${idx + 1}`" class="w-full h-full object-cover" />
                                </button>
                            </div>
                            <button
                                type="button"
                                @click="openLightbox(currentSlide)"
                                class="text-xs font-bold text-sky-300 hover:text-white whitespace-nowrap inline-flex items-center gap-1.5 cursor-pointer"
                            >
                                <i class="bi bi-zoom-in"></i> Ver galería
                            </button>
                        </div>
                    </div>

                    <!-- Single Photo View (Clickable to open Modal) -->
                    <div
                        v-else
                        class="relative group cursor-zoom-in"
                        @click="openLightbox(0)"
                    >
                        <img
                            :src="getImgUrl(galleryImages[0])"
                            :alt="blog.title"
                            class="w-full max-h-[520px] object-cover mx-auto transition-transform duration-500 group-hover:scale-[1.02]"
                        />
                        <div class="absolute bottom-4 right-4 z-10">
                            <span class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full bg-slate-950/75 group-hover:bg-slate-900 text-white text-xs font-bold backdrop-blur-md border border-white/15 shadow-lg transition">
                                <i class="bi bi-arrows-fullscreen"></i> Ampliar imagen
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Main Rich Content Card -->
                <div class="bg-white rounded-3xl border border-slate-200/80 shadow-sm p-6 sm:p-10 lg:p-12 space-y-8">
                    <div
                        class="blog-rich-content ck-content text-slate-700 text-base sm:text-[17px] leading-relaxed"
                        v-html="blog.content"
                    ></div>

                    <!-- Additional Details / Notes Box -->
                    <div
                        v-if="blog.details"
                        class="mt-8 p-6 sm:p-7 rounded-2xl bg-sky-50/70 border border-sky-200/80 space-y-3"
                    >
                        <div class="flex items-center gap-2 text-xs font-extrabold uppercase tracking-wider text-sky-800">
                            <i class="bi bi-info-circle-fill text-sky-600 text-sm"></i>
                            <span>Información Complementaria y Notas</span>
                        </div>
                        <div
                            class="blog-rich-content ck-content text-slate-700 text-sm sm:text-base"
                            v-html="blog.details"
                        ></div>
                    </div>

                    <!-- Footer Actions -->
                    <div class="pt-6 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <Link
                            :href="route('blog.index')"
                            class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 hover:text-blue-700 bg-slate-100 hover:bg-blue-50 px-4 py-2.5 rounded-xl transition"
                        >
                            <i class="bi bi-arrow-left"></i> Todas las Noticias
                        </Link>

                        <button
                            type="button"
                            @click="shareArticle"
                            class="inline-flex items-center gap-2 text-xs font-bold text-blue-700 hover:text-white bg-blue-50 hover:bg-blue-600 px-4 py-2.5 rounded-xl border border-blue-200 hover:border-blue-600 transition"
                        >
                            <i class="bi bi-share"></i> Compartir Publicación
                        </button>
                    </div>
                </div>
            </div>
        </article>

        <!-- Related Articles -->
        <section v-if="relatedBlogs && relatedBlogs.length > 0" class="py-16 bg-white border-t border-slate-200">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex items-center justify-between gap-4 mb-10">
                    <div>
                        <span class="text-xs font-extrabold uppercase tracking-wider text-blue-600">Sigue leyendo</span>
                        <h2 class="text-2xl sm:text-3xl font-black text-slate-900 mt-1">Otras Noticias Recientes</h2>
                    </div>
                    <Link
                        :href="route('blog.index')"
                        class="text-xs font-bold text-blue-600 hover:text-blue-800 inline-flex items-center gap-1"
                    >
                        Ver todas <i class="bi bi-arrow-right"></i>
                    </Link>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <article
                        v-for="item in relatedBlogs"
                        :key="item.id"
                        class="bg-slate-50 rounded-2xl border border-slate-200 overflow-hidden flex flex-col hover:border-blue-300 hover:shadow-md transition-all group"
                    >
                        <Link :href="route('blog.show', item.slug)" class="block h-44 bg-slate-200 overflow-hidden">
                            <img
                                v-if="item.cover_image_url"
                                :src="item.cover_image_url"
                                :alt="item.title"
                                class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                                loading="lazy"
                            />
                            <div v-else class="w-full h-full bg-slate-800 flex items-center justify-center">
                                <i class="bi bi-newspaper text-4xl text-white/30"></i>
                            </div>
                        </Link>
                        <div class="p-5 flex flex-col flex-grow">
                            <time v-if="item.formatted_date" class="text-[11px] font-semibold text-slate-400 mb-2">
                                {{ item.formatted_date }}
                            </time>
                            <Link :href="route('blog.show', item.slug)">
                                <h3 class="font-bold text-slate-900 text-base leading-snug mb-2 line-clamp-2 group-hover:text-blue-700 transition-colors">
                                    {{ item.title }}
                                </h3>
                            </Link>
                            <p class="text-xs text-slate-600 line-clamp-2 flex-grow">
                                {{ item.excerpt_text }}
                            </p>
                        </div>
                    </article>
                </div>
            </div>
        </section>

        <!-- Lightbox Modal -->
        <teleport to="body">
            <Teleport to="body">
                <div
                    v-if="lightboxOpen && galleryImages.length > 0"
                    class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/95 backdrop-blur-sm p-4 select-none"
                    role="dialog"
                    aria-modal="true"
                    :aria-label="`Visor de imágenes de ${blog.title}`"
                >
                    <div class="absolute inset-0" @click="closeLightbox"></div>

                    <div class="relative max-w-5xl w-full flex flex-col items-center justify-center z-10" @click.stop>
                        <div class="relative max-h-[80vh] w-full flex items-center justify-center overflow-hidden rounded-2xl">
                            <img
                                :src="getImgUrl(galleryImages[activePhotoIndex])"
                                :alt="`${blog.title} - Imagen ${activePhotoIndex + 1}`"
                                class="max-h-[80vh] max-w-full object-contain rounded-xl shadow-2xl transition-all duration-300"
                            />

                            <!-- Prev / Next arrows inside modal when multiple photos exist -->
                            <button
                                v-if="hasCarousel"
                                type="button"
                                class="absolute left-3 sm:left-4 top-1/2 -translate-y-1/2 w-11 h-11 sm:w-12 sm:h-12 rounded-full bg-black/50 hover:bg-black/75 text-white flex items-center justify-center backdrop-blur-sm border border-white/15 transition-colors cursor-pointer"
                                @click="prevLightboxPhoto"
                                aria-label="Imagen anterior"
                            >
                                <i class="bi bi-chevron-left text-xl"></i>
                            </button>
                            <button
                                v-if="hasCarousel"
                                type="button"
                                class="absolute right-3 sm:right-4 top-1/2 -translate-y-1/2 w-11 h-11 sm:w-12 sm:h-12 rounded-full bg-black/50 hover:bg-black/75 text-white flex items-center justify-center backdrop-blur-sm border border-white/15 transition-colors cursor-pointer"
                                @click="nextLightboxPhoto"
                                aria-label="Siguiente imagen"
                            >
                                <i class="bi bi-chevron-right text-xl"></i>
                            </button>
                        </div>

                        <!-- Footer Info & Close -->
                        <div class="w-full flex flex-wrap items-center justify-between gap-3 text-white mt-5 px-2">
                            <span class="text-sm sm:text-base font-semibold tracking-wide line-clamp-1">
                                {{ blog.title }}
                                <template v-if="hasCarousel">
                                    — Foto {{ activePhotoIndex + 1 }} de {{ galleryImages.length }}
                                </template>
                            </span>
                            <button
                                type="button"
                                class="flex items-center gap-1.5 px-4 py-2 rounded-xl bg-white/10 hover:bg-white/20 text-white text-sm font-bold border border-white/15 transition-colors cursor-pointer"
                                @click="closeLightbox"
                            >
                                <i class="bi bi-x-lg"></i> Cerrar
                            </button>
                        </div>

                        <!-- Indicator dots when multiple photos -->
                        <div v-if="hasCarousel" class="flex items-center justify-center gap-2 mt-4 flex-wrap">
                            <button
                                v-for="(_, idx) in galleryImages"
                                :key="`dot-${idx}`"
                                type="button"
                                class="w-3 h-3 rounded-full transition-all cursor-pointer"
                                :class="activePhotoIndex === idx ? 'bg-sky-400 scale-125' : 'bg-white/40 hover:bg-white/70'"
                                @click="activePhotoIndex = idx"
                                :aria-label="`Ver foto ${idx + 1}`"
                            ></button>
                        </div>
                    </div>
                </div>
            </Teleport>
        </teleport>
    </PublicLayout>
</template>
