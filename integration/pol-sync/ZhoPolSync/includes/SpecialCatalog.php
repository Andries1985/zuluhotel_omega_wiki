<?php

namespace MediaWiki\Extension\ZhoPolSync;

use CargoUtils;
use MediaWiki\Html\Html;
use MediaWiki\SpecialPage\SpecialPage;
use Wikimedia\Rdbms\IDatabase;

final class SpecialCatalog extends SpecialPage {
    public function __construct() {
        parent::__construct( 'PolCatalog' );
    }

    public function execute( $subPage ) {
        $this->setHeaders();
        $output = $this->getOutput();
        $output->enableClientCache( false );
        $kind = $this->getRequest()->getVal( 'type', 'npc' );
        if ( !isset( Catalog::TYPES[$kind] ) || Catalog::TYPES[$kind][0] === null ) {
            $kind = 'npc';
        }
        $search = mb_substr( trim( $this->getRequest()->getVal( 'q', '' ) ), 0, 100 );
        $offset = max( 0, $this->getRequest()->getInt( 'offset' ) );
        $nav = '';
        foreach ( Catalog::TYPES as $key => [ $id, $label ] ) {
            if ( $id !== null ) {
                $nav .= Html::element( 'a', [
                    'href' => $this->getPageTitle()->getLocalURL( [ 'type' => $key, 'q' => $search ] ),
                    'aria-current' => $kind === $key ? 'page' : null,
                ], $label );
            }
        }
        $query = Catalog::query( $kind, [ 'is_active' => 1 ] );
        if ( $search !== '' ) {
            $db = CargoUtils::getDB();
            $pattern = $db->buildLike( $db->anyString(), $search, $db->anyString() );
            $query->andWhere( $db->makeList( [ "label $pattern", "entity_key $pattern" ], IDatabase::LIST_OR ) );
        }
        $result = $query->orderBy( [ 'label', 'entity_key' ] )->offset( $offset )->limit( 51 )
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
                    'href' => $this->getPageTitle()->getLocalURL( [ 'type' => $kind, 'q' => $search, 'offset' => $next ] )
                ], $label );
            }
        }
        $title = $this->getPageTitle();
        $form = Html::rawElement( 'form', [
            'method' => 'get', 'action' => $title->getLocalURL(), 'class' => 'zho-catalog-search', 'role' => 'search'
        ], Html::hidden( 'title', $title->getPrefixedText() ) . Html::hidden( 'type', $kind ) .
            Html::element( 'label', [ 'for' => 'zho-catalog-query' ], 'Search this section' ) .
            Html::input( 'q', $search, 'search', [ 'id' => 'zho-catalog-query', 'maxlength' => 100 ] ) .
            Html::element( 'button', [ 'type' => 'submit' ], 'Search' ) );
        $output->addHTML( Html::rawElement( 'nav', [ 'class' => 'zho-pol-nav' ], $nav ) . $form .
            ( $items === '' ? Html::element( 'p', [], $search === '' ?
                'No records have been imported in this section.' : 'No records match your search.' ) :
                Html::rawElement( 'ul', [ 'class' => 'zho-pol-directory' ], $items ) ) .
            Html::rawElement( 'nav', [ 'class' => 'zho-pol-nav' ], $pages ) );
    }
}
