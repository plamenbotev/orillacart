/**
 * The withdrawal function. Anyone declares by the order's number and email; the shop answers the same whatever they
 * are, and its email says what became of it. A logged-in customer, and whoever follows the link of that email, sees
 * the order's items and chooses them (all of each unless they choose fewer; at least one). Either way the page then
 * says what was declared and when, which the confirmation email repeats.
 */
import { __, _n, sprintf } from '@wordpress/i18n';

import { api } from './api';
import { bindSubmit } from './submit';
import { failure, showMessage } from './dom';

interface Withdrawable {
	number: number;
	lines: { line: number; name: string; quantity: number }[];
	/** What the withdrawal of the followed link is filed for already. */
	filed: { name: string; quantity: number }[] | null;
	/** Whether the customer said it is theirs; null when nobody asks. */
	proof: 'missing' | 'given' | 'denied' | null;
}

interface Withdrawn {
	number: number;
	name: string;
	confirmation_email: string;
	items: { name: string; quantity: number }[];
	declared_at: string;
}

/** A declaration as it was sent: whether the order was found, the email says. */
interface Sent {
	number: number;
	name: string;
	confirmation_email: string;
	part: string | null;
	declared_at: string;
}

/**
 * Binds the declaration anyone makes: the order's number and email, a name, and the whole order or a part of it.
 *
 * @param form The form, with data-orillacart-withdrawal-declare.
 */
