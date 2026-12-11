<?php

namespace MediaWiki\Extension\ZhoPolSync;

use CargoUtils;
use MediaWiki\Html\Html;
use MediaWiki\Linker\LinkRenderer;
use MediaWiki\MediaWikiServices;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\Title\Title;

final class SpecialCatalog extends SpecialPage {
    private const CATEGORY_PAGE_SIZE = 100;
    private const SEARCH_PAGE_SIZE = 50;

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
        if ( $kind === 'item' && ( $counts = PlayerItemCatalog::counts( $shard ) ) ) {
            $this->showPlayerItems( $shard, $search, $counts );
            return;
        }
        $category = $kind === 'npc' ? mb_substr( trim( $this->getRequest()->getVal( 'category', '' ) ), 0, 80 ) : '';
        $browseCategories = $kind === 'npc' && $category === '' && $search === '';
        $offset = max( 0, $this->getRequest()->getInt( 'offset' ) );
        $categoryIndex = $browseCategories || $category !== '' ? NpcCategories::browseIndex( $shard ) : [];
        $form = $this->searchForm( $shard, $kind, $search, $category );
        $breadcrumb = $kind === 'npc' ?
            CatalogShard::npcBreadcrumb( $shard, $category, $search !== '' ? 'Search results' : null ) : '';
        $navigation = $breadcrumb . CatalogShard::nav( $shard, $kind, $search, $category );
        if ( $browseCategories ) {
            $output->addHTML( $navigation . $form . self::categoryTiles( $shard, $categoryIndex ) );
            return;
        }

