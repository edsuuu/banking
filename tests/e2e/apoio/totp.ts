import { createHmac } from 'node:crypto';

export class Totp {
    private static readonly ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private static readonly STEP_IN_MS = 30_000;

    static code(secret: string, stepsAhead = 0): string {
        const counter = Buffer.alloc(8);
        counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / this.STEP_IN_MS) + stepsAhead));

        const digest = createHmac('sha1', this.decode(secret)).update(counter).digest();
        const offset = digest[digest.length - 1] & 0x0f;
        const code = (digest.readUInt32BE(offset) & 0x7fffffff) % 1_000_000;

        return String(code).padStart(6, '0');
    }

    private static decode(secret: string): Buffer {
        const bits = [...secret.replace(/=+$/, '')].map((letter) => this.ALPHABET.indexOf(letter).toString(2).padStart(5, '0')).join('');
        const bytes = bits.match(/.{8}/g) ?? [];

        return Buffer.from(bytes.map((byte) => Number.parseInt(byte, 2)));
    }
}
