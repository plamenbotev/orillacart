/**
 * The theme inside an extension's frame (design 83, PLAN 1284). The page the frame is in has the theme already: its
 * styles as WordPress prints them are copied into the frame's page, and what the theme makes of a text, a link, a
 * heading and a button at that place is read from the browser and given as variables, `--oc-theme-*`. So a theme with
 * no theme.json is worn too, and a frame in a dark part of the page is light on dark. The fonts the page has loaded
 * are given as their bytes: a browser loads no font of the site's for a frame of another origin.
 */
import type { ThemeFont, ThemeValues } from './protocol';

/** Where the server leaves room for the theme's styles, after the frame's policy, which then holds for them. */
export const THEME_PLACE = '<!--orillacart-theme-->';

/** A page of a few weights and scripts; more than this is a theme that loads what it does not use. */
const MOST_FONTS = 8;
const LARGEST_FONT = 500_000;

/**
 * The frame's page with the theme's styles in the place kept for them.
 *
 * @param page   The page.
 * @param sheets The theme's stylesheets for content outside its own pages (add_editor_style).
 */
export function wearing( page: string, sheets: string[] ): string {
	const head = document.createElement( 'head' );
	for ( const href of sheets ) {
		const link = document.createElement( 'link' );
		link.rel = 'stylesheet';
		link.href = href;
		head.append( link );
	}
	const styles = document.getElementById( 'global-styles-inline-css' );
	// A style that says "</style" was put there by a script and would end the element it is written in.
	const css = styles?.textContent ?? '';
	if ( css !== '' && ! /<\/style/i.test( css ) ) {
		const style = document.createElement( 'style' );
		style.textContent = css;
		head.prepend( style );
	}
	return page.replace( THEME_PLACE, () => head.innerHTML );
}

const CLEAR = [ 'transparent', 'rgba(0, 0, 0, 0)' ];

/**
 * What the theme makes of the place a frame is in.
 *
 * @param frame The frame.
 */
export function themeValues( frame: HTMLElement ): ThemeValues {
	const place = frame.parentElement ?? document.body;
	const probe = document.createElement( 'div' );
	probe.hidden = true;
	const link = document.createElement( 'a' );
	link.href = '#';
	const heading = document.createElement( 'h2' );
	const button = document.createElement( 'button' );
	button.type = 'button';
	button.className = 'wp-element-button';
	probe.append( link, heading, button );
	place.append( probe );
	try {
		const text = getComputedStyle( place );
		const title = getComputedStyle( heading );
		const press = getComputedStyle( button );
		let behind: Element | null = place;
		while (
			behind &&
			CLEAR.includes( getComputedStyle( behind ).backgroundColor )
		) {
			behind = behind.parentElement;
		}
		return {
			text: text.color,
			background: behind
				? getComputedStyle( behind ).backgroundColor
				: 'rgb(255, 255, 255)',
			font: text.fontFamily,
			size: text.fontSize,
			line: text.lineHeight,
			link: getComputedStyle( link ).color,
			heading: title.color,
			'heading-font': title.fontFamily,
			'heading-weight': title.fontWeight,
			button: press.backgroundColor,
			'button-text': press.color,
			'button-radius': press.borderTopLeftRadius,
		};
	} finally {
		probe.remove();
	}
}

const bare = ( family: string ): string =>
	family.trim().replace( /^["']|["']$/g, '' );

/** The page's `@font-face` rules, of the stylesheets it may read. */
function faces(): CSSFontFaceRule[] {
	return Array.from( document.styleSheets ).flatMap( ( sheet ) => {
		try {
			return Array.from( sheet.cssRules ).filter(
				( rule ): rule is CSSFontFaceRule =>
					rule instanceof CSSFontFaceRule
			);
		} catch {
			// Another host's stylesheet, which a page may use and not read.
			return [];
		}
	} );
}

/**
 * The fonts of the values given that the page has loaded, as their bytes; one that cannot be read is left out, and
 * the next of its family's names shows.
 *
 * @param values What the theme makes of the place.
 */
export async function themeFonts(
	values: ThemeValues
): Promise< ThemeFont[] > {
	const worn = new Set(
		[ values.font, values[ 'heading-font' ] ].flatMap( ( list ) =>
			list.split( ',' ).map( bare )
		)
	);
	const loaded = Array.from( document.fonts ).filter(
		( face ) => face.status === 'loaded' && worn.has( bare( face.family ) )
	);
	const fonts = faces().flatMap( ( { style, parentStyleSheet } ) => {
		const of = ( name: string ) => style.getPropertyValue( name ).trim();
		const url = /url\(\s*["']?([^"')]+)["']?\s*\)/.exec(
			of( 'src' )
		)?.[ 1 ];
		const face = loaded.find(
			( one ) =>
				bare( one.family ) === bare( of( 'font-family' ) ) &&
				one.weight === ( of( 'font-weight' ) || 'normal' ) &&
				one.style === ( of( 'font-style' ) || 'normal' )
		);
		return url && face
			? [
					{
						url: new URL(
							url,
							parentStyleSheet?.href ?? document.baseURI
						),
						family: bare( face.family ),
						weight: face.weight,
						style: face.style,
						range: of( 'unicode-range' ) || 'U+0-10FFFF',
					},
				]
			: [];
	} );
	const read = await Promise.all(
		fonts.slice( 0, MOST_FONTS ).map( async ( { url, ...font } ) => {
			try {
				const response = await fetch( url, {
					credentials: 'omit',
					cache: 'force-cache',
				} );
				const data = await response.arrayBuffer();
				return response.ok && data.byteLength <= LARGEST_FONT
					? [ { ...font, data } ]
					: [];
			} catch {
				return [];
			}
		} )
	);
	return read.flat();
}

/**
 * Tells when the page may have changed its colours: the visitor's device went dark, or the theme's own switch, which
 * marks the page's <html> or <body>. Returns what stops watching both.
 *
 * @param changed Called then.
 */
export function onSchemeChange( changed: () => void ): () => void {
	const dark = window.matchMedia( '(prefers-color-scheme: dark)' );
	dark.addEventListener( 'change', changed );
	const marks = new MutationObserver( changed );
	for ( const element of [ document.documentElement, document.body ] ) {
		marks.observe( element, {
			attributes: true,
			attributeFilter: [ 'class', 'style', 'data-theme', 'data-scheme' ],
		} );
	}
	return () => {
		dark.removeEventListener( 'change', changed );
		marks.disconnect();
	};
}
