<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Html\Html;
use MediaWiki\Request\WebRequest;
use MediaWiki\SpecialPage\SpecialPage;

final class EquipmentFinder {
    public const SECTION = 'equipment';
    private const CATEGORIES = [ 'weapons' => 'Weapons', 'armor' => 'Armor', 'shields' => 'Shields' ];
    private const RANGE = [ '' => 'Any range', 'melee' => 'Melee', 'ranged' => 'Ranged' ];
    private const SORT = [
        'strength' => 'Lowest Strength first', 'damage' => 'Highest maximum damage first',
        'speed' => 'Highest speed first', 'dps' => 'Highest estimated DPS first', 'name' => 'Weapon name',
    ];

    public static function link(
        string $shard, ?int $skill = null, string $category = 'weapons', ?string $class = null,
        string $slot = '', string $armorType = ''
    ): string {
        $params = [ 'shard' => $shard, 'type' => self::SECTION, 'category' => $category ];
        if ( $skill !== null ) {
            $params['skill'] = $skill;
        }
        if ( $class !== null ) {
            $params['class'] = $class;
        }
        if ( $category === 'armor' ) {
            if ( isset( ArmorSlots::LABELS[$slot] ) ) {
                $params['slot'] = $slot;
            }
            if ( isset( ArmorTypes::LABELS[$armorType] ) ) {
                $params['armorType'] = $armorType;
            }
        }
        return Html::element( 'a', [
            'class' => 'zho-crafting-entry',
            'href' => SpecialPage::getTitleFor( 'PolCatalog' )->getLocalURL( $params ),
        ], 'Equipment Finder' );
    }

