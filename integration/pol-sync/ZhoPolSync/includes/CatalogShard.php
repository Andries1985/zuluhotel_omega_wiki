<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Html\Html;
use MediaWiki\SpecialPage\SpecialPage;

final class CatalogShard {
    public const PRIMARY = 'omega3';
    public const PILOT = 'omega25';
    public const LABELS = [ self::PRIMARY => 'Omega 3', self::PILOT => 'Omega 2.5', 'all' => 'Both shards' ];
    private const COUNTERPARTS = [ 'npc' => [ 'core/dragon1', 'core/dragon2' ], 'item' => [ '0x0f0e' ] ];

    public static function forKey( string $key ): string {
        return str_starts_with( $key, self::PILOT . '/' ) ? self::PILOT : self::PRIMARY;
    }

    public static function rawKey( string $key ): string {
        return self::forKey( $key ) === self::PILOT ? substr( $key, strlen( self::PILOT ) + 1 ) : $key;
    }

    public static function selection( string $shard ): string {
        return isset( self::LABELS[$shard] ) ? $shard : self::PRIMARY;
    }

    public static function catalogUrl( string $shard, string $kind = 'npc', string $search = '' ): string {
        if ( $shard === self::PILOT && !array_key_exists( $kind, self::COUNTERPARTS ) ) {
            $kind = 'npc';
        }
        return SpecialPage::getTitleFor( 'PolCatalog' )->getLocalURL( [
            'shard' => $shard, 'type' => $kind, 'q' => $search,
        ] );
    }

    public static function nav( ?string $current = null, string $kind = 'npc', string $search = '' ): string {
        $links = '';
        foreach ( self::LABELS as $shard => $label ) {
            if ( $shard === 'all' && $current === null ) {
                continue;
            }
            $links .= Html::element( 'a', [
                'href' => self::catalogUrl( $shard, $kind, $search ),
                'aria-current' => $current === $shard ? 'page' : null,
            ], $label . ( $shard === self::PILOT ? ' (pilot)' : '' ) );
        }
        return Html::rawElement( 'nav', [
            'class' => 'zho-pol-nav zho-pol-shards', 'aria-label' => 'Shard selection',
        ], $links );
    }

    public static function profileNav( string $kind, object $row ): string {
        $shard = self::forKey( $row->entity_key );
        $other = $shard === self::PILOT ? self::PRIMARY : self::PILOT;
        $raw = self::rawKey( $row->entity_key );
        $match = null;
        if ( in_array( $raw, self::COUNTERPARTS[$kind] ?? [], true ) ) {
            $key = $other === self::PILOT ? self::PILOT . '/' . $raw : $raw;
            $record = Catalog::row( $kind, $key );
            if ( $record && (int)$record->is_active ) {
                $match = Catalog::publicTitle( $kind, $key );
            }
        }
        $label = $kind === 'npc' ? Catalog::npcLabel( $row->label ) : $row->label;
        return Html::rawElement( 'nav', [
            'class' => 'zho-pol-nav zho-pol-shards', 'aria-label' => 'Profile shard',
        ], Html::element( 'strong', [], self::LABELS[$shard] . ( $shard === self::PILOT ? ' (pilot)' : '' ) ) .
            Html::element( 'a', [ 'href' => self::catalogUrl( $shard, $kind ) ], 'Browse shard catalog' ) .
            Html::element( 'a', [
                'href' => $match ? $match->getLocalURL() : self::catalogUrl( $other, $kind, $label ),
            ], ( $match ? 'View on ' : 'Search ' ) . self::LABELS[$other] ) );
    }
}
