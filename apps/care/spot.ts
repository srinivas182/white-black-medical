import * as Location from 'expo-location';

export interface Spot { lat: string; long: string; within: string }
/** Asked once, at this moment. The app never follows anybody. "no": the phone does not let us. */
export async function whereAmI(): Promise<Spot | 'no' | null> {
    try {
        if (!(await Location.requestForegroundPermissionsAsync()).granted) return 'no';
        const found = await Promise.race([Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.Balanced }), new Promise<null>((r) => setTimeout(() => r(null), 12_000))]);
        return found && { lat: String(found.coords.latitude), long: String(found.coords.longitude), within: String(Math.min(100_000, Math.round(found.coords.accuracy ?? 0))) };
    } catch { return null; }
}
