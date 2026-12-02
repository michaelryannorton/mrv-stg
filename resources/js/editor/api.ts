// The editor's own requests. They are plain JSON requests, not Inertia visits, so a save does not redraw the editor.

function headers(): Record<string, string> {
    const token = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
    return {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token[1]) } : {}),
    };
}

/** Resolves with the response body, or throws a message the person editing can act on. */
export async function send<T>(method: 'GET' | 'POST' | 'PUT' | 'DELETE', url: string, body?: unknown): Promise<T> {
    let response: Response;
    try {
        response = await fetch(url, { method, headers: headers(), body: body === undefined ? undefined : JSON.stringify(body) });
    } catch {
        throw new Error('No connection. Your changes are still here; try again.');
    }
    const answer = await response.json().catch(() => ({}));
    if (response.ok) return answer as T;
    if (response.status === 401 || response.status === 419) {
        throw new Error('You were signed out. Sign in again in another tab, then try again here.');
    }
    throw new Error((answer as { message?: string }).message || `That did not work (error ${response.status}).`);
}
