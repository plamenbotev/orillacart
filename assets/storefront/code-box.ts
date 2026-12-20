/**
 * A box for a code on the cart or checkout, a coupon or a gift card (PLAN 1211): the one owner of applying one
 * (the button, or Enter in its field), removing one, and showing the totals anew after. A code that does not hold
 * says why.
 */
import { __ } from '@wordpress/i18n';

import { api } from './api';
import { send } from './send';
import { failure, showMessage } from './dom';

export interface CodeBox {
	/** The box's attribute, such as data-orillacart-coupons. */
	box: string;
	/** The attribute of the field the code is typed in. */
	field: string;
	/** The attribute of the button that applies the code. */
	apply: string;
	/** The attribute of a remove button; its value is the code it removes. */
	remove: string;
	/** The cart's list of such codes, such as /cart/coupons. */
	path: string;
	/** What the box says when the field is empty. */
	empty: string;
}

/**
 * Shows the totals anew, or says they could not be.
 * @param box     The box, for the message.
 * @param refresh Shows the totals anew.
 */
export async function refreshed(
	box: Element | null,
	refresh: () => Promise< void >
): Promise< void > {
	try {
		await refresh();
	} catch {
		showMessage(
			box,
			__(
				'The totals could not be shown anew. Reload the page.',
				'orillacart'
			),
			'error'
		);
	}
}

/**
 * @param scope   The cart region's document or the checkout form; the box is inside it.
 * @param refresh Shows the totals anew after a change.
 * @param codes   Which box, and what it says.
 */
export function bindCodeBox(
	scope: Document | HTMLElement,
	refresh: () => Promise< void >,
	codes: CodeBox
): void {
	const apply = async ( button: HTMLButtonElement ): Promise< void > => {
		const box = button.closest( `[${ codes.box }]` );
		const field = box?.querySelector< HTMLInputElement >(
			`[${ codes.field }]`
		);
		const code = field?.value.trim() ?? '';
		if ( code === '' ) {
			showMessage( box ?? null, codes.empty, 'error' );
			field?.focus();
			return;
		}
		// The button stays off until the totals are drawn with the code.
		const result = await send( button, async () => {
			const answer = await api( 'POST', codes.path, { code } );
			if ( answer.ok ) {
				// Sent: the refresh keeps only what is still being typed.
				if ( field ) {
					field.value = '';
				}
				await refreshed( box, refresh );
			}
			return answer;
		} );
		if ( result !== null && ! result.ok ) {
			showMessage(
				box ?? null,
				failure( result, result.violations ),
				'error'
			);
		}
	};

	scope.addEventListener( 'click', async ( event ) => {
		const target = event.target instanceof Element ? event.target : null;
		const applying = target?.closest< HTMLButtonElement >(
			`[${ codes.apply }]`
		);
		if ( applying ) {
			await apply( applying );
			return;
		}
		const removing = target?.closest< HTMLButtonElement >(
			`[${ codes.remove }]`
		);
		if ( removing ) {
			const box = removing.closest( `[${ codes.box }]` );
			const result = await send( removing, async () => {
				const answer = await api(
					'DELETE',
					`${ codes.path }/${ encodeURIComponent(
						removing.getAttribute( codes.remove ) ?? ''
					) }`
				);
				if ( answer.ok ) {
					await refreshed( box, refresh );
				}
				return answer;
			} );
			if ( result !== null && ! result.ok ) {
				showMessage( box, failure( result ), 'error' );
			}
		}
	} );

	// Enter in the field applies the code; on the checkout it would place the order.
	scope.addEventListener( 'keydown', async ( event ) => {
		const target = event.target;
		if (
			event instanceof KeyboardEvent &&
			event.key === 'Enter' &&
			target instanceof HTMLInputElement &&
			target.matches( `[${ codes.field }]` )
		) {
			event.preventDefault();
			const button = target
				.closest( `[${ codes.box }]` )
				?.querySelector< HTMLButtonElement >( `[${ codes.apply }]` );
			if ( button ) {
				await apply( button );
			}
		}
	} );
}
