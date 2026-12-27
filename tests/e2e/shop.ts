/**
 * Sets up a small shop through the REST API, as the admin, for the end-to-end tests, and takes it down again.
 */
/// <reference types="node" />
import { execSync } from 'child_process';
import type { FrameLocator, Page } from '@playwright/test';
import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

export type ShopPages = {
	shop: number | null;
	cart: number | null;
	checkout: number | null;
	account: number | null;
};

export type Shop = {
	lamp: number;
	miniCartUrl: string;
	hoodie: number;
	rate: number;
	urls: { shop: string; cart: string; checkout: string; account: string };
	lampUrl: string;
	hoodieUrl: string;
};

const BILLING = {
	first_name: 'Ada',
	last_name: 'Lovelace',
	street: '1 Vitosha Blvd',
	city: 'Sofia',
	postcode: '1000',
	phone: '+359 2 000 0000',
};
export { BILLING };

/**
 * Fills in who orders and where they live, at checkout.
 *
 * @param page  The checkout.
 * @param email Theirs.
 */
export async function fillBilling( page: Page, email: string ) {
	await page.getByLabel( 'Email' ).fill( email );
	await page.locator( '#billing-first_name' ).fill( BILLING.first_name );
	await page.locator( '#billing-last_name' ).fill( BILLING.last_name );
	await page.locator( '#billing-street' ).fill( BILLING.street );
	await page.locator( '#billing-city' ).fill( BILLING.city );
	await page.locator( '#billing-postcode' ).fill( BILLING.postcode );
	await page.locator( '#billing-phone' ).fill( BILLING.phone );
	await page.locator( '#billing-country' ).selectOption( 'BG' );
}

/**
 * What an extension shows on a page: in the frame inside its frame, which keeps it from moving to another site.
 *
 * @param page The page.
 * @param at   Which of the page’s frames, from 0.
 */
export function framed( page: Page, at = 0 ): FrameLocator {
	return page
		.locator( 'iframe[data-orillacart-frame]' )
		.nth( at )
		.contentFrame()
		.frameLocator( 'iframe' );
}

/**
 * Enables an extension with the files it has, as the admin screen does: it reads them, then says which it read.
 *
 * @param requestUtils The admin's API access.
 * @param id           The extension.
 * @param grant        The permissions granted.
 */
export async function enableExtension(
	requestUtils: RequestUtils,
	id: string,
	grant: string[]
): Promise< void > {
	const path = `/orillacart/v1/addons/extensions/${ id }`;
	const shown = await requestUtils.rest< { files_digest: string } >( {
		path,
	} );
	await requestUtils.rest( {
		path: `${ path }/enable`,
		method: 'POST',
		data: { files_digest: shown.files_digest, grant },
	} );
}

/**
 * DELETE through the REST API. The shop's routes answer 204 with no body, which the
 * utilities' rest() cannot read as JSON.
 *
 * @param requestUtils The admin's API access.
 * @param path         The route, below /wp-json.
 */
export async function remove(
	requestUtils: RequestUtils,
	path: string
): Promise< void > {
	if ( ! requestUtils.storageState?.nonce ) {
		await requestUtils.setupRest();
	}
	const response = await requestUtils.request.fetch(
		`${ requestUtils.storageState?.rootURL ?? '' }${ path.replace( /^\//, '' ) }`,
		{
			method: 'DELETE',
			headers: { 'X-WP-Nonce': requestUtils.storageState?.nonce ?? '' },
		}
	);
	if ( ! response.ok() ) {
		throw new Error(
			`DELETE ${ path }: ${ response.status() } ${ await response.text() }`
		);
	}
}

/**
 * The shop's pages, made again when an earlier run removed one: each a page holding its block.
 *
 * @param requestUtils The admin's API access.
 */
