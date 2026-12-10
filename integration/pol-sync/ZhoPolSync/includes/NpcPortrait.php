<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\FileRepo\File\File;
use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;

final class NpcPortrait {
    private const EXTENSIONS = [ 'png', 'webp', 'gif', 'jpg', 'jpeg' ];

    public static function isAnimated( File $file ): bool {
        $handler = $file->getHandler();
        return $handler && $handler->isAnimatedImage( $file );
    }

    /**
     * Resolve all variants in a single repository lookup. Each result contains a file and
     * whether it represents the creature or body rather than the exact NPC template.
     */
    public static function resolve( array $rows ): array {
        $titles = [];
        $candidates = [];
        foreach ( $rows as $row ) {
            if ( CatalogShard::forKey( $row->entity_key ) === CatalogShard::OMEGA25 ) {
                continue;
            }
            $keyStem = ucfirst( basename( $row->entity_key ) );
            $label = Catalog::npcLabel( $row->label );
            $labelStem = ucfirst( strtolower( preg_replace( '/[^a-z0-9]/i', '', $label ) ) );
            $stems = [ $keyStem => false ];
            if ( (int)$row->body_id > 0 ) {
                $stems['Npc-body-' . (int)$row->body_id] = true;
            }
            if ( strlen( $labelStem ) > 2 ) {
                $stems += [ $labelStem => true ];
            }
            foreach ( $stems as $stem => $reference ) {
                foreach ( self::EXTENSIONS as $extension ) {
                    $title = Title::makeTitleSafe( NS_FILE, $stem . '.' . $extension );
                    if ( $title ) {
                        $dbKey = $title->getDBkey();
                        $titles[$dbKey] = $title;
                        $candidates[$row->entity_key][$dbKey] = $reference;
                    }
                }
            }
        }
        $files = $titles ? MediaWikiServices::getInstance()->getRepoGroup()->findFiles( $titles ) : [];
        $matches = [];
        foreach ( $candidates as $entityKey => $options ) {
            $best = null;
            foreach ( $options as $fileName => $reference ) {
                $file = $files[$fileName] ?? null;
                if ( !$file ) {
                    continue;
                }
                if ( $best && !$best[1] && $reference ) {
                    break;
                }
                $best ??= [ $file, $reference ];
                if ( self::isAnimated( $file ) ) {
                    $best = [ $file, $reference ];
                    break;
                }
            }
            if ( $best ) {
                $matches[$entityKey] = $best;
            }
        }
        return $matches;
    }
}
