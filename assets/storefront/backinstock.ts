/**
 * "Email me when it is back" on a sold-out product or variation.
 */
import { __ } from '@wordpress/i18n';

import { api } from './api';
import { findIn } from './gallery';
import { bindSubmit } from './submit';
import { formBody, showMessage } from './dom';

/**
 * Sends the visitor's email for the product, or the variation chosen, and says it was taken.
 *
 * @param form The form, with data-product and, for a variation, data-variation.
 */
export function bindBackInStock( form: HTMLFormElement ): void {
	bindSubmit(
		form,
		() => {
			const variation = form.dataset.variation;
			return api< null >( 'POST', '/back-in-stock', {
				...formBody( form ),
				product_id: Number( form.dataset.product ),
				variation_id: variation ? Number( variation ) : null,
			} );
		},
		() =>
			showMessage(
				form,
				__( 'We will email you once when it is back.', 'orillacart' )
			)
	);
}

/**
 * Shows the form for a sold-out variation, and hides it for one that can be bought.
 *
 * @param parts       The product's parts, wherever the page has them.
 * @param variationId The variation chosen; null for none.
 * @param soldOut     Whether it is sold out.
 */
export function showBackInStock(
	parts: Element[],
	variationId: number | null,
	soldOut: boolean
): void {
	const form = findIn< HTMLFormElement >(
		parts,
		'form[data-orillacart-back-in-stock]'
	)[ 0 ];
	if ( ! form ) {
		return;
	}
	form.hidden = ! soldOut;
	if ( variationId === null ) {
		delete form.dataset.variation;
	} else {
		form.dataset.variation = String( variationId );
	}
}
