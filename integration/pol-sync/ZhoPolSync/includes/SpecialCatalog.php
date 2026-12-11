<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Html\Html;
use MediaWiki\Linker\LinkRenderer;
use MediaWiki\MediaWikiServices;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\Title\Title;

final class SpecialCatalog extends SpecialPage {
    public function __construct() {
        parent::__construct( 'PolCatalog' );
    }

    public function execute( $subPage ) {
        $this->setHeaders();
        $output = $this->getOutput();
        $output->enableClientCache( false );
        $shard = CatalogShard::selection( $this->getRequest()->getVal( 'shard', CatalogShard::PRIMARY ) );
        $kind = $this->getRequest()->getVal( 'type', 'npc' );
        if ( !isset( Catalog::TYPES[$kind] ) || Catalog::TYPES[$kind][0] === null ) {
            $kind = 'npc';
        }
        $search = mb_substr( trim( $this->getRequest()->getVal( 'q', '' ) ), 0, 100 );
        $offset = max( 0, $this->getRequest()->getInt( 'offset' ) );
        $nav = '';
        foreach ( Catalog::TYPES as $key => [ $id, $label ] ) {
            if ( $id !== null ) {
                $nav .= Html::element( 'a', [
                    'href' => CatalogShard::catalogUrl( $shard, $key, $search ),
                    'aria-current' => $kind === $key ? 'page' : null,
                ], $label );
            }
        }
        $result = $kind === 'npc' ? NpcVariants::search( $search, $shard, $offset, 51 ) :
            Catalog::search( $kind, $search, $shard )->offset( $offset )->limit( 51 )
                ->caller( __METHOD__ )->fetchResultSet();
        $items = '';
        $index = 0;
        foreach ( $result as $row ) {
            if ( $index++ === 50 ) {
                break;
            }
            $items .= self::resultItem( $this->getLinkRenderer(), $kind, $row );
        }
        $pages = '';
        foreach ( [ 'Previous' => $offset - 50, 'Next' => $offset + 50 ] as $label => $next ) {
            if ( $next >= 0 && ( $label !== 'Next' || $index > 50 ) ) {
                $pages .= Html::element( 'a', [
                    'href' => $this->getPageTitle()->getLocalURL( [
                        'shard' => $shard, 'type' => $kind, 'q' => $search, 'offset' => $next,
                    ] )
                ], $label );
            }
        }
        $title = $this->getPageTitle();
        $form = Html::rawElement( 'form', [
            'method' => 'get', 'action' => $title->getLocalURL(), 'class' => 'zho-catalog-search', 'role' => 'search'
        ], Html::hidden( 'title', $title->getPrefixedText() ) . Html::hidden( 'type', $kind ) .
            Html::hidden( 'shard', $shard ) .
            Html::element( 'label', [ 'for' => 'zho-catalog-query' ], 'Search this section' ) .
            Html::input( 'q', $search, 'search', [ 'id' => 'zho-catalog-query', 'maxlength' => 100 ] ) .
            Html::element( 'button', [ 'type' => 'submit' ], 'Search' ) );
        $intro = '';
        if ( $shard === CatalogShard::OMEGA25 && in_array( $kind, [ 'npc', 'item' ], true ) ) {
            $category = $kind === 'npc' ? 'Omega 2.5 NPCs' : 'Omega 2.5 Items';
            $intro = Html::element( 'a', [
                'href' => Title::makeTitle( NS_CATEGORY, $category )->getLocalURL(),
            ], 'Browse ' . $category );
        }
        $output->addHTML( CatalogShard::nav( $shard, $kind, $search ) . $intro .
            Html::rawElement( 'nav', [ 'class' => 'zho-pol-nav' ], $nav ) . $form .
            ( $items === '' ? Html::element( 'p', [], $search === '' ?
                'No records have been imported in this section.' : 'No records match your search.' ) :
                Html::rawElement( 'ul', [ 'class' => 'zho-pol-directory' ], $items ) ) .
            Html::rawElement( 'nav', [ 'class' => 'zho-pol-nav' ], $pages ) );
    }

    public static function prependNpcResults( $specialSearch, $output, string $term ): void {
        $term = preg_replace( '/^NPC:/i', '', trim( $term ) );
        if ( $specialSearch->getRequest()->getInt( 'offset' ) > 0 ||
            !preg_match( "/^[\pL\pN][\pL\pN\s._\/'-]{1,99}$/uD", $term )
        ) {
            return;
        }
        $shard = CatalogShard::selection( $specialSearch->getRequest()->getVal( 'shard', CatalogShard::PRIMARY ) );
        $matches = NpcVariants::search( $term, $shard, 0, 8 );
        $renderer = MediaWikiServices::getInstance()->getLinkRenderer();
        $items = '';
        foreach ( $matches as $row ) {
            $items .= self::resultItem( $renderer, 'npc', $row );
        }
        if ( $items !== '' ) {
            $url = CatalogShard::catalogUrl( $shard, 'npc', $term );
            $output->addHTML( Html::rawElement( 'section', [ 'class' => 'zho-pol-search-matches' ],
                Html::element( 'h2', [], 'NPC catalog matches' ) .
                Html::rawElement( 'ul', [ 'class' => 'zho-pol-directory' ], $items ) .
                Html::element( 'a', [ 'href' => $url ], 'See matches in the Shard catalog' ) ) );
        }
    }

    private static function resultItem( LinkRenderer $renderer, string $kind, object $row ): string {
        $title = Catalog::publicTitle( $kind, $row->entity_key );
        $label = $kind === 'npc' ? NpcVariants::listingLabel( $row->entity_key, $row->label ) : $row->label;
        $shard = CatalogShard::LABELS[CatalogShard::forKey( $row->entity_key )];
        return Html::rawElement( 'li', [],
            $renderer->makeKnownLink( $title, $label ) . Html::element( 'small', [],
                $kind === 'npc' ? $shard : $shard . ' · ' . CatalogShard::rawKey( $row->entity_key ) ) );
    }
}
