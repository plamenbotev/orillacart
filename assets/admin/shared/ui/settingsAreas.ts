import { __ } from '@wordpress/i18n';

/** A settings screen, by its id, and the settings on it that the search finds, named as the screen names them. */
export interface SettingsPageEntry {
	id: string;
	finds: string[];
}

/** Settings screens that belong together. */
export interface SettingsArea {
	label: string;
	pages: SettingsPageEntry[];
}

/**
 * The settings as the list beside them shows them (design 88). A screen not named here, such as an extension's, goes
 * in the last area. A test holds each name to the words of its screen, so the search never leads to nothing.
 */
export const SETTINGS_AREAS: SettingsArea[] = [
	{
		label: __( 'Your shop', 'orillacart' ),
		pages: [
			{
				id: 'settings',
				finds: [
					__( 'Currency and units', 'orillacart' ),
					__( 'Currency', 'orillacart' ),
					__( 'Other currencies', 'orillacart' ),
					__( 'Price decimals', 'orillacart' ),
					__( 'Weight unit', 'orillacart' ),
					__( 'Dimension unit', 'orillacart' ),
					__( 'Where the shop is', 'orillacart' ),
					__( 'Sell to', 'orillacart' ),
					__( 'Minimum order', 'orillacart' ),
					__(
						'Catalog only: show products, take no orders',
						'orillacart'
					),
					__( 'Hide prices; shoppers ask for them', 'orillacart' ),
					__(
						'Show the lowest price of the last 30 days on sales',
						'orillacart'
					),
					__( 'Low stock at', 'orillacart' ),
					__( 'Cancel unpaid orders after (days)', 'orillacart' ),
					__(
						'Unpaid orders a shopper may have at once',
						'orillacart'
					),
					__(
						'Customers may return items within (days)',
						'orillacart'
					),
					__( 'Keep history for (days)', 'orillacart' ),
					__( 'Reports count an order on', 'orillacart' ),
					__(
						'Remove all shop data when the plugin is deleted',
						'orillacart'
					),
				],
			},
			{
				id: 'storefront',
				finds: [
					__( 'Reviews', 'orillacart' ),
					__( 'Who may review products', 'orillacart' ),
					__( 'Search engines and sharing', 'orillacart' ),
					__(
						'Send the shop’s events to Google Tag Manager',
						'orillacart'
					),
					__( 'Who may keep a wishlist', 'orillacart' ),
					__(
						'Show the products a shopper viewed lately',
						'orillacart'
					),
					__( 'Store notice', 'orillacart' ),
				],
			},
			{
				id: 'pages',
				finds: [
					__( 'Shop pages', 'orillacart' ),
					__( 'Legal pages', 'orillacart' ),
					__(
						'Checkout asks customers to accept the terms of sale',
						'orillacart'
					),
					__( 'The order button says', 'orillacart' ),
				],
			},
			{
				id: 'invoices',
				finds: [
					__( 'Seller', 'orillacart' ),
					__( 'VAT number', 'orillacart' ),
					__( 'Company number', 'orillacart' ),
					__( 'Bank details', 'orillacart' ),
					__( 'Footer', 'orillacart' ),
					__( 'Invoice number prefix', 'orillacart' ),
					__( 'Start the numbers again every year', 'orillacart' ),
					__(
						'Attach the invoice to the customer’s emails, as a PDF',
						'orillacart'
					),
					__( 'E-invoices', 'orillacart' ),
					__( 'Peppol ID', 'orillacart' ),
				],
			},
		],
	},
	{
		label: __( 'Selling', 'orillacart' ),
		pages: [
			{ id: 'payments', finds: [] },
			{
				id: 'shipping',
				finds: [
					__( 'Shipping classes', 'orillacart' ),
					__( 'Customers choose the day of delivery', 'orillacart' ),
					__(
						'Goods of a class one of these rates is for go only by the rates for it',
						'orillacart'
					),
				],
			},
			{
				id: 'tax',
				finds: [
					__( 'Tax is based on', 'orillacart' ),
					__( 'Default tax group', 'orillacart' ),
					__( 'Tax groups', 'orillacart' ),
					__( 'Prices include tax', 'orillacart' ),
					__( 'Prices in the shop', 'orillacart' ),
					__( 'Prices in the cart and checkout', 'orillacart' ),
					__( 'Text after prices', 'orillacart' ),
					__(
						'Tax shipping like the items it carries',
						'orillacart'
					),
					__(
						'Ask businesses for their VAT or tax number',
						'orillacart'
					),
					__( 'Taxes worked out by', 'orillacart' ),
					__( 'EU distance sales', 'orillacart' ),
					__( 'Import schemes for low-value goods', 'orillacart' ),
					__( 'US economic nexus', 'orillacart' ),
					__(
						'Customers send their tax exemption certificates',
						'orillacart'
					),
				],
			},
		],
	},
	{
		label: __( 'Messages and forms', 'orillacart' ),
		pages: [
			{
				id: 'emails',
				finds: [
					__( 'Sender', 'orillacart' ),
					__( 'From name', 'orillacart' ),
					__( 'From address', 'orillacart' ),
					__( 'The shop’s own emails go to', 'orillacart' ),
					__( 'Emails sent', 'orillacart' ),
					__( 'Remind to pay after (days)', 'orillacart' ),
					__(
						'Remind of a cart left at checkout after (hours)',
						'orillacart'
					),
					__( 'Change the look', 'orillacart' ),
					__( 'Under each item of an order', 'orillacart' ),
					__( 'Emails always sent', 'orillacart' ),
				],
			},
			{ id: 'forms', finds: [ __( 'Questions', 'orillacart' ) ] },
		],
	},
	{
		label: __( 'Connections and tools', 'orillacart' ),
		pages: [
			{
				id: 'integrations',
				finds: [
					__( 'API keys', 'orillacart' ),
					__( 'Webhooks', 'orillacart' ),
					__( 'AI assistant (MCP)', 'orillacart' ),
					__( 'Shoppers’ AI agents (UCP)', 'orillacart' ),
				],
			},
			{
				id: 'advanced',
				finds: [
					__( 'Staff roles', 'orillacart' ),
					__( 'Settings file', 'orillacart' ),
					__( 'Sending downloads', 'orillacart' ),
				],
			},
		],
	},
];
