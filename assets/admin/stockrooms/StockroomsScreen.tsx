import {
	Button,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	Flex,
	FlexItem,
	Notice,
	SelectControl,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { FormEvent } from 'react';

import {
	deleteStockroom,
	fetchStockrooms,
	saveStockroom,
	STOCKROOMS,
	type Stockroom,
	type StockroomInput,
} from '../inventory/api';
import { errorMessage } from '../shared/api';
import { remember, useServer } from '../shared/query';
import { differs, useUnsavedChanges } from '../shared/useUnsavedChanges';
import { Page, Skeleton } from '../shared/ui';

type Message = { status: 'success' | 'error'; text: string } | null;

const EMPTY: StockroomInput = {
	name: '',
	description: '',
	min_delivery_days: 0,
	max_delivery_days: 0,
	delivery_unit: 'days',
	active: true,
	low_stock_threshold: null,
};

/**
 * What a stockroom's form edits of it, for comparing a draft with what is saved.
 *
 * @param stockroom The stockroom, or a draft of one.
 */
const editable = ( stockroom: StockroomInput ): StockroomInput =>
	Object.fromEntries(
		( Object.keys( EMPTY ) as ( keyof StockroomInput )[] ).map( ( key ) => [
			key,
			stockroom[ key ],
		] )
	) as StockroomInput;

/**
 * The Shop → Stockrooms screen: the places the shop keeps stock and ships from.
 */
export function StockroomsScreen() {
	const [ message, setMessage ] = useState< Message >( null );

	const fail = ( error: unknown ) =>
		setMessage( { status: 'error', text: errorMessage( error ) } );

	const stockrooms =
		useServer( STOCKROOMS, fetchStockrooms, { onError: fail } ).data ??
		null;
	const setStockrooms = ( next: Stockroom[] ) => remember( STOCKROOMS, next );

	if ( stockrooms === null ) {
		return (
			<Page title={ __( 'Stockrooms', 'orillacart' ) }>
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

	const replace = ( saved: Stockroom ) =>
		setStockrooms(
			[
				...stockrooms.filter( ( current ) => current.id !== saved.id ),
				saved,
			].sort( ( a, b ) => a.name.localeCompare( b.name ) )
		);

	return (
		<Page
			title={ __( 'Stockrooms', 'orillacart' ) }
			description={ __(
				'Orders take stock from the active stockroom that delivers fastest first. Stock in inactive stockrooms is not sold. All stockrooms must be in the country the shop’s settings say goods are sent from.',
				'orillacart'
			) }
		>
			{ message !== null && (
				<Notice
					status={ message.status }
					onRemove={ () => setMessage( null ) }
				>
					{ message.text }
				</Notice>
			) }
			{ stockrooms.map( ( stockroom ) => (
				<StockroomCard
					key={ stockroom.id }
					stockroom={ stockroom }
					onSaved={ ( saved ) => {
						replace( saved );
						setMessage( {
							status: 'success',
							text: __( 'Stockroom saved.', 'orillacart' ),
						} );
					} }
					onDeleted={ () =>
						setStockrooms(
							stockrooms.filter(
								( current ) => current.id !== stockroom.id
							)
						)
					}
					onError={ fail }
				/>
			) ) }
			<StockroomCard
				key={ `new-${ stockrooms.length }` }
				stockroom={ null }
				onSaved={ ( saved ) => {
					replace( saved );
					setMessage( {
						status: 'success',
						text: __( 'Stockroom added.', 'orillacart' ),
					} );
				} }
				onDeleted={ () => undefined }
				onError={ fail }
			/>
		</Page>
	);
}

interface StockroomCardProps {
	/** Null for the form that adds a stockroom. */
	stockroom: Stockroom | null;
	onSaved: ( stockroom: Stockroom ) => void;
	onDeleted: () => void;
	onError: ( error: unknown ) => void;
}

function StockroomCard( {
	stockroom,
	onSaved,
	onDeleted,
	onError,
}: StockroomCardProps ) {
	const [ draft, setDraft ] = useState< StockroomInput >(
		stockroom ?? EMPTY
	);
	const [ confirming, setConfirming ] = useState( false );
	// A draft not saved keeps the page from being left without asking; a saved one is the stockroom's copy.
	useUnsavedChanges(
		differs( editable( draft ), editable( stockroom ?? EMPTY ) )
	);
	const days = ( value: string ) =>
		Math.max( 0, Number.parseInt( value, 10 ) || 0 );
	const perUnit = draft.delivery_unit === 'weeks' ? 7 : 1;

	const submit = ( event: FormEvent ) => {
		event.preventDefault();
		saveStockroom( stockroom?.id ?? null, draft )
			.then( onSaved )
			.catch( onError );
	};

	return (
		<Card className="orillacart-card">
			<CardHeader>
				<h2>
					{ stockroom?.name ?? __( 'Add a stockroom', 'orillacart' ) }
				</h2>
				{ stockroom !== null &&
					( confirming ? (
						<Flex justify="flex-end" expanded={ false }>
							<Button
								variant="primary"
								isDestructive
								onClick={ () =>
									deleteStockroom( stockroom.id )
										.then( onDeleted )
										.catch( onError )
								}
							>
								{ __(
									'Delete the stockroom and its stock',
									'orillacart'
								) }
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
							{ __( 'Delete stockroom', 'orillacart' ) }
						</Button>
					) ) }
			</CardHeader>
			<CardBody>
				<form onSubmit={ submit }>
					<TextControl
						__next40pxDefaultSize
						label={ __( 'Name', 'orillacart' ) }
						value={ draft.name }
						onChange={ ( name ) => setDraft( { ...draft, name } ) }
					/>
					<Flex align="flex-end">
						<FlexItem>
							<SelectControl
								__next40pxDefaultSize
								label={ __( 'Delivery time in', 'orillacart' ) }
								value={ draft.delivery_unit }
								options={ [
									{
										label: __( 'Days', 'orillacart' ),
										value: 'days',
									},
									{
										label: __( 'Weeks', 'orillacart' ),
										value: 'weeks',
									},
								] }
								onChange={ ( unit ) => {
									const weeks = unit === 'weeks';
									// Times in weeks are whole weeks: round up to the next one.
									const round = ( value: number ) =>
										weeks
											? Math.ceil( value / 7 ) * 7
											: value;
									setDraft( {
										...draft,
										delivery_unit: weeks ? 'weeks' : 'days',
										min_delivery_days: round(
											draft.min_delivery_days
										),
										max_delivery_days: round(
											draft.max_delivery_days
										),
									} );
								} }
							/>
						</FlexItem>
						{ (
							[
								[
									'min_delivery_days',
									__( 'At least', 'orillacart' ),
								],
								[
									'max_delivery_days',
									__( 'At most', 'orillacart' ),
								],
							] as const
						 ).map( ( [ field, label ] ) => (
							<FlexItem isBlock key={ field }>
								<TextControl
									__next40pxDefaultSize
									type="number"
									min={ 0 }
									label={ label }
									value={ String( draft[ field ] / perUnit ) }
									onChange={ ( value ) =>
										setDraft( {
											...draft,
											[ field ]: days( value ) * perUnit,
										} )
									}
								/>
							</FlexItem>
						) ) }
					</Flex>
					<TextareaControl
						label={ __( 'Description', 'orillacart' ) }
						value={ draft.description }
						onChange={ ( description ) =>
							setDraft( { ...draft, description } )
						}
					/>
					<TextControl
						__next40pxDefaultSize
						type="number"
						min={ 0 }
						label={ __( 'Low stock at', 'orillacart' ) }
						help={ __(
							'Empty for the shop’s setting. A product can say otherwise.',
							'orillacart'
						) }
						value={ draft.low_stock_threshold ?? '' }
						onChange={ ( value ) =>
							setDraft( {
								...draft,
								low_stock_threshold:
									value === '' ? null : Number( value ),
							} )
						}
					/>
					<CheckboxControl
						label={ __( 'Active', 'orillacart' ) }
						checked={ draft.active }
						onChange={ ( active ) =>
							setDraft( { ...draft, active } )
						}
					/>
					<Button
						variant="primary"
						type="submit"
						disabled={ draft.name.trim() === '' }
					>
						{ stockroom === null
							? __( 'Add stockroom', 'orillacart' )
							: sprintf(
									/* translators: %s: what is saved: a payment method, a carrier or a stockroom */
									__( 'Save %s', 'orillacart' ),
									stockroom.name
								) }
					</Button>
				</form>
			</CardBody>
		</Card>
	);
}
