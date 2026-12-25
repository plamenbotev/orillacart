/**
 * What an extension's worker may draw in its frame (design 83): the one list of elements, attributes, properties,
 * methods and events, for the admin and the storefront. What is not named here is not drawn. The list leaves out what
 * runs code, moves the frame, loads a document or names an address to send to: script, meta, base, link,
 * object, embed, on…, action, formaction, srcdoc, is, nonce, contenteditable; and `name` on a form and a picture,
 * which would put them in place of the document's own properties. The properties, methods and events are in frame.json,
 * which the reference of the script language reads too: what it tells an extension's writer is what the frame does.
 */

import frame from '../../../companions/orillacart-extensions/config/frame.json';
import { EMBED } from './embeds';

export const HTML = 'http://www.w3.org/1999/xhtml';
export const SVG = 'http://www.w3.org/2000/svg';

const words = ( text: string ): string[] => text.trim().split( /\s+/ );

/** Checks a value and gives it as it is written on the element; null refuses it. */
type Check = ( value: string ) => string | null;

const asWritten: Check = ( value ) => value;

const address =
	( schemes: string[] ): Check =>
	( value ) => {
		if ( value.startsWith( '#' ) ) {
			return value;
		}
		try {
			// Written anew: the browser follows the address that was read here.
			const url = new URL( value, document.baseURI );
			return schemes.includes( url.protocol ) ? url.href : null;
		} catch {
			return null;
		}
	};

/** Where a link leads; a click never follows it, the bridge does. */
const link = address( [ 'http:', 'https:', 'mailto:', 'tel:' ] );
/** A picture, a sound or a film: the frame's policy says from which hosts. */
const media = address( [ 'http:', 'https:', 'data:', 'blob:' ] );
/** One picture of a srcset as a browser reads it: an address without spaces, then its width or density. */
const CANDIDATE = /[\s,]*(\S*[^\s,])(?:\s+(\d+w|\d*\.?\d+x))?\s*(?:,|$)/y;
/**
 * The pictures to choose from, each address checked and written anew; one that does not hold refuses them all.
 *
 * @param value The srcset.
 */
const pictures: Check = ( value ) => {
	const written: string[] = [];
	const rest = value.trim();
	CANDIDATE.lastIndex = 0;
	while ( CANDIDATE.lastIndex < rest.length ) {
		const [ , from, size ] = CANDIDATE.exec( rest ) ?? [];
		const url = from === undefined ? null : media( from );
		if ( url === null ) {
			return null;
		}
		written.push( size ? `${ url } ${ size }` : url );
	}
	return written.join( ', ' );
};
// Another part of the same drawing.
const fragment: Check = ( value ) => ( value.startsWith( '#' ) ? value : null );

const oneOf = ( ...values: string[] ): Check => {
	const known = new Set( values );
	return ( value ) => {
		const lower = value.toLowerCase();
		return known.has( lower ) ? lower : null;
	};
};

/** What the drawing reads of a form: a field named or numbered so would stand in its place. */
const OF_A_FORM = words(
	'localName namespaceURI setAttribute removeAttribute elements reportValidity noValidate'
);
const ownName: Check = ( value ) =>
	value in Node.prototype || OF_A_FORM.includes( value ) ? null : value;

const GLOBAL = new Set(
	words(
		'class title lang dir hidden tabindex role style draggable translate spellcheck inert popover'
	)
);
/** aria-label, data-x-id. */
const NAMED = /^(?:aria|data)-[a-z0-9_.-]+$/;

type Attributes = Record< string, Check >;

const plain = ( names: string ): Attributes =>
	Object.fromEntries( words( names ).map( ( name ) => [ name, asWritten ] ) );

const INPUT_TYPE = oneOf(
	...words(
		'text search email url tel password number range color date datetime-local month week time checkbox radio file hidden button submit reset'
	)
);

/**
 * What a field on the shop's pages may ask the browser to fill in: whatever is not named, a password and a card's
 * number among it, is the shop's and the payment's to ask for, and is not drawn there.
 */
const FILLED_IN = words(
	'on off name honorific-prefix given-name additional-name family-name honorific-suffix nickname organization organization-title email tel tel-national tel-country-code tel-area-code tel-local url photo bday bday-day bday-month bday-year sex language street-address address-line1 address-line2 address-line3 address-level1 address-level2 address-level3 address-level4 country country-name postal-code home work mobile fax pager shipping billing'
);

/**
 * Whether an attribute asks for what an extension's part of the shop's pages may not.
 *
 * @param name  The attribute.
 * @param value Its value.
 */
const asksASecret = ( name: string, value: string ): boolean => {
	const asked = value.toLowerCase().trim();
	return (
		( name === 'type' && asked === 'password' ) ||
		( name === 'autocomplete' &&
			asked
				.split( /\s+/ )
				.some(
					( token ) =>
						token !== '' &&
						! FILLED_IN.includes( token ) &&
						! token.startsWith( 'section-' )
				) )
	);
};

