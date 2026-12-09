/**
 * A pasted YouTube or Vimeo link read as the embed the editor stores (`figure[data-embed][data-id][data-hash]`). The
 * same table as Hata\Support\Content\VideoLink on the server:
 *
 * - YouTube: youtube.com/watch?v=ID, youtu.be/ID, youtube.com/shorts/ID, /live/ID, /embed/ID, with or without
 *   www. or m.; the id is 6-20 of A-Z a-z 0-9 _ -.
 * - Vimeo: vimeo.com/ID, vimeo.com/ID/HASH (an unlisted video), player.vimeo.com/video/ID?h=HASH; the id is 6-12
 *   digits, the hash 6-20 of a-f 0-9.
 *
 * A link without a scheme is read as https; any scheme but http and https, and any other host, is refused.
 */

const YOUTUBE_ID = /^[A-Za-z0-9_-]{6,20}$/;

const VIMEO_ID = /^\d{6,12}$/;

const HASH = /^[a-f0-9]{6,20}$/;

/**
 * Whether an embed's id (and hash, which only an unlisted Vimeo video has) fits its provider (EmbedAttributeSanitizer::fits()).
 */
export function videoFits(embed, id, hash = null) {
    if (embed === 'youtube') {
        return YOUTUBE_ID.test(id ?? '') && !hash;
    }

    return embed === 'vimeo' && VIMEO_ID.test(id ?? '') && (!hash || HASH.test(hash));
}

/**
 * @returns {{ embed: 'youtube'|'vimeo', id: string, hash: string|null }|null}
 */
export function parseVideoLink(input) {
    let value = String(input ?? '').trim();

    if (value === '') {
        return null;
    }

    if (!/^[a-z][a-z0-9+.-]*:/i.test(value)) {
        value = `https://${value.replace(/^\/+/, '')}`;
    }

    let url;

    try {
        url = new URL(value);
    } catch {
        return null;
    }

    if (url.protocol !== 'https:' && url.protocol !== 'http:') {
        return null;
    }

    const host = url.hostname.toLowerCase().replace(/^(www|m)\./, '');
    const parts = url.pathname.split('/').filter((part) => part !== '');
    const found = (embed, id, hash = null) => (videoFits(embed, id, hash) ? { embed, id, hash } : null);

    if (host === 'youtube.com') {
        if (parts.length === 1 && parts[0] === 'watch') {
            return found('youtube', url.searchParams.get('v'));
        }

        return parts.length === 2 && ['shorts', 'live', 'embed'].includes(parts[0]) ? found('youtube', parts[1]) : null;
    }

    if (host === 'youtu.be') {
        return parts.length === 1 ? found('youtube', parts[0]) : null;
    }

    if (host === 'vimeo.com') {
        return parts.length === 1 || parts.length === 2 ? found('vimeo', parts[0], parts[1] ?? null) : null;
    }

    if (url.hostname.toLowerCase() === 'player.vimeo.com') {
        return parts.length === 2 && parts[0] === 'video' ? found('vimeo', parts[1], url.searchParams.get('h') || null) : null;
    }

    return null;
}

/**
 * The link an embed was made from, for the video form when an embed is changed.
 */
export function videoLinkOf({ embed, id, hash }) {
    if (embed === 'vimeo') {
        return hash ? `https://vimeo.com/${id}/${hash}` : `https://vimeo.com/${id}`;
    }

    return `https://www.youtube.com/watch?v=${id}`;
}
