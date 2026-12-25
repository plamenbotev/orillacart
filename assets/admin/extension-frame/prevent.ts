/**
 * What the browser is not to do of its own in an extension's frame (design 83). Its worker hears of a key when the
 * browser has acted on it, so `preventDefault()` there comes too late: the element says it beforehand, for itself
 * and what is in it, in `data-oc-prevent="keydown:ArrowDown keydown:Enter mousedown"`.
 */

const RULE = 'data-oc-prevent';

/** What may be named; a key by its name, `keydown:Control+k`, never all keys at once: Tab must lead out. */
export const PREVENTED = [
	'keydown',
	'beforeinput',
	'mousedown',
	'dragstart',
	'contextmenu',
	'paste',
	'selectstart',
];

/**
 * A key as a rule names it: Enter, Space, Control+k.
 *
 * @param event The key.
 */
export function keyOf( event: KeyboardEvent ): string {
	return [
		event.ctrlKey && event.key !== 'Control' ? 'Control' : '',
		event.altKey && event.key !== 'Alt' ? 'Alt' : '',
		event.metaKey && event.key !== 'Meta' ? 'Meta' : '',
		event.key === ' ' ? 'Space' : event.key,
	]
		.filter( Boolean )
		.join( '+' )
		.toLowerCase();
}

function named( event: Event ): string {
	return event.type === 'keydown'
		? `keydown:${ keyOf( event as KeyboardEvent ) }`
		: event.type;
}

/**
 * Follows the rules the page's elements carry.
 *
 * @param page The frame's page.
 * @return Called when something was drawn: the wheel is heard only once an element asks for it, as scrolling waits for
 *         who hears it.
 */
export function preventing( page: Document ): () => void {
	const follow = ( event: Event ): void => {
		// The browser's own methods, not the element's: a form's field may stand in their place.
		const around = ( from: Element ): Element | null =>
			Element.prototype.closest.call( from, `[${ RULE }]` );
		const rule = named( event );
		let at =
			event.target instanceof Element ? around( event.target ) : null;
		while ( at ) {
			const rules = Element.prototype.getAttribute.call( at, RULE ) ?? '';
			if ( rules.toLowerCase().split( /\s+/ ).includes( rule ) ) {
				event.preventDefault();
				return;
			}
			at = at.parentElement && around( at.parentElement );
		}
	};
	for ( const type of PREVENTED ) {
		page.addEventListener( type, follow, true );
	}
	let wheel = false;
	return () => {
		if ( ! wheel && page.querySelector( `[${ RULE }~="wheel"]` ) ) {
			wheel = true;
			page.addEventListener(
				'wheel',
				( event ) => {
					// A page scrolled past the frame goes on scrolling: only for who is in it.
					if ( page.hasFocus() ) {
						follow( event );
					}
				},
				{ capture: true, passive: false }
			);
		}
	};
}
