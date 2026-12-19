import {
	Button,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	Flex,
	Notice,
	TextControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { FormEvent } from 'react';

import { AttributesEditor } from '../catalog/AttributesEditor';
import {
	deleteAttributeSet,
	fetchAttributeSets,
	saveAttributeSet,
	toAttributeInput,
	type AttributeSet,
	type AttributeSetInput,
} from '../catalog/api';
import { errorMessage } from '../shared/api';
import { remember, useServer } from '../shared/query';
import { useLeaveGuard } from '../shared/useLeaveGuard';
import { useUnsavedChanges } from '../shared/useUnsavedChanges';
import { Page, Skeleton } from '../shared/ui';

type Message = { status: 'success' | 'error'; text: string } | null;

const NEW = 'new';
const SETS = [ 'catalog', 'attribute-sets' ];

/**
 * The Shop → Attribute sets screen: attributes that several products share.
 */
export function AttributeSetsScreen() {
	const [ message, setMessage ] = useState< Message >( null );
	const fail = ( error: unknown ) => {
		setMessage( { status: 'error', text: errorMessage( error ) } );
	};
	const sets =
		useServer( SETS, fetchAttributeSets, { onError: fail } ).data ?? null;
	const setSets = ( next: AttributeSet[] ) => remember( SETS, next );
	// Undefined until the owner chooses: the first set, once they are loaded.
	const [ chosen, setSelectedNow ] = useState<
		number | typeof NEW | null | undefined
	>( undefined );
	const selected = chosen === undefined ? ( sets?.[ 0 ]?.id ?? NEW ) : chosen;
	const [ leaving, guard, Guarded ] = useLeaveGuard();
	// Another row, or none, only once unsaved changes are let go; the row open stays as it is.
	const setSelected = ( next: Parameters< typeof setSelectedNow >[ 0 ] ) =>
		next !== selected && guard( () => setSelectedNow( next ) );

	if ( sets === null ) {
		return (
			<Page title={ __( 'Attribute sets', 'orillacart' ) }>
				{ message !== null ? (
					<Notice status={ message.status } isDismissible={ false }>
						{ message.text }
					</Notice>
				) : (
					<Skeleton lines={ 3 } widths={ [ '60%', '90%', '40%' ] } />
				) }
			</Page>
		);
	}

	const set = sets.find( ( candidate ) => candidate.id === selected );

	return (
		<Page
			title={ __( 'Attribute sets', 'orillacart' ) }
			description={ __(
				'Attributes that several products share, such as size for clothing. A product offers the attributes of the sets you choose for it, while they are active.',
				'orillacart'
			) }
		>
			{ leaving }
			{ message !== null && (
				<Notice
					status={ message.status }
					onRemove={ () => setMessage( null ) }
				>
					{ message.text }
				</Notice>
			) }
			<Flex wrap justify="flex-start">
				{ sets.map( ( candidate ) => (
					<Button
						key={ candidate.id }
						variant={
							candidate.id === selected ? 'primary' : 'secondary'
						}
						onClick={ () => setSelected( candidate.id ) }
					>
						{ candidate.name }
					</Button>
				) ) }
				<Button
					variant={ selected === NEW ? 'primary' : 'secondary' }
					onClick={ () => setSelected( NEW ) }
				>
					{ __( 'New set', 'orillacart' ) }
				</Button>
			</Flex>
			{ ( set !== undefined || selected === NEW ) && (
				<Guarded>
					<SetCard
						key={ set?.id ?? NEW }
						set={ set ?? null }
						onSaved={ ( saved ) => {
							setSets( [
								...sets.filter(
									( candidate ) => candidate.id !== saved.id
								),
								saved,
							] );
							setSelectedNow( saved.id );
							setMessage( {
								status: 'success',
								text: __(
									'Attribute set saved.',
									'orillacart'
								),
							} );
						} }
						onDeleted={ ( id ) => {
							const rest = sets.filter(
								( candidate ) => candidate.id !== id
							);
							setSets( rest );
							setSelectedNow( rest[ 0 ]?.id ?? NEW );
							setMessage( null );
						} }
						onError={ fail }
					/>
				</Guarded>
			) }
		</Page>
	);
}

interface SetCardProps {
	/** Null for a set not created yet. */
	set: AttributeSet | null;
	onSaved: ( set: AttributeSet ) => void;
	onDeleted: ( id: number ) => void;
	onError: ( error: unknown ) => void;
}

function SetCard( { set, onSaved, onDeleted, onError }: SetCardProps ) {
	const [ draft, setDraftNow ] = useState< AttributeSetInput >( {
		name: set?.name ?? '',
		active: set?.active ?? true,
		attributes: ( set?.attributes ?? [] ).map( toAttributeInput ),
	} );
	// Changed since it opened or was last saved.
	const [ touched, setTouched ] = useState( false );
	useUnsavedChanges( touched );
	const setDraft = ( next: Parameters< typeof setDraftNow >[ 0 ] ) => {
		setDraftNow( next );
		setTouched( true );
	};
	const [ saving, setSaving ] = useState( false );
	const [ confirming, setConfirming ] = useState( false );

	const submit = ( event: FormEvent ) => {
		event.preventDefault();
		setSaving( true );
		saveAttributeSet( set?.id ?? null, draft )
			.then( ( saved ) => {
				setTouched( false );
				onSaved( saved );
			} )
			.catch( onError )
			.finally( () => setSaving( false ) );
	};

	return (
		<Card className="orillacart-card">
			<CardHeader>
				<h2>
					{ set?.name ?? __( 'New attribute set', 'orillacart' ) }
				</h2>
				{ set !== null &&
					( confirming ? (
						<Flex justify="flex-end" expanded={ false }>
							<Button
								variant="primary"
								isDestructive
								onClick={ () =>
									deleteAttributeSet( set.id )
										.then( () => onDeleted( set.id ) )
										.catch( onError )
								}
							>
								{ __( 'Delete the set', 'orillacart' ) }
							</Button>
							<Button
								variant="tertiary"
								onClick={ () => setConfirming( false ) }
							>
								{ __( 'Keep it', 'orillacart' ) }
							</Button>
						</Flex>
					) : (
						<Button
							variant="secondary"
							isDestructive
							onClick={ () => setConfirming( true ) }
						>
							{ __( 'Delete set', 'orillacart' ) }
						</Button>
					) ) }
			</CardHeader>
			<CardBody>
				<form onSubmit={ submit }>
					<TextControl
						__next40pxDefaultSize
						label={ __( 'Set name', 'orillacart' ) }
						value={ draft.name }
						onChange={ ( name ) => setDraft( { ...draft, name } ) }
					/>
					<CheckboxControl
						label={ __( 'Active', 'orillacart' ) }
						help={ __(
							'Products offer the attributes of active sets only.',
							'orillacart'
						) }
						checked={ draft.active }
						onChange={ ( active ) =>
							setDraft( { ...draft, active } )
						}
					/>
					<AttributesEditor
						attributes={ draft.attributes }
						onChange={ ( attributes ) =>
							setDraft( { ...draft, attributes } )
						}
					/>
					<Button
						variant="primary"
						type="submit"
						isBusy={ saving }
						disabled={ saving || draft.name.trim() === '' }
					>
						{ __( 'Save attribute set', 'orillacart' ) }
					</Button>
				</form>
			</CardBody>
		</Card>
	);
}
