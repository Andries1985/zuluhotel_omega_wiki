<?php

namespace MediaWiki\Extension\ZhoPolSync;

use CargoUtils;
use MediaWiki\Html\Html;
use MediaWiki\Title\Title;

final class PlayerItemCatalog {
    public const CATEGORIES = [
        'weapons' => 'Weapons', 'armor' => 'Armor', 'shields' => 'Shields',
        'tools' => 'Tools', 'consumables' => 'Consumables', 'materials' => 'Materials',
    ];
    public const SOURCES = [
        'craft' => 'Crafting', 'loot' => 'Creature loot', 'vendor' => 'Vendors', 'gather' => 'Gathering',
    ];
    private const SKILLS = [
        'archery' => [ 31, 'Archery' ], 'swords' => [ 40, 'Swordsmanship' ],
        'mace' => [ 41, 'Mace Fighting' ], 'fencing' => [ 42, 'Fencing' ],
        'wrestling' => [ 43, 'Wrestling' ], 'throwing' => [ 57, 'Throwing' ],
    ];
    private const CATEGORY_FIELD = "JSON_VALUE(detail, '$.player_item.category')";

    public static function data( object $row ): ?array {
        return json_decode( $row->detail ?? '', true )['player_item'] ?? null;
    }

    public static function label( object $row ): string {
        $grade = self::data( $row )['variant'] ?? '';
        return $grade === '' ? $row->label : "$grade {$row->label}";
    }

    public static function counts( string $shard ): array {
        $rows = Catalog::search( 'item', '', $shard, [
            'item_category' => self::CATEGORY_FIELD, 'total' => 'COUNT(*)',
        ] )->andWhere( self::CATEGORY_FIELD . ' IS NOT NULL' )
            ->andWhere( "JSON_VALUE(detail, '$.player_item.base') IS NULL" )
            ->orderBy( 'item_category' )->groupBy( 'item_category' )->caller( __METHOD__ )->fetchResultSet();
        $counts = [];
        foreach ( $rows as $row ) {
            $counts[$row->item_category] = (int)$row->total;
        }
        return array_intersect_key( $counts, self::CATEGORIES );
    }

    public static function query(
        string $shard, string $search, string $category, string $source, ?array $fields = null
    ) {
        $db = CargoUtils::getDB();
        $query = Catalog::search( 'item', $search, $shard, $fields )
            ->andWhere( self::CATEGORY_FIELD . ' IS NOT NULL' );
        if ( isset( self::CATEGORIES[$category] ) ) {
            $query->andWhere( self::CATEGORY_FIELD . ' = ' . $db->addQuotes( $category ) );
        }
        if ( isset( self::SOURCES[$source] ) ) {
            $query->andWhere( "JSON_VALUE(detail, '$.player_item.totals.$source') IS NOT NULL" );
        } elseif ( $search === '' ) {
            $query->andWhere( "JSON_VALUE(detail, '$.player_item.base') IS NULL" );
        }
        return $query;
    }

    public static function breadcrumb( string $shard, string $category, string $label = '' ): string {
        $home = Html::element( 'a', [ 'href' => Title::newMainPage()->getLocalURL() ], 'Home' );
        $items = 'Items (' . CatalogShard::LABELS[$shard] . ')';
        $parts = [ $home, $category === '' && $label === '' ? Html::element( 'span', [ 'aria-current' => 'page' ], $items ) :
            Html::element( 'a', [ 'href' => CatalogShard::catalogUrl( $shard, 'item' ) ], $items ) ];
        if ( isset( self::CATEGORIES[$category] ) ) {
            $parts[] = $label === '' ? Html::element( 'span', [ 'aria-current' => 'page' ], self::CATEGORIES[$category] ) :
                Html::element( 'a', [ 'href' => CatalogShard::catalogUrl( $shard, 'item', '', $category ) ],
                    self::CATEGORIES[$category] );
        }
        if ( $label !== '' ) {
            $parts[] = Html::element( 'span', [ 'aria-current' => 'page' ], $label );
        }
        return Html::rawElement( 'nav', [ 'class' => 'zho-catalog-breadcrumb', 'aria-label' => 'Breadcrumb' ],
            Html::rawElement( 'ol', [ 'role' => 'list' ], implode( '', array_map(
                static fn ( string $html ) => Html::rawElement( 'li', [], $html ), $parts
            ) ) ) );
    }

