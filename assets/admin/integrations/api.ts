import apiFetch from '@wordpress/api-fetch';
import { saveRecord } from '../shared/api';

/** The keys of the integrations' data in the page's cache (shared/query). */
export const integrationKeys = {
	apiKeys: [ 'api-keys' ] as const,
	keyRoles: [ 'api-key-roles' ] as const,
	catalogue: [ 'assistant-catalogue' ] as const,
	agentCommerce: [ 'agent-commerce' ] as const,
	webhooks: [ 'webhooks' ] as const,
	deliveries: ( id: number ) => [ 'webhooks', id, 'deliveries' ] as const,
	assistant: ( id: number ) => [ 'api-keys', id, 'assistant' ] as const,
	allowances: ( id: number ) =>
		[ 'api-keys', id, 'assistant', 'allowances' ] as const,
};

export interface ApiKey {
	id: number;
	name: string;
	user_id: number;
	user: string;
	scope: 'read' | 'read_write';
	/** The staff role it is held to (design 78), by its name in WordPress. */
	role: string;
	/** Who holds it: an integration's calls the shop's API, an assistant's the MCP endpoint only. */
	holder: 'integration' | 'assistant';
	prefix: string;
	created_at: string;
	last_used_at: string | null;
	/** The OAuth client the owner connected with it; null for a key made here. */
	client: string | null;
}

export function fetchApiKeys(): Promise< ApiKey[] > {
	return apiFetch< ApiKey[] >( { path: '/orillacart/v1/api-keys' } );
}

/**
 * A new key; the answer holds the key itself, shown this once.
 *
 * @param name   What uses it.
 * @param scope  Whether it only reads.
 * @param role   The staff role it is held to.
 * @param holder Who holds it: an integration or an AI assistant.
 */
export function createApiKey(
	name: string,
	scope: ApiKey[ 'scope' ],
	role: string,
	holder: ApiKey[ 'holder' ]
): Promise< { key: string; api_key: ApiKey } > {
	return apiFetch( {
		path: '/orillacart/v1/api-keys',
		method: 'POST',
		data: { name, scope, role, holder },
	} );
}

/** One of the shop's staff roles, with the capabilities it holds. */
export interface StaffRole {
	slug: string;
	name: string;
	capabilities: string[];
}

/** The roles the manager may hold a key to: those whose every right they hold themselves. */
export function fetchKeyRoles(): Promise< StaffRole[] > {
	return apiFetch< { roles: StaffRole[] } >( {
		path: '/orillacart/v1/api-keys/roles',
	} ).then( ( answer ) => answer.roles );
}

export function revokeApiKey( id: number ): Promise< void > {
	return apiFetch( {
		path: `/orillacart/v1/api-keys/${ id }`,
		method: 'DELETE',
		parse: false,
	} ).then( () => undefined );
}

export interface WebhookDelivery {
	event: string;
	topic: string;
	attempt: number;
	status: number | null;
	succeeded: boolean;
	error: string;
	milliseconds: number;
	attempted_at: string;
}

export interface Webhook {
	id: number;
	name: string;
	url: string;
	topics: string[];
	active: boolean;
	/** Only when the webhook or a new secret was just made. */
	secret: string | null;
	created_at: string;
	last_delivery: WebhookDelivery | null;
	/** The shop manager who answers for it: who made it, or saved it last. */
	owner_id: number | null;
	/** Their name; empty for an account that is gone. */
	owner: string;
	/** Events in a row it may fail before the shop switches it off; 0 for never. */
	failure_limit: number;
	failed_in_a_row: number;
	/** Why the shop switched it off; null when it is on, or a manager switched it off. */
	off_reason: 'owner_left' | 'failing' | null;
	off_at: string | null;
}

export type WebhookInput = Pick<
	Webhook,
	'name' | 'url' | 'topics' | 'active' | 'failure_limit'
>;

/** The webhooks, and what they can tell of (topic => label). */
export function fetchWebhooks(): Promise< {
	webhooks: Webhook[];
	topics: Record< string, string >;
} > {
	return apiFetch( { path: '/orillacart/v1/webhooks' } );
}

/**
 * Makes a webhook, or changes one.
 *
 * @param id      The webhook's id; null for a new one.
 * @param webhook What it is.
 */
export function saveWebhook(
	id: number | null,
	webhook: WebhookInput
): Promise< Webhook > {
	return saveRecord< Webhook >( '/orillacart/v1/webhooks', id, webhook );
}

export function deleteWebhook( id: number ): Promise< void > {
	return apiFetch( {
		path: `/orillacart/v1/webhooks/${ id }`,
		method: 'DELETE',
		parse: false,
	} ).then( () => undefined );
}

export function pingWebhook( id: number ): Promise< unknown > {
	return apiFetch( {
		path: `/orillacart/v1/webhooks/${ id }/ping`,
		method: 'POST',
	} );
}

export function newWebhookSecret( id: number ): Promise< Webhook > {
	return apiFetch( {
		path: `/orillacart/v1/webhooks/${ id }/secret`,
		method: 'POST',
	} );
}

export function fetchDeliveries( id: number ): Promise< WebhookDelivery[] > {
	return apiFetch( { path: `/orillacart/v1/webhooks/${ id }/deliveries` } );
}

