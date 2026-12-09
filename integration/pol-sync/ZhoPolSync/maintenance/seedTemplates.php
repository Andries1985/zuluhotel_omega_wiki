<?php

use MediaWiki\Extension\ZhoPolSync\Catalog;
use MediaWiki\Extension\ZhoPolSync\PageWriter;
use MediaWiki\Maintenance\Maintenance;
use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;
use MediaWiki\User\User;

require_once getenv( 'MW_INSTALL_PATH' ) !== false
    ? getenv( 'MW_INSTALL_PATH' ) . '/maintenance/Maintenance.php'
    : __DIR__ . '/../../../maintenance/Maintenance.php';

class SeedZhoCatalogTemplates extends Maintenance {
    public function __construct() {
        parent::__construct();
        $this->requireExtension( 'ZhoPolSync' );
    }

    public function execute() {
        $actor = User::newSystemUser( 'Zho catalog installer', [ 'steal' => false ] );
        if ( !$actor ) {
            $this->fatalError( 'Catalog installer account is unavailable.' );
        }
        MediaWikiServices::getInstance()->getUserGroupManager()->addUserToGroup( $actor, 'zho-pol-sync' );
        foreach ( Catalog::TYPES as $kind => [ , , $table ] ) {
            $text = "<noinclude>{{#cargo_declare:_table=$table";
            foreach ( Catalog::schema( $kind ) as $field => $type ) {
                $text .= "|$field=$type";
            }
            $text .= '}}</noinclude><includeonly>{{#zhopol_store:{{{payload|}}}}}</includeonly>';
            $title = Title::makeTitle( NS_TEMPLATE, $table . 'Record' );
            $page = Catalog::page( $title );
            if ( $page->exists() && $page->getContent()?->getText() !== $text ) {
                $this->fatalError( "Template $table already exists with different contents." );
            }
            if ( PageWriter::save( $title, $text, $actor, true ) === 'failed' ) {
                $this->fatalError( "Could not save $table template." );
            }
            $this->output( "$table template verified.\n" );
        }
    }
}

$maintClass = SeedZhoCatalogTemplates::class;
require_once RUN_MAINTENANCE_IF_MAIN;
