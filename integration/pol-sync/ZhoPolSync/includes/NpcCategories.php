<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Content\WikitextContent;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Revision\SlotRecord;
use MediaWiki\Title\Title;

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
                if ( $family === 'Daemon' ) {
                    $names = array_diff( $names, [ self::FAMILY_CATEGORIES[$family] ] );
                }
                break;
            }
        }
        $names = array_unique( $names );
        return CatalogShard::forKey( $record['key'] ) === CatalogShard::OMEGA25 ?
            array_map( static fn ( string $name ) => 'Omega 2.5 ' . $name, [ 'NPCs', ...$names ] ) : $names;
    }

    /** Map browse categories to distinct NPC groups and the template keys eligible for each group. */
    public static function browseIndex( string $shard, ?array &$labels = null ): array {
        $rows = Catalog::search( 'npc', '', $shard, [ ...NpcVariants::IDENTITY_FIELDS, 'detail' ] )
            ->caller( __METHOD__ )->fetchResultSet();
        $index = [];
        foreach ( $rows as $row ) {
            if ( $labels !== null ) {
                $labels[$row->entity_key] = NpcVariants::listingLabel( $row->entity_key, $row->label );
            }
            $group = NpcVariants::group( $row->entity_key, $row->label, $row->source_path, $row->slayer );
            foreach ( self::browseNames( $row ) as $category ) {
                $index[$category][$group][] = $row->entity_key;
            }
        }
        if ( isset( $index['Daemon'], $index['Daemon Boss'] ) ) {
            // A profile with a boss variant belongs on the boss tile and opens on a boss variant.
            $index['Daemon'] = array_diff_key( $index['Daemon'], $index['Daemon Boss'] );
            if ( !$index['Daemon'] ) {
                unset( $index['Daemon'] );
            }
        }
        uksort( $index, 'strnatcasecmp' );
        return $index;
    }

    public static function browseNames( object $row ): array {
        $names = self::names( [
            'active' => true, 'key' => $row->entity_key, 'slayer' => $row->slayer,
            'data' => json_decode( $row->detail ?? '', true ),
        ] );
        $categories = [];
        foreach ( $names as $name ) {
            if ( str_starts_with( $name, 'Omega 2.5 ' ) ) {
                $name = substr( $name, strlen( 'Omega 2.5 ' ) );
            }
            if ( !in_array( $name, [ 'NPCs', 'Testing Mobs', 'Testnpcs', 'Unknown' ], true ) ) {
                $categories[] = $name;
            }
        }
        return $categories ?: [ 'Other NPCs' ];
    }

    public static function hasBrowseCategory( array $variants, string $category ): bool {
        $matches = false;
        foreach ( $variants as $variant ) {
            if ( !(int)$variant->is_active ) {
                continue;
            }
            $names = self::browseNames( $variant );
            if ( $category === 'Daemon' && in_array( 'Daemon Boss', $names, true ) ) {
                return false;
            }
            if ( in_array( $category, $names, true ) ) {
                if ( $category !== 'Daemon' ) {
                    return true;
                }
                $matches = true;
            }
        }
        return $matches;
    }

    public static function categorize( $parser, &$text, $stripState ): void {
        $pageTitle = $parser->getTitle();
        $identity = $pageTitle ? Catalog::keyFromTitle( $pageTitle ) : null;
        if ( !$identity ) {
            return;
        }
        [ $kind, $key ] = $identity;
        $omega25 = CatalogShard::forKey( $key ) === CatalogShard::OMEGA25;
        if ( $kind !== 'npc' && !( $omega25 && $kind === 'item' ) ) {
            return;
        }
        $title = Catalog::recordTitle( $kind, $key );
        $page = Catalog::page( $title );
        $revision = $page->getRevisionRecord();
        $output = $parser->getOutput();
        // A protected record edit must invalidate the public article's category links.
        $output->addTemplate( $title, $page->getId(), $revision?->getId() ?? 0 );
        $content = $revision?->getContent( SlotRecord::MAIN );
        $template = Catalog::TYPES[$kind][2] . 'Record';
        if ( !$content instanceof WikitextContent ||
            !preg_match( '/^\{\{' . $template . '\|payload=([A-Za-z0-9_-]+)\}\}$/D', $content->getText(), $match )
        ) {
            return;
        }
        $record = Catalog::decode( $match[1] );
        if ( $kind === 'item' ) {
            if ( $record['active'] ?? false ) {
                $output->addCategory( 'Omega_2.5_Items', $record['label'] );
            }
            return;
        }
        $categories = self::names( $record ?? [] );
        if ( !$categories ) {
            return;
        }
        $family = $record['slayer'] ?? null;
        $label = NpcVariants::listingLabel( $record['key'], $record['label'] );
        $siblings = NpcVariants::members( $record['key'], $record['label'], $record['source'], $family );
        $keys = array_keys( $siblings + [ $record['key'] => true ] );
        if ( !$omega25 ) {
            $categories = array_diff( $categories, self::legacyMemberships( $output, $label, $keys ) );
        }
        foreach ( $siblings as $key => $sibling ) {
            if ( $key === $record['key'] ) {
                continue;
            }
            $siblingTitle = Catalog::recordTitle( 'npc', $key );
            $output->addTemplate( $siblingTitle, (int)$sibling->_pageID, $siblingTitle->getLatestRevID() );
            if ( (int)$sibling->_pageID < $page->getId() ) {
                $categories = array_diff( $categories, self::names( [
                    'active' => true, 'key' => $key, 'slayer' => $sibling->slayer,
                    'data' => json_decode( $sibling->detail, true ),
                ] ) );
            }
        }
        foreach ( $categories as $category ) {
            $output->addCategory( str_replace( ' ', '_', $category ), $label );
        }
    }

    private static function legacyMemberships( ParserOutput $output, string $label, array $keys ): array {
        $title = NpcVariants::legacyTitle( $label );
        if ( !$title ) {
            return [];
        }
        $page = Catalog::page( $title );
        $revision = $page->getRevisionRecord();
        $output->addTemplate( $title, $page->getId(), $revision?->getId() ?? 0 );
        $content = $revision?->getContent( SlotRecord::MAIN );
        if ( !$content instanceof WikitextContent ||
            !array_intersect( $keys, NpcVariants::legacyKeys( $content->getText(), $title ) )
        ) {
            return [];
        }
        preg_match_all( '/^\s*\[\[Category:\s*([^|\]\r\n]+)(?:\|[^\]\r\n]*)?\]\]/im',
            $content->getText(), $matches );
        $names = [];
        foreach ( $matches[1] as $name ) {
            $category = Title::makeTitleSafe( NS_CATEGORY, trim( $name ) );
            if ( $category ) {
                $names[] = $category->getText();
            }
        }
        return $names;
    }

    public static function categoryLink( $context, $type, $page, $html, &$link ): void {
        if ( $link !== null || $type !== 'page' || $page->getNamespace() !== Catalog::TYPES['npc'][0] ) {
            return;
        }
        static $labels = null;
        if ( $labels === null ) {
            $labels = [];
            $matches = Catalog::query( 'npc', [ 'is_active' => 1 ], [ 'entity_key', 'label' ] )
                ->caller( __METHOD__ )->fetchResultSet();
            foreach ( $matches as $row ) {
                $labels[$row->entity_key] = NpcVariants::listingLabel( $row->entity_key, $row->label );
            }
        }
        $key = $page->getDBkey();
        $label = $labels[$key] ?? null;
        if ( $label !== null ) {
            $link = MediaWikiServices::getInstance()->getLinkRenderer()->makeKnownLink( $page, $label );
        }
    }
}
