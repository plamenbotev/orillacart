import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';

export interface Lane {
	queue: string;
	types: string[];
	due: number;
	running: number;
	retrying: number;
	later: number;
	oldest_at: string | null;
	next_at: string | null;
	workers: number;
}

export interface JobType {
	type: string;
	queue: string;
	due: number;
	running: number;
	retrying: number;
	later: number;
	failed: number;
}

export interface Worker {
	name: string;
	queues: string[];
	started_at: string;
	seen_at: string;
	working: string | null;
	jobs_done: number;
	memory: number;
}

export interface ScheduledJob {
	id: string;
	type: string;
	unique_key: string | null;
	at: string;
	about: string;
}

export interface JobCounts {
	at: string;
	type: string;
	done: number;
	retried: number;
	failed: number;
	average_ms: number;
}

export interface Overview {
	lanes: Lane[];
	types: JobType[];
	workers: Worker[];
	runner: 'workers' | 'cron' | 'none';
	cron_ran_at: string | null;
	/** WP-Cron does not run on visits (DISABLE_WP_CRON). */
	cron_disabled: boolean;
	failed: number;
	scheduled: ScheduledJob[];
	hours: JobCounts[];
	days: JobCounts[];
	now: string;
	/**
	 * A network worker leaves this site out: its plugins or theme are not the ones the worker loaded, so its jobs
	 * would run without them.
	 */
	left_out: {
		worker: string;
		reason: 'plugins' | 'theme';
		at: string;
	} | null;
	/** The sites a network worker started on this one leaves out, by id: why. */
	leaves_out: Record< string, 'plugins' | 'theme' >;
}

export interface FailedJob {
	id: string;
	queue: string;
	type: string;
	unique_key: string | null;
	/** The part of the job's payload its type lets the screen show; empty where none. */
	payload: Record< string, unknown >;
	/** False where the job's payload and unique key may hold personal data or codes, and are left out. */
	payload_shown: boolean;
	error: string;
	attempts: number;
	failed_at: string;
	about: string;
}

export interface FailedJobPage {
	jobs: FailedJob[];
	total: number;
	page: number;
	pages: number;
}

/** Failed jobs by id, or all of them. */
export type Choice = { ids: string[] } | { all: true };

const BASE = '/orillacart/v1';

/** The keys of the jobs screen's data in the page's cache (shared/query). */
export const jobsKeys = {
	overview: [ 'jobs', 'overview' ] as const,
	failed: (
		query: Parameters< typeof fetchFailedJobs >[ 0 ],
		...again: unknown[]
	) => [ 'jobs', 'failed', query, ...again ] as const,
};

export function fetchOverview(): Promise< Overview > {
	return apiFetch< Overview >( { path: `${ BASE }/jobs` } );
}

export function fetchFailedJobs( query: {
	type?: string | undefined;
	page: number;
	per_page: number;
} ): Promise< FailedJobPage > {
	return apiFetch< FailedJobPage >( {
		path: addQueryArgs( `${ BASE }/jobs/failed`, { ...query } ),
	} );
}

export function retryFailedJobs(
	choice: Choice
): Promise< { retried: number } > {
	return apiFetch< { retried: number } >( {
		path: `${ BASE }/jobs/failed/retry`,
		method: 'POST',
		data: choice,
	} );
}

export function deleteFailedJobs(
	choice: Choice
): Promise< { deleted: number } > {
	return apiFetch< { deleted: number } >( {
		path: `${ BASE }/jobs/failed/delete`,
		method: 'POST',
		data: choice,
	} );
}

export function restartWorkers(): Promise< Overview > {
	return apiFetch< Overview >( {
		path: `${ BASE }/jobs/workers/restart`,
		method: 'POST',
	} );
}
