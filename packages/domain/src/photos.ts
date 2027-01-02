import photoBook from '../photos.json';

export interface Photo { /** What is seen. */ alt: string; /** Who took it, as far as it is known. */ by: string; /** Where it is from. */ from: string; /** The point that always stays visible, as parts of the width and the height. */ at: [number, number] }
export const photos = photoBook.photos as unknown as Record<string, Photo>;
/** Photos that suit a kind of reader. */
export const photosFor = photoBook.for as Record<string, string[]>;
/** The screen of ours that lies on a photo, when a post does not say one. */
export const screenFor = photoBook.screens as Record<string, string>;
/** The part of a photo that fills a box, with its point at a third from the top. */
export function cut(photo: [number, number], box: [number, number], at: [number, number], to: [number, number] = [0.5, 0.36]): { x: number; y: number; w: number; h: number } {
    const k = Math.min(photo[0] / box[0], photo[1] / box[1]);
    const [w, h] = [box[0] * k, box[1] * k];
    const hold = (v: number, most: number) => Math.min(Math.max(v, 0), Math.max(0, most));
    return { x: hold(at[0] * photo[0] - to[0] * w, photo[0] - w), y: hold(at[1] * photo[1] - to[1] * h, photo[1] - h), w, h };
}
