/**
 * The setup, as a new shop's owner goes through it: a German shop selling to consumers in the EU, set up by the
 * wizard, opened, and a visitor's order taxed, shipped and paid as the plan said. Everything the setup made is
 * taken away again after.
 */
import { existsSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'fs';
import { dirname, join } from 'path';

import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

import {
	mailedLink,
	remove,
	runJobs,
	setUpShop,
	type Shop,
	tearDownShop,
} from './shop';

let shop: Shop;

/** What the shop had before the setup, to put back after it. */
interface Before {
	archive: { settings: Record< string, unknown > };
	tax: Record< string, unknown >;
	groups: number[];
	carriers: number[];
	pages: number[];
	methods: Record< string, unknown >[];
}
let before: Before;

/**
 * Where what the shop had before is kept until it is put back (PLAN 1221). A run stopped midway (a dropped
 * connection, a test cut short) leaves the file, and the next run puts the shop back from it, not from the German
 * shop the stopped run left, which the integration tests would then meet.
 */
const RESTORE_POINT = join(
	process.env.WP_ARTIFACTS_PATH ?? 'artifacts',
	'setup-restore-point.json'
);

async function ids( requestUtils: RequestUtils, path: string ) {
	const rows = await requestUtils.rest< { id: number }[] >( { path } );
	return rows.map( ( row ) => row.id );
}

/**
 * What an earlier run of this test that failed may have left: the setup makes these by name.
 * @param requestUtils
 */
async function removeLeftovers( requestUtils: RequestUtils ) {
	const tax = await requestUtils.rest< Record< string, unknown > >( {
		path: '/orillacart/v1/tax/settings',
	} );
	const {
		bases: _bases,
		providers: _providers,
		eu_threshold_is_default: _euThresholdIsDefault,
		...settings
	} = tax;
	await requestUtils.rest( {
		method: 'PUT',
		path: '/orillacart/v1/tax/settings',
		data: {
			...settings,
			default_group_id: null,
			basis: 'shipping_address',
		},
	} );
	const groups = await requestUtils.rest< { id: number; name: string }[] >( {
		path: '/orillacart/v1/tax/groups',
	} );
	for ( const group of groups.filter( ( { name } ) =>
		[
			'Standard rate',
			'Reduced rate',
			'Second reduced rate',
			'Super-reduced rate',
			'Zero rate',
		].includes( name )
	) ) {
		await remove( requestUtils, `/orillacart/v1/tax/groups/${ group.id }` );
	}
	const carriers = await requestUtils.rest< { id: number; name: string }[] >(
		{ path: '/orillacart/v1/carriers' }
	);
	for ( const carrier of carriers.filter( ( { name } ) =>
		[ 'Standard shipping', 'Our shop' ].includes( name )
	) ) {
		await remove( requestUtils, `/orillacart/v1/carriers/${ carrier.id }` );
	}
	const pages = await requestUtils.rest<
		{ id: number; title: { rendered: string } }[]
	>( { path: '/wp/v2/pages?status=any&per_page=100&_fields=id,title' } );
	for ( const page of pages.filter( ( { title } ) =>
		[
			'Terms of sale',
			'Right of withdrawal',
			'Shipping and payment',
			'Impressum',
			'Legal notice',
		].includes( title.rendered )
	) ) {
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/pages/${ page.id }`,
			params: { force: true },
		} );
	}
	await requestUtils.rest( {
		method: 'PUT',
		path: '/orillacart/v1/opening',
	} );
}

/**
 * Puts back what the shop had before the setup.
 * @param requestUtils
 */
async function putBack( requestUtils: RequestUtils ) {
	const restored = await requestUtils.rest< {
		refused: Record< string, string >;
	} >( {
		method: 'PUT',
		path: '/orillacart/v1/settings-archive',
		data: before.archive,
	} );
	expect( Object.keys( restored.refused ) ).toEqual( [] );
	// The groups the setup made are not the default any more, so they can go.
	const {
		bases: _bases,
		providers: _providers,
		eu_threshold_is_default: _euThresholdIsDefault,
		...tax
	} = before.tax;
	await requestUtils.rest( {
		method: 'PUT',
		path: '/orillacart/v1/tax/settings',
		data: tax,
	} );
	await requestUtils.rest( {
		method: 'PUT',
		path: '/orillacart/v1/legal-settings',
		data: { accept_terms: false, order_button: 'place_order' },
	} );
	await requestUtils.rest( {
		method: 'PUT',
		path: '/orillacart/v1/opening',
	} );
	for ( const method of before.methods ) {
		await requestUtils.rest( {
			method: 'PUT',
			path: `/orillacart/v1/payment-methods/${ method.gateway }`,
			data: {
				name: method.name,
				active: method.active,
				position: method.position,
				countries: method.countries,
				instructions: method.instructions,
				receipt_note: method.receipt_note,
				fee: method.fee,
				fee_percent: method.fee_percent,
				fee_label: method.fee_label,
			},
		} );
	}
	for ( const id of (
		await ids( requestUtils, '/orillacart/v1/carriers' )
	).filter( ( carrier ) => ! before.carriers.includes( carrier ) ) ) {
		await remove( requestUtils, `/orillacart/v1/carriers/${ id }` );
	}
	for ( const id of (
		await ids( requestUtils, '/orillacart/v1/tax/groups' )
	).filter( ( group ) => ! before.groups.includes( group ) ) ) {
		await remove( requestUtils, `/orillacart/v1/tax/groups/${ id }` );
	}
	for ( const id of (
		await ids(
			requestUtils,
			'/wp/v2/pages?status=any&per_page=100&_fields=id'
		)
	).filter( ( page ) => ! before.pages.includes( page ) ) ) {
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/pages/${ id }`,
			params: { force: true },
		} );
	}
}

