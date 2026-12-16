/**
 * A QR code for a short web address, drawn here in the browser so that the address is sent nowhere. Byte mode, error
 * correction level M, versions 1 to 10 (up to 213 bytes), with the mask chosen by the standard's four penalty rules.
 */

// By version 1 to 10 at level M: [error correction codewords per block, blocks of the first size, data codewords of
// each, blocks of the second size, data codewords of each].
const BLOCKS: Record<number, [number, number, number, number, number]> = {
    1: [10, 1, 16, 0, 0],
    2: [16, 1, 28, 0, 0],
    3: [26, 1, 44, 0, 0],
    4: [18, 2, 32, 0, 0],
    5: [24, 2, 43, 0, 0],
    6: [16, 4, 27, 0, 0],
    7: [18, 4, 31, 0, 0],
    8: [22, 2, 38, 2, 39],
    9: [22, 3, 36, 2, 37],
    10: [26, 4, 43, 1, 44],
};

const ALIGNMENT: Record<number, number[]> = {
    1: [],
    2: [6, 18],
    3: [6, 22],
    4: [6, 26],
    5: [6, 30],
    6: [6, 34],
    7: [6, 22, 38],
    8: [6, 24, 42],
    9: [6, 26, 46],
    10: [6, 28, 50],
};

const dataCodewords = (version: number): number => {
    const [, a, aData, b, bData] = BLOCKS[version];
    return a * aData + b * bData;
};

/** Reed-Solomon over GF(256) with polynomial 0x11D. */
const EXP: number[] = [];
const LOG: number[] = [];
{
    let x = 1;
    for (let i = 0; i < 255; i++) {
        EXP[i] = x;
        LOG[x] = i;
        x <<= 1;
        if (x & 0x100) {
            x ^= 0x11d;
        }
    }
    for (let i = 255; i < 512; i++) {
        EXP[i] = EXP[i - 255];
    }
}

const multiply = (a: number, b: number): number => (a === 0 || b === 0 ? 0 : EXP[LOG[a] + LOG[b]]);

function generator(degree: number): number[] {
    let poly = [1];
    for (let i = 0; i < degree; i++) {
        const next = new Array<number>(poly.length + 1).fill(0);
        poly.forEach((coefficient, at) => {
            next[at] ^= coefficient;
            next[at + 1] ^= multiply(coefficient, EXP[i]);
        });
        poly = next;
    }
    return poly;
}

function remainder(data: number[], degree: number): number[] {
    const gen = generator(degree);
    const result = new Array<number>(degree).fill(0);
    for (const byte of data) {
        const factor = byte ^ (result.shift() as number);
        result.push(0);
        for (let i = 0; i < degree; i++) {
            result[i] ^= multiply(gen[i + 1], factor);
        }
    }
    return result;
}

function encodeData(bytes: number[], version: number): number[] {
    const bits: number[] = [];
    const push = (value: number, length: number) => {
        for (let i = length - 1; i >= 0; i--) {
            bits.push((value >>> i) & 1);
        }
    };
    push(0b0100, 4);
    push(bytes.length, version < 10 ? 8 : 16);
    bytes.forEach((byte) => push(byte, 8));
    const capacity = dataCodewords(version) * 8;
    push(0, Math.min(4, capacity - bits.length));
    while (bits.length % 8 !== 0) {
        bits.push(0);
    }
    const words: number[] = [];
    for (let i = 0; i < bits.length; i += 8) {
        words.push(parseInt(bits.slice(i, i + 8).join(''), 2));
    }
    for (let pad = 0xec; words.length < dataCodewords(version); pad = pad === 0xec ? 0x11 : 0xec) {
        words.push(pad);
    }
    return words;
}

function interleave(words: number[], version: number): number[] {
    const [ecLength, a, aData, b, bData] = BLOCKS[version];
    const blocks: number[][] = [];
    let at = 0;
    for (let i = 0; i < a + b; i++) {
        const size = i < a ? aData : bData;
        blocks.push(words.slice(at, at + size));
        at += size;
    }
    const ecs = blocks.map((block) => remainder(block, ecLength));
    const out: number[] = [];
    for (let i = 0; i < Math.max(aData, bData); i++) {
        blocks.forEach((block) => i < block.length && out.push(block[i]));
    }
    for (let i = 0; i < ecLength; i++) {
        ecs.forEach((block) => out.push(block[i]));
    }
    return out;
}

