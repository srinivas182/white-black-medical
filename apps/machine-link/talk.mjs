/**
 * How machines hand over a message, down on the line. What stands in the message is read on the server, so a change there needs no visit to the laboratory.
 * Written from openly readable manuals of machines. A real machine can differ: that is found out side by side, before it counts.
 */
export const [STX, ETX, EOT, ENQ, ACK, NAK, LF, VT, CR, ETB, FS] = [0x02, 0x03, 0x04, 0x05, 0x06, 0x15, 0x0a, 0x0b, 0x0d, 0x17, 0x1c];
export const MOST = 1_000_000;

/** Sum of everything after STX up to and with ETX or ETB, as two signs. */
export const checksum = (bytes) => (bytes.reduce((n, b) => n + b, 0) & 0xff).toString(16).toUpperCase().padStart(2, '0');

/**
 * ASTM records in frames. Each frame is answered: ACK only when it is right, and the last one only when the whole message lies safely on the disc.
 * keep(bytes, cut) has to throw when it could not save.
 */
export class Frames {
    #buffer = Buffer.alloc(0);
    #text = Buffer.alloc(0);
    #open = false;
    #last = -1;

    constructor(keep) { this.keep = keep; }

    /** Bytes from the machine. Returns what to answer. */
    take(bytes) {
        const out = [];
        this.#buffer = Buffer.concat([this.#buffer, bytes]);
        while (this.#buffer.length > 0) {
            const first = this.#buffer[0];
            if (first === ENQ) {
                // It starts again. What came before without an end is not thrown away.
                this.end();
                this.#open = true;
                out.push(ACK);
                this.#buffer = this.#buffer.subarray(1);
            } else if (first === EOT) {
                this.end();
                this.#open = false;
                this.#buffer = this.#buffer.subarray(1);
            } else if (first === STX && this.#open) {
                const end = this.#buffer.findIndex((b) => b === ETX || b === ETB);
                if (end === -1 || this.#buffer.length < end + 3) {
                    if (this.#buffer.length > MOST) { this.#buffer = Buffer.alloc(0); out.push(NAK); }
                    break;
                }
                out.push(this.#frame(this.#buffer.subarray(1, end + 1), this.#buffer.subarray(end + 1, end + 3).toString('latin1')) ? ACK : NAK);
                this.#buffer = this.#buffer.subarray(end + 3);
            } else this.#buffer = this.#buffer.subarray(1);
        }
        return Buffer.from(out);
    }

    #frame(inside, sum) {
        const number = inside[0] - 0x30;
        if (checksum(inside) !== sum.toUpperCase() || number < 0 || number > 7) return false;
        // Our answer got lost, so it sent the same one again.
        if (number === this.#last) return true;
        if (number !== (this.#last === -1 ? 1 : (this.#last + 1) % 8)) return false;
        const text = Buffer.concat([this.#text, inside.subarray(1, -1)]);
        if (text.length > MOST) return false;
        // The record L closes a message. It is saved before the machine hears that we have it.
        if (inside.at(-1) === ETX && /(^|[\r\n])L[^A-Za-z0-9\s][^\r\n]*[\r\n]*$/.test(text.toString('latin1'))) {
            try { this.keep(text, false); } catch { return false; }
            this.#text = Buffer.alloc(0);
        } else this.#text = text;
        this.#last = number;
        return true;
    }

    /** The line broke or the machine stopped. What came is kept, and marked as cut. */
    end() {
        if (this.#text.length > 0) { try { this.keep(this.#text, true); } catch { /* It is told in the log of the program. */ } }
        this.#text = Buffer.alloc(0);
        this.#last = -1;
    }
}

/** HL7 version 2 in blocks: VT, the message, FS and CR. */
export class Blocks {
    #buffer = Buffer.alloc(0);

    constructor(keep) { this.keep = keep; }

    take(bytes) {
        const out = [];
        this.#buffer = Buffer.concat([this.#buffer, bytes]);
        for (;;) {
            const from = this.#buffer.indexOf(VT);
            if (from === -1) { this.#buffer = Buffer.alloc(0); break; }
            const end = this.#buffer.indexOf(Buffer.from([FS, CR]), from);
            if (end === -1) {
                if (this.#buffer.length > MOST) { this.#buffer = Buffer.alloc(0); }
                break;
            }
            const message = this.#buffer.subarray(from + 1, end);
            let kept = message.length <= MOST;
            if (kept) { try { this.keep(Buffer.from(message), false); } catch { kept = false; } }
            out.push(answer(message.toString('latin1'), kept));
            this.#buffer = this.#buffer.subarray(end + 2);
        }
        return Buffer.concat(out);
    }

    end() {
        const from = this.#buffer.indexOf(VT);
        const rest = from === -1 ? this.#buffer.subarray(0, 0) : this.#buffer.subarray(from + 1);
        if (rest.length > 0) { try { this.keep(Buffer.from(rest), true); } catch { /* The log says it. */ } }
        this.#buffer = Buffer.alloc(0);
    }
}

/** "We have it", with the number of the message. AE: send it again. */
function answer(message, kept) {
    const f = message[3] ?? '|';
    const head = message.split(/[\r\n]/)[0].split(f);
    const signs = head[1] || '^~\\&';
    const event = (head[8] ?? '').split(signs[0])[1] ?? '';
    const now = new Date().toISOString().replace(/\D/g, '').slice(0, 14);
    const lines = [['MSH', signs, head[4] ?? '', head[5] ?? '', head[2] ?? '', head[3] ?? '', now, '', `ACK${event ? signs[0] + event : ''}`, `B${head[9] ?? ''}`.slice(0, 20), head[10] || 'P', head[11] || '2.5'].join(f), ['MSA', kept ? 'AA' : 'AE', head[9] ?? ''].join(f)];
    return Buffer.concat([Buffer.from([VT]), Buffer.from(lines.join('\r') + '\r', 'latin1'), Buffer.from([FS, CR])]);
}
