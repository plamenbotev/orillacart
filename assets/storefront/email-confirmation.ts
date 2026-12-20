/**
 * The page the link that confirms a guest's email for ordering opens, on whatever device their mail is read: a
 * button confirms it, and the browser that asked places its order.
 */
import { api } from './api';
import { bindSubmit } from './submit';

/**
 * Binds the form.
 *
 * @param form The form, with data-orillacart-email-confirmation holding the link's token.
 */
export function bindEmailConfirmation( form: HTMLFormElement ): void {
	bindSubmit(
		form,
		() =>
			api< { message: string } >(
				'POST',
				'/checkout/email-confirmation',
				{ token: form.dataset.orillacartEmailConfirmation ?? '' }
			),
		() => {
			const done = form.parentElement?.querySelector< HTMLElement >(
				'[data-orillacart-email-confirmed]'
			);
			form.hidden = true;
			if ( done ) {
				done.hidden = false;
				done.focus();
			}
		},
		// Confirmed, the form goes: its button stays off.
		{ leaves: ( answer ) => answer.ok }
	);
}
