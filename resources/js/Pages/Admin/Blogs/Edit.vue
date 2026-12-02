<script setup>
import { computed, defineAsyncComponent, ref, watch } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import BlogGalleryUpload from '@/Components/BlogGalleryUpload.vue'

const RichTextEditor = defineAsyncComponent(() => import('@/Components/RichTextEditor.vue'))

const props = defineProps({
    blog: {
        type: Object,
        required: true,
    },
})

const initialMainImageId = props.blog.images?.find((img) => img.is_main)?.id
    ?? props.blog.images?.[0]?.id
    ?? null

const form = useForm({
    _method: 'PUT',
    title: props.blog.title || '',
    content: props.blog.content || '',
    details: props.blog.details || '',
    is_published: Boolean(props.blog.is_published),
    images: [],
    main_image_index: null,
    main_image_id: initialMainImageId,
    delete_images: [],
})

const clientErrors = ref({
    title: '',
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

watch(() => form.content, (val) => {
    if (extractPlainText(val).length > 0) {
        clientErrors.value.content = ''
    }
})

function submit() {
    clientErrors.value.title = form.title.trim() ? '' : 'El título de la publicación es obligatorio.'
    clientErrors.value.content = extractPlainText(form.content) ? '' : 'El contenido del blog es obligatorio.'

    if (clientErrors.value.title || clientErrors.value.content) {
        return
    }

    form.post(route('admin.blogs.update', props.blog.id), {
        preserveScroll: true,
        forceFormData: true,
    })
}
</script>

<template>
    <AdminLayout title="Editar Noticia / Blog">
        <Head :title="`Editar: ${blog.title} - Panel Administrativo`" />

        <div class="max-w-4xl mx-auto space-y-6">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 bg-white p-6 rounded-2xl shadow-sm border border-gray-100">
                <div>
                    <h1 class="text-xl sm:text-2xl font-black text-gray-900 tracking-tight flex items-center gap-2.5">
                        <span class="p-2.5 bg-gradient-to-br from-indigo-500 to-purple-600 text-white rounded-xl shadow-md shadow-indigo-500/20">
                            <i class="bi bi-pencil-square text-lg"></i>
                        </span>
                        Editar Noticia / Publicación
                    </h1>
                    <p class="text-xs sm:text-sm text-gray-500 mt-1">
                        Actualiza el contenido enriquecido, galería de imágenes o visibilidad del artículo en el portal web.
                    </p>
                </div>

                <Link :href="route('admin.blogs.index')"
                      class="inline-flex items-center gap-2 text-xs font-bold text-gray-600 bg-gray-100 hover:bg-gray-200 px-4 py-2.5 rounded-xl transition-all">
                    <i class="bi bi-arrow-left"></i> Volver a Noticias
                </Link>
            </div>

            <!-- Form -->
            <form @submit.prevent="submit" class="bg-white p-6 sm:p-8 rounded-2xl shadow-sm border border-gray-100 space-y-6">
                <!-- Title -->
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">
                        Título de la Noticia <span class="text-rose-500">*</span>
                    </label>
                    <input v-model="form.title"
                           type="text"
                           maxlength="255"
                           placeholder="Ingresa un título descriptivo y llamativo..."
                           class="w-full text-sm px-4 py-3 border rounded-xl focus:ring-2 focus:ring-purple-500/20 focus:border-purple-500 transition-all"
                           :class="(form.errors.title || clientErrors.title) ? 'border-rose-400 bg-rose-50/20' : 'border-gray-300'" />
                    <p v-if="form.errors.title || clientErrors.title" class="text-xs text-rose-500 mt-1 font-medium">
                        {{ form.errors.title || clientErrors.title }}
                    </p>
                </div>

                <!-- Slug info -->
                <div class="p-3 bg-gray-50 rounded-xl border border-gray-200 flex flex-wrap items-center justify-between gap-2 text-xs text-gray-500">
                    <div class="flex items-center gap-2">
                        <i class="bi bi-link-45deg text-lg text-purple-600"></i>
                        <span>Enlace permanente: <code class="font-bold text-gray-800">/blog/{{ blog.slug }}</code></span>
                    </div>
                    <a v-if="blog.is_published"
                       :href="route('blog.show', blog.slug)"
                       target="_blank"
                       rel="noopener noreferrer"
                       class="inline-flex items-center gap-1 font-bold text-purple-600 hover:text-purple-800 transition-colors">
                        Ver publicación <i class="bi bi-box-arrow-up-right"></i>
                    </a>
                </div>

                <!-- Multi-Image Gallery Management -->
                <BlogGalleryUpload
                    :existing-images="blog.images || []"
                    v-model:images="form.images"
                    v-model:delete-images="form.delete_images"
                    v-model:main-image-id="form.main_image_id"
                    v-model:main-image-index="form.main_image_index"
                    :error-message="galleryError"
                />

                <!-- Main Content (CKEditor 5) -->
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider">
                            Contenido Principal de la Noticia <span class="text-rose-500">*</span>
                        </label>
                        <span class="text-[11px] font-medium text-purple-600 bg-purple-50 px-2.5 py-0.5 rounded-full">
                            Editor Enriquecido
                        </span>
                    </div>
                    <RichTextEditor
                        v-model="form.content"
                        placeholder="Redacta y da formato al cuerpo principal del artículo (títulos, listas, enlaces, citas, tablas)..."
                        :has-error="Boolean(form.errors.content || clientErrors.content)"
                        :disabled="form.processing"
                    />
                    <p v-if="form.errors.content || clientErrors.content" class="text-xs text-rose-500 mt-1 font-medium">
                        {{ form.errors.content || clientErrors.content }}
                    </p>
                </div>

                <!-- Additional Details (CKEditor 5 Compact) -->
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">
                        Detalles Adicionales o Notas (Opcional)
                    </label>
                    <RichTextEditor
                        v-model="form.details"
                        :compact="true"
                        placeholder="Información adicional, enlaces de referencia, agradecimientos, fechas o notas al pie..."
                        :has-error="Boolean(form.errors.details)"
                        :disabled="form.processing"
                    />
                    <p v-if="form.errors.details" class="text-xs text-rose-500 mt-1 font-medium">{{ form.errors.details }}</p>
                </div>

                <!-- Publication Status Switch -->
                <div class="flex items-center justify-between p-4 bg-purple-50/40 rounded-xl border border-purple-100">
                    <div>
                        <span class="text-xs font-bold text-gray-900 block">Estado de Publicación</span>
                        <span class="text-xs text-gray-500">Marca para hacerla visible de inmediato o desmarca para guardarla como borrador.</span>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input v-model="form.is_published" type="checkbox" class="sr-only peer" />
                        <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-purple-600"></div>
                    </label>
                </div>

                <!-- Submit / Actions -->
                <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100">
                    <Link :href="route('admin.blogs.index')"
                          class="px-5 py-2.5 text-xs font-bold text-gray-600 hover:bg-gray-100 rounded-xl transition-colors">
                        Cancelar
                    </Link>
                    <button type="submit"
                            :disabled="form.processing"
                            class="inline-flex items-center gap-2 px-6 py-2.5 bg-gradient-to-r from-purple-600 to-indigo-600 hover:from-purple-700 hover:to-indigo-700 text-white font-bold text-xs rounded-xl shadow-md shadow-purple-500/20 transition-all disabled:opacity-50">
                        <i v-if="form.processing" class="bi bi-arrow-repeat animate-spin"></i>
                        <i v-else class="bi bi-check2-circle text-base"></i>
                        <span>{{ form.processing ? 'Actualizando Noticia...' : 'Guardar Cambios' }}</span>
                    </button>
                </div>
            </form>
        </div>
    </AdminLayout>
</template>
