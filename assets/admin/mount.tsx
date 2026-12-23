import { createRoot } from '@wordpress/element';

import { ServerData } from './shared/query';
import './shared/ui/admin.css';
import './shared/screen.css';
import type { ComponentType } from 'react';
import type { Root } from 'react-dom/client';

/**
 * Renders an admin screen into the element its AdminPage printed. Each React admin
 * screen is one entry point that calls this with its root element id.
 *
 * @param elementId Id of the element the AdminPage printed.
 * @param App       The screen's root component.
 * @param doc       Document to render into; tests pass their own.
 * @return The React root, or null when the page has no such element.
 */
export function mountAdminApp(
	elementId: string,
	App: ComponentType,
	doc: Document = document
): Root | null {
	const container = doc.getElementById( elementId );
	if ( container === null ) {
		return null;
	}

	// What the screens' styles hold to, whichever plugin's page the element is on.
	container.classList.add( 'oc-screen' );
	const root = createRoot( container );
	root.render(
		<ServerData>
			<App />
		</ServerData>
	);

	return root;
}
