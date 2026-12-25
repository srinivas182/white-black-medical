import { areas, type Area } from '@bwm/design';
import { T } from '@bwm/mobile';
import type { ReactNode } from 'react';
import { View } from 'react-native';

export const Tag = ({ area, words }: { area: Area; words: string }) => <View style={{ backgroundColor: areas[area].tint, borderRadius: 14, paddingHorizontal: 11, paddingVertical: 4, alignSelf: 'flex-start' }}><T look="strong" style={{ color: areas[area].ink }}>{words}</T></View>;
export const Row = ({ children }: { children: ReactNode }) => <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 7 }}>{children}</View>;
/** Stops the work: do not hand it over, do not use it. */
export const Stop = ({ words }: { words: string }) => <View accessibilityRole="alert" style={{ backgroundColor: '#fde7ea', borderRadius: 20, padding: 15 }}><T look="head">Stop</T><T>{words}</T></View>;
