import { FilesetResolver, HandLandmarker } from '@mediapipe/tasks-vision';
import gsap from 'gsap';
import QRCode from 'qrcode';

const FALLBACK_BYTES = {
    model: 7819105,
    wasm: 14665716,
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

function computeSkinRatioFromImageData(imageData) {
    const data = imageData.data;
    let totalSamples = 0;
    let skinSamples = 0;

    for (let i = 0; i < data.length; i += 8) {
        const r = data[i];
        const g = data[i + 1];
        const b = data[i + 2];

        const y = 0.299 * r + 0.587 * g + 0.114 * b;
        const cb = 128 - 0.168736 * r - 0.331264 * g + 0.5 * b;
        const cr = 128 + 0.5 * r - 0.418688 * g - 0.081312 * b;

        totalSamples++;
        if (y > 45 && cb >= 77 && cb <= 127 && cr >= 133 && cr <= 173) {
            skinSamples++;
        }
    }

    return skinSamples / Math.max(1, totalSamples);
}

class SuperFingerApp {
    constructor(config) {
        this.config = config;
        this.selectedFinger = 'index_right';
        this.enginesLoaded = false;
        this.handLandmarker = null;
        this.stream = null;
        this.torchOn = false;
        this.detectLoopId = null;
        this.lastDetectAt = 0;
        this.lastVideoTs = 0;
        this.lastDetectedTip = null;
        this.steadyFrames = 0;
        this.holdStartAt = null;
        this.lastCountdownSec = null;
        this.missedHoldFrames = 0;
        this.liveLaserTween = null;
        this.isPreScanning = false;
        this.audioCtx = null;
        this.isCapturing = false;
        this.currentMode = 'VIDEO';
        this.mobileInitialized = false;

        this.i18n = {
            stopCommand: 'BERHENTI',
            holdStill: 'Tahan jarimu — memindai permukaan jari...',
            capturing: 'Mengambil citra...',
            promptAim: 'Arahkan jari ke kamera lalu tahan sebentar',
            fingerLost: 'Jari terlepas — arahkan kembali jarimu untuk memindai',
            scanningLabel: 'Memindai...',
            captureBtn: 'Pindai Sekarang',
            scanStep1: 'Memetakan kontur & lekukan permukaan jari...',
            scanStep2: 'Mengekstrak titik nodal & kerapatan alur...',
            scanStep3: 'Menyusun indikasi awal profil potensimu...',
            ...(config.i18n || {}),
        };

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
            liveLaserBar: document.getElementById('sf-live-laser-bar'),
            ovalGuide: document.getElementById('sf-oval-guide'),
            cameraStatusHint: document.getElementById('sf-camera-hint'),
            pillFinger: document.getElementById('sf-pill-finger'),
            pillReady: document.getElementById('sf-pill-ready'),
            holdOverlay: document.getElementById('sf-hold-overlay'),
            holdCommand: document.getElementById('sf-hold-command'),
            holdCountdown: document.getElementById('sf-hold-countdown'),
            holdSubtext: document.getElementById('sf-hold-subtext'),
            shutterFlash: document.getElementById('sf-shutter-flash'),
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
            if (!this.isCapturing && !this.isPreScanning) {
                this.runManualPreScan(this.lastDetectedTip);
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
        if (this.config.needsBirthDate) {
            const val = this.els.birthDateInput?.value?.trim() || '';
            if (!val) {
                if (this.els.birthDateError) {
                    this.els.birthDateError.textContent = 'Silakan lengkapi tanggal lahir terlebih dahulu.';
                    this.els.birthDateError.classList.remove('hidden');
                }
                this.els.birthDateInput?.focus();
                return;
            }
            this.els.birthDateError?.classList.add('hidden');
        }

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
        };

        const updateUi = (stageLabel) => {
            const totalBytes = progressState.model.total + progressState.wasm.total;
            const loadedBytes = progressState.model.loaded + progressState.wasm.loaded;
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

        if (this.els.loadingStage) {
            this.els.loadingStage.textContent = 'Menginisialisasi runtime pemindai...';
        }
        if (this.els.loadingBar) this.els.loadingBar.style.width = '98%';
        if (this.els.loadingPercent) this.els.loadingPercent.textContent = '98%';

        const vision = await FilesetResolver.forVisionTasks(this.config.vendorPaths.mediapipeWasmDir);

        this.handLandmarker = await HandLandmarker.createFromOptions(vision, {
            baseOptions: {
                modelAssetBuffer: modelBytes,
                delegate: 'CPU',
            },
            runningMode: 'VIDEO',
            numHands: 1,
            minHandDetectionConfidence: 0.25,
            minHandPresenceConfidence: 0.25,
            minTrackingConfidence: 0.25,
        });
        this.currentMode = 'VIDEO';

        if (this.els.loadingBar) this.els.loadingBar.style.width = '100%';
        if (this.els.loadingPercent) this.els.loadingPercent.textContent = '100%';
        if (this.els.loadingStage) this.els.loadingStage.textContent = 'Sistem pemindai siap digunakan!';

        this.enginesLoaded = true;
    }

    async openCamera() {
        this.stopCamera();
        this.isCapturing = false;
        this.isPreScanning = false;
        this.resetHoldState();
        this.lastDetectedTip = null;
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
                const targetZoom = Math.min(caps.zoom.max, Math.max(caps.zoom.min, 1.5));
                advanced.push({ zoom: targetZoom });
            }
            if (advanced.length > 0 && track?.applyConstraints) {
                try {
                    await track.applyConstraints({ advanced });
                } catch {
                    // Best-effort optional constraints
                }
            }

            if (caps && caps.torch) {
                this.els.torchBtn?.classList.remove('hidden');
            } else {
                this.els.torchBtn?.classList.add('hidden');
            }

            await this.ensureLandmarkerMode('VIDEO');
            this.startDetectionLoop();
        } catch {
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
        this.resetHoldState();
        this.isPreScanning = false;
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

    triggerTactile(type = 'tick') {
        try {
            if (navigator.vibrate) {
                navigator.vibrate(type === 'capture' ? [35, 45, 60] : 22);
            }
        } catch {
            // Ignore blocked vibration API
        }

        try {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;
            if (!this.audioCtx) {
                this.audioCtx = new AudioCtx();
            }
            if (this.audioCtx.state === 'suspended') {
                this.audioCtx.resume().catch(() => {});
            }

            const osc = this.audioCtx.createOscillator();
            const gain = this.audioCtx.createGain();
            osc.type = 'sine';
            osc.frequency.value = type === 'capture' ? 1040 : 760;
            gain.gain.setValueAtTime(0.035, this.audioCtx.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.0001, this.audioCtx.currentTime + 0.045);
            osc.connect(gain);
            gain.connect(this.audioCtx.destination);
            osc.start();
            osc.stop(this.audioCtx.currentTime + 0.05);
        } catch {
            // Audio feedback is strictly best-effort
        }
    }

    startLiveLaser() {
        const bar = this.els.liveLaserBar;
        if (bar) {
            bar.classList.remove('hidden');
            this.liveLaserTween?.kill();
            this.liveLaserTween = gsap.fromTo(
                bar,
                { top: '12%' },
                { top: '84%', duration: 0.9, repeat: -1, yoyo: true, ease: 'sine.inOut' }
            );
        }

        if (this.els.holdOverlay) {
            this.els.holdOverlay.classList.remove('hidden');
            this.els.holdOverlay.classList.add('flex');
        }
        if (this.els.holdCommand) {
            this.els.holdCommand.textContent = this.i18n.stopCommand;
        }
        if (this.els.holdSubtext) {
            this.els.holdSubtext.textContent = this.i18n.holdStill;
        }
    }

    stopLiveLaser() {
        this.liveLaserTween?.kill();
        this.liveLaserTween = null;
        this.els.liveLaserBar?.classList.add('hidden');
        if (this.els.holdOverlay) {
            this.els.holdOverlay.classList.add('hidden');
            this.els.holdOverlay.classList.remove('flex');
        }
    }

    resetHoldState() {
        this.holdStartAt = null;
        this.lastCountdownSec = null;
        this.missedHoldFrames = 0;
        this.steadyFrames = 0;
        this.stopLiveLaser();
        this.setLockProgress(0);
        if (this.els.captureBtn) {
            this.els.captureBtn.textContent = this.i18n.captureBtn;
        }
    }

    triggerShutterFlash() {
        const flash = this.els.shutterFlash;
        if (!flash) return Promise.resolve();

        return new Promise((resolve) => {
            gsap.fromTo(
                flash,
                { opacity: 0.85 },
                { opacity: 0, duration: 0.22, ease: 'power2.out', onComplete: resolve }
            );
        });
    }

    runManualPreScan(tip) {
        if (this.isCapturing || this.isPreScanning) return;
        this.isPreScanning = true;
        this.holdStartAt = null;
        this.lastCountdownSec = null;

        const durationMs = 2000;
        const startAt = performance.now();
        this.startLiveLaser();
        this.triggerTactile('tick');

        if (this.els.captureBtn) {
            this.els.captureBtn.disabled = true;
            this.els.captureBtn.textContent = this.i18n.scanningLabel;
        }
        if (this.els.cameraStatusHint) {
            this.els.cameraStatusHint.textContent = this.i18n.holdStill;
        }

        const tick = (now) => {
            if (!this.isPreScanning || !this.stream || this.isCapturing) {
                return;
            }

            const elapsed = now - startAt;
            const progress = Math.min(1, elapsed / durationMs);
            this.setLockProgress(progress);

            const secLeft = Math.max(1, Math.ceil((durationMs - elapsed) / 1000));
            if (secLeft !== this.lastCountdownSec) {
                this.lastCountdownSec = secLeft;
                if (this.els.holdCountdown) {
                    this.els.holdCountdown.textContent = String(secLeft);
                    gsap.fromTo(this.els.holdCountdown, { scale: 1.35 }, { scale: 1, duration: 0.28, ease: 'back.out(2)' });
                }
                this.triggerTactile('tick');
            }

            if (elapsed >= durationMs) {
                this.isPreScanning = false;
                if (this.els.holdSubtext) {
                    this.els.holdSubtext.textContent = this.i18n.capturing;
                }
                this.stopLiveLaser();
                this.triggerTactile('capture');
                this.triggerShutterFlash().then(() => {
                    this.captureFromVideo(tip || this.lastDetectedTip);
                });
                return;
            }

            requestAnimationFrame(tick);
        };

        requestAnimationFrame(tick);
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

        return {
            px: lm.x * dispW + offsetX,
            py: lm.y * dispH + offsetY,
        };
    }

    drawLiveHud(landmarks, tip, detected) {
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
            this.els.ovalGuide.setAttribute('stroke', detected ? '#34D399' : 'rgba(255,255,255,0.42)');
        }

        if (!landmarks || landmarks.length < 21) {
            return;
        }

        const pts = landmarks.map((lm) => this.mapLandmarkToViewport(lm));
        const connections = HandLandmarker.HAND_CONNECTIONS || [];

        ctx.save();
        ctx.lineWidth = 1.5;
        ctx.strokeStyle = 'rgba(52, 211, 153, 0.5)';
        for (const conn of connections) {
            const a = pts[conn.start];
            const b = pts[conn.end];
            if (!a || !b) continue;
            ctx.beginPath();
            ctx.moveTo(a.px, a.py);
            ctx.lineTo(b.px, b.py);
            ctx.stroke();
        }

        if (tip) {
            const tipPt = this.mapLandmarkToViewport(tip);
            ctx.beginPath();
            ctx.arc(tipPt.px, tipPt.py, 15, 0, Math.PI * 2);
            ctx.lineWidth = 2.2;
            ctx.strokeStyle = '#34D399';
            ctx.stroke();

            ctx.beginPath();
            ctx.arc(tipPt.px, tipPt.py, 3.8, 0, Math.PI * 2);
            ctx.fillStyle = '#34D399';
            ctx.fill();
        }
        ctx.restore();
    }

    startDetectionLoop() {
        const probeCanvas = document.createElement('canvas');
        probeCanvas.width = 96;
        probeCanvas.height = 128;
        const probeCtx = probeCanvas.getContext('2d', { willReadFrequently: true });

        const HOLD_DURATION_MS = 2800;

        const step = (now) => {
            if (this.isCapturing || !this.stream || !this.els.video) {
                return;
            }

            if (!this.isPreScanning && now - this.lastDetectAt >= 90 && this.els.video.readyState >= 2) {
                this.lastDetectAt = now;

                let landmarks = null;
                let detectedTip = null;
                let handDetected = false;
                let skinRatio = 0;

                try {
                    const ts = Math.max(this.lastVideoTs + 1, Math.round(now));
                    this.lastVideoTs = ts;
                    const res = this.handLandmarker.detectForVideo(this.els.video, ts);
                    landmarks = res?.landmarks?.[0] || null;
                    if (landmarks && landmarks.length >= 21) {
                        handDetected = true;
                        const tipIdx = FINGERTIP_MAP[this.selectedFinger] || 8;
                        detectedTip = landmarks[tipIdx] || landmarks[8];
                    }
                } catch {
                    // Skin check still works seamlessly if MediaPipe skips a frame
                }

                if (probeCtx && this.els.video.videoWidth > 0) {
                    const vw = this.els.video.videoWidth;
                    const vh = this.els.video.videoHeight;
                    probeCtx.drawImage(this.els.video, vw * 0.25, vh * 0.2, vw * 0.5, vh * 0.6, 0, 0, 96, 128);
                    skinRatio = computeSkinRatioFromImageData(probeCtx.getImageData(0, 0, 96, 128));
                }

                const fingerDetected = handDetected || skinRatio >= 0.18;
                this.lastDetectedTip = detectedTip;

                this.drawLiveHud(landmarks, detectedTip, fingerDetected);
                this.updateStatusPills(fingerDetected, fingerDetected);

                if (this.els.captureBtn) {
                    this.els.captureBtn.disabled = !fingerDetected;
                }

                if (fingerDetected) {
                    this.missedHoldFrames = 0;

                    if (this.holdStartAt === null) {
                        this.holdStartAt = now;
                        this.lastCountdownSec = null;
                        this.startLiveLaser();
                    }

                    const elapsed = now - this.holdStartAt;
                    const progress = Math.min(1, elapsed / HOLD_DURATION_MS);
                    this.setLockProgress(progress);

                    const secLeft = Math.max(1, Math.ceil((HOLD_DURATION_MS - elapsed) / 1000));
                    if (secLeft !== this.lastCountdownSec) {
                        this.lastCountdownSec = secLeft;
                        if (this.els.holdCountdown) {
                            this.els.holdCountdown.textContent = String(secLeft);
                            gsap.fromTo(this.els.holdCountdown, { scale: 1.35 }, { scale: 1, duration: 0.28, ease: 'back.out(2)' });
                        }
                        this.triggerTactile('tick');
                    }

                    if (this.els.cameraStatusHint) {
                        this.els.cameraStatusHint.textContent = `${this.i18n.stopCommand}! ${this.i18n.holdStill}`;
                    }

                    if (elapsed >= HOLD_DURATION_MS) {
                        this.isCapturing = true;
                        if (this.els.holdSubtext) {
                            this.els.holdSubtext.textContent = this.i18n.capturing;
                        }
                        this.stopLiveLaser();
                        this.triggerTactile('capture');
                        this.triggerShutterFlash().then(() => {
                            this.captureFromVideo(detectedTip);
                        });
                        return;
                    }
                } else if (this.holdStartAt !== null) {
                    this.missedHoldFrames += 1;
                    if (this.missedHoldFrames > 3) {
                        this.resetHoldState();
                        if (this.els.cameraStatusHint) {
                            this.els.cameraStatusHint.textContent = this.i18n.fingerLost;
                        }
                    }
                } else if (this.els.cameraStatusHint) {
                    this.els.cameraStatusHint.textContent = this.i18n.promptAim;
                }
            }

            this.detectLoopId = requestAnimationFrame(step);
        };

        this.detectLoopId = requestAnimationFrame(step);
    }

    updateStatusPills(fingerOk, readyOk) {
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
        applyPill(this.els.pillReady, readyOk);
    }

    setLockProgress(ratio) {
        if (!this.els.lockRingCircle) return;
        const circumference = 2 * Math.PI * 108;
        this.els.lockRingCircle.style.strokeDasharray = `${circumference}`;
        this.els.lockRingCircle.style.strokeDashoffset = `${circumference * (1 - ratio)}`;
    }

    captureFromVideo(detectedTip = null) {
        if (!this.els.video || this.els.video.videoWidth === 0) {
            this.isCapturing = false;
            return;
        }
        this.isCapturing = true;

        const vw = this.els.video.videoWidth;
        const vh = this.els.video.videoHeight;

        const centerX = detectedTip ? Math.max(0.25, Math.min(0.75, detectedTip.x)) * vw : vw * 0.5;
        const centerY = detectedTip ? Math.max(0.25, Math.min(0.75, detectedTip.y)) * vh : vh * 0.48;

        const cropW = Math.min(vw * 0.52, vh * 0.48);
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
        this.stopCamera();

        const targetCanvas = this.els.capturedCanvas;
        targetCanvas.width = 320;
        targetCanvas.height = 400;
        const ctx = targetCanvas.getContext('2d', { willReadFrequently: true });

        ctx.fillStyle = '#1c1917';
        ctx.fillRect(0, 0, 320, 400);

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

        ctx.beginPath();
        ctx.moveTo(64, 316);
        ctx.quadraticCurveTo(160, 326, 256, 314);
        ctx.lineWidth = 2.5;
        ctx.strokeStyle = 'rgba(80, 45, 28, 0.45)';
        ctx.stroke();

        ctx.restore();
        this.processAndAnimateScan();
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
            const landmarks = detection?.landmarks?.[0];
            const iw = img.naturalWidth;
            const ih = img.naturalHeight;

            let sx;
            let sy;
            let cropW;
            let cropH;

            if (landmarks && landmarks.length >= 21) {
                const tipIdx = FINGERTIP_MAP[this.selectedFinger] || 8;
                const tip = landmarks[tipIdx] || landmarks[8];
                cropW = Math.min(iw, ih) * 0.46;
                cropH = cropW * 1.25;
                sx = Math.max(0, Math.min(iw - cropW, tip.x * iw - cropW / 2));
                sy = Math.max(0, Math.min(ih - cropH, tip.y * ih - cropH * 0.42));
            } else {
                const probe = document.createElement('canvas');
                probe.width = 96;
                probe.height = 128;
                const pCtx = probe.getContext('2d', { willReadFrequently: true });
                pCtx.drawImage(img, iw * 0.2, ih * 0.2, iw * 0.6, ih * 0.6, 0, 0, 96, 128);
                const skinRatio = computeSkinRatioFromImageData(pCtx.getImageData(0, 0, 96, 128));

                if (skinRatio < 0.14 && !this.canBypassPhoneGate()) {
                    this.isCapturing = false;
                    await this.openCamera();
                    this.showCameraFallback(
                        'Jari tidak terdeteksi pada foto tersebut. Arahkan kamera ke jarimu lalu coba lagi.',
                        { hideLiveViewport: !window.isSecureContext }
                    );
                    return;
                }

                cropW = Math.min(iw, ih * 0.8);
                cropH = cropW * 1.25;
                sx = Math.max(0, (iw - cropW) / 2);
                sy = Math.max(0, (ih - cropH) / 2);
            }

            const targetCanvas = this.els.capturedCanvas;
            targetCanvas.width = 320;
            targetCanvas.height = 400;
            const ctx = targetCanvas.getContext('2d', { willReadFrequently: true });
            ctx.drawImage(img, sx, sy, cropW, cropH, 0, 0, 320, 400);

            this.processAndAnimateScan();
        } catch {
            this.isCapturing = false;
            this.showCameraFallback('Foto gagal dibaca. Silakan coba ambil foto ulang.', {
                hideLiveViewport: !window.isSecureContext,
            });
        } finally {
            URL.revokeObjectURL(url);
        }
    }

    buildGimmickTraceAndMetrics() {
        const srcCanvas = this.els.capturedCanvas;
        const creviceCanvas = this.els.creviceCanvas;
        const w = srcCanvas.width || 320;
        const h = srcCanvas.height || 400;
        creviceCanvas.width = w;
        creviceCanvas.height = h;

        const srcCtx = srcCanvas.getContext('2d', { willReadFrequently: true });
        const pixels = srcCtx.getImageData(0, 0, w, h).data;

        // Fast deterministic hash from center pixels + selected finger
        let hash = 2166136261;
        for (let i = 0; i < this.selectedFinger.length; i++) {
            hash ^= this.selectedFinger.charCodeAt(i);
            hash = Math.imul(hash, 16777619);
        }
        for (let y = 80; y < h - 80; y += 16) {
            for (let x = 70; x < w - 70; x += 16) {
                const idx = (y * w + x) * 4;
                const bucket = Math.round((pixels[idx] + pixels[idx + 1] + pixels[idx + 2]) / 48);
                hash ^= bucket;
                hash = Math.imul(hash, 16777619);
            }
        }
        const hAbs = hash >>> 0;

        const ridgeDensity = 38 + (hAbs % 55); // 38..92
        const curvatureScore = 28 + ((hAbs >>> 6) % 63); // 28..90
        const symmetryRatio = 42 + ((hAbs >>> 12) % 51); // 42..92
        const sharpnessScore = 76 + ((hAbs >>> 18) % 19); // 76..94
        const sigHash = `SF-${(hAbs & 0xffffffff).toString(16).padStart(8, '0').toUpperCase()}`;

        // Render stylized fake biometric ridge trace onto creviceCanvas
        const ctx = creviceCanvas.getContext('2d');
        ctx.clearRect(0, 0, w, h);

        const cx = w / 2;
        const cy = h * 0.48;
        const rx = w * 0.36;
        const ry = h * 0.38;

        ctx.save();
        ctx.beginPath();
        ctx.ellipse(cx, cy, rx, ry, 0, 0, Math.PI * 2);
        ctx.clip();

        ctx.shadowColor = '#38EFF5';
        ctx.shadowBlur = 5;
        ctx.lineCap = 'round';

        const isWhorl = curvatureScore >= 60;
        const isArch = curvatureScore < 36;
        const skewSign = this.selectedFinger.includes('left') ? -1 : 1;
        const phaseShift = ((hAbs % 100) / 100) * Math.PI * 2;
        const step = ridgeDensity >= 65 ? 5.6 : 7.0;

        const nodalCandidates = [];

        for (let idx = 0, r = 10; r <= ry * 0.96; idx++, r += step) {
            const ratio = r / ry;
            const isCore = ratio < 0.5;
            const alpha = Math.max(0.28, 0.92 - ratio * 0.55);

            ctx.beginPath();
            ctx.lineWidth = isCore ? 1.7 : 1.3;
            ctx.strokeStyle = isCore
                ? `rgba(56, 239, 245, ${alpha})`
                : `rgba(244, 63, 94, ${alpha * 0.9})`;

            const points = 44;
            const breakSegment = idx % 4 === 2 ? Math.floor((idx * 7 + (hAbs % 11)) % 30) + 6 : -1;

            for (let p = 0; p <= points; p++) {
                const t = p / points;
                let px;
                let py;

                if (isArch) {
                    px = cx - rx + t * (rx * 2);
                    const archLift = Math.cos((t - 0.5) * Math.PI) * (ry * 0.34 * (1 - ratio * 0.45));
                    py = cy - ry * 0.6 + r * 1.45 - archLift + Math.sin(t * 14 + idx + phaseShift) * 1.3;
                } else if (isWhorl) {
                    const angle = t * Math.PI * 2 + phaseShift * 0.25;
                    const wobble = Math.sin(angle * 5 + idx) * 1.6;
                    px = cx + Math.cos(angle) * (r * 0.78 + wobble);
                    py = cy + Math.sin(angle) * (r * 1.02 + wobble);
                } else {
                    const angle = -Math.PI * 0.92 + t * Math.PI * 1.84;
                    const wobble = Math.sin(angle * 4 + idx + phaseShift) * 1.5;
                    px = cx + skewSign * 14 * ratio + Math.cos(angle) * (r * 0.76 + wobble);
                    py = cy + r * 0.12 + Math.sin(angle) * (r * 1.04 + wobble);
                }

                if (p === 0 || p === breakSegment) {
                    ctx.moveTo(px, py);
                } else {
                    ctx.lineTo(px, py);
                }

                if (p === 12 || p === 28) {
                    const inside = ((px - cx) * (px - cx)) / (rx * rx) + ((py - cy) * (py - cy)) / (ry * ry) < 0.72;
                    if (inside && idx % 2 === 0) {
                        nodalCandidates.push({ x: Math.round(px), y: Math.round(py) });
                    }
                }
            }
            ctx.stroke();
        }

        // Soft vignette fade at ellipse edge
        const fade = ctx.createRadialGradient(cx, cy, rx * 0.55, cx, cy, ry * 1.05);
        fade.addColorStop(0, 'rgba(0,0,0,0)');
        fade.addColorStop(1, 'rgba(0,0,0,0.45)');
        ctx.fillStyle = fade;
        ctx.fillRect(0, 0, w, h);
        ctx.restore();

        const nodalPoints = [];
        for (const pt of nodalCandidates) {
            if (!nodalPoints.some((e) => Math.hypot(e.x - pt.x, e.y - pt.y) < 32)) {
                nodalPoints.push(pt);
                if (nodalPoints.length >= 10) break;
            }
        }
        while (nodalPoints.length < 6) {
            const a = (nodalPoints.length / 6) * Math.PI * 2;
            nodalPoints.push({
                x: Math.round(cx + Math.cos(a) * (rx * 0.45)),
                y: Math.round(cy + Math.sin(a) * (ry * 0.45)),
            });
        }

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
        };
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

    async processAndAnimateScan() {
        const { metrics, nodalPoints } = this.buildGimmickTraceAndMetrics();

        this.els.cameraPanel?.classList.add('hidden');
        this.els.scanStage?.classList.remove('hidden');

        this.renderNodalOverlay(nodalPoints);

        if (navigator.vibrate) {
            navigator.vibrate([25, 45, 25]);
        }

        const payloadToSave = { ...metrics };
        if (this.config.needsBirthDate && this.els.birthDateInput?.value) {
            payloadToSave.birth_date = this.els.birthDateInput.value;
        }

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
                if (stepLabel) stepLabel.textContent = this.i18n.scanStep1;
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
                    if (stepLabel) stepLabel.textContent = this.i18n.scanStep2;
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
                    if (stepLabel) stepLabel.textContent = this.i18n.scanStep3;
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

        const badgeEl = document.getElementById('sf-res-badge');
        if (badgeEl && result.shape_color) {
            badgeEl.style.color = result.shape_color;
            badgeEl.style.borderColor = `${result.shape_color}55`;
            badgeEl.style.backgroundColor = `${result.shape_color}14`;
        }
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
