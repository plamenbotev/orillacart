import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Notice,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { shopDateTime } from '../shared/dates';
import { errorMessage } from '../shared/api';
import { useConfirm } from '../shared/useConfirm';
import { reload, useServer } from '../shared/query';
import { clearProblems, fetchProblems, statusKeys } from './api';

/**
 * Brings the card in view when the address names it: it is drawn after the browser looked for it.
 *
 * @param card The card, or null as it leaves the page.
 */
function showWhenNamed( card: HTMLElement | null ): void {
	if ( card !== null && window.location.hash === `#${ card.id }` ) {
		card.scrollIntoView( { block: 'center' } );
	}
}

/**
 * What went wrong that the shop should hear of: a payment or refund it could not record, an email that did not
 * go, a courier or add-on that failed, settings or credentials it could not read. The same problem once, with how
 * often it happened; kept a month.
 */
export function ProblemsCard() {
	const [ page, setPage ] = useState( 1 );
	const read = useServer(
		statusKeys.problems( page ),
		() => fetchProblems( page ),
		{ keepPrevious: true }
	);
	const problems = read.data ?? null;
	const [ failed, setError ] = useState< string | null >( null );
	const error =
		failed ?? ( read.error === null ? null : errorMessage( read.error ) );
	const [ confirmation, confirm ] = useConfirm();

	const pages =
		problems === null
			? 1
			: Math.max( 1, Math.ceil( problems.total / problems.per_page ) );

	return (
		<Card
			id="orillacart-problems"
			className="orillacart-card"
			ref={ showWhenNamed }
		>
			{ confirmation }
			<CardHeader>
				<h2>{ __( 'Problems', 'orillacart' ) }</h2>
			</CardHeader>
			<CardBody>
				<p>
					{ __(
						'What went wrong that the shop should hear of, such as a payment or refund it could not record, an email that did not go, or a courier or add-on that failed. Each says what to do. Kept for a month.',
						'orillacart'
					) }
				</p>
				{ error !== null && (
					<Notice status="error" isDismissible={ false }>
						{ error }
					</Notice>
				) }
				{ problems !== null && problems.problems.length === 0 && (
					<p>{ __( 'No problems.', 'orillacart' ) }</p>
				) }
				{ problems !== null && problems.problems.length > 0 && (
					<>
						<table className="oc-table">
							<thead>
								<tr>
									<th>{ __( 'Last seen', 'orillacart' ) }</th>
									<th>{ __( 'What', 'orillacart' ) }</th>
									<th>{ __( 'Times', 'orillacart' ) }</th>
								</tr>
							</thead>
							<tbody>
								{ problems.problems.map( ( problem ) => (
									<tr key={ problem.id }>
										<td>
											{ shopDateTime( problem.last_at ) }
										</td>
										<td>
											{ problem.level !== 'warning' && (
												<strong>
													{ __(
														'Error:',
														'orillacart'
													) }{ ' ' }
												</strong>
											) }
											{ problem.message }
										</td>
										<td>{ problem.count }</td>
									</tr>
								) ) }
							</tbody>
						</table>
						<p>
							{ pages > 1 && (
								<>
									<Button
										variant="secondary"
										disabled={ page <= 1 }
										onClick={ () => setPage( page - 1 ) }
									>
										{ __( 'Newer', 'orillacart' ) }
									</Button>{ ' ' }
									{ sprintf(
										/* translators: 1: the page, 2: how many pages */
										__( 'Page %1$d of %2$d', 'orillacart' ),
										page,
										pages
									) }{ ' ' }
									<Button
										variant="secondary"
										disabled={ page >= pages }
										onClick={ () => setPage( page + 1 ) }
									>
										{ __( 'Older', 'orillacart' ) }
									</Button>{ ' ' }
								</>
							) }
							<Button
								variant="tertiary"
								isDestructive
								onClick={ () =>
									confirm(
										__(
											'Clear the list? Problems that happen again come back.',
											'orillacart'
										),
										() =>
											void clearProblems()
												.then( () => {
													setPage( 1 );
													return reload(
														statusKeys.allProblems
													);
												} )
												.catch( ( failure: unknown ) =>
													setError(
														errorMessage( failure )
													)
												),
										__( 'Clear', 'orillacart' )
									)
								}
							>
								{ __( 'Clear the list', 'orillacart' ) }
							</Button>
						</p>
					</>
				) }
			</CardBody>
		</Card>
	);
}
