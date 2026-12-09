<script setup>
import { computed, ref } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'

const props = defineProps({
    stories: {
        type: Array,
        default: () => [],
    },
    studyPrograms: {
        type: Array,
        default: () => [],
    },
})

const page = usePage()
const searchQuery = ref('')
const statusFilter = ref('')
const programFilter = ref('')
const deleteModal = ref({ show: false, story: null })
const deleting = ref(false)

const filteredStories = computed(() => {
    const q = searchQuery.value.trim().toLowerCase()

    return props.stories.filter((story) => {
        const matchesSearch =
            !q ||
            story.title?.toLowerCase().includes(q) ||
            story.student_name?.toLowerCase().includes(q) ||
            story.company?.toLowerCase().includes(q) ||
            story.current_position?.toLowerCase().includes(q) ||
            story.study_program?.name?.toLowerCase().includes(q) ||
            story.excerpt_text?.toLowerCase().includes(q)

        const matchesStatus =
            !statusFilter.value ||
            (statusFilter.value === 'published' && story.is_published) ||
            (statusFilter.value === 'draft' && !story.is_published)

        const matchesProgram =
            !programFilter.value ||
            String(story.study_program_id || '') === String(programFilter.value)

        return matchesSearch && matchesStatus && matchesProgram
    })
})

const totalStories = computed(() => props.stories.length)
const publishedStories = computed(() => props.stories.filter((s) => s.is_published).length)
const draftStories = computed(() => props.stories.filter((s) => !s.is_published).length)

function toggleStatus(story) {
    router.patch(route('admin.success-stories.toggle-status', story.id), {}, {
        preserveScroll: true,
    })
}

function confirmDelete(story) {
    deleteModal.value = { show: true, story }
}

function performDelete() {
    if (!deleteModal.value.story) return
    deleting.value = true
    router.delete(route('admin.success-stories.destroy', deleteModal.value.story.id), {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false
            deleteModal.value = { show: false, story: null }
        },
    })
}

function resetFilters() {
    searchQuery.value = ''
    statusFilter.value = ''
    programFilter.value = ''
}
</script>

