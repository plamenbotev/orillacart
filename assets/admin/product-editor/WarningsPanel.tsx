import { TextareaControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import { PdfFilesField } from '../catalog/MediaFields';
import { useEditorHost } from './host';

/**
 * The product's warnings and instruction files, in the language of the post they are written on.
 */
export function WarningsFields() {
	const [ meta, edit ] = useEditorHost().useMeta();
	const files = Array.isArray( meta.orillacart_safety_files )
		? ( meta.orillacart_safety_files as number[] )
		: [];

	return (
		<>
			<TextareaControl
				label={ __( 'Warnings and safety information', 'orillacart' ) }
				help={ __(
					'As on the product or its box, such as an age limit. Every language you sell in needs its own: write it on the translation.',
					'orillacart'
				) }
				maxLength={ 10000 }
				value={ String( meta.orillacart_safety_warnings ?? '' ) }
				onChange={ ( value ) =>
					edit( { orillacart_safety_warnings: value } )
				}
			/>
			<PdfFilesField
				label={ __( 'Instructions (PDF)', 'orillacart' ) }
				value={ files }
				onChange={ ( ids ) => edit( { orillacart_safety_files: ids } ) }
			/>
		</>
	);
}
