import apiFetch from '@wordpress/api-fetch';

/**
 * Where a picture of the media library is.
 *
 * @param id Its id there.
 */
export const fetchPicture = ( id: number ): Promise< { url: string } > =>
	apiFetch< { source_url: string } >( {
		path: `/wp/v2/media/${ id }?_fields=source_url`,
	} ).then( ( media ) => ( { url: media.source_url } ) );