async function ensurePages(
	requestUtils: RequestUtils
): Promise< Record< keyof ShopPages, number > > {
	const pages = await requestUtils.rest< ShopPages >( {
		path: '/orillacart/v1/shop-pages',
	} );
	const blocks = {
		shop: 'products',
		cart: 'cart',
		checkout: 'checkout',
		account: 'account',
	} as const;
	const ids = {} as Record< keyof ShopPages, number >;
	for ( const part of Object.keys( blocks ) as ( keyof ShopPages )[] ) {
		const id = pages[ part ];
		const exists =
			id !== null &&
			( await requestUtils
				.rest< { status: string } >( { path: `/wp/v2/pages/${ id }` } )
				.then( ( page ) => page.status === 'publish' )
				.catch( () => false ) );
		ids[ part ] =
			exists && id !== null
				? id
				: (
						await requestUtils.rest< { id: number } >( {
							method: 'POST',
							path: '/wp/v2/pages',
							data: {
								title: `Shop ${ part }`,
								status: 'publish',
								content: `<!-- wp:orillacart/${ blocks[ part ] } {"align":"wide"} /-->`,
							},
						} )
					).id;
	}
	await requestUtils.rest( {
		method: 'PUT',
		path: '/orillacart/v1/shop-pages',
		data: ids,
	} );
	return ids;
}

export async function product(
	requestUtils: RequestUtils,
	title: string,
	details: Record< string, unknown >
): Promise< { id: number; link: string; saved: Record< string, unknown > } > {
	const post = await requestUtils.rest< { id: number; link: string } >( {
		method: 'POST',
		path: '/wp/v2/orillacart_product',
		data: {
			title,
			status: 'publish',
			content: `<p>About the ${ title }.</p>`,
		},
	} );
	const saved = await requestUtils.rest< Record< string, unknown > >( {
		method: 'PUT',
		path: `/orillacart/v1/products/${ post.id }`,
		data: details,
	} );
	return { id: post.id, link: post.link, saved };
}

export async function setUpShop( requestUtils: RequestUtils ): Promise< Shop > {
	await tearDownShop( requestUtils );

	const lamp = await product( requestUtils, 'E2E Lamp', {
		price: '40',
		sale: { price: '30' },
		stock_mode: 'always_available',
		weight: '1',
	} );
	const hoodie = await product( requestUtils, 'E2E Hoodie', {
		price: '50',
		stock_mode: 'always_available',
		attributes: [
			{ name: 'Size', options: [ { name: 'S' }, { name: 'M' } ] },
		],
	} );
	const attributes = hoodie.saved.attributes as {
		options: { id: number }[];
	}[];
	const [ small, medium ] = attributes[ 0 ]?.options ?? [];
	await requestUtils.rest( {
		method: 'POST',
		path: `/orillacart/v1/products/${ hoodie.id }/variations`,
		data: {
			option_ids: [ small?.id ],
			price: '48',
			stock_mode: 'always_available',
		},
	} );
	await requestUtils.rest( {
		method: 'POST',
		path: `/orillacart/v1/products/${ hoodie.id }/variations`,
		data: {
			option_ids: [ medium?.id ],
			price: '52',
			stock_mode: 'always_available',
		},
	} );

	const carrier = await requestUtils.rest< { rates: { id: number }[] } >( {
		method: 'POST',
		path: '/orillacart/v1/carriers',
		data: {
			name: 'E2E Courier',
			rates: [ { name: 'Bulgaria', price: '5', regions: [ 'BG' ] } ],
		},
	} );
	await requestUtils.rest( {
		method: 'PUT',
		path: '/orillacart/v1/payment-methods/bank_transfer',
		data: {
			name: 'Bank transfer',
			active: true,
			receipt_note: 'Pay to IBAN BG00 E2E',
		},
	} );
	await requestUtils.rest( {
		method: 'PUT',
		path: '/orillacart/v1/customer-settings',
		data: { accounts: 'optional' },
	} );
	await shopIn( requestUtils, 'BG' );

	const pages = await ensurePages( requestUtils );
	const miniCart = await requestUtils.rest< { link: string } >( {
		method: 'POST',
		path: '/wp/v2/pages',
		data: {
			title: 'E2E Mini cart',
			status: 'publish',
			content:
				'<!-- wp:orillacart/mini-cart {"showButtons":true} /--><!-- wp:orillacart/products /-->',
		},
	} );
	// The test site's Apache cannot answer before work after the response, so the queue waits for cron.
	runJobs();
	const link = async ( id: number ) =>
		(
			await requestUtils.rest< { link: string } >( {
				path: `/wp/v2/pages/${ id }`,
			} )
		).link;

	return {
		lamp: lamp.id,
		miniCartUrl: miniCart.link,
		hoodie: hoodie.id,
		rate: carrier.rates[ 0 ]?.id ?? 0,
		lampUrl: lamp.link,
		hoodieUrl: hoodie.link,
		urls: {
			shop: await link( pages.shop ),
			cart: await link( pages.cart ),
			checkout: await link( pages.checkout ),
			account: await link( pages.account ),
		},
	};
}