    public static function render( string $shard, WebRequest $request ): string {
        $category = $request->getVal( 'category', 'weapons' );
        $category = isset( self::CATEGORIES[$category] ) ? $category : 'weapons';
        $isWeapon = $category === 'weapons';
        $isArmor = $category === 'armor';
        $minArmor = $isWeapon ? null : self::minimum( $request, 'minArmor' );
        $minDamage = $isWeapon ? self::minimum( $request, 'minDamage' ) : null;
        $minSpeed = $isWeapon ? self::minimum( $request, 'minSpeed' ) : null;
        $requestedMinDps = $request->getVal( 'minDps', '' );
        $minDps = $isWeapon && preg_match( '/^(?:\d+|\d*\.\d)$/D', $requestedMinDps ) &&
            is_finite( (float)$requestedMinDps ) ? (float)$requestedMinDps : null;
        $requestedDexterity = $isWeapon ? self::minimum( $request, 'dexterity' ) : null;
        $dexterity = min( WeaponDps::MAX_DEXTERITY, $requestedDexterity ?? WeaponDps::DEFAULT_DEXTERITY );
        $weaponMinimums = array_filter( [ 'minDamage' => $minDamage, 'minSpeed' => $minSpeed, 'minDps' => $minDps ],
            static fn ( $value ) => $value !== null );
        $slot = $request->getVal( 'slot', '' );
        $slot = $isArmor && isset( ArmorSlots::LABELS[$slot] ) ? $slot : '';
        $availableSlots = $slot === '' ? [] : [ $slot => true ];
        $armorType = $request->getVal( 'armorType', '' );
        $armorType = $isArmor && isset( ArmorTypes::LABELS[$armorType] ) ? $armorType : '';
        $availableTypes = $armorType === '' ? [] : [ $armorType => true ];
        $requestedClass = $request->getVal( 'class' );
        $class = $requestedClass !== null && isset( EquipmentClassRules::CHOICES[$requestedClass] ) ? $requestedClass : '';
        $requestedStrength = $request->getVal( 'strength' );
        $strength = preg_match( '/^\d{1,5}$/D', $requestedStrength ?? '' ) ? min( 6000, (int)$requestedStrength ) : null;
        $requestedEquippable = $request->getVal( 'equippable' );
        $equippableOnly = $requestedEquippable === '1';
        $strengthLimit = $equippableOnly && $class !== '' ? $strength : null;
        $rules = $class === '' ? null : EquipmentClassRules::forClass( $shard, $class );
        $allows = static fn ( object $row ): bool =>
            $class === '' || ( $rules !== null && EquipmentClassRules::allows( $row, $rules ) );
        $sortOptions = $isWeapon ? self::SORT : [
            'strength' => self::SORT['strength'], 'armor' => 'Highest armor rating first', 'name' => 'Item name',
        ];
        $choices = [ '' => 'Any weapon skill' ];
        $items = [];
        if ( $isWeapon ) {
            $classWeapons = $class === '' ? PlayerItemCatalog::weaponResults( $shard, '', '' ) :
                PlayerItemCatalog::eligibleWeapons( $shard, $allows );
            foreach ( $classWeapons as $row ) {
                $weaponSkill = PlayerItemCatalog::weaponSkill( PlayerItemCatalog::fields( $row ) );
                if ( $weaponSkill !== null ) {
                    [ $id, $name ] = $weaponSkill;
                    $choices[(string)$id] = $name;
                }
            }
            $records = $strengthLimit === null ? $classWeapons :
                PlayerItemCatalog::eligibleWeapons( $shard, static fn ( object $row ): bool =>
                    $allows( $row ) && self::requiredStrength( PlayerItemCatalog::fields( $row ) ) <= $strengthLimit );
        } else {
            $records = PlayerItemCatalog::defenseEquipment( $shard, $category );
        }
        foreach ( $records as $row ) {
            $itemSlot = $isArmor ? ArmorSlots::forItem( $shard, $row ) : '';
            if ( $itemSlot !== '' ) {
                $availableSlots[$itemSlot] = true;
            }
            $itemType = $isArmor ? ArmorTypes::forItem( $shard, $row ) : '';
            if ( $itemType !== '' ) {
                $availableTypes[$itemType] = true;
            }
            if ( ( !$isWeapon && !$allows( $row ) ) || ( $slot !== '' && $slot !== $itemSlot ) ||
                ( $armorType !== '' && $armorType !== $itemType )
            ) {
                continue;
            }
            $fields = PlayerItemCatalog::fields( $row );
            [ $id, $skillName ] = PlayerItemCatalog::weaponSkill( $fields ) ?? [ '', '—' ];
            if ( $id !== '' ) {
                $choices[(string)$id] = $skillName;
            }
            $damage = $isWeapon ? PlayerItemCatalog::weaponDamage( $row ) : '';
            $speed = (int)( $fields['speed'] ?? 0 ) ?: null;
            $item = [
                'record' => $row,
                'name' => PlayerItemCatalog::label( $row ),
                'skill' => (string)$id,
                'skillName' => $skillName,
                'range' => (int)( $fields['projectile'] ?? 0 ) > 0 ? 'ranged' : 'melee',
                'strength' => self::requiredStrength( $fields ),
                'damage' => $damage,
                'lowDamage' => $isWeapon ? self::damageBound( $damage ) : null,
                'speed' => $speed,
                'dps' => $isWeapon ? WeaponDps::estimate( $damage, $speed, $dexterity ) : null,
                'armor' => isset( $row->armor ) ? (int)$row->armor : null,
                'slot' => $itemSlot,
                'armorType' => $itemType,
            ];
            if ( $isWeapon ) {
                $items[] = $item;
                continue;
            }
            $identity = serialize( [
                mb_strtolower( $item['name'] ), $item['armor'], $item['strength'], $itemSlot, $itemType,
            ] );
            $current = $items[$identity]['record'] ?? null;
            if ( $current === null || ( empty( PlayerItemCatalog::data( $current )['sources']['craft'] ) &&
                !empty( PlayerItemCatalog::data( $row )['sources']['craft'] ) )
            ) {
                $items[$identity] = $item;
            }
        }
        asort( $choices, SORT_NATURAL | SORT_FLAG_CASE );
        $choices = [ '' => 'Any weapon skill' ] + $choices;
        $skill = $request->getVal( 'skill', '' );
        $skill = $isWeapon && isset( $choices[$skill] ) ? $skill : '';
        $range = $request->getVal( 'range', '' );
        $range = $isWeapon && isset( self::RANGE[$range] ) ? $range : '';
        $sort = $request->getVal( 'sort', 'strength' );
        $sort = isset( $sortOptions[$sort] ) ? $sort : 'strength';
        // Explicit empty and unchecked values take precedence over browser preferences.
        $preferences = array_filter( [
            'class' => $requestedClass === null ? null : $class,
            'strength' => $requestedStrength === null ? null : ( $strength ?? '' ),
            'equippable' => $requestedEquippable === null ? null : (int)$equippableOnly,
        ], static fn ( $value ) => $value !== null );
        $filters = [ 'shard' => $shard, 'type' => self::SECTION, 'category' => $category, 'sort' => $sort ] + $preferences;
        if ( $isWeapon ) {
            $filters += [ 'skill' => $skill, 'range' => $range ] + $weaponMinimums;
            if ( $requestedDexterity !== null ) {
                $filters['dexterity'] = $dexterity;
            }
        } elseif ( $isArmor ) {
            if ( $slot !== '' ) {
                $filters['slot'] = $slot;
            }
            if ( $armorType !== '' ) {
                $filters['armorType'] = $armorType;
            }
        }

        if ( $minArmor !== null ) {
            $filters['minArmor'] = $minArmor;
        }

        $title = SpecialPage::getTitleFor( 'PolCatalog' );
        $tabs = '';
        foreach ( self::CATEGORIES as $key => $label ) {
            $params = [ 'shard' => $shard, 'type' => self::SECTION, 'category' => $key ] + $preferences;
            if ( $key === 'armor' ) {
                $params += array_intersect_key( $filters, [ 'slot' => true, 'armorType' => true ] );
            }
            if ( $key === 'weapons' ) {
                $params += $weaponMinimums;
                if ( $requestedDexterity !== null ) {
                    $params['dexterity'] = $dexterity;
                }
            } elseif ( $minArmor !== null ) {
                $params['minArmor'] = $minArmor;
            }
            $tabs .= Html::element( 'a', [
                'href' => $title->getLocalURL( $params ),
                'aria-current' => $key === $category ? 'page' : null,
            ], $label );
        }
        $weaponFilters = $isWeapon ? self::select( 'skill', 'Weapon skill', $choices, $skill ) .
            self::select( 'range', 'Range', self::RANGE, $range ) .
            self::minimumInput( 'minDamage', 'Minimum damage (low end)', $minDamage ) .
            self::minimumInput( 'minSpeed', 'Minimum weapon speed', $minSpeed ) .
            self::minimumInput( 'minDps', 'Minimum estimated DPS', $minDps, 0.1 ) .
            Html::rawElement( 'label', [], Html::element( 'span', [], 'Dexterity for DPS' ) .
                Html::element( 'input', [
                    'type' => 'number', 'name' => 'dexterity', 'min' => 0, 'max' => WeaponDps::MAX_DEXTERITY,
                    'step' => 1, 'value' => $dexterity, 'data-default-dexterity' => WeaponDps::DEFAULT_DEXTERITY,
                ] ) ) : '';
        $armorFilters = $isArmor ?
            self::select( 'slot', 'Armor slot', [ '' => 'Any slot' ] +
                array_intersect_key( ArmorSlots::LABELS, $availableSlots ), $slot ) .
            self::select( 'armorType', 'Armor type', [ '' => 'Any type' ] +
                array_intersect_key( ArmorTypes::LABELS, $availableTypes ), $armorType ) : '';
        $ratingFilter = $isWeapon ? '' : self::minimumInput( 'minArmor', 'Minimum armor rating', $minArmor );
        $form = Html::rawElement( 'form', [
            'method' => 'get', 'action' => wfScript(), 'class' => 'zho-progression-form', 'id' => 'zho-equipment-form',
        ],
            Html::hidden( 'title', $title->getPrefixedDBkey() ) . Html::hidden( 'type', self::SECTION ) .
            Html::hidden( 'category', $category ) .
            self::select( 'shard', 'Shard', CatalogShard::LABELS, $shard ) .
            self::select( 'class', 'Primary class', EquipmentClassRules::CHOICES, $class ) . $weaponFilters . $armorFilters . $ratingFilter .
            Html::rawElement( 'label', [], Html::element( 'span', [], 'Base Strength' ) .
                Html::element( 'input', [
                    'type' => 'number', 'name' => 'strength', 'min' => 0, 'max' => 6000, 'step' => 1,
                    'value' => $strength, 'placeholder' => 'Optional',
                ] ) ) .
            self::select( 'sort', 'Sort by', $sortOptions, $sort ) .
            Html::rawElement( 'label', [ 'class' => 'zho-equip-only' ],
                Html::element( 'input', [
                    'type' => 'checkbox', 'name' => 'equippable', 'value' => '1', 'checked' => $equippableOnly,
                ] ) . Html::element( 'span', [], 'Only show gear I can equip' ) ) .
            Html::element( 'button', [ 'type' => 'submit' ], 'Find ' . strtolower( self::CATEGORIES[$category] ) ) .
            Html::element( 'button', [
                'type' => 'button', 'id' => 'zho-equipment-reset', 'hidden' => true,
            ], 'Reset saved settings' ) );
        $html = PlayerItemCatalog::breadcrumb( $shard, $category, 'Equipment Finder' ) .
            Html::rawElement( 'nav', [ 'class' => 'zho-pol-nav zho-pol-shards', 'aria-label' => 'Equipment category' ], $tabs ) .
            Html::element( 'p', [], ( $isWeapon ?
                'Estimated DPS uses base weapon damage and assumes every swing hits. Character damage bonuses, target defenses, and on-hit effects are excluded. ' :
                'Armor ratings are for individual pieces before material and other bonuses. ' ) .
                'Choose your highest-level class and enter your base Strength to check equip requirements. '
                . 'Enchantments and effects on an individual item can change eligibility.' ) .
            $form;
        if ( $equippableOnly && $strengthLimit === null ) {
            return $html . Html::element( 'p', [], 'Select your primary class and enter your base Strength to see gear you can equip.' );
        }
        if ( $class !== '' && $rules === null ) {
            return $html . Html::element( 'p', [], 'Class equipment rules are unavailable for this shard.' );
        }
        $items = array_values( array_filter( $items, static fn ( array $item ) =>
            ( $skill === '' || $item['skill'] === $skill ) &&
            ( $range === '' || $item['range'] === $range ) &&
            ( $strengthLimit === null || $item['strength'] <= $strengthLimit ) &&
            ( $minArmor === null || ( $item['armor'] !== null && $item['armor'] >= $minArmor ) ) &&
            ( $minDamage === null || ( $item['lowDamage'] !== null && $item['lowDamage'] >= $minDamage ) ) &&
            ( $minSpeed === null || ( $item['speed'] !== null && $item['speed'] >= $minSpeed ) ) &&
            ( $minDps === null || ( $item['dps'] !== null && WeaponDps::rounded( $item['dps'] ) >= $minDps ) ) ) );
        if ( !$items ) {
            return $html . Html::element( 'p', [], $isWeapon ? 'No weapons match these filters.' : 'No equipment matches these filters.' );
        }
        usort( $items, static function ( array $a, array $b ) use ( $strength, $sort ): int {
            if ( $strength !== null && $sort !== 'dps' ) {
                $aGap = max( 0, $a['strength'] - $strength );
                $bGap = max( 0, $b['strength'] - $strength );
                if ( $aGap !== $bGap ) {
                    return $aGap <=> $bGap;
                }
            }
            $priority = match ( $sort ) {
                'strength' => $a['strength'] <=> $b['strength'],
                'damage' => ( self::damageBound( $b['damage'], true ) ?? -1 ) <=>
                    ( self::damageBound( $a['damage'], true ) ?? -1 ),
                'speed' => ( $b['speed'] ?? -1 ) <=> ( $a['speed'] ?? -1 ),
                'dps' => ( $b['dps'] ?? -INF ) <=> ( $a['dps'] ?? -INF ),
                'armor' => ( $b['armor'] ?? -1 ) <=> ( $a['armor'] ?? -1 ),
                default => 0,
            };
            return $priority ?: strnatcasecmp( $a['name'], $b['name'] );
        } );
        $total = count( $items );
        $label = match ( $category ) {
            'armor' => $total === 1 ? 'armor piece' : 'armor pieces',
            'shields' => $total === 1 ? 'shield' : 'shields',
            default => $total === 1 ? 'weapon' : 'weapons',
        };
        $summary = "$total $label";
        if ( $slot !== '' ) {
            $summary .= ' · ' . ArmorSlots::LABELS[$slot];
        }
        if ( $armorType !== '' ) {
            $summary .= ' · ' . ArmorTypes::LABELS[$armorType];
        }
        if ( $class !== '' ) {
            $summary .= ' · ' . EquipmentClassRules::CHOICES[$class];
        }
        if ( $minArmor !== null ) {
            $summary .= " · Base armor $minArmor+";
        }
        if ( $minDamage !== null ) {
            $summary .= " · Low-end damage $minDamage+";
        }
        if ( $minSpeed !== null ) {
            $summary .= " · Speed $minSpeed+";
        }
        if ( $minDps !== null ) {
            $summary .= " · Estimated DPS $minDps+";
        }
        if ( $equippableOnly ) {
            $summary .= " · Equippable at $strength Strength";
        } elseif ( $strength !== null ) {
            $ready = count( array_filter( $items, static fn ( array $item ) => $item['strength'] <= $strength ) );
            $summary .= " · $ready within your Strength · " . ( $total - $ready ) . ' need more';
        }
        $pager = new CatalogPager( $request, $total, 30 );
        $slice = array_slice( $items, $pager->offset, $pager->size );
        $previewModes = $isWeapon ? CraftOfOmega::previewModes( $shard ) : [];
        $recipes = self::recipes( $slice, $shard );
        $rows = '';
        foreach ( $slice as $item ) {
            $rows .= self::row( $item, $strength, $shard, $recipes, $previewModes, $category );
        }
        $headers = '';
        $columns = $isWeapon ? [ 'Weapon', 'Combat skill', 'Damage', 'Speed', 'Estimated DPS', 'Strength required', 'Crafting' ] :
            [ $category === 'shields' ? 'Shield' : 'Armor piece', 'Base armor rating', 'Strength required', 'Crafting' ];
        if ( $isArmor ) {
            array_splice( $columns, 1, 0, [ 'Slot', 'Armor type' ] );
        }
        foreach ( $columns as $label ) {
            $headers .= Html::element( 'th', [ 'scope' => 'col' ], $label );
        }
        return $html . Html::element( 'h2', [ 'id' => 'zho-equipment-results' ], $summary ) .
            Html::rawElement( 'div', [
                'class' => 'zho-equipment-table' . ( $isWeapon ? '' : ' zho-equipment-defense' ),
                'role' => 'region', 'tabindex' => 0,
                'aria-labelledby' => 'zho-equipment-results',
            ], Html::rawElement( 'table', [ 'class' => 'wikitable' ],
                Html::rawElement( 'thead', [], Html::rawElement( 'tr', [], $headers ) ) .
                Html::rawElement( 'tbody', [], $rows ) ) ) .
            $pager->render( $title, $filters, '#zho-equipment-results' );
    }

