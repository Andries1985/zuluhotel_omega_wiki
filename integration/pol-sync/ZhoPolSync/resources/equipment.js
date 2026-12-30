( function () {
	'use strict';

	const estimateDps = require( './weaponDps.js' );
	const storageKey = ( shard ) => 'zho-equipment-preferences:' + shard;

	function readSaved( shard ) {
		try {
			return JSON.parse( window.localStorage.getItem( storageKey( shard ) ) ) || {};
		} catch ( e ) {
			return {};
		}
	}

	function validDexterity( value, max = Infinity ) {
		return typeof value === 'string' && /^\d{1,5}$/.test( value ) &&
			Number( value ) <= max ? String( Number( value ) ) : '';
	}

	const itemDps = document.querySelector( '[data-zho-weapon-dps]' );
	if ( itemDps ) {
		const { shard, damage, speed, parameters } = JSON.parse( itemDps.dataset.zhoWeaponDps );
		const update = () => {
			const saved = validDexterity( readSaved( shard ).dexterity, parameters.maxDexterity );
			const dexterity = saved === '' ? parameters.defaultDexterity : Number( saved );
			const estimate = estimateDps( damage, speed, dexterity, parameters );
			itemDps.textContent = estimate === '—' ? estimate : estimate + ' at ' + dexterity + ' Dexterity';
		};
		update();
		window.addEventListener( 'pageshow', update );
		window.addEventListener( 'storage', ( event ) => {
			if ( event.key === null || event.key === storageKey( shard ) ) {
				update();
			}
		} );
	}

	const form = document.getElementById( 'zho-equipment-form' );
	if ( !form ) {
		return;
	}

	const shard = form.elements.namedItem( 'shard' );
	const primaryClass = form.elements.namedItem( 'class' );
	const strength = form.elements.namedItem( 'strength' );
	const equippable = form.elements.namedItem( 'equippable' );
	const dexterity = form.elements.namedItem( 'dexterity' );
	const minimumDps = form.elements.namedItem( 'minDps' );
	const defaultDexterity = dexterity?.dataset.defaultDexterity;
	const classOptions = new Set( Array.from( primaryClass.options, ( option ) => option.value ) );
	const maxDexterity = dexterity ? Number( dexterity.max ) : Infinity;

	function validMinimumDps( value ) {
		return typeof value === 'string' && /^(?:\d+|\d*\.\d)$/.test( value ) &&
			Number.isFinite( Number( value ) ) ? value : '';
	}

	function readPreferences() {
		const saved = readSaved( shard.value );
		return {
			class: classOptions.has( saved.class ) ? saved.class : '',
			strength: typeof saved.strength === 'string' &&
				/^\d{1,5}$/.test( saved.strength ) && Number( saved.strength ) <= 6000 ? saved.strength : '',
			equippable: saved.equippable === true,
			dexterity: validDexterity( saved.dexterity, maxDexterity ),
			minDps: validMinimumDps( saved.minDps )
		};
	}

	const saved = readPreferences();
	const url = new URL( window.location.href );
	let restore = false;
	for ( const [ name, value ] of Object.entries( {
		class: saved.class,
		strength: saved.strength,
		equippable: saved.equippable ? '1' : '',
		dexterity: dexterity && saved.dexterity !== defaultDexterity ? saved.dexterity : '',
		minDps: minimumDps ? saved.minDps : ''
	} ) ) {
		if ( value !== '' && !url.searchParams.has( name ) ) {
			url.searchParams.set( name, value );
			restore = true;
		}
	}
	if ( restore ) {
		// The server renders the filtered results. Replace the unfiltered visit in history.
		window.location.replace( url.href );
		return;
	}

	shard.addEventListener( 'change', () => {
		const preferences = readPreferences();
		primaryClass.value = preferences.class;
		strength.value = preferences.strength;
		equippable.checked = preferences.equippable;
		if ( dexterity ) {
			dexterity.value = preferences.dexterity || defaultDexterity;
		}
		if ( minimumDps ) {
			minimumDps.value = preferences.minDps;
		}
	} );

	const reset = document.getElementById( 'zho-equipment-reset' );
	if ( reset ) {
		reset.hidden = false;
		reset.addEventListener( 'click', () => {
			try {
				window.localStorage.removeItem( storageKey( shard.value ) );
			} catch ( e ) {
				// Reset the active filters even when browser storage is unavailable.
			}

			const target = new URL( window.location.href );
			target.searchParams.set( 'shard', shard.value );
			for ( const name of [ 'class', 'strength', 'equippable', 'dexterity', 'minDps', 'page', 'offset' ] ) {
				target.searchParams.delete( name );
			}
			target.hash = '';
			window.location.assign( target.href );
		} );
	}

	form.addEventListener( 'formdata', ( event ) => {
		const values = event.formData;
		const checked = values.get( 'equippable' ) === '1';
		// An unchecked HTML checkbox is omitted from GET submissions.
		values.set( 'equippable', checked ? '1' : '0' );
		const previous = readPreferences();
		try {
			window.localStorage.setItem( storageKey( shard.value ), JSON.stringify( {
				class: values.get( 'class' ),
				strength: values.get( 'strength' ),
				equippable: checked,
				dexterity: dexterity ? validDexterity( values.get( 'dexterity' ), maxDexterity ) : previous.dexterity,
				minDps: minimumDps ? validMinimumDps( values.get( 'minDps' ) ) : previous.minDps
			} ) );
		} catch ( e ) {
			// The GET form still works when browser storage is unavailable.
		}
	} );
}() );
