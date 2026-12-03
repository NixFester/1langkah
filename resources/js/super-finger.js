import { FilesetResolver, HandLandmarker } from '@mediapipe/tasks-vision';
import gsap from 'gsap';
import QRCode from 'qrcode';

const FALLBACK_BYTES = {
    model: 7819105,
    wasm: 14665716,
    opencv: 13298869,
};

const FINGERTIP_MAP = {
    thumb_right: 4,
    thumb_left: 4,
    index_right: 8,
    index_left: 8,
    middle_right: 12,
    middle_left: 12,
};

function isPhoneDevice() {
    const ua = navigator.userAgent || '';
    const isMobileUa = /Android|iPhone|iPod|Mobile/i.test(ua) && !/iPad/i.test(ua);
    const hasTouch = navigator.maxTouchPoints > 0 || 'ontouchstart' in window;
    const minViewport = Math.min(window.screen.width || window.innerWidth, window.innerWidth);
    return isMobileUa && hasTouch && minViewport <= 1024;
}

function formatMb(bytes) {
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

async function fetchWithProgress(url, fallbackTotal, onProgress) {
    const response = await fetch(url, { cache: 'force-cache' });
    if (!response.ok) {
        throw new Error(`Gagal mengunduh aset (${response.status})`);
    }

    const headerLen = Number(response.headers.get('content-length') || 0);
    const total = headerLen > 0 ? headerLen : fallbackTotal;

    if (!response.body || typeof response.body.getReader !== 'function') {
        const buf = await response.arrayBuffer();
        onProgress(buf.byteLength, Math.max(total, buf.byteLength));
        return new Uint8Array(buf);
    }

    const reader = response.body.getReader();
    const chunks = [];
    let received = 0;

    while (true) {
        const { done, value } = await reader.read();
        if (done) break;
        if (value) {
            chunks.push(value);
            received += value.byteLength;
            onProgress(received, Math.max(total, received));
        }
    }

    const merged = new Uint8Array(received);
    let offset = 0;
    for (const chunk of chunks) {
        merged.set(chunk, offset);
        offset += chunk.byteLength;
    }
    onProgress(received, Math.max(total, received));
    return merged;
}

async function resolveOpenCvRuntime(scriptBytes) {
    if (window.cv && window.cv.Mat) {
        return window.cv;
    }

    if (window.cv instanceof Promise) {
        window.cv = await window.cv;
        return window.cv;
    }

    const blob = new Blob([scriptBytes], { type: 'application/javascript' });
    const blobUrl = URL.createObjectURL(blob);

    try {
        await new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = blobUrl;
            script.async = true;
            script.onload = () => resolve();
            script.onerror = () => reject(new Error('Gagal memuat OpenCV.js'));
            document.head.appendChild(script);
        });
    } finally {
        URL.revokeObjectURL(blobUrl);
    }

    let cvCandidate = window.cv;
    if (cvCandidate instanceof Promise) {
        cvCandidate = await cvCandidate;
        window.cv = cvCandidate;
        return cvCandidate;
    }

    if (cvCandidate && cvCandidate.Mat) {
        return cvCandidate;
    }

    await new Promise((resolve, reject) => {
        const timeout = setTimeout(() => reject(new Error('Waktu inisialisasi OpenCV habis.')), 15000);
        if (!window.cv) {
            clearTimeout(timeout);
            reject(new Error('OpenCV runtime tidak ditemukan.'));
            return;
        }
        window.cv.onRuntimeInitialized = () => {
            clearTimeout(timeout);
            resolve();
        };
    });

    return window.cv;
}

