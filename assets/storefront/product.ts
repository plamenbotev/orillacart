/**
 * Add-to-cart forms, on product pages and in the shop's grid, and the mini cart's count.
 */
import { __, _n, sprintf } from '@wordpress/i18n';

import { trackAdded } from './analytics';
import { api, type ApiResult } from './api';
import { showBackInStock } from './backinstock';
import {
	clearErrors,
	DRAWN,
	failure,
	formBody,
	messageBox,
	showErrors,
	showMessage,
} from './dom';
import { bindConditions, bindUploads } from './forms';
import { allowButton, send } from './send';
import {
	bindGallery,
	findIn,
	productParts,
	type Gallery,
	type Picture,
} from './gallery';

type CartSummary = {
	items: number;
	lines: Parameters< typeof trackAdded >[ 0 ];
};

type BundleQuote = {
	price: string | null;
	/** Rendered by the shop's own template (escaped there). */
	price_html: string;
	for_sale: boolean;
	available: number | null;
};

type Variation = {
	id: number;
	option_ids: number[];
	sku: string | null;
	for_sale: boolean;
	available: number | null;
	/** Out of stock, sold on backorder, and the customer is told. */
	on_backorder: boolean;
	/** For sale but none in stock: a visitor may ask to hear when it is back. */
	sold_out: boolean;
	price: string;
	image: Picture | null;
	gallery: Picture[];
	description: string;
};

/**
 * Shows the number of items in every mini cart on the page: the count, the "N items in cart" line, and the
 * empty or the full part of mini carts with buttons.
 *
 * @param items How many items the cart holds.
 */
export function setCartCount( items: number ): void {
	document
		.querySelectorAll( '[data-orillacart-cart-count]' )
		.forEach( ( count ) => {
			count.textContent = String( items );
		} );
	document
		.querySelectorAll( '[data-orillacart-cart-items]' )
		.forEach( ( line ) => {
			line.textContent = sprintf(
				/* translators: %d: how many items the cart holds */
				_n(
					'%d item in cart.',
					'%d items in cart.',
					items,
					'orillacart'
				),
				items
			);
		} );
	document
		.querySelectorAll< HTMLElement >( '[data-orillacart-cart-empty]' )
		.forEach( ( part ) => {
			part.hidden = items > 0;
		} );
	document
		.querySelectorAll< HTMLElement >( '[data-orillacart-cart-full]' )
		.forEach( ( part ) => {
			part.hidden = items === 0;
		} );
}

/** Pages with a mini cart may come from a page cache: it is corrected from the cart itself. */
export async function refreshCartCount(): Promise< void > {
	if ( ! document.querySelector( '[data-orillacart-region="mini-cart"]' ) ) {
		return;
	}
	const result = await api< CartSummary >( 'GET', '/cart' );
	if ( result.ok ) {
		setCartCount( result.data.items );
	}
}

/**
 * Puts a product in the cart, and shows it in the page's mini carts: the shop's own forms and the extensions' frames
 * add through here.
 *
 * @param item What the cart's API takes: product_id, quantity, option_ids, bundle_choices and answers.
 */
export async function addToCart(
	item: Record< string, unknown >
): Promise< ApiResult< CartSummary > > {
	const result = await api< CartSummary >( 'POST', '/cart/items', {
		option_ids: [],
		bundle_choices: [],
		...item,
	} );
	if ( result.ok ) {
		setCartCount( result.data.items );
		trackAdded(
			result.data.lines,
			Number( item.product_id ),
			Number( item.quantity ?? 1 )
		);
	}
	return result;
}

/** The forms bound already: a part of the page drawn anew brings new ones among them. */
const bound = new WeakSet< HTMLFormElement >();

/** Binds the forms that add a product to the cart, and those the page draws later. */
export function startAddToCart(): void {
	const bindAll = (): void =>
		document
			.querySelectorAll< HTMLFormElement >(
				'form[data-orillacart-add-to-cart]'
			)
			.forEach( bindAddToCart );
	bindAll();
	document.addEventListener( DRAWN, bindAll );
}

