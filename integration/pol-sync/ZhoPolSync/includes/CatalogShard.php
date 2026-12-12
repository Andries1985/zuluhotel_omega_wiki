<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Html\Html;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\Title\Title;

final class CatalogShard {
    public const PRIMARY = 'omega3';
    public const OMEGA25 = 'omega25';
    public const LABELS = [ self::OMEGA25 => 'Omega 2.5', self::PRIMARY => 'Omega 3' ];
    public const SECTIONS = [
        'npc' => 'NPCs', 'item' => 'Items', 'class' => 'Classes', 'skill' => 'Skills', 'recipe' => 'Crafting',
        'house' => 'Housing',
    ];

    public static function forKey( string $key ): string {
        return str_starts_with( $key, self::OMEGA25 . '/' ) ? self::OMEGA25 : self::PRIMARY;
    }

    public static function rawKey( string $key ): string {
        return self::forKey( $key ) === self::OMEGA25 ? substr( $key, strlen( self::OMEGA25 ) + 1 ) : $key;
    }

    public static function selection( string $shard ): string {
        return isset( self::LABELS[$shard] ) ? $shard : self::PRIMARY;
    }

    public static function catalogUrl(
        string $shard, string $kind = 'npc', string $search = '', string $category = '', string $source = ''
    ): string {
        $params = [ 'shard' => $shard, 'type' => $kind, 'q' => $search ];
        if ( $category !== '' ) {
            $params['category'] = $category;
        }
        if ( $source !== '' ) {
            $params['source'] = $source;
        }
        return SpecialPage::getTitleFor( 'PolCatalog' )->getLocalURL( $params );
    }

    public static function searchUrl( string $shard, string $term ): string {
        return SpecialPage::getTitleFor( 'Search' )->getLocalURL( [
            'search' => $term, 'shard' => $shard, 'fulltext' => 1,
        ] );
    }

    public static function nav(
        string $current, string $kind = 'npc', string $search = '', string $category = '', string $source = ''
    ): string {
        $links = '';
        foreach ( self::LABELS as $shard => $label ) {
            $links .= Html::element( 'a', [
                'href' => self::catalogUrl( $shard, $kind, $search, $category, $source ),
                'aria-current' => $current === $shard ? 'page' : null,
            ], $label );
        }
        return Html::rawElement( 'nav', [
            'class' => 'zho-pol-nav zho-pol-shards', 'aria-label' => 'Shard selection',
        ], $links );
    }

    public static function breadcrumb(
        string $shard, string $kind, string $category = '', ?string $current = null
    ): string {
        $crumbs = [
            [ 'Home', Title::newMainPage()->getLocalURL() ],
            [ self::LABELS[$shard], self::catalogUrl( $shard, 'overview' ) ],
            [ self::SECTIONS[$kind], self::catalogUrl( $shard, $kind ) ],
        ];
        if ( $category !== '' ) {
            $crumbs[] = [ $category, self::catalogUrl( $shard, $kind, '', $category ) ];
        }
        if ( $current !== null ) {
            $crumbs[] = [ $current, null ];
        }
        $items = '';
        $last = array_key_last( $crumbs );
        foreach ( $crumbs as $index => [ $label, $href ] ) {
            $items .= Html::rawElement( 'li', [], $index === $last ?
                Html::element( 'span', [ 'aria-current' => 'page' ], $label ) :
                Html::element( 'a', [ 'href' => $href ], $label ) );
        }
        return Html::rawElement( 'nav', [ 'class' => 'zho-catalog-breadcrumb', 'aria-label' => 'Breadcrumb' ],
            Html::rawElement( 'ol', [ 'role' => 'list' ], $items ) );
    }

    public static function profileSwitch( string $kind, object $row, string $category = '' ): ?array {
        $shard = self::forKey( $row->entity_key );
        $other = $shard === self::OMEGA25 ? self::PRIMARY : self::OMEGA25;
        $raw = self::rawKey( $row->entity_key );
        $playerItem = $kind === 'item' && PlayerItemCatalog::data( $row ) !== null;
        $hasProfile = in_array( $kind, [ 'npc', 'item', 'class', 'skill' ], true );
        if ( (int)$row->is_active && $hasProfile ) {
            $key = $other === self::OMEGA25 ? self::OMEGA25 . '/' . $raw : $raw;
            $record = Catalog::row( $kind, $key );
            if ( $record && (int)$record->is_active &&
                ( $kind !== 'item' || $record->item_class === $row->item_class ) &&
                ( !$playerItem || PlayerItemCatalog::data( $record ) !== null ) &&
                ( $kind === 'item' ?
                    mb_strtolower( self::profileLabel( $kind, $record ) ) === mb_strtolower( self::profileLabel( $kind, $row ) ) :
                    self::profileLabel( $kind, $record ) === self::profileLabel( $kind, $row ) )
            ) {
                $title = Catalog::publicTitle( $kind, $key );
                if ( $title->exists() ) {
                    $query = [];
                    if ( $kind === 'npc' && $category !== '' &&
                        ( NpcCategories::hasBrowseCategory( [ $record ], $category ) ||
                            NpcCategories::hasBrowseCategory(
                                NpcVariants::members( $key, $record->label, $record->source_path, $record->slayer ),
                                $category
                            ) )
                    ) {
                        $query['category'] = $category;
                    }
                    return [ 'href' => $title->getLocalURL( $query ), 'text' => 'View on ' . self::LABELS[$other] ];
                }
            }
        }
        return $hasProfile ? null :
            [ 'href' => self::catalogUrl( $other, $kind, $row->label ), 'text' => 'Search ' . self::LABELS[$other] ];
    }

    public static function profileLabel( string $kind, object $row ): string {
        return match ( $kind ) {
            'npc' => NpcVariants::listingLabel( $row->entity_key, $row->label ),
            'class', 'skill' => ClassSkillProfiles::label( $kind, $row ),
            'item' => PlayerItemCatalog::label( $row ),
            default => Catalog::displayName( $row->label ),
        };
    }

    public static function profileNav( string $kind, object $row, ?array $switch ): string {
        $shard = self::forKey( $row->entity_key );
        return Html::rawElement( 'nav', [
            'class' => 'zho-pol-nav zho-pol-shards', 'aria-label' => 'Profile shard',
        ], Html::element( 'strong', [], self::LABELS[$shard] ) .
            Html::element( 'a', [ 'href' => self::catalogUrl( $shard, $kind ) ], 'Browse shard catalog' ) .
            Html::element( 'a', [
                'href' => $switch['href'] ?? null, 'data-zho-shard-switch' => '1', 'hidden' => $switch === null,
            ], $switch['text'] ?? '' ) );
    }
}
