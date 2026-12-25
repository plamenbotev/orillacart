/**
 * Design 83: what a frame has the page do past the shop, and what the page makes of what it is asked.
 */
import { copy, fileName, leave, outside, save } from '../reach';

const quiet = () => undefined;

describe( 'an address elsewhere', () => {
	it.each( [
		[
			'https://maps.example/a b?q=1#x',
			'https://maps.example/a%20b?q=1#x',
		],
		[ 'https://bücher.example/', 'https://xn--bcher-kva.example/' ],
		[ 'mailto:ada@example.com', 'mailto:ada@example.com' ],
		[
			'mailto:ada+shop@example.com?subject=A%20gift&bcc=eve@example.com&body=Hi',
			'mailto:ada%2Bshop@example.com?subject=A%20gift&body=Hi',
		],
		[ 'tel:+359 (888) 12-34-56', 'tel:+359888123456' ],
	] )( 'is written anew: %s', ( asked, written ) => {
		expect( outside( asked ) ).toBe( written );
	} );

	it.each( [
		'http://elsewhere.example/',
		'https://localhost/wp-admin/',
		'https://user:pass@elsewhere.example/',
		'https://shop.example@elsewhere.example/',
		'javascript:alert(1)',
		'data:text/html,x',
		'blob:https://elsewhere.example/1',
		'sms:+359888123456',
		'intent://x#Intent;end',
		'mailto:',
		'mailto:ada@example.com,eve@example.com',
		'mailto:ada@example.com%0D%0ABcc:eve@example.com',
		'mailto:%',
		'tel:*21*0888123456%23',
		'tel:112;ext=1',
		'https://',
	] )( 'is not %s', ( asked ) => {
		expect( outside( asked ) ).toBeNull();
	} );
} );

describe( 'the question before one opens', () => {
	const showModal = jest.fn();

	beforeEach( () => {
		document.body.replaceChildren();
		showModal.mockClear();
		HTMLDialogElement.prototype.showModal = showModal;
		HTMLDialogElement.prototype.close = function () {
			this.dispatchEvent( new Event( 'close' ) );
		};
	} );

	it( 'shows the address and who asks, as text, one at a time', () => {
		leave( 'https://maps.example/', '<b>Gifts</b>' );
		expect( showModal ).toHaveBeenCalledTimes( 1 );
		const dialog = document.querySelector( 'dialog' );
		expect( dialog?.textContent ).toContain( '<b>Gifts</b>' );
		expect( dialog?.textContent ).toContain( 'https://maps.example/' );
		const link = dialog?.querySelector( 'a' );
		expect( [ link?.href, link?.target, link?.rel ] ).toEqual( [
			'https://maps.example/',
			'_blank',
			'noopener noreferrer',
		] );
		expect( () => leave( 'https://maps.example/', 'Gifts' ) ).toThrow(
			'already'
		);
		dialog?.querySelector( 'button' )?.click();
		expect( document.querySelector( 'dialog' ) ).toBeNull();
	} );

	it( 'takes no yes from the click that opened it', () => {
		const now = jest.spyOn( Date, 'now' ).mockReturnValue( 1000 );
		leave( 'mailto:ada@example.com', 'Gifts' );
		const link = document.querySelector( 'a' )!;
		const click = () =>
			link.dispatchEvent(
				new MouseEvent( 'click', { cancelable: true } )
			);
		now.mockReturnValue( 1300 );
		expect( click() ).toBe( false );
		now.mockReturnValue( 1600 );
		expect( click() ).toBe( true );
		now.mockRestore();
	} );
} );

describe( 'a file a frame saves', () => {
	it.each( [
		[ 'dates.ics', 'dates.ics', 'text/calendar' ],
		[ 'Моят списък.CSV', 'Моят списък.csv', 'text/csv' ],
		[ '../../etc/x.txt', '-etc-x.txt', 'text/plain' ],
		[ 'a\u202Egpj.jpeg', 'a-gpj.jpg', 'image/jpeg' ],
		[ 'setup.exe.txt', 'setup-exe.txt', 'text/plain' ],
	] )( 'is named anew: %s', ( asked, name, type ) => {
		expect( fileName( asked ) ).toEqual( { name, type } );
	} );

	it.each( [
		'x.exe',
		'x.html',
		'x.svg',
		'x.txt.lnk',
		'x',
		'.txt',
		'...txt',
		'x.constructor',
		'x.txt ​',
	] )( 'is not %s', ( asked ) => {
		expect( fileName( asked ) ).toBeNull();
	} );

	it( 'has the type of its name and goes through a link of the page', () => {
		const made: Blob[] = [];
		URL.createObjectURL = ( blob ) => {
			made.push( blob as Blob );
			return 'blob:x';
		};
		URL.revokeObjectURL = quiet;
		let saved = '';
		const click = jest
			.spyOn( HTMLAnchorElement.prototype, 'click' )
			.mockImplementation( function ( this: HTMLAnchorElement ) {
				saved = this.download;
			} );
		save( { name: 'a/b.csv', data: new ArrayBuffer( 3 ) } );
		expect( [ saved, made[ 0 ]?.type, made[ 0 ]?.size ] ).toEqual( [
			'a-b.csv',
			'text/csv',
			3,
		] );
		expect( () =>
			save( { name: 'a.html', data: new ArrayBuffer( 3 ) } )
		).toThrow( 'only these files' );
		expect( () => save( { name: 'a.csv', data: 'text' } ) ).toThrow(
			'at most 10 MB'
		);
		click.mockRestore();
	} );
} );

it( 'copies a text, and nothing else', async () => {
	const writeText = jest.fn( async () => undefined );
	Object.defineProperty( navigator, 'clipboard', {
		value: { writeText },
		configurable: true,
	} );
	await copy( 'GIFT10' );
	expect( writeText ).toHaveBeenCalledWith( 'GIFT10' );
	await expect( copy( { a: 1 } ) ).rejects.toThrow( 'copies a text' );
	await expect( copy( 'x'.repeat( 100001 ) ) ).rejects.toThrow(
		'copies a text'
	);
} );
