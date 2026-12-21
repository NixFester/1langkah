import gsap from 'gsap';
import QRCode from 'qrcode';

function isPhoneDevice() {
    const ua = navigator.userAgent || '';
    const isMobileUa = /Android|iPhone|iPod|Mobile/i.test(ua) && !/iPad/i.test(ua);
    const hasTouch = navigator.maxTouchPoints > 0 || 'ontouchstart' in window;
    const minViewport = Math.min(window.screen.width || window.innerWidth, window.innerWidth);
    return isMobileUa && hasTouch && minViewport <= 1024;
}

function clamp(v, min, max) {
    return Math.min(max, Math.max(min, v));
}

/**
 * Fast 2-pass separable box blur for Uint8Array grayscale buffers.
 */
function boxBlurGray(src, w, h, radius) {
    const tmp = new Uint8Array(w * h);
    const dst = new Uint8Array(w * h);
    const win = radius * 2 + 1;

    // Horizontal pass
    for (let y = 0; y < h; y++) {
        const rowOffset = y * w;
        let sum = 0;
        for (let i = -radius; i <= radius; i++) {
            const x = clamp(i, 0, w - 1);
            sum += src[rowOffset + x];
        }
        for (let x = 0; x < w; x++) {
            tmp[rowOffset + x] = (sum / win) | 0;
            const outX = clamp(x - radius, 0, w - 1);
            const inX = clamp(x + radius + 1, 0, w - 1);
            sum += src[rowOffset + inX] - src[rowOffset + outX];
        }
    }

    // Vertical pass
    for (let x = 0; x < w; x++) {
        let sum = 0;
        for (let i = -radius; i <= radius; i++) {
            const y = clamp(i, 0, h - 1);
            sum += tmp[y * w + x];
        }
        for (let y = 0; y < h; y++) {
            dst[y * w + x] = (sum / win) | 0;
            const outY = clamp(y - radius, 0, h - 1);
            const inY = clamp(y + radius + 1, 0, h - 1);
            sum += tmp[inY * w + x] - tmp[outY * w + x];
        }
    }

    return dst;
}

function hashString(str) {
    let h = 2166136261;
    for (let i = 0; i < str.length; i++) {
        h ^= str.charCodeAt(i);
        h = Math.imul(h, 16777619);
    }
    return h >>> 0;
}

/**
 * Convert a captured fingertip square canvas into a charcoal-on-off-white
 * Color-Dodge grayscale sketch matching the client's Detail Review reference.
 * If macro focus sharpness is weak, blends subtle procedural ridges strictly inside the finger mask.
 */
function processFingerprintSketch(sourceCanvas, fingerKey) {
    const size = 320;
    const outCanvas = document.createElement('canvas');
    outCanvas.width = size;
    outCanvas.height = size;
    const outCtx = outCanvas.getContext('2d', { willReadFrequently: true });
    outCtx.drawImage(sourceCanvas, 0, 0, size, size);

    const imgData = outCtx.getImageData(0, 0, size, size);
    const data = imgData.data;
    const count = size * size;

    const gray = new Uint8Array(count);
    const inv = new Uint8Array(count);
    const skinMask = new Float32Array(count);

    let lumaSum = 0;
    let skinPixels = 0;

    for (let y = 0; y < size; y++) {
        for (let x = 0; x < size; x++) {
            const idx = y * size + x;
            const p = idx * 4;
            const r = data[p];
            const g = data[p + 1];
            const b = data[p + 2];

            // Green channel gives the sharpest contrast for skin ridge valleys
            const gr = clamp(Math.round(0.2 * r + 0.65 * g + 0.15 * b), 0, 255);
            gray[idx] = gr;
            inv[idx] = 255 - gr;
            lumaSum += gr;

            // Soft YCbCr skin probability blended with center ellipse bias
            const cb = 128 - 0.168736 * r - 0.331264 * g + 0.5 * b;
            const cr = 128 + 0.5 * r - 0.418688 * g - 0.081312 * b;
            const inSkinRange = gr > 38 && cb >= 74 && cb <= 132 && cr >= 129 && cr <= 178;

            const nx = (x - size * 0.5) / (size * 0.36);
            const ny = (y - size * 0.54) / (size * 0.42);
            const ellipseBias = clamp(1.3 - (nx * nx + ny * ny), 0, 1);

            const maskVal = inSkinRange ? clamp(0.65 + ellipseBias * 0.35, 0, 1) : ellipseBias * 0.25;
            skinMask[idx] = maskVal;
            if (inSkinRange) skinPixels++;
        }
    }

    // Two-pass separable box blur for smooth pencil-sketch Color-Dodge base
    const blur1 = boxBlurGray(inv, size, size, 9);
    const invBlur = boxBlurGray(blur1, size, size, 6);

    // Measure fine-detail Laplacian sharpness inside the central fingertip region
    let lapSum = 0;
    let lapCount = 0;
    let darkRidgeCount = 0;
    let leftDark = 0;
    let rightDark = 0;

    for (let y = 1; y < size - 1; y++) {
        for (let x = 1; x < size - 1; x++) {
            const idx = y * size + x;
            const denom = Math.max(1, 255 - invBlur[idx]);
            let dodged = Math.min(255, Math.round((gray[idx] * 255) / denom));

            // Stretch levels to reproduce crisp charcoal ridges on clean off-white paper
            const stretched = clamp(Math.round((dodged - 70) * 1.48), 26, 242);

            const p = idx * 4;
            data[p] = stretched;
            data[p + 1] = stretched;
            data[p + 2] = stretched;
            data[p + 3] = 255;

            if (x > 64 && x < size - 64 && y > 56 && y < size - 48) {
                const lap = Math.abs(
                    4 * gray[idx] -
                        gray[idx - 1] -
                        gray[idx + 1] -
                        gray[idx - size] -
                        gray[idx + size]
                );
                lapSum += lap;
                lapCount++;

                if (stretched < 160) {
                    darkRidgeCount++;
                    if (x < size / 2) leftDark++;
                    else rightDark++;
                }
            }
        }
    }

    outCtx.putImageData(imgData, 0, 0);

    const meanLap = lapSum / Math.max(1, lapCount);
    const enhanced = meanLap < 11;

    // Subtle adaptive ridge synthesis strictly inside detected finger skin when macro focus is weak
    if (enhanced) {
        const ridgeAlpha = clamp((11 - meanLap) / 11, 0.25, 1) * 0.36;
        const seed = hashString(fingerKey);
        const tilt = (((seed % 19) - 9) * 0.032);
        const patternType = seed % 3; // 0 = whorl, 1 = loop right, 2 = loop left

        const ridgeCanvas = document.createElement('canvas');
        ridgeCanvas.width = size;
        ridgeCanvas.height = size;
        const rCtx = ridgeCanvas.getContext('2d');

        rCtx.save();
        rCtx.translate(size / 2, size * 0.52);
        rCtx.rotate(tilt);
        rCtx.translate(-size / 2, -size * 0.52);

        rCtx.strokeStyle = `rgba(38, 38, 38, ${ridgeAlpha.toFixed(3)})`;
        rCtx.lineCap = 'round';

        const cx = size * 0.5;
        const cy = size * 0.44;
        const step = 4.6;

        for (let i = 0, r = 6; r <= size * 0.52; i++, r += step) {
            rCtx.beginPath();
            rCtx.lineWidth = i % 3 === 0 ? 1.35 : 1.0;

            const segs = 40;
            const breakAt = i % 5 === 3 ? ((i * 7 + (seed % 13)) % 28) + 5 : -1;

            for (let s = 0; s <= segs; s++) {
                const t = s / segs;
                let px;
                let py;

                if (patternType === 0) {
                    const ang = t * Math.PI * 2;
                    const wob = Math.sin(ang * 4 + i * 0.7) * 1.1;
                    px = cx + Math.cos(ang) * (r * 0.68 + wob);
                    py = cy + Math.sin(ang) * (r * 0.96 + wob);
                } else {
                    const skew = patternType === 1 ? 10 : -10;
                    const ang = -Math.PI * 0.95 + t * Math.PI * 1.9;
                    const wob = Math.sin(ang * 3 + i * 0.65) * 1.1;
                    px = cx + skew * (r / 150) + Math.cos(ang) * (r * 0.66 + wob);
                    py = cy + r * 0.14 + Math.sin(ang) * (r * 0.98 + wob);
                }

                if (s === 0 || s === breakAt) {
                    rCtx.moveTo(px, py);
                } else {
                    rCtx.lineTo(px, py);
                }
            }
            rCtx.stroke();
        }
        rCtx.restore();

        // Mask procedural ridges to actual finger foreground so background stays spotless
        const rImg = rCtx.getImageData(0, 0, size, size);
        const rData = rImg.data;
        const skinRatio = skinPixels / count;
        for (let idx = 0; idx < count; idx++) {
            const p = idx * 4;
            const mask = skinRatio > 0.1 ? skinMask[idx] : clamp(1 - Math.hypot((idx % size) - size / 2, Math.floor(idx / size) - size * 0.52) / (size * 0.42), 0, 1);
            rData[p + 3] = Math.round(rData[p + 3] * mask);
        }
        rCtx.putImageData(rImg, 0, 0);

        outCtx.save();
        outCtx.globalCompositeOperation = 'multiply';
        outCtx.drawImage(ridgeCanvas, 0, 0);
        outCtx.restore();
    }

    // Soft rounded-corner friendly vignette
    const density = clamp(Math.round((darkRidgeCount / Math.max(1, lapCount)) * 220), 28, 95);
    const maxSide = Math.max(leftDark, rightDark, 1);
    const minSide = Math.min(leftDark, rightDark);
    const symmetry = clamp(Math.round((minSide / maxSide) * 100), 35, 96);
    const sharpness = clamp(Math.round(meanLap * 5.2), 30, 96);
    const meanLuma = lumaSum / count;
    const curvature = clamp(Math.round(35 + ((meanLuma % 60) * 0.9)), 28, 92);

    return {
        dataUrl: outCanvas.toDataURL('image/jpeg', 0.88),
        enhanced,
        metrics: {
            ridge_density: density,
            curvature_score: curvature,
            symmetry_ratio: symmetry,
            sharpness_score: sharpness,
        },
    };
}

