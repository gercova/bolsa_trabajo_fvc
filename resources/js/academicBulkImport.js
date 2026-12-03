import axios from 'axios';
import { ref } from 'vue';

/**
 * Shared chunked academic bulk import orchestrator.
 * Executes short (<20s) server requests using cursor pagination so reverse-proxy
 * and PHP-FPM gateways never hit 504 Gateway Timeout while preserving all saved items.
 *
 * @param {{ routeUrl: string, onBatchSaved?: () => void }} options
 */
export function useAcademicBulkImport({ routeUrl, onBatchSaved } = {}) {
    const isImporting = ref(false);
    const stopRequested = ref(false);
    const result = ref(null);
    const progress = ref({
        batches: 0,
        elapsedSeconds: 0,
        saved: 0,
        updated: 0,
        skipped: 0,
        total: 0,
        currentLabel: '',
    });

    const reset = () => {
        isImporting.value = false;
        stopRequested.value = false;
        result.value = null;
        progress.value = {
            batches: 0,
            elapsedSeconds: 0,
            saved: 0,
            updated: 0,
            skipped: 0,
            total: 0,
            currentLabel: '',
        };
    };

    const requestStop = () => {
        stopRequested.value = true;
    };

    /**
     * Normalize requested sources: empty or containing 'all' maps to null
     * so the backend activates all supported engines.
     *
     * @param {string[]|string|null|undefined} sources
     * @returns {string[]|null}
     */
    const normalizeSources = (sources) => {
        if (!sources) {
            return null;
        }
        const list = Array.isArray(sources) ? sources : [sources];
        const cleaned = list
            .map((s) => String(s || '').trim())
            .filter((s) => s !== '' && s !== 'all');

        return cleaned.length > 0 ? cleaned : null;
    };

    /**
     * Run chunked bulk import until desired limit is reached, sources exhaust, or budget expires.
     *
     * @param {Record<string, any>} payload
     */
    const runImport = async (payload) => {
        isImporting.value = true;
        stopRequested.value = false;
        result.value = null;

        const startedAt = Date.now();
        const maxWallClockMs = 180000;
        const maxBatches = 18;
        const requestedLimit = Math.max(1, Math.min(Number(payload.limit || 10), 100));

        progress.value = {
            batches: 0,
            elapsedSeconds: 0,
            saved: 0,
            updated: 0,
            skipped: 0,
            total: 0,
            currentLabel: 'Conectando con repositorios académicos...',
        };

        const timer = setInterval(() => {
            progress.value.elapsedSeconds = Math.floor((Date.now() - startedAt) / 1000);
        }, 1000);

        let saved = 0;
        let updated = 0;
        let skipped = 0;
        let total = 0;
        const itemsMap = new Map();
        const errorsSet = new Set();
        const excludeUrls = new Set();
        let cursor = null;
        let batches = 0;
        let emptyBatches = 0;
        let retriesForCursor = 0;
        let lastBackendMessage = '';

        const normalizedSources = normalizeSources(payload.sources);

        try {
            while (
                !stopRequested.value
                && batches < maxBatches
                && (saved + updated) < requestedLimit
                && (Date.now() - startedAt) < maxWallClockMs
            ) {
                const remainingMs = maxWallClockMs - (Date.now() - startedAt);
                if (remainingMs < 5000) {
                    break;
                }

                const remainingNeeded = Math.max(1, requestedLimit - (saved + updated));
                const chunkBudget = Math.min(
                    retriesForCursor > 0 ? 10 : 18,
                    Math.max(8, Math.floor(remainingMs / 1000) - 2),
                );
                const chunkLimit = retriesForCursor > 0
                    ? Math.max(3, Math.min(remainingNeeded, 5))
                    : Math.min(remainingNeeded, 25);

                const requestBody = {
                    ...payload,
                    sources: normalizedSources,
                    limit: chunkLimit,
                    chunked: true,
                    cursor,
                    exclude_urls: Array.from(excludeUrls).slice(-400),
                    max_execution_time: chunkBudget,
                };

                try {
                    const response = await axios.post(routeUrl, requestBody, {
                        headers: { Accept: 'application/json' },
                        timeout: 45000,
                    });

                    const data = response.data || {};
                    retriesForCursor = 0;
                    batches += 1;

                    const batchSaved = Number(data.saved || 0);
                    const batchUpdated = Number(data.updated || 0);
                    const batchSkipped = Number(data.skipped || 0);
                    const batchTotal = Number(data.total || (batchSaved + batchUpdated));

                    saved += batchSaved;
                    updated += batchUpdated;
                    skipped += batchSkipped;
                    total += batchTotal;

                    if (batchTotal === 0) {
                        emptyBatches += 1;
                    } else {
                        emptyBatches = 0;
                    }

                    if (Array.isArray(data.checked_urls)) {
                        for (const u of data.checked_urls) {
                            if (u) {
                                excludeUrls.add(String(u));
                            }
                        }
                    }

                    if (Array.isArray(data.items)) {
                        for (const item of data.items) {
                            const key = item.id || item.external_url || item.title;
                            if (key && !itemsMap.has(key) && itemsMap.size < 40) {
                                itemsMap.set(key, item);
                            }
                            if (item.external_url) {
                                excludeUrls.add(String(item.external_url));
                            }
                        }
                    }

                    if (Array.isArray(data.errors)) {
                        for (const err of data.errors) {
                            if (err && errorsSet.size < 25) {
                                errorsSet.add(String(err));
                            }
                        }
                    }

                    if (data.message) {
                        lastBackendMessage = data.message;
                    }

                    progress.value.batches = batches;
                    progress.value.saved = saved;
                    progress.value.updated = updated;
                    progress.value.skipped = skipped;
                    progress.value.total = total;
                    progress.value.elapsedSeconds = Math.floor((Date.now() - startedAt) / 1000);
                    progress.value.currentLabel = data.has_more
                        ? `Lote ${batches} procesado · ${saved} guardados, continuando búsqueda...`
                        : `Lote ${batches} procesado · ${saved} guardados.`;

                    if ((batchSaved > 0 || batchUpdated > 0) && typeof onBatchSaved === 'function') {
                        onBatchSaved();
                    }

                    if (data.success === false) {
                        if (data.message) {
                            errorsSet.add(data.message);
                        }
                        break;
                    }

                    if (!data.has_more || !data.next_cursor || emptyBatches >= 6) {
                        break;
                    }

                    cursor = data.next_cursor;
                } catch (err) {
                    const status = err?.response?.status;
                    const isGatewayOrTimeout = [502, 503, 504].includes(status)
                        || err?.code === 'ECONNABORTED'
                        || String(err?.message || '').toLowerCase().includes('timeout');

                    if (isGatewayOrTimeout && retriesForCursor === 0 && !stopRequested.value) {
                        retriesForCursor += 1;
                        progress.value.currentLabel = 'Reintentando con lote reducido para evitar congestión del servidor...';
                        continue;
                    }

                    const errMsg = err?.response?.data?.message || err?.message || 'Error de conexión con el servidor';
                    errorsSet.add(isGatewayOrTimeout
                        ? `El lote ${batches + 1} excedió la espera del servidor (${status || 'timeout'}). Los ${saved + updated} documentos previos fueron conservados.`
                        : errMsg);
                    break;
                }
            }

            const finalErrors = Array.from(errorsSet);
            const totalSavedOrUpdated = saved + updated;
            let finalMessage = '';

            if (stopRequested.value) {
                finalMessage = `Búsqueda detenida por el usuario: ${saved} nuevos documentos guardados y ${updated} actualizados (${skipped} omitidos).`;
            } else if (totalSavedOrUpdated > 0) {
                finalMessage = `Búsqueda académica completada: ${saved} nuevos documentos indexados y ${updated} actualizados (${skipped} omitidos).`;
            } else if (finalErrors.length > 0) {
                finalMessage = finalErrors[0];
            } else if (skipped > 0) {
                finalMessage = `Búsqueda finalizada tras revisar ${batches} ${batches === 1 ? 'lote' : 'lotes'}: los ${skipped} enlaces encontrados ya estaban registrados o no ofrecían acceso PDF válido.`;
            } else {
                finalMessage = (lastBackendMessage && !lastBackendMessage.includes('continuando'))
                    ? lastBackendMessage
                    : 'Búsqueda completada. No se encontraron nuevos documentos bajo los criterios seleccionados.';
            }

            const finalResult = {
                success: totalSavedOrUpdated > 0,
                saved,
                updated,
                skipped,
                total: totalSavedOrUpdated,
                items: Array.from(itemsMap.values()),
                errors: finalErrors,
                message: finalMessage,
                batches,
            };

            result.value = finalResult;

            return finalResult;
        } finally {
            clearInterval(timer);
            isImporting.value = false;
        }
    };

    return {
        isImporting,
        stopRequested,
        result,
        progress,
        reset,
        requestStop,
        runImport,
    };
}
