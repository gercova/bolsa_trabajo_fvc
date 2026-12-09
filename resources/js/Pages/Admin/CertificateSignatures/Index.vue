<script setup>
import { ref, computed, onBeforeUnmount, onMounted, watch, nextTick } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { route } from '@/route';
import { fitSignatureTexts } from '@/Utils/fitSignatureTexts';

const props = defineProps({
    signatures: {
        type: Array,
        default: () => [],
    },
    courses: {
        type: Array,
        default: () => [],
    },
    totalSignatures: {
        type: Number,
        default: 0,
    },
    activeSignatures: {
        type: Number,
        default: 0,
    },
    globalSignatures: {
        type: Number,
        default: 0,
    },
    coursesCoveredCount: {
        type: Number,
        default: 0,
    },
    courseCoverage: {
        type: Array,
        default: () => [],
    },
    hasActiveDirector: {
        type: Boolean,
        default: false,
    },
    search: {
        type: String,
        default: '',
    },
    courseId: {
        type: String,
        default: '',
    },
    status: {
        type: String,
        default: '',
    },
});

// Filters
const filterSearch = ref(props.search || '');
const filterCourseId = ref(props.courseId || '');
const filterStatus = ref(props.status ?? '');

const applyFilters = () => {
    router.get(
        route('admin.certificate-signatures.index'),
        {
            search: filterSearch.value || undefined,
            course_id: filterCourseId.value || undefined,
            status: filterStatus.value !== '' ? filterStatus.value : undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        }
    );
};

const clearFilters = () => {
    filterSearch.value = '';
    filterCourseId.value = '';
    filterStatus.value = '';
    router.get(route('admin.certificate-signatures.index'), {}, { preserveScroll: true });
};

// Toggle Active Status
const togglingId = ref(null);
const toggleStatus = (sig) => {
    togglingId.value = sig.id;
    router.patch(
        route('admin.certificate-signatures.toggle-status', sig.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                togglingId.value = null;
            },
        }
    );
};

// Modal State (Create / Edit)
const isModalOpen = ref(false);
const isEditing = ref(false);
const editingId = ref(null);
const editingRoleKey = ref('');
const courseFilterInModal = ref('');

const sealPreviewUrl = ref('');
const signaturePreviewUrl = ref('');
const createdObjectUrls = [];

const form = useForm({
    signer_name: '',
    position_title: '',
    institution_label: 'I.E.S.T.P. “F.V.C”',
    seal_position: 'left',
    display_order: 1,
    applies_to_all_courses: false,
    is_director: false,
    course_ids: [],
    is_active: true,
    seal_image: null,
    signature_image: null,
});

const cleanupObjectUrls = () => {
    while (createdObjectUrls.length > 0) {
        URL.revokeObjectURL(createdObjectUrls.pop());
    }
};

onBeforeUnmount(() => {
    cleanupObjectUrls();
});

const runSigTextFit = async () => {
    await nextTick();
    fitSignatureTexts();
};

onMounted(() => {
    runSigTextFit();
    if (document.fonts && document.fonts.ready) {
        document.fonts.ready.then(runSigTextFit);
    }
});

watch(
    () => [props.signatures, isModalOpen.value, form.signer_name, form.position_title, form.institution_label],
    () => {
        runSigTextFit();
    },
    { deep: true }
);

const previewRoleKey = computed(() => (form.is_director ? 'director' : editingRoleKey.value));

const coursesWithoutDirector = computed(() => props.courseCoverage.filter((course) => !course.has_director));

const filteredModalCourses = computed(() => {
    const q = courseFilterInModal.value.trim().toLowerCase();
    if (!q) {
        return props.courses;
    }
    return props.courses.filter((c) => (c.name || '').toLowerCase().includes(q));
});

const openCreateModal = () => {
    isEditing.value = false;
    editingId.value = null;
    editingRoleKey.value = '';
    courseFilterInModal.value = '';
    form.reset();
    form.clearErrors();
    form.institution_label = 'I.E.S.T.P. “F.V.C”';
    form.seal_position = 'left';
    form.display_order = (props.totalSignatures || 0) + 1;
    form.applies_to_all_courses = false;
    form.is_director = false;
    form.course_ids = [];
    form.is_active = true;
    form.seal_image = null;
    form.signature_image = null;
    sealPreviewUrl.value = '';
    signaturePreviewUrl.value = '';
    isModalOpen.value = true;
};

const openEditModal = (sig) => {
    isEditing.value = true;
    editingId.value = sig.id;
    editingRoleKey.value = sig.role_key || '';
    courseFilterInModal.value = '';
    form.clearErrors();
    form.signer_name = sig.signer_name || '';
    form.position_title = sig.position_title || '';
    form.institution_label = sig.institution_label || '';
    form.seal_position = sig.seal_position || 'left';
    form.display_order = sig.display_order || 1;
    form.applies_to_all_courses = Boolean(sig.applies_to_all_courses);
    form.is_director = Boolean(sig.is_director);
    form.course_ids = Array.isArray(sig.courses) ? sig.courses.map((c) => c.id) : [];
    form.is_active = Boolean(sig.is_active);
    form.seal_image = null;
    form.signature_image = null;
    sealPreviewUrl.value = sig.seal_url || '';
    signaturePreviewUrl.value = sig.signature_url || '';
    isModalOpen.value = true;
};

