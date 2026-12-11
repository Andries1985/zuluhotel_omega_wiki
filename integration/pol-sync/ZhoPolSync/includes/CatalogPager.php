<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Html\Html;
use MediaWiki\Request\WebRequest;
use MediaWiki\Title\Title;
use Wikimedia\Rdbms\SelectQueryBuilder;

final class CatalogPager {
    public readonly int $offset;
    private readonly int $page;
    private readonly int $last;

    public function __construct( WebRequest $request, int $total, public readonly int $size ) {
        $this->last = max( 1, (int)ceil( $total / $size ) );
        $legacyPage = intdiv( max( 0, $request->getInt( 'offset' ) ), $size ) + 1;
        $this->page = min( $this->last, max( 1, $request->getInt( 'page', $legacyPage ) ) );
        $this->offset = ( $this->page - 1 ) * $size;
    }

    public static function forQuery( WebRequest $request, SelectQueryBuilder $query, int $size ): self {
        $total = (int)( clone $query )->clearFields()->select( 'COUNT(*)' )
            ->options( [ 'ORDER BY' => null ] )->caller( __METHOD__ )->fetchField();
        return new self( $request, $total, $size );
    }

    public function render( Title $title, array $params = [], string $fragment = '' ): string {
        if ( $this->last === 1 ) {
            return '';
        }
        $url = static fn ( int $page ) => $title->getLocalURL( [ 'page' => $page ] + $params ) . $fragment;
        $page = $this->page;
        $last = $this->last;
        $numbers = $last <= 7 ? range( 1, $last ) :
            [ 1, ...range( max( 2, $page - 2 ), min( $last - 1, $page + 2 ) ), $last ];
        $links = $page > 1 ? Html::element( 'a', [ 'href' => $url( $page - 1 ), 'rel' => 'prev' ], 'Previous' ) : '';
        $previous = 0;
        foreach ( $numbers as $number ) {
            if ( $number > $previous + 1 ) {
                $links .= Html::element( 'span', [ 'aria-hidden' => 'true' ], '…' );
            }
            $links .= $number === $page ?
                Html::element( 'span', [ 'aria-current' => 'page' ], (string)$number ) :
                Html::element( 'a', [ 'href' => $url( $number ), 'aria-label' => "Page $number" ], (string)$number );
            $previous = $number;
        }
        if ( $page < $last ) {
            $links .= Html::element( 'a', [ 'href' => $url( $page + 1 ), 'rel' => 'next' ], 'Next' );
        }
        return Html::rawElement( 'nav', [
            'class' => 'zho-pol-nav zho-catalog-pages', 'aria-label' => 'Result pages',
        ], $links );
    }
}
