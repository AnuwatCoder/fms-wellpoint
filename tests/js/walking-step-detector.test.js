import assert from 'node:assert/strict';
import test from 'node:test';

import { WalkingStepDetector } from '../../resources/js/walking-step-detector.js';

const deterministicDetector = () => new WalkingStepDetector({
    threshold: 1.1,
    resetThreshold: 0.35,
    minimumStepIntervalMs: 280,
    gravityAlpha: 1,
    smoothingAlpha: 1,
});

test('detects a peak only after the signal crosses the threshold', () => {
    const detector = deterministicDetector();

    assert.equal(detector.processMagnitude(9.81, 0), false);
    assert.equal(detector.processMagnitude(10.4, 20), false);
    assert.equal(detector.processMagnitude(11.2, 40), true);
    assert.equal(detector.detectedPeaks, 1);
});

test('requires a reset and minimum interval before counting another step', () => {
    const detector = deterministicDetector();

    detector.processMagnitude(9.81, 0);
    assert.equal(detector.processMagnitude(11.2, 100), true);
    assert.equal(detector.processMagnitude(11.4, 150), false);
    detector.processMagnitude(9.81, 180);
    assert.equal(detector.processMagnitude(11.2, 250), false);
    detector.processMagnitude(9.81, 300);
    assert.equal(detector.processMagnitude(11.2, 450), true);
    assert.equal(detector.detectedPeaks, 2);
});

test('ignores non-finite sensor samples and low-amplitude noise', () => {
    const detector = deterministicDetector();

    assert.equal(detector.process({ x: null, y: 0, z: 9.81 }, 0), false);
    detector.processMagnitude(9.81, 20);

    for (let timestamp = 40; timestamp <= 1000; timestamp += 20) {
        const noise = timestamp % 40 === 0 ? 10.1 : 9.6;
        assert.equal(detector.processMagnitude(noise, timestamp), false);
    }

    assert.equal(detector.detectedPeaks, 0);
});