const PLAYER: Attributes = {
	...plain( 'controls autoplay loop muted preload playsinline width height' ),
	src: media,
	poster: media,
};

const HTML_ELEMENTS = new Map< string, Attributes >( [
	...words(
		'div span p h1 h2 h3 h4 h5 h6 hgroup header footer main nav section article aside address search ul dl dt dd menu figure figcaption hr br wbr pre code kbd samp var b i em strong small mark s u sub sup abbr bdi bdo cite dfn ruby rt rp blockquote q table caption thead tbody tfoot tr summary legend datalist picture style'
	).map( ( name ): [ string, Attributes ] => [ name, {} ] ),
	[ 'a', { href: link } ],
	[ 'ol', plain( 'start reversed type' ) ],
	[ 'li', plain( 'value' ) ],
	[ 'time', plain( 'datetime' ) ],
	[ 'del', plain( 'datetime' ) ],
	[ 'ins', plain( 'datetime' ) ],
	[ 'data', plain( 'value' ) ],
	[ 'details', plain( 'open name' ) ],
	[ 'dialog', plain( 'open' ) ],
	[ 'colgroup', plain( 'span' ) ],
	[ 'col', plain( 'span' ) ],
	[ 'td', plain( 'colspan rowspan headers' ) ],
	[ 'th', plain( 'colspan rowspan headers scope abbr' ) ],
	[
		'img',
		{
			...plain( 'alt sizes width height loading decoding' ),
			src: media,
			srcset: pictures,
		},
	],
	[
		'source',
		{
			...plain( 'sizes media type width height' ),
			src: media,
			srcset: pictures,
		},
	],
	[ 'audio', PLAYER ],
	[ 'video', PLAYER ],
	[ 'track', { ...plain( 'kind srclang label default' ), src: media } ],
	[ 'canvas', plain( 'width height' ) ],
	// Empty here: the page around shows the other site over it (embeds.ts).
	[ 'iframe', { ...plain( 'width height' ), src: address( [ 'https:' ] ) } ],
	[ 'form', plain( 'novalidate autocomplete' ) ],
	[
		'input',
		{
			...plain(
				'name value checked placeholder required disabled readonly min max step maxlength minlength pattern multiple accept autocomplete list size inputmode enterkeyhint form'
			),
			type: INPUT_TYPE,
		},
	],
	[
		'button',
		{
			...plain(
				'name value disabled form popovertarget popovertargetaction'
			),
			type: oneOf( 'button', 'submit', 'reset' ),
		},
	],
	[
		'select',
		plain( 'name multiple required disabled size autocomplete form' ),
	],
	[ 'optgroup', plain( 'label disabled' ) ],
	[ 'option', plain( 'label value selected disabled' ) ],
	[
		'textarea',
		plain(
			'name placeholder required disabled readonly rows cols wrap maxlength minlength autocomplete inputmode enterkeyhint form'
		),
	],
	[ 'label', plain( 'for' ) ],
	[ 'fieldset', plain( 'name disabled form' ) ],
	[ 'output', plain( 'name for form' ) ],
	[ 'progress', plain( 'value max' ) ],
	[ 'meter', plain( 'value min max low high optimum' ) ],
] );

/** An element an extension's own code defines; to the frame it is a box with a name. */
const CUSTOM = /^[a-z][a-z0-9]*(?:-[a-z0-9]+)+$/;

const DRAWING = words(
	'x y x1 y1 x2 y2 cx cy r rx ry fx fy fr d dx dy points width height viewBox preserveAspectRatio transform transform-origin pathLength rotate textLength lengthAdjust startOffset side fill fill-opacity fill-rule stroke stroke-width stroke-opacity stroke-dasharray stroke-dashoffset stroke-linecap stroke-linejoin stroke-miterlimit opacity color display visibility overflow clip-path clip-rule clipPathUnits mask maskUnits maskContentUnits filter filterUnits primitiveUnits marker-start marker-mid marker-end markerUnits markerWidth markerHeight refX refY orient patternUnits patternContentUnits patternTransform gradientUnits gradientTransform spreadMethod offset stop-color stop-opacity font-family font-size font-size-adjust font-stretch font-style font-variant font-weight letter-spacing word-spacing text-anchor text-decoration text-rendering dominant-baseline alignment-baseline baseline-shift writing-mode direction unicode-bidi vector-effect shape-rendering image-rendering color-interpolation color-interpolation-filters paint-order pointer-events cursor mix-blend-mode isolation xmlns version in in2 result mode operator k1 k2 k3 k4 stdDeviation edgeMode type values tableValues slope intercept amplitude exponent scale xChannelSelector yChannelSelector radius seed numOctaves baseFrequency stitchTiles order kernelMatrix divisor bias targetX targetY preserveAlpha surfaceScale diffuseConstant specularConstant specularExponent lighting-color flood-color flood-opacity azimuth elevation z pointsAtX pointsAtY pointsAtZ limitingConeAngle'
);
const DRAWN: Attributes = plain( DRAWING.join( ' ' ) );

