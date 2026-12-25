import { Button, SelectControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import { errorMessage } from '../shared/api';
import { remember, useServer } from '../shared/query';
import { Section } from '../shared/ui';
import { useForm } from '../shared/useForm';
import {
	extensionKeys,
	fetchShopperValues,
	saveShopperValues,
	type ShopperValues,
} from './api';

const CHOICES: { value: ShopperValues; label: string }[] = [
	{
		value: 'agreed',
		label: __(
			'Once the visitor agreed in the cookie notice',
			'orillacart'
		),
	},
	{ value: 'always', label: __( 'Always', 'orillacart' ) },
	{ value: 'never', label: __( 'Never', 'orillacart' ) },
];

/**
 * The owner's choice of what extensions keep in shoppers' browsers, for the whole shop.
 *
 * @param props
 * @param props.onError Receives what went wrong.
 */
export function ShopperValuesSection( {
	onError,
}: {
	onError: ( message: string ) => void;
} ) {
	const kept = useServer( extensionKeys.shopperValues, fetchShopperValues, {
		onError: ( e ) => onError( errorMessage( e ) ),
	} ).data;
	return kept ? <Choice keep={ kept.keep } onError={ onError } /> : null;
}

function Choice( {
	keep,
	onError,
}: {
	keep: ShopperValues;
	onError: ( message: string ) => void;
} ) {
	const form = useForm(
		{ keep },
		{ onError: ( e ) => onError( errorMessage( e ) ) }
	);
	const save = () =>
		void form
			.save( ( sent ) => saveShopperValues( sent.keep ), {
				form: ( answered ) => answered,
				saved: __( 'Saved.', 'orillacart' ),
			} )
			.then( ( answered ) => {
				if ( answered ) {
					remember( extensionKeys.shopperValues, () => answered );
				}
			} );
	return (
		<Section
			title={ __( 'In your visitors’ browsers', 'orillacart' ) }
			description={ __(
				'An extension you let do so keeps a few small values in the browser, such as a size chosen. Nothing is kept on the checkout. Mention it in your privacy policy.',
				'orillacart'
			) }
		>
			<SelectControl
				__next40pxDefaultSize
				label={ __( 'Keep them', 'orillacart' ) }
				help={
					form.draft.keep === 'agreed'
						? __(
								'This needs a cookie notice that works with WordPress’s Consent API and says yes to preferences. Without one, nothing is kept.',
								'orillacart'
							)
						: undefined
				}
				value={ form.draft.keep }
				options={ CHOICES }
				onChange={ ( value ) => form.edit( 'keep', value ) }
			/>
			<div className="oc-actions">
				<Button
					variant="primary"
					onClick={ save }
					isBusy={ form.busy }
					disabled={ form.busy || ! form.dirty }
				>
					{ __( 'Save', 'orillacart' ) }
				</Button>
			</div>
		</Section>
	);
}
