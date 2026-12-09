<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { route } from '@/route';

const props = defineProps({
    submissions: {
        type: Object,
        required: true,
    },
    studyPrograms: {
        type: Array,
        default: () => [],
    },
    search: {
        type: String,
        default: '',
    },
    status: {
        type: String,
        default: '',
    },
    studyProgramId: {
        type: String,
        default: '',
    },
    totalSubmissions: {
        type: Number,
        default: 0,
    },
    pendingSubmissions: {
        type: Number,
        default: 0,
    },
    approvedSubmissions: {
        type: Number,
        default: 0,
    },
    rejectedSubmissions: {
        type: Number,
        default: 0,
    },
});

// Filters
const searchQuery = ref(props.search || '');
const statusFilter = ref(props.status || '');
const programFilter = ref(props.studyProgramId || '');

const applyFilters = () => {
    router.get(
        route('admin.job-submissions.index'),
        {
            search: searchQuery.value || undefined,
            status: statusFilter.value || undefined,
            study_program_id: programFilter.value || undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        }
    );
};

const clearFilters = () => {
    searchQuery.value = '';
    statusFilter.value = '';
    programFilter.value = '';
    router.get(route('admin.job-submissions.index'), {}, { preserveScroll: true });
};

// Create / Edit CRUD Modal
const formModalOpen = ref(false);
const isEditing = ref(false);
const editingId = ref(null);

const crudForm = useForm({
    title: '',
    company: '',
    company_ruc: '',
    contact_name: '',
    contact_email: '',
    contact_phone: '',
    location: '',
    study_program_id: '',
    modality: 'Presencial',
    contract_type: '',
    salary_range: '',
    application_deadline: '',
    application_url: '',
    description: '',
});

const openCreateModal = () => {
    isEditing.value = false;
    editingId.value = null;
    crudForm.reset();
    crudForm.clearErrors();
    crudForm.modality = 'Presencial';
    formModalOpen.value = true;
};

const openEditModal = (sub) => {
    isEditing.value = true;
    editingId.value = sub.id;
    crudForm.clearErrors();
    crudForm.title = sub.title || '';
    crudForm.company = sub.company || '';
    crudForm.company_ruc = sub.company_ruc || '';
    crudForm.contact_name = sub.contact_name || '';
    crudForm.contact_email = sub.contact_email || '';
    crudForm.contact_phone = sub.contact_phone || '';
    crudForm.location = sub.location || '';
    crudForm.study_program_id = sub.study_program_id ? String(sub.study_program_id) : '';
    crudForm.modality = sub.modality || 'Presencial';
    crudForm.contract_type = sub.contract_type || '';
    crudForm.salary_range = sub.salary_range || '';
    crudForm.application_deadline = sub.application_deadline ? String(sub.application_deadline).slice(0, 10) : '';
    crudForm.application_url = sub.application_url || '';
    crudForm.description = sub.description || '';
    formModalOpen.value = true;
};

const closeFormModal = () => {
    formModalOpen.value = false;
    crudForm.clearErrors();
};

const submitCrudForm = () => {
    if (isEditing.value) {
        crudForm.put(route('admin.job-submissions.update', editingId.value), {
            preserveScroll: true,
            onSuccess: () => closeFormModal(),
        });
    } else {
        crudForm.post(route('admin.job-submissions.store'), {
            preserveScroll: true,
            onSuccess: () => closeFormModal(),
        });
    }
};

// Detail Preview Modal
const detailSubmission = ref(null);
const openDetailModal = (sub) => {
    detailSubmission.value = sub;
};
const closeDetailModal = () => {
    detailSubmission.value = null;
};

// Approve / Reject Review Modal
const reviewModalOpen = ref(false);
const reviewAction = ref('approve'); // 'approve' | 'reject'
const targetSubmission = ref(null);
const reviewForm = useForm({
    review_notes: '',
});

