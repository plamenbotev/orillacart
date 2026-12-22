import { Button, Modal, Notice, SelectControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { errorMessage } from '../shared/api';
import { remember, useServer } from '../shared/query';
import { useOtherLanguages } from '../shared/Translations';
import { Section, Skeleton } from '../shared/ui';
import { useLeaveGuard } from '../shared/useLeaveGuard';
import { WordsForm } from '../shared/WordsForm';
import {
	fetchHeldThings,
	fetchHeldWords,
	fetchWordHolders,
	heldWordKeys,
	saveHeldWords,
	type HeldThing,
} from './heldWords';

/**
 * One thing's words, in a dialog.
 *
 * @param props
 * @param props.holder  The kind of thing.
 * @param props.thing   The thing.
 * @param props.onClose Closes the dialog.
 */
function WordsModal( {
	holder,
	thing,
	onClose,
}: {
	holder: string;
	thing: HeldThing;
	onClose: () => void;
} ) {
	const [ error, setError ] = useState< string | null >( null );
	// Closing with changes not saved asks first.
	const [ leaving, guard, , scope ] = useLeaveGuard();
	const key = heldWordKeys.words( holder, thing.id );
	const words = useServer( key, () => fetchHeldWords( holder, thing.id ), {
		onError: ( e ) => setError( errorMessage( e ) ),
	} );
	return (
		<Modal
			title={ sprintf(
				/* translators: %s: what a plugin's thing is called, such as the name of a service */
				__( 'Translate %s', 'orillacart' ),
				thing.title
			) }
			onRequestClose={ () => guard( onClose ) }
		>
			{ leaving }
			{ error !== null && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ words.loading && <Skeleton /> }
			{ words.data !== undefined && (
				<WordsForm
					shown={ words.data }
					save={ ( sent ) => {
						setError( null );
						return saveHeldWords( holder, thing.id, sent );
					} }
					onSaved={ ( answer ) => remember( key, answer ) }
					onError={ setError }
					note={ ( word ) => (
						<p className="oc-muted">{ word.label }</p>
					) }
					multiline={ ( word ) => word.multiline }
					scope={ scope }
				/>
			) }
		</Modal>
	);
}

/**
 * The words of other plugins' own things (a bookings plugin's services) in the site's other languages. Nothing on a
 * site in one language, or where no plugin has such words.
 */
export function PluginWordsSection() {
	const [ error, setError ] = useState< string | null >( null );
	const [ chosen, setChosen ] = useState< string | null >( null );
	// The page shown, and those before it to go back to.
	const [ pages, setPages ] = useState< number[] >( [ 0 ] );
	const [ open, setOpen ] = useState< HeldThing | null >( null );
	const fail = ( failure: unknown ) => setError( errorMessage( failure ) );
	const several = useOtherLanguages().length > 0;
	const holders =
		useServer( heldWordKeys.holders, fetchWordHolders, {
			enabled: several,
			onError: fail,
		} ).data ?? [];
	const holder = chosen ?? holders[ 0 ]?.name ?? '';
	const after = pages[ pages.length - 1 ] ?? 0;
	const page = useServer(
		heldWordKeys.things( holder, after ),
		() => fetchHeldThings( holder, after ),
		{ enabled: holder !== '', onError: fail }
	).data;

	if ( holders.length === 0 && error === null ) {
		return null;
	}
	const next = page?.next ?? null;
	return (
		<Section
			title={ __( 'Words of plugins', 'orillacart' ) }
			description={ __(
				'What other plugins keep words for, such as the services of a bookings plugin, in the site’s other languages. A word left empty shows as written.',
				'orillacart'
			) }
		>
			{ error !== null && (
				<Notice status="error" onRemove={ () => setError( null ) }>
					{ error }
				</Notice>
			) }
			{ holders.length > 1 && (
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Words of', 'orillacart' ) }
					value={ holder }
					options={ holders.map( ( one ) => ( {
						label: one.label,
						value: one.name,
					} ) ) }
					onChange={ ( value ) => {
						setChosen( value );
						setPages( [ 0 ] );
					} }
				/>
			) }
			{ page?.things.length === 0 && next === null && (
				<p>{ __( 'Nothing to translate yet.', 'orillacart' ) }</p>
			) }
			<ul>
				{ ( page?.things ?? [] ).map( ( thing ) => (
					<li key={ thing.id }>
						<Button
							variant="link"
							onClick={ () => setOpen( thing ) }
						>
							{ thing.title }
						</Button>
					</li>
				) ) }
			</ul>
			{ ( pages.length > 1 || next !== null ) && (
				<div className="oc-actions">
					<Button
						variant="secondary"
						disabled={ pages.length === 1 }
						onClick={ () => setPages( pages.slice( 0, -1 ) ) }
					>
						{ __( 'Previous', 'orillacart' ) }
					</Button>
					<Button
						variant="secondary"
						disabled={ next === null }
						onClick={ () =>
							next !== null && setPages( [ ...pages, next ] )
						}
					>
						{ __( 'Next', 'orillacart' ) }
					</Button>
				</div>
			) }
			{ open !== null && (
				<WordsModal
					holder={ holder }
					thing={ open }
					onClose={ () => setOpen( null ) }
				/>
			) }
		</Section>
	);
}
