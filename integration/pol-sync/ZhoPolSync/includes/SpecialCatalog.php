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
    public const CRAFTS = [
        'alchemy' => 'Alchemy', 'blacksmithy' => 'Blacksmithy', 'bowcraft' => 'Bowcraft and Fletching',
        'carpentry' => 'Carpentry', 'cooking' => 'Cooking', 'inscription' => 'Inscription',
        'tailoring' => 'Tailoring', 'tinkering' => 'Tinkering',
    ];

    public function __construct() {
        parent::__construct( 'PolCatalog' );
    }

    public function execute( $subPage ) {
        $this->setHeaders();
        $output = $this->getOutput();
        $output->enableClientCache( false );
        $shard = CatalogShard::selection( $this->getRequest()->getVal( 'shard', CatalogShard::PRIMARY ) );
        $kind = $this->getRequest()->getVal( 'type', 'npc' );
        if ( $kind === 'overview' ) {
            $this->showOverview( $shard );
            return;
        }
        if ( $kind === EquipmentFinder::SECTION ) {
            $output->setPageTitle( 'Equipment Finder' );
            $output->addModules( 'ext.zhopolsync.equipment' );
            $output->addModuleStyles( [ 'ext.zhopolsync.progression.styles', 'ext.zhopolsync.equipment.styles' ] );
            $output->addHTML( EquipmentFinder::render( $shard, $this->getRequest() ) );
            return;
        }
        if ( $kind === CraftOfOmega::SECTION ) {
            $output->setPageTitle( 'Craft of Omega' );
            $output->addModules( 'ext.zhopolsync.craftOfOmega' );
            $output->addModuleStyles( 'ext.zhopolsync.craftOfOmega.styles' );
            $output->addHTML( CatalogShard::breadcrumb( $shard, 'recipe', '', 'Craft of Omega' ) .
                CraftOfOmega::render( $shard, $this->getRequest()->getVal( 'q', '' ) ) );
            return;
        }
        if ( isset( CraftingPlanner::PROFESSIONS[$kind] ) ) {
            $label = CraftingPlanner::PROFESSIONS[$kind] . ' planner';
            $output->setPageTitle( $label . ' (' . CatalogShard::LABELS[$shard] . ')' );
            $output->addModules( 'ext.zhopolsync.shopping' );
            $planner = match ( $kind ) {
                'smithing' => BlacksmithyPlanner::render( $shard, $this->getRequest() ),
                'tailoring' => TailoringPlanner::render( $shard, $this->getRequest() ),
                'carpentry' => CarpentryPlanner::render( $shard, $this->getRequest() ),
            };
            $output->addHTML( CatalogShard::breadcrumb( $shard, 'recipe', '', $label ) .
                CatalogShard::nav( $shard, $kind ) . CraftingPlanner::navigation( $shard, $kind ) . $planner );
            return;
        }
        if ( $kind === 'house' ) {
            $output->setPageTitle( 'Housing (' . CatalogShard::LABELS[$shard] . ')' );
            $output->addHTML( CatalogShard::breadcrumb( $shard, 'house' ) . CatalogShard::nav( $shard, 'house' ) .
                Html::element( 'p', [], 'Prices are for deeds sold by the configured vendors.' ) .
                HousingCatalog::gallery( $shard, $this->getRequest(), $this->getPageTitle() ) );
            return;
        }
        if ( $kind === 'vanity' ) {
            $output->setPageTitle( 'Vanity Shop (' . CatalogShard::LABELS[$shard] . ')' );
            $output->addHTML( CatalogShard::nav( $shard, 'vanity' ) .
                Html::element( 'p', [], 'Say “buy” to a Vanity vendor to see what the shop offers.' ) .
                VanityCatalog::gallery( $shard, $this->getRequest(), $this->getPageTitle() ) );
            return;
        }
        if ( !isset( Catalog::TYPES[$kind] ) || Catalog::TYPES[$kind][0] === null ) {
            $kind = 'npc';
        }
        $search = mb_substr( trim( $this->getRequest()->getVal( 'q', '' ) ), 0, 100 );
        if ( $kind === 'item' && ( $counts = PlayerItemCatalog::counts( $shard ) ) ) {
            $this->showPlayerItems( $shard, $search, $counts );
            return;
        }
        $category = $kind === 'npc' ? mb_substr( trim( $this->getRequest()->getVal( 'category', '' ) ), 0, 80 ) : '';
        if ( $kind === 'recipe' ) {
            $category = $this->getRequest()->getVal( 'category', '' );
            $category = isset( self::CRAFTS[$category] ) ? $category : '';
            $output->setPageTitle( 'Crafting (' . CatalogShard::LABELS[$shard] . ')' );
        }
        $browseCategories = $kind === 'npc' && $category === '' && $search === '';
        $categoryIndex = $browseCategories || $category !== '' ? NpcCategories::browseIndex( $shard ) : [];
        $form = $this->searchForm( $shard, $kind, $search, $category );
        $breadcrumb = isset( CatalogShard::SECTIONS[$kind] ) ?
            CatalogShard::breadcrumb( $shard, $kind, $kind === 'recipe' ? '' : $category,
                $search !== '' ? 'Search results' : ( $kind === 'recipe' ? self::CRAFTS[$category] ?? null : null ) ) : '';
        $navigation = $breadcrumb . CatalogShard::nav( $shard, $kind, $search, $category );
        $planner = $kind === 'recipe' ? CraftingPlanner::navigation( $shard ) : '';
        if ( $kind === 'recipe' && $category === '' && $search === '' ) {
            $output->addHTML( $navigation . $planner . $form . self::craftTiles( $shard ) );
            return;
        }
        if ( $browseCategories ) {
            $output->addHTML( $navigation . $form . self::categoryTiles( $shard, $categoryIndex ) );
            return;
        }

        $keys = $kind === 'npc' && $category !== '' ? array_merge( ...array_values( $categoryIndex[$category] ?? [] ) ) : null;
        $pageSize = $category !== '' ? self::CATEGORY_PAGE_SIZE : self::SEARCH_PAGE_SIZE;
        $request = $this->getRequest();
        if ( $kind === 'npc' ) {
            $matches = NpcVariants::matchingProfiles( $search, $shard, $keys );
            $pager = new CatalogPager( $request, count( $matches ), $pageSize );
            $result = array_slice( $matches, $pager->offset, $pager->size );
        } else {
            $skillId = $kind === 'skill' && $search !== '' ? ClassSkillProfiles::searchSkillId( $search ) : null;
            $query = Catalog::search( $kind, $skillId === null ? $search : '', $shard );
            if ( $kind === 'recipe' && $category !== '' ) {
                $query->andWhere( [ 'profession' => $category ] );
            }
            if ( $kind === 'skill' ) {
                $query->andWhere( self::playableSkillCondition() );
                if ( $skillId !== null ) {
                    $query->andWhere( [ 'skill_id' => $skillId ] );
                }
            }
            $pager = CatalogPager::forQuery( $request, $query, $pageSize );
            $result = $query->offset( $pager->offset )->limit( $pager->size )->caller( __METHOD__ )->fetchResultSet();
        }
        $pages = $pager->render( $this->getPageTitle(), [
            'shard' => $shard, 'type' => $kind, 'category' => $category, 'q' => $search,
        ] );
        $items = '';
        $profileContext = $kind === 'npc' && $category !== '' ? [ 'category' => $category ] : [];
        foreach ( $result as $row ) {
            $items .= self::resultItem( $this->getLinkRenderer(), $kind, $row, $profileContext );
        }
        $heading = match ( $kind ) {
            'class' => Html::element( 'h2', [], 'Classes' ),
            'skill' => Html::element( 'h2', [], 'Skills' ),
            default => '',
        };
        if ( $category !== '' ) {
            $heading = Html::element( 'h2', [], $kind === 'recipe' ? self::CRAFTS[$category] : $category );
        } elseif ( $shard === CatalogShard::OMEGA25 && $kind === 'item' ) {
            $heading = Html::element( 'a', [
                'href' => Title::makeTitle( NS_CATEGORY, 'Omega 2.5 Items' )->getLocalURL(),
            ], 'Browse Omega 2.5 Items' );
        }
        $empty = $kind === 'npc' && $category !== '' && !isset( $categoryIndex[$category] ) ? 'This category has no NPCs on the selected shard.' :
            ( $search === '' ? 'No records have been imported in this section.' : 'No records match your search.' );
        $output->addHTML( $navigation . $planner . $form . $heading .
            ( $items === '' ? Html::element( 'p', [], $empty ) : Html::rawElement( 'ul', [
                'class' => $category !== '' || in_array( $kind, [ 'class', 'skill', 'recipe' ], true ) ?
                    'zho-catalog-npc-grid' : 'zho-pol-directory',
                'role' => 'list',
            ], $items ) ) . $pages );
    }

    private function showOverview( string $shard ): void {
        $output = $this->getOutput();
        $output->setPageTitle( 'Zuluhotel ' . CatalogShard::LABELS[$shard] );
        $output->addModuleStyles( 'ext.zhopolsync.home' );
        $links = '';
        $sections = CatalogShard::SECTIONS + [ EquipmentFinder::SECTION => 'Equipment Finder' ];
        foreach ( $sections as $kind => $label ) {
            $icon = match ( $kind ) {
                'recipe' => 'crafting',
                EquipmentFinder::SECTION => 'item',
                default => $kind,
            };
            $links .= Html::rawElement( 'li', [ 'class' => "zho-home-icon-$icon" ],
                Html::element( 'a', [ 'href' => CatalogShard::catalogUrl( $shard, $kind ) ], $label ) );
        }
        $output->addHTML( CatalogShard::nav( $shard, 'overview' ) .
            Html::rawElement( 'div', [ 'class' => 'zho-home' ],
                Html::rawElement( 'nav', [ 'class' => 'zho-home-card', 'aria-label' => 'Shard catalog sections' ],
                    Html::rawElement( 'ul', [ 'class' => 'zho-home-links' ], $links ) ) ) );
    }

    private function showPlayerItems( string $shard, string $search, array $counts ): void {
        $request = $this->getRequest();
        $category = $request->getVal( 'category', '' );
        $category = isset( PlayerItemCatalog::CATEGORIES[$category] ) ? $category : '';
        $sources = PlayerItemCatalog::sourcesForViewer( CatalogAccess::staff( $this->getContext()->getAuthority() ) );
        $source = $request->getVal( 'source', '' );
        $source = isset( $sources[$source] ) ? $source : '';
        $title = $this->getPageTitle();
        $navigation = PlayerItemCatalog::breadcrumb( $shard, $category ) .
            CatalogShard::nav( $shard, 'item', $search, $category, $source );
        $options = Html::element( 'option', [ 'value' => '' ], 'Any source' );
        foreach ( $sources as $key => $label ) {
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
        if ( in_array( $category, [ 'weapons', 'armor', 'shields' ], true ) ) {
            $form .= Html::rawElement( 'p', [ 'class' => 'zho-pol-nav' ],
                EquipmentFinder::link( $shard, category: $category ) .
                ( $category === 'weapons' ? CraftOfOmega::link( $shard ) : '' ) );
        }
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

        $size = $category !== '' ? self::CATEGORY_PAGE_SIZE : self::SEARCH_PAGE_SIZE;
        if ( $category === 'weapons' ) {
            $matches = PlayerItemCatalog::weaponResults( $shard, $search, $source );
            $pager = new CatalogPager( $request, count( $matches ), $size );
            $rows = array_slice( $matches, $pager->offset, $pager->size );
        } else {
            $query = PlayerItemCatalog::query( $shard, $search, $category, $source, [ 'entity_key', 'label', 'detail' ] );
            $pager = CatalogPager::forQuery( $request, $query, $size );
            $rows = $query->offset( $pager->offset )->limit( $pager->size )->caller( __METHOD__ )->fetchResultSet();
        }
        $cards = '';
        foreach ( $rows as $row ) {
            $data = PlayerItemCatalog::data( $row );
            $types = array_intersect_key( PlayerItemCatalog::CARD_SOURCES, $data['sources'] ?? [] );
            $detail = $category === '' ? ( PlayerItemCatalog::CATEGORIES[$data['category']] ?? '' ) : '';
            $damage = ( $data['category'] ?? '' ) === 'weapons' ? PlayerItemCatalog::weaponDamage( $row ) : '';
            $labels = '';
            foreach ( $types as $label ) {
                $labels .= Html::element( 'small', [], $label );
            }
            $item = Catalog::publicTitle( 'item', $row->entity_key );
            $cards .= Html::rawElement( 'li', [], Html::rawElement( 'a', [ 'href' => $item->getLocalURL() ],
                Html::element( 'strong', [], PlayerItemCatalog::label( $row ) ) .
                ( $damage === '' ? '' : Html::rawElement( 'span', [ 'class' => 'zho-item-card-damage' ],
                    'Damage ' . Html::element( 'b', [], $damage ) ) ) .
                ( $detail === '' ? '' : Html::element( 'small', [], $detail ) ) .
                ( $labels === '' ? '' : Html::rawElement( 'span', [ 'class' => 'zho-item-card-sources' ], $labels ) ) ) );
        }
        $paging = $pager->render( $title, [
            'shard' => $shard, 'type' => 'item', 'category' => $category, 'source' => $source, 'q' => $search,
        ] );
        $output->addHTML( $navigation . $form .
            Html::element( 'h2', [], PlayerItemCatalog::CATEGORIES[$category] ?? 'Items' ) .
            ( $cards === '' ? Html::element( 'p', [], 'No items match these filters.' ) :
                Html::rawElement( 'ul', [ 'class' => 'zho-catalog-npc-grid zho-item-card-grid' ], $cards ) ) . $paging );
    }

    private function searchForm( string $shard, string $kind, string $search, string $category ): string {
        $title = $this->getPageTitle();
        return Html::rawElement( 'form', [
            'method' => 'get', 'action' => $title->getLocalURL(), 'class' => 'zho-catalog-search', 'role' => 'search'
        ], Html::hidden( 'title', $title->getPrefixedText() ) . Html::hidden( 'type', $kind ) .
            Html::hidden( 'shard', $shard ) .
            ( $category !== '' ? Html::hidden( 'category', $category ) : '' ) .
            Html::element( 'label', [ 'for' => 'zho-catalog-query' ],
                $category !== '' ? 'Search ' . ( $kind === 'recipe' ? self::CRAFTS[$category] : $category ) : 'Search this section' ) .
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

    private static function craftTiles( string $shard ): string {
        $rows = Catalog::search( 'recipe', '', $shard, [ 'profession', 'count' => 'COUNT(*)' ] )
            ->groupBy( 'profession' )->options( [ 'ORDER BY' => 'profession' ] )->caller( __METHOD__ )->fetchResultSet();
        $tiles = '';
        foreach ( $rows as $row ) {
            if ( !isset( self::CRAFTS[$row->profession] ) ) {
                continue;
            }
            $tiles .= Html::rawElement( 'li', [], Html::rawElement( 'a', [
                'href' => CatalogShard::catalogUrl( $shard, 'recipe', '', $row->profession ),
            ], Html::element( 'strong', [], self::CRAFTS[$row->profession] ) .
                Html::element( 'small', [], $row->count . ( (int)$row->count === 1 ? ' recipe' : ' recipes' ) ) ) );
        }
        return Html::element( 'h2', [], 'Browse recipes by profession' ) .
            Html::rawElement( 'ul', [ 'class' => 'zho-catalog-category-grid' ], $tiles );
    }

    private static function playableSkillCondition(): string {
        $db = CargoUtils::getDB();
        $playable = $db->buildLike( $db->anyString(), '"client_placeholder":false', $db->anyString() );
        $reserved = implode( ',', ClassSkillProfiles::CLIENT_PLACEHOLDERS );
        return "(skill_id NOT IN ($reserved) OR detail $playable)";
    }

    public static function prependCatalogResults( $specialSearch, $output, string $term ): void {
        $kindFilter = '';
        $term = trim( $term );
        if ( preg_match( '/^(npc|item|class|skill|recipe):\s*(.+)$/iD', $term, $match ) ) {
            $kindFilter = strtolower( $match[1] );
            $term = $match[2];
        }
        if ( $specialSearch->getRequest()->getInt( 'offset' ) > 0 ||
            !preg_match( "/^[\pL\pN][\pL\pN ._\/'-]{0,99}$/uD", $term )
        ) {
            return;
        }
        $requestedShard = $specialSearch->getRequest()->getVal( 'shard', CatalogShard::PRIMARY );
        $shard = CatalogShard::selection( $requestedShard );
        $allNpcs = $requestedShard === CatalogShard::ALL_SEARCH;
        $renderer = MediaWikiServices::getInstance()->getLinkRenderer();
        $nav = '';
        foreach ( CatalogShard::LABELS as $key => $label ) {
            $nav .= Html::element( 'a', [
                'href' => CatalogShard::searchUrl( $key, ( $kindFilter === '' ? '' : "$kindFilter:" ) . $term ),
                'aria-current' => !$allNpcs && $shard === $key ? 'page' : null,
            ], $label );
        }
        $groups = '';
        $types = $kindFilter === '' ? [ 'npc', 'item', 'skill', 'class', 'recipe' ] : [ $kindFilter ];
        $exact = CargoUtils::getDB()->addQuotes( str_replace( '_', ' ', $term ) );
        foreach ( $types as $kind ) {
            if ( $kind === 'npc' ) {
                $matches = NpcVariants::search( $term, $allNpcs ? CatalogShard::ALL_SEARCH : $shard, 0, 8 );
            } else {
                $fields = match ( $kind ) {
                    'item' => [ 'entity_key', 'label', 'detail' ],
                    'skill' => [ 'entity_key', 'label', 'skill_id' ],
                    'recipe' => [ 'entity_key', 'label', 'profession', 'skill_min' ],
                    default => [ 'entity_key', 'label' ],
                };
                $skillId = $kind === 'skill' ? ClassSkillProfiles::searchSkillId( $term ) : null;
                $query = $kind === 'item' ? PlayerItemCatalog::query( $shard, $term, '', '', $fields ) :
                    Catalog::search( $kind, $skillId === null ? $term : '', $shard, $fields );
                if ( $kind === 'skill' ) {
                    $query->andWhere( self::playableSkillCondition() );
                    if ( $skillId !== null ) {
                        $query->andWhere( [ 'skill_id' => $skillId ] );
                    }
                }
                $matches = $query->options( [ 'ORDER BY' => [ "(label = $exact) DESC", 'label', 'entity_key' ] ] )
                    ->limit( 8 )->caller( __METHOD__ )->fetchResultSet();
            }
            $items = '';
            foreach ( $matches as $row ) {
                $items .= self::resultItem( $renderer, $kind, $row, [], true );
            }
            if ( $items !== '' ) {
                $label = Catalog::TYPES[$kind][1];
                $groups .= Html::element( 'h3', [], $label === 'NPC' ? 'NPCs' : $label . ( $label === 'Class' ? 'es' : 's' ) ) .
                    Html::rawElement( 'ul', [ 'class' => 'zho-catalog-npc-grid zho-search-card-grid', 'role' => 'list' ], $items );
                if ( $kind === 'npc' && $allNpcs ) {
                    $links = '';
                    foreach ( CatalogShard::LABELS as $key => $shardLabel ) {
                        $links .= Html::element( 'a', [ 'href' => CatalogShard::catalogUrl( $key, $kind, $term ) ],
                            'See all NPCs on ' . $shardLabel );
                    }
                    $groups .= Html::rawElement( 'div', [ 'class' => 'zho-search-catalog-links' ], $links );
                } else {
                    $groups .= Html::element( 'a', [
                        'class' => 'zho-search-catalog-links', 'href' => CatalogShard::catalogUrl( $shard, $kind, $term ),
                    ],
                        'See all in the shard catalog' );
                }
            }
        }
        $output->addModuleStyles( 'ext.zhopolsync.searchResults.styles' );
        $output->addModules( 'ext.zhopolsync.searchResults' );
        $output->addHTML( Html::rawElement( 'section', [
            'class' => 'zho-pol-search-matches', 'data-shard' => $allNpcs ? CatalogShard::ALL_SEARCH : $shard,
        ],
            Html::element( 'h2', [], 'Shard catalog matches' ) .
            Html::rawElement( 'nav', [
                'class' => 'zho-pol-nav zho-pol-shards', 'aria-label' => 'Filter catalog results by shard',
            ], $nav ) .
            ( $groups === '' ? Html::element( 'p', [], 'No catalog matches.' ) : $groups ) ) );
    }

    private static function resultItem(
        LinkRenderer $renderer, string $kind, object $row, array $query = [], bool $search = false
    ): string {
        $title = Catalog::publicTitle( $kind, $row->entity_key );
        $label = CatalogShard::profileLabel( $kind, $row );
        $shard = CatalogShard::LABELS[CatalogShard::forKey( $row->entity_key )];
        $summary = $kind === 'recipe' ?
            ( self::CRAFTS[$row->profession] ?? Catalog::displayName( $row->profession ) ) .
                ( $row->skill_min === null ? '' : " · Base difficulty {$row->skill_min}" ) :
            ( $search || in_array( $kind, [ 'npc', 'class', 'skill' ], true ) ?
                $shard : $shard . ' · ' . CatalogShard::rawKey( $row->entity_key ) );
        return Html::rawElement( 'li', [],
            $renderer->makeKnownLink( $title, $label, [], $query ) . Html::element( 'small', [], $summary ) );
    }
}
