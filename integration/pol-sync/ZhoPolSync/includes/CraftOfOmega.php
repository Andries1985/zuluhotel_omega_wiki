<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Html\Html;

final class CraftOfOmega {
    public const SECTION = 'craft-of-omega';

    // Both shards use the same six Dmg_mod tiers.
    private const MODIFIERS = [
        'none' => [ 'None', 0 ], 'ruin' => [ 'of Ruin', 5 ], 'might' => [ 'of Might', 10 ],
        'force' => [ 'of Force', 15 ], 'power' => [ 'of Power', 20 ], 'vanquishing' => [ 'of Vanquishing', 25 ],
        'devastation' => [ 'of Devastation', 30 ],
    ];
    private const EFFECTS = [
        'none' => [ 'None', '' ],
        'bloody' => [ 'Bloody', '50% chance on hit to restore health equal to half the damage dealt.' ],
    ];
    private const THEURGY = [
        '' => 'None', 'racial' => 'Racial Theurgy',
        'fire' => 'Perilous Theurgy · Fire', 'earth' => 'Perilous Theurgy · Earth',
        'air' => 'Perilous Theurgy · Air', 'water' => 'Perilous Theurgy · Water',
        'necro' => 'Perilous Theurgy · Necro', 'holy' => 'Perilous Theurgy · Holy',
    ];
    private const STATS = [
        'damage' => 'Weapon damage', 'speed' => 'Weapon speed', 'durability' => 'Durability',
        'strength' => 'Strength required',
    ];

    public static function link( string $shard, string $key = '' ): string {
        return Html::element( 'a', [
            'class' => 'zho-crafting-entry', 'href' => CatalogShard::catalogUrl( $shard, self::SECTION, $key ),
        ], $key === '' ? 'Craft of Omega' : 'Open in Craft of Omega' );
    }

    public static function isSmithable( array $data ): bool {
        foreach ( $data['sources']['craft'] ?? [] as $key ) {
            if ( str_starts_with( CatalogShard::rawKey( $key ), 'blacksmithy/' ) ) {
                return true;
            }
        }
        return false;
    }

    private static function stats( object $row, array $enchantable ): ?array {
        $fields = PlayerItemCatalog::fields( $row );
        if ( !preg_match( '/^(-?\d+)(?:–(-?\d+))?$/D', PlayerItemCatalog::weaponDamage( $row ), $match ) ) {
            return null;
        }
        return [
            'name' => PlayerItemCatalog::label( $row ),
            'damage' => [ (int)$match[1], (int)( $match[2] ?? $match[1] ) ],
            'speed' => isset( $fields['speed'] ) ? (int)$fields['speed'] : null,
            'durability' => isset( $fields['maxhp'] ) ? (int)$fields['maxhp'] : null,
            'strength' => isset( $fields['strrequired'] ) ? (int)$fields['strrequired'] : null,
            'skill' => PlayerItemCatalog::weaponSkill( $fields )[1] ?? '',
            'url' => Catalog::publicTitle( 'item', $row->entity_key )->getLocalURL(),
            'enchantable' => isset( $enchantable[strtolower( $fields['name'] ?? '' )] ),
        ];
    }

