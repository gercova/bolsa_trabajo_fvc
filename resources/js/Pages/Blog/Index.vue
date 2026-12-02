<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';

const props = defineProps({
    blogs: {
        type: Object,
        required: true,
    },
    search: {
        type: String,
        default: '',
    },
});

const searchTerm = ref(props.search || '');

function applySearch() {
    router.get(route('blog.index'), {
        q: searchTerm.value.trim() || undefined,
    }, {
        preserveState: true,
        replace: true,
    });
}

function clearSearch() {
    searchTerm.value = '';
    router.get(route('blog.index'));
}
</script>

<template>
    <Head>
        <title>Noticias y Blog Institucional — IESTP Francisco Vigo Caballero</title>
        <meta
            name="description"
            content="Entérate de las últimas noticias, comunicados, eventos académicos y logros del IESTP Francisco Vigo Caballero en Uchiza."
        />
        <meta name="robots" content="index, follow" />
    </Head>

    <PublicLayout title="Noticias y Blog Institucional">
        <!-- Hero -->
        <section class="relative bg-slate-900 text-white overflow-hidden py-16 lg:py-20 border-b border-slate-800">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10 text-center space-y-6">
                <span class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-sky-500/20 border border-sky-400/30 text-sky-300 text-xs font-bold uppercase tracking-wider">
                    <i class="bi bi-newspaper"></i> Blog Institucional
                </span>
                <h1 class="text-3xl sm:text-5xl lg:text-6xl font-black tracking-tight text-white max-w-4xl mx-auto">
                    Noticias, Comunicados y <span class="text-sky-400">Novedades</span>
                </h1>
                <p class="text-base sm:text-lg text-slate-300 max-w-2xl mx-auto leading-relaxed">
                    Mantente informado sobre convocatorias, actividades académicas, convenios y eventos de nuestra comunidad educativa.
                </p>

                <!-- Search Bar -->
                <form @submit.prevent="applySearch" class="max-w-xl mx-auto pt-2 flex items-center gap-2">
                    <div class="relative flex-1">
                        <i class="bi bi-search absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"></i>
                        <input
                            v-model="searchTerm"
                            type="text"
                            placeholder="Buscar noticias, comunicados o temas..."
                            class="w-full pl-11 pr-4 py-3 rounded-xl bg-white/10 border border-white/20 text-white placeholder-slate-400 text-sm focus:outline-none focus:ring-2 focus:ring-sky-400 focus:bg-slate-800/90 transition"
                        />
                    </div>
                    <button
                        type="submit"
                        class="px-5 py-3 bg-sky-500 hover:bg-sky-400 text-slate-950 font-bold text-sm rounded-xl transition shadow-lg shadow-sky-500/20"
                    >
                        Buscar
                    </button>
                    <button
                        v-if="search"
                        type="button"
                        @click="clearSearch"
                        class="px-3.5 py-3 bg-white/10 hover:bg-white/20 text-white text-sm font-semibold rounded-xl transition"
                        title="Limpiar búsqueda"
                    >
                        <i class="bi bi-x-lg"></i>
                    </button>
                </form>
            </div>
        </section>

        <!-- Grid of Posts -->
        <section class="py-16 lg:py-20 bg-slate-50 min-h-[50vh]">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div v-if="blogs.data && blogs.data.length > 0" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-7">
                    <article
                        v-for="post in blogs.data"
                        :key="post.id"
                        class="bg-white rounded-3xl border border-slate-200/80 shadow-sm overflow-hidden flex flex-col hover:-translate-y-1.5 hover:shadow-xl hover:border-sky-300 transition-all duration-300 group"
                    >
                        <Link :href="route('blog.show', post.slug)" class="block aspect-[16/10] bg-slate-100 overflow-hidden relative">
                            <img
                                v-if="post.cover_image_url"
                                :src="post.cover_image_url"
                                :alt="post.title"
                                class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                                loading="lazy"
                            />
                            <div v-else class="w-full h-full bg-gradient-to-br from-slate-800 to-slate-900 flex items-center justify-center">
                                <i class="bi bi-newspaper text-5xl text-white/30"></i>
                            </div>
                        </Link>

                        <div class="p-6 flex flex-col flex-grow">
                            <div class="flex items-center justify-between gap-2 mb-3 text-xs">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-blue-700 bg-blue-50 border border-blue-100 px-2.5 py-1 rounded-full">
                                    Noticia
                                </span>
                                <div class="flex items-center gap-3 text-slate-400 font-medium">
                                    <time v-if="post.formatted_date">{{ post.formatted_date }}</time>
                                    <span v-if="post.reading_time" class="inline-flex items-center gap-1">
                                        <i class="bi bi-clock"></i> {{ post.reading_time }} min
                                    </span>
                                </div>
                            </div>

                            <Link :href="route('blog.show', post.slug)" class="group-hover:text-blue-700 transition-colors">
                                <h2 class="font-extrabold text-slate-900 text-lg leading-snug mb-3 line-clamp-2">
                                    {{ post.title }}
                                </h2>
                            </Link>

                            <p class="text-slate-600 text-sm leading-relaxed line-clamp-3 flex-grow">
                                {{ post.excerpt_text }}
                            </p>

                            <div class="mt-5 pt-4 border-t border-slate-100 flex items-center justify-between">
                                <span class="text-xs font-medium text-slate-400">IESTP FVC</span>
                                <Link
                                    :href="route('blog.show', post.slug)"
                                    class="inline-flex items-center gap-1.5 text-xs font-bold text-blue-600 hover:text-blue-800 transition-colors"
                                >
                                    Leer artículo <i class="bi bi-arrow-right"></i>
                                </Link>
                            </div>
                        </div>
                    </article>
                </div>

                <!-- Empty State -->
                <div v-else class="text-center py-20 bg-white rounded-3xl border border-dashed border-slate-300 max-w-2xl mx-auto px-6">
                    <div class="w-16 h-16 rounded-2xl bg-sky-50 text-sky-600 flex items-center justify-center mx-auto mb-4 text-3xl">
                        <i class="bi bi-newspaper"></i>
                    </div>
                    <h2 class="text-xl font-extrabold text-slate-900">
                        {{ search ? 'No se encontraron publicaciones' : 'Próximamente nuevas noticias' }}
                    </h2>
                    <p class="text-slate-500 text-sm mt-2">
                        {{ search ? `No hay artículos que coincidan con "${search}".` : 'Estamos preparando nuevas publicaciones y comunicados institucionales.' }}
                    </p>
                    <button
                        v-if="search"
                        type="button"
                        @click="clearSearch"
                        class="mt-5 inline-flex items-center gap-2 px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl transition"
                    >
                        Ver todas las noticias
                    </button>
                </div>

                <!-- Pagination -->
                <div v-if="blogs.links && blogs.links.length > 3" class="mt-12 flex flex-wrap items-center justify-center gap-2">
                    <template v-for="(link, idx) in blogs.links" :key="idx">
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            :class="link.active ? 'bg-blue-600 text-white border-blue-600 shadow-sm' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-100'"
                            class="px-3.5 py-2 text-xs font-bold rounded-xl border transition"
                            v-html="link.label"
                        />
                        <span
                            v-else
                            class="px-3.5 py-2 text-xs font-semibold rounded-xl text-slate-400 bg-slate-100 border border-slate-200 cursor-not-allowed"
                            v-html="link.label"
                        />
                    </template>
                </div>
            </div>
        </section>
    </PublicLayout>
</template>
