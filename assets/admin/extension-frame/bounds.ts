/**
 * How much a frame may send the page at once. The worker's values come as they were made: a list that names another
 * twice, and that one the next, is a few bytes on the way and without end when it is written as text. So a value is
 * walked before anything is done with it, a part counted each time it is named, and the walk stops at the limit.
 */

/** The parts and characters of one call: a page of data, and nothing that holds the page up. */
export const LARGEST_CALL = 2_000_000;

const kindOf = ( value: object ): string =>
	Object.prototype.toString.call( value ).slice( 8, -1 );

/**
 * Whether a value is one a frame sends, and no larger than the limit: texts, numbers, lists and plain objects of
 * them, dates, and a file's bytes, which are handed over and never written out.
 *
 * @param value The value.
 * @param most  How many parts and characters it may have together.
 */
export function within( value: unknown, most: number ): boolean {
	let left = most;
	const toWalk: unknown[] = [ value ];
	while ( toWalk.length > 0 ) {
		const one = toWalk.pop();
		left -= typeof one === 'string' ? 1 + one.length : 1;
		if ( typeof one === 'object' && one !== null ) {
			const kind = kindOf( one );
			if ( kind === 'Array' ) {
				const list = one as unknown[];
				// Its length, not what it holds: an empty list may say it is a thousand million long.
				if ( list.length > left ) {
					return false;
				}
				for ( const part of list ) {
					toWalk.push( part );
				}
			} else if ( kind === 'Object' ) {
				for ( const [ name, part ] of Object.entries( one ) ) {
					left -= name.length;
					toWalk.push( part );
				}
			} else if ( kind !== 'Date' && kind !== 'ArrayBuffer' ) {
				return false;
			}
		}
		// What waits is counted too, or lists of lists would fill the memory before they are read.
		if ( toWalk.length > left ) {
			return false;
		}
	}
	return left >= 0;
}
