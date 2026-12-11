( function () {
    'use strict';

    mw.hook( 'wikipage.content' ).add( function () {
        const card = document.getElementById( 'zho-npc-card' );
        const controls = card && card.querySelector( '.zho-npc-variants' );
        if ( !controls || controls.dataset.ready ) {
            return;
        }
        controls.dataset.ready = 'true';
        const slideWindow = card.querySelector( '.zho-npc-slide-window' );
        const templates = card.querySelectorAll( '.zho-npc-variant-template' );
        const count = controls.querySelector( '.zho-npc-variant-count' );
        const shardSwitch = document.querySelector( '[data-zho-shard-switch]' );
        const length = templates.length;
        let current = Number( card.dataset.selected );
        let active = slideWindow.firstElementChild;
        let outgoing = null;
        const index = ( step ) => ( current + step + length ) % length;

        controls.addEventListener( 'click', function ( event ) {
            const link = event.target.closest( '[data-step]' );
            if ( !link || event.button || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey ) {
                return;
            }
            event.preventDefault();
            const step = Number( link.dataset.step );
            current = index( step );
            if ( outgoing ) {
                outgoing.remove();
            }
            const previous = active;
            active = templates[current].content.firstElementChild.cloneNode( true );
            if ( shardSwitch ) {
                const { shardHref, shardText } = templates[current].dataset;
                shardSwitch.hidden = !shardHref;
                shardSwitch.textContent = shardText || '';
                if ( shardHref ) {
                    shardSwitch.href = shardHref;
                } else {
                    shardSwitch.removeAttribute( 'href' );
                }
            }
            controls.querySelectorAll( '[data-step]' ).forEach( ( control ) => {
                control.href = templates[index( Number( control.dataset.step ) )].dataset.href;
            } );
            count.textContent = 'Variant ' + ( current + 1 ) + ' of ' + length;
            if ( !active.animate || window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
                previous.replaceWith( active );
                return;
            }
            previous.inert = true;
            previous.classList.add( 'zho-npc-slide-outgoing' );
            outgoing = previous;
            slideWindow.append( active );
            const options = { duration: 230, easing: 'ease-out' };
            const offset = ( direction ) => 'translateX(' + direction * 100 + '%)';
            active.animate( [ { transform: offset( step ) }, { transform: 'none' } ], options );
            const animation = previous.animate( [ { transform: 'none' }, { transform: offset( -step ) } ], options );
            const removePrevious = () => {
                previous.remove();
                if ( outgoing === previous ) {
                    outgoing = null;
                }
            };
            animation.finished.then( removePrevious, removePrevious );
        } );
    } );
}() );
