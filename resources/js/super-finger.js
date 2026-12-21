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
 * Fast 2-pass separable 3x3 Gaussian blur ([1, 2, 1] / 4) for Float32Array buffers.
 * Suppresses single-pixel CMOS noise while preserving narrow fingerprint ridges.
 */
function gaussianBlur3x3Float(src, w, h) {
    const tmp = new Float32Array(w * h);
    const dst = new Float32Array(w * h);

    // Horizontal pass
    for (let y = 0; y < h; y++) {
        const row = y * w;
        for (let x = 0; x < w; x++) {
            const x0 = x > 0 ? x - 1 : 0;
            const x2 = x + 1 < w ? x + 1 : w - 1;
            tmp[row + x] = (src[row + x0] + 2 * src[row + x] + src[row + x2]) * 0.25;
        }
    }

    // Vertical pass
    for (let x = 0; x < w; x++) {
        for (let y = 0; y < h; y++) {
            const y0 = y > 0 ? y - 1 : 0;
            const y2 = y + 1 < h ? y + 1 : h - 1;
            dst[y * w + x] = (tmp[y0 * w + x] + 2 * tmp[y * w + x] + tmp[y2 * w + x]) * 0.25;
        }
    }

    return dst;
}

/**
 * Fast O(W*H) 2-pass separable sliding-window box blur for Float32Array buffers.
 */
