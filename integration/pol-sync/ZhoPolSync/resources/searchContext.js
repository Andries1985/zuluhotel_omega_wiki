'use strict';

const shard = mw.config.get( 'wgZhoSearchShard' ) || 'all';

document.addEventListener( 'formdata', ( event ) => {
	if ( event.target.closest( '.vector-search-box' ) ) {
		event.formData.set( 'shard', shard );
		event.formData.set( 'fulltext', '1' );
	}
}, true );

module.exports = shard;