    private static function requiredStrength( array $fields ): int {
        return max( 0, (int)( $fields['strrequired'] ?? 0 ) );
    }

    private static function damageBound( string $damage, bool $upper = false ): ?int {
        $parts = explode( '–', $damage, 2 );
        $bound = $upper ? ( $parts[1] ?? $parts[0] ) : $parts[0];
        return is_numeric( $bound ) ? (int)$bound : null;
    }

    private static function minimum( WebRequest $request, string $name ): ?int {
        $value = $request->getVal( $name, '' );
        return preg_match( '/^\d+$/D', $value ) ? (int)$value : null;
    }

    private static function minimumInput( string $name, string $label, int|float|null $value, float $step = 1 ): string {
        return Html::rawElement( 'label', [], Html::element( 'span', [], $label ) .
            Html::element( 'input', [
                'type' => 'number', 'name' => $name, 'min' => 0, 'step' => $step,
                'value' => $value, 'placeholder' => 'Optional',
            ] ) );
    }

    private static function recipes( array $weapons, string $shard ): array {
        $keys = [];
        foreach ( $weapons as $weapon ) {
            foreach ( PlayerItemCatalog::data( $weapon['record'] )['sources']['craft'] ?? [] as $key ) {
                if ( Catalog::validKey( $key ) && CatalogShard::forKey( $key ) === $shard ) {
                    $keys[$key] = true;
                }
            }
        }
        if ( !$keys ) {
            return [];
        }
        $recipes = [];
        $rows = Catalog::query( 'recipe', [ 'is_active' => 1, 'entity_key' => array_keys( $keys ) ],
            [ 'entity_key', 'label' ] )->caller( __METHOD__ )->fetchResultSet();
        foreach ( $rows as $row ) {
            $recipes[$row->entity_key] = Catalog::displayName( $row->label );
        }
        return $recipes;
    }

