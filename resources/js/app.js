import QRCode from 'qrcode';
import { Html5Qrcode } from 'html5-qrcode';

window.renderQrisQr = async function renderQrisQr(container, payload) {
    if (!container || !payload) {
        return;
    }

    const canvas = document.createElement('canvas');
    await QRCode.toCanvas(canvas, payload, {
        width: 220,
        margin: 2,
        errorCorrectionLevel: 'M',
    });
    canvas.className = 'w-44 h-44 mx-auto';
    container.replaceChildren(canvas);
};

window.decodeQrisImageFile = async function decodeQrisImageFile(file) {
    const tempId = 'qris-file-decoder-' + Date.now();
    const holder = document.createElement('div');
    holder.id = tempId;
    holder.style.display = 'none';
    document.body.appendChild(holder);

    const scanner = new Html5Qrcode(tempId, false);
    try {
        return await scanner.scanFile(file, false);
    } finally {
        try {
            scanner.clear();
        } catch {
            // Ignore cleanup errors
        }
        holder.remove();
    }
};