/** Sent on the document when the shopper chose otherwise in a product's form: a variation, an option, how many. */
export const CHOICE_CHANGED = 'orillacart:choice-changed';

/** What is chosen in a product's form, as the cart's API takes it; the answers to its questions are the shopper's own. */
export type Choice = {
	product_id: number;
	/** The variation the options make, once every choice is made. */
	variation_id: number | null;
	option_ids: number[];
	bundle_choices: number[];
	quantity: number;
};

/**
 * What the shopper chose in the page's form for a product; null where the page has none. A card of the product may
 * stand beside its own form, with nothing to choose in it: it answers only where it is alone.
 *
 * @param product The product.
 */
export function choiceOf( product: number ): Choice | null {
	const forms = Array.from(
		document.querySelectorAll< HTMLFormElement >(
			'form[data-orillacart-add-to-cart]'
		)
	).filter(
		( candidate ) =>
			candidate.querySelector< HTMLInputElement >( '[name="product_id"]' )
				?.value === String( product )
	);
	const form =
		forms.find( ( own ) => own.closest( '.orillacart-product--form' ) ) ??
		forms[ 0 ];
	if ( ! form ) {
		return null;
	}
	const {
		option_ids: options = [],
		bundle_choices: bundle = [],
		quantity,
	} = formBody( form, {
		lists: [ 'option_ids', 'bundle_choices' ],
		numbers: [ 'quantity' ],
	} );
	const ids = ( list: unknown ): number[] =>
		( Array.isArray( list ) ? list : [] )
			.map( Number )
			.filter( ( id ) => id > 0 );
	return {
		product_id: product,
		variation_id: variationOf( form, variationsOf( form ) )?.id ?? null,
		option_ids: ids( options ),
		bundle_choices: ids( bundle ),
		quantity: Number( quantity ) || 1,
	};
}

const variationsOf = ( form: HTMLFormElement ): Variation[] =>
	JSON.parse( form.dataset.variations ?? '[]' ) as Variation[];

const attributesOf = ( form: HTMLFormElement ): HTMLElement[] =>
	Array.from(
		form.querySelectorAll< HTMLElement >( '[data-orillacart-option]' )
	);

const chosenIn = ( form: HTMLFormElement ): number[] =>
	attributesOf( form )
		.map( chosenOption )
		.filter( ( id ) => id > 0 )
		.sort( ( a, b ) => a - b );

/**
 * The variation the chosen options make.
 *
 * @param form       The add-to-cart form.
 * @param variations The product's variations.
 */
function variationOf(
	form: HTMLFormElement,
	variations: Variation[]
): Variation | undefined {
	const chosen = chosenIn( form );
	return variations.find(
		( candidate ) =>
			candidate.option_ids.length === chosen.length &&
			candidate.option_ids.every(
				( id, index ) => id === chosen[ index ]
			)
	);
}

