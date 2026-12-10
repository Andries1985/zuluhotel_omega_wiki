<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Title\Title;

final class NpcVariants {
    public static function members( string $key, string $label, string $source, ?string $family ): array {
        $rows = [];
        $matches = Catalog::query( 'npc', [
            'label' => $label, 'source_path' => $source, 'slayer' => $family, 'is_active' => 1,
        ] )->caller( __METHOD__ )->fetchResultSet();
        foreach ( $matches as $row ) {
            if ( dirname( $row->entity_key ) === dirname( $key ) && $row->label === $label ) {
                $rows[$row->entity_key] = $row;
            }
        }
        uksort( $rows, 'strnatcasecmp' );
        return $rows;
    }

    public static function legacyTitle( string $label ): ?Title {
        $name = preg_replace( '/^(?:an?|the)\s+/iu', '', Catalog::npcLabel( $label ) );
        return Title::makeTitleSafe( NS_MAIN, mb_convert_case( trim( $name ), MB_CASE_TITLE, 'UTF-8' ) );
    }

    public static function legacyKeys( string $text ): array {
        if ( !str_contains( $text, 'class="uo-profile-card"' ) ) {
            return [];
        }
        preg_match_all( '/\[\[File:([a-z0-9][a-z0-9_-]*)\.(?:png|webp|gif|jpe?g)(?=[|\]])/i', $text, $files );
        return array_map( static fn ( string $name ) => 'core/' . $name,
            array_unique( array_map( 'strtolower', $files[1] ) ) );
    }
}
