<?php

namespace MediaWiki\Extension\ZhoPolSync;

final class EquipmentClassRules {
    public const CHOICES = [
        '' => 'Any class',
        'bard' => 'Bard',
        'bladesinger' => 'Bladesinger',
        'crafter' => 'Crafter',
        'mage' => 'Mage',
        'mystic_archer' => 'Mystic Archer',
        'paladin' => 'Paladin',
        'powerplayer' => 'Powerplayer',
        'ranger' => 'Ranger',
        'thief' => 'Thief',
        'warrior' => 'Warrior',
    ];

    public static function forClass( string $shard, string $class ): ?array {
        static $data;
        if ( $data === null ) {
            $file = __DIR__ . '/equipment-class-rules.json';
            $data = is_readable( $file ) ? json_decode( file_get_contents( $file ), true ) ?? [] : [];
        }
        return $data[$shard]['classes'][$class] ?? null;
    }

    /** Return the eligible primary classes, or null if the rules are incomplete. */
    public static function eligibleClasses( string $shard, object $row ): ?array {
        $eligible = [];
        foreach ( self::CHOICES as $class => $label ) {
            if ( $class === '' ) {
                continue;
            }
            $rules = self::forClass( $shard, $class );
            if ( $rules === null ) {
                return null;
            }
            if ( self::allows( $row, $rules ) ) {
                $eligible[$class] = $label;
            }
        }
        return $eligible;
    }

    public static function allows( object $row, array $rules ): bool {
        $objtype = self::number( CatalogShard::rawKey( $row->entity_key ) );
        $graphic = self::number( PlayerItemCatalog::fields( $row )['graphic'] ?? '' ) ?: $objtype;
        if ( in_array( $objtype, $rules['ids'], true ) || in_array( $graphic, $rules['ids'], true ) ) {
            return false;
        }
        $details = json_decode( $row->detail, true ) ?? [];
        $props = array_column( $details['cprops'] ?? [], 1, 0 );
        foreach ( $rules['properties'] as $name ) {
            $value = trim( $props[$name] ?? '' );
            // Catalog CProps use POL's packed values, such as i10 for a fixed stat modifier.
            if ( $value !== '' && !preg_match( '/^(?:[ir]?-?0+(?:\.0+)?|s)$/D', $value ) ) {
                return false;
            }
        }
        $skill = trim( $props['skilladv'] ?? '' );
        return $rules['skills'] === null || !preg_match( '/^i?(-?\d+)$/D', $skill, $match )
            || in_array( (int)$match[1], $rules['skills'], true );
    }

    private static function number( string $value ): int {
        $value = trim( $value );
        return str_starts_with( strtolower( $value ), '0x' ) ? intval( $value, 16 ) : (int)$value;
    }
}
