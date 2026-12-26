/**
 * What happens in the frame, told to the extension's worker (design 83). The frame never follows a link, sends a
 * form or opens a dropped file: the worker is told, and does what its bridge allows.
 */
import { withoutKeyboard, type Drawing } from './draw';
import { EVENTS } from './allowed';
import type { Happened, State } from './wire';

/** Told whether or not the extension listens: its document keeps what the visitor typed, chose and opened. */
const ALWAYS = [
	'click',
	'input',
	'change',
	'reset',
	'focusin',
	'focusout',
	'toggle',
	'close',
];

/** Many times between two pictures: the worker is told once for each, with the latest. */
const FAST = [ 'pointermove', 'mousemove', 'touchmove', 'wheel', 'scroll' ];

/** What a turn of the wheel adds up to. */
const TURNED = [ 'deltaX', 'deltaY' ] as const;

/** What a worker is told of an event, when the event has it. */
const FIELDS = [
	'detail',
	'button',
	'buttons',
	'clientX',
	'clientY',
	'pageX',
	'pageY',
	'screenX',
	'screenY',
	'offsetX',
	'offsetY',
	'movementX',
	'movementY',
	'deltaX',
	'deltaY',
	'deltaMode',
	'altKey',
	'ctrlKey',
	'metaKey',
	'shiftKey',
	'key',
	'code',
	'keyCode',
	'charCode',
	'which',
	'location',
	'repeat',
	'isComposing',
	'data',
	'inputType',
	'pointerId',
	'pointerType',
	'isPrimary',
	'pressure',
	'width',
	'height',
	'tiltX',
	'tiltY',
	'propertyName',
	'animationName',
	'elapsedTime',
	'oldState',
	'newState',
];

const TEXTS = [ 'text/plain', 'text/html', 'text/uri-list' ];

/**
 * Where the cursor stands; an address or a number field has none to tell.
 *
 * @param field The field.
 */
function cursorOf(
	field: HTMLInputElement | HTMLTextAreaElement
): Pick< State, 'cursor' > {
	const { selectionStart: from, selectionEnd: to } = field;
	return from === null || to === null ? {} : { cursor: [ from, to ] };
}

/**
 * What the browser itself finds wrong with a field.
 *
 * @param field The field.
 */
function flawOf(
	field: HTMLInputElement | HTMLTextAreaElement
): Pick< State, 'flaw' > {
	if ( ! field.validity.customError ) {
		return { flaw: field.validationMessage };
	}
	// What the extension said of it hides the browser's own words.
	const said = field.validationMessage;
	field.setCustomValidity( '' );
	const flaw = field.validationMessage;
	field.setCustomValidity( said );
	return { flaw };
}

function stateOf( node: EventTarget, drawing: Drawing ): State | null {
	const id = drawing.idOf( node );
	if ( ! id || drawing.node( id ) !== node ) {
		return null;
	}
	if ( node instanceof HTMLSelectElement ) {
		return {
			id,
			selected: Array.from( node.selectedOptions, ( option ) =>
				Array.from( node.options ).indexOf( option )
			),
		};
	}
	if ( node instanceof HTMLInputElement ) {
		return node.type === 'file'
			? { id, files: Array.from( node.files ?? [] ) }
			: {
					id,
					value: node.value,
					checked: node.checked,
					...flawOf( node ),
					...cursorOf( node ),
				};
	}
	if ( node instanceof HTMLTextAreaElement ) {
		return {
			id,
			value: node.value,
			...flawOf( node ),
			...cursorOf( node ),
		};
	}
	if (
		node instanceof HTMLDialogElement ||
		node instanceof HTMLDetailsElement
	) {
		return { id, open: node.open };
	}
	return null;
}

const fieldsOf = ( form: HTMLFormElement, drawing: Drawing ): State[] =>
	Array.from( form.elements ).flatMap(
		( field ) => stateOf( field, drawing ) ?? []
	);

export type Hearing = {
	listen: ( type: string ) => void;
	submit: ( form: HTMLFormElement, by: number | null ) => void;
};

