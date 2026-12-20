import { createWorker } from 'tesseract.js';
import { parseOcr } from './step-ocr';

export async function readSteps(file, onProgress, offline = false) {
    // A slow or failed language download must not block manual entry or the AI option.
    let timer;
    let finished = false;
    const timeout = new Promise((_, reject) => {
        timer = setTimeout(() => reject(new Error('OCR timeout')), 30000);
    });
    const loading = createWorker(['eng', 'tha'], 1, {
        workerPath: '/vendor/tesseract/worker.min.js',
        workerBlobURL: false,
        corePath: offline ? '/vendor/tesseract/core/tesseract-core-lstm.wasm.js' : '/vendor/tesseract/core',
        langPath: '/vendor/tesseract/lang',
        logger: (message) => {
            if (!finished && typeof message.progress === 'number') {
                onProgress(Math.round(message.progress * 100));
            }
        },
    });

    try {
        const worker = await Promise.race([loading, timeout]);
        const result = await Promise.race([worker.recognize(file), timeout]);
        return {
            ...parseOcr(result.data.text || ''),
            confidence: Math.max(0, Math.min(1, (result.data.confidence || 0) / 100)),
        };
    } finally {
        finished = true;
        clearTimeout(timer);
        loading.then(worker => worker.terminate()).catch(() => {});
    }
}
