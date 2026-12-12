<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Html\Html;
use MediaWiki\Skin\Skin;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\Title\Title;

final class ShardSidebar {
    private const SECTIONS = [
        'npc' => 'NPCs', 'item' => 'Items', 'class' => 'Classes', 'skill' => 'Skills', 'recipe' => 'Crafting',
    ];

    public static function build( Skin $skin, array &$sidebar ): void {
        $title = $skin->getTitle() ?? Title::newMainPage();
        $request = $skin->getRequest();
        $profile = Catalog::keyFromTitle( $title );
        $catalog = $title->isSpecial( 'PolCatalog' );
        $searchPage = $title->isSpecial( 'Search' );
        $kind = $profile[0] ?? '';
        $shard = $profile ? CatalogShard::forKey( $profile[1] ) : CatalogShard::PRIMARY;
        $search = '';
        $category = '';
        $source = '';
        if ( $searchPage || $catalog ) {
            $shard = CatalogShard::selection( $request->getVal( 'shard', CatalogShard::PRIMARY ) );
        }
        if ( $catalog ) {
            $kind = $request->getVal( 'type', 'npc' );
            if ( !isset( Catalog::TYPES[$kind] ) || Catalog::TYPES[$kind][0] === null ) {
                $kind = 'npc';
            }
            $search = mb_substr( trim( $request->getVal( 'q', '' ) ), 0, 100 );
        }
        if ( $catalog || $profile ) {
            $category = mb_substr( trim( $request->getVal( 'category', '' ) ), 0, 80 );
            if ( $kind === 'item' ) {
                $category = isset( PlayerItemCatalog::CATEGORIES[$category] ) ? $category : '';
                $source = $request->getVal( 'source', '' );
                $source = isset( PlayerItemCatalog::SOURCES[$source] ) ? $source : '';
                if ( $profile && $category === '' ) {
                    $item = Catalog::row( 'item', $profile[1] );
                    $category = $item ? ( PlayerItemCatalog::data( $item )['category'] ?? '' ) : '';
                }
            } elseif ( $kind !== 'npc' ) {
                $category = '';
            }
        }

        $shards = [];
        foreach ( CatalogShard::LABELS as $target => $label ) {
            $url = $searchPage ? CatalogShard::searchUrl( $target, $request->getVal( 'search', '' ) ) :
                CatalogShard::catalogUrl( $target, $kind ?: 'npc', $search, $category, $source );
            $shards[] = self::link( "shard-$target", $label, $url, $shard === $target );
        }
        $browse = [];
        foreach ( self::SECTIONS as $section => $name ) {
            $browse[] = self::link( "browse-$section", $name, CatalogShard::catalogUrl( $shard, $section ),
                $kind === $section );
        }
        $guides = [
            self::guide( 'home', 'Home', Title::newMainPage(), $title ),
            self::guide( 'new-player', 'New Player Guide', Title::makeTitle( NS_MAIN, 'New Player Guide' ), $title ),
            self::guide( 'housing', 'Housing', Title::makeTitle( NS_CATEGORY, 'Houses' ), $title ),
            self::guide( 'features', 'Custom Features', Title::makeTitle( NS_CATEGORY, 'Custom Content' ), $title ),
            self::guide( 'rules', 'Rules', Title::makeTitle( NS_MAIN, 'Rules' ), $title ),
        ];
        $tools = '';
        foreach ( [ 'Recentchanges' => 'Recent changes', 'Randompage' => 'Random page' ] as $page => $label ) {
            $tools .= Html::rawElement( 'li', [ 'class' => 'mw-list-item' ], Html::element( 'a',
                [ 'href' => SpecialPage::getTitleFor( $page )->getLocalURL() ], $label ) );
        }
        $menu = [
            'zho-sidebar-shard' => $shards,
            'zho-sidebar-browse' => $browse,
            'zho-sidebar-guides' => $guides,
            'zho-sidebar-wiki-tools' => [ [
                'id' => 'n-zho-wiki-tools',
                'html' => Html::rawElement( 'details', [],
                    Html::element( 'summary', [], $skin->msg( 'zho-sidebar-wiki-tools' )->text() ) .
                    Html::rawElement( 'ul', [], $tools ) ),
            ] ],
        ];
        $authority = $skin->getContext()->getAuthority();
        $staff = [];
        if ( $authority->isAllowed( 'moderation' ) ) {
            $staff[] = self::link( 'moderation', 'Moderation Queue',
                SpecialPage::getTitleFor( 'Moderation' )->getLocalURL(), $title->isSpecial( 'Moderation' ) );
        }
        if ( $authority->isAllowedAny( 'block', 'delete', 'protect' ) ) {
            $staff[] = self::link( 'staff-tools', 'Tools & Logs',
                SpecialPage::getTitleFor( 'SpecialPages' )->getLocalURL(), $title->isSpecial( 'SpecialPages' ) );
        }
        if ( $staff ) {
            $menu['zho-sidebar-staff'] = $staff;
        }
        foreach ( array_keys( $sidebar ) as $group ) {
            if ( in_array( strtolower( (string)$group ), [ 'navigation', 'categories', 'administration' ], true ) ) {
                unset( $sidebar[$group] );
            }
        }
        $sidebar = $menu + $sidebar;
    }

    private static function guide( string $id, string $label, Title $target, Title $current ): array {
        return self::link( "guide-$id", $label, $target->getLocalURL(), $current->equals( $target ) );
    }

    private static function link( string $id, string $label, string $href, bool $active ): array {
        return [
            'id' => "n-zho-$id", 'text' => $label, 'href' => $href, 'active' => $active,
            'aria-current' => $active ? 'location' : null,
        ];
    }
}
