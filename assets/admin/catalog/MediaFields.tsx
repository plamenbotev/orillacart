import { MediaUpload, MediaUploadCheck } from '@wordpress/block-editor';
import { BaseControl, Button, Flex } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import { useServer } from '../shared/query';
import {
	fetchFileNames,
	fetchThumbnails,
	type MediaFile,
	type Thumbnail,
} from './media';

const NONE: Thumbnail[] = [];
const NO_FILES: MediaFile[] = [];

/**
 * Small previews of media library images, in the order of the ids.
 *
 * @param ids Media library ids.
 * @return The previews, once loaded; none when they could not be read.
 */
function useThumbnails( ids: number[] ): Thumbnail[] {
	return (
		useServer(
			[ 'thumbnails', ids.join( ',' ) ],
			() => fetchThumbnails( ids ),
			{
				enabled: ids.length > 0,
			}
		).data ?? NONE
	);
}

function Previews( { ids }: { ids: number[] } ) {
	const thumbnails = useThumbnails( ids );
	return thumbnails.length === 0 ? null : (
		<Flex justify="flex-start" wrap className="orillacart-media-previews">
			{ thumbnails.map( ( thumbnail ) => (
				<img
					key={ thumbnail.id }
					src={ thumbnail.url }
					alt={ thumbnail.alt }
					width={ 48 }
					height={ 48 }
				/>
			) ) }
		</Flex>
	);
}

/**
 * One image from the media library, such as a variation's.
 *
 * @param props          The field's properties.
 * @param props.label    The field's label.
 * @param props.value    Media library id, 0 for none.
 * @param props.onChange Receives the new id, 0 when removed.
 */
export function ImageField( {
	label,
	value,
	onChange,
}: {
	label: string;
	value: number;
	onChange: ( id: number ) => void;
} ) {
	return (
		<BaseControl __nextHasNoMarginBottom id="" label={ label }>
			<MediaUploadCheck>
				<Previews ids={ value > 0 ? [ value ] : [] } />
				<MediaUpload
					title={ label }
					allowedTypes={ [ 'image' ] }
					value={ value }
					onSelect={ ( media ) =>
						onChange(
							Array.isArray( media )
								? ( media[ 0 ]?.id ?? 0 )
								: media.id
						)
					}
					render={ ( { open } ) => (
						<Flex justify="flex-start">
							<Button
								variant="secondary"
								size="compact"
								onClick={ open }
							>
								{ value > 0
									? __( 'Replace image', 'orillacart' )
									: __( 'Choose an image', 'orillacart' ) }
							</Button>
							{ value > 0 && (
								<Button
									variant="tertiary"
									size="compact"
									isDestructive
									onClick={ () => onChange( 0 ) }
								>
									{ __( 'Remove', 'orillacart' ) }
								</Button>
							) }
						</Flex>
					) }
				/>
			</MediaUploadCheck>
		</BaseControl>
	);
}

/**
 * Several images in order, chosen and arranged in the media library's gallery view.
 *
 * @param props          The field's properties.
 * @param props.label    The field's label.
 * @param props.value    Media library ids, in order.
 * @param props.onChange Receives the new list.
 */
export function GalleryField( {
	label,
	value,
	onChange,
}: {
	label: string;
	value: number[];
	onChange: ( ids: number[] ) => void;
} ) {
	return (
		<BaseControl __nextHasNoMarginBottom id="" label={ label }>
			<MediaUploadCheck>
				<Previews ids={ value } />
				<MediaUpload
					title={ label }
					allowedTypes={ [ 'image' ] }
					multiple
					gallery
					value={ value }
					onSelect={ ( media ) =>
						onChange(
							( Array.isArray( media ) ? media : [ media ] ).map(
								( item ) => item.id
							)
						)
					}
					render={ ( { open } ) => (
						<Flex justify="flex-start">
							<Button
								variant="secondary"
								size="compact"
								onClick={ open }
							>
								{ value.length > 0
									? __( 'Edit gallery', 'orillacart' )
									: __( 'Choose images', 'orillacart' ) }
							</Button>
							{ value.length > 0 && (
								<Button
									variant="tertiary"
									size="compact"
									isDestructive
									onClick={ () => onChange( [] ) }
								>
									{ __( 'Clear', 'orillacart' ) }
								</Button>
							) }
						</Flex>
					) }
				/>
			</MediaUploadCheck>
		</BaseControl>
	);
}

/**
 * PDF files from the media library, such as a product's instructions, by name.
 *
 * @param props          The field's properties.
 * @param props.label    The field's label.
 * @param props.value    Media library ids, in order.
 * @param props.onChange Receives the new list.
 */
export function PdfFilesField( {
	label,
	value,
	onChange,
}: {
	label: string;
	value: number[];
	onChange: ( ids: number[] ) => void;
} ) {
	const files =
		useServer(
			[ 'media-files', value.join( ',' ) ],
			() => fetchFileNames( value ),
			{ enabled: value.length > 0 }
		).data ?? NO_FILES;

	return (
		<BaseControl __nextHasNoMarginBottom id="" label={ label }>
			<MediaUploadCheck>
				{ value.map( ( id ) => {
					const name =
						files.find( ( file ) => file.id === id )?.name ??
						`#${ id }`;
					return (
						<Flex key={ id } justify="space-between">
							<span>{ name }</span>
							<Button
								variant="tertiary"
								size="compact"
								isDestructive
								aria-label={ sprintf(
									/* translators: %s: a file's name */
									__( 'Remove %s', 'orillacart' ),
									name
								) }
								onClick={ () =>
									onChange(
										value.filter( ( one ) => one !== id )
									)
								}
							>
								{ __( 'Remove', 'orillacart' ) }
							</Button>
						</Flex>
					);
				} ) }
				<MediaUpload
					title={ label }
					allowedTypes={ [ 'application/pdf' ] }
					onSelect={ ( media ) =>
						onChange( [
							...new Set( [
								...value,
								...( Array.isArray( media )
									? media
									: [ media ]
								).map( ( item ) => item.id ),
							] ),
						] )
					}
					render={ ( { open } ) => (
						<Button
							variant="secondary"
							size="compact"
							onClick={ open }
						>
							{ __( 'Add a PDF', 'orillacart' ) }
						</Button>
					) }
				/>
			</MediaUploadCheck>
		</BaseControl>
	);
}
