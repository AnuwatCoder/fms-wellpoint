// Prefer an explicit steps label. A goal is often the largest number on the screen.
export function parseOcr(text) {
    const normalized = text.replace(/[๐-๙]/g, digit => String(digit.charCodeAt(0) - 0x0e50))
        .replace(/(?<=\d)[Oo](?=[\dOo]*\b)/g, '0');

    const dates = new Set();
    const withoutDates = normalized.replace(/\b(\d{4}|\d{1,2})[/.-](\d{1,2})[/.-](\d{4}|\d{1,2})\b/g,
        (match, first, middle, last) => {
            let [year, month, day] = (first.length === 4 ? [first, middle, last] : [last, middle, first]).map(Number);
            if (year < 100) year += 2000;
            if (year >= 2543) year -= 543;
            const date = new Date(Date.UTC(year, month - 1, day));
            if (year >= 2000 && year <= new Date().getFullYear() + 1 && date.getUTCFullYear() === year
                && date.getUTCMonth() === month - 1 && date.getUTCDate() === day) {
                dates.add(date.toISOString().slice(0, 10));
            }
            return ' ';
        });

    const labeled = new Set();
    const candidates = new Set();
    for (const line of withoutDates.split(/\r?\n/)) {
        const actual = line.split(/goal|target|เป้าหมาย|จากทั้งหมด|\/|\bof\b/i)[0];
        for (const match of actual.matchAll(/(?<![\d.,:])(\d{1,3}(?:[,. ]\d{3})+|\d{1,6})(?![\d.,:])/g)) {
            const value = Number(match[1].replace(/\D/g, ''));
            const before = actual.slice(0, match.index);
            const after = actual.slice(match.index + match[1].length);
            if (value > 200000 || /^\s*(?:k?cal|km|bpm|นาที|กม|แคล|%)/i.test(after)) continue;
            if (/(?:steps?|ก้าว)\s*[:=-]?\s*$/i.test(before) || /^\s*(?:steps?|ก้าว)/i.test(after)) {
                labeled.add(value);
            } else if (value >= 100 && !/calories|distance|แคลอรี|ระยะทาง/i.test(before)) {
                candidates.add(value);
            }
        }
    }
    const values = labeled.size ? labeled : candidates;
    return { steps: values.size === 1 ? [...values][0] : null, date: dates.size === 1 ? [...dates][0] : null };
}