const TIMING: Attributes = {
	...DRAWN,
	...plain(
		'begin dur end min max restart repeatCount repeatDur from to by calcMode keyTimes keySplines keyPoints additive accumulate path attributeType'
	),
	// What moves is how the drawing looks, never an address.
	attributeName: ( value ) =>
		DRAWING.includes( value ) || value === 'class' ? value : null,
};

const SVG_ELEMENTS = new Map< string, Attributes >( [
	...words(
		'svg g path rect circle ellipse line polyline polygon text tspan title desc defs symbol marker stop clipPath mask switch feBlend feColorMatrix feComponentTransfer feComposite feConvolveMatrix feDiffuseLighting feDisplacementMap feDistantLight feDropShadow feFlood feFuncA feFuncB feFuncG feFuncR feGaussianBlur feMerge feMergeNode feMorphology feOffset fePointLight feSpecularLighting feSpotLight feTile feTurbulence'
	).map( ( name ): [ string, Attributes ] => [ name, DRAWN ] ),
	...words( 'use textPath linearGradient radialGradient pattern filter' ).map(
		( name ): [ string, Attributes ] => [
			name,
			{ ...DRAWN, href: fragment },
		]
	),
	[ 'image', { ...DRAWN, href: media } ],
	...words( 'animate animateTransform animateMotion set' ).map(
		( name ): [ string, Attributes ] => [ name, TIMING ]
	),
	[ 'mpath', { href: fragment } ],
] );

/**
 * The attributes of its own an element may carry; null when the element is not drawn.
 *
 * @param namespace The element's namespace.
 * @param name      Its name, as the namespace writes it.
 */
function elementOf( namespace: string, name: string ): Attributes | null {
	if ( namespace === SVG ) {
		return SVG_ELEMENTS.get( name ) ?? null;
	}
	if ( namespace !== HTML ) {
		return null;
	}
	return HTML_ELEMENTS.get( name ) ?? ( CUSTOM.test( name ) ? {} : null );
}

/**
 * The name an attribute has on the page's element.
 *
 * @param element The element drawn.
 * @param name    The attribute's name, as the worker has it.
 */
export function writtenAs( element: Element, name: string ): string {
	if ( name === 'xlink:href' ) {
		return 'href';
	}
	return element.localName === 'iframe' && name === 'src' ? EMBED : name;
}

export function mayDraw( namespace: string, name: string ): boolean {
	return elementOf( namespace, name ) !== null;
}

/**
 * The attribute as it is set on the element: its name and its value; null when it is not.
 *
 * @param element The element drawn.
 * @param name    The attribute's name.
 * @param value   Its value.
 * @param onShop  Whether the frame is on a page of the shop, not the admin's.
 */
export function attributeOf(
	element: Element,
	name: string,
	value: string,
	onShop = false
): [ string, string ] | null {
	if ( onShop && asksASecret( name.toLowerCase(), value ) ) {
		return null;
	}
	const known = name === 'xlink:href' ? 'href' : name;
	if ( GLOBAL.has( known ) || NAMED.test( known ) ) {
		return [ known, value ];
	}
	if ( known === 'id' || known === 'name' ) {
		if ( ownName( value ) === null ) {
			return null;
		}
		if ( known === 'id' ) {
			return [ known, value ];
		}
	}
	const own = elementOf( element.namespaceURI ?? '', element.localName );
	const check = own && Object.hasOwn( own, known ) ? own[ known ] : undefined;
	const checked = check?.( value ) ?? null;
	return checked === null ? null : [ writtenAs( element, known ), checked ];
}

/** The live values a worker sets: the property, its type, and the elements that have it (all when none is named). */
const PROPERTIES = frame.properties as unknown as Record<
	string,
	[ string, string[] | null ]
>;

export function maySet(
	element: Element,
	name: string,
	value: unknown
): boolean {
	const rule = Object.hasOwn( PROPERTIES, name )
		? PROPERTIES[ name ]
		: undefined;
	return (
		rule !== undefined &&
		typeof value === rule[ 0 ] &&
		( rule[ 1 ]?.includes( element.localName ) ?? true )
	);
}

/** What a worker may have an element do, and which elements (all when none is named). */
const METHODS: Record< string, string[] | null > = frame.methods;

export const METHOD_NAMES = Object.keys( METHODS );

export function mayCall( element: Element, name: string ): boolean {
	const elements = Object.hasOwn( METHODS, name )
		? METHODS[ name ]
		: undefined;
	return (
		elements === null ||
		( elements?.includes( element.localName ) ?? false )
	);
}

/** The events a worker hears of. A submit is not the browser's: the frame may send no form, so its script tells. */
export const EVENTS = frame.events;
