import { Notice, SelectControl } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import type { ProductInput } from '../catalog/api';
import {
	fetchMakers,
	fetchSafety,
	type Maker,
	makerKeys,
	type ProductSafety,
} from '../makers/api';
import { useServer } from '../shared/query';

const NO_MAKERS: Maker[] = [];

type SafetyFields = Pick<
	ProductInput,
	'maker_id' | 'responsible_id' | 'safety_exemption'
>;

/**
 * Who made the product and who answers for it in the EU, or why the EU's product safety rules do not cover it; with
 * what the saved product still lacks.
 *
 * @param props
 * @param props.productId The product's id.
 * @param props.savedAt   When the product was last saved: its safety details are read again after a save.
 * @param props.fields    The details as edited.
 * @param props.onChange  Receives the fields changed.
 * @param props.onError   Hears what could not be read.
 */
export function SafetySection( {
	productId,
	savedAt,
	fields,
	onChange,
	onError,
}: {
	productId: number;
	savedAt: string | null;
	fields: SafetyFields;
	onChange: ( fields: Partial< SafetyFields > ) => void;
	onError: ( error: unknown ) => void;
} ) {
	const makers =
		useServer( makerKeys.makers, fetchMakers, { onError } ).data ??
		NO_MAKERS;
	const safety = useServer(
		[ ...makerKeys.safety( productId ), savedAt ],
		() => fetchSafety( productId ),
		{ onError }
	).data;
	const choice = ( value: string ) =>
		value === '' ? null : Number( value );
	const options = ( some: Maker[] ) =>
		some.map( ( maker ) => ( {
			value: String( maker.id ),
			label: maker.name,
		} ) );

	return (
		<>
			{ safety !== undefined && safety.lacks.length > 0 && (
				<Notice status="warning" isDismissible={ false }>
					<p>
						{ __(
							'As saved, the product lacks what the EU asks every offer to show:',
							'orillacart'
						) }
					</p>
					<ul>
						{ safety.lacks.map( ( lack ) => (
							<li key={ lack }>{ lack }</li>
						) ) }
					</ul>
				</Notice>
			) }
			<SelectControl
				__next40pxDefaultSize
				label={ __( 'Maker', 'orillacart' ) }
				help={ __(
					'The companies are kept under Products → Makers. The product’s page shows the maker’s name, address and email.',
					'orillacart'
				) }
				value={ String( fields.maker_id ?? '' ) }
				options={ [
					{ value: '', label: inherited( safety ) },
					...options( makers ),
				] }
				onChange={ ( value ) =>
					onChange( { maker_id: choice( value ) } )
				}
			/>
			<SelectControl
				__next40pxDefaultSize
				label={ __( 'Responsible person in the EU', 'orillacart' ) }
				help={ __(
					'Only when it is not the one its maker names, such as another importer.',
					'orillacart'
				) }
				value={ String( fields.responsible_id ?? '' ) }
				options={ [
					{
						value: '',
						label: __( 'As its maker says', 'orillacart' ),
					},
					...options( makers.filter( ( maker ) => maker.in_eu ) ),
				] }
				onChange={ ( value ) =>
					onChange( { responsible_id: choice( value ) } )
				}
			/>
			<SelectControl
				__next40pxDefaultSize
				label={ __( 'EU product safety rules', 'orillacart' ) }
				help={ __(
					'They cover nearly everything sold to consumers, used goods too. Food, medicine and the others here have rules of their own.',
					'orillacart'
				) }
				value={ fields.safety_exemption ?? '' }
				options={ [
					{ value: '', label: __( 'Cover it', 'orillacart' ) },
					...( safety?.exemptions ?? [] ).map(
						( { value, label } ) => ( {
							value,
							label: sprintf(
								/* translators: %s: why, such as "Food" */
								__( 'Do not cover it: %s', 'orillacart' ),
								label
							),
						} )
					),
				] }
				onChange={ ( value ) =>
					onChange( {
						safety_exemption: value === '' ? null : value,
					} )
				}
			/>
		</>
	);
}

/**
 * The maker the product has while it names none itself.
 *
 * @param safety The product's safety details as saved, once loaded.
 */
function inherited( safety: ProductSafety | undefined ): string {
	const maker = safety?.maker ?? '';
	switch ( safety?.from ) {
		case 'brand':
			/* translators: %s: the maker's name */
			return sprintf( __( 'Its brand’s: %s', 'orillacart' ), maker );
		case 'category':
			/* translators: %s: the maker's name */
			return sprintf( __( 'Its category’s: %s', 'orillacart' ), maker );
		case 'shop':
			/* translators: %s: the maker's name */
			return sprintf( __( 'The shop’s: %s', 'orillacart' ), maker );
		default:
			return __( 'Its brand’s or category’s', 'orillacart' );
	}
}
