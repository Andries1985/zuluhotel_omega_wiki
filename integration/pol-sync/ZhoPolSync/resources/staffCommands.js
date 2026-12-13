( function () {
    'use strict';

    if ( !navigator.clipboard ) {
        return;
    }

    document.querySelectorAll( '.zho-staff-copy' ).forEach( ( button ) => {
        button.hidden = false;
        button.addEventListener( 'click', async () => {
            const command = button.dataset.command;
            try {
                await navigator.clipboard.writeText( command );
                mw.notify( 'Copied ' + command, { tag: 'zho-staff-copy' } );
            } catch ( error ) {
                mw.notify( 'Clipboard unavailable. You can select and copy ' + command + ' manually.',
                    { type: 'error', tag: 'zho-staff-copy' } );
            }
        } );
    } );
}() );