/** What a key's AI assistant is offered, as GET /orillacart/v1/api-keys/{id}/assistant returns it. */
export interface AssistantChoices {
	/** The areas not offered; an area that comes later is. */
	off_areas: string[];
	/** Tools left out by name. */
	off: string[];
	list: 'everyday' | 'all' | 'find';
	/** The risks that wait for the owner's yes. */
	ask: string[];
	/** Where the owner says yes: on the shop's page (logged in), or in the app's own window. */
	answer?: 'page' | 'app';
	/** For how many minutes a yes on the shop's page may cover a tool's later calls (changes and pages only); 0 never. */
	allow_minutes?: 0 | 15 | 60 | 240;
}

/** A tool the owner let the key's assistant run without asking, until when. */
export interface AssistantAllowance {
	tool: string;
	until: string;
}

/** The assistant's endpoint and its tools by area, as GET /orillacart/v1/assistant returns them. */
export interface AssistantCatalogue {
	endpoint: string;
	/** Whether connectors that log in (claude.ai, ChatGPT) can connect: OAuth needs pretty permalinks and https. */
	oauth: boolean;
	areas: {
		area: string;
		add_on: boolean;
		tools: {
			name: string;
			title: string;
			description: string;
			risk: string | null;
			read_only: boolean;
		}[];
	}[];
}

export function fetchAssistantCatalogue(): Promise< AssistantCatalogue > {
	return apiFetch< AssistantCatalogue >( {
		path: '/orillacart/v1/assistant',
	} );
}

export function fetchAssistantChoices(
	id: number
): Promise< AssistantChoices > {
	return apiFetch< AssistantChoices >( {
		path: `/orillacart/v1/api-keys/${ id }/assistant`,
	} );
}

export function saveAssistantChoices(
	id: number,
	choices: AssistantChoices
): Promise< AssistantChoices > {
	return apiFetch< AssistantChoices >( {
		path: `/orillacart/v1/api-keys/${ id }/assistant`,
		method: 'PUT',
		data: choices,
	} );
}

export function fetchAssistantAllowances(
	id: number
): Promise< { allowances: AssistantAllowance[] } > {
	return apiFetch( {
		path: `/orillacart/v1/api-keys/${ id }/assistant/allowances`,
	} );
}

/**
 * The key's assistant asks again before the tool, or before every tool when none is named.
 *
 * @param id   The key.
 * @param tool The tool, by name; every one when left out.
 */
export function endAssistantAllowance(
	id: number,
	tool?: string
): Promise< { allowances: AssistantAllowance[] } > {
	return apiFetch( {
		path:
			`/orillacart/v1/api-keys/${ id }/assistant/allowances` +
			( tool === undefined ? '' : `/${ tool }` ),
		method: 'DELETE',
	} );
}

/** Whether shoppers' AI agents buy here (UCP, design 75), and where they find the shop. */
export interface AgentCommerce {
	on: boolean;
	/** Whether only agents that sign their requests are served. */
	signatures_required: boolean;
	/** Which platforms' agents may buy: any, only those named, or any but those named. */
	platforms: 'any' | 'only' | 'except';
	/** The hosts that choice names. */
	platform_names: string[];
	/** Whether buyers may link their account to a platform's agents (design 76). */
	linking: boolean;
	/** The hosts of the platforms that may ask a buyer to link. */
	link_platforms: string[];
	/** Whether this site can offer linking: it needs pretty permalinks and https. */
	linking_available: boolean;
	version: string;
	profile: string;
	rest: string;
	mcp: string;
	/** What agents did here in the last `days` days, and the last errors they were answered. */
	activity: {
		days: number;
		platforms: AgentPlatformWork[];
		errors: AgentError[];
		/** The paid orders agents' checkouts became, by platform; null for staff who may not see the reports. */
		sales: AgentSales | null;
	};
}

/** One platform's checkout sessions. */
export interface AgentPlatformWork {
	platform: string;
	started: number;
	handed: number;
	completed: number;
	/** The last day it did any of these, as YYYY-MM-DD. */
	last: string;
	abandoned: number;
}

/** The paid orders agents' checkouts became and their total, by platform, as the sales report counts them. */
export interface AgentSales {
	currency: string;
	platforms: Record< string, { orders: number; total: string } >;
}

export interface AgentError {
	at: string;
	platform: string;
	operation: string;
	code: string;
	text: string;
}

export function fetchAgentCommerce(): Promise< AgentCommerce > {
	return apiFetch< AgentCommerce >( {
		path: '/orillacart/v1/agent-commerce',
	} );
}

/**
 * Saves how the shop sells through shoppers' agents: whether at all, whether only to agents that sign their
 * requests, to which platforms, and whether buyers may link their account, to which platforms. What is left out stays as it is.
 *
 * @param changes What to change.
 */
export function saveAgentCommerce(
	changes: Partial<
		Pick<
			AgentCommerce,
			| 'on'
			| 'signatures_required'
			| 'linking'
			| 'link_platforms'
			| 'platforms'
			| 'platform_names'
		>
	>
): Promise< AgentCommerce > {
	return apiFetch< AgentCommerce >( {
		path: '/orillacart/v1/agent-commerce',
		method: 'PUT',
		data: changes,
	} );
}
