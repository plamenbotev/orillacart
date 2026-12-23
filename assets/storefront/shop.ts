/**
 * The shop page's search, filters and sort: plain GET forms and links that work without this script. With it,
 * a change shows the matching products at once: the products, and the blocks in or around them that show the choices
 * (search, filters, sort, count, pages, active filters), are rendered anew on the server for the new address, which the
 * browser's history keeps.
 */
import { reloadRegions } from './dom';

/** The regions a change renders anew: the products, and the blocks that show the same choices. */
const REGIONS = [
	'products-list',
	'products-none',
	'products-search',
	'products-categories',
	'products-layouts',
	'filters',
	'products-sort',
	'products-count',
	'products-pagination',
	'active-filters',
];

const FILTERS = 'details.orillacart-filters';

/** With the script, choices apply as they change: the filters and sort blocks need no button. */
function hideApplyButtons(): void {
	document
		.querySelectorAll< HTMLButtonElement >(
			'.orillacart-product-filters__apply, [data-orillacart-apply]'
		)
		.forEach( ( button ) => {
			button.hidden = true;
		} );
}

/**
 * The address the form would go to, leaving out empty fields.
 * @param form The filters form.
 */
export function filtersUrl( form: HTMLFormElement ): string {
	const url = new URL( form.action, window.location.href );
	url.search = '';
	for ( const [ name, value ] of new FormData( form ) ) {
		if ( typeof value === 'string' && value.trim() !== '' ) {
			url.searchParams.append( name, value );
		}
	}
	return url.toString();
}

/** The latest filters asked for, and the way to stop the one before: an older answer arriving late is dropped. */
let latest: AbortController | null = null;

/**
 * Draws the shop's parts anew. Opened filters stay open: a shopper often chooses more than one.
 * @param url    The address of the products wanted.
 * @param signal Stops it.
 */
async function redraw( url: string, signal: AbortSignal ): Promise< void > {
	const filters = () =>
		Array.from(
			document.querySelectorAll< HTMLDetailsElement >( FILTERS )
		);
	const open = filters().map( ( each ) => each.open );
	await reloadRegions( REGIONS, url, signal );
	filters().forEach( ( each, index ) => {
		each.open = open[ index ] ?? false;
	} );
}

async function show( url: string ): Promise< void > {
	latest?.abort();
	const asked = new AbortController();
	latest = asked;
	document
		.querySelectorAll( '[data-orillacart-region="products-list"]' )
		.forEach( ( region ) => region.setAttribute( 'aria-busy', 'true' ) );
	try {
		await redraw( url, asked.signal );
	} catch {
		if ( ! asked.signal.aborted ) {
			window.location.assign( url );
		}
		return;
	}
	if ( asked.signal.aborted ) {
		return;
	}
	hideApplyButtons();
}

/**
 * Listens on the document, so the form keeps working after its region is replaced.
 */
export function bindShop(): void {
	if (
		! document.querySelector(
			'form[data-orillacart-filters], a[data-orillacart-shop-link]'
		)
	) {
		return;
	}
	hideApplyButtons();
	const go = ( url: string ) => {
		const target = new URL( url, window.location.href );
		// Another site's address is the browser's to go to, as it is without this script: nothing is fetched
		// from it, and only a web address is gone to.
		if ( target.origin !== window.location.origin ) {
			if ( target.protocol === 'https:' || target.protocol === 'http:' ) {
				window.location.assign( target.href );
			}
			return;
		}
		// A filters block on a page without products sends the shopper to the shop page.
		if (
			target.pathname !== window.location.pathname ||
			! document.querySelector(
				'[data-orillacart-region="products-list"]'
			)
		) {
			window.location.assign( url );
			return;
		}
		window.history.pushState( { orillacart: true }, '', url );
		void show( url );
	};
	const apply = ( form: HTMLFormElement ) => go( filtersUrl( form ) );
	// An active filter's link drops it on this very page.
	document.addEventListener( 'click', ( event ) => {
		const link =
			event.target instanceof Element
				? event.target.closest< HTMLAnchorElement >(
						'a[data-orillacart-shop-link]'
					)
				: null;
		// A new tab or window is the browser's to open, and so is another site's page: a link in a page's text
		// may carry the mark too.
		if (
			! link ||
			new URL( link.href, window.location.href ).origin !==
				window.location.origin ||
			event.button !== 0 ||
			event.metaKey ||
			event.ctrlKey ||
			event.shiftKey ||
			event.altKey
		) {
			return;
		}
		event.preventDefault();
		go( link.href );
	} );
	document.addEventListener( 'change', ( event ) => {
		const field = event.target;
		const form =
			field instanceof HTMLElement
				? field.closest< HTMLFormElement >(
						'form[data-orillacart-filters]'
					)
				: null;
		// Words wait for the button or Enter; everything else applies when it changes.
		if (
			form &&
			! ( field instanceof HTMLInputElement && field.type === 'search' )
		) {
			apply( form );
		}
	} );
	document.addEventListener( 'submit', ( event ) => {
		const form = event.target;
		if (
			form instanceof HTMLFormElement &&
			form.matches( 'form[data-orillacart-filters]' )
		) {
			event.preventDefault();
			apply( form );
		}
	} );
	window.addEventListener( 'popstate', () => {
		void show( window.location.href );
	} );
}
