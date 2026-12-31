/**
 * Page helpers: reloading server-rendered regions, messages, field errors and form bodies.
 */
import { __ } from '@wordpress/i18n';

import type { ApiResult, Violation } from './api';

/** Sent on the document once parts of the page were drawn anew, for what binds to them or starts in them. */
export const DRAWN = 'orillacart:drawn';

/**
 * Marks an element that stays as it is where the page drawn anew has one with the same mark: an extension's frame,
 * which would start again and lose what the shopper did in it.
 */
const STAYS = 'data-orillacart-stays';

/**
 * Replaces the page's regions with the same regions rendered anew: the server's templates stay the only
 * place that knows how the shop looks. A region made of parts (design 86) that shows the same state with the same
 * parts keeps what the owner or an add-on put between them: only its parts are replaced. A form's region is replaced
 * by its parts alone, never whole, as that would lose what the shopper typed and what listens to it.
 * @param  names  Regions to replace.
 * @param  url    The page to render them from.
 * @param  signal Stops the call (a newer one replaces it): it then throws, and nothing on the page changes.
 * @throws {Error} For an address on another site: only the shop's own pages are fetched, whatever a link says.
 * @return The regions on the page the fresh page did not have (a cart emptied meanwhile renders a page without
 *         the checkout's summary): those are left as they were, and the caller decides what to do.
 *         A form whose parts are not those of the fresh page counts as one of them.
 */
export async function reloadRegions(
	names: string[],
	url: string = window.location.href,
	signal?: AbortSignal
): Promise< string[] > {
	const page = new URL( url, window.location.href );
	if ( page.origin !== window.location.origin ) {
		throw new Error( "Only the shop's own pages are reloaded." );
	}
	const response = await fetch( page.href, {
		credentials: 'same-origin',
		cache: 'no-store',
		signal: signal ?? null,
	} );
	if ( ! response.ok ) {
		// An error page has none of the regions: say so rather than leave the page as it was.
		throw new Error( `The page answered ${ response.status }.` );
	}
	const html = await response.text();
	// Stopped while the page was read: a newer call draws the regions.
	if ( signal?.aborted ) {
		throw new DOMException( 'Replaced by a newer call.', 'AbortError' );
	}
	const fresh = new DOMParser().parseFromString( html, 'text/html' );
	const missing: string[] = [];
	for ( const name of names ) {
		const selector = `[data-orillacart-region="${ name }"]`;
		const replacements = fresh.querySelectorAll( selector );
		document.querySelectorAll( selector ).forEach( ( region, index ) => {
			const replacement = replacements[ index ];
			const parts = replacement ? samePage( region, replacement ) : null;
			if (
				! replacement ||
				( ! parts && region instanceof HTMLFormElement )
			) {
				if ( ! missing.includes( name ) ) {
					missing.push( name );
				}
				return;
			}
			if ( parts ) {
				parts.forEach( ( [ part, fresher ] ) =>
					replace( part, fresher )
				);
			} else {
				replace( region, replacement );
			}
		} );
	}
	document.dispatchEvent( new CustomEvent( DRAWN ) );
	return missing;
}

/**
 * Puts the new copy of an element in its place, with what the customer is doing in it.
 * @param old   The element on the page.
 * @param fresh Its new copy, in the page fetched.
 */
function replace( old: Element, fresh: Element ): void {
	const next = document.importNode( fresh, true );
	const restore = keepTyping( old, next );
	const staying = whatStays( old, next );
	if ( staying.length > 0 ) {
		drawAround( old, next, staying );
	} else {
		old.replaceWith( next );
	}
	restore();
}

/** An element that stays, and its copy in the new page, which goes. */
type Staying = [ Element, Element ];

/**
 * The elements marked to stay that the new copy has too, in their order.
 * @param old  The part on the page.
 * @param next Its new copy.
 */
