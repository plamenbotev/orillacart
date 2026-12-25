/**
 * What a frame has the page around it do past the shop (design 83), after a click: copy a text, save a file, and open an
 * address elsewhere. The page writes anew what it passes on, and shows an address and asks before it opens one.
 */
import { __, sprintf } from '@wordpress/i18n';

const LONGEST_COPY = 100000;
const LARGEST_FILE = 10 * 1024 * 1024;
const LONGEST_NAME = 80;

/** The files a frame may save, by their ending: what is opened to be read, and runs nothing. */
const FILES: Record< string, string > = {
	csv: 'text/csv',
	gif: 'image/gif',
	ics: 'text/calendar',
	jpg: 'image/jpeg',
	json: 'application/json',
	pdf: 'application/pdf',
	png: 'image/png',
	txt: 'text/plain',
	vcf: 'text/vcard',
	webp: 'image/webp',
	xlsx: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
};

/** How long after it shows the question takes no yes: a second click meant for the frame would be one. */
const NOT_YET = 500;

export async function copy( text: unknown ): Promise< void > {
	if ( typeof text !== 'string' || text.length > LONGEST_COPY ) {
		throw new Error(
			`A frame copies a text of at most ${ LONGEST_COPY } characters.`
		);
	}
	const clipboard = navigator.clipboard as Clipboard | undefined;
	if ( ! clipboard ) {
		throw new Error( 'This browser copies only on a page with https.' );
	}
	await clipboard.writeText( text );
}

/**
 * A file's name as it is saved: letters, digits, spaces, "-" and "_", and one ending of the list; null for another.
 *
 * @param name The name asked for.
 */
export function fileName(
	name: string
): { name: string; type: string } | null {
	const [ , written = '', ending = '' ] =
		/^(.+)\.([a-z]+)$/i.exec( name.trim() ) ?? [];
	const known = ending.toLowerCase().replace( /^jpeg$/, 'jpg' );
	const kept = written
		.replace( /[^\p{L}\p{M}\p{N} _-]+/gu, '-' )
		.slice( 0, LONGEST_NAME )
		.trim();
	const type = Object.hasOwn( FILES, known ) ? FILES[ known ] : undefined;
	return type && /[\p{L}\p{N}]/u.test( kept )
		? { name: `${ kept }.${ known }`, type }
		: null;
}

export function save(
	payload: { name?: unknown; data?: unknown } | null
): void {
	const file = fileName( String( payload?.name ?? '' ) );
	const data = payload?.data;
	if ( ! file ) {
		throw new Error(
			`A frame saves only these files: ${ Object.keys( FILES ).join(
				', '
			) }.`
		);
	}
	if ( ! ( data instanceof ArrayBuffer ) || data.byteLength > LARGEST_FILE ) {
		throw new Error( 'A frame saves a file of at most 10 MB.' );
	}
	const url = URL.createObjectURL(
		new Blob( [ data ], { type: file.type } )
	);
	const link = document.createElement( 'a' );
	link.href = url;
	link.download = file.name;
	link.click();
	setTimeout( () => URL.revokeObjectURL( url ), 60000 );
}

/**
 * An address outside the site, written anew: a site with https, one email address with a subject and a text, or a
 * telephone number; null for any other.
 *
 * @param asked The address.
 */
export function outside( asked: string ): string | null {
	let url: URL;
	try {
		url = new URL( asked, window.location.href );
	} catch {
		return null;
	}
	if ( url.protocol === 'https:' ) {
		return url.hostname === window.location.hostname ||
			url.username ||
			url.password
			? null
			: url.href;
	}
	let path: string;
	try {
		path = decodeURIComponent( url.pathname );
	} catch {
		return null;
	}
	if ( url.protocol === 'mailto:' ) {
		if (
			! /^[\w.!$'*+/=?^`{|}~-]+@[a-z0-9-]+(?:\.[a-z0-9-]+)+$/i.test(
				path
			)
		) {
			return null;
		}
		const more = [ 'subject', 'body' ].flatMap( ( name ) => {
			const value = url.searchParams.get( name );
			return value === null
				? []
				: [
						`${ name }=${ encodeURIComponent( value.slice( 0, 2000 ) ) }`,
					];
		} );
		return `mailto:${ path
			.split( '@' )
			.map( encodeURIComponent )
			.join( '@' ) }${ more.length > 0 ? `?${ more.join( '&' ) }` : '' }`;
	}
	if ( url.protocol === 'tel:' ) {
		// Digits alone: a phone acts on "*" and "#" without calling anyone.
		const number = path.replace( /[\s().-]/g, '' );
		return /^\+?\d{2,20}$/.test( number ) ? `tel:${ number }` : null;
	}
	return null;
}

/**
 * Shows an address an extension wants opened, and opens it once the visitor says so.
 *
 * @param url  The address, from outside().
 * @param name The extension's name.
 */
export function leave( url: string, name: string ): void {
	if ( document.querySelector( 'dialog[data-orillacart-leaving]' ) ) {
		throw new Error(
			'The visitor is asked about another address already.'
		);
	}
	const dialog = document.createElement( 'dialog' );
	dialog.dataset.orillacartLeaving = '';
	dialog.className = 'orillacart-leaving';
	dialog.style.cssText = 'max-width:min(32rem,90vw);overflow-wrap:anywhere';
	const line = document.createElement( 'p' );
	line.id = 'orillacart-leaving';
	line.textContent = sprintf(
		/* translators: %s: an extension's name */
		__( '“%s” wants to open this address outside the shop:', 'orillacart' ),
		name
	);
	dialog.setAttribute( 'aria-labelledby', line.id );
	const address = document.createElement( 'p' );
	const shown = document.createElement( 'strong' );
	shown.dir = 'ltr';
	shown.textContent = url;
	address.append( shown );
	const stay = document.createElement( 'button' );
	stay.type = 'button';
	stay.className = 'button wp-element-button';
	stay.textContent = __( 'Stay here', 'orillacart' );
	stay.autofocus = true;
	stay.addEventListener( 'click', () => dialog.close() );
	const open = document.createElement( 'a' );
	open.href = url;
	open.rel = 'noopener noreferrer';
	if ( url.startsWith( 'https:' ) ) {
		open.target = '_blank';
	}
	open.textContent = __( 'Open', 'orillacart' );
	const since = Date.now();
	open.addEventListener( 'click', ( event ) => {
		if ( Date.now() - since < NOT_YET ) {
			event.preventDefault();
			return;
		}
		setTimeout( () => dialog.close() );
	} );
	const choice = document.createElement( 'p' );
	choice.append( stay, ' ', open );
	dialog.append( line, address, choice );
	dialog.addEventListener( 'close', () => dialog.remove() );
	document.body.append( dialog );
	dialog.showModal();
}