    private static function stats( object $row, array $detail, string $shard ): string {
        $fields = array_change_key_case( array_column( $detail['properties'] ?? [], 1, 0 ) );
        $properties = array_change_key_case( array_column( $detail['cprops'] ?? [], 1, 0 ) );
        $attributes = $row->item_class === 'weapon' ? [
            'Damage' => NpcCard::diceRange( $fields['damage'] ?? '' ),
            'Speed' => $fields['speed'] ?? null, 'Maximum range' => $fields['maxrange'] ?? null,
        ] : [ 'Base armor' => $row->armor ];
        if ( isset( $fields['twohanded'] ) ) {
            $attributes['Handedness'] = (int)$fields['twohanded'] ? 'Two-handed' : 'One-handed';
        }
        if ( isset( $fields['blockscastingifinhand'] ) ) {
            $attributes['Blocks casting'] = (int)$fields['blockscastingifinhand'] ? 'Yes' : 'No';
        }
        foreach ( [
            'maxhp' => 'Durability', 'strrequired' => 'Strength required',
            'dexrequired' => 'Dexterity required', 'intrequired' => 'Intelligence required',
        ] as $key => $label ) {
            $attributes[$label] = $fields[$key] ?? null;
        }
        foreach ( [
            'strmod' => 'Strength bonus', 'dexmod' => 'Dexterity bonus', 'intmod' => 'Intelligence bonus',
            'fireprotection' => 'Fire protection', 'waterprotection' => 'Water protection',
            'airprotection' => 'Air protection', 'earthprotection' => 'Earth protection',
            'holyprotection' => 'Holy protection', 'necroprotection' => 'Necro protection',
            'chanceofeffect' => 'Effect chance (%)', 'effectcircle' => 'Effect circle',
        ] as $key => $label ) {
            if ( preg_match( '/^i?(-?\d+)$/D', $properties[$key] ?? '', $match ) ) {
                $attributes[$label] = $match[1];
            }
        }
        $skillName = $fields['attribute'] ?? $fields['attackattribute'] ?? $fields['skill'] ?? '';
        $skill = self::SKILLS[strtolower( preg_replace( '/[^a-zA-Z0-9]/', '', $skillName ) )] ?? null;
        $stats = '';
        if ( $skill !== null ) {
            [ $id, $name ] = $skill;
            $skillTitle = Catalog::publicTitle( 'skill', ( $shard === CatalogShard::OMEGA25 ? 'omega25/' : '' ) . $id );
            $stats = Html::element( 'dt', [], 'Skill' ) . Html::rawElement( 'dd', [],
                Html::element( 'a', [ 'href' => $skillTitle->getLocalURL() ], $name ) );
        }
        foreach ( $attributes as $label => $value ) {
            if ( $value !== null && $value !== '' ) {
                $stats .= Html::element( 'dt', [], $label ) . Html::element( 'dd', [], (string)$value );
            }
        }
        return $stats === '' ? '' : Html::element( 'h3', [], 'Item details' ) . Html::rawElement( 'dl', [], $stats );
    }

    public static function render( object $row ): string {
        $detail = json_decode( $row->detail, true );
        $data = $detail['player_item'];
        $shard = CatalogShard::forKey( $row->entity_key );
        $acquisition = '';
        foreach ( self::SOURCES as $kind => $label ) {
            $entries = $data['sources'][$kind] ?? [];
            if ( !$entries ) {
                continue;
            }
            $links = [];
            foreach ( $entries as $key ) {
                if ( $kind === 'vendor' ) {
                    $links[] = Html::element( 'li', [], ucfirst( str_replace( '_', ' ', $key ) ) );
                } else {
                    $type = [ 'craft' => 'recipe', 'loot' => 'npc', 'gather' => 'skill' ][$kind];
                    if ( $kind === 'gather' && $shard === CatalogShard::OMEGA25 ) {
                        $key = 'omega25/' . $key;
                    }
                    $related = Catalog::row( $type, $key );
                    if ( $related && (int)$related->is_active ) {
                        $links[] = Html::rawElement( 'li', [], Html::element( 'a',
                            [ 'href' => Catalog::publicTitle( $type, $key )->getLocalURL() ],
                            CatalogShard::profileLabel( $type, $related ) ) );
                    }
                }
            }
            if ( !$links ) {
                continue;
            }
            $total = (int)( $data['totals'][$kind] ?? count( $links ) );
            $additional = $total > count( $links ) ?
                Html::element( 'small', [], 'Showing ' . count( $links ) . " of $total sources" ) : '';
            $acquisition .= Html::element( 'h4', [], $label ) .
                Html::rawElement( 'ul', [], implode( '', $links ) ) . $additional;
        }
        $variants = '';
        foreach ( $data['variants'] ?? [] as [ $grade, $key ] ) {
            $variants .= Html::rawElement( 'li', [], Html::element( 'a',
                [ 'href' => Catalog::publicTitle( 'item', $key )->getLocalURL() ], "$grade {$row->label}" ) );
        }
        if ( isset( $data['base'] ) ) {
            $variants .= Html::rawElement( 'li', [], Html::element( 'a', [
                'href' => Catalog::publicTitle( 'item', $data['base'] )->getLocalURL(),
            ], $row->label ) );
        }
        return Html::rawElement( 'section', [ 'class' => 'zho-pol-record' ],
            Html::element( 'h2', [], 'How to get it' ) . $acquisition . self::stats( $row, $detail, $shard ) .
            ( $variants !== '' ? Html::element( 'h3', [], 'Variants' ) . Html::rawElement( 'ul', [], $variants ) : '' ) );
    }
}
