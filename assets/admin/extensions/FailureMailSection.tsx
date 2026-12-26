import { Button, CheckboxControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import { errorMessage } from '../shared/api';
import { remember, useServer } from '../shared/query';
import { may } from '../shared/rights';
import { Section } from '../shared/ui';
import { useForm } from '../shared/useForm';
import { extensionKeys, fetchFailureMail, saveFailureMail } from './api';

/**
 * The owner's choice whether the shop writes to them when an extension fails.
 *
 * @param props
 * @param props.onError Receives what went wrong.
 */
export function FailureMailSection( {
	onError,
}: {
	onError: ( message: string ) => void;
} ) {
	const kept = useServer( extensionKeys.failureMail, fetchFailureMail, {
		onError: ( e ) => onError( errorMessage( e ) ),
	} ).data;
	return kept ? <Choice send={ kept.send } onError={ onError } /> : null;
}

function Choice( {
	send,
	onError,
}: {
	send: boolean;
	onError: ( message: string ) => void;
} ) {
	const form = useForm(
		{ send },
		{ onError: ( e ) => onError( errorMessage( e ) ) }
	);
	const save = () =>
		void form
			.save( ( sent ) => saveFailureMail( sent.send ), {
				form: ( answered ) => answered,
				saved: __( 'Saved.', 'orillacart' ),
			} )
			.then( ( answered ) => {
				if ( answered ) {
					remember( extensionKeys.failureMail, () => answered );
				}
			} );
	const mayChange = may( 'orillacart_extensions' );
	return (
		<Section
			title={ __( 'When an extension fails', 'orillacart' ) }
			description={ __(
				'An extension that fails stays enabled. Home says that it failed, and its page says which of its functions did.',
				'orillacart'
			) }
		>
			<CheckboxControl
				__nextHasNoMarginBottom
				label={ __( 'Write to me', 'orillacart' ) }
				help={ __(
					'To the site’s administration email address, at most once a day for each extension.',
					'orillacart'
				) }
				checked={ form.draft.send }
				disabled={ ! mayChange }
				onChange={ ( value ) => form.edit( 'send', value ) }
			/>
			{ mayChange && (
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
			) }
		</Section>
	);
}
