import { manipulateAsync, SaveFormat } from 'expo-image-manipulator';
import * as ImagePicker from 'expo-image-picker';
import { Platform } from 'react-native';

export interface Photo { uri: string; wide: number; high: number }
const longest = 2000;

/** "no": the phone does not let us. Null: the person went back. */
export async function takePhoto(from: 'camera' | 'album'): Promise<Photo | 'no' | null> {
    if (from === 'camera' && !(await ImagePicker.requestCameraPermissionsAsync()).granted) return 'no';
    const wish: ImagePicker.ImagePickerOptions = { mediaTypes: ['images'], quality: 1, exif: false };
    const found = from === 'camera' ? await ImagePicker.launchCameraAsync(wish) : await ImagePicker.launchImageLibraryAsync(wish);
    const picture = found.canceled ? undefined : found.assets[0];
    if (!picture) return null;
    // Smaller and drawn again before it is sent: faster on a slow line, and the place of the photo stays here.
    const size = picture.width >= picture.height ? { width: Math.min(longest, picture.width) } : { height: Math.min(longest, picture.height) };
    const small = await manipulateAsync(picture.uri, [{ resize: size }], { compress: 0.85, format: SaveFormat.JPEG });
    return { uri: small.uri, wide: small.width, high: small.height };
}

/** A phone sends a file by its address, the browser preview needs the file itself. */
export async function addPhoto(form: FormData, photo: Photo): Promise<void> {
    if (Platform.OS === 'web') form.append('picture', await (await fetch(photo.uri)).blob(), 'paper.jpg');
    else form.append('picture', { uri: photo.uri, name: 'paper.jpg', type: 'image/jpeg' } as unknown as Blob);
}
