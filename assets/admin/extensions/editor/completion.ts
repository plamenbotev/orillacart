import type {
	Completion,
	CompletionContext,
	CompletionResult,
} from '@codemirror/autocomplete';
import { hoverTooltip, type EditorView } from '@codemirror/view';

import type { Reference } from '../api';
import { explain, suggest, type SuggestionKind } from './suggest';

/** Completion and hover for CodeMirror, over the shared suggestions (suggest.ts). */

export { localNames } from './suggest';

const TYPES: Record< SuggestionKind, string > = {
	filter: 'function',
	test: 'constant',
	namespace: 'namespace',
	function: 'function',
	keyword: 'keyword',
	declaration: 'class',
	option: 'property',
	slot: 'constant',
	event: 'constant',
	tag: 'keyword',
	variable: 'variable',
	'own-function': 'function',
};

export function ocsCompletion( reference: Reference ) {
	return ( context: CompletionContext ): CompletionResult | null => {
		const found = suggest(
			reference,
			context.state.sliceDoc( 0, context.pos ),
			context.state.doc.toString(),
			context.explicit
		);
		if ( ! found ) {
			return null;
		}
		const options: Completion[] = found.items.map( ( item ) => {
			const option: Completion = {
				label: item.label,
				type: TYPES[ item.kind ],
			};
			if ( item.detail ) {
				option.detail = item.detail;
			}
			if ( item.info ) {
				option.info = item.info;
			}
			if ( item.insert ) {
				option.apply = item.insert;
			}
			return option;
		} );
		return {
			from: context.pos - found.replace,
			options,
			// A further dot asks again, so `shop.` → `shop.orders.` lists the next segment.
			validFor: /^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)*$/,
		};
	};
}

/**
 * What the shop's reference says of the function or the declaration under the pointer.
 *
 * @param reference The site's reference.
 */
export function ocsHover( reference: Reference ) {
	return hoverTooltip( ( view: EditorView, pos: number ) => {
		const line = view.state.doc.lineAt( pos );
		const at = explain(
			reference,
			view.state.doc.toString(),
			line.text,
			pos - line.from
		);
		if ( ! at ) {
			return null;
		}
		return {
			pos: line.from + at.start,
			end: line.from + at.end,
			above: true,
			create: () => {
				const dom = document.createElement( 'div' );
				dom.className = 'oc-editor-hover';
				const head = document.createElement( 'strong' );
				head.textContent = at.title;
				const body = document.createElement( 'div' );
				body.textContent = at.body;
				dom.append( head, body );
				return { dom };
			},
		};
	} );
}
