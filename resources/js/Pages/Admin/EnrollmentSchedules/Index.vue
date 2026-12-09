<script setup>
import { computed, ref, watch } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';

const page = usePage();

const props = defineProps({
    schedules: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
});

// Filters
const search = ref(props.filters.search || '');
const type = ref(props.filters.type || '');
const status = ref(props.filters.status || '');

const handleFilter = () => {
    router.get(route('admin.enrollments.index'), {
        search: search.value || undefined,
        type: type.value || undefined,
        status: status.value || undefined,
    }, {
        preserveState: true,
        replace: true,
    });
};

const clearFilter = () => {
    search.value = '';
    type.value = '';
    status.value = '';
    router.get(route('admin.enrollments.index'));
};

// Toggle status
const togglingId = ref(null);
const toggleStatus = (schedule) => {
    togglingId.value = schedule.id;
    router.patch(route('admin.enrollments.toggle-status', schedule.id), {}, {
        preserveScroll: true,
        onFinish: () => {
            togglingId.value = null;
        },
    });
};

// Delete modal
const deletingSchedule = ref(null);
const confirmDelete = (schedule) => {
    deletingSchedule.value = schedule;
};

const executeDelete = () => {
    if (!deletingSchedule.value) return;
    router.delete(route('admin.enrollments.destroy', deletingSchedule.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            deletingSchedule.value = null;
        },
    });
};

const formatDate = (dateStr) => {
    if (!dateStr) return '-';
    const parts = dateStr.split('-');
    if (parts.length === 3) {
        return `${parts[2].substring(0, 2)}/${parts[1]}/${parts[0]}`;
    }
    return dateStr;
};

// Excel Import Modal & Validation Errors
const showImportModal = ref(false);
const importFileInput = ref(null);
const importFileName = ref('');
const clientFileError = ref('');
const showImportErrors = ref(true);

const importErrors = computed(() => page.props.flash?.import_errors || []);
watch(importErrors, (val) => {
    if (val && val.length > 0) {
        showImportErrors.value = true;
    }
});

const importForm = useForm({
    file: null,
});

const openImportModal = () => {
    importForm.clearErrors();
    clientFileError.value = '';
    showImportModal.value = true;
};

const closeImportModal = () => {
    if (importForm.processing) return;
    showImportModal.value = false;
    importForm.reset();
    importForm.clearErrors();
    importFileName.value = '';
    clientFileError.value = '';
    if (importFileInput.value) {
        importFileInput.value.value = '';
    }
};

const handleImportFileChange = (e) => {
    const file = e.target.files?.[0] || null;
    clientFileError.value = '';
    importForm.clearErrors('file');

    if (!file) {
        importForm.file = null;
        importFileName.value = '';
        return;
    }

    const allowedExtensions = ['xlsx', 'xls', 'csv'];
    const ext = file.name.split('.').pop()?.toLowerCase() || '';
    if (!allowedExtensions.includes(ext)) {
        clientFileError.value = 'Formato no válido. Solo se permiten archivos .xlsx, .xls o .csv.';
        importForm.file = null;
        importFileName.value = '';
        return;
    }

    if (file.size > 10 * 1024 * 1024) {
        clientFileError.value = 'El archivo supera el límite máximo de 10 MB.';
        importForm.file = null;
        importFileName.value = '';
        return;
    }

    importForm.file = file;
    importFileName.value = file.name;
};

const submitImport = () => {
    if (!importForm.file) {
        clientFileError.value = 'Debe seleccionar un archivo Excel o CSV para continuar.';
        return;
    }

    importForm.post(route('admin.enrollments.import'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            showImportModal.value = false;
            importForm.reset();
            importFileName.value = '';
            clientFileError.value = '';
            if (importFileInput.value) {
                importFileInput.value.value = '';
            }
        },
    });
};
</script>

