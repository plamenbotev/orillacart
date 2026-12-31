import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';

/** A small preview of a media library image. */
export type Thumbnail = { id: number; url: string; alt: string };

/**
 * Small previews of media library images, in the order of the ids; an image gone from the library is left out,
 * and none come back when they could not be read (the field works without them).
 *
 * @param ids Media library ids.
 */
export function fetchThumbnails( ids: number[] ): Promise< Thumbnail[] > {
	return apiFetch<
		{
			id: number;
			alt_text: string;
			source_url: string;
			media_details?: {
				sizes?: { thumbnail?: { source_url: string } };
			};
		}[]
	>( {
		path: addQueryArgs( '/wp/v2/media', {
			include: ids.join( ',' ),
			per_page: 100,
			_fields: 'id,alt_text,source_url,media_details',
		} ),
	} )
		.then( ( media ) => {
			const byId = new Map( media.map( ( item ) => [ item.id, item ] ) );
			return ids.flatMap( ( id ) => {
				const item = byId.get( id );
				return item
					? [
							{
								id,
								url:
									item.media_details?.sizes?.thumbnail
										?.source_url ?? item.source_url,
								alt: item.alt_text,
							},
						]
					: [];
			} );
		} )
		.catch( () => [] );
}

/** A file of the media library that is no picture, such as a manual. */
export type MediaFile = { id: number; name: string };

/**
 * The names of media library files, in the order of the ids; one gone from the library is left out.
 *
 * @param ids Media library ids.
 */
export function fetchFileNames( ids: number[] ): Promise< MediaFile[] > {
	return apiFetch< { id: number; source_url: string }[] >( {
		path: addQueryArgs( '/wp/v2/media', {
			include: ids.join( ',' ),
			orderby: 'include',
			per_page: 100,
			_fields: 'id,source_url',
		} ),
	} ).then( ( media ) =>
		media.map( ( { id, source_url: url } ) => ( {
			id,
			name: decodeURIComponent( url.split( '/' ).pop() ?? '' ),
		} ) )
	);
}
