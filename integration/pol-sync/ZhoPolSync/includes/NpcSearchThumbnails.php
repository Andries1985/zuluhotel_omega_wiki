<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\MediaWikiServices;
use MediaWiki\Search\Entity\SearchResultThumbnail;

final class NpcSearchThumbnails {
    public static function provide( array $pageIdentities, array &$thumbnails, ?int $size = null ): void {
        $matches = [];
        foreach ( $pageIdentities as $id => $page ) {
            if ( isset( $thumbnails[$id] ) ) {
                continue;
            }
            if ( $page->getNamespace() === Catalog::TYPES['npc'][0] && Catalog::validKey( $page->getDBkey() ) ) {
                $matches[$id] = [ $page->getDBkey(), null ];
            } elseif ( $page->getNamespace() === NS_MAIN ) {
                $label = str_replace( '_', ' ', $page->getDBkey() );
                $stem = strtolower( preg_replace( '/[^a-z0-9]/i', '', $label ) );
                if ( $stem !== '' ) {
                    $matches[$id] = [ 'core/' . $stem, $label ];
                }
            }
        }
        if ( !$matches ) {
            return;
        }

        $keys = array_values( array_unique( array_column( $matches, 0 ) ) );
        $results = Catalog::query( 'npc', [ 'entity_key' => $keys ],
            [ 'entity_key', 'label', 'body_id', 'is_active' ] )->caller( __METHOD__ )->fetchResultSet();
        $rows = [];
        foreach ( $results as $row ) {
            $rows[$row->entity_key] = $row;
        }
        $eligible = [];
        foreach ( $matches as $id => [ $key, $label ] ) {
            $row = $rows[$key] ?? null;
            if ( !$row || ( $label !== null && ( !(int)$row->is_active ||
                strcasecmp( NpcVariants::listingLabel( $key, $row->label ), $label ) !== 0 ) ) ) {
                continue;
            }
            $eligible[$id] = (int)$row->is_active ? $row : NpcVariants::activeLegacyReplacement( $key, $row->label );
        }
        if ( !$eligible ) {
            return;
        }

        $portraits = NpcPortrait::resolve( array_filter( $eligible ) );
        $services = MediaWikiServices::getInstance();
        $provider = $services->getSearchResultThumbnailProvider();
        $size = min( 60, max( 24, $size ?? 60 ) );
        global $wgResourceBasePath;
        $crest = $services->getUrlUtils()->expand(
            "$wgResourceBasePath/extensions/ZhoPolSync/resources/logo.png", PROTO_RELATIVE
        );
        foreach ( $eligible as $id => $row ) {
            $file = $row ? ( $portraits[$row->entity_key][0] ?? null ) : null;
            if ( $file && $file->getWidth() > 0 && $file->getHeight() > 0 ) {
                $scale = min( 1, $size / $file->getWidth(), $size / $file->getHeight() );
                $thumbWidth = max( 1, (int)floor( $file->getWidth() * $scale ) );
                // Small native animations can be served without asking the thumbnailer to rewrite their frames.
                if ( NpcPortrait::isAnimated( $file ) && $file->getSize() <= 65536 ) {
                    $url = $services->getUrlUtils()->expand( $file->getUrl(), PROTO_RELATIVE );
                    if ( $url ) {
                        $thumbnails[$id] = new SearchResultThumbnail( $file->getMimeType(), null, $thumbWidth,
                            max( 1, (int)floor( $file->getHeight() * $scale ) ), null, $url, $file->getName() );
                    }
                } else {
                    $thumbnails[$id] = $provider->buildSearchResultThumbnailFromFile( $file, $thumbWidth );
                }
            }
            if ( !isset( $thumbnails[$id] ) && $crest ) {
                $thumbnails[$id] = new SearchResultThumbnail( 'image/png', null, $size, (int)round( $size * 109 / 145 ),
                    null, $crest, null );
            }
        }
    }
}
