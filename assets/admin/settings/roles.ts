import apiFetch from '@wordpress/api-fetch';

/** One of the shop's narrower staff roles (design 78): shipped, or the owner's own. */
export interface StaffRole {
	slug: string;
	name: string;
	/** The shop's rights it holds, looking included where it may change. */
	rights: string[];
	/** One the shop ships: it can be put back as shipped, never removed. */
	shipped: boolean;
	/** How many users have it. */
	holders: number;
}

interface Answer {
	roles: StaffRole[];
	rights: string[];
}

const PATH = '/orillacart/v1/staff-roles';

/** The staff roles' key in the page's cache (shared/query). */
export const staffRolesKey = [ 'staff-roles' ] as const;

export function fetchStaffRoles(): Promise< StaffRole[] > {
	return apiFetch< Answer >( { path: PATH } ).then(
		( answer ) => answer.roles
	);
}

/**
 * Makes a role of the owner's.
 *
 * @param name   What it is called on the Users screen.
 * @param rights The shop's rights it holds.
 */
export function addStaffRole(
	name: string,
	rights: string[]
): Promise< StaffRole[] > {
	return apiFetch< Answer >( {
		path: PATH,
		method: 'POST',
		data: { name, rights },
	} ).then( ( answer ) => answer.roles );
}

/**
 * Changes a role's name and rights: whoever has it, and every key held to it, follows at once.
 *
 * @param slug   The role.
 * @param name   Its name.
 * @param rights The shop's rights it holds from now on.
 */
export function changeStaffRole(
	slug: string,
	name: string,
	rights: string[]
): Promise< StaffRole[] > {
	return apiFetch< Answer >( {
		path: `${ PATH }/${ slug }`,
		method: 'PUT',
		data: { name, rights },
	} ).then( ( answer ) => answer.roles );
}

/**
 * Removes a role the owner made, once nobody has it.
 *
 * @param slug The role.
 */
export function removeStaffRole( slug: string ): Promise< StaffRole[] > {
	return apiFetch< Answer >( {
		path: `${ PATH }/${ slug }`,
		method: 'DELETE',
	} ).then( ( answer ) => answer.roles );
}

/**
 * Puts a shipped role back as shipped.
 *
 * @param slug The role.
 */
export function restoreStaffRole( slug: string ): Promise< StaffRole[] > {
	return apiFetch< Answer >( {
		path: `${ PATH }/${ slug }/restore`,
		method: 'POST',
	} ).then( ( answer ) => answer.roles );
}

/** How far a role goes in one area of the shop's work. */
export type Level = 'none' | 'look' | 'change';

/** An area of the shop's work, and the rights for looking at it and changing it, where it has each. */
export interface Area {
	id: string;
	look: string | null;
	change: string | null;
}

export const AREAS: Area[] = [
	{
		id: 'orders',
		look: 'orillacart_view_orders',
		change: 'orillacart_orders',
	},
	{ id: 'refunds', look: null, change: 'orillacart_refunds' },
	{
		id: 'customers',
		look: 'orillacart_view_customers',
		change: 'orillacart_customers',
	},
	{
		id: 'catalog',
		look: 'orillacart_view_catalog',
		change: 'orillacart_catalog',
	},
	{
		id: 'marketing',
		look: 'orillacart_view_marketing',
		change: 'orillacart_marketing',
	},
	{ id: 'reports', look: 'orillacart_view_reports', change: null },
	{
		id: 'settings',
		look: 'orillacart_view_settings',
		change: 'orillacart_settings',
	},
	{
		id: 'extensions',
		look: 'orillacart_view_extensions',
		change: 'orillacart_extensions',
	},
];

/**
 * How far the rights go in each area.
 *
 * @param rights The rights a role holds.
 */
export function levelsOf( rights: string[] ): Record< string, Level > {
	const levels: Record< string, Level > = {};
	for ( const area of AREAS ) {
		levels[ area.id ] = 'none';
		if ( area.change !== null && rights.includes( area.change ) ) {
			levels[ area.id ] = 'change';
		} else if ( area.look !== null && rights.includes( area.look ) ) {
			levels[ area.id ] = 'look';
		}
	}
	return levels;
}

/**
 * The rights that say so: one per area, the server adds looking to changing.
 *
 * @param levels How far the role goes in each area.
 */
export function rightsOf( levels: Record< string, Level > ): string[] {
	const rights: string[] = [];
	for ( const area of AREAS ) {
		const level = levels[ area.id ] ?? 'none';
		if ( level === 'change' && area.change !== null ) {
			rights.push( area.change );
		} else if ( level === 'look' && area.look !== null ) {
			rights.push( area.look );
		}
	}
	return rights;
}
