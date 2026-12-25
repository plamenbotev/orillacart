/**
 * Design 83: media queries read without a screen, as a page reads them.
 */
import { matching } from '../media';

const screen = {
	width: 800,
	height: 600,
	ratio: 2,
	features: {
		'prefers-color-scheme': 'dark',
		'prefers-reduced-motion': 'no-preference',
		hover: 'hover',
		pointer: 'fine',
	},
};

it.each( [
	[ '(min-width: 600px)', true ],
	[ '(max-width:599.98px)', false ],
	[ '(min-width: 40em) and (max-width: 1000px)', true ],
	[ 'screen and (min-width: 900px), (orientation: landscape)', true ],
	[ 'not all and (min-width: 900px)', true ],
	[ 'only screen', true ],
	[ 'print', false ],
	[ '(400px <= width < 800px)', false ],
	[ '(width >= 50em)', true ],
	[ '(min-aspect-ratio: 4/3)', true ],
	[ '(-webkit-min-device-pixel-ratio: 1.5), (min-resolution: 144dpi)', true ],
	[ '(prefers-color-scheme: dark)', true ],
	[ '(prefers-reduced-motion)', false ],
	[ '(hover) and (pointer: fine)', true ],
	[ '(made-up: yes)', false ],
	[ 'not (made-up: yes)', false ],
	[ '(constructor)', false ],
	[ '', true ],
] )( '%s is %s', ( query, is ) => {
	expect( matching( query, screen ) ).toBe( is );
} );
