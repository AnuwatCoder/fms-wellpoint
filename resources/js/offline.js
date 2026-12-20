import { readSteps } from './local-ocr';

const store = window.WellPointOffline;
const get = id => document.getElementById(id);
const form = get('evidence');
const fields = form.elements;
const number = value => Number(value).toLocaleString('th-TH');
const status = text => { get('state').textContent = text; };
const message = text => { get('message').textContent = text; };
const today = zone => new Intl.DateTimeFormat('sv-SE', { timeZone: zone }).format(new Date());
let profile;
let photo;
let reading;
let syncing = false;
let queuePage = 0;

function element(tag, text, className) {
    const node = document.createElement(tag);
    if (text != null) node.textContent = text;
    if (className) node.className = className;
    return node;
}

function entries(id, rows, format) {
    const target = get(id);
    target.replaceChildren();
    if (!rows.length) target.append(element('p', 'ยังไม่มีรายการ', 'entry'));
    for (const row of rows) {
        const [title, body] = format(row);
        const item = element('div', null, 'entry');
        item.append(element('strong', title), element('p', body));
        target.append(item);
    }
}

function showSnapshot(data) {
    const { labels, values } = data.steps;
    get('updated').textContent = 'ข้อมูลล่าสุด ' + new Date(data.asOf).toLocaleString('th-TH', { timeZone: data.zone });
    get('metrics').replaceChildren();
    for (const [label, value] of [['ก้าววันล่าสุด', values.at(-1) ?? '–'], ['เป้าหมาย', data.goal], ['คะแนนคงเหลือ', data.balance], ['รอตรวจ', data.pending]]) {
        if (value == null) continue;
        const card = element('div', null, 'metric');
        card.append(element('small', label), element('strong', value === '–' ? value : number(value)));
        get('metrics').append(card);
    }
    get('first').textContent = labels[0];
    get('last').textContent = labels.at(-1);
    const peak = Math.max(data.goal, 1, ...values);
    get('chart').replaceChildren(...values.map((value, index) => {
        const bar = element('span', null, value == null ? 'empty' : '');
        bar.style.height = Math.max(2, value * 100 / peak) + '%';
        bar.title = labels[index] + ' · ' + (value == null ? 'ไม่มีข้อมูล' : number(value) + ' ก้าว');
        bar.setAttribute('role', 'img');
        bar.setAttribute('aria-label', bar.title);
        return bar;
    }));
    const sum = days => values.slice(-days).reduce((total, n) => total + (n ?? 0), 0);
    get('trend').textContent = '7 วันรวม ' + number(sum(7)) + ' ก้าว · 30 วันรวม ' + number(sum(30)) + ' ก้าว';
    get('pointsPanel').hidden = data.balance == null;
    const types = { earn: 'รับคะแนน', bonus: 'โบนัส', adjustment: 'ปรับคะแนน', redeem: 'แลกรางวัล', expired: 'หมดอายุ', reversal: 'คืนรายการ' };
    entries('points', data.points, row => [
        (types[row.type] || 'คะแนน') + ' ' + (row.amount > 0 ? '+' : '') + number(row.amount),
        row.date + ' · คงเหลือ ' + number(row.balance),
    ]);
    entries('challenges', data.challenges, row => [row.name, row.completed ? 'สำเร็จแล้ว' : number(row.current) + ' / ' + number(row.target)]);
    entries('badges', data.badges, row => [row.name, 'ได้รับเมื่อ ' + row.date]);
    entries('news', data.news.filter(row => !row.expires || Date.parse(row.expires) > Date.now()), row => [row.title, row.date + '\n' + row.body]);
    get('capture').hidden = !data.providers;
    if (data.providers) {
        const provider = fields.provider.value;
        fields.provider.replaceChildren(...Object.entries(data.providers).map(([key, label]) => new Option(label, key)));
        if (Object.hasOwn(data.providers, provider)) fields.provider.value = provider;
        fields.confirmedSteps.max = data.maxSteps;
        fields.evidenceDate.max = today(data.zone);
        if (!fields.evidenceDate.value) fields.evidenceDate.value = fields.evidenceDate.max;
    }
}