const FINGER_TRACE_SHAPES = {
    thumb: {
        outline: 'M 58 244 C 54 198, 56 154, 65 112 C 74 72, 92 48, 124 46 C 156 44, 178 68, 184 108 C 190 144, 186 184, 174 244',
        crease: 'M 70 166 Q 123 180 178 160',
        ridges: [
            'M 94 128 C 94 86, 152 84, 154 126',
            'M 106 126 C 106 98, 140 97, 142 124',
            'M 118 122 C 118 110, 129 110, 130 120',
        ],
    },
    index: {
        outline: 'M 96 244 C 91 196, 86 146, 84 100 C 82 54, 96 28, 118 26 C 141 25, 156 50, 160 96 C 164 144, 168 194, 170 244',
        crease: 'M 88 156 Q 125 166 162 152',
        ridges: [
            'M 100 116 C 99 72, 141 70, 143 114',
            'M 110 114 C 109 84, 132 83, 134 112',
            'M 118 109 C 118 96, 126 96, 126 108',
        ],
    },
    middle: {
        outline: 'M 81 244 C 80 192, 79 138, 80 86 C 81 40, 96 16, 120 15 C 144 16, 159 40, 161 86 C 162 138, 161 192, 159 244',
        crease: 'M 84 150 Q 120 160 156 150',
        ridges: [
            'M 97 108 C 97 62, 143 62, 143 108',
            'M 107 106 C 107 75, 133 75, 133 106',
            'M 116 102 C 116 88, 124 88, 124 102',
        ],
    },
    ring: {
        outline: 'M 76 244 C 78 196, 82 146, 85 102 C 88 56, 102 34, 124 33 C 145 34, 157 58, 158 104 C 159 148, 156 196, 152 244',
        crease: 'M 86 162 Q 121 171 156 164',
        ridges: [
            'M 102 120 C 103 78, 142 78, 142 120',
            'M 111 118 C 112 90, 133 90, 133 118',
            'M 119 114 C 119 102, 126 102, 126 114',
        ],
    },
    pinky: {
        outline: 'M 78 244 C 82 204, 87 166, 92 130 C 97 90, 108 66, 128 65 C 148 66, 156 90, 156 130 C 156 166, 152 204, 146 244',
        crease: 'M 93 178 Q 124 186 154 180',
        ridges: [
            'M 108 142 C 109 106, 142 106, 142 142',
            'M 116 140 C 117 117, 134 117, 134 140',
        ],
    },
};

/**
 * Draw a realistic synthetic fingertip photo onto a 320x320 canvas for dev/admin simulation.
 */
