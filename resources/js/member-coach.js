document.addEventListener('alpine:init', () => {
    window.Alpine.data('memberCoach', () => ({
        consent: false,
        busy: false,
        answer: null,
        error: '',

        async requestAdvice(form) {
            if (this.busy || !this.consent) return;
            this.busy = true;
            this.error = '';
            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: { Accept: 'application/json' },
                    body: new FormData(form),
                });
                if (response.status === 429) {
                    this.error = 'ขอคำแนะนำหลายครั้งเกินไป กรุณารอสักครู่แล้วลองอีกครั้ง';
                    return;
                }
                if (!response.ok) throw new Error();
                const result = await response.json();
                if (result.source === 'local') throw new Error();
                this.answer = result;
            } catch {
                this.error = 'ยังรับคำแนะนำจาก AI ไม่ได้ ใช้สรุปและคำแนะนำจากระบบด้านบนได้ตามปกติ';
            } finally {
                this.busy = false;
                this.consent = false;
            }
        },
    }));
});
