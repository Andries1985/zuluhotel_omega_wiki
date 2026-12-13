<?php

namespace MediaWiki\Extension\ZhoPolSync;

use DateTimeImmutable;
use DateTimeZone;
use MediaWiki\Html\Html;
use MediaWiki\MediaWikiServices;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\Title\Title;

final class SpecialSyncStatus extends SpecialPage {
    public function __construct() {
        parent::__construct( 'PolSyncStatus' );
    }

    public function isListed(): bool {
        return false;
    }

    public function execute( $subPage ): void {
        $this->setHeaders();
        $output = $this->getOutput();
        $output->setCdnMaxage( 0 );
        $output->disableClientCache();
        if ( !CatalogAccess::staff( $this->getAuthority() ) ) {
            $output->setStatusCode( 403 );
            $output->addWikiMsg( 'badaccess-group0' );
            return;
        }

        $path = __DIR__ . '/sync-status-data.php';
        $status = is_file( $path ) ? require $path : [];
        $rows = '';
        foreach ( CatalogShard::LABELS as $shard => $label ) {
            $rows .= Html::rawElement( 'tr', [],
                Html::element( 'th', [ 'scope' => 'row' ], $label ) .
                Html::element( 'td', [], self::formatTime( $status['success'][$shard] ?? null ) ) );
        }
        $output->addHTML( Html::rawElement( 'p', [], CatalogAccess::badge() ) .
            Html::rawElement( 'table', [ 'class' => 'wikitable' ],
                Html::rawElement( 'thead', [], Html::rawElement( 'tr', [],
                    Html::element( 'th', [ 'scope' => 'col' ], 'Shard' ) .
                    Html::element( 'th', [ 'scope' => 'col' ], 'Last successful import' ) ) ) .
                Html::rawElement( 'tbody', [], $rows ) ) .
            Html::element( 'p', [], 'Status last refreshed: ' . self::formatTime( $status['checked'] ?? null ) ) .
            Html::element( 'h2', [], 'Catalog integrity' ) .
            Html::element( 'p', [], 'Check for missing generated pages and redirects to missing or inactive records.' ) .
            Html::rawElement( 'p', [], Html::element( 'a', [
                'href' => $this->getPageTitle()->getLocalURL( [ 'audit' => 1 ] ),
            ], 'Run catalog checks' ) ) );
        if ( $this->getRequest()->getBool( 'audit' ) ) {
            $output->addHTML( self::audit() );
        }
    }

    private static function formatTime( ?int $timestamp ): string {
        if ( $timestamp === null ) {
            return 'Unavailable';
        }
        return ( new DateTimeImmutable( '@' . $timestamp ) )
            ->setTimezone( new DateTimeZone( 'Europe/Amsterdam' ) )->format( 'j M Y, H:i:s T' );
    }

    public static function audit(): string {
        $db = MediaWikiServices::getInstance()->getConnectionProvider()->getReplicaDatabase();
        $kinds = array_filter( Catalog::TYPES, static fn ( array $type ) => $type[0] !== null );
        $namespaces = array_column( $kinds, 0 );
        $pages = [];
        foreach ( $db->newSelectQueryBuilder()->select( [ 'page_namespace', 'page_title' ] )
            ->from( 'page' )->where( [ 'page_namespace' => $namespaces ] )->caller( __METHOD__ )->fetchResultSet() as $row
        ) {
            $pages[$row->page_namespace][$row->page_title] = true;
        }

        $active = [];
        $missing = [];
        foreach ( $kinds as $kind => [ $ns ] ) {
            foreach ( Catalog::query( $kind, [ 'is_active' => 1 ], [ 'entity_key', 'label' ] )
                ->orderBy( [ 'label', 'entity_key' ] )->caller( __METHOD__ )->fetchResultSet() as $record
            ) {
                $title = Catalog::publicTitle( $kind, $record->entity_key );
                $key = $title->getDBkey();
                $active[$ns][$key] = true;
                if ( !isset( $pages[$ns][$key] ) ) {
                    $shard = CatalogShard::forKey( $record->entity_key );
                    $missing[$shard][] = self::link( $title, Catalog::displayName( $record->label ) ) .
                        ' · ' . htmlspecialchars( $title->getPrefixedText() );
                }
            }
        }

        $stale = [];
        $redirects = $db->newSelectQueryBuilder()
            ->select( [ 'page_namespace', 'page_title', 'rd_namespace', 'rd_title', 'rd_interwiki' ] )
            ->from( 'redirect' )->join( 'page', null, 'page_id = rd_from' )
            ->where( [ 'rd_namespace' => $namespaces ] )->orderBy( 'page_title' )
            ->caller( __METHOD__ )->fetchResultSet();
        foreach ( $redirects as $row ) {
            if ( $row->rd_interwiki ) {
                continue;
            }
            $target = Title::makeTitle( (int)$row->rd_namespace, $row->rd_title );
            $profile = Catalog::keyFromTitle( $target );
            if ( !$profile ) {
                continue;
            }
            $targetKey = $target->getDBkey();
            $exists = isset( $pages[$row->rd_namespace][$targetKey] );
            if ( $exists && isset( $active[$row->rd_namespace][$targetKey] ) ) {
                continue;
            }
            $source = Title::makeTitle( (int)$row->page_namespace, $row->page_title );
            $shard = CatalogShard::forKey( $profile[1] );
            $stale[$shard][] = self::link( $source, $source->getPrefixedText(), [ 'redirect' => 'no' ] ) .
                ' → ' . self::link( $target, $target->getPrefixedText() ) .
                ( $exists ? ' · Inactive or unindexed record' : ' · Missing target page' );
        }

        $html = '';
        foreach ( CatalogShard::LABELS as $shard => $label ) {
            $html .= Html::element( 'h3', [], $label ) .
                self::issues( 'Missing generated pages', $missing[$shard] ?? [] ) .
                self::issues( 'Stale redirects', $stale[$shard] ?? [] );
        }
        return $html;
    }

    private static function issues( string $label, array $entries ): string {
        $summary = $label . ' (' . count( $entries ) . ')';
        if ( !$entries ) {
            return Html::element( 'p', [], $summary );
        }
        $list = implode( '', array_map( static fn ( string $entry ) => Html::rawElement( 'li', [], $entry ), $entries ) );
        return Html::rawElement( 'details', [ 'open' => true ],
            Html::element( 'summary', [], $summary ) . Html::rawElement( 'ul', [], $list ) );
    }

    private static function link( Title $title, string $label, array $query = [] ): string {
        return Html::element( 'a', [ 'href' => $title->getLocalURL( $query ) ], $label );
    }
}
