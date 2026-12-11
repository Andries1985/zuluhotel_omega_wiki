<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Html\Html;
use MediaWiki\Title\Title;

final class ClassSkillProfiles {
    // Both shards use these SKILLID_* aliases in scripts/include/classes.inc.
    private const CLASS_ALIASES = [ 'EVALINT' => 16, 'FORENSICS' => 19, 'TAMING' => 35, 'TASTEID' => 36 ];
    private const SKILL_NAMES = [
        3 => 'Item Identification', 5 => 'Parrying', 8 => 'Bowcraft and Fletching', 41 => 'Mace Fighting',
    ];
    private const RECIPE_SKILLS = [
        0 => 'alchemy', 7 => 'blacksmithy', 8 => 'bowcraft', 11 => 'carpentry',
        13 => 'cooking', 23 => 'inscription', 34 => 'tailoring', 37 => 'tinkering',
    ];

    public static function label( string $kind, object $row ): string {
        return ( $kind === 'skill' ? self::SKILL_NAMES[(int)$row->skill_id] ?? null : null ) ??
            preg_replace( '/(?<=[a-z])(?=[A-Z])/', ' ', $row->label );
    }

    private static function key( string $name ): string {
        return strtolower( preg_replace( '/[^a-zA-Z0-9]/', '', $name ) );
    }

    private static function properties( object $row ): array {
        return json_decode( $row->detail ?? '', true )['properties'] ?? [];
    }

    private static function skillIndex( string $shard ): array {
        static $indices = [];
        if ( !isset( $indices[$shard] ) ) {
            $skills = Catalog::search( 'skill', '', $shard, [ 'entity_key', 'label', 'skill_id' ] )
                ->caller( __METHOD__ )->fetchResultSet();
            $index = [];
            foreach ( $skills as $skill ) {
                $index[(int)$skill->skill_id] = $index[self::key( $skill->label )] = $skill;
            }
            $indices[$shard] = $index;
        }
        return $indices[$shard];
    }

    private static function classSkills( object $class ): array {
        $index = self::skillIndex( CatalogShard::forKey( $class->entity_key ) );
        $skills = [];
        foreach ( self::properties( $class ) as [ $field, $name ] ) {
            if ( $field === 'Class skill' ) {
                $skill = $index[self::CLASS_ALIASES[$name] ?? self::key( $name )] ?? null;
                if ( $skill !== null ) {
                    $skills[(int)$skill->skill_id] = $skill;
                }
            }
        }
        return $skills;
    }

    private static function link( string $kind, string $key, string $label ): string {
        return Html::element( 'a', [ 'href' => Catalog::publicTitle( $kind, $key )->getLocalURL() ], $label );
    }

    private static function classSkillList( object $row ): string {
        $links = '';
        foreach ( self::classSkills( $row ) as $skill ) {
            $links .= Html::rawElement( 'li', [], self::link( 'skill', $skill->entity_key, self::label( 'skill', $skill ) ) );
        }
        return $links === '' ? Html::element( 'p', [], 'No skills are listed in the class definition.' ) :
            Html::rawElement( 'ul', [ 'class' => 'zho-catalog-npc-grid', 'role' => 'list' ], $links );
    }

    public static function legacyGuide( Title $title ): string {
        $name = $title->getText();
        $body = '';
        if ( str_ends_with( $name, ' Class' ) ) {
            $classKey = self::key( substr( $name, 0, -6 ) );
            foreach ( [ CatalogShard::OMEGA25 . '/', '' ] as $prefix ) {
                $row = Catalog::row( 'class', $prefix . $classKey );
                if ( $row && (int)$row->is_active ) {
                    $shard = CatalogShard::forKey( $row->entity_key );
                    $body .= Html::rawElement( 'h3', [],
                        self::link( 'class', $row->entity_key, CatalogShard::LABELS[$shard] ) ) . self::classSkillList( $row );
                }
            }
            if ( $body !== '' ) {
                $body = Html::element( 'h2', [], 'Class skills by shard' ) . $body;
            }
        } elseif ( $name === 'Animal Taming' ) {
            $links = '';
            foreach ( [ CatalogShard::OMEGA25, CatalogShard::PRIMARY ] as $shard ) {
                $skill = self::skillIndex( $shard )[35] ?? null;
                if ( $skill !== null ) {
                    $links .= Html::rawElement( 'li', [],
                        self::link( 'skill', $skill->entity_key, CatalogShard::LABELS[$shard] ) );
                }
            }
            if ( $links !== '' ) {
                $body = Html::element( 'h2', [], 'Current taming requirements by shard' ) .
                    Html::rawElement( 'ul', [ 'class' => 'zho-catalog-npc-grid', 'role' => 'list' ], $links );
            }
        }
        return $body === '' ? '' : Html::rawElement( 'section', [ 'class' => 'zho-pol-record' ], $body );
    }

    private static function table( string $caption, array $headings, array $rows ): string {
        $headers = '';
        foreach ( $headings as $heading ) {
            $headers .= Html::element( 'th', [ 'scope' => 'col' ], $heading );
        }
        $body = '';
        foreach ( $rows as $columns ) {
            $cells = '';
            foreach ( $columns as $html ) {
                $cells .= Html::rawElement( 'td', [], $html );
            }
            $body .= Html::rawElement( 'tr', [], $cells );
        }
        return Html::rawElement( 'div', [ 'class' => 'zho-skill-table-wrap' ],
            Html::rawElement( 'table', [ 'class' => 'wikitable zho-skill-table' ],
                Html::element( 'caption', [], $caption ) .
                Html::rawElement( 'thead', [], Html::rawElement( 'tr', [], $headers ) ) .
                Html::rawElement( 'tbody', [], $body ) ) );
    }

