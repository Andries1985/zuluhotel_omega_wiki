<?php

namespace MediaWiki\Extension\ZhoPolSync;

final class ArmorSlots {
    public const LABELS = [
        'head' => 'Head',
        'neck' => 'Neck',
        'chest' => 'Chest',
        'arms' => 'Arms',
        'gloves' => 'Gloves',
        'legs' => 'Legs',
        'feet' => 'Feet',
        'cloak' => 'Cloak',
        'robe' => 'Robe',
        'shirt' => 'Shirt',
        'tunic' => 'Outer shirt or tunic',
        'skirt' => 'Skirt',
        'waist' => 'Waist',
        'ring' => 'Ring',
        'talisman' => 'Talisman',
        'wrists' => 'Wrists',
        'ears' => 'Ears',
    ];

    private const SLOT_BY_LAYER = [
        3 => 'feet', 4 => 'legs', 5 => 'shirt', 6 => 'head', 7 => 'gloves',
        8 => 'ring', 9 => 'talisman', 10 => 'neck', 12 => 'waist', 13 => 'chest',
        14 => 'wrists', 17 => 'tunic', 18 => 'ears', 19 => 'arms', 20 => 'cloak',
        22 => 'robe', 23 => 'skirt', 24 => 'legs',
    ];

    public static function forItem( string $shard, object $row ): string {
        static $layers;
        if ( $layers === null ) {
            $file = __DIR__ . '/armor-layers.json';
            $layers = is_readable( $file ) ? json_decode( file_get_contents( $file ), true ) ?? [] : [];
        }
        $graphic = (int)( $row->graphic ?: $row->objtype );
        return self::SLOT_BY_LAYER[$layers[$shard][$graphic] ?? 0] ?? '';
    }
}