const MASKS: ((row: number, col: number) => boolean)[] = [
    (r, c) => (r + c) % 2 === 0,
    (r) => r % 2 === 0,
    (_r, c) => c % 3 === 0,
    (r, c) => (r + c) % 3 === 0,
    (r, c) => (Math.floor(r / 2) + Math.floor(c / 3)) % 2 === 0,
    (r, c) => ((r * c) % 2) + ((r * c) % 3) === 0,
    (r, c) => (((r * c) % 2) + ((r * c) % 3)) % 2 === 0,
    (r, c) => (((r + c) % 2) + ((r * c) % 3)) % 2 === 0,
];

class Grid {
    readonly size: number;
    readonly dark: boolean[][];
    readonly reserved: boolean[][];

    constructor(private readonly version: number) {
        this.size = 17 + 4 * version;
        this.dark = Array.from({ length: this.size }, () => new Array<boolean>(this.size).fill(false));
        this.reserved = Array.from({ length: this.size }, () => new Array<boolean>(this.size).fill(false));
        this.patterns();
    }

    private set(row: number, col: number, dark: boolean) {
        this.dark[row][col] = dark;
        this.reserved[row][col] = true;
    }

    private finder(row: number, col: number) {
        for (let dr = -1; dr <= 7; dr++) {
            for (let dc = -1; dc <= 7; dc++) {
                const r = row + dr;
                const c = col + dc;
                if (r < 0 || c < 0 || r >= this.size || c >= this.size) {
                    continue;
                }
                const edge = Math.max(Math.abs(dr - 3), Math.abs(dc - 3));
                this.set(r, c, edge !== 2 && edge !== 4);
            }
        }
    }

    private patterns() {
        this.finder(0, 0);
        this.finder(0, this.size - 7);
        this.finder(this.size - 7, 0);
        for (let i = 8; i < this.size - 8; i++) {
            this.set(6, i, i % 2 === 0);
            this.set(i, 6, i % 2 === 0);
        }
        const spots = ALIGNMENT[this.version];
        for (const r of spots) {
            for (const c of spots) {
                const onFinder = (r === 6 && c === 6) || (r === 6 && c === spots[spots.length - 1]) || (c === 6 && r === spots[spots.length - 1]);
                if (onFinder) {
                    continue;
                }
                for (let dr = -2; dr <= 2; dr++) {
                    for (let dc = -2; dc <= 2; dc++) {
                        this.set(r + dr, c + dc, Math.max(Math.abs(dr), Math.abs(dc)) !== 1);
                    }
                }
            }
        }
        this.format(0, true);
        if (this.version >= 7) {
            let rem = this.version;
            for (let i = 0; i < 12; i++) {
                rem = (rem << 1) ^ ((rem >>> 11) * 0x1f25);
            }
            const bits = (this.version << 12) | rem;
            for (let i = 0; i < 18; i++) {
                const bit = ((bits >>> i) & 1) === 1;
                const a = this.size - 11 + (i % 3);
                const b = Math.floor(i / 3);
                this.set(b, a, bit);
                this.set(a, b, bit);
            }
        }
    }

    /** Format information for level M and a mask; drawn as reserved on the first pass. */
    format(mask: number, reserve = false) {
        const data = mask; // level M is 00
        let rem = data;
        for (let i = 0; i < 10; i++) {
            rem = (rem << 1) ^ ((rem >>> 9) * 0x537);
        }
        const bits = ((data << 10) | rem) ^ 0x5412;
        const bit = (i: number) => ((bits >>> i) & 1) === 1;
        const put = (col: number, row: number, dark: boolean) => (reserve ? this.set(row, col, dark) : ((this.dark[row][col] = dark), undefined));
        for (let i = 0; i <= 5; i++) {
            put(8, i, bit(i));
        }
        put(8, 7, bit(6));
        put(8, 8, bit(7));
        put(7, 8, bit(8));
        for (let i = 9; i < 15; i++) {
            put(14 - i, 8, bit(i));
        }
        for (let i = 0; i < 8; i++) {
            put(this.size - 1 - i, 8, bit(i));
        }
        for (let i = 8; i < 15; i++) {
            put(8, this.size - 15 + i, bit(i));
        }
        put(8, this.size - 8, true);
    }