async function render() {
    const active = await store.current();
    if (profile && profile.activation !== active?.activation) {
        location.reload();
        return;
    }
    profile = active;
    const enabled = Boolean(profile && !profile.locked);
    get('content').hidden = !enabled;
    get('setup').hidden = enabled;
    get('disable').hidden = !profile;
    get('login').hidden = !profile?.locked;
    if (!enabled) {
        status(profile?.locked ? 'ต้องเข้าสู่ระบบ' : navigator.onLine ? 'ยังไม่ได้เปิดใช้งาน' : 'ออฟไลน์');
        if (!navigator.onLine) message('ต้องเปิดโหมดออฟไลน์ก่อนในขณะที่เชื่อมต่ออินเทอร์เน็ต');
        if (profile?.locked) message('เข้าสู่ระบบด้วยบัญชีเดิมเพื่อส่งหลักฐานที่ค้างไว้');
        return;
    }
    const queue = await store.list(profile);
    showSnapshot(profile.snapshot);
    get('queueTitle').textContent = 'หลักฐานรอส่ง ' + queue.length + ' รายการ';
    get('queue').replaceChildren();
    const pages = Math.ceil(queue.length / 15);
    queuePage = Math.max(0, Math.min(queuePage, pages - 1));
    const page = queue.sort((a, b) => b.created - a.created).slice(queuePage * 15, (queuePage + 1) * 15);
    for (const item of page) {
        const line = element('div', null, 'entry');
        const remove = element('button', 'ลบจากคิว', 'warn');
        remove.disabled = syncing;
        remove.onclick = async () => {
            if (confirm('ลบรูปนี้ออกจากคิวส่งในเครื่องหรือไม่')) await store.remove(profile, item.id);
        };
        const error = item.error || (!profile.snapshot.providers && 'บัญชีนี้ไม่มีสิทธิ์ส่งหลักฐาน');
        line.append(element('strong', item.fields.evidenceDate + ' · ' + number(item.fields.confirmedSteps) + ' ก้าว'),
            element('p', error || 'รอส่งเมื่อออนไลน์', error ? 'warn' : ''), remove);
        get('queue').append(line);
    }
    if (pages > 1) {
        const navigation = element('div', null, 'row');
        const previous = element('button', 'ก่อนหน้า');
        const next = element('button', 'ถัดไป');
        previous.disabled = queuePage === 0;
        next.disabled = queuePage === pages - 1;
        previous.onclick = () => { queuePage--; render(); };
        next.onclick = () => { queuePage++; render(); };
        navigation.append(previous, element('small', (queuePage + 1) + ' / ' + pages), next);
        get('queue').append(navigation);
    }
    get('refresh').disabled = syncing || !navigator.onLine;
    if (!syncing) status(queue.some(row => row.error) ? 'มีรายการส่งไม่สำเร็จ' :
        !navigator.onLine ? 'ออฟไลน์' : queue.length ? 'รอส่ง' : 'ซิงก์แล้ว');
}

async function refresh(force = false, retry = false) {
    if (syncing) return;
    syncing = true;
    get('refresh').disabled = true;
    status('กำลังซิงก์');
    let failed = false;
    try {
        if (force) message('');
        await store.sync({ force, retry });
    } catch {
        failed = true;
        message('ยังติดต่อระบบไม่ได้ ข้อมูลที่บันทึกในเครื่องจะคงอยู่จนถึงวันหมดอายุ');
    } finally {
        syncing = false;
        await render();
        if (failed) status('เชื่อมต่อไม่ได้');
    }
}

async function prepareOcr() {
    if (!navigator.serviceWorker?.controller) return;
    const channel = new MessageChannel();
    get('download').textContent = 'กำลังดาวน์โหลด OCR ภาษาไทยและอังกฤษ โปรดรอให้เสร็จก่อนออฟไลน์';
    channel.port1.onmessage = event => {
        get('download').textContent = event.data ? 'ดาวน์โหลดแล้ว พร้อมอ่านภาพออฟไลน์' : 'ดาวน์โหลด OCR ไม่สำเร็จ กรอกก้าวเองได้';
        channel.port1.close();
    };
    navigator.serviceWorker.controller.postMessage({ type: 'PREPARE_OCR' }, [channel.port2]);
}

get('trusted').onchange = () => { get('enable').disabled = !get('trusted').checked; };
get('enable').onclick = async () => {
    if (!get('trusted').checked || !navigator.onLine) return message('กรุณาเชื่อมต่ออินเทอร์เน็ตเพื่อเปิดใช้งาน');
    get('enable').disabled = true;
    message('');
    try {
        if (!navigator.serviceWorker?.controller) throw new Error('กรุณาเปิดหน้าหลักออนไลน์แล้วกลับมาที่เมนูโหมดออฟไลน์อีกครั้ง');
        await store.enable();
        await render();
        await prepareOcr();
    } catch (error) {
        get('login').hidden = false;
        message(error.message || 'เปิดโหมดออฟไลน์ไม่สำเร็จ');
    } finally {
        get('enable').disabled = false;
    }
};
get('disable').onclick = async () => {
    if (!confirm('ลบข้อมูลออฟไลน์และหลักฐานที่ยังไม่ส่งทั้งหมดจากเครื่องนี้หรือไม่')) return;
    await store.clear();
    location.reload();
};
get('refresh').onclick = async () => {
    await refresh(true, true);
    await prepareOcr();
};

