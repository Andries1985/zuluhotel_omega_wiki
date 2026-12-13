'use strict';

$( () => {
	const root = document.querySelector( '.zho-craft-omega' );
	if ( !root ) {
		return;
	}

	const { weapons, modifiers, effects, stats, requested } = JSON.parse( root.dataset.settings );
	const controls = Object.fromEntries( Array.from( root.querySelectorAll( 'select' ), ( field ) => [ field.name, field ] ) );
	const name = root.querySelector( '[data-item-name]' );
	const skill = root.querySelector( '[data-item-skill]' );
	const details = root.querySelector( '[data-item-effects]' );
	const itemLink = root.querySelector( '[data-item-link]' );
	const shardLinks = document.querySelectorAll( '.zho-craft-omega-shards a' );
	const params = new URLSearchParams( location.search );

	const entries = Object.entries( weapons );
	const [ defaultKey ] = entries.find( ( [ , item ] ) => item.base.name === 'Axe' ) || entries[ 0 ];
	const [ baseKey ] = entries.find( ( [ key, item ] ) =>
		key === requested || Object.hasOwn( item.variants, requested )
	) || [ Object.hasOwn( weapons, params.get( 'base' ) ) ? params.get( 'base' ) : defaultKey ];
	const defaultVariant = Object.keys( weapons[ baseKey ].variants ).find( ( key ) =>
		weapons[ baseKey ].variants[ key ].label === 'Stygian'
	);
	controls.base.value = baseKey;
	controls.modifier.value = Object.hasOwn( modifiers, params.get( 'modifier' ) ) ? params.get( 'modifier' ) :
		( !requested && defaultVariant ? 'power' : 'none' );
	controls.effect.value = Object.hasOwn( effects, params.get( 'effect' ) ) ? params.get( 'effect' ) : 'none';

	function updateVariants( preferred ) {
		const variants = weapons[ controls.base.value ].variants;
		controls.variant.replaceChildren( new Option( 'Standard', '' ),
			...Object.entries( variants ).map( ( [ key, variant ] ) => new Option( variant.label, key ) )
		);
		controls.variant.value = Object.hasOwn( variants, preferred ) ? preferred : '';
	}

	function format( value ) {
		if ( Array.isArray( value ) ) {
			return value[ 0 ] === value[ 1 ] ? String( value[ 0 ] ) : value.join( '–' );
		}
		return value ?? '—';
	}

	function describe( label, text ) {
		const term = document.createElement( 'dt' );
		const definition = document.createElement( 'dd' );
		term.textContent = label;
		definition.textContent = text;
		details.append( term, definition );
	}

	function render() {
		const key = controls.base.value;
		const { base, variants } = weapons[ key ];
		const variant = variants[ controls.variant.value ];
		const selected = variant?.stats || base;
		const [ suffix, bonus ] = modifiers[ controls.modifier.value ];
		const [ effect, explanation ] = effects[ controls.effect.value ];
		const preview = { ...selected, damage: selected.damage.map( ( value ) => value + bonus ) };
		name.textContent = [ explanation && effect, selected.name, bonus && suffix ].filter( Boolean ).join( ' ' );
		skill.textContent = selected.skill;
		itemLink.href = selected.url;
		details.replaceChildren();

		for ( const stat of stats ) {
			const before = format( base[ stat ] );
			const after = format( preview[ stat ] );
			root.querySelector( '[data-base="' + stat + '"]' ).textContent = before;
			const cell = root.querySelector( '[data-preview="' + stat + '"]' );
			cell.textContent = after;
			cell.classList.toggle( 'zho-craft-omega-changed', before !== after );
		}
		if ( variant ) {
			const delta = selected.speed === null || base.speed === null ? 0 : selected.speed - base.speed;
			describe( variant.label, delta ? ( delta > 0 ? '+' : '' ) + delta + ' weapon speed' : 'Weapon variant' );
		}
		if ( bonus ) {
			describe( suffix, '+' + bonus + ' weapon damage' );
		}
		if ( explanation ) {
			describe( effect, explanation );
		}
		details.hidden = details.childElementCount === 0;
		for ( const link of shardLinks ) {
			const url = new URL( link.href );
			url.searchParams.set( 'q', controls.variant.value || key );
			url.searchParams.set( 'base', key );
			url.searchParams.set( 'modifier', controls.modifier.value );
			url.searchParams.set( 'effect', controls.effect.value );
			link.href = url.href;
		}
	}

	updateVariants( requested || defaultVariant );
	root.addEventListener( 'change', ( event ) => {
		if ( event.target === controls.base ) {
			const grade = controls.variant.selectedOptions[ 0 ].textContent;
			const variants = Object.entries( weapons[ controls.base.value ].variants );
			updateVariants( variants.find( ( [ , variant ] ) => variant.label === grade )?.[ 0 ] );
		}
		render();
	} );
	render();
	root.hidden = false;
} );
