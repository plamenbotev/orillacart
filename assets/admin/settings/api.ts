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
	/** A product sent to customers is published only once it names its maker. */
	refuse_without_maker: boolean;
	goods_from: string | null;
	/** Customers ask to return items this many days after their order shipped; null takes no returns. */
	return_days: number | null;
	/** The least the items may come to, after discounts, to order; null for no least. */
	minimum_order: string | null;
	/** How many days the shop keeps its history: stock movements, past prices, carts left at checkout. */
	history_days: number;
	/** The day the reports count an order on: paid or placed; a change counts every order again. */
	report_day: 'paid' | 'placed';
	/** A deal that gave free items, when some of its items go back: each refunds its share of the deal, or, once what is kept no longer earns a free item, its price is kept from the refund, it comes back, or it stays free. */
	free_items_on_return: 'spread' | 'charged' | 'come_back' | 'stay_free';
	weight_units: string[];
	dimension_units: string[];
	currency_positions: string[];
}

/** What the answer tells beside the settings: a save does not take it back. */
type ReadOnly =
	| 'price_decimals'
	| 'currency_decimals'
	| 'weight_units'
	| 'dimension_units'
	| 'currency_positions';

/** The fields PUT /orillacart/v1/settings accepts; one left out goes back to its default. */
export type SettingsInput = Omit< Settings, ReadOnly | 'sell_to' > & {
	/** The countries chosen; none for everywhere. */
	sell_to: string[];
};

/**
 * What of the settings a save takes back: all but the read-only fields.
 *
 * @param settings The settings as read.
 */
export function settingsInput( settings: Settings ): SettingsInput {
	const {
		price_decimals: priceDecimals,
		currency_decimals: currencyDecimals,
		weight_units: weightUnits,
		dimension_units: dimensionUnits,
		currency_positions: currencyPositions,
		...input
	} = settings;
	return { ...input, sell_to: settings.sell_to ?? [] };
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
