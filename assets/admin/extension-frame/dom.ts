/**
 * The document an extension's worker has (design 83): Shopify's stand-in DOM (@remote-dom/polyfill), whose hooks tell
 * every change, and what it leaves out that pages count on: `style`, what fields hold, properties that write
 * attributes, `on…` handlers and the elements' methods. Each change becomes a step the frame's window takes.
 *
 * Nothing here protects anything: it runs beside the extension's own code. What may be drawn is decided in draw.ts.
 */
import { HOOKS, HTMLElement as Base, Window } from '@remote-dom/polyfill';

import { EVENTS, METHOD_NAMES, SVG } from './allowed';
import { canvases } from './canvas';
import { PREVENTED } from './prevent';
import { seen } from './seen';
import { matches } from './selectors';
import {
	BODY,
	HEAD,
	ROOT,
	type Drawn,
	type Happened,
	type Start,
	type State,
	type Step,
	type Told,
} from './wire';

export type Mirror = {
	window: Window;
	/** The window's own, which hear at the document what a page's window hears there. */
	listeners: Record< 'addEventListener' | 'removeEventListener', unknown >;
	happen: ( happened: Happened ) => void;
	/** What the window says of the layout. */
	told: ( told: Told ) => void;
	/** The number the window knows a part by, once it is on the screen. */
	idOf: ( node: unknown ) => number;
	/** Sends what has changed so far, now. */
	flush: () => void;
};

/** Properties that write an attribute, by the attribute's name where it differs. */
const TEXTS =
	'title lang dir href src srcset sizes alt type name placeholder htmlFor:for pattern min max step accept autocomplete enterKeyHint inputMode scope label kind srclang loading poster media dateTime:datetime role popover wrap value';
const FLAGS =
	'hidden disabled multiple required readOnly open controls loop autoplay noValidate inert reversed defaultChecked:checked defaultSelected:selected';
const NUMBERS =
	'tabIndex colSpan rowSpan maxLength minLength rows cols width height size span start high low optimum';

const pairs = ( names: string ): Array< [ string, string ] > =>
	names.split( ' ' ).map( ( name ) => {
		const [ property = '', attribute ] = name.split( ':' );
		return [ property, attribute ?? property.toLowerCase() ];
	} );

/** The names of characters HTML writes with an "&" that the library's parser does not know. */
const NAMED: Record< string, string > = {
	nbsp: '\u00a0',
	copy: '©',
	reg: '®',
	trade: '™',
	hellip: '…',
	mdash: '—',
	ndash: '–',
	lsquo: '‘',
	rsquo: '’',
	ldquo: '“',
	rdquo: '”',
	laquo: '«',
	raquo: '»',
	times: '×',
	divide: '÷',
	middot: '·',
	bull: '•',
	deg: '°',
	euro: '€',
	pound: '£',
	yen: '¥',
	cent: '¢',
	larr: '←',
	rarr: '→',
	uarr: '↑',
	darr: '↓',
	check: '✓',
	shy: '\u00ad',
};

const kebab = ( name: string ): string =>
	name === 'cssFloat'
		? 'float'
		: name.replace( /[A-Z]/g, ( letter ) => `-${ letter.toLowerCase() }` );

