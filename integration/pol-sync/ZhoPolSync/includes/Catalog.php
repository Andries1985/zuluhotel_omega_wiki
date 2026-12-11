<?php

namespace MediaWiki\Extension\ZhoPolSync;

use CargoUtils;
use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;
use Wikimedia\Rdbms\IDatabase;

final class Catalog {
    private const NPC_RANDOM_NAME = '[[:space:]]*<random>(?:[[:space:]]+the\b)?[[:space:]]*';
    private const NPC_LEADING_PREFIX = '^[[:space:],]*(?:(?:an?|the)[[:space:]]+)?';

    public const DATA_NS = 3290;
    public const TYPES = [
        'npc' => [ 3200, 'NPC', 'ZhoNPCs', [
            'body_id' => 'Integer', 'alignment' => 'String', 'slayer' => 'String', 'loot_group' => 'Integer'
        ] ],
        'item' => [ 3202, 'Item', 'ZhoItems', [
            'objtype' => 'Integer', 'graphic' => 'Integer', 'item_class' => 'String',
            'weight' => 'String', 'armor' => 'Integer'
        ] ],
        'spawn' => [ 3204, 'Spawn', 'ZhoSpawns', [
            'spawn_type' => 'String', 'realm' => 'String', 'x' => 'Integer', 'y' => 'Integer',
            'z' => 'Integer', 'concurrency' => 'Integer', 'credits' => 'Integer'
        ] ],
        'class' => [ 3206, 'Class', 'ZhoClasses', [] ],
        'recipe' => [ 3208, 'Recipe', 'ZhoRecipes', [
            'profession' => 'String', 'item_id' => 'Integer', 'skill_min' => 'Integer'
        ] ],
        'skill' => [ 3210, 'Skill', 'ZhoSkills', [ 'skill_id' => 'Integer' ] ],
        'member' => [ null, 'Spawn members', 'ZhoSpawnMembers', [
            'parent_key' => 'String', 'target_kind' => 'String', 'target_key' => 'String',
            'wave' => 'String', 'ordinal' => 'Integer'
        ] ],
        'ingredient' => [ null, 'Recipe ingredients', 'ZhoRecipeIngredients', [
            'parent_key' => 'String', 'amount' => 'Integer', 'ordinal' => 'Integer'
        ] ]
    ];
    private const BASE = [
        'entity_key' => 'String', 'label' => 'String', 'source_path' => 'String',
        'source_commit' => 'String', 'record_hash' => 'String', 'is_active' => 'Boolean', 'detail' => 'Text'
    ];

    public static function schema( string $kind ): array {
        return self::BASE + self::TYPES[$kind][3];
    }

    public static function validKey( string $key ): bool {
        return strlen( $key ) <= 180 &&
            preg_match( '#^[a-z0-9][a-z0-9._-]*(?:/[a-z0-9][a-z0-9._-]*)*$#D', $key ) === 1;
    }

    public static function recordTitle( string $kind, string $key ): Title {
        return Title::makeTitle( self::DATA_NS, $kind . '/' . $key );
    }

    public static function publicTitle( string $kind, string $key ): ?Title {
        $ns = self::TYPES[$kind][0];
        return $ns === null ? null : Title::makeTitle( $ns, $key );
    }

    public static function keyFromTitle( Title $title ): ?array {
        foreach ( self::TYPES as $kind => [ $ns ] ) {
            if ( $title->getNamespace() === $ns ) {
                $key = $title->getDBkey();
                return self::validKey( $key ) ? [ $kind, $key ] : null;
            }
        }
        return null;
    }

    public static function page( Title $title ) {
        return MediaWikiServices::getInstance()->getWikiPageFactory()->newFromTitle( $title );
    }

    public static function row( string $kind, string $key ): ?object {
        $id = self::recordTitle( $kind, $key )->getArticleID();
        if ( !$id ) {
            return null;
        }
        return self::query( $kind, [ '_pageID' => $id, '_pageNamespace' => self::DATA_NS ] )
            ->caller( __METHOD__ )->fetchRow() ?: null;
    }

    public static function query( string $kind, array $where, ?array $fields = null ) {
        return CargoUtils::getDB()->newSelectQueryBuilder()
            ->from( self::TYPES[$kind][2] )
            ->select( $fields ?? array_merge( array_keys( self::schema( $kind ) ), [ '_pageID' ] ) )
            ->where( $where + [ '_pageNamespace' => self::DATA_NS ] );
    }

