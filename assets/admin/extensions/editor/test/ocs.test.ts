import { ensureSyntaxTree } from '@codemirror/language';
import { EditorState } from '@codemirror/state';

import { ocs } from '../ocs';

/**
 * The kind of token the editor colours a text as.
 *
 * @param doc  the code
 * @param text a part of it
 */
function tokenAt( doc: string, text: string ): string | undefined {
	const state = EditorState.create( { doc, extensions: [ ocs ] } );
	const tree = ensureSyntaxTree( state, doc.length, 5000 );
	return tree?.resolveInner( doc.indexOf( text ) + 1, 1 ).name;
}

describe( 'the OrillaScript highlighter', () => {
	it( 'reads a string of many lines as one string', () => {
		const doc = 'let m = """\n  fn not code\n  """\nlet n = 1';
		expect( tokenAt( doc, 'fn not code' ) ).toBe( 'string' );
		expect( tokenAt( doc, 'let n' ) ).toBe( 'keyword' );
	} );

	it( 'knows matches and numbers with underscores and exponents', () => {
		expect( tokenAt( 'x matches "/a/"', 'matches' ) ).toBe( 'keyword' );
		expect( tokenAt( 'let n = 1_000', '1_000' ) ).toBe( 'number' );
		expect( tokenAt( 'let n = 2.5e3', '2.5e3' ) ).toBe( 'number' );
	} );
} );