<template>
    <AdminLayout title="Casos de Éxito">
        <Head title="Casos de Éxito - Panel Administrativo" />

        <div class="space-y-6">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 bg-white p-6 rounded-2xl shadow-sm border border-gray-100">
                <div>
                    <h1 class="text-xl sm:text-2xl font-black text-gray-900 tracking-tight flex items-center gap-2.5">
                        <span class="p-2.5 bg-gradient-to-br from-amber-500 to-orange-600 text-white rounded-xl shadow-md shadow-amber-500/20">
                            <i class="bi bi-trophy-fill text-lg"></i>
                        </span>
                        Casos de Éxito — Bolsa de Trabajo
                    </h1>
                    <p class="text-xs sm:text-sm text-gray-500 mt-1">
                        Gestiona las historias inspiradoras, logros profesionales y galerías fotográficas de estudiantes y egresados del IESTP FVC.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <Link :href="route('bolsa-de-trabajo', { tab: 'casos-exito' })"
                          target="_blank"
                          class="inline-flex items-center justify-center gap-2 bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold text-xs px-4 py-3 rounded-xl transition-all">
                        <i class="bi bi-box-arrow-up-right"></i>
                        Ver en Portal
                    </Link>
                    <Link :href="route('admin.success-stories.create')"
                          class="inline-flex items-center justify-center gap-2 bg-gradient-to-r from-indigo-600 to-purple-600 hover:from-indigo-700 hover:to-purple-700 text-white font-bold text-xs px-5 py-3 rounded-xl shadow-lg shadow-indigo-600/25 transition-all transform hover:-translate-y-0.5 cursor-pointer">
                        <i class="bi bi-plus-circle-fill"></i>
                        Nuevo Caso de Éxito
                    </Link>
                </div>
            </div>

            <!-- Flash Alert -->
            <div v-if="page.props.flash?.success"
                 class="bg-emerald-50 border border-emerald-200 text-emerald-700 px-5 py-3.5 rounded-2xl flex items-center gap-3 shadow-sm">
                <i class="bi bi-check-circle-fill text-emerald-500 text-lg"></i>
                <span class="text-sm font-semibold">{{ page.props.flash.success }}</span>
            </div>

            <!-- Stats Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="bg-white p-5 rounded-2xl border border-gray-100 shadow-sm flex items-center gap-4">
                    <div class="w-12 h-12 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center text-xl">
                        <i class="bi bi-stars"></i>
                    </div>
                    <div>
                        <div class="text-xs font-bold text-gray-400 uppercase tracking-wider">Total Historias</div>
                        <div class="text-2xl font-black text-gray-900">{{ totalStories }}</div>
                    </div>
                </div>
                <div class="bg-white p-5 rounded-2xl border border-gray-100 shadow-sm flex items-center gap-4">
                    <div class="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-xl">
                        <i class="bi bi-check-circle"></i>
                    </div>
                    <div>
                        <div class="text-xs font-bold text-gray-400 uppercase tracking-wider">Publicados</div>
                        <div class="text-2xl font-black text-gray-900">{{ publishedStories }}</div>
                    </div>
                </div>
                <div class="bg-white p-5 rounded-2xl border border-gray-100 shadow-sm flex items-center gap-4">
                    <div class="w-12 h-12 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-xl">
                        <i class="bi bi-eye-slash"></i>
                    </div>
                    <div>
                        <div class="text-xs font-bold text-gray-400 uppercase tracking-wider">Borradores / Ocultos</div>
                        <div class="text-2xl font-black text-gray-900">{{ draftStories }}</div>
                    </div>
                </div>
            </div>

            <!-- Filters -->
            <div class="bg-white p-4 rounded-2xl shadow-sm border border-gray-100 flex flex-col lg:flex-row gap-3 items-stretch lg:items-center justify-between">
                <div class="relative flex-1">
                    <i class="bi bi-search absolute left-4 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
                    <input v-model="searchQuery"
                           type="text"
                           placeholder="Buscar por título, egresado, empresa, cargo o carrera..."
                           class="w-full pl-11 pr-4 py-2.5 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none transition-all" />
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <select v-model="programFilter"
                            class="px-4 py-2.5 text-xs font-semibold border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none bg-white cursor-pointer max-w-[230px]">
                        <option value="">Todas las carreras</option>
                        <option v-for="prog in studyPrograms" :key="prog.id" :value="prog.id">
                            {{ prog.name }}
                        </option>
                    </select>

                    <select v-model="statusFilter"
                            class="px-4 py-2.5 text-xs font-semibold border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none bg-white cursor-pointer">
                        <option value="">Todos los estados</option>
                        <option value="published">Publicados</option>
                        <option value="draft">Borradores</option>
                    </select>

                    <button v-if="searchQuery || statusFilter || programFilter"
                            @click="resetFilters"
                            type="button"
                            class="px-3.5 py-2.5 text-xs font-bold text-gray-500 hover:text-rose-600 bg-gray-100 hover:bg-rose-50 rounded-xl transition-all cursor-pointer">
                        Limpiar
                    </button>
                </div>
            </div>

            <!-- Stories Table -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                <div v-if="filteredStories.length > 0" class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-gray-50/70 border-b border-gray-100 text-[11px] font-bold text-gray-500 uppercase tracking-wider">
                                <th class="py-4 px-5">Caso de Éxito</th>
                                <th class="py-4 px-5">Egresado / Estudiante</th>
                                <th class="py-4 px-5">Fecha</th>
                                <th class="py-4 px-5">Estado</th>
                                <th class="py-4 px-5 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-sm">
                            <tr v-for="story in filteredStories" :key="story.id" class="hover:bg-slate-50/80 transition-colors">
                                <td class="py-4 px-5">
                                    <div class="flex items-center gap-4">
                                        <div class="relative w-16 h-12 rounded-xl overflow-hidden bg-gray-100 border border-gray-200 flex-shrink-0 flex items-center justify-center">
                                            <img v-if="story.cover_image_url" :src="story.cover_image_url" class="w-full h-full object-cover" :alt="story.title" />
                                            <i v-else class="bi bi-trophy text-gray-400 text-lg"></i>
                                            <span v-if="story.images?.length > 1"
                                                  class="absolute bottom-0.5 right-0.5 px-1.5 py-0.5 rounded bg-slate-900/80 text-white text-[9px] font-bold leading-none">
                                                +{{ story.images.length - 1 }}
                                            </span>
                                        </div>
                                        <div class="min-w-0 max-w-md">
                                            <div class="flex items-center gap-2">
                                                <div class="font-bold text-gray-900 truncate" :title="story.title">
                                                    {{ story.title }}
                                                </div>
                                                <span v-if="story.is_featured"
                                                      class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 shrink-0">
                                                    <i class="bi bi-star-fill text-[9px]"></i> Destacado
                                                </span>
                                            </div>
                                            <div class="text-xs text-gray-500 line-clamp-1 mt-0.5">
                                                {{ story.excerpt_text }}
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-4 px-5">
                                    <div class="font-bold text-gray-800 text-xs sm:text-sm">{{ story.student_name }}</div>
                                    <div v-if="story.current_position || story.company" class="text-xs text-indigo-600 font-medium mt-0.5">
                                        {{ [story.current_position, story.company].filter(Boolean).join(' · ') }}
                                    </div>
                                    <div class="flex flex-wrap items-center gap-1.5 mt-1">
                                        <span v-if="story.study_program?.name"
                                              class="inline-block px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[10px] font-semibold">
                                            {{ story.study_program.name }}
                                        </span>
                                        <span v-if="story.graduation_year"
                                              class="inline-block px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 text-[10px] font-semibold">
                                            Promoción {{ story.graduation_year }}
                                        </span>
                                    </div>
                                </td>
                                <td class="py-4 px-5 whitespace-nowrap">
                                    <div class="text-xs font-semibold text-gray-700">
                                        <i class="bi bi-calendar3 text-indigo-500 mr-1"></i>
                                        {{ story.formatted_date }}
                                    </div>
                                    <div class="text-[11px] text-gray-400 mt-0.5">{{ story.reading_time }}</div>
                                </td>
                                <td class="py-4 px-5">
                                    <button @click="toggleStatus(story)"
                                            type="button"
                                            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold transition-all cursor-pointer"
                                            :class="story.is_published
                                                ? 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200'
                                                : 'bg-amber-50 text-amber-700 hover:bg-amber-100 border border-amber-200'">
                                        <span class="w-1.5 h-1.5 rounded-full" :class="story.is_published ? 'bg-emerald-500' : 'bg-amber-500'"></span>
                                        {{ story.is_published ? 'Publicado' : 'Borrador' }}
                                    </button>
                                </td>
                                <td class="py-4 px-5 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5">
                                        <a v-if="story.is_published"
                                           :href="route('success-stories.show', story.slug)"
                                           target="_blank"
                                           title="Ver en web"
                                           class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-indigo-100 text-slate-600 hover:text-indigo-700 flex items-center justify-center transition-colors">
                                            <i class="bi bi-eye text-sm"></i>
                                        </a>
                                        <Link :href="route('admin.success-stories.edit', story.id)"
                                              title="Editar"
                                              class="w-8 h-8 rounded-lg bg-indigo-50 hover:bg-indigo-600 text-indigo-600 hover:text-white flex items-center justify-center transition-colors">
                                            <i class="bi bi-pencil-square text-sm"></i>
                                        </Link>
                                        <button @click="confirmDelete(story)"
                                                type="button"
                                                title="Eliminar"
                                                class="w-8 h-8 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white flex items-center justify-center transition-colors cursor-pointer">
                                            <i class="bi bi-trash3 text-sm"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Empty State -->
                <div v-else class="text-center py-16 px-4">
                    <div class="w-16 h-16 bg-amber-50 text-amber-500 rounded-2xl flex items-center justify-center mx-auto mb-4 text-2xl">
                        <i class="bi bi-trophy"></i>
                    </div>
                    <h3 class="text-base font-bold text-gray-800">No se encontraron casos de éxito</h3>
                    <p class="text-xs text-gray-500 mt-1 max-w-sm mx-auto">
                        {{ searchQuery || statusFilter || programFilter ? 'Prueba ajustando los filtros de búsqueda.' : 'Aún no hay casos de éxito registrados. Crea la primera historia destacada de un estudiante o egresado.' }}
                    </p>
                    <Link v-if="!searchQuery && !statusFilter && !programFilter"
                          :href="route('admin.success-stories.create')"
                          class="inline-flex items-center gap-2 mt-5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold px-4 py-2.5 rounded-xl shadow-md transition-all">
                        <i class="bi bi-plus-circle"></i> Registrar Primer Caso de Éxito
                    </Link>
                </div>
            </div>
        </div>

        <!-- Delete Confirmation Modal -->
        <Teleport to="body">
            <div v-if="deleteModal.show" class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/60 backdrop-blur-sm p-4">
                <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-gray-100">
                    <div class="flex items-center gap-4 mb-4">
                        <div class="w-12 h-12 rounded-2xl bg-rose-100 text-rose-600 flex items-center justify-center text-xl shrink-0">
                            <i class="bi bi-exclamation-triangle-fill"></i>
                        </div>
                        <div>
                            <h3 class="text-lg font-black text-gray-900">¿Eliminar caso de éxito?</h3>
                            <p class="text-xs text-gray-500">Esta acción eliminará el registro y todas sus fotos asociadas de forma permanente.</p>
                        </div>
                    </div>
                    <div class="bg-gray-50 p-3.5 rounded-2xl border border-gray-100 mb-6">
                        <div class="text-sm font-bold text-gray-800 line-clamp-1">{{ deleteModal.story?.title }}</div>
                        <div class="text-xs text-gray-500 mt-0.5">{{ deleteModal.story?.student_name }}</div>
                    </div>
                    <div class="flex justify-end gap-3">
                        <button @click="deleteModal = { show: false, story: null }"
                                type="button"
                                class="px-4 py-2.5 rounded-xl text-xs font-bold text-gray-600 bg-gray-100 hover:bg-gray-200 transition-colors cursor-pointer">
                            Cancelar
                        </button>
                        <button @click="performDelete"
                                type="button"
                                :disabled="deleting"
                                class="px-5 py-2.5 rounded-xl text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 shadow-lg shadow-rose-600/25 transition-all cursor-pointer disabled:opacity-50">
                            {{ deleting ? 'Eliminando...' : 'Sí, Eliminar' }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </AdminLayout>
</template>
