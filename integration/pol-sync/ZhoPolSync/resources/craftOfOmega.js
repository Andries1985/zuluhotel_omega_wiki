'use strict';

$( () => {
	const root = document.querySelector( '.zho-craft-omega' );
	if ( !root ) {
		return;
	}

	const { weapons, modifiers, effects, ores, stats, requested, shard } = JSON.parse( root.dataset.settings );
	const controls = Object.fromEntries( Array.from( root.querySelectorAll( 'select' ), ( field ) => [ field.name, field ] ) );
	const name = root.querySelector( '[data-item-name]' );
	const skill = root.querySelector( '[data-item-skill]' );
	const details = root.querySelector( '[data-item-effects]' );
	const itemLink = root.querySelector( '[data-item-link]' );
	const effectPanel = details.parentElement;
	const previewMode = root.querySelector( '[data-preview-mode]' );
	const enchantNote = root.querySelector( '[data-enchant-note]' );
	const ritualNote = root.querySelector( '[data-ritual-note]' );
	const advance = root.querySelector( '[data-next-variant]' );
	const shardLinks = document.querySelectorAll( '.zho-craft-omega-shards a' );
	const modeButtons = [ ...root.querySelectorAll( '[data-mode]' ) ];
	const modeFields = [ ...root.querySelectorAll( '[data-build-fields]' ) ];
	const modes = { 'non-crafted': 'Non-crafted', crafted: 'Crafted' };
	const weaponsByMode = {
		'non-crafted': Object.entries( weapons ).filter( ( [ , item ] ) =>
			item.base.enchantable || Object.keys( item.variants ).length > 0 ),
		crafted: Object.entries( weapons ).filter( ( [ , item ] ) => item.smithable )
	};
	const params = Object.fromEntries( new URLSearchParams( location.search ) );
	const defaultOre = Object.hasOwn( ores, '0x6011' ) ? '0x6011' : Object.keys( ores )[ 0 ];
	const defaultMode = Object.hasOwn( ores, params.ore ) ? 'crafted' : 'non-crafted';
	let mode = Object.hasOwn( modes, params.mode ) && weaponsByMode[ params.mode ].length ? params.mode : defaultMode;
	if ( !weaponsByMode[ mode ].length ) {
		mode = mode === 'crafted' ? 'non-crafted' : 'crafted';
	}

	function defaults( kind, base ) {
		const entries = weaponsByMode[ kind ];
		const preferred = entries.find( ( [ key ] ) => key === base ) ||
			entries.find( ( [ , item ] ) => item.base.name === 'Axe' ) || entries[ 0 ];
		return { base: preferred?.[ 0 ], variant: '', ore: defaultOre, modifier: 'none', effect: 'none', blood: 0, theurgy: '' };
	}

	function restore( kind, saved = {} ) {
		const state = defaults( kind, saved.base );
		const variants = weapons[ state.base ]?.variants ?? {};
		const effect = saved.effect === 'assassin' ? 'slayer-35' : saved.effect;
		state.variant = Object.hasOwn( variants, saved.variant ) ? saved.variant : '';
		state.ore = Object.hasOwn( ores, saved.ore ) ? saved.ore : defaultOre;
		state.modifier = Object.hasOwn( modifiers, saved.modifier ) ? saved.modifier : 'none';
		state.effect = Object.hasOwn( effects, effect ) ? effect : 'none';
		state.blood = /^[0-6]$/.test( String( saved.blood ) ) ? Number( saved.blood ) : 0;
		state.theurgy = [ ...( controls.theurgy?.options ?? [] ) ].some( ( option ) => option.value === saved.theurgy ) ?
			saved.theurgy : '';
		return state;
	}

	const savedDrafts = history.state?.zhoCraftOfOmega;
	const drafts = Object.fromEntries( Object.keys( modes ).map( ( kind ) =>
		[ kind, restore( kind, savedDrafts?.[ kind ] ) ] ) );
	const requestedWeapon = Object.entries( weapons ).find( ( [ key, item ] ) =>
		key === requested || Object.hasOwn( item.variants, requested ) );
	const requestedBase = requestedWeapon?.[ 0 ] || params.base;
	const requestedVariant = requested !== requestedBase && requestedWeapon ? requested : params.variant;
	const example = !requested && !params.mode && !params.ore && !params.modifier && mode === 'non-crafted';
	const exampleWeapon = weapons[ defaults( mode, requestedBase ).base ];
	const exampleVariant = Object.entries( exampleWeapon.variants ).find( ( [ , variant ] ) => variant.label === 'Stygian' )?.[ 0 ];
	drafts[ mode ] = restore( mode, {
		...params,
		base: requestedBase,
		variant: example ? exampleVariant : requestedVariant,
		modifier: example && exampleVariant ? 'power' : params.modifier
	} );
	if ( requestedBase && !savedDrafts ) {
		const otherMode = mode === 'crafted' ? 'non-crafted' : 'crafted';
		drafts[ otherMode ] = restore( otherMode, { ...params, base: requestedBase, variant: requestedVariant } );
	}

	function updateControls() {
		const draft = drafts[ mode ];
		const variants = weapons[ draft.base ].variants;
		controls.base.replaceChildren( ...weaponsByMode[ mode ].map( ( [ key, item ] ) => new Option( item.base.name, key ) ) );
		controls.variant.replaceChildren( new Option( 'Standard', '' ),
			...Object.entries( variants ).map( ( [ key, variant ] ) => new Option( variant.label, key ) ) );
		for ( const [ field, value ] of Object.entries( draft ) ) {
			if ( controls[ field ] ) {
				controls[ field ].value = value;
			}
		}
		for ( const button of modeButtons ) {
			button.disabled = weaponsByMode[ button.dataset.mode ].length === 0;
			button.setAttribute( 'aria-pressed', String( button.dataset.mode === mode ) );
		}
		for ( const group of modeFields ) {
			group.hidden = group.dataset.buildFields !== mode;
		}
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
		const draft = drafts[ mode ];
		const { base, variants } = weapons[ draft.base ];
		const ore = mode === 'crafted' ? ores[ draft.ore ] : null;
		controls.variant.disabled = Object.keys( variants ).length === 0;
		const variant = ore ? null : variants[ draft.variant ];
		const selected = variant?.stats || base;
		const canEnchant = !ore && selected.enchantable;
		controls.modifier.disabled = !canEnchant;
		controls.effect.disabled = !canEnchant;
		enchantNote.hidden = canEnchant;
		const [ , lootBonus ] = modifiers[ canEnchant ? draft.modifier : 'none' ];
		const [ effect, explanation ] = effects[ canEnchant ? draft.effect : 'none' ];
		let ritualBonus = 0;
		let theurgy = '';
		if ( controls.blood ) {
			const limit = ( 30 - lootBonus ) / 5;
			for ( const option of controls.blood.options ) {
				option.disabled = Number( option.value ) > limit;
			}
			controls.blood.value = String( Math.min( limit, draft.blood ) );
			ritualBonus = Number( controls.blood.value ) * 5;
			const occupied = !!explanation || !!ore?.slays.length;
			controls.theurgy.disabled = occupied;
			ritualNote.hidden = !occupied;
			theurgy = occupied ? '' : draft.theurgy;
			advance.disabled = !!ore || !nextVariant( variant?.label || 'Standard', variants );
		}
		const bonus = lootBonus + ritualBonus;
		const [ suffix ] = Object.values( modifiers ).find( ( [ , amount ] ) => amount === bonus );
		const fury = theurgy && theurgy !== 'racial' ? theurgy[ 0 ].toUpperCase() + theurgy.slice( 1 ) : '';
		const qualityBonus = ore ? Math.round( Math.max( 0, ore.quality - 1 ) * 1500 ) / 100 : 0;
		const preview = { ...selected, damage: selected.damage.map( ( value ) => Number( ( value + bonus + qualityBonus ).toFixed( 2 ) ) ) };
		name.textContent = [ explanation && effect, ore?.name, selected.name, fury && 'of ' + fury + ' Fury', bonus && suffix ]
			.filter( Boolean ).join( ' ' );
		previewMode.textContent = shard + ' · ' + modes[ mode ];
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
			describe( modifiers[ draft.modifier ][ 0 ], '+' + lootBonus + ' weapon damage' );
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
		effectPanel.hidden = details.childElementCount === 0;
		const current = new URL( location.href );
		setBuildParams( current );
		history.replaceState( { ...history.state, zhoCraftOfOmega: drafts }, '', current );
		for ( const link of shardLinks ) {
			const url = new URL( link.href );
			setBuildParams( url );
			link.href = url.href;
		}
	}

	function setBuildParams( url ) {
		const draft = drafts[ mode ];
		url.searchParams.set( 'mode', mode );
		url.searchParams.set( 'q', mode === 'non-crafted' && draft.variant ? draft.variant : draft.base );
		url.searchParams.set( 'base', draft.base );
		const keys = mode === 'crafted' ? [ 'ore' ] : [ 'modifier', 'effect' ];
		if ( controls.blood ) {
			keys.push( 'blood', 'theurgy' );
		}
		for ( const field of [ 'ore', 'modifier', 'effect', 'blood', 'theurgy' ] ) {
			if ( keys.includes( field ) ) {
				url.searchParams.set( field, draft[ field ] );
			} else {
				url.searchParams.delete( field );
			}
		}
	}

	for ( const button of modeButtons ) {
		button.addEventListener( 'click', () => {
			mode = button.dataset.mode;
			updateControls();
			render();
		} );
	}
	document.addEventListener( 'click', ( event ) => {
		for ( const help of root.querySelectorAll( '.zho-craft-omega-info[open]' ) ) {
			if ( !help.contains( event.target ) ) {
				help.open = false;
			}
		}
	} );
	root.addEventListener( 'keydown', ( event ) => {
		const help = root.querySelector( '.zho-craft-omega-info[open]' );
		if ( event.key === 'Escape' && help ) {
			help.open = false;
			help.querySelector( 'summary' ).focus();
		}
	} );
	root.querySelector( '[data-reset-build]' ).addEventListener( 'click', () => {
		drafts[ mode ] = defaults( mode, drafts[ mode ].base );
		updateControls();
		render();
	} );
	advance?.addEventListener( 'click', () => {
		const grade = controls.variant.selectedOptions[ 0 ].textContent;
		const draft = drafts[ mode ];
		const next = nextVariant( grade, weapons[ draft.base ].variants );
		if ( next ) {
			draft.variant = next;
			updateControls();
			render();
		}
	} );
	root.addEventListener( 'change', ( event ) => {
		const { name: field, value } = event.target;
		const draft = drafts[ mode ];
		if ( field === 'base' ) {
			const grade = weapons[ draft.base ].variants[ draft.variant ]?.label;
			draft.variant = Object.entries( weapons[ value ].variants ).find( ( [ , variant ] ) => variant.label === grade )?.[ 0 ] ?? '';
		}
		draft[ field ] = field === 'blood' ? Number( value ) : value;
		updateControls();
		render();
	} );
	updateControls();
	render();
	window.addEventListener( 'pageshow', () => {
		updateControls();
		render();
	} );
	root.hidden = false;
} );