function whatStays( old: Element, next: Element ): Staying[] {
	const copies = Array.from( next.querySelectorAll( `[${ STAYS }]` ) );
	const staying: Staying[] = [];
	old.querySelectorAll( `[${ STAYS }]` ).forEach( ( element ) => {
		const at = copies.findIndex(
			( copy ) =>
				copy.getAttribute( STAYS ) === element.getAttribute( STAYS )
		);
		if ( at !== -1 ) {
			// In their order: none before this one is looked at again.
			staying.push( [ element, copies[ at ]! ] );
			copies.splice( 0, at + 1 );
		}
	} );
	return staying;
}

/**
 * Makes an element what its new copy is without taking out what stays: a frame taken out of the page, even to be put
 * back at once, starts again. One whose place in the new copy is another gives way to its copy.
 * @param old     The element on the page, which stays too.
 * @param next    Its new copy.
 * @param staying What stays in it.
 */
function drawAround( old: Element, next: Element, staying: Staying[] ): void {
	Array.from( old.attributes ).forEach( ( { name } ) => {
		if ( ! next.hasAttribute( name ) ) {
			old.removeAttribute( name );
		}
	} );
	Array.from( next.attributes ).forEach( ( { name, value } ) =>
		old.setAttribute( name, value )
	);
	const fresh = Array.from( next.childNodes );
	const holding = ( parent: Element, element: Element ): Element =>
		Array.from( parent.children ).find( ( child ) =>
			child.contains( element )
		)!;
	// By the new child each is in, the old one that stays there.
	const kept = new Map< Node, { child: Element; inside: Staying[] } >();
	for ( const pair of staying ) {
		const child = holding( old, pair[ 0 ] );
		const copy = holding( next, pair[ 1 ] );
		const known = kept.get( copy );
		const taken = Array.from( kept.values() ).some(
			( other ) => other.child === child
		);
		if ( known?.child === child ) {
			known.inside.push( pair );
		} else if ( ! known && ! taken && child.nodeName === copy.nodeName ) {
			kept.set( copy, { child, inside: [ pair ] } );
		}
	}
	const stay = new Set< Node >(
		Array.from( kept.values() ).map( ( { child } ) => child )
	);
	Array.from( old.childNodes ).forEach( ( child ) => {
		if ( ! stay.has( child ) ) {
			child.remove();
		}
	} );
	let before = old.firstChild;
	for ( const node of fresh ) {
		const held = kept.get( node );
		if ( ! held ) {
			old.insertBefore( node, before );
			continue;
		}
		if ( ! held.inside.some( ( [ element ] ) => element === held.child ) ) {
			drawAround( held.child, node as Element, held.inside );
		}
		before = held.child.nextSibling;
	}
}

/**
 * The parts of a region, each with its new copy; null when the region has none, or its state or its parts are not
 * those the new page shows (the cart is empty now), so that all of it must be replaced.
 * @param region The region on the page.
 * @param fresh  Its new copy.
 */
function samePage(
	region: Element,
	fresh: Element
): [ Element, Element ][] | null {
	const parts = Array.from(
		region.querySelectorAll( '[data-orillacart-part]' )
	);
	const copies = Array.from(
		fresh.querySelectorAll( '[data-orillacart-part]' )
	);
	const pairs: [ Element, Element ][] = [];
	for ( const [ index, part ] of parts.entries() ) {
		const copy = copies[ index ];
		if (
			copy?.getAttribute( 'data-orillacart-part' ) !==
			part.getAttribute( 'data-orillacart-part' )
		) {
			return null;
		}
		pairs.push( [ part, copy ] );
	}
	return pairs.length > 0 &&
		copies.length === parts.length &&
		region.getAttribute( 'data-orillacart-state' ) ===
			fresh.getAttribute( 'data-orillacart-state' )
		? pairs
		: null;
}

/**
 * Carries what the customer is doing in a region over to its new copy: what they typed in a field and did not send
 * (a code half entered while the totals change), and where the keyboard is, so a refresh neither loses the code
 * nor throws a keyboard user back to the top of the page.
 * @param old  The region on the page.
 * @param next Its new copy, not yet on the page.
 * @return Puts the keyboard back, once the new copy is on the page.
 */
