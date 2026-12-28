<script setup>
import { Link } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AdmissionForm from '@/Components/AdmissionForm.vue';

defineProps({
    programs: { type: Array, default: () => [] },
    areas: { type: Array, default: () => [] },
});
</script>

<template>
    <AdminLayout title="Crear Nuevo Examen / Ciclo"
                 subtitle="Configura una nueva convocatoria de admisión o ciclo CEPRE"
                 icon="bi-journal-plus"
                 :breadcrumbs="[
                     { label: 'Exámenes', url: route('admin.exams.index') },
                     { label: 'Crear Examen' }
                 ]">
        <div class="max-w-6xl mx-auto space-y-6">

            <div class="flex items-center justify-between">
                <Link :href="route('admin.exams.index')"
                      class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-500 hover:text-purple-600 transition">
                    <i class="bi bi-arrow-left"></i> Volver al listado
                </Link>
            </div>

            <AdmissionForm :programs="programs" :areas="areas" />

        </div>
    </AdminLayout>
</template>