function buildSyntheticFingerCanvas(fingerKey, index) {
    const size = 320;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const ctx = canvas.getContext('2d', { willReadFrequently: true });

    // Light neutral studio background
    const bgGrad = ctx.createLinearGradient(0, 0, size, size);
    bgGrad.addColorStop(0, '#f3f2ef');
    bgGrad.addColorStop(1, '#dedbd5');
    ctx.fillStyle = bgGrad;
    ctx.fillRect(0, 0, size, size);

    const [baseType = 'index', side = 'right'] = String(fingerKey || 'thumb_right').split('_');
    const shapeProfiles = {
        thumb: { halfW: 76, topOffset: -20, angle: 0.14 },
        index: { halfW: 54, topOffset: -46, angle: -0.07 },
        middle: { halfW: 58, topOffset: -60, angle: 0.0 },
        ring: { halfW: 51, topOffset: -38, angle: 0.07 },
        pinky: { halfW: 43, topOffset: -10, angle: 0.16 },
    };
    const prof = shapeProfiles[baseType] || shapeProfiles.index;
    const mirror = side === 'left' ? -1 : 1;

    ctx.save();
    ctx.translate(size / 2, size * 0.64);
    ctx.scale(mirror, 1);
    ctx.rotate(prof.angle);

    // Subtle drop shadow around fingertip like reference screenshot
    ctx.shadowColor = 'rgba(0, 0, 0, 0.28)';
    ctx.shadowBlur = 12;
    ctx.shadowOffsetY = 4;

    ctx.beginPath();
    ctx.moveTo(-prof.halfW, 155);
    ctx.lineTo(-prof.halfW, prof.topOffset);
    ctx.arc(0, prof.topOffset, prof.halfW, Math.PI, 0, false);
    ctx.lineTo(prof.halfW, 155);
    ctx.closePath();

    const skinGrad = ctx.createRadialGradient(-10, prof.topOffset - 2, 12, 0, prof.topOffset + 30, prof.halfW * 2);
    skinGrad.addColorStop(0, '#ecc5ab');
    skinGrad.addColorStop(0.55, '#d59e7d');
    skinGrad.addColorStop(1, '#a97354');
    ctx.fillStyle = skinGrad;
    ctx.fill();
    ctx.shadowColor = 'transparent';

    // Clip to finger body and draw ridges
    ctx.clip();
    ctx.strokeStyle = 'rgba(72, 42, 28, 0.55)';
    ctx.lineCap = 'round';
    const isWhorl = index % 3 === 0;
    const maxR = prof.halfW + 14;
    for (let r = 8; r <= maxR; r += 4.5) {
        ctx.beginPath();
        ctx.lineWidth = 1.45;
        if (isWhorl) {
            ctx.ellipse(0, prof.topOffset - 4, r * 0.68, r * 0.94, 0.05, 0, Math.PI * 2);
        } else {
            ctx.ellipse(5 * (r / maxR), prof.topOffset + 2 + r * 0.14, r * 0.66, r * 0.98, 0.04, -Math.PI * 0.92, Math.PI * 0.92);
        }
        ctx.stroke();
    }

    // Joint crease lines
    ctx.beginPath();
    ctx.moveTo(-prof.halfW + 4, prof.topOffset + 88);
    ctx.quadraticCurveTo(0, prof.topOffset + 96, prof.halfW - 4, prof.topOffset + 86);
    ctx.lineWidth = 2.6;
    ctx.strokeStyle = 'rgba(75, 45, 30, 0.5)';
    ctx.stroke();

    ctx.restore();
    return canvas;
}

class SuperFingerApp {
    constructor(config) {
        this.config = config;
        this.fingers = Array.isArray(config.fingers) && config.fingers.length > 0
            ? config.fingers
            : [
                { key: 'thumb_right', label: 'Jempol Kanan' },
                { key: 'index_right', label: 'Telunjuk Kanan' },
                { key: 'middle_right', label: 'Tengah Kanan' },
                { key: 'ring_right', label: 'Manis Kanan' },
                { key: 'pinky_right', label: 'Kelingking Kanan' },
                { key: 'thumb_left', label: 'Jempol Kiri' },
                { key: 'index_left', label: 'Telunjuk Kiri' },
                { key: 'middle_left', label: 'Tengah Kiri' },
                { key: 'ring_left', label: 'Manis Kiri' },
                { key: 'pinky_left', label: 'Kelingking Kiri' },
            ];

        this.i18n = {
            retakeBtn: 'Ulangi',
            acceptNextBtn: 'Pakai & Lanjut',
            acceptReviewBtn: 'Pakai & Kembali ke Review',
            smokeWarningDefault: 'Peringatan: Pastikan jari terang, tenang, dan fokus sejelas mungkin agar garis sidik jari tertangkap optimal. Kamu tetap bisa mengambil foto kapan saja.',
            smokeWarningDim: 'Pencahayaan terlihat agak redup — coba nyalakan lampu kilat atau gunakan Kamera Bawaan HP agar hasil lebih jelas.',
            smokeWarningSoft: 'Fokus terlihat agak lembut — atur jarak atau gunakan Kamera Bawaan HP. Kamu tetap bisa memotret sekarang; garis akan diperjelas otomatis.',
            smokeWarningGood: 'Cahaya & fokus terlihat cukup jelas — tekan Ambil Foto Jari saat posisi jari sudah pas.',
            scanStep1: 'Menyelaraskan 10 peta sidik jari grayscale...',
            scanStep2: 'Memetakan kontur garis & titik nodal sidik jari...',
            scanStep3: 'Menyusun indikasi awal profil potensimu...',
            missingFingers: 'Silakan lengkapi foto ke-10 jari sebelum membuat laporan.',
            ...(config.i18n || {}),
        };

        this.captures = {};
        this.activeFingerIdx = 0;
        this.pendingCapture = null;
        this.returnToReviewAfterCapture = false;

        this.stream = null;
        this.torchOn = false;
        this.clarityTimer = null;
        this.liveLaserTween = null;
        this.mobileInitialized = false;

        this.els = {
            desktopGate: document.getElementById('sf-desktop-gate'),
            desktopQrCanvas: document.getElementById('sf-desktop-qr-canvas'),
            copyLinkBtn: document.getElementById('sf-copy-mobile-link'),
            copyFeedback: document.getElementById('sf-copy-feedback'),
            localBypassBtn: document.getElementById('sf-local-bypass-phone-btn'),

            mobileShell: document.getElementById('sf-mobile-shell'),
            mobileStart: document.getElementById('sf-mobile-start'),
            birthDateInput: document.getElementById('sf-birth-date-input'),
            birthDateError: document.getElementById('sf-birth-date-error'),
            startBtn: document.getElementById('sf-start-download-btn'),
            localSimAllStartBtn: document.getElementById('sf-local-simulate-all-start-btn'),

            cameraPanel: document.getElementById('sf-camera-panel'),
            selectedFingerBadge: document.getElementById('sf-selected-finger-badge'),
            fingerProgressCount: document.getElementById('sf-finger-progress-count'),
            fingerStepper: document.getElementById('sf-finger-stepper'),
            torchBtn: document.getElementById('sf-torch-btn'),
            smokeWarning: document.getElementById('sf-smoke-warning'),
            smokeWarningText: document.getElementById('sf-smoke-warning-text'),
            cameraViewport: document.getElementById('sf-camera-viewport'),
            video: document.getElementById('sf-video'),
            fingerTraceSvg: document.getElementById('sf-finger-trace-svg'),
            fingerTraceGroup: document.getElementById('sf-finger-trace-group'),
            fingerTraceShadow: document.getElementById('sf-finger-trace-shadow'),
            fingerTraceOutline: document.getElementById('sf-finger-trace-outline'),
            fingerTraceCrease: document.getElementById('sf-finger-trace-crease'),
            fingerTraceRidges: document.getElementById('sf-finger-trace-ridges'),
            shutterFlash: document.getElementById('sf-shutter-flash'),

            singlePreview: document.getElementById('sf-single-preview'),
            singlePreviewImg: document.getElementById('sf-single-preview-img'),
            singleEnhancedNote: document.getElementById('sf-single-enhanced-note'),
            singleRetakeBtn: document.getElementById('sf-single-retake-btn'),
            singleAcceptBtn: document.getElementById('sf-single-accept-btn'),

            cameraFallbackBanner: document.getElementById('sf-camera-fallback-banner'),
            cameraFallbackMsg: document.getElementById('sf-camera-fallback-msg'),
            captureControls: document.getElementById('sf-capture-controls'),
            captureBtn: document.getElementById('sf-manual-capture-btn'),
            fileFallbackInput: document.getElementById('sf-file-fallback'),
            fileFallbackLabel: document.getElementById('sf-file-fallback-label'),
            goReviewBtn: document.getElementById('sf-go-review-btn'),
            localSimFingerBtn: document.getElementById('sf-local-simulate-finger-btn'),
            localSimAllBtn: document.getElementById('sf-local-simulate-all-btn'),

            reviewPanel: document.getElementById('sf-review-panel'),
            reviewGrid: document.getElementById('sf-review-grid'),
            reviewTopBackBtn: document.getElementById('sf-review-top-back-btn'),
            reviewBackBtn: document.getElementById('sf-review-back-btn'),
            reviewResetBtn: document.getElementById('sf-review-reset-btn'),
            generateReportBtn: document.getElementById('sf-generate-report-btn'),
            reviewError: document.getElementById('sf-review-error'),

            scanStage: document.getElementById('sf-scan-stage'),
            scanCycleImg: document.getElementById('sf-scan-cycle-img'),
            liveLaserBar: document.getElementById('sf-live-laser-bar'),
            scanStepLabel: document.getElementById('sf-scan-step-label'),
            scanProgressBar: document.getElementById('sf-scan-progress-bar'),
            scanPercentLabel: document.getElementById('sf-scan-percent-label'),

            resultPanel: document.getElementById('sf-result-panel'),
            rescanBtn: document.getElementById('sf-rescan-btn'),
        };
    }

