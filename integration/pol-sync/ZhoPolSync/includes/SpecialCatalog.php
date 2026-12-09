<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Html\Html;
use MediaWiki\SpecialPage\SpecialPage;

final class SpecialCatalog extends SpecialPage {
    public function __construct() {
        parent::__construct( 'PolCatalog' );
    }

    public function execute( $subPage ) {
        $this->setHeaders();
        $output = $this->getOutput();
        $output->enableClientCache( false );
        $output->addModuleStyles( 'ext.zhopolsync.styles' );
        $kind = $this->getRequest()->getVal( 'type', 'npc' );
        if ( !isset( Catalog::TYPES[$kind] ) || Catalog::TYPES[$kind][0] === null ) {
            $kind = 'npc';
        }
        $offset = max( 0, $this->getRequest()->getInt( 'offset' ) );
        $nav = '';
        foreach ( Catalog::TYPES as $key => [ $id, $label ] ) {
            if ( $id !== null ) {
                $nav .= Html::element( 'a', [
                    'href' => $this->getPageTitle()->getLocalURL( [ 'type' => $key ] ),
                    'aria-current' => $kind === $key ? 'page' : null,
                ], $label );
            }
        }
        $result = Catalog::query( $kind, [ 'is_active' => 1 ] )
            ->orderBy( 'label' )->orderBy( 'entity_key' )->offset( $offset )->limit( 51 )
            ->caller( __METHOD__ )->fetchResultSet();
        $items = '';
        $index = 0;
        foreach ( $result as $row ) {
            if ( $index++ === 50 ) {
                break;
            }
            $title = Catalog::publicTitle( $kind, $row->entity_key );
            $items .= Html::rawElement( 'li', [],
                $this->getLinkRenderer()->makeKnownLink( $title, $row->label ) .
                Html::element( 'small', [], $row->entity_key ) );
        }
        $pages = '';
        foreach ( [ 'Previous' => $offset - 50, 'Next' => $offset + 50 ] as $label => $next ) {
            if ( $next >= 0 && ( $label !== 'Next' || $index > 50 ) ) {
                $pages .= Html::element( 'a', [
                    'href' => $this->getPageTitle()->getLocalURL( [ 'type' => $kind, 'offset' => $next ] )
                ], $label );
            }
        }
        $output->addHTML( Html::rawElement( 'nav', [ 'class' => 'zho-pol-nav' ], $nav ) .
            ( $items === '' ? Html::element( 'p', [], 'No records have been imported in this section.' ) :
                Html::rawElement( 'ul', [ 'class' => 'zho-pol-directory' ], $items ) ) .
            Html::rawElement( 'nav', [ 'class' => 'zho-pol-nav' ], $pages ) );
    }
}
