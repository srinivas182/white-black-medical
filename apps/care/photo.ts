import { File, Paths } from 'expo-file-system';
import { manipulateAsync, SaveFormat } from 'expo-image-manipulator';
import * as ImagePicker from 'expo-image-picker';
import { Platform } from 'react-native';

/** "no": the phone does not let us. Null: the person went back. In a browser there is no camera, so a file is chosen. */
export async function takePhoto(): Promise<string | 'no' | null> {
    if (Platform.OS !== 'web' && !(await ImagePicker.requestCameraPermissionsAsync()).granted) return 'no';
    const wish: ImagePicker.ImagePickerOptions = { mediaTypes: ['images'], quality: 1, exif: false };
    const found = Platform.OS === 'web' ? await ImagePicker.launchImageLibraryAsync(wish) : await ImagePicker.launchCameraAsync(wish);
    const picture = found.canceled ? undefined : found.assets[0];
    if (!picture) return null;
    // Small, because it often waits for a slow line. Drawn again, so the place inside the photo stays here.
    const size = picture.width >= picture.height ? { width: Math.min(1400, picture.width) } : { height: Math.min(1400, picture.height) };
    return (await manipulateAsync(picture.uri, [{ resize: size }], { compress: 0.7, format: SaveFormat.JPEG })).uri;
}

/** A phone sends a file by its address, the browser preview needs the file itself. */
export async function addPhoto(form: FormData, uri: string): Promise<void> {
    if (Platform.OS === 'web') form.append('picture', await (await fetch(uri)).blob(), 'step.jpg');
    else form.append('picture', { uri, name: 'step.jpg', type: 'image/jpeg' } as unknown as Blob);
}

/** The picture itself, for a phone that has no line now. It goes into the locked box. */
export async function photoWords(uri: string): Promise<string> {
    if (Platform.OS !== 'web') return new File(uri).base64Sync();
    const bytes = new Uint8Array(await (await fetch(uri)).arrayBuffer());
    let text = '';
    for (let i = 0; i < bytes.length; i += 8192) text += String.fromCharCode(...bytes.subarray(i, i + 8192));
    return btoa(text);
}

/** Puts a kept picture into a form. The phone needs a file for a moment: call what comes back when it is sent. */
export function addKept(form: FormData, field: string, words: string): () => void {
    const bytes = Uint8Array.from(atob(words), (c) => c.charCodeAt(0));
    if (Platform.OS === 'web') { form.append(field, new Blob([bytes], { type: 'image/jpeg' }), 'walk.jpg'); return () => undefined; }
    const file = new File(Paths.cache, `walk-${Date.now()}-${Math.round(Math.random() * 1e6)}.jpg`);
    file.write(bytes);
    form.append(field, { uri: file.uri, name: 'walk.jpg', type: 'image/jpeg' } as unknown as Blob);
    return () => { if (file.exists) file.delete(); };
}