export function hearing(
	page: Document,
	drawing: () => Drawing,
	tell: ( happened: Happened ) => void
): Hearing {
	const heard = new Set< string >();

	const statesAt = ( event: Event ): State[] => {
		const { target } = event;
		if ( event.type === 'reset' && target instanceof HTMLFormElement ) {
			return fieldsOf( target, drawing() );
		}
		if ( event.type === 'scroll' && target instanceof Element ) {
			const id = drawing().idOf( target );
			return id
				? [ { id, scroll: [ target.scrollLeft, target.scrollTop ] } ]
				: [];
		}
		const state = target ? stateOf( target, drawing() ) : null;
		return state ? [ state ] : [];
	};

	const report = (
		event: Event,
		turned: Partial< Record< ( typeof TURNED )[ number ], number > > = {}
	): void => {
		const target = drawing().idOf( event.target );
		if ( ! target ) {
			return;
		}
		const fields: Record< string, unknown > = {};
		for ( const name of FIELDS ) {
			const value = ( event as unknown as Record< string, unknown > )[
				name
			];
			if ( value !== undefined && typeof value !== 'object' ) {
				fields[ name ] = value;
			}
		}
		const happened: Happened = {
			type: event.type,
			target,
			bubbles: event.bubbles,
			fields: { ...fields, ...turned },
			states: statesAt( event ),
		};
		const related = drawing().idOf(
			( event as MouseEvent ).relatedTarget ?? null
		);
		if ( related ) {
			happened.related = related;
		}
		const transfer =
			( event as DragEvent ).dataTransfer ??
			( event as ClipboardEvent ).clipboardData;
		if ( transfer && [ 'drop', 'paste' ].includes( event.type ) ) {
			happened.transfer = {
				texts: Object.fromEntries(
					TEXTS.map( ( type ) => [ type, transfer.getData( type ) ] )
				),
				files: Array.from( transfer.files ),
			};
		}
		tell( happened );
	};

	const held = new Map< string, { event: Event; turned: object } >();
	let next = 0;
	const release = (): void => {
		cancelAnimationFrame( next );
		next = 0;
		const waiting = Array.from( held.values() );
		held.clear();
		waiting.forEach( ( { event, turned } ) => report( event, turned ) );
	};
	const hold = ( event: Event ): void => {
		const by = `${ event.type } ${ drawing().idOf( event.target ) } ${
			( event as PointerEvent ).pointerId ?? ''
		}`;
		const before = held.get( by )?.turned as
			Partial< Record< string, number > > | undefined;
		held.set( by, {
			event,
			turned:
				event.type === 'wheel'
					? Object.fromEntries(
							TURNED.map( ( name ) => [
								name,
								( before?.[ name ] ?? 0 ) +
									( event as WheelEvent )[ name ],
							] )
						)
					: {},
		} );
		next ||= requestAnimationFrame( release );
	};

	/**
	 * The document hears each event on its way down: those that do not bubble pass here too.
	 *
	 * @param event What happened.
	 */
	const hear = ( event: Event ): void => {
		if ( FAST.includes( event.type ) ) {
			hold( event );
			return;
		}
		// In the order they happened.
		release();
		if ( event.type === 'reset' ) {
			// Its fields are emptied after the event.
			setTimeout( () => report( event ) );
			return;
		}
		report( event );
	};

	const listen = ( type: string ): void => {
		if ( ! heard.has( type ) && EVENTS.includes( type ) ) {
			heard.add( type );
			// A submit is told by submit(), below.
			if ( type !== 'submit' ) {
				page.addEventListener( type, hear, true );
			}
		}
	};

	const submit = ( form: HTMLFormElement, by: number | null ): void => {
		const target = drawing().idOf( form );
		const submitter = by === null ? undefined : drawing().node( by );
		if (
			! target ||
			( ! form.noValidate &&
				! (
					submitter instanceof HTMLButtonElement &&
					submitter.formNoValidate
				) &&
				! withoutKeyboard( page, () => form.reportValidity() ) )
		) {
			return;
		}
		tell( {
			type: 'submit',
			target,
			bubbles: true,
			fields: {},
			states: fieldsOf( form, drawing() ),
			...( submitter && by !== null ? { submitter: by } : {} ),
		} );
	};

	// What the browser would do of its own, before anything is told: open an address, send a form, open a file.
	const stop = ( event: Event ): void => event.preventDefault();
	const toStop = ( event: Event ): void => {
		const target = event.target instanceof Element ? event.target : null;
		// The browser's own closest(), not the element's: a form's field may stand in its place.
		const around = ( what: string ): Element | null =>
			target && Element.prototype.closest.call( target, what );
		const button = around( 'button,input' );
		if (
			around( 'a' ) ||
			( ( button instanceof HTMLButtonElement ||
				button instanceof HTMLInputElement ) &&
				button.type === 'submit' )
		) {
			event.preventDefault();
		}
	};
	page.addEventListener( 'click', toStop, true );
	page.addEventListener( 'auxclick', toStop, true );
	page.addEventListener( 'submit', stop, true );
	for ( const type of [ 'dragover', 'drop' ] ) {
		page.addEventListener(
			type,
			( event ) => {
				const { target } = event;
				if ( ! (
					target instanceof HTMLInputElement && target.type === 'file'
				) ) {
					event.preventDefault();
				}
			},
			true
		);
	}
	// Enter in a form with no button to press: the browser would send it.
	page.addEventListener( 'keydown', ( event ) => {
		const { target } = event;
		if (
			event.key === 'Enter' &&
			! event.defaultPrevented &&
			! event.isComposing &&
			target instanceof HTMLInputElement &&
			target.form &&
			! Array.from( target.form.elements ).some(
				( field ) =>
					( field as HTMLButtonElement | HTMLInputElement ).type ===
					'submit'
			)
		) {
			submit( target.form, null );
		}
	} );
	ALWAYS.forEach( listen );

	return { listen, submit };
}

/** How long after a click or a key the shopper is still taken to have asked, as browsers count it. */
const RECENT = 5000;

/**
 * Whether an event is one a browser itself takes for an act: a finger that comes down may only scroll the page, and
 * is one when it is lifted without having done so; Escape leaves.
 *
 * @param event The event.
 */
const asks = ( event: Event ): boolean =>
	event.isTrusted &&
	( event.type !== 'pointerdown' ||
		( event as PointerEvent ).pointerType === 'mouse' ) &&
	( event as KeyboardEvent ).key !== 'Escape';

/**
 * Whether the shopper has just clicked, tapped or typed in the frame: the browser's own events only, which no
 * script makes.
 *
 * @param window The frame's window.
 */
export function acts( window: Window ): () => boolean {
	let last = -Infinity;
	for ( const type of [ 'pointerdown', 'pointerup', 'click', 'keydown' ] ) {
		window.addEventListener(
			type,
			( event ) => {
				if ( asks( event ) ) {
					last = Date.now();
				}
			},
			{ capture: true, passive: true }
		);
	}
	return () => Date.now() - last < RECENT;
}
