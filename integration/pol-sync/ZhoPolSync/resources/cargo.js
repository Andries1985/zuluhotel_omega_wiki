( function () {
    'use strict';

    mw.hook( 'wikipage.content' ).add( function ( $content ) {
        $content.find( 'table.cargoTable' ).each( function () {
            if ( this.parentElement.classList.contains( 'zho-cargo-scroll' ) ) {
                return;
            }
            const region = document.createElement( 'div' );
            region.className = 'zho-cargo-scroll';
            region.tabIndex = 0;
            region.setAttribute( 'role', 'region' );
            region.setAttribute( 'aria-label', 'Cargo table' );
            this.before( region );
            region.appendChild( this );
        } );
    } );
}() );
