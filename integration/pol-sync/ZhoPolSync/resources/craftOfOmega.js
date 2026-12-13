'use strict';

$( () => {
	const root = document.querySelector( '.zho-craft-omega' );
	if ( !root ) {
		return;
	}

	const { weapons, modifiers, effects, ores, stats, requested } = JSON.parse( root.dataset.settings );
	const controls = Object.fromEntries( Array.from( root.querySelectorAll( 'select' ), ( field ) => [ field.name, field ] ) );
	const name = root.querySelector( '[data-item-name]' );
	const skill = root.querySelector( '[data-item-skill]' );
	const details = root.querySelector( '[data-item-effects]' );
	const itemLink = root.querySelector( '[data-item-link]' );
	const note = root.querySelector( '[data-build-note]' );
	const ritualNote = root.querySelector( '[data-ritual-note]' );
	const advance = root.querySelector( '[data-next-variant]' );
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
	const effectKey = params.get( 'effect' ) === 'assassin' ? 'slayer-35' : params.get( 'effect' );
	controls.effect.value = Object.hasOwn( effects, effectKey ) ? effectKey : 'none';
	controls.ore.value = Object.hasOwn( ores, params.get( 'ore' ) ) ? params.get( 'ore' ) : '';
	if ( controls.blood ) {
		controls.blood.value = /^[0-6]$/.test( params.get( 'blood' ) ?? '' ) ? params.get( 'blood' ) : '0';
		controls.theurgy.value = [ ...controls.theurgy.options ].some( ( option ) => option.value === params.get( 'theurgy' ) ) ?
			params.get( 'theurgy' ) : '';
	}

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

	function oreDamage( elements ) {
		const entries = Object.entries( elements );
		const shares = entries.map( ( [ type, percent ] ) => {
			const label = type === 'NO_RESIST' ? 'unresistable' : type.toLowerCase();
			return percent + '% ' + label;
		} );
		const remainder = 100 - entries.reduce( ( total, [ , percent ] ) => total + percent, 0 );
		if ( remainder > 0 && !Object.hasOwn( elements, 'PHYSICAL' ) ) {
			shares.push( remainder + '% physical' );
		}
		return shares.join( ' · ' );
	}

	function describe( label, text ) {
		const term = document.createElement( 'dt' );
		const definition = document.createElement( 'dd' );
		term.textContent = label;
		definition.textContent = text;
		details.append( term, definition );
	}

	function nextVariant( grade, variants ) {
		const next = { Standard: 'Mystical', Mystical: 'Swift', Swift: 'Stygian' }[ grade ];
		return Object.entries( variants ).find( ( [ , item ] ) => item.label === next )?.[ 0 ];
	}

	function render() {
		const key = controls.base.value;
		const { base, variants, smithable } = weapons[ key ];
		controls.ore.disabled = !smithable;
		if ( !smithable ) {
			controls.ore.value = '';
		}
		const ore = ores[ controls.ore.value ];
		if ( ore ) {
			controls.variant.value = '';
			controls.modifier.value = 'none';
			controls.effect.value = 'none';
		}
		controls.variant.disabled = !!ore || Object.keys( variants ).length === 0;
		const variant = ore ? null : variants[ controls.variant.value ];
		const selected = variant?.stats || base;
		const canEnchant = !ore && selected.enchantable;
		controls.modifier.disabled = !canEnchant;
		controls.effect.disabled = !canEnchant;
		note.hidden = !ore;
		const [ , lootBonus ] = modifiers[ canEnchant ? controls.modifier.value : 'none' ];
		const [ effect, explanation ] = effects[ canEnchant ? controls.effect.value : 'none' ];
		let ritualBonus = 0;
		let theurgy = '';
		if ( controls.blood ) {
			const limit = ( 30 - lootBonus ) / 5;
			for ( const option of controls.blood.options ) {
				option.disabled = Number( option.value ) > limit;
			}
			controls.blood.value = String( Math.min( limit, Number( controls.blood.value ) ) );
			ritualBonus = Number( controls.blood.value ) * 5;
			const occupied = !!explanation || !!ore?.slays.length;
			controls.theurgy.disabled = occupied;
			ritualNote.hidden = !occupied;
			theurgy = occupied ? '' : controls.theurgy.value;
			advance.disabled = !!ore || !nextVariant( variant?.label || 'Standard', variants );
		}
		const bonus = lootBonus + ritualBonus;
		const [ suffix ] = Object.values( modifiers ).find( ( [ , amount ] ) => amount === bonus );
		const fury = theurgy && theurgy !== 'racial' ? theurgy[ 0 ].toUpperCase() + theurgy.slice( 1 ) : '';
		const qualityBonus = ore ? Math.round( Math.max( 0, ore.quality - 1 ) * 1500 ) / 100 : 0;
		const preview = { ...selected, damage: selected.damage.map( ( value ) => Number( ( value + bonus + qualityBonus ).toFixed( 2 ) ) ) };
		name.textContent = [ explanation && effect, ore?.name, selected.name, fury && 'of ' + fury + ' Fury', bonus && suffix ]
			.filter( Boolean ).join( ' ' );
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
		if ( lootBonus ) {
			describe( modifiers[ controls.modifier.value ][ 0 ], '+' + lootBonus + ' weapon damage' );
		}
		if ( ritualBonus ) {
			describe( 'Blood Seeking', '+' + ritualBonus + ' weapon damage · total bonus +' + bonus + ' (cap +30)' );
		}
		if ( fury ) {
			describe( 'Perilous Theurgy', '10% chance on hit to trigger ' + fury + ' Fury.' );
		} else if ( theurgy === 'racial' ) {
			describe( 'Racial Theurgy', 'Binds one randomly chosen slayer family to the weapon.' );
		}
		if ( explanation ) {
			describe( effect, explanation );
		}
		if ( ore ) {
			describe( 'Ingot requirement', 'Blacksmithy ' + ore.difficulty );
			describe( 'Quality', ore.quality.toFixed( 2 ) + ' · +' + qualityBonus + ' weapon damage' );
			if ( Object.keys( ore.elements ).length ) {
				describe( 'Damage mix', oreDamage( ore.elements ) );
			}
			if ( ore.slays.length ) {
				describe( 'Material slayer', ore.slays.includes( 'WhoKnows' ) ?
					'Random slayer family on each hit.' : 'Double damage against matching ' + ore.slays.join( ', ' ) + ' targets.' );
			}
		}
		details.hidden = details.childElementCount === 0;
		for ( const link of shardLinks ) {
			const url = new URL( link.href );
			url.searchParams.set( 'q', controls.variant.value || key );
			url.searchParams.set( 'base', key );
			url.searchParams.set( 'modifier', controls.modifier.value );
			url.searchParams.set( 'effect', controls.effect.value );
			url.searchParams.set( 'ore', controls.ore.value );
			if ( controls.blood ) {
				url.searchParams.set( 'blood', controls.blood.value );
				url.searchParams.set( 'theurgy', controls.theurgy.value );
			}
			link.href = url.href;
		}
	}

	updateVariants( requested || defaultVariant );
	advance?.addEventListener( 'click', () => {
		const grade = controls.variant.selectedOptions[ 0 ].textContent;
		const next = nextVariant( grade, weapons[ controls.base.value ].variants );
		if ( next ) {
			controls.variant.value = next;
			render();
		}
	} );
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
