<script setup>
import { computed, ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';

const props = defineProps({
    admission: { type: Object, default: null },
    programs: { type: Array, default: () => [] },
    areas: { type: Array, default: () => [] },
});

const isEditing = computed(() => Boolean(props.admission));
const dateOnly = (value) => (value ? String(value).substring(0, 10) : '');

const processOptions = [
    { value: 'admisión', label: 'Examen de Admisión', hint: 'Convocatoria ordinaria o extraordinaria', icon: 'bi-journal-check' },
    { value: 'cepre', label: 'Ciclo CEPRE', hint: 'Curso preparatorio con simulacros', icon: 'bi-mortarboard-fill' },
    { value: 'matrícula', label: 'Matrícula', hint: 'Proceso de matrícula', icon: 'bi-person-check-fill' },
];

const programVacancies = ref(
    props.programs.map((p) => ({ program_id: p.id, name: p.name, vacancies: p.vacancies || 0 }))
);

const initialPrice = () => {
    if (!props.admission) return '';
    // In CEPRE a cost of 0 means it was left blank
    if (props.admission.process === 'cepre' && Number(props.admission.price) === 0) return '';
    return props.admission.price ?? '';
};

const form = useForm({
    ...(props.admission ? { _method: 'PUT' } : {}),
    period: props.admission?.period || '',
    process: props.admission?.process || 'admisión',
    type: props.admission?.type || 'ordinario',
    activity: props.admission?.activity || '',
    exam_date: dateOnly(props.admission?.exam_date),
    mock_exam_dates: [...(props.admission?.mock_exam_dates || [])],
    inscription_start_date: dateOnly(props.admission?.inscription_start_date),
    inscription_end_date: dateOnly(props.admission?.inscription_end_date),
    price: initialPrice(),
    tuition_fee: props.admission?.tuition_fee ?? '',
    monthly_fee: props.admission?.monthly_fee ?? '',
    duration: props.admission?.duration || '',
    area_id: props.admission?.area_id || '',
    indications: props.admission?.indications || '',
    total_vacancies: props.admission?.total_vacancies || 0,
    is_active: props.admission ? Boolean(props.admission.is_active) : true,
    url_pdf: null,
    results_url_pdf: null,
    programs: [],
});

const isCepre = computed(() => form.process === 'cepre');

const feeFields = computed(() => [
    { key: 'price', label: 'Derecho de inscripción', required: !isCepre.value },
    { key: 'tuition_fee', label: 'Costo de matrícula', required: false },
    { key: 'monthly_fee', label: 'Cuota mensual', required: false },
]);

const documents = computed(() => [
    { key: 'url_pdf', label: 'Bases oficiales', current: props.admission?.pdf_url, icon: 'bi-file-earmark-pdf-fill text-rose-500' },
    { key: 'results_url_pdf', label: 'Resultados', current: props.admission?.results_pdf_url, icon: 'bi-file-earmark-check-fill text-emerald-600' },
]);

const addMockExam = () => form.mock_exam_dates.push('');
const removeMockExam = (index) => {
    form.mock_exam_dates.splice(index, 1);
    form.clearErrors(...Object.keys(form.errors).filter((key) => key.startsWith('mock_exam_dates')));
};

const updateTotalFromPrograms = () => {
    const sum = programVacancies.value.reduce((acc, curr) => acc + (Number(curr.vacancies) || 0), 0);
    if (sum > 0) {
        form.total_vacancies = sum;
    }
};

const submit = () => {
    form.programs = programVacancies.value.map((pv) => ({
        program_id: pv.program_id,
        vacancies: Number(pv.vacancies) || 0,
    }));

    const url = isEditing.value
        ? route('admin.exams.update', props.admission.id)
        : route('admin.exams.store');

    form.transform((data) => ({
        ...data,
        mock_exam_dates: data.process === 'cepre' ? data.mock_exam_dates : [],
    })).post(url, { preserveScroll: true });
};

const cardClass = 'bg-white rounded-3xl border border-slate-200/80 p-5 sm:p-6 shadow-sm space-y-5';
const titleClass = 'text-sm font-extrabold text-slate-800 flex items-center gap-2';
const labelClass = 'block text-xs font-bold text-slate-700';
const inputClass = 'w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm text-slate-800 focus:bg-white focus:ring-2 focus:ring-purple-500 transition';
</script>

<template>
    <form @submit.prevent="submit" class="space-y-6">
        <div v-if="form.hasErrors" role="alert"
             class="px-4 py-3 rounded-2xl bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-700">
            <i class="bi bi-exclamation-triangle-fill mr-1"></i> Revisa los campos marcados antes de guardar.
        </div>

        <!-- Proceso -->
        <fieldset>
            <legend class="text-sm font-extrabold text-slate-800 mb-3">¿Qué proceso vas a registrar?</legend>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <label v-for="option in processOptions" :key="option.value"
                       class="flex items-center gap-3 p-4 rounded-2xl border-2 cursor-pointer transition focus-within:ring-2 focus-within:ring-purple-500"
                       :class="form.process === option.value ? 'border-purple-600 bg-purple-50' : 'border-slate-200 bg-white hover:border-purple-300'">
                    <input type="radio" name="process" :value="option.value" v-model="form.process" class="sr-only" />
                    <i class="bi text-xl" :class="[option.icon, form.process === option.value ? 'text-purple-600' : 'text-slate-400']"></i>
                    <span>
                        <span class="block text-sm font-bold text-slate-800">{{ option.label }}</span>
                        <span class="block text-xs text-slate-500">{{ option.hint }}</span>
                    </span>
                </label>
            </div>
            <p v-if="form.errors.process" class="text-rose-600 text-xs mt-1.5">{{ form.errors.process }}</p>
        </fieldset>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
            <div class="lg:col-span-2 space-y-6">
                <!-- Datos generales -->
                <section :class="cardClass">
                    <h3 :class="titleClass"><i class="bi bi-info-circle-fill text-purple-600"></i> Datos generales</h3>
                    <div class="space-y-1.5">
                        <label for="activity" :class="labelClass">Nombre de la actividad <span class="text-rose-500">*</span></label>
                        <input type="text" id="activity" v-model="form.activity" :class="inputClass"
                               :placeholder="isCepre ? 'Ej. Ciclo Regular CEPRE-FVC 2027-I' : 'Ej. Examen de Admisión Ordinario 2027-I'" />
                        <p v-if="form.errors.activity" class="text-rose-600 text-xs">{{ form.errors.activity }}</p>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label for="period" :class="labelClass">Periodo académico <span class="text-rose-500">*</span></label>
                            <input type="text" id="period" v-model="form.period" placeholder="Ej. 2027-I" :class="inputClass" />
                            <p v-if="form.errors.period" class="text-rose-600 text-xs">{{ form.errors.period }}</p>
                        </div>
                        <div class="space-y-1.5">
                            <label for="type" :class="labelClass">Tipo de convocatoria <span class="text-rose-500">*</span></label>
                            <select id="type" v-model="form.type" :class="inputClass">
                                <option value="ordinario">Ordinario</option>
                                <option value="extraordinario">Extraordinario</option>
                            </select>
                            <p v-if="form.errors.type" class="text-rose-600 text-xs">{{ form.errors.type }}</p>
                        </div>
                        <div class="space-y-1.5">
                            <label for="duration" :class="labelClass">Duración</label>
                            <input type="text" id="duration" v-model="form.duration" :class="inputClass"
                                   :placeholder="isCepre ? 'Ej. 12 semanas' : 'Ej. Día único'" />
                            <p v-if="form.errors.duration" class="text-rose-600 text-xs">{{ form.errors.duration }}</p>
                        </div>
                        <div class="space-y-1.5">
                            <label for="area_id" :class="labelClass">Área responsable</label>
                            <select id="area_id" v-model="form.area_id" :class="inputClass">
                                <option value="">General / sin área</option>
                                <option v-for="area in areas" :key="area.id" :value="area.id">{{ area.name }}</option>
                            </select>
                            <p v-if="form.errors.area_id" class="text-rose-600 text-xs">{{ form.errors.area_id }}</p>
                        </div>
                    </div>
                </section>

                <!-- Cronograma -->
                <section :class="cardClass">
                    <h3 :class="titleClass"><i class="bi bi-calendar-range text-purple-600"></i> Cronograma</h3>
                    <fieldset class="space-y-2">
                        <legend :class="labelClass">Período de inscripción <span class="font-normal text-slate-500">(opcional)</span></legend>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <label for="inscription_start_date" class="block text-xs text-slate-600">Inicio</label>
                                <input type="date" id="inscription_start_date" v-model="form.inscription_start_date" :class="inputClass" />
                                <p v-if="form.errors.inscription_start_date" class="text-rose-600 text-xs">{{ form.errors.inscription_start_date }}</p>
                            </div>
                            <div class="space-y-1.5">
                                <label for="inscription_end_date" class="block text-xs text-slate-600">Fin</label>
                                <input type="date" id="inscription_end_date" v-model="form.inscription_end_date"
                                       :min="form.inscription_start_date || undefined" :class="inputClass" />
                                <p v-if="form.errors.inscription_end_date" class="text-rose-600 text-xs">{{ form.errors.inscription_end_date }}</p>
                            </div>
                        </div>
                        <p v-if="isCepre" class="text-xs text-slate-500">Si dejas ambas fechas vacías, la página de CEPRE mostrará «Abierto».</p>
                    </fieldset>

                    <!-- Simulacros (CEPRE) -->
                    <fieldset v-if="isCepre" class="p-4 rounded-2xl bg-purple-50/60 border border-purple-100 space-y-3">
                        <legend class="sr-only">Fechas de simulacros</legend>
                        <div class="flex items-center justify-between gap-3">
                            <span :class="labelClass">Fechas de simulacros <span class="font-normal text-slate-500">(opcional)</span></span>
                            <button type="button" @click="addMockExam"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-white border border-purple-200 text-xs font-bold text-purple-700 hover:bg-purple-100 transition cursor-pointer">
                                <i class="bi bi-plus-lg"></i> Agregar simulacro
                            </button>
                        </div>
                        <p v-if="!form.mock_exam_dates.length" class="text-xs text-slate-500">Aún no hay simulacros programados.</p>
                        <div v-else class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div v-for="(_, index) in form.mock_exam_dates" :key="index" class="space-y-1.5">
                                <label :for="`mock_exam_${index}`" class="block text-xs text-slate-600">Simulacro {{ index + 1 }}</label>
                                <div class="flex items-center gap-2">
                                    <input type="date" :id="`mock_exam_${index}`" v-model="form.mock_exam_dates[index]" :class="inputClass" />
                                    <button type="button" @click="removeMockExam(index)" :aria-label="`Quitar simulacro ${index + 1}`"
                                            class="p-2 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition cursor-pointer">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </div>
                                <p v-if="form.errors[`mock_exam_dates.${index}`]" class="text-rose-600 text-xs">{{ form.errors[`mock_exam_dates.${index}`] }}</p>
                            </div>
                        </div>
                        <p v-if="form.errors.mock_exam_dates" class="text-rose-600 text-xs">{{ form.errors.mock_exam_dates }}</p>
                    </fieldset>

                    <div class="space-y-1.5 sm:w-1/2 sm:pr-2">
                        <label for="exam_date" :class="labelClass">{{ isCepre ? 'Evaluación final' : 'Fecha del examen' }} <span class="text-rose-500">*</span></label>
                        <input type="date" id="exam_date" v-model="form.exam_date" :class="inputClass" />
                        <p v-if="form.errors.exam_date" class="text-rose-600 text-xs">{{ form.errors.exam_date }}</p>
                    </div>
                </section>

                <!-- Costos -->
                <section :class="cardClass">
                    <h3 :class="titleClass"><i class="bi bi-cash-coin text-purple-600"></i> Costos</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div v-for="fee in feeFields" :key="fee.key" class="space-y-1.5">
                            <label :for="fee.key" :class="labelClass">
                                {{ fee.label }}
                                <span v-if="fee.required" class="text-rose-500">*</span>
                                <span v-else class="font-normal text-slate-500">(opcional)</span>
                            </label>
                            <div class="relative">
                                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-500 text-xs font-bold">S/</span>
                                <input type="number" :id="fee.key" v-model="form[fee.key]" step="0.01" min="0" placeholder="0.00"
                                       :class="inputClass" style="padding-left: 2.25rem" />
                            </div>
                            <p v-if="form.errors[fee.key]" class="text-rose-600 text-xs">{{ form.errors[fee.key] }}</p>
                        </div>
                    </div>
                    <p v-if="isCepre" class="text-xs text-slate-500">Sin derecho de inscripción, ese costo no aparece en la página de CEPRE.</p>
                </section>

                <!-- Vacantes -->
                <section :class="cardClass">
                    <div class="flex items-center justify-between gap-4">
                        <h3 :class="titleClass"><i class="bi bi-people-fill text-purple-600"></i> Vacantes por carrera</h3>
                        <div class="flex items-center gap-2">
                            <label for="total_vacancies" :class="labelClass">Total <span class="text-rose-500">*</span></label>
                            <input type="number" id="total_vacancies" v-model="form.total_vacancies" min="0"
                                   class="w-24 px-3 py-1.5 bg-purple-50 border border-purple-200 rounded-xl text-sm font-extrabold text-purple-700 text-center" />
                        </div>
                    </div>
                    <p v-if="form.errors.total_vacancies" class="text-rose-600 text-xs">{{ form.errors.total_vacancies }}</p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <label v-for="pv in programVacancies" :key="pv.program_id"
                               class="p-3 bg-slate-50 border border-slate-200/80 rounded-2xl flex items-center justify-between gap-3">
                            <span class="text-xs font-bold text-slate-700">{{ pv.name }}</span>
                            <input type="number" v-model="pv.vacancies" min="0" @input="updateTotalFromPrograms"
                                   class="w-20 px-2.5 py-1.5 bg-white border border-slate-200 rounded-xl text-sm font-bold text-slate-800 text-center focus:ring-2 focus:ring-purple-500 transition" />
                        </label>
                    </div>
                </section>

                <!-- Indicaciones -->
                <section :class="cardClass">
                    <label for="indications" :class="titleClass"><i class="bi bi-card-text text-purple-600"></i> Indicaciones para el postulante</label>
                    <textarea id="indications" v-model="form.indications" rows="4" :class="inputClass"
                              placeholder="Requisitos, hora de ingreso, útiles permitidos, etc."></textarea>
                    <p v-if="form.errors.indications" class="text-rose-600 text-xs">{{ form.errors.indications }}</p>
                </section>
            </div>

            <!-- Publicación y documentos -->
            <aside class="space-y-6 lg:sticky lg:top-24">
                <section :class="cardClass">
                    <h3 :class="titleClass"><i class="bi bi-file-earmark-arrow-up-fill text-purple-600"></i> Documentos PDF</h3>
                    <div v-for="doc in documents" :key="doc.key" class="space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <label :for="doc.key" :class="labelClass"><i class="bi mr-1" :class="doc.icon"></i> {{ doc.label }}</label>
                            <a v-if="doc.current" :href="doc.current" target="_blank" rel="noopener"
                               class="text-xs font-bold text-purple-700 hover:underline"><i class="bi bi-eye"></i> Ver actual</a>
                        </div>
                        <input type="file" :id="doc.key" accept="application/pdf"
                               @change="form[doc.key] = $event.target.files[0] || null"
                               class="w-full text-xs text-slate-500 file:mr-2 file:py-2 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-purple-50 file:text-purple-700 hover:file:bg-purple-100 cursor-pointer" />
                        <p class="text-xs text-slate-500">{{ doc.current ? 'Elige un PDF para reemplazar el actual.' : 'Opcional. Máximo 10 MB.' }}</p>
                        <p v-if="form.errors[doc.key]" class="text-rose-600 text-xs">{{ form.errors[doc.key] }}</p>
                    </div>
                </section>

                <section :class="cardClass">
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="checkbox" v-model="form.is_active"
                               class="w-5 h-5 text-purple-600 bg-slate-100 border-slate-300 rounded focus:ring-purple-500" />
                        <span>
                            <span class="block text-sm font-bold text-slate-800">Convocatoria activa</span>
                            <span class="block text-xs text-slate-500">Visible para el público</span>
                        </span>
                    </label>
                    <div class="space-y-2">
                        <button type="submit" :disabled="form.processing"
                                class="w-full px-6 py-3 bg-purple-600 hover:bg-purple-700 text-white font-bold text-sm rounded-xl shadow-sm transition disabled:opacity-50 flex items-center justify-center gap-2 cursor-pointer">
                            <i class="bi bi-save"></i>
                            {{ form.processing ? 'Guardando...' : (isEditing ? 'Guardar cambios' : 'Crear convocatoria') }}
                        </button>
                        <Link :href="route('admin.exams.index')"
                              class="block text-center px-6 py-2.5 rounded-xl border border-slate-200 text-slate-700 font-bold text-sm hover:bg-slate-50 transition">
                            Cancelar
                        </Link>
                    </div>
                </section>
            </aside>
        </div>
    </form>
</template>