        $keys = $category !== '' ? array_merge( ...array_values( $categoryIndex[$category] ?? [] ) ) : null;
        $pages = '';
        $pageSize = $category !== '' ? self::CATEGORY_PAGE_SIZE : self::SEARCH_PAGE_SIZE;
        if ( $category !== '' ) {
            $matches = NpcVariants::matchingProfiles( $search, $shard, $keys );
            $pageCount = max( 1, (int)ceil( count( $matches ) / $pageSize ) );
            $page = min( $pageCount, max( 1, $this->getRequest()->getInt( 'page', intdiv( $offset, $pageSize ) + 1 ) ) );
            $result = array_slice( $matches, ( $page - 1 ) * $pageSize, $pageSize );
            $pages = $this->categoryPages( $shard, $category, $search, $page, $pageCount );
        } else {
            $query = $kind === 'npc' ? null : Catalog::search( $kind, $search, $shard );
            if ( $kind === 'skill' ) {
                $db = CargoUtils::getDB();
                $playable = $db->buildLike( $db->anyString(), '"client_placeholder":false', $db->anyString() );
                $reserved = implode( ',', ClassSkillProfiles::CLIENT_PLACEHOLDERS );
                $query->andWhere( "(skill_id NOT IN ($reserved) OR detail $playable)" );
            }
            $result = $kind === 'npc' ? NpcVariants::search( $search, $shard, $offset, $pageSize + 1 ) :
                $query->offset( $offset )->limit( $pageSize + 1 )->caller( __METHOD__ )->fetchResultSet();
        }
        $items = '';
        $index = 0;
        $profileContext = $category !== '' ? [ 'category' => $category, 'shard' => $shard ] :
            ( $kind === 'npc' && $shard === 'all' ? [ 'shard' => $shard ] : [] );
        foreach ( $result as $row ) {
            if ( $index++ === $pageSize ) {
                break;
            }
            $items .= self::resultItem( $this->getLinkRenderer(), $kind, $row, $profileContext );
        }
        if ( $category === '' ) {
            foreach ( [ 'Previous' => $offset - $pageSize, 'Next' => $offset + $pageSize ] as $label => $next ) {
                if ( $next >= 0 && ( $label !== 'Next' || $index > $pageSize ) ) {
                    $pages .= Html::element( 'a', [
                        'href' => $this->getPageTitle()->getLocalURL(
                            [ 'shard' => $shard, 'type' => $kind, 'q' => $search, 'offset' => $next ]
                        ),
                    ], $label );
                }
            }
        }
        $heading = $kind === 'class' ? Html::element( 'h2', [], 'Classes' ) : '';
        if ( $category !== '' ) {
            $heading = Html::element( 'h2', [], $category );
        } elseif ( $shard === CatalogShard::OMEGA25 && $kind === 'item' ) {
            $heading = Html::element( 'a', [
                'href' => Title::makeTitle( NS_CATEGORY, 'Omega 2.5 Items' )->getLocalURL(),
            ], 'Browse Omega 2.5 Items' );
        }
        $empty = $category !== '' && !isset( $categoryIndex[$category] ) ? 'This category has no NPCs on the selected shard.' :
            ( $search === '' ? 'No records have been imported in this section.' : 'No records match your search.' );
        $output->addHTML( $navigation . $form . $heading .
            ( $items === '' ? Html::element( 'p', [], $empty ) : Html::rawElement( 'ul', [
                'class' => $category !== '' || $kind === 'class' ? 'zho-catalog-npc-grid' : 'zho-pol-directory',
            ], $items ) ) . ( $pages === '' ? '' : Html::rawElement( 'nav', [
                'class' => $category !== '' ? 'zho-pol-nav zho-catalog-pages' : 'zho-pol-nav',
                'aria-label' => 'Result pages',
            ], $pages ) ) );
    }

    private function showPlayerItems( string $shard, string $search, array $counts ): void {
        $request = $this->getRequest();
        $category = $request->getVal( 'category', '' );
        $category = isset( PlayerItemCatalog::CATEGORIES[$category] ) ? $category : '';
        $source = $request->getVal( 'source', '' );
        $source = isset( PlayerItemCatalog::SOURCES[$source] ) ? $source : '';
        $title = $this->getPageTitle();
        $navigation = PlayerItemCatalog::breadcrumb( $shard, $category ) .
            CatalogShard::nav( $shard, 'item', $search, $category );
        $options = Html::element( 'option', [ 'value' => '' ], 'Any source' );
        foreach ( PlayerItemCatalog::SOURCES as $key => $label ) {
            $options .= Html::element( 'option', [ 'value' => $key, 'selected' => $source === $key ], $label );
        }
        $form = Html::rawElement( 'form', [
            'method' => 'get', 'action' => $title->getLocalURL(), 'class' => 'zho-catalog-search', 'role' => 'search',
        ], Html::hidden( 'title', $title->getPrefixedText() ) . Html::hidden( 'type', 'item' ) .
            Html::hidden( 'shard', $shard ) . Html::hidden( 'category', $category ) .
            Html::element( 'label', [ 'for' => 'zho-item-query' ], 'Item name' ) .
            Html::input( 'q', $search, 'search', [ 'id' => 'zho-item-query', 'maxlength' => 100 ] ) .
            Html::element( 'label', [ 'for' => 'zho-item-source' ], 'How to get it' ) .
            Html::rawElement( 'select', [ 'name' => 'source', 'id' => 'zho-item-source' ], $options ) .
            Html::element( 'button', [ 'type' => 'submit' ], 'Search' ) );
        $output = $this->getOutput();
        if ( $category === '' && $search === '' && $source === '' ) {
            $tiles = '';
            foreach ( PlayerItemCatalog::CATEGORIES as $key => $label ) {
                if ( !isset( $counts[$key] ) ) {
                    continue;
                }
                $tiles .= Html::rawElement( 'li', [], Html::rawElement( 'a', [
                    'href' => CatalogShard::catalogUrl( $shard, 'item', '', $key ),
                ], Html::element( 'strong', [], $label ) .
                    Html::element( 'small', [], $counts[$key] . ( $counts[$key] === 1 ? ' item' : ' items' ) ) ) );
            }
            $output->addHTML( $navigation . $form . Html::element( 'h2', [], 'Browse items' ) .
                Html::rawElement( 'ul', [ 'class' => 'zho-catalog-category-grid' ], $tiles ) );
            return;
        }

        $offset = max( 0, $request->getInt( 'offset' ) );
        $size = self::SEARCH_PAGE_SIZE;
        $rows = PlayerItemCatalog::query( $shard, $search, $category, $source, [ 'entity_key', 'label', 'detail' ] )
            ->offset( $offset )->limit( $size + 1 )->caller( __METHOD__ )->fetchResultSet();
        $cards = '';
        $count = 0;
        foreach ( $rows as $row ) {
            if ( $count++ === $size ) {
                break;
            }
            $data = PlayerItemCatalog::data( $row );
            $types = array_intersect_key( PlayerItemCatalog::SOURCES, $data['sources'] ?? [] );
            $detail = PlayerItemCatalog::CATEGORIES[$data['category']] ?? '';
            if ( $shard === 'all' ) {
                $detail .= ' · ' . CatalogShard::LABELS[CatalogShard::forKey( $row->entity_key )];
            }
            $item = Catalog::publicTitle( 'item', $row->entity_key );
            $cards .= Html::rawElement( 'li', [], Html::element( 'a', [ 'href' => $item->getLocalURL() ],
                PlayerItemCatalog::label( $row ) ) .
                Html::element( 'small', [], $detail . ( $types ? ' · ' . implode( ', ', $types ) : '' ) ) );
        }
        $paging = '';
        foreach ( [ 'Previous' => $offset - $size, 'Next' => $offset + $size ] as $label => $next ) {
            if ( $next >= 0 && ( $label !== 'Next' || $count > $size ) ) {
                $paging .= Html::element( 'a', [ 'href' => $title->getLocalURL( [
                    'shard' => $shard, 'type' => 'item', 'category' => $category, 'source' => $source,
                    'q' => $search, 'offset' => $next,
                ] ) ], $label );
            }
        }
        $output->addHTML( $navigation . $form .
            Html::element( 'h2', [], PlayerItemCatalog::CATEGORIES[$category] ?? 'Items' ) .
            ( $cards === '' ? Html::element( 'p', [], 'No items match these filters.' ) :
                Html::rawElement( 'ul', [ 'class' => 'zho-catalog-npc-grid' ], $cards ) ) .
            ( $paging === '' ? '' : Html::rawElement( 'nav', [
                'class' => 'zho-pol-nav zho-catalog-pages', 'aria-label' => 'Result pages',
            ], $paging ) ) );
    }

    private function categoryPages( string $shard, string $category, string $search, int $page, int $last ): string {
        if ( $last === 1 ) {
            return '';
        }
        $url = fn ( int $number ) => $this->getPageTitle()->getLocalURL( [
            'shard' => $shard, 'type' => 'npc', 'category' => $category, 'q' => $search, 'page' => $number,
        ] );
        $links = $page > 1 ? Html::element( 'a', [ 'href' => $url( $page - 1 ), 'rel' => 'prev' ], 'Previous' ) : '';
        for ( $number = 1; $number <= $last; $number++ ) {
            $links .= $number === $page ?
                Html::element( 'span', [ 'aria-current' => 'page' ], (string)$number ) :
                Html::element( 'a', [ 'href' => $url( $number ), 'aria-label' => "Page $number" ], (string)$number );
        }
        if ( $page < $last ) {
            $links .= Html::element( 'a', [ 'href' => $url( $page + 1 ), 'rel' => 'next' ], 'Next' );
        }
        return $links;
    }

    private function searchForm( string $shard, string $kind, string $search, string $category ): string {
        $title = $this->getPageTitle();
        return Html::rawElement( 'form', [
            'method' => 'get', 'action' => $title->getLocalURL(), 'class' => 'zho-catalog-search', 'role' => 'search'
        ], Html::hidden( 'title', $title->getPrefixedText() ) . Html::hidden( 'type', $kind ) .
            Html::hidden( 'shard', $shard ) .
            ( $category !== '' ? Html::hidden( 'category', $category ) : '' ) .
            Html::element( 'label', [ 'for' => 'zho-catalog-query' ],
                $category !== '' ? 'Search ' . $category : 'Search this section' ) .
            Html::input( 'q', $search, 'search', [ 'id' => 'zho-catalog-query', 'maxlength' => 100 ] ) .
            Html::element( 'button', [ 'type' => 'submit' ], 'Search' ) );
    }

    private static function categoryTiles( string $shard, array $index ): string {
        if ( !$index ) {
            return Html::element( 'p', [], 'No NPCs have been imported for the selected shard.' );
        }
        $tiles = '';
        foreach ( $index as $category => $groups ) {
            $count = count( $groups );
            $tiles .= Html::rawElement( 'li', [], Html::rawElement( 'a', [
                'href' => CatalogShard::catalogUrl( $shard, 'npc', '', $category ),
            ], Html::element( 'strong', [], $category ) .
                Html::element( 'small', [], $count . ( $count === 1 ? ' NPC' : ' NPCs' ) ) ) );
        }
        return Html::element( 'h2', [], 'Browse NPC categories' ) .
            Html::rawElement( 'ul', [ 'class' => 'zho-catalog-category-grid' ], $tiles );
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

    private static function resultItem( LinkRenderer $renderer, string $kind, object $row, array $query = [] ): string {
        $title = Catalog::publicTitle( $kind, $row->entity_key );
        $label = CatalogShard::profileLabel( $kind, $row );
        $shard = CatalogShard::LABELS[CatalogShard::forKey( $row->entity_key )];
        return Html::rawElement( 'li', [],
            $renderer->makeKnownLink( $title, $label, [], $query ) . Html::element( 'small', [],
                in_array( $kind, [ 'npc', 'class', 'skill' ], true ) ?
                    $shard : $shard . ' · ' . CatalogShard::rawKey( $row->entity_key ) ) );
    }
}
