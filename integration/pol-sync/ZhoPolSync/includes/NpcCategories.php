<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Content\WikitextContent;
use MediaWiki\MediaWikiServices;
use MediaWiki\Revision\SlotRecord;

final class NpcCategories {
    private const FAMILY_CATEGORIES = [
        'Animal' => 'Animals', 'Animated' => 'Animated', 'Beholder' => 'Beholders',
        'Champion' => 'Champion Boss', 'Daemon' => 'Daemon', 'Dragonkin' => 'Dragonkin',
        'Elemental' => 'Elementals', 'Gargoyle' => 'Gargoyles', 'Giantkin' => 'Giantkins',
        'Human' => 'Human', 'Ophidian' => 'Ophidians', 'Orc' => 'Orcs', 'Plant' => 'Plants',
        'Ratkin' => 'Ratmen', 'Slime' => 'Slimes', 'Terathan' => 'Terathan',
        'Townsfolk' => 'Townsfolk', 'Troll' => 'Trolls', 'Undead' => 'Undead',
    ];

    private const BOSS_CATEGORIES = [
        'Animal' => 'Animal Boss', 'Beholder' => 'Beholder Boss', 'Daemon' => 'Daemon Boss',
        'Dragonkin' => 'Dragon Boss', 'Elemental' => 'Elemental Boss', 'Gargoyle' => 'Gargoyle Boss',
        'Giantkin' => 'Giantkin Boss', 'Human' => 'Human Boss', 'Ophidian' => 'Ophidian Boss',
        'Orc' => 'Orc Boss', 'Plant' => 'Plant Boss', 'Ratkin' => 'Ratmen Boss',
        'Slime' => 'Slime Boss', 'Terathan' => 'Terathan Boss', 'Troll' => 'Troll Boss',
        'Undead' => 'Undead Boss',
    ];

    public static function names( array $record ): array {
        if ( !( $record['active'] ?? false ) ) {
            return [];
        }
        static $subgroups = null;
        $subgroups ??= json_decode( file_get_contents( __DIR__ . '/../npc-subcategories.json' ), true, flags: JSON_THROW_ON_ERROR );
        $family = $record['slayer'] ?? '';
        [ $subgroup, $subgroupFamily ] = $subgroups[$record['key']] ?? [ null, null ];
        if ( $subgroupFamily !== $family ) {
            $subgroup = null;
        }
        if ( in_array( $subgroup, [ 'Testing Mobs', 'Testnpcs', 'Unknown' ], true ) ) {
            return [ $subgroup ];
        }
        $names = array_filter( [ self::FAMILY_CATEGORIES[$family] ?? null, $subgroup ] );
        $flags = array_change_key_case( array_column( $record['data']['cprops'] ?? [], 1, 0 ) );
        foreach ( [ 'champion', 'superboss', 'boss', 'lesserboss' ] as $flag ) {
            if ( ( $flags[$flag] ?? null ) === 'i1' ) {
                if ( $flag === 'champion' ) {
                    $names[] = 'Champion Boss';
                }
                if ( isset( self::BOSS_CATEGORIES[$family] ) ) {
                    $names[] = self::BOSS_CATEGORIES[$family];
                }
                break;
            }
        }
        return array_unique( $names );
    }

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
        foreach ( self::names( $record ?? [] ) as $category ) {
            $output->addCategory( str_replace( ' ', '_', $category ), Catalog::npcLabel( $record['label'] ) );
        }
    }

    public static function categoryLink( $context, $type, $page, $html, &$link ): void {
        if ( $link !== null || $type !== 'page' || $page->getNamespace() !== Catalog::TYPES['npc'][0] ) {
            return;
        }
        static $labels = null;
        static $counts = [];
        if ( $labels === null ) {
            $labels = [];
            $matches = Catalog::query( 'npc', [ 'is_active' => 1 ], [ 'entity_key', 'label' ] )
                ->caller( __METHOD__ )->fetchResultSet();
            foreach ( $matches as $row ) {
                $labels[$row->entity_key] = Catalog::npcLabel( $row->label );
            }
            $counts = array_count_values( $labels );
        }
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
