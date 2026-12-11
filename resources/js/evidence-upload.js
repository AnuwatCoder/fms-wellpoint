import Cropper from 'cropperjs';
import { createWorker } from 'tesseract.js';

const parseOcr = (text) => {
    const thaiDigits = { '๐': '0', '๑': '1', '๒': '2', '๓': '3', '๔': '4', '๕': '5', '๖': '6', '๗': '7', '๘': '8', '๙': '9' };
    const normalized = text
        .replace(/[๐-๙]/g, (digit) => thaiDigits[digit])
        .replace(/[Oo]/g, '0');

    const dateMatch = normalized.match(/\b(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{2,4})\b/);
    let date = null;

    if (dateMatch) {
        let year = Number(dateMatch[3]);
        if (year < 100) year += 2000;
        if (year > 2400) year -= 543;
        const month = Number(dateMatch[2]);
        const day = Number(dateMatch[1]);

        if (year >= 2000 && month >= 1 && month <= 12 && day >= 1 && day <= 31) {
            date = `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
        }
    }

    const textWithoutDate = dateMatch ? normalized.replace(dateMatch[0], ' ') : normalized;
    const candidates = [...textWithoutDate.matchAll(/(?:^|\D)(\d{1,3}(?:[,.\s]\d{3})+|\d{4,6})(?:\D|$)/g)]
        .map((match) => Number(match[1].replace(/\D/g, '')))
        .filter((value) => value >= 100 && value <= 200000);
    const steps = candidates.length ? Math.max(...candidates) : null;

    return { steps, date };
};

const canvasToBlob = (canvas) => new Promise((resolve, reject) => {
    canvas.toBlob((blob) => blob ? resolve(blob) : reject(new Error('สร้างรูปภาพไม่สำเร็จ')), 'image/jpeg', 0.9);
});

document.addEventListener('alpine:init', () => {
    window.Alpine.data('evidenceCapture', (wire) => ({
        cropper: null,
        selectedFile: null,
        previewUrl: null,
        busy: false,
        ready: false,
        uploadProgress: 0,
        ocrProgress: 0,
        status: 'เลือกรูปภาพจากอุปกรณ์เพื่อเริ่มต้น',
        error: null,

        async select(event) {
            const [file] = event.target.files;
            this.resetCapture();

            if (!file) return;

            await Promise.all([
                wire.set('photo', null),
                wire.set('confirmedSteps', null),
                wire.set('ocrSteps', null),
                wire.set('ocrDate', null),
                wire.set('ocrConfidence', null),
                wire.set('ocrText', null),
            ]);

            if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
                this.error = 'รองรับเฉพาะไฟล์ JPG, PNG และ WebP';
                return;
            }

            if (file.size > 5 * 1024 * 1024) {
                this.error = 'ไฟล์ต้องมีขนาดไม่เกิน 5 MB';
                return;
            }

            this.selectedFile = file;
            this.previewUrl = URL.createObjectURL(file);
            this.status = 'ปรับกรอบให้เห็นจำนวนก้าวและวันที่ชัดเจน';

            await this.$nextTick();
            this.$refs.sourceImage.onload = () => {
                this.cropper?.destroy();
                this.cropper = new Cropper(this.$refs.sourceImage, {
                    container: this.$refs.cropArea,
                });
            };

            if (this.$refs.sourceImage.complete) this.$refs.sourceImage.onload();
        },

        async useCrop() {
            if (!this.cropper || this.busy) return;
            const selection = this.cropper.getCropperSelection();

            if (!selection) {
                this.error = 'กรุณาเลือกพื้นที่ของภาพก่อน';
                return;
            }

            this.busy = true;
            this.error = null;

            try {
                const canvas = selection.width >= selection.height
                    ? await selection.$toCanvas({ width: 1600 })
                    : await selection.$toCanvas({ height: 1600 });
                const blob = await canvasToBlob(canvas);
                const file = new File([blob], `wellpoint-evidence-${Date.now()}.jpg`, { type: 'image/jpeg' });
                await this.process(file);
            } catch (error) {
                this.error = error?.message || 'เตรียมรูปภาพไม่สำเร็จ';
                this.busy = false;
            }
        },

        async useOriginal() {
            if (!this.selectedFile || this.busy) return;
            this.busy = true;
            this.error = null;

            try {
                await this.process(this.selectedFile);
            } catch (error) {
                this.error = error?.message || 'อ่านรูปภาพไม่สำเร็จ';
                this.busy = false;
            }
        },

        async process(file) {
            this.status = 'กำลังอัปโหลดไฟล์แบบส่วนตัว';
            const upload = new Promise((resolve, reject) => {
                wire.upload('photo', file, resolve, reject, (event) => {
                    this.uploadProgress = event.detail.progress;
                });
            });

            const ocr = this.runOcr(file);
            const [uploadResult, ocrResult] = await Promise.allSettled([upload, ocr]);

            if (uploadResult.status === 'rejected') throw uploadResult.reason;

            this.ready = true;
            this.busy = false;
            this.status = ocrResult.status === 'fulfilled'
                ? 'พร้อมตรวจสอบและยืนยันข้อมูล'
                : 'อัปโหลดแล้ว กรุณากรอกจำนวนก้าวด้วยตนเอง';

            if (ocrResult.status === 'rejected') {
                this.error = 'OCR อ่านภาพนี้ไม่สำเร็จ แต่คุณยังกรอกข้อมูลและส่งหลักฐานได้';
            }
        },

        async runOcr(file) {
            this.status = 'กำลังอ่านข้อความบนอุปกรณ์ของคุณ';
            const worker = await createWorker(['eng', 'tha'], 1, {
                workerPath: '/vendor/tesseract/worker.min.js',
                corePath: '/vendor/tesseract/core',
                langPath: '/vendor/tesseract/lang',
                logger: (message) => {
                    if (typeof message.progress === 'number') {
                        this.ocrProgress = Math.round(message.progress * 100);
                    }
                },
            });

            try {
                const result = await worker.recognize(file);
                const parsed = parseOcr(result.data.text || '');
                await Promise.all([
                    wire.set('ocrSteps', parsed.steps),
                    wire.set('ocrDate', parsed.date),
                    wire.set('ocrConfidence', Math.max(0, Math.min(1, (result.data.confidence || 0) / 100))),
                    wire.set('ocrText', result.data.text || ''),
                ]);

                if (parsed.steps !== null) await wire.set('confirmedSteps', parsed.steps);
                if (parsed.date !== null) await wire.set('evidenceDate', parsed.date);
            } finally {
                await worker.terminate();
            }
        },

        resetCapture() {
            this.cropper?.destroy();
            this.cropper = null;
            if (this.previewUrl) URL.revokeObjectURL(this.previewUrl);
            this.previewUrl = null;
            this.selectedFile = null;
            this.busy = false;
            this.ready = false;
            this.uploadProgress = 0;
            this.ocrProgress = 0;
            this.error = null;
        },

        destroy() {
            this.resetCapture();
        },
    }));
});
