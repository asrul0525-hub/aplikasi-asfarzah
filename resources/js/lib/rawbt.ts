export function encodeBase64Binary(payload: string): string {
    let isSingleByte = true;
    for (let i = 0; i < payload.length; i += 1) {
        if (payload.charCodeAt(i) > 0xff) {
            isSingleByte = false;
            break;
        }
    }

    if (isSingleByte) {
        return btoa(payload);
    }

    const bytes = new TextEncoder().encode(payload);
    let binary = '';
    for (let i = 0; i < bytes.length; i += 1) {
        binary += String.fromCharCode(bytes[i]);
    }

    return btoa(binary);
}

export function buildRawbtUrl(escPosPayload: string): string {
    return `rawbt:base64,${encodeBase64Binary(escPosPayload)}`;
}

export function sendToRawbt(escPosPayload: string): string {
    const url = buildRawbtUrl(escPosPayload);

    if (typeof document !== 'undefined') {
        try {
            const link = document.createElement('a');
            link.href = url;
            link.rel = 'noopener';
            link.style.display = 'none';
            document.body.appendChild(link);
            link.click();
            link.remove();
        } catch {
            // Safe fallback: caller still receives rawbt URL and can open preview modal
        }
    }

    return url;
}

export function stripEscPosForPreview(escPosPayload: string): string {
    return escPosPayload
        .replace(/\x1D\x56\x41[\x00-\xFF]/g, '')
        .replace(/\x1D\x56[\x00-\x01]/g, '')
        .replace(/\x1B\x40|\x1B\x61[\x00-\x02]|\x1B\x45[\x00-\x01]|\x1D\x21[\x00-\xFF]/g, '')
        .replace(/\r\n?/g, '\n')
        .replace(/[\x00-\x09\x0B-\x1F\x7F]/g, '')
        .replace(/\n+$/, '');
}