function keepTyping( old: Element, next: Element ): () => void {
	old.querySelectorAll< HTMLInputElement | HTMLTextAreaElement >(
		'input[id]:not([type="radio"]):not([type="checkbox"]):not([type="hidden"]), textarea[id]'
	).forEach( ( field ) => {
		const copy = withAttribute( next, 'id', field.id );
		if (
			( copy instanceof HTMLInputElement ||
				copy instanceof HTMLTextAreaElement ) &&
			field.value !== field.defaultValue
		) {
			copy.value = field.value;
		}
	} );
	const focused = old.ownerDocument.activeElement;
	const found =
		focused instanceof HTMLElement && old.contains( focused )
			? sameIn( next, focused )
			: null;

	return () => {
		if ( ! found || ! found.isConnected ) {
			return;
		}
		found.focus( { preventScroll: true } );
		if (
			focused instanceof HTMLInputElement &&
			found instanceof HTMLInputElement &&
			focused.selectionStart !== null
		) {
			try {
				found.setSelectionRange(
					focused.selectionStart,
					focused.selectionEnd
				);
			} catch {
				// Not a field with a caret (a number field).
			}
		}
	};
}

/**
 * The element in a region's new copy that stands where the given one did: by its id, by its name and value (a
 * radio button), or by the data attribute that names what it does (a button "remove this code").
 * @param next    The new copy.
 * @param element The element in the region on the page.
 */
function sameIn( next: Element, element: HTMLElement ): HTMLElement | null {
	if ( element.id ) {
		return withAttribute( next, 'id', element.id );
	}
	const name = element.getAttribute( 'name' );
	if ( name ) {
		const value = element.getAttribute( 'value' );
		return (
			Array.from( next.querySelectorAll< HTMLElement >( '[name]' ) ).find(
				( candidate ) =>
					candidate.getAttribute( 'name' ) === name &&
					candidate.getAttribute( 'value' ) === value
			) ?? null
		);
	}
	const named = Array.from( element.attributes ).find( ( attribute ) =>
		attribute.name.startsWith( 'data-orillacart-' )
	);
	return named ? withAttribute( next, named.name, named.value ) : null;
}

/**
 * Where a form says what happened: its own place, not that of a part inside it, such as the wishlist's button.
 *
 * @param scope The form.
 */
export function messageBox( scope: Element | null ): HTMLElement | null {
	return (
		scope?.querySelector< HTMLElement >(
			':scope > [data-orillacart-message]'
		) ??
		scope?.querySelector< HTMLElement >( '[data-orillacart-message]' ) ??
		null
	);
}

/**
 * The first element in the scope whose attribute has this value; compared rather than put in a selector, so no
 * value needs escaping.
 * @param scope     Where to look.
 * @param attribute The attribute's name.
 * @param value     Its value.
 */
function withAttribute(
	scope: Element,
	attribute: string,
	value: string
): HTMLElement | null {
	return (
		Array.from(
			scope.querySelectorAll< HTMLElement >( `[${ attribute }]` )
		).find( ( element ) => element.getAttribute( attribute ) === value ) ??
		null
	);
}

export function showMessage(
	scope: Element | null,
	text: string,
	kind: 'success' | 'error' = 'success',
	link?: { url: string; label: string }
): void {
	const box = messageBox( scope );
	if ( ! box ) {
		return;
	}
	box.className = `orillacart-message orillacart-message--${ kind }`;
	box.textContent = text;
	if ( link ) {
		const anchor = document.createElement( 'a' );
		anchor.href = link.url;
		anchor.textContent = link.label;
		box.append( ' ', anchor );
	}
}

/**
 * Adds an id to, or takes it from, the ids an attribute lists (aria-describedby), keeping the others: a field's
 * help text stays described when an error comes and goes.
 * @param element   The field.
 * @param attribute The attribute.
 * @param id        The id.
 * @param add       Whether to add it, or take it away.
 */