export function bindWithdrawalDeclare( form: HTMLFormElement ): void {
	const field = ( name: string ) =>
		form.querySelector< HTMLInputElement | HTMLTextAreaElement >(
			`[name="${ name }"]`
		)?.value ?? '';
	const part = form.querySelector< HTMLElement >(
		'[data-orillacart-withdrawal-part]'
	);
	const ofPart = () =>
		form.querySelector( '[name="scope"][value="part"]:checked' ) !== null;
	form.addEventListener( 'change', () => {
		if ( part ) {
			part.hidden = ! ofPart();
		}
	} );
	bindSubmit(
		form,
		() =>
			api< Sent >( 'POST', '/withdrawals/declarations', {
				// As the emails write it, "#1001", too.
				number:
					Number( field( 'number' ).replace( /[#\s]/g, '' ) ) || 0,
				email: field( 'email' ),
				name: field( 'name' ),
				part: ofPart() ? field( 'part' ) : null,
			} ),
		( sent ) =>
			done(
				form,
				sprintf(
					/* translators: 1: order number, 2: date and time, 3: email address */
					__(
						'Your withdrawal from order #%1$d was sent on %2$s. The confirmation goes to %3$s. If we find no order with this number and email, that email says so.',
						'orillacart'
					),
					sent.number,
					new Date( sent.declared_at ).toLocaleString(),
					sent.confirmation_email
				),
				[ sent.part ?? __( 'The whole order', 'orillacart' ) ]
			)
	);
}

/**
 * Binds the form that shows an order's items: the items, the name, and the confirmation.
 *
 * @param form The form, with data-orillacart-withdrawal holding the order's handle: a link's token stays in a
 *             cookie the browser sends with the calls, where no script reads it.
 */
export function bindWithdrawal( form: HTMLFormElement ): void {
	const token = form.dataset.orillacartWithdrawal ?? '';
	const field = ( name: string ) =>
		form.querySelector< HTMLInputElement >( `[name="${ name }"]` );
	const items = form.querySelector< HTMLElement >(
		'[data-orillacart-withdrawal-items]'
	);
	const lines = form.querySelector< HTMLElement >(
		'[data-orillacart-withdrawal-lines]'
	);
	let found: Withdrawable | null = null;
	// Only on the page a link opened: whether the withdrawal is theirs.
	const beside = ( name: string ) =>
		form.parentElement?.querySelector< HTMLFormElement >(
			`[data-orillacart-withdrawal-${ name }]`
		) ?? null;
	const mine = beside( 'mine' );
	const notMine = beside( 'not-mine' );
	if ( mine ) {
		bindAnswer( mine, token, true );
	}
	if ( notMine ) {
		bindAnswer( notMine, token, false );
	}

	const find = async () => {
		const result = await api< Withdrawable >(
			'POST',
			'/withdrawals/orders',
			{ token }
		);
		if ( ! result.ok ) {
			found = null;
			if ( items ) {
				items.hidden = true;
			}
			showMessage( form, failure( result, [] ), 'error' );
			return;
		}
		found = result.data;
		if ( mine && result.data.filed !== null ) {
			// Filed already: nothing to choose, only whether it was them.
			form.hidden = true;
			if ( result.data.proof === 'missing' ) {
				mine.querySelector(
					'[data-orillacart-withdrawal-filed]'
				)?.replaceChildren(
					...rows( result.data.filed.map( listed ) )
				);
				mine.hidden = false;
			} else {
				finish(
					form,
					__( 'We have this withdrawal', 'orillacart' ),
					__( 'There is nothing more to do.', 'orillacart' ),
					result.data.filed.map( listed ),
					false
				);
			}
			return;
		}
		if ( lines && items ) {
			lines.replaceChildren(
				...result.data.lines.map( ( line ) => {
					const row = document.createElement( 'p' );
					row.className = 'orillacart-field';
					const label = document.createElement( 'label' );
					label.htmlFor = `withdrawal-line-${ line.line }`;
					label.textContent = line.name;
					const quantity = document.createElement( 'select' );
					quantity.id = `withdrawal-line-${ line.line }`;
					quantity.dataset.line = String( line.line );
					for ( let count = line.quantity; count >= 0; count-- ) {
						const option = document.createElement( 'option' );
						option.value = String( count );
						option.textContent = String( count );
						quantity.append( option );
					}
					row.append( label, quantity );
					return row;
				} )
			);
			items.hidden = false;
		}
	};
	void find();

	bindSubmit(
		form,
		async () => {
			// The items are named, never an empty list: the server would refuse one, and the consumer withdraws
			// from what they see chosen, not from what had not loaded yet.
			if ( found === null ) {
				showMessage(
					form,
					__(
						'The order’s items are not shown yet. Wait until they are, then confirm.',
						'orillacart'
					),
					'error'
				);
				return null;
			}
			const chosen = Array.from(
				lines?.querySelectorAll< HTMLSelectElement >( 'select' ) ?? []
			)
				.map( ( select ) => ( {
					line: Number( select.dataset.line ),
					quantity: Number( select.value ),
				} ) )
				.filter( ( item ) => item.quantity > 0 );
			if ( chosen.length === 0 ) {
				showMessage(
					form,
					__(
						'Choose how many of at least one item you withdraw from.',
						'orillacart'
					),
					'error'
				);
				return null;
			}
			return api< Withdrawn >( 'POST', '/withdrawals', {
				token,
				name: field( 'name' )?.value ?? '',
				confirmation_email: field( 'confirmation_email' )?.value ?? '',
				items: chosen,
			} );
		},
		( withdrawn ) =>
			done(
				form,
				sprintf(
					/* translators: 1: order number, 2: date and time, 3: email address */
					__(
						'Your withdrawal from order #%1$d was sent on %2$s. The confirmation goes to %3$s.',
						'orillacart'
					),
					withdrawn.number,
					new Date( withdrawn.declared_at ).toLocaleString(),
					withdrawn.confirmation_email
				),
				withdrawn.items.map( listed )
			)
	);
}

/**
 * Binds the customer's answer to whether a withdrawal is theirs.
 *
 * @param form  The form, a button.
 * @param token The order's handle.
 * @param mine  What its button says.
 */
function bindAnswer( form: HTMLFormElement, token: string, mine: boolean ) {
	bindSubmit(
		form,
		() =>
			api< { mine: boolean } >( 'POST', '/withdrawals/answers', {
				token,
				mine,
			} ),
		() =>
			finish(
				form,
				__( 'Thank you', 'orillacart' ),
				mine
					? __(
							'We know now that the withdrawal is yours.',
							'orillacart'
						)
					: __(
							'We know now that you did not send the withdrawal, and ask you before we act on it.',
							'orillacart'
						)
			)
	);
}

/**
 * An item and how many of it, "2 × Lamp".
 *
 * @param item          The item.
 * @param item.name     Its name.
 * @param item.quantity How many.
 */
const listed = ( item: { name: string; quantity: number } ): string =>
	sprintf(
		/* translators: 1: how many, 2: the item's name */
		_n( '%1$d × %2$s', '%1$d × %2$s', item.quantity, 'orillacart' ),
		item.quantity,
		item.name
	);

const rows = ( words: string[] ): HTMLLIElement[] =>
	words.map( ( text ) => {
		const row = document.createElement( 'li' );
		row.textContent = text;
		return row;
	} );

/**
 * Shows what was declared and when, in place of the page's forms.
 *
 * @param form The form.
 * @param when The order, the moment and where the confirmation goes.
 * @param from What was withdrawn from.
 */
function done( form: HTMLFormElement, when: string, from: string[] ): void {
	finish(
		form,
		__( 'We received your withdrawal', 'orillacart' ),
		when,
		from
	);
}

/**
 * Ends the page: what became of it, in place of its forms.
 *
 * @param form    One of the page's forms.
 * @param title   The heading.
 * @param text    What happened.
 * @param from    What it is about, a line each.
 * @param answers Whether the answer to it goes too, not only the form that shows the items.
 */
function finish(
	form: HTMLFormElement,
	title: string,
	text: string,
	from: string[] = [],
	answers = true
): void {
	const page = form.parentElement;
	const box = page?.querySelector< HTMLElement >(
		'[data-orillacart-withdrawal-done]'
	);
	if ( ! page || ! box ) {
		return;
	}
	const heading = document.createElement( 'h2' );
	heading.textContent = title;
	const said = document.createElement( 'p' );
	said.textContent = text;
	const list = document.createElement( 'ul' );
	list.append( ...rows( from ) );
	box.replaceChildren( heading, said, list );
	form.hidden = true;
	if ( answers ) {
		page.querySelectorAll( 'form' ).forEach( ( other ) => {
			other.hidden = true;
		} );
	}
	box.hidden = false;
	box.focus();
}
