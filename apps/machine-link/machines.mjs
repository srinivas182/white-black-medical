/** Three made-up machines that talk like real ones, for tests. Names, codes and values are invented. No real machine is copied here. */
import { connect } from 'node:net';
import { ACK, checksum, CR, ENQ, EOT, ETB, ETX, FS, LF, STX, VT } from './talk.mjs';

const stamp = '20270502081500';

/** @param tubes [{ sample, control?, values: [[code, value, unit, flag?, comment?]] }] */
export const astmText = (tubes) => [`H|\\^&|||Testalyser^1.0|||||||P|1|${stamp}`, ...tubes.flatMap((t, i) => [`P|${i + 1}`, `O|1|${t.sample}||^^^ALL|R||||||${t.control ? 'Q' : 'N'}`, ...t.values.flatMap(([code, value, unit = '', flag = '', words = ''], k) => [`R|${k + 1}|^^^${code}|${value}|${unit}||${flag}||F||||${stamp}`, ...(words ? [`C|1|I|${words}|G`] : [])])]), 'L|1|N'].join('\r') + '\r';

export const hl7Text = (tubes, id = '1') => [`MSH|^~\\&|Testcounter|LAB|||${stamp}||ORU^R01^ORU_R01|${id}|P|2.5.1`, ...tubes.flatMap((t, i) => [`PID|${i + 1}`, `OBR|${i + 1}||${t.sample}|ALL^Everything`, ...t.values.map(([code, value, unit = '', flag = ''], k) => `OBX|${k + 1}|NM|${code}^${code}||${value}|${unit}||${flag}|||F`), ...(t.control ? [`SPM|${i + 1}|${t.sample}||BLD|||||||Q`] : [])])].join('\r') + '\r';

export const fileText = (tubes) => ['Tube;Test;Result;Unit;Sign', ...tubes.flatMap((t) => t.values.map(([code, value, unit = '', flag = '']) => [t.sample, code, value, unit, flag].join(';')))].join('\r\n') + '\r\n';

/** Cuts the text into frames of at most "size" letters. */
export function frames(text, size = 240) {
    const out = [];
    for (let i = 0, n = 1; i < text.length; i += size, n = (n + 1) % 8) {
        const inside = Buffer.concat([Buffer.from(`${n}${text.slice(i, i + size)}`, 'latin1'), Buffer.from([i + size < text.length ? ETB : ETX])]);
        out.push(Buffer.concat([Buffer.from([STX]), inside, Buffer.from(checksum(inside), 'latin1'), Buffer.from([CR, LF])]));
    }
    return out;
}
export const block = (text) => Buffer.concat([Buffer.from([VT]), Buffer.from(text, 'latin1'), Buffer.from([FS, CR])]);

function line(port) {
    const socket = connect(port, '127.0.0.1');
    let wake = () => {};
    let got = Buffer.alloc(0);
    socket.on('data', (d) => { got = Buffer.concat([got, d]); wake(); });
    return { socket, ask: async (bytes, done) => { got = Buffer.alloc(0); socket.write(bytes); while (!done(got)) await new Promise((go, no) => { const t = setTimeout(() => no(new Error('No answer')), 5000); wake = () => { clearTimeout(t); go(); }; }); return got; } };
}

/** Sends one message as a machine does, and waits for each answer. A frame that is not taken is sent again. */
export async function sendAstm(port, text, size) {
    const l = line(port);
    await l.ask(Buffer.from([ENQ]), (g) => g.length > 0);
    for (const f of frames(text, size)) for (let i = 0; (await l.ask(f, (g) => g.length > 0))[0] !== ACK; i++) if (i > 5) throw new Error('Not taken');
    l.socket.end(Buffer.from([EOT]));
}
export async function sendHl7(port, text) {
    const l = line(port);
    const back = await l.ask(block(text), (g) => g.includes(FS));
    l.socket.end();
    return back.toString('latin1');
}

// node machines.mjs astm 4001 TUBE GLU 5.4 mmol/L
if (process.argv[1]?.endsWith('machines.mjs')) {
    const [way, port, sample, ...v] = process.argv.slice(2);
    const tubes = [{ sample, control: false, values: Array.from({ length: Math.ceil(v.length / 4) }, (_, i) => v.slice(i * 4, i * 4 + 4)) }];
    if (way === 'astm') await sendAstm(Number(port), astmText(tubes)); else await sendHl7(Number(port), hl7Text(tubes, String(Date.now())));
}
