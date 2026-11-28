/** "Show more" under a long list, with how much of it is on screen. */
export default function ShowMore({ shown, total, onMore }: { shown: number; total: number; onMore: () => void }) {
    if (shown >= total) return null;

    return (
        <p className="show-more">
            <button type="button" className="btn-toggle" onClick={onMore}>
                Show more
            </button>
            <span className="card-note">
                {shown} of {total} shown
            </span>
        </p>
    );
}
