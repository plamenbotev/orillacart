import { clearErrors, reloadRegions, showErrors } from '../dom';

const answering = ( html: string ) =>
	jest.fn( () =>
		Promise.resolve( {
			ok: true,
			text: () => Promise.resolve( html ),
		} as Response )
	) as typeof fetch;

const region = ( total: string ) => `
	<div data-orillacart-region="summary">
		<p class="total">${ total }</p>
		<input id="coupon" type="text" value="">
		<input type="radio" name="shipping" value="a">
		<input type="radio" name="shipping" value="b">
		<button type="button" data-orillacart-remove-coupon="SPRING">×</button>
	</div>`;

describe( 'reloading a region', () => {
	beforeEach( () => {
		window.fetch = answering( region( '20.00' ) );
	} );

	it( "fetches only the shop's own pages", async () => {
		document.body.innerHTML = region( '10.00' );

		await expect(
			reloadRegions( [ 'summary' ], 'https://elsewhere.test/cart/' )
		).rejects.toThrow( 'own pages' );

		expect( window.fetch ).not.toHaveBeenCalled();
		expect( document.querySelector( '.total' )?.textContent ).toBe(
			'10.00'
		);
	} );

	it( 'keeps what the customer is typing, and the caret', async () => {
		document.body.innerHTML = region( '10.00' );
		const typed = document.querySelector( '#coupon' ) as HTMLInputElement;
		typed.value = 'GIFT-7';
		typed.focus();
		typed.setSelectionRange( 2, 2 );

		await reloadRegions( [ 'summary' ] );

		expect( document.querySelector( '.total' )?.textContent ).toBe(
			'20.00'
		);
		const field = document.querySelector( '#coupon' ) as HTMLInputElement;
		expect( field ).not.toBe( typed );
		expect( field.value ).toBe( 'GIFT-7' );
		expect( document.body.ownerDocument.activeElement ).toBe( field );
		expect( field.selectionStart ).toBe( 2 );
	} );

	it( 'puts the keyboard back on the radio button or the button it was on', async () => {
		document.body.innerHTML = region( '10.00' );
		( document.querySelector( '[value="b"]' ) as HTMLInputElement ).focus();
		await reloadRegions( [ 'summary' ] );
		expect( document.body.ownerDocument.activeElement ).toBe(
			document.querySelector( '[value="b"]' )
		);

		(
			document.querySelector(
				'[data-orillacart-remove-coupon]'
			) as HTMLButtonElement
		 ).focus();
		await reloadRegions( [ 'summary' ] );
		expect( document.body.ownerDocument.activeElement ).toBe(
			document.querySelector( '[data-orillacart-remove-coupon="SPRING"]' )
		);
	} );

	it( 'takes the new value of a field the customer did not touch', async () => {
		window.fetch = answering(
			'<div data-orillacart-region="summary"><input id="coupon" value="NEW"></div>'
		);
		document.body.innerHTML = region( '10.00' );
		await reloadRegions( [ 'summary' ] );
		expect(
			( document.querySelector( '#coupon' ) as HTMLInputElement ).value
		).toBe( 'NEW' );
	} );
} );

describe( 'a region the fresh page has not', () => {
	it( 'is reported, and left as it was', async () => {
		document.body.innerHTML = region( '10.00' );
		window.fetch = answering( '<p>The cart is empty.</p>' );

		const missing = await reloadRegions( [ 'summary' ] );

		expect( missing ).toEqual( [ 'summary' ] );
		expect( document.querySelector( '.total' )?.textContent ).toBe(
			'10.00'
		);
	} );
} );

describe( 'field errors', () => {
	( globalThis as { CSS?: { escape: ( value: string ) => string } } ).CSS ??=
		{ escape: ( value: string ) => value };

	it( 'keep the help text the field is described by, as they come and go', () => {
		document.body.innerHTML = `
			<form>
				<p><input name="vat_number" data-orillacart-field="vat_number" aria-describedby="vat-help"></p>
				<small id="vat-help">For the reverse charge.</small>
			</form>`;
		const form = document.querySelector( 'form' ) as HTMLFormElement;
		const field = form.querySelector( 'input' ) as HTMLInputElement;

		showErrors( form, [ { field: 'vat_number', message: 'Not valid.' } ] );
		expect( field.getAttribute( 'aria-describedby' ) ).toBe(
			'vat-help orillacart-error-0'
		);

		clearErrors( form );
		expect( field.getAttribute( 'aria-describedby' ) ).toBe( 'vat-help' );
		expect( field.hasAttribute( 'aria-invalid' ) ).toBe( false );
	} );
} );

describe( 'reloading a region made of parts', () => {
	const page = ( state: string, parts: Record< string, string > ) => `
		<div data-orillacart-region="cart" data-orillacart-state="${ state }">
			${ Object.entries( parts )
				.map(
					( [ name, html ] ) =>
						`<div data-orillacart-part="${ name }">${ html }</div>`
				)
				.join( '<p class="between">The owner’s words</p>' ) }
		</div>`;

	it( 'replaces the parts, and leaves what is between them', async () => {
		document.body.innerHTML = page( 'filled', {
			items: 'One lamp',
			totals: '10.00',
			notices: '',
		} );
		const between = document.querySelector( '.between' );
		window.fetch = answering(
			page( 'filled', {
				items: 'Two lamps',
				totals: '20.00',
				notices: 'Ships free',
			} )
		);

		expect( await reloadRegions( [ 'cart' ] ) ).toEqual( [] );

		expect(
			Array.from(
				document.querySelectorAll( '[data-orillacart-part]' )
			).map( ( part ) => part.textContent )
		).toEqual( [ 'Two lamps', '20.00', 'Ships free' ] );
		expect( document.querySelector( '.between' ) ).toBe( between );
	} );

	it.each( [
		[ 'state', page( 'empty', { items: 'Nothing', totals: '0' } ) ],
		[ 'parts', page( 'filled', { items: 'Nothing' } ) ],
		[ 'order', page( 'filled', { totals: '0', items: 'Nothing' } ) ],
	] )( 'replaces all of it when its %s changed', async ( _what, html ) => {
		document.body.innerHTML = page( 'filled', {
			items: 'One lamp',
			totals: '10.00',
		} );
		window.fetch = answering( html );

		await reloadRegions( [ 'cart' ] );

		const shown = new DOMParser().parseFromString( html, 'text/html' );
		expect( document.body.innerHTML.replace( /\s+/g, ' ' ).trim() ).toBe(
			shown.body.innerHTML.replace( /\s+/g, ' ' ).trim()
		);
	} );
} );
