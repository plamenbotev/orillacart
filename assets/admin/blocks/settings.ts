/**
 * What an extension's editing screen may read and set of its block (design 83): the settings the block declares, each
 * of its kind. The server reads them again as they are shown (AddOnSiteBlocks) and has the last word on what a
 * picture, a product or an address is; here nothing of another kind or size gets into the post.
 */
type Kind =
	| 'text'
	| 'number'
	| 'boolean'
	| 'choice'
	| 'image'
	| 'link'
	| 'color'
	| 'product'
	| 'category'
	| 'rich_text'
	| 'list';

export interface SiteBlockSetting {
	key: string;
	label: string;
	type: Kind;
	help: string;
	choices: Record< string, string >;
	fields?: SiteBlockSetting[];
}

type Values = Record< string, unknown >;

const MOST_TEXT = 2000;
const MOST_RICH_TEXT = 20000;
const MOST_ITEMS = 50;

function checked( setting: SiteBlockSetting, value: unknown ): unknown {
	switch ( setting.type ) {
		case 'boolean':
			return typeof value === 'boolean' ? value : undefined;
		case 'number':
			return typeof value === 'number' && Number.isFinite( value )
				? value
				: undefined;
		case 'image':
		case 'product':
		case 'category':
			return Number.isSafeInteger( value ) && Number( value ) > 0
				? value
				: undefined;
		case 'choice':
			return typeof value === 'string' &&
				Object.hasOwn( setting.choices, value )
				? value
				: undefined;
		case 'color':
			return typeof value === 'string' &&
				/^#(?:[0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i.test( value )
				? value
				: undefined;
		case 'list':
			return Array.isArray( value )
				? value
						.slice( 0, MOST_ITEMS )
						.map( ( item ) =>
							settingsOf( setting.fields ?? [], item )
						)
				: undefined;
		case 'text':
		case 'link':
			return typeof value === 'string'
				? value.slice( 0, MOST_TEXT )
				: undefined;
		case 'rich_text':
			return typeof value === 'string'
				? value.slice( 0, MOST_RICH_TEXT )
				: undefined;
	}
}

/**
 * The settings of a block's attributes, and no more: WordPress keeps its own there too.
 *
 * @param settings What the block declares.
 * @param values   What it holds.
 */
export function settingsOf(
	settings: SiteBlockSetting[],
	values: unknown
): Values {
	const held = ( values ?? {} ) as Values;
	return Object.fromEntries(
		settings.flatMap( ( setting ) => {
			const value = Object.hasOwn( held, setting.key )
				? checked( setting, held[ setting.key ] )
				: undefined;
			return value === undefined ? [] : [ [ setting.key, value ] ];
		} )
	);
}

/**
 * What an editing screen asks to set: a setting given as null or undefined is taken away, one that is not of its
 * kind changes nothing.
 *
 * @param settings What the block declares.
 * @param next     What was asked.
 */
export function toSet( settings: SiteBlockSetting[], next: Values ): Values {
	const cleared = settings
		.filter(
			( { key } ) =>
				Object.hasOwn( next, key ) && ( next[ key ] ?? null ) === null
		)
		.map( ( { key } ) => [ key, undefined ] );
	return {
		...settingsOf( settings, next ),
		...Object.fromEntries( cleared ),
	};
}
