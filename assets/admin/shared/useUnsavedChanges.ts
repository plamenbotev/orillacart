import { createContext, useContext, useEffect } from '@wordpress/element';

/**
 * The parts of the screen leave guards look after (useLeaveGuard), the outermost first: the forms inside register
 * there, so a guard asks only about what it would close, not about another form that stays open. A part inside
 * another is in both: closing one card asks about that card, leaving the screen about every card.
 */
export const UnsavedScope = createContext< readonly symbol[] >( [] );

/** The forms on the page that have changes not saved, each with the guards' parts it is in. */
const unsaved = new Map< symbol, readonly symbol[] >();

/**
 * While a form has changes not saved, leaving the page (a link, closing the tab, reloading) asks first, as the
 * block editor does for posts; and the screen's own Close, or opening another row, asks too, for a form inside
 * that guard's part (useLeaveGuard).
 *
 * @param dirty Whether the form differs from what is saved.
 * @param scope The guard's part, for a form not rendered inside it; the part around it otherwise.
 */
export function useUnsavedChanges( dirty: boolean, scope?: symbol ): void {
	const around = useContext( UnsavedScope );
	useEffect( () => {
		if ( ! dirty ) {
			return undefined;
		}
		const form = Symbol( 'unsaved form' );
		unsaved.set( form, scope === undefined ? around : [ scope ] );
		const warn = ( event: BeforeUnloadEvent ) => {
			event.preventDefault();
			// Older browsers show the prompt only for a returnValue.
			event.returnValue = '';
		};
		window.addEventListener( 'beforeunload', warn );
		return () => {
			unsaved.delete( form );
			window.removeEventListener( 'beforeunload', warn );
		};
	}, [ dirty, around, scope ] );
}

/**
 * Whether a form has changes not saved: in the guard's part, or anywhere on the page.
 *
 * @param scope The guard's part; any form when not given.
 */
export const hasUnsavedChanges = ( scope?: symbol ): boolean =>
	scope === undefined
		? unsaved.size > 0
		: Array.from( unsaved.values() ).some( ( parts ) =>
				parts.includes( scope )
			);

/** A decimal as the shop saves it or the owner types it: "2.5", "2.50", "-3", "4.". */
const DECIMAL = /^\s*-?\d+(?:\.\d*)?\s*$/;

/**
 * Whether two forms' values differ, by what they hold. The fields named as decimals compare as numbers, at any
 * depth ("2.5" typed is "2.50" saved); an empty one stays apart from 0.
 *
 * @param a        One form's values.
 * @param b        The other's.
 * @param decimals The keys whose string values are decimals.
 */
export const differs = (
	a: unknown,
	b: unknown,
	decimals: readonly string[] = []
): boolean => {
	const replacer =
		decimals.length === 0
			? undefined
			: ( key: string, value: unknown ) =>
					decimals.includes( key ) &&
					typeof value === 'string' &&
					DECIMAL.test( value )
						? String( Number( value ) )
						: value;
	return JSON.stringify( a, replacer ) !== JSON.stringify( b, replacer );
};
