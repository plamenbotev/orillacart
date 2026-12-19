/**
 * The receipt's forms: Pay now, where an unpaid order is paid with the way chosen, then the customer goes to
 * the provider, or sees the receipt anew for an offline payment; ordering the items again; asking to return
 * items; and, for an expired link, asking for a new one.
 */
import { __, sprintf } from '@wordpress/i18n';

import { api } from './api';
import { failure, formBody, showMessage } from './dom';
import { refreshCartCount } from './product';
import { isSending, send } from './send';
import { isWebUrl } from './web-url';

type Placed = { receipt_url: string; redirect_url: string | null };

export function bindPayNow( form: HTMLFormElement ): void {
	form.addEventListener( 'submit', async ( event ) => {
		event.preventDefault();
		const payment =
			form.querySelector< HTMLInputElement >( '[name="payment"]:checked' )
				?.value ?? '';
		// To the provider, or the receipt anew: Back from there opens the form again.
		const result = await send(
			form,
			() =>
				api< Placed >(
					'POST',
					`/receipts/${ form.dataset.orillacartPayNow ?? '' }/payment`,
					{ payment }
				),
			{ leaves: ( answer ) => answer.ok }
		);
		if ( result === null ) {
			return;
		}
		if ( result.ok ) {
			if (
				result.data.redirect_url !== null &&
				isWebUrl( result.data.redirect_url )
			) {
				window.location.assign( result.data.redirect_url );
			} else {
				window.location.reload();
			}
			return;
		}
		showMessage( form, failure( result ), 'error' );
	} );
}

/**
 * Asks for a new link to the order: it goes to the order's email, so the answer is the same whatever was sent.
 * @param form The expired receipt's form.
 */
export function bindReceiptLink( form: HTMLFormElement ): void {
	form.addEventListener( 'submit', async ( event ) => {
		event.preventDefault();
		const result = await send( form, () =>
			api( 'POST', '/receipts/link', formBody( form ) )
		);
		if ( result === null ) {
			return;
		}
		showMessage(
			form,
			result.ok
				? __(
						'If the link was ours, a new one is on its way to the order’s email.',
						'orillacart'
					)
				: failure( result ),
			result.ok ? 'success' : 'error'
		);
	} );
}

/**
 * Puts the order's items in the cart again, at today's prices, and goes to the cart; when some could not go in,
 * it says which first.
 * @param form The receipt's order-again form.
 */
export function bindReorder( form: HTMLFormElement ): void {
	form.addEventListener( 'submit', async ( event ) => {
		event.preventDefault();
		const cart = form.dataset.orillacartCartUrl;
		const result = await send(
			form,
			() =>
				api< { missed: string[] } >(
					'POST',
					`/receipts/${ form.dataset.orillacartReorder ?? '' }/reorder`
				),
			// All in the cart: on to it, and Back opens the form again.
			{
				leaves: ( answer ) =>
					answer.ok &&
					answer.data.missed.length === 0 &&
					cart !== undefined &&
					cart !== '',
			}
		);
		if ( result === null ) {
			return;
		}
		if ( ! result.ok ) {
			showMessage( form, failure( result ), 'error' );
			return;
		}
		void refreshCartCount();
		if ( result.data.missed.length === 0 && cart ) {
			window.location.assign( cart );
			return;
		}
		showMessage(
			form,
			result.data.missed.length === 0
				? __( 'The items are in your cart.', 'orillacart' )
				: sprintf(
						/* translators: %s: the names of the products, separated by commas */
						__(
							'These are not for sale now, or not in stock: %s. The rest are in your cart.',
							'orillacart'
						),
						result.data.missed.join( ', ' )
					),
			result.data.missed.length === 0 ? 'success' : 'error',
			cart
				? { url: cart, label: __( 'Go to the cart', 'orillacart' ) }
				: undefined
		);
	} );
}

/**
 * Asks to send some of the order's items back: how many of each, and why. The receipt shows the request after.
 * @param form The receipt's return form.
 */
export function bindReturn( form: HTMLFormElement ): void {
	form.addEventListener( 'submit', async ( event ) => {
		event.preventDefault();
		if ( isSending( form ) ) {
			return;
		}
		const items = Array.from(
			form.querySelectorAll< HTMLSelectElement >(
				'[data-orillacart-return-line]'
			)
		)
			.map( ( select ) => ( {
				line: Number( select.dataset.orillacartReturnLine ),
				quantity: Number( select.value ),
			} ) )
			.filter( ( item ) => item.quantity > 0 );
		if ( items.length === 0 ) {
			showMessage(
				form,
				__( 'Choose how many of an item to send back.', 'orillacart' ),
				'error'
			);
			return;
		}
		const body = formBody( form );
		const result = await send(
			form,
			() =>
				api(
					'POST',
					`/receipts/${ form.dataset.orillacartReturn ?? '' }/returns`,
					{ items, reason: body.reason, comment: body.comment ?? '' }
				),
			{ leaves: ( answer ) => answer.ok }
		);
		if ( result === null ) {
			return;
		}
		if ( result.ok ) {
			window.location.hash = 'returns';
			window.location.reload();
			return;
		}
		showMessage( form, failure( result ), 'error' );
	} );
}
