// "12 Kingsway, London WC2B 6XF, United Kingdom" from a venue's (or an event's) address parts.
export function fullAddress(place = {}) {
    return [place.address, [place.city, place.zip_code].filter(Boolean).join(' '), place.country]
        .filter(Boolean)
        .join(', ');
}

export function mapUrl(place = {}) {
    return /^https?:\/\//i.test(place.map_url || '') ? place.map_url : '';
}

const PLACE_FIELDS = ['venue', 'address', 'city', 'zip_code', 'country', 'map_url'];

export function placeOf(source = {}) {
    return Object.fromEntries(PLACE_FIELDS.map(key => [key, source[key] || '']));
}

// Whether the typed venue fields still match a place, ignoring surrounding spaces.
export function samePlace(a = {}, b = {}) {
    return PLACE_FIELDS.every(key => String(a[key] || '').trim() === String(b[key] || '').trim());
}
