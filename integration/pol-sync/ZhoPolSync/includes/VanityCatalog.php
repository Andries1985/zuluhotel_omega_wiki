<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Html\Html;
use MediaWiki\Request\WebRequest;
use MediaWiki\Title\Title;

final class VanityCatalog {
    public static function gallery( string $shard, WebRequest $request, Title $page ): string {
        $category = "JSON_VALUE(detail, '$.vanity.category')";
        $name = "JSON_VALUE(detail, '$.vanity.name')";
        $query = Catalog::search( 'item', '', $shard, [ 'entity_key', 'detail' ] )
            ->andWhere( "$name IS NOT NULL" )
            ->options( [ 'ORDER BY' => [ $category, $name, 'entity_key' ] ] );
        $pager = CatalogPager::forQuery( $request, $query, 50 );
        $rows = $query->offset( $pager->offset )->limit( $pager->size )->caller( __METHOD__ )->fetchResultSet();
        $cards = '';
        foreach ( $rows as $item ) {
            $detail = json_decode( $item->detail, true );
            $entry = $detail['vanity'];
            $house = $detail['housing'] ?? null;
            $label = $house ? HousingCatalog::label( $house ) : Catalog::displayName( $entry['name'] );
            $caption = $entry['category'] !== '' ? $entry['category'] . ' · ' : '';
            $cards .= Html::rawElement( 'li', [], Html::element( 'a',
                [ 'href' => Catalog::publicTitle( 'item', $item->entity_key )->getLocalURL() ], $label ) .
                Html::element( 'small', [], $caption . self::prices( $entry ) ) );
        }
        return $cards === '' ? Html::element( 'p', [], 'Vanity Shop listings are awaiting their first import.' ) :
            Html::rawElement( 'ul', [ 'class' => 'zho-catalog-npc-grid', 'role' => 'list' ], $cards ) .
            $pager->render( $page, [ 'shard' => $shard, 'type' => 'vanity' ] );
    }

    public static function prices( array $entry ): string {
        return implode( ' · ', array_map( static fn ( int $amount ) =>
            ( $amount === 1 ? '' : "$amount for " ) . number_format( $entry['price'] * $amount ) . ' Omega Tokens',
            $entry['amounts']
        ) );
    }
}
