/**
 * Media queries read in an extension's worker (design 83), which has no screen: the frame's size and what the browser
 * says of the visitor's are told to it. A query it cannot read matches nothing, as in a page.
 */
import type { Screen } from './wire';

const LENGTH = /^(-?\d*\.?\d+)(px|em|rem)?$/;
const EM = 16;

/**
 * The value of a length, a share ("16/9") or a density ("2dppx"), as numbers that compare.
 *
 * @param text The value.
 */
function number( text: string ): number | null {
	const [ , amount, unit ] = LENGTH.exec( text ) ?? [];
	if ( amount !== undefined ) {
		return Number( amount ) * ( unit === 'em' || unit === 'rem' ? EM : 1 );
	}
	const [ , over, under ] = /^(\d+)\s*\/\s*(\d+)$/.exec( text ) ?? [];
	if ( over !== undefined ) {
		return Number( over ) / Number( under );
	}
	const [ , dots, of ] = /^(\d*\.?\d+)(dppx|x|dpi)$/.exec( text ) ?? [];
	return dots === undefined
		? null
		: Number( dots ) / ( of === 'dpi' ? 96 : 1 );
}

const COMPARES: Record< string, ( a: number, b: number ) => boolean > = {
	'<': ( a, b ) => a < b,
	'<=': ( a, b ) => a <= b,
	'>': ( a, b ) => a > b,
	'>=': ( a, b ) => a >= b,
	'=': ( a, b ) => a === b,
};

/**
 * Whether what stands in one pair of brackets is so; null for what is not known.
 *
 * @param text   "min-width: 600px", "400px <= width < 900px", "hover".
 * @param screen The screen.
 */
function feature( text: string, screen: Screen ): boolean | null {
	const measures: Record< string, number > = {
		width: screen.width,
		height: screen.height,
		'aspect-ratio': screen.width / screen.height,
		resolution: screen.ratio,
		'-webkit-device-pixel-ratio': screen.ratio,
	};
	const measure = ( name: string ): number | undefined =>
		Object.hasOwn( measures, name ) ? measures[ name ] : undefined;
	const [ , name = text, value ] = /^([-\w]+)\s*:\s*(.+)$/.exec( text ) ?? [];
	const [ , webkit = '', bound, bare = name ] =
		/^(-webkit-)?(min|max)-(.+)$/.exec( name ) ?? [];
	const own = measure( webkit + bare );
	if ( own !== undefined ) {
		if ( value === undefined ) {
			return own > 0;
		}
		const limit = number( value );
		if ( limit === null ) {
			return null;
		}
		return (
			COMPARES[ { min: '>=', max: '<=' }[ bound ?? '' ] ?? '=' ]?.(
				own,
				limit
			) ?? null
		);
	}
	if ( name === 'orientation' ) {
		const is = screen.height >= screen.width ? 'portrait' : 'landscape';
		return value === undefined || value === is;
	}
	if ( Object.hasOwn( screen.features, name ) ) {
		const is = screen.features[ name ];
		return value === undefined
			? is !== 'none' && is !== 'no-preference'
			: is === value;
	}
	const sides = text.split( /\s*([<>]=?|=)\s*/ );
	if ( sides.length < 3 || sides.length % 2 === 0 ) {
		return null;
	}
	const values = sides.map( ( side, at ) =>
		at % 2 === 0 ? ( measure( side ) ?? number( side ) ) : null
	);
	let holds = true;
	for ( let at = 1; at < sides.length; at += 2 ) {
		const [ left, right ] = [ values[ at - 1 ], values[ at + 1 ] ];
		const compares = COMPARES[ sides[ at ] ?? '' ];
		if ( left === null || right === null || ! compares ) {
			return null;
		}
		holds = holds && compares( left ?? 0, right ?? 0 );
	}
	return holds;
}

/**
 * Whether a query matches.
 *
 * @param query  "(min-width: 600px) and (hover: hover), print".
 * @param screen The screen.
 */
export function matching( query: string, screen: Screen ): boolean {
	const text = query.trim().toLowerCase();
	if ( text === '' ) {
		return true;
	}
	return text.split( ',' ).some( ( one ) => {
		const [ , not, rest = '' ] =
			/^\s*(not\s+|only\s+)?(.*?)\s*$/.exec( one ) ?? [];
		const parts = rest.split( /\s+and\s+/ ).map( ( part ) => {
			const inside = /^\(\s*(.+?)\s*\)$/.exec( part )?.[ 1 ];
			return inside === undefined
				? ( { all: true, screen: true, print: false }[ part ] ?? null )
				: feature( inside, screen );
		} );
		return (
			! parts.includes( null ) &&
			parts.every( Boolean ) !== ( not?.trim() === 'not' )
		);
	} );
}
