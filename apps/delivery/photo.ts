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
    if (Platform.OS === 'web') form.append('picture', await (await fetch(uri)).blob(), 'goods.jpg');
    else form.append('picture', { uri, name: 'goods.jpg', type: 'image/jpeg' } as unknown as Blob);
}