const openReviewModal = (sub, action) => {
    targetSubmission.value = sub;
    reviewAction.value = action;
    reviewForm.clearErrors();
    reviewForm.review_notes = sub.review_notes || '';
    detailSubmission.value = null;
    reviewModalOpen.value = true;
};

const closeReviewModal = () => {
    reviewModalOpen.value = false;
    targetSubmission.value = null;
};

const submitReview = () => {
    if (!targetSubmission.value) {
        return;
    }

    const endpoint =
        reviewAction.value === 'approve'
            ? route('admin.job-submissions.approve', targetSubmission.value.id)
            : route('admin.job-submissions.reject', targetSubmission.value.id);

    reviewForm.patch(endpoint, {
        preserveScroll: true,
        onSuccess: () => closeReviewModal(),
    });
};

// Delete Confirmation Modal
const deleteModalOpen = ref(false);
const itemToDelete = ref(null);
const deleting = ref(false);

const confirmDelete = (sub) => {
    itemToDelete.value = sub;
    deleteModalOpen.value = true;
};

const executeDelete = () => {
    if (!itemToDelete.value) {
        return;
    }
    deleting.value = true;
    router.delete(route('admin.job-submissions.destroy', itemToDelete.value.id), {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false;
            deleteModalOpen.value = false;
            itemToDelete.value = null;
        },
    });
};

const statusBadgeClass = (status) => {
    if (status === 'aprobado') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (status === 'rechazado') {
        return 'bg-rose-100 text-rose-800 border-rose-200';
    }
    return 'bg-amber-100 text-amber-800 border-amber-200';
};

const statusLabel = (status) => {
    if (status === 'aprobado') {
        return 'Aprobada / Publicada';
    }
    if (status === 'rechazado') {
        return 'Rechazada';
    }
    return 'Pendiente de Revisión';
};