test.beforeAll( async ( { requestUtils } ) => {
	shop = await setUpShop( requestUtils );
} );

test.beforeEach( async ( { requestUtils } ) => {
	await removeLeftovers( requestUtils );
	if ( existsSync( RESTORE_POINT ) ) {
		// A run stopped midway left the shop set up: it is put back before this one starts.
		before = JSON.parse( readFileSync( RESTORE_POINT, 'utf8' ) ) as Before;
		await putBack( requestUtils );
		return;
	}
	before = {
		archive: await requestUtils.rest( {
			path: '/orillacart/v1/settings-archive',
		} ),
		tax: await requestUtils.rest( { path: '/orillacart/v1/tax/settings' } ),
		groups: await ids( requestUtils, '/orillacart/v1/tax/groups' ),
		carriers: await ids( requestUtils, '/orillacart/v1/carriers' ),
		pages: await ids(
			requestUtils,
			'/wp/v2/pages?status=any&per_page=100&_fields=id'
		),
		methods: await requestUtils.rest( {
			path: '/orillacart/v1/payment-methods',
		} ),
	};
	mkdirSync( dirname( RESTORE_POINT ), { recursive: true } );
	writeFileSync( RESTORE_POINT, JSON.stringify( before ) );
} );

test.afterEach( async ( { requestUtils } ) => {
	await putBack( requestUtils );
	// Put back: the next run starts from the shop as it is.
	rmSync( RESTORE_POINT, { force: true } );
} );

test.afterAll( async ( { requestUtils } ) => {
	await tearDownShop( requestUtils );
} );

