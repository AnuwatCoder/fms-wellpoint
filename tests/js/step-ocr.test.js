import assert from 'node:assert/strict';
import test from 'node:test';
import { parseOcr } from '../../resources/js/step-ocr.js';

test('reads actual steps rather than the larger goal or date', () => {
    assert.deepEqual(parseOcr('2025-08-12\nSteps: 8,234\nGoal: 10,000'), { date: '2025-08-12', steps: 8234 });
    assert.equal(parseOcr('7,503 / 10,000 steps').steps, 7503);
    assert.equal(parseOcr('Goal: 10,000\n0 steps').steps, 0);
});

test('reads Thai digits and Buddhist years', () => {
    assert.deepEqual(parseOcr('๑๒/๘/๒๕๖๘\n๘,๒๓๔ ก้าว เป้าหมาย 10,000'), { date: '2025-08-12', steps: 8234 });
});

test('ambiguous or invalid values are not selected automatically', () => {
    assert.deepEqual(parseOcr('31/02/2025\n500 kcal\n5.67 km\nGoal 10,000'), { date: null, steps: null });
    assert.equal(parseOcr('200001 steps').steps, null);
    assert.equal(parseOcr('5,000\n6,000').steps, null);
    assert.equal(parseOcr('2025-01-01\n2025-01-02').date, null);
});
