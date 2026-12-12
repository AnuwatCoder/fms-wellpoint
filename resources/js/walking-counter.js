import { WalkingStepDetector } from './walking-step-detector';

const DATABASE_NAME = 'fms-wellpoint-walking';
const DATABASE_VERSION = 1;
const SESSION_STORE = 'walking_sessions';
const STATE_STORE = 'walking_state';

const openDatabase = () => new Promise((resolve, reject) => {
    if (!('indexedDB' in window)) {
        reject(new Error('IndexedDB is not supported.'));
        return;
    }

    const request = window.indexedDB.open(DATABASE_NAME, DATABASE_VERSION);

    request.onupgradeneeded = () => {
        const database = request.result;

        if (!database.objectStoreNames.contains(SESSION_STORE)) {
            const sessions = database.createObjectStore(SESSION_STORE, { keyPath: 'client_session_id' });
            sessions.createIndex('owner_key', 'owner_key', { unique: false });
        }

        if (!database.objectStoreNames.contains(STATE_STORE)) {
            database.createObjectStore(STATE_STORE, { keyPath: 'key' });
        }
    };
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error || new Error('Unable to open IndexedDB.'));
});

const runTransaction = async (storeName, mode, operation) => {
    const database = await openDatabase();

    return new Promise((resolve, reject) => {
        const transaction = database.transaction(storeName, mode);
        const store = transaction.objectStore(storeName);
        let result;

        try {
            result = operation(store);
        } catch (error) {
            database.close();
            reject(error);
            return;
        }

        transaction.oncomplete = () => {
            database.close();
            resolve(result?.result);
        };
        transaction.onerror = () => {
            database.close();
            reject(transaction.error || new Error('IndexedDB transaction failed.'));
        };
        transaction.onabort = transaction.onerror;
    });
};

const putRecord = (storeName, record) => runTransaction(storeName, 'readwrite', (store) => store.put(record));
const deleteRecord = (storeName, key) => runTransaction(storeName, 'readwrite', (store) => store.delete(key));
const getRecord = async (storeName, key) => {
    const database = await openDatabase();

    return new Promise((resolve, reject) => {
        const transaction = database.transaction(storeName, 'readonly');
        const request = transaction.objectStore(storeName).get(key);
        request.onsuccess = () => resolve(request.result || null);
        request.onerror = () => reject(request.error || new Error('Unable to read IndexedDB.'));
        transaction.oncomplete = () => database.close();
        transaction.onerror = () => database.close();
    });
};
const getAllRecords = async (storeName) => {
    const database = await openDatabase();

    return new Promise((resolve, reject) => {
        const transaction = database.transaction(storeName, 'readonly');
        const request = transaction.objectStore(storeName).getAll();
        request.onsuccess = () => resolve(request.result || []);
        request.onerror = () => reject(request.error || new Error('Unable to read IndexedDB.'));
        transaction.oncomplete = () => database.close();
        transaction.onerror = () => database.close();
    });
};

const createUuid = () => {
    if (typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = [...bytes].map((byte) => byte.toString(16).padStart(2, '0'));

    return `${hex.slice(0, 4).join('')}-${hex.slice(4, 6).join('')}-${hex.slice(6, 8).join('')}-${hex.slice(8, 10).join('')}-${hex.slice(10).join('')}`;
};

const formatDuration = (seconds) => {
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);
    const remainingSeconds = seconds % 60;

    return [hours, minutes, remainingSeconds].map((value) => String(value).padStart(2, '0')).join(':');
};

const clearWalkingDatabase = () => {
    if ('indexedDB' in window) {
        window.indexedDB.deleteDatabase(DATABASE_NAME);
    }
};

document.addEventListener('account-deleted', clearWalkingDatabase);

document.addEventListener('submit', (event) => {
    if (event.target instanceof HTMLFormElement && event.target.action.endsWith('/logout')) {
        clearWalkingDatabase();
    }
}, true);

