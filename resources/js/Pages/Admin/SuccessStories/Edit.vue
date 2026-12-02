<script setup>
import { computed, defineAsyncComponent, ref, watch } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import BlogGalleryUpload from '@/Components/BlogGalleryUpload.vue'

const RichTextEditor = defineAsyncComponent(() => import('@/Components/RichTextEditor.vue'))

const props = defineProps({
    story: {
        type: Object,
        required: true,
    },
    studyPrograms: {
        type: Array,
        default: () => [],
    },
})

const existingMainId = props.story.images?.find((img) => img.is_main)?.id
    ?? props.story.images?.[0]?.id
    ?? null

const form = useForm({
    _method: 'PUT',
    title: props.story.title ?? '',
    student_name: props.story.student_name ?? '',
    study_program_id: props.story.study_program_id ?? '',
    graduation_year: props.story.graduation_year ?? '',
    current_position: props.story.current_position ?? '',
    company: props.story.company ?? '',
    quote: props.story.quote ?? '',
    content: props.story.content ?? '',
    details: props.story.details ?? '',
    is_featured: Boolean(props.story.is_featured),
    is_published: Boolean(props.story.is_published),
    images: [],
    delete_images: [],
    main_image_id: existingMainId,
    main_image_index: null,
})

const clientErrors = ref({
    title: '',
    student_name: '',
    content: '',
})

const galleryError = computed(() => {
    if (form.errors.images) return form.errors.images
    const itemError = Object.entries(form.errors).find(([key]) => key.startsWith('images.'))
    return itemError ? itemError[1] : ''
})

function extractPlainText(html) {
    if (!html) return ''
    return String(html)
        .replace(/<[^>]*>/g, ' ')
        .replace(/&nbsp;/gi, ' ')
        .replace(/\u00A0/g, ' ')
        .trim()
}

watch(() => form.title, (val) => {
    if (val && val.trim().length > 0) {
        clientErrors.value.title = ''
    }
})

watch(() => form.student_name, (val) => {
    if (val && val.trim().length > 0) {
        clientErrors.value.student_name = ''
    }
})

watch(() => form.content, (val) => {
    if (extractPlainText(val).length > 0) {
        clientErrors.value.content = ''
    }
})

function submit() {
    clientErrors.value.title = form.title.trim() ? '' : 'El título del caso de éxito es obligatorio.'
    clientErrors.value.student_name = form.student_name.trim() ? '' : 'El nombre del estudiante o egresado es obligatorio.'
    clientErrors.value.content = extractPlainText(form.content) ? '' : 'El relato del caso de éxito es obligatorio.'

    if (clientErrors.value.title || clientErrors.value.student_name || clientErrors.value.content) {
        return
    }

    form.post(route('admin.success-stories.update', props.story.id), {
        forceFormData: true,
        preserveScroll: true,
    })
}
</script>

