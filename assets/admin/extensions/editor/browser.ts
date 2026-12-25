import {
	snippetCompletion,
	type Completion,
	type CompletionContext,
	type CompletionResult,
} from '@codemirror/autocomplete';

import type { ExtensionRoute } from '../api';

/**
 * What an extension's script reaches in its frame (design 83, extension-frame/worker.ts): `orillacart`, its only way
 * out, and the document it draws in. Offered as snippets beside the language's own completions when a word is being
 * typed.
 */
const CALLS: [ call: string, template: string, detail: string ][] = [
	[
		'orillacart.api',
		"orillacart.api('${POST}', '/addons/x/${extension}/${path}', ${body})",
		'calls a route of the extension, as whoever is looking',
	],
	[
		'orillacart.notice',
		"orillacart.notice('${text}', '${success}')",
		'a line above the frame: success, error, warning or info',
	],
	[
		'orillacart.navigate',
		"orillacart.navigate('${url}')",
		'opens a page of the site, or in the admin a screen',
	],
	[
		'orillacart.measure',
		'orillacart.measure(${element})',
		'where an element is and how large',
	],
	[
		'orillacart.canvas',
		'orillacart.canvas(${element})',
		'a <canvas> to draw on',
	],
	[
		'orillacart.page',
		'orillacart.page.product',
		'on the storefront: the id of the product or category shown',
	],
	[
		'orillacart.page.choice',
		'orillacart.page.choice',
		'on a product page: the variation, options and quantity chosen',
	],
	[
		'orillacart.shop',
		'orillacart.shop.language',
		"the language and currency shown: 'de-DE', 'EUR'",
	],
	[
		'orillacart.price',
		"orillacart.price('${12.50}')",
		'an amount as the shop writes prices',
	],
	[
		'orillacart.__',
		"orillacart.__('${words}')",
		"the extension's words, translated",
	],
	[
		'orillacart._n',
		"orillacart._n('${%d item}', '${%d items}', ${count})",
		'words that follow a count, translated',
	],
	[
		'orillacart.cart.show',
		'orillacart.cart.show()',
		'with needs: { cart: read }: what the shopper has in the cart',
	],
	[
		'orillacart.cart.add',
		'orillacart.cart.add({ product_id: ${id}, quantity: ${1} })',
		'on the storefront, after a click: puts a product in the cart',
	],
	[
		'orillacart.cart.open',
		'orillacart.cart.open()',
		"on the storefront, after a click: the theme's cart drawer",
	],
	[
		'orillacart.keep',
		"orillacart.keep('${size}', ${value})",
		"with needs: { browser: keep }: a small value kept in the shopper's browser",
	],
	[
		'orillacart.kept',
		"orillacart.kept('${size}')",
		'the value kept, or null',
	],
	[
		'orillacart.copy',
		"orillacart.copy('${text}')",
		'after a click: puts a text on the clipboard',
	],
	[
		'orillacart.save',
		"orillacart.save('${dates.csv}', ${content})",
		'after a click: saves a file on the device',
	],
	[
		'orillacart.frames.tell',
		'orillacart.frames.tell(${data})',
		"on the storefront: tells the extension's other frames on the page",
	],
	[
		'orillacart.media',
		"orillacart.media({ type: '${image}', multiple: ${false} })",
		"in the admin: the media library's picker",
	],
	[
		'orillacart.block.get',
		'orillacart.block.get()',
		"in a block's editor: its settings",
	],
	[
		'orillacart.block.set',
		'orillacart.block.set({ ${setting}: ${value} })',
		"in a block's editor: sets them",
	],
	[ 'querySelector', "document.querySelector('${selector}')", '' ],
];

/**
 * The snippets, for a word being typed (or on demand), as a completion source of the JavaScript language: the
 * general ones, and one call per route the extension declares, with its method and path filled in.
 * @param routes The extension's routes, as the shop read them from its scripts.
 */
export function browserCompletion(
	routes: ExtensionRoute[]
): ( context: CompletionContext ) => CompletionResult | null {
	const options: Completion[] = [
		...routes.map( ( route ) =>
			snippetCompletion(
				`orillacart.api('${ route.method }', '/addons/x/${ '${extension}' }${ route.path }'${
					route.method === 'GET' ? '' : ', ${body}'
				})`,
				{
					label: `${ route.method } ${ route.path }`,
					detail: `a ${ route.who } route`,
					type: 'function',
				}
			)
		),
		...CALLS.map( ( [ label, template, detail ] ) =>
			snippetCompletion( template, { label, detail, type: 'function' } )
		),
	];
	return ( context ) => {
		const word = context.matchBefore( /[\w.:/-]*/ );
		if ( ! word || ( word.from === word.to && ! context.explicit ) ) {
			return null;
		}
		return { from: word.from, options, validFor: /^[\w.:/-]*$/ };
	};
}
