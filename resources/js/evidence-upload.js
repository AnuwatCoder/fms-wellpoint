import Cropper from 'cropperjs';
import { readSteps } from './local-ocr';

const canvasToBlob = (canvas) => new Promise((resolve, reject) => {
    canvas.toBlob((blob) => blob ? resolve(blob) : reject(new Error('สร้างรูปภาพไม่สำเร็จ')), 'image/jpeg', 0.9);
});

document.addEventListener('alpine:init', () => {
    window.Alpine.data('evidenceCapture', (wire) => ({
        cropper: null,
        selectedFile: null,
        previewUrl: null,
        cropFile: null,
        cropUrl: null,
        consent: false,
        reading: null,
        aiBusy: false,
        aiMessage: '',
        applied: false,
        local: null,
        busy: false,
        ready: false,
        prepared: null,
        localOnly: false,
        saving: false,
        saved: '',
        uploadProgress: 0,
        ocrProgress: 0,
        status: 'เลือกรูปภาพจากอุปกรณ์เพื่อเริ่มต้น',
        error: null,

        init() {
            this.handleSubmit = event => {
                if (event.target.id !== 'evidence-confirmation' || (navigator.onLine && !this.localOnly)) return;
                event.preventDefault();
                event.stopImmediatePropagation();
                this.queueEvidence();
            };
            document.addEventListener('submit', this.handleSubmit, true);
            this.$watch('busy', () => this.$dispatch('capture-busy', this.busy || this.aiBusy));
            this.$watch('aiBusy', () => this.$dispatch('capture-busy', this.busy || this.aiBusy));
        },

        async queueEvidence() {
            if (this.saving || this.busy || this.aiBusy) return;
            if (!this.ready || !this.prepared) {
                this.error = 'กรุณาเลือกและยืนยันภาพก่อนบันทึก';
                return;
            }
            this.saving = true;
            try {
                const store = window.WellPointOffline;
                const profile = await store?.current();
                const owner = document.querySelector('meta[name="wellpoint-owner"]')?.content;
                if (!profile || profile.locked || profile.owner !== owner || !profile.snapshot.providers) {
                    this.error = 'ยังไม่ได้เปิดโหมดออฟไลน์สำหรับบัญชีนี้ กรุณาเชื่อมต่ออินเทอร์เน็ตก่อนส่ง';
                    return;
                }
                await store.enqueue(profile, this.prepared, {
                    provider: wire.get('provider'), evidenceDate: wire.get('evidenceDate'),
                    confirmedSteps: wire.get('confirmedSteps'), ocrSteps: this.local?.steps,
                    ocrDate: this.local?.date, ocrConfidence: this.local?.confidence,
                });
                this.clearFields();
                this.resetCapture();
                this.$refs.file.value = '';
                this.saved = 'เก็บหลักฐานในเครื่องแล้ว ตรวจสถานะได้ที่เมนูโหมดออฟไลน์';
                store.sync().catch(() => {});
            } catch {
                this.error = 'บันทึกหลักฐานในเครื่องไม่สำเร็จ กรุณาตรวจสอบพื้นที่ว่างแล้วลองอีกครั้ง';
            } finally {
                this.saving = false;
            }
        },

        clearFields() {
            for (const key of ['photo', 'confirmedSteps', 'ocrSteps', 'ocrDate', 'ocrConfidence']) {
                wire.set(key, null, false);
            }
            wire.set('evidenceDate', this.$root.dataset.today, false);
        },

        async select(event) {
            if (this.busy || this.aiBusy) return;
            const [file] = event.target.files;
            this.saved = '';
            this.resetCapture();
            this.clearFields();
            if (!file) return;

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
            if (!this.cropper || this.busy || this.aiBusy) return;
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
                if (Math.min(canvas.width, canvas.height) < 320) {
                    throw new Error('กรอบภาพแคบเกินไป กรุณาขยายด้านสั้นแล้วลองใหม่');
                }
                const blob = await canvasToBlob(canvas);
                const file = new File([blob], `wellpoint-evidence-${Date.now()}.jpg`, { type: 'image/jpeg' });
                await this.process(file, true);
            } catch (error) {
                this.error = error?.message || 'เตรียมรูปภาพไม่สำเร็จ';
                this.busy = false;
            }
        },

        async useOriginal() {
            if (!this.selectedFile || this.busy || this.aiBusy) return;
            this.busy = true;
            this.error = null;

            try {
                await this.process(this.selectedFile);
            } catch (error) {
                this.error = error?.message || 'อ่านรูปภาพไม่สำเร็จ';
                this.busy = false;
            }
        },

        async process(file, cropped = false) {
            this.clearReading();
            this.clearFields();
            this.ready = false;
            this.uploadProgress = this.ocrProgress = 0;
            this.localOnly = !navigator.onLine;
            this.status = this.localOnly ? 'กำลังเตรียมภาพในเครื่อง' : 'กำลังอัปโหลดไฟล์แบบส่วนตัว';
            const upload = this.localOnly ? Promise.resolve() : new Promise((resolve, reject) => {
                wire.upload('photo', file, resolve, reject, (event) => {
                    this.uploadProgress = event.detail.progress;
                });
            });

            const ocr = this.runOcr(file);
            const [uploadResult, ocrResult] = await Promise.allSettled([upload, ocr]);

            if (uploadResult.status === 'rejected') {
                if (navigator.onLine) throw uploadResult.reason;
                this.localOnly = true;
            }
            this.prepared = file;

            if (cropped) {
                this.cropFile = file;
                this.cropUrl = URL.createObjectURL(file);
            }
            if (ocrResult.status === 'fulfilled') {
                this.local = ocrResult.value;
                wire.set('ocrSteps', this.local.steps, false);
                wire.set('ocrDate', this.local.date, false);
                wire.set('confirmedSteps', this.local.steps, false);
                if (this.local.date) wire.set('evidenceDate', this.local.date, false);
                await wire.set('ocrConfidence', this.local.confidence, !this.localOnly && navigator.onLine);
            }
            this.ready = true;
            this.busy = false;
            this.status = ocrResult.status === 'fulfilled'
                ? 'พร้อมตรวจสอบและยืนยันข้อมูล'
                : 'เตรียมภาพแล้ว กรุณากรอกจำนวนก้าวด้วยตนเอง';

            if (ocrResult.status === 'rejected') {
                this.error = 'OCR อ่านภาพนี้ไม่สำเร็จ แต่คุณยังกรอกข้อมูลและส่งหลักฐานได้';
            }
        },

        async runOcr(file) {
            this.status = 'กำลังอ่านข้อความบนอุปกรณ์ของคุณ';
            return readSteps(file, progress => { this.ocrProgress = progress; }, !navigator.onLine);
        },

        async smartOcr() {
            if (!this.consent || !this.cropFile || !this.ready || this.busy || this.aiBusy) return;
            const file = this.cropFile;
            this.aiBusy = true;
            this.aiMessage = '';
            this.consent = false;
            try {
                const data = new FormData();
                data.append('crop', file, 'crop.jpg');
                data.append('consent', '1');
                const response = await fetch(this.$root.dataset.ocrUrl, {
                    method: 'POST',
                    redirect: 'error',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: data,
                });
                if (file !== this.cropFile) return;
                if (response.status === 429) {
                    this.aiMessage = 'ขออ่านภาพหลายครั้งเกินไป กรุณารอสักครู่ หรือกรอกข้อมูลเองได้เลย';
                    return;
                }
                if (!response.ok) throw new Error();
                const { reading } = await response.json();
                if (file !== this.cropFile) return;
                if (!reading) throw new Error();
                if (reading.steps === null && reading.date === null) {
                    this.aiMessage = 'AI อ่านยอดก้าวและวันที่ไม่ชัด ลองจัดกรอบใหม่หรือกรอกข้อมูลเอง';
                    return;
                }
                this.reading = reading;
            } catch {
                this.aiMessage = 'AI อ่านภาพไม่ได้ในขณะนี้ ใช้ผล OCR ในเครื่องหรือกรอกข้อมูลเองได้';
            } finally {
                this.aiBusy = false;
            }
        },

        applyReading() {
            if (!this.reading || this.applied) return;
            // Keep the independent device OCR values for the existing reviewer checks.
            if (this.reading.steps !== null) wire.set('confirmedSteps', this.reading.steps, false);
            if (this.reading.date !== null) wire.set('evidenceDate', this.reading.date, false);
            this.applied = true;
            document.getElementById('evidence-confirmation')?.scrollIntoView({ block: 'center' });
        },

        clearReading() {
            if (this.cropUrl) URL.revokeObjectURL(this.cropUrl);
            this.cropUrl = this.cropFile = this.local = this.reading = null;
            this.consent = this.applied = false;
            this.aiMessage = '';
        },

        resetCapture() {
            this.clearReading();
            this.prepared = null;
            this.localOnly = false;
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
            document.removeEventListener('submit', this.handleSubmit, true);
            this.resetCapture();
        },
    }));
});
