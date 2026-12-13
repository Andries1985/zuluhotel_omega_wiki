<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Html\Html;
use MediaWiki\MediaWikiServices;
use MediaWiki\Request\WebRequest;
use MediaWiki\Title\Title;

final class HousingCatalog {
    private const NAME_FIELD = "JSON_VALUE(detail, '$.housing.name')";
    private const VENDORS = [
        'architect' => 'Architect', 'masterbuilder' => 'Master Builder', 'grandsurveyor' => 'Grand Surveyor',
    ];

    public static function data( object $row ): ?array {
        return json_decode( $row->detail ?? '', true )['housing'] ?? null;
    }

    public static function label( array $house ): string {
        return Catalog::displayName( $house['name'] ) .
            ( isset( $house['variant'] ) ? ' (Variant ' . (int)$house['variant'] . ')' : '' );
    }

    public static function gallery( string $shard, WebRequest $request, Title $page ): string {
        $query = Catalog::search( 'item', '', $shard, [ 'entity_key', 'detail' ] )
            ->andWhere( self::NAME_FIELD . ' IS NOT NULL' )
            ->options( [ 'ORDER BY' => [ self::NAME_FIELD, 'entity_key' ] ] );
        $pager = CatalogPager::forQuery( $request, $query, 24 );
        $rows = $query->offset( $pager->offset )->limit( $pager->size )->caller( __METHOD__ )->fetchResultSet();
        $cards = [];
        $titles = [];
        foreach ( $rows as $row ) {
            $house = self::data( $row );
            $title = self::imageTitle( $house );
            if ( $title ) {
                $titles[$title->getDBkey()] = $title;
            }
            $cards[] = [ $row, $house, $title ];
        }
        if ( !$cards ) {
            return Html::element( 'p', [], 'Housing listings are awaiting their first import.' );
        }
        $files = MediaWikiServices::getInstance()->getRepoGroup()->findFiles( $titles );
        $html = '';
        foreach ( $cards as [ $row, $house, $title ] ) {
            $file = $title ? ( $files[$title->getDBkey()] ?? null ) : null;
            $html .= Html::rawElement( 'li', [ 'class' => 'zho-house-card' ], self::card( $house, $file,
                Catalog::publicTitle( 'item', $row->entity_key ) ) );
        }
        return Html::rawElement( 'ul', [ 'class' => 'zho-housing-cards', 'role' => 'list' ], $html ) .
            $pager->render( $page, [ 'shard' => $shard, 'type' => 'house' ] );
    }

    public static function profile( array $house ): string {
        $title = self::imageTitle( $house );
        $file = $title ? MediaWikiServices::getInstance()->getRepoGroup()->findFile( $title ) : null;
        return Html::rawElement( 'section', [ 'class' => 'zho-pol-record zho-house-card' ],
            self::card( $house, $file ) );
    }

    private static function imageTitle( array $house ): ?Title {
        $name = preg_replace( '/\b(\w+)[ -]story\b/i', '$1-Story', str_replace( '/', ' and ', $house['name'] ) );
        $name = str_ireplace( [ 'Small Stone Shop', 'Small Marble Shop', 'Large Patio house' ],
            [ 'Small Stone Workshop', 'Small Marble Workshop', 'Large Patio House' ], $name );
        return Title::makeTitleSafe( NS_FILE, self::label( [ 'name' => $name ] + $house ) . '.png' );
    }

    private static function card( array $house, $file, ?Title $target = null ): string {
        $name = self::label( $house );
        $width = $file ? min( 320, (int)$file->getWidth() ) : 0;
        $thumb = $width > 0 ? $file->transform( [ 'width' => $width ] ) : null;
        $image = $thumb && !$thumb->isError() ? Html::element( 'img', [
            'src' => $thumb->getUrl(), 'alt' => $name, 'loading' => 'lazy', 'decoding' => 'async',
            'width' => $thumb->getWidth(), 'height' => $thumb->getHeight(),
        ] ) :
            Html::element( 'span', [], 'No image available' );
        $heading = $target ? Html::element( 'a', [ 'href' => $target->getLocalURL() ], $name ) : htmlspecialchars( $name );
        $prices = [];
        if ( isset( $house['gold'] ) ) {
            $vendors = array_map( static fn ( string $name ) => self::VENDORS[$name] ?? Catalog::displayName( $name ),
                $house['vendors'] );
            $prices[] = number_format( $house['gold'] ) . ' gold · ' . implode( ', ', $vendors );
        }
        if ( isset( $house['tokens'] ) ) {
            $prices[] = number_format( $house['tokens'] ) . ' Omega Tokens · Vanity Shop';
        }
        $stats = '';
        foreach ( [ 'lockdowns' => 'Lockdowns', 'secure' => 'Secure chests', 'teleporters' => 'Teleporters' ] as $key => $label ) {
            if ( isset( $house[$key] ) ) {
                $stats .= Html::element( 'dt', [], $label ) . Html::element( 'dd', [], number_format( $house[$key] ) );
            }
        }
        $details = Html::rawElement( $target ? 'h2' : 'h3', [], $heading ) .
            Html::rawElement( 'ul', [ 'class' => 'zho-house-prices' ], implode( '', array_map(
                static fn ( $price ) => Html::element( 'li', [], $price ), $prices
            ) ) ) .
            ( $stats === '' ? '' : Html::rawElement( 'dl', [], $stats ) ) .
            ( $house['custom'] ? Html::element( 'p', [], 'Deed price. Plot and construction charges are separate.' ) : '' );
        return Html::rawElement( 'div', [ 'class' => 'zho-house-image' ], $image ) .
            Html::rawElement( 'div', [ 'class' => 'zho-house-details' ], $details );
    }
}
