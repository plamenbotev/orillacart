import apiFetch from '@wordpress/api-fetch';

/** The shop settings as GET /orillacart/v1/settings returns them. */
export interface Settings {
	currency: string;
	/** The decimals amounts are priced, charged and shown in. */
	price_decimals: number;
	/** Fewer decimals than the currency has, as the shop chose; null for the currency's own. */
	fewer_decimals: number | null;
	/** The currency's own decimals (ISO 4217), the most amounts can have. */
	currency_decimals: number;
	weight_unit: string;
	dimension_unit: string;
	shop_country: string | null;
	shop_state: string | null;
	shop_postcode: string | null;
	/** Shown with amounts; empty for the currency code. */
	currency_sign: string;
	currency_position: string;
	/** Products are shown but not sold. */
	catalog_only: boolean;
	/** Prices are not shown and products not sold online, unless a product says otherwise. */
	hide_prices: boolean;
	/** Countries the shop sells to; empty for everywhere. */
	/** The countries the shop sells to; null for everywhere. */
	sell_to: string[] | null;
	/** Sales show the lowest price of the 30 days before them (EU Omnibus). */
	show_lowest_price: boolean;
	/** Deleting the plugin removes the shop's data too. */
	remove_data_on_uninstall: boolean;
	/** The shop hears when a stockroom holds this many of an item or fewer, unless the stockroom or item says. */
	low_stock_threshold: number;
	/** Orders on hold for a bank transfer or cheque are cancelled after this many days unpaid; null never. */
	unpaid_hold_days: number | null;
	/** Orders on hold unpaid one shopper may have at once; null for no limit. */
	unpaid_orders_each: number | null;
	guests_at_unpaid_limit: 'confirm_email' | 'refuse';
	/** Customers ask to return items this many days after their order shipped; null takes no returns. */
	return_days: number | null;
	/** The least the items may come to, after discounts, to order; null for no least. */
	minimum_order: string | null;
	/** How many days the shop keeps its history: stock movements, past prices, carts left at checkout. */
	history_days: number;
	/** The day the reports count an order on: paid or placed; a change counts every order again. */
	report_day: 'paid' | 'placed';
	report_days: ( 'paid' | 'placed' )[];
	/** A deal that gave free items, when some of its items go back: each refunds its share of the deal, or, once what is kept no longer earns a free item, its price is kept from the refund, it comes back, or it stays free. */
	free_items_on_return: 'spread' | 'charged' | 'come_back' | 'stay_free';
	weight_units: string[];
	dimension_units: string[];
	currency_positions: string[];
}

/** The fields PUT /orillacart/v1/settings accepts; every one is required. */
export type SettingsInput = Pick<
	Settings,
	| 'currency'
	| 'fewer_decimals'
	| 'weight_unit'
	| 'dimension_unit'
	| 'shop_country'
	| 'shop_state'
	| 'shop_postcode'
	| 'currency_sign'
	| 'currency_position'
	| 'catalog_only'
	| 'hide_prices'
	| 'show_lowest_price'
	| 'remove_data_on_uninstall'
	| 'low_stock_threshold'
	| 'unpaid_hold_days'
	| 'unpaid_orders_each'
	| 'guests_at_unpaid_limit'
	| 'return_days'
	| 'history_days'
	| 'minimum_order'
	| 'report_day'
	| 'free_items_on_return'
> & {
	/** The countries chosen; none for everywhere. */
	sell_to: string[];
};

/**
 * What of the settings a save takes back: the read-only fields (units, decimals) left out.
 *
 * @param settings The settings as read.
 */
export function settingsInput( settings: Settings ): SettingsInput {
	return {
		currency: settings.currency,
		fewer_decimals: settings.fewer_decimals,
		weight_unit: settings.weight_unit,
		dimension_unit: settings.dimension_unit,
		shop_country: settings.shop_country,
		shop_state: settings.shop_state,
		shop_postcode: settings.shop_postcode,
		currency_sign: settings.currency_sign,
		currency_position: settings.currency_position,
		catalog_only: settings.catalog_only,
		hide_prices: settings.hide_prices,
		show_lowest_price: settings.show_lowest_price,
		remove_data_on_uninstall: settings.remove_data_on_uninstall,
		low_stock_threshold: settings.low_stock_threshold,
		unpaid_hold_days: settings.unpaid_hold_days,
		unpaid_orders_each: settings.unpaid_orders_each,
		guests_at_unpaid_limit: settings.guests_at_unpaid_limit,
		return_days: settings.return_days,
		history_days: settings.history_days,
		minimum_order: settings.minimum_order,
		report_day: settings.report_day,
		free_items_on_return: settings.free_items_on_return,
		sell_to: settings.sell_to ?? [],
	};
}

const PATH = '/orillacart/v1/settings';

/** The shop's settings in the admin's cache of server data. */
export const settingsKey = [ 'settings' ] as const;

export function fetchSettings(): Promise< Settings > {
	return apiFetch< Settings >( { path: PATH } );
}

export function saveSettings( input: SettingsInput ): Promise< Settings > {
	// No country chosen is every country, which the request says by leaving the countries out (null): an empty
	// list names none, and is refused (PLAN 1141).
	const data = {
		...input,
		sell_to: input.sell_to.length === 0 ? null : input.sell_to,
	};
	return apiFetch< Settings >( { path: PATH, method: 'PUT', data } );
}
