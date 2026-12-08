import QRCode from 'qrcode';

function renderSiapQrCanvas(canvas, url, size = 180) {
    if (!canvas || !url) {
        return;
    }

    QRCode.toCanvas(
        canvas,
        url,
        {
            width: size,
            margin: 1,
            color: {
                dark: '#111827',
                light: '#ffffff',
            },
        },
        (error) => {
            if (error) {
                console.error('Failed to render SIAP QR code:', error);
            }
        }
    );
}

function downloadSiapQrCanvas(canvasId, filename = 'siap-simulasi-qr.png') {
    const canvas = document.getElementById(canvasId);
    if (!canvas) {
        return;
    }

    const link = document.createElement('a');
    link.download = filename;
    link.href = canvas.toDataURL('image/png');
    link.click();
}

function initAllSiapQrCanvases() {
    document.querySelectorAll('canvas[data-siap-qr-url]').forEach((canvas) => {
        const url = canvas.dataset.siapQrUrl;
        const size = parseInt(canvas.dataset.siapQrSize || '180', 10) || 180;
        renderSiapQrCanvas(canvas, url, size);
    });
}

window.renderSiapQrCanvas = renderSiapQrCanvas;
window.downloadSiapQrCanvas = downloadSiapQrCanvas;

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAllSiapQrCanvases);
} else {
    initAllSiapQrCanvases();
}
