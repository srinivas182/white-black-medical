const longest = 2000;

/**
 * Makes a photo small enough for a slow line, before it is sent. It is drawn again here, so the place where it was taken does not even leave the phone.
 * Null: this browser cannot open the file.
 */
export async function shrink(file: File): Promise<{ file: File; look: string } | null> {
    try {
        const picture = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const scale = Math.min(1, longest / Math.max(picture.width, picture.height));
        const page = document.createElement('canvas');
        page.width = Math.round(picture.width * scale);
        page.height = Math.round(picture.height * scale);
        const pen = page.getContext('2d');
        if (!pen) return null;
        pen.fillStyle = '#fff';
        pen.fillRect(0, 0, page.width, page.height);
        pen.drawImage(picture, 0, 0, page.width, page.height);
        picture.close();
        const blob = await new Promise<Blob | null>((done) => page.toBlob(done, 'image/jpeg', 0.85));
        return blob && { file: new File([blob], 'paper.jpg', { type: 'image/jpeg' }), look: page.toDataURL('image/jpeg', 0.5) };
    } catch {
        return null;
    }
}
