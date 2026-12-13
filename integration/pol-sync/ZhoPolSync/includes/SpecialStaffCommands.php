<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Html\Html;
use MediaWiki\SpecialPage\SpecialPage;

final class SpecialStaffCommands extends SpecialPage {
    public function __construct() {
        parent::__construct( 'PolStaffCommands' );
    }

    public function isListed(): bool {
        return false;
    }

    public function execute( $subPage ): void {
        $this->setHeaders();
        $output = $this->getOutput();
        $output->setCdnMaxage( 0 );
        $output->disableClientCache();
        if ( !CatalogAccess::staff( $this->getAuthority() ) ) {
            $output->setStatusCode( 403 );
            $output->addWikiMsg( 'badaccess-group0' );
            return;
        }

        $indexPath = __DIR__ . '/staff-command-index.php';
        if ( !is_file( $indexPath ) ) {
            $output->setStatusCode( 503 );
            $output->addHTML( Html::element( 'p', [], 'The staff command reference is waiting for its first sync.' ) );
            return;
        }
        $output->addModules( 'ext.zhopolsync.staffCommands' );
        $index = require $indexPath;
        $shard = CatalogShard::selection( $this->getRequest()->getVal( 'shard' ) ?? '' );
        $links = '';
        foreach ( CatalogShard::LABELS as $target => $label ) {
            $links .= Html::element( 'a', [
                'href' => $this->getPageTitle()->getLocalURL( [ 'shard' => $target ] ),
                'aria-current' => $shard === $target ? 'page' : null,
            ], $label );
        }
        $output->addHTML(
            Html::rawElement( 'nav', [ 'class' => 'zho-pol-nav zho-pol-shards',
                'aria-label' => 'Shard selection' ], $links ) .
            Html::rawElement( 'p', [], CatalogAccess::badge() ) .
            self::reference( $index[$shard]['sections'] )
        );
    }

    public static function reference( array $sections ): string {
        $content = '';
        foreach ( $sections as $section ) {
            $rows = '';
            foreach ( $section['commands'] as $entry ) {
                $definitions = '';
                foreach ( $entry['definitions'] as $definition ) {
                    if ( $definition['description'] !== '' ) {
                        $definitions .= Html::element( 'div', [], $definition['description'] );
                    }
                    if ( $definition['usage'] !== '' && !str_contains( $definition['description'], $definition['usage'] ) ) {
                        $definitions .= Html::rawElement( 'div', [], Html::element( 'code', [], $definition['usage'] ) );
                    }
                }
                foreach ( $entry['details'] ?? [] as $detail ) {
                    $definitions .= Html::element( 'div', [ 'class' => 'zho-staff-command-detail' ], $detail );
                }
                $command = '.' . $entry['name'];
                $control = Html::rawElement( 'div', [ 'class' => 'zho-staff-command-cell' ],
                    Html::element( 'code', [], $command ) .
                    Html::element( 'button', [
                        'type' => 'button', 'class' => 'zho-staff-copy', 'hidden' => true,
                        'data-command' => $command, 'aria-label' => "Copy $command",
                    ], 'Copy' ) );
                $rows .= Html::rawElement( 'tr', [],
                    Html::rawElement( 'th', [ 'scope' => 'row' ], $control ) .
                    Html::rawElement( 'td', [], $definitions ?: 'Synopsis unavailable.' ) );
            }
            $content .= Html::rawElement( 'details', [ 'class' => 'zho-staff-command-rank', 'open' => true ],
                Html::element( 'summary', [], $section['role'] . ' (' . count( $section['commands'] ) . ')' ) .
                Html::rawElement( 'table', [ 'class' => 'wikitable' ],
                    Html::rawElement( 'thead', [], Html::rawElement( 'tr', [],
                        Html::element( 'th', [ 'scope' => 'col' ], 'Command' ) .
                        Html::element( 'th', [ 'scope' => 'col' ], 'What it does and how to use it' ) ) ) .
                    Html::rawElement( 'tbody', [], $rows ) ) );
        }
        return $content;
    }
}