    private static function weapons( string $shard, array $enchantable ): array {
        $fields = [ 'entity_key', 'label', 'detail' ];
        $rows = PlayerItemCatalog::query( $shard, '', 'weapons', '', $fields )
            ->orderBy( [ 'label', 'entity_key' ] )->caller( __METHOD__ )->fetchResultSet();
        $bases = [];
        $keys = [];
        foreach ( $rows as $row ) {
            $data = PlayerItemCatalog::data( $row );
            $variants = array_column( $data['variants'] ?? [], 0, 1 );
            $smithable = self::isSmithable( $data );
            $stats = self::stats( $row, $enchantable );
            if ( $stats !== null && ( $variants || $smithable || $stats['enchantable'] ) ) {
                $bases[$row->entity_key] = [ 'stats' => $stats, 'keys' => $variants, 'smithable' => $smithable ];
                $keys += $variants;
            }
        }
        $variants = [];
        $rows = !$keys ? [] : Catalog::query( 'item', [ 'is_active' => 1, 'entity_key' => array_keys( $keys ) ], $fields )
            ->caller( __METHOD__ )->fetchResultSet();
        foreach ( $rows as $row ) {
            $data = PlayerItemCatalog::data( $row );
            if ( CatalogShard::forKey( $row->entity_key ) === $shard && ( $data['category'] ?? '' ) === 'weapons' ) {
                $variants[$row->entity_key] = [ 'stats' => self::stats( $row, $enchantable ), 'base' => $data['base'] ?? '' ];
            }
        }

        $weapons = [];
        foreach ( $bases as $baseKey => $base ) {
            $grades = [];
            foreach ( $base['keys'] as $key => $grade ) {
                $variant = $variants[$key] ?? null;
                if ( $variant && $variant['base'] === $baseKey && $variant['stats'] !== null ) {
                    $grades[CatalogShard::rawKey( $key )] = [ 'label' => $grade, 'stats' => $variant['stats'] ];
                }
            }
            if ( $grades || $base['smithable'] || $base['stats']['enchantable'] ) {
                $weapons[CatalogShard::rawKey( $baseKey )] = [
                    'base' => $base['stats'], 'variants' => $grades, 'smithable' => $base['smithable'],
                ];
            }
        }
        uasort( $weapons, static fn ( array $a, array $b ) => strnatcasecmp( $a['base']['name'], $b['base']['name'] ) );
        return $weapons;
    }

    private static function picker( string $name, string $label, array $options ): string {
        $html = '';
        foreach ( $options as $key => $text ) {
            $html .= Html::element( 'option', [ 'value' => $key ], $text );
        }
        $id = 'zho-craft-omega-' . $name;
        return Html::rawElement( 'div', [], Html::element( 'label', [ 'for' => $id ], $label ) .
            Html::rawElement( 'select', [ 'name' => $name, 'id' => $id ], $html ) );
    }