    public static function search( string $kind, string $search, string $shard = CatalogShard::PRIMARY ) {
        $query = self::query( $kind, [ 'is_active' => 1 ] );
        $db = CargoUtils::getDB();
        if ( $shard !== 'all' ) {
            $omega25 = 'entity_key ' . $db->buildLike( CatalogShard::OMEGA25 . '/', $db->anyString() );
            $query->andWhere( $shard === CatalogShard::OMEGA25 ? $omega25 : "NOT ($omega25)" );
        }
        $terms = preg_split( '/[\s_]+/u', $search, -1, PREG_SPLIT_NO_EMPTY ) ?: [];
        $orderedTerms = [ $db->anyString() ];
        foreach ( $terms as $term ) {
            $pattern = $db->buildLike( $db->anyString(), $term, $db->anyString() );
            $query->andWhere( $db->makeList( [ "label $pattern", "entity_key $pattern" ], IDatabase::LIST_OR ) );
            $orderedTerms[] = $term;
            $orderedTerms[] = $db->anyString();
        }
        $sortLabel = 'label';
        if ( $kind === 'npc' ) {
            $groupExpr = NpcVariants::groupExpression( $db );
            $groupMatches = ( clone $query )->andWhere( "($groupExpr) IS NOT NULL" )
                ->caller( __METHOD__ )->fetchResultSet();
            $groups = [];
            foreach ( $groupMatches as $row ) {
                $group = NpcVariants::group( $row->entity_key, $row->label, $row->source_path, $row->slayer );
                $groups[CatalogShard::forKey( $row->entity_key )][$group][] = $row->entity_key;
            }
            foreach ( $groups as $shardGroups ) {
                foreach ( $shardGroups as $keys ) {
                    natsort( $keys );
                    foreach ( array_slice( $keys, 1 ) as $duplicate ) {
                        $query->andWhere( $db->expr( 'entity_key', '!=', $duplicate ) );
                    }
                }
            }
            $random = $db->addQuotes( '(?i)' . self::NPC_RANDOM_NAME );
            $prefix = $db->addQuotes( '(?i)' . self::NPC_LEADING_PREFIX );
            $label = "TRIM(REGEXP_REPLACE(label, $random, ' '))";
            $sortLabel = "COALESCE(($groupExpr), NULLIF(REGEXP_REPLACE($label, $prefix, ''), ''), label)";
        }
        $order = [ $sortLabel, 'entity_key' ];
        if ( $kind === 'npc' && count( $terms ) > 1 ) {
            $phrase = $db->buildLike( ...$orderedTerms );
            array_unshift( $order, "CASE WHEN label $phrase THEN 0 ELSE 1 END" );
        }
        return $query->orderBy( $order );
    }

    public static function npcLabel( string $label ): string {
        $clean = trim( preg_replace( '/' . self::NPC_RANDOM_NAME . '/iu', ' ', $label ) ?? $label );
        $clean = preg_replace( '/' . self::NPC_LEADING_PREFIX . '/iu', '', $clean ) ?? $clean;
        return $clean === '' ? $label : $clean;
    }

    public static function encode( array $record ): string {
        return rtrim( strtr( base64_encode( json_encode( $record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE ) ),
            '+/', '-_' ), '=' );
    }

    public static function decode( string $payload ): ?array {
        if ( strlen( $payload ) > 60000 || !preg_match( '/^[A-Za-z0-9_-]+$/D', $payload ) ) {
            return null;
        }
        $record = json_decode( base64_decode( strtr( $payload, '-_', '+/' ), true ), true );
        return is_array( $record ) ? $record : null;
    }

    public static function validate( array $record ): string {
        $kind = $record['kind'] ?? '';
        if ( !is_string( $kind ) || !isset( self::TYPES[$kind] ) ||
            !is_string( $record['key'] ?? null ) || !self::validKey( $record['key'] ) ||
            !is_string( $record['label'] ?? null ) || $record['label'] === '' ||
            strlen( $record['label'] ) > 300 || !is_string( $record['source'] ?? null ) ||
            strlen( $record['source'] ) > 300 || !is_array( $record['data'] ?? null ) ||
            !is_bool( $record['active'] ?? null ) ||
            !is_string( $record['commit'] ?? null ) || !preg_match( '/^[a-f0-9]{40}$/D', $record['commit'] ) ||
            !is_string( $record['hash'] ?? null ) || !preg_match( '/^[a-f0-9]{64}$/D', $record['hash'] )
        ) {
            return 'invalid record metadata';
        }
        foreach ( self::TYPES[$kind][3] as $property => $type ) {
            $value = $record[$property] ?? null;
            if ( $value !== null && ( $type === 'Integer' ? !is_int( $value ) :
                ( !is_string( $value ) || strlen( $value ) > 300 ) ) ) {
                return 'invalid ' . $property;
            }
        }
        if ( strlen( self::encode( $record ) ) > 58000 ) {
            return 'record too large';
        }
        return '';
    }

    public static function cargoFields( array $record ): array {
        $fields = [
            'entity_key' => $record['key'], 'label' => $record['label'],
            'source_path' => $record['source'], 'source_commit' => $record['commit'],
            'record_hash' => $record['hash'], 'is_active' => $record['active'] ? '1' : '0',
            'detail' => json_encode( $record['data'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES )
        ];
        foreach ( self::TYPES[$record['kind']][3] as $field => $type ) {
            if ( isset( $record[$field] ) ) {
                if ( $type === 'Integer' && ( $record[$field] > 2147483647 || $record[$field] < -2147483648 ) ) {
                    // Cargo's SQL Integer is signed. The hexadecimal entity key preserves the full POL objtype.
                    continue;
                }
                $fields[$field] = (string)$record[$field];
            }
        }
        return $fields;
    }
}