/**
 * Runs the jobs the shop queued, such as the search index, as WP-Cron would within a minute.
 */
export function runJobs(): void {
	execSync( 'npx wp-env run tests-cli wp orillacart jobs work', {
		stdio: 'ignore',
	} );
}

/**
 * The last link of the pattern the email got: the test site keeps its mail (its mu-plugin).
 * @param email   The address.
 * @param pattern The link, as the first group of a pattern of the email's HTML.
 * @param subject Words of the email's subject, to tell it from others with such links.
 */
export function mailedLink(
	email: string,
	pattern: RegExp,
	subject = ''
): string {
	const kept = JSON.parse(
		execSync(
			'npx wp-env run tests-cli wp option get orillacart_test_mail --format=json',
			{ encoding: 'utf8' }
		)
			.split( '\n' )
			.find( ( line ) => line.startsWith( '[' ) ) ?? '[]'
	) as { to: string; subject: string; message: string }[];
	for ( const mail of kept.reverse() ) {
		const link = pattern.exec( mail.message );
		if (
			mail.to === email &&
			mail.subject.includes( subject ) &&
			link?.[ 1 ]
		) {
			return link[ 1 ].replace( /&amp;/g, '&' );
		}
	}
	throw new Error( `No link of ${ pattern.source } for ${ email }.` );
}

/**
 * The link to make an account the email got last.
 * @param email The address.
 */
export function accountLink( email: string ): string {
	return mailedLink( email, /href="([^"]*orillacart_account=[a-f0-9]{64})"/ );
}

/**
 * A link that brings back the cart left at checkout with the email, as the reminder's would: its token set in the
 * database, since the reminder goes hours later.
 * @param email The address given at checkout.
 * @param token 64 hexadecimal characters.
 */
export function cartLink( email: string, token: string ): string {
	execSync(
		// Only the latest cart with the email: carts of earlier runs stay, and one may hold the token still.
		`npx wp-env run tests-cli wp db query "UPDATE wp_orillacart_carts SET recover_hash = NULL WHERE recover_hash = SHA2('${ token }', 256); UPDATE wp_orillacart_carts SET recover_hash = SHA2('${ token }', 256) WHERE contact_email = '${ email }' ORDER BY id DESC LIMIT 1"`,
		{ stdio: 'ignore' }
	);
	return `orillacart_cart_link=${ token }`;
}

/**
 * Lets customers return items for so many days after their order shipped, or takes no returns.
 * @param requestUtils The admin's API access.
 * @param days         The return window, or null.
 */
export async function takeReturns(
	requestUtils: RequestUtils,
	days: number | null
): Promise< void > {
	const {
		weight_units: weightUnits,
		dimension_units: dimensionUnits,
		currency_positions: currencyPositions,
		price_decimals: decimals,
		currency_decimals: currencyDecimals,
		report_days: reportDays,
		...settings
	} = await requestUtils.rest< Record< string, unknown > >( {
		path: '/orillacart/v1/settings',
	} );
	await requestUtils.rest( {
		method: 'PUT',
		path: '/orillacart/v1/settings',
		data: { ...settings, return_days: days },
	} );
}

