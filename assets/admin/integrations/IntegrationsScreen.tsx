import { __ } from '@wordpress/i18n';

import { errorMessage } from '../shared/api';
import { useServer } from '../shared/query';
import { AgentsCard } from './AgentsCard';
import { ApiKeysCard } from './ApiKeysCard';
import { AssistantCard } from './AssistantCard';
import { fetchAssistantCatalogue, integrationKeys } from './api';
import { WebhooksCard } from './WebhooksCard';
import { Page } from '../shared/ui';

/**
 * Shop → Integrations: how other software works with the shop: an AI assistant and API keys to call it, shoppers'
 * agents that buy, webhooks it calls.
 */
export function IntegrationsScreen() {
	const read = useServer(
		integrationKeys.catalogue,
		fetchAssistantCatalogue
	);
	const catalogue = read.data ?? null;
	const error = read.error === null ? null : errorMessage( read.error );

	return (
		<Page title={ __( 'Integrations', 'orillacart' ) }>
			<AssistantCard catalogue={ catalogue } error={ error } />
			<ApiKeysCard catalogue={ catalogue } />
			<AgentsCard />
			<WebhooksCard />
		</Page>
	);
}