export function bindAddToCart( form: HTMLFormElement ): void {
	if ( bound.has( form ) ) {
		return;
	}
	bound.add( form );
	const variations = variationsOf( form );
	const gallery = bindGallery( productParts( form ) );
	if ( variations.length > 0 ) {
		form.addEventListener( 'change', () =>
			showVariation( form, variations, gallery )
		);
		showVariation( form, variations, gallery );
	}
	const bundle = Number( form.dataset.bundle ?? 0 );
	if ( bundle > 0 ) {
		form.addEventListener( 'change', ( event ) => {
			if (
				( event.target as HTMLElement ).matches(
					'[data-orillacart-bundle-choice]'
				)
			) {
				void showBundle( form, bundle );
			}
		} );
		void showBundle( form, bundle );
	}

	// After the form shows it.
	for ( const type of [ 'change', 'input' ] ) {
		form.addEventListener( type, () =>
			document.dispatchEvent( new CustomEvent( CHOICE_CHANGED ) )
		);
	}

	bindConditions( form );
	bindUploads(
		form,
		Number(
			form.querySelector< HTMLInputElement >( '[name="product_id"]' )
				?.value ?? 0
		)
	);

	form.addEventListener( 'submit', async ( event ) => {
		event.preventDefault();
		const button = form.querySelector< HTMLButtonElement >(
			'button[type="submit"]'
		);
		if ( button?.disabled ) {
			return;
		}
		clearErrors( form );
		// The field that tells the server a browser without the script posted the form is not the API's.
		const { orillacart_add_to_cart: _withoutScript, ...body } = formBody(
			form,
			{
				lists: [ 'option_ids', 'bundle_choices' ],
				numbers: [ 'product_id', 'quantity' ],
			}
		);
		const result = await send( form, () => addToCart( body ) );
		if ( result === null ) {
			return;
		}
		if ( result.ok ) {
			const cart = form.dataset.cartUrl;
			showMessage(
				form,
				__( 'Added to your cart.', 'orillacart' ),
				'success',
				cart
					? { url: cart, label: __( 'View cart', 'orillacart' ) }
					: undefined
			);
			return;
		}
		showMessage(
			form,
			failure( result, showErrors( form, result.violations ) ),
			'error'
		);
	} );
}

/** The latest bundle quote asked for on each form: an older answer arriving late is ignored. */
const bundleRequests = new WeakMap< HTMLFormElement, number >();

/**
 * Shows a bundle's price and stock with the items the customer chose, as the shop prices them.
 * @param form   The add-to-cart form.
 * @param bundle The bundle's product id.
 */
async function showBundle(
	form: HTMLFormElement,
	bundle: number
): Promise< void > {
	const request = ( bundleRequests.get( form ) ?? 0 ) + 1;
	bundleRequests.set( form, request );
	const { bundle_choices: choices = [] } = formBody( form, {
		lists: [ 'bundle_choices' ],
	} );
	const result = await api< BundleQuote >(
		'POST',
		`/products/${ bundle }/bundle-quote`,
		{ bundle_choices: choices }
	);
	if ( bundleRequests.get( form ) !== request ) {
		return;
	}
	const button = form.querySelector< HTMLButtonElement >(
		'button[type="submit"]'
	);
	if ( ! result.ok ) {
		// Not sold without a price: the customer is told why the button is off, and may choose again.
		if ( button ) {
			allowButton( form, button, false );
		}
		form.dataset.orillacartBundleFailed = '1';
		showMessage(
			form,
			result.message ||
				__(
					'The price of these choices could not be worked out. Choose again, or reload the page.',
					'orillacart'
				),
			'error'
		);
		return;
	}
	if ( form.dataset.orillacartBundleFailed === '1' ) {
		// The message about the quote that failed no longer holds.
		delete form.dataset.orillacartBundleFailed;
		const box = messageBox( form );
		if ( box ) {
			box.className = 'orillacart-message';
			box.textContent = '';
		}
	}
	// The price may be a block of its own, elsewhere on the page.
	findIn( productParts( form ), '[data-orillacart-price]' ).forEach(
		( price ) => {
			price.innerHTML = result.data.price_html;
		}
	);
	// The stock line may be a block of its own, elsewhere on the page, as well.
	findIn( productParts( form ), '[data-orillacart-stock]' ).forEach(
		( stock ) => {
			stock.textContent = stockText( {
				for_sale: result.data.for_sale,
				available: result.data.available,
			} );
		}
	);
	const quantity = form.querySelector< HTMLInputElement >(
		'input[name="quantity"]'
	);
	if ( quantity ) {
		quantity.max = String( result.data.available ?? 999 );
	}
	if ( button ) {
		allowButton( form, button, result.data.for_sale );
	}
}