    public static function render( string $shard, string $requested ): string {
        $rules = json_decode( file_get_contents( dirname( __DIR__ ) . '/craft-of-omega-rules.json' ),
            true, 512, JSON_THROW_ON_ERROR )[$shard];
        $ores = $rules['ores'];
        uasort( $ores, static fn ( array $a, array $b ) =>
            [ $a['difficulty'], $a['name'] ] <=> [ $b['difficulty'], $b['name'] ] );
        $effects = self::EFFECTS;
        foreach ( $rules['slayers'] as $key => [ $name, $targets ] ) {
            $detail = 'Deals double damage before defenses against matching ' . implode( ', ', $targets ) . ' targets.';
            if ( $targets === [ 'Human' ] ) {
                $detail = 'Deals double damage before defenses against Human NPCs.';
                $detail .= ' Also applies a 1.5× multiplier against eligible player targets.';
            }
            $effects[$key] = [ $name, $detail ];
        }
        $weapons = self::weapons( $shard, array_fill_keys( $rules['enchantable'], true ) );
        $requested = mb_substr( trim( $requested ), 0, 100 );
        $nav = Html::rawElement( 'div', [ 'class' => 'zho-craft-omega-shards' ],
            CatalogShard::nav( $shard, self::SECTION, $requested ) );
        if ( !$weapons ) {
            return $nav . Html::element( 'p', [], 'No supported weapons are available on this shard yet.' );
        }
        $aliases = [];
        $signatures = [];
        foreach ( $weapons as $key => $weapon ) {
            $grades = [];
            foreach ( $weapon['variants'] as $variantKey => $variant ) {
                $grades[$variant['label']] = $variantKey;
            }
            ksort( $grades );
            $signature = json_encode( [
                array_diff_key( $weapon['base'], [ 'url' => true ] ),
                array_map( static fn ( string $variantKey ) =>
                    array_diff_key( $weapon['variants'][$variantKey]['stats'], [ 'url' => true ] ), $grades ),
                $weapon['smithable'],
            ], JSON_THROW_ON_ERROR );
            if ( isset( $signatures[$signature] ) ) {
                [ $primary, $primaryGrades ] = $signatures[$signature];
                $aliases[$key] = $primary;
                foreach ( $grades as $grade => $variantKey ) {
                    $aliases[$variantKey] = $primaryGrades[$grade];
                }
                unset( $weapons[$key] );
            } else {
                $signatures[$signature] = [ $key, $grades ];
            }
        }
        $inputs = self::picker( 'base', 'Base weapon',
            array_map( static fn ( array $weapon ) => $weapon['base']['name'], $weapons ) ) .
            self::picker( 'ore', 'Ingot grade', [ '' => 'None' ] +
                array_map( static fn ( array $ore ) => $ore['name'], $ores ) ) .
            self::picker( 'variant', 'Weapon variant', [ '' => 'Standard' ] ) .
            self::picker( 'modifier', 'Damage modifier', array_map( static fn ( array $mod ) => $mod[0], self::MODIFIERS ) ) .
            self::picker( 'effect', 'On-hit effect or slayer', array_map( static fn ( array $effect ) => $effect[0], $effects ) );
        if ( $shard === CatalogShard::PRIMARY ) {
            $inputs .= self::picker( 'blood', 'Blood Seeking applications', [ '0', '1', '2', '3', '4', '5', '6' ] ) .
                self::picker( 'theurgy', 'Theurgy effect', self::THEURGY ) .
                Html::element( 'button', [ 'type' => 'button', 'data-next-variant' => '' ], 'Apply Advanced Theurgy' ) .
                Html::element( 'p', [ 'data-ritual-note' => '', 'class' => 'zho-craft-omega-note', 'hidden' => true ],
                    'The weapon already has a slayer or another hit effect.' );
        }
        $head = '';
        foreach ( [ 'Stat', 'Base', 'Preview' ] as $label ) {
            $head .= Html::element( 'th', [ 'scope' => 'col' ], $label );
        }
        $stats = '';
        foreach ( self::STATS as $key => $label ) {
            $stats .= Html::rawElement( 'tr', [], Html::element( 'th', [ 'scope' => 'row' ], $label ) .
                Html::element( 'td', [ 'data-base' => $key ] ) . Html::element( 'td', [ 'data-preview' => $key ] ) );
        }
        $table = Html::rawElement( 'table', [], Html::rawElement( 'thead', [], Html::rawElement( 'tr', [], $head ) ) .
            Html::rawElement( 'tbody', [], $stats ) );
        $result = Html::rawElement( 'section', [ 'class' => 'zho-craft-omega-result', 'aria-live' => 'polite' ],
            Html::rawElement( 'header', [], Html::element( 'small', [], CatalogShard::LABELS[$shard] ) .
                Html::element( 'h2', [ 'data-item-name' => '' ] ) . Html::element( 'small', [ 'data-item-skill' => '' ] ) ) .
            $table . Html::element( 'dl', [ 'data-item-effects' => '', 'hidden' => true ] ) .
            Html::element( 'a', [ 'data-item-link' => '' ], 'View item details' ) );
        $settings = [
            'weapons' => $weapons, 'modifiers' => self::MODIFIERS, 'effects' => $effects, 'ores' => $ores,
            'stats' => array_keys( self::STATS ), 'requested' => $aliases[$requested] ?? $requested,
        ];
        return $nav . Html::rawElement( 'div', [
            'class' => 'zho-craft-omega', 'data-settings' => json_encode( $settings, JSON_THROW_ON_ERROR ), 'hidden' => true,
        ], Html::rawElement( 'section', [ 'class' => 'zho-craft-omega-build' ],
            Html::element( 'h2', [], 'Build an item' ) . $inputs .
            Html::element( 'p', [ 'data-build-note' => '', 'class' => 'zho-craft-omega-note', 'hidden' => true ],
                'Ingot previews use standard crafting quality and apply the metal’s own effects.' ) ) . $result ) .
            Html::element( 'p', [ 'class' => 'zho-craft-omega-note' ],
                'Weapon damage is shown before combat bonuses and target defenses. The preview does not show how to obtain a roll.' ) .
            Html::element( 'noscript', [], 'Enable JavaScript to preview a weapon build.' );
    }
}
