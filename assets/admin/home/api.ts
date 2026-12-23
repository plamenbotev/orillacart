import apiFetch from '@wordpress/api-fetch';

import type { OrderSummary } from '../orders/api';

export interface Figures {
	orders: number;
	net: string;
	average_order: string;
	items: number;
}

export interface NeedsYouLine {
	/** What waits: attention, on_hold, ship, low_stock, failed_jobs, status_critical, status, or an add-on's id. */
	kind: string;
	text: string;
	count: number;
	/** Where to act: a Shop page and its query ("orders?status=processing"), or a full URL from an add-on. */
	url: string;
	tone: 'attention' | 'warning' | 'info';
}

export interface Tile {
	label: string;
	value: string;
	detail: string;
	url: string;
}

/** The Home screen, as GET /orillacart/v1/home answers. */
export interface Home {
	today: Figures;
	week: Figures & {
		/** How many of the week's orders shoppers' AI agents prepared. */
		from_agents: number;
		/** The net sales of the seven days before. */
		net_before: string;
		series: { date: string; net: string; orders: number }[];
	};
	currency: string;
	needs_you: NeedsYouLine[];
	setup_finished: boolean;
	recent: OrderSummary[];
	tiles: Tile[];
}

/** The key of the home screen's figures in the page's cache (shared/query). */
export const homeKey = [ 'home' ] as const;

export function fetchHome(): Promise< Home > {
	return apiFetch< Home >( { path: '/orillacart/v1/home' } );
}

/**
 * The admin URL of a "needs you" line or tile: a Shop page with its query, an admin page (`admin.php?…`), a path
 * of the site, or an http(s) URL on one of the site's own hosts (those the server says the site has, and the
 * admin's). Anything else (`javascript:`, `//host`, another site's address) is no link: an empty string.
 *
 * @param url The line's url.
 */
export function adminUrl( url: string ): string {
	// A browser drops tabs and line breaks in a URL: "/\t/host" would be "//host".
	if ( /[\s\u0000-\u001f\u007f]/.test( url ) ) {
		return '';
	}
	if ( /^https?:\/\/[^/\\]/i.test( url ) ) {
		return onSite( url ) ? url : '';
	}
	if (
		/^\/(?![/\\])/.test( url ) ||
		/^[a-z0-9_-]+\.php(?:[?#]|$)/i.test( url )
	) {
		return url;
	}
	if ( ! /^[a-z0-9_-]+(?:\?|$)/i.test( url ) ) {
		return '';
	}
	const [ page, query ] = url.split( '?' );

	return `admin.php?page=orillacart-${ page }${ query ? `&${ query }` : '' }`;
}

/**
 * Whether a full address is on one of the site's own hosts, with no user name in it.
 *
 * @param url An http(s) address.
 */
function onSite( url: string ): boolean {
	let parsed: URL;
	try {
		parsed = new URL( url );
	} catch {
		return false;
	}
	const hosts = [
		window.location.hostname,
		...( window.orillacartAdmin?.hosts ?? [] ),
	].map( ( host ) => host.toLowerCase() );

	return (
		( parsed.protocol === 'http:' || parsed.protocol === 'https:' ) &&
		parsed.username === '' &&
		parsed.password === '' &&
		hosts.includes( parsed.hostname.toLowerCase() )
	);
}