/**
 * Puts the shop in a country, or in none: the cart estimates tax and shipping there.
 * @param requestUtils
 * @param country      ISO 3166-1 code, or null.
 */
async function shopIn(
	requestUtils: RequestUtils,
	country: string | null
): Promise< void > {
	const {
		weight_units: weightUnits,
		dimension_units: dimensionUnits,
		currency_positions: currencyPositions,
		price_decimals: decimals,
		currency_decimals: currencyDecimals,
		report_days: reportDays,
		...settings
	} = await requestUtils.rest< Record< string, unknown > >( {
		path: '/orillacart/v1/settings',
	} );
	await requestUtils.rest( {
		method: 'PUT',
		path: '/orillacart/v1/settings',
		data: { ...settings, shop_country: country, shop_state: null },
	} );
}

/**
 * Removes what setUpShop made and the customers the tests made, cancels the orders they left waiting for a
 * payment, and empties the admin's cart.
 * @param requestUtils
 */
export async function tearDownShop(
	requestUtils: RequestUtils
): Promise< void > {
	await shopIn( requestUtils, null );
	// The orders the tests left waiting for a payment are cancelled, and the admin's cart emptied: the admin's
	// waiting orders count toward the shop's "unpaid orders each", and a cart keeps items of products that are
	// gone, so a few runs on one site would refuse the next run's orders.
	// Before the products go: a cancelled order gives its stock back.
	const waiting: number[] = [];
	for ( let page = 1, pages = 1; page <= pages; page++ ) {
		const found = await requestUtils.rest< {
			orders: { number: number; email: string }[];
			pages: number;
		} >( {
			path: `/orillacart/v1/orders?status=on_hold,pending_payment&per_page=100&page=${ page }`,
		} );
		pages = found.pages;
		waiting.push(
			...found.orders
				.filter( ( order ) => order.email.startsWith( 'e2e' ) )
				.map( ( order ) => order.number )
		);
	}
	for ( const number of waiting ) {
		await requestUtils.rest( {
			method: 'PUT',
			path: `/orillacart/v1/orders/${ number }/status`,
			data: { status: 'cancelled' },
		} );
	}
	const cart = await requestUtils.rest< { lines: { id: number }[] } >( {
		path: '/orillacart/v1/cart',
	} );
	for ( const line of cart.lines ) {
		await remove( requestUtils, `/orillacart/v1/cart/items/${ line.id }` );
	}
	const products = await requestUtils.rest< { id: number }[] >( {
		path: '/wp/v2/orillacart_product?search=E2E&status=any&per_page=100&_fields=id',
	} );
	for ( const { id } of products ) {
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/orillacart_product/${ id }`,
			params: { force: true },
		} );
	}
	const pages = await requestUtils.rest< { id: number }[] >( {
		path: '/wp/v2/pages?search=E2E&status=any&per_page=100&_fields=id',
	} );
	for ( const { id } of pages ) {
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/pages/${ id }`,
			params: { force: true },
		} );
	}
	const carriers = await requestUtils.rest< { id: number; name: string }[] >(
		{
			path: '/orillacart/v1/carriers',
		}
	);
	for ( const carrier of carriers.filter( ( item ) =>
		item.name.startsWith( 'E2E' )
	) ) {
		await remove( requestUtils, `/orillacart/v1/carriers/${ carrier.id }` );
	}
	const forms = await requestUtils.rest< { id: number; name: string }[] >( {
		path: '/orillacart/v1/forms',
	} );
	for ( const form of forms.filter( ( item ) =>
		item.name.startsWith( 'E2E' )
	) ) {
		await remove( requestUtils, `/orillacart/v1/forms/${ form.id }` );
	}
	const users = await requestUtils.rest< { id: number }[] >( {
		path: '/wp/v2/users?search=e2e-&context=edit&per_page=100&_fields=id',
	} );
	for ( const { id } of users ) {
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/users/${ id }`,
			params: { force: true, reassign: 1 },
		} );
	}
}
