/** A link from a chart to the part of the manual that says how to read it. `id` is the section id in `resources/manual`. */
export default function ChartHelp({ id }: { id: string }) {
    return (
        <a className="chart-help" href={`/manual#${id}`}>
            How to read this chart
        </a>
    );
}
