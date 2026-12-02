<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import PhotoGalleryViewer from '@/Components/PhotoGalleryViewer.vue';

const props = defineProps({
    story: {
        type: Object,
        required: true,
    },
    relatedStories: {
        type: Array,
        default: () => [],
    },
    enterprise: {
        type: Object,
        default: () => ({}),
    },
    programs: {
        type: Array,
        default: () => [],
    },
});

const shareUrl = computed(() => {
    if (typeof window !== 'undefined') {
        return window.location.href;
    }
    return '';
});

const copyShareLink = () => {
    if (typeof navigator !== 'undefined' && navigator.clipboard && shareUrl.value) {
        navigator.clipboard.writeText(shareUrl.value);
    }
};
</script>

<template>
    <Head :title="`${story.title} - Casos de Éxito`" />

    <PublicLayout :enterprise="enterprise" :programs="programs">
        <section class="py-10 sm:py-14 bg-slate-50 min-h-screen">
            <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
                <!-- Breadcrumb -->
                <nav aria-label="Breadcrumb" class="mb-6 flex flex-wrap items-center gap-2 text-xs font-semibold text-slate-500">
                    <Link :href="route('inicio')" class="hover:text-blue-700 transition-colors">
                        Inicio
                    </Link>
                    <i class="bi bi-chevron-right text-[10px]"></i>
                    <Link :href="route('bolsa-de-trabajo')" class="hover:text-blue-700 transition-colors">
                        Bolsa de Trabajo
                    </Link>
                    <i class="bi bi-chevron-right text-[10px]"></i>
                    <Link :href="route('bolsa-de-trabajo', { tab: 'casos-exito' })" class="hover:text-blue-700 transition-colors">
                        Casos de Éxito
                    </Link>
                    <i class="bi bi-chevron-right text-[10px]"></i>
                    <span class="text-slate-800 truncate max-w-xs sm:max-w-md">{{ story.title }}</span>
                </nav>

                <!-- Main Article Card -->
                <article class="bg-white rounded-3xl shadow-sm border border-slate-100 p-6 sm:p-10 md:p-12">
                    <!-- Category & Meta -->
                    <div class="flex flex-wrap items-center gap-2.5 mb-5">
                        <span class="inline-flex items-center gap-1.5 px-3.5 py-1 rounded-full bg-amber-100 text-amber-800 text-xs font-extrabold uppercase tracking-wider">
                            <i class="bi bi-trophy-fill"></i>
                            Caso de Éxito
                        </span>
                        <span
                            v-if="story.is_featured"
                            class="inline-flex items-center gap-1 px-3 py-1 rounded-full bg-blue-100 text-blue-800 text-xs font-bold"
                        >
                            <i class="bi bi-star-fill text-[11px]"></i>
                            Historia Destacada
                        </span>
                        <span
                            v-if="story.study_program?.name"
                            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-slate-100 text-slate-700 text-xs font-bold"
                        >
                            <i class="bi bi-mortarboard-fill text-blue-700"></i>
                            {{ story.study_program.name }}
                        </span>
                        <span
                            v-if="story.graduation_year"
                            class="inline-flex items-center gap-1 px-3 py-1 rounded-full bg-indigo-50 text-indigo-700 text-xs font-bold"
                        >
                            Promoción {{ story.graduation_year }}
                        </span>
                    </div>

                    <!-- Title -->
                    <h1 class="text-2xl sm:text-3xl md:text-4xl font-black text-slate-900 tracking-tight leading-tight mb-6">
                        {{ story.title }}
                    </h1>

                    <!-- Student Info Strip -->
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-5 rounded-2xl bg-gradient-to-r from-slate-50 to-blue-50/60 border border-slate-200/70 mb-8">
                        <div class="flex items-center gap-4">
                            <div class="w-13 h-13 rounded-2xl bg-gradient-to-br from-blue-700 to-indigo-700 text-white flex items-center justify-center text-xl font-black shrink-0 shadow-md">
                                <i class="bi bi-person-check-fill"></i>
                            </div>
                            <div>
                                <div class="text-base font-black text-slate-900">
                                    {{ story.student_name }}
                                </div>
                                <div v-if="story.current_position || story.company" class="text-xs sm:text-sm font-semibold text-blue-700 mt-0.5">
                                    {{ [story.current_position, story.company].filter(Boolean).join(' · ') }}
                                </div>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-4 text-xs font-semibold text-slate-500">
                            <span class="inline-flex items-center gap-1.5">
                                <i class="bi bi-calendar3 text-blue-600"></i>
                                {{ story.formatted_date }}
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <i class="bi bi-clock text-blue-600"></i>
                                {{ story.reading_time }}
                            </span>
                        </div>
                    </div>

                    <!-- Multi-image Carousel & Modal Lightbox -->
                    <PhotoGalleryViewer
                        :images="story.images || []"
                        :altPrefix="`${story.title} — ${story.student_name}`"
                    />

                    <!-- Testimonial Quote -->
                    <blockquote
                        v-if="story.quote"
                        class="mb-8 p-6 rounded-2xl bg-amber-50/70 border-l-4 border-amber-500 text-slate-800 relative"
                    >
                        <i class="bi bi-quote text-3xl text-amber-400/70 absolute top-3 right-5"></i>
                        <p class="text-base sm:text-lg font-semibold italic leading-relaxed pr-8">
                            "{{ story.quote }}"
                        </p>
                        <footer class="mt-2 text-xs font-extrabold text-amber-800 uppercase tracking-wider">
                            — {{ story.student_name }}
                        </footer>
                    </blockquote>

                    <!-- Rich CKEditor Story Content -->
                    <div class="blog-rich-content ck-content" v-html="story.content"></div>

                    <!-- Complementary Details -->
                    <div v-if="story.details" class="mt-10 pt-8 border-t border-slate-200">
                        <h2 class="text-lg font-black text-slate-900 mb-4 flex items-center gap-2">
                            <i class="bi bi-award-fill text-amber-500"></i>
                            Logros y Detalles Complementarios
                        </h2>
                        <div class="blog-rich-content ck-content" v-html="story.details"></div>
                    </div>

                    <!-- Bottom Actions -->
                    <div class="mt-10 pt-6 border-t border-slate-100 flex flex-wrap items-center justify-between gap-4">
                        <Link
                            :href="route('bolsa-de-trabajo', { tab: 'casos-exito' })"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-extrabold transition-colors"
                        >
                            <i class="bi bi-arrow-left"></i>
                            Volver a Casos de Éxito
                        </Link>

                        <button
                            type="button"
                            @click="copyShareLink"
                            class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-blue-50 hover:bg-blue-100 text-blue-700 text-xs font-extrabold transition-colors cursor-pointer"
                        >
                            <i class="bi bi-link-45deg text-base"></i>
                            Copiar enlace de esta historia
                        </button>
                    </div>
                </article>

                <!-- Related Stories -->
                <div v-if="relatedStories.length > 0" class="mt-12">
                    <div class="flex items-center justify-between mb-6">
                        <h2 class="text-xl font-black text-slate-900">
                            Más Casos de Éxito
                        </h2>
                        <Link
                            :href="route('bolsa-de-trabajo', { tab: 'casos-exito' })"
                            class="text-xs font-extrabold text-blue-700 hover:underline"
                        >
                            Ver todos →
                        </Link>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <Link
                            v-for="related in relatedStories"
                            :key="related.id"
                            :href="route('success-stories.show', related.slug)"
                            class="group bg-white rounded-2xl overflow-hidden border border-slate-100 shadow-sm hover:shadow-lg transition-all flex flex-col"
                        >
                            <div class="relative aspect-[16/10] bg-slate-100 overflow-hidden">
                                <img
                                    v-if="related.cover_image_url"
                                    :src="related.cover_image_url"
                                    :alt="related.title"
                                    class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                                />
                                <div v-else class="w-full h-full bg-gradient-to-br from-blue-700 to-indigo-800 flex items-center justify-center">
                                    <i class="bi bi-trophy-fill text-white/30 text-3xl"></i>
                                </div>
                            </div>
                            <div class="p-4 flex-1 flex flex-col">
                                <div class="text-[11px] font-bold text-blue-700 mb-1">
                                    {{ related.student_name }}
                                </div>
                                <h3 class="text-sm font-black text-slate-900 group-hover:text-blue-700 line-clamp-2 transition-colors">
                                    {{ related.title }}
                                </h3>
                                <div class="mt-auto pt-3 text-[11px] font-semibold text-slate-500">
                                    {{ related.formatted_date }} · {{ related.reading_time }}
                                </div>
                            </div>
                        </Link>
                    </div>
                </div>
            </div>
        </section>
    </PublicLayout>
