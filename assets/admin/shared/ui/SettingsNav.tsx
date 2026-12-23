import { Button, SearchControl } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { addQueryArgs, getQueryArg } from '@wordpress/url';

import { SETTINGS_AREAS } from './settingsAreas';
import type { Tab } from './tab';

/** What the address calls the setting a search led to. */
const SETTING = 'setting';

/** What may hold a setting's name on a screen: its field's label, or the title of the part it is. */
const NAMES = 'h2, h3, legend, label, summary, .components-base-control__label';

/**
 * Brings a setting in view by its name, puts the cursor in its field and marks it for a moment.
 *
 * @param name The setting's name, as its screen shows it.
 * @return Whether it is on the screen.
 */
function showSetting( name: string ): boolean {
	const found = Array.from(
		document.querySelectorAll< HTMLElement >( NAMES )
	).find(
		( element ) =>
			element.closest( '.oc-settings__nav' ) === null &&
			element.textContent.trim() === name
	);
	if ( found === undefined ) {
		return false;
	}
	found.scrollIntoView( { block: 'center' } );
	if ( found instanceof HTMLLabelElement ) {
		found.control?.focus( { preventScroll: true } );
	}
	found.classList.add( 'oc-found' );
	setTimeout( () => found.classList.remove( 'oc-found' ), 2500 );
	return true;
}

/** Shows the setting the address names, once the screen has loaded it; gives up after ten seconds. */
function useSettingInAddress(): void {
	useEffect( () => {
		const name = getQueryArg( window.location.href, SETTING );
		if ( typeof name !== 'string' || showSetting( name ) ) {
			return undefined;
		}
		const waiting = new MutationObserver( () => {
			if ( showSetting( name ) ) {
				waiting.disconnect();
			}
		} );
		waiting.observe( document.body, { childList: true, subtree: true } );
		const late = setTimeout( () => waiting.disconnect(), 10000 );
		return () => {
			clearTimeout( late );
			waiting.disconnect();
		};
	}, [] );
}

interface Area {
	label: string;
	pages: { tab: Tab; finds: string[] }[];
}

/**
 * The settings' screens this user may open, by area; those no area names go in the last.
 *
 * @param tabs The screens.
 */
function areasOf( tabs: Tab[] ): Area[] {
	const named = SETTINGS_AREAS.flatMap( ( area ) =>
		area.pages.map( ( page ) => page.id )
	);
	return SETTINGS_AREAS.map( ( area, index ) => ( {
		label: area.label,
		pages: [
			...area.pages.flatMap( ( { id, finds } ) => {
				const tab = tabs.find( ( one ) => one.id === id );
				return tab === undefined ? [] : [ { tab, finds } ];
			} ),
			...( index === SETTINGS_AREAS.length - 1
				? tabs
						.filter( ( { id } ) => ! named.includes( id ) )
						.map( ( tab ) => ( { tab, finds: [] } ) )
				: [] ),
		],
	} ) ).filter( ( area ) => area.pages.length > 0 );
}

/**
 * The list of the settings' screens beside the one shown, and a search over the settings' names (design 88). On a
 * narrow window the list opens from a button that says where one is.
 *
 * @param props
 * @param props.tabs    The settings' screens this user may open.
 * @param props.current The id of the one shown.
 */
export function SettingsNav( {
	tabs,
	current,
}: {
	tabs: Tab[];
	current: string;
} ) {
	const [ search, setSearch ] = useState( '' );
	const [ open, setOpen ] = useState( false );
	useSettingInAddress();

	const words = search.toLowerCase().split( /\s+/ ).filter( Boolean );
	const matches = ( text: string ) =>
		words.every( ( word ) => text.toLowerCase().includes( word ) );
	const areas = areasOf( tabs );
	const found = areas
		.flatMap( ( area ) => area.pages )
		.map( ( { tab, finds } ) => ( {
			tab,
			names: finds.filter( matches ),
			itself: matches( tab.label ),
		} ) )
		.filter( ( { names, itself } ) => itself || names.length > 0 );
	const label = tabs.find( ( tab ) => tab.id === current )?.label ?? '';

	return (
		<nav
			className="oc-settings__nav"
			aria-label={ __( 'Settings', 'orillacart' ) }
		>
			<Button
				className="oc-settings__toggle"
				variant="secondary"
				aria-expanded={ open }
				onClick={ () => setOpen( ! open ) }
			>
				{ sprintf(
					/* translators: %s: the settings screen shown, such as Tax */
					__( 'All settings (now: %s)', 'orillacart' ),
					label
				) }
			</Button>
			<div
				className={
					open
						? 'oc-settings__list oc-settings__list--open'
						: 'oc-settings__list'
				}
			>
				<SearchControl
					__nextHasNoMarginBottom
					label={ __( 'Find a setting', 'orillacart' ) }
					placeholder={ __( 'Find a setting', 'orillacart' ) }
					value={ search }
					onChange={ setSearch }
				/>
				{ words.length === 0 &&
					areas.map( ( area ) => (
						<div key={ area.label } className="oc-settings__area">
							<h2>{ area.label }</h2>
							<ul>
								{ area.pages.map( ( { tab } ) => (
									<li key={ tab.id }>
										<a
											href={ tab.href }
											aria-current={
												tab.id === current
													? 'page'
													: undefined
											}
										>
											{ tab.label }
										</a>
									</li>
								) ) }
							</ul>
						</div>
					) ) }
				{ words.length > 0 &&
					found.map( ( { tab, names } ) => (
						<div key={ tab.id } className="oc-settings__area">
							<a className="oc-settings__page" href={ tab.href }>
								{ tab.label }
							</a>
							<ul>
								{ names.map( ( name ) => (
									<li key={ name }>
										<a
											href={ addQueryArgs( tab.href, {
												[ SETTING ]: name,
											} ) }
											onClick={ ( event ) => {
												if (
													tab.id === current &&
													showSetting( name )
												) {
													event.preventDefault();
													setOpen( false );
												}
											} }
										>
											{ name }
										</a>
									</li>
								) ) }
							</ul>
						</div>
					) ) }
				{ words.length > 0 && found.length === 0 && (
					<p className="oc-muted" role="status">
						{ __(
							'No setting has this name. Try another word, such as “stock” or “invoice”.',
							'orillacart'
						) }
					</p>
				) }
			</div>
		</nav>
	);
}
