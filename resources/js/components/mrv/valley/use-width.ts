import { useEffect, useRef, useState } from 'react';

/** The width of a box, followed as it changes; 0 until it is known. */
export function useWidth<T extends HTMLElement = HTMLDivElement>() {
    const ref = useRef<T>(null);
    const [width, setWidth] = useState(0);
    useEffect(() => {
        const node = ref.current;
        if (!node) return;
        const read = () => setWidth(Math.round(node.clientWidth));
        read();
        const watch = new ResizeObserver(read);
        watch.observe(node);

        return () => watch.disconnect();
    }, []);

    return [ref, width] as const;
}
