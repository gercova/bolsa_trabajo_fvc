<script setup>
import { computed, ref } from 'vue';
import { Ckeditor } from '@ckeditor/ckeditor5-vue';
import {
    Alignment,
    Autoformat,
    BlockQuote,
    Bold,
    ClassicEditor,
    Essentials,
    FontBackgroundColor,
    FontColor,
    FontSize,
    Heading,
    HorizontalLine,
    Indent,
    IndentBlock,
    Italic,
    Link,
    List,
    Paragraph,
    PasteFromOffice,
    RemoveFormat,
    SelectAll,
    Strikethrough,
    Table,
    TableToolbar,
    Underline,
} from 'ckeditor5';
import esTranslations from 'ckeditor5/translations/es.js';
import 'ckeditor5/ckeditor5.css';

const props = defineProps({
    modelValue: {
        type: String,
        default: '',
    },
    placeholder: {
        type: String,
        default: 'Redacta el contenido aquí...',
    },
    compact: {
        type: Boolean,
        default: false,
    },
    hasError: {
        type: Boolean,
        default: false,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['update:modelValue']);

const editor = ClassicEditor;
const editorFailed = ref(false);

const editorData = computed({
    get: () => props.modelValue || '',
    set: (value) => emit('update:modelValue', value),
});

const fullToolbar = [
    'undo',
    'redo',
    '|',
    'heading',
    '|',
    'bold',
    'italic',
    'underline',
    'strikethrough',
    '|',
    'fontSize',
    'fontColor',
    'fontBackgroundColor',
    '|',
    'alignment',
    '|',
    'bulletedList',
    'numberedList',
    'outdent',
    'indent',
    '|',
    'link',
    'blockQuote',
    'insertTable',
    'horizontalLine',
    '|',
    'removeFormat',
];

const compactToolbar = [
    'undo',
    'redo',
    '|',
    'bold',
    'italic',
    'underline',
    '|',
    'bulletedList',
    'numberedList',
    '|',
    'link',
    'blockQuote',
    '|',
    'removeFormat',
];

const editorConfig = computed(() => ({
    licenseKey: 'GPL',
    language: 'es',
    translations: [esTranslations],
    placeholder: props.placeholder,
    plugins: [
        Essentials,
        Paragraph,
        Heading,
        Bold,
        Italic,
        Underline,
        Strikethrough,
        FontSize,
        FontColor,
        FontBackgroundColor,
        Alignment,
        List,
        Link,
        BlockQuote,
        Table,
        TableToolbar,
        HorizontalLine,
        Indent,
        IndentBlock,
        RemoveFormat,
        PasteFromOffice,
        Autoformat,
        SelectAll,
    ],
    toolbar: {
        items: props.compact ? compactToolbar : fullToolbar,
        shouldNotGroupWhenFull: false,
    },
    heading: {
        options: [
            { model: 'paragraph', title: 'Párrafo normal', class: 'ck-heading_paragraph' },
            { model: 'heading2', view: 'h2', title: 'Título de sección (H2)', class: 'ck-heading_heading2' },
            { model: 'heading3', view: 'h3', title: 'Subtítulo (H3)', class: 'ck-heading_heading3' },
            { model: 'heading4', view: 'h4', title: 'Encabezado menor (H4)', class: 'ck-heading_heading4' },
        ],
    },
    fontSize: {
        options: [12, 14, 'default', 18, 20, 24],
    },
    link: {
        defaultProtocol: 'https://',
        addTargetToExternalLinks: true,
    },
    table: {
        contentToolbar: ['tableColumn', 'tableRow', 'mergeTableCells'],
    },
}));

function onEditorError() {
    editorFailed.value = true;
}
</script>

<template>
    <div
        class="ck-editor-wrapper"
        :class="{
            'ck-editor-wrapper--compact': compact,
            'has-error': hasError,
        }"
    >
        <Ckeditor
            v-if="!editorFailed"
            v-model="editorData"
            :editor="editor"
            :config="editorConfig"
            :disabled="disabled"
            @error="onEditorError"
        />

        <!-- Graceful fallback if editor fails to initialize -->
        <textarea
            v-else
            v-model="editorData"
            :rows="compact ? 3 : 6"
            :placeholder="placeholder"
            :disabled="disabled"
            class="w-full text-sm px-4 py-3 border rounded-xl focus:ring-2 focus:ring-purple-500/20 focus:border-purple-500 transition-all font-sans"
            :class="hasError ? 'border-rose-400 bg-rose-50/20' : 'border-gray-300'"
        ></textarea>
    </div>
</template>
