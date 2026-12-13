<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Content\WikitextContent;
use MediaWiki\MediaWikiServices;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\Revision\SlotRecord;
use MediaWiki\Search\Entity\SearchResultThumbnail;
use MediaWiki\Title\Title;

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

        $rows = self::rowsForKeys( array_column( $matches, 0 ) );
        $eligible = [];
        $legacy = [];
        foreach ( $matches as $id => [ $key, $label ] ) {
            $row = $rows[$key] ?? null;
            if ( $label !== null && ( !$row || !(int)$row->is_active ||
                strcasecmp( NpcVariants::listingLabel( $key, $row->label ), $label ) !== 0 ) ) {
                $legacy[$id] = $pageIdentities[$id];
                continue;
            }
            if ( $row ) {
                $eligible[$id] = (int)$row->is_active ? $row : NpcVariants::activeLegacyReplacement( $key, $row->label );
            }
        }
        if ( $legacy ) {
            $eligible += self::legacyLeadRows( $legacy );
        }
        if ( !$eligible ) {
            return;
        }

        $portraits = NpcPortrait::resolve( array_filter( $eligible ) );
        $services = MediaWikiServices::getInstance();
        $urlUtils = $services->getUrlUtils();
        $size = min( NpcSearchPreview::SIZE, max( 24, $size ?? NpcSearchPreview::SIZE ) );
        global $wgResourceBasePath;
        $resources = "$wgResourceBasePath/extensions/ZhoPolSync/resources";
        $crest = $urlUtils->expand( "$resources/logo.png", PROTO_RELATIVE );
        foreach ( $eligible as $id => $row ) {
            $file = $row ? ( $portraits[$row->entity_key][0] ?? null ) : null;
            $preview = $file ? NpcSearchPreview::fileName( $file ) : null;
            if ( $preview !== null ) {
                $path = NpcSearchPreview::directory() . '/' . $preview;
                $dimensions = is_file( $path ) ? getimagesize( $path ) : false;
                $url = $dimensions ? $urlUtils->expand( NpcSearchPreview::url( $preview ), PROTO_RELATIVE ) : null;
                if ( $url ) {
                    [ $width, $height ] = $dimensions;
                    $scale = min( 1, $size / $width, $size / $height );
                    $thumbnails[$id] = new SearchResultThumbnail( 'image/webp', null,
                        max( 1, (int)floor( $width * $scale ) ), max( 1, (int)floor( $height * $scale ) ),
                        null, $url, $file->getName() );
                }
            }
            if ( !isset( $thumbnails[$id] ) && $crest ) {
                $thumbnails[$id] = new SearchResultThumbnail( 'image/png', null, $size, (int)round( $size * 109 / 145 ),
                    null, $crest, null );
            }
        }
    }

    private static function rowsForKeys( array $keys ): array {
        if ( !$keys ) {
            return [];
        }
        $results = Catalog::query( 'npc', [ 'entity_key' => array_values( array_unique( $keys ) ) ],
            [ 'entity_key', 'label', 'body_id', 'is_active' ] )->caller( __METHOD__ )->fetchResultSet();
        $rows = [];
        foreach ( $results as $row ) {
            $rows[$row->entity_key] = $row;
        }
        return $rows;
    }

    /** Match old article titles using the same variant keys as the rendered legacy card. */
    private static function legacyLeadRows( array $pages ): array {
        $lookup = MediaWikiServices::getInstance()->getRevisionLookup();
        $keysByPage = [];
        foreach ( $pages as $id => $page ) {
            $revision = $lookup->getRevisionByPageId( $page->getId() );
            $content = $revision?->getContent( SlotRecord::MAIN, RevisionRecord::FOR_PUBLIC );
            if ( $content instanceof WikitextContent ) {
                $keys = array_slice( NpcVariants::legacyKeys( $content->getText(),
                    Title::newFromPageIdentity( $page ) ), 0, 30 );
                if ( $keys ) {
                    $keysByPage[$id] = $keys;
                }
            }
        }
        $rows = self::rowsForKeys( array_merge( ...array_values( $keysByPage ) ) );
        $leads = [];
        foreach ( $keysByPage as $id => $keys ) {
            foreach ( $keys as $key ) {
                if ( isset( $rows[$key] ) && (int)$rows[$key]->is_active ) {
                    $leads[$id] = $rows[$key];
                    break;
                }
            }
        }
        return $leads;
    }
}