    private static function row(
        array $item, ?int $strength, string $shard, array $recipes, array $previewModes, string $category
    ): string {
        $isWeapon = $category === 'weapons';
        $record = $item['record'];
        $key = CatalogShard::rawKey( $record->entity_key );
        $recipeLinks = [];
        $weaponRecipes = array_intersect_key( $recipes,
            array_fill_keys( PlayerItemCatalog::data( $record )['sources']['craft'] ?? [], true ) );
        foreach ( $weaponRecipes as $recipe => $label ) {
            $recipeLinks[] = Html::element( 'a', [
                'href' => Catalog::publicTitle( 'recipe', $recipe )->getLocalURL(),
                'aria-label' => 'View ' . $label . ' recipe',
            ], count( $weaponRecipes ) === 1 ? 'View recipe' : $label . ' recipe' );
        }
        if ( isset( $previewModes[$key] ) ) {
            $recipeLinks[] = $previewModes[$key] === 'crafted' ?
                CraftOfOmega::craftedLink( $shard, $key, '0x6011' ) : CraftOfOmega::link( $shard, $key );
        }
        $required = (string)$item['strength'];
        if ( $strength !== null ) {
            $gap = max( 0, $item['strength'] - $strength );
            $required .= Html::element( 'small', [
                'class' => $gap ? 'zho-equip-needed' : 'zho-equip-ready',
            ], $gap ? "Need +$gap Strength" : 'Meets requirement' );
        }
        $name = Html::element( 'a', [ 'href' => Catalog::publicTitle( 'item', $record->entity_key )->getLocalURL() ],
            $item['name'] ) . ( $isWeapon ? Html::element( 'small', [], ucfirst( $item['range'] ) ) : '' );
        $stats = $isWeapon ? Html::element( 'td', [], $item['skillName'] ) .
            Html::element( 'td', [], $item['damage'] ?: '—' ) .
            Html::element( 'td', [], (string)( $item['speed'] ?? '—' ) ) .
            Html::element( 'td', [], WeaponDps::display( $item['dps'] ) ) :
            Html::element( 'td', [], (string)( $item['armor'] ?? '—' ) );
        if ( $category === 'armor' ) {
            $stats = Html::element( 'td', [], ArmorSlots::LABELS[$item['slot']] ?? '—' ) .
                Html::element( 'td', [], ArmorTypes::LABELS[$item['armorType']] ?? '—' ) . $stats;
        }
        return Html::rawElement( 'tr', [],
            Html::rawElement( 'th', [ 'scope' => 'row' ], $name ) . $stats .
            Html::rawElement( 'td', [], $required ) .
            Html::rawElement( 'td', [ 'class' => 'zho-equipment-actions' ], $recipeLinks ? implode( '', $recipeLinks ) : '—' ) );
    }

    private static function select( string $name, string $label, array $choices, string $value ): string {
        $options = '';
        foreach ( $choices as $key => $text ) {
            $options .= CraftingPlanner::option( (string)$key, $text, $value );
        }
        return Html::rawElement( 'label', [], Html::element( 'span', [], $label ) .
            Html::rawElement( 'select', [ 'name' => $name ], $options ) );
    }
}
