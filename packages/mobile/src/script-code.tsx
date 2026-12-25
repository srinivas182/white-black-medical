import { View } from 'react-native';
import { SvgXml } from 'react-native-svg';

/** The square code for a pharmacy, as the server drew it. */
export function CodePicture({ svg }: { svg: string }) {
    return <View accessible accessibilityRole="image" accessibilityLabel="Code for the pharmacy" style={{ alignSelf: 'center', width: 224, height: 224, backgroundColor: '#fff', borderRadius: 18, padding: 8 }}><SvgXml xml={svg.replace(/^<\?xml[^>]*\?>\s*/, '')} width="100%" height="100%" /></View>;
}
