<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Html\Html;

final class ItemDescriptions {
    public static function render( object $row, array $detail ): string {
        static $reviewed;
        $reviewed ??= json_decode( file_get_contents( __DIR__ . '/../item-descriptions.json' ), true );
        $fields = array_change_key_case( array_column( $detail['properties'] ?? [], 1, 0 ) );
        $script = strtolower( $fields['script'] ?? '' );
        $shard = CatalogShard::forKey( $row->entity_key );
        $family = $reviewed[$row->source_path][$script] ?? [];
        $guide = $family[$shard] ?? $family['shared'] ?? null;
        if ( $guide === null ) {
            if ( $row->source_path === 'pkg/std/lumberjacking/itemdesc.cfg' &&
                ( isset( $fields['harvestdiff'] ) || CatalogShard::rawKey( $row->entity_key ) === '0x1bdd' )
            ) {
                $skill = Catalog::publicTitle( 'skill', ( $shard === CatalogShard::OMEGA25 ? 'omega25/' : '' ) . '44' );
                $link = Html::element( 'a', [ 'href' => $skill->getLocalURL() ], 'Lumberjacking' );
                return Html::element( 'h2', [], 'What it does' ) . Html::rawElement( 'p', [],
                    'Used in Carpentry. See ' . $link . ' for harvest difficulty and crafting quality.' );
            } elseif ( empty( $detail['player_item'] ) ) {
                return Html::element( 'p', [], 'Player instructions are awaiting verification.' );
            } else {
                return '';
            }
        }
        $html = Html::element( 'h2', [], 'What it does' );
        foreach ( $guide['use'] as $paragraph ) {
            $html .= Html::element( 'p', [], $paragraph );
        }
        $properties = array_change_key_case( array_column( $detail['cprops'] ?? [], 1, 0 ) );
        if ( ( $guide['charges'] ?? false ) && preg_match( '/^i?([1-9]\d*)$/D', $properties['charges'] ?? '', $match ) ) {
            $html .= Html::element( 'p', [], 'A new one has ' . $match[1] . ' charges.' );
        }
        return $html;
    }
}
