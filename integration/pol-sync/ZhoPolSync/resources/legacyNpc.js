mw.hook( 'wikipage.content' ).add( ( $content ) => {
    if ( !$content[ 0 ] || !document.querySelector( '.zho-pol-legacy-links' ) ) {
        return;
    }
    for ( const card of $content[ 0 ].querySelectorAll( '.uo-profile-card' ) ) {
        if ( card.closest( '.zho-pol-legacy-profile' ) ) {
            continue;
        }
        const disclosure = document.createElement( 'details' );
        disclosure.className = 'zho-pol-legacy-profile';
        const summary = document.createElement( 'summary' );
        summary.textContent = 'Previous NPC profile';
        card.before( disclosure );
        disclosure.append( summary, card );
    }
} );