<template>
    <AdminLayout title="Cronogramas de Matrícula"
                 subtitle="Gestiona los períodos de matrícula ordinaria y extraordinaria con sus calendarios y cupos"
                 icon="bi-calendar2-check"
                 :breadcrumbs="[
                     { label: 'Matrículas' }
                 ]">
        <div class="space-y-6">

            <!-- Stats Bar -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                <div class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-xs text-center">
                    <div class="text-2xl font-black text-indigo-600">{{ schedules.total || 0 }}</div>
                    <div class="text-xs text-slate-500 font-semibold mt-0.5">Total Cronogramas</div>
                </div>
                <div class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-xs text-center">
                    <div class="text-2xl font-black text-emerald-600">
                        {{ schedules.data ? schedules.data.filter(s => s.is_active).length : 0 }}
                    </div>
                    <div class="text-xs text-slate-500 font-semibold mt-0.5">Activos en Página</div>
                </div>
                <div class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-xs text-center">
                    <div class="text-2xl font-black text-blue-600">
                        {{ schedules.data ? schedules.data.filter(s => s.enrollment_type === 'ordinaria').length : 0 }}
                    </div>
                    <div class="text-xs text-slate-500 font-semibold mt-0.5">Ordinarias</div>
                </div>
                <div class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-xs text-center">
                    <div class="text-2xl font-black text-purple-600">
                        {{ schedules.data ? schedules.data.filter(s => s.enrollment_type === 'extraordinaria').length : 0 }}
                    </div>
                    <div class="text-xs text-slate-500 font-semibold mt-0.5">Extraordinarias</div>
                </div>
            </div>

            <!-- Row-level Excel validation errors -->
            <div v-if="showImportErrors && importErrors.length > 0"
                 class="bg-amber-50 border border-amber-200 rounded-2xl p-4 sm:p-5 space-y-2 shadow-sm">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2 text-amber-900 font-extrabold text-xs uppercase tracking-wider">
                        <i class="bi bi-exclamation-octagon-fill text-amber-600 text-base"></i>
                        <span>Observaciones de Validación en Importación Excel ({{ importErrors.length }})</span>
                    </div>
                    <button type="button" @click="showImportErrors = false" class="text-amber-700 hover:text-amber-900 p-1 cursor-pointer">
                        <i class="bi bi-x-lg text-xs"></i>
                    </button>
                </div>
                <ul class="list-disc pl-5 space-y-1 text-xs text-amber-900 max-h-44 overflow-y-auto">
                    <li v-for="(err, idx) in importErrors" :key="idx">{{ err }}</li>
                </ul>
            </div>

            <!-- Card Principal -->
            <div class="bg-white rounded-3xl border border-slate-200/80 shadow-sm overflow-hidden">

                <!-- Header de la tarjeta -->
                <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 p-5 sm:p-6 border-b border-slate-100">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-indigo-50 flex items-center justify-center text-indigo-600 text-lg shrink-0">
                            <i class="bi bi-calendar2-check-fill"></i>
                        </div>
                        <div>
                            <h2 class="text-base font-extrabold text-slate-900 tracking-tight">Cronogramas Registrados</h2>
                            <p class="text-xs text-slate-400">Control de fechas límites, derecho de matrícula y cupos por carrera</p>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                        <a :href="route('matriculas')" target="_blank"
                           class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-xl transition">
                            <i class="bi bi-box-arrow-up-right"></i> Ver en Web
                        </a>
                        <button type="button"
                                @click="openImportModal"
                                class="inline-flex items-center gap-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold uppercase tracking-wider px-4 py-2.5 rounded-xl transition shadow-md shadow-emerald-600/20 shrink-0 cursor-pointer">
                            <i class="bi bi-file-earmark-spreadsheet-fill"></i> Importar Excel
                        </button>
                        <Link :href="route('admin.enrollments.create')"
                              class="inline-flex items-center gap-2 bg-gradient-to-r from-indigo-600 to-purple-600 hover:from-indigo-700 hover:to-purple-700 text-white text-xs font-bold uppercase tracking-wider px-4 py-2.5 rounded-xl transition shadow-md shadow-indigo-500/20 shrink-0">
                            <i class="bi bi-plus-lg"></i> Nuevo Cronograma
                        </Link>
                    </div>
                </div>

                <!-- Buscador y Filtros -->
                <div class="p-4 sm:p-5 bg-slate-50/60 border-b border-slate-100 flex flex-col md:flex-row gap-3">
                    <div class="relative flex-1">
                        <i class="bi bi-search absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                        <input type="text" v-model="search" @keyup.enter="handleFilter"
                               placeholder="Buscar por período académico u observaciones..."
                               class="w-full pl-9 pr-4 py-2 bg-white border border-slate-200 rounded-xl text-xs font-medium text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition" />
                    </div>
                    <select v-model="type" @change="handleFilter"
                            class="px-3.5 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:ring-2 focus:ring-indigo-500">
                        <option value="">Todos los tipos</option>
                        <option value="ordinaria">Matrícula Ordinaria</option>
                        <option value="extraordinaria">Matrícula Extraordinaria</option>
                    </select>
                    <select v-model="status" @change="handleFilter"
                            class="px-3.5 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:ring-2 focus:ring-indigo-500">
                        <option value="">Todos los estados</option>
                        <option value="active">Activos</option>
                        <option value="inactive">Inactivos</option>
                    </select>
                    <button @click="handleFilter"
                            class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition flex items-center justify-center gap-1.5 shadow-sm">
                        <i class="bi bi-funnel"></i> Filtrar
                    </button>
                    <button v-if="search || type || status" @click="clearFilter"
                            class="px-3 py-2 bg-white hover:bg-slate-100 text-slate-500 rounded-xl text-xs font-bold border border-slate-200 transition flex items-center justify-center gap-1">
                        <i class="bi bi-x-circle"></i> Limpiar
                    </button>
                </div>

                <!-- Tabla -->
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50/80 text-slate-400 font-extrabold uppercase tracking-wider border-b border-slate-100">
                            <tr>
                                <th class="px-5 py-3.5">#</th>
                                <th class="px-5 py-3.5">Período / Tipo</th>
                                <th class="px-5 py-3.5">Fechas (Inicio - Cierre)</th>
                                <th class="px-5 py-3.5">Costo (S/)</th>
                                <th class="px-5 py-3.5">Cupos Detallados</th>
                                <th class="px-5 py-3.5">Estado</th>
                                <th class="px-5 py-3.5 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            <tr v-for="schedule in schedules.data" :key="schedule.id" class="hover:bg-slate-50/80 transition-colors">
                                <td class="px-5 py-4 font-mono font-bold text-slate-400">{{ schedule.id }}</td>
                                <td class="px-5 py-4">
                                    <div class="font-extrabold text-slate-900 text-sm">{{ schedule.academic_period }}</div>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider mt-1"
                                          :class="schedule.enrollment_type === 'ordinaria' ? 'bg-blue-50 text-blue-700 border border-blue-200' : 'bg-purple-50 text-purple-700 border border-purple-200'">
                                        <i class="bi" :class="schedule.enrollment_type === 'ordinaria' ? 'bi-check-circle' : 'bi-stars'"></i>
                                        {{ schedule.enrollment_type === 'ordinaria' ? 'Ordinaria' : 'Extraordinaria' }}
                                    </span>
                                </td>
                                <td class="px-5 py-4 font-medium">
                                    <div class="flex items-center gap-1.5 text-slate-800">
                                        <i class="bi bi-calendar-event text-slate-400"></i>
                                        <span>{{ formatDate(schedule.start_date) }}</span>
                                        <span class="text-slate-300">al</span>
                                        <span>{{ formatDate(schedule.end_date) }}</span>
                                    </div>
                                    <p v-if="schedule.observations" class="text-[11px] text-slate-400 truncate max-w-xs mt-0.5">
                                        {{ schedule.observations }}
                                    </p>
                                </td>
                                <td class="px-5 py-4 font-mono font-bold text-slate-900">
                                    S/ {{ Number(schedule.enrollment_fee).toFixed(2) }}
                                </td>
                                <td class="px-5 py-4">
                                    <div v-if="schedule.details && schedule.details.length" class="flex flex-wrap gap-1">
                                        <span v-for="d in schedule.details.slice(0, 3)" :key="d.id"
                                              class="text-[10px] bg-slate-100 text-slate-700 font-semibold px-2 py-0.5 rounded-md">
                                            {{ d.program ? d.program.name.substring(0, 15) : 'Prog' }}... ({{ d.available_slots }})
                                        </span>
                                        <span v-if="schedule.details.length > 3" class="text-[10px] text-slate-400 font-bold self-center">
                                            +{{ schedule.details.length - 3 }} más
                                        </span>
                                    </div>
                                    <span v-else class="text-slate-400 italic text-[11px]">Sin detalle de cupos</span>
                                </td>
                                <td class="px-5 py-4">
                                    <button @click="toggleStatus(schedule)"
                                            :disabled="togglingId === schedule.id"
                                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold transition shadow-xs cursor-pointer"
                                            :class="schedule.is_active ? 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200' : 'bg-slate-100 text-slate-500 hover:bg-slate-200 border border-slate-200'">
                                        <span class="w-1.5 h-1.5 rounded-full"
                                              :class="schedule.is_active ? 'bg-emerald-500 animate-pulse' : 'bg-slate-400'"></span>
                                        <span>{{ schedule.is_active ? 'Activo' : 'Inactivo' }}</span>
                                    </button>
                                </td>
                                <td class="px-5 py-4 text-right">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <Link :href="route('admin.enrollments.edit', schedule.id)"
                                              class="p-2 text-indigo-600 hover:bg-indigo-50 rounded-xl transition" title="Editar">
                                            <i class="bi bi-pencil-square text-sm"></i>
                                        </Link>
                                        <button @click="confirmDelete(schedule)"
                                                class="p-2 text-rose-500 hover:bg-rose-50 rounded-xl transition" title="Eliminar">
                                            <i class="bi bi-trash text-sm"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!schedules.data || schedules.data.length === 0">
                                <td colspan="7" class="px-5 py-12 text-center text-slate-400">
                                    <i class="bi bi-calendar-x text-3xl mb-2 block"></i>
                                    <p class="font-bold">No se encontraron cronogramas de matrícula</p>
                                    <p class="text-[11px] text-slate-400 mt-1">Prueba ajustando los filtros o registra uno nuevo</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Paginación -->
                <div v-if="schedules.links && schedules.links.length > 3"
                     class="p-4 border-t border-slate-100 flex items-center justify-between flex-wrap gap-2">
                    <span class="text-xs text-slate-400">
                        Mostrando {{ schedules.from || 0 }} - {{ schedules.to || 0 }} de {{ schedules.total || 0 }}
                    </span>
                    <div class="flex items-center gap-1">
                        <template v-for="(link, i) in schedules.links" :key="i">
                            <Link v-if="link.url" :href="link.url"
                                  v-html="link.label"
                                  class="px-2.5 py-1 text-xs font-bold rounded-lg transition"
                                  :class="link.active ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100'"></Link>
                            <span v-else v-html="link.label" class="px-2.5 py-1 text-xs text-slate-300"></span>
                        </template>
                    </div>
                </div>

            </div>

        </div>

        <!-- Modal Confirmación Eliminar -->
        <Teleport to="body">
            <div v-if="deletingSchedule" class="fixed inset-0 z-[100] flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-xs">
                <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-100 space-y-4">
                    <div class="w-12 h-12 rounded-2xl bg-rose-50 text-rose-500 flex items-center justify-center text-xl mx-auto">
                        <i class="bi bi-exclamation-triangle"></i>
                    </div>
                    <div class="text-center">
                        <h3 class="text-base font-extrabold text-slate-900">¿Eliminar este cronograma?</h3>
                        <p class="text-xs text-slate-500 mt-1">
                            Se eliminará el cronograma del período <strong>{{ deletingSchedule.academic_period }}</strong> y todos sus cupos asociados. Esta acción no se puede deshacer.
                        </p>
                    </div>
                    <div class="flex items-center justify-center gap-3 pt-2">
                        <button @click="deletingSchedule = null"
                                class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 text-xs font-bold hover:bg-slate-50 transition">
                            Cancelar
                        </button>
                        <button @click="executeDelete"
                                class="px-5 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold transition shadow-md shadow-rose-500/20">
                            Sí, eliminar
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Modal Importación Excel -->
        <Teleport to="body">
            <div v-if="showImportModal" class="fixed inset-0 z-[100] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
                <div class="bg-white rounded-3xl max-w-xl w-full shadow-2xl border border-slate-100 overflow-hidden">
                    <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 bg-slate-50/70">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center text-lg shrink-0">
                                <i class="bi bi-file-earmark-spreadsheet-fill"></i>
                            </div>
                            <div>
                                <h3 class="text-sm font-extrabold text-slate-900">Importar Cronogramas de Matrícula</h3>
                                <p class="text-xs text-slate-500">Carga masiva de cronogramas y cupos por carrera</p>
                            </div>
                        </div>
                        <button type="button"
                                @click="closeImportModal"
                                :disabled="importForm.processing"
                                class="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg hover:bg-slate-100 transition cursor-pointer">
                            <i class="bi bi-x-lg text-sm"></i>
                        </button>
                    </div>

                    <form @submit.prevent="submitImport" class="p-6 space-y-5">
                        <!-- Download Template -->
                        <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="text-xs text-emerald-900 space-y-0.5">
                                <p class="font-extrabold">Plantilla Oficial de Matrículas</p>
                                <p class="text-emerald-700">Descarga el formato Excel con cronogramas ordinaria/extraordinaria y cupos por carrera.</p>
                            </div>
                            <a :href="route('admin.enrollments.template')"
                               class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm transition shrink-0">
                                <i class="bi bi-download"></i>
                                <span>Descargar Plantilla</span>
                            </a>
                        </div>

                        <!-- Dropzone -->
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">
                                Archivo Excel o CSV <span class="text-rose-500">*</span>
                            </label>
                            <label for="enrollments_import_file"
                                   class="flex flex-col items-center justify-center w-full h-32 border-2 border-dashed rounded-2xl cursor-pointer transition-all group"
                                   :class="(importForm.errors.file || clientFileError) ? 'border-rose-400 bg-rose-50/40' : 'border-slate-300 bg-slate-50 hover:bg-emerald-50/60 hover:border-emerald-400'">
                                <div v-if="!importFileName" class="flex flex-col items-center gap-1.5 px-4 text-center">
                                    <i class="bi bi-cloud-arrow-up-fill text-3xl text-slate-400 group-hover:text-emerald-600 transition"></i>
                                    <p class="text-xs text-slate-600 group-hover:text-emerald-700 font-medium">
                                        Haz clic para seleccionar un archivo <span class="font-bold">.xlsx, .xls o .csv</span>
                                    </p>
                                    <p class="text-[11px] text-slate-400">Tamaño máximo: 10 MB</p>
                                </div>
                                <div v-else class="flex flex-col items-center gap-1 px-4 text-center">
                                    <i class="bi bi-file-earmark-check-fill text-3xl text-emerald-600"></i>
                                    <p class="text-xs font-bold text-emerald-800">{{ importFileName }}</p>
                                    <p class="text-[11px] text-slate-400">Haz clic para cambiar el archivo</p>
                                </div>
                                <input id="enrollments_import_file"
                                       ref="importFileInput"
                                       type="file"
                                       accept=".xlsx,.xls,.csv"
                                       class="hidden"
                                       @change="handleImportFileChange" />
                            </label>
                            <p v-if="importForm.errors.file || clientFileError" class="text-xs text-rose-600 font-semibold mt-1.5">
                                {{ importForm.errors.file || clientFileError }}
                            </p>
                        </div>

                        <!-- Rules Box -->
                        <div class="bg-blue-50 border border-blue-200 rounded-2xl p-3.5 text-[11px] text-blue-900 space-y-1 leading-relaxed">
                            <p class="font-bold flex items-center gap-1.5">
                                <i class="bi bi-shield-check text-blue-600"></i> Validaciones aplicadas automáticamente:
                            </p>
                            <p>• <strong>Campos obligatorios:</strong> Período Académico (máx. 30 car.), Tipo Matrícula (<code>ordinaria</code> o <code>extraordinaria</code>), Costo Matrícula (&gt;= 0), Fecha Inicio y Fecha Cierre (<code>Cierre &gt;= Inicio</code>).</p>
                            <p>• <strong>Cupos por programa:</strong> Enteros &gt;= 0 asociados automáticamente a cada carrera del sistema.</p>
                        </div>

                        <div class="flex items-center justify-end gap-3 pt-2 border-t border-slate-100">
                            <button type="button"
                                    @click="closeImportModal"
                                    :disabled="importForm.processing"
                                    class="px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-xs font-bold hover:bg-slate-50 transition cursor-pointer">
                                Cancelar
                            </button>
                            <button type="submit"
                                    :disabled="importForm.processing || !importForm.file"
                                    class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-md shadow-emerald-600/20 transition flex items-center gap-2 disabled:opacity-50 cursor-pointer">
                                <i v-if="importForm.processing" class="bi bi-arrow-repeat animate-spin"></i>
                                <i v-else class="bi bi-upload"></i>
                                <span>{{ importForm.processing ? 'Validando e Importando...' : 'Importar Cronogramas' }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>
    </AdminLayout>
</template>