/**
 * The stock line of a variation, or of a bundle with the items chosen, as the page's own (_product_stock).
 * @param stock              What is known of its stock.
 * @param stock.for_sale     Whether it can be bought.
 * @param stock.available    How many can be sold; null when stock does not limit it.
 * @param stock.on_backorder Sold on backorder, and the customer is told.
 * @param stock.sold_out     For sale, but none in stock.
 */
export function stockText( stock: {
	for_sale: boolean;
	available: number | null;
	on_backorder?: boolean;
	sold_out?: boolean;
} ): string {
	if ( stock.sold_out ) {
		return __( 'Out of stock', 'orillacart' );
	}
	if ( ! stock.for_sale ) {
		return __( 'Not available', 'orillacart' );
	}
	if ( stock.on_backorder ) {
		return __(
			'On backorder: ships when it is back in stock',
			'orillacart'
		);
	}
	return stock.available === null
		? __( 'In stock', 'orillacart' )
		: sprintf(
				/* translators: %d: how many are in stock */
				__( '%d in stock', 'orillacart' ),
				stock.available
			);
}

/** What the product's price, SKU and stock showed as the page came, by element. */
const asRendered = new WeakMap< Element, string >();

/**
 * Shows the SKU line when there is a SKU to show: the variation's, or the product's own.
 * @param sku       The SKU's element.
 * @param variation The chosen variation's SKU, if any.
 */
function showSku(
	sku: HTMLElement | null | undefined,
	variation: string | null
): void {
	const line = sku?.closest< HTMLElement >( '.orillacart-product__sku' );
	if ( sku && line ) {
		line.hidden =
			! variation && ( asRendered.get( sku ) ?? '' ).trim() === '';
	}
}

/**
 * The option chosen of an attribute, whether it is a list or buttons; 0 for none.
 * @param attribute The list, or what holds the buttons.
 */
function chosenOption( attribute: HTMLElement ): number {
	const field =
		attribute instanceof HTMLSelectElement
			? attribute
			: attribute.querySelector< HTMLInputElement >( 'input:checked' );
	return Number( field?.value ?? 0 );
}

/**
 * Marks the options that cannot be bought with what is chosen of the other attributes. They can still be chosen:
 * the page says why, and may offer to write when one is back.
 * @param attribute  What holds an attribute's buttons.
 * @param attributes All the attributes of the form.
 * @param variations The product's variations.
 */
function markGone(
	attribute: HTMLElement,
	attributes: HTMLElement[],
	variations: Variation[]
): void {
	const others = attributes
		.filter( ( other ) => other !== attribute )
		.map( chosenOption )
		.filter( ( id ) => id > 0 );
	attribute
		.querySelectorAll< HTMLInputElement >( 'input[type="radio"]' )
		.forEach( ( input ) => {
			const wanted = [ ...others, Number( input.value ) ];
			const gone = ! variations.some(
				( variation ) =>
					variation.for_sale &&
					! variation.sold_out &&
					wanted.every( ( id ) =>
						variation.option_ids.includes( id )
					)
			);
			const label = input.closest( 'label' );
			label?.classList.toggle( 'is-gone', gone );
			const words = label?.querySelector< HTMLElement >(
				'[data-orillacart-gone]'
			);
			if ( words ) {
				words.hidden = ! gone;
			}
		} );
}

/**
 * Shows the price, SKU and stock of the variation the chosen options make, once every choice is made.
 * @param form       The add-to-cart form.
 * @param variations The product's variations.
 * @param gallery
 */
