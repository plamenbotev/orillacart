import { bindShop, filtersUrl } from '../shop';

const page = ( grid: string ) => `
	<div class="orillacart-products">
		<form method="get" action="http://localhost/shop/" data-orillacart-filters>
			<input type="search" name="q" value="lamp">
			<input type="checkbox" name="f[size][]" value="m">
			<input type="checkbox" name="in_stock" value="1">
			<input type="number" name="price_min" value="">
		</form>
		<div data-orillacart-region="products-list"><ul class="orillacart-products__grid">${ grid }</ul></div>
	</div>`;

const FOLDED =
	'<div data-orillacart-region="filters"><details class="orillacart-filters"><summary>Filters</summary></details></div>';

const flush = () => new Promise( ( resolve ) => setTimeout( resolve, 0 ) );

describe( 'the shop page', () => {
	it( 'puts only the fields given in the address', () => {
		document.body.innerHTML = page( '' );
		const form = document.querySelector( 'form' ) as HTMLFormElement;
		(
			form.querySelector( '[name="f[size][]"]' ) as HTMLInputElement
		 ).checked = true;

		expect( filtersUrl( form ) ).toBe(
			'http://localhost/shop/?q=lamp&f%5Bsize%5D%5B%5D=m'
		);
	} );

	it( 'shows the matching products when a filter changes, and remembers the address', async () => {
		document.body.innerHTML = page( '<li>Before</li>' );
		// The filters change the products on this very page.
		window.history.replaceState( {}, '', '/shop/' );
		const fetched: string[] = [];
		window.fetch = jest.fn( ( url: RequestInfo | URL ) => {
			fetched.push( String( url ) );
			return Promise.resolve( {
				ok: true,
				text: () => Promise.resolve( page( '<li>After</li>' ) ),
			} as Response );
		} ) as typeof fetch;
		const pushState = jest
			.spyOn( window.history, 'pushState' )
			.mockImplementation( () => undefined );
		bindShop();

		const stock = document.querySelector(
			'[name="in_stock"]'
		) as HTMLInputElement;
		stock.checked = true;
		stock.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		await flush();
		await flush();

		expect( fetched ).toEqual( [
			'http://localhost/shop/?q=lamp&in_stock=1',
		] );
		expect( pushState ).toHaveBeenCalledWith(
			{ orillacart: true },
			'',
			'http://localhost/shop/?q=lamp&in_stock=1'
		);
		expect(
			document.querySelector( '.orillacart-products__grid' )?.textContent
		).toBe( 'After' );
	} );

	it( 'keeps the filters open when a choice draws them anew', async () => {
		document.body.innerHTML = page( '' ) + FOLDED;
		window.history.replaceState( {}, '', '/shop/' );
		window.fetch = jest.fn( () =>
			Promise.resolve( {
				ok: true,
				text: () => Promise.resolve( page( '' ) + FOLDED ),
			} as Response )
		) as typeof fetch;
		const pushState = jest
			.spyOn( window.history, 'pushState' )
			.mockImplementation( () => undefined );
		// The page listens since the test before.
		const filters = () =>
			document.querySelector( 'details' ) as HTMLDetailsElement;
		const before = filters();
		before.open = true;

		document
			.querySelector( '[name="in_stock"]' )
			?.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		await flush();
		await flush();

		expect( filters() ).not.toBe( before );
		expect( filters().open ).toBe( true );
		pushState.mockRestore();
	} );

	it( 'shows the products of the last change, whichever answer comes last', async () => {
		document.body.innerHTML = page( '<li>Before</li>' );
		window.history.replaceState( {}, '', '/shop/' );
		const pending: ( ( html: string ) => void )[] = [];
		window.fetch = jest.fn(
			() =>
				new Promise( ( resolve ) => {
					pending.push( ( html ) =>
						resolve( {
							ok: true,
							text: () => Promise.resolve( html ),
						} as Response )
					);
				} )
		) as typeof fetch;
		jest.spyOn( window.history, 'pushState' ).mockImplementation(
			() => undefined
		);
		bindShop();

		const stock = document.querySelector(
			'[name="in_stock"]'
		) as HTMLInputElement;
		stock.checked = true;
		stock.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		stock.checked = false;
		stock.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		await flush();
		// The answer to the last change comes first, the older one after it.
		pending[ pending.length - 1 ]?.( page( '<li>Last</li>' ) );
		await flush();
		await flush();
		pending[ 0 ]?.( page( '<li>Older</li>' ) );
		await flush();
		await flush();

		expect(
			document.querySelector( '.orillacart-products__grid' )?.textContent
		).toBe( 'Last' );
	} );

	it( 'keeps the sort, count, pages and active filters placed apart in step with the products', async () => {
		const listing = ( count: string, chips: string, grid: string ) => `
			<div data-orillacart-region="products-sort">
				<form method="get" action="http://localhost/shop/" data-orillacart-filters>
					<input type="hidden" name="in_stock" value="1">
					<select name="sort"><option value="order">Recommended</option><option value="name">Name</option></select>
					<button type="submit" data-orillacart-apply>Sort</button>
				</form>
			</div>
			<p data-orillacart-region="products-count">${ count }</p>
			<div data-orillacart-region="active-filters">${ chips }</div>
			${ page( grid ) }
			<div data-orillacart-region="products-pagination"></div>`;
		document.body.innerHTML = listing(
			'3 products',
			'<a href="http://localhost/shop/" data-orillacart-shop-link>In stock only</a>',
			'<li>Before</li>'
		);
		window.history.replaceState( {}, '', '/shop/?in_stock=1' );
		const fetched: string[] = [];
		window.fetch = jest.fn( ( url: RequestInfo | URL ) => {
			fetched.push( String( url ) );
			return Promise.resolve( {
				ok: true,
				text: () =>
					Promise.resolve(
						String( url ).includes( 'sort=name' )
							? listing( '3 products', '', '<li>By name</li>' )
							: listing( '9 products', '', '<li>After</li>' )
					),
			} as Response );
		} ) as typeof fetch;
		jest.spyOn( window.history, 'pushState' ).mockImplementation(
			() => undefined
		);
		bindShop();

		expect(
			(
				document.querySelector(
					'[data-orillacart-apply]'
				) as HTMLElement
			 ).hidden
		).toBe( true );
		const sort = document.querySelector(
			'[name="sort"]'
		) as HTMLSelectElement;
		sort.value = 'name';
		sort.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		await flush();
		await flush();
		// Each test before binds the document too.
		expect( [ ...new Set( fetched ) ] ).toEqual( [
			'http://localhost/shop/?in_stock=1&sort=name',
		] );
		expect(
			document.querySelector( '.orillacart-products__grid' )?.textContent
		).toBe( 'By name' );
		fetched.length = 0;

		document.body.innerHTML = listing(
			'3 products',
			'<a href="http://localhost/shop/" data-orillacart-shop-link>In stock only</a>',
			'<li>Before</li>'
		);
		(
			document.querySelector(
				'[data-orillacart-shop-link]'
			) as HTMLAnchorElement
		 ).click();
		await flush();
		await flush();

		expect( [ ...new Set( fetched ) ] ).toEqual( [
			'http://localhost/shop/',
		] );
		expect(
			document.querySelector(
				'[data-orillacart-region="products-count"]'
			)?.textContent
		).toBe( '9 products' );
		expect(
			document.querySelector( '[data-orillacart-shop-link]' )
		).toBeNull();
		expect(
			document.querySelector( '.orillacart-products__grid' )?.textContent
		).toBe( 'After' );
	} );
	it( 'leaves a link to another site to the browser, and fetches nothing from it', async () => {
		document.body.innerHTML =
			page( '<li>Before</li>' ) +
			'<a href="https://elsewhere.test/shop/" data-orillacart-shop-link>Elsewhere</a>';
		window.history.replaceState( {}, '', '/shop/' );
		const fetched: string[] = [];
		window.fetch = jest.fn( ( url: RequestInfo | URL ) => {
			fetched.push( String( url ) );
			return Promise.resolve( {
				ok: true,
				text: () => Promise.resolve( page( '<li>After</li>' ) ),
			} as Response );
		} ) as typeof fetch;
		const pushState = jest
			.spyOn( window.history, 'pushState' )
			.mockImplementation( () => undefined );
		// Each test before spied on it too.
		pushState.mockClear();
		bindShop();
		let followed = false;
		// After the shop's own listener: whether the browser would follow the link, then stop it in the test.
		const stop = ( event: Event ) => {
			followed = ! event.defaultPrevented;
			event.preventDefault();
		};
		document.addEventListener( 'click', stop );

		(
			document.querySelector(
				'a[href^="https://elsewhere.test"]'
			) as HTMLAnchorElement
		 ).click();
		await flush();
		await flush();
		document.removeEventListener( 'click', stop );

		expect( followed ).toBe( true );
		expect( fetched ).toEqual( [] );
		expect( pushState ).not.toHaveBeenCalled();
		expect(
			document.querySelector( '.orillacart-products__grid' )?.textContent
		).toBe( 'Before' );
	} );
} );