    place(codewords: number[]) {
        const bits: boolean[] = [];
        codewords.forEach((word) => {
            for (let i = 7; i >= 0; i--) {
                bits.push(((word >>> i) & 1) === 1);
            }
        });
        let at = 0;
        let upward = true;
        for (let right = this.size - 1; right >= 1; right -= 2) {
            if (right === 6) {
                right = 5;
            }
            for (let step = 0; step < this.size; step++) {
                const row = upward ? this.size - 1 - step : step;
                for (const col of [right, right - 1]) {
                    if (!this.reserved[row][col]) {
                        this.dark[row][col] = at < bits.length ? bits[at] : false;
                        at++;
                    }
                }
            }
            upward = !upward;
        }
    }

    /** A copy with the mask applied to the data modules and the format information drawn. */
    masked(mask: number): boolean[][] {
        const copy = new Grid(this.version);
        copy.dark.forEach((line, r) => this.dark[r].forEach((value, c) => (line[c] = value)));
        for (let r = 0; r < this.size; r++) {
            for (let c = 0; c < this.size; c++) {
                if (!this.reserved[r][c] && MASKS[mask](r, c)) {
                    copy.dark[r][c] = !copy.dark[r][c];
                }
            }
        }
        copy.format(mask);
        return copy.dark;
    }
}

/** The standard's four penalty rules. */
function penalty(m: boolean[][]): number {
    const n = m.length;
    let score = 0;
    const lines: boolean[][] = [];
    for (let i = 0; i < n; i++) {
        lines.push(m[i]);
        lines.push(m.map((row) => row[i]));
    }
    for (const line of lines) {
        let run = 1;
        for (let i = 1; i <= n; i++) {
            if (i < n && line[i] === line[i - 1]) {
                run++;
            } else {
                if (run >= 5) {
                    score += 3 + (run - 5);
                }
                run = 1;
            }
        }
        // 1:1:3:1:1 with four light modules on either side.
        const text = line.map((v) => (v ? '1' : '0')).join('');
        for (const pattern of ['10111010000', '00001011101']) {
            for (let from = text.indexOf(pattern); from !== -1; from = text.indexOf(pattern, from + 1)) {
                score += 40;
            }
        }
    }
    for (let r = 0; r < n - 1; r++) {
        for (let c = 0; c < n - 1; c++) {
            if (m[r][c] === m[r][c + 1] && m[r][c] === m[r + 1][c] && m[r][c] === m[r + 1][c + 1]) {
                score += 3;
            }
        }
    }
    const dark = m.flat().filter(Boolean).length;
    score += Math.floor(Math.abs((dark * 100) / (n * n) - 50) / 5) * 10;
    return score;
}

/** The modules of a code for the text, dark ones true. Throws if the text is longer than 213 bytes. */
export function qrMatrix(text: string, forcedMask?: number): boolean[][] {
    const bytes = Array.from(new TextEncoder().encode(text));
    let version = 1;
    while (version <= 10 && bytes.length + (version < 10 ? 2 : 3) > dataCodewords(version)) {
        version++;
    }
    if (version > 10) {
        throw new Error('The address is too long for a code.');
    }
    const grid = new Grid(version);
    grid.place(interleave(encodeData(bytes, version), version));
    if (forcedMask !== undefined) {
        return grid.masked(forcedMask);
    }
    let best = grid.masked(0);
    let bestScore = penalty(best);
    for (let mask = 1; mask < 8; mask++) {
        const candidate = grid.masked(mask);
        const score = penalty(candidate);
        if (score < bestScore) {
            best = candidate;
            bestScore = score;
        }
    }
    return best;
}

/** The code as an SVG picture: dark squares on white, with the quiet zone of four modules the standard asks for. */
export function qrSvg(text: string, pixels = 4): string {
    const matrix = qrMatrix(text);
    const quiet = 4;
    const side = matrix.length + quiet * 2;
    const path = matrix
        .flatMap((line, r) => line.map((dark, c) => (dark ? `M${c + quiet} ${r + quiet}h1v1h-1z` : '')))
        .join('');

    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${side} ${side}" width="${side * pixels}" height="${side * pixels}" shape-rendering="crispEdges"><rect width="${side}" height="${side}" fill="#fff"/><path d="${path}" fill="#000"/></svg>`;
}
