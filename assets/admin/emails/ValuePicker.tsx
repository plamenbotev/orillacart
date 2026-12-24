import { BlockControls } from '@wordpress/block-editor';
import {
	DropdownMenu,
	MenuGroup,
	MenuItem,
	ToolbarGroup,
	ToolbarItem,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { tag } from '@wordpress/icons';
import {
	insert,
	registerFormatType,
	type RichTextValue,
} from '@wordpress/rich-text';

import type { EmailValue } from './api';
import { useEmail } from './context';

/** The name of the menu among the editor's formats; it marks no text. */
export const VALUES = 'orillacart/email-value';

/**
 * The values an email has, to put one into a text: the shop's, then each extension's under its name.
 *
 * @param props
 * @param props.values  The values.
 * @param props.onPick  Receives "{order_number}".
 * @param props.toolbar What a toolbar gives its buttons, where the menu stands in one.
 */
export function ValueMenu( {
	values,
	onPick,
	toolbar,
}: {
	values: EmailValue[];
	onPick: ( value: string ) => void;
	toolbar?: object;
} ) {
	const owners = [ ...new Set( values.map( ( value ) => value.extension ) ) ];
	return (
		<DropdownMenu
			icon={ tag }
			label={ __( 'Insert a value', 'orillacart' ) }
			{ ...( toolbar === undefined
				? {
						text: __( 'Insert a value', 'orillacart' ),
						toggleProps: {
							variant: 'tertiary',
							showTooltip: false,
							__next40pxDefaultSize: true,
						},
					}
				: { toggleProps: toolbar } ) }
		>
			{ ( { onClose } ) => (
				<>
					{ owners.map( ( owner ) => (
						<MenuGroup
							key={ owner ?? '' }
							{ ...( owner === null ? {} : { label: owner } ) }
						>
							{ values
								.filter(
									( value ) => value.extension === owner
								)
								.map( ( value ) => (
									<MenuItem
										key={ value.name }
										info={ `{${ value.name }}` }
										onClick={ () => {
											onPick( `{${ value.name }}` );
											onClose();
										} }
									>
										{ value.label }
									</MenuItem>
								) ) }
						</MenuGroup>
					) ) }
				</>
			) }
		</DropdownMenu>
	);
}

/**
 * The menu in the toolbar of a text being written.
 *
 * @param props
 * @param props.value    The text, as the editor holds it.
 * @param props.onChange Changes it.
 */
function ValueButton( {
	value,
	onChange,
}: {
	value: RichTextValue;
	onChange: ( value: RichTextValue ) => void;
} ) {
	const { values } = useEmail();
	return (
		<BlockControls group="other">
			<ToolbarGroup>
				<ToolbarItem>
					{ ( toolbar: object ) => (
						<ValueMenu
							toolbar={ toolbar }
							values={ values }
							onPick={ ( name ) =>
								onChange( insert( value, name ) )
							}
						/>
					) }
				</ToolbarItem>
			</ToolbarGroup>
		</BlockControls>
	);
}

/** Adds the menu to the editor's formats. */
export function registerValues() {
	registerFormatType( VALUES, {
		name: VALUES,
		title: __( 'Value', 'orillacart' ),
		tagName: 'data',
		className: 'orillacart-email-value',
		interactive: false,
		edit: ValueButton,
	} as never );
}
