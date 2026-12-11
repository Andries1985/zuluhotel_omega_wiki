<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Title\Title;
use Wikimedia\Rdbms\IDatabase;

final class NpcVariants {
    private const CORE_SOURCE = 'config/npcdesc.cfg';
    private const NUMBERED_GROUPS = [
        'Orc' => [ 'orc', 'Orc', '(orc[0-9]+|(an? |the )?orc)' ],
        'Orc Warrior' => [ 'orc', 'Orc', '(an? |the )?orc warrior' ],
        'Ratman' => [ 'ratman', 'Ratkin', '(ratman[0-9]+|(an? |the )?ratman)' ],
        'Troll' => [ 'troll', 'Troll', '(an? |the )?troll' ],
        'Undead Mare' => [ 'undeadmare', 'Undead', '(an? |the )?undead mare' ],
    ];

    private static function keyPattern( string $stem ): string {
        return '^(omega25/)?core/' . $stem . '[0-9]+$';
    }

    public static function group( string $key, string $label, string $source, ?string $family ): ?string {
        if ( $source === self::CORE_SOURCE ) {
            foreach ( self::NUMBERED_GROUPS as $name => [ $stem, $slayer, $pattern ] ) {
                if ( $family === $slayer && preg_match( '~' . self::keyPattern( $stem ) . '~D', $key ) &&
                    preg_match( '~^' . $pattern . '$~iD', $label ) ) {
                    return $name;
                }
            }
        }
        return null;
    }

    private static function groupCondition( IDatabase $db, string $group ): string {
        [ $stem, $slayer, $pattern ] = self::NUMBERED_GROUPS[$group];
        return 'entity_key REGEXP ' . $db->addQuotes( self::keyPattern( $stem ) ) .
            ' AND source_path = ' . $db->addQuotes( self::CORE_SOURCE ) .
            ' AND slayer = ' . $db->addQuotes( $slayer ) .
            ' AND label REGEXP ' . $db->addQuotes( '(?i)^' . $pattern . '$' );
    }

    public static function groupExpression( IDatabase $db ): string {
        $sql = 'CASE';
        foreach ( self::NUMBERED_GROUPS as $group => $definition ) {
            $sql .= ' WHEN ' . self::groupCondition( $db, $group ) . ' THEN ' . $db->addQuotes( $group );
        }
        return $sql . ' END';
    }

    public static function listingLabel( string $key, string $label, string $source, ?string $family ): string {
        return self::group( $key, $label, $source, $family ) ?? Catalog::npcLabel( $label );
    }

    public static function members( string $key, string $label, string $source, ?string $family ): array {
        $rows = [];
        $group = self::group( $key, $label, $source, $family );
        $query = Catalog::query( 'npc', [ 'source_path' => $source, 'slayer' => $family, 'is_active' => 1 ] );
        $query->andWhere( $group ? self::groupCondition( \CargoUtils::getDB(), $group ) : [ 'label' => $label ] );
        $matches = $query->caller( __METHOD__ )->fetchResultSet();
        foreach ( $matches as $row ) {
            if ( dirname( $row->entity_key ) === dirname( $key ) &&
                self::group( $row->entity_key, $row->label, $row->source_path, $row->slayer ) === $group &&
                ( $group !== null || $row->label === $label ) ) {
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
