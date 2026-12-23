import { Button, Notice } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { getQueryArg } from '@wordpress/url';

import { errorMessage } from '../shared/api';
import { type Check, fetchStatus, reportText, statusKeys } from './api';
import { ChangeLogCard } from './ChangeLogCard';
import { DownloadsFolderAnswer } from './DownloadsFolderAnswer';
import { ProblemsCard } from './ProblemsCard';
import { TestDataCard } from './TestDataCard';
import { useServer } from '../shared/query';
import { More, Page, Section, Skeleton } from '../shared/ui';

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
 * Checks, each with what it found and where to act.
 *
 * @param props
 * @param props.checks   The checks.
 * @param props.onAnswer What a check asked was answered: read them again.
 */
function Checks( {
	checks,
	onAnswer,
}: {
	checks: Check[];
	onAnswer: () => void;
} ) {
	return (
		<ul className="orillacart-checks">
			{ checks.map( ( check ) => (
				<li
					key={ check.id }
					className={ `orillacart-check orillacart-check--${ check.status }` }
				>
					<span className="orillacart-check__status">
						{ LABELS[ check.status ] }
					</span>
					<strong>{ check.finding }</strong>
					{ check.description !== '' && <p>{ check.description }</p> }
					{ check.id === 'downloads' &&
						check.status === 'critical' && (
							<DownloadsFolderAnswer onAnswer={ onAnswer } />
						) }
					{ leadsElsewhere( check ) && (
						<a href={ check.action_url }>{ check.action_label }</a>
					) }
				</li>
			) ) }
		</ul>
	);
}

/**
 * Shop → Status (design 88): what is wrong with the shop first, then what could be better; the checks that are well
 * and what the shop runs on are folded. Then what the shop logged, the test data to remove, and the changes shop
 * managers made. The report for a support request has it all.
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

	const checks = status?.checks ?? [];
	const broken = checks.filter( ( check ) => check.status === 'critical' );
	const better = checks.filter( ( check ) => check.status === 'recommended' );
	const well = checks.filter( ( check ) => check.status === 'good' );
	const open = broken.length + better.length;

	return (
		<Page
			title={ __( 'Status', 'orillacart' ) }
			actions={
				status !== null && (
					<Button variant="secondary" onClick={ copy }>
						{ copied
							? __( 'Copied', 'orillacart' )
							: __(
									'Copy the report for support',
									'orillacart'
								) }
					</Button>
				)
			}
		>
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
					<Section
						title={
							open === 0
								? __( 'The shop is well', 'orillacart' )
								: sprintf(
										/* translators: %d: how many of the shop's checks found something */
										_n(
											'%d thing to look at',
											'%d things to look at',
											open,
											'orillacart'
										),
										open
									)
						}
					>
						{ open > 0 && (
							<Checks
								checks={ [ ...broken, ...better ] }
								onAnswer={ read.reload }
							/>
						) }
						{ well.length > 0 && (
							<More
								label={ sprintf(
									/* translators: %d: how many of the shop's checks found nothing wrong */
									_n(
										'%d check found nothing wrong',
										'%d checks found nothing wrong',
										well.length,
										'orillacart'
									),
									well.length
								) }
							>
								<Checks
									checks={ well }
									onAnswer={ read.reload }
								/>
							</More>
						) }
					</Section>
					<ProblemsCard />
					<TestDataCard />
					<ChangeLogCard />
					{ status.sections.length > 0 && (
						<Section
							title={ __(
								'What the shop runs on',
								'orillacart'
							) }
							description={ __(
								'Versions and limits of the shop, WordPress and the server, for whoever helps you. The report for support has them too.',
								'orillacart'
							) }
						>
							<More label={ __( 'Show them', 'orillacart' ) }>
								{ status.sections.map( ( section ) => (
									<div key={ section.title }>
										<h3>{ section.title }</h3>
										<table className="oc-table">
											<tbody>
												{ section.fields.map(
													( field ) => (
														<tr key={ field.label }>
															<th scope="row">
																{ field.label }
															</th>
															<td>
																{ field.value }
															</td>
														</tr>
													)
												) }
											</tbody>
										</table>
									</div>
								) ) }
							</More>
						</Section>
					) }
				</>
			) }
		</Page>
	);
}
