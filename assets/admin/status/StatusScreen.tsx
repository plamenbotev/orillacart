import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Notice,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { getQueryArg } from '@wordpress/url';

import { errorMessage } from '../shared/api';
import { type Check, fetchStatus, reportText, statusKeys } from './api';
import { ChangeLogCard } from './ChangeLogCard';
import { DownloadsFolderAnswer } from './DownloadsFolderAnswer';
import { ProblemsCard } from './ProblemsCard';
import { TestDataCard } from './TestDataCard';
import { useServer } from '../shared/query';
import { Page, Skeleton } from '../shared/ui';

const LABELS: Record< Check[ 'status' ], string > = {
	good: __( 'Good', 'orillacart' ),
	recommended: __( 'Worth a look', 'orillacart' ),
	critical: __( 'Needs fixing', 'orillacart' ),
};

/**
 * Whether a check's link leads somewhere: Site Health sends its reader here, and here that is no way on.
 *
 * @param check The check.
 */
function leadsElsewhere( check: Check ): boolean {
	return (
		check.action_url !== '' &&
		( check.action_url.includes( '#' ) ||
			getQueryArg( check.action_url, 'page' ) !== 'orillacart-status' )
	);
}

/**
 * Shop → Status: the shop's checks (as Site Health and `wp orillacart doctor` run them), then what the shop,
 * WordPress and the server are, with a report to copy into a support request, the test data to remove, and the
 * changes shop managers made.
 */
export function StatusScreen() {
	const read = useServer( statusKeys.status, fetchStatus );
	const status = read.data ?? null;
	const error = read.error === null ? null : errorMessage( read.error );
	const [ copied, setCopied ] = useState( false );

	const copy = async () => {
		// The clipboard is there only on a secure page.
		if ( status === null || ! ( 'clipboard' in navigator ) ) {
			return;
		}
		await navigator.clipboard.writeText( reportText( status ) );
		setCopied( true );
	};

	return (
		<Page title={ __( 'Status', 'orillacart' ) }>
			{ error !== null && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ status === null && error === null && (
				<Skeleton lines={ 3 } widths={ [ '60%', '90%', '40%' ] } />
			) }
			{ status !== null && (
				<>
					<Card className="orillacart-card">
						<CardHeader>
							<h2>{ __( 'Checks', 'orillacart' ) }</h2>
							<Button variant="secondary" onClick={ copy }>
								{ copied
									? __( 'Copied', 'orillacart' )
									: __(
											'Copy the report for support',
											'orillacart'
										) }
							</Button>
						</CardHeader>
						<CardBody>
							<ul className="orillacart-checks">
								{ status.checks.map( ( check ) => (
									<li
										key={ check.id }
										className={ `orillacart-check orillacart-check--${ check.status }` }
									>
										<span className="orillacart-check__status">
											{ LABELS[ check.status ] }
										</span>
										<strong>{ check.finding }</strong>
										<small>{ check.check }</small>
										{ check.description !== '' && (
											<p>{ check.description }</p>
										) }
										{ check.id === 'downloads' &&
											check.status === 'critical' && (
												<DownloadsFolderAnswer
													onAnswer={ read.reload }
												/>
											) }
										{ leadsElsewhere( check ) && (
											<a href={ check.action_url }>
												{ check.action_label }
											</a>
										) }
									</li>
								) ) }
							</ul>
						</CardBody>
					</Card>
					{ status.sections.map( ( section ) => (
						<Card key={ section.title } className="orillacart-card">
							<CardHeader>
								<h2>{ section.title }</h2>
							</CardHeader>
							<CardBody>
								<table className="oc-table">
									<tbody>
										{ section.fields.map( ( field ) => (
											<tr key={ field.label }>
												<th scope="row">
													{ field.label }
												</th>
												<td>{ field.value }</td>
											</tr>
										) ) }
									</tbody>
								</table>
							</CardBody>
						</Card>
					) ) }
					<ProblemsCard />
					<TestDataCard />
					<ChangeLogCard />
				</>
			) }
		</Page>
	);
}
