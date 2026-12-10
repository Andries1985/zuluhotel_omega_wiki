<?php

namespace MediaWiki\Extension\ZhoPolSync;

use CargoStore;
use MediaWiki\Config\ServiceOptions;
use MediaWiki\Html\Html;
use MediaWiki\Moderation\ModerationCanSkip;
use MediaWiki\SpecialPage\SpecialPage;

final class Hooks {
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
            'text' => 'Shard catalog', 'href' => SpecialPage::getTitleFor( 'PolCatalog' )->getLocalURL(),
            'id' => 'n-zho-pol-catalog', 'active' => false
        ];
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
        $output->addModuleStyles( 'ext.zhopolsync.styles' );
        if ( $kind === 'npc' ) {
            $output->addHTML( self::npcCard( $row ) .
                Html::element( 'h2', [ 'id' => 'zho-pol-notes' ], 'Notes' ) );
            return;
        }
        $info = '';
        foreach ( Catalog::TYPES[$kind][3] as $field => $type ) {
            $value = $field === 'objtype' ? $row->entity_key : $row->$field;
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
        $html .= self::sourceLink( $row );
        $output->addHTML( Html::rawElement( 'section', [ 'class' => 'zho-pol-record' ], $html ) .
            Html::element( 'h2', [ 'id' => 'zho-pol-notes' ], 'Notes' ) );
    }

    private static function npcCard( object $row ): string {
        return Html::rawElement( 'section', [ 'class' => 'zho-pol-record zho-pol-npc' ],
            NpcCard::render( $row ) . self::sourceLink( $row ) );
    }

    private static function sourceLink( object $row ): string {
        $url = 'https://github.com/Andries1985/zuluhotel_omega_3/blob/' . rawurlencode( $row->source_commit ) .
            '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $row->source_path ) ) );
        return Html::element( 'a', [ 'href' => $url ], 'Source at ' . substr( $row->source_commit, 0, 8 ) );
    }

    private static function legacyNpc( $article ): void {
        $content = $article->getPage()->getContent();
        if ( !$content instanceof \MediaWiki\Content\WikitextContent ||
            !str_contains( $content->getText(), 'class="uo-profile-card"' )
        ) {
            return;
        }
        preg_match_all( '/\[\[File:([a-z0-9][a-z0-9_-]*)\.png(?=[|\]])/i', $content->getText(), $files );
        $rows = [];
        foreach ( array_slice( array_unique( array_map( 'strtolower', $files[1] ) ), 0, 30 ) as $file ) {
            $key = 'core/' . $file;
            $row = Catalog::row( 'npc', $key );
            if ( $row && (int)$row->is_active ) {
                $rows[$key] = $row;
            }
        }
        $output = $article->getContext()->getOutput();
        $output->addModuleStyles( 'ext.zhopolsync.styles' );
        if ( !$rows ) {
            return;
        }
        $output->enableClientCache( false );
        $lead = reset( $rows );
        $links = '';
        foreach ( $rows as $key => $row ) {
            $link = Catalog::publicTitle( 'npc', $key )->getLocalURL();
            $label = count( $rows ) > 1 ? $row->label . ' · ' . basename( $key ) : 'NPC data and notes';
            $links .= Html::element( 'a', [ 'href' => $link ], $label );
        }
        $output->addHTML( self::npcCard( $lead ) . Html::rawElement( 'nav', [
            'class' => 'zho-pol-nav zho-pol-legacy-links', 'aria-label' => 'NPC data and variants'
        ], $links ) . Html::rawElement( 'label', [ 'class' => 'zho-pol-legacy-toggle' ],
            Html::element( 'input', [ 'type' => 'checkbox', 'id' => 'zho-pol-show-previous' ] ) .
            Html::element( 'span', [], 'Show previous NPC profile' ) ) );
    }
}
