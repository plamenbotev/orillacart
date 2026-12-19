/**
 * The one way a storefront form sends (design 79): while a request runs the form is locked, so a second click
 * sends nothing; an answer a newer request has replaced is dropped; and a form left locked on the way to another
 * page (a payment provider) opens again when the browser's Back shows the page from its cache.
 */

interface Lock {
	/** Requests running on the form. */
	running: number;
	/** The latest request of each input, by its key. */
	latest: Map< string, number >;
}

/** Marks a button the lock turned off: only these come back on, not one another script turned off. */
const LOCKED = 'data-orillacart-locked';

const locks = new WeakMap< HTMLElement, Lock >();
/** Forms left locked on purpose (the page is being left), opened again after Back. */
const left = new Set< HTMLElement >();
/** Forms locked now: a page shown again from the browser's cache comes back with them all open. */
const sending = new Set< HTMLElement >();
let tickets = 0;
let watchingBack = false;

export interface SendOptions< R > {
	/**
	 * The input the request is for, such as an upload field: a second request for the same input runs beside the
	 * first, and the first one's answer is dropped. Without it, a request while another runs is refused.
	 */
	input?: string;
	/** Whether the answer leaves the page (a redirect, a reload): the form then stays locked until Back. */
	leaves?: ( result: R ) => boolean;
	/** Runs once the form is open again, after the answer or after Back (a total read anew). */
	opened?: () => void;
}

function lockOf( form: HTMLElement ): Lock {
	let lock = locks.get( form );
	if ( lock === undefined ) {
		lock = { running: 0, latest: new Map() };
		locks.set( form, lock );
	}
	return lock;
}

/**
 * What a lock turns off: a form's submit buttons, or the button or box itself that sends (a coupon's Remove).
 *
 * @param part The form, a part of it, or the control.
 * @param only The controls the lock turned off.
 */
function controls(
	part: Element,
	only = false
): ( HTMLButtonElement | HTMLInputElement )[] {
	if (
		part instanceof HTMLButtonElement ||
		part instanceof HTMLInputElement
	) {
		return ! only || part.hasAttribute( LOCKED ) ? [ part ] : [];
	}
	return Array.from(
		part.querySelectorAll< HTMLButtonElement >(
			only ? `button[${ LOCKED }]` : 'button[type="submit"]'
		)
	);
}

function close( part: Element ): void {
	controls( part ).forEach( ( control ) => {
		if ( ! control.disabled ) {
			control.disabled = true;
			control.setAttribute( LOCKED, '' );
		}
	} );
}

function open( form: HTMLElement ): void {
	controls( form, true ).forEach( ( control ) => {
		control.disabled = false;
		control.removeAttribute( LOCKED );
	} );
	form.removeAttribute( 'aria-busy' );
	sending.delete( form );
}

/** What runs once a form left for another page is shown again after Back. */
const onBack = new WeakMap< HTMLElement, () => void >();

function watchBack(): void {
	if ( watchingBack ) {
		return;
	}
	watchingBack = true;
	window.addEventListener( 'pageshow', ( event ) => {
		if ( ! event.persisted ) {
			return;
		}
		// A request still on its way when the page was left never answers this page.
		const back = Array.from( new Set( [ ...sending, ...left ] ) );
		left.clear();
		back.forEach( ( form ) => {
			const lock = locks.get( form );
			if ( lock !== undefined ) {
				lock.running = 0;
			}
			open( form );
			onBack.get( form )?.();
		} );
	} );
}

/**
 * Whether a request of the form runs now.
 *
 * @param form The form, or the part of the page its buttons are in.
 */
export function isSending( form: HTMLElement ): boolean {
	return ( locks.get( form )?.running ?? 0 ) > 0 || left.has( form );
}

/**
 * Drops the answer of a request on its way for an input: the shopper chose nothing, or something not sent.
 *
 * @param form  The form.
 * @param input The input, as send() was given it.
 */
export function dropAnswer( form: HTMLElement, input: string ): void {
	tickets += 1;
	lockOf( form ).latest.set( input, tickets );
}

/**
 * Turns a form's button on or off for a reason of its own (a combination not sold): off stays off after a request,
 * and on waits for the request running to end.
 *
 * @param form    The form.
 * @param button  Its button.
 * @param allowed Whether the button may be pressed.
 */
export function allowButton(
	form: HTMLElement,
	button: HTMLButtonElement,
	allowed: boolean
): void {
	if ( ! allowed ) {
		button.disabled = true;
		button.removeAttribute( LOCKED );
		return;
	}
	if ( isSending( form ) ) {
		button.disabled = true;
		button.setAttribute( LOCKED, '' );
		return;
	}
	button.disabled = false;
}

/**
 * Locks the buttons of a part of the form drawn anew while the form sends (a summary with its own order button):
 * they come back on with the rest.
 *
 * @param form The form.
 * @param part The part drawn anew.
 */
export function lockDrawn( form: HTMLElement, part: Element ): void {
	if ( isSending( form ) ) {
		close( part );
	}
}

/**
 * Sends a form's request with the form locked.
 *
 * @param form    The form, or the part of the page whose submit buttons go off while it runs; or the button (or
 *                box) that sends, which goes off itself.
 * @param request Makes the request; null when it chose to send nothing after all (a check before it failed).
 * @param options The input it is for, whether its answer leaves the page, what runs once the form opens again.
 * @return The answer; null when nothing was sent (the form was busy) or a newer request replaced this one.
 */
export async function send< R >(
	form: HTMLElement,
	request: () => Promise< R | null >,
	options: SendOptions< R > = {}
): Promise< R | null > {
	const lock = lockOf( form );
	if (
		left.has( form ) ||
		( options.input === undefined && lock.running > 0 )
	) {
		return null;
	}
	watchBack();
	tickets += 1;
	const ticket = tickets;
	if ( options.input !== undefined ) {
		lock.latest.set( options.input, ticket );
	}
	if ( lock.running === 0 ) {
		close( form );
		form.setAttribute( 'aria-busy', 'true' );
		sending.add( form );
	}
	lock.running += 1;
	const settle = () => {
		lock.running = Math.max( 0, lock.running - 1 );
		if ( lock.running === 0 && ! left.has( form ) ) {
			open( form );
			options.opened?.();
		}
	};
	let result: R | null;
	try {
		result = await request();
	} catch ( error ) {
		settle();
		throw error;
	}
	const replaced =
		options.input !== undefined &&
		lock.latest.get( options.input ) !== ticket;
	if (
		! replaced &&
		result !== null &&
		options.leaves?.( result ) === true
	) {
		lock.running = Math.max( 0, lock.running - 1 );
		left.add( form );
		if ( options.opened ) {
			onBack.set( form, options.opened );
		} else {
			onBack.delete( form );
		}
		return result;
	}
	settle();
	return replaced ? null : result;
}