class SuperFingerApp {
    constructor(config) {
        this.config = config;
        this.selectedFinger = 'index_right';
        this.enginesLoaded = false;
        this.handLandmarker = null;
        this.cv = null;
        this.stream = null;
        this.torchOn = false;
        this.detectLoopId = null;
        this.lastDetectAt = 0;
        this.lastVideoTs = 0;
        this.lastTipNorm = null;
        this.lastDetectedTip = null;
        this.lastDetectedLandmarks = null;
        this.steadyFrames = 0;
        this.isCapturing = false;
        this.currentMode = 'VIDEO';
        this.mobileInitialized = false;
        this.detectErrorCount = 0;
        this.modelBytesCopy = null;
        this.wasmVision = null;

        this.els = {
            desktopGate: document.getElementById('sf-desktop-gate'),
            desktopQrCanvas: document.getElementById('sf-desktop-qr-canvas'),
            copyLinkBtn: document.getElementById('sf-copy-mobile-link'),
            copyFeedback: document.getElementById('sf-copy-feedback'),
            localBypassBtn: document.getElementById('sf-local-bypass-phone-btn'),

            mobileShell: document.getElementById('sf-mobile-shell'),
            mobileStart: document.getElementById('sf-mobile-start'),
            startDownloadBtn: document.getElementById('sf-start-download-btn'),
            fingerBtns: document.querySelectorAll('[data-finger-choice]'),

            loadingPanel: document.getElementById('sf-loading-panel'),
            loadingBar: document.getElementById('sf-loading-bar'),
            loadingPercent: document.getElementById('sf-loading-percent'),
            loadingBytes: document.getElementById('sf-loading-bytes'),
            loadingStage: document.getElementById('sf-loading-stage'),
            loadingErrorBox: document.getElementById('sf-loading-error'),
            loadingErrorText: document.getElementById('sf-loading-error-text'),
            retryLoadBtn: document.getElementById('sf-retry-load-btn'),

            cameraPanel: document.getElementById('sf-camera-panel'),
            cameraViewport: document.getElementById('sf-camera-viewport'),
            video: document.getElementById('sf-video'),
            hudCanvas: document.getElementById('sf-hud-canvas'),
            ovalGuide: document.getElementById('sf-oval-guide'),
            cameraStatusHint: document.getElementById('sf-camera-hint'),
            pillFinger: document.getElementById('sf-pill-finger'),
            pillExtended: document.getElementById('sf-pill-extended'),
            pillGuide: document.getElementById('sf-pill-guide'),
            pillLight: document.getElementById('sf-pill-light'),
            lockRingCircle: document.getElementById('sf-lock-ring-progress'),
            captureBtn: document.getElementById('sf-manual-capture-btn'),
            torchBtn: document.getElementById('sf-torch-btn'),
            fileFallbackInput: document.getElementById('sf-file-fallback'),
            fileFallbackLabel: document.getElementById('sf-file-fallback-label'),
            localSimulateBtn: document.getElementById('sf-local-simulate-finger-btn'),
            cameraFallbackBanner: document.getElementById('sf-camera-fallback-banner'),
            cameraFallbackMsg: document.getElementById('sf-camera-fallback-msg'),
            selectedFingerBadge: document.getElementById('sf-selected-finger-badge'),

            scanStage: document.getElementById('sf-scan-stage'),
            capturedCanvas: document.getElementById('sf-captured-canvas'),
            creviceOverlayWrap: document.getElementById('sf-crevice-overlay-wrap'),
            creviceCanvas: document.getElementById('sf-crevice-canvas'),
            nodesSvg: document.getElementById('sf-nodes-svg'),
            laserBar: document.getElementById('sf-laser-bar'),
            scanStepLabel: document.getElementById('sf-scan-step-label'),
            scanProgressBar: document.getElementById('sf-scan-progress-bar'),
            scanPercentLabel: document.getElementById('sf-scan-percent-label'),
            scanRetakeBtn: document.getElementById('sf-scan-retake-btn'),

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
                color: {
                    dark: '#111827',
                    light: '#FFFFFF',
                },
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

        if (this.mobileInitialized) {
            return;
        }
        this.mobileInitialized = true;

        this.els.fingerBtns.forEach((btn) => {
            btn.addEventListener('click', () => {
                this.selectedFinger = btn.getAttribute('data-finger-choice') || 'index_right';
                this.els.fingerBtns.forEach((other) => {
                    const active = other === btn;
                    other.classList.toggle('border-[#E50000]', active);
                    other.classList.toggle('bg-red-50', active);
                    other.classList.toggle('text-[#B91C1C]', active);
                    other.classList.toggle('border-stone-200', !active);
                    other.classList.toggle('bg-white', !active);
                    other.classList.toggle('text-slate-700', !active);
                });
                if (this.els.selectedFingerBadge) {
                    this.els.selectedFingerBadge.textContent = btn.textContent?.trim() || 'Telunjuk Kanan';
                }
            });
        });

        this.els.startDownloadBtn?.addEventListener('click', () => this.startEngineAndCamera());
        this.els.retryLoadBtn?.addEventListener('click', () => this.startEngineAndCamera());

        this.els.captureBtn?.addEventListener('click', () => {
            if (!this.isCapturing) {
                this.captureFromVideo(this.lastDetectedTip);
            }
        });

        this.els.torchBtn?.addEventListener('click', () => this.toggleTorch());

        this.els.fileFallbackInput?.addEventListener('change', (e) => {
            const file = e.target.files?.[0];
            e.target.value = '';
            if (file) {
                this.handleUploadedPhoto(file);
            }
        });

        if (this.canBypassPhoneGate() && this.els.localSimulateBtn) {
            this.els.localSimulateBtn.addEventListener('click', () => {
                if (!this.isCapturing) {
                    this.simulateLocalFingerCapture();
                }
            });
        }

        this.els.scanRetakeBtn?.addEventListener('click', () => {
            this.resetToCamera();
        });

        this.els.rescanBtn?.addEventListener('click', () => {
            this.els.resultPanel?.classList.add('hidden');
            this.els.mobileStart?.classList.remove('hidden');
            this.els.mobileStart?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });

        if (this.config.existingResult) {
            this.renderResult(this.config.existingResult, { animate: false, allowRescan: true });
        }
    }

    async startEngineAndCamera() {
        this.els.mobileStart?.classList.add('hidden');
        this.els.resultPanel?.classList.add('hidden');
        this.els.loadingErrorBox?.classList.add('hidden');
        this.els.loadingPanel?.classList.remove('hidden');

        try {
            if (!this.enginesLoaded) {
                await this.loadVisionEngines();
            }
            this.els.loadingPanel?.classList.add('hidden');
            await this.openCamera();
        } catch (err) {
            if (this.els.loadingErrorBox && this.els.loadingErrorText) {
                this.els.loadingErrorText.textContent =
                    err?.message || 'Gagal menyiapkan modul pemindai. Periksa koneksi internet kamu lalu coba lagi.';
                this.els.loadingErrorBox.classList.remove('hidden');
            }
        }
    }

    async loadVisionEngines() {
        const progressState = {
            model: { loaded: 0, total: FALLBACK_BYTES.model },
            wasm: { loaded: 0, total: FALLBACK_BYTES.wasm },
            opencv: { loaded: 0, total: FALLBACK_BYTES.opencv },
        };

        const updateUi = (stageLabel) => {
            const totalBytes = progressState.model.total + progressState.wasm.total + progressState.opencv.total;
            const loadedBytes = progressState.model.loaded + progressState.wasm.loaded + progressState.opencv.loaded;
            const pct = Math.min(96, Math.round((loadedBytes / Math.max(1, totalBytes)) * 96));

            if (this.els.loadingBar) this.els.loadingBar.style.width = `${pct}%`;
            if (this.els.loadingPercent) this.els.loadingPercent.textContent = `${pct}%`;
            if (this.els.loadingBytes) {
                this.els.loadingBytes.textContent = `${formatMb(loadedBytes)} / ${formatMb(totalBytes)}`;
            }
            if (this.els.loadingStage && stageLabel) {
                this.els.loadingStage.textContent = stageLabel;
            }
        };

        updateUi('Mengunduh model deteksi jari (MediaPipe Hand Landmarker)...');
        const modelBytes = await fetchWithProgress(
            this.config.vendorPaths.handModel,
            FALLBACK_BYTES.model,
            (loaded, total) => {
                progressState.model = { loaded, total };
                updateUi('Mengunduh model deteksi jari...');
            }
        );

        updateUi('Mengunduh mesin WebAssembly visi komputer...');
        await fetchWithProgress(
            this.config.vendorPaths.mediapipeWasmBinary,
            FALLBACK_BYTES.wasm,
            (loaded, total) => {
                progressState.wasm = { loaded, total };
                updateUi('Mengunduh mesin WebAssembly...');
            }
        );

        updateUi('Mengunduh modul ekstraksi alur kulit (OpenCV.js)...');
        const opencvBytes = await fetchWithProgress(
            this.config.vendorPaths.opencvJs,
            FALLBACK_BYTES.opencv,
            (loaded, total) => {
                progressState.opencv = { loaded, total };
                updateUi('Mengunduh modul ekstraksi alur kulit...');
            }
        );

        if (this.els.loadingStage) {
            this.els.loadingStage.textContent = 'Menginisialisasi runtime pemindai...';
        }
        if (this.els.loadingBar) this.els.loadingBar.style.width = '98%';
        if (this.els.loadingPercent) this.els.loadingPercent.textContent = '98%';

        const vision = await FilesetResolver.forVisionTasks(this.config.vendorPaths.mediapipeWasmDir);
        this.wasmVision = vision;
        this.modelBytesCopy = modelBytes.slice();

        this.handLandmarker = await HandLandmarker.createFromOptions(vision, {
            baseOptions: {
                modelAssetBuffer: this.modelBytesCopy.slice(),
                delegate: 'CPU',
            },
            runningMode: 'VIDEO',
            numHands: 1,
            minHandDetectionConfidence: 0.35,
            minHandPresenceConfidence: 0.35,
            minTrackingConfidence: 0.35,
        });
        this.currentMode = 'VIDEO';

        this.cv = await resolveOpenCvRuntime(opencvBytes);

        if (this.els.loadingBar) this.els.loadingBar.style.width = '100%';
        if (this.els.loadingPercent) this.els.loadingPercent.textContent = '100%';
        if (this.els.loadingStage) this.els.loadingStage.textContent = 'Sistem pemindai siap digunakan!';

        this.enginesLoaded = true;
    }

    async openCamera() {
        this.stopCamera();
        this.isCapturing = false;
        this.steadyFrames = 0;
        this.lastTipNorm = null;
        this.setLockProgress(0);
        this.els.cameraPanel?.classList.remove('hidden');
        this.els.cameraViewport?.classList.remove('hidden');
        this.els.captureBtn?.classList.remove('hidden');
        if (this.els.fileFallbackLabel) {
            this.els.fileFallbackLabel.className =
                'inline-flex min-h-12 cursor-pointer items-center justify-center rounded-xl border border-white/20 bg-white/10 px-4 py-3 text-xs font-semibold text-white hover:bg-white/20';
        }
        this.els.scanStage?.classList.add('hidden');
        this.els.cameraFallbackBanner?.classList.add('hidden');

        if (!window.isSecureContext) {
            this.showCameraFallback(
                'Akses kamera langsung membutuhkan HTTPS (saat ini halaman dibuka via HTTP). Tekan tombol "Ambil Foto Manual" di bawah untuk memotret jari langsung dari kamera HP, atau buka situs melalui alamat HTTPS.',
                { hideLiveViewport: true }
            );
            return;
        }

        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            this.showCameraFallback(
                'Browser ini (atau browser dalam aplikasi) membatasi akses kamera langsung. Buka di Chrome/Safari atau tekan "Ambil Foto Manual" di bawah.',
                { hideLiveViewport: true }
            );
            return;
        }

        try {
            this.stream = await navigator.mediaDevices.getUserMedia({
                video: {
                    facingMode: { ideal: 'environment' },
                    width: { ideal: 1280 },
                    height: { ideal: 720 },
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
            if (caps.zoom && typeof caps.zoom.max === 'number' && typeof caps.zoom.min === 'number' && caps.zoom.max > caps.zoom.min) {
                const targetZoom = Math.min(caps.zoom.max, Math.max(caps.zoom.min, 1.6));
                advanced.push({ zoom: targetZoom });
            }
            if (advanced.length > 0 && track?.applyConstraints) {
                try {
                    await track.applyConstraints({ advanced });
                } catch {
                    // Optional camera autofocus/zoom constraints are best-effort
                }
            }

            if (caps && caps.torch) {
                this.els.torchBtn?.classList.remove('hidden');
            } else {
                this.els.torchBtn?.classList.add('hidden');
            }

            await this.ensureLandmarkerMode('VIDEO');
            this.startDetectionLoop();
        } catch (err) {
            this.showCameraFallback(
                'Izin kamera ditolak atau tidak tersedia. Kamu tetap bisa memindai dengan mengambil foto jari menggunakan tombol di bawah.'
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
                    'inline-flex min-h-12 flex-1 cursor-pointer items-center justify-center rounded-xl bg-[#E50000] px-5 py-3 text-sm font-semibold text-white transition hover:bg-red-700';
            }
        }
    }

    async ensureLandmarkerMode(mode) {
        if (this.handLandmarker && this.currentMode !== mode) {
            await this.handLandmarker.setOptions({ runningMode: mode });
            this.currentMode = mode;
        }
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
        if (this.detectLoopId) {
            cancelAnimationFrame(this.detectLoopId);
            this.detectLoopId = null;
        }
        if (this.stream) {
            this.stream.getTracks().forEach((t) => t.stop());
            this.stream = null;
        }
        this.torchOn = false;
    }

    mapLandmarkToViewport(lm) {
        const video = this.els.video;
        const viewport = this.els.cameraViewport;
        const cw = viewport?.clientWidth || 320;
        const ch = viewport?.clientHeight || 426;
        const vw = video?.videoWidth || cw;
        const vh = video?.videoHeight || ch;

        const scale = Math.max(cw / vw, ch / vh);
        const dispW = vw * scale;
        const dispH = vh * scale;
        const offsetX = (cw - dispW) / 2;
        const offsetY = (ch - dispH) / 2;

        const px = lm.x * dispW + offsetX;
        const py = lm.y * dispH + offsetY;

        return {
            px,
            py,
            vx: px / cw,
            vy: py / ch,
            cw,
            ch,
        };
    }

    isFingerExtended(lm, fingerKey) {
        const dist = (a, b) => Math.hypot(a.x - b.x, a.y - b.y);
        if (fingerKey.startsWith('thumb_')) {
            return dist(lm[4], lm[17]) > dist(lm[3], lm[17]) * 1.03 && dist(lm[4], lm[0]) > dist(lm[2], lm[0]) * 1.08;
        }
        if (fingerKey.startsWith('middle_')) {
            return dist(lm[12], lm[0]) > dist(lm[10], lm[0]) * 1.08 && dist(lm[12], lm[9]) > dist(lm[10], lm[9]) * 1.2;
        }
        return dist(lm[8], lm[0]) > dist(lm[6], lm[0]) * 1.08 && dist(lm[8], lm[5]) > dist(lm[6], lm[5]) * 1.2;
    }

    validateHandDetection(result, { checkGuide = true } = {}) {
        const lm = result?.landmarks?.[0];
        if (!lm || lm.length < 21) {
            return {
                valid: false,
                reason: 'no_hand',
                fingerDetected: false,
                fingerExtended: false,
                insideGuide: false,
                tip: null,
                tipViewport: null,
            };
        }

        const preferredKey = this.selectedFinger || 'index_right';
        let activeKey = preferredKey;
        let fingerExtended = this.isFingerExtended(lm, preferredKey);

        if (!fingerExtended) {
            const fallbackCandidates = [
                { key: 'index_right', idx: 8 },
                { key: 'thumb_right', idx: 4 },
                { key: 'middle_right', idx: 12 },
            ];
            let bestDist = Infinity;
            for (const cand of fallbackCandidates) {
                if (this.isFingerExtended(lm, cand.key)) {
                    const mapped = checkGuide ? this.mapLandmarkToViewport(lm[cand.idx]) : { vx: lm[cand.idx].x, vy: lm[cand.idx].y };
                    const centerDist = Math.hypot(mapped.vx - 0.5, mapped.vy - 0.46);
                    if (centerDist < bestDist) {
                        bestDist = centerDist;
                        activeKey = cand.key;
                        fingerExtended = true;
                    }
                }
            }
        }

        const tipIdx = FINGERTIP_MAP[activeKey] || 8;
        const tip = lm[tipIdx] || lm[8];
        const tipViewport = checkGuide ? this.mapLandmarkToViewport(tip) : { vx: tip.x, vy: tip.y, px: tip.x, py: tip.y };
        const insideGuide = !checkGuide || (Math.abs(tipViewport.vx - 0.5) <= 0.32 && Math.abs(tipViewport.vy - 0.48) <= 0.34);

        let reason = 'ok';
        if (!fingerExtended) {
            reason = 'curled_finger';
        } else if (!insideGuide) {
            reason = 'outside_guide';
        }

        return {
            valid: fingerExtended && insideGuide,
            reason,
            fingerDetected: true,
            fingerExtended,
            insideGuide,
            tip,
            tipViewport,
        };
    }

    drawLiveHud(landmarks, validation) {
        const canvas = this.els.hudCanvas;
        const viewport = this.els.cameraViewport;
        if (!canvas || !viewport) return;

        const cw = viewport.clientWidth || 320;
        const ch = viewport.clientHeight || 426;
        if (canvas.width !== cw || canvas.height !== ch) {
            canvas.width = cw;
            canvas.height = ch;
        }

        const ctx = canvas.getContext('2d');
        if (!ctx) return;
        ctx.clearRect(0, 0, cw, ch);

        if (this.els.ovalGuide) {
            this.els.ovalGuide.setAttribute('stroke', validation.valid ? '#34D399' : 'rgba(255,255,255,0.42)');
        }

        if (!landmarks || landmarks.length < 21) {
            return;
        }

        const pts = landmarks.map((lm) => this.mapLandmarkToViewport(lm));
        const connections = HandLandmarker.HAND_CONNECTIONS || [];

        ctx.save();
        ctx.lineWidth = 1.6;
        ctx.strokeStyle = validation.valid ? 'rgba(52, 211, 153, 0.55)' : 'rgba(56, 239, 245, 0.42)';
        for (const conn of connections) {
            const a = pts[conn.start];
            const b = pts[conn.end];
            if (!a || !b) continue;
            ctx.beginPath();
            ctx.moveTo(a.px, a.py);
            ctx.lineTo(b.px, b.py);
            ctx.stroke();
        }

        for (let i = 0; i < pts.length; i++) {
            ctx.beginPath();
            ctx.arc(pts[i].px, pts[i].py, 2.4, 0, Math.PI * 2);
            ctx.fillStyle = validation.valid ? 'rgba(52, 211, 153, 0.8)' : 'rgba(255, 255, 255, 0.65)';
            ctx.fill();
        }

        if (validation.tipViewport) {
            const { px, py } = validation.tipViewport;
            const reticleColor = validation.valid ? '#34D399' : '#FBBF24';
            ctx.beginPath();
            ctx.arc(px, py, 16, 0, Math.PI * 2);
            ctx.lineWidth = 2.2;
            ctx.strokeStyle = reticleColor;
            ctx.stroke();

            ctx.beginPath();
            ctx.arc(px, py, 4, 0, Math.PI * 2);
            ctx.fillStyle = reticleColor;
            ctx.fill();
        }
        ctx.restore();
    }

    startDetectionLoop() {
        const probeCanvas = document.createElement('canvas');
        probeCanvas.width = 96;
        probeCanvas.height = 128;
        const probeCtx = probeCanvas.getContext('2d', { willReadFrequently: true });
        this.detectErrorCount = 0;

        const step = (now) => {
            if (this.isCapturing || !this.stream || !this.els.video) {
                return;
            }

            if (now - this.lastDetectAt >= 85 && this.els.video.readyState >= 2) {
                this.lastDetectAt = now;

                let validation = {
                    valid: false,
                    reason: 'no_hand',
                    fingerDetected: false,
                    fingerExtended: false,
                    insideGuide: false,
                    tip: null,
                    tipViewport: null,
                };
                let landmarks = null;
                let stable = false;
                let goodLight = false;

                try {
                    const ts = Math.max(this.lastVideoTs + 1, Math.round(now));
                    this.lastVideoTs = ts;
                    const res = this.handLandmarker.detectForVideo(this.els.video, ts);
                    landmarks = res?.landmarks?.[0] || null;
                    validation = this.validateHandDetection(res, { checkGuide: true });
                    this.detectErrorCount = 0;

                    if (validation.valid && this.lastTipNorm) {
                        const delta = Math.hypot(
                            validation.tipViewport.vx - this.lastTipNorm.x,
                            validation.tipViewport.vy - this.lastTipNorm.y
                        );
                        stable = delta < 0.045;
                    }
                    this.lastTipNorm = validation.tipViewport
                        ? { x: validation.tipViewport.vx, y: validation.tipViewport.vy }
                        : null;
                    this.lastDetectedTip = validation.tip || null;
                    this.lastDetectedLandmarks = landmarks;
                } catch (err) {
                    this.lastTipNorm = null;
                    this.lastDetectedTip = null;
                    this.lastDetectedLandmarks = null;
                    this.detectErrorCount += 1;
                    console.warn('MediaPipe detectForVideo error:', err);
                }

                this.drawLiveHud(landmarks, validation);

                if (probeCtx && this.els.video.videoWidth > 0) {
                    const vw = this.els.video.videoWidth;
                    const vh = this.els.video.videoHeight;
                    probeCtx.drawImage(this.els.video, vw * 0.35, vh * 0.25, vw * 0.3, vh * 0.4, 0, 0, 96, 128);
                    const imgData = probeCtx.getImageData(0, 0, 96, 128).data;
                    let lumaSum = 0;
                    for (let i = 0; i < imgData.length; i += 16) {
                        lumaSum += imgData[i] * 0.299 + imgData[i + 1] * 0.587 + imgData[i + 2] * 0.114;
                    }
                    const meanLuma = lumaSum / (imgData.length / 16);
                    goodLight = meanLuma >= 28 && meanLuma <= 245;
                }

                this.updateStatusPills(
                    validation.fingerDetected,
                    validation.fingerExtended,
                    validation.insideGuide,
                    goodLight
                );

                const readyToLock = validation.valid && goodLight;
                if (readyToLock && stable) {
                    this.steadyFrames += 1;
                } else if (readyToLock) {
                    this.steadyFrames = Math.max(0, this.steadyFrames - 1);
                } else {
                    this.steadyFrames = 0;
                }

                const lockPct = Math.min(1, this.steadyFrames / 6);
                this.setLockProgress(lockPct);

                if (this.els.captureBtn) {
                    this.els.captureBtn.disabled = !(validation.fingerDetected && validation.fingerExtended);
                }

                if (this.els.cameraStatusHint) {
                    if (this.detectErrorCount >= 5) {
                        this.els.cameraStatusHint.textContent = 'Pemindai mengalami kendala frame — gunakan tombol "Ambil Foto Manual" di bawah.';
                    } else if (validation.reason === 'no_hand') {
                        this.els.cameraStatusHint.textContent = 'Tampilkan jari bersama sebagian telapak (±12–18 cm dari lensa)';
                    } else if (validation.reason === 'curled_finger') {
                        this.els.cameraStatusHint.textContent = 'Luruskan salah satu jari, jangan mengepal';
                    } else if (validation.reason === 'outside_guide') {
                        this.els.cameraStatusHint.textContent = 'Geser ujung jari agar titik target masuk ke dalam oval';
                    } else if (!goodLight) {
                        this.els.cameraStatusHint.textContent = 'Cari pencahayaan lebih terang atau nyalakan lampu kilat';
                    } else if (this.steadyFrames < 6) {
                        this.els.cameraStatusHint.textContent = 'Terkunci! Tahan sebentar untuk memindai...';
                    }
                }

                if (this.steadyFrames >= 6) {
                    this.captureFromVideo(validation.tip);
                    return;
                }
            }

            this.detectLoopId = requestAnimationFrame(step);
        };

        this.detectLoopId = requestAnimationFrame(step);
    }

    updateStatusPills(fingerOk, extendedOk, guideOk, lightOk) {
        const applyPill = (el, active) => {
            if (!el) return;
            el.classList.toggle('bg-emerald-500/20', active);
            el.classList.toggle('text-emerald-200', active);
            el.classList.toggle('border-emerald-400/50', active);
            el.classList.toggle('bg-white/10', !active);
            el.classList.toggle('text-stone-300', !active);
            el.classList.toggle('border-white/15', !active);
        };

        applyPill(this.els.pillFinger, fingerOk);
        applyPill(this.els.pillExtended, extendedOk);
        applyPill(this.els.pillGuide, guideOk);
        applyPill(this.els.pillLight, lightOk);
    }

    setLockProgress(ratio) {
        if (!this.els.lockRingCircle) return;
        const circumference = 2 * Math.PI * 108;
        this.els.lockRingCircle.style.strokeDasharray = `${circumference}`;
        this.els.lockRingCircle.style.strokeDashoffset = `${circumference * (1 - ratio)}`;
    }

    captureFromVideo(detectedTip = null) {
        if (!this.els.video || this.els.video.videoWidth === 0) return;
        this.isCapturing = true;

        const vw = this.els.video.videoWidth;
        const vh = this.els.video.videoHeight;

        const centerX = detectedTip ? Math.max(0.25, Math.min(0.75, detectedTip.x)) * vw : vw * 0.5;
        const centerY = detectedTip ? Math.max(0.25, Math.min(0.75, detectedTip.y)) * vh : vh * 0.46;

        const cropW = Math.min(vw * 0.48, vh * 0.45);
        const cropH = cropW * 1.25;
        const sx = Math.max(0, Math.min(vw - cropW, centerX - cropW / 2));
        const sy = Math.max(0, Math.min(vh - cropH, centerY - cropH * 0.42));

        const targetCanvas = this.els.capturedCanvas;
        targetCanvas.width = 320;
        targetCanvas.height = 400;
        const ctx = targetCanvas.getContext('2d', { willReadFrequently: true });
        ctx.drawImage(this.els.video, sx, sy, cropW, cropH, 0, 0, 320, 400);

        this.stopCamera();
        this.processAndAnimateScan();
    }

    simulateLocalFingerCapture() {
        this.isCapturing = true;
        this.lastDetectedLandmarks = null;
        this.stopCamera();

        const targetCanvas = this.els.capturedCanvas;
        targetCanvas.width = 320;
        targetCanvas.height = 400;
        const ctx = targetCanvas.getContext('2d', { willReadFrequently: true });

        // Dark background around fingertip
        ctx.fillStyle = '#1c1917';
        ctx.fillRect(0, 0, 320, 400);

        // Fingertip silhouette clipped to oval pad
        ctx.save();
        ctx.beginPath();
        ctx.ellipse(160, 210, 108, 152, 0, 0, Math.PI * 2);
        ctx.clip();

        const skinGrad = ctx.createRadialGradient(148, 175, 18, 160, 210, 170);
        skinGrad.addColorStop(0, '#efc2a4');
        skinGrad.addColorStop(0.55, '#d59976');
        skinGrad.addColorStop(1, '#9b6447');
        ctx.fillStyle = skinGrad;
        ctx.fillRect(40, 40, 240, 340);

        // Draw realistic ridge arcs varied slightly by selected finger
        const fingerOffset = (FINGERTIP_MAP[this.selectedFinger] || 8) * 1.3;
        const isLoop = this.selectedFinger.includes('index') || this.selectedFinger.includes('middle');
        ctx.lineCap = 'round';

        for (let r = 10; r <= 135; r += 6.5) {
            ctx.beginPath();
            ctx.lineWidth = 2.1;
            ctx.strokeStyle = 'rgba(92, 52, 34, 0.55)';
            if (isLoop) {
                const skew = this.selectedFinger.includes('left') ? -14 : 14;
                ctx.ellipse(160 + skew * (r / 140), 182 + r * 0.14, r * 0.72, r * 1.08, 0.08 * Math.sin(fingerOffset), -Math.PI * 0.92, Math.PI * 0.92);
            } else {
                ctx.ellipse(160, 180, r * 0.76, r * 1.02, 0, 0, Math.PI * 2);
            }
            ctx.stroke();

            ctx.beginPath();
            ctx.lineWidth = 1.2;
            ctx.strokeStyle = 'rgba(255, 224, 200, 0.35)';
            ctx.ellipse(158, 179, Math.max(4, r * 0.73), Math.max(6, r * 0.99), 0, 0, Math.PI * 1.85);
            ctx.stroke();
        }

        // Subtle skin crease line near lower joint
        ctx.beginPath();
        ctx.moveTo(64, 316);
        ctx.quadraticCurveTo(160, 326, 256, 314);
        ctx.lineWidth = 2.5;
        ctx.strokeStyle = 'rgba(80, 45, 28, 0.55)';
        ctx.stroke();

        ctx.restore();
        this.processAndAnimateScan({ isSimulated: true });
    }

    async handleUploadedPhoto(file) {
        this.isCapturing = true;
        this.stopCamera();

        const img = new Image();
        const url = URL.createObjectURL(file);

        try {
            await new Promise((resolve, reject) => {
                img.onload = resolve;
                img.onerror = reject;
                img.src = url;
            });

            await this.ensureLandmarkerMode('IMAGE');
            const detection = this.handLandmarker.detect(img);
            const validation = this.validateHandDetection(detection, { checkGuide: false });
            this.lastDetectedLandmarks = detection?.landmarks?.[0] || null;

            if (!validation.fingerDetected) {
                this.isCapturing = false;
                await this.openCamera();
                this.showCameraFallback(
                    'Foto ditolak: jari & telapak tangan tidak terdeteksi. Tampilkan jari beserta sebagian telapak tangan (±12–18 cm dari lensa) lalu coba lagi.',
                    { hideLiveViewport: !window.isSecureContext }
                );
                return;
            }

            if (!validation.fingerExtended) {
                this.isCapturing = false;
                await this.openCamera();
                this.showCameraFallback(
                    'Foto ditolak: jari tampak menekuk atau mengepal. Luruskan jari tersebut lalu ambil foto ulang.',
                    { hideLiveViewport: !window.isSecureContext }
                );
                return;
            }

            const iw = img.naturalWidth;
            const ih = img.naturalHeight;
            const tip = validation.tip;
            const cropW = Math.min(iw, ih) * 0.42;
            const cropH = cropW * 1.25;
            const sx = Math.max(0, Math.min(iw - cropW, tip.x * iw - cropW / 2));
            const sy = Math.max(0, Math.min(ih - cropH, tip.y * ih - cropH * 0.42));

            const targetCanvas = this.els.capturedCanvas;
            targetCanvas.width = 320;
            targetCanvas.height = 400;
            const ctx = targetCanvas.getContext('2d', { willReadFrequently: true });
            ctx.drawImage(img, sx, sy, cropW, cropH, 0, 0, 320, 400);

            this.processAndAnimateScan({ isSimulated: false });
        } catch {
            this.isCapturing = false;
            this.showCameraFallback('Foto gagal dibaca. Silakan coba ambil foto ulang.');
        } finally {
            URL.revokeObjectURL(url);
        }
    }

    extractHandGeometry(landmarks) {
        if (!landmarks || landmarks.length < 21) {
            return null;
        }

        const dist = (a, b) => Math.hypot(a.x - b.x, a.y - b.y);
        const clamp = (v, min = 24, max = 96) => Math.min(max, Math.max(min, Math.round(v)));

        const indexLen = Math.max(0.01, dist(landmarks[8], landmarks[5]));
        const middleLen = Math.max(0.01, dist(landmarks[12], landmarks[9]));
        const ringLen = Math.max(0.01, dist(landmarks[16], landmarks[13]));
        const palmLen = Math.max(0.01, dist(landmarks[9], landmarks[0]));

        const indexRingRatio = indexLen / ringLen; // ~0.85 - 1.12
        const fingerPalmRatio = middleLen / palmLen; // ~0.65 - 1.05
        const tipSegmentRatio = dist(landmarks[8], landmarks[7]) / indexLen; // ~0.22 - 0.38

        const gapIndexMiddle = dist(landmarks[8], landmarks[12]);
        const gapMiddleRing = Math.max(0.005, dist(landmarks[12], landmarks[16]));
        const spreadBalance = Math.min(2.0, gapIndexMiddle / gapMiddleRing);

        const fingerKey = this.selectedFinger || 'index_right';
        const tipIdx = FINGERTIP_MAP[fingerKey] || 8;
        const dipIdx = Math.max(1, tipIdx - 1);
        const fingerAngle = Math.atan2(landmarks[tipIdx].y - landmarks[dipIdx].y, landmarks[tipIdx].x - landmarks[dipIdx].x) + Math.PI / 2;

        // Normalize anatomical ratios into 24..96 deterministic metric bands
        const geoDensity = clamp(32 + (fingerPalmRatio - 0.65) * 145 + (tipSegmentRatio - 0.22) * 80);
        const geoCurvature = clamp(28 + (indexRingRatio - 0.85) * 210);
        const geoSymmetry = clamp(36 + (1 - Math.min(0.65, Math.abs(spreadBalance - 1.0))) * 88);

        return {
            geoDensity,
            geoCurvature,
            geoSymmetry,
            fingerAngle: Math.max(-0.55, Math.min(0.55, fingerAngle)),
        };
    }

    drawHybridRidgeMesh(ctx, { cx, cy, rx, ry, fingerAngle, curvatureScore, ridgeDensity }) {
        ctx.save();
        ctx.beginPath();
        ctx.ellipse(cx, cy, rx, ry, 0, 0, Math.PI * 2);
        ctx.clip();

        ctx.translate(cx, cy);
        ctx.rotate(fingerAngle || 0);
        ctx.translate(-cx, -cy);

        const step = ridgeDensity >= 62 ? 6.5 : 8.2;
        const isWhorl = curvatureScore >= 58;
        ctx.lineCap = 'round';

        for (let r = 9; r <= Math.max(rx, ry) * 0.96; r += step) {
            const alpha = Math.max(0.18, 0.56 - (r / Math.max(rx, ry)) * 0.34);
            ctx.beginPath();
            ctx.lineWidth = r < rx * 0.45 ? 1.5 : 1.15;
            ctx.strokeStyle = r < rx * 0.5
                ? `rgba(56, 239, 245, ${alpha})`
                : `rgba(244, 63, 94, ${alpha * 0.82})`;

            if (isWhorl) {
                ctx.ellipse(cx, cy - 4, r * 0.72, r * 0.98, 0.06, 0, Math.PI * 2);
            } else {
                const skew = this.selectedFinger.includes('left') ? -10 : 10;
                ctx.ellipse(cx + skew * (r / 120), cy + r * 0.1, r * 0.72, r * 1.05, 0.04, -Math.PI * 0.88, Math.PI * 0.88);
            }
            ctx.stroke();
        }
        ctx.restore();
    }

    extractCrevicesAndMetrics() {
        const cv = this.cv;
        const srcCanvas = this.els.capturedCanvas;
        const creviceCanvas = this.els.creviceCanvas;
        creviceCanvas.width = srcCanvas.width;
        creviceCanvas.height = srcCanvas.height;

        let src = null;
        let gray = null;
        let enhanced = null;
        let blurred = null;
        let laplacian = null;
        let edges = null;
        let gradX = null;
        let gradY = null;
        let clahe = null;

        try {
            src = cv.imread(srcCanvas);
            gray = new cv.Mat();
            enhanced = new cv.Mat();
            blurred = new cv.Mat();
            laplacian = new cv.Mat();
            edges = new cv.Mat();
            gradX = new cv.Mat();
            gradY = new cv.Mat();

            cv.cvtColor(src, gray, cv.COLOR_RGBA2GRAY);
            clahe = new cv.CLAHE(3.2, new cv.Size(8, 8));
            clahe.apply(gray, enhanced);

            cv.GaussianBlur(enhanced, blurred, new cv.Size(3, 3), 0);
            cv.Laplacian(blurred, laplacian, cv.CV_16S, 3);

            // Sharpness from Laplacian variance proxy
            const lapData = laplacian.data16S;
            let lapAbsSum = 0;
            for (let i = 0; i < lapData.length; i += 4) {
                lapAbsSum += Math.abs(lapData[i]);
            }
            const meanLap = lapAbsSum / Math.max(1, lapData.length / 4);
            const rawSharpness = Math.round(meanLap * 3.1);
            const sharpnessScore = Math.min(100, Math.max(25, rawSharpness));

            cv.Canny(blurred, edges, 16, 48, 3, false);
            cv.Sobel(blurred, gradX, cv.CV_32F, 1, 0, 3);
            cv.Sobel(blurred, gradY, cv.CV_32F, 0, 1, 3);

            const w = edges.cols;
            const h = edges.rows;
            const cx = w / 2;
            const cy = h * 0.48;
            const rx = w * 0.37;
            const ry = h * 0.39;

            const srcData = src.data;
            const edgeData = edges.data;
            const gxData = gradX.data32F;
            const gyData = gradY.data32F;

            const ctx = creviceCanvas.getContext('2d');
            const overlayImg = ctx.createImageData(w, h);
            const out = overlayImg.data;

            const orientationBins = new Float64Array(8);
            let insidePixels = 0;
            let lumaTotal = 0;
            let edgePixels = 0;
            let leftEdges = 0;
            let rightEdges = 0;
            const candidateNodes = [];

            for (let y = 12; y < h - 12; y++) {
                for (let x = 12; x < w - 12; x++) {
                    const normDist = ((x - cx) * (x - cx)) / (rx * rx) + ((y - cy) * (y - cy)) / (ry * ry);
                    if (normDist > 1.0) continue;

                    insidePixels++;
                    const idx = y * w + x;
                    const p = idx * 4;
                    lumaTotal += srcData[p] * 0.299 + srcData[p + 1] * 0.587 + srcData[p + 2] * 0.114;

                    const gx = gxData[idx];
                    const gy = gyData[idx];
                    const mag = Math.hypot(gx, gy);

                    if (mag > 16) {
                        let angle = Math.atan2(gy, gx);
                        if (angle < 0) angle += Math.PI;
                        const bin = Math.min(7, Math.floor((angle / Math.PI) * 8));
                        orientationBins[bin] += mag;
                    }

                    const isEdge = edgeData[idx] > 0;
                    if (isEdge) {
                        edgePixels++;
                        if (x < cx) leftEdges++;
                        else rightEdges++;

                        const isCore = normDist < 0.45;
                        out[p] = isCore ? 56 : 244;
                        out[p + 1] = isCore ? 239 : 63;
                        out[p + 2] = isCore ? 245 : 94;
                        out[p + 3] = isCore ? 225 : 185;

                        if (x % 19 === 0 && y % 23 === 0 && mag > 38) {
                            candidateNodes.push({ x, y, mag });
                        }
                    }
                }
            }

            ctx.putImageData(overlayImg, 0, 0);

            const meanBrightness = lumaTotal / Math.max(1, insidePixels);
            const densityRatio = edgePixels / Math.max(1, insidePixels);
            const cvDensity = Math.min(98, Math.max(22, Math.round(densityRatio * 420)));

            // Shannon entropy across 8 orientation bins measures curvature variety
            let binTotal = 0;
            for (let b = 0; b < 8; b++) binTotal += orientationBins[b];
            let entropy = 0;
            if (binTotal > 0) {
                for (let b = 0; b < 8; b++) {
                    const prob = orientationBins[b] / binTotal;
                    if (prob > 0) entropy -= prob * Math.log2(prob);
                }
            }
            const cvCurvature = Math.min(97, Math.max(20, Math.round((entropy / 3.0) * 100)));

            const maxSide = Math.max(leftEdges, rightEdges, 1);
            const minSide = Math.min(leftEdges, rightEdges);
            const cvSymmetry = Math.min(98, Math.max(28, Math.round((minSide / maxSide) * 100)));

            const geo = this.extractHandGeometry(this.lastDetectedLandmarks);
            const ridgeDensity = geo ? Math.round(geo.geoDensity * 0.6 + cvDensity * 0.4) : cvDensity;
            const curvatureScore = geo ? Math.round(geo.geoCurvature * 0.6 + cvCurvature * 0.4) : cvCurvature;
            const symmetryRatio = geo ? Math.round(geo.geoSymmetry * 0.6 + cvSymmetry * 0.4) : cvSymmetry;

            this.drawHybridRidgeMesh(ctx, {
                cx,
                cy,
                rx,
                ry,
                fingerAngle: geo ? geo.fingerAngle : 0,
                curvatureScore,
                ridgeDensity,
            });

            candidateNodes.sort((a, b) => b.mag - a.mag);
            const nodalPoints = [];
            for (const pt of candidateNodes) {
                const tooClose = nodalPoints.some((existing) => Math.hypot(existing.x - pt.x, existing.y - pt.y) < 28);
                if (!tooClose) {
                    nodalPoints.push(pt);
                    if (nodalPoints.length >= 12) break;
                }
            }

            if (nodalPoints.length < 5) {
                for (let i = 0; i < 6; i++) {
                    const angle = (i / 6) * Math.PI * 2;
                    nodalPoints.push({
                        x: Math.round(cx + Math.cos(angle) * (rx * 0.45)),
                        y: Math.round(cy + Math.sin(angle) * (ry * 0.45)),
                    });
                }
            }

            const sigHash = `SF-${ridgeDensity.toString(16).padStart(2, '0')}${curvatureScore.toString(16).padStart(2, '0')}${symmetryRatio.toString(16).padStart(2, '0')}${sharpnessScore.toString(16).padStart(2, '0')}`.toUpperCase();

            return {
                metrics: {
                    ridge_density: ridgeDensity,
                    curvature_score: curvatureScore,
                    symmetry_ratio: symmetryRatio,
                    sharpness_score: sharpnessScore,
                    finger_label: this.selectedFinger,
                    visual_signature_hash: sigHash,
                },
                nodalPoints,
                meanBrightness,
            };
        } finally {
            clahe?.delete();
            gradY?.delete();
            gradX?.delete();
            edges?.delete();
            laplacian?.delete();
            blurred?.delete();
            enhanced?.delete();
            gray?.delete();
            src?.delete();
        }
    }

    renderNodalOverlay(nodalPoints) {
        const svg = this.els.nodesSvg;
        if (!svg) return;
        svg.innerHTML = '';

        for (let i = 0; i < nodalPoints.length - 1; i++) {
            const a = nodalPoints[i];
            const b = nodalPoints[i + 1];
            const line = document.createElementNS('http://www.w3.org/2000/svg', 'line');
            line.setAttribute('x1', String(a.x));
            line.setAttribute('y1', String(a.y));
            line.setAttribute('x2', String(b.x));
            line.setAttribute('y2', String(b.y));
            line.setAttribute('stroke', 'rgba(56, 239, 245, 0.42)');
            line.setAttribute('stroke-width', '1.2');
            line.setAttribute('stroke-dasharray', '3 3');
            line.classList.add('sf-node-line');
            svg.appendChild(line);
        }

        for (const pt of nodalPoints) {
            const ring = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
            ring.setAttribute('cx', String(pt.x));
            ring.setAttribute('cy', String(pt.y));
            ring.setAttribute('r', '6');
            ring.setAttribute('fill', 'rgba(56, 239, 245, 0.16)');
            ring.setAttribute('stroke', '#38EFF5');
            ring.setAttribute('stroke-width', '1.5');
            ring.classList.add('sf-node-dot');
            svg.appendChild(ring);

            const core = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
            core.setAttribute('cx', String(pt.x));
            core.setAttribute('cy', String(pt.y));
            core.setAttribute('r', '2.2');
            core.setAttribute('fill', '#FFFFFF');
            core.classList.add('sf-node-dot');
            svg.appendChild(core);
        }
    }

    async processAndAnimateScan({ isSimulated = false } = {}) {
        const { metrics, nodalPoints, meanBrightness } = this.extractCrevicesAndMetrics();

        if (!isSimulated && meanBrightness < 12) {
            this.isCapturing = false;
            await this.openCamera();
            this.showCameraFallback(
                'Gambar terlalu gelap (lensa tertutup). Pastikan ruangan cukup terang lalu coba lagi.',
                { hideLiveViewport: !window.isSecureContext }
            );
            return;
        }

        this.els.cameraPanel?.classList.add('hidden');
        this.els.scanStage?.classList.remove('hidden');

        this.renderNodalOverlay(nodalPoints);

        if (navigator.vibrate) {
            navigator.vibrate([25, 45, 25]);
        }

        const savePromise = fetch(this.config.saveScanUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': this.config.csrfToken,
            },
            body: JSON.stringify(metrics),
        }).then(async (res) => {
            const payload = await res.json();
            if (!res.ok || !payload.success) {
                throw new Error(payload?.message || 'Gagal menyimpan hasil pemindaian.');
            }
            return payload.result;
        });

        await this.playScanTimeline();

        try {
            const result = await savePromise;
            this.els.scanStage?.classList.add('hidden');
            this.renderResult(result, { animate: true, allowRescan: true });
        } catch (err) {
            if (this.els.scanStepLabel) {
                this.els.scanStepLabel.textContent = err?.message || 'Terjadi gangguan jaringan saat menyimpan hasil.';
            }
        } finally {
            this.isCapturing = false;
        }
    }

    playScanTimeline() {
        return new Promise((resolve) => {
            const overlay = this.els.creviceOverlayWrap;
            const laser = this.els.laserBar;
            const stepLabel = this.els.scanStepLabel;
            const progressBar = this.els.scanProgressBar;
            const percentLabel = this.els.scanPercentLabel;

            gsap.set(overlay, { clipPath: 'inset(0% 0% 100% 0%)' });
            gsap.set(laser, { top: '4%', opacity: 1 });
            gsap.set('.sf-node-dot', { scale: 0, opacity: 0, transformOrigin: 'center' });
            gsap.set('.sf-node-line', { opacity: 0 });

            const tl = gsap.timeline({ onComplete: resolve });
            const progressObj = { pct: 0 };

            tl.call(() => {
                if (stepLabel) stepLabel.textContent = 'Memetakan kontur & lekukan permukaan jari...';
            })
                .to(laser, { top: '92%', duration: 1.5, ease: 'power1.inOut' }, 0)
                .to(overlay, { clipPath: 'inset(0% 0% 0% 0%)', duration: 1.5, ease: 'power1.inOut' }, 0)
                .to(
                    progressObj,
                    {
                        pct: 45,
                        duration: 1.5,
                        ease: 'none',
                        onUpdate: () => {
                            const v = Math.round(progressObj.pct);
                            if (progressBar) progressBar.style.width = `${v}%`;
                            if (percentLabel) percentLabel.textContent = `${v}%`;
                        },
                    },
                    0
                )
                .call(() => {
                    if (stepLabel) stepLabel.textContent = 'Mengekstrak titik nodal & kerapatan alur...';
                })
                .to(laser, { top: '10%', duration: 1.25, ease: 'power1.inOut' }, 1.5)
                .to('.sf-node-dot', { scale: 1, opacity: 1, duration: 0.35, stagger: 0.05, ease: 'back.out(2)' }, 1.65)
                .to('.sf-node-line', { opacity: 1, duration: 0.45, stagger: 0.04 }, 1.85)
                .to(
                    progressObj,
                    {
                        pct: 82,
                        duration: 1.25,
                        ease: 'none',
                        onUpdate: () => {
                            const v = Math.round(progressObj.pct);
                            if (progressBar) progressBar.style.width = `${v}%`;
                            if (percentLabel) percentLabel.textContent = `${v}%`;
                        },
                    },
                    1.5
                )
                .call(() => {
                    if (stepLabel) stepLabel.textContent = 'Menyusun indikasi Potensi Dasar Kecerdasan...';
                })
                .to(laser, { top: '90%', opacity: 0.35, duration: 1.25, ease: 'power2.out' }, 2.75)
                .to(
                    progressObj,
                    {
                        pct: 100,
                        duration: 1.25,
                        ease: 'none',
                        onUpdate: () => {
                            const v = Math.round(progressObj.pct);
                            if (progressBar) progressBar.style.width = `${v}%`;
                            if (percentLabel) percentLabel.textContent = `${v}%`;
                        },
                    },
                    2.75
                );
        });
    }

    resetToCamera() {
        this.els.scanStage?.classList.add('hidden');
        this.openCamera();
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
        setText('sf-res-summary', result.summary);
        setText('sf-res-finger', `${result.finger_display} · ${result.confidence_label || 'Estimasi Kamera HP'}`);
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
            gsap.fromTo(
                panel,
                { opacity: 0, y: 18 },
                { opacity: 1, y: 0, duration: 0.5, ease: 'power2.out' }
            );
            gsap.fromTo(
                '.sf-res-stagger',
                { opacity: 0, y: 12 },
                { opacity: 1, y: 0, duration: 0.4, stagger: 0.08, delay: 0.12, ease: 'power2.out' }
            );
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