const closeModal = () => {
    isModalOpen.value = false;
    form.clearErrors();
};

const handleSealFileChange = (event) => {
    const file = event.target?.files?.[0];
    if (!file) {
        return;
    }
    form.seal_image = file;
    const objUrl = URL.createObjectURL(file);
    createdObjectUrls.push(objUrl);
    sealPreviewUrl.value = objUrl;
};

const handleSignatureFileChange = (event) => {
    const file = event.target?.files?.[0];
    if (!file) {
        return;
    }
    form.signature_image = file;
    const objUrl = URL.createObjectURL(file);
    createdObjectUrls.push(objUrl);
    signaturePreviewUrl.value = objUrl;
};

const toggleCourseSelection = (courseId) => {
    const idx = form.course_ids.indexOf(courseId);
    if (idx === -1) {
        form.course_ids = [...form.course_ids, courseId];
    } else {
        form.course_ids = form.course_ids.filter((id) => id !== courseId);
    }
};

const selectAllCourses = () => {
    form.course_ids = props.courses.map((c) => c.id);
};

const clearSelectedCourses = () => {
    form.course_ids = [];
};

const submitForm = () => {
    if (isEditing.value) {
        form.transform((data) => ({
            ...data,
            _method: 'put',
        })).post(route('admin.certificate-signatures.update', editingId.value), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                closeModal();
            },
        });
    } else {
        form.post(route('admin.certificate-signatures.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                closeModal();
            },
        });
    }
};

// Delete confirmation
const isDeleteModalOpen = ref(false);
const itemToDelete = ref(null);
const deleting = ref(false);

const confirmDelete = (sig) => {
    itemToDelete.value = sig;
    isDeleteModalOpen.value = true;
};

const executeDelete = () => {
    if (!itemToDelete.value) {
        return;
    }
    deleting.value = true;
    router.delete(route('admin.certificate-signatures.destroy', itemToDelete.value.id), {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false;
            isDeleteModalOpen.value = false;
            itemToDelete.value = null;
        },
    });
};
</script>

