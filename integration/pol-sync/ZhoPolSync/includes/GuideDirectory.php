<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Html\Html;

final class GuideDirectory {
    public static function classes( $input, array $args, $parser ): string {
        $parser->getOutput()->updateCacheExpiry( 300 );
        $columns = '';
        foreach ( CatalogShard::LABELS as $shard => $name ) {
            $rows = Catalog::search( 'class', '', $shard, [ 'entity_key', 'label' ] )
                ->caller( __METHOD__ )->fetchResultSet();
            $entries = [];
            foreach ( $rows as $row ) {
                $title = Catalog::publicTitle( 'class', $row->entity_key );
                if ( $title ) {
                    $entries[$title->getLocalURL()] = CatalogShard::profileLabel( 'class', $row );
                }
            }
            $columns .= self::column( $shard, $name, 'class', self::links( $entries ) );
        }
        return Html::rawElement( 'div', [ 'class' => 'zho-guide-shards' ], $columns );
    }

    public static function monsters( $input, array $args, $parser ): string {
        $parser->getOutput()->updateCacheExpiry( 300 );
        $columns = '';
        foreach ( CatalogShard::LABELS as $shard => $name ) {
            $labels = [];
            $categories = NpcCategories::browseIndex( $shard, $labels );
            $content = '';
            foreach ( $categories as $category => $groups ) {
                $entries = [];
                foreach ( $groups as $keys ) {
                    usort( $keys, 'strnatcasecmp' );
                    $key = $keys[0];
                    $title = Catalog::publicTitle( 'npc', $key );
                    if ( $title ) {
                        $entries[$title->getLocalURL( [ 'category' => $category ] )] = $labels[$key];
                    }
                }
                if ( !$entries ) {
                    continue;
                }
                $summary = Html::element( 'summary', [], $category );
                $catalog = Html::element( 'a', [ 'class' => 'zho-guide-category-link',
                    'href' => CatalogShard::catalogUrl( $shard, 'npc', '', $category ) ], "Browse $category" );
                $content .= Html::rawElement( 'details', [ 'class' => 'zho-guide-monsters' ],
                    $summary . self::links( $entries ) . $catalog );
            }
            $columns .= self::column( $shard, $name, 'npc', $content );
        }
        return Html::rawElement( 'div', [ 'class' => 'zho-guide-shards' ], $columns );
    }

    private static function column( string $shard, string $name, string $kind, string $content ): string {
        return Html::rawElement( 'section', [ 'class' => 'zho-guide-shard' ],
            Html::rawElement( 'h3', [],
                Html::element( 'a', [ 'href' => CatalogShard::catalogUrl( $shard, $kind ) ], $name ) ) .
            $content );
    }

    private static function links( array $entries ): string {
        uasort( $entries, 'strnatcasecmp' );
        $links = '';
        foreach ( $entries as $href => $label ) {
            $links .= Html::rawElement( 'li', [], Html::element( 'a', [ 'href' => $href ], $label ) );
        }
        return Html::rawElement( 'ul', [ 'class' => 'zho-guide-profile-links' ], $links );
    }
}
