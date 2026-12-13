'use strict';

$( () => {
	const catalog = document.querySelector( '.zho-pol-search-matches' );
	const results = document.querySelector( '#mw-content-text > .searchresults' );
	if ( !catalog || !results ) {
		return;
	}

	const form = document.querySelector( '.mw-search-form-wrapper > form' );
	form?.addEventListener( 'formdata', ( event ) => {
		event.formData.set( 'shard', catalog.dataset.shard );
	} );

	results.before( catalog );
	const heading = document.createElement( 'h2' );
	heading.textContent = 'Wiki pages';
	results.prepend( heading );
	results.classList.add( 'zho-search-wiki-results' );

	const empty = results.querySelector( '.mw-search-nonefound' );
	if ( empty && catalog.querySelector( '.zho-search-card-grid' ) ) {
		empty.textContent = 'No wiki pages match this search.';
		results.classList.add( 'zho-search-catalog-has-matches' );
	}
} );
