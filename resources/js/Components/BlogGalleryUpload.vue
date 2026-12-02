<script setup>
import { ref } from 'vue';

const props = defineProps({
    existingImages: {
        type: Array,
        default: () => [],
    },
    images: {
        type: Array,
        default: () => [],
    },
    deleteImages: {
        type: Array,
        default: () => [],
    },
    mainImageId: {
        type: [Number, null],
        default: null,
    },
    mainImageIndex: {
        type: [Number, null],
        default: 0,
    },
    errorMessage: {
        type: String,
        default: '',
    },
    label: {
        type: String,
        default: 'Galería de Fotos de Portada',
    },
    description: {
        type: String,
        default: 'Sube una o varias fotos para ilustrar la noticia. Si agregas más de una, se mostrarán en un carrusel interactivo. Formatos: PNG, JPG, WEBP, GIF, AVIF (Máx. 10MB c/u).',
    },
});

const emit = defineEmits([
    'update:images',
    'update:deleteImages',
    'update:mainImageId',
    'update:mainImageIndex',
]);

const MAX_FILES = 20;
const MAX_FILE_BYTES = 10 * 1024 * 1024;
const ALLOWED_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'];

const newPreviews = ref([]);
const isDragging = ref(false);
const localError = ref('');

const isEditMode = () => props.existingImages.length > 0 || props.mainImageId !== null;

