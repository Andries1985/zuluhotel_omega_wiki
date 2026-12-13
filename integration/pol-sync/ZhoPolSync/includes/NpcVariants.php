<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Title\Title;

final class NpcVariants {
    public const IDENTITY_FIELDS = [ 'entity_key', 'label', 'source_path', 'slayer' ];

    private static function compactName( string $name ): string {
        return mb_strtolower( preg_replace( '/[^\p{L}\p{N}]+/u', '', $name ) ?? $name );
    }

    public static function listingLabel( string $key, string $label ): string {
        $label = Catalog::npcLabel( $label );
        $id = basename( $key );
        $stem = rtrim( $id, '0123456789' );
        if ( $stem !== '' && $stem !== $id ) {
            $base = preg_replace( '/[\s_-]*[0-9]+$/D', '', $label ) ?? $label;
            if ( $base !== '' && self::compactName( $base ) === self::compactName( $stem ) ) {
                $label = $base;
            }
        }
        return mb_convert_case( $label, MB_CASE_TITLE, 'UTF-8' );
    }

    public static function group( string $key, string $label, string $source, ?string $family ): string {
        $name = self::compactName( self::listingLabel( $key, $label ) );
        return json_encode( [ dirname( $key ), $source, $family, $name === '' ? $key : $name ], JSON_THROW_ON_ERROR );
    }

    public static function search( string $term, string $shard, int $offset, int $limit, ?array $keys = null ): array {
        return array_slice( self::matchingProfiles( $term, $shard, $keys ), $offset, $limit );
    }

    public static function matchingProfiles( string $term, string $shard, ?array $keys = null ): array {
        $query = Catalog::search( 'npc', $term, $shard, self::IDENTITY_FIELDS );
        if ( $keys !== null ) {
            if ( !$keys ) {
                return [];
            }
            $query->andWhere( [ 'entity_key' => $keys ] );
        }
        $rows = $query->caller( __METHOD__ )->fetchResultSet();
        $needle = trim( preg_replace( '/[\s_]+/u', ' ', $term ) ?? $term );
        $groups = [];
        foreach ( $rows as $row ) {
            $group = self::group( $row->entity_key, $row->label, $row->source_path, $row->slayer );
            $name = self::listingLabel( $row->entity_key, $row->label );
            $key = CatalogShard::rawKey( $row->entity_key );
            $exact = strcasecmp( $needle, $key ) === 0 || strcasecmp( $needle, basename( $key ) ) === 0;
            $position = mb_stripos( $name, $needle );
            $rank = match ( true ) {
                $exact => 0,
                $position === 0 && mb_strlen( $name ) === mb_strlen( $needle ) => 1,
                $position === 0 => 2,
                $position !== false => 3,
                default => 4,
            };
            $current = $groups[$group] ?? null;
            if ( !$current || $rank < $current[0] ||
                ( $rank === $current[0] && strnatcasecmp( $row->entity_key, $current[2]->entity_key ) < 0 ) ) {
                $groups[$group] = [ $rank, $name, $row ];
            }
        }

        usort( $groups, static fn ( array $a, array $b ) =>
            ( $a[0] <=> $b[0] ) ?: strnatcasecmp( $a[1], $b[1] ) ?:
            strnatcasecmp( $a[2]->entity_key, $b[2]->entity_key )
        );
        return array_map( static fn ( array $group ) => $group[2], $groups );
    }

    public static function members( string $key, string $label, string $source, ?string $family ): array {
        $group = self::group( $key, $label, $source, $family );
        $candidates = Catalog::query( 'npc', [ 'source_path' => $source, 'slayer' => $family, 'is_active' => 1 ],
            [ ...self::IDENTITY_FIELDS, '_pageID' ] )->caller( __METHOD__ )->fetchResultSet();
        $ids = [];
        foreach ( $candidates as $candidate ) {
            if ( self::group( $candidate->entity_key, $candidate->label, $candidate->source_path,
                $candidate->slayer ) === $group ) {
                $ids[] = $candidate->_pageID;
            }
        }
        if ( !$ids ) {
            return [];
        }
        $rows = [];
        $matches = Catalog::query( 'npc', [ '_pageID' => $ids, 'is_active' => 1 ] )
            ->caller( __METHOD__ )->fetchResultSet();
        foreach ( $matches as $row ) {
            $rows[$row->entity_key] = $row;
        }
        uksort( $rows, 'strnatcasecmp' );
        return $rows;
    }

    public static function legacyTitle( string $label ): ?Title {
        return Title::makeTitleSafe( NS_MAIN, mb_convert_case( Catalog::npcLabel( $label ), MB_CASE_TITLE, 'UTF-8' ) );
    }

    public static function activeLegacyReplacement( string $key, string $label ): ?object {
        $stem = basename( $key );
        $compact = str_replace( [ '_', '-' ], '', $stem );
        if ( dirname( $key ) !== 'core' || $compact === $stem ) {
            return null;
        }
        $candidate = Catalog::row( 'npc', 'core/' . $compact );
        return $candidate && (int)$candidate->is_active &&
            mb_strtolower( self::listingLabel( $candidate->entity_key, $candidate->label ) ) ===
                mb_strtolower( self::listingLabel( $key, $label ) ) ? $candidate : null;
    }

    public static function legacyKeys( string $text, ?Title $title = null ): array {
        if ( !str_contains( $text, 'class="uo-profile-card"' ) ) {
            return [];
        }
        preg_match_all( '/\[\[File:([a-z0-9][a-z0-9_ -]*)\.(?:png|webp|gif|jpe?g)(?=[|\]])/i', $text, $files );
        $keys = [];
        foreach ( array_unique( array_map( 'strtolower', $files[1] ) ) as $name ) {
            $stem = str_replace( ' ', '_', $name );
            $key = 'core/' . $stem;
            $compact = str_replace( [ '_', '-' ], '', $stem );
            if ( $title && $compact !== $stem ) {
                $original = Catalog::row( 'npc', $key );
                // Some legacy filenames use the page title in place of the underlying template ID.
                if ( !$original || !(int)$original->is_active ) {
                    $candidate = self::activeLegacyReplacement( $key, $title->getText() );
                    $key = $candidate->entity_key ?? $key;
                }
            }
            $keys[] = $key;
        }
        return array_values( array_unique( $keys ) );
    }

    public static function isStandaloneLegacyCard( string $text ): bool {
        if ( !preg_match( '/\A(?:\s|\[\[Category:[^\]\r\n]+\]\])*' .
            '(<div class="uo-profile-card">.*<\/div>)\s*\z/is', $text, $match )
        ) {
            return false;
        }
        // A second HTML block after the card may contain editorial notes.
        preg_match_all( '/<\/?div\b[^>]*>/i', $match[1], $tags, PREG_OFFSET_CAPTURE );
        $depth = 0;
        foreach ( $tags[0] as [ $tag, $offset ] ) {
            $depth += str_starts_with( $tag, '</' ) ? -1 : 1;
            if ( $depth === 0 ) {
                return $offset + strlen( $tag ) === strlen( $match[1] );
            }
        }
        return false;
    }
}
