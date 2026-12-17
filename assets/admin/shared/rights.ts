/**
 * The shop's staff rights the user holds (design 78), as the page was printed with them. A screen uses it not to
 * offer what the server would refuse; the server decides, whatever a screen offers.
 */
export type Right =
	| 'manage_orillacart'
	| 'orillacart_orders'
	| 'orillacart_view_orders'
	| 'orillacart_refunds'
	| 'orillacart_customers'
	| 'orillacart_view_customers'
	| 'orillacart_catalog'
	| 'orillacart_view_catalog'
	| 'orillacart_marketing'
	| 'orillacart_view_marketing'
	| 'orillacart_view_reports'
	| 'orillacart_settings'
	| 'orillacart_view_settings'
	| 'orillacart_extensions'
	| 'orillacart_view_extensions';

/**
 * Whether the user holds the right. A page printed without the list (an add-on's own, a test's) offers
 * everything, and is answered by the server.
 *
 * @param right The right the action needs.
 */
export function may( right: Right ): boolean {
	const held = window.orillacartAdmin?.rights;

	return held === undefined || held.includes( right );
}