test( 'sets up a German shop for consumers in the EU, opens it, and a visitor buys from it', async ( {
	admin,
	page,
	browser,
	requestUtils,
} ) => {
	test.slow();
	await admin.visitAdminPage( 'admin.php', 'page=orillacart-setup' );

	// Your business
	await page.getByRole( 'button', { name: 'Your business' } ).click();
	await page
		.getByLabel( 'Legal name of the business' )
		.fill( 'E2E Acme GmbH' );
	await page.getByLabel( 'Street and number' ).fill( 'Hauptstraße 1' );
	await page.getByLabel( 'Postcode' ).fill( '80331' );
	await page.getByLabel( 'City' ).fill( 'München' );
	await page.getByLabel( 'Country the shop sells from' ).selectOption( 'DE' );
	await expect( page.getByLabel( 'Currency' ) ).toHaveValue( 'EUR' );
	await page.getByLabel( 'Email for customers' ).fill( 'shop@acme.test' );
	await page.getByRole( 'button', { name: 'Save and go on' } ).click();

	// Customers
	await expect(
		page.getByRole( 'heading', { name: 'Customers' } )
	).toBeVisible();
	await page.getByRole( 'radio', { name: 'Both' } ).check();
	await page.getByRole( 'radio', { name: 'In the EU' } ).check();
	await page.getByRole( 'button', { name: 'Save and go on' } ).click();

	// Tax: registered for VAT, below the EU's threshold.
	await expect(
		page.getByText( 'MwSt. here: 19% standard, 7% reduced' )
	).toBeVisible();
	await page.getByRole( 'button', { name: 'Save and go on' } ).click();

	// Shipping: 4.90 at home, free from 50; 12.90 in the rest of the EU.
	await expect( page.getByText( 'The rest of the EU' ) ).toBeVisible();
	await page.getByRole( 'button', { name: 'Save and go on' } ).click();

	// Payments
	await page.getByLabel( 'IBAN' ).fill( 'DE89 3704 0044 0532 0130 00' );
	await page.getByRole( 'button', { name: 'Save and go on' } ).click();

	// Legal, emails
	await expect(
		page.getByText(
			/Consumers may withdraw from a purchase within 14 days/
		)
	).toBeVisible();
	await page.getByRole( 'button', { name: 'Save and go on' } ).click();
	await expect( page.getByLabel( 'Their address' ) ).toHaveValue(
		'shop@acme.test'
	);
	await page.getByRole( 'button', { name: 'Save and go on' } ).click();

	// Products: the shop's test products are there.
	await page.getByRole( 'button', { name: 'Go on' } ).click();

	// Review: nothing saved until applied. The test site was set up before, so "Opening soon" starts unticked.
	const soon = page.getByRole( 'checkbox', { name: /Opening soon/ } );
	await soon.check();
	await expect( soon ).toBeChecked();
	await expect(
		page.getByText( 'A tax group "Standard rate" at 19% (MwSt.).' )
	).toBeVisible();
	await expect(
		page.getByText(
			'Checkout asks customers to accept the terms of sale, and its button says "Buy now".'
		)
	).toBeVisible();
	await page.getByRole( 'button', { name: 'Apply the setup' } ).click();

	// Open: the drafts stop it until they are published.
	await expect(
		page.getByRole( 'heading', { name: 'Before the shop can sell' } )
	).toBeVisible();
	await expect(
		page.getByText( 'The terms of sale are not published.' )
	).toBeVisible();
	await expect(
		page.getByRole( 'button', { name: 'Open the shop' } )
	).toBeDisabled();

	// A visitor sees "Opening soon" meanwhile.
	const visitor = await browser.newContext( {
		storageState: { cookies: [], origins: [] },
	} );
	const visit = await visitor.newPage();
	const closed = await visit.goto( shop.urls.shop );
	expect( closed?.status() ).toBe( 503 );
	await expect(
		visit.getByRole( 'heading', { name: 'Opening soon' } )
	).toBeVisible();

	const legal = await requestUtils.rest< Record< string, number | null > >( {
		path: '/orillacart/v1/legal-settings',
	} );
	for ( const part of [ 'terms', 'withdrawal' ] ) {
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/pages/${ legal[ part ] }`,
			data: { status: 'publish' },
		} );
	}
	await page.getByRole( 'button', { name: 'Check again' } ).click();
	await expect(
		page.locator( '.components-notice__content', {
			hasText: 'Nothing stops the shop from selling.',
		} )
	).toBeVisible();
	await page.getByRole( 'button', { name: 'Open the shop' } ).click();
	await expect(
		page.locator( '.components-notice__content', {
			hasText: 'The shop is open.',
		} )
	).toBeVisible();

	// The visitor buys: prices with MwSt., shipping at home, the terms accepted, "Buy now".
	await visit.goto( shop.urls.shop );
	const card = visit.locator( '.orillacart-product-card', {
		hasText: 'E2E Lamp',
	} );
	await card.getByRole( 'button', { name: /Add to cart/ } ).click();
	await expect( card.getByRole( 'status' ) ).toContainText( 'Added' );
	await visit.goto( shop.urls.checkout );
	await visit.getByLabel( 'Email' ).fill( 'e2e-visitor@example.com' );
	await visit.locator( '#billing-first_name' ).fill( 'Ada' );
	await visit.locator( '#billing-last_name' ).fill( 'Lovelace' );
	await visit.locator( '#billing-street' ).fill( 'Marienplatz 2' );
	await visit.locator( '#billing-city' ).fill( 'München' );
	await visit.locator( '#billing-postcode' ).fill( '80331' );
	await visit.locator( '#billing-phone' ).fill( '+49 89 000000' );
	await visit.locator( '#billing-country' ).selectOption( 'DE' );
	await expect( visit.locator( '.orillacart-total' ) ).toContainText(
		'34.90'
	);
	await expect( visit.locator( '.orillacart-slip' ) ).toContainText(
		'MwSt.'
	);
	await visit.getByRole( 'radio', { name: 'Bank transfer' } ).check();
	const buy = visit.getByRole( 'button', { name: 'Buy now' } );
	await expect( buy ).toBeVisible();
	await expect(
		visit
			.locator( '.orillacart-checkout__withdrawal' )
			.getByRole( 'link', { name: 'right of withdrawal' } )
	).toBeVisible();
	await visit.getByLabel( /I accept the/ ).check();
	await buy.click();

	await expect(
		visit.getByRole( 'heading', { name: 'Thank you for your order' } )
	).toBeVisible();
	await expect(
		visit.getByText( /Pay to E2E Acme GmbH, IBAN DE89/ )
	).toBeVisible();

	// Then withdraws from it, from the link at the foot of every page, without an account.
	const orders = await requestUtils.rest< {
		orders: { number: number; email: string }[];
	} >( {
		path: '/orillacart/v1/orders',
		params: { search: 'e2e-visitor@example.com' },
	} );
	const placed = orders.orders[ 0 ]?.number;
	await visit
		.getByRole( 'link', { name: 'Withdraw from contract here' } )
		.click();
	await visit.getByLabel( 'Order number' ).fill( String( placed ) );
	await visit
		.getByLabel( 'Email you ordered with' )
		.fill( 'e2e-visitor@example.com' );
	await visit.getByLabel( 'Your name' ).fill( 'Ada Lovelace' );
	await visit.getByLabel( 'Some of the items' ).check();
	await visit
		.getByLabel( 'Which items, and how many' )
		.fill( 'the one lamp' );
	await visit.getByRole( 'button', { name: 'Confirm withdrawal' } ).click();
	await expect(
		visit.getByRole( 'heading', { name: 'We received your withdrawal' } )
	).toBeVisible();
	await expect( visit.getByText( 'the one lamp' ) ).toBeVisible();

	// Received already. The email that confirms it brings a link to name the items exactly.
	runJobs();
	await visit.goto(
		mailedLink(
			'e2e-visitor@example.com',
			/href="([^"]*orillacart_withdrawal=[^"]+)"/,
			'We received your withdrawal from order'
		)
	);
	await visit.getByLabel( 'Your name' ).fill( 'Ada Lovelace' );
	await expect( visit.getByLabel( 'E2E Lamp' ) ).toHaveValue( '1' );
	await visit
		.getByLabel( 'Send the confirmation to' )
		.fill( 'e2e-visitor@example.com' );
	await visit.getByRole( 'button', { name: 'Confirm withdrawal' } ).click();
	await expect(
		visit.getByRole( 'heading', { name: 'We received your withdrawal' } )
	).toBeVisible();
	await expect( visit.getByText( '1 × E2E Lamp' ) ).toBeVisible();

	// A withdrawal from a whole order counts at once; its email asks whether it was them, and the shop sees the answer.
	const second = await requestUtils.rest< { number: number } >( {
		path: '/orillacart/v1/orders',
		method: 'POST',
		data: {
			email: 'e2e-visitor@example.com',
			billing: {
				first_name: 'Ada',
				last_name: 'Lovelace',
				street: '1 Vitosha Blvd',
				city: 'Sofia',
				postcode: '1000',
				country: 'BG',
				phone: '+359 2 000 0000',
			},
			items: [ { product_id: shop.lamp, quantity: 1 } ],
			payment: 'bank_transfer',
			shipping_option: `rate:${ shop.rate }`,
		},
	} );
	await visit.goto( new URL( visit.url() ).pathname );
	await visit.getByLabel( 'Order number' ).fill( String( second.number ) );
	await visit
		.getByLabel( 'Email you ordered with' )
		.fill( 'e2e-visitor@example.com' );
	await visit.getByLabel( 'Your name' ).fill( 'Ada Lovelace' );
	await visit.getByRole( 'button', { name: 'Confirm withdrawal' } ).click();
	await expect(
		visit.getByRole( 'heading', { name: 'We received your withdrawal' } )
	).toBeVisible();
	runJobs();
	await visit.goto(
		mailedLink(
			'e2e-visitor@example.com',
			/href="([^"]*orillacart_withdrawal=[^"]+)"/,
			`We received your withdrawal from order #${ second.number }`
		)
	);
	await visit.getByRole( 'button', { name: 'Yes, it was me' } ).click();
	await expect(
		visit.getByText( 'We know now that the withdrawal is yours.' )
	).toBeVisible();
	const answered = await requestUtils.rest< {
		returns: { proof: string | null }[];
	} >( { path: `/orillacart/v1/orders/${ second.number }/returns` } );
	expect( answered.returns[ 0 ]?.proof ).toBe( 'given' );
	await visitor.close();
} );

