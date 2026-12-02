<script setup>
import { computed } from 'vue';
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
        <meta v-if="blog.cover_image_url" property="og:image" :content="blog.cover_image_url" />
    </Head>

    <PublicLayout :title="blog.title">
        <!-- Hero Header -->
        <section class="relative bg-slate-900 text-white pt-14 pb-16 lg:pt-20 lg:pb-24 border-b border-slate-800 overflow-hidden">
            <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10 space-y-6">
                <!-- Breadcrumb -->
                <nav class="flex flex-wrap items-center gap-2 text-xs font-semibold text-slate-400" aria-label="Breadcrumb">
                    <Link href="/" class="hover:text-sky-400 transition-colors">Inicio</Link>
                    <i class="bi bi-chevron-right text-[10px]"></i>
                    <Link :href="route('blog.index')" class="hover:text-sky-400 transition-colors">Blog y Noticias</Link>
                    <i class="bi bi-chevron-right text-[10px]"></i>
                    <span class="text-slate-200 line-clamp-1 max-w-xs sm:max-w-md">{{ blog.title }}</span>
                </nav>

                <!-- Badges & Meta -->
                <div class="flex flex-wrap items-center gap-3 text-xs">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-sky-500/20 border border-sky-400/30 text-sky-300 font-bold uppercase tracking-wider">
                        <i class="bi bi-newspaper"></i> Publicación Institucional
                    </span>
                    <span v-if="formattedFullDate" class="inline-flex items-center gap-1.5 text-slate-300 capitalize">
                        <i class="bi bi-calendar3 text-sky-400"></i> {{ formattedFullDate }}
                    </span>
                    <span v-if="blog.reading_time" class="inline-flex items-center gap-1.5 text-slate-300">
                        <i class="bi bi-clock text-sky-400"></i> {{ blog.reading_time }} min de lectura
                    </span>
                </div>

                <!-- Title -->
                <h1 class="text-3xl sm:text-4xl lg:text-5xl font-black tracking-tight leading-tight text-white">
                    {{ blog.title }}
                </h1>
            </div>
        </section>

        <!-- Article Body -->
        <article class="bg-slate-50 py-12 lg:py-16">
            <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
                <!-- Featured Cover Image -->
                <div
                    v-if="blog.cover_image_url"
                    class="-mt-20 lg:-mt-24 relative z-20 rounded-3xl overflow-hidden shadow-2xl border-4 border-white bg-slate-900"
                >
                    <img
                        :src="blog.cover_image_url"
                        :alt="blog.title"
                        class="w-full max-h-[520px] object-cover mx-auto"
                    />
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
    </PublicLayout>
</template>
