<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Content\WikitextContent;
use MediaWiki\MediaWikiServices;
use MediaWiki\Revision\SlotRecord;

final class NpcCategories {
    private const FAMILY_CATEGORIES = [ 'Ratkin' => 'Ratmen' ];

    public static function categorize( $parser, &$text, $stripState ): void {
        $pageTitle = $parser->getTitle();
        if ( !$pageTitle || $pageTitle->getNamespace() !== Catalog::TYPES['npc'][0] ||
            !Catalog::validKey( $pageTitle->getDBkey() )
        ) {
            return;
        }
        $title = Catalog::recordTitle( 'npc', $pageTitle->getDBkey() );
        $page = Catalog::page( $title );
        $revision = $page->getRevisionRecord();
        $output = $parser->getOutput();
        // A protected record edit must invalidate the public article's category links.
        $output->addTemplate( $title, $page->getId(), $revision?->getId() ?? 0 );
        $content = $revision?->getContent( SlotRecord::MAIN );
        if ( !$content instanceof WikitextContent ||
            !preg_match( '/^\{\{ZhoNPCsRecord\|payload=([A-Za-z0-9_-]+)\}\}$/D', $content->getText(), $match )
        ) {
            return;
        }
        $record = Catalog::decode( $match[1] );
        $category = self::FAMILY_CATEGORIES[$record['slayer'] ?? ''] ?? null;
        if ( $category && ( $record['active'] ?? false ) ) {
            $output->addCategory( $category, Catalog::npcLabel( $record['label'] ) );
        }
    }

    public static function categoryLink( $context, $type, $page, $html, &$link ): void {
        $category = $context->getTitle()->getDBkey();
        $family = array_search( $category, self::FAMILY_CATEGORIES, true );
        if ( $link !== null || $type !== 'page' || $page->getNamespace() !== Catalog::TYPES['npc'][0] ||
            $family === false
        ) {
            return;
        }
        static $families = [];
        if ( !isset( $families[$family] ) ) {
            $labels = [];
            $matches = Catalog::query( 'npc', [ 'slayer' => $family, 'is_active' => 1 ] )
                ->caller( __METHOD__ )->fetchResultSet();
            foreach ( $matches as $row ) {
                $labels[$row->entity_key] = Catalog::npcLabel( $row->label );
            }
            $families[$family] = [ $labels, array_count_values( $labels ) ];
        }
        [ $labels, $counts ] = $families[$family];
        $key = $page->getDBkey();
        $label = $labels[$key] ?? null;
        if ( $label !== null ) {
            if ( $counts[$label] > 1 ) {
                $label .= ' (' . basename( $key ) . ')';
            }
            $link = MediaWikiServices::getInstance()->getLinkRenderer()->makeKnownLink( $page, $label );
        }
    }
}