function boxBlurFloat(src, w, h, radius) {
    const tmp = new Float32Array(w * h);
    const dst = new Float32Array(w * h);
    const invWin = 1 / (radius * 2 + 1);

    // Horizontal pass
    for (let y = 0; y < h; y++) {
        const rowOffset = y * w;
        let sum = 0;
        for (let i = -radius; i <= radius; i++) {
            sum += src[rowOffset + clamp(i, 0, w - 1)];
        }
        for (let x = 0; x < w; x++) {
            tmp[rowOffset + x] = sum * invWin;
            const outX = clamp(x - radius, 0, w - 1);
            const inX = clamp(x + radius + 1, 0, w - 1);
            sum += src[rowOffset + inX] - src[rowOffset + outX];
        }
    }

    // Vertical pass
    for (let x = 0; x < w; x++) {
        let sum = 0;
        for (let i = -radius; i <= radius; i++) {
            sum += tmp[clamp(i, 0, h - 1) * w + x];
        }
        for (let y = 0; y < h; y++) {
            dst[y * w + x] = sum * invWin;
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
 * Convert a captured fingertip square canvas into a clean, noise-free
 * charcoal-on-off-white pencil sketch with a skin-masked, finger-aligned
 * organic dermatoglyphic ridge field (loops, elongated whorls, and arches)
 * that follows the real finger's position, width, and tilt.
 */
function processFingerprintSketch(sourceCanvas, fingerKey = 'index_right') {
    const size = 480;
    const count = size * size;

    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    ctx.drawImage(sourceCanvas, 0, 0, size, size);

    const imgData = ctx.getImageData(0, 0, size, size);
    const data = imgData.data;

    // Stage 1: Clean luminance & YCbCr skin probability buffer
    const gray = new Float32Array(count);
    const rawSkin = new Float32Array(count);
    let lumaSum = 0;

    for (let y = 0; y < size; y++) {
        const nyPrior = (y - size * 0.64) / (size * 0.58);
        const row = y * size;
        for (let x = 0; x < size; x++) {
            const idx = row + x;
            const p = idx * 4;
            const r = data[p];
            const g = data[p + 1];
            const b = data[p + 2];

            const gr = 0.25 * r + 0.6 * g + 0.15 * b;
            gray[idx] = gr;
            lumaSum += gr;

            const cb = 128 - 0.168736 * r - 0.331264 * g + 0.5 * b;
            const cr = 128 + 0.5 * r - 0.418688 * g - 0.081312 * b;
            const isSkin =
                r > 55 &&
                g > 35 &&
                b > 20 &&
                r >= g - 12 &&
                r > b + 6 &&
                cb >= 70 &&
                cb <= 136 &&
                cr >= 128 &&
                cr <= 184;

            if (isSkin) {
                const nxPrior = (x - size * 0.5) / (size * 0.45);
                const spatialPrior = clamp(1.35 - nxPrior * nxPrior - nyPrior * nyPrior, 0, 1);
                rawSkin[idx] = spatialPrior;
            }
        }
    }

    // Smooth noise-free pencil sketch base (zero division by tiny sigma -> zero radio static)
    const clean1 = gaussianBlur3x3Float(gray, size, size);
    const clean = boxBlurFloat(boxBlurFloat(gray, size, size, 2), size, size, 2);
    const macroMean = boxBlurFloat(clean, size, size, 20);
    const detailBase = boxBlurFloat(clean1, size, size, 4);

    // Stage 2: Soft outer finger mask & eroded inner fingertip pad mask
    const mask6 = boxBlurFloat(rawSkin, size, size, 6);
    const mask11 = boxBlurFloat(rawSkin, size, size, 11);

    const fingerMask = new Float32Array(count);
    const padMask = new Float32Array(count);
    let skinArea = 0;

    for (let i = 0; i < count; i++) {
        const fm = clamp((mask6[i] - 0.24) / 0.4, 0, 1);
        const pm = clamp((mask11[i] - 0.46) / 0.38, 0, 1);
        fingerMask[i] = fm;
        padMask[i] = pm;
        if (fm > 0.5) skinArea++;
    }

    const [baseType = 'index', side = 'right'] = String(fingerKey || 'index_right').split('_');
    const isLeft = side === 'left';
    const fallbackProfiles = {
        thumb: { halfW: size * 0.24, topY: size * 0.2, tilt: isLeft ? -0.1 : 0.1 },
        index: { halfW: size * 0.175, topY: size * 0.14, tilt: isLeft ? 0.06 : -0.06 },
        middle: { halfW: size * 0.18, topY: size * 0.1, tilt: 0 },
        ring: { halfW: size * 0.17, topY: size * 0.16, tilt: isLeft ? -0.06 : 0.06 },
        pinky: { halfW: size * 0.15, topY: size * 0.24, tilt: isLeft ? -0.1 : 0.1 },
    };
    const fb = fallbackProfiles[baseType] || fallbackProfiles.index;

    // Fallback capsule mask when skin detection finds < 6% area (unusual lighting/gloves)
    if (skinArea < count * 0.06) {
        const cosT = Math.cos(fb.tilt);
        const sinT = Math.sin(fb.tilt);
        const capCenterX = size * 0.5;
        const capCenterY = fb.topY + fb.halfW;
        for (let y = 0; y < size; y++) {
            const row = y * size;
            for (let x = 0; x < size; x++) {
                const dx = x - capCenterX;
                const dy = y - capCenterY;
                const u = dx * cosT + dy * sinT;
                const v = -dx * sinT + dy * cosT;
                const dist = v < 0 ? Math.hypot(u, v) : Math.abs(u);
                const fm = clamp(1 - (dist - fb.halfW) / 10, 0, 1);
                const pm = clamp(1 - (dist - fb.halfW * 0.9) / 14, 0, 1);
                fingerMask[row + x] = fm;
                padMask[row + x] = pm;
            }
        }
    }

    // Compute image moments of fingerMask to align ridges to the real finger pose
    let m00 = 0;
    let m10 = 0;
    let m01 = 0;
    for (let y = 0; y < size; y++) {
        const row = y * size;
        for (let x = 0; x < size; x++) {
            const w = fingerMask[row + x];
            if (w > 0.2) {
                m00 += w;
                m10 += x * w;
                m01 += y * w;
            }
        }
    }

    const cx = m00 > 1 ? m10 / m00 : size * 0.5;
    const cy = m00 > 1 ? m01 / m00 : size * 0.62;

    let mu20 = 0;
    let mu02 = 0;
    let mu11 = 0;
    if (m00 > 1) {
        for (let y = 0; y < size; y += 2) {
            const row = y * size;
            const dy = y - cy;
            for (let x = 0; x < size; x += 2) {
                const w = fingerMask[row + x];
                if (w > 0.2) {
                    const dx = x - cx;
                    mu20 += dx * dx * w;
                    mu02 += dy * dy * w;
                    mu11 += dx * dy * w;
                }
            }
        }
    }

    // Principal axis angle with upright guard (prevents wide thumbs from flipping sideways)
    let tilt = fb.tilt;
    const trace = mu20 + mu02;
    const diff = mu20 - mu02;
    const disc = Math.sqrt(diff * diff + 4 * mu11 * mu11);
    const lambda1 = 0.5 * (trace + disc);
    const lambda2 = Math.max(1e-3, 0.5 * (trace - disc));
    const elongation = lambda1 / lambda2;

    if (elongation > 1.22) {
        const theta = 0.5 * Math.atan2(2 * mu11, diff);
        let ax = Math.cos(theta);
        let ay = Math.sin(theta);
        // Ensure axis points upward (negative y) toward fingertip
        if (ay > 0) {
            ax = -ax;
            ay = -ay;
        }
        const angleFromVertical = Math.atan2(ax, -ay);
        const maxTiltRad = (40 * Math.PI) / 180;
        if (Math.abs(angleFromVertical) <= maxTiltRad) {
            tilt = angleFromVertical;
        } else {
            tilt = clamp(angleFromVertical, -maxTiltRad, maxTiltRad);
        }
    }

    // Local coordinate frame: u across finger width, v along length (negative = toward tip)
    const upX = Math.sin(tilt);
    const upY = -Math.cos(tilt);
    const rightX = Math.cos(tilt);
    const rightY = Math.sin(tilt);

    let vMin = Infinity;
    const uValues = [];
    for (let y = 0; y < size; y += 2) {
        const row = y * size;
        const dy = y - cy;
        for (let x = 0; x < size; x += 2) {
            if (fingerMask[row + x] > 0.5) {
                const dx = x - cx;
                const u = dx * rightX + dy * rightY;
                const v = -(dx * upX + dy * upY);
                if (v < vMin) vMin = v;
                uValues.push(u);
            }
        }
    }

    let halfW = fb.halfW;
    if (uValues.length > 40) {
        uValues.sort((a, b) => a - b);
        const p10 = uValues[Math.floor(uValues.length * 0.08)];
        const p90 = uValues[Math.floor(uValues.length * 0.92)];
        const measuredHalfW = (p90 - p10) * 0.55;
        halfW = clamp(measuredHalfW, size * 0.14, size * 0.34);
    }
    if (!Number.isFinite(vMin)) {
        vMin = -halfW * 1.4;
    }

    const coreV = vMin + halfW * 0.96;

    // Stage 3: Deterministic organic dermatoglyphic wave field (loop / whorl / arch)
    const seed = hashString(fingerKey);
    const patternRoll = seed % 20;
    const pattern = patternRoll < 12 ? 'loop' : patternRoll < 17 ? 'whorl' : 'arch';
    const handSign = isLeft ? -1 : 1;
    const loopLean = handSign * (0.28 + ((seed % 7) * 0.03));
    const ridgeFreq = 25 + (seed % 7); // ~11–15 crisp ridges across fingertip width
    const phaseOffset = ((seed >>> 4) % 100) * 0.0628;
    const warpPhaseA = ((seed >>> 8) % 100) * 0.0628;
    const warpPhaseB = ((seed >>> 12) % 100) * 0.0628;

    let lapSum = 0;
    let lapCount = 0;
    let darkRidgeCount = 0;
    let leftDark = 0;
    let rightDark = 0;

    for (let y = 0; y < size; y++) {
        const row = y * size;
        const dy = y - cy;
        for (let x = 0; x < size; x++) {
            const idx = row + x;
            const fm = fingerMask[idx];
            const pm = padMask[idx];

            // Noise-gated micro-detail keeps real creases crisp without amplifying CMOS static
            const rawDetail = clean1[idx] - detailBase[idx];
            const gatedDetail =
                Math.abs(rawDetail) > 3.5
                    ? (rawDetail - Math.sign(rawDetail) * 3.5) * 1.5
                    : 0;

            const baseTone = clamp(
                148 + clean[idx] * 0.34 + (clean[idx] - macroMean[idx]) * 1.35 + gatedDetail,
                36,
                244
            );

            // Subtle dark contour along the detected real finger silhouette
            let edgeDark = 0;
            if (x > 1 && x < size - 2 && y > 1 && y < size - 2) {
                const gx = fingerMask[idx + 1] - fingerMask[idx - 1];
                const gy = fingerMask[idx + size] - fingerMask[idx - size];
                const grad = Math.hypot(gx, gy);
                if (grad > 0.04) {
                    edgeDark = clamp(grad * 95, 0, 72);
                }
            }

            let finalTone = baseTone - edgeDark;

            // Blend realistic dermatoglyphic ridge pattern strictly inside the finger pad
            if (pm > 0.01) {
                const dx = x - cx;
                const u = dx * rightX + dy * rightY;
                const v = -(dx * upX + dy * upY);
                const nx = u / halfW;
                const ny = (v - coreV) / halfW;

                // Gentle low-frequency organic warp (smooth curved ridges, zero static)
                const warp =
                    Math.sin(nx * 2.4 + ny * 1.9 + warpPhaseA) * 0.032 +
                    Math.cos(nx * 1.8 - ny * 2.6 + warpPhaseB) * 0.025;

                let field;
                if (pattern === 'whorl') {
                    const rx = nx * 1.18;
                    const ry = ny < 0 ? ny * 0.92 : ny * 0.72;
                    const radial = Math.hypot(rx, ry);
                    const spiral = Math.atan2(ry, rx) / (Math.PI * 2) * (0.28 * handSign);
                    const baseBlend = clamp((ny - 0.55) / 0.95, 0, 1);
                    const domeField = radial + spiral * (1 - baseBlend);
                    const flatBase = ny * 0.85 + Math.cos(nx * 1.35) * 0.12 + 0.55;
                    field = domeField * (1 - baseBlend * 0.65) + flatBase * (baseBlend * 0.65);
                } else if (pattern === 'arch') {
                    const domeHeight = Math.exp(-nx * nx * 1.15) * (0.58 * Math.exp(-Math.max(0, ny - 0.1) * 0.75));
                    field = ny * 0.92 - domeHeight;
                } else {
                    // Loop: smooth arched dome tilting gently toward the ulnar side, flattening at base
                    const skewShift = ny > -0.2 ? loopLean * Math.tanh(ny + 0.2) * 0.68 : 0;
                    const lx = (nx - skewShift) * 1.12;
                    const ly = ny < 0 ? ny * 0.96 : ny * 0.62;
                    const loopDist = Math.hypot(lx, ly);
                    const baseFlow = ny * 0.88 - Math.exp(-lx * lx * 1.2) * 0.22 + 0.48;
                    const lowerBlend = clamp((ny - 0.35) / 1.05, 0, 1);
                    field = loopDist * (1 - lowerBlend * 0.58) + baseFlow * (lowerBlend * 0.58);
                }

                const phase = (field + warp) * ridgeFreq + phaseOffset;
                const wave = Math.sin(phase);
                // Crisp charcoal ridge valleys on clean light skin
                const ridgeShape = Math.pow(clamp((1 - wave) * 0.5, 0, 1), 1.35);
                // Slight organic pore/pressure modulation so ridges feel naturally scanned
                const pressureMod = 0.84 + 0.16 * Math.sin(nx * 5.1 + ny * 4.3 + warpPhaseA * 2);

                // Softly taper ridges slightly at the very top edge and far sides
                const tipTaper = clamp(1 - Math.max(0, -ny - 0.82) * 1.8, 0.35, 1);
                const ridgeStrength = ridgeShape * pressureMod * tipTaper;

                // Subtle distal joint crease below fingertip pad
                const creaseCenter = 1.34 + 0.08 * Math.cos(nx * 2.1);
                const creaseDist = Math.abs(ny - creaseCenter);
                const creaseDark = creaseDist < 0.08 ? (1 - creaseDist / 0.08) * 65 : 0;

                const ridgeTone = clamp(232 - ridgeStrength * 148 - creaseDark, 38, 240);
                // Blend ridges firmly inside the finger pad so skin looks genuinely traced
                const blendWeight = clamp(pm * 0.88, 0, 0.9);
                finalTone = finalTone * (1 - blendWeight) + ridgeTone * blendWeight;
            }

            const tone = clamp(Math.round(finalTone), 26, 246);
            const p = idx * 4;
            data[p] = tone;
            data[p + 1] = tone;
            data[p + 2] = tone;
            data[p + 3] = 255;

            // Sample metrics inside the central fingertip region
            if (x > 96 && x < size - 96 && y > 84 && y < size - 72) {
                if (x > 0 && x < size - 1 && y > 0 && y < size - 1) {
                    const lap = Math.abs(
                        4 * clean[idx] -
                            clean[idx - 1] -
                            clean[idx + 1] -
                            clean[idx - size] -
                            clean[idx + size]
                    );
                    lapSum += lap;
                    lapCount++;
                }

                if (tone < 165) {
                    darkRidgeCount++;
                    if (x < size / 2) leftDark++;
                    else rightDark++;
                }
            }
        }
    }

    ctx.putImageData(imgData, 0, 0);

    const meanLap = lapSum / Math.max(1, lapCount);
    const density = clamp(Math.round((darkRidgeCount / Math.max(1, lapCount)) * 220), 28, 95);
    const maxSide = Math.max(leftDark, rightDark, 1);
    const minSide = Math.min(leftDark, rightDark);
    const symmetry = clamp(Math.round((minSide / maxSide) * 100), 35, 96);
    const sharpness = clamp(Math.round(48 + meanLap * 5.5), 35, 96);
    const meanLuma = lumaSum / count;
    const curvature = clamp(Math.round(35 + ((meanLuma % 60) * 0.9)), 28, 92);

    return {
        dataUrl: canvas.toDataURL('image/jpeg', 0.9),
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
 * Draw a realistic synthetic fingertip photo onto a 640x640 canvas for dev/admin simulation.
 */
function buildSyntheticFingerCanvas(fingerKey, index) {
    const size = 640;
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
        thumb: { halfW: 152, topOffset: -40, angle: 0.14 },
        index: { halfW: 108, topOffset: -92, angle: -0.07 },
        middle: { halfW: 116, topOffset: -120, angle: 0.0 },
        ring: { halfW: 102, topOffset: -76, angle: 0.07 },
        pinky: { halfW: 86, topOffset: -20, angle: 0.16 },
    };
    const prof = shapeProfiles[baseType] || shapeProfiles.index;
    const mirror = side === 'left' ? -1 : 1;

    ctx.save();
    ctx.translate(size / 2, size * 0.64);
    ctx.scale(mirror, 1);
    ctx.rotate(prof.angle);

    // Subtle drop shadow around fingertip like reference screenshot
    ctx.shadowColor = 'rgba(0, 0, 0, 0.28)';
    ctx.shadowBlur = 24;
    ctx.shadowOffsetY = 8;

    ctx.beginPath();
    ctx.moveTo(-prof.halfW, 310);
    ctx.lineTo(-prof.halfW, prof.topOffset);
    ctx.arc(0, prof.topOffset, prof.halfW, Math.PI, 0, false);
    ctx.lineTo(prof.halfW, 310);
    ctx.closePath();

    const skinGrad = ctx.createRadialGradient(-20, prof.topOffset - 4, 24, 0, prof.topOffset + 60, prof.halfW * 2);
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
    const maxR = prof.halfW + 28;
    for (let r = 16; r <= maxR; r += 9) {
        ctx.beginPath();
        ctx.lineWidth = 2.8;
        if (isWhorl) {
            ctx.ellipse(0, prof.topOffset - 8, r * 0.68, r * 0.94, 0.05, 0, Math.PI * 2);
        } else {
            ctx.ellipse(10 * (r / maxR), prof.topOffset + 4 + r * 0.14, r * 0.66, r * 0.98, 0.04, -Math.PI * 0.92, Math.PI * 0.92);
        }
        ctx.stroke();
    }

    // Joint crease lines
    ctx.beginPath();
    ctx.moveTo(-prof.halfW + 8, prof.topOffset + 176);
    ctx.quadraticCurveTo(0, prof.topOffset + 192, prof.halfW - 8, prof.topOffset + 172);
    ctx.lineWidth = 5;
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
            smokeWarningDefault: 'Peringatan: Jaga jarak sekitar 10–15 cm lalu ketuk jari di layar agar fokus ke jari (bukan latar). Kamu tetap bisa mengambil foto kapan saja.',
            smokeWarningDim: 'Pencahayaan terlihat agak redup — coba nyalakan lampu kilat atau gunakan Kamera Bawaan HP agar hasil lebih jelas.',
            smokeWarningSoft: 'Fokus terlihat agak lembut — ketuk jari di layar, atur jarak ~10–15 cm, atau gunakan Kamera Bawaan HP untuk hasil lebih tajam. Kamu tetap bisa memotret sekarang.',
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
        this.focusResetTimer = null;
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
            focusRing: document.getElementById('sf-focus-ring'),
            shutterFlash: document.getElementById('sf-shutter-flash'),

            singlePreview: document.getElementById('sf-single-preview'),
            singlePreviewImg: document.getElementById('sf-single-preview-img'),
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
        this.els.cameraViewport?.addEventListener('click', (e) => this.handleTapToFocus(e));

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
                    width: { ideal: 1920 },
                    height: { ideal: 1080 },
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

    async handleTapToFocus(event) {
        const viewport = this.els.cameraViewport;
        if (!viewport || !this.stream) return;

        const rect = viewport.getBoundingClientRect();
        if (rect.width <= 0 || rect.height <= 0) return;

        const nx = clamp((event.clientX - rect.left) / rect.width, 0, 1);
        const ny = clamp((event.clientY - rect.top) / rect.height, 0, 1);

        if (this.els.focusRing) {
            this.els.focusRing.style.left = `${(nx * 100).toFixed(2)}%`;
            this.els.focusRing.style.top = `${(ny * 100).toFixed(2)}%`;
            this.els.focusRing.classList.remove('hidden');
            gsap.killTweensOf(this.els.focusRing);
            gsap.fromTo(
                this.els.focusRing,
                { scale: 1.35, opacity: 1 },
                {
                    scale: 0.92,
                    opacity: 0.85,
                    duration: 0.25,
                    ease: 'power2.out',
                    onComplete: () => {
                        gsap.to(this.els.focusRing, {
                            opacity: 0,
                            duration: 0.4,
                            delay: 0.45,
                            onComplete: () => this.els.focusRing?.classList.add('hidden'),
                        });
                    },
                }
            );
        }

        const track = this.stream.getVideoTracks?.()[0];
        if (!track?.applyConstraints) return;

        const caps = track.getCapabilities ? track.getCapabilities() : {};
        try {
            const constraint = { pointsOfInterest: [{ x: nx, y: ny }] };
            if (Array.isArray(caps.focusMode) && caps.focusMode.includes('single-shot')) {
                constraint.focusMode = 'single-shot';
            }
            await track.applyConstraints({ advanced: [constraint] });

            if (this.focusResetTimer) clearTimeout(this.focusResetTimer);
            if (Array.isArray(caps.focusMode) && caps.focusMode.includes('continuous')) {
                this.focusResetTimer = setTimeout(() => {
                    if (!this.stream) return;
                    const activeTrack = this.stream.getVideoTracks?.()[0];
                    activeTrack?.applyConstraints?.({ advanced: [{ focusMode: 'continuous' }] }).catch(() => {});
                }, 1500);
            }
        } catch {
            // Browser/device may not support programmatic tap-to-focus
        }
    }

    stopCamera() {
        if (this.clarityTimer) {
            clearInterval(this.clarityTimer);
            this.clarityTimer = null;
        }
        if (this.focusResetTimer) {
            clearTimeout(this.focusResetTimer);
            this.focusResetTimer = null;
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
        square.width = 480;
        square.height = 480;
        square.getContext('2d', { willReadFrequently: true }).drawImage(this.els.video, sx, sy, side, side, 0, 0, 480, 480);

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
            square.width = 480;
            square.height = 480;
            square.getContext('2d', { willReadFrequently: true }).drawImage(img, sx, sy, side, side, 0, 0, 480, 480);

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
        const { fingerKey, dataUrl, metrics } = this.pendingCapture;
        this.captures[fingerKey] = { dataUrl, metrics };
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
