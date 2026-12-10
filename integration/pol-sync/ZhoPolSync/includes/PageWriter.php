<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\CommentStore\CommentStoreComment;
use MediaWiki\Content\WikitextContent;
use MediaWiki\Title\Title;

final class PageWriter {
    public static function save( Title $title, string $text, $authority, bool $createOnly ): string {
        $page = Catalog::page( $title );
        if ( $page->exists() && ( $createOnly || $page->getContent()?->getText() === $text ) ) {
            return 'unchanged';
        }
        $updater = $page->newPageUpdater( $authority );
        $updater->grabParentRevision();
        $updater->setContent( 'main', new WikitextContent( $text ) );
        $updater->saveRevision( CommentStoreComment::newUnsavedComment( 'Synchronize POL catalog' ),
            $createOnly ? EDIT_NEW : 0 );
        if ( !$updater->getStatus()->isOK() ) {
            if ( $createOnly && $title->exists() ) {
                return 'unchanged';
            }
            $errors = [];
            foreach ( $updater->getStatus()->getErrors() as $error ) {
                $errors[] = is_string( $error['message'] ?? null ) ? $error['message'] : get_debug_type( $error['message'] ?? null );
            }
            error_log( 'ZhoPolSync save failed for ' . $title->getPrefixedDBkey() . ': ' . implode( ', ', $errors ) );
            return 'failed';
        }
        return 'saved';
    }
}
