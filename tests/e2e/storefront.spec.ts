/**
 * The storefront as a visitor uses it: no login, a cart in a cookie, the REST API behind the forms.
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';

import {
	accountLink,
	BILLING,
	cartLink,
	fillBilling,
	mailedLink,
	product,
	remove,
	runJobs,
	setUpShop,
	takeReturns,
	tearDownShop,
	type Shop,
} from './shop';

let shop: Shop;

test.beforeAll( async ( { requestUtils } ) => {
	shop = await setUpShop( requestUtils );
} );

test.afterAll( async ( { requestUtils } ) => {
	await tearDownShop( requestUtils );
} );

// Visitors: no admin login.
test.use( { storageState: { cookies: [], origins: [] } } );

test.describe( 'A visitor', () => {
	test( 'narrows the shop by a filter without leaving the page, and goes back', async ( {
		page,
		requestUtils,
	} ) => {
		const filter = await requestUtils.rest< { id: number } >( {
			method: 'POST',
			path: '/orillacart/v1/search-filters',
			data: {
				label: 'E2E Size',
				key: 'e2e-size',
				attributes: [ 'Size' ],
			},
		} );
		try {
			await page.goto( shop.urls.shop );
			const cards = page.locator(
				'.orillacart-products-list .orillacart-product-title'
			);
			await expect( cards.filter( { hasText: 'E2E Lamp' } ) ).toHaveCount(
				1
			);

			await page.getByText( 'Filters', { exact: true } ).click();
			await page
				.getByRole( 'group', { name: 'E2E Size' } )
				.getByRole( 'checkbox', { name: /^M/ } )
				.check();
			await expect( page ).toHaveURL( /f%5Be2e-size%5D%5B%5D=m/ );
			await expect( cards.filter( { hasText: 'E2E Lamp' } ) ).toHaveCount(
				0
			);
			await expect(
				cards.filter( { hasText: 'E2E Hoodie' } )
			).toHaveCount( 1 );

			await page.goBack();
			await expect( cards.filter( { hasText: 'E2E Lamp' } ) ).toHaveCount(
				1
			);
		} finally {
			await requestUtils
				.rest( {
					method: 'DELETE',
					path: `/orillacart/v1/search-filters/${ filter.id }`,
				} )
				.catch( () => undefined );
		}
	} );

	test( 'keeps the sort, count and active filters placed apart in step with the products', async ( {
		page,
		requestUtils,
	} ) => {
		const listing = await requestUtils.rest< { id: number; link: string } >(
			{
				method: 'POST',
				path: '/wp/v2/pages',
				data: {
					title: 'E2E Listing blocks',
					status: 'publish',
					content:
						'<!-- wp:orillacart/active-filters /--><!-- wp:orillacart/products-sort /--><!-- wp:orillacart/products-count /-->' +
						'<!-- wp:orillacart/products --><!-- wp:orillacart/product-filters /--><!-- wp:orillacart/products-list /--><!-- /wp:orillacart/products --><!-- wp:orillacart/products-pagination /-->',
				},
			}
		);
		try {
			await page.goto( listing.link );
			const count = page.locator( '.orillacart-products-count' );
			await expect( count ).toHaveText( /\d+ products?|Showing/ );
			// The Products block has no sort of its own: one choice of the order.
			await expect( page.getByLabel( 'Sort by' ) ).toHaveCount( 1 );
			await expect(
				page.getByRole( 'button', { name: 'Sort', exact: true } )
			).toBeHidden();

			await page.getByText( 'Filters', { exact: true } ).click();
			await page
				.getByRole( 'group', { name: 'Availability' } )
				.getByRole( 'checkbox', { name: 'In stock only' } )
				.check();
			await expect( page ).toHaveURL( /in_stock=1/ );
			const chip = page
				.getByRole( 'navigation', { name: 'Active filters' } )
				.getByRole( 'link', { name: 'Remove In stock only' } );
			await expect( chip ).toBeVisible();

			await page.getByLabel( 'Sort by' ).selectOption( 'name' );
			await expect( page ).toHaveURL(
				/in_stock=1.*sort=name|sort=name.*in_stock=1/
			);
			await expect( page.getByLabel( 'Sort by' ) ).toHaveValue( 'name' );
			// The chip drawn anew for the sorted page keeps the sort.
			await expect( chip ).toHaveAttribute( 'href', /sort=name/ );

			await chip.click();
			await expect( page ).not.toHaveURL( /in_stock/ );
			await expect( page ).toHaveURL( /sort=name/ );
			await expect(
				page.getByRole( 'navigation', { name: 'Active filters' } )
			).toHaveCount( 0 );
			await expect(
				page
					.getByRole( 'group', { name: 'Availability' } )
					.getByRole( 'checkbox', { name: 'In stock only' } )
			).not.toBeChecked();
		} finally {
			await requestUtils
				.rest( {
					method: 'DELETE',
					path: `/wp/v2/pages/${ listing.id }`,
					params: { force: true },
				} )
				.catch( () => undefined );
		}
	} );

	test( 'buys from the shop page and pays by bank transfer', async ( {
		page,
	} ) => {
		await page.goto( shop.urls.shop );
		const card = page.locator( '.orillacart-product-card', {
			hasText: 'E2E Lamp',
		} );
		await expect( card.locator( 'del' ) ).toHaveText( /40\.00/ );
		await expect( card.locator( 'ins' ) ).toHaveText( /30\.00/ );
		await card.getByRole( 'button', { name: /Add to cart/ } ).click();
		await expect( card.getByRole( 'status' ) ).toHaveText(
			'Added to your cart. View cart'
		);

		await page.goto( shop.urls.cart );
		const quantity = page.getByLabel( 'Quantity of E2E Lamp' );
		await expect( quantity ).toHaveValue( '1' );
		await quantity.fill( '2' );
		await quantity.dispatchEvent( 'change' );
		await expect(
			page.locator( '.orillacart-cart__totals' )
		).toContainText( '60.00' );
		// Before an address, shipping and tax are estimated at the shop's.
		await expect(
			page.locator( '.orillacart-cart__totals .orillacart-total' )
		).toContainText( /Estimated total.*65\.00/ );

		await page.getByRole( 'link', { name: 'Check out' } ).click();
		await expect( page ).toHaveURL( shop.urls.checkout );
		await fillBilling( page, 'visitor@example.com' );
		const rate = page.getByRole( 'radio', { name: /Bulgaria/ } );
		await expect( rate ).toBeChecked();
		await expect( page.locator( '.orillacart-total' ) ).toContainText(
			'65.00'
		);
		await page.getByRole( 'radio', { name: 'Bank transfer' } ).check();
		await page.getByRole( 'button', { name: 'Place order' } ).click();

		await expect(
			page.getByRole( 'heading', { name: 'Thank you for your order' } )
		).toBeVisible();
		// The receipt's token is swapped for a cookie: the address keeps no secret.
		await expect( page ).toHaveURL( /orillacart_order=kept/ );
		await expect( page.getByText( 'Pay to IBAN BG00 E2E' ) ).toBeVisible();
		await expect(
			page.locator( '.orillacart-receipt__facts' )
		).toContainText( 'On hold' );

		// The receipt offers to pay it now; paying the same way leaves it waiting for the transfer.
		const pay = page.locator( 'form[data-orillacart-pay-now]' );
		await expect(
			pay.getByRole( 'heading', { name: 'Pay now' } )
		).toBeVisible();
		// The receipt loads again once the payment is set up; wait for it, or the next page races the reload.
		const reloaded = page.waitForEvent( 'framenavigated' );
		await pay.getByRole( 'button', { name: /Pay 65\.00/ } ).click();
		await reloaded;
		await page.waitForLoadState();
		await expect(
			page.locator( '.orillacart-receipt__facts' )
		).toContainText( 'On hold' );

		// The cart is empty after ordering.
		await page.goto( shop.urls.cart );
		await expect( page.getByText( 'Your cart is empty.' ) ).toBeVisible();
	} );

	test( 'asks again when a download leaves checkout and another is added', async ( {
		page,
		requestUtils,
	} ) => {
		const path = '/orillacart/v1/legal-settings';
		const { order_buttons: buttons, ...legal } = await requestUtils.rest<
			Record< string, unknown >
		>( { path } );
		const askForDownloads = ( ask: boolean ) =>
			requestUtils.rest( {
				method: 'PUT',
				path,
				data: { ...legal, ask_downloads_now: ask },
			} );
		const downloads: number[] = [];
		const download = async ( title: string ) => {
			const item = await product( requestUtils, title, {
				type: 'virtual',
				price: '8',
				stock_mode: 'always_available',
			} );
			downloads.push( item.id );
			const uploaded = await requestUtils.request.post(
				`${ requestUtils.storageState?.rootURL }orillacart/v1/products/${ item.id }/downloads`,
				{
					headers: {
						'X-WP-Nonce': requestUtils.storageState?.nonce ?? '',
					},
					multipart: {
						file: {
							name: 'guide.txt',
							mimeType: 'text/plain',
							buffer: Buffer.from( title ),
						},
					},
				}
			);
			expect( uploaded.status() ).toBe( 201 );
			return item.link;
		};
		// Change the same visitor's cart in another tab without leaving checkout.
		const cart = await page.context().newPage();
		const add = async ( url: string ) => {
			await cart.goto( url );
			await cart
				.getByRole( 'button', { name: /Add to cart/ } )
				.first()
				.click();
			await expect(
				cart.getByText( 'Added to your cart.' ).first()
			).toBeVisible();
		};
		const takeOut = async ( title: string ) => {
			await cart.goto( shop.urls.cart );
			const removing = cart.getByRole( 'button', {
				name: `Remove ${ title }`,
			} );
			await removing.click();
			await expect( removing ).toHaveCount( 0 );
		};
		try {
			await askForDownloads( false );
			await add( shop.lampUrl );
			await add( await download( 'E2E Guide A' ) );
			await page.goto( shop.urls.checkout );
			const box = page.locator( '[name="downloads_now"]' );
			await expect( box ).toHaveCount( 0 );

			await askForDownloads( true );
			const city = page.locator( '#billing-city' );
			await city.dispatchEvent( 'change' );
			await box.check();

			await takeOut( 'E2E Guide A' );
			await city.dispatchEvent( 'change' );
			await expect( box ).toHaveCount( 0 );

			await add( await download( 'E2E Guide B' ) );
			await city.dispatchEvent( 'change' );
			await expect( box ).toBeVisible();
			await expect( box ).not.toBeChecked();
			await fillBilling( page, 'downloads@example.com' );
			await page.getByRole( 'radio', { name: 'Bank transfer' } ).check();
			const place = page.getByRole( 'button', { name: 'Place order' } );
			await place.click();
			await expect(
				page.locator( '.orillacart-checkout__downloads-now' )
			).toContainText( 'Tick the box about your downloads to order.' );

			// Swapped for another at the same price, and ordered before the page knows of it.
			await box.check();
			await takeOut( 'E2E Guide B' );
			await add( await download( 'E2E Guide C' ) );
			await place.click();
			await expect(
				page.locator( '.orillacart-checkout__downloads-now' )
			).toContainText( 'Tick the box about your downloads to order.' );
			await expect( box ).not.toBeChecked();
			await box.check();
			await place.click();
			await expect(
				page.getByRole( 'heading', {
					name: 'Thank you for your order',
				} )
			).toBeVisible();
		} finally {
			await requestUtils.rest( { method: 'PUT', path, data: legal } );
			for ( const id of downloads ) {
				await remove(
					requestUtils,
					`/wp/v2/orillacart_product/${ id }?force=true`
				);
			}
		}
	} );

	test( 'is shown a total that changed while the order was being placed, and orders for it', async ( {
		page,
		requestUtils,
	} ) => {
		const vase = await product( requestUtils, 'E2E Vase', {
			price: '20',
			stock_mode: 'always_available',
		} );
		try {
			await page.goto( vase.link );
			await page.getByRole( 'button', { name: /Add to cart/ } ).click();
			await expect(
				page.getByText( 'Added to your cart.' ).first()
			).toBeVisible();
			await page.goto( shop.urls.checkout );
			await fillBilling( page, 'vase@example.com' );
			await expect(
				page.getByRole( 'radio', { name: /Bulgaria/ } )
			).toBeChecked();
			await page.getByRole( 'radio', { name: 'Bank transfer' } ).check();
			// The payment's refresh of the summary lands first: one still on its way after the price goes up
			// would show the new total before the click, and the order would rightly be placed for it.
			await page.waitForLoadState( 'networkidle' );
			await expect(
				page.locator( '.orillacart-slip' )
			).not.toHaveAttribute( 'aria-busy', 'true' );
			const before = await page
				.locator( '[name="expected_total"]' )
				.inputValue();

			// The price goes up; the summary that says so is still on its way when the customer clicks.
			const loaded = await requestUtils.rest< {
				updated_at: string | null;
			} >( { path: `/orillacart/v1/products/${ vase.id }` } );
			await requestUtils.rest( {
				method: 'PUT',
				path: `/orillacart/v1/products/${ vase.id }`,
				data: {
					price: '30',
					stock_mode: 'always_available',
					updated_at: loaded.updated_at,
				},
			} );
			let release: () => void = () => undefined;
			const held = new Promise< void >( ( resolve ) => {
				release = resolve;
			} );
			await page.route(
				( url ) => url.searchParams.has( 'billing_city' ),
				async ( route ) => {
					await held;
					await route.continue();
				}
			);
			await page.locator( '#billing-city' ).fill( 'Plovdiv' );
			await page.locator( '#billing-city' ).dispatchEvent( 'change' );
			await page.getByRole( 'button', { name: 'Place order' } ).click();
			release();

			await expect(
				page.getByText( /The total of your order is now/ )
			).toBeVisible();
			await expect( page ).toHaveURL( shop.urls.checkout );
			expect(
				Number(
					await page.locator( '[name="expected_total"]' ).inputValue()
				)
			).toBe( Number( before ) + 10 );
			await page.unrouteAll( { behavior: 'ignoreErrors' } );

			await page.getByRole( 'button', { name: 'Place order' } ).click();
			await expect(
				page.getByRole( 'heading', {
					name: 'Thank you for your order',
				} )
			).toBeVisible();
		} finally {
			await remove(
				requestUtils,
				`/wp/v2/orillacart_product/${ vase.id }?force=true`
			);
		}
	} );

	test( 'sees the mini cart follow the cart', async ( { page } ) => {
		await page.goto( shop.miniCartUrl );
		const miniCart = page.locator( '.orillacart-mini-cart--panel' );
		await expect(
			miniCart.getByText( 'Your cart is empty.' )
		).toBeVisible();
		await expect(
			miniCart.getByRole( 'link', { name: 'Check out' } )
		).toBeHidden();

		await page
			.locator( '.orillacart-product-card', { hasText: 'E2E Lamp' } )
			.getByRole( 'button', { name: /Add to cart/ } )
			.click();
		await expect( miniCart.getByText( '1 item in cart.' ) ).toBeVisible();
		await expect(
			miniCart.getByText( 'Your cart is empty.' )
		).toBeHidden();
		await miniCart.getByRole( 'link', { name: 'Check out' } ).click();
		await expect( page ).toHaveURL( shop.urls.checkout );

		// Emptied elsewhere, the mini cart says so on the next page.
		await page.goto( shop.urls.cart );
		await page.getByRole( 'button', { name: 'Remove E2E Lamp' } ).click();
		await expect( page.getByText( 'Your cart is empty.' ) ).toBeVisible();
		await page.goto( shop.miniCartUrl );
		await expect(
			miniCart.getByText( 'Your cart is empty.' )
		).toBeVisible();
	} );

	test( 'chooses a variation on the product page', async ( { page } ) => {
		await page.goto( shop.hoodieUrl );
		await expect( page.getByText( 'About the E2E Hoodie.' ) ).toBeVisible();
		await expect( page.locator( '[data-orillacart-price]' ) ).toHaveText(
			/From 48\.00/
		);

		await page
			.getByRole( 'group', { name: 'Size' } )
			.getByRole( 'radio', { name: 'M' } )
			.check( { force: true } );
		await expect( page.locator( '[data-orillacart-price]' ) ).toHaveText(
			/52\.00/
		);
		await page.getByRole( 'button', { name: 'Add to cart' } ).click();
		await expect( page.getByRole( 'status' ) ).toHaveText(
			'Added to your cart. View cart'
		);

		await page.getByRole( 'link', { name: 'View cart' } ).click();
		await expect(
			page.getByRole( 'link', { name: 'E2E Hoodie – M' } )
		).toBeVisible();
		await page
			.getByRole( 'button', { name: 'Remove E2E Hoodie – M' } )
			.click();
		await expect( page.getByText( 'Your cart is empty.' ) ).toBeVisible();
	} );

	test( 'gets the whole product page in the first response, as search engines do', async ( {
		request,
	} ) => {
		// The product blocks render on the server: no script runs here.
		const html = await ( await request.get( shop.lampUrl ) ).text();
		expect( html ).toContain( 'E2E Lamp' );
		expect( html ).toMatch(
			/data-orillacart-price[^>]*>[\s\S]*?\d+\.\d\d/
		);
		expect( html ).toContain( 'data-orillacart-add-to-cart' );
		expect( html ).toContain( 'https://schema.org/BreadcrumbList' );
		expect( html ).toContain( '<script type="application/ld+json">' );
		expect( html.match( /data-orillacart-add-to-cart/g ) ).toHaveLength(
			1
		);
	} );

	test( 'adds to the cart without JavaScript, and is told checking out needs it', async ( {
		browser,
	} ) => {
		const context = await browser.newContext( {
			javaScriptEnabled: false,
		} );
		const page = await context.newPage();
		try {
			await page.goto( shop.lampUrl );
			await page.getByLabel( 'Quantity' ).fill( '2' );
			await page.getByRole( 'button', { name: 'Add to cart' } ).click();

			await expect( page ).toHaveURL( shop.urls.cart );
			await expect(
				page.getByRole( 'link', { name: 'E2E Lamp' } )
			).toBeVisible();
			// Playwright turns scripts off without the parser showing <noscript>: the page source holds it.
			expect( await page.content() ).toContain(
				'Turn on JavaScript in your browser to change the cart and check out.'
			);
		} finally {
			await context.close();
		}
	} );

	test( 'sees what is missing next to each field', async ( { page } ) => {
		await page.goto( shop.lampUrl );
		await page.getByRole( 'button', { name: 'Add to cart' } ).click();
		await expect( page.getByRole( 'status' ) ).toHaveText( /Added/ );

		await page.goto( shop.urls.checkout );
		await page.getByLabel( 'Email' ).fill( 'not an email' );
		await page.getByRole( 'button', { name: 'Place order' } ).click();

		await expect( page.locator( '#billing-city' ) ).toHaveAttribute(
			'aria-invalid',
			'true'
		);
		await expect( page.getByLabel( 'Email' ) ).toHaveAttribute(
			'aria-invalid',
			'true'
		);
		await expect(
			page
				.getByRole( 'alert' )
				.filter( { hasText: 'Check the marked fields.' } )
		).toBeVisible();
	} );

	test( 'returns keyboard focus to a refused payment choice with its error', async ( {
		page,
	} ) => {
		await page.goto( shop.lampUrl );
		await page.getByRole( 'button', { name: 'Add to cart' } ).click();
		await expect( page.getByRole( 'status' ) ).toHaveText( /Added/ );
		await page.goto( shop.urls.checkout );
		await fillBilling( page, 'choice@example.com' );
		const payment = page.getByRole( 'radio', { name: 'Bank transfer' } );
		await payment.check();

		// The shop preselects a method. Refuse it locally without placing an order.
		const message = 'Choose another way to pay.';
		await page.route(
			( url ) =>
				url.pathname.endsWith( '/orillacart/v1/checkout' ) ||
				url.searchParams.get( 'rest_route' ) ===
					'/orillacart/v1/checkout',
			( route ) =>
				route.fulfill( {
					status: 422,
					json: {
						code: 'orillacart_invalid_input',
						message: 'Some fields are not valid.',
						data: {
							status: 422,
							violations: [ { field: 'payment', message } ],
						},
					},
				} )
		);
		await page
			.getByRole( 'button', { name: 'Place order' } )
			.press( 'Enter' );
		await expect( page.getByText( message ) ).toBeVisible();
		await expect( payment ).toBeFocused();
		await expect( payment ).toHaveAccessibleDescription( message );
	} );

	test( 'makes an account while ordering, then finds the order in it', async ( {
		page,
	} ) => {
		const email = `e2e-${ Date.now() }@example.com`;
		await page.goto( shop.lampUrl );
		await page.getByRole( 'button', { name: 'Add to cart' } ).click();
		await expect( page.getByRole( 'status' ) ).toHaveText( /Added/ );

		await page.goto( shop.urls.checkout );
		await fillBilling( page, email );
		await page.getByLabel( 'Make an account with this order' ).check();
		await page.getByRole( 'button', { name: 'Place order' } ).click();
		await expect(
			page.getByRole( 'heading', { name: 'Thank you for your order' } )
		).toBeVisible();
		const number =
			( await page
				.locator( '.orillacart-receipt__facts strong' )
				.first()
				.textContent() ) ?? '';

		// The account is made with the emailed link.
		await page.goto( accountLink( email ) );
		await page.getByLabel( 'Password' ).fill( 'correct horse battery' );
		await page.getByRole( 'button', { name: 'Make my account' } ).click();
		await expect(
			page.getByRole( 'link', { name: 'Log out' } )
		).toBeVisible();
		await page.getByRole( 'link', { name: number } ).click();
		await expect(
			page.getByRole( 'heading', { name: `Order ${ number }` } )
		).toBeVisible();

		// The order's address is saved; another is added, for shipping to.
		await page.getByRole( 'link', { name: 'Addresses' } ).click();
		await expect(
			page.locator( '.orillacart-saved-address' ).first()
		).toContainText( '1 Vitosha Blvd' );
		await page.getByText( 'Add an address' ).click();
		await page.locator( '#address-new-first_name' ).fill( 'Ada' );
		await page.locator( '#address-new-last_name' ).fill( 'Lovelace' );
		await page.locator( '#address-new-street' ).fill( '5 Shipka St' );
		await page.locator( '#address-new-city' ).fill( 'Sofia' );
		await page.locator( '#address-new-postcode' ).fill( '1504' );
		await page.locator( '#address-new-phone' ).fill( BILLING.phone );
		await page.locator( '#address-new-country' ).selectOption( 'BG' );
		await page.getByLabel( 'Use for shipping' ).check();
		await page.getByRole( 'button', { name: 'Save address' } ).click();
		await expect(
			page.locator( '.orillacart-saved-address', {
				hasText: '5 Shipka St',
			} )
		).toContainText( 'Shipping' );

		// Checkout starts from it, and offers the other.
		await page.goto( shop.lampUrl );
		await page.getByRole( 'button', { name: 'Add to cart' } ).click();
		await expect( page.getByRole( 'status' ) ).toHaveText( /Added/ );
		await page.goto( shop.urls.checkout );
		await expect( page.locator( '#billing-street' ) ).toHaveValue(
			'1 Vitosha Blvd'
		);
		await expect( page.locator( '#shipping_address-street' ) ).toHaveValue(
			'5 Shipka St'
		);
		await page
			.locator( '#shipping_address-saved' )
			.selectOption( { index: 0 } );
		await expect( page.locator( '#shipping_address-street' ) ).toHaveValue(
			'1 Vitosha Blvd'
		);
		await expect(
			page.locator( '#shipping_address-postcode' )
		).toHaveValue( '1000' );
		await expect( page.locator( '#orillacart-remind' ) ).toBeChecked();

		// Turned off in the account, the reminder's box starts unticked.
		await page.goto( shop.urls.account );
		await page.getByRole( 'link', { name: 'Emails' } ).click();
		await page
			.getByLabel( 'At checkout, offer to remind me of a cart I leave' )
			.uncheck();
		await page.getByRole( 'button', { name: 'Save' } ).click();
		await expect(
			page.getByText( 'Your choices are saved.' )
		).toBeVisible();
		await page.goto( shop.urls.checkout );
		await expect( page.locator( '#orillacart-remind' ) ).not.toBeChecked();
	} );

	test( 'signs up for the newsletter at checkout', async ( {
		page,
		requestUtils,
	} ) => {
		const email = `e2e-reader-${ Date.now() }@example.com`;
		await requestUtils.rest( {
			method: 'PUT',
			path: '/orillacart/v1/newsletter-settings',
			data: {
				offered: true,
				consent: 'Send me the E2E letter.',
				lists: [],
				// Counted at once: the confirmation by email has tests of its own.
				confirm_new: false,
			},
		} );
		try {
			await page.goto( shop.lampUrl );
			await page.getByRole( 'button', { name: 'Add to cart' } ).click();
			await expect( page.getByRole( 'status' ) ).toHaveText( /Added/ );
			await page.goto( shop.urls.checkout );
			await fillBilling( page, email );
			await page.getByLabel( 'Send me the E2E letter.' ).check();
			await page.getByRole( 'button', { name: 'Place order' } ).click();
			await expect(
				page.getByRole( 'heading', {
					name: 'Thank you for your order',
				} )
			).toBeVisible();

			const settings = await requestUtils.rest< { subscribers: number } >(
				{
					path: '/orillacart/v1/newsletter-settings',
				}
			);
			expect( settings.subscribers ).toBeGreaterThan( 0 );
		} finally {
			await requestUtils.rest( {
				method: 'PUT',
				path: '/orillacart/v1/newsletter-settings',
				data: {
					offered: false,
					consent: 'Send me the E2E letter.',
					lists: [],
				},
			} );
		}
	} );

	test( 'is told to confirm a newsletter sign-up by email, on the receipt, in the account and at checkout', async ( {
		page,
		requestUtils,
	} ) => {
		const email = `e2e-confirm-${ Date.now() }@example.com`;
		const check =
			'Check your email: follow the link we sent you to confirm your sign-up for the newsletter.';
		await requestUtils.rest( {
			method: 'PUT',
			path: '/orillacart/v1/newsletter-settings',
			data: {
				offered: true,
				consent: 'Send me the E2E letter.',
				lists: [],
				confirm_new: true,
			},
		} );
		try {
			await page.goto( shop.lampUrl );
			await page.getByRole( 'button', { name: 'Add to cart' } ).click();
			await expect( page.getByRole( 'status' ) ).toHaveText( /Added/ );
			await page.goto( shop.urls.checkout );
			await fillBilling( page, email );
			await page.getByLabel( 'Send me the E2E letter.' ).check();
			await page.getByRole( 'button', { name: 'Place order' } ).click();
			await expect( page.getByText( check ) ).toBeVisible();

			// With an account of the same email, the sign-up still waits for its link.
			await page.goto( shop.urls.account );
			await page.locator( '#register-first_name' ).fill( 'Ada' );
			await page.locator( '#register-last_name' ).fill( 'Lovelace' );
			await page.locator( '#register-email' ).fill( email );
			await page
				.getByRole( 'button', { name: 'Make an account' } )
				.click();
			await expect(
				page.getByText(
					'Look in your email for the link to make your account.'
				)
			).toBeVisible();
			await page.goto( accountLink( email ) );
			await page.getByLabel( 'Password' ).fill( 'correct horse battery' );
			await page
				.getByRole( 'button', { name: 'Make my account' } )
				.click();
			await page.getByRole( 'link', { name: 'Emails' } ).click();
			await expect(
				page.getByLabel( 'Send me the E2E letter.' )
			).toBeChecked();
			await expect( page.getByText( check ) ).toBeVisible();
			// Saving the other choice keeps the sign-up, and says it waits.
			await page.getByRole( 'button', { name: 'Save' } ).click();
			await expect(
				page.getByText(
					'Your choices are saved. Check your email to confirm your sign-up for the newsletter.'
				)
			).toBeVisible();

			await page.goto( shop.lampUrl );
			await page.getByRole( 'button', { name: 'Add to cart' } ).click();
			await expect( page.getByRole( 'status' ) ).toHaveText( /Added/ );
			await page.goto( shop.urls.checkout );
			await expect( page.getByText( check ) ).toBeVisible();
			await expect(
				page.getByLabel( 'Send me the E2E letter.' )
			).toHaveCount( 0 );
		} finally {
			await requestUtils.rest( {
				method: 'PUT',
				path: '/orillacart/v1/newsletter-settings',
				data: {
					offered: false,
					consent: 'Send me the E2E letter.',
					lists: [],
				},
			} );
		}
	} );

	test( 'orders as a guest, then finds the order by its number and email', async ( {
		page,
	} ) => {
		const email = `e2e-guest-${ Date.now() }@example.com`;
		await page.goto( shop.lampUrl );
		await page.getByRole( 'button', { name: 'Add to cart' } ).click();
		await expect( page.getByRole( 'status' ) ).toHaveText( /Added/ );
		await page.goto( shop.urls.checkout );
		await fillBilling( page, email );
		await page.getByRole( 'button', { name: 'Place order' } ).click();
		await expect(
			page.getByRole( 'heading', { name: 'Thank you for your order' } )
		).toBeVisible();
		const number =
			( await page
				.locator( '.orillacart-receipt__facts strong' )
				.first()
				.textContent() ) ?? '';

		await page.goto( shop.urls.account );
		await page.getByLabel( 'Order number' ).fill( number );
		await page
			.getByLabel( 'Email the order was placed with' )
			.fill( email );
		await page.getByRole( 'button', { name: 'Email me the link' } ).click();
		await expect(
			page.getByText( 'If the order number and email match' )
		).toBeVisible();

		runJobs();
		await page.goto(
			mailedLink(
				email,
				/href="([^"]*orillacart_order=[^"]+)"/,
				'The link to your order'
			)
		);
		await expect(
			page.getByText( number, { exact: true } ).first()
		).toBeVisible();

		// The receipt orders the items again: they are in the cart.
		await page.getByRole( 'button', { name: 'Order these again' } ).click();
		await expect( page ).toHaveURL( shop.urls.cart );
		await expect(
			page.locator( '.orillacart-cart__table' ).getByText( 'E2E Lamp' )
		).toBeVisible();
	} );

	test( 'is asked to confirm their email where too many orders wait for a transfer, and orders once they did on another device', async ( {
		page,
		context,
		browser,
		requestUtils,
	} ) => {
		const {
			weight_units: weightUnits,
			dimension_units: dimensionUnits,
			currency_positions: currencyPositions,
			price_decimals: decimals,
			currency_decimals: currencyDecimals,
			...settings
		} = await requestUtils.rest< Record< string, unknown > >( {
			path: '/orillacart/v1/settings',
		} );
		await requestUtils.rest( {
			method: 'PUT',
			path: '/orillacart/v1/settings',
			data: {
				...settings,
				unpaid_orders_each: 1,
				guests_at_unpaid_limit: 'confirm_email',
			},
		} );
		const toCheckout = async ( email: string ) => {
			await page.goto( shop.lampUrl );
			await page.getByRole( 'button', { name: 'Add to cart' } ).click();
			await expect( page.getByRole( 'status' ) ).toHaveText( /Added/ );
			await page.goto( shop.urls.checkout );
			await fillBilling( page, email );
			await page.getByRole( 'radio', { name: 'Bank transfer' } ).check();
			await page.getByRole( 'button', { name: 'Place order' } ).click();
		};
		const placed = page.getByRole( 'heading', {
			name: 'Thank you for your order',
		} );
		try {
			// Someone's order waits for its transfer, placed from the address every visitor here has.
			await toCheckout( `e2e-first-${ Date.now() }@example.com` );
			await expect( placed ).toBeVisible();

			// The test site counts no such orders for visitors, but for a browser with this cookie.
			await context.addCookies( [
				{
					name: 'orillacart_e2e_unpaid_limit',
					value: '1',
					url: new URL( '/', shop.urls.shop ).href,
				},
			] );
			const email = `e2e-confirm-email-${ Date.now() }@example.com`;
			await toCheckout( email );
			await expect(
				page.getByText(
					`confirm your email: we sent a link to ${ email }`
				)
			).toBeVisible();

			// The mail is read on another device: a browser with nothing of this one's.
			runJobs();
			const phone = await browser.newContext();
			try {
				const mail = await phone.newPage();
				await mail.goto(
					mailedLink(
						email,
						/href="([^"]*orillacart_email=[^"]+)"/,
						'Confirm your email to order'
					)
				);
				await mail
					.getByRole( 'button', { name: 'Confirm my email' } )
					.click();
				await expect(
					mail.getByText( 'Your email is confirmed.' )
				).toBeVisible();
			} finally {
				await phone.close();
			}

			// Back where the order was filled in, it is placed.
			await page.getByRole( 'button', { name: 'Place order' } ).click();
			await expect( placed ).toBeVisible();
		} finally {
			await requestUtils.rest( {
				method: 'PUT',
				path: '/orillacart/v1/settings',
				data: settings,
			} );
		}
	} );

	test( 'tells Google Tag Manager what it views, adds and buys, when the shop says so', async ( {
		page,
		requestUtils,
	} ) => {
		const settings = await requestUtils.rest< Record< string, unknown > >( {
			path: '/orillacart/v1/storefront-settings',
		} );
		await requestUtils.rest( {
			method: 'PUT',
			path: '/orillacart/v1/storefront-settings',
			data: { ...settings, data_layer: true },
		} );
		const events = () =>
			page.evaluate( () =>
				(
					(
						window as unknown as {
							dataLayer?: { event?: string }[];
						}
					 ).dataLayer ?? []
				)
					.map( ( entry ) => entry.event )
					.filter( Boolean )
			);
		try {
			await page.goto( shop.lampUrl );
			await page.getByRole( 'button', { name: 'Add to cart' } ).click();
			await expect( page.getByRole( 'status' ).first() ).toHaveText(
				/Added/
			);
			expect( await events() ).toEqual( [ 'view_item', 'add_to_cart' ] );

			await page.goto( shop.urls.checkout );
			expect( await events() ).toEqual( [ 'begin_checkout' ] );
			await fillBilling( page, `e2e-tag-${ Date.now() }@example.com` );
			await page.getByRole( 'button', { name: 'Place order' } ).click();
			await expect(
				page.getByRole( 'heading', {
					name: 'Thank you for your order',
				} )
			).toBeVisible();
			expect( await events() ).toEqual( [ 'purchase' ] );
			await page.reload();
			expect( await events() ).toEqual( [] );
		} finally {
			await requestUtils.rest( {
				method: 'PUT',
				path: '/orillacart/v1/storefront-settings',
				data: settings,
			} );
		}
	} );

	test( 'saves a product to the wishlist as a visitor, and sees it in the account page', async ( {
		page,
	} ) => {
		await page.goto( shop.lampUrl );
		const save = page.getByRole( 'button', { name: 'Save to wishlist' } );
		await save.click();
		await expect(
			page.getByRole( 'button', { name: 'Saved to your wishlist' } )
		).toHaveAttribute( 'aria-pressed', 'true' );

		await page.goto( shop.urls.account );
		const wishlist = page.locator( '[data-orillacart-wishlist-list]' );
		await expect(
			wishlist.locator( '.orillacart-product-card__name' )
		).toHaveText( [ 'E2E Lamp' ] );
		await wishlist.getByRole( 'button', { name: 'Remove' } ).click();
		await expect(
			page.getByText( 'Nothing saved yet.', { exact: false } )
		).toBeVisible();
	} );

	test( 'sees the products it viewed lately under another product', async ( {
		page,
	} ) => {
		await page.goto( shop.lampUrl );
		await page.goto( shop.hoodieUrl );
		const recent = page.locator( '.orillacart-recently-viewed' );
		// Not the page's own product.
		await expect(
			recent.locator( '.orillacart-product-card__name' )
		).toHaveText( [ 'E2E Lamp' ] );
	} );

	test( 'reviews a product, and the review waits for the shop', async ( {
		page,
	} ) => {
		await page.goto( shop.lampUrl );
		const form = page.locator( 'form[data-orillacart-review-form]' );
		await form.getByRole( 'button', { name: 'Send the review' } ).click();
		await expect( form.getByRole( 'status' ) ).toHaveClass( /--error/ );

		await form.getByText( '4 stars' ).click( { force: true } );
		await form
			.getByLabel( 'Your review' )
			.fill( 'Warm light for reading.' );
		await form.getByLabel( 'Name' ).fill( 'E2E Reviewer' );
		await form
			.getByLabel( 'Email' )
			.fill( `e2e-review-${ Date.now() }@example.com` );
		await form.getByRole( 'button', { name: 'Send the review' } ).click();
		// A guest is told the same whether the review is out or waits for the shop.
		await expect( form.getByRole( 'status' ) ).toHaveText(
			/your review is in/
		);
		await expect( form.getByLabel( 'Your review' ) ).toBeHidden();
	} );

	test( 'makes an account on the account page and logs out', async ( {
		page,
	} ) => {
		const email = `e2e-grace-${ Date.now() }@example.com`;
		await page.goto( shop.urls.account );
		await page.locator( '#register-first_name' ).fill( 'Grace' );
		await page.locator( '#register-last_name' ).fill( 'Hopper' );
		await page.locator( '#register-email' ).fill( email );
		await page.getByRole( 'button', { name: 'Make an account' } ).click();
		await expect(
			page.getByText(
				'Look in your email for the link to make your account.'
			)
		).toBeVisible();

		await page.goto( accountLink( email ) );
		await page.getByLabel( 'Password' ).fill( 'short' );
		await page.getByRole( 'button', { name: 'Make my account' } ).click();
		await expect(
			page.getByText( 'Choose a password of at least 8 characters.' )
		).toBeVisible();
		await page.getByLabel( 'Password' ).fill( 'correct horse battery' );
		await page.getByRole( 'button', { name: 'Make my account' } ).click();
		await expect(
			page.getByText( 'You have not ordered anything yet.' )
		).toBeVisible();

		await page.getByRole( 'link', { name: 'Log out' } ).click();
		await expect( page.locator( '#orillacart-login' ) ).toBeVisible();
	} );

	test( 'asks at checkout to be reminded of the cart, and its link brings it back elsewhere', async ( {
		page,
		browser,
	} ) => {
		await page.goto( shop.miniCartUrl );
		await page
			.locator( '.orillacart-product-card', { hasText: 'E2E Lamp' } )
			.getByRole( 'button', { name: /Add to cart/ } )
			.click();
		await expect(
			page
				.locator( '.orillacart-mini-cart--panel' )
				.getByText( '1 item in cart.' )
		).toBeVisible();
		await page.goto( shop.urls.checkout );
		const remind = page.getByLabel(
			'Remind me once about my cart if I leave without ordering'
		);
		await expect( remind ).not.toBeChecked();
		await page.getByLabel( 'Email' ).fill( 'e2e-left@example.com' );
		const told = page.waitForResponse(
			( response ) =>
				response.url().includes( 'checkout-contact' ) &&
				( response.request().postDataJSON() as { remind: boolean } )
					.remind
		);
		await remind.check();
		expect( ( await told ).status() ).toBe( 204 );

		const elsewhere = await browser.newContext();
		try {
			const other = await elsewhere.newPage();
			await other.goto(
				`${ shop.urls.cart }${
					shop.urls.cart.includes( '?' ) ? '&' : '?'
				}${ cartLink( 'e2e-left@example.com', 'ab'.repeat( 32 ) ) }`
			);
			// Opening the link asks first: a mail scanner opening it does not use it up.
			await other
				.getByRole( 'button', { name: 'Bring back my cart' } )
				.click();
			await expect( other ).toHaveURL( shop.urls.cart );
			await expect(
				other.getByRole( 'link', { name: 'E2E Lamp' } )
			).toBeVisible();
		} finally {
			await elsewhere.close();
		}
	} );

	test( 'sees the fee of a way to pay in the totals, and pays it', async ( {
		page,
		requestUtils,
	} ) => {
		await requestUtils.rest( {
			method: 'PUT',
			path: '/orillacart/v1/payment-methods/cash_on_delivery',
			data: {
				name: 'Cash on delivery',
				active: true,
				fee: '2',
				fee_label: 'Cash on delivery fee',
			},
		} );
		try {
			await page.goto( shop.miniCartUrl );
			await page
				.locator( '.orillacart-product-card', { hasText: 'E2E Lamp' } )
				.getByRole( 'button', { name: /Add to cart/ } )
				.click();
			await expect(
				page
					.locator( '.orillacart-mini-cart--panel' )
					.getByText( '1 item in cart.' )
			).toBeVisible();
			await page.goto( shop.urls.checkout );
			await fillBilling( page, 'e2e-fee@example.com' );
			const cash = page.getByRole( 'radio', {
				name: /Cash on delivery \(\+ .*2\.00.* fee\)/,
			} );
			await cash.check();
			await expect(
				page.locator( '.orillacart-checkout__totals .orillacart-fee' )
			).toContainText( /Cash on delivery fee.*2\.00/ );
			await expect( page.locator( '.orillacart-total' ) ).toContainText(
				'37.00'
			);

			await page.getByRole( 'radio', { name: 'Bank transfer' } ).check();
			await expect( page.locator( '.orillacart-total' ) ).toContainText(
				'35.00'
			);
			await expect( page.locator( '.orillacart-fee' ) ).toHaveCount( 0 );

			await page
				.getByRole( 'radio', { name: /Cash on delivery/ } )
				.check();
			await expect( page.locator( '.orillacart-total' ) ).toContainText(
				'37.00'
			);
			await page.getByRole( 'button', { name: 'Place order' } ).click();
			await expect(
				page.getByRole( 'heading', {
					name: 'Thank you for your order',
				} )
			).toBeVisible();
			await expect( page.locator( '.orillacart-fee' ) ).toContainText(
				/Cash on delivery fee.*2\.00/
			);
		} finally {
			await requestUtils.rest( {
				method: 'PUT',
				path: '/orillacart/v1/payment-methods/cash_on_delivery',
				data: { name: 'Cash on delivery', active: false },
			} );
		}
	} );

	test( 'pays part of the order with a gift card', async ( {
		page,
		requestUtils,
	} ) => {
		const issued = await requestUtils.rest< { code: string } >( {
			method: 'POST',
			path: '/orillacart/v1/gift-cards',
			data: { amount: '20' },
		} );
		await page.goto( shop.miniCartUrl );
		await page
			.locator( '.orillacart-product-card', { hasText: 'E2E Lamp' } )
			.getByRole( 'button', { name: /Add to cart/ } )
			.click();
		await expect(
			page
				.locator( '.orillacart-mini-cart--panel' )
				.getByText( '1 item in cart.' )
		).toBeVisible();
		await page.goto( shop.urls.checkout );
		await fillBilling( page, 'e2e-gift-card@example.com' );
		await page
			.getByLabel( 'Gift card', { exact: true } )
			.fill( issued.code );
		await page.locator( '[data-orillacart-apply-gift-card]' ).click();
		await expect( page.locator( '.orillacart-amount-due' ) ).toContainText(
			'15.00'
		);
		await page.getByRole( 'radio', { name: 'Bank transfer' } ).check();
		await page.getByRole( 'button', { name: 'Place order' } ).click();
		await expect(
			page.getByRole( 'heading', { name: 'Thank you for your order' } )
		).toBeVisible();
		await expect(
			page.locator( '.orillacart-gift-card-paid' ).first()
		).toContainText( '20.00' );
	} );

	test( 'chooses another currency and sees the prices in it', async ( {
		page,
		requestUtils,
	} ) => {
		await requestUtils.rest( {
			method: 'PUT',
			path: '/orillacart/v1/currencies',
			data: {
				offered: [ { code: 'USD', rate: '2', rounding: 'decimals' } ],
			},
		} );
		try {
			await page.goto(
				`${ shop.miniCartUrl }${
					shop.miniCartUrl.includes( '?' ) ? '&' : '?'
				}orillacart_currency=USD`
			);
			await expect( page ).not.toHaveURL( /orillacart_currency/ );
			const lamp = page.locator( '.orillacart-product-card', {
				hasText: 'E2E Lamp',
			} );
			await expect( lamp.locator( '.orillacart-price' ) ).toContainText(
				'60.00 USD'
			);
			await lamp.getByRole( 'button', { name: /Add to cart/ } ).click();
			await expect(
				page
					.locator( '.orillacart-mini-cart--panel' )
					.getByText( '1 item in cart.' )
			).toBeVisible();
			await page.goto( shop.urls.checkout );
			await fillBilling( page, 'e2e-currency@example.com' );
			await expect( page.locator( '.orillacart-total' ) ).toContainText(
				'70.00 USD'
			);
		} finally {
			await requestUtils.rest( {
				method: 'PUT',
				path: '/orillacart/v1/currencies',
				data: { offered: [] },
			} );
		}
	} );

	test( 'collects the order at one of the shop’s places', async ( {
		page,
		requestUtils,
	} ) => {
		const pickup = await requestUtils.rest< { id: number } >( {
			method: 'POST',
			path: '/orillacart/v1/carriers',
			data: {
				name: 'E2E Pickup',
				pickup_locations: [
					{
						id: 'sofia',
						name: 'Sofia shop',
						address: '1 Vitosha Blvd, Sofia',
						hours: 'Mon–Fri 9–18',
						fee: '0',
					},
				],
			},
		} );
		try {
			await page.goto( shop.miniCartUrl );
			await page
				.locator( '.orillacart-product-card', { hasText: 'E2E Lamp' } )
				.getByRole( 'button', { name: /Add to cart/ } )
				.click();
			await expect(
				page
					.locator( '.orillacart-mini-cart--panel' )
					.getByText( '1 item in cart.' )
			).toBeVisible();
			await page.goto( shop.urls.checkout );
			await fillBilling( page, 'e2e-pickup@example.com' );
			const place = page.getByRole( 'radio', { name: /Sofia shop/ } );
			await expect( place ).toBeVisible();
			await expect(
				page.getByText( /1 Vitosha Blvd, Sofia\s*Mon–Fri 9–18/ )
			).toBeVisible();
			await place.check();
			await expect( page.locator( '.orillacart-total' ) ).toContainText(
				'30.00'
			);
			await page.getByRole( 'radio', { name: 'Bank transfer' } ).check();
			await page.getByRole( 'button', { name: 'Place order' } ).click();
			await expect(
				page.getByRole( 'heading', {
					name: 'Thank you for your order',
				} )
			).toBeVisible();
			await expect(
				page.getByText(
					'Sofia shop, 1 Vitosha Blvd, Sofia (Mon–Fri 9–18)'
				)
			).toBeVisible();
		} finally {
			await remove(
				requestUtils,
				`/orillacart/v1/carriers/${ pickup.id }`
			);
		}
	} );

	test( 'chooses the day and the time of delivery', async ( {
		page,
		requestUtils,
	} ) => {
		const scheduled = await requestUtils.rest< { id: number } >( {
			method: 'POST',
			path: '/orillacart/v1/carriers',
			data: {
				name: 'E2E Scheduled',
				rates: [ { name: 'By appointment', price: '7' } ],
				delivery_schedule: {
					weekdays: [ 1, 2, 3, 4, 5, 6, 7 ],
					lead_days: 1,
					days_ahead: 7,
					slots: [
						{ id: 'morning', from: '09:00', to: '12:00' },
						{ id: 'evening', from: '17:00', to: '20:00' },
					],
					required: true,
				},
			},
		} );
		try {
			await page.goto( shop.miniCartUrl );
			await page
				.locator( '.orillacart-product-card', { hasText: 'E2E Lamp' } )
				.getByRole( 'button', { name: /Add to cart/ } )
				.click();
			await expect(
				page
					.locator( '.orillacart-mini-cart--panel' )
					.getByText( '1 item in cart.' )
			).toBeVisible();
			await page.goto( shop.urls.checkout );
			await fillBilling( page, 'e2e-day@example.com' );
			await page.getByRole( 'radio', { name: /By appointment/ } ).check();
			const day = page.getByLabel( 'Day of delivery' );
			await expect( day.locator( 'option' ) ).toHaveCount( 7 );
			const second = await day
				.locator( 'option' )
				.nth( 1 )
				.getAttribute( 'value' );
			await day.selectOption( second ?? '' );
			const time = page.getByLabel( 'Time of delivery' );
			await expect( time ).toHaveValue( 'morning' );
			await time.selectOption( 'evening' );
			await page.getByRole( 'radio', { name: 'Bank transfer' } ).check();
			await page.getByRole( 'button', { name: 'Place order' } ).click();
			await expect(
				page.getByRole( 'heading', {
					name: 'Thank you for your order',
				} )
			).toBeVisible();
			await expect(
				page
					.locator( '.orillacart-receipt' )
					.getByText( /, 17:00–20:00/ )
			).toBeVisible();
		} finally {
			await remove(
				requestUtils,
				`/orillacart/v1/carriers/${ scheduled.id }`
			);
		}
	} );

	test( 'takes the address an address check suggests', async ( { page } ) => {
		await page.goto( shop.miniCartUrl );
		await page
			.locator( '.orillacart-product-card', { hasText: 'E2E Lamp' } )
			.getByRole( 'button', { name: /Add to cart/ } )
			.click();
		await expect(
			page
				.locator( '.orillacart-mini-cart--panel' )
				.getByText( '1 item in cart.' )
		).toBeVisible();
		await page.goto( shop.urls.checkout );
		await fillBilling( page, 'e2e-address@example.com' );
		await page.locator( '#billing-street' ).fill( '1 Vitoshaa' );
		await page.getByRole( 'radio', { name: 'Bank transfer' } ).check();
		await page.getByRole( 'button', { name: 'Place order' } ).click();

		const suggestion = page.locator( '.orillacart-address-suggestion' );
		await expect( suggestion ).toContainText( 'Did you mean this street?' );
		await expect( suggestion ).toContainText( '1 Vitosha Blvd' );
		await suggestion
			.getByRole( 'button', { name: 'Use this address' } )
			.click();

		await expect(
			page.getByRole( 'heading', { name: 'Thank you for your order' } )
		).toBeVisible();
		await expect(
			page.getByText( '1 Vitosha Blvd' ).first()
		).toBeVisible();
	} );

	test( 'asks from the receipt to send an item back', async ( {
		page,
		requestUtils,
	} ) => {
		await takeReturns( requestUtils, 30 );
		try {
			await requestUtils.rest( {
				method: 'POST',
				path: '/orillacart/v1/cart/items',
				data: { product_id: shop.lamp, quantity: 2 },
			} );
			const placed = await requestUtils.rest< {
				number: number;
				receipt_url: string;
			} >( {
				method: 'POST',
				path: '/orillacart/v1/checkout',
				data: {
					email: 'e2e-return@example.com',
					billing: { ...BILLING, country: 'BG' },
					shipping_option: `rate:${ shop.rate }`,
					payment: 'bank_transfer',
					remember_addresses: false,
				},
			} );
			// Paid: an order never paid has no money to give back.
			await requestUtils.rest( {
				method: 'POST',
				path: `/orillacart/v1/orders/${ placed.number }/paid`,
				data: { note: 'The transfer came.' },
			} );
			await requestUtils.rest( {
				method: 'PUT',
				path: `/orillacart/v1/orders/${ placed.number }/status`,
				data: { status: 'shipped' },
			} );

			await page.goto( placed.receipt_url );
			const form = page.locator( 'form[data-orillacart-return]' );
			await form.getByLabel( 'E2E Lamp' ).selectOption( '1' );
			await form.getByLabel( 'Why' ).selectOption( 'damaged' );
			await form.getByLabel( 'Anything to add' ).fill( 'Cracked.' );
			await form
				.getByRole( 'button', { name: 'Ask to return these items' } )
				.click();

			await expect(
				page.locator( '.orillacart-return' ).first()
			).toContainText( '1 × E2E Lamp — Asked; the shop will answer' );
			await expect(
				page
					.locator( 'form[data-orillacart-return]' )
					.getByLabel( 'E2E Lamp' )
			).toHaveValue( '0' );
		} finally {
			await takeReturns( requestUtils, null );
		}
	} );

	test( 'personalises an item on its page, sends a logo, and answers a question at checkout', async ( {
		page,
		requestUtils,
	} ) => {
		const mug = await product( requestUtils, 'E2E Mug', {
			price: '10',
			stock_mode: 'always_available',
		} );
		await requestUtils.rest( {
			method: 'POST',
			path: '/orillacart/v1/forms',
			data: {
				name: 'E2E Mug print',
				scope: 'products',
				product_ids: [ mug.id ],
				fields: [
					{
						label: 'Engrave it',
						key: 'engrave',
						kind: 'choice',
						display: 'buttons',
						required: true,
						choices: [
							{ label: 'Yes', value: 'yes', price: '5' },
							{ label: 'No', value: 'no' },
						],
					},
					{
						label: 'Engraving',
						key: 'text',
						required: true,
						longest: 20,
						condition: { field: 'engrave', values: [ 'yes' ] },
					},
					{
						label: 'Logo',
						key: 'logo',
						kind: 'file',
						types: [ 'image/png' ],
						largest: 1,
						price: '2',
					},
				],
			},
		} );
		await requestUtils.rest( {
			method: 'POST',
			path: '/orillacart/v1/forms',
			data: {
				name: 'E2E Mug order',
				placement: 'checkout',
				scope: 'products',
				product_ids: [ mug.id ],
				fields: [
					{
						label: 'PO number',
						key: 'po',
						section: 'billing',
					},
				],
			},
		} );

		await page.goto( mug.link );
		const engraving = page.getByLabel( 'Engraving' );
		await expect( engraving ).toBeHidden();
		await page.getByRole( 'radio', { name: /Yes/ } ).check();
		await expect( engraving ).toBeVisible();
		await engraving.fill( 'For Ada' );
		await page.getByLabel( /Logo/ ).setInputFiles( {
			name: 'logo.png',
			mimeType: 'image/png',
			buffer: Buffer.from(
				'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=',
				'base64'
			),
		} );
		await expect( page.getByText( 'Sent: logo.png' ) ).toBeVisible();
		await page.getByRole( 'button', { name: 'Add to cart' } ).click();
		await expect( page.getByText( 'Added to your cart.' ) ).toBeVisible();

		await page.goto( shop.urls.cart );
		const line = page.locator( '[data-orillacart-line]', {
			hasText: 'E2E Mug',
		} );
		await expect( line ).toContainText( 'Engrave it: Yes' );
		await expect( line ).toContainText( 'Engraving: For Ada' );
		await expect( line ).toContainText( 'Logo: logo.png' );
		await expect( line ).toContainText( '17.00' );

		await page.goto( shop.urls.checkout );
		await fillBilling( page, 'e2e-mug@example.com' );
		await page.getByLabel( 'PO number' ).fill( 'PO-42' );
		await page.getByRole( 'radio', { name: 'Bank transfer' } ).check();
		await page.getByRole( 'button', { name: 'Place order' } ).click();
		await expect(
			page.getByRole( 'heading', { name: 'Thank you for your order' } )
		).toBeVisible();
		const receipt = page.locator( '.orillacart-receipt' );
		await expect( receipt ).toContainText( 'Engraving: For Ada' );
		await expect( receipt ).toContainText( 'PO-42' );
		const number = Number(
			(
				( await page
					.locator( '.orillacart-receipt__facts strong' )
					.first()
					.textContent() ) ?? ''
			).replace( '#', '' )
		);

		// The shop manager downloads the logo, as an attachment the browser runs nothing of; a visitor cannot.
		const order = await requestUtils.rest< {
			lines: { personalisation: { upload_id: number | null }[] }[];
		} >( { path: `/orillacart/v1/orders/${ number }` } );
		const upload = order.lines[ 0 ]?.personalisation.find(
			( answer ) => answer.upload_id !== null
		)?.upload_id;
		expect( upload ).toBeGreaterThan( 0 );
		const address = `${
			new URL( '/wp-admin/admin-post.php', shop.urls.shop ).href
		}?action=orillacart_order_upload&order=${ number }&upload=${ upload }`;
		// The nonce of this download, which the shop's screens hold; the REST API's lets nothing through.
		const screen = await (
			await requestUtils.request.get(
				new URL(
					'/wp-admin/admin.php?page=orillacart-orders',
					shop.urls.shop
				).href
			)
		).text();
		const nonce =
			/"orillacart_order_upload":"([a-f0-9]+)"/.exec( screen )?.[ 1 ] ??
			'';
		expect(
			(
				await requestUtils.request.get(
					`${ address }&_wpnonce=${
						requestUtils.storageState?.nonce ?? ''
					}`
				)
			).status()
		).not.toBe( 200 );
		const file = await requestUtils.request.get(
			`${ address }&_wpnonce=${ nonce }`
		);
		expect( file.status() ).toBe( 200 );
		expect( file.headers()[ 'content-disposition' ] ).toContain(
			'attachment; filename="logo.png"'
		);
		expect( file.headers()[ 'x-content-type-options' ] ).toBe( 'nosniff' );
		expect( file.headers()[ 'content-security-policy' ] ).toContain(
			'sandbox'
		);
		expect( ( await file.body() ).subarray( 1, 4 ).toString() ).toBe(
			'PNG'
		);
		const visitor = await page.request.get( `${ address }&_wpnonce=x` );
		expect( visitor.status() ).not.toBe( 200 );
	} );

	test( 'asks to hear when a sold-out product is back', async ( {
		page,
		requestUtils,
	} ) => {
		const stockroom = await requestUtils.rest< { id: number } >( {
			method: 'POST',
			path: '/orillacart/v1/stockrooms',
			data: { name: 'E2E Back room' },
		} );
		const lamp = await product( requestUtils, 'E2E Sold Out Lamp', {
			price: '15',
		} );
		try {
			// Sold out from whatever level the new product starts with in this stockroom.
			const now = await requestUtils.rest< {
				levels: { stockroom_id: number; quantity: number }[];
			} >( { path: `/orillacart/v1/stock/product/${ lamp.id }` } );
			const was =
				now.levels.find(
					( { stockroom_id: id } ) => id === stockroom.id
				)?.quantity ?? null;
			await requestUtils.rest( {
				method: 'PUT',
				path: `/orillacart/v1/stock/product/${ lamp.id }`,
				data: {
					levels: [
						{ stockroom_id: stockroom.id, quantity: 0, was },
					],
				},
			} );
			await page.goto( lamp.link );
			const form = page.locator( 'form[data-orillacart-back-in-stock]' );
			await form
				.getByLabel( 'Email me when it is back' )
				.fill( 'waiting@example.com' );
			await form.getByRole( 'button', { name: 'Tell me' } ).click();

			await expect(
				form.getByText( 'We will email you once when it is back.' )
			).toBeVisible();
		} finally {
			await remove(
				requestUtils,
				`/wp/v2/orillacart_product/${ lamp.id }?force=true`
			);
			await remove(
				requestUtils,
				`/orillacart/v1/stockrooms/${ stockroom.id }`
			);
		}
	} );
} );

test.describe( 'Templates', () => {
	test( 'show a product in the template it chose, and a category or a product in one made for it alone', async ( {
		page,
		requestUtils,
	} ) => {
		const made: string[] = [];
		const terms: number[] = [];
		const template = async ( slug: string, text: string ) => {
			const saved = await requestUtils.rest< { id: string } >( {
				method: 'POST',
				path: '/wp/v2/templates',
				data: {
					slug,
					title: slug,
					content: `<!-- wp:paragraph --><p>${ text }</p><!-- /wp:paragraph -->`,
				},
			} );
			made.push( saved.id );
		};
		const category = async ( name: string ) => {
			const term = await requestUtils.rest< {
				id: number;
				slug: string;
				link: string;
			} >( {
				method: 'POST',
				path: '/wp/v2/orillacart_category',
				data: { name },
			} );
			terms.push( term.id );
			return term;
		};
		try {
			// A template the product chose in the editor's Template panel: the wide image, the buying form kept.
			await requestUtils.rest( {
				method: 'POST',
				path: `/wp/v2/orillacart_product/${ shop.lamp }`,
				data: { template: 'orillacart-product-wide' },
			} );
			await page.goto( shop.lampUrl );
			await expect(
				page.locator( 'main.orillacart-product-page--wide' )
			).toBeVisible();
			await expect(
				page.getByRole( 'button', { name: 'Add to cart' } )
			).toBeVisible();

			// A template the site editor made for one category wins over the plugin's for all of them.
			const lamps = await category( 'E2E Lamps' );
			const other = await category( 'E2E Other' );
			await requestUtils.rest( {
				method: 'POST',
				path: `/wp/v2/orillacart_product/${ shop.lamp }`,
				data: { orillacart_category: [ lamps.id, other.id ] },
			} );
			await template(
				`taxonomy-orillacart_category-${ lamps.slug }`,
				'Only the lamps here.'
			);
			await page.goto( lamps.link );
			await expect(
				page.getByText( 'Only the lamps here.' )
			).toBeVisible();
			await page.goto( other.link );
			await expect(
				page.getByText( 'Only the lamps here.' )
			).toHaveCount( 0 );
			await expect(
				page.getByRole( 'link', { name: 'E2E Lamp' } ).first()
			).toBeVisible();

			// One made for one product wins over the plugin's for all of them (a template the product chose wins
			// over both, as WordPress has it).
			await requestUtils.rest( {
				method: 'POST',
				path: `/wp/v2/orillacart_product/${ shop.lamp }`,
				data: { template: '' },
			} );
			const lamp = await requestUtils.rest< { slug: string } >( {
				path: `/wp/v2/orillacart_product/${ shop.lamp }`,
			} );
			await template(
				`single-orillacart_product-${ lamp.slug }`,
				'This lamp alone.'
			);
			await page.goto( shop.lampUrl );
			await expect( page.getByText( 'This lamp alone.' ) ).toBeVisible();
		} finally {
			for ( const id of made ) {
				await remove(
					requestUtils,
					`/wp/v2/templates/${ id }?force=true`
				);
			}
			for ( const id of terms ) {
				await remove(
					requestUtils,
					`/wp/v2/orillacart_category/${ id }?force=true`
				);
			}
			await requestUtils.rest( {
				method: 'POST',
				path: `/wp/v2/orillacart_product/${ shop.lamp }`,
				data: { template: '' },
			} );
		}
	} );
} );
