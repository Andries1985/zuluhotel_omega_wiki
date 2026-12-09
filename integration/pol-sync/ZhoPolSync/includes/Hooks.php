<?php

namespace MediaWiki\Extension\ZhoPolSync;

use CargoStore;
use MediaWiki\Html\Html;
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
        $url = 'https://github.com/Andries1985/zuluhotel_omega_3/blob/' . rawurlencode( $row->source_commit ) .
            '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $row->source_path ) ) );
        $html .= Html::element( 'a', [ 'href' => $url ], 'Source at ' . substr( $row->source_commit, 0, 8 ) );
        $output->addHTML( Html::rawElement( 'section', [ 'class' => 'zho-pol-record' ], $html ) .
            Html::element( 'h2', [ 'id' => 'zho-pol-notes' ], 'Notes' ) );
    }
}