    private static function tamingTable( string $shard ): string {
        $npcs = Catalog::search( 'npc', '', $shard, [ ...NpcVariants::IDENTITY_FIELDS, 'detail' ] )
            ->caller( __METHOD__ )->fetchResultSet();
        $eligible = [];
        foreach ( $npcs as $npc ) {
            $detail = json_decode( $npc->detail ?? '', true ) ?? [];
            $properties = array_change_key_case( array_column( $detail['properties'] ?? [], 1, 0 ) );
            $cprops = array_change_key_case( array_column( $detail['cprops'] ?? [], 1, 0 ) );
            foreach ( [ 'superboss', 'diseased', 'untamable', 'notame' ] as $flag ) {
                if ( !in_array( $cprops[$flag] ?? '', [ '', 'i0', '0', 's' ], true ) ) {
                    continue 2;
                }
            }
            $override = (int)preg_replace( '/^i/', '', $cprops['tamableat'] ?? '' );
            $required = $override ?: (int)( $properties['tameskill'] ?? 0 );
            if ( $required <= 0 ) {
                continue;
            }
            $food = $properties['food'] ?? 'all';
            $group = NpcVariants::group( $npc->entity_key, $npc->label, $npc->source_path, $npc->slayer );
            $entry = [ $required, NpcVariants::listingLabel( $npc->entity_key, $npc->label ), $npc->entity_key, $food ];
            $key = json_encode( [ $group, $required, $food ], JSON_THROW_ON_ERROR );
            if ( !isset( $eligible[$key] ) || strnatcasecmp( $entry[2], $eligible[$key][2] ) < 0 ) {
                $eligible[$key] = $entry;
            }
        }
        usort( $eligible, static fn ( array $a, array $b ) =>
            ( $a[0] <=> $b[0] ) ?: strnatcasecmp( $a[1], $b[1] ) ?: strnatcasecmp( $a[2], $b[2] )
        );
        $rows = [];
        foreach ( $eligible as [ $required, $label, $key, $food ] ) {
            $food = [ 'veggie' => 'Vegetation', 'all' => 'Meat or vegetation' ][$food] ?? ucfirst( $food );
            $rows[] = [ self::link( 'npc', $key, $label ), (string)$required, htmlspecialchars( $food ) ];
        }
        return Html::element( 'p', [],
            'The configured requirement is the minimum effective Animal Taming skill needed to attempt the tame.' ) .
            self::table( 'Tameable creatures', [ 'Creature', 'Minimum Animal Taming', 'Food' ], $rows );
    }

    private static function recipeTable( string $shard, string $profession ): string {
        $matches = Catalog::search( 'recipe', '', $shard, [ 'entity_key', 'label', 'skill_min' ] )
            ->andWhere( [ 'profession' => $profession ] )->caller( __METHOD__ )->fetchResultSet();
        $recipes = iterator_to_array( $matches, false );
        if ( !$recipes ) {
            return '';
        }
        usort( $recipes, static fn ( object $a, object $b ) =>
            ( ( $a->skill_min ?? PHP_INT_MAX ) <=> ( $b->skill_min ?? PHP_INT_MAX ) ) ?:
            strnatcasecmp( $a->label, $b->label )
        );
        $rows = [];
        foreach ( $recipes as $recipe ) {
            $rows[] = [ self::link( 'recipe', $recipe->entity_key, $recipe->label ),
                (string)( $recipe->skill_min ?? 'Not specified' ) ];
        }
        return self::table( 'Crafting recipes', [ 'Recipe', 'Minimum skill' ], $rows );
    }

    public static function render( string $kind, object $row ): string {
        if ( !(int)$row->is_active ) {
            $body = Html::element( 'p', [ 'class' => 'zho-pol-retired' ], 'Retired from the current source.' );
        } elseif ( $kind === 'class' ) {
            $body = Html::element( 'h2', [], 'Class skills' ) . self::classSkillList( $row );
        } else {
            $id = (int)$row->skill_id;
            $shard = CatalogShard::forKey( $row->entity_key );
            $body = $id === 35 ? self::tamingTable( $shard ) :
                ( isset( self::RECIPE_SKILLS[$id] ) ? self::recipeTable( $shard, self::RECIPE_SKILLS[$id] ) : '' );
            $rows = [];
            $attributes = [ 'StrAdv' => 'Strength', 'DexAdv' => 'Dexterity', 'IntAdv' => 'Intelligence' ];
            foreach ( self::properties( $row ) as [ $field, $value ] ) {
                if ( isset( $attributes[$field] ) ) {
                    $rows[] = [ $attributes[$field], htmlspecialchars( $value ) ];
                }
            }
            if ( $rows ) {
                $body .= self::table( 'Stat advancement', [ 'Attribute', 'Configured advancement' ], $rows );
            }
            $classes = Catalog::search( 'class', '', $shard )->caller( __METHOD__ )->fetchResultSet();
            $classLinks = [];
            foreach ( $classes as $class ) {
                if ( isset( self::classSkills( $class )[$id] ) ) {
                    $classLinks[] = self::link( 'class', $class->entity_key, self::label( 'class', $class ) );
                }
            }
            $body .= self::table( 'Class skills', [ 'Classes featuring this skill' ],
                [ [ implode( ', ', $classLinks ) ?: 'No class lists this as a class skill.' ] ] );
        }
        return Html::rawElement( 'section', [ 'class' => 'zho-pol-record' ], $body );
    }
}
