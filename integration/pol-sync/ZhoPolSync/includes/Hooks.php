<?php

namespace MediaWiki\Extension\ZhoPolSync;

use CargoStore;
use MediaWiki\Config\ServiceOptions;
use MediaWiki\Html\Html;
use MediaWiki\Moderation\ModerationCanSkip;
use MediaWiki\Title\Title;

final class Hooks {
    private const PROFILE_DISPLAY_TITLE = 'zho-pol-profile-display-title';

    public static function register(): void {
        global $wgGrantPermissions, $wgGrantPermissionGroups, $wgGroupPermissions;
        global $wgLogos, $wgResourceBasePath;
        $logo = "$wgResourceBasePath/extensions/ZhoPolSync/resources/logo.png";
        $wgLogos['1x'] = $wgLogos['icon'] = $logo;
        $wgGrantPermissions['zhopolsync']['pol-sync'] = true;
        $wgGrantPermissions['zhopolsync']['skip-moderation'] = true;
        $wgGrantPermissionGroups['zhopolsync'] = 'advanced';
        $wgGroupPermissions['zho-pol-sync']['skip-moderation'] = true;
    }

    public static function parser( $parser ): void {
        // A MagicWord registration maps the public parser-function name.
        $parser->setFunctionHook( 'zhopol_store', [ self::class, 'store' ] );
    }

    public static function moderation( $services ): void {
        if ( $services->hasService( 'Moderation.CanSkip' ) ) {
            $services->addServiceManipulator( 'Moderation.CanSkip',
                static fn ( $original, $services ) => new CatalogModeration(
                    new ServiceOptions( ModerationCanSkip::CONSTRUCTOR_OPTIONS, $services->getMainConfig() ),
                    $services->getService( 'Moderation.ApproveHook' )
                )
            );
        }
    }

    public static function store( $parser, string $payload = '' ): string {
        $title = $parser->getTitle();
        if ( !$title || $title->getNamespace() !== Catalog::DATA_NS ) {
            return '';
        }
        $record = Catalog::decode( $payload );
        if ( $record && Catalog::validate( $record ) === '' &&
            Catalog::recordTitle( $record['kind'], $record['key'] )->equals( $title )
        ) {
            CargoStore::storeTable( $parser, Catalog::TYPES[$record['kind']][2], Catalog::cargoFields( $record ) );
        }
        return '';
    }

    public static function noMoves( $oldTitle, $newTitle, $status ): bool {
        if ( $oldTitle->getNamespace() === Catalog::DATA_NS || $newTitle->getNamespace() === Catalog::DATA_NS ||
            Catalog::keyFromTitle( $oldTitle ) || Catalog::keyFromTitle( $newTitle ) ) {
            $status->fatal( 'zhopolsync-move' );
            return false;
        }
        return true;
    }

    public static function display( $output, $skin ): void {
        $profileTitle = $output->getProperty( self::PROFILE_DISPLAY_TITLE );
        if ( $profileTitle !== null ) {
            $output->setPageTitle( $profileTitle );
            $output->setDisplayTitle( $profileTitle );
        }
        $output->addModuleStyles( [ 'ext.zhopolsync.catalog.styles', 'ext.zhopolsync.sidebar.styles' ] );
        if ( self::isCurrentMainPage( $output ) ) {
            $output->addModuleStyles( 'ext.zhopolsync.home' );
            $output->addBodyClasses( 'zho-home-view' );
        }
        if ( self::isClassCategory( $output ) ) {
            $cards = ClassSkillProfiles::categoryCards();
            if ( $cards !== '' ) {
                $output->addBodyClasses( 'zho-class-category' );
                $output->addHTML( $cards );
            }
        }
        if ( $output->getTitle()?->isSpecial( 'CargoTables' ) ) {
            $output->addModules( 'ext.zhopolsync.cargo' );
        }
    }

    private static function isCurrentMainPage( $output ): bool {
        return $output->isArticle() && $output->getTitle()?->equals( Title::newMainPage() ) &&
            !$output->getContext()->getRequest()->getCheck( 'oldid' );
    }

    private static function isClassCategory( $output ): bool {
        $title = $output->getTitle();
        $request = $output->getContext()->getRequest();
        return $title?->getNamespace() === NS_CATEGORY && $title->getDBkey() === 'Classes' &&
            $request->getVal( 'action', 'view' ) === 'view' && !$request->getCheck( 'oldid' ) &&
            !$request->getCheck( 'diff' );
    }

    public static function catalogViewport( array &$tags, $output ): void {
        $title = $output->getTitle();
        if ( self::isCurrentMainPage( $output ) || self::isClassCategory( $output ) || $title?->isSpecial( 'PolCatalog' ) ||
            in_array( $title?->getNamespace(),
                [ Catalog::TYPES['class'][0], Catalog::TYPES['skill'][0], Catalog::TYPES['item'][0] ], true )
        ) {
            $tags['meta-viewport'] = Html::element( 'meta', [
                'name' => 'viewport', 'content' => 'width=device-width, initial-scale=1',
            ] );
        }
    }

    public static function article( &$article, &$outputDone, &$pcache ): void {
        $title = $article->getTitle();
        $identity = Catalog::keyFromTitle( $title );
        if ( !$identity ) {
            if ( $title->getNamespace() === NS_MAIN ) {
                $request = $article->getContext()->getRequest();
                if ( !$request->getCheck( 'oldid' ) && !$request->getCheck( 'diff' ) &&
                    $request->getVal( 'redirect' ) !== 'no'
                ) {
                    $article->getContext()->getOutput()->addHTML( ClassSkillProfiles::legacyGuide( $title ) );
                    self::legacyNpc( $article );
                }
            }
            return;
        }
        [ $kind, $key ] = $identity;
        $row = Catalog::row( $kind, $key );
        if ( !$row ) {
            return;
        }
        $output = $article->getContext()->getOutput();
        $output->enableClientCache( false );
        if ( $kind === 'npc' ) {
            $label = NpcVariants::listingLabel( $key, $row->label );
            $shard = CatalogShard::forKey( $key );
            $shardLabel = CatalogShard::LABELS[$shard];
            $output->setProperty( self::PROFILE_DISPLAY_TITLE, htmlspecialchars( "$label ($shardLabel)" ) );
            $variants = [ $key => $row ];
            if ( (int)$row->is_active ) {
                $variants = NpcVariants::members( $key, $row->label, $row->source_path, $row->slayer ) ?: $variants;
            }
            if ( count( $variants ) > 1 ) {
                $output->addModules( 'ext.zhopolsync.variants' );
            }
            $request = $article->getContext()->getRequest();
            $requestedCategory = mb_substr( trim( $request->getVal( 'category', '' ) ), 0, 80 );
            $category = $requestedCategory !== '' && NpcCategories::hasBrowseCategory( $variants, $requestedCategory ) ?
                $requestedCategory : '';
            $catalogContext = $category !== '' ? [ 'category' => $category ] : [];
            $output->addHTML( CatalogShard::breadcrumb( $shard, 'npc', $category, $label ) .
                self::npcCard( $row, $variants, catalogContext: $catalogContext ) .
                Html::element( 'h2', [ 'id' => 'zho-pol-notes' ], 'Notes' ) );
            return;
        }
        $housing = $kind === 'item' && (int)$row->is_active ? HousingCatalog::data( $row ) : null;
        if ( $housing !== null ) {
            $shard = CatalogShard::forKey( $key );
            $label = HousingCatalog::label( $housing );
            $output->setProperty( self::PROFILE_DISPLAY_TITLE,
                htmlspecialchars( $label . ' (' . CatalogShard::LABELS[$shard] . ')' ) );
            $output->addHTML( CatalogShard::breadcrumb( $shard, 'house', '', $label ) . HousingCatalog::profile( $housing ) .
                Html::element( 'h2', [ 'id' => 'zho-pol-notes' ], 'Notes' ) );
            return;
        }
        $playerItem = $kind === 'item' && (int)$row->is_active ? PlayerItemCatalog::data( $row ) : null;
        if ( $playerItem !== null ) {
            $shard = CatalogShard::forKey( $key );
            $label = PlayerItemCatalog::label( $row );
            $output->setProperty( self::PROFILE_DISPLAY_TITLE,
                htmlspecialchars( $label . ' (' . CatalogShard::LABELS[$shard] . ')' ) );
            $output->addHTML( PlayerItemCatalog::breadcrumb( $shard, $playerItem['category'], $label ) .
                CatalogShard::profileNav( $kind, $row, CatalogShard::profileSwitch( $kind, $row ) ) .
                PlayerItemCatalog::render( $row ) . Html::element( 'h2', [ 'id' => 'zho-pol-notes' ], 'Notes' ) );
            return;
        }
        $output->addHTML( CatalogShard::profileNav( $kind, $row, CatalogShard::profileSwitch( $kind, $row ) ) );
        if ( $kind === 'class' || $kind === 'skill' ) {
            $label = ClassSkillProfiles::label( $kind, $row );
            $shard = CatalogShard::LABELS[CatalogShard::forKey( $key )];
            $output->setProperty( self::PROFILE_DISPLAY_TITLE, htmlspecialchars( "$label ($shard)" ) );
            $output->addHTML( ClassSkillProfiles::render( $kind, $row ) .
                Html::element( 'h2', [ 'id' => 'zho-pol-notes' ], 'Notes' ) );
            return;
        }
        $info = '';
        foreach ( Catalog::TYPES[$kind][3] as $field => $type ) {
            $value = $field === 'objtype' ? CatalogShard::rawKey( $row->entity_key ) : $row->$field;
            if ( $value !== null && $value !== '' ) {
                $info .= Html::element( 'dt', [], ucfirst( str_replace( '_', ' ', $field ) ) ) .
                    Html::element( 'dd', [], (string)$value );
            }
        }
        $detail = json_decode( $row->detail ?? '', true );
        $html = Html::element( 'h2', [], CatalogShard::profileLabel( $kind, $row ) );
        if ( !(int)$row->is_active ) {
            $html .= Html::element( 'p', [ 'class' => 'zho-pol-retired' ], 'Retired from the current source.' );
        }
        $html .= Html::rawElement( 'dl', [], $info );
        $childKind = [ 'spawn' => 'member', 'recipe' => 'ingredient' ][$kind] ?? null;
        if ( $childKind ) {
            $query = Catalog::query( $childKind, [ 'parent_key' => $key, 'is_active' => 1 ] )
                ->orderBy( [ 'ordinal', 'entity_key' ] );
            $pager = CatalogPager::forQuery( $article->getContext()->getRequest(), $query, 100 );
            $children = $query->offset( $pager->offset )->limit( $pager->size )->caller( __METHOD__ )->fetchResultSet();
            $materialKeys = [];
            $productKey = $detail['item_key'] ?? '';
            if ( $kind === 'recipe' ) {
                foreach ( $children as $child ) {
                    $materialKeys[$child->entity_key] = json_decode( $child->detail ?? '', true )['item_key'] ?? '';
                }
            }
            $links = PlayerItemCatalog::linkedItems( [ $productKey, ...array_values( $materialKeys ) ],
                CatalogShard::forKey( $key ) );
            if ( isset( $links[$productKey] ) ) {
                $html .= Html::rawElement( 'p', [], 'Produces ' . $links[$productKey] );
            }
            $items = '';
            foreach ( $children as $child ) {
                $suffix = $childKind === 'member' ? ' · ' . $child->wave :
                    ( $child->amount === null ? '' : ' × ' . $child->amount );
                $link = $links[$materialKeys[$child->entity_key] ?? ''] ??
                    ( $kind === 'recipe' ? PlayerItemCatalog::materialLink( $child->label, CatalogShard::forKey( $key ) ) :
                        htmlspecialchars( $child->label ) );
                $items .= Html::rawElement( 'li', [], $link . htmlspecialchars( $suffix ) );
            }
            if ( $items !== '' ) {
                $html .= Html::element( 'h3', [ 'id' => 'zho-profile-members' ],
                        $childKind === 'member' ? 'Spawn members' : 'Ingredients' ) .
                    Html::rawElement( 'ul', [], $items ) . $pager->render( $title, [], '#zho-profile-members' );
            }
        }
        $properties = '';
        foreach ( [ 'properties', 'cprops' ] as $group ) {
            foreach ( $detail[$group] ?? [] as [ $name, $value ] ) {
                $properties .= Html::element( 'dt', [], (string)$name ) .
                    Html::element( 'dd', [], (string)$value );
            }
        }
        if ( $properties !== '' ) {
            $html .= Html::rawElement( 'details', [],
                Html::element( 'summary', [], 'POL properties' ) . Html::rawElement( 'dl', [], $properties ) );
        }
        $output->addHTML( Html::rawElement( 'section', [ 'class' => 'zho-pol-record' ], $html ) .
            Html::element( 'h2', [ 'id' => 'zho-pol-notes' ], 'Notes' ) );
    }

    private static function npcCard(
        object $row, array $variants, ?Title $legacyTitle = null, array $catalogContext = []
    ): string {
        $keys = array_keys( $variants );
        $selected = array_search( $row->entity_key, $keys, true );
        $total = count( $keys );
        $links = [];
        $slides = [];
        $switchLinks = [];
        $portraits = NpcPortrait::resolve( $variants );
        foreach ( array_values( $variants ) as $index => $variant ) {
            $key = $variant->entity_key;
            $publicUrl = Catalog::publicTitle( 'npc', $key )->getLocalURL( $catalogContext );
            $url = $legacyTitle ? $legacyTitle->getLocalURL( [ 'npcvariant' => $key ] ) : $publicUrl;
            $links[$index] = $url . '#zho-npc-card';
            $switchLinks[$index] = CatalogShard::profileSwitch( 'npc', $variant, $catalogContext['category'] ?? '' );
            $notes = $legacyTitle || $total > 1 ? Html::element( 'a', [
                'class' => 'zho-pol-legacy-links',
                'href' => ( $legacyTitle || $index !== $selected ? $publicUrl : '' ) . '#zho-pol-notes'
            ], 'Notes for this variant' ) : '';
            $slides[$index] = Html::rawElement( 'div', [ 'class' => 'zho-npc-slide' ],
                NpcCard::render( $variant, $portraits[$key] ?? null ) . $notes );
        }
        $html = '';
        if ( $total > 1 ) {
            $html = Html::rawElement( 'nav', [
                'class' => 'zho-npc-variants', 'aria-label' => 'NPC variants'
            ], Html::element( 'a', [
                'href' => $links[( $selected + $total - 1 ) % $total],
                'aria-label' => 'Previous variant', 'data-step' => '-1'
            ], '‹ Previous' ) . Html::element( 'span', [ 'class' => 'zho-npc-variant-count', 'aria-live' => 'polite' ],
                'Variant ' . ( $selected + 1 ) . ' of ' . $total ) .
                Html::element( 'a', [
                    'href' => $links[( $selected + 1 ) % $total],
                    'aria-label' => 'Next variant', 'data-step' => '1'
                ], 'Next ›' ) );
            foreach ( $slides as $index => $slide ) {
                $html .= Html::rawElement( 'template', [
                    'class' => 'zho-npc-variant-template', 'data-href' => $links[$index],
                    'data-shard-href' => $switchLinks[$index]['href'] ?? null,
                    'data-shard-text' => $switchLinks[$index]['text'] ?? null,
                ], $slide );
            }
        }
        return CatalogShard::profileNav( 'npc', $row, $switchLinks[$selected] ) . Html::rawElement( 'section', [
            'class' => 'zho-pol-record zho-pol-npc', 'id' => 'zho-npc-card', 'data-selected' => $selected
        ], $html . Html::rawElement( 'div', [ 'class' => 'zho-npc-slide-window' ], $slides[$selected] ) );
    }

    private static function legacyNpc( $article ): void {
        $content = $article->getPage()->getContent();
        if ( !$content instanceof \MediaWiki\Content\WikitextContent ) {
            return;
        }
        $text = $content->getText();
        $keys = NpcVariants::legacyKeys( $text );
        $rows = [];
        foreach ( array_slice( $keys, 0, 30 ) as $key ) {
            if ( isset( $rows[$key] ) ) {
                continue;
            }
            $row = Catalog::row( 'npc', $key );
            if ( $row && (int)$row->is_active ) {
                $rows[$key] = $row;
                $rows += NpcVariants::members( $key, $row->label, $row->source_path, $row->slayer );
            }
        }
        $output = $article->getContext()->getOutput();
        if ( !$rows ) {
            return;
        }
        $output->enableClientCache( false );
        $requested = $article->getContext()->getRequest()->getVal( 'npcvariant', '' );
        $lead = $rows[$requested] ?? reset( $rows );
        if ( count( $keys ) <= 30 && !array_diff( $keys, array_keys( $rows ) ) &&
            NpcVariants::isStandaloneLegacyCard( $text )
        ) {
            $group = NpcVariants::group( $lead->entity_key, $lead->label, $lead->source_path, $lead->slayer );
            $sameGroup = array_filter( $rows, static fn ( $row ) =>
                NpcVariants::group( $row->entity_key, $row->label, $row->source_path, $row->slayer ) === $group
            );
            $target = Catalog::publicTitle( 'npc', $lead->entity_key );
            if ( count( $sameGroup ) === count( $rows ) && $target->exists() ) {
                $output->redirect( $target->getFullURL(), 302 );
                return;
            }
        }
        $output->addBodyClasses( 'zho-pol-hide-legacy-npc' );
        $output->addModuleStyles( 'ext.zhopolsync.legacyNpc' );
        if ( count( $rows ) > 1 ) {
            $output->addModules( 'ext.zhopolsync.variants' );
        }
        $output->addHTML( self::npcCard( $lead, $rows, $article->getTitle() ) );
    }
}