<template>
    <AdminLayout title="Editar Caso de Éxito">
        <Head :title="`Editar: ${story.title} - Panel Administrativo`" />

        <div class="max-w-4xl mx-auto space-y-6">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 bg-white p-6 rounded-2xl shadow-sm border border-gray-100">
                <div>
                    <h1 class="text-xl sm:text-2xl font-black text-gray-900 tracking-tight flex items-center gap-2.5">
                        <span class="p-2.5 bg-gradient-to-br from-amber-500 to-orange-600 text-white rounded-xl shadow-md shadow-amber-500/20">
                            <i class="bi bi-pencil-square text-lg"></i>
                        </span>
                        Editar Caso de Éxito
                    </h1>
                    <p class="text-xs sm:text-sm text-gray-500 mt-1 line-clamp-1">
                        Modificando: <span class="font-bold text-gray-700">{{ story.title }}</span>
                    </p>
                </div>

                <Link :href="route('admin.success-stories.index')"
                      class="inline-flex items-center gap-2 text-xs font-bold text-gray-600 bg-gray-100 hover:bg-gray-200 px-4 py-2.5 rounded-xl transition-all">
                    <i class="bi bi-arrow-left"></i> Volver a Casos de Éxito
                </Link>
            </div>

            <!-- Form -->
            <form @submit.prevent="submit" class="bg-white p-6 sm:p-8 rounded-2xl shadow-sm border border-gray-100 space-y-6">
                <!-- Title -->
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">
                        Título del Caso de Éxito <span class="text-rose-500">*</span>
                    </label>
                    <input v-model="form.title"
                           type="text"
                           placeholder="Título del caso de éxito..."
                           class="w-full px-4 py-3 text-sm border rounded-xl focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none transition-all font-semibold"
                           :class="(form.errors.title || clientErrors.title) ? 'border-rose-400 bg-rose-50/30' : 'border-gray-200'" />
                    <p v-if="form.errors.title || clientErrors.title" class="text-rose-500 text-xs font-semibold mt-1.5">
                        {{ form.errors.title || clientErrors.title }}
                    </p>
                </div>

                <!-- Student & Academic Info -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">
                            Nombre del Estudiante o Egresado <span class="text-rose-500">*</span>
                        </label>
                        <input v-model="form.student_name"
                               type="text"
                               placeholder="Nombre del estudiante o egresado"
                               class="w-full px-4 py-3 text-sm border rounded-xl focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none transition-all"
                               :class="(form.errors.student_name || clientErrors.student_name) ? 'border-rose-400 bg-rose-50/30' : 'border-gray-200'" />
                        <p v-if="form.errors.student_name || clientErrors.student_name" class="text-rose-500 text-xs font-semibold mt-1.5">
                            {{ form.errors.student_name || clientErrors.student_name }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">
                            Programa de Estudios <span class="text-gray-400 font-normal">(Opcional)</span>
                        </label>
                        <select v-model="form.study_program_id"
                                class="w-full px-4 py-3 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none bg-white transition-all">
                            <option value="">Seleccionar programa...</option>
                            <option v-for="prog in studyPrograms" :key="prog.id" :value="prog.id">
                                {{ prog.name }}
                            </option>
                        </select>
                        <p v-if="form.errors.study_program_id" class="text-rose-500 text-xs font-semibold mt-1.5">
                            {{ form.errors.study_program_id }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">
                            Cargo o Logro Actual <span class="text-gray-400 font-normal">(Opcional)</span>
                        </label>
                        <input v-model="form.current_position"
                               type="text"
                               placeholder="Ej. Analista Contable Senior"
                               class="w-full px-4 py-3 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none transition-all" />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">
                                Empresa / Institución
                            </label>
                            <input v-model="form.company"
                                   type="text"
                                   placeholder="Ej. Agroindustrial Paramonga"
                                   class="w-full px-4 py-3 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none transition-all" />
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">
                                Promoción / Año
                            </label>
                            <input v-model="form.graduation_year"
                                   type="text"
                                   maxlength="20"
                                   placeholder="Ej. 2023"
                                   class="w-full px-4 py-3 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none transition-all" />
                        </div>
                    </div>
                </div>

                <!-- Highlighted Testimonial Quote -->
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">
                        Cita o Testimonio Destacado <span class="text-gray-400 font-normal">(Opcional)</span>
                    </label>
                    <textarea v-model="form.quote"
                              rows="2"
                              maxlength="1000"
                              placeholder="Frase inspiradora del estudiante o egresado..."
                              class="w-full px-4 py-3 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none transition-all"></textarea>
                    <p v-if="form.errors.quote" class="text-rose-500 text-xs font-semibold mt-1.5">
                        {{ form.errors.quote }}
                    </p>
                </div>

                <!-- Multi-Image Photo Gallery -->
                <BlogGalleryUpload
                    :existingImages="story.images || []"
                    v-model:images="form.images"
                    v-model:deleteImages="form.delete_images"
                    v-model:mainImageId="form.main_image_id"
                    v-model:mainImageIndex="form.main_image_index"
                    :errorMessage="galleryError"
                    label="Galería de Fotos del Caso de Éxito"
                    description="Administra las fotos registradas, elige la portada principal o sube nuevas imágenes para el carrusel. Formatos: PNG, JPG, WEBP, GIF, AVIF (Máx. 10MB c/u)."
                />

                <!-- Main Story Content -->
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">
                        Historia / Relato Principal <span class="text-rose-500">*</span>
                    </label>
                    <RichTextEditor
                        v-model="form.content"
                        placeholder="Narra la trayectoria, retos superados y logros alcanzados..."
                        :hasError="Boolean(form.errors.content || clientErrors.content)"
                    />
                    <p v-if="form.errors.content || clientErrors.content" class="text-rose-500 text-xs font-semibold mt-1.5">
                        {{ form.errors.content || clientErrors.content }}
                    </p>
                </div>

                <!-- Complementary Details -->
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">
                        Logros Adicionales o Detalles Complementarios <span class="text-gray-400 font-normal">(Opcional)</span>
                    </label>
                    <RichTextEditor
                        v-model="form.details"
                        compact
                        placeholder="Certificaciones, reconocimientos o consejos..."
                        :hasError="Boolean(form.errors.details)"
                    />
                    <p v-if="form.errors.details" class="text-rose-500 text-xs font-semibold mt-1.5">
                        {{ form.errors.details }}
                    </p>
                </div>

                <!-- Switches -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="flex items-center justify-between p-4 rounded-2xl bg-amber-50/70 border border-amber-100">
                        <div>
                            <div class="text-sm font-bold text-gray-800">Historia Destacada</div>
                            <div class="text-xs text-gray-500">Prioriza este caso en el listado público de Bolsa de Trabajo.</div>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" v-model="form.is_featured" class="sr-only peer" />
                            <div class="w-11 h-6 bg-gray-300 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-amber-500"></div>
                        </label>
                    </div>

                    <div class="flex items-center justify-between p-4 rounded-2xl bg-indigo-50/60 border border-indigo-100">
                        <div>
                            <div class="text-sm font-bold text-gray-800">Estado de Publicación</div>
                            <div class="text-xs text-gray-500">Visible públicamente en Bolsa de Trabajo cuando está activo.</div>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" v-model="form.is_published" class="sr-only peer" />
                            <div class="w-11 h-6 bg-gray-300 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600"></div>
                        </label>
                    </div>
                </div>

                <!-- Actions -->
                <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100">
                    <Link :href="route('admin.success-stories.index')"
                          class="px-5 py-2.5 rounded-xl text-xs font-bold text-gray-600 bg-gray-100 hover:bg-gray-200 transition-colors">
                        Cancelar
                    </Link>
                    <button type="submit"
                            :disabled="form.processing"
                            class="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl text-xs font-bold text-white bg-gradient-to-r from-indigo-600 to-purple-600 hover:from-indigo-700 hover:to-purple-700 shadow-lg shadow-indigo-600/25 transition-all cursor-pointer disabled:opacity-50">
                        <i class="bi bi-save2-fill"></i>
                        {{ form.processing ? 'Actualizando...' : 'Actualizar Caso de Éxito' }}
                    </button>
                </div>
            </form>
        </div>
    </AdminLayout>
</template>