function toggleToken(
	element: Element,
	attribute: string,
	id: string,
	add: boolean
): void {
	const ids = ( element.getAttribute( attribute ) ?? '' )
		.split( /\s+/ )
		.filter( ( token ) => token !== '' && token !== id );
	if ( add ) {
		ids.push( id );
	}
	if ( ids.length > 0 ) {
		element.setAttribute( attribute, ids.join( ' ' ) );
	} else {
		element.removeAttribute( attribute );
	}
}

function removeError( form: HTMLElement, error: Element ): void {
	form.querySelectorAll(
		`[aria-describedby~="${ CSS.escape( error.id ) }"]`
	).forEach( ( field ) => {
		toggleToken( field, 'aria-describedby', error.id, false );
		field.removeAttribute( 'aria-invalid' );
	} );
	error.remove();
}

function choiceChanged( this: HTMLElement, event: Event ): void {
	const choice = event.target;
	if ( ! ( choice instanceof HTMLInputElement ) || choice.type !== 'radio' ) {
		return;
	}
	const group = choice.closest( 'fieldset' );
	if ( group?.dataset.orillacartField === choice.name ) {
		// A delivery date inside the shipping group can have its own error.
		group
			.querySelectorAll( ':scope > .orillacart-field__error' )
			.forEach( ( error ) => removeError( this, error ) );
	}
}

export function clearErrors( form: HTMLElement ): void {
	form.removeEventListener( 'change', choiceChanged );
	form.querySelectorAll( '.orillacart-field__error' ).forEach( ( error ) =>
		removeError( form, error )
	);
}

function hidden( field: HTMLElement ): boolean {
	// Only choices need a visible box. A file field puts its error next to a hidden value.
	return (
		field.closest( '[hidden], [inert], [aria-hidden="true"]' ) !== null ||
		( field.matches( 'fieldset, input[type="radio"]' ) &&
			field.checkVisibility?.( { visibilityProperty: true } ) === false )
	);
}

function markInvalid( field: HTMLElement, error: HTMLElement ): void {
	field.setAttribute( 'aria-invalid', 'true' );
	toggleToken( field, 'aria-describedby', error.id, true );
}

/**
 * Shows each problem next to its field; returns the problems no field on the form is named for.
 * @param form       The form.
 * @param violations The API's problems, by field.
 */
export function showErrors(
	form: HTMLElement,
	violations: Violation[]
): Violation[] {
	const unplaced: Violation[] = [];
	violations.forEach( ( violation, index ) => {
		const field = form.querySelector< HTMLElement >(
			`[data-orillacart-field="${ CSS.escape( violation.field ) }"]`
		);
		if ( ! field || hidden( field ) ) {
			unplaced.push( violation );
			return;
		}
		const error = document.createElement( 'span' );
		error.className = 'orillacart-field__error';
		error.id = `orillacart-error-${ index }`;
		error.textContent = violation.message;
		markInvalid( field, error );
		if ( field instanceof HTMLFieldSetElement ) {
			field.append( error );
			const choices = Array.from(
				field.querySelectorAll< HTMLInputElement >(
					'input[type="radio"]:not(:disabled)'
				)
			).filter(
				( input ) => input.name === violation.field && ! hidden( input )
			);
			// Where the keyboard enters a group: the chosen option, else the first.
			const choice =
				choices.find( ( input ) => input.checked ) ?? choices[ 0 ];
			if ( choice ) {
				markInvalid( choice, error );
				form.addEventListener( 'change', choiceChanged );
			} else {
				error.tabIndex = -1;
			}
		} else {
			( field.parentElement ?? field ).append( error );
		}
	} );
	form.querySelector< HTMLElement >(
		'[aria-invalid="true"]:not(fieldset), .orillacart-field__error[tabindex]'
	)?.focus();
	return unplaced;
}

/**
 * The message for a failed call, with the problems no field shows.
 * @param result   The failed call.
 * @param unplaced Problems no field shows.
 */
export function failure(
	result: Extract< ApiResult< unknown >, { ok: false } >,
	unplaced: Violation[] = []
): string {
	if ( unplaced.length > 0 ) {
		return unplaced.map( ( violation ) => violation.message ).join( ' ' );
	}
	if ( result.violations.length > 0 ) {
		return __( 'Check the marked fields.', 'orillacart' );
	}
	return (
		result.message || __( 'Something went wrong. Try again.', 'orillacart' )
	);
}