<template>
    <Head title="Configuración de Firmas y Sellos de Certificados" />

    <AdminLayout>
        <div class="space-y-6">
            <!-- Page Header & Sub-Navigation Card -->
            <div class="bg-white rounded-2xl border border-gray-200/80 shadow-xs overflow-hidden">
                <div class="p-6 flex flex-col md:flex-row md:items-center justify-between gap-4 border-b border-gray-100">
                    <div>
                        <h1 class="text-2xl font-extrabold text-gray-900 tracking-tight flex items-center gap-2.5">
                            <span class="w-10 h-10 rounded-xl bg-purple-100 text-purple-700 flex items-center justify-center text-xl">
                                <i class="bi bi-pen-fill"></i>
                            </span>
                            Firmas y Sellos de Certificados
                        </h1>
                        <p class="text-sm text-gray-500 mt-1">
                            Configure las autoridades firmantes, sus firmas digitales acompañadas por sellos oficiales y los cursos donde se imprimen.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2.5">
                        <Link
                            :href="route('admin.certificates.index')"
                            class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs sm:text-sm font-bold transition"
                        >
                            <i class="bi bi-arrow-left"></i>
                            <span>Volver a Certificados</span>
                        </Link>
                        <button
                            type="button"
                            @click="openCreateModal"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-purple-600 hover:bg-purple-700 text-white text-xs sm:text-sm font-bold shadow-sm shadow-purple-500/25 transition cursor-pointer"
                        >
                            <i class="bi bi-plus-circle-fill"></i>
                            <span>Nueva Firma y Sello</span>
                        </button>
                    </div>
                </div>

                <!-- Sub-Navigation Tabs -->
                <div class="px-6 bg-gray-50/60 flex items-center gap-1 overflow-x-auto text-xs sm:text-sm font-semibold">
                    <Link
                        :href="route('admin.programs.index')"
                        class="inline-flex items-center gap-2 px-4 py-3 border-b-2 border-transparent text-gray-500 hover:text-purple-600 hover:border-purple-300 transition-colors whitespace-nowrap"
                    >
                        <i class="bi bi-mortarboard"></i> Programas de Estudio
                    </Link>
                    <Link
                        :href="route('admin.certificates.index')"
                        class="inline-flex items-center gap-2 px-4 py-3 border-b-2 border-transparent text-gray-500 hover:text-purple-600 hover:border-purple-300 transition-colors whitespace-nowrap"
                    >
                        <i class="bi bi-patch-check"></i> Certificados
                    </Link>
                    <Link
                        :href="route('admin.courses.index')"
                        class="inline-flex items-center gap-2 px-4 py-3 border-b-2 border-transparent text-gray-500 hover:text-purple-600 hover:border-purple-300 transition-colors whitespace-nowrap"
                    >
                        <i class="bi bi-journal-bookmark"></i> Cursos
                    </Link>
                    <Link
                        :href="route('admin.modules.index')"
                        class="inline-flex items-center gap-2 px-4 py-3 border-b-2 border-transparent text-gray-500 hover:text-purple-600 hover:border-purple-300 transition-colors whitespace-nowrap"
                    >
                        <i class="bi bi-layers"></i> Módulos
                    </Link>
                    <Link
                        :href="route('admin.itineraries.index')"
                        class="inline-flex items-center gap-2 px-4 py-3 border-b-2 border-transparent text-gray-500 hover:text-purple-600 hover:border-purple-300 transition-colors whitespace-nowrap"
                    >
                        <i class="bi bi-diagram-3"></i> Itinerarios
                    </Link>
                    <Link
                        :href="route('admin.certificate-signatures.index')"
                        class="inline-flex items-center gap-2 px-4 py-3 border-b-2 border-purple-600 text-purple-700 whitespace-nowrap"
                    >
                        <i class="bi bi-pen"></i> Firmas y Sellos
                    </Link>
                </div>
            </div>

            <!-- Summary Stat Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-xs flex items-center gap-4">
                    <div class="w-12 h-12 rounded-xl bg-purple-100 text-purple-700 flex items-center justify-center text-2xl shrink-0">
                        <i class="bi bi-person-badge-fill"></i>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-gray-500 uppercase tracking-wider">Total Firmantes</p>
                        <h3 class="text-2xl font-black text-gray-900">{{ totalSignatures }}</h3>
                    </div>
                </div>
                <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-xs flex items-center gap-4">
                    <div class="w-12 h-12 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center text-2xl shrink-0">
                        <i class="bi bi-check-circle-fill"></i>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-gray-500 uppercase tracking-wider">Firmas Activas</p>
                        <h3 class="text-2xl font-black text-emerald-700">{{ activeSignatures }}</h3>
                    </div>
                </div>
                <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-xs flex items-center gap-4">
                    <div class="w-12 h-12 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center text-2xl shrink-0">
                        <i class="bi bi-globe2"></i>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-gray-500 uppercase tracking-wider">Alcance Global</p>
                        <h3 class="text-2xl font-black text-amber-700">{{ globalSignatures }}</h3>
                    </div>
                </div>
                <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-xs flex items-center gap-4">
                    <div class="w-12 h-12 rounded-xl bg-indigo-100 text-indigo-700 flex items-center justify-center text-2xl shrink-0">
                        <i class="bi bi-journal-check"></i>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-gray-500 uppercase tracking-wider">Cursos con Firma</p>
                        <h3 class="text-2xl font-black text-indigo-700">{{ coursesCoveredCount }}</h3>
                    </div>
                </div>
            </div>

            <!-- Director Warning -->
            <div
                v-if="!hasActiveDirector"
                class="p-4 rounded-2xl border border-amber-300 bg-amber-50 text-amber-900 flex items-start gap-3"
            >
                <i class="bi bi-exclamation-triangle-fill text-xl text-amber-600 shrink-0"></i>
                <div class="text-sm">
                    <p class="font-extrabold">No hay una firma activa del Director General.</p>
                    <p class="text-amber-800">
                        Registre o edite una firma, marque <strong>"Es la firma del Director General"</strong> y actívela para que los certificados incluyan la firma y sello del director.
                    </p>
                </div>
            </div>

            <!-- Course Coverage: signatories printed on each course's certificates -->
            <div v-if="courseCoverage.length > 0" class="bg-white rounded-2xl border border-gray-200 shadow-xs overflow-hidden">
                <div class="px-5 py-3.5 bg-gray-50 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="text-sm font-extrabold text-gray-800 flex items-center gap-2">
                        <i class="bi bi-diagram-3-fill text-purple-600"></i>
                        Firmas que se imprimirán por curso
                    </div>
                    <span
                        v-if="coursesWithoutDirector.length > 0"
                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-rose-100 text-rose-800 text-xs font-bold"
                    >
                        <i class="bi bi-exclamation-circle-fill"></i>
                        {{ coursesWithoutDirector.length }} curso(s) sin firma del director
                    </span>
                    <span v-else class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-100 text-emerald-800 text-xs font-bold">
                        <i class="bi bi-check-circle-fill"></i> Todos los cursos incluyen al director
                    </span>
                </div>
                <div class="divide-y divide-gray-100 max-h-72 overflow-y-auto">
                    <div
                        v-for="course in courseCoverage"
                        :key="course.course_id"
                        class="px-5 py-3 flex flex-col md:flex-row md:items-center justify-between gap-2"
                    >
                        <div class="text-sm font-semibold text-gray-800 flex items-center gap-2">
                            <i
                                class="bi"
                                :class="course.has_director ? 'bi-check-circle-fill text-emerald-500' : 'bi-exclamation-circle-fill text-rose-500'"
                            ></i>
                            {{ course.course_name }}
                        </div>
                        <div class="flex flex-wrap gap-1.5 md:justify-end">
                            <span
                                v-for="signatory in course.signatories"
                                :key="signatory.id"
                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold border"
                                :class="signatory.is_director ? 'bg-amber-50 text-amber-900 border-amber-200' : 'bg-indigo-50 text-indigo-800 border-indigo-200/80'"
                                :title="signatory.title"
                            >
                                <i class="bi" :class="signatory.is_director ? 'bi-star-fill' : 'bi-pen'"></i>
                                {{ signatory.name }}
                            </span>
                            <span v-if="course.signatories.length === 0" class="text-xs text-gray-400 italic">
                                Sin firmas: el certificado se imprimirá sin firmas ni sellos
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filters Bar -->
            <div class="bg-white p-4 rounded-2xl border border-gray-200 shadow-xs">
                <form @submit.prevent="applyFilters" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                    <div class="md:col-span-5">
                        <label class="block text-xs font-bold text-gray-700 mb-1">Buscar firmante, cargo o curso</label>
                        <div class="relative">
                            <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                            <input
                                v-model="filterSearch"
                                type="text"
                                placeholder="Ej: Teodorico, Coordinador, Semana Técnica..."
                                class="w-full pl-9 pr-3 py-2 text-sm border border-gray-300 rounded-xl focus:ring-2 focus:ring-purple-500 focus:border-purple-500"
                            />
                        </div>
                    </div>
                    <div class="md:col-span-3">
                        <label class="block text-xs font-bold text-gray-700 mb-1">Filtrar por curso</label>
                        <select
                            v-model="filterCourseId"
                            @change="applyFilters"
                            class="w-full py-2 px-3 text-sm border border-gray-300 rounded-xl bg-white focus:ring-2 focus:ring-purple-500"
                        >
                            <option value="">Todos los cursos</option>
                            <option v-for="c in courses" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs font-bold text-gray-700 mb-1">Estado</label>
                        <select
                            v-model="filterStatus"
                            @change="applyFilters"
                            class="w-full py-2 px-3 text-sm border border-gray-300 rounded-xl bg-white focus:ring-2 focus:ring-purple-500"
                        >
                            <option value="">Todos</option>
                            <option value="1">Activos</option>
                            <option value="0">Inactivos</option>
                        </select>
                    </div>
                    <div class="md:col-span-2 flex items-center gap-2">
                        <button
                            type="submit"
                            class="flex-1 py-2 px-3 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition cursor-pointer"
                        >
                            Filtrar
                        </button>
                        <button
                            type="button"
                            @click="clearFilters"
                            class="py-2 px-3 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-600 text-xs font-bold transition cursor-pointer"
                            title="Limpiar filtros"
                        >
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                </form>
            </div>

            <!-- Signatures Grid -->
            <div v-if="signatures.length > 0" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div
                    v-for="sig in signatures"
                    :key="sig.id"
                    class="bg-white rounded-2xl border border-gray-200 shadow-xs overflow-hidden flex flex-col justify-between transition hover:shadow-md"
                    :class="!sig.is_active ? 'opacity-75 bg-gray-50/70' : ''"
                >
                    <div>
                        <!-- Top Card Bar -->
                        <div class="px-5 py-3.5 bg-gray-50 border-b border-gray-100 flex items-center justify-between gap-3">
                            <div class="flex items-center gap-2">
                                <span
                                    v-if="sig.is_director"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-amber-100 text-amber-900 text-xs font-extrabold"
                                    title="Firma principal: se imprime siempre en primer lugar"
                                >
                                    <i class="bi bi-star-fill"></i> Director General
                                </span>
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-purple-100 text-purple-800 text-xs font-extrabold">
                                    <i class="bi bi-sort-numeric-down"></i> Orden #{{ sig.display_order }}
                                </span>
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 text-xs font-semibold">
                                    <i class="bi bi-layout-sidebar"></i>
                                    Sello a la {{ sig.seal_position === 'right' ? 'derecha' : 'izquierda' }}
                                </span>
                            </div>
                            <button
                                type="button"
                                @click="toggleStatus(sig)"
                                :disabled="togglingId === sig.id"
                                class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold transition cursor-pointer"
                                :class="sig.is_active ? 'bg-emerald-100 text-emerald-800 hover:bg-emerald-200' : 'bg-gray-200 text-gray-600 hover:bg-gray-300'"
                            >
                                <span class="w-2 h-2 rounded-full" :class="sig.is_active ? 'bg-emerald-500' : 'bg-gray-500'"></span>
                                {{ sig.is_active ? 'Activo' : 'Inactivo' }}
                            </button>
                        </div>

                        <!-- Simulated Certificate Paper Preview (Seal + Handwritten Signature) -->
                        <div class="px-5 pt-10 pb-5 bg-gradient-to-b from-slate-50 to-white border-b border-gray-100 flex items-center justify-center min-h-[200px]">
                            <div
                                class="inline-flex items-end gap-[8px] px-5 py-4 rounded-xl bg-white border border-slate-200/80 shadow-xs"
                                :class="{ 'flex-row-reverse': sig.seal_position === 'right' }"
                            >
                                <div class="w-[112px] h-[112px] flex items-center justify-center shrink-0">
                                    <img
                                        v-if="sig.seal_url"
                                        :src="sig.seal_url"
                                        :alt="`Sello ${sig.position_title}`"
                                        class="w-full h-full object-contain mix-blend-multiply"
                                    />
                                    <div v-else class="w-24 h-24 rounded-full border-2 border-dashed border-gray-300 flex items-center justify-center text-[10px] text-gray-400 text-center p-2">
                                        Sin sello
                                    </div>
                                </div>

                                <div class="cert-sig-meta relative border-t-[2px] border-dotted border-slate-800 w-[154px] mb-[9px] pt-[3px] text-center mt-12 shrink-0">
                                    <img
                                        v-if="sig.signature_url"
                                        :src="sig.signature_url"
                                        :alt="`Firma ${sig.signer_name}`"
                                        class="absolute bottom-full left-1/2 -translate-x-1/2 object-contain pointer-events-none mix-blend-multiply"
                                        :class="sig.role_key === 'coordinator' ? 'h-[102px] max-w-[96px] -mb-[39px]' : (sig.role_key === 'director' ? 'h-[68px] max-w-[82px] -mb-[3.5px]' : 'h-[71px] max-w-[96px] -mb-[7px]')"
                                    />
                                    <div class="flex justify-center w-full overflow-visible font-serif italic font-bold text-[15.5px] tracking-tight text-slate-900 leading-[1.08]">
                                        <span class="inline-block whitespace-nowrap origin-center" data-sig-fit>{{ sig.signer_name }}</span>
                                    </div>
                                    <div class="flex justify-center w-full overflow-visible text-[10.5px] font-bold text-slate-900 uppercase mt-[2.5px] leading-[1.15]">
                                        <span class="inline-block whitespace-nowrap origin-center" data-sig-fit>{{ sig.position_title }}</span>
                                    </div>
                                    <div v-if="sig.institution_label" class="flex justify-center w-full overflow-visible text-[10.5px] font-medium text-slate-900 leading-[1.15] mt-[1.5px]">
                                        <span class="inline-block whitespace-nowrap origin-center" data-sig-fit>{{ sig.institution_label }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Assigned Courses List -->
                        <div class="p-5 space-y-2">
                            <div class="text-xs font-bold uppercase tracking-wider text-gray-500 flex items-center gap-1.5">
                                <i class="bi bi-journal-bookmark-fill text-purple-600"></i>
                                Cursos Asignados
                            </div>
                            <div v-if="sig.applies_to_all_courses" class="flex flex-wrap gap-1.5">
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-amber-100 text-amber-800 text-xs font-bold">
                                    <i class="bi bi-globe2"></i> Aplica a todos los cursos y certificados
                                </span>
                            </div>
                            <div v-else-if="sig.courses && sig.courses.length > 0" class="flex flex-wrap gap-1.5">
                                <span
                                    v-for="course in sig.courses"
                                    :key="course.id"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-indigo-50 text-indigo-800 border border-indigo-200/80 text-xs font-semibold"
                                >
                                    <i class="bi bi-check2-circle text-indigo-600"></i>
                                    {{ course.name }}
                                </span>
                            </div>
                            <p v-else class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                                Sin cursos asignados aún. Edite esta firma para vincularla a uno o más cursos.
                            </p>
                        </div>
                    </div>

                    <!-- Card Actions Footer -->
                    <div class="px-5 py-3 bg-gray-50/70 border-t border-gray-100 flex items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="openEditModal(sig)"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 text-xs font-bold transition cursor-pointer"
                        >
                            <i class="bi bi-pencil-square"></i> Editar Firma y Sello
                        </button>
                        <button
                            type="button"
                            @click="confirmDelete(sig)"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold transition cursor-pointer"
                        >
                            <i class="bi bi-trash3"></i> Eliminar
                        </button>
                    </div>
                </div>
            </div>

            <!-- Empty State -->
            <div v-else class="bg-white rounded-2xl border border-gray-200 p-12 text-center space-y-3">
                <div class="w-16 h-16 mx-auto rounded-2xl bg-purple-100 text-purple-600 flex items-center justify-center text-3xl">
                    <i class="bi bi-pen"></i>
                </div>
                <h3 class="text-lg font-extrabold text-gray-900">No hay firmas registradas</h3>
                <p class="text-sm text-gray-500 max-w-md mx-auto">
                    Configure las firmas digitales acompañadas de sus sellos oficiales para incluirlas automáticamente en la emisión e impresión de certificados.
                </p>
                <div class="pt-2">
                    <button
                        type="button"
                        @click="openCreateModal"
                        class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-purple-600 hover:bg-purple-700 text-white text-sm font-bold shadow-sm transition cursor-pointer"
                    >
                        <i class="bi bi-plus-circle"></i> Registrar Primera Firma y Sello
                    </button>
                </div>
            </div>
        </div>

        <!-- Create / Edit Modal -->
        <Teleport to="body">
            <div
                v-if="isModalOpen"
                class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4 overflow-y-auto"
            >
                <div class="bg-white rounded-2xl shadow-2xl border border-gray-200 w-full max-w-3xl my-8 overflow-hidden">
                    <!-- Modal Header -->
                    <div class="px-6 py-4 bg-gradient-to-r from-purple-700 to-indigo-700 text-white flex items-center justify-between">
                        <div class="flex items-center gap-2.5">
                            <i class="bi bi-pen-fill text-xl text-amber-300"></i>
                            <div>
                                <h3 class="text-base font-extrabold">
                                    {{ isEditing ? 'Editar Firma y Sello Oficial' : 'Registrar Nueva Firma y Sello Oficial' }}
                                </h3>
                                <p class="text-xs text-purple-100">
                                    Cada autoridad firmante se acompaña de su sello oficial y datos institucionales.
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="closeModal"
                            class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 flex items-center justify-center transition cursor-pointer"
                        >
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>

                    <!-- Modal Form -->
                    <form @submit.prevent="submitForm" class="p-6 space-y-5 max-h-[82vh] overflow-y-auto">
                        <!-- Live Composite Preview -->
                        <div class="rounded-2xl border border-slate-200 bg-slate-50/80 p-4">
                            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-3 flex items-center justify-between">
                                <span><i class="bi bi-eye-fill text-purple-600 mr-1"></i> Vista Previa en Certificado (Firma + Sello Oficial)</span>
                                <span class="text-[10px] font-medium text-slate-400">PNG con fondo transparente recomendado</span>
                            </div>
                            <div class="bg-white rounded-xl border border-slate-200 pt-9 pb-4 px-4 flex justify-center items-end min-h-[165px]">
                                <div
                                    class="inline-flex items-end gap-[7px]"
                                    :class="{ 'flex-row-reverse': form.seal_position === 'right' }"
                                >
                                    <div class="w-[96px] h-[96px] flex items-center justify-center shrink-0">
                                        <img
                                            v-if="sealPreviewUrl"
                                            :src="sealPreviewUrl"
                                            alt="Vista previa sello oficial"
                                            class="w-full h-full object-contain mix-blend-multiply"
                                        />
                                        <div v-else class="w-20 h-20 rounded-full border-2 border-dashed border-slate-300 flex items-center justify-center text-[10px] text-slate-400 text-center p-1">
                                            Sello oficial
                                        </div>
                                    </div>
                                    <div class="cert-sig-meta relative border-t-[2px] border-dotted border-slate-800 w-[132px] mb-[8px] pt-[2.5px] text-center mt-10 shrink-0">
                                        <img
                                            v-if="signaturePreviewUrl"
                                            :src="signaturePreviewUrl"
                                            alt="Vista previa firma"
                                            class="absolute bottom-full left-1/2 -translate-x-1/2 object-contain pointer-events-none mix-blend-multiply"
                                            :class="previewRoleKey === 'coordinator' ? 'h-[87px] max-w-[82px] -mb-[33px]' : (previewRoleKey === 'director' ? 'h-[58px] max-w-[70px] -mb-[3px]' : 'h-[61px] max-w-[82px] -mb-[6.5px]')"
                                        />
                                        <div class="flex justify-center w-full overflow-visible font-serif italic font-bold text-[13.5px] tracking-tight text-slate-900 leading-[1.08]">
                                            <span class="inline-block whitespace-nowrap origin-center" data-sig-fit>{{ form.signer_name || 'Mg. Nombre Apellido' }}</span>
                                        </div>
                                        <div class="flex justify-center w-full overflow-visible text-[9.2px] font-bold text-slate-900 uppercase mt-[2px] leading-[1.15]">
                                            <span class="inline-block whitespace-nowrap origin-center" data-sig-fit>{{ form.position_title || 'CARGO O TÍTULO OFICIAL' }}</span>
                                        </div>
                                        <div v-if="form.institution_label" class="flex justify-center w-full overflow-visible text-[9.2px] font-medium text-slate-900 leading-[1.15] mt-[1.5px]">
                                            <span class="inline-block whitespace-nowrap origin-center" data-sig-fit>{{ form.institution_label }}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Authority Data -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">
                                    Nombre Completo del Firmante <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    v-model="form.signer_name"
                                    type="text"
                                    placeholder="Ej: Mg. Leyber Panduro Alvarado"
                                    class="w-full px-3 py-2 text-sm border border-gray-300 rounded-xl focus:ring-2 focus:ring-purple-500"
                                    required
                                />
                                <p v-if="form.errors.signer_name" class="text-xs text-rose-600 mt-1">{{ form.errors.signer_name }}</p>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">
                                    Cargo / Título <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    v-model="form.position_title"
                                    type="text"
                                    placeholder="Ej: COORDINADOR DE ADM. DE REDES Y COMUN"
                                    class="w-full px-3 py-2 text-sm border border-gray-300 rounded-xl focus:ring-2 focus:ring-purple-500"
                                    required
                                />
                                <p v-if="form.errors.position_title" class="text-xs text-rose-600 mt-1">{{ form.errors.position_title }}</p>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Institución (Línea inferior)</label>
                                <input
                                    v-model="form.institution_label"
                                    type="text"
                                    placeholder="I.E.S.T.P. “F.V.C”"
                                    class="w-full px-3 py-2 text-sm border border-gray-300 rounded-xl focus:ring-2 focus:ring-purple-500"
                                />
                                <p v-if="form.errors.institution_label" class="text-xs text-rose-600 mt-1">{{ form.errors.institution_label }}</p>
                            </div>

                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-1">Posición del Sello</label>
                                    <select
                                        v-model="form.seal_position"
                                        class="w-full px-3 py-2 text-sm border border-gray-300 rounded-xl bg-white focus:ring-2 focus:ring-purple-500"
                                    >
                                        <option value="left">Izquierda de la firma</option>
                                        <option value="right">Derecha de la firma</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-1">Orden de Aparición</label>
                                    <input
                                        v-model.number="form.display_order"
                                        type="number"
                                        min="1"
                                        max="99"
                                        class="w-full px-3 py-2 text-sm border border-gray-300 rounded-xl focus:ring-2 focus:ring-purple-500"
                                    />
                                </div>
                            </div>
                        </div>

                        <!-- Dual Image Upload: Seal & Signature -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="p-4 rounded-xl border border-dashed border-indigo-300 bg-indigo-50/40 space-y-2">
                                <label class="block text-xs font-extrabold text-indigo-950">
                                    <i class="bi bi-patch-check-fill text-indigo-600 mr-1"></i>
                                    Sello Oficial <span v-if="!isEditing" class="text-rose-500">*</span>
                                </label>
                                <input
                                    type="file"
                                    accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml"
                                    @change="handleSealFileChange"
                                    class="block w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-indigo-600 file:text-white hover:file:bg-indigo-700 cursor-pointer"
                                />
                                <p class="text-[11px] text-slate-500">Sello circular institucional que acompaña a la firma (máx. 5 MB).</p>
                                <p v-if="form.errors.seal_image" class="text-xs text-rose-600 font-semibold">{{ form.errors.seal_image }}</p>
                            </div>

                            <div class="p-4 rounded-xl border border-dashed border-purple-300 bg-purple-50/40 space-y-2">
                                <label class="block text-xs font-extrabold text-purple-950">
                                    <i class="bi bi-pen-fill text-purple-600 mr-1"></i>
                                    Firma Manuscrita <span v-if="!isEditing" class="text-rose-500">*</span>
                                </label>
                                <input
                                    type="file"
                                    accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml"
                                    @change="handleSignatureFileChange"
                                    class="block w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-purple-600 file:text-white hover:file:bg-purple-700 cursor-pointer"
                                />
                                <p class="text-[11px] text-slate-500">Imagen de firma digitalizada sobre fondo transparente o claro (máx. 5 MB).</p>
                                <p v-if="form.errors.signature_image" class="text-xs text-rose-600 font-semibold">{{ form.errors.signature_image }}</p>
                            </div>
                        </div>

                        <!-- Course Assignment -->
                        <div class="rounded-xl border border-gray-200 p-4 space-y-3 bg-gray-50/50">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                <label class="text-xs font-extrabold text-gray-800 flex items-center gap-1.5">
                                    <i class="bi bi-journal-bookmark-fill text-purple-600"></i>
                                    Cursos donde aparecerá esta firma y sello
                                </label>
                                <label class="inline-flex items-center gap-2 text-xs font-bold text-amber-800 bg-amber-50 border border-amber-200 px-3 py-1.5 rounded-lg cursor-pointer">
                                    <input
                                        type="checkbox"
                                        v-model="form.applies_to_all_courses"
                                        class="rounded text-purple-600 focus:ring-purple-500"
                                    />
                                    <span>Aplicar a todos los cursos</span>
                                </label>
                            </div>

                            <div v-if="!form.applies_to_all_courses" class="space-y-2">
                                <div class="flex flex-wrap items-center gap-2 justify-between">
                                    <input
                                        v-model="courseFilterInModal"
                                        type="text"
                                        placeholder="Buscar curso en la lista..."
                                        class="flex-1 min-w-[200px] px-3 py-1.5 text-xs border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-purple-500"
                                    />
                                    <div class="flex items-center gap-2 text-xs">
                                        <button type="button" @click="selectAllCourses" class="text-purple-700 hover:underline font-bold cursor-pointer">
                                            Todos
                                        </button>
                                        <span class="text-gray-300">|</span>
                                        <button type="button" @click="clearSelectedCourses" class="text-gray-500 hover:underline font-semibold cursor-pointer">
                                            Ninguno
                                        </button>
                                    </div>
                                </div>

                                <div class="max-h-40 overflow-y-auto grid grid-cols-1 sm:grid-cols-2 gap-2 p-2 bg-white border border-gray-200 rounded-xl">
                                    <label
                                        v-for="course in filteredModalCourses"
                                        :key="course.id"
                                        class="flex items-start gap-2 p-2 rounded-lg border cursor-pointer transition text-xs"
                                        :class="form.course_ids.includes(course.id) ? 'border-purple-400 bg-purple-50/70 text-purple-950 font-semibold' : 'border-gray-200 hover:bg-gray-50 text-gray-700'"
                                    >
                                        <input
                                            type="checkbox"
                                            :checked="form.course_ids.includes(course.id)"
                                            @change="toggleCourseSelection(course.id)"
                                            class="mt-0.5 rounded text-purple-600 focus:ring-purple-500"
                                        />
                                        <span class="leading-snug">{{ course.name }}</span>
                                    </label>
                                    <div v-if="filteredModalCourses.length === 0" class="col-span-2 text-center py-3 text-xs text-gray-400">
                                        No se encontraron cursos con ese criterio.
                                    </div>
                                </div>
                            </div>
                            <p v-else class="text-xs text-amber-800">
                                Esta firma y su sello oficial se mostrarán automáticamente en todos los certificados activos de cualquier curso (salvo que se omitan en la impresión).
                            </p>
                        </div>

                        <!-- Director General Designation -->
                        <div class="rounded-xl border border-amber-200 bg-amber-50/60 p-4 space-y-1">
                            <label class="inline-flex items-center gap-2.5 cursor-pointer">
                                <input
                                    type="checkbox"
                                    v-model="form.is_director"
                                    class="rounded text-amber-600 focus:ring-amber-500"
                                />
                                <span class="text-xs font-extrabold text-amber-900">
                                    <i class="bi bi-star-fill text-amber-500 mr-1"></i>
                                    Es la firma del Director General
                                </span>
                            </label>
                            <p class="text-[11px] text-amber-800 pl-6">
                                La firma y sello del director se imprimen siempre en primer lugar. Solo puede haber un director activo a la vez.
                            </p>
                            <p v-if="form.errors.is_director" class="text-xs text-rose-600 font-semibold pl-6">{{ form.errors.is_director }}</p>
                        </div>

                        <!-- Active Status Toggle -->
                        <div class="flex items-center justify-between pt-1">
                            <label class="inline-flex items-center gap-2.5 cursor-pointer">
                                <input
                                    type="checkbox"
                                    v-model="form.is_active"
                                    class="rounded text-purple-600 focus:ring-purple-500"
                                />
                                <span class="text-xs font-bold text-gray-800">Firma activa (visible al imprimir y validar certificados)</span>
                            </label>
                        </div>

                        <!-- Footer Actions -->
                        <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100">
                            <button
                                type="button"
                                @click="closeModal"
                                class="px-4 py-2.5 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs sm:text-sm font-bold transition cursor-pointer"
                            >
                                Cancelar
                            </button>
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="px-5 py-2.5 rounded-xl bg-purple-600 hover:bg-purple-700 disabled:opacity-60 text-white text-xs sm:text-sm font-bold shadow-sm transition cursor-pointer"
                            >
                                {{ form.processing ? 'Guardando...' : (isEditing ? 'Guardar Cambios' : 'Registrar Firma y Sello') }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- Delete Confirmation Modal -->
        <Teleport to="body">
            <div
                v-if="isDeleteModalOpen"
                class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4"
            >
                <div class="bg-white rounded-2xl shadow-xl border border-gray-200 w-full max-w-md p-6 space-y-4">
                    <div class="flex items-center gap-3">
                        <div class="w-11 h-11 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center text-xl shrink-0">
                            <i class="bi bi-exclamation-triangle-fill"></i>
                        </div>
                        <div>
                            <h3 class="text-base font-extrabold text-gray-900">Eliminar Firma y Sello</h3>
                            <p class="text-xs text-gray-500">Esta acción quitará la firma de los cursos asignados.</p>
                        </div>
                    </div>
                    <p class="text-sm text-gray-700">
                        ¿Deseas eliminar la configuración de <strong>{{ itemToDelete?.signer_name }}</strong> ({{ itemToDelete?.position_title }})?
                    </p>
                    <div class="flex items-center justify-end gap-2.5 pt-2">
                        <button
                            type="button"
                            @click="isDeleteModalOpen = false"
                            class="px-4 py-2 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-bold transition cursor-pointer"
                        >
                            Cancelar
                        </button>
                        <button
                            type="button"
                            @click="executeDelete"
                            :disabled="deleting"
                            class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 disabled:opacity-60 text-white text-xs font-bold transition cursor-pointer"
                        >
                            {{ deleting ? 'Eliminando...' : 'Sí, Eliminar' }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </AdminLayout>
</template>
