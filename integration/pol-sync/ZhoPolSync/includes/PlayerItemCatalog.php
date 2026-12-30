<?php

namespace MediaWiki\Extension\ZhoPolSync;

use CargoUtils;
use MediaWiki\Html\Html;
use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;

final class PlayerItemCatalog {
    public const CATEGORIES = [
        'weapons' => 'Weapons', 'armor' => 'Armor', 'shields' => 'Shields',
        'tools' => 'Tools', 'consumables' => 'Consumables', 'materials' => 'Materials',
        'rewards' => 'Rewards',
    ];
    public const SOURCES = [
        'craft' => 'Crafting', 'loot' => 'Creature loot', 'champion' => 'Champion reward bags',
        'exchange' => 'Pentagram exchange',
        'vendor' => 'Vendors', 'gather' => 'Gathering',
    ];
    private const STAFF_SOURCES = [ 'loot' => true, 'champion' => true ];
    public const CARD_SOURCES = [
        'craft' => 'Craftable', 'exchange' => 'Pentagram reward', 'vendor' => 'Vendor', 'gather' => 'Gathering',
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

    public static function sourcesForViewer( bool $staff ): array {
        return $staff ? self::SOURCES : array_diff_key( self::SOURCES, self::STAFF_SOURCES );
    }

    public static function label( object $row ): string {
        $grade = self::data( $row )['variant'] ?? '';
        return self::itemName( $row->label, $grade );
    }

    private static function itemName( string $name, ?string $grade ): string {
        $name = Catalog::displayName( ( $grade ?? '' ) . ' ' . preg_replace( '/%[^%]*%|%[a-z]+\b/i', '', $name ) );
        return $name === '' || preg_match( '/^(?:0x[0-9a-f]+|[0-9]+)$/iD', $name ) ? 'Unnamed item' : $name;
    }

    private static function linkedItemRows( array $keys, string $shard ): iterable {
        $keys = array_values( array_unique( array_filter( $keys, static fn ( $key ) =>
            is_string( $key ) && Catalog::validKey( $key ) && CatalogShard::forKey( $key ) === $shard
        ) ) );
        if ( !$keys ) {
            return [];
        }
        return Catalog::query( 'item', [ 'entity_key' => $keys, 'is_active' => 1 ],
            [ 'entity_key', 'label', 'grade' => "JSON_VALUE(detail, '$.player_item.variant')" ] )
            ->andWhere( self::CATEGORY_FIELD . ' IS NOT NULL' )
            ->orderBy( [ 'label', 'entity_key' ] )->caller( __METHOD__ )->fetchResultSet();
    }

    private static function itemLink( string $key, string $label, ?string $accessibleLabel = null ): string {
        return Html::element( 'a', [
            'href' => Catalog::publicTitle( 'item', $key )->getLocalURL(),
            'aria-label' => $accessibleLabel,
        ], $label );
    }

    public static function linkedItems( array $keys, string $shard ): array {
        $links = [];
        foreach ( self::linkedItemRows( $keys, $shard ) as $item ) {
            $links[$item->entity_key] = self::itemLink( $item->entity_key, self::itemName( $item->label, $item->grade ) );
        }
        return $links;
    }

    public static function materialLink( string $label, string $shard ): string {
        $family = rtrim( strtolower( $label ), 's' );
        if ( in_array( $family, [ 'log', 'ingot', 'cloth', 'hide' ], true ) ) {
            return Html::element( 'a', [
                'href' => CatalogShard::catalogUrl( $shard, 'item', $family, 'materials' ),
            ], $label );
        }
        return htmlspecialchars( $label );
    }

    public static function npcDrops( array $keys, string $shard ): string {
        $groups = [];
        foreach ( self::linkedItemRows( $keys, $shard ) as $item ) {
            $label = self::itemName( $item->label, $item->grade );
            $name = mb_strtolower( $label );
            $groups[$name]['label'] ??= $label;
            $groups[$name]['keys'][] = $item->entity_key;
        }
        uksort( $groups, 'strnatcasecmp' );
        $items = '';
        foreach ( $groups as [ 'label' => $label, 'keys' => $matches ] ) {
            $count = count( $matches );
            if ( $count === 1 ) {
                $entry = self::itemLink( $matches[0], $label );
            } else {
                $versions = '';
                foreach ( $matches as $i => $key ) {
                    $number = $i + 1;
                    $versions .= Html::rawElement( 'li', [],
                        self::itemLink( $key, "Entry $number", "$label, entry $number of $count" ) );
                }
                $entry = Html::rawElement( 'details', [ 'class' => 'zho-npc-drop-group' ],
                    Html::rawElement( 'summary', [], htmlspecialchars( $label ) .
                        Html::element( 'small', [], "$count entries" ) ) .
                    Html::rawElement( 'ul', [], $versions ) );
            }
            $items .= Html::rawElement( 'li', [], $entry );
        }
        $heading = 'Possible drops (' . count( $groups ) . ')';
        return $items !== '' ? Html::rawElement( 'section', [ 'class' => 'zho-npc-section zho-npc-restricted' ],
            Html::rawElement( 'h3', [], $heading . CatalogAccess::badge() ) .
            Html::rawElement( 'ul', [ 'class' => 'zho-npc-drop-list', 'tabindex' => '0', 'aria-label' => $heading ], $items )
        ) : '';
    }

    public static function championRewards( array $profile, string $shard ): string {
        $links = self::linkedItems( $profile['items'] ?? [], $shard );
        if ( !$links || empty( $profile['minimum_kills'] ) ) {
            return '';
        }
        return Html::rawElement( 'details', [ 'class' => 'zho-npc-section zho-npc-restricted' ],
            Html::rawElement( 'summary', [], 'Champion reward bag' . CatalogAccess::badge() ) .
            Html::element( 'p', [], 'Requires at least ' . (int)$profile['minimum_kills'] .
                ' credited minion kills. Bag contents vary by participation.' ) .
            Html::rawElement( 'ul', [], implode( '', array_map(
                static fn ( $link ) => Html::rawElement( 'li', [], $link ), $links
            ) ) )
        );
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
        if ( isset( $counts['weapons'] ) ) {
            $counts['weapons'] = count( self::weaponGroups( $shard ) );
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

    /** Group base weapons by their player-facing name. Keep the craftable record first when it exists. */
    private static function weaponGroups( string $shard ): array {
        static $byShard = [];
        if ( !isset( $byShard[$shard] ) ) {
            $groups = [];
            $rows = self::query( $shard, '', 'weapons', '', [ 'entity_key', 'label', 'detail' ] )
                ->caller( __METHOD__ )->fetchResultSet();
            foreach ( $rows as $row ) {
                $groups[mb_strtolower( self::label( $row ) )][] = $row;
            }
            $rank = static function ( object $item ): int {
                $sources = self::data( $item )['sources'] ?? [];
                return isset( $sources['craft'] ) ? 0 :
                    ( array_diff_key( $sources, self::STAFF_SOURCES ) ? 1 : 2 );
            };
            foreach ( $groups as $name => $group ) {
                usort( $group, static fn ( object $a, object $b ) =>
                    [ $rank( $a ), $a->entity_key ] <=> [ $rank( $b ), $b->entity_key ] );
                $groups[$name] = $group;
            }
            uksort( $groups, 'strnatcasecmp' );
            $byShard[$shard] = $groups;
        }
        return $byShard[$shard];
    }

    public static function weaponResults( string $shard, string $search, string $source ): array {
        $groups = self::weaponGroups( $shard );
        if ( $search === '' && $source === '' ) {
            return array_values( array_map( static fn ( array $group ) => $group[0], $groups ) );
        }
        $results = [];
        $matches = self::query( $shard, $search, 'weapons', $source, [ 'entity_key', 'label', 'detail' ] )
            ->caller( __METHOD__ )->fetchResultSet();
        foreach ( $matches as $row ) {
            $name = mb_strtolower( self::label( $row ) );
            $results[$name] ??= $groups[$name][0] ?? $row;
        }
        uksort( $results, 'strnatcasecmp' );
        return array_values( $results );
    }

    /** Return the preferred eligible record in each group of same-name weapons. */
    public static function eligibleWeapons( string $shard, callable $allows ): array {
        $items = [];
        foreach ( self::weaponGroups( $shard ) as $group ) {
            foreach ( $group as $row ) {
                if ( $allows( $row ) ) {
                    $items[] = $row;
                    break;
                }
            }
        }
        return $items;
    }

    private static function equipmentCategory( object $row, string $category ): string {
        // Bucklers were imported under Armor.
        return $category === 'armor' && preg_match( '/\bbuckler\b/i', self::label( $row ) ) ? 'shields' : $category;
    }

    /** Resolve bucklers under Shields even when older imports categorized them as Armor. */
    public static function defenseEquipment( string $shard, string $category ): iterable {
        $fields = [ 'entity_key', 'label', 'armor', 'detail', 'graphic', 'objtype' ];
        $query = self::query( $shard, '', 'armor', '', $fields );
        if ( $category === 'shields' ) {
            $query->andWhere( "LOWER(label) LIKE '%buckler%'" );
        }
        $rows = $query->caller( __METHOD__ )->fetchResultSet();
        foreach ( $rows as $row ) {
            if ( self::equipmentCategory( $row, 'armor' ) === $category ) {
                yield $row;
            }
        }
        if ( $category === 'shields' ) {
            yield from self::query( $shard, '', 'shields', '', $fields )->caller( __METHOD__ )->fetchResultSet();
        }
    }

    public static function weaponDamage( object $row ): string {
        return NpcCard::diceRange( self::fields( $row )['damage'] ?? '' );
    }

    public static function fields( object $row ): array {
        return array_change_key_case( array_column( ( json_decode( $row->detail, true ) ?? [] )['properties'] ?? [], 1, 0 ) );
    }

    public static function weaponSkill( array $fields ): ?array {
        $skillName = $fields['attribute'] ?? $fields['attackattribute'] ?? $fields['skill'] ?? '';
        return self::SKILLS[strtolower( preg_replace( '/[^a-zA-Z0-9]/', '', $skillName ) )] ?? null;
    }

    public static function breadcrumb( string $shard, string $category, string $label = '' ): string {
        $home = Html::element( 'a', [ 'href' => Title::newMainPage()->getLocalURL() ], 'Home' );
        $items = 'Items (' . CatalogShard::LABELS[$shard] . ')';
        $overview = Html::element( 'a', [ 'href' => CatalogShard::catalogUrl( $shard, 'overview' ) ],
            CatalogShard::LABELS[$shard] );
        $parts = [ $home, $overview, $category === '' && $label === '' ? Html::element( 'span', [ 'aria-current' => 'page' ], $items ) :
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

    private static function stats( object $row, array $detail ): string {
        $fields = self::fields( $row );
        $properties = array_change_key_case( array_column( $detail['cprops'] ?? [], 1, 0 ) );
        $attributes = $row->item_class === 'weapon' ? [
            'Speed' => $fields['speed'] ?? null, 'Maximum range' => $fields['maxrange'] ?? null,
        ] : [];
        if ( isset( $fields['twohanded'] ) ) {
            $attributes['Handedness'] = (int)$fields['twohanded'] ? 'Two-handed' : 'One-handed';
        }
        if ( isset( $fields['blockscastingifinhand'] ) ) {
            $attributes['Blocks casting'] = (int)$fields['blockscastingifinhand'] ? 'Yes' : 'No';
        }
        foreach ( [
            'maxhp' => 'Durability',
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
        $stats = '';
        foreach ( $attributes as $label => $value ) {
            if ( $value !== null && $value !== '' ) {
                $stats .= Html::rawElement( 'div', [ 'class' => 'zho-profile-stat' ],
                    Html::element( 'dt', [], $label ) . Html::element( 'dd', [], (string)$value ) );
            }
        }
        return $stats === '' ? '' : self::itemSection( 'Item details', Html::rawElement( 'dl', [], $stats ) );
    }

    private static function summary(
        object $row, string $shard, string $action, ?string $slot, string $armorType
    ): string {
        $fields = self::fields( $row );
        $stats = $row->item_class === 'weapon' ? [ 'Damage' => self::weaponDamage( $row ) ] :
            [ 'Base armor' => $row->armor ?: '' ];
        $skill = self::weaponSkill( $fields );
        if ( $skill ) {
            [ $id, $name ] = $skill;
            $title = Catalog::publicTitle( 'skill', ( $shard === CatalogShard::OMEGA25 ? 'omega25/' : '' ) . $id );
            $stats['Weapon skill'] = Html::element( 'a', [ 'href' => $title->getLocalURL() ], $name );
        }
        if ( $slot !== null ) {
            $stats['Armor slot'] = htmlspecialchars( ArmorSlots::LABELS[$slot] ?? 'Unknown' );
            $stats['Armor type'] = htmlspecialchars( ArmorTypes::LABELS[$armorType] ?? 'Unknown' );
        }
        if ( isset( $stats['Damage'] ) ) {
            $damage = $stats['Damage'];
            $stats['Damage'] = htmlspecialchars( $damage );
            $speed = (int)( $fields['speed'] ?? 0 );
            $dexterity = WeaponDps::DEFAULT_DEXTERITY;
            $estimate = WeaponDps::estimate( $damage, $speed, $dexterity );
            $stats['Estimated DPS'] = Html::element( 'span', [
                'data-zho-weapon-dps' => json_encode( [
                    'shard' => $shard, 'damage' => $damage, 'speed' => $speed,
                    'parameters' => WeaponDps::parameters(),
                ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE ),
                'title' => 'Assumes every swing hits. Excludes character damage bonuses, target defenses, and on-hit effects.',
            ], $estimate === null ? '—' : WeaponDps::display( $estimate ) . " at $dexterity Dexterity" );
        }
        $stats['Strength required'] = htmlspecialchars( $fields['strrequired'] ?? '' );
        $list = '';
        foreach ( $stats as $name => $value ) {
            if ( $value !== '' ) {
                $list .= Html::rawElement( 'div', [],
                    Html::element( 'dt', [], $name ) . Html::rawElement( 'dd', [], (string)$value ) );
            }
        }
        $art = '';
        $graphic = (int)( $row->graphic ?: $row->objtype );
        if ( $graphic > 0 ) {
            $title = Title::makeTitle( NS_FILE, sprintf( 'Item-graphic-%04x.png', $graphic ) );
            $file = MediaWikiServices::getInstance()->getRepoGroup()->findFile( $title );
            if ( $file && $file->getWidth() > 0 && $file->getHeight() > 0 ) {
                $art = Html::rawElement( 'div', [ 'class' => 'zho-item-summary-art' ], Html::element( 'img', [
                    'src' => $file->getUrl(), 'alt' => '', 'width' => $file->getWidth(), 'height' => $file->getHeight(),
                    'decoding' => 'async',
                ] ) );
            }
        }
        return $list === '' && $action === '' && $art === '' ? '' :
            Html::rawElement( 'div', [ 'class' => 'zho-item-summary' ], $art .
                ( $list === '' ? '' : Html::rawElement( 'dl', [], $list ) ) .
                ( $action === '' ? '' : Html::rawElement( 'div', [ 'class' => 'zho-item-primary-action' ], $action ) ) );
    }

    private static function variants( object $row, array $data, string $shard ): string {
        $keys = array_column( $data['variants'] ?? [], 1 );
        $base = $data['base'] ?? null;
        if ( $base ) {
            $keys[] = $base;
        }
        if ( ( $data['category'] ?? '' ) === 'weapons' && !$base ) {
            foreach ( self::weaponGroups( $shard )[mb_strtolower( self::label( $row ) )] ?? [] as $version ) {
                $keys[] = $version->entity_key;
            }
        }
        $keys = array_values( array_diff( array_unique( $keys ), [ $row->entity_key ] ) );
        if ( !$keys ) {
            return '';
        }
        $variants = iterator_to_array(
            Catalog::query( 'item', [ 'entity_key' => $keys, 'is_active' => 1 ], [ 'entity_key', 'label', 'detail' ] )
                ->orderBy( [ 'label', 'entity_key' ] )->caller( __METHOD__ )->fetchResultSet(), false
        );
        if ( !$variants ) {
            return '';
        }
        $rows = '';
        foreach ( [ $row, ...$variants ] as $variant ) {
            $current = $variant->entity_key === $row->entity_key;
            $name = self::label( $variant );
            $values = self::fields( $variant );
            $rows .= Html::rawElement( 'tr', [], Html::rawElement( 'th', [ 'scope' => 'row' ],
                $current ? htmlspecialchars( $name ) . Html::element( 'small', [], 'Current item' ) :
                    self::itemLink( $variant->entity_key, $name ) ) .
                Html::element( 'td', [], self::weaponDamage( $variant ) ?: '—' ) .
                Html::element( 'td', [], $values['speed'] ?? '—' ) .
                Html::element( 'td', [], $values['strrequired'] ?? '—' ) );
        }
        $headers = '';
        foreach ( [ 'Weapon', 'Damage', 'Speed', 'Strength required' ] as $label ) {
            $headers .= Html::element( 'th', [ 'scope' => 'col' ], $label );
        }
        return self::itemSection( 'Variants', Html::rawElement( 'div', [
            'class' => 'zho-item-variant-scroll', 'role' => 'region', 'aria-label' => 'Weapon variant comparison', 'tabindex' => '0',
        ], Html::rawElement( 'table', [ 'class' => 'zho-item-variant-table' ],
            Html::rawElement( 'thead', [], Html::rawElement( 'tr', [], $headers ) ) . Html::rawElement( 'tbody', [], $rows ) ) ) );
    }

    private static function itemSection( string $name, string $body, ?string $anchor = null, bool $staffOnly = false ): string {
        return Html::rawElement( 'section', [
            'class' => 'zho-item-section' . ( $staffOnly ? ' zho-item-restricted' : '' ),
            'id' => $anchor,
        ], Html::rawElement( 'h2', [], htmlspecialchars( $name ) . ( $staffOnly ? CatalogAccess::badge() : '' ) ) . $body );
    }

    private static function classEligibility(
        object $row, string $shard, string $category, string $slot, string $armorType
    ): string {
        $finder = Html::rawElement( 'p', [],
            EquipmentFinder::link( $shard, category: $category, slot: $slot, armorType: $armorType ) );
        $classes = EquipmentClassRules::eligibleClasses( $shard, $row );
        if ( $classes === null ) {
            return self::itemSection( 'Class eligibility',
                Html::rawElement( 'div', [ 'class' => 'zho-item-overview' ],
                    Html::element( 'p', [], 'Class equipment rules are unavailable for this shard.' ) . $finder ),
                'zho-item-class-eligibility' );
        }
        $links = [];
        $prefix = $shard === CatalogShard::OMEGA25 ? $shard . '/' : '';
        foreach ( $classes as $class => $label ) {
            $key = $class === 'mystic_archer' ? 'mysticarcher' : $class;
            $title = Catalog::publicTitle( 'class', $prefix . $key );
            $links[] = Html::element( 'a', [ 'href' => $title->getLocalURL() ], $label );
        }
        $summary = $links ? implode( ', ', $links ) : 'No classes';
        return self::itemSection( 'Class eligibility', Html::rawElement( 'div', [ 'class' => 'zho-item-overview' ],
            Html::rawElement( 'p', [], $summary ) .
            Html::element( 'p', [], 'Based on your primary class. Stat requirements and enchantments on individual items still apply.' ) .
            $finder ),
            'zho-item-class-eligibility' );
    }

    public static function render( object $row, bool $staff ): string {
        if ( !(int)$row->is_active ) {
            return Html::element( 'p', [ 'class' => 'zho-pol-retired' ], 'Retired from the current source.' );
        }
        $detail = json_decode( $row->detail, true ) ?? [];
        $data = $detail['player_item'] ?? [];
        $shard = CatalogShard::forKey( $row->entity_key );
        $acquisition = '';
        $staffSources = [];
        $publicActions = [];
        $vanity = $detail['vanity'] ?? null;
        if ( $vanity !== null ) {
            $link = Html::element( 'a', [ 'href' => CatalogShard::catalogUrl( $shard, 'vanity' ) ], 'Vanity Shop' );
            $acquisition .= Html::rawElement( 'p', [], $link . ' · ' . htmlspecialchars( VanityCatalog::prices( $vanity ) ) );
            $publicActions['vanity'] = Html::element( 'a', [
                'class' => 'zho-crafting-entry', 'href' => CatalogShard::catalogUrl( $shard, 'vanity' ),
            ], 'Browse Vanity Shop' );
        }
        foreach ( self::SOURCES as $kind => $label ) {
            $restricted = isset( self::STAFF_SOURCES[$kind] );
            if ( $restricted && !$staff ) {
                continue;
            }
            $entries = $data['sources'][$kind] ?? [];
            if ( !$entries ) {
                continue;
            }
            if ( $kind === 'exchange' ) {
                $pieces = self::linkedItems( $entries, $shard );
                if ( $pieces ) {
                    $guide = Html::element( 'a', [ 'href' => Title::makeTitle( NS_MAIN, 'Pentagram Items' )->getLocalURL() ],
                        'Pentagram Items' );
                    $instructions = $shard === CatalogShard::OMEGA25 ?
                        'Complete the matching Pentagram and turn it in. See ' . $guide . '.' :
                        'Complete the matching Pentagram and claim your reward from its shrine lord.';
                    $acquisition .= Html::element( 'h3', [ 'id' => 'zho-acquire-exchange' ], $label ) .
                        Html::rawElement( 'p', [], $instructions ) .
                        Html::rawElement( 'details', [ 'open' => true ],
                            Html::element( 'summary', [], 'Pentagram pieces' ) .
                            Html::rawElement( 'ul', [], implode( '', array_map(
                                static fn ( $link ) => Html::rawElement( 'li', [], $link ), $pieces
                            ) ) )
                        );
                    $element = preg_match( '/\bof the (\w+) Element$/iD', $row->label, $match ) ? $match[1] . ' ' : '';
                    $publicActions['exchange'] = Html::element( 'a', [
                        'class' => 'zho-crafting-entry', 'href' => '#zho-acquire-exchange',
                    ], "View {$element}Pentagram pieces" );
                }
                continue;
            }
            $links = [];
            if ( $kind === 'loot' || $kind === 'champion' ) {
                $npcs = Catalog::query( 'npc', [ 'entity_key' => $entries, 'is_active' => 1 ],
                    NpcVariants::IDENTITY_FIELDS )->orderBy( [ 'label', 'entity_key' ] )
                    ->caller( __METHOD__ )->fetchResultSet();
                foreach ( $npcs as $npc ) {
                    if ( CatalogShard::forKey( $npc->entity_key ) !== $shard ) {
                        continue;
                    }
                    $group = NpcVariants::group( $npc->entity_key, $npc->label, $npc->source_path, $npc->slayer );
                    $links[$group] ??= [
                        CatalogShard::profileLabel( 'npc', $npc ),
                        Catalog::publicTitle( 'npc', $npc->entity_key )->getLocalURL(),
                    ];
                }
                usort( $links, static fn ( array $a, array $b ) => strnatcasecmp( $a[0], $b[0] ) );
                $links = array_map( static fn ( array $entry ) => Html::rawElement( 'li', [],
                    Html::element( 'a', [ 'href' => $entry[1] ], $entry[0] ) ), $links );
            } elseif ( $kind === 'vendor' ) {
                foreach ( $entries as $key ) {
                    $links[] = Html::element( 'li', [], ucfirst( str_replace( '_', ' ', $key ) ) );
                }
            } else {
                $type = [ 'craft' => 'recipe', 'gather' => 'skill' ][$kind];
                foreach ( $entries as $key ) {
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
            $total = $kind === 'loot' ? count( $links ) : (int)( $data['totals'][$kind] ?? count( $links ) );
            $additional = $total > count( $links ) ?
                Html::element( 'small', [], 'Showing ' . count( $links ) . " of $total sources" ) : '';
            if ( $restricted ) {
                $staffSources[$kind] = self::itemSection( $label,
                    Html::rawElement( 'ul', [
                        'class' => 'zho-item-loot-creatures', 'role' => 'list', 'tabindex' => '0',
                        'aria-label' => $label,
                    ], implode( '', $links ) ) . $additional, "zho-acquire-$kind", true );
            } else {
                $acquisition .= Html::element( 'h3', [ 'id' => "zho-acquire-$kind" ], $label ) .
                    Html::rawElement( 'ul', [], implode( '', $links ) ) . $additional;
                $publicActions[$kind] = Html::element( 'a', [
                    'class' => 'zho-crafting-entry', 'href' => "#zho-acquire-$kind",
                ], [ 'craft' => 'View crafting recipes', 'vendor' => 'See vendors', 'gather' => 'See gathering requirements' ][$kind] );
            }
        }
        $primary = CraftingPlanner::itemActions( $row ) ?: ( $publicActions['craft'] ?? $publicActions['exchange'] ??
            $publicActions['vendor'] ?? $publicActions['gather'] ?? $publicActions['vanity'] ?? '' );
        if ( ( $data['category'] ?? '' ) === 'weapons' &&
            ( isset( $data['base'] ) || !empty( $data['variants'] ) || CraftOfOmega::isSmithable( $data ) ) ) {
            $primary .= CraftOfOmega::link( $shard, CatalogShard::rawKey( $row->entity_key ) );
        }
        $overview = ItemDescriptions::render( $row, $detail );
        $cards = ( $data ? self::stats( $row, $detail ) : '' ) .
            ( $acquisition === '' ? '' : self::itemSection( 'How to get it',
                Html::rawElement( 'div', [ 'class' => 'zho-item-sources' ], $acquisition ) ) );
        $category = self::equipmentCategory( $row, $data['category'] ?? '' );
        $slot = $category === 'armor' ? ArmorSlots::forItem( $shard, $row ) : null;
        $armorType = $category === 'armor' ? ArmorTypes::forItem( $shard, $row ) : '';
        $eligibility = in_array( $category, [ 'weapons', 'armor', 'shields' ], true ) ?
            self::classEligibility( $row, $shard, $category, $slot ?? '', $armorType ) : '';
        $content = self::summary( $row, $shard, $primary, $slot, $armorType ) .
            ( $overview === '' ? '' : Html::rawElement( 'div', [ 'class' => 'zho-item-overview' ], $overview ) ) .
            $eligibility .
            ( $cards === '' ? '' : Html::rawElement( 'div', [ 'class' => 'zho-item-columns' ], $cards ) ) .
            self::variants( $row, $data, $shard ) .
            ( $staffSources['champion'] ?? '' ) . ( $staffSources['loot'] ?? '' );
        return $content === '' ? '' : Html::rawElement( 'section', [ 'class' => 'zho-pol-record zho-pol-item' ], $content );
    }
}
