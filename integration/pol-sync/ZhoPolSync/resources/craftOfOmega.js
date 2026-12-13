'use strict';

$( () => {
	const root = document.querySelector( '.zho-craft-omega' );
	if ( !root ) {
		return;
	}

	const { weapons, modifiers, effects, ores, stats, requested, shard, shareUrl, plannerUrl } = JSON.parse( root.dataset.settings );
	const controls = Object.fromEntries( Array.from( root.querySelectorAll( 'select, [data-quality-input]' ),
		( field ) => [ field.name, field ] ) );
	const name = root.querySelector( '[data-item-name]' );
	const skill = root.querySelector( '[data-item-skill]' );
	const details = root.querySelector( '[data-item-effects]' );
	const itemLink = root.querySelector( '[data-item-link]' );
	const plannerLink = root.querySelector( '[data-planner-link]' );
	const saveButton = root.querySelector( '[data-save-build]' );
	const removeButton = root.querySelector( '[data-remove-build]' );
	const copyButton = root.querySelector( '[data-copy-build]' );
	const linkField = root.querySelector( '[data-build-link]' );
	const status = root.querySelector( '[data-build-status]' );
	const savedName = root.querySelector( '[data-saved-name]' );
	const referenceHeader = root.querySelector( '[data-column="reference"]' );
	const currentHeader = root.querySelector( '[data-column="preview"]' );
	const currentName = currentHeader.querySelector( '[data-current-name]' );
	const previewIdentity = root.querySelector( '[data-preview-identity]' );
	const previewHeading = root.querySelector( '[data-preview-heading]' );
	const effectHeading = root.querySelector( '[data-effect-heading]' );
	const savedEffects = root.querySelector( '[data-saved-effects]' );
	const savedEffectList = savedEffects.querySelector( 'dl' );
	const effectPanel = details.closest( '.zho-craft-omega-effects' );
	const previewMode = root.querySelector( '[data-preview-mode]' );
	const enchantNote = root.querySelector( '[data-enchant-note]' );
	const ritualNote = root.querySelector( '[data-ritual-note]' );
	const advance = root.querySelector( '[data-next-variant]' );
	const shardLinks = document.querySelectorAll( '.zho-craft-omega-shards a' );
	const modeButtons = [ ...root.querySelectorAll( '[data-mode]' ) ];
	const modeFields = [ ...root.querySelectorAll( '[data-build-fields]' ) ];
	const dexInput = root.querySelector( '#zho-craft-omega-dexterity' );
	const modes = { 'non-crafted': 'Non-crafted', crafted: 'Crafted' };
	const weaponsByMode = {
		'non-crafted': Object.entries( weapons ).filter( ( [ , item ] ) =>
			item.base.enchantable || Object.keys( item.variants ).length > 0 ),
		crafted: Object.entries( weapons ).filter( ( [ , item ] ) => item.smithable )
	};
	const params = Object.fromEntries( new URLSearchParams( location.search ) );
	let dexterity = normalizeDexterity( params.dexterity, 100 );
	dexInput.value = dexterity;
	const storageKey = 'zho-craft-of-omega-comparison:' + shard;
	let sharedPin = readComparison( params.compare );
	let pinned = sharedPin ?? readPinned();
	let currentBuild;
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
		return { base: preferred?.[ 0 ], variant: '', ore: defaultOre, quality: 'standard', armsLore: 0, crafter: 0,
			modifier: 'none', effect: 'none', blood: 0, theurgy: '' };
	}

	function restore( kind, saved = {} ) {
		const state = defaults( kind, saved.base );
		const variants = weapons[ state.base ]?.variants ?? {};
		const effect = saved.effect === 'assassin' ? 'slayer-35' : saved.effect;
		state.variant = Object.hasOwn( variants, saved.variant ) ? saved.variant : '';
		state.ore = Object.hasOwn( ores, saved.ore ) ? saved.ore : defaultOre;
		state.quality = saved.quality === 'exceptional' ? 'exceptional' : 'standard';
		state.armsLore = normalizeDexterity( saved.armsLore, 0 );
		state.crafter = /^[0-6]$/.test( String( saved.crafter ) ) ? Number( saved.crafter ) : 0;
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
		root.querySelector( '[data-exceptional-fields]' ).hidden = draft.quality !== 'exceptional';
	}

	function format( value ) {
		if ( Array.isArray( value ) ) {
			return value[ 0 ] === value[ 1 ] ? String( value[ 0 ] ) : value.join( '–' );
		}
		return String( value ?? '—' );
	}

	function normalizeDexterity( input, fallback ) {
		const value = String( input ?? '' ).trim();
		return value && Number.isFinite( Number( value ) ) ? Math.min( 6000, Math.max( 0, Math.round( Number( value ) ) ) ) : fallback;
	}

	function statRange( value ) {
		const match = /^(-?\d+(?:\.\d+)?)(?:–(-?\d+(?:\.\d+)?))?$/.exec( value );
		return match ? [ Number( match[ 1 ] ), Number( match[ 2 ] ?? match[ 1 ] ) ] : null;
	}

	function estimateDps( weapon ) {
		const damage = statRange( weapon.damage );
		const speed = Number( weapon.speed );
		if ( !damage || !Number.isFinite( speed ) || speed <= 0 ) {
			return '—';
		}
		// POL's speed-based swing interval, with the displayed weapon speed.
		const secondsPerSwing = 15000 / ( ( dexterity + 100 ) * speed );
		return ( ( damage[ 0 ] + damage[ 1 ] ) / 2 / secondsPerSwing ).toFixed( 1 );
	}

	function statChange( before, after ) {
		const prior = statRange( before );
		const current = statRange( after );
		if ( !prior || !current ) {
			return '';
		}
		const low = Number( ( current[ 0 ] - prior[ 0 ] ).toFixed( 2 ) );
		const high = Number( ( current[ 1 ] - prior[ 1 ] ).toFixed( 2 ) );
		const signed = ( value ) => value < 0 ? '−' + Math.abs( value ) : ( value > 0 ? '+' : '' ) + value;
		return low === high ? signed( low ) : signed( low ) + ' min · ' + signed( high ) + ' max';
	}

	function renderStat( stat, before, after ) {
		root.querySelector( '[data-base="' + stat + '"]' ).textContent = before;
		const cell = root.querySelector( '[data-preview="' + stat + '"]' );
		cell.textContent = after;
		cell.classList.toggle( 'zho-craft-omega-changed', before !== after );
		const delta = pinned && before !== after ? statChange( before, after ) : '';
		if ( delta ) {
			const change = document.createElement( 'small' );
			change.className = 'zho-craft-omega-delta';
			change.textContent = delta;
			change.setAttribute( 'aria-label', 'Change from saved build: ' + delta );
			cell.append( change );
		}
	}

	function readComparison( raw ) {
		if ( !raw || raw.length > 4096 ) {
			return null;
		}
		try {
			const entry = JSON.parse( raw );
			if ( entry && typeof entry.name === 'string' && entry.name.length <= 160 &&
				( entry.mode === undefined || Object.values( modes ).includes( entry.mode ) ) &&
				( entry.skill === undefined || ( typeof entry.skill === 'string' && entry.skill.length <= 80 ) ) &&
				stats.every( ( stat ) => typeof entry.stats?.[ stat ] === 'string' &&
					entry.stats[ stat ].length <= 40 && ( entry.stats[ stat ] === '—' || statRange( entry.stats[ stat ] ) ) ) &&
				Array.isArray( entry.effects ) && entry.effects.length <= 20 && entry.effects.every( ( row ) =>
					Array.isArray( row ) && row.length === 2 &&
					row.every( ( value ) => typeof value === 'string' && value.length <= 320 ) ) ) {
				const { name: title, mode: buildMode, skill: buildSkill, stats: buildStats, effects: buildEffects } = entry;
				return { name: title, mode: buildMode, skill: buildSkill,
					stats: Object.fromEntries( stats.map( ( stat ) => [ stat, buildStats[ stat ] ] ) ), effects: buildEffects };
			}
		} catch {
			// A malformed shared build cannot be used for comparison.
		}
		return null;
	}

	function readPinned() {
		try {
			return readComparison( localStorage.getItem( storageKey ) );
		} catch {
			return null;
		}
	}

	function storePinned( entry ) {
		pinned = entry;
		try {
			if ( entry ) {
				localStorage.setItem( storageKey, JSON.stringify( entry ) );
			} else {
				localStorage.removeItem( storageKey );
			}
			return true;
		} catch {
			return false;
		}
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

	function describe( list, label, text ) {
		const term = document.createElement( 'dt' );
		const definition = document.createElement( 'dd' );
		term.textContent = label;
		definition.textContent = text;
		list.append( term, definition );
	}

	function renderEffects() {
		details.replaceChildren();
		savedEffectList.replaceChildren();
		const active = currentBuild.effects;
		const saved = pinned?.effects ?? [];
		effectPanel.hidden = !active.length && !saved.length;
		effectHeading.textContent = pinned ? 'Current build effects' : 'Applied effects';
		savedEffects.hidden = !pinned;
		for ( const [ label, text ] of active ) {
			describe( details, label, text );
		}
		for ( const [ label, text ] of saved ) {
			describe( savedEffectList, label, text );
		}
		if ( pinned && !effectPanel.hidden ) {
			for ( const list of [ details, savedEffectList ] ) {
				if ( !list.childElementCount ) {
					describe( list, 'Effects', 'None' );
				}
			}
		}
	}

	function nextVariant( grade, variants ) {
		const next = { Standard: 'Mystical', Mystical: 'Swift', Swift: 'Stygian' }[ grade ];
		return Object.entries( variants ).find( ( [ , item ] ) => item.label === next )?.[ 0 ];
	}

	function render() {
		status.textContent = '';
		linkField.hidden = true;
		const draft = drafts[ mode ];
		const { base, variants, plannerRecipe } = weapons[ draft.base ];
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
		const exceptional = ore && draft.quality === 'exceptional';
		const classBonus = exceptional ? 1 + .25 * draft.crafter : 1;
		const multiplier = exceptional ? Math.trunc( ( 5 + Math.trunc( draft.armsLore / 10 ) ) * classBonus ) : 0;
		const quality = ore ? Math.floor( Math.round( ore.quality * 100 ) * ( 100 + multiplier ) / 100 ) : 100;
		const qualityBonus = Math.max( 0, quality - 100 ) * 15 / 100;
		const speedBonus = exceptional && selected.exceptionalSpeed ? Math.trunc( classBonus * 8 ) : 0;
		const preview = { ...selected,
			speed: selected.speed === null ? null : selected.speed + speedBonus,
			damage: selected.damage.map( ( value ) => Number( ( value + bonus + qualityBonus ).toFixed( 2 ) ) )
		};
		name.textContent = [ exceptional && 'Exceptional', explanation && effect, ore?.name, selected.name,
			fury && 'of ' + fury + ' Fury', bonus && suffix ]
			.filter( Boolean ).join( ' ' );
		skill.textContent = selected.skill;
		itemLink.href = selected.url;
		if ( ore && plannerRecipe ) {
			const planner = new URL( plannerUrl, location.origin );
			planner.searchParams.set( 'recipe', plannerRecipe );
			planner.searchParams.set( 'metal', draft.ore );
			plannerLink.href = planner.href;
		}
		plannerLink.hidden = !ore || !plannerRecipe;
		root.classList.toggle( 'zho-craft-omega-comparing', !!pinned );
		previewHeading.textContent = pinned ? 'Build comparison' : 'Item preview';
		previewMode.textContent = pinned ? shard : shard + ' · ' + modes[ mode ];
		previewIdentity.hidden = !!pinned;
		for ( const header of [ referenceHeader, currentHeader ] ) {
			header.querySelector( '[data-build-header]' ).hidden = !pinned;
		}
		referenceHeader.querySelector( '[data-column-label]' ).textContent = pinned ? 'Saved build' : 'Base';
		currentHeader.querySelector( '[data-column-label]' ).textContent = pinned ? 'Current build' : 'Preview';
		currentName.textContent = name.textContent;
		savedName.textContent = pinned?.name ?? '';
		const savedMode = pinned?.mode ?? ( pinned?.effects.some( ( [ title ] ) => title === 'Ingot requirement' ) ?
			'Crafted' : 'Non-crafted' );
		referenceHeader.querySelector( '[data-build-meta]' ).textContent = [ savedMode, pinned?.skill ].filter( Boolean ).join( ' · ' );
		currentHeader.querySelector( '[data-build-meta]' ).textContent = [ modes[ mode ], selected.skill ].filter( Boolean ).join( ' · ' );
		saveButton.textContent = pinned ? 'Replace saved build' : 'Save for comparison';
		copyButton.textContent = pinned ? 'Copy comparison link' : 'Copy build link';
		removeButton.hidden = !pinned;
		const appliedEffects = [];
		const addEffect = ( label, text ) => appliedEffects.push( [ label, text ] );
		currentBuild = { name: name.textContent, mode: modes[ mode ], skill: selected.skill, stats: {}, effects: appliedEffects };

		const reference = pinned?.stats ?? Object.fromEntries( stats.map( ( stat ) => [ stat, format( base[ stat ] ) ] ) );
		for ( const stat of stats ) {
			currentBuild.stats[ stat ] = format( preview[ stat ] );
			renderStat( stat, reference[ stat ], currentBuild.stats[ stat ] );
		}
		renderStat( 'dps', estimateDps( reference ), estimateDps( currentBuild.stats ) );
		if ( variant ) {
			const delta = selected.speed === null || base.speed === null ? 0 : selected.speed - base.speed;
			addEffect( variant.label, delta ? ( delta > 0 ? '+' : '' ) + delta + ' weapon speed' : 'Weapon variant' );
		}
		if ( lootBonus ) {
			addEffect( modifiers[ draft.modifier ][ 0 ], '+' + lootBonus + ' weapon damage' );
		}
		if ( ritualBonus ) {
			addEffect( 'Blood Seeking', '+' + ritualBonus + ' weapon damage · total bonus +' + bonus + ' (cap +30)' );
		}
		if ( fury ) {
			addEffect( 'Perilous Theurgy', '10% chance on hit to trigger ' + fury + ' Fury.' );
		} else if ( theurgy === 'racial' ) {
			addEffect( 'Racial Theurgy', 'Binds one randomly chosen slayer family to the weapon.' );
		}
		if ( explanation ) {
			addEffect( effect, explanation );
		}
		if ( ore ) {
			addEffect( 'Ingot requirement', 'Blacksmithy ' + ore.difficulty );
			addEffect( 'Quality', ( quality / 100 ).toFixed( 2 ) + ' · +' + qualityBonus + ' weapon damage' );
			if ( exceptional ) {
				addEffect( 'Exceptional crafting', 'Arms Lore ' + draft.armsLore + ' · Crafter level ' + draft.crafter +
					( speedBonus ? ' · +' + speedBonus + ' weapon speed' : '' ) );
			}
			if ( Object.keys( ore.elements ).length ) {
				addEffect( 'Damage mix', oreDamage( ore.elements ) );
			}
			if ( ore.slays.length ) {
				addEffect( 'Material slayer', ore.slays.includes( 'WhoKnows' ) ?
					'Random slayer family on each hit.' : 'Double damage against matching ' + ore.slays.join( ', ' ) + ' targets.' );
			}
		}
		renderEffects();
		const current = new URL( location.href );
		setBuildParams( current );
		setComparisonParam( current, sharedPin );
		history.replaceState( { ...history.state, zhoCraftOfOmega: drafts }, '', current );
		for ( const link of shardLinks ) {
			const url = new URL( link.href );
			setBuildParams( url );
			link.href = url.href;
		}
	}

	saveButton.addEventListener( 'click', () => {
		sharedPin = null;
		const saved = storePinned( currentBuild );
		render();
		status.textContent = saved ? 'Build saved for comparison on this shard.' : 'Build pinned for this page.';
	} );
	removeButton.addEventListener( 'click', () => {
		if ( sharedPin ) {
			sharedPin = null;
			pinned = null;
		} else {
			storePinned( null );
		}
		render();
		saveButton.focus();
		status.textContent = 'Saved build removed from the comparison.';
	} );
	copyButton.addEventListener( 'click', async () => {
		const url = new URL( shareUrl, location.origin );
		setBuildParams( url );
		setComparisonParam( url, pinned );
		try {
			await navigator.clipboard.writeText( url.href );
			linkField.hidden = true;
			status.textContent = pinned ? 'Comparison link copied.' : 'Build link copied.';
		} catch {
			linkField.value = url.href;
			linkField.hidden = false;
			linkField.select();
			status.textContent = pinned ? 'Copy the selected link to share this comparison.' :
				'Copy the selected link to share this build.';
		}
	} );

	function setComparisonParam( url, entry ) {
		if ( entry ) {
			url.searchParams.set( 'compare', JSON.stringify( entry ) );
		} else {
			url.searchParams.delete( 'compare' );
		}
	}

	function setBuildParams( url ) {
		const draft = drafts[ mode ];
		url.searchParams.set( 'mode', mode );
		url.searchParams.set( 'q', mode === 'non-crafted' && draft.variant ? draft.variant : draft.base );
		url.searchParams.set( 'base', draft.base );
		url.searchParams.set( 'dexterity', dexterity );
		const keys = mode === 'crafted' ? [ 'ore', 'quality' ] : [ 'modifier', 'effect' ];
		if ( mode === 'crafted' && draft.quality === 'exceptional' ) {
			keys.push( 'armsLore', 'crafter' );
		}
		if ( controls.blood ) {
			keys.push( 'blood', 'theurgy' );
		}
		for ( const field of [ 'ore', 'quality', 'armsLore', 'crafter', 'modifier', 'effect', 'blood', 'theurgy' ] ) {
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
		if ( controls[ field ] !== event.target ) {
			return;
		}
		const draft = drafts[ mode ];
		if ( field === 'base' ) {
			const grade = weapons[ draft.base ].variants[ draft.variant ]?.label;
			draft.variant = Object.entries( weapons[ value ].variants ).find( ( [ , variant ] ) => variant.label === grade )?.[ 0 ] ?? '';
		}
		draft[ field ] = field === 'armsLore' ? normalizeDexterity( value, draft.armsLore ) : value;
		updateControls();
		render();
	} );
	dexInput.addEventListener( 'input', () => {
		if ( Number.isInteger( dexInput.valueAsNumber ) && dexInput.validity.valid ) {
			dexterity = dexInput.valueAsNumber;
			render();
		}
	} );
	dexInput.addEventListener( 'change', () => {
		dexterity = normalizeDexterity( dexInput.value, dexterity );
		dexInput.value = dexterity;
		render();
	} );
	updateControls();
	render();
	window.addEventListener( 'pageshow', () => {
		dexInput.value = dexterity;
		updateControls();
		render();
	} );
	root.hidden = false;
} );
