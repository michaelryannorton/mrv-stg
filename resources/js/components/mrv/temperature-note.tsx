/** Where the daily highs and lows on a page come from, with the way to the manual's account of the correction. */
export default function TemperatureNote() {
    return (
        <p className="card-note temperature-note" style={{ marginTop: '8px', maxWidth: '640px' }}>
            Highs and lows come from a weather model, corrected with weather station records.{' '}
            <a href="/manual#source-temperature-correction">How they are corrected</a>.
        </p>
    );
}
