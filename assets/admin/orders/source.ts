import { __, sprintf } from '@wordpress/i18n';

/** The kind of source that is a shopper's AI agent; alone, it names every agent's orders in the list's filter. */
export const AGENT = 'agent';

/**
 * Where an order came from, in words: the shop writes it "kind:name", such as "agent:assistant.example" for an
 * order a shopper's AI agent prepared, named by its platform's host.
 *
 * @param source The source as the shop keeps it, or a kind alone.
 */
export function sourceLabel( source: string ): string {
	const at = source.indexOf( ':' );
	const kind = at < 0 ? source : source.slice( 0, at );
	const name = at < 0 ? '' : source.slice( at + 1 );
	if ( kind !== AGENT ) {
		return name === '' ? kind : `${ kind }: ${ name }`;
	}

	return name === ''
		? __( 'Any AI agent', 'orillacart' )
		: sprintf(
				/* translators: %s: the host name of the AI agent's platform */
				__( 'AI agent: %s', 'orillacart' ),
				name
			);
}
