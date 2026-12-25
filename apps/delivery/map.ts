import { Linking, Platform } from 'react-native';

/** The map of the phone gets the address, and only after a tap. */
export function openMap(address: string): void {
    const to = encodeURIComponent(address.replace(/\s+/g, ' '));
    const web = `https://www.google.com/maps/dir/?api=1&destination=${to}`;
    const own = Platform.OS === 'ios' ? `maps://?daddr=${to}` : Platform.OS === 'android' ? `geo:0,0?q=${to}` : web;
    Linking.openURL(own).catch(() => void Linking.openURL(web).catch(() => undefined));
}
export const call = (phone: string): void => { Linking.openURL(`tel:${phone.replace(/[^\d+]/g, '')}`).catch(() => undefined); };