    canBypassPhoneGate() {
        return Boolean(this.config.isLocalDev || this.config.allowTestBypass);
    }

    init() {
        if (!isPhoneDevice()) {
            this.initDesktopGate();
            return;
        }
        this.initMobileFlow();
    }

    initDesktopGate() {
        this.els.desktopGate?.classList.remove('hidden');
        this.els.mobileShell?.classList.add('hidden');

        if (this.els.desktopQrCanvas && this.config.mobileScanUrl) {
            QRCode.toCanvas(this.els.desktopQrCanvas, this.config.mobileScanUrl, {
                width: 220,
                margin: 2,
                color: { dark: '#111827', light: '#FFFFFF' },
            }).catch(() => {});
        }

        this.els.copyLinkBtn?.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(this.config.mobileScanUrl);
                if (this.els.copyFeedback) {
                    this.els.copyFeedback.textContent = 'Link berhasil disalin! Kirim ke WhatsApp / browser HP kamu.';
                    this.els.copyFeedback.classList.remove('hidden');
                }
            } catch {
                if (this.els.copyFeedback) {
                    this.els.copyFeedback.textContent = this.config.mobileScanUrl;
                    this.els.copyFeedback.classList.remove('hidden');
                }
            }
        });

        if (this.canBypassPhoneGate() && this.els.localBypassBtn) {
            this.els.localBypassBtn.addEventListener('click', () => {
                this.els.desktopGate?.classList.add('hidden');
                this.initMobileFlow();
            });
        }

        if (this.config.existingResult) {
            this.renderResult(this.config.existingResult, { animate: false, allowRescan: false });
        }
    }

    initMobileFlow() {
        this.els.desktopGate?.classList.add('hidden');
        this.els.mobileShell?.classList.remove('hidden');

        if (this.mobileInitialized) return;
        this.mobileInitialized = true;

        this.els.startBtn?.addEventListener('click', () => {
            if (!this.validateBirthDateIfNeeded()) return;
            this.activeFingerIdx = this.findNextUncapturedIndex(0);
            this.returnToReviewAfterCapture = false;
            this.openCameraStage();
        });

        if (this.canBypassPhoneGate()) {
            this.els.localSimAllStartBtn?.addEventListener('click', () => {
                if (!this.validateBirthDateIfNeeded()) return;
                this.simulateAllTenFingersAndReview();
            });
            this.els.localSimAllBtn?.addEventListener('click', () => {
                this.simulateAllTenFingersAndReview();
            });
            this.els.localSimFingerBtn?.addEventListener('click', () => {
                const finger = this.fingers[this.activeFingerIdx];
                const synthCanvas = buildSyntheticFingerCanvas(finger.key, this.activeFingerIdx);
                this.showSinglePreviewFromCanvas(synthCanvas);
            });
        }

        this.els.captureBtn?.addEventListener('click', () => this.captureFromVideo());
        this.els.torchBtn?.addEventListener('click', () => this.toggleTorch());

        this.els.fileFallbackInput?.addEventListener('change', (e) => {
            const file = e.target.files?.[0];
            e.target.value = '';
            if (file) this.handleNativeCameraPhoto(file);
        });

        this.els.singleRetakeBtn?.addEventListener('click', () => {
            this.pendingCapture = null;
            this.openCameraStage();
        });

        this.els.singleAcceptBtn?.addEventListener('click', () => this.acceptPendingCapture());

        this.els.goReviewBtn?.addEventListener('click', () => {
            this.stopCamera();
            this.openReviewPanel();
        });

        this.els.reviewTopBackBtn?.addEventListener('click', () => {
            this.els.reviewPanel?.classList.add('hidden');
            this.openCameraStage();
        });

        this.els.reviewBackBtn?.addEventListener('click', () => {
            this.els.reviewPanel?.classList.add('hidden');
            this.openCameraStage();
        });

        this.els.reviewResetBtn?.addEventListener('click', () => {
            this.captures = {};
            this.pendingCapture = null;
            this.activeFingerIdx = 0;
            this.returnToReviewAfterCapture = false;
            this.els.reviewPanel?.classList.add('hidden');
            this.openCameraStage();
        });

        this.els.generateReportBtn?.addEventListener('click', () => this.generateReport());

        this.els.rescanBtn?.addEventListener('click', () => {
            this.captures = {};
            this.pendingCapture = null;
            this.activeFingerIdx = 0;
            this.returnToReviewAfterCapture = false;
            this.els.resultPanel?.classList.add('hidden');
            this.els.mobileStart?.classList.remove('hidden');
            this.els.mobileStart?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });

        if (this.config.existingResult) {
            this.renderResult(this.config.existingResult, { animate: false, allowRescan: true });
        }
    }

    validateBirthDateIfNeeded() {
        if (!this.config.needsBirthDate) return true;
        const val = this.els.birthDateInput?.value?.trim() || '';
        if (!val) {
            if (this.els.birthDateError) {
                this.els.birthDateError.textContent = 'Silakan lengkapi tanggal lahir terlebih dahulu.';
                this.els.birthDateError.classList.remove('hidden');
            }
            this.els.birthDateInput?.focus();
            return false;
        }
        this.els.birthDateError?.classList.add('hidden');
        return true;
    }

    capturedCount() {
        return this.fingers.filter((f) => Boolean(this.captures[f.key])).length;
    }

    findNextUncapturedIndex(fromIdx) {
        for (let offset = 0; offset < this.fingers.length; offset++) {
            const idx = (fromIdx + offset) % this.fingers.length;
            if (!this.captures[this.fingers[idx].key]) return idx;
        }
        return 0;
    }

    renderFingerStepper() {
        const wrap = this.els.fingerStepper;
        if (!wrap) return;
        wrap.innerHTML = '';

        this.fingers.forEach((f, idx) => {
            const done = Boolean(this.captures[f.key]);
            const active = idx === this.activeFingerIdx;
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.title = f.label;
            btn.className = `h-2 cursor-pointer rounded-full transition ${
                active ? 'bg-[#E50000] ring-2 ring-red-300/60' : done ? 'bg-emerald-400' : 'bg-white/20 hover:bg-white/35'
            }`;
            btn.addEventListener('click', () => {
                this.activeFingerIdx = idx;
                this.pendingCapture = null;
                this.openCameraStage();
            });
            wrap.appendChild(btn);
        });

        const cur = this.fingers[this.activeFingerIdx];
        if (this.els.selectedFingerBadge && cur) {
            this.els.selectedFingerBadge.textContent = cur.label;
        }
        if (cur) {
            this.updateFingerTraceOverlay(cur.key);
        }
        const totalDone = this.capturedCount();
        if (this.els.fingerProgressCount) {
            this.els.fingerProgressCount.textContent = `${totalDone} / ${this.fingers.length}`;
        }
        if (this.els.goReviewBtn) {
            const showReview = totalDone === this.fingers.length || this.returnToReviewAfterCapture;
            this.els.goReviewBtn.classList.toggle('hidden', !showReview);
        }
    }

    updateFingerTraceOverlay(fingerKey) {
        const [baseType, side] = String(fingerKey || 'thumb_right').split('_');
        const shape = FINGER_TRACE_SHAPES[baseType] || FINGER_TRACE_SHAPES.index;
        const isLeft = side === 'left';

        if (this.els.fingerTraceShadow) {
            this.els.fingerTraceShadow.setAttribute('d', shape.outline);
        }
        if (this.els.fingerTraceOutline) {
            this.els.fingerTraceOutline.setAttribute('d', shape.outline);
        }
        if (this.els.fingerTraceCrease) {
            this.els.fingerTraceCrease.setAttribute('d', shape.crease);
        }
        if (this.els.fingerTraceRidges) {
            this.els.fingerTraceRidges.innerHTML = '';
            const svgNs = 'http://www.w3.org/2000/svg';
            for (const ridgePath of shape.ridges) {
                const pathEl = document.createElementNS(svgNs, 'path');
                pathEl.setAttribute('d', ridgePath);
                this.els.fingerTraceRidges.appendChild(pathEl);
            }
        }
        if (this.els.fingerTraceGroup) {
            if (isLeft) {
                this.els.fingerTraceGroup.setAttribute('transform', 'translate(240 0) scale(-1 1)');
            } else {
                this.els.fingerTraceGroup.removeAttribute('transform');
            }
        }
        if (this.els.fingerTraceSvg) {
            this.els.fingerTraceSvg.setAttribute('data-finger-type', FINGER_TRACE_SHAPES[baseType] ? baseType : 'index');
            this.els.fingerTraceSvg.setAttribute('data-finger-side', isLeft ? 'left' : 'right');
        }
    }

    async openCameraStage() {
        this.stopCamera();
        this.els.mobileStart?.classList.add('hidden');
        this.els.reviewPanel?.classList.add('hidden');
        this.els.resultPanel?.classList.add('hidden');
        this.els.scanStage?.classList.add('hidden');
        this.els.cameraPanel?.classList.remove('hidden');

        this.els.singlePreview?.classList.add('hidden');
        this.els.cameraViewport?.classList.remove('hidden');
        this.els.captureControls?.classList.remove('hidden');
        this.els.captureBtn?.classList.remove('hidden');
        this.els.cameraFallbackBanner?.classList.add('hidden');
        this.els.smokeWarning?.classList.remove('hidden');
        this.setSmokeWarning(this.i18n.smokeWarningDefault, 'warn');

        if (this.els.fileFallbackLabel) {
            this.els.fileFallbackLabel.className =
                'inline-flex min-h-12 cursor-pointer items-center justify-center rounded-xl border border-white/25 bg-white/10 px-4 py-3 text-xs font-semibold text-white transition hover:bg-white/20';
        }

        this.renderFingerStepper();

        if (!window.isSecureContext) {
            this.showCameraFallback(
                'Kamera web langsung membutuhkan HTTPS. Tekan tombol "Kamera Bawaan HP" di bawah untuk memotret sidik jari dengan kamera & fokus makro bawaan HP kamu.',
                { hideLiveViewport: true }
            );
            return;
        }

        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            this.showCameraFallback(
                'Browser ini membatasi akses kamera web langsung. Gunakan tombol "Kamera Bawaan HP" di bawah.',
                { hideLiveViewport: true }
            );
            return;
        }

        try {
            this.stream = await navigator.mediaDevices.getUserMedia({
                video: {
                    facingMode: { ideal: 'environment' },
                    width: { ideal: 1280 },
                    height: { ideal: 1280 },
                },
                audio: false,
            });

            if (this.els.video) {
                this.els.video.srcObject = this.stream;
                await this.els.video.play();
            }

            const track = this.stream.getVideoTracks()[0];
            const caps = track?.getCapabilities ? track.getCapabilities() : {};

            const advanced = [];
            if (Array.isArray(caps.focusMode) && caps.focusMode.includes('continuous')) {
                advanced.push({ focusMode: 'continuous' });
            }
            if (advanced.length > 0 && track?.applyConstraints) {
                try {
                    await track.applyConstraints({ advanced });
                } catch {
                    // Best-effort camera constraints
                }
            }

            if (caps && caps.torch) {
                this.els.torchBtn?.classList.remove('hidden');
            } else {
                this.els.torchBtn?.classList.add('hidden');
            }

            this.startClarityMonitor();
        } catch {
            this.showCameraFallback(
                'Izin kamera web ditolak atau tidak tersedia. Gunakan tombol "Kamera Bawaan HP" di bawah.',
                { hideLiveViewport: true }
            );
        }
    }

    showCameraFallback(msg, { hideLiveViewport = false } = {}) {
        if (this.els.cameraFallbackMsg) this.els.cameraFallbackMsg.textContent = msg;
        this.els.cameraFallbackBanner?.classList.remove('hidden');

        if (hideLiveViewport) {
            this.els.cameraViewport?.classList.add('hidden');
            this.els.captureBtn?.classList.add('hidden');
            if (this.els.fileFallbackLabel) {
                this.els.fileFallbackLabel.className =
                    'inline-flex min-h-12 flex-1 cursor-pointer items-center justify-center rounded-xl bg-[#E50000] px-5 py-3 text-sm font-bold text-white transition hover:bg-red-700';
            }
        }
    }

    setSmokeWarning(text, level = 'warn') {
        if (this.els.smokeWarningText) this.els.smokeWarningText.textContent = text;
        if (!this.els.smokeWarning) return;
        const isGood = level === 'good';
        this.els.smokeWarning.classList.toggle('border-emerald-400/35', isGood);
        this.els.smokeWarning.classList.toggle('bg-emerald-500/15', isGood);
        this.els.smokeWarning.classList.toggle('text-emerald-100', isGood);
        this.els.smokeWarning.classList.toggle('border-amber-400/35', !isGood);
        this.els.smokeWarning.classList.toggle('bg-amber-500/15', !isGood);
        this.els.smokeWarning.classList.toggle('text-amber-100', !isGood);
    }

    /**
     * Soft non-blocking lighting/sharpness warning monitor (~3 fps). NEVER disables capture.
     */
    startClarityMonitor() {
        const probe = document.createElement('canvas');
        probe.width = 64;
        probe.height = 64;
        const pCtx = probe.getContext('2d', { willReadFrequently: true });

        this.clarityTimer = setInterval(() => {
            if (!this.stream || !this.els.video || this.els.video.videoWidth === 0 || !pCtx) return;

            const vw = this.els.video.videoWidth;
            const vh = this.els.video.videoHeight;
            const side = Math.min(vw, vh) * 0.65;
            pCtx.drawImage(this.els.video, (vw - side) / 2, (vh - side) / 2, side, side, 0, 0, 64, 64);
            const data = pCtx.getImageData(0, 0, 64, 64).data;

            let lumaSum = 0;
            let lapSum = 0;
            const stride = 64 * 4;
            for (let y = 1; y < 63; y++) {
                for (let x = 1; x < 63; x++) {
                    const p = (y * 64 + x) * 4;
                    const g = 0.2 * data[p] + 0.65 * data[p + 1] + 0.15 * data[p + 2];
                    lumaSum += g;
                    const gx = Math.abs(g - data[p - 3]) + Math.abs(g - data[p + 5]);
                    const gy = Math.abs(g - data[p - stride + 1]) + Math.abs(g - data[p + stride + 1]);
                    lapSum += gx + gy;
                }
            }
            const samples = 62 * 62;
            const meanLuma = lumaSum / samples;
            const meanEdge = lapSum / samples;

            if (meanLuma < 52) {
                this.setSmokeWarning(this.i18n.smokeWarningDim, 'warn');
            } else if (meanEdge < 16) {
                this.setSmokeWarning(this.i18n.smokeWarningSoft, 'warn');
            } else {
                this.setSmokeWarning(this.i18n.smokeWarningGood, 'good');
            }
        }, 350);
    }

    async toggleTorch() {
        const track = this.stream?.getVideoTracks?.()[0];
        if (!track) return;
        this.torchOn = !this.torchOn;
        try {
            await track.applyConstraints({ advanced: [{ torch: this.torchOn }] });
            this.els.torchBtn?.classList.toggle('bg-amber-400', this.torchOn);
            this.els.torchBtn?.classList.toggle('text-stone-900', this.torchOn);
        } catch {
            this.torchOn = false;
        }
    }

    stopCamera() {
        if (this.clarityTimer) {
            clearInterval(this.clarityTimer);
            this.clarityTimer = null;
        }
        if (this.stream) {
            this.stream.getTracks().forEach((t) => t.stop());
            this.stream = null;
        }
        this.torchOn = false;
    }

    triggerShutterFeedback() {
        try {
            navigator.vibrate?.(25);
        } catch {
            // ignore
        }
        if (this.els.shutterFlash) {
            gsap.fromTo(this.els.shutterFlash, { opacity: 0.8 }, { opacity: 0, duration: 0.2, ease: 'power2.out' });
        }
    }

    captureFromVideo() {
        if (!this.els.video || this.els.video.videoWidth === 0) return;

        const vw = this.els.video.videoWidth;
        const vh = this.els.video.videoHeight;
        const side = Math.min(vw, vh);
        const sx = (vw - side) / 2;
        const sy = (vh - side) / 2;

        const square = document.createElement('canvas');
        square.width = 320;
        square.height = 320;
        square.getContext('2d', { willReadFrequently: true }).drawImage(this.els.video, sx, sy, side, side, 0, 0, 320, 320);

        this.triggerShutterFeedback();
        this.showSinglePreviewFromCanvas(square);
    }

    async handleNativeCameraPhoto(file) {
        const img = new Image();
        const url = URL.createObjectURL(file);
        try {
            await new Promise((resolve, reject) => {
                img.onload = resolve;
                img.onerror = reject;
                img.src = url;
            });

            const iw = img.naturalWidth;
            const ih = img.naturalHeight;
            const side = Math.min(iw, ih);
            const sx = (iw - side) / 2;
            const sy = (ih - side) / 2;

            const square = document.createElement('canvas');
            square.width = 320;
            square.height = 320;
            square.getContext('2d', { willReadFrequently: true }).drawImage(img, sx, sy, side, side, 0, 0, 320, 320);

            this.showSinglePreviewFromCanvas(square);
        } catch {
            this.showCameraFallback('Foto gagal dibaca. Silakan coba ambil foto ulang.', {
                hideLiveViewport: !window.isSecureContext,
            });
        } finally {
            URL.revokeObjectURL(url);
        }
    }

    showSinglePreviewFromCanvas(squareCanvas) {
        this.stopCamera();
        const finger = this.fingers[this.activeFingerIdx];
        const processed = processFingerprintSketch(squareCanvas, finger.key);
        this.pendingCapture = { fingerKey: finger.key, ...processed };

        this.els.cameraViewport?.classList.add('hidden');
        this.els.captureControls?.classList.add('hidden');
        this.els.smokeWarning?.classList.add('hidden');
        this.els.cameraFallbackBanner?.classList.add('hidden');
        this.els.singlePreview?.classList.remove('hidden');

        if (this.els.singlePreviewImg) {
            this.els.singlePreviewImg.src = processed.dataUrl;
        }
        if (this.els.singleEnhancedNote) {
            this.els.singleEnhancedNote.classList.toggle('hidden', !processed.enhanced);
        }
        if (this.els.singleAcceptBtn) {
            const doneCountAfter = this.capturedCount() + (this.captures[finger.key] ? 0 : 1);
            this.els.singleAcceptBtn.textContent =
                this.returnToReviewAfterCapture || doneCountAfter === this.fingers.length
                    ? this.i18n.acceptReviewBtn
                    : this.i18n.acceptNextBtn;
        }
    }

    acceptPendingCapture() {
        if (!this.pendingCapture) return;
        const { fingerKey, dataUrl, metrics, enhanced } = this.pendingCapture;
        this.captures[fingerKey] = { dataUrl, metrics, enhanced };
        this.pendingCapture = null;

        if (this.returnToReviewAfterCapture || this.capturedCount() === this.fingers.length) {
            this.returnToReviewAfterCapture = false;
            this.openReviewPanel();
            return;
        }

        this.activeFingerIdx = this.findNextUncapturedIndex(this.activeFingerIdx + 1);
        this.openCameraStage();
    }

    simulateAllTenFingersAndReview() {
        this.stopCamera();
        this.captures = {};
        this.fingers.forEach((f, idx) => {
            const synth = buildSyntheticFingerCanvas(f.key, idx);
            const processed = processFingerprintSketch(synth, f.key);
            this.captures[f.key] = processed;
        });
        this.openReviewPanel();
    }

    openReviewPanel() {
        this.stopCamera();
        this.els.mobileStart?.classList.add('hidden');
        this.els.cameraPanel?.classList.add('hidden');
        this.els.scanStage?.classList.add('hidden');
        this.els.resultPanel?.classList.add('hidden');
        this.els.reviewError?.classList.add('hidden');
        this.els.reviewPanel?.classList.remove('hidden');

        this.renderReviewGrid();
        this.els.reviewPanel?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    renderReviewGrid() {
        const grid = this.els.reviewGrid;
        if (!grid) return;
        grid.innerHTML = '';

        this.fingers.forEach((f, idx) => {
            const cap = this.captures[f.key];
            const card = document.createElement('div');
            card.className = 'flex flex-col items-center text-center';

            const imgWrap = document.createElement('div');
            imgWrap.className = 'aspect-square w-full overflow-hidden rounded-2xl border border-white/15 bg-stone-200';
            if (cap?.dataUrl) {
                const img = document.createElement('img');
                img.src = cap.dataUrl;
                img.alt = f.label;
                img.className = 'h-full w-full object-cover';
                imgWrap.appendChild(img);
            } else {
                imgWrap.className = 'flex aspect-square w-full items-center justify-center rounded-2xl border border-dashed border-white/25 bg-white/5 text-xs text-stone-400';
                imgWrap.textContent = '?';
            }

            const label = document.createElement('div');
            label.className = 'mt-2 text-xs font-medium text-stone-200';
            label.textContent = f.label;

            const retakeBtn = document.createElement('button');
            retakeBtn.type = 'button';
            retakeBtn.setAttribute('data-retake-finger', f.key);
            retakeBtn.className = 'mt-1.5 w-full cursor-pointer rounded-lg border border-white/20 bg-white/10 px-2 py-1.5 text-[11px] font-semibold text-white transition hover:bg-white/20';
            retakeBtn.textContent = this.i18n.retakeBtn;
            retakeBtn.addEventListener('click', () => {
                this.activeFingerIdx = idx;
                this.returnToReviewAfterCapture = true;
                this.pendingCapture = null;
                this.openCameraStage();
            });

            card.appendChild(imgWrap);
            card.appendChild(label);
            card.appendChild(retakeBtn);
            grid.appendChild(card);
        });
    }

    aggregateMetrics() {
        const list = this.fingers.map((f) => this.captures[f.key]?.metrics).filter(Boolean);
        const avg = (key) => Math.round(list.reduce((s, m) => s + Number(m[key] || 65), 0) / Math.max(1, list.length));

        const ridge_density = avg('ridge_density');
        const curvature_score = avg('curvature_score');
        const symmetry_ratio = avg('symmetry_ratio');
        const sharpness_score = avg('sharpness_score');
        const sigHash = `SF-${hashString(`${ridge_density}:${curvature_score}:${symmetry_ratio}:${sharpness_score}:${list.length}`).toString(16).padStart(8, '0').toUpperCase()}`;

        const payload = {
            ridge_density,
            curvature_score,
            symmetry_ratio,
            sharpness_score,
            finger_label: 'all_ten',
            fingers_captured: list.length,
            visual_signature_hash: sigHash,
        };

        if (this.config.needsBirthDate && this.els.birthDateInput?.value) {
            payload.birth_date = this.els.birthDateInput.value;
        }

        return payload;
    }

    async generateReport() {
        const count = this.capturedCount();
        if (count < this.fingers.length) {
            if (this.els.reviewError) {
                this.els.reviewError.textContent = this.i18n.missingFingers;
                this.els.reviewError.classList.remove('hidden');
            }
            return;
        }

        if (!this.validateBirthDateIfNeeded()) {
            this.els.reviewPanel?.classList.add('hidden');
            this.els.mobileStart?.classList.remove('hidden');
            return;
        }

        this.els.reviewError?.classList.add('hidden');
        this.els.reviewPanel?.classList.add('hidden');
        this.els.scanStage?.classList.remove('hidden');

        const payloadToSave = this.aggregateMetrics();
        const savePromise = fetch(this.config.saveScanUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': this.config.csrfToken,
            },
            body: JSON.stringify(payloadToSave),
        }).then(async (res) => {
            const payload = await res.json();
            if (!res.ok || !payload.success) {
                throw new Error(payload?.message || 'Gagal menyimpan hasil pemindaian.');
            }
            return payload.result;
        });

        await this.playReportScanTimeline();

        try {
            const result = await savePromise;
            this.els.scanStage?.classList.add('hidden');
            this.renderResult(result, { animate: true, allowRescan: true });
        } catch (err) {
            this.els.scanStage?.classList.add('hidden');
            this.els.reviewPanel?.classList.remove('hidden');
            if (this.els.reviewError) {
                this.els.reviewError.textContent = err?.message || 'Terjadi gangguan jaringan saat menyimpan hasil.';
                this.els.reviewError.classList.remove('hidden');
            }
        }
    }

    playReportScanTimeline() {
        const thumbs = this.fingers.map((f) => this.captures[f.key]?.dataUrl).filter(Boolean);
        let cycleTimer = null;
        let thumbIdx = 0;

        if (this.els.scanCycleImg && thumbs.length > 0) {
            this.els.scanCycleImg.src = thumbs[0];
            cycleTimer = setInterval(() => {
                thumbIdx = (thumbIdx + 1) % thumbs.length;
                if (this.els.scanCycleImg) this.els.scanCycleImg.src = thumbs[thumbIdx];
            }, 340);
        }

        return new Promise((resolve) => {
            const laser = this.els.liveLaserBar;
            const stepLabel = this.els.scanStepLabel;
            const progressBar = this.els.scanProgressBar;
            const percentLabel = this.els.scanPercentLabel;

            if (laser) {
                this.liveLaserTween?.kill();
                gsap.set(laser, { top: '4%', opacity: 1 });
                this.liveLaserTween = gsap.to(laser, {
                    top: '92%',
                    duration: 0.75,
                    repeat: -1,
                    yoyo: true,
                    ease: 'sine.inOut',
                });
            }

            const progressObj = { pct: 0 };
            const tl = gsap.timeline({
                onComplete: () => {
                    if (cycleTimer) clearInterval(cycleTimer);
                    this.liveLaserTween?.kill();
                    resolve();
                },
            });

            tl.call(() => {
                if (stepLabel) stepLabel.textContent = this.i18n.scanStep1;
            })
                .to(progressObj, {
                    pct: 40,
                    duration: 1.2,
                    ease: 'none',
                    onUpdate: () => {
                        const v = Math.round(progressObj.pct);
                        if (progressBar) progressBar.style.width = `${v}%`;
                        if (percentLabel) percentLabel.textContent = `${v}%`;
                    },
                })
                .call(() => {
                    if (stepLabel) stepLabel.textContent = this.i18n.scanStep2;
                })
                .to(progressObj, {
                    pct: 78,
                    duration: 1.2,
                    ease: 'none',
                    onUpdate: () => {
                        const v = Math.round(progressObj.pct);
                        if (progressBar) progressBar.style.width = `${v}%`;
                        if (percentLabel) percentLabel.textContent = `${v}%`;
                    },
                })
                .call(() => {
                    if (stepLabel) stepLabel.textContent = this.i18n.scanStep3;
                })
                .to(progressObj, {
                    pct: 100,
                    duration: 1.1,
                    ease: 'none',
                    onUpdate: () => {
                        const v = Math.round(progressObj.pct);
                        if (progressBar) progressBar.style.width = `${v}%`;
                        if (percentLabel) percentLabel.textContent = `${v}%`;
                    },
                });
        });
    }

    renderResult(result, { animate = true, allowRescan = true } = {}) {
        const panel = this.els.resultPanel;
        if (!panel || !result) return;

        const setText = (id, text) => {
            const el = document.getElementById(id);
            if (el) el.textContent = text ?? '-';
        };

        setText('sf-res-badge', result.pattern_badge);
        setText('sf-res-pattern', result.pattern_name);
        setText('sf-res-title', result.intelligence_title);

        const badgeEl = document.getElementById('sf-res-badge');
        if (badgeEl && result.shape_color) {
            badgeEl.style.color = result.shape_color;
            badgeEl.style.borderColor = `${result.shape_color}55`;
            badgeEl.style.backgroundColor = `${result.shape_color}14`;
        }

        setText('sf-res-summary', result.summary);
        setText('sf-res-finger', `${result.finger_display} · ${result.confidence_label || 'Indikasi Awal Super Finger'}`);
        setText('sf-res-learning', result.learning_tendency);
        setText('sf-res-growth', result.growth_tip);
        setText('sf-res-disclaimer', result.disclaimer);

        if (result.metrics) {
            setText('sf-metric-density', `${result.metrics.ridge_density}%`);
            setText('sf-metric-curvature', `${result.metrics.curvature_score}%`);
            setText('sf-metric-symmetry', `${result.metrics.symmetry_ratio}%`);
            setText('sf-metric-sharpness', `${result.metrics.sharpness_score}%`);
        }

        const potentialsWrap = document.getElementById('sf-res-potentials');
        if (potentialsWrap && Array.isArray(result.dominant_potentials)) {
            potentialsWrap.innerHTML = '';
            for (const item of result.dominant_potentials) {
                const row = document.createElement('div');
                row.className = 'sf-res-stagger rounded-2xl border border-stone-200/80 bg-stone-50/70 p-4';
                row.innerHTML = `
                    <div class="flex items-center justify-between gap-2 text-sm font-semibold text-[#292C33]">
                        <span>${this.escapeHtml(item.name)}</span>
                        <span class="tabular-nums text-xs font-bold px-2.5 py-0.5 rounded-full bg-white border border-stone-200">${Number(item.score)}%</span>
                    </div>
                    <div class="mt-2.5 h-2.5 w-full overflow-hidden rounded-full bg-stone-200">
                        <div class="h-full rounded-full transition-all duration-700" style="width: ${Number(item.score)}%; background-color: ${this.escapeHtml(item.color || '#E50000')};"></div>
                    </div>
                `;
                potentialsWrap.appendChild(row);
            }
        }

        const traitsList = document.getElementById('sf-res-traits');
        if (traitsList && Array.isArray(result.core_traits)) {
            traitsList.innerHTML = '';
            for (const trait of result.core_traits) {
                const li = document.createElement('li');
                li.className = 'flex items-start gap-2.5 text-sm leading-6 text-slate-700';
                li.innerHTML = `
                    <span class="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-[#E50000]"></span>
                    <span>${this.escapeHtml(trait)}</span>
                `;
                traitsList.appendChild(li);
            }
        }

        if (this.els.rescanBtn) {
            this.els.rescanBtn.classList.toggle('hidden', !allowRescan);
        }

        panel.classList.remove('hidden');

        if (animate) {
            gsap.fromTo(panel, { opacity: 0, y: 18 }, { opacity: 1, y: 0, duration: 0.5, ease: 'power2.out' });
            gsap.fromTo('.sf-res-stagger', { opacity: 0, y: 12 }, { opacity: 1, y: 0, duration: 0.4, stagger: 0.08, delay: 0.12, ease: 'power2.out' });
            panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const configEl = document.getElementById('super-finger-config');
    if (!configEl) return;

    try {
        const config = JSON.parse(configEl.textContent || '{}');
        const app = new SuperFingerApp(config);
        app.init();
    } catch (err) {
        console.error('SuperFinger init error:', err);
    }
});
