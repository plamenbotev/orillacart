/**
 * The cart page: quantities and removals go to the API one after another, then the cart is shown anew from the
 * server once, after the last of them, with the focus back where it was.
 */
import { __ } from '@wordpress/i18n';

import { api, onCartChanged, type ApiResult } from './api';
import { bindCoupons } from './coupons';
import { failure, reloadRegions, showMessage } from './dom';

// Changes run one after another, in the order made; the cart is shown anew after the last.
let changes: Promise< void > = Promise.resolve();
let waiting = 0;
let failed: string | null = null;

export function bindCart( root: Document ): void {
	bindCoupons( root, async () => {
		await reloadRegions( [ 'cart', 'mini-cart' ] );
	} );

	root.addEventListener( 'change', ( event ) => {
		const input = event.target;
		if (
			! ( input instanceof HTMLInputElement ) ||
			! input.dataset.orillacartQuantity
		) {
			return;
		}
		const quantity = Number( input.value );
		if ( ! Number.isInteger( quantity ) || quantity < 1 ) {
			input.value = input.defaultValue;
			showMessage(
				cartItems(),
				__(
					'Enter a quantity of 1 or more, or remove the item.',
					'orillacart'
				),
				'error'
			);
			return;
		}
		const line = input.dataset.orillacartQuantity;
		queue( () => api( 'PUT', `/cart/items/${ line }`, { quantity } ) );
	} );

	root.addEventListener( 'click', ( event ) => {
		const button =
			event.target instanceof Element
				? event.target.closest< HTMLButtonElement >(
						'[data-orillacart-remove]'
					)
				: null;
		if ( ! button || button.disabled ) {
			return;
		}
		button.disabled = true;
		const line = button.dataset.orillacartRemove ?? '';
		queue( () => api( 'DELETE', `/cart/items/${ line }` ) );
	} );

	// Changed by something else on the page, an extension's part or a product's card: only shown anew.
	onCartChanged( () => queue() );
}

function cartRegion(): Element | null {
	return document.querySelector( '[data-orillacart-region="cart"]' );
}

/** The items, whose message says why a change of theirs failed: the coupons beside them have one of their own. */
function cartItems(): Element | null {
	return (
		cartRegion()?.querySelector( '[data-orillacart-part="cart-items"]' ) ??
		null
	);
}

function queue( work?: () => Promise< ApiResult< unknown > > ): void {
	++waiting;
	cartRegion()?.setAttribute( 'aria-busy', 'true' );
	changes = changes.then( () => change( work ) );
}

async function change(
	work?: () => Promise< ApiResult< unknown > >
): Promise< void > {
	const result = await work?.();
	if ( result && ! result.ok ) {
		failed = failure( result );
	}
	if ( --waiting > 0 ) {
		return;
	}
	// The field being typed in is found again in the new cart by its line.
	const active = cartRegion()?.ownerDocument.activeElement;
	const focused =
		active instanceof HTMLInputElement
			? active.dataset.orillacartQuantity
			: undefined;
	try {
		await reloadRegions( [ 'cart', 'mini-cart' ] );
	} catch {
		failed ??= __(
			'The cart could not be shown anew. Reload the page.',
			'orillacart'
		);
	}
	cartRegion()?.removeAttribute( 'aria-busy' );
	if ( focused !== undefined ) {
		document
			.querySelector< HTMLInputElement >(
				`[data-orillacart-quantity="${ CSS.escape( focused ) }"]`
			)
			?.focus();
	}
	if ( failed !== null ) {
		showMessage( cartItems(), failed, 'error' );
		failed = null;
	}
}
