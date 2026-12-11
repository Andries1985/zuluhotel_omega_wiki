<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Title\Title;
use Wikimedia\Rdbms\IDatabase;

final class NpcVariants {
    private const NUMBERED_ORC = '^(omega25/)?core/orc[0-9]+$';

    public static function isNumberedOrc( string $key, string $source, ?string $family ): bool {
        return $family === 'Orc' && $source === 'config/npcdesc.cfg' &&
            preg_match( '~' . self::NUMBERED_ORC . '~D', $key ) === 1;
    }

    public static function numberedOrcCondition( IDatabase $db ): string {
        return 'entity_key REGEXP ' . $db->addQuotes( self::NUMBERED_ORC ) .
            ' AND source_path = ' . $db->addQuotes( 'config/npcdesc.cfg' ) .
            ' AND slayer = ' . $db->addQuotes( 'Orc' );
    }

    public static function listingLabel( string $key, string $label, string $source, ?string $family ): string {
        return self::isNumberedOrc( $key, $source, $family ) ? 'Orc' : Catalog::npcLabel( $label );
    }

    public static function members( string $key, string $label, string $source, ?string $family ): array {
        $rows = [];
        $numberedOrc = self::isNumberedOrc( $key, $source, $family );
        $query = Catalog::query( 'npc', [ 'source_path' => $source, 'slayer' => $family, 'is_active' => 1 ] );
        $query->andWhere( $numberedOrc ?
            self::numberedOrcCondition( \CargoUtils::getDB() ) : [ 'label' => $label ] );
        $matches = $query->caller( __METHOD__ )->fetchResultSet();
        foreach ( $matches as $row ) {
            if ( dirname( $row->entity_key ) === dirname( $key ) && ( $numberedOrc || $row->label === $label ) ) {
                $rows[$row->entity_key] = $row;
            }
        }
        uksort( $rows, 'strnatcasecmp' );
        return $rows;
    }

    public static function legacyTitle( string $label ): ?Title {
        return Title::makeTitleSafe( NS_MAIN, mb_convert_case( Catalog::npcLabel( $label ), MB_CASE_TITLE, 'UTF-8' ) );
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
