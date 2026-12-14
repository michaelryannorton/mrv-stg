import en from '@/lang/en';
import { Fragment, type ReactNode } from 'react';

// Text by key. One language so far; choosing a dictionary by the reader's language comes here.

export type MessageKey = keyof typeof en;

/** The keys that come in a ".one" and ".other" pair, named without the ending. */
export type PluralKey = { [K in MessageKey]: K extends `${infer Base}.one` ? Base : never }[MessageKey];

type Values = Record<string, string | number>;

const dictionary: Record<MessageKey, string> = en;

export function t(key: MessageKey, values: Values = {}): string {
    return dictionary[key].replace(/\{(\w+)\}/g, (whole, name: string) => (name in values ? String(values[name]) : whole));
}

/** A count with its noun. */
export function plural(key: PluralKey, count: number): string {
    return t(`${key}.${count === 1 ? 'one' : 'other'}` as MessageKey, { count });
}

/** A sentence with elements inside it, such as a link: the whole sentence stays one entry to translate. */
export function rich(key: MessageKey, parts: Record<string, ReactNode>): ReactNode {
    return dictionary[key].split(/(\{\w+\})/).map((piece, index) => {
        const name = piece.match(/^\{(\w+)\}$/)?.[1];

        return <Fragment key={index}>{name !== undefined && name in parts ? parts[name] : piece}</Fragment>;
    });
}
