export class WalkingStepDetector {
    constructor(options = {}) {
        this.threshold = options.threshold ?? 1.1;
        this.resetThreshold = options.resetThreshold ?? 0.35;
        this.minimumStepIntervalMs = options.minimumStepIntervalMs ?? 280;
        this.gravityAlpha = options.gravityAlpha ?? 0.9;
        this.smoothingAlpha = options.smoothingAlpha ?? 0.45;
        this.reset();
    }

    reset() {
        this.gravityMagnitude = null;
        this.filteredAcceleration = 0;
        this.lastStepAt = Number.NEGATIVE_INFINITY;
        this.armed = true;
        this.sampleCount = 0;
        this.detectedPeaks = 0;
    }

    process(acceleration, timestamp) {
        const x = Number(acceleration?.x);
        const y = Number(acceleration?.y);
        const z = Number(acceleration?.z);

        if (![x, y, z, timestamp].every(Number.isFinite)) {
            return false;
        }

        const magnitude = Math.sqrt((x * x) + (y * y) + (z * z));

        return this.processMagnitude(magnitude, timestamp);
    }

    processMagnitude(magnitude, timestamp) {
        if (![magnitude, timestamp].every(Number.isFinite)) {
            return false;
        }

        this.sampleCount += 1;

        if (this.gravityMagnitude === null) {
            this.gravityMagnitude = magnitude;

            return false;
        }

        this.gravityMagnitude = (this.gravityAlpha * this.gravityMagnitude)
            + ((1 - this.gravityAlpha) * magnitude);
        const dynamicAcceleration = Math.abs(magnitude - this.gravityMagnitude);
        this.filteredAcceleration = (this.smoothingAlpha * dynamicAcceleration)
            + ((1 - this.smoothingAlpha) * this.filteredAcceleration);

        if (this.filteredAcceleration <= this.resetThreshold) {
            this.armed = true;
        }

        if (!this.armed || this.filteredAcceleration < this.threshold) {
            return false;
        }

        this.armed = false;

        if ((timestamp - this.lastStepAt) < this.minimumStepIntervalMs) {
            return false;
        }

        this.lastStepAt = timestamp;
        this.detectedPeaks += 1;

        return true;
    }

    signalPercent() {
        if (this.threshold <= 0) {
            return 0;
        }

        return Math.min(100, Math.round((this.filteredAcceleration / this.threshold) * 100));
    }
}
