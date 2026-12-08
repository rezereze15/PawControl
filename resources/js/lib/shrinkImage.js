/**
 * Shrink a photo in the browser before it is uploaded.
 *
 * Phone photos are often 3–8 MB and 4000px wide, but the app only shows them
 * as avatars, so they are scaled to fit `maxSize` and re-encoded as WebP
 * (JPEG where the browser cannot encode WebP). If anything fails, or the
 * result is not smaller, the original file is returned unchanged.
 */
export async function shrinkImage(file, { maxSize = 600, quality = 0.8 } = {}) {
    if (!file || !/^image\/(jpeg|png|webp)$/.test(file.type)) return file;

    try {
        // 'from-image' applies the EXIF rotation, so phone photos stay upright.
        const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const scale = Math.min(1, maxSize / Math.max(bitmap.width, bitmap.height));
        const width = Math.round(bitmap.width * scale);
        const height = Math.round(bitmap.height * scale);

        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        canvas.getContext('2d').drawImage(bitmap, 0, 0, width, height);
        bitmap.close();

        let blob = await toBlob(canvas, 'image/webp', quality);
        // Browsers that cannot encode WebP silently return PNG instead.
        if (!blob || blob.type !== 'image/webp') {
            blob = await toBlob(canvas, 'image/jpeg', quality);
        }
        if (!blob || blob.size >= file.size) return file;

        const extension = blob.type === 'image/webp' ? 'webp' : 'jpg';
        const name = file.name.replace(/\.[^.]+$/, '') + '.' + extension;

        return new File([blob], name, { type: blob.type, lastModified: Date.now() });
    } catch {
        return file;
    }
}

function toBlob(canvas, type, quality) {
    return new Promise((resolve) => canvas.toBlob(resolve, type, quality));
}
