/**
 * Selectors for the worker's document (design 83): the library reads single, simple ones; pages use lists, `:checked`,
 * `:nth-child()` and `[data-x^="a"]`. One that is not known here is an error, as in a browser, never "no match".
 */

/** An element of the worker's document, as far as a selector reads it. */
type Part = {
	localName: string;
	parentElement: Part | null;
	previousElementSibling: Part | null;
	nextElementSibling: Part | null;
	childNodes: ArrayLike< unknown >;
	ownerDocument: { activeElement: unknown; documentElement: unknown };
	getAttribute: ( name: string ) => string | null;
	hasAttribute: ( name: string ) => boolean;
	querySelectorAll: ( name: string ) => Iterable< Part >;
	checked?: boolean;
	selected?: boolean;
};

type Test = ( part: Part, scope: unknown ) => boolean;
/** Tests from the last part back to the first; what joins each to the one before it. */
type Chain = Array< { join: string; tests: Test[] } >;

const NAME = /(?:\\.|[-\w]|[^\x00-\x7f])+/y;
const ATTRIBUTE =
	/\[\s*((?:\\.|[-\w:])+)\s*(?:([~|^$*]?=)\s*(?:"([^"]*)"|'([^']*)'|([^\s\]]+))\s*([iI])?\s*)?\]/y;
const JOIN = /\s*([>+~])\s*|\s+/y;

const unescaped = ( text: string ): string => text.replace( /\\(.)/g, '$1' );

const place = ( part: Part, back: boolean ): number => {
	let at = 1;
	const next = back ? 'nextElementSibling' : 'previousElementSibling';
	for ( let other = part[ next ]; other; other = other[ next ] ) {
		at++;
	}
	return at;
};

const nth = ( rule: string, back: boolean ): Test | null => {
	const text = rule.trim().toLowerCase().replace( /\s+/g, '' );
	const known = { odd: '2n+1', even: '2n' }[ text ] ?? text;
	const read = /^(?:([+-]?\d*)n)?([+-]?\d+)?$/.exec( known );
	if ( ! read || known === '' ) {
		return null;
	}
	const [ , every, from ] = read;
	const step =
		every === undefined
			? 0
			: Number( /\d/.test( every ) ? every : `${ every }1` );
	const start = Number( from ?? 0 );
	return ( part ) => {
		const away = place( part, back ) - start;
		return step === 0 ? away === 0 : away % step === 0 && away / step >= 0;
	};
};

const STATES: Record< string, Test > = {
	checked: ( part ) => part.checked === true || part.selected === true,
	disabled: ( part ) => part.hasAttribute( 'disabled' ),
	enabled: ( part ) =>
		[ 'input', 'button', 'select', 'textarea' ].includes(
			part.localName
		) && ! part.hasAttribute( 'disabled' ),
	required: ( part ) => part.hasAttribute( 'required' ),
	empty: ( part ) => part.childNodes.length === 0,
	focus: ( part ) => part.ownerDocument.activeElement === part,
	root: ( part ) => part.ownerDocument.documentElement === part,
	scope: ( part, scope ) => part === scope,
	'first-child': ( part ) => ! part.previousElementSibling,
	'last-child': ( part ) => ! part.nextElementSibling,
	'only-child': ( part ) =>
		! part.previousElementSibling && ! part.nextElementSibling,
};

const COMPARE: Record< string, ( held: string, asked: string ) => boolean > = {
	'=': ( held, asked ) => held === asked,
	'~=': ( held, asked ) => held.split( /\s+/ ).includes( asked ),
	'|=': ( held, asked ) => held === asked || held.startsWith( `${ asked }-` ),
	'^=': ( held, asked ) => asked !== '' && held.startsWith( asked ),
	'$=': ( held, asked ) => asked !== '' && held.endsWith( asked ),
	'*=': ( held, asked ) => asked !== '' && held.includes( asked ),
};

// Cut where a mark stands outside brackets and quotes.
function cut( text: string ): string[] {
	const parts = [ '' ];
	let depth = 0;
	let quote = '';
	for ( let at = 0; at < text.length; at++ ) {
		const letter = text.charAt( at );
		if ( quote ) {
			quote = letter === quote ? '' : quote;
		} else if ( letter === '"' || letter === "'" ) {
			quote = letter;
		} else if ( letter === '(' || letter === '[' ) {
			depth++;
		} else if ( letter === ')' || letter === ']' ) {
			depth--;
		}
		if ( letter === ',' && depth === 0 && ! quote ) {
			parts.push( '' );
		} else {
			parts[ parts.length - 1 ] += letter;
		}
	}
	return parts;
}

const wrong = ( text: string ): Error =>
	Object.assign( new Error( `“${ text }” is not a selector known here.` ), {
		name: 'SyntaxError',
	} );

function chain( whole: string, inside: boolean ): Chain {
	const text = whole.trim();
	let at = 0;
	const take = ( pattern: RegExp ): RegExpExecArray | null => {
		pattern.lastIndex = at;
		const found = pattern.exec( text );
		at = found ? pattern.lastIndex : at;
		return found;
	};
	const name = (): string => {
		const found = take( NAME );
		if ( ! found ) {
			throw wrong( whole );
		}
		return unescaped( found[ 0 ] );
	};
	/** What stands in the brackets that open here. */
	const within = (): string => {
		const first = text.slice( at + 1 );
		let depth = 1;
		for ( let end = 0; end < first.length; end++ ) {
			depth += { '(': 1, ')': -1 }[ first.charAt( end ) ] ?? 0;
			if ( depth === 0 ) {
				at += end + 2;
				return first.slice( 0, end );
			}
		}
		throw wrong( whole );
	};
	const state = (): Test => {
		const called = name().toLowerCase();
		if ( text.charAt( at ) !== '(' ) {
			const known = Object.hasOwn( STATES, called )
				? STATES[ called ]
				: undefined;
			if ( ! known ) {
				throw wrong( whole );
			}
			return known;
		}
		const asked = within();
		if ( called === 'nth-child' || called === 'nth-last-child' ) {
			const test = nth( asked, called === 'nth-last-child' );
			if ( ! test ) {
				throw wrong( whole );
			}
			return test;
		}
		if ( called === 'has' ) {
			const chains = cut( asked ).map( ( one ) => chain( one, true ) );
			return ( part ) => {
				// What a sibling's test finds is beside the part, not in it.
				const near = part.parentElement ?? part;
				return Array.from( near.querySelectorAll( '*' ) ).some(
					( other ) =>
						chains.some( ( one ) => holds( other, one, 0, part ) )
				);
			};
		}
		const chains = cut( asked ).map( ( one ) => chain( one, false ) );
		const any: Test = ( part, scope ) =>
			chains.some( ( one ) => holds( part, one, 0, scope ) );
		if ( called === 'is' || called === 'where' ) {
			return any;
		}
		if ( called === 'not' ) {
			return ( part, scope ) => ! any( part, scope );
		}
		throw wrong( whole );
	};

	const parts: Chain = [ { join: '', tests: [] } ];
	if ( inside ) {
		// Of :has(): the part itself stands first.
		parts[ 0 ]?.tests.push( ( part, scope ) => part === scope );
		parts.push( { join: take( JOIN )?.[ 1 ] ?? ' ', tests: [] } );
	}
	while ( at < text.length ) {
		const tests = parts[ parts.length - 1 ]?.tests ?? [];
		const letter = text.charAt( at );
		if ( letter === '#' || letter === '.' ) {
			at++;
			const asked = name();
			tests.push( ( part ) =>
				letter === '#'
					? part.getAttribute( 'id' ) === asked
					: ( part.getAttribute( 'class' ) ?? '' )
							.split( /\s+/ )
							.includes( asked )
			);
		} else if ( letter === '[' ) {
			const found = take( ATTRIBUTE );
			if ( ! found ) {
				throw wrong( whole );
			}
			const [ , key = '', how, double, single, bare, loose ] = found;
			const asked = double ?? single ?? bare ?? '';
			const same = ( value: string ): string =>
				loose ? value.toLowerCase() : value;
			tests.push( ( part ) => {
				const held = part.getAttribute( unescaped( key ) );
				return (
					held !== null &&
					( ! how ||
						( COMPARE[ how ]?.( same( held ), same( asked ) ) ??
							false ) )
				);
			} );
		} else if ( letter === ':' ) {
			at++;
			tests.push( state() );
		} else if ( letter === '*' ) {
			at++;
			tests.push( () => true );
		} else if ( tests.length > 0 ) {
			const join = take( JOIN );
			if ( ! join || at === text.length ) {
				throw wrong( whole );
			}
			parts.push( { join: join[ 1 ] ?? ' ', tests: [] } );
		} else {
			const asked = name();
			tests.push(
				( part ) =>
					part.localName === asked ||
					part.localName === asked.toLowerCase()
			);
		}
	}
	if ( parts[ parts.length - 1 ]?.tests.length === 0 ) {
		throw wrong( whole );
	}
	return parts.reverse();
}

function holds( part: Part, all: Chain, at: number, scope: unknown ): boolean {
	const here = all[ at ];
	if ( ! here?.tests.every( ( test ) => test( part, scope ) ) ) {
		return false;
	}
	const beside = here.join === '+' || here.join === '~';
	const step = beside ? 'previousElementSibling' : 'parentElement';
	if ( here.join === '' ) {
		return true;
	}
	for ( let other = part[ step ]; other; other = other[ step ] ) {
		if ( holds( other, all, at + 1, scope ) ) {
			return true;
		}
		if ( here.join === '>' || here.join === '+' ) {
			return false;
		}
	}
	return false;
}

const read = new Map< string, Chain[] >();

/**
 * Whether an element is what a selector asks for.
 *
 * @param part     The element.
 * @param selector The selector, or a list of them.
 * @param scope    What `:scope` is.
 */
export function matches(
	part: unknown,
	selector: string,
	scope: unknown = part
): boolean {
	const text = String( selector );
	let chains = read.get( text );
	if ( ! chains ) {
		chains = cut( text ).map( ( one ) => chain( one, false ) );
		// Selectors with an id in them are as many as the ids.
		if ( read.size > 500 ) {
			read.clear();
		}
		read.set( text, chains );
	}
	return chains.some( ( one ) => holds( part as Part, one, 0, scope ) );
}
