document.addEventListener('change', async (event) => {
    const input = event.target;
    if (!input.matches('[data-scan]') || !input.files[0]) return;

    const group = input.closest('[data-code-input]');
    const code = group.querySelector('[name=code]');
    const status = group.querySelector('[role=status]');
    code.value = '';
    status.textContent = 'กำลังอ่าน QR…';
    input.disabled = true;
    let bitmap;
    try {
        const { default: jsQR } = await import('jsqr');
        bitmap = await createImageBitmap(input.files[0]);
        const ratio = Math.min(1, 1600 / Math.max(bitmap.width, bitmap.height));
        const canvas = document.createElement('canvas');
        canvas.width = bitmap.width * ratio;
        canvas.height = bitmap.height * ratio;
        const context = canvas.getContext('2d');
        context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        const { data, width, height } = context.getImageData(0, 0, canvas.width, canvas.height);
        const result = jsQR(data, width, height);
        if (!result || !/^[A-F0-9]{32}$/.test(result.data)) throw new Error();
        code.value = result.data;
        status.textContent = 'อ่าน QR แล้ว กรุณาตรวจสอบก่อนยืนยัน';
    } catch {
        status.textContent = 'อ่าน QR ไม่ได้ กรุณาถ่ายใหม่หรือกรอกรหัสเอง';
    } finally {
        bitmap?.close();
        input.disabled = false;
        input.value = '';
    }
});

document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-enable], [data-disable]');
    const panel = button?.closest('[data-push-settings]');
    if (!panel) return;
    const status = panel.querySelector('[role=status]');
    if (!window.isSecureContext || !('PushManager' in window) || !('Notification' in window) || !navigator.serviceWorker) {
        status.textContent = 'อุปกรณ์นี้ยังไม่รองรับ Web Push กรุณาเปิดผ่าน HTTPS หรือเปิดแอปจากหน้าจอโฮม';
        return;
    }

    const enable = button.hasAttribute('data-enable');
    button.disabled = true;
    try {
        if (enable && await Notification.requestPermission() !== 'granted') {
            status.textContent = 'ยังไม่ได้รับสิทธิ์แจ้งเตือน ตรวจสอบการตั้งค่าเบราว์เซอร์';
            return;
        }
        const registration = await navigator.serviceWorker.getRegistration();
        if (!registration?.active) throw new Error();
        let subscription = await registration.pushManager.getSubscription();
        if (!subscription && enable) {
            const base64 = panel.dataset.key.replace(/-/g, '+').replace(/_/g, '/');
            subscription = await registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: Uint8Array.from(atob(base64), c => c.charCodeAt(0)),
            });
        }
        if (!subscription) {
            status.textContent = 'เครื่องนี้ยังไม่ได้ลงทะเบียน';
            return;
        }
        const response = await fetch(panel.dataset.url, {
            method: enable ? 'POST' : 'DELETE',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify(enable ? subscription : { endpoint: subscription.endpoint }),
        });
        if (response.status !== 204) throw new Error();
        if (!enable) await subscription.unsubscribe();
        window.location.reload();
    } catch {
        status.textContent = 'ลงทะเบียนไม่สำเร็จ กรุณาตรวจสอบการเชื่อมต่อหรือยกเลิกการลงทะเบียนเดิมก่อน';
    } finally {
        button.disabled = false;
    }
});