function showVariation(
	form: HTMLFormElement,
	variations: Variation[],
	gallery: Gallery | null
): void {
	const attributes = attributesOf( form );
	const chosen = chosenIn( form );
	attributes.forEach( ( attribute ) =>
		markGone( attribute, attributes, variations )
	);
	const variation = variationOf( form, variations );
	const product = form.closest( '.orillacart-product' );
	const button = form.querySelector< HTMLButtonElement >(
		'button[type="submit"]'
	);
	// The SKU, the stock and the text may be blocks of their own as well, wherever the template put them; a form
	// that names no product has them in its own section.
	const own = productParts( form );
	const parts = own.length > 0 || ! product ? own : [ product ];
	const stocks = findIn( parts, '[data-orillacart-stock]' );
	const skus = findIn( parts, '[data-orillacart-sku]' );
	const choices = attributes.length;

	const descriptions = findIn(
		parts,
		'[data-orillacart-variation-description]'
	);
	// With a short description block, the variation's text shows there, below the product's, not in the form too.
	const apart = descriptions.filter( ( description ) =>
		description.closest( '.orillacart-product-excerpt' )
	);
	descriptions.forEach( ( description ) => {
		const shown =
			( apart.length === 0 || apart.includes( description ) ) &&
			!! variation?.description;
		description.textContent = shown ? ( variation?.description ?? '' ) : '';
		description.hidden = ! shown;
	} );
	// No estimate holds for what cannot be had now: not for sale, out of stock, or waiting on backorder.
	findIn( parts, '[data-orillacart-delivery]' ).forEach( ( estimate ) => {
		estimate.hidden =
			estimate.hasAttribute( 'data-orillacart-delivery-over' ) ||
			( !! variation &&
				( ! variation.for_sale ||
					variation.sold_out ||
					variation.on_backorder ) );
	} );
	gallery?.use(
		variation
			? [
					...( variation.image ? [ variation.image ] : [] ),
					...variation.gallery.filter(
						( picture ) => picture.id !== variation.image?.id
					),
				]
			: null
	);

	showBackInStock(
		parts,
		variation?.id ?? null,
		variation?.sold_out ?? false
	);
	const prices = findIn( parts, '[data-orillacart-price]' );
	// The product's own price, SKU and stock, as the page came, for when no variation is chosen.
	[ ...prices, ...skus, ...stocks ].forEach( ( part ) => {
		if ( ! asRendered.has( part ) ) {
			asRendered.set( part, part.innerHTML );
		}
	} );
	const quantity = form.querySelector< HTMLInputElement >(
		'input[name="quantity"]'
	);
	if ( quantity && quantity.dataset.orillacartMax === undefined ) {
		quantity.dataset.orillacartMax = quantity.max;
	}
	if ( ! variation ) {
		// What the variation chosen before showed goes: the product's own price, SKU and stock come back.
		[ ...prices, ...skus, ...stocks ].forEach( ( part ) => {
			part.innerHTML = asRendered.get( part ) ?? '';
		} );
		skus.forEach( ( sku ) => showSku( sku, null ) );
		if ( quantity ) {
			quantity.max = quantity.dataset.orillacartMax ?? '';
		}
		if ( chosen.length > 0 && chosen.length === choices ) {
			stocks.forEach( ( stock ) => {
				stock.textContent = __(
					'This combination is not sold.',
					'orillacart'
				);
			} );
		}
		if ( button ) {
			allowButton(
				form,
				button,
				! ( chosen.length > 0 && chosen.length === choices )
			);
		}
		return;
	}
	// Rendered by the shop's own template (escaped there): the variation's price as the page shows prices.
	prices.forEach( ( price ) => {
		price.innerHTML = variation.price;
	} );
	skus.forEach( ( sku ) => {
		// A variation without a SKU of its own is sold under the product's.
		if ( variation.sku ) {
			sku.textContent = variation.sku;
		} else {
			sku.innerHTML = asRendered.get( sku ) ?? '';
		}
		showSku( sku, variation.sku );
	} );
	stocks.forEach( ( stock ) => {
		stock.textContent = stockText( variation );
	} );
	if ( quantity ) {
		quantity.max = String( variation.available ?? 999 );
	}
	if ( button ) {
		allowButton( form, button, variation.for_sale );
	}
}
