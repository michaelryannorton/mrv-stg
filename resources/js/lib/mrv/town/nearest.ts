/** The town nearest a place, worked out in the browser: a visitor's location is never sent anywhere. */
export function haversineMiles(lat1: number, lon1: number, lat2: number, lon2: number): number {
    const R = 3958.8;
    const toRad = (d: number) => (d * Math.PI) / 180;
    const dLat = toRad(lat2 - lat1);
    const dLon = toRad(lon2 - lon1);
    const a = Math.sin(dLat / 2) ** 2 + Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLon / 2) ** 2;
    return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}

/** The named city nearest a point (cities without coordinates are skipped), or null. */
export function findNearestCity(
    lat: number,
    lon: number,
    cityNames: string[],
    getCity: (name: string) => { lat: number | null; lon: number | null } | undefined,
): { name: string; distanceMiles: number } | null {
    let nearest: string | null = null;
    let nearestDist = Infinity;
    for (const name of cityNames) {
        const city = getCity(name) as { lat: number | null; lon: number | null };
        if (city.lat == null || city.lon == null) continue;
        const d = haversineMiles(lat, lon, city.lat, city.lon);
        if (d < nearestDist) {
            nearestDist = d;
            nearest = name;
        }
    }
    return nearest ? { name: nearest, distanceMiles: nearestDist } : null;
}
