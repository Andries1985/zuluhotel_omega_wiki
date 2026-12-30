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
        return (bool)self::smithingRecipes( $data );
    }

    public static function previewModes( string $shard ): array {
        $modes = [];
        foreach ( self::weapons( $shard, array_fill_keys( self::rules( $shard )['enchantable'], true ) ) as $key => $weapon ) {
            $modes[$key] = $weapon['base']['enchantable'] || $weapon['variants'] ? 'non-crafted' : 'crafted';
        }
        return $modes;
    }

    private static function rules( string $shard ): array {
        return json_decode( file_get_contents( dirname( __DIR__ ) . '/craft-of-omega-rules.json' ),
            true, 512, JSON_THROW_ON_ERROR )[$shard];
    }

    public static function recipeWeaponKeys( string $shard ): array {
        $keys = [];
        foreach ( self::weapons( $shard, [] ) as $weaponKey => $weapon ) {
            if ( $weapon['plannerRecipe'] !== null ) {
                $keys[$weapon['plannerRecipe']] = $weaponKey;
            }
        }
        return $keys;
    }

    public static function craftedLink( string $shard, string $weaponKey, string $metal ): string {
        return Html::element( 'a', [
            'href' => \MediaWiki\SpecialPage\SpecialPage::getTitleFor( 'PolCatalog' )->getLocalURL( [
                'shard' => $shard, 'type' => self::SECTION, 'q' => $weaponKey, 'mode' => 'crafted', 'ore' => $metal,
            ] ),
        ], 'Preview in Craft of Omega' );
    }

    private static function smithingRecipes( array $data ): array {
        return array_values( array_filter( $data['sources']['craft'] ?? [], static fn ( string $key ) =>
            str_starts_with( CatalogShard::rawKey( $key ), 'blacksmithy/' ) ) );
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
            'exceptionalSpeed' => !empty( $fields['hitscript'] ),
        ];
    }

    private static function weapons( string $shard, array $enchantable ): array {
        $fields = [ 'entity_key', 'label', 'detail' ];
        $rows = PlayerItemCatalog::query( $shard, '', 'weapons', '', $fields )
            ->orderBy( [ 'label', 'entity_key' ] )->caller( __METHOD__ )->fetchResultSet();
        $bases = [];
        $keys = [];
        $recipeKeys = [];
        foreach ( $rows as $row ) {
            $data = PlayerItemCatalog::data( $row );
            $variants = array_column( $data['variants'] ?? [], 0, 1 );
            $recipes = self::smithingRecipes( $data );
            $stats = self::stats( $row, $enchantable );
            if ( $stats !== null && ( $variants || $recipes || $stats['enchantable'] ) ) {
                $bases[$row->entity_key] = [ 'stats' => $stats, 'keys' => $variants, 'recipes' => $recipes ];
                $keys += $variants;
                foreach ( $recipes as $key ) {
                    $recipeKeys[$key] = true;
                }
            }
        }
        $supportedRecipes = [];
        $recipes = !$recipeKeys ? [] : Catalog::query( 'recipe', [ 'is_active' => 1, 'entity_key' => array_keys( $recipeKeys ) ],
            [ 'entity_key', 'label', 'skill_min', 'detail' ] )->caller( __METHOD__ )->fetchResultSet();
        foreach ( $recipes as $recipe ) {
            if ( CatalogShard::forKey( $recipe->entity_key ) === $shard && BlacksmithyPlanner::recipe( $recipe ) !== null ) {
                $supportedRecipes[$recipe->entity_key] = true;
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
            if ( $grades || $base['recipes'] || $base['stats']['enchantable'] ) {
                $plannerRecipes = array_values( array_filter( $base['recipes'], static fn ( string $key ) =>
                    isset( $supportedRecipes[$key] ) ) );
                $weapons[CatalogShard::rawKey( $baseKey )] = [
                    'base' => $base['stats'], 'variants' => $grades, 'smithable' => (bool)$base['recipes'],
                    'plannerRecipe' => count( $plannerRecipes ) === 1 ? $plannerRecipes[0] : null,
                ];
            }
        }
        uasort( $weapons, static fn ( array $a, array $b ) => strnatcasecmp( $a['base']['name'], $b['base']['name'] ) );
        return $weapons;
    }

    private static function picker( string $name, string $label, array $options, string $help = '' ): string {
        $html = '';
        foreach ( $options as $key => $text ) {
            $html .= Html::element( 'option', [ 'value' => $key ], $text );
        }
        $id = 'zho-craft-omega-' . $name;
        $info = $help === '' ? '' : Html::rawElement( 'details', [ 'class' => 'zho-craft-omega-info' ],
            Html::rawElement( 'summary', [ 'aria-label' => 'Help for ' . $label ],
                Html::element( 'span', [ 'aria-hidden' => 'true' ], 'i' ) ) .
            Html::element( 'p', [ 'id' => $id . '-help', 'class' => 'zho-craft-omega-popover' ], $help ) );
        return Html::rawElement( 'div', [], Html::rawElement( 'div', [ 'class' => 'zho-craft-omega-field-label' ],
            Html::element( 'label', [ 'for' => $id ], $label ) . $info ) .
            Html::rawElement( 'select', [
                'name' => $name, 'id' => $id, 'autocomplete' => 'off',
                'aria-describedby' => $help === '' ? null : $id . '-help',
            ], $html ) );
    }

    public static function render( string $shard, string $requested ): string {
        $rules = self::rules( $shard );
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
            Html::rawElement( 'div', [ 'data-build-fields' => 'crafted' ],
                self::picker( 'ore', 'Ingot grade', array_map( static fn ( array $ore ) => $ore['name'], $ores ),
                    'Each ingot supplies its starting quality and any damage or slayer effects.' ) .
                self::picker( 'quality', 'Crafting quality', [ 'standard' => 'Standard', 'exceptional' => 'Exceptional' ],
                    'Exceptional weapons gain quality from Arms Lore and Crafter level. Crafter level also increases weapon speed.' ) .
                Html::rawElement( 'div', [ 'data-exceptional-fields' => '', 'hidden' => true ],
                    Html::rawElement( 'div', [], Html::element( 'label', [
                        'for' => 'zho-craft-omega-armsLore', 'class' => 'zho-craft-omega-field-label',
                    ], 'Effective Arms Lore' ) . Html::element( 'input', [
                        'type' => 'number', 'name' => 'armsLore', 'id' => 'zho-craft-omega-armsLore',
                        'min' => 0, 'max' => 6000, 'step' => 1, 'data-quality-input' => '',
                    ] ) ) .
                    self::picker( 'crafter', 'Crafter level', range( 0, 6 ) ) ) ) .
            Html::rawElement( 'div', [ 'data-build-fields' => 'non-crafted' ],
            self::picker( 'variant', 'Weapon variant', [ '' => 'Standard' ] ) .
            self::picker( 'modifier', 'Damage modifier', array_map( static fn ( array $mod ) => $mod[0], self::MODIFIERS ) ) .
            self::picker( 'effect', 'On-hit effect or slayer', array_map( static fn ( array $effect ) => $effect[0], $effects ) ) .
            Html::element( 'p', [ 'data-enchant-note' => '', 'class' => 'zho-craft-omega-help', 'hidden' => true ],
                'This weapon variant cannot roll a damage modifier or hit effect.' ) );
        if ( $shard === CatalogShard::PRIMARY ) {
            $inputs .= self::picker( 'blood', 'Blood Seeking applications', [ '0', '1', '2', '3', '4', '5', '6' ],
                'Each successful ritual adds +5 weapon damage. Blood Seeking and the damage suffix share a +30 cap. Of Power starts at +20, leaving room for two applications.' ) .
                self::picker( 'theurgy', 'Ritual effect', self::THEURGY ) .
                Html::element( 'p', [ 'data-ritual-note' => '', 'class' => 'zho-craft-omega-note', 'hidden' => true ],
                    'The weapon already has a slayer or another hit effect.' );
        }
        $head = '';
        foreach ( [ 'stat' => 'Stat', 'reference' => 'Base', 'preview' => 'Preview' ] as $key => $label ) {
            $heading = Html::element( 'span', [ 'data-column-label' => '' ], $label );
            if ( $key !== 'stat' ) {
                $heading .= Html::rawElement( 'div', [ 'data-build-header' => '', 'hidden' => true ],
                    Html::element( 'strong', [ 'data-' . ( $key === 'reference' ? 'saved' : 'current' ) . '-name' => '' ] ) .
                    Html::element( 'small', [ 'data-build-meta' => '' ] ) );
            }
            $head .= Html::rawElement( 'th', [ 'scope' => 'col', 'data-column' => $key ], $heading );
        }
        $stats = '';
        foreach ( self::STATS + [ 'dps' => 'Estimated DPS' ] as $key => $label ) {
            $stats .= Html::rawElement( 'tr', [ 'class' => $key === 'dps' ? 'zho-craft-omega-dps-row' : null ],
                Html::element( 'th', [ 'scope' => 'row' ], $label ) .
                Html::element( 'td', [ 'data-base' => $key ] ) . Html::element( 'td', [ 'data-preview' => $key ] ) );
        }
        $table = Html::rawElement( 'table', [], Html::rawElement( 'thead', [], Html::rawElement( 'tr', [], $head ) ) .
            Html::rawElement( 'tbody', [], $stats ) );
        $actions = Html::rawElement( 'div', [ 'class' => 'zho-craft-omega-actions' ],
            Html::element( 'a', [ 'data-item-link' => '' ], 'View item details' ) .
            Html::element( 'a', [ 'data-planner-link' => '', 'hidden' => true ], 'Open in Blacksmithy planner' ) .
            Html::element( 'button', [ 'type' => 'button', 'data-copy-build' => '' ], 'Copy build link' ) .
            Html::element( 'button', [ 'type' => 'button', 'data-save-build' => '' ], 'Save for comparison' ) .
            Html::element( 'button', [ 'type' => 'button', 'data-remove-build' => '', 'hidden' => true ], 'Remove saved build' ) ) .
            Html::element( 'p', [ 'role' => 'status', 'data-build-status' => '', 'class' => 'zho-craft-omega-status' ] ) .
            Html::element( 'input', [
                'data-build-link' => '', 'type' => 'url', 'readonly' => true, 'hidden' => true, 'aria-label' => 'Build link',
            ] );
        $result = Html::rawElement( 'section', [ 'class' => 'zho-craft-omega-result', 'aria-live' => 'polite' ],
            Html::rawElement( 'header', [], Html::rawElement( 'div', [ 'class' => 'zho-craft-omega-preview-context' ],
                Html::element( 'strong', [ 'data-preview-heading' => '' ], 'Item preview' ) .
                Html::element( 'small', [ 'data-preview-mode' => '' ] ) ) .
                Html::rawElement( 'div', [ 'data-preview-identity' => '' ],
                    Html::element( 'h2', [ 'data-item-name' => '' ] ) . Html::element( 'small', [ 'data-item-skill' => '' ] ) ) ) .
            $table . Html::element( 'p', [ 'id' => 'zho-craft-omega-dps-help', 'class' => 'zho-craft-omega-dps-help' ],
                'DPS assumes every swing hits. It excludes character damage bonuses, target defenses, and on-hit effects.' ) .
            Html::rawElement( 'div', [ 'class' => 'zho-craft-omega-effects', 'hidden' => true ],
                Html::rawElement( 'div', [ 'data-saved-effects' => '', 'hidden' => true ],
                    Html::element( 'h3', [], 'Saved build effects' ) . Html::element( 'dl' ) ) .
                Html::rawElement( 'div', [ 'data-current-effects' => '' ],
                    Html::element( 'h3', [ 'data-effect-heading' => '' ], 'Applied effects' ) .
                    Html::element( 'dl', [ 'data-item-effects' => '' ] ) ) ) . $actions );
        $settings = [
            'weapons' => $weapons, 'modifiers' => self::MODIFIERS, 'effects' => $effects, 'ores' => $ores,
            'stats' => array_keys( self::STATS ), 'requested' => $aliases[$requested] ?? $requested,
            'shard' => CatalogShard::LABELS[$shard],
            'shareUrl' => CatalogShard::catalogUrl( $shard, self::SECTION ),
            'plannerUrl' => CatalogShard::catalogUrl( $shard, 'smithing' ),
            'dps' => WeaponDps::parameters(),
        ];
        $mode = Html::rawElement( 'div', [ 'class' => 'zho-craft-omega-modes', 'role' => 'group', 'aria-label' => 'Build type' ],
            Html::element( 'button', [ 'type' => 'button', 'data-mode' => 'non-crafted', 'aria-pressed' => 'true' ], 'Non-crafted' ) .
            Html::element( 'button', [ 'type' => 'button', 'data-mode' => 'crafted', 'aria-pressed' => 'false' ], 'Crafted' ) );
        $dexterity = Html::rawElement( 'div', [ 'class' => 'zho-craft-omega-dexterity' ],
            Html::element( 'label', [ 'for' => 'zho-craft-omega-dexterity' ], 'Dexterity' ) .
            Html::input( 'dexterity', (string)WeaponDps::DEFAULT_DEXTERITY, 'number', [
                'id' => 'zho-craft-omega-dexterity', 'min' => 0, 'max' => WeaponDps::MAX_DEXTERITY, 'step' => 1,
                'inputmode' => 'numeric', 'autocomplete' => 'off', 'aria-describedby' => 'zho-craft-omega-dps-help',
            ] ) );
        $build = Html::rawElement( 'section', [ 'class' => 'zho-craft-omega-build' ],
            Html::rawElement( 'header', [], Html::element( 'h2', [], 'Build an item' ) .
                Html::element( 'button', [ 'type' => 'button', 'data-reset-build' => '' ], 'Reset build' ) ) . $inputs );
        return $nav . Html::rawElement( 'div', [
            'class' => 'zho-craft-omega', 'data-settings' => json_encode( $settings, JSON_THROW_ON_ERROR ), 'hidden' => true,
        ], Html::rawElement( 'div', [ 'class' => 'zho-craft-omega-toolbar' ], $mode . $dexterity ) .
            Html::rawElement( 'div', [ 'class' => 'zho-craft-omega-grid' ], $build . $result ) ) .
            Html::element( 'noscript', [], 'Enable JavaScript to preview a weapon build.' );
    }
}