function resetImage() {
    if (get('preview').src) URL.revokeObjectURL(get('preview').src);
    get('preview').removeAttribute('src');
    get('preview').hidden = true;
    reading = photo = null;
    get('formError').textContent = get('ocrStatus').textContent = '';
    fields.confirmedSteps.value = '';
}

fields.photo.onchange = async () => {
    resetImage();
    const file = fields.photo.files[0];
    if (!file) return;
    try {
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > profile.snapshot.maxBytes) {
            throw new Error('กรุณาใช้ไฟล์ JPG, PNG หรือ WebP ไม่เกิน 5 MB');
        }
        const preview = get('preview');
        preview.src = URL.createObjectURL(file);
        await preview.decode();
        if (file !== fields.photo.files[0]) return;
        if ([preview.naturalWidth, preview.naturalHeight].some(size => size < 320 || size > 5000)) {
            throw new Error('ความกว้างและความสูงต้องอยู่ระหว่าง 320 ถึง 5,000 พิกเซล');
        }
        preview.hidden = false;
        photo = file;
    } catch (error) {
        get('formError').textContent = error.name === 'EncodingError' ? 'อ่านรูปภาพไม่ได้' : error.message;
    }
};
get('ocr').onclick = async () => {
    if (!photo) return void (get('formError').textContent = 'กรุณาเลือกรูปก่อน');
    get('ocr').disabled = fields.photo.disabled = get('save').disabled = true;
    get('formError').textContent = '';
    try {
        reading = await readSteps(photo, progress => { get('ocrStatus').textContent = 'อ่านภาพ ' + progress + '%'; }, true);
        if (reading.date) fields.evidenceDate.value = reading.date;
        if (reading.steps != null) fields.confirmedSteps.value = reading.steps;
        get('ocrStatus').textContent = 'ตรวจวันที่และจำนวนก้าวก่อนยืนยัน';
    } catch {
        get('ocrStatus').textContent = 'อ่านภาพไม่ได้ กรุณากรอกข้อมูลเอง';
    } finally {
        get('ocr').disabled = fields.photo.disabled = get('save').disabled = false;
    }
};
form.onsubmit = async event => {
    event.preventDefault();
    if (!photo) return void (get('formError').textContent = 'กรุณาเลือกรูปที่ถูกต้อง');
    get('save').disabled = true;
    try {
        await store.enqueue(profile, photo, {
            provider: fields.provider.value, confirmedSteps: fields.confirmedSteps.value, evidenceDate: fields.evidenceDate.value,
            ocrSteps: reading?.steps, ocrDate: reading?.date, ocrConfidence: reading?.confidence,
        });
        queuePage = 0;
        resetImage();
        form.reset();
        message('เก็บหลักฐานในเครื่องแล้ว');
        await refresh();
    } catch (error) {
        get('formError').textContent = error.name === 'QuotaExceededError' ? 'พื้นที่ไม่พอ กรุณาเพิ่มพื้นที่ว่างแล้วลองอีกครั้ง' : 'บันทึกไม่สำเร็จ กรุณาตรวจสอบพื้นที่และบัญชี';
    } finally {
        get('save').disabled = false;
    }
};

window.addEventListener('wellpoint-offline', ({ detail }) => {
    if (detail.type === 'cleared' || detail.type === 'locked') {
        get('content').hidden = true;
        if (detail.type === 'cleared') return location.reload();
    }
    if (detail.type === 'syncing') return status('กำลังซิงก์');
    if (detail.sent) message('ส่งหลักฐานแล้ว ' + detail.sent + ' รายการ รอผู้ดูแลตรวจสอบ');
    if (!syncing) render();
});
window.addEventListener('online', () => refresh(true));
window.addEventListener('offline', () => render());
window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
document.addEventListener('visibilitychange', () => {
    if (document.hidden) get('content').hidden = true;
    else refresh(true);
});
setInterval(() => { if (!document.hidden) refresh(); }, 60000);

async function start() {
    if (!navigator.serviceWorker || !window.indexedDB) throw new Error();
    if (!navigator.serviceWorker.controller && navigator.onLine) {
        await navigator.serviceWorker.register('/sw.js', { scope: '/' });
        await navigator.serviceWorker.ready;
    }
    await refresh(true);
    if (location.pathname === '/steps/evidence' || location.hash === '#evidence') get('capture').open = true;
    if (location.pathname === '/points') get('pointsPanel').open = true;
    if (location.pathname === '/challenges') get(location.hash === '#badges' ? 'badges' : 'challenges').parentElement.open = true;
    if (location.pathname === '/announcements') get('news').parentElement.open = true;
}
start().catch(() => {
    status('ยังไม่พร้อมใช้งาน');
    message('เปิดใช้งานพื้นที่จัดเก็บข้อมูลในเบราว์เซอร์ แล้วเชื่อมต่ออินเทอร์เน็ตอีกครั้ง');
});
