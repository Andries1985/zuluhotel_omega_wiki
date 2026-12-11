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
    private const LEGACY_REQUIREMENTS = [
        'Animal Taming' => 35, 'Provocation' => 22, 'Peacemaking' => 9,
        'Discordance' => 15, 'Enticement' => 15, 'Herding' => 20,
        'Snooping' => 28, 'Stealing' => 33, 'Lumberjacking' => 44, 'Mining' => 45,
    ];
    private const BARD_FIELDS = [ 9 => 'peacemake', 15 => 'entice', 22 => 'provoke' ];
    private const WEAPON_ATTRIBUTES = [
        31 => 'archery', 40 => 'swords', 41 => 'mace', 42 => 'fencing',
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

    public static function categoryCards(): string {
        $body = '';
        foreach ( [ CatalogShard::OMEGA25, CatalogShard::PRIMARY ] as $shard ) {
            $classes = Catalog::search( 'class', '', $shard, [ 'entity_key', 'label' ] )
                ->caller( __METHOD__ )->fetchResultSet();
            $cards = '';
            foreach ( $classes as $row ) {
                $cards .= Html::rawElement( 'li', [],
                    self::link( 'class', $row->entity_key, self::label( 'class', $row ) ) );
            }
            if ( $cards !== '' ) {
                $body .= Html::element( 'h3', [], CatalogShard::LABELS[$shard] ) .
                    Html::rawElement( 'ul', [ 'class' => 'zho-catalog-npc-grid', 'role' => 'list' ], $cards );
            }
        }
        return $body === '' ? '' : Html::rawElement( 'section', [],
            Html::element( 'h2', [], 'Browse classes by shard' ) . $body );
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
        } elseif ( isset( self::LEGACY_REQUIREMENTS[$name] ) ) {
            $links = '';
            foreach ( [ CatalogShard::OMEGA25, CatalogShard::PRIMARY ] as $shard ) {
                $skill = self::skillIndex( $shard )[self::LEGACY_REQUIREMENTS[$name]] ?? null;
                if ( $skill !== null ) {
                    $links .= Html::rawElement( 'li', [],
                        self::link( 'skill', $skill->entity_key, CatalogShard::LABELS[$shard] ) );
                }
            }
            if ( $links !== '' ) {
                $body = Html::element( 'h2', [], 'Current creature requirements by shard' ) .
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

    private static function creatureDifficultyTable( string $shard, int $id ): string {
        $herding = $id === 20;
        $theft = $id === 28 || $id === 33;
        $field = $shard === CatalogShard::OMEGA25 ? 'provoke' : ( self::BARD_FIELDS[$id] ?? '' );
        $npcs = Catalog::search( 'npc', '', $shard, [ ...NpcVariants::IDENTITY_FIELDS, 'detail' ] )
            ->caller( __METHOD__ )->fetchResultSet();
        $eligible = [];
        foreach ( $npcs as $npc ) {
            $detail = json_decode( $npc->detail ?? '', true ) ?? [];
            $properties = array_change_key_case( array_column( $detail['properties'] ?? [], 1, 0 ) );
            $cprops = array_change_key_case( array_column( $detail['cprops'] ?? [], 1, 0 ) );
            if ( $herding ) {
                if ( !in_array( $cprops['untamable'] ?? '', [ '', 'i0', '0', 's' ], true ) ||
                    in_array( strtolower( $properties['script'] ?? '' ),
                        [ 'tamed', 'totem', 'noble', ':herding:herdedai' ], true )
                ) {
                    continue;
                }
                $difficulty = (int)preg_replace( '/^i/', '', $cprops['tamableat'] ?? '' ) ?:
                    (int)( $properties['tameskill'] ?? 0 );
                if ( $difficulty <= 0 ) {
                    continue;
                }
            } elseif ( $theft ) {
                $fields = $shard === CatalogShard::OMEGA25 ? $cprops : $properties;
                $snoop = (int)preg_replace( '/^i/', '', $fields['snoopme'] ?? '' );
                $difficulty = $id === 28 ? $snoop : (int)preg_replace( '/^i/', '', $fields['stealme'] ?? '' );
                if ( $snoop <= 0 || $difficulty <= 0 || strtolower( $properties['script'] ?? '' ) === 'tamed' ) {
                    continue;
                }
            } else {
                if ( strtolower( $properties['privs'] ?? '' ) === 'invul' ) {
                    continue;
                }
                $difficulty = min( 150, (int)( $properties[$field] ?? 0 ) ?: 100 );
            }
            $group = NpcVariants::group( $npc->entity_key, $npc->label, $npc->source_path, $npc->slayer );
            $key = json_encode( [ $group, $difficulty ], JSON_THROW_ON_ERROR );
            $entry = [ $difficulty, NpcVariants::listingLabel( $npc->entity_key, $npc->label ), $npc->entity_key ];
            if ( !isset( $eligible[$key] ) || strnatcasecmp( $entry[2], $eligible[$key][2] ) < 0 ) {
                $eligible[$key] = $entry;
            }
        }
        usort( $eligible, static fn ( array $a, array $b ) =>
            ( $a[0] <=> $b[0] ) ?: strnatcasecmp( $a[1], $b[1] ) ?: strnatcasecmp( $a[2], $b[2] ) );
        $rows = [];
        foreach ( $eligible as [ $difficulty, $label, $key ] ) {
            $rows[] = [ self::link( 'npc', $key, $label ), (string)$difficulty ];
        }
        $intro = match ( $id ) {
            20 => 'The herding roll uses each creature’s base taming difficulty. Already-tamed creatures and other targets can be ineligible in game.',
            22 => 'The difficulty applies to the first creature selected. The attempt checks Provocation and Musicianship. Individual creatures can have overrides.',
            9 => 'Peacemaking checks both Peacemaking and Musicianship. Individual creatures can have overrides.',
            15 => 'Enticement checks both Enticement and Musicianship. Range and the creature’s current state can affect the attempt.',
            28 => 'The table lists base Snooping difficulty. A creature’s in-game settings can change its difficulty or block snooping.',
            33 => 'The table lists configured Stealing difficulty for items generated by snooping these creatures. The item and the creature’s in-game settings can affect the attempt.',
        };
        return Html::element( 'p', [], $intro ) .
            self::table( 'Creature difficulties', [ 'Creature', 'Base difficulty' ], $rows );
    }

    private static function equipmentTable( string $shard, int $id ): string {
        $shields = $id === 5;
        $items = Catalog::search( 'item', '', $shard, [ 'entity_key', 'label', 'armor', 'detail' ] )
            ->andWhere( [ 'item_class' => $shields ? 'armor' : 'weapon' ] )
            ->caller( __METHOD__ )->fetchResultSet();
        $rows = [];
        foreach ( $items as $item ) {
            $props = array_change_key_case( array_column( self::properties( $item ), 1, 0 ) );
            if ( $shields ? !str_contains( strtolower( $props['name'] ?? '' ), 'shield' ) :
                self::key( $props['attribute'] ?? $props['attackattribute'] ?? $props['skill'] ?? '' ) !==
                    self::WEAPON_ATTRIBUTES[$id]
            ) {
                continue;
            }
            $row = [ self::link( 'item', $item->entity_key, $item->label ) ];
            if ( $shields ) {
                $row[] = htmlspecialchars( (string)( $item->armor ?? '—' ) );
            } else {
                $row[] = htmlspecialchars( $props['damage'] ?? '—' );
                $row[] = htmlspecialchars( $props['speed'] ?? '—' );
            }
            $rows[] = $row;
        }
        return $rows ? self::table(
            $shields ? 'Shields' : 'Weapons',
            $shields ? [ 'Shield', 'Base armor' ] : [ 'Weapon', 'Base damage', 'Speed' ], $rows
        ) : '';
    }

    private static function harvestTable( string $shard, int $id ): string {
        $mining = $id === 45;
        $source = $mining ? 'pkg/std/mining/itemdesc.cfg' : 'pkg/std/lumberjacking/itemdesc.cfg';
        $items = Catalog::search( 'item', '', $shard, [ 'entity_key', 'label', 'detail' ] )
            ->andWhere( [ 'source_path' => $source ] )->caller( __METHOD__ )->fetchResultSet();
        $entries = [];
        foreach ( $items as $item ) {
            $props = array_change_key_case( array_column( self::properties( $item ), 1, 0 ) );
            $harvest = $props['harvestdiff'] ?? null;
            $smelt = $mining ? ( $props['smeltdiff'] ?? null ) : null;
            if ( $harvest !== null || $smelt !== null ) {
                $entries[] = [ $item, $harvest, $smelt ];
            }
        }
        usort( $entries, static fn ( array $a, array $b ) =>
            ( (int)( $a[1] ?? $a[2] ) <=> (int)( $b[1] ?? $b[2] ) ) ?:
            strnatcasecmp( $a[0]->label, $b[0]->label ) );
        $rows = [];
        foreach ( $entries as [ $item, $harvest, $smelt ] ) {
            $row = [ self::link( 'item', $item->entity_key, $item->label ), htmlspecialchars( $harvest ?? '—' ) ];
            if ( $mining ) {
                $row[] = htmlspecialchars( $smelt ?? '—' );
            }
            $rows[] = $row;
        }
        return $rows ? self::table(
            $mining ? 'Ores' : 'Logs',
            $mining ? [ 'Ore', 'Harvest difficulty', 'Smelting difficulty' ] : [ 'Log', 'Harvest difficulty' ],
            $rows
        ) : '';
    }

    private static function sourceTable( object $skill, int $id ): string {
        $detail = json_decode( $skill->detail ?? '', true ) ?? [];
        $rows = [];
        if ( $id === 25 ) {
            foreach ( $detail['spells'] ?? [] as [ , $name, $circle, $difficulty, $mana, $reagents ] ) {
                $rows[] = array_map( static fn ( $value ) => htmlspecialchars( (string)( $value ?? '—' ) ),
                    [ $name, $circle, $difficulty, $mana, $reagents ] );
            }
            return $rows ? self::table( 'Magery spells',
                [ 'Spell', 'Circle', 'Casting difficulty', 'Base mana', 'Reagents' ], $rows ) : '';
        }
        if ( !empty( $detail['fishing_bands'] ) ) {
            foreach ( $detail['fishing_bands'] as [ $catch, $low, $high ] ) {
                $rows[] = [ htmlspecialchars( $catch ), $high === null ? "$low+" : "{$low}–{$high}" ];
            }
            return Html::element( 'p', [], 'The game rolls from 1 to your effective Fishing skill to choose a catch tier.' ) .
                self::table( 'Fishing roll outcomes', [ 'Catch tier', 'Roll' ], $rows );
        }
        $catches = $detail['catches'] ?? [];
        usort( $catches, static fn ( array $a, array $b ) =>
            ( ( $a[5] ?? 0 ) <=> ( $b[5] ?? 0 ) ) ?: strnatcasecmp( $a[0], $b[0] ) );
        foreach ( $catches as [ $name, $key, $tier, $location, $realm, $minimum ] ) {
            $rows[] = [ $key !== '' ? self::link( 'item', $key, $name ) : htmlspecialchars( $name ),
                htmlspecialchars( $tier ), htmlspecialchars( $location ?: 'Any' ), htmlspecialchars( $realm ?: 'Any' ),
                (string)( $minimum ?? '—' ) ];
        }
        return $rows ? self::table( 'Fish by catch tier',
            [ 'Fish', 'Tier', 'Location', 'Realm', 'Minimum Fishing' ], $rows ) : '';
    }

    private static function recipeTable( string $shard, string $profession ): string {
        $matches = Catalog::search( 'recipe', '', $shard, [ 'entity_key', 'label', 'skill_min' ] )
            ->andWhere( [ 'profession' => $profession ] )->caller( __METHOD__ )->fetchResultSet();
        $recipes = iterator_to_array( $matches, false );
        if ( !$recipes ) {
            return '';
        }
        $ingredients = [];
        $keys = array_column( $recipes, 'entity_key' );
        foreach ( array_chunk( $keys, 250 ) as $chunk ) {
            $matches = Catalog::query( 'ingredient', [ 'parent_key' => $chunk, 'is_active' => 1 ],
                [ 'parent_key', 'label', 'amount' ] )->orderBy( 'ordinal' )->caller( __METHOD__ )->fetchResultSet();
            foreach ( $matches as $ingredient ) {
                $ingredients[$ingredient->parent_key][] =
                    ( $ingredient->amount === null ? '' : $ingredient->amount . ' × ' ) . $ingredient->label;
            }
        }
        usort( $recipes, static fn ( object $a, object $b ) =>
            ( ( $a->skill_min ?? PHP_INT_MAX ) <=> ( $b->skill_min ?? PHP_INT_MAX ) ) ?:
            strnatcasecmp( $a->label, $b->label )
        );
        $rows = [];
        foreach ( $recipes as $recipe ) {
            $rows[] = [ self::link( 'recipe', $recipe->entity_key, $recipe->label ),
                (string)( $recipe->skill_min ?? '—' ),
                htmlspecialchars( implode( ', ', $ingredients[$recipe->entity_key] ?? [] ) ?: '—' ) ];
        }
        return self::table( 'Crafting recipes', [ 'Recipe', 'Minimum skill', 'Configured materials' ], $rows );
    }

    public static function render( string $kind, object $row ): string {
        if ( !(int)$row->is_active ) {
            $body = Html::element( 'p', [ 'class' => 'zho-pol-retired' ], 'Retired from the current source.' );
        } elseif ( $kind === 'class' ) {
            $body = Html::element( 'h2', [], 'Class skills' ) . self::classSkillList( $row );
        } else {
            $id = (int)$row->skill_id;
            $shard = CatalogShard::forKey( $row->entity_key );
            $body = match ( true ) {
                $id === 35 => self::tamingTable( $shard ),
                in_array( $id, [ 20, 28, 33 ], true ) || isset( self::BARD_FIELDS[$id] ) =>
                    self::creatureDifficultyTable( $shard, $id ),
                $id === 5 || isset( self::WEAPON_ATTRIBUTES[$id] ) => self::equipmentTable( $shard, $id ),
                $id === 44 || $id === 45 => self::harvestTable( $shard, $id ),
                $id === 18 || $id === 25 => self::sourceTable( $row, $id ),
                isset( self::RECIPE_SKILLS[$id] ) => self::recipeTable( $shard, self::RECIPE_SKILLS[$id] ),
                default => '',
            };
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