export type Json =
	string | number | boolean | null | Json[] | { [ key: string ]: Json };

export type FieldTypes = {
	/** Fields whose values gather in an array of numbers, such as option_ids. */
	lists?: string[];
	/** Fields sent as numbers; left out when empty. */
	numbers?: string[];
	/** Hidden fields sent as true, like a checked box. */
	flags?: string[];
};

/**
 * The form's enabled fields as the API's JSON: "billing.city" becomes { billing: { city } } and checked
 * boxes are true; `types` names the fields that are arrays, numbers or flags.
 * @param form  The form.
 * @param types Which fields are arrays, numbers or flags.
 */
export function formBody(
	form: HTMLFormElement,
	types: FieldTypes = {}
): Record< string, Json > {
	const body: Record< string, Json > = {};
	for ( const element of Array.from( form.elements ) ) {
		if ( ! (
			element instanceof HTMLInputElement ||
			element instanceof HTMLSelectElement ||
			element instanceof HTMLTextAreaElement
		) ) {
			continue;
		}
		if (
			! element.name ||
			element.disabled ||
			element.closest( 'fieldset:disabled' )
		) {
			continue;
		}
		// Radio buttons of one name are one choice: those of a list name the choice too, as in option_ids[12].
		const name = element.name.replace( /\[[^\]]*\]$/, '' );
		let value: Json = element.value;
		if (
			element instanceof HTMLInputElement &&
			( element.type === 'checkbox' || element.type === 'radio' )
		) {
			if ( ! element.checked ) {
				continue;
			}
			// A checked box is a flag, unless it is one of a list's values.
			value =
				element.type === 'checkbox' && ! types.lists?.includes( name )
					? true
					: element.value;
		}
		if ( types.flags?.includes( name ) ) {
			value = true;
		}
		if (
			types.numbers?.includes( name ) ||
			types.lists?.includes( name )
		) {
			if ( value === '' ) {
				continue;
			}
			value = Number( value );
		}
		const path = name.split( '.' );
		const last = path.pop() as string;
		let target = body;
		for ( const key of path ) {
			const next = target[ key ];
			target =
				next !== null &&
				typeof next === 'object' &&
				! Array.isArray( next )
					? next
					: ( target[ key ] = {} );
		}
		if ( types.lists?.includes( name ) ) {
			const list = Array.isArray( target[ last ] ) ? target[ last ] : [];
			list.push( value );
			target[ last ] = list;
		} else {
			target[ last ] = value;
		}
	}
	return body;
}

/**
 * Keeps a state list to the chosen country's states, and hides it for countries without states.
 * @param scope The element holding the address fields.
 */
export function bindStates( scope: HTMLElement ): void {
	const data =
		document.querySelector( '[data-orillacart-states]' )?.textContent ??
		'{}';
	const states = JSON.parse( data ) as Record<
		string,
		{ code: string; name: string }[]
	>;
	scope
		.querySelectorAll< HTMLSelectElement >( '[data-orillacart-country]' )
		.forEach( ( country ) => {
			country.addEventListener( 'change', () => {
				const address = country.closest( '[data-orillacart-address]' );
				const select = address?.querySelector< HTMLSelectElement >(
					'[data-orillacart-state]'
				);
				const field = address?.querySelector< HTMLElement >(
					'[data-orillacart-state-field]'
				);
				if ( ! select || ! field ) {
					return;
				}
				const list = states[ country.value ] ?? [];
				const placeholder = select.options[ 0 ]?.cloneNode( true );
				select.replaceChildren(
					...( placeholder ? [ placeholder ] : [] )
				);
				for ( const state of list ) {
					select.append( new Option( state.name, state.code ) );
				}
				field.hidden = list.length === 0;
				select.disabled = list.length === 0;
				select.required = list.length > 0;
			} );
		} );
}
