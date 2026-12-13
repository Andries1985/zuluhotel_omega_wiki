'use strict';

const shard = require( 'ext.zhopolsync.searchContext' );
const vectorSearch = require( 'skins.vector.search' );
const { restSearchClient, urlGenerator } = require( 'mediawiki.skinning.typeaheadSearch' );

function init() {
	const base = mw.config.get( 'wgScriptPath' ) + '/rest.php';
	const nativeUrls = urlGenerator( mw.config.get( 'wgScript' ) );
	const urls = {
		generateUrl: ( result, params = { title: 'Special:Search' } ) =>
			nativeUrls.generateUrl( result, typeof result === 'string' ? { ...params, shard } : params )
	};
	const native = restSearchClient( base, urls );
	let active;
	vectorSearch.init( {
		fetchByTitle( query, limit, showDescription ) {
			active?.abort();
			const controller = new AbortController();
			let fallback;
			const abort = () => {
				controller.abort();
				fallback?.abort();
			};
			const fetchNative = () => {
				fallback = native.fetchByTitle( query, limit, showDescription );
				return fallback.fetch.then( ( response ) => ( {
					...response,
					results: response.results.filter( ( item ) => !item.key.startsWith( 'NPC:' ) &&
						!item.thumbnail?.url?.includes( '/zho-npc-search-previews/' ) &&
						!item.thumbnail?.url?.endsWith( '/extensions/ZhoPolSync/resources/logo.png' ) )
				} ) );
			};
			const params = new URLSearchParams( { q: query, shard, limit } );
			const result = fetch( base + '/zhopolsync/v1/npc-suggestions?' + params, {
				signal: controller.signal,
				headers: { accept: 'application/json' }
			} ).then( ( response ) => {
				if ( !response.ok ) {
					throw new Error( 'NPC suggestions unavailable' );
				}
				return response.json();
			} ).then( ( { pages } ) => {
				if ( pages.length === 0 ) {
					return null;
				}
				return {
					query,
					searchId: null,
					results: pages.map( ( page ) => ( {
						id: page.id,
						value: page.id,
						key: page.key,
						title: page.title,
						label: page.title,
						description: page.description,
						url: page.url,
						thumbnail: page.thumbnail || undefined
					} ) )
				};
			} ).catch( ( error ) => {
				if ( controller.signal.aborted ) {
					throw error;
				}
				return null;
			} ).then( ( npcResults ) => npcResults || fetchNative() );
			active = { abort, fetch: result };
			return active;
		}
	}, urls );
}

module.exports = { init };
