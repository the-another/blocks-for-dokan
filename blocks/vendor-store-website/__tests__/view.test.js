/**
 * Tests for the vendor website link outbound click tracking.
 */
import {
	buildOutboundParams,
	initOutboundTracking,
	onSubmit,
} from '../src/view';

function outboundForm( dataset = {}, fields = {} ) {
	const form = document.createElement( 'form' );
	form.setAttribute( 'action', 'https://auctioneer.example.com/' );
	form.setAttribute( 'method', 'get' );
	form.setAttribute( 'data-aucteeno-outbound', '1' );
	Object.entries( dataset ).forEach( ( [ key, value ] ) => {
		form.dataset[ key ] = value;
	} );
	Object.entries( fields ).forEach( ( [ name, value ] ) => {
		const input = document.createElement( 'input' );
		input.type = 'hidden';
		input.name = name;
		input.value = value;
		form.appendChild( input );
	} );
	document.body.appendChild( form );
	return form;
}

describe( 'vendor-store-website outbound tracking', () => {
	afterEach( () => {
		document.body.innerHTML = '';
		delete window.gtag;
	} );

	test( 'params carry destination, seller and brand host', () => {
		const form = outboundForm(
			{ linkKind: 'seller', sellerId: '42', sellerName: 'Acme Auctions' },
			{ ref: 'gag' }
		);

		expect( buildOutboundParams( form ) ).toEqual( {
			link_url: 'https://auctioneer.example.com/?ref=gag',
			link_domain: 'auctioneer.example.com',
			link_kind: 'seller',
			seller_id: '42',
			seller_name: 'Acme Auctions',
			brand_host: window.location.hostname,
			transport_type: 'beacon',
		} );
	} );

	test( 'a product-style form keeps all six identity params', () => {
		const params = buildOutboundParams(
			outboundForm( {
				linkKind: 'lot',
				sellerId: 'S1',
				sellerName: 'Purple Wave',
				auctionId: 'C1',
				auctionTitle: 'Spring sale',
				itemId: 'I1',
			} )
		);
		expect( params ).toMatchObject( {
			link_kind: 'lot',
			seller_id: 'S1',
			seller_name: 'Purple Wave',
			auction_id: 'C1',
			auction_title: 'Spring sale',
			item_id: 'I1',
		} );
	} );

	test( 'empty seller values are left out', () => {
		const params = buildOutboundParams(
			outboundForm( { linkKind: 'seller' } )
		);
		expect( params ).not.toHaveProperty( 'seller_id' );
		expect( params ).not.toHaveProperty( 'seller_name' );
	} );

	test( 'submit sends one outbound_click event', () => {
		window.gtag = jest.fn();
		onSubmit( { target: outboundForm( { linkKind: 'seller' } ) } );
		expect( window.gtag ).toHaveBeenCalledTimes( 1 );
		expect( window.gtag.mock.calls[ 0 ][ 1 ] ).toBe( 'outbound_click' );
	} );

	test( 'without gtag nothing throws', () => {
		expect( () =>
			onSubmit( { target: outboundForm( { linkKind: 'seller' } ) } )
		).not.toThrow();
	} );

	test( 'a throwing gtag never breaks the submit', () => {
		window.gtag = jest.fn( () => {
			throw new Error( 'blocked' );
		} );
		expect( () =>
			onSubmit( { target: outboundForm( { linkKind: 'seller' } ) } )
		).not.toThrow();
	} );

	test( 'other forms are ignored', () => {
		window.gtag = jest.fn();
		const form = document.createElement( 'form' );
		document.body.appendChild( form );
		onSubmit( { target: form } );
		expect( window.gtag ).not.toHaveBeenCalled();
	} );

	test( 'the shared document flag allows only one listener', () => {
		const fakeDoc = { addEventListener: jest.fn() };
		initOutboundTracking( fakeDoc );
		initOutboundTracking( fakeDoc );
		expect( fakeDoc.addEventListener ).toHaveBeenCalledTimes( 1 );
		expect( fakeDoc.__aucteenoOutboundTracking ).toBe( true );

		const claimed = {
			__aucteenoOutboundTracking: true,
			addEventListener: jest.fn(),
		};
		initOutboundTracking( claimed );
		expect( claimed.addEventListener ).not.toHaveBeenCalled();
	} );
} );
