<?php

use MediaWiki\Extension\ZhoPolSync\Catalog;
use MediaWiki\Extension\ZhoPolSync\NpcPortrait;
use MediaWiki\Extension\ZhoPolSync\NpcSearchPreview;
use MediaWiki\Maintenance\Maintenance;

require_once getenv( 'MW_INSTALL_PATH' ) !== false
    ? getenv( 'MW_INSTALL_PATH' ) . '/maintenance/Maintenance.php'
    : __DIR__ . '/../../../maintenance/Maintenance.php';

class ExportZhoNpcSearchPreviewSources extends Maintenance {
    public function __construct() {
        parent::__construct();
        $this->requireExtension( 'ZhoPolSync' );
        $this->addDescription( 'List source files for missing NPC autocomplete previews.' );
    }

    public function execute() {
        global $wgUploadDirectory;
        $uploads = realpath( $wgUploadDirectory );
        if ( $uploads === false ) {
            $this->fatalError( 'The local uploads directory is unavailable.' );
        }
        $directory = NpcSearchPreview::directory();
        $rows = Catalog::query( 'npc', [ 'is_active' => 1 ], [ 'entity_key', 'label', 'body_id' ] )
            ->caller( __METHOD__ )->fetchResultSet();
        $seen = [];
        $this->output( $directory . "\0" );
        foreach ( array_chunk( iterator_to_array( $rows, false ), 100 ) as $batch ) {
            foreach ( NpcPortrait::resolve( $batch ) as [ $file ] ) {
                $name = NpcSearchPreview::fileName( $file );
                if ( $name === null || isset( $seen[$name] ) || is_file( "$directory/$name" ) ) {
                    continue;
                }
                $source = $file->getLocalRefPath();
                $path = $source ? realpath( $source ) : false;
                if ( $path === false || !str_starts_with( $path, $uploads . '/' ) || !is_readable( $path ) ) {
                    continue;
                }
                $seen[$name] = true;
                $this->output( $name . "\0" . ltrim( $path, '/' ) . "\0" );
            }
        }
    }
}

$maintClass = ExportZhoNpcSearchPreviewSources::class;
require_once RUN_MAINTENANCE_IF_MAIN;