</template>

<style scoped>
:deep(.blog-rich-content) {
    color: #334155;
    font-size: 1.05rem;
    line-height: 1.8;
}

:deep(.blog-rich-content > * + *) {
    margin-top: 1.1rem;
}

:deep(.blog-rich-content h2) {
    font-size: 1.55rem;
    font-weight: 800;
    color: #0f172a;
    margin-top: 2rem;
    margin-bottom: 0.75rem;
    line-height: 1.3;
}

:deep(.blog-rich-content h3) {
    font-size: 1.25rem;
    font-weight: 700;
    color: #1e293b;
    margin-top: 1.5rem;
    margin-bottom: 0.6rem;
}

:deep(.blog-rich-content p) {
    margin-bottom: 1rem;
}

:deep(.blog-rich-content ul) {
    list-style-type: disc;
    padding-left: 1.6rem;
    margin: 1rem 0;
}

:deep(.blog-rich-content ol) {
    list-style-type: decimal;
    padding-left: 1.6rem;
    margin: 1rem 0;
}

:deep(.blog-rich-content li) {
    margin: 0.35rem 0;
}

:deep(.blog-rich-content blockquote) {
    border-left: 4px solid #2563eb;
    background: #eff6ff;
    padding: 0.9rem 1.25rem;
    border-radius: 0 0.75rem 0.75rem 0;
    font-style: italic;
    color: #1e3a8a;
    margin: 1.25rem 0;
}

:deep(.blog-rich-content a) {
    color: #2563eb;
    font-weight: 600;
    text-decoration: underline;
}

:deep(.blog-rich-content table) {
    width: 100%;
    border-collapse: collapse;
    margin: 1.25rem 0;
    font-size: 0.95rem;
}

:deep(.blog-rich-content th),
:deep(.blog-rich-content td) {
    border: 1px solid #cbd5e1;
    padding: 0.6rem 0.85rem;
    text-align: left;
}

:deep(.blog-rich-content th) {
    background-color: #f1f5f9;
    font-weight: 700;
    color: #0f172a;
}
</style>
