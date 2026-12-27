/** Text with a piece put in place of what is selected, and where the cursor belongs after it. */
export function insertAt(text: string, piece: string, start: number, end: number): { text: string; cursor: number } {
    return { text: text.slice(0, start) + piece + text.slice(end), cursor: start + piece.length };
}
