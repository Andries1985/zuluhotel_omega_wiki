( function () {
    'use strict';

    function setup() {
        const panel = document.getElementById( 'zho-shopping-list' );
        if ( !panel ) {
            return;
        }
        const { shard, shardLabel } = panel.dataset;
        const key = 'zho.crafting.shopping.v1.' + shard;
        const inventoryKey = 'zho.crafting.onhand.v1.' + shard;
        const empty = document.getElementById( 'zho-shopping-empty' );
        const contents = document.getElementById( 'zho-shopping-contents' );
        const totals = document.getElementById( 'zho-shopping-totals' );
        const saved = document.getElementById( 'zho-shopping-plans' );
        const clear = document.getElementById( 'zho-shopping-clear' );
        const copy = document.getElementById( 'zho-shopping-copy' );
        const copyText = document.getElementById( 'zho-shopping-copy-text' );
        const covered = document.getElementById( 'zho-shopping-covered' );
        const status = document.getElementById( 'zho-shopping-status' );
        const add = document.getElementById( 'zho-shopping-add' );
        let plans = [];
        const materialSources = JSON.parse( panel.dataset.materialSources || '{}' );
        let inventory = new Map();
        let persistent = true;
        const planControls = new Map();

        function validPlan( plan ) {
            return plan && typeof plan.label === 'string' && Array.isArray( plan.materials ) && plan.materials.length > 0 &&
                plan.materials.every( ( material ) => material && typeof material.key === 'string' &&
                    typeof material.name === 'string' && Number.isSafeInteger( material.amount ) && material.amount > 0 );
        }

        function read() {
            if ( persistent ) {
                try {
                    const stored = JSON.parse( window.localStorage.getItem( key ) || '[]' );
                    return Array.isArray( stored ) ?
                        stored.filter( ( plan ) => validPlan( plan ) && typeof plan.id === 'string' ) : [];
                } catch ( error ) {
                    persistent = false;
                }
            }
            return plans;
        }

        function materials() {
            const combined = new Map();
            for ( const plan of plans ) {
                for ( const material of plan.materials ) {
                    const current = combined.get( material.key );
                    if ( current ) {
                        current.amount += material.amount;
                    } else {
                        combined.set( material.key, { ...material } );
                    }
                }
            }
            return Array.from( combined.values() ).sort( ( a, b ) => a.name.localeCompare( b.name ) );
        }

        function readInventory() {
            if ( persistent ) {
                try {
                    const stored = JSON.parse( window.localStorage.getItem( inventoryKey ) || '{}' );
                    return new Map( Object.entries( stored || {} ).filter( ( [ , amount ] ) =>
                        Number.isSafeInteger( amount ) && amount > 0 ) );
                } catch ( error ) {
                    persistent = false;
                }
            }
            return inventory;
        }

        function showStorageStatus() {
            if ( !persistent ) {
                document.getElementById( 'zho-shopping-storage' ).textContent =
                    'Browser storage is unavailable. Changes are available until you leave the page.';
            }
        }

        function stillNeeded( material ) {
            return Math.max( 0, material.amount - ( inventory.get( material.key ) || 0 ) );
        }

        function updateCopyState() {
            copy.disabled = materials().every( ( material ) => stillNeeded( material ) === 0 );
            covered.hidden = !plans.length || !copy.disabled;
            copyText.hidden = true;
        }

        function saveInventory( material, amount ) {
            inventory = readInventory();
            if ( amount > 0 ) {
                inventory.set( material, amount );
            } else {
                inventory.delete( material );
            }
            if ( persistent ) {
                try {
                    window.localStorage.setItem( inventoryKey, JSON.stringify( Object.fromEntries( inventory ) ) );
                } catch ( error ) {
                    persistent = false;
                }
            }
            showStorageStatus();
        }

        function sourceLink( url, text ) {
            const link = document.createElement( 'a' );
            link.href = url;
            link.textContent = text;
            return link;
        }

        function renderMaterials() {
            totals.replaceChildren();
            for ( const material of materials() ) {
                const row = document.createElement( 'tr' );
                const name = document.createElement( 'th' );
                const required = document.createElement( 'td' );
                const onHand = document.createElement( 'td' );
                const needed = document.createElement( 'td' );
                const amount = document.createElement( 'input' );
                const source = materialSources[ material.key ] || {};
                const label = source.url ? sourceLink( source.url, material.name ) : document.createElement( 'span' );
                const reference = document.createElement( 'small' );
                const alternative = document.createElement( 'small' );
                const alternativeLink = source.alternative ? sourceLink( source.alternative.url, '' ) : null;
                row.dataset.material = material.key;
                name.scope = 'row';
                label.className = 'zho-shopping-material-name';
                label.textContent = material.name;
                name.append( label );
                if ( source.guide ) {
                    reference.append( sourceLink( source.guide.url, source.guide.name ) );
                    name.append( reference );
                }
                if ( alternativeLink ) {
                    alternative.append( alternativeLink );
                    name.append( alternative );
                }
                required.textContent = material.amount.toLocaleString();
                amount.type = 'number';
                amount.min = 0;
                amount.max = Number.MAX_SAFE_INTEGER;
                amount.step = 1;
                amount.inputMode = 'numeric';
                amount.value = inventory.get( material.key ) || 0;
                amount.setAttribute( 'aria-label', material.name + ' on hand' );
                onHand.append( amount );
                needed.className = 'zho-shopping-needed';
                needed.setAttribute( 'aria-live', 'polite' );
                function updateNeeded() {
                    const shortage = stillNeeded( material );
                    needed.textContent = shortage.toLocaleString();
                    if ( alternativeLink ) {
                        const conversion = source.alternative;
                        alternative.hidden = shortage === 0;
                        alternativeLink.textContent = conversion.verb + ' ' +
                            Math.ceil( shortage / conversion.yield ).toLocaleString() + ' × ' + conversion.name;
                    }
                }
                updateNeeded();
                row.append( name, required, onHand, needed );
                totals.append( row );
                amount.addEventListener( 'input', () => {
                    const value = Number.isFinite( amount.valueAsNumber ) ?
                        Math.max( 0, Math.min( Number.MAX_SAFE_INTEGER, Math.trunc( amount.valueAsNumber ) ) ) : 0;
                    saveInventory( material.key, value );
                    updateNeeded();
                    status.textContent = '';
                    updateCopyState();
                } );
                amount.addEventListener( 'change', () => {
                    amount.value = inventory.get( material.key ) || 0;
                } );
            }
            updateCopyState();
        }

        function parseLabel( label ) {
            const parts = /^([0-9,]+) × (.+)$/.exec( label );
            return parts ? [ Number( parts[ 1 ].replace( /,/g, '' ) ), parts[ 2 ] ] : [ 0, label ];
        }

        function groupedPlans() {
            const groups = new Map();
            for ( const plan of plans ) {
                const [ quantity, recipeName ] = parseLabel( plan.label );
                const canGroup = Number.isSafeInteger( quantity ) && quantity > 0 &&
                    plan.materials.every( ( material ) => material.amount % quantity === 0 );
                const name = canGroup ? recipeName : plan.label;
                const unitMaterials = canGroup ? plan.materials.map( ( material ) => ( {
                    ...material,
                    amount: material.amount / quantity
                } ) ).sort( ( a, b ) => a.key.localeCompare( b.key ) ) : [];
                const identity = canGroup ?
                    JSON.stringify( [ name, unitMaterials.map( ( material ) => [ material.key, material.amount ] ) ] ) :
                    JSON.stringify( [ plan.id ] );
                if ( !groups.has( identity ) ) {
                    groups.set( identity, { identity, name, quantity: 0, unitMaterials, ids: new Set() } );
                }
                const group = groups.get( identity );
                group.quantity += canGroup ? quantity : 0;
                group.ids.add( plan.id );
            }
            return Array.from( groups.values() );
        }

        function focusAfterRemoval( identity ) {
            const next = planControls.get( identity );
            if ( next ) {
                next.focus();
            } else if ( plans.length && !copy.disabled ) {
                copy.focus();
            } else {
                panel.tabIndex = -1;
                panel.focus();
            }
        }

        function removeOne( group ) {
            const next = read();
            const index = next.findIndex( ( plan ) => group.ids.has( plan.id ) );
            if ( index === -1 ) {
                plans = next;
                render();
                focusAfterRemoval( group.identity );
                return;
            }
            const plan = next[ index ];
            const [ quantity ] = parseLabel( plan.label );
            if ( quantity === 1 ) {
                next.splice( index, 1 );
            } else {
                const remaining = quantity - 1;
                next[ index ] = {
                    ...plan,
                    label: remaining + ' × ' + group.name,
                    materials: plan.materials.map( ( material ) => ( {
                        ...material,
                        amount: ( material.amount / quantity ) * remaining
                    } ) )
                };
            }
            save( next );
            status.textContent = 'Removed 1 × ' + group.name + '.';
            focusAfterRemoval( group.identity );
        }

        function render() {
            empty.hidden = plans.length !== 0;
            contents.hidden = plans.length === 0;
            copy.hidden = plans.length === 0;
            showStorageStatus();
            renderMaterials();
            saved.replaceChildren();
            planControls.clear();
            const groups = groupedPlans();
            const names = new Map();
            for ( const group of groups ) {
                names.set( group.name, ( names.get( group.name ) || 0 ) + 1 );
            }
            for ( const group of groups ) {
                const label = group.quantity > 0 ? group.quantity.toLocaleString() + ' × ' + group.name : group.name;
                const details = names.get( group.name ) > 1 && group.unitMaterials.length ?
                    group.unitMaterials.map( ( material ) => material.amount + ' × ' + material.name ).join( ', ' ) + ' each' : '';
                const line = document.createElement( 'li' );
                const description = document.createElement( 'div' );
                const heading = document.createElement( 'strong' );
                const controls = document.createElement( 'div' );
                description.className = 'zho-shopping-plan-name';
                controls.className = 'zho-shopping-plan-controls';
                heading.textContent = label;
                description.append( heading );
                if ( details ) {
                    const note = document.createElement( 'small' );
                    note.textContent = details;
                    description.append( note );
                }
                const remove = document.createElement( 'button' );
                remove.type = 'button';
                remove.textContent = group.quantity > 1 ? 'Remove all' : 'Remove';
                remove.className = 'zho-crafting-secondary';
                remove.setAttribute( 'aria-label', [ remove.textContent, label, details ].filter( Boolean ).join( ' ' ) );
                remove.addEventListener( 'click', () => {
                    save( read().filter( ( entry ) => !group.ids.has( entry.id ) ) );
                    status.textContent = 'Removed ' + label + '.';
                    focusAfterRemoval( group.identity );
                } );
                if ( group.quantity > 1 ) {
                    const decrement = document.createElement( 'button' );
                    decrement.type = 'button';
                    decrement.textContent = '−1';
                    decrement.className = 'zho-crafting-secondary zho-shopping-step';
                    decrement.setAttribute( 'aria-label', [ 'Remove one from', label, details ].filter( Boolean ).join( ' ' ) );
                    decrement.addEventListener( 'click', () => removeOne( group ) );
                    controls.append( decrement );
                    planControls.set( group.identity, decrement );
                } else {
                    planControls.set( group.identity, remove );
                }
                controls.append( remove );
                line.append( description, controls );
                saved.append( line );
            }
        }

        function save( next ) {
            plans = next;
            if ( persistent ) {
                try {
                    window.localStorage.setItem( key, JSON.stringify( plans ) );
                } catch ( error ) {
                    persistent = false;
                }
            }
            render();
        }

        if ( add ) {
            const plan = JSON.parse( add.dataset.plan );
            if ( validPlan( plan ) ) {
                document.getElementById( 'zho-shopping-actions' ).hidden = false;
                add.addEventListener( 'click', () => {
                    const id = typeof window.crypto.randomUUID === 'function' ?
                        window.crypto.randomUUID() : Date.now() + '-' + Math.random();
                    save( [ ...read(), { ...plan, id } ] );
                    document.getElementById( 'zho-shopping-add-status' ).textContent = 'Added ' + plan.label + '.';
                } );
            }
        }

        clear.addEventListener( 'click', () => {
            save( [] );
            status.textContent = 'Shopping list cleared.';
            panel.tabIndex = -1;
            panel.focus();
        } );
        copy.addEventListener( 'click', async () => {
            const lines = [];
            for ( const material of materials() ) {
                const needed = stillNeeded( material );
                if ( needed > 0 ) {
                    lines.push( needed + ' × ' + material.name );
                }
            }
            if ( !lines.length ) {
                return;
            }
            const text = [ shardLabel + ' materials still needed', ...lines ].join( '\n' );
            try {
                await navigator.clipboard.writeText( text );
                status.textContent = 'Remaining materials copied.';
            } catch ( error ) {
                copyText.hidden = false;
                copyText.value = text;
                copyText.focus();
                copyText.select();
                status.textContent = 'Select Copy in your browser to copy the highlighted list.';
            }
        } );
        window.addEventListener( 'storage', ( event ) => {
            if ( event.key === inventoryKey || event.key === null ) {
                inventory = readInventory();
            }
            if ( event.key === key || event.key === null ) {
                plans = read();
                render();
            } else if ( event.key === inventoryKey ) {
                renderMaterials();
            }
        } );
        plans = read();
        inventory = readInventory();
        render();
        panel.hidden = false;
    }

    if ( document.readyState === 'loading' ) {
        document.addEventListener( 'DOMContentLoaded', setup, { once: true } );
    } else {
        setup();
    }
}() );