test( 'sets up a US shop collecting sales tax in California, and a visitor there buys from it', async ( {
	admin,
	page,
	browser,
} ) => {
	test.slow();
	await admin.visitAdminPage( 'admin.php', 'page=orillacart-setup' );

	await page.getByRole( 'button', { name: 'Your business' } ).click();
	await page
		.getByLabel( 'Legal name of the business' )
		.fill( 'E2E Acme Inc.' );
	await page.getByLabel( 'Street and number' ).fill( '1 Market St' );
	await page.getByLabel( 'Postcode' ).fill( '94105' );
	await page.getByLabel( 'City' ).fill( 'San Francisco' );
	await page.getByLabel( 'Country the shop sells from' ).selectOption( 'US' );
	await page.getByLabel( 'State or province' ).selectOption( 'CA' );
	await expect( page.getByLabel( 'Currency' ) ).toHaveValue( 'USD' );
	await page.getByLabel( 'Email for customers' ).fill( 'shop@acme.test' );
	await page.getByRole( 'button', { name: 'Save and go on' } ).click();

	await expect(
		page.getByRole( 'heading', { name: 'Customers' } )
	).toBeVisible();
	await expect(
		page.getByRole( 'radio', { name: 'In the EU' } )
	).toHaveCount( 0 );
	await page.getByRole( 'radio', { name: 'Consumers' } ).check();
	await page
		.getByRole( 'radio', { name: 'Only in its own country' } )
		.check();
	await page.getByRole( 'button', { name: 'Save and go on' } ).click();

	// Tax: the states with nexus, not VAT.
	await page.getByRole( 'checkbox', { name: 'CA (7.25%)' } ).check();
	await page.getByRole( 'button', { name: 'Save and go on' } ).click();

	await expect( page.getByText( 'Your country' ) ).toBeVisible();
	await page.getByRole( 'button', { name: 'Save and go on' } ).click();

	// Payments: by cheque; US accounts have no IBAN.
	await page.getByRole( 'checkbox', { name: 'Bank transfer' } ).uncheck();
	await page.getByRole( 'checkbox', { name: 'Cheque' } ).check();
	await page.getByRole( 'button', { name: 'Save and go on' } ).click();

	await expect( page.getByText( /Consumers may withdraw/ ) ).toHaveCount( 0 );
	await expect( page.getByLabel( 'The order button says' ) ).toHaveValue(
		'place_order'
	);
	await page.getByRole( 'button', { name: 'Save and go on' } ).click();
	await page.getByRole( 'button', { name: 'Save and go on' } ).click();
	await page.getByRole( 'button', { name: 'Go on' } ).click();

	const soon = page.getByRole( 'checkbox', { name: /Opening soon/ } );
	await soon.check();
	await expect(
		page.getByText( 'A tax group "Standard rate" at 7.25% (Sales tax).' )
	).toBeVisible();
	await expect(
		page.locator( '.components-notice__content', {
			hasText: 'Most states add local sales taxes',
		} )
	).toBeVisible();
	await page.getByRole( 'button', { name: 'Apply the setup' } ).click();

	// Nothing the US asks stops it: the terms are advised, not required.
	await expect(
		page.locator( '.components-notice__content', {
			hasText: 'Nothing stops the shop from selling.',
		} )
	).toBeVisible();
	await page.getByRole( 'button', { name: 'Open the shop' } ).click();
	await expect(
		page.locator( '.components-notice__content', {
			hasText: 'The shop is open.',
		} )
	).toBeVisible();

	const visitor = await browser.newContext( {
		storageState: { cookies: [], origins: [] },
	} );
	const visit = await visitor.newPage();
	await visit.goto( shop.urls.shop );
	const card = visit.locator( '.orillacart-product-card', {
		hasText: 'E2E Lamp',
	} );
	await card.getByRole( 'button', { name: /Add to cart/ } ).click();
	await expect( card.getByRole( 'status' ) ).toContainText( 'Added' );
	await visit.goto( shop.urls.checkout );
	await visit.getByLabel( 'Email' ).fill( 'e2e-visitor@example.com' );
	await visit.locator( '#billing-first_name' ).fill( 'Ada' );
	await visit.locator( '#billing-last_name' ).fill( 'Lovelace' );
	await visit.locator( '#billing-street' ).fill( '2 Mission St' );
	await visit.locator( '#billing-city' ).fill( 'San Francisco' );
	await visit.locator( '#billing-country' ).selectOption( 'US' );
	await visit.locator( '#billing-state' ).selectOption( 'CA' );
	await visit.locator( '#billing-postcode' ).fill( '94105' );
	await visit.locator( '#billing-phone' ).fill( '+1 415 000 0000' );
	await expect( visit.locator( '.orillacart-slip' ) ).toContainText(
		'Sales tax'
	);
	await visit.getByRole( 'radio', { name: 'Cheque' } ).check();
	await expect( visit.getByLabel( /I accept the/ ) ).toHaveCount( 0 );
	// The postcode and the payment each draw the summary anew: the order is placed for the total they settle on,
	// not while one is still on its way (the button clicked could be the one being replaced).
	await visit.waitForLoadState( 'networkidle' );
	await expect( visit.locator( '.orillacart-slip' ) ).not.toHaveAttribute(
		'aria-busy',
		'true'
	);
	await visit.getByRole( 'button', { name: 'Place order' } ).click();

	await expect(
		visit.getByRole( 'heading', { name: 'Thank you for your order' } )
	).toBeVisible();
	await expect(
		visit.getByText( /Send your cheque to E2E Acme Inc\./ )
	).toBeVisible();
	await visitor.close();
} );
