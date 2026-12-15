/* Pickup order form: live quote from the server, slot list, submit. Plain JS, no dependencies. */
document.querySelectorAll( 'form.rmo-order' ).forEach( ( form ) => {
	const cfg = JSON.parse( form.dataset.rmo );
	const money = ( c ) => cfg.symbol + ( c / 100 ).toFixed( 2 );
	const msg = form.querySelector( '.rmo-message' );
	const totalEl = form.querySelector( '.rmo-total' );
	const slotSel = form.querySelector( 'select[name=slot]' );
	const items = () =>
		[ ...form.querySelectorAll( 'input[data-id]' ) ]
			.map( ( i ) => ( { id: Number( i.dataset.id ), qty: Number( i.value || 0 ) } ) )
			.filter( ( l ) => l.qty > 0 );
	const api = ( path, body ) =>
		fetch( cfg.root + path, {
			method: body ? 'POST' : 'GET',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
			body: body ? JSON.stringify( body ) : undefined,
		} ).then( async ( r ) => ( { ok: r.ok, data: await r.json() } ) );

	api( 'slots' ).then( ( { data } ) => {
		slotSel.innerHTML = data.length
			? data.map( ( s ) => `<option value="${ s.start }">${ s.label }</option>` ).join( '' )
			: '<option value="">No pickup times left today</option>';
	} );

	let timer;
	form.addEventListener( 'input', ( e ) => {
		if ( ! e.target.dataset.id ) return;
		clearTimeout( timer );
		timer = setTimeout( async () => {
			const lines = items();
			if ( ! lines.length ) return ( totalEl.textContent = '' );
			const { data } = await api( 'quote', { items: lines } );
			totalEl.textContent = data.ok
				? `Subtotal ${ money( data.subtotal ) }, tax ${ money( data.tax ) }, total ${ money( data.total ) }`
				: data.errors.join( ' ' );
		}, 250 );
	} );

	form.addEventListener( 'submit', async ( e ) => {
		e.preventDefault();
		const f = new FormData( form );
		const button = form.querySelector( 'button[type=submit]' );
		button.disabled = true;
		msg.textContent = 'Placing your order...';
		const { ok, data } = await api( 'orders', {
			items: items(),
			slot: f.get( 'slot' ),
			name: f.get( 'name' ),
			phone: f.get( 'phone' ),
			email: f.get( 'email' ),
			notes: f.get( 'notes' ),
			website: f.get( 'website' ),
		} );
		button.disabled = false;
		msg.textContent = ok
			? `Order ${ data.code } is in. Pickup ${ data.pickup }, total ${ money( data.total ) }. Pay when you collect.`
			: data.message || 'Something went wrong. Please call us.';
		if ( ok ) form.querySelectorAll( 'input[data-id]' ).forEach( ( i ) => ( i.value = 0 ) );
	} );
} );