const formatDate = (value) => {
    if (!value) {
        return '—';
    }
    const parsed = new Date(value);
    if (Number.isNaN(parsed.getTime())) {
        return String(value).slice(0, 10);
    }
    return parsed.toLocaleDateString('es-PE', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
};
</script>

<template>
    <Head title="Solicitudes de Vacantes Laborales - Panel Administrativo" />

    <AdminLayout title="Solicitudes de Vacantes">
        <div class="space-y-6">
            <!-- Header -->
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 bg-white p-6 rounded-2xl shadow-xs border border-gray-200">
                <div>
                    <h1 class="text-2xl font-extrabold text-gray-900 tracking-tight flex items-center gap-2.5">
                        <span class="w-10 h-10 rounded-xl bg-purple-100 text-purple-700 flex items-center justify-center text-xl">
                            <i class="bi bi-inbox-fill"></i>
                        </span>
                        Solicitudes de Vacantes Laborales
                    </h1>
                    <p class="text-sm text-gray-500 mt-1">
                        Revise, edite, apruebe o rechace las ofertas laborales enviadas por empresas e instituciones para publicarse en la Bolsa de Trabajo.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2.5">
                    <Link
                        :href="route('admin.works.index')"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs sm:text-sm font-bold transition"
                    >
                        <i class="bi bi-briefcase"></i>
                        <span>Ver Ofertas Publicadas</span>
                    </Link>
                    <button
                        type="button"
                        @click="openCreateModal"
                        class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-purple-600 hover:bg-purple-700 text-white text-xs sm:text-sm font-bold shadow-sm transition cursor-pointer"
                    >
                        <i class="bi bi-plus-circle-fill"></i>
                        <span>Nueva Solicitud</span>
                    </button>
                </div>
            </div>

            <!-- KPI Stat Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-xs flex items-center gap-4">
                    <div class="w-12 h-12 rounded-xl bg-purple-100 text-purple-700 flex items-center justify-center text-2xl shrink-0">
                        <i class="bi bi-collection-fill"></i>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-gray-500 uppercase tracking-wider">Total Solicitudes</p>
                        <h3 class="text-2xl font-black text-gray-900">{{ totalSubmissions }}</h3>
                    </div>
                </div>
                <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-xs flex items-center gap-4">
                    <div class="w-12 h-12 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center text-2xl shrink-0">
                        <i class="bi bi-hourglass-split"></i>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-gray-500 uppercase tracking-wider">Pendientes</p>
                        <h3 class="text-2xl font-black text-amber-700">{{ pendingSubmissions }}</h3>
                    </div>
                </div>
                <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-xs flex items-center gap-4">
                    <div class="w-12 h-12 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center text-2xl shrink-0">
                        <i class="bi bi-check-circle-fill"></i>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-gray-500 uppercase tracking-wider">Aprobadas</p>
                        <h3 class="text-2xl font-black text-emerald-700">{{ approvedSubmissions }}</h3>
                    </div>
                </div>
                <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-xs flex items-center gap-4">
                    <div class="w-12 h-12 rounded-xl bg-rose-100 text-rose-700 flex items-center justify-center text-2xl shrink-0">
                        <i class="bi bi-x-circle-fill"></i>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-gray-500 uppercase tracking-wider">Rechazadas</p>
                        <h3 class="text-2xl font-black text-rose-700">{{ rejectedSubmissions }}</h3>
                    </div>
                </div>
            </div>

            <!-- Filters Bar -->
            <div class="bg-white p-4 rounded-2xl border border-gray-200 shadow-xs">
                <form @submit.prevent="applyFilters" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                    <div class="md:col-span-5">
                        <label class="block text-xs font-bold text-gray-700 mb-1">Buscar puesto, empresa, RUC o contacto</label>
                        <div class="relative">
                            <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                            <input
                                v-model="searchQuery"
                                type="text"
                                placeholder="Ej: Desarrollador, Agropecuaria, 20123456789..."
                                class="w-full pl-9 pr-3 py-2 text-sm border border-gray-300 rounded-xl focus:ring-2 focus:ring-purple-500"
                            />
                        </div>
                    </div>
                    <div class="md:col-span-3">
                        <label class="block text-xs font-bold text-gray-700 mb-1">Estado</label>
                        <select
                            v-model="statusFilter"
                            @change="applyFilters"
                            class="w-full py-2 px-3 text-sm border border-gray-300 rounded-xl bg-white focus:ring-2 focus:ring-purple-500"
                        >
                            <option value="">Todos los estados</option>
                            <option value="pendiente">Pendientes de Revisión</option>
                            <option value="aprobado">Aprobadas</option>
                            <option value="rechazado">Rechazadas</option>
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs font-bold text-gray-700 mb-1">Programa</label>
                        <select
                            v-model="programFilter"
                            @change="applyFilters"
                            class="w-full py-2 px-3 text-sm border border-gray-300 rounded-xl bg-white focus:ring-2 focus:ring-purple-500"
                        >
                            <option value="">Todos</option>
                            <option v-for="prog in studyPrograms" :key="prog.id" :value="String(prog.id)">
                                {{ prog.name }}
                            </option>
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

            <!-- Submissions Table -->
            <div class="bg-white rounded-2xl border border-gray-200 shadow-xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-5 py-3.5 text-left text-xs font-extrabold uppercase tracking-wider text-gray-600">Vacante & Empresa</th>
                                <th class="px-5 py-3.5 text-left text-xs font-extrabold uppercase tracking-wider text-gray-600">Contacto</th>
                                <th class="px-5 py-3.5 text-left text-xs font-extrabold uppercase tracking-wider text-gray-600">Detalles</th>
                                <th class="px-5 py-3.5 text-left text-xs font-extrabold uppercase tracking-wider text-gray-600">Estado</th>
                                <th class="px-5 py-3.5 text-right text-xs font-extrabold uppercase tracking-wider text-gray-600">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 bg-white">
                            <tr v-for="sub in (submissions.data || [])" :key="sub.id" class="hover:bg-gray-50/70 transition">
                                <td class="px-5 py-4 align-top">
                                    <div class="font-extrabold text-gray-900">{{ sub.title }}</div>
                                    <div class="text-xs font-semibold text-purple-700 mt-0.5 flex items-center gap-1.5">
                                        <i class="bi bi-building"></i>
                                        <span>{{ sub.company }}</span>
                                        <span v-if="sub.company_ruc" class="text-gray-400 font-normal">• RUC {{ sub.company_ruc }}</span>
                                    </div>
                                    <div v-if="sub.study_program" class="mt-1.5">
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 text-[11px] font-semibold">
                                            <i class="bi bi-mortarboard"></i> {{ sub.study_program.name }}
                                        </span>
                                    </div>
                                </td>

                                <td class="px-5 py-4 align-top text-xs space-y-1">
                                    <div class="font-bold text-gray-800">{{ sub.contact_name }}</div>
                                    <div class="text-gray-600 flex items-center gap-1">
                                        <i class="bi bi-envelope text-gray-400"></i>
                                        <span>{{ sub.contact_email }}</span>
                                    </div>
                                    <div v-if="sub.contact_phone" class="text-gray-600 flex items-center gap-1">
                                        <i class="bi bi-telephone text-gray-400"></i>
                                        <span>{{ sub.contact_phone }}</span>
                                    </div>
                                </td>

                                <td class="px-5 py-4 align-top text-xs space-y-1">
                                    <div class="font-semibold text-gray-800 flex items-center gap-1">
                                        <i class="bi bi-geo-alt text-rose-500"></i>
                                        <span>{{ sub.location }}</span>
                                    </div>
                                    <div class="flex flex-wrap gap-1.5">
                                        <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold">{{ sub.modality }}</span>
                                        <span v-if="sub.contract_type" class="px-2 py-0.5 rounded bg-sky-50 text-sky-800 font-semibold">{{ sub.contract_type }}</span>
                                    </div>
                                    <div v-if="sub.salary_range" class="text-emerald-700 font-bold">
                                        {{ sub.salary_range }}
                                    </div>
                                    <div class="text-[11px] text-gray-400">
                                        Recibido: {{ formatDate(sub.created_at) }}
                                    </div>
                                </td>

                                <td class="px-5 py-4 align-top">
                                    <span
                                        class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold border"
                                        :class="statusBadgeClass(sub.status)"
                                    >
                                        {{ statusLabel(sub.status) }}
                                    </span>
                                    <div v-if="sub.reviewer" class="text-[11px] text-gray-500 mt-1">
                                        Por: <span class="font-semibold">{{ sub.reviewer.names }}</span>
                                    </div>
                                    <p v-if="sub.review_notes" class="text-[11px] text-gray-600 italic mt-1 line-clamp-2 max-w-[200px]">
                                        "{{ sub.review_notes }}"
                                    </p>
                                </td>

                                <td class="px-5 py-4 align-top text-right">
                                    <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                        <button
                                            type="button"
                                            @click="openDetailModal(sub)"
                                            class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition cursor-pointer"
                                            title="Ver detalle completo"
                                        >
                                            <i class="bi bi-eye"></i>
                                        </button>
                                        <button
                                            v-if="sub.status !== 'aprobado'"
                                            type="button"
                                            @click="openReviewModal(sub, 'approve')"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition cursor-pointer"
                                            title="Aprobar y publicar en Bolsa de Trabajo"
                                        >
                                            <i class="bi bi-check-lg"></i>
                                            <span>Aprobar</span>
                                        </button>
                                        <button
                                            v-if="sub.status !== 'rechazado'"
                                            type="button"
                                            @click="openReviewModal(sub, 'reject')"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold transition cursor-pointer"
                                            title="Rechazar solicitud"
                                        >
                                            <i class="bi bi-x-lg"></i>
                                            <span>Rechazar</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="openEditModal(sub)"
                                            class="px-2.5 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 text-xs font-bold transition cursor-pointer"
                                            title="Editar solicitud"
                                        >
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <button
                                            type="button"
                                            @click="confirmDelete(sub)"
                                            class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold transition cursor-pointer"
                                            title="Eliminar solicitud"
                                        >
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="!submissions.data || submissions.data.length === 0">
                                <td colspan="5" class="px-6 py-14 text-center">
                                    <div class="w-14 h-14 mx-auto rounded-2xl bg-purple-50 text-purple-600 flex items-center justify-center text-2xl mb-3">
                                        <i class="bi bi-inbox"></i>
                                    </div>
                                    <p class="text-sm font-bold text-gray-800">No se encontraron solicitudes de vacantes</p>
                                    <p class="text-xs text-gray-500 mt-1">
                                        Cuando las empresas envíen vacantes desde "/servicios/bolsa-de-trabajo", aparecerán aquí para aprobación o rechazo.
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div v-if="submissions.links && submissions.links.length > 3" class="px-5 py-3.5 border-t border-gray-100 bg-gray-50/50 flex flex-wrap items-center justify-between gap-2">
                    <div class="text-xs text-gray-500">
                        Mostrando {{ submissions.from || 0 }} a {{ submissions.to || 0 }} de {{ submissions.total || 0 }} registros
                    </div>
                    <div class="flex flex-wrap gap-1">
                        <template v-for="(link, idx) in submissions.links" :key="idx">
                            <Link
                                v-if="link.url"
                                :href="link.url"
                                v-html="link.label"
                                class="px-3 py-1.5 rounded-lg text-xs font-bold border transition"
                                :class="link.active ? 'bg-purple-600 text-white border-purple-600' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-100'"
                            />
                            <span
                                v-else
                                v-html="link.label"
                                class="px-3 py-1.5 rounded-lg text-xs text-gray-400 border border-gray-100"
                            ></span>
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <!-- DETAIL MODAL -->
        <Teleport to="body">
            <div v-if="detailSubmission" class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4 overflow-y-auto">
                <div class="bg-white rounded-2xl shadow-2xl border border-gray-200 w-full max-w-2xl overflow-hidden my-8">
                    <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
                        <div>
                            <h3 class="text-base font-extrabold">{{ detailSubmission.title }}</h3>
                            <p class="text-xs text-slate-300">{{ detailSubmission.company }} • {{ detailSubmission.location }}</p>
                        </div>
                        <button type="button" @click="closeDetailModal" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 flex items-center justify-center cursor-pointer">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                    <div class="p-6 space-y-4 max-h-[75vh] overflow-y-auto text-sm">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="px-3 py-1 rounded-full text-xs font-bold border" :class="statusBadgeClass(detailSubmission.status)">
                                {{ statusLabel(detailSubmission.status) }}
                            </span>
                            <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 text-xs font-semibold">{{ detailSubmission.modality }}</span>
                            <span v-if="detailSubmission.contract_type" class="px-2.5 py-1 rounded-lg bg-sky-50 text-sky-800 text-xs font-semibold">{{ detailSubmission.contract_type }}</span>
                            <span v-if="detailSubmission.salary_range" class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-800 text-xs font-bold">{{ detailSubmission.salary_range }}</span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 bg-gray-50 p-4 rounded-xl border border-gray-200 text-xs">
                            <div><span class="font-bold text-gray-500">Contacto:</span> {{ detailSubmission.contact_name }}</div>
                            <div><span class="font-bold text-gray-500">Correo:</span> {{ detailSubmission.contact_email }}</div>
                            <div><span class="font-bold text-gray-500">Teléfono:</span> {{ detailSubmission.contact_phone || 'No especificado' }}</div>
                            <div><span class="font-bold text-gray-500">RUC:</span> {{ detailSubmission.company_ruc || 'No especificado' }}</div>
                            <div><span class="font-bold text-gray-500">Programa Afín:</span> {{ detailSubmission.study_program?.name || 'Cualquiera' }}</div>
                            <div><span class="font-bold text-gray-500">Fecha Límite:</span> {{ formatDate(detailSubmission.application_deadline) }}</div>
                        </div>

                        <div>
                            <h4 class="text-xs font-extrabold uppercase tracking-wider text-gray-500 mb-1.5">Descripción y Requisitos</h4>
                            <div class="p-4 rounded-xl bg-white border border-gray-200 text-gray-700 whitespace-pre-line text-xs leading-relaxed">
                                {{ detailSubmission.description }}
                            </div>
                        </div>

                        <div v-if="detailSubmission.application_url" class="text-xs">
                            <span class="font-bold text-gray-600">Enlace de postulación:</span>
                            <a :href="detailSubmission.application_url" target="_blank" rel="noopener noreferrer" class="text-purple-700 hover:underline ml-1 break-all">
                                {{ detailSubmission.application_url }}
                            </a>
                        </div>

                        <div v-if="detailSubmission.review_notes" class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900">
                            <span class="font-bold">Observaciones de revisión:</span> {{ detailSubmission.review_notes }}
                        </div>
                    </div>
                    <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 flex flex-wrap items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="closeDetailModal"
                            class="px-4 py-2 rounded-xl bg-gray-200 hover:bg-gray-300 text-gray-800 text-xs font-bold cursor-pointer"
                        >
                            Cerrar
                        </button>
                        <button
                            v-if="detailSubmission.status !== 'rechazado'"
                            type="button"
                            @click="openReviewModal(detailSubmission, 'reject')"
                            class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold cursor-pointer"
                        >
                            <i class="bi bi-x-lg mr-1"></i> Rechazar
                        </button>
                        <button
                            v-if="detailSubmission.status !== 'aprobado'"
                            type="button"
                            @click="openReviewModal(detailSubmission, 'approve')"
                            class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer"
                        >
                            <i class="bi bi-check-lg mr-1"></i> Aprobar y Publicar
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- CREATE / EDIT CRUD MODAL -->
        <Teleport to="body">
            <div v-if="formModalOpen" class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4 overflow-y-auto">
                <div class="bg-white rounded-2xl shadow-2xl border border-gray-200 w-full max-w-2xl overflow-hidden my-8">
                    <div class="px-6 py-4 bg-gradient-to-r from-purple-700 to-indigo-700 text-white flex items-center justify-between">
                        <h3 class="text-base font-extrabold">
                            {{ isEditing ? 'Editar Solicitud de Vacante' : 'Registrar Solicitud de Vacante' }}
                        </h3>
                        <button type="button" @click="closeFormModal" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 flex items-center justify-center cursor-pointer">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                    <form @submit.prevent="submitCrudForm" class="p-6 space-y-4 max-h-[80vh] overflow-y-auto text-sm">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="sm:col-span-2">
                                <label class="block text-xs font-bold text-gray-700 mb-1">Título del Puesto <span class="text-rose-500">*</span></label>
                                <input v-model="crudForm.title" type="text" required class="w-full px-3 py-2 text-sm border border-gray-300 rounded-xl" />
                                <p v-if="crudForm.errors.title" class="text-xs text-rose-600 mt-1">{{ crudForm.errors.title }}</p>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Empresa / Institución <span class="text-rose-500">*</span></label>
                                <input v-model="crudForm.company" type="text" required class="w-full px-3 py-2 text-sm border border-gray-300 rounded-xl" />
                                <p v-if="crudForm.errors.company" class="text-xs text-rose-600 mt-1">{{ crudForm.errors.company }}</p>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">RUC (11 dígitos)</label>
                                <input v-model="crudForm.company_ruc" type="text" maxlength="11" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-xl" />
                                <p v-if="crudForm.errors.company_ruc" class="text-xs text-rose-600 mt-1">{{ crudForm.errors.company_ruc }}</p>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Nombre de Contacto <span class="text-rose-500">*</span></label>
                                <input v-model="crudForm.contact_name" type="text" required class="w-full px-3 py-2 text-sm border border-gray-300 rounded-xl" />
                                <p v-if="crudForm.errors.contact_name" class="text-xs text-rose-600 mt-1">{{ crudForm.errors.contact_name }}</p>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Correo de Contacto <span class="text-rose-500">*</span></label>
                                <input v-model="crudForm.contact_email" type="email" required class="w-full px-3 py-2 text-sm border border-gray-300 rounded-xl" />
                                <p v-if="crudForm.errors.contact_email" class="text-xs text-rose-600 mt-1">{{ crudForm.errors.contact_email }}</p>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Teléfono / WhatsApp</label>
                                <input v-model="crudForm.contact_phone" type="text" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-xl" />
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Ubicación <span class="text-rose-500">*</span></label>
                                <input v-model="crudForm.location" type="text" required class="w-full px-3 py-2 text-sm border border-gray-300 rounded-xl" />
                                <p v-if="crudForm.errors.location" class="text-xs text-rose-600 mt-1">{{ crudForm.errors.location }}</p>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Programa Afín</label>
                                <select v-model="crudForm.study_program_id" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-xl bg-white">
                                    <option value="">Cualquier especialidad</option>
                                    <option v-for="prog in studyPrograms" :key="prog.id" :value="String(prog.id)">{{ prog.name }}</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Modalidad</label>
                                <select v-model="crudForm.modality" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-xl bg-white">
                                    <option value="Presencial">Presencial</option>
                                    <option value="Semipresencial">Semipresencial</option>
                                    <option value="Remoto">Remoto</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Tipo de Contrato</label>
                                <select v-model="crudForm.contract_type" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-xl bg-white">
                                    <option value="">No especificado</option>
                                    <option value="Tiempo Completo">Tiempo Completo</option>
                                    <option value="Medio Tiempo">Medio Tiempo</option>
                                    <option value="Prácticas Preprofesionales">Prácticas Preprofesionales</option>
                                    <option value="Prácticas Profesionales">Prácticas Profesionales</option>
                                    <option value="Por Locación / Proyecto">Por Locación / Proyecto</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Salario Referencial</label>
                                <input v-model="crudForm.salary_range" type="text" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-xl" />
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Fecha Límite</label>
                                <input v-model="crudForm.application_deadline" type="date" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-xl" />
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Enlace de Postulación</label>
                                <input v-model="crudForm.application_url" type="url" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-xl" />
                                <p v-if="crudForm.errors.application_url" class="text-xs text-rose-600 mt-1">{{ crudForm.errors.application_url }}</p>
                            </div>

                            <div class="sm:col-span-2">
                                <label class="block text-xs font-bold text-gray-700 mb-1">Descripción <span class="text-rose-500">*</span></label>
                                <textarea v-model="crudForm.description" rows="4" required class="w-full px-3 py-2 text-sm border border-gray-300 rounded-xl"></textarea>
                                <p v-if="crudForm.errors.description" class="text-xs text-rose-600 mt-1">{{ crudForm.errors.description }}</p>
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-2.5 pt-3 border-t border-gray-100">
                            <button type="button" @click="closeFormModal" class="px-4 py-2 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-bold cursor-pointer">
                                Cancelar
                            </button>
                            <button type="submit" :disabled="crudForm.processing" class="px-5 py-2 rounded-xl bg-purple-600 hover:bg-purple-700 text-white text-xs font-bold cursor-pointer">
                                {{ crudForm.processing ? 'Guardando...' : (isEditing ? 'Guardar Cambios' : 'Registrar Solicitud') }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- APPROVE / REJECT REVIEW MODAL -->
        <Teleport to="body">
            <div v-if="reviewModalOpen" class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
                <div class="bg-white rounded-2xl shadow-xl border border-gray-200 w-full max-w-md p-6 space-y-4">
                    <div class="flex items-center gap-3">
                        <div
                            class="w-11 h-11 rounded-xl flex items-center justify-center text-xl shrink-0"
                            :class="reviewAction === 'approve' ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'"
                        >
                            <i :class="reviewAction === 'approve' ? 'bi bi-check-circle-fill' : 'bi bi-x-circle-fill'"></i>
                        </div>
                        <div>
                            <h3 class="text-base font-extrabold text-gray-900">
                                {{ reviewAction === 'approve' ? 'Aprobar y Publicar Vacante' : 'Rechazar Solicitud de Vacante' }}
                            </h3>
                            <p class="text-xs text-gray-500">{{ targetSubmission?.title }} — {{ targetSubmission?.company }}</p>
                        </div>
                    </div>
                    <p class="text-xs text-gray-600 leading-relaxed">
                        <template v-if="reviewAction === 'approve'">
                            Al aprobar esta solicitud, la oferta se publicará automáticamente en el catálogo público de la Bolsa de Trabajo.
                        </template>
                        <template v-else>
                            Al rechazar esta solicitud, no se mostrará en la Bolsa de Trabajo (y si estuvo publicada previamente, será desactivada).
                        </template>
                    </p>
                    <form @submit.prevent="submitReview" class="space-y-3">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">
                                Observaciones / Notas <span class="text-gray-400 font-normal">(Opcional)</span>
                            </label>
                            <textarea
                                v-model="reviewForm.review_notes"
                                rows="3"
                                placeholder="Ej: Validado con contacto empresarial / Faltan requisitos mínimos..."
                                class="w-full px-3 py-2 text-sm border border-gray-300 rounded-xl focus:ring-2 focus:ring-purple-500"
                            ></textarea>
                            <p v-if="reviewForm.errors.review_notes" class="text-xs text-rose-600 mt-1">{{ reviewForm.errors.review_notes }}</p>
                        </div>
                        <div class="flex items-center justify-end gap-2 pt-2">
                            <button type="button" @click="closeReviewModal" class="px-4 py-2 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-bold cursor-pointer">
                                Cancelar
                            </button>
                            <button
                                type="submit"
                                :disabled="reviewForm.processing"
                                class="px-4 py-2 rounded-xl text-white text-xs font-bold cursor-pointer"
                                :class="reviewAction === 'approve' ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-rose-600 hover:bg-rose-700'"
                            >
                                {{ reviewForm.processing ? 'Procesando...' : (reviewAction === 'approve' ? 'Confirmar Aprobación' : 'Confirmar Rechazo') }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- DELETE MODAL -->
        <Teleport to="body">
            <div v-if="deleteModalOpen" class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
                <div class="bg-white rounded-2xl shadow-xl border border-gray-200 w-full max-w-md p-6 space-y-4">
                    <div class="flex items-center gap-3">
                        <div class="w-11 h-11 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center text-xl shrink-0">
                            <i class="bi bi-exclamation-triangle-fill"></i>
                        </div>
                        <div>
                            <h3 class="text-base font-extrabold text-gray-900">Eliminar Solicitud</h3>
                            <p class="text-xs text-gray-500">Esta acción eliminará el registro de solicitud.</p>
                        </div>
                    </div>
                    <p class="text-sm text-gray-700">
                        ¿Deseas eliminar la solicitud <strong>{{ itemToDelete?.title }}</strong> ({{ itemToDelete?.company }})?
                    </p>
                    <div class="flex items-center justify-end gap-2.5 pt-2">
                        <button type="button" @click="deleteModalOpen = false" class="px-4 py-2 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-bold cursor-pointer">
                            Cancelar
                        </button>
                        <button type="button" @click="executeDelete" :disabled="deleting" class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold cursor-pointer">
                            {{ deleting ? 'Eliminando...' : 'Sí, Eliminar' }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </AdminLayout>
</template>