document.addEventListener('alpine:init', () => {
    window.Alpine.data('walkingCounter', (options, wire) => ({
        wire,
        options,
        state: 'idle',
        steps: 0,
        sampleCount: 0,
        clientSessionId: null,
        startedAt: null,
        activeStartedAt: null,
        accumulatedActiveMilliseconds: 0,
        clock: Date.now(),
        permissionState: 'unknown',
        motionSupported: false,
        indexedDbSupported: false,
        secureContext: false,
        online: navigator.onLine,
        pendingCount: 0,
        syncing: false,
        signalStrength: 0,
        statusMessage: 'พร้อมตรวจสอบเซนเซอร์บนอุปกรณ์ของคุณ',
        errorMessage: null,
        automaticallyPausedCount: 0,
        lastSensorAt: null,
        lastPersistedAt: 0,
        timer: null,
        motionAttached: false,
        detector: null,
        pendingPersistence: null,
        listeners: {},

        get activeSeconds() {
            const currentRun = this.state === 'running' && this.activeStartedAt !== null
                ? Math.max(0, this.clock - this.activeStartedAt)
                : 0;

            return Math.floor((this.accumulatedActiveMilliseconds + currentRun) / 1000);
        },

        get formattedDuration() {
            return formatDuration(this.activeSeconds);
        },

        get distanceKilometers() {
            return ((this.steps * Number(this.options.strideMeters)) / 1000).toFixed(2);
        },

        get estimatedCalories() {
            return (this.steps * Number(this.options.caloriesPerStep)).toFixed(1);
        },

        get stateLabel() {
            return {
                idle: 'พร้อมเริ่ม',
                requesting: 'กำลังขอสิทธิ์',
                running: 'กำลังเดิน',
                paused: 'พักชั่วคราว',
                saving: 'กำลังบันทึก',
                completed: 'บันทึกแล้ว',
            }[this.state] || 'พร้อมเริ่ม';
        },

        async init() {
            this.secureContext = window.isSecureContext;
            this.motionSupported = 'DeviceMotionEvent' in window;
            this.indexedDbSupported = 'indexedDB' in window;
            this.permissionState = typeof window.DeviceMotionEvent?.requestPermission === 'function'
                ? 'prompt'
                : 'not_required';
            this.detector = this.createDetector();
            this.listeners.online = () => {
                this.online = true;
                this.flushPendingSessions();
            };
            this.listeners.offline = () => {
                this.online = false;
                this.statusMessage = 'ออฟไลน์อยู่ เซสชันจะเก็บไว้ในเครื่องจนกว่าจะเชื่อมต่อได้';
            };
            this.listeners.visibility = () => {
                if (document.hidden && this.state === 'running') {
                    this.pause(true);
                }
            };
            window.addEventListener('online', this.listeners.online);
            window.addEventListener('offline', this.listeners.offline);
            document.addEventListener('visibilitychange', this.listeners.visibility);
            this.timer = window.setInterval(() => this.tick(), 1000);

            if (!this.secureContext) {
                this.statusMessage = 'ต้องเปิดผ่าน HTTPS จึงจะใช้เซนเซอร์การเคลื่อนไหวได้';
            } else if (!this.motionSupported) {
                this.statusMessage = 'เบราว์เซอร์นี้ไม่รองรับ DeviceMotion';
            }

            if (this.indexedDbSupported) {
                try {
                    await this.restoreActiveSession();
                    await this.refreshPendingCount();
                    await this.flushPendingSessions();
                } catch (error) {
                    this.indexedDbSupported = false;
                    this.errorMessage = 'ไม่สามารถเปิดพื้นที่จัดเก็บออฟไลน์ได้ เซสชันนี้ต้องออนไลน์ตอนบันทึก';
                }
            }
        },

        createDetector() {
            return new WalkingStepDetector({
                threshold: Number(this.options.detector.threshold),
                resetThreshold: Number(this.options.detector.resetThreshold),
                minimumStepIntervalMs: Number(this.options.detector.minimumStepIntervalMs),
                gravityAlpha: Number(this.options.detector.gravityAlpha),
                smoothingAlpha: Number(this.options.detector.smoothingAlpha),
            });
        },

        async requestPermission() {
            if (typeof window.DeviceMotionEvent?.requestPermission !== 'function') {
                this.permissionState = 'not_required';
                return true;
            }

            try {
                const permission = await window.DeviceMotionEvent.requestPermission();
                this.permissionState = permission;
                return permission === 'granted';
            } catch (error) {
                this.errorMessage = 'เบราว์เซอร์ไม่สามารถเปิดสิทธิ์เซนเซอร์ได้ กรุณาตรวจสอบการตั้งค่า';
                return false;
            }
        },

        async start() {
            this.errorMessage = null;

            if (!this.secureContext || !this.motionSupported) {
                this.errorMessage = 'อุปกรณ์หรือการเชื่อมต่อนี้ยังไม่พร้อมสำหรับการนับก้าวสด';
                return;
            }

            this.state = 'requesting';

            if (!await this.requestPermission()) {
                this.state = 'idle';
                this.errorMessage = 'ไม่ได้รับอนุญาตให้ใช้เซนเซอร์การเคลื่อนไหว';
                return;
            }

            this.steps = 0;
            this.sampleCount = 0;
            this.signalStrength = 0;
            this.clientSessionId = createUuid();
            this.startedAt = new Date().toISOString();
            this.accumulatedActiveMilliseconds = 0;
            this.activeStartedAt = Date.now();
            this.automaticallyPausedCount = 0;
            this.lastSensorAt = null;
            this.detector = this.createDetector();
            this.state = 'running';
            this.statusMessage = 'ถือโทรศัพท์ให้มั่นคงและเริ่มเดินได้เลย';
            this.attachMotionListener();
            await this.persistActiveSession();
        },

        attachMotionListener() {
            if (this.motionAttached) return;
            this.listeners.motion = (event) => this.handleMotion(event);
            window.addEventListener('devicemotion', this.listeners.motion, { passive: true });
            this.motionAttached = true;
        },

        detachMotionListener() {
            if (!this.motionAttached) return;
            window.removeEventListener('devicemotion', this.listeners.motion);
            this.motionAttached = false;
        },

        handleMotion(event) {
            if (this.state !== 'running' || document.hidden) return;
            const acceleration = event.accelerationIncludingGravity || event.acceleration;
            if (!acceleration) return;

            const timestamp = Number.isFinite(event.timeStamp) ? event.timeStamp : performance.now();
            const detectedStep = this.detector.process(acceleration, timestamp);
            this.sampleCount += 1;
            this.lastSensorAt = Date.now();
            this.signalStrength = this.detector.signalPercent();

            if (detectedStep) {
                this.steps += 1;
            }
        },

        async pause(automatic = false, persist = true) {
            if (this.state !== 'running') return;
            const now = Date.now();
            this.accumulatedActiveMilliseconds += Math.max(0, now - this.activeStartedAt);
            this.activeStartedAt = null;
            this.state = 'paused';
            this.detachMotionListener();

            if (automatic) {
                this.automaticallyPausedCount += 1;
                this.statusMessage = 'หยุดชั่วคราวเมื่อแอปอยู่เบื้องหลัง กด “เดินต่อ” เมื่อพร้อม';
            } else {
                this.statusMessage = 'พักการนับก้าวชั่วคราว';
            }

            if (persist) {
                await this.queueActivePersistence();
            }
        },

        resume() {
            if (this.state !== 'paused') return;

            if (document.hidden) {
                this.errorMessage = 'กรุณาเปิดหน้าจอนี้ไว้ขณะนับก้าว';
                return;
            }

            this.errorMessage = null;
            this.activeStartedAt = Date.now();
            this.state = 'running';
            this.statusMessage = 'กำลังนับก้าวต่อจากเซสชันเดิม';
            this.attachMotionListener();
        },

        async stop() {
            if (!['running', 'paused'].includes(this.state)) return;
            this.errorMessage = null;
            if (this.state === 'running') await this.pause(false, false);
            this.state = 'saving';
            if (this.pendingPersistence) await this.pendingPersistence;

            const payload = this.buildPayload();
            let queuedLocally = false;

            try {
                if (this.indexedDbSupported) {
                    await putRecord(SESSION_STORE, {
                        client_session_id: payload.client_session_id,
                        owner_key: this.options.ownerKey,
                        payload,
                    });
                    queuedLocally = true;
                    await deleteRecord(STATE_STORE, this.activeStateKey());
                    await this.refreshPendingCount();
                    await this.flushPendingSessions();
                } else {
                    await this.syncPayload(payload);
                    await this.wire?.$refresh();
                }

                this.state = 'completed';
                this.statusMessage = this.pendingCount > 0
                    ? 'บันทึกไว้ในเครื่องแล้ว และจะซิงก์เมื่อเชื่อมต่ออินเทอร์เน็ต'
                    : 'บันทึกเซสชันบนระบบเรียบร้อยแล้ว';
            } catch (error) {
                this.state = queuedLocally ? 'completed' : 'paused';
                this.errorMessage = queuedLocally
                    ? 'บันทึกไว้ในเครื่องแล้ว แต่ยังซิงก์ไม่ได้ กรุณาลองอีกครั้งเมื่อออนไลน์'
                    : 'ยังบันทึกเซสชันไม่ได้ กรุณาเชื่อมต่ออินเทอร์เน็ตแล้วกดหยุดและบันทึกอีกครั้ง';
            }
        },

        buildPayload() {
            return {
                client_session_id: this.clientSessionId,
                started_at: this.startedAt,
                ended_at: new Date().toISOString(),
                active_seconds: this.activeSeconds,
                estimated_steps: this.steps,
                sensor_summary: {
                    algorithm_version: this.options.detector.algorithmVersion,
                    sample_count: this.sampleCount,
                    detected_peaks: this.steps,
                    permission_state: this.permissionState,
                    automatically_paused_count: this.automaticallyPausedCount,
                },
            };
        },

        activeStateKey() {
            return `active:${this.options.ownerKey}`;
        },

        async persistActiveSession() {
            if (!this.indexedDbSupported || !this.clientSessionId || !['running', 'paused'].includes(this.state)) return;

            try {
                await putRecord(STATE_STORE, {
                    key: this.activeStateKey(),
                    owner_key: this.options.ownerKey,
                    session: {
                        client_session_id: this.clientSessionId,
                        started_at: this.startedAt,
                        active_seconds: this.activeSeconds,
                        estimated_steps: this.steps,
                        sample_count: this.sampleCount,
                        permission_state: this.permissionState,
                        automatically_paused_count: this.automaticallyPausedCount,
                    },
                });
                this.lastPersistedAt = Date.now();
            } catch (error) {
                this.indexedDbSupported = false;
                this.errorMessage = 'จัดเก็บสถานะออฟไลน์ไม่สำเร็จ กรุณาอย่าปิดหน้านี้ก่อนบันทึก';
            }
        },

        queueActivePersistence() {
            this.pendingPersistence = (this.pendingPersistence || Promise.resolve())
                .then(() => this.persistActiveSession());

            return this.pendingPersistence;
        },

        async restoreActiveSession() {
            const record = await getRecord(STATE_STORE, this.activeStateKey());
            if (!record?.session) return;

            this.clientSessionId = record.session.client_session_id;
            this.startedAt = record.session.started_at;
            this.accumulatedActiveMilliseconds = Number(record.session.active_seconds || 0) * 1000;
            this.steps = Number(record.session.estimated_steps || 0);
            this.sampleCount = Number(record.session.sample_count || 0);
            this.permissionState = record.session.permission_state || this.permissionState;
            this.automaticallyPausedCount = Number(record.session.automatically_paused_count || 0) + 1;
            this.state = 'paused';
            this.statusMessage = 'กู้คืนเซสชันแล้ว ระบบพักการนับไว้เพื่อป้องกันเวลาเกินจริง';
        },

        async refreshPendingCount() {
            if (!this.indexedDbSupported) return;
            const records = await getAllRecords(SESSION_STORE);
            this.pendingCount = records.filter((record) => record.owner_key === this.options.ownerKey).length;
        },

        async flushPendingSessions() {
            if (!this.indexedDbSupported || this.syncing || !navigator.onLine) return;
            this.syncing = true;
            this.errorMessage = null;
            let syncedAny = false;

            try {
                const records = await getAllRecords(SESSION_STORE);

                for (const record of records.filter((item) => item.owner_key === this.options.ownerKey)) {
                    try {
                        await this.syncPayload(record.payload);
                        await deleteRecord(SESSION_STORE, record.client_session_id);
                        syncedAny = true;
                    } catch (error) {
                        this.errorMessage = error?.status === 419
                            ? 'เซสชันเข้าสู่ระบบหมดอายุ กรุณาเข้าสู่ระบบใหม่เพื่อซิงก์ข้อมูล'
                            : 'ยังซิงก์บางรายการไม่ได้ ระบบจะลองใหม่เมื่อออนไลน์';
                        break;
                    }
                }

                await this.refreshPendingCount();
                if (syncedAny) await this.wire?.$refresh();
            } catch (error) {
                this.errorMessage = 'ไม่สามารถอ่านรายการออฟไลน์ได้ ระบบจะลองใหม่ภายหลัง';
            } finally {
                this.syncing = false;
            }
        },

        async syncPayload(payload) {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
            const response = await fetch(this.options.syncUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken || '',
                },
                body: JSON.stringify(payload),
            });

            if (!response.ok) {
                const body = await response.json().catch(() => ({}));
                const error = new Error(body.message || 'Unable to sync walking session.');
                error.status = response.status;
                throw error;
            }

            return response.json();
        },

        tick() {
            this.clock = Date.now();
            this.online = navigator.onLine;

            if (this.state === 'running') {
                if (this.sampleCount === 0 && (this.clock - Date.parse(this.startedAt)) > 4000) {
                    this.statusMessage = 'ยังไม่พบข้อมูลจากเซนเซอร์ ลองตรวจสิทธิ์หรือเปลี่ยนเบราว์เซอร์';
                }

                if ((this.clock - this.lastPersistedAt) >= 5000) {
                    this.queueActivePersistence();
                }
            }
        },

        destroy() {
            if (this.state === 'running') this.pause(true);
            this.detachMotionListener();
            window.clearInterval(this.timer);
            window.removeEventListener('online', this.listeners.online);
            window.removeEventListener('offline', this.listeners.offline);
            document.removeEventListener('visibilitychange', this.listeners.visibility);
        },
    }));
});
