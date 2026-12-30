<?php

namespace MediaWiki\Extension\ZhoPolSync;

final class ArmorTypes {
    public const LABELS = [
        'leather' => 'Leather',
        'studded' => 'Studded leather',
        'chainmail' => 'Chainmail',
        'ringmail' => 'Ringmail',
        'plate' => 'Plate',
        'bone' => 'Bone',
        'cloth' => 'Cloth',
        'other' => 'Other',
    ];

    public static function forItem( string $shard, object $row ): string {
        static $data;
        if ( $data === null ) {
            $file = __DIR__ . '/armor-types.json';
            $data = is_readable( $file ) ? json_decode( file_get_contents( $file ), true ) ?? [] : [];
        }
        $types = $data[$shard] ?? null;
        if ( $types === null ) {
            return '';
        }
        $objtype = (int)$row->objtype;
        $graphic = (int)( $row->graphic ?: $objtype );
        return $types['graphics'][$graphic] ??
            $types['materials'][$objtype] ?? $types['materials'][$graphic] ?? 'other';
    }
}
