/**
 * Design 83: the worker's selectors answer as the browser's do.
 */
import { matches } from '../selectors';

const PAGE = `
<main id="m" class="a b"><h2 lang="en-GB">T</h2>
<ul data-x-list="one two"><li class="x">1</li><li>2</li><li class="x y">3</li><li><b></b></li></ul>
<form><input name="a" type="checkbox" checked><input name="b" disabled><button>S</button>
<select><option>1</option><option selected>2</option></select></form>
<p title='a, "b" ]'>P</p><p id="1a">Q</p></main>`;

it.each( [
	'li',
	'LI',
	'*',
	'#m',
	'.x.y',
	'main > ul li.x',
	'ul > li + li',
	'h2 ~ p',
	'h2+ul',
	'h2, li , button',
	'[data-x-list]',
	'[data-x-list~="two"]',
	"[data-x-list^='one']",
	'[data-x-list$=two]',
	'[data-x-list*="e t"]',
	'[data-x-list^=""]',
	'[lang|=en]',
	'[TYPE=checkbox]',
	'[data-x-list="ONE TWO" i]',
	`[title='a, "b" ]']`,
	'#\\31 a, [id="1a"]',
	'li:first-child',
	'li:last-child',
	'b:only-child',
	'li:nth-child(2n+1)',
	'li:nth-child(odd)',
	'li:nth-child( -n + 2 )',
	'li:nth-child(3)',
	'li:nth-last-child(1)',
	'li:not(.x, :last-child)',
	':is(h2, p)',
	'li:has(b)',
	'ul:has(> .y)',
	'h2:has(+ ul)',
	'input:checked',
	'option:checked',
	'input:disabled, button:enabled',
	'b:empty',
	'main :not(li) > b',
] )( 'finds %s', ( selector ) => {
	document.body.innerHTML = PAGE;
	// A number's escape is the one form of "\\" read otherwise here; the id is found by its attribute.
	const parts = Array.from( document.body.querySelectorAll( '*' ) );
	expect( parts.filter( ( part ) => matches( part, selector ) ) ).toEqual(
		Array.from( document.body.querySelectorAll( selector ) )
	);
} );

it.each( [
	'',
	'li,',
	'> li',
	'li >',
	'li:',
	':hover-x',
	'li:nth-child(x)',
	'[a',
	'li:not(',
	'!',
] )( 'refuses “%s”', ( selector ) => {
	document.body.innerHTML = PAGE;
	expect( () => matches( document.body, selector ) ).toThrow(
		'is not a selector'
	);
} );
