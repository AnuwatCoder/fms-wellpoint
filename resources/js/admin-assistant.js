document.addEventListener('alpine:init', () => {
    window.Alpine.data('adminAssistant', () => ({
        busy: false,
        draft: null,
        message: '',
        snapshot: '',
        applied: false,

        context() {
            const scope = this.$root.closest('[data-assistant-form]');
            const select = name => scope.querySelector('select[name="' + name + '"]').value;
            switch (this.$root.dataset.kind) {
                case 'activities':
                    return {
                        theme: this.$refs.theme.value,
                        evidence_type: select('evidence_type'),
                        frequency: select('frequency'),
                    };
                case 'challenges':
                    return { scope_type: select('scope_type'), metric: select('metric') };
                default:
                    return {};
            }
        },

        async ask(useAi) {
            if (this.busy) return;
            this.busy = true;
            this.message = '';
            this.draft = null;
            this.applied = false;
            try {
                const context = this.context();
                this.snapshot = JSON.stringify(context);
                const response = await fetch(this.$root.dataset.url, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({ ...context, use_ai: useAi }),
                });
                if (!response.ok) {
                    this.message = ({
                        403: 'คุณไม่มีสิทธิ์ใช้ผู้ช่วยกับรายการนี้',
                        404: 'ไม่พบรายการ กรุณาโหลดหน้าใหม่',
                        409: 'รายการนี้ตรวจแล้ว กรุณาโหลดหน้าใหม่',
                        419: 'เซสชันหมดอายุ กรุณาโหลดหน้าใหม่',
                        429: 'ขอแบบร่างหลายครั้งเกินไป กรุณารอสักครู่',
                    })[response.status] ?? 'สร้างแบบร่างไม่ได้ กรุณาตรวจการตั้งค่าแล้วลองอีกครั้ง';
                    return;
                }
                this.draft = await response.json();
                if (useAi && this.draft.source === 'local') {
                    this.message = 'ยังใช้คำตอบจาก AI ไม่ได้ จึงแสดงแบบร่างจากระบบ';
                }
            } catch {
                this.message = 'เชื่อมต่อไม่ได้ กรุณาลองอีกครั้ง หรือเขียนข้อความเองได้ตามปกติ';
            } finally {
                this.busy = false;
            }
        },

        applyDraft() {
            if (!this.draft || this.applied) return;
            if (this.snapshot !== JSON.stringify(this.context())) {
                this.message = 'ตัวเลือกเปลี่ยนไปแล้ว กรุณาสร้างแบบร่างใหม่';
                this.draft = null;
                return;
            }
            const scope = this.$root.closest('[data-assistant-form]');
            const note = scope.querySelector('[name="note"], [data-review-note] textarea');
            const fields = note
                ? [[note, this.draft.body]]
                : [[scope.querySelector('[name="name"]'), this.draft.title],
                    [scope.querySelector('[name="description"]'), this.draft.body]];
            if (fields.some(([field]) => field.value.trim()) &&
                !window.confirm('แทนที่ข้อความเดิมในแบบฟอร์มด้วยข้อความตัวอย่างนี้หรือไม่?')) return;
            for (const [field, value] of fields) {
                field.value = value;
                field.dispatchEvent(new Event('input', { bubbles: true }));
            }
            this.applied = true;
            this.message = 'ใส่ข้อความในแบบฟอร์มแล้ว กรุณาตรวจและแก้ไขก่อนยืนยัน';
            fields[0][0].focus({ preventScroll: true });
            fields[0][0].scrollIntoView({ block: 'center' });
        },
    }));
});
