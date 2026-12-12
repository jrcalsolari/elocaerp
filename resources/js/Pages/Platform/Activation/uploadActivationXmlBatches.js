import { ACTIVATION_XML_UPLOAD_BATCH_SIZE } from '@/Pages/Platform/Activation/activationConstants';
import { postJsonToUrl } from '@/utils/postFormDataToUrl';
import { presignUpload } from '@/utils/presignedUpload';

/**
 * Envia XMLs em lotes fixos, um lote após o outro (front síncrono).
 *
 * @param {object} params
 * @param {string} params.uploadUrl
 * @param {File[]} params.files
 * @param {(progress: { done: number; total: number; batchIndex: number; batchTotal: number }) => void} [params.onProgress]
 * @returns {Promise<{ total: number; batches: number }>}
 */
export async function uploadActivationXmlBatches({ uploadUrl, files, onProgress }) {
    const total = files.length;
    const batchSize = ACTIVATION_XML_UPLOAD_BATCH_SIZE;
    const batchTotal = Math.ceil(total / batchSize);

    for (let batchIndex = 1; batchIndex <= batchTotal; batchIndex++) {
        const start = (batchIndex - 1) * batchSize;
        const batch = files.slice(start, start + batchSize);
        const temporaryUploads = [];

        for (const file of batch) {
            const uploaded = await presignUpload(file);
            temporaryUploads.push({ key: uploaded.key, name: uploaded.name });
        }

        const result = await postJsonToUrl(uploadUrl, {
            temporary_uploads: temporaryUploads,
            upload_batch_index: batchIndex,
            upload_batch_total: batchTotal,
            upload_files_total: total,
        });
        const queued = Number(result.queued ?? batch.length);

        if (queued < batch.length) {
            throw new Error(
                `Só ${queued} de ${batch.length} notas desta parte foram importadas. Tente novamente ou use um arquivo .zip.`,
            );
        }

        onProgress?.({
            done: Math.min(start + queued, total),
            total,
            batchIndex,
            batchTotal,
        });
    }

    return { total, batches: batchTotal };
}