<?php

namespace MediaWiki\Extension\ZhoPolSync;

use CargoStore;
use MediaWiki\Config\ServiceOptions;
use MediaWiki\Html\Html;
use MediaWiki\Moderation\ModerationCanSkip;
use MediaWiki\Title\Title;

final class Hooks {
    private const NPC_DISPLAY_TITLE = 'zho-pol-npc-display-title';

    public static function register(): void {
        global $wgGrantPermissions, $wgGrantPermissionGroups, $wgGroupPermissions;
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

    public static function sidebar( $skin, array &$sidebar ): void {
        $section = isset( $sidebar['NAVIGATION'] ) ? 'NAVIGATION' : 'navigation';
        $sidebar[$section][] = [
            'text' => 'Omega 3 catalog', 'href' => CatalogShard::catalogUrl( CatalogShard::PRIMARY ),
            'id' => 'n-zho-pol-catalog', 'active' => false
        ];
        $sidebar[$section][] = [
            'text' => 'Omega 2.5 catalog', 'href' => CatalogShard::catalogUrl( CatalogShard::OMEGA25 ),
            'id' => 'n-zho-pol-omega25', 'active' => false
        ];
    }

    public static function display( $output, $skin ): void {
        $npcDisplayTitle = $output->getProperty( self::NPC_DISPLAY_TITLE );
        if ( $npcDisplayTitle !== null ) {
            $output->setPageTitle( $npcDisplayTitle );
            $output->setDisplayTitle( $npcDisplayTitle );
        }
        $output->addModuleStyles( 'ext.zhopolsync.styles' );
        if ( self::isCurrentMainPage( $output ) ) {
            $output->addModuleStyles( 'ext.zhopolsync.home' );
            $output->addBodyClasses( 'zho-home-view' );
        }
        if ( $output->getTitle()?->isSpecial( 'CargoTables' ) ) {
            $output->addModules( 'ext.zhopolsync.cargo' );
        }
    }

    private static function isCurrentMainPage( $output ): bool {
        return $output->isArticle() && $output->getTitle()?->equals( Title::newMainPage() ) &&
            !$output->getContext()->getRequest()->getCheck( 'oldid' );
    }

    public static function catalogViewport( array &$tags, $output ): void {
        if ( self::isCurrentMainPage( $output ) || $output->getTitle()?->isSpecial( 'PolCatalog' ) ) {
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
                self::legacyNpc( $article );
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
            $output->setProperty( self::NPC_DISPLAY_TITLE, htmlspecialchars( "$label ($shardLabel)" ) );
            $variants = [ $key => $row ];
            if ( (int)$row->is_active ) {
                $variants = NpcVariants::members( $key, $row->label, $row->source_path, $row->slayer ) ?: $variants;
            }
            if ( count( $variants ) > 1 ) {
                $output->addModules( 'ext.zhopolsync.variants' );
            }
            $request = $article->getContext()->getRequest();
            $browseShard = $request->getVal( 'shard' ) === 'all' ? 'all' : $shard;
            $requestedCategory = mb_substr( trim( $request->getVal( 'category', '' ) ), 0, 80 );
            $category = '';
            if ( $requestedCategory !== '' ) {
                foreach ( $variants as $variant ) {
                    if ( (int)$variant->is_active &&
                        in_array( $requestedCategory, NpcCategories::browseNames( $variant ), true )
                    ) {
                        $category = $requestedCategory;
                        break;
                    }
                }
            }
            $catalogContext = $category !== '' ? [ 'shard' => $browseShard, 'category' => $category ] :
                ( $browseShard === 'all' ? [ 'shard' => 'all' ] : [] );
            $output->addHTML( CatalogShard::npcBreadcrumb( $browseShard, $category, $label ) .
                self::npcCard( $row, $variants, catalogContext: $catalogContext ) .
                Html::element( 'h2', [ 'id' => 'zho-pol-notes' ], 'Notes' ) );
            return;
        }
        $output->addHTML( CatalogShard::profileNav( $kind, $row, CatalogShard::profileSwitch( $kind, $row ) ) );
        $info = '';
        foreach ( Catalog::TYPES[$kind][3] as $field => $type ) {
            $value = $field === 'objtype' ? CatalogShard::rawKey( $row->entity_key ) : $row->$field;
            if ( $value !== null && $value !== '' ) {
                $info .= Html::element( 'dt', [], ucfirst( str_replace( '_', ' ', $field ) ) ) .
                    Html::element( 'dd', [], (string)$value );
            }
        }
        $html = Html::element( 'h2', [], $row->label );
        if ( !(int)$row->is_active ) {
            $html .= Html::element( 'p', [ 'class' => 'zho-pol-retired' ], 'Retired from the current source.' );
        }
        $html .= Html::rawElement( 'dl', [], $info );
        $childKind = [ 'spawn' => 'member', 'recipe' => 'ingredient' ][$kind] ?? null;
        if ( $childKind ) {
            $children = Catalog::query( $childKind, [ 'parent_key' => $key, 'is_active' => 1 ] )
                ->orderBy( 'ordinal' )->limit( 100 )->caller( __METHOD__ )->fetchResultSet();
            $items = '';
            foreach ( $children as $child ) {
                $suffix = $childKind === 'member' ? ' · ' . $child->wave :
                    ( $child->amount === null ? '' : ' × ' . $child->amount );
                $items .= Html::element( 'li', [], $child->label . $suffix );
            }
            if ( $items !== '' ) {
                $html .= Html::element( 'h3', [], $childKind === 'member' ? 'Spawn members' : 'Ingredients' ) .
                    Html::rawElement( 'ul', [], $items );
            }
        }
        $detail = json_decode( $row->detail ?? '', true );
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
            $switchLinks[$index] = CatalogShard::profileSwitch( 'npc', $variant );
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
        $rows = [];
        foreach ( array_slice( NpcVariants::legacyKeys( $content->getText() ), 0, 30 ) as $key ) {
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
        $output->addBodyClasses( 'zho-pol-hide-legacy-npc' );
        $output->addModuleStyles( 'ext.zhopolsync.legacyNpc' );
        if ( count( $rows ) > 1 ) {
            $output->addModules( 'ext.zhopolsync.variants' );
        }
        $requested = $article->getContext()->getRequest()->getVal( 'npcvariant', '' );
        $lead = $rows[$requested] ?? reset( $rows );
        $output->addHTML( self::npcCard( $lead, $rows, $article->getTitle() ) );
    }
}
