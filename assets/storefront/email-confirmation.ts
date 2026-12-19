/**
 * The page the link that confirms a guest's email for ordering opens, on whatever device their mail is read: a
 * button confirms it, and the browser that asked places its order.
 */
import { api } from './api';
import { send } from './send';
import { clearErrors, failure, showMessage } from './dom';

/**
 * Binds the form.
 *
 * @param form The form, with data-orillacart-email-confirmation holding the link's token.
 */
export function bindEmailConfirmation( form: HTMLFormElement ): void {
	form.addEventListener( 'submit', async ( event ) => {
		event.preventDefault();
		clearErrors( form );
		// Confirmed, the form goes: its button stays off.
		const result = await send(
			form,
			() =>
				api< { message: string } >(
					'POST',
					'/checkout/email-confirmation',
					{ token: form.dataset.orillacartEmailConfirmation ?? '' }
				),
			{ leaves: ( answer ) => answer.ok }
		);
		if ( result === null ) {
			return;
		}
		if ( ! result.ok ) {
			showMessage( form, failure( result, result.violations ), 'error' );
			return;
		}
		const done = form.parentElement?.querySelector< HTMLElement >(
			'[data-orillacart-email-confirmed]'
		);
		form.hidden = true;
		if ( done ) {
			done.hidden = false;
			done.focus();
		}
	} );
}
