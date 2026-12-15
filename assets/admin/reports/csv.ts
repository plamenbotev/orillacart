import type { SalesReport } from './api';

/**
 * Rows as CSV, quoted where needed, with a header; Excel opens it as UTF-8 thanks to the byte order mark.
 *
 * @param header The column titles.
 * @param rows   The cells, row by row.
 * @return The file's text.
 */
export function toCsv(
	header: string[],
	rows: ( string | number | null )[][]
): string {
	const cell = ( value: string | number | null ): string => {
		const text = value === null ? '' : String( value );
		// A leading =, +, -, @, tab or CR would make a spreadsheet run it as a formula; a plain number is kept.
		const safe =
			/^[=+\-@\t\r]/.test( text ) && ! /^-?\d+(\.\d+)?$/.test( text )
				? `'${ text }`
				: text;
		return /[",\n\r]/.test( safe )
			? `"${ safe.replace( /"/g, '""' ) }"`
			: safe;
	};
	return (
		'﻿' +
		[ header, ...rows ]
			.map( ( row ) => row.map( cell ).join( ',' ) )
			.join( '\r\n' )
	);
}

/**
 * Gives the browser a CSV file to save.
 *
 * @param name The file name.
 * @param text The file's text.
 */
export function download( name: string, text: string ): void {
	const url = URL.createObjectURL(
		new Blob( [ text ], { type: 'text/csv;charset=utf-8' } )
	);
	const link = document.createElement( 'a' );
	link.href = url;
	link.download = name;
	document.body.appendChild( link );
	link.click();
	link.remove();
	URL.revokeObjectURL( url );
}

/**
 * How the sales of a period split, as rows of one file: by payment method, country, shipping and where the
 * orders came from, each named as the shop keeps it (a method's id, a country's code; none is an empty name).
 *
 * @param report The sales report.
 * @return The file's text.
 */
export function splitsCsv( report: SalesReport ): string {
	const splits = [
		[ 'payment_method', report.payments ],
		[ 'country', report.countries ],
		[ 'shipping', report.shipping ],
		[ 'source', report.sources ],
	] as const;
	return toCsv(
		[ 'split', 'name', 'orders', 'total_sales' ],
		splits.flatMap( ( [ split, shares ] ) =>
			shares.map( ( share ) => [
				split,
				share.key,
				share.orders,
				share.total,
			] )
		)
	);
}