function formatBytes(bytes) {
    if (!bytes) return '0 Bytes';
    const k = 1024;
    const sizes = ['Bytes', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return `${parseFloat((bytes / Math.pow(k, i)).toFixed(2))} ${sizes[i]}`;
}

function getExistingImageUrl(img) {
    if (!img) return '';
    if (img.url) return img.url;
    if (img.path) {
        return img.path.startsWith('http') ? img.path : `/storage/${img.path.replace(/^\//, '')}`;
    }
    return '';
}

function syncNewImages() {
    emit('update:images', newPreviews.value.map((item) => item.file));
}

function processFiles(fileList) {
    localError.value = '';
    const incoming = Array.from(fileList || []);
    if (incoming.length === 0) return;

    const remainingExisting = props.existingImages.filter(
        (img) => !props.deleteImages.includes(img.id)
    ).length;

    for (const file of incoming) {
        if (!ALLOWED_TYPES.includes(file.type)) {
            localError.value = `El archivo "${file.name}" no tiene un formato válido (PNG, JPG, WEBP, GIF o AVIF).`;
            continue;
        }
        if (file.size > MAX_FILE_BYTES) {
            localError.value = `La imagen "${file.name}" supera el tamaño máximo de 10 MB.`;
            continue;
        }
        if (remainingExisting + newPreviews.value.length >= MAX_FILES) {
            localError.value = `Solo puedes adjuntar hasta ${MAX_FILES} imágenes por publicación.`;
            break;
        }

        const alreadyQueued = newPreviews.value.some(
            (p) => p.name === file.name && p.sizeRaw === file.size
        );
        if (alreadyQueued) continue;

        const reader = new FileReader();
        reader.onload = (e) => {
            newPreviews.value.push({
                file,
                name: file.name,
                size: formatBytes(file.size),
                sizeRaw: file.size,
                preview: e.target.result,
            });

            // Auto-select first uploaded photo as main if nothing else is main
            if (props.mainImageId === null && (props.mainImageIndex === null || props.mainImageIndex === undefined)) {
                emit('update:mainImageIndex', 0);
            }

            syncNewImages();
        };
        reader.readAsDataURL(file);
    }
}

function handleFileChange(event) {
    if (event.target.files && event.target.files.length > 0) {
        processFiles(event.target.files);
        event.target.value = '';
    }
}

function handleDrop(event) {
    isDragging.value = false;
    if (event.dataTransfer?.files && event.dataTransfer.files.length > 0) {
        processFiles(event.dataTransfer.files);
    }
}

function removeNewFile(index) {
    newPreviews.value.splice(index, 1);

    if (props.mainImageIndex === index) {
        if (newPreviews.value.length > 0) {
            emit('update:mainImageIndex', 0);
        } else {
            emit('update:mainImageIndex', isEditMode() ? null : 0);
        }
    } else if (props.mainImageIndex !== null && props.mainImageIndex > index) {
        emit('update:mainImageIndex', props.mainImageIndex - 1);
    }

    syncNewImages();
}

function clearAllNewFiles() {
    newPreviews.value = [];
    localError.value = '';
    emit('update:images', []);
    emit('update:mainImageIndex', isEditMode() ? null : 0);
}

function setMainNewIndex(index) {
    emit('update:mainImageIndex', index);
    emit('update:mainImageId', null);
}

function setMainExistingId(imageId) {
    if (props.deleteImages.includes(imageId)) return;
    emit('update:mainImageId', imageId);
    emit('update:mainImageIndex', null);
}

function toggleDeleteExisting(imageId) {
    const updated = [...props.deleteImages];
    const idx = updated.indexOf(imageId);

    if (idx === -1) {
        updated.push(imageId);
        if (props.mainImageId === imageId) {
            const fallback = props.existingImages.find(
                (img) => img.id !== imageId && !updated.includes(img.id)
            );
            emit('update:mainImageId', fallback ? fallback.id : null);
            if (!fallback && newPreviews.value.length > 0) {
                emit('update:mainImageIndex', 0);
            }
        }
    } else {
        updated.splice(idx, 1);
        if (props.mainImageId === null && props.mainImageIndex === null) {
            emit('update:mainImageId', imageId);
        }
    }

    emit('update:deleteImages', updated);
}
</script>

<template>
    <div class="space-y-4">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-gray-700">
                    {{ label }} <span class="text-gray-400 font-normal">(Opcional — Múltiples fotos)</span>
                </label>
                <p class="text-xs text-gray-500 mt-0.5">
                    {{ description }}
                </p>
            </div>
            <button
                v-if="newPreviews.length > 0"
                type="button"
                @click="clearAllNewFiles"
                class="text-xs font-semibold text-rose-600 hover:text-rose-700 hover:underline inline-flex items-center gap-1 cursor-pointer shrink-0"
            >
                <i class="bi bi-trash"></i>
                <span>Quitar nuevas ({{ newPreviews.length }})</span>
            </button>
        </div>

        <!-- Existing Registered Photos (Edit View) -->
        <div v-if="existingImages.length > 0" class="space-y-3">
            <h4 class="text-xs font-bold uppercase tracking-wider text-gray-600 flex items-center gap-1.5">
                <i class="bi bi-images text-purple-600"></i>
                <span>Fotos Registradas Actualmente ({{ existingImages.length }})</span>
            </h4>

            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-4">
                <div
                    v-for="img in existingImages"
                    :key="img.id"
                    :class="[
                        'relative group rounded-2xl border overflow-hidden shadow-sm transition-all duration-200',
                        deleteImages.includes(img.id)
                            ? 'border-rose-400 bg-rose-50/50 opacity-65'
                            : mainImageId === img.id
                                ? 'border-purple-500 ring-2 ring-purple-200 bg-white'
                                : 'border-gray-200 bg-white hover:border-gray-300'
                    ]"
                >
                    <div class="aspect-video w-full bg-gray-100 relative overflow-hidden flex items-center justify-center">
                        <img :src="getExistingImageUrl(img)" alt="Foto de la publicación" class="w-full h-full object-cover" />

                        <!-- Marked for deletion overlay -->
                        <div
                            v-if="deleteImages.includes(img.id)"
                            class="absolute inset-0 bg-rose-900/65 backdrop-blur-[1px] flex flex-col items-center justify-center text-white p-2 text-center z-10"
                        >
                            <i class="bi bi-trash-fill text-xl text-rose-200 mb-1"></i>
                            <span class="text-[10px] font-bold uppercase tracking-wider">Marcada para eliminar</span>
                            <button
                                type="button"
                                @click="toggleDeleteExisting(img.id)"
                                class="mt-1.5 px-2.5 py-0.5 bg-white text-rose-700 text-[10px] font-extrabold rounded-md hover:bg-gray-100 transition-colors cursor-pointer"
                            >
                                Deshacer
                            </button>
                        </div>

                        <!-- Main Badge / Button -->
                        <div v-if="!deleteImages.includes(img.id)" class="absolute top-2 left-2 z-20">
                            <button
                                type="button"
                                @click="setMainExistingId(img.id)"
                                :class="[
                                    'px-2 py-1 rounded-lg text-[10px] font-bold shadow-md transition-all flex items-center gap-1 backdrop-blur-md cursor-pointer',
                                    mainImageId === img.id
                                        ? 'bg-amber-500 text-white'
                                        : 'bg-black/60 text-white hover:bg-black/80'
                                ]"
                            >
                                <i :class="['bi', mainImageId === img.id ? 'bi-star-fill text-yellow-200' : 'bi-star']"></i>
                                <span>{{ mainImageId === img.id ? 'Principal' : 'Elegir' }}</span>
                            </button>
                        </div>

                        <!-- Delete Toggle Button -->
                        <button
                            v-if="!deleteImages.includes(img.id)"
                            type="button"
                            @click="toggleDeleteExisting(img.id)"
                            class="absolute top-2 right-2 w-6 h-6 rounded-full bg-rose-600 hover:bg-rose-700 text-white flex items-center justify-center text-xs shadow-md transition-transform hover:scale-110 z-20 cursor-pointer"
                            title="Marcar para eliminar"
                        >
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Upload Drag & Drop Area -->
        <div class="space-y-2">
            <h4 v-if="existingImages.length > 0" class="text-xs font-bold uppercase tracking-wider text-gray-600 flex items-center gap-1.5 pt-2 border-t border-gray-100">
                <i class="bi bi-cloud-arrow-up text-purple-600"></i>
                <span>Agregar Nuevas Fotos a la Galería</span>
            </h4>

            <div
                :class="[
                    'relative border-2 border-dashed rounded-2xl p-6 text-center transition-all duration-200 group',
                    isDragging
                        ? 'border-purple-500 bg-purple-50/50'
                        : 'border-gray-300 hover:border-purple-400 bg-gray-50/50 hover:bg-purple-50/20'
                ]"
                @dragover.prevent="isDragging = true"
                @dragleave.prevent="isDragging = false"
                @drop.prevent="handleDrop"
            >
                <input
                    type="file"
                    multiple
                    accept="image/png,image/jpeg,image/jpg,image/gif,image/webp,image/avif"
                    @change="handleFileChange"
                    class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10"
                />
                <div class="space-y-2 pointer-events-none">
                    <div class="w-12 h-12 mx-auto rounded-xl bg-purple-100 text-purple-600 flex items-center justify-center text-2xl group-hover:scale-110 transition-transform">
                        <i class="bi bi-images"></i>
                    </div>
                    <div>
                        <p class="text-sm font-bold text-gray-700">Haz clic o arrastra fotos para la galería aquí</p>
                        <p class="text-xs text-gray-500 mt-1">
                            Puedes seleccionar varias imágenes a la vez (PNG, JPG, WEBP, GIF, AVIF — Máx. 10MB c/u)
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Errors -->
        <p v-if="localError || errorMessage" class="text-xs text-rose-500 font-medium">
            {{ localError || errorMessage }}
        </p>

        <!-- New Previews Grid -->
        <div v-if="newPreviews.length > 0" class="space-y-3 pt-1">
            <div class="flex flex-wrap items-center justify-between gap-2 text-xs font-semibold text-gray-600">
                <span>Fotos seleccionadas ({{ newPreviews.length }})</span>
                <span class="text-purple-600 font-medium text-[11px] flex items-center gap-1">
                    <i class="bi bi-star-fill text-amber-400"></i> Haz clic en "Elegir" / "Principal" para destacar la portada
                </span>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-4">
                <div
                    v-for="(item, idx) in newPreviews"
                    :key="`${item.name}-${item.sizeRaw}`"
                    :class="[
                        'relative group rounded-2xl border bg-white overflow-hidden shadow-sm transition-all duration-200',
                        mainImageIndex === idx && mainImageId === null
                            ? 'border-purple-500 ring-2 ring-purple-200'
                            : 'border-gray-200 hover:border-gray-300'
                    ]"
                >
                    <div class="aspect-video w-full bg-gray-100 relative overflow-hidden flex items-center justify-center">
                        <img :src="item.preview" :alt="item.name" class="w-full h-full object-cover" />

                        <!-- Main Badge / Action -->
                        <div class="absolute top-2 left-2 z-20">
                            <button
                                type="button"
                                @click="setMainNewIndex(idx)"
                                :class="[
                                    'px-2 py-1 rounded-lg text-[10px] font-bold shadow-md transition-all flex items-center gap-1 backdrop-blur-md cursor-pointer',
                                    mainImageIndex === idx && mainImageId === null
                                        ? 'bg-amber-500 text-white'
                                        : 'bg-black/60 text-white hover:bg-black/80'
                                ]"
                            >
                                <i :class="['bi', mainImageIndex === idx && mainImageId === null ? 'bi-star-fill text-yellow-200' : 'bi-star']"></i>
                                <span>{{ mainImageIndex === idx && mainImageId === null ? 'Principal' : 'Elegir' }}</span>
                            </button>
                        </div>

                        <!-- Remove Button -->
                        <button
                            type="button"
                            @click="removeNewFile(idx)"
                            class="absolute top-2 right-2 w-6 h-6 rounded-full bg-rose-600 hover:bg-rose-700 text-white flex items-center justify-center text-xs shadow-md transition-transform hover:scale-110 z-20 cursor-pointer"
                            title="Quitar foto"
                        >
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                    <div class="px-2.5 py-1.5 bg-white border-t border-gray-100 flex items-center justify-between gap-2 text-[10px] text-gray-500">
                        <span class="truncate font-medium">{{ item.name }}</span>
                        <span class="shrink-0 font-semibold text-gray-400">{{ item.size }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
