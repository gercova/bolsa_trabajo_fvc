<script setup>
import { Link } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AdmissionForm from '@/Components/AdmissionForm.vue';

defineProps({
    admission: { type: Object, required: true },
    programs: { type: Array, default: () => [] },
    areas: { type: Array, default: () => [] },
});
</script>

<template>
    <AdminLayout :title="`Editar Convocatoria - ${admission.period}`"
                 subtitle="Actualiza las especificaciones, fechas, costos y bases del proceso"
                 icon="bi-pencil-square"
                 :breadcrumbs="[
                     { label: 'Exámenes', url: route('admin.exams.index') },
                     { label: `Editar #${admission.id}` }
                 ]">
        <div class="max-w-6xl mx-auto space-y-6">

            <div class="flex items-center justify-between">
                <Link :href="route('admin.exams.index')"
                      class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-500 hover:text-purple-600 transition">
                    <i class="bi bi-arrow-left"></i> Volver al listado
                </Link>
                <div class="flex items-center gap-2">
                    <span class="text-xs px-2.5 py-1 rounded-full font-bold uppercase tracking-wider"
                          :class="admission.is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600'">
                        {{ admission.is_active ? 'Publicado Activo' : 'Inactivo / Oculto' }}
                    </span>
                    <span class="text-xs px-2.5 py-1 rounded-full font-bold uppercase tracking-wider bg-purple-100 text-purple-700">
                        {{ admission.process }}
                    </span>
                </div>
            </div>

            <AdmissionForm :admission="admission" :programs="programs" :areas="areas" />

        </div>
    </AdminLayout>
</template>
