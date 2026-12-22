/* The Appointments screen: plain JavaScript on WordPress's own components, so nothing has to be built. */
( function ( { apiFetch, components, element, i18n } ) {
	const { Button, Card, CardBody, Notice, SelectControl, TextControl } =
		components;
	const { createElement: el, createRoot, useEffect, useState } = element;
	const { __, sprintf } = i18n;
	const root = '/orillacart/v1/addons/acme-bookings';
	const spaced = { display: 'grid', gap: '16px', justifyItems: 'stretch' };

	/* The time as the shop's clocks say it, wherever the browser is: the server writes it with the shop's zone. */
	const shown = ( time ) => time.slice( 0, 16 ).replace( 'T', ' ' );

	function Booking( { onBooked, onProblem } ) {
		const [ order, setOrder ] = useState( '' );
		const [ day, setDay ] = useState( '' );
		const [ times, setTimes ] = useState( [] );
		const [ time, setTime ] = useState( '' );
		const [ busy, setBusy ] = useState( false );

		useEffect( () => {
			let current = true;
			setTimes( [] );
			setTime( '' );
			if ( day ) {
				apiFetch( { path: `${ root }/times/${ day }` } )
					.then( ( free ) => {
						if ( current ) {
							setTimes( free );
							setTime( free[ 0 ] ?? '' );
						}
					} )
					.catch( onProblem );
			}
			return () => {
				current = false;
			};
		}, [ day, onProblem ] );

		const book = ( event ) => {
			event.preventDefault();
			setBusy( true );
			apiFetch( {
				path: `${ root }/appointments`,
				method: 'POST',
				data: { order: Number( order ), starts_at: time },
			} )
				.then( () => {
					setOrder( '' );
					setDay( '' );
					onBooked();
				} )
				.catch( onProblem )
				.finally( () => setBusy( false ) );
		};

		return el(
			'form',
			{ onSubmit: book, style: { ...spaced, maxWidth: '400px' } },
			el( TextControl, {
				label: __( 'Order number', 'acme-bookings' ),
				type: 'number',
				min: 1,
				required: true,
				value: order,
				onChange: setOrder,
				__next40pxDefaultSize: true,
				__nextHasNoMarginBottom: true,
			} ),
			el( TextControl, {
				label: __( 'Day', 'acme-bookings' ),
				type: 'date',
				required: true,
				value: day,
				onChange: setDay,
				__next40pxDefaultSize: true,
				__nextHasNoMarginBottom: true,
			} ),
			el( SelectControl, {
				label: __( 'Time', 'acme-bookings' ),
				value: time,
				disabled: ! times.length,
				options: times.length
					? times.map( ( value ) => ( {
							value,
							label: shown( value ).slice( 11 ),
						} ) )
					: [
							{
								value: '',
								label: __( 'No free time', 'acme-bookings' ),
							},
						],
				onChange: setTime,
				__next40pxDefaultSize: true,
				__nextHasNoMarginBottom: true,
			} ),
			el(
				Button,
				{
					variant: 'primary',
					type: 'submit',
					isBusy: busy,
					disabled: busy || ! order || ! time,
				},
				__( 'Book', 'acme-bookings' )
			)
		);
	}

	function Appointments() {
		const [ list, setList ] = useState( null );
		const [ next, setNext ] = useState( null );
		const [ problem, setProblem ] = useState( '' );
		const [ onProblem ] = useState(
			() => ( error ) => setProblem( error.message )
		);

		const load = ( after ) =>
			apiFetch( {
				path:
					`${ root }/appointments` +
					( after ? `?after=${ encodeURIComponent( after ) }` : '' ),
			} )
				.then( ( page ) => {
					setProblem( '' );
					setNext( page.next );
					setList( ( before ) =>
						after
							? [ ...before, ...page.appointments ]
							: page.appointments
					);
				} )
				.catch( onProblem );
		const cancel = ( id ) =>
			apiFetch( {
				path: `${ root }/appointments/${ id }`,
				method: 'DELETE',
			} )
				.then( () => load() )
				.catch( onProblem );

		useEffect( () => {
			load();
			// Once, when the screen opens.
			// eslint-disable-next-line react-hooks/exhaustive-deps
		}, [] );

		return el(
			'div',
			{ style: spaced },
			problem &&
				el(
					Notice,
					{ status: 'error', onRemove: () => setProblem( '' ) },
					problem
				),
			el(
				Card,
				null,
				el(
					CardBody,
					null,
					el( Booking, { onBooked: () => load(), onProblem } )
				)
			),
			list?.length === 0 &&
				el(
					'p',
					null,
					__( 'No appointments to come.', 'acme-bookings' )
				),
			list?.length > 0 &&
				el(
					'table',
					{ className: 'widefat striped' },
					el(
						'thead',
						null,
						el(
							'tr',
							null,
							el( 'th', null, __( 'When', 'acme-bookings' ) ),
							el( 'th', null, __( 'Order', 'acme-bookings' ) ),
							el( 'th', null, __( 'Note', 'acme-bookings' ) ),
							el( 'td' )
						)
					),
					el(
						'tbody',
						null,
						list.map( ( one ) =>
							el(
								'tr',
								{ key: one.id },
								el( 'td', null, shown( one.starts_at ) ),
								el( 'td', null, `#${ one.order }` ),
								el( 'td', null, one.note ),
								el(
									'td',
									null,
									el(
										Button,
										{
											variant: 'secondary',
											isDestructive: true,
											'aria-label': sprintf(
												/* translators: %s: day and time */
												__(
													'Cancel the appointment of %s',
													'acme-bookings'
												),
												shown( one.starts_at )
											),
											onClick: () => cancel( one.id ),
										},
										__( 'Cancel', 'acme-bookings' )
									)
								)
							)
						)
					)
				),
			next &&
				el(
					Button,
					{ variant: 'secondary', onClick: () => load( next ) },
					__( 'Show more', 'acme-bookings' )
				)
		);
	}

	createRoot(
		document.getElementById( 'orillacart-addon-acme_bookings' )
	).render( el( Appointments ) );
} )( window.wp );