const DECLARATION = /([-\w]+)\s*:\s*((?:"[^"]*"|'[^']*'|\([^)]*\)|[^;"'(])+)/g;

// An element's `style`: read from its attribute and written back to it, whole.
function styleOf( element: Element ): CSSStyleDeclaration {
	const read = (): Map< string, string > =>
		new Map(
			Array.from(
				( element.getAttribute( 'style' ) ?? '' ).matchAll(
					DECLARATION
				),
				( [ , name = '', value = '' ] ) => [ name, value.trim() ]
			)
		);
	const write = ( name: string, value: unknown, priority = '' ): void => {
		const all = read();
		const text = value === null || value === undefined ? '' : `${ value }`;
		if ( text === '' ) {
			all.delete( name );
		} else {
			all.set( name, priority ? `${ text } !${ priority }` : text );
		}
		element.setAttribute(
			'style',
			Array.from( all, ( [ key, held ] ) => `${ key }: ${ held }` ).join(
				'; '
			)
		);
	};
	const methods: Record< string, unknown > = {
		setProperty: write,
		getPropertyValue: ( name: string ) => read().get( name ) ?? '',
		removeProperty: ( name: string ) => {
			const held = read().get( name ) ?? '';
			write( name, '' );
			return held;
		},
	};
	return new Proxy( {} as CSSStyleDeclaration, {
		has: () => true,
		get: ( _, name ) => {
			if ( typeof name !== 'string' ) {
				return undefined;
			}
			if ( name === 'cssText' ) {
				return element.getAttribute( 'style' ) ?? '';
			}
			return methods[ name ] ?? read().get( kebab( name ) ) ?? '';
		},
		set: ( _, name, value ) => {
			if ( name === 'cssText' ) {
				element.setAttribute( 'style', String( value ) );
			} else if ( typeof name === 'string' ) {
				write( kebab( name ), value );
			}
			return true;
		},
	} );
}

// The library's elements are typed as the browser's; what is added to them here is not.
type Any = any;

/**
 * Whether two parts say the same, whatever the order of their attributes.
 *
 * @param one   A part.
 * @param other Another.
 */
function equal( one: Any, other: Any ): boolean {
	const attributes = ( { attributes: held = [] }: Any ): string =>
		JSON.stringify(
			Array.from( held as Iterable< Attr >, ( { name, value } ) => [
				name,
				value,
			] ).sort()
		);
	return (
		!! other &&
		one.nodeType === other.nodeType &&
		one.nodeName === other.nodeName &&
		( one.data ?? '' ) === ( other.data ?? '' ) &&
		attributes( one ) === attributes( other ) &&
		one.childNodes.length === other.childNodes.length &&
		Array.from( one.childNodes as Iterable< Any > ).every( ( child, at ) =>
			equal( child, other.childNodes[ at ] )
		)
	);
}

export function mirror(
	begin: Start,
	send: ( steps: Step[] ) => void,
	show: ( id: number, picture: ImageBitmap ) => void = () => undefined
): Mirror {
	const window = new Window();
	const page = window.document as Any;
	const ids = new WeakMap< object, number >();
	const nodes = new Map< number, Any >();
	const live = new WeakMap< object, Record< string, unknown > >();
	let steps: Step[] = [];
	const removed: Any[] = [];
	let last = ROOT;
	let waits = false;
	let told = false;

	const know = ( node: Any, id: number ): void => {
		ids.set( node, id );
		nodes.set( id, node );
	};
	know( page.body, BODY );
	know( page.head, HEAD );
	know( page.documentElement, ROOT );

	const forget = ( node: Any ): void => {
		const id = ids.get( node );
		if ( id !== undefined ) {
			ids.delete( node );
			nodes.delete( id );
			layout.forget( id );
		}
		node.childNodes?.forEach( forget );
	};

	const flush = (): void => {
		waits = false;
		steps.push( ...layout.watches() );
		if ( steps.length > 0 ) {
			send( steps );
			steps = [];
		}
		// As the window does after the batch: what was taken out and not put back is let go.
		for ( const node of removed.splice( 0 ) ) {
			if ( ! node.parentNode || ! ids.has( node.parentNode ) ) {
				forget( node );
			}
		}
	};

	const wake = (): void => {
		if ( ! waits ) {
			waits = true;
			queueMicrotask( flush );
		}
	};
	const step = ( taken: Step ): void => {
		steps.push( taken );
		wake();
	};

	// A change to a part the window has; while the window tells one of its own, nothing is sent back.
	const change = ( node: Any, make: ( id: number ) => Step ): void => {
		const id = ids.get( node );
		if ( id !== undefined && ! told ) {
			step( make( id ) );
		}
	};

	const drawn = ( node: Any ): Drawn => {
		const known = ids.get( node );
		if ( known !== undefined ) {
			return known;
		}
		const id = ++last;
		know( node, id );
		if ( node.nodeType === 3 ) {
			return { id, text: node.data };
		}
		if ( node.nodeType !== 1 ) {
			return { id, comment: '' };
		}
		return {
			id,
			name: node.localName,
			...( node.namespaceURI === SVG ? { svg: true } : {} ),
			attributes: Array.from(
				node.attributes as Iterable< Attr >,
				( { name, value } ) => [ name, value ]
			),
			values: Object.entries( live.get( node ) ?? {} ).filter(
				( [ name ] ) =>
					! [ 'files', 'cursor', 'scroll', 'flaw', 'said' ].includes(
						name
					)
			),
			children: Array.from( node.childNodes as Iterable< Any > ).map(
				drawn
			),
		};
	};

	Object.assign( window[ HOOKS ], {
		insertChild: ( into: Any, node: Any, at: number ) =>
			change( into, ( id ) => ( {
				do: 'insert',
				into: id,
				at,
				node: drawn( node ),
			} ) ),
		removeChild: ( from: Any, node: Any ) => {
			const id = ids.get( node );
			if ( ids.has( from ) && id !== undefined ) {
				removed.push( node );
				step( { do: 'remove', id } );
			}
		},
		setText: ( node: Any, text: string ) =>
			change( node, ( id ) => ( { do: 'text', id, text } ) ),
		setAttribute: ( node: Any, name: string, value: string ) =>
			change( node, ( id ) => ( { do: 'attribute', id, name, value } ) ),
		removeAttribute: ( node: Any, name: string ) =>
			change( node, ( id ) => ( {
				do: 'attribute',
				id,
				name,
				value: null,
			} ) ),
		addEventListener: ( _: Any, type: string ) => listen( type ),
	} );

	const listened = new Set< string >();
	const listen = ( type: string ): void => {
		if ( EVENTS.includes( type ) && ! listened.has( type ) ) {
			listened.add( type );
			step( { do: 'listen', to: type } );
		}
	};

	// What a field holds beside its attributes: kept here, and set on the real one.
	const hold = ( node: Any, name: string, value: unknown ): void => {
		// What was wrong with it was wrong with what it held.
		live.set( node, { ...live.get( node ), flaw: '', [ name ]: value } );
		change( node, ( id ) => ( { do: 'set', id, name, value } ) );
	};
	const held = ( node: Any, name: string ): Any => live.get( node )?.[ name ];

	const property = (
		on: object,
		name: string,
		get: ( node: Any ) => unknown,
		set?: ( node: Any, value: Any ) => void
	): void => {
		Object.defineProperty( on, name, {
			configurable: true,
			enumerable: true,
			get() {
				return get( this );
			},
			...( set
				? {
						set( value: unknown ) {
							set( this, value );
						},
					}
				: { set: () => undefined } ),
		} );
	};

	const element = ( window.Element as Any ).prototype;
	const html = Base.prototype as Any;

	// The library's own reads one simple selector: "*" is all it is asked for.
	const every = ( window as Any ).ParentNode.prototype.querySelectorAll;
	const all = ( from: Any, selector: string ): Any[] =>
		selector === '*'
			? every.call( from, '*' )
			: Array.from( every.call( from, '*' ) as Iterable< Any > ).filter(
					( part ) => matches( part, selector, from )
				);
	Object.assign( ( window as Any ).ParentNode.prototype, {
		querySelectorAll( selector: string ) {
			return all( this, selector );
		},
		querySelector( selector: string ) {
			return all( this, selector )[ 0 ] ?? null;
		},
	} );
	Object.assign( element, {
		matches( selector: string ) {
			return matches( this, selector );
		},
		closest( selector: string ) {
			for ( let part = this as Any; part; part = part.parentElement ) {
				if ( matches( part, selector, this ) ) {
					return part;
				}
			}
			return null;
		},
	} );
	( window as Any ).Node.prototype.isSameNode = function ( other: Any ) {
		return other === this;
	};
	( window as Any ).Node.prototype.isEqualNode = function ( other: Any ) {
		return equal( this, other );
	};
	property( element, 'style', styleOf, ( node, value ) =>
		node.setAttribute( 'style', String( value ) )
	);
	for ( const [ name, at ] of [
		[ 'scrollLeft', 0 ],
		[ 'scrollTop', 1 ],
	] as const ) {
		property(
			element,
			name,
			( node ) =>
				held( node, 'scroll' )?.[ at ] ?? held( node, name ) ?? 0,
			( node, value ) => hold( node, name, Number( value ) )
		);
	}
	for ( const [ name, attribute ] of pairs( TEXTS ) ) {
		property(
			html,
			name,
			( node ) => node.getAttribute( attribute ) ?? '',
			( node, value ) => node.setAttribute( attribute, String( value ) )
		);
	}
	for ( const [ name, attribute ] of pairs( FLAGS ) ) {
		property(
			html,
			name,
			( node ) => node.hasAttribute( attribute ),
			( node, value ) =>
				node.toggleAttribute( attribute, Boolean( value ) )
		);
	}
	for ( const [ name, attribute ] of pairs( NUMBERS ) ) {
		property(
			html,
			name,
			( node ) => Number( node.getAttribute( attribute ) ?? 0 ),
			( node, value ) => node.setAttribute( attribute, String( value ) )
		);
	}
	property(
		html,
		'innerText',
		( node ) => node.textContent,
		( node, value ) => {
			node.textContent = value;
		}
	);
	property( html, 'form', ( node ) =>
		node.hasAttribute( 'form' )
			? page.getElementById( node.getAttribute( 'form' ) )
			: node.closest( 'form' )
	);
	for ( const name of METHOD_NAMES ) {
		html[ name ] = function ( ...args: unknown[] ) {
			// After what was changed before it, in the same batch.
			change( this, ( id ) => ( { do: 'call', id, name, with: args } ) );
		};
	}
	// Known here at once: the window answers no call.
	const captured = new WeakMap< object, Set< number > >();
	const { setPointerCapture, releasePointerCapture } = html;
	html.setPointerCapture = function ( pointer: number ) {
		captured.set( this, new Set( captured.get( this ) ).add( pointer ) );
		setPointerCapture.call( this, pointer );
	};
	html.releasePointerCapture = function ( pointer: number ) {
		captured.get( this )?.delete( pointer );
		releasePointerCapture.call( this, pointer );
	};
	html.hasPointerCapture = function ( pointer: number ) {
		return captured.get( this )?.has( pointer ) ?? false;
	};
	const handlers = new WeakMap< object, Record< string, Any > >();
	for ( const type of EVENTS ) {
		// The document's too: React asks it which events there are.
		for ( const on of [ html, page ] ) {
			property(
				on,
				`on${ type }`,
				( node ) => handlers.get( node )?.[ type ] ?? null,
				( node, handler ) => {
					const mine = handlers.get( node ) ?? {};
					node.removeEventListener( type, mine[ type ] ?? null );
					mine[ type ] =
						typeof handler === 'function' ? handler : null;
					node.addEventListener( type, mine[ type ] );
					handlers.set( node, mine );
				}
			);
		}
	}
	const parsed = Object.getOwnPropertyDescriptor( element, 'innerHTML' );
	const named = ( text: unknown ): string =>
		String( text ?? '' ).replace(
			/&([a-z]+);/g,
			( written, name: string ) => NAMED[ name ] ?? written
		);
	property(
		element,
		'innerHTML',
		( node ) => parsed?.get?.call( node ),
		( node, value ) => parsed?.set?.call( node, named( value ) )
	);
	element.insertAdjacentElement = function ( where: string, node: Any ) {
		const how: Record< string, string > = {
			beforebegin: 'before',
			afterbegin: 'prepend',
			beforeend: 'append',
			afterend: 'after',
		};
		this[ how[ where.toLowerCase() ] ?? 'append' ]( node );
		return node;
	};
	element.insertAdjacentHTML = function ( where: string, text: string ) {
		const holder = page.createElement( 'div' );
		holder.innerHTML = text;
		const fragment = page.createDocumentFragment();
		fragment.append(
			...Array.from( holder.childNodes as Iterable< Any > )
		);
		this.insertAdjacentElement( where, fragment );
	};

	// The elements with a life of their own, by the names scripts and libraries ask for them.
	class Input extends Base {}
	class TextArea extends Base {}
	class Select extends Base {}
	class Option extends Base {}
	class Form extends Base {}
	class Button extends Base {}
	class Anchor extends Base {}
	class Image extends Base {}
	class Canvas extends Base {}
	class Dialog extends Base {}
	class IFrame extends Base {}
	canvases( Canvas.prototype, ( canvas, picture ) => {
		// The canvas is on the screen before what is on it.
		flush();
		const id = ids.get( canvas );
		if ( id !== undefined ) {
			show( id, picture );
		}
	} );
	class Slot extends Base {}

	const ticks = ( node: Any ): boolean =>
		[ 'checkbox', 'radio' ].includes( node.type );
	property(
		Input.prototype,
		'value',
		( node ) =>
			held( node, 'value' ) ??
			node.getAttribute( 'value' ) ??
			( ticks( node ) ? 'on' : '' ),
		( node, value ) =>
			// What a box or a button stands for is its attribute; what a field holds is not.
			ticks( node ) ||
			[ 'button', 'submit', 'reset', 'hidden' ].includes( node.type )
				? node.setAttribute( 'value', String( value ?? '' ) )
				: hold( node, 'value', String( value ?? '' ) )
	);
	property(
		Input.prototype,
		'type',
		( node ) => node.getAttribute( 'type' )?.toLowerCase() || 'text',
		( node, value ) => node.setAttribute( 'type', String( value ) )
	);
	property(
		Button.prototype,
		'type',
		( node ) => node.getAttribute( 'type' )?.toLowerCase() || 'submit',
		( node, value ) => node.setAttribute( 'type', String( value ) )
	);
	// Of the circles of one name, one is chosen.
	const others = ( node: Any ): Any[] =>
		node.type === 'radio' && node.name
			? Array.from(
					( node.form ?? page ).querySelectorAll(
						'input'
					) as Iterable< Any >
				).filter(
					( other ) =>
						other !== node &&
						other.type === 'radio' &&
						other.name === node.name &&
						other.checked
				)
			: [];
	property(
		Input.prototype,
		'checked',
		( node ) => held( node, 'checked' ) ?? node.hasAttribute( 'checked' ),
		( node, value ) => {
			if ( value ) {
				others( node ).forEach( ( other ) =>
					hold( other, 'checked', false )
				);
			}
			hold( node, 'checked', Boolean( value ) );
		}
	);
	property(
		Input.prototype,
		'indeterminate',
		( node ) => held( node, 'indeterminate' ) ?? false,
		( node, value ) => hold( node, 'indeterminate', Boolean( value ) )
	);
	property(
		Input.prototype,
		'files',
		( node ) => held( node, 'files' ) ?? []
	);
	property(
		TextArea.prototype,
		'value',
		( node ) => held( node, 'value' ) ?? node.textContent,
		( node, value ) => hold( node, 'value', String( value ?? '' ) )
	);
	property(
		Option.prototype,
		'value',
		( node ) => node.getAttribute( 'value' ) ?? node.textContent.trim(),
		( node, value ) => node.setAttribute( 'value', String( value ) )
	);
	property( Select.prototype, 'type', ( node ) =>
		node.multiple ? 'select-multiple' : 'select-one'
	);
	property( TextArea.prototype, 'type', () => 'textarea' );
	property( Option.prototype, 'index', ( node ) =>
		optionsOf( node.closest( 'select' ) ?? node ).indexOf( node )
	);
	property(
		Option.prototype,
		'label',
		( node ) => node.getAttribute( 'label' ) ?? node.textContent.trim(),
		( node, value ) => node.setAttribute( 'label', String( value ) )
	);
	property( Option.prototype, 'text', ( node ) => node.textContent.trim() );
	for ( const [ name, at ] of [
		[ 'selectionStart', 0 ],
		[ 'selectionEnd', 1 ],
	] as const ) {
		for ( const on of [ Input.prototype, TextArea.prototype ] ) {
			property(
				on,
				name,
				( node ) => held( node, 'cursor' )?.[ at ] ?? 0,
				( node, value ) => {
					const cursor = [ node.selectionStart, node.selectionEnd ];
					cursor[ at ] = value;
					node.setSelectionRange( ...cursor );
				}
			);
		}
	}
	const optionsOf = ( list: Any ): Any[] =>
		Array.from( list.querySelectorAll( 'option' ) as Iterable< Any > );
	const picked = ( option: Any ): boolean =>
		held( option, 'selected' ) ?? option.hasAttribute( 'selected' );
	const chosen = ( list: Any ): Any[] => {
		const options = optionsOf( list );
		const marked = options.filter( picked );
		if ( list.multiple ) {
			return marked;
		}
		// A list of one choice shows its first when none is chosen.
		return marked.length > 0 ? marked.slice( -1 ) : options.slice( 0, 1 );
	};
	property(
		Option.prototype,
		'selected',
		( node ) => {
			const list = node.closest( 'select' );
			return list ? chosen( list ).includes( node ) : picked( node );
		},
		( node, value ) => {
			const list = node.closest( 'select' );
			if ( value && list && ! list.multiple ) {
				optionsOf( list )
					.filter( ( other ) => other !== node && picked( other ) )
					.forEach( ( other ) => hold( other, 'selected', false ) );
			}
			hold( node, 'selected', Boolean( value ) );
		}
	);
	property( Select.prototype, 'options', optionsOf );
	property( Select.prototype, 'selectedOptions', chosen );
	property(
		Select.prototype,
		'selectedIndex',
		( node ) => optionsOf( node ).indexOf( chosen( node )[ 0 ] ),
		( node, value ) =>
			optionsOf( node ).forEach( ( option, at ) => {
				option.selected = at === value;
			} )
	);
	property(
		Select.prototype,
		'value',
		( node ) => chosen( node )[ 0 ]?.value ?? '',
		( node, value ) =>
			optionsOf( node ).forEach( ( option ) => {
				option.selected = option.value === String( value );
			} )
	);
	property( Form.prototype, 'elements', ( node ) => {
		const fields = Array.from(
			page.querySelectorAll(
				'input,select,textarea,button,fieldset,output'
			) as Iterable< Any >
		).filter( ( field ) => field.form === node );
		for ( const field of fields ) {
			for ( const name of [ field.id, field.name ] ) {
				if ( name && ! ( name in fields ) ) {
					Object.defineProperty( fields, name, { value: field } );
				}
			}
		}
		return fields;
	} );
	const requestSubmit = function ( this: Any, by?: Any ): void {
		change( this, ( id ) => ( {
			do: 'submit',
			id,
			by: ids.get( by ) ?? null,
		} ) );
	};
	Object.assign( Form.prototype, { requestSubmit, submit: requestSubmit } );

	// What is wrong with a field: what the extension says of it, else what the browser last did.
	const { setCustomValidity, reportValidity } = html;
	const checks = ( node: Any ): boolean =>
		! node.disabled &&
		! node.hasAttribute( 'readonly' ) &&
		! [ 'hidden', 'button', 'reset' ].includes( node.type );
	const missing = ( node: Any ): boolean => {
		if ( ! node.required ) {
			return false;
		}
		if ( node.type === 'radio' ) {
			// One of those with its name is enough.
			return ! Array.from(
				page.querySelectorAll( 'input' ) as Iterable< Any >
			).some(
				( other ) =>
					other.checked &&
					other.type === 'radio' &&
					other.name === node.name &&
					other.form === node.form
			);
		}
		return ticks( node ) ? ! node.checked : node.value === '';
	};
	const wrong = ( node: Any ): string =>
		checks( node )
			? held( node, 'said' ) ||
				held( node, 'flaw' ) ||
				( missing( node ) ? 'Please fill in this field.' : '' )
			: '';
	for ( const on of [
		Input.prototype,
		TextArea.prototype,
		Select.prototype,
	] ) {
		property( on, 'validationMessage', wrong );
		property( on, 'willValidate', checks );
		property( on, 'validity', ( node ) => ( {
			valid: wrong( node ) === '',
			customError: Boolean( held( node, 'said' ) ),
			valueMissing: missing( node ),
		} ) );
		Object.assign( on, {
			setCustomValidity( this: Any, text: unknown ) {
				live.set( this, {
					...live.get( this ),
					said: String( text ?? '' ),
				} );
				setCustomValidity.call( this, String( text ?? '' ) );
			},
			checkValidity( this: Any ) {
				return wrong( this ) === '';
			},
			reportValidity( this: Any ) {
				reportValidity.call( this );
				return wrong( this ) === '';
			},
		} );
	}
	const holds = ( form: Any ): boolean =>
		form.elements.every(
			( field: Any ) => field.checkValidity?.() ?? true
		);
	Object.assign( Form.prototype, {
		checkValidity( this: Any ) {
			return holds( this );
		},
		reportValidity( this: Any ) {
			reportValidity.call( this );
			return holds( this );
		},
	} );

	const tags: Record< string, typeof Base > = {
		input: Input,
		textarea: TextArea,
		select: Select,
		option: Option,
		form: Form,
		button: Button,
		a: Anchor,
		img: Image,
		canvas: Canvas,
		dialog: Dialog,
		iframe: IFrame,
		slot: Slot,
	};
	const defined = window.customElements.get.bind( window.customElements );
	window.customElements.get = ( name: string ) =>
		( Object.hasOwn( tags, name ) ? tags[ name ] : undefined ) ??
		defined( name ) ??
		( Base as Any );

	// What a script's own elements are made from. One that was in the document before it had a name for them becomes
	// what they are, as in a page.
	let becoming: Any = null;
	const Made = function ( this: Any ): Any {
		const node = becoming;
		if ( ! node ) {
			return Reflect.construct( Base, [], new.target );
		}
		becoming = null;
		return Object.setPrototypeOf( node, new.target.prototype );
	} as unknown as typeof Base;
	Object.defineProperty( Made, 'prototype', { value: Base.prototype } );
	Object.setPrototypeOf( Made, Base );
	const define = window.customElements.define.bind( window.customElements );
	window.customElements.define = ( name: string, Own: Any ) => {
		define( name, Own );
		for ( const node of Array.from(
			page.getElementsByTagName( name ) as Iterable< Any >
		) ) {
			becoming = node;
			try {
				new Own();
			} finally {
				becoming = null;
			}
			for ( const attribute of Own.observedAttributes ?? [] ) {
				if ( node.hasAttribute( attribute ) ) {
					node.attributeChangedCallback?.(
						attribute,
						null,
						node.getAttribute( attribute ),
						null
					);
				}
			}
			node.connectedCallback?.();
		}
	};

	const Native = globalThis.FormData;
	class FieldsData extends Native {
		constructor( form?: Any, by?: Any ) {
			super();
			for ( const field of form?.elements ?? [] ) {
				const { name, type } = field;
				if (
					! name ||
					field.disabled ||
					field.closest( 'fieldset' )?.disabled ||
					( ticks( field ) && ! field.checked ) ||
					[ 'fieldset', 'output' ].includes( field.localName ) ||
					( [ 'button', 'submit', 'reset' ].includes( type ) &&
						field !== by )
				) {
					continue;
				}
				if ( field.localName === 'select' ) {
					chosen( field ).forEach( ( option ) =>
						this.append( name, option.value )
					);
				} else if ( type === 'file' ) {
					field.files.forEach( ( file: File ) =>
						this.append( name, file )
					);
				} else {
					this.append( name, field.value );
				}
			}
		}
	}

	Object.assign( window, {
		HTMLElement: Made,
		HTMLInputElement: Input,
		HTMLTextAreaElement: TextArea,
		HTMLSelectElement: Select,
		HTMLOptionElement: Option,
		HTMLFormElement: Form,
		HTMLButtonElement: Button,
		HTMLAnchorElement: Anchor,
		HTMLImageElement: Image,
		HTMLCanvasElement: Canvas,
		HTMLDialogElement: Dialog,
		HTMLIFrameElement: IFrame,
		HTMLSlotElement: Slot,
		FormData: FieldsData,
		// What is selected of the page's text is the page's to know.
		getSelection: () => ( {
			anchorNode: null,
			anchorOffset: 0,
			focusNode: null,
			focusOffset: 0,
			isCollapsed: true,
			rangeCount: 0,
			removeAllRanges: () => undefined,
			addRange: () => undefined,
			toString: () => '',
		} ),
		innerWidth: begin.size.width,
		innerHeight: begin.size.height,
		devicePixelRatio: begin.size.ratio,
	} );
	const layout = seen(
		window,
		{ screen: begin.size, measured: begin.measured },
		( node ) => ids.get( node as object ),
		( id ) => nodes.get( id ),
		step,
		wake
	);
	page.activeElement = page.body;
	page.readyState = 'loading';

	// The screen's HTML, in the document before the extension's scripts run: the window has drawn it.
	const build = ( part: Drawn, known = true ): Any => {
		if ( typeof part === 'number' || 'comment' in part ) {
			return page.createComment( '' );
		}
		const text = 'text' in part;
		let made;
		if ( text ) {
			made = page.createTextNode( part.text );
		} else {
			made = part.svg
				? page.createElementNS( SVG, part.name )
				: page.createElement( part.name );
		}
		if ( known ) {
			know( made, part.id );
			last = Math.max( last, part.id );
		}
		if ( text ) {
			return made;
		}
		for ( const [ name, value ] of part.attributes ) {
			made.setAttribute( name, value );
		}
		made.append( ...part.children.map( ( child ) => build( child ) ) );
		if ( part.within ) {
			made.content.append(
				...part.within.map( ( child ) => build( child, false ) )
			);
		}
		return made;
	};
	told = true;
	for ( const [ name, value ] of begin.root ) {
		page.documentElement.setAttribute( name, value );
	}
	for ( const [ name, value ] of begin.body ) {
		page.body.setAttribute( name, value );
	}
	page.body.append( ...begin.screen.map( ( part ) => build( part ) ) );
	told = false;

	const keep = ( state: State ): void => {
		const node = nodes.get( state.id );
		if ( ! node ) {
			return;
		}
		const mine: Record< string, unknown > = { ...live.get( node ) };
		if ( state.value !== undefined && ! ticks( node ) ) {
			mine.value = state.value;
		}
		if ( state.checked !== undefined ) {
			if ( state.checked ) {
				others( node ).forEach( ( other ) =>
					live.set( other, { ...live.get( other ), checked: false } )
				);
			}
			mine.checked = state.checked;
		}
		if ( state.flaw !== undefined ) {
			mine.flaw = state.flaw;
		}
		if ( state.cursor ) {
			mine.cursor = state.cursor;
		}
		if ( state.files ) {
			mine.files = state.files;
		}
		if ( state.scroll ) {
			mine.scroll = state.scroll;
		}
		live.set( node, mine );
		if ( state.selected ) {
			optionsOf( node ).forEach( ( option, at ) =>
				live.set( option, {
					...live.get( option ),
					selected: state.selected?.includes( at ) ?? false,
				} )
			);
		}
		if ( state.open !== undefined ) {
			node.toggleAttribute( 'open', state.open );
		}
	};

	// Said once for each event, for who writes the extension: it looks as if it worked.
	const late = new Set< string >();
	const tellLate = ( event: Any, target: Any ): void => {
		const { type } = event;
		if ( ! [ ...PREVENTED, 'wheel' ].includes( type ) ) {
			return;
		}
		const prevent = event.preventDefault;
		event.preventDefault = function () {
			prevent.call( this );
			if (
				! late.has( type ) &&
				! target.closest?.( '[data-oc-prevent]' )
			) {
				late.add( type );
				// eslint-disable-next-line no-console
				console.warn(
					`OrillaCart: preventDefault() on ${ type } comes too late in a frame. Say it beforehand on the element: data-oc-prevent="${
						type === 'keydown' ? `keydown:${ event.key }` : type
					}".`
				);
			}
		};
	};

	const happen = ( happened: Happened ): void => {
		// The window has these already: nothing of them is sent back.
		told = true;
		try {
			happened.states.forEach( keep );
		} finally {
			told = false;
		}
		const target =
			happened.target === 0 ? window : nodes.get( happened.target );
		if ( ! target ) {
			return;
		}
		if ( happened.type === 'resize' ) {
			Object.assign( globalThis, {
				innerWidth: happened.fields.width,
				innerHeight: happened.fields.height,
				devicePixelRatio: happened.fields.ratio,
			} );
			layout.turned( happened.fields );
		}
		if ( happened.type === 'focusin' ) {
			page.activeElement = target;
		} else if ( happened.type === 'focusout' ) {
			page.activeElement = page.body;
		}
		const event = new window.Event( happened.type, {
			bubbles: happened.bubbles,
			cancelable: true,
		} ) as Any;
		Object.assign( event, happened.fields );
		tellLate( event, target );
		event.relatedTarget = nodes.get( happened.related ?? 0 ) ?? null;
		event.submitter = nodes.get( happened.submitter ?? 0 ) ?? null;
		if ( happened.transfer ) {
			const { texts, files } = happened.transfer;
			const transfer = {
				files,
				types: Object.keys( texts ).filter( ( type ) => texts[ type ] ),
				getData: ( type: string ) =>
					texts[ type === 'text' ? 'text/plain' : type ] ?? '',
			};
			event.dataTransfer = transfer;
			event.clipboardData = transfer;
		}
		if ( happened.type === 'lostpointercapture' ) {
			captured.get( target )?.delete( event.pointerId );
		}
		target.dispatchEvent( event );
		if ( happened.type === 'click' && ! event.defaultPrevented ) {
			followed( target );
		}
	};

	// What a click does in a page, when no listener stopped it: open a link, send a form.
	const followed = ( target: Any ): void => {
		const link = target.closest?.( 'a[href]' );
		const href: string = link?.getAttribute( 'href' ) ?? '';
		if ( href.startsWith( '#' ) ) {
			page.getElementById( href.slice( 1 ) )?.scrollIntoView();
		} else if ( href ) {
			( globalThis as Any ).orillacart
				?.navigate( href )
				.catch( () => undefined );
			return;
		}
		const button = target.closest?.( 'button,input' );
		if ( button?.type === 'submit' && ! button.disabled ) {
			button.form?.requestSubmit( button );
		}
	};

	// The library's events stop at the document; a page's window hears them after it.
	const atDocument = ( type: string ): boolean =>
		type === 'DOMContentLoaded' ||
		( EVENTS.includes( type ) && type !== 'load' && type !== 'error' );
	const listeners = Object.fromEntries(
		( [ 'addEventListener', 'removeEventListener' ] as const ).map(
			( name ) => [
				name,
				( type: string, ...rest: unknown[] ) =>
					( window as Any )[ name ].call(
						atDocument( type ) && type !== 'resize' ? page : window,
						type,
						...rest
					),
			]
		)
	) as Mirror[ 'listeners' ];

	return {
		window,
		listeners,
		happen,
		told: ( { measured, observed, features } ) => {
			if ( measured ) {
				layout.measured( measured );
			}
			if ( observed ) {
				layout.observed( observed.by, observed.entries );
			}
			if ( features ) {
				layout.turned( { features } );
			}
		},
		idOf: ( node ) => ids.get( node as object ) ?? 0,
		flush,
	};
}
