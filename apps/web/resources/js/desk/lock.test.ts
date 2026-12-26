import { expect, test } from 'vitest';
import { makeSafe, openSafe, seal, unseal } from './lock';

test('only the right code opens it, and nothing readable lies there', async () => {
    const safe = await makeSafe('mango-lorry-7', 1000);
    const closed = await seal(safe, { patient: 'Sipho Khumalo' });
    expect(new TextDecoder().decode(closed.data)).not.toContain('Sipho');
    expect(JSON.stringify(safe.open)).not.toContain('"d"');
    expect(await openSafe(safe, 'mango-lorry-8')).toBeNull();
    const key = await openSafe(safe, 'mango-lorry-7');
    expect(await unseal(key!, closed)).toEqual({ patient: 'Sipho Khumalo' });
    expect(key!.extractable).toBe(false);
});

test('a changed box does not open', async () => {
    const safe = await makeSafe('mango-lorry-7', 1000);
    const closed = await seal(safe, { cents: 100 });
    new Uint8Array(closed.data)[0]! ^= 1;
    await expect(unseal((await openSafe(safe, 'mango-lorry-7'))!, closed)).rejects.toThrow();
});
