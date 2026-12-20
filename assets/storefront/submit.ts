/**
 * A storefront form sent to the shop (PLAN 1208): the one owner of what every such form does around its own
 * request. Its old errors go, it is sent through send() (locked while it runs), and then either its own success
 * step runs, or each refusal shows beside its field and the message says what is left.
 */
import type { ApiResult } from './api';
import { clearErrors, failure, showErrors, showMessage } from './dom';
import { send, type SendOptions } from './send';

export interface SubmitOptions< T > extends SendOptions< ApiResult< T > > {
	/**
	 * The form's name of a field the API names, where they differ: "email" is the form's "register.email".
	 */
	field?: ( name: string ) => string;
}

/**
 * Sends the form on submit.
 *
 * @param form    The form.
 * @param request Makes the request; resolves to null when it chose to send nothing (a check before it failed, and
 *                said why).
 * @param sent    What the form does with the shop's answer.
 * @param options What send() takes, and how the form names the API's fields.
 */
export function bindSubmit< T >(
	form: HTMLFormElement,
	request: () => Promise< ApiResult< T > | null >,
	sent: ( data: T ) => void | Promise< void >,
	options: SubmitOptions< T > = {}
): void {
	form.addEventListener( 'submit', async ( event ) => {
		event.preventDefault();
		clearErrors( form );
		const result = await send( form, request, options );
		if ( result === null ) {
			return;
		}
		if ( result.ok ) {
			await sent( result.data );
			return;
		}
		const rename = options.field;
		const violations = rename
			? result.violations.map( ( violation ) => ( {
					...violation,
					field: rename( violation.field ),
				} ) )
			: result.violations;
		showMessage(
			form,
			failure( result, showErrors( form, violations ) ),
			'error'
		);
	} );
}
