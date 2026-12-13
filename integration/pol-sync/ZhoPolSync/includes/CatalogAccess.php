<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Html\Html;

final class CatalogAccess {
    public static function staff( $authority ): bool {
        return $authority->isAllowed( 'moderation' ) || $authority->isAllowed( 'protect' );
    }

    public static function badge(): string {
        return Html::element( 'span', [ 'class' => 'zho-staff-badge' ], 'Staff only' );
    }

    private static function rawSpecial( $title ): bool {
        foreach ( [ 'CargoTables', 'CargoQuery', 'CargoExport', 'CargoTableDiagram', 'Drilldown', 'PageValues' ] as $name ) {
            if ( $title->isSpecial( $name ) ) {
                return true;
            }
        }
        return false;
    }

    public static function read( $title, $user, $action, &$result ): bool {
        if ( $action === 'read' && ( $title->getNamespace() === Catalog::DATA_NS || self::rawSpecial( $title ) ) &&
            !self::staff( $user ) && !$user->isAllowed( 'pol-sync' )
        ) {
            $result = [ 'badaccess-group0' ];
            return false;
        }
        return true;
    }

    public static function beforeSpecial( $page, $subPage ): bool {
        if ( self::rawSpecial( $page->getPageTitle() ) && !self::staff( $page->getContext()->getAuthority() ) ) {
            $page->getOutput()->setStatusCode( 403 );
            $page->getOutput()->addWikiMsg( 'badaccess-group0' );
            return false;
        }
        return true;
    }

    public static function cargoQuery( $parser, ...$args ) {
        return self::usesPrivateTable( $args ) ? '' : \CargoQuery::run( $parser, ...$args );
    }

    public static function cargoCompoundQuery( $parser, ...$args ) {
        return self::usesPrivateTable( $args ) ? '' : \CargoCompoundQuery::run( $parser, ...$args );
    }

    private static function usesPrivateTable( array $args ): bool {
        return preg_match( '/\b(?:ZhoNPCs|ZhoItems|ZhoSpawns|ZhoSpawnMembers|_pageData)\b/i', implode( ' ', $args ) ) === 1;
    }
}
