import { Image, View } from 'react-native';
import { useSession } from './session';

/** The logo of a centre, on white. The name stands next to it, so a screen reader skips the picture. */
export function CentreLogo({ logo, small }: { logo?: string | null; small?: boolean }) {
    const { api } = useSession();
    if (!logo) return null;
    const size = small ? { width: 60, height: 44 } : { width: 180, height: 60 };
    return (
        <View style={{ backgroundColor: '#fff', borderRadius: 12, alignSelf: 'flex-start' }} accessibilityElementsHidden importantForAccessibility="no-hide-descendants">
            <Image source={{ uri: api.picture(logo) }} style={size} resizeMode="contain" />
        </View>
    );
}
