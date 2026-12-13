<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Html\Html;
use MediaWiki\Title\Title;

final class ClassSkillProfiles {
    public const CLIENT_PLACEHOLDERS = [ 49, 50, 51, 52, 53, 54, 55, 56 ];
    // Both shards use these SKILLID_* aliases in scripts/include/classes.inc.
    private const CLASS_ALIASES = [ 'EVALINT' => 16, 'FORENSICS' => 19, 'TAMING' => 35, 'TASTEID' => 36 ];
    private const SKILL_NAMES = [
        3 => 'Item Identification', 5 => 'Parrying', 8 => 'Bowcraft and Fletching', 41 => 'Mace Fighting',
    ];
    private const RECIPE_SKILLS = [
        0 => 'alchemy', 7 => 'blacksmithy', 8 => 'bowcraft', 11 => 'carpentry',
        13 => 'cooking', 23 => 'inscription', 34 => 'tailoring', 37 => 'tinkering',
    ];
    private const LEGACY_SKILLS = [
        'Alchemy' => 0, 'Anatomy' => 1, 'Animal Lore' => 2, 'Item Identification' => 3,
        'Arms Lore' => 4, 'Parrying' => 5, 'Begging' => 6, 'Blacksmithy' => 7,
        'Bowcraft & Fletching' => 8, 'Bowcraft and Fletching' => 8, 'Peacemaking' => 9,
        'Camping' => 10, 'Carpentry' => 11, 'Cartography' => 12, 'Cooking' => 13,
        'Detecting Hidden' => 14, 'Discordance' => 15, 'Enticement' => 15,
        'Evaluating Intelligence' => 16, 'Healing' => 17, 'Fishing' => 18, 'Forensic Evaluation' => 19,
        'Herding' => 20, 'Hiding' => 21, 'Provocation' => 22, 'Inscription' => 23,
        'Lockpicking' => 24, 'Magery' => 25, 'Magic Resistance' => 26, 'Resisting Spells' => 26,
        'Tactics' => 27, 'Snooping' => 28, 'Musicianship' => 29, 'Poisoning' => 30, 'Archery' => 31,
        'Spirit Speak' => 32, 'Stealing' => 33, 'Tailoring' => 34, 'Animal Taming' => 35,
        'Taste Identification' => 36, 'Tinkering' => 37, 'Tracking' => 38, 'Veterinary' => 39,
        'Swordsmanship' => 40, 'Mace Fighting' => 41, 'Fencing' => 42, 'Wrestling' => 43,
        'Lumberjacking' => 44, 'Mining' => 45, 'Meditation' => 46, 'Stealth' => 47,
        'Remove Trap' => 48, 'Throwing' => 57,
    ];
    private const BARD_FIELDS = [ 9 => 'peacemake', 15 => 'entice', 22 => 'provoke' ];
    private const WEAPON_ATTRIBUTES = [
        31 => 'archery', 40 => 'swords', 41 => 'mace', 42 => 'fencing', 43 => 'wrestling', 57 => 'throwing',
    ];

    public static function label( string $kind, object $row ): string {
        return Catalog::displayName( ( $kind === 'skill' ? self::SKILL_NAMES[(int)$row->skill_id] ?? null : null ) ??
            preg_replace( '/(?<=[a-z])(?=[A-Z])/', ' ', $row->label ) );
    }

    public static function searchSkillId( string $name ): ?int {
        $needle = self::key( $name );
        foreach ( self::LEGACY_SKILLS as $label => $id ) {
            if ( self::key( $label ) === $needle ) {
                return $id;
            }
        }
        return null;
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

    private static function link( string $kind, string $key, string $label, string $fragment = '' ): string {
        return Html::element( 'a', [ 'href' => Catalog::publicTitle( $kind, $key )->getLocalURL() . $fragment ],
            Catalog::displayName( $label ) );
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
        if ( isset( self::LEGACY_SKILLS[$name] ) ) {
            $links = '';
            foreach ( [ CatalogShard::OMEGA25, CatalogShard::PRIMARY ] as $shard ) {
                $skill = self::skillIndex( $shard )[self::LEGACY_SKILLS[$name]] ?? null;
                if ( $skill !== null ) {
                    $links .= Html::rawElement( 'li', [],
                        self::link( 'skill', $skill->entity_key, CatalogShard::LABELS[$shard] ) );
                }
            }
            if ( $links !== '' ) {
                $body = Html::element( 'h2', [], 'Current skill requirements by shard' ) .
                    Html::rawElement( 'ul', [ 'class' => 'zho-catalog-npc-grid', 'role' => 'list' ], $links );
            }
        }
        return $body === '' ? '' : Html::rawElement( 'section', [ 'class' => 'zho-pol-record' ], $body );
    }

    private static function classGuide( object $row ): string {
        $name = CatalogShard::rawKey( $row->entity_key );
        $primary = CatalogShard::forKey( $row->entity_key ) === CatalogShard::PRIMARY;
        $guide = self::classGuideDetails( $name, $primary );
        if ( $guide === null ) {
            return '';
        }
        [ $role, $perks, $shortcuts, $bonuses ] = $guide;
        $powerplayer = $name === 'powerplayer';
        $skillCount = $powerplayer ? ( $primary ? 50 : 49 ) : 8;
        $skills = self::classSkills( $row );
        if ( count( $skills ) !== $skillCount ) {
            return '';
        }
        $links = '';
        foreach ( $shortcuts as $id => [ $label, $fragment ] ) {
            if ( isset( $skills[$id] ) ) {
                $links .= Html::rawElement( 'li', [], self::link( 'skill', $skills[$id]->entity_key, $label, $fragment ) );
            }
        }
        $summary = Html::element( 'h2', [], 'At a glance' ) . Html::element( 'p', [], $role ) .
            Html::element( 'p', [], $perks ) .
            ( $links === '' ? '' : Html::rawElement( 'ul', [ 'class' => 'zho-catalog-npc-grid' ], $links ) );

        $criteria = $powerplayer ?
            "Powerplayer levels use the combined effective points across all $skillCount listed skills." :
            'Reach both the combined effective skill points and the minimum share shown for your eight class skills. ' .
                'The game rounds the required share down to whole skill points.';
        $criteria .= match ( true ) {
            $name === 'ranger' => ' Forensic Evaluation is excluded from the Ranger share calculation.',
            $primary && $name === 'crafter' => ' Magery and Musicianship are excluded from the Crafter share calculation.',
            $primary && $name === 'thief' => ' Detecting Hidden and Snooping are excluded from the Thief share calculation.',
            default => '',
        };
        $headings = $powerplayer ? [ 'Level', 'Average skill', 'Combined skill points', 'All-skill gain' ] :
            [ 'Level', 'Average class skill', 'Combined class skill points', 'Share of counted skills', 'Class skill gain' ];
        array_push( $headings, ...array_keys( $bonuses ) );
        $levels = [];
        for ( $level = 1; $level <= 6; $level++ ) {
            $average = 75 + 15 * ( $level - 1 );
            $cells = [ (string)$level, (string)$average, (string)( $skillCount * $average ) ];
            if ( $powerplayer ) {
                $cells[] = '×' . ( 1 + .1 * ( $level - 1 ) );
            } else {
                $cells[] = ( 60 + 8 * ( $level - 1 ) ) . '%';
                $cells[] = '×' . ( 1 + .25 * $level );
            }
            foreach ( $bonuses as $value ) {
                $cells[] = $value( $level );
            }
            $levels[] = $cells;
        }
        $training = $powerplayer ? 'The Powerplayer gain multiplier applies to every skill.' :
            'The class skill gain multiplier applies when this class provides the highest applicable specialization.';
        return $summary . Html::element( 'h2', [], 'Progression' ) .
            Html::element( 'p', [], $criteria ) . self::table( 'Requirements and bonuses by level', $headings, $levels ) .
            Html::element( 'p', [], $training );
    }

    private static function classGuideDetails( string $name, bool $primary ): ?array {
        $multiplier = static fn ( int $level ): string => '×' . ( 1 + .25 * $level );
        $stamina = static fn ( int $level ): string => (string)( 10 + 5 * $level );
        $meleeReduction = static fn ( int $level ): string => ( 5 * $level ) . '%';
        $bardTables = [
            22 => [ 'Provocation creature difficulties', '#creature-difficulties' ],
            9 => [ 'Peacemaking creature difficulties', '#creature-difficulties' ],
        ];
        return match ( $name ) {
            'bard' => [
                'Control crowds with Peacemaking, turn creatures against each other with Provocation, and support allies with archaic verses.',
                'Level 1 unlocks the ability to perform archaic verses. Higher Bard levels widen Peacemaking’s area and restore more stamina while playing.',
                $bardTables,
                [ 'Peacemaking area multiplier' => $multiplier, 'Stamina per recovery tick' => $stamina ],
            ],
            'bladesinger' => [
                'Fight in melee and control groups of creatures with barding skills.',
                'Bladesinger levels reduce incoming creature melee damage and restore more stamina while playing an instrument.',
                $bardTables,
                [ 'Creature melee damage reduction' => $meleeReduction, 'Stamina per recovery tick' => $stamina ],
            ],
            'crafter' => [
                'Gather materials and use them to make equipment, tools, and supplies.',
                'Crafter levels improve the Blacksmithy roll for melting down equipment and increase the calculated ingot return, up to the salvage limit.',
                [ 7 => [ 'Blacksmithy recipes', '' ], 45 => [ 'Mining materials', '' ] ],
                [ 'Smelting ingot return multiplier before cap' => $multiplier ],
            ],
            'mage' => [
                'Specialize in spellcasting, with Alchemy and Inscription for supplies and scrolls.',
                'Mage levels increase effects such as healing and field duration through magical efficiency. They also raise astral weapon damage against creatures.',
                [ 25 => [ 'Magery spells and requirements', '' ], 0 => [ 'Alchemy potions and requirements', '' ] ],
                [ 'Magical efficiency multiplier' => $multiplier, 'Astral damage multiplier against creatures' => $multiplier ],
            ],
            'mysticarcher' => [
                'Combine Archery with Magery. Evaluating Intelligence also contributes to bow damage.',
                'Mystic Archer levels boost magical efficiency. ' . ( $primary ?
                    'The long-range Archery damage penalty starts beyond 10 tiles plus one tile per Mystic Archer level.' :
                    'The long-range Archery damage penalty starts beyond 14 tiles at every Mystic Archer level on this shard.' ),
                [ 31 => [ 'Archery weapon requirements', '' ], 25 => [ 'Magery spells and requirements', '' ] ],
                [ 'Magical efficiency multiplier' => $multiplier ] + ( $primary ?
                    [ 'Long-range penalty starts beyond' => static fn ( int $level ): string => ( 10 + $level ) . ' tiles' ] : [] ),
            ],
            'paladin' => [
                'Use melee weapons, Parrying, and Magery to hold the front line.',
                'Paladin levels reduce melee damage from creatures and other players. The reduction against players starts at level 2.',
                [ 5 => [ 'Parrying shield requirements', '' ], 25 => [ 'Magery spells and requirements', '' ] ],
                [
                    'Creature melee damage reduction' => $meleeReduction,
                    'Player melee damage reduction' => static fn ( int $level ): string => ( 5 * ( $level - 1 ) ) . '%',
                ],
            ],
            'powerplayer' => [
                'Train across combat, magic, crafting, and utility skills for a generalist build.',
                'The Powerplayer bonus starts at level 2 and increases training gains across all skills as you advance.',
                [ 35 => [ 'Tameable creatures by requirement', '#tameable-creatures' ], 25 => [ 'Magery spells and requirements', '' ] ],
                [],
            ],
            'ranger' => [
                'Tame and care for combat pets, track creatures, and fight with a bow.',
                'Ranger levels make taming and pet resurrection rolls easier and give successful pet bandages a chance to restore all lost health. ' .
                    ( $primary ?
                        'Each level also adds one tile before the long-range Archery damage penalty applies.' :
                        'The long-range Archery damage penalty starts beyond 14 tiles at every Ranger level on this shard.' ),
                [ 35 => [ 'Tameable creatures by requirement', '#tameable-creatures' ] ],
                [
                    'Taming and pet resurrection roll difficulty' => static fn ( int $level ): string => '−' . ( 2 * $level ),
                    'Full heal chance on successful pet bandage' => static fn ( int $level ): string => ( 3 * $level ) . '%',
                ] + ( $primary ?
                    [ 'Long-range penalty starts beyond' => static fn ( int $level ): string => ( 14 + $level ) . ' tiles' ] : [] ),
            ],
            'thief' => [
                'Sneak past enemies, pick locks, disarm traps, and steal.' . ( $primary ?
                    ' Throwing and Tactics are class skills on this shard.' : ' Detecting Hidden and Snooping are class skills on this shard.' ),
                'From level 1, Thieves can move 50% farther after a successful Stealth check, rounded down to whole steps.',
                [ 33 => [ 'Stealing creature difficulties', '#creature-difficulties' ] ] + ( $primary ?
                    [ 57 => [ 'Throwing weapon requirements', '' ] ] :
                    [ 28 => [ 'Snooping creature difficulties', '#creature-difficulties' ] ] ),
                [ 'Stealth steps multiplier' => static fn (): string => '×1.5' ],
            ],
            'warrior' => [
                'Specialize in melee weapons, Parrying, and bandage healing.',
                'Warrior levels reduce incoming creature melee damage and increase health restored by successful Healing bandages.',
                [ 5 => [ 'Parrying shield requirements', '' ], 17 => [ 'Healing requirements', '' ] ],
                [
                    'Creature melee damage reduction' => static fn ( int $level ): string => ( 10 * $level ) . '%',
                    'Bandage healing multiplier' => $multiplier,
                ],
            ],
            default => null,
        };
    }

    private static function table( string $caption, array $headings, array $rows, ?string $id = null ): string {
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
        return Html::rawElement( 'div', [ 'class' => 'zho-skill-table-wrap', 'id' => $id ],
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
            $previous = $eligible[$key] ?? null;
            if ( !$previous || strnatcasecmp( $entry[2], $previous[2] ) < 0 ) {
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
            self::table( 'Tameable creatures', [ 'Creature', 'Minimum Animal Taming', 'Food' ], $rows, 'tameable-creatures' );
    }

    private static function creatureDifficultyTable( string $shard, int $id ): string {
        $herding = $id === 20;
        $theft = $id === 28 || $id === 33;
        $field = $shard === CatalogShard::OMEGA25 ? 'provoke' : ( self::BARD_FIELDS[$id] ?? '' );
        $npcs = Catalog::search( 'npc', '', $shard, [ ...NpcVariants::IDENTITY_FIELDS, 'detail' ] )
            ->caller( __METHOD__ )->fetchResultSet();
        $eligible = [];
        foreach ( $npcs as $npc ) {
            // Omit the numbered Armor and Weapon Wyrms from the player Provocation reference.
            if ( $id === 22 &&
                preg_match( '#^core/wyrm(?:9|10|11)(?:armor|weapon)$#D', CatalogShard::rawKey( $npc->entity_key ) )
            ) {
                continue;
            }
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
            self::table( 'Creature difficulties', [ 'Creature', 'Base difficulty' ], $rows, 'creature-difficulties' );
    }

    private static function equipmentTable( string $shard, int $id ): string {
        $shields = $id === 5;
        $items = Catalog::search( 'item', '', $shard, [ 'entity_key', 'label', 'armor', 'detail' ] )
            ->andWhere( [ 'item_class' => $shields ? 'armor' : 'weapon' ] )
            ->caller( __METHOD__ )->fetchResultSet();
        $rows = [];
        foreach ( $items as $item ) {
            $detail = json_decode( $item->detail ?? '', true ) ?? [];
            $props = array_change_key_case( array_column( $detail['properties'] ?? [], 1, 0 ) );
            if ( $shields ? !str_contains( strtolower( $props['name'] ?? '' ), 'shield' ) :
                self::key( $props['attribute'] ?? $props['attackattribute'] ?? $props['skill'] ?? '' ) !==
                    self::WEAPON_ATTRIBUTES[$id]
            ) {
                continue;
            }
            if ( !$shields ) {
                $cprops = array_change_key_case( array_column( $detail['cprops'] ?? [], 1, 0 ) );
                // This equip script rejects players if the weapon has the noloot property.
                $restricted = strtolower( $props['equipscript'] ?? '' ) === '::skilladvancerequip' &&
                    in_array( $cprops['noloot'] ?? '', [ 'i1', '1' ], true );
                $unarmed = CatalogShard::rawKey( $item->entity_key ) === '0x1f020' &&
                    ( $props['saveonexit'] ?? null ) === '0' && ( $props['graphic'] ?? null ) === '1';
                if ( $restricted || $unarmed ) {
                    continue;
                }
            }
            $row = [ self::link( 'item', $item->entity_key, $item->label ) ];
            if ( $shields ) {
                $row[] = htmlspecialchars( (string)( $item->armor ?? '—' ) );
            } else {
                $row[] = htmlspecialchars( $props['damage'] ?? '—' );
                $row[] = htmlspecialchars( $props['speed'] ?? '—' );
                $row[] = htmlspecialchars( $props['maxrange'] ?? '—' );
                $row[] = htmlspecialchars( !isset( $props['blockscastingifinhand'] ) ? '—' :
                    ( (int)$props['blockscastingifinhand'] !== 0 ? 'Yes' : 'No' ) );
            }
            $rows[] = $row;
        }
        return $rows ? self::table(
            $shields ? 'Shields' : 'Weapons',
            $shields ? [ 'Shield', 'Base armor' ] :
                [ 'Weapon', 'Base damage', 'Speed', 'Max range', 'Blocks casting' ], $rows
        ) : '';
    }

    private static function harvestTable( string $shard, int $id, array $materials ): string {
        $mining = $id === 45;
        $source = $mining ? 'pkg/std/mining/itemdesc.cfg' : 'pkg/std/lumberjacking/itemdesc.cfg';
        $items = Catalog::search( 'item', '', $shard, [ 'entity_key', 'label', 'detail' ] )
            ->andWhere( [ 'source_path' => $source ] )->caller( __METHOD__ )->fetchResultSet();
        $entries = [];
        $craft = array_column( $materials, null, 0 );
        foreach ( $items as $item ) {
            $props = array_change_key_case( array_column( self::properties( $item ), 1, 0 ) );
            $harvest = $props['harvestdiff'] ?? null;
            $smelt = $mining ? ( $props['smeltdiff'] ?? null ) : null;
            $material = $craft[$item->entity_key] ?? null;
            if ( $harvest !== null || $smelt !== null || $material !== null ) {
                $entries[] = [ $item, $harvest, $smelt, $material ];
            }
        }
        usort( $entries, static fn ( array $a, array $b ) =>
            ( (int)( $a[1] ?? $a[2] ?? $a[3][2] ) <=> (int)( $b[1] ?? $b[2] ?? $b[3][2] ) ) ?:
            strnatcasecmp( $a[0]->label, $b[0]->label ) );
        $rows = [];
        foreach ( $entries as [ $item, $harvest, $smelt, $material ] ) {
            $row = [ self::link( 'item', $item->entity_key, PlayerItemCatalog::label( $item ) ),
                htmlspecialchars( $harvest ?? '—' ) ];
            if ( $mining ) {
                $row[] = htmlspecialchars( $smelt ?? '—' );
            } else {
                $row[] = htmlspecialchars( (string)( $material[2] ?? '—' ) );
                $row[] = htmlspecialchars( isset( $material[3] ) ? $material[3] . '×' : '—' );
            }
            $rows[] = $row;
        }
        return $rows ? self::table(
            $mining ? 'Ores' : 'Logs',
            $mining ? [ 'Ore', 'Harvest difficulty', 'Smelting difficulty' ] :
                [ 'Log', 'Harvest difficulty', 'Carpentry difficulty', 'Crafting quality' ],
            $rows, $mining ? 'ores' : 'logs'
        ) : '';
    }

    private static function hideTable( array $materials ): string {
        $rows = [];
        foreach ( $materials as [ $key, $label, $difficulty, $quality, $properties ] ) {
            if ( CatalogShard::rawKey( $key ) === '0x1765' ) {
                continue;
            }
            $label = $label ?: 'Leather';
            $bonuses = [];
            foreach ( $properties as [ $property, $value ] ) {
                $name = preg_replace( '/(?<=[a-z])(?=[A-Z])/', ' ', $property );
                $bonuses[] = Catalog::displayName( $name ) . ' ' . $value;
            }
            $rows[] = [ self::link( 'item', $key, $label ), (string)$difficulty,
                htmlspecialchars( $quality . '×' ), htmlspecialchars( implode( ', ', $bonuses ) ?: '—' ) ];
        }
        return $rows ? self::table( 'Hide materials',
            [ 'Hide', 'Tailoring difficulty', 'Crafting quality', 'Properties on crafted gear' ], $rows ) : '';
    }

    private static function sourceTable( object $skill, int $id ): string {
        $detail = json_decode( $skill->detail ?? '', true ) ?? [];
        $rows = [];
        if ( $id === 25 ) {
            foreach ( $detail['spells'] ?? [] as $spell ) {
                [ , $name, $circle, $difficulty, $mana, $reagents ] = $spell;
                $rows[] = array_map( static fn ( $value ) => htmlspecialchars( (string)( $value ?? '—' ) ),
                    [ $name, $circle, $difficulty, $mana, $reagents, $spell[6] ?? null ] );
            }
            return $rows ? self::table( 'Magery spells',
                [ 'Spell', 'Circle', 'Casting difficulty', 'Base mana', 'Reagents', 'Words of power' ], $rows ) : '';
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

    private static function additionalRequirements( object $skill ): string {
        $detail = json_decode( $skill->detail ?? '', true ) ?? [];
        $profile = $detail['requirements'] ?? [];
        $body = !empty( $profile['review_pending'] ) || !empty( $detail['structured_review_pending'] ) ?
            Html::element( 'p', [], 'Some requirements are being reviewed after a game update.' ) : '';
        foreach ( $profile['tables'] ?? [] as [ $caption, $headings, $rows ] ) {
            $body .= self::table( $caption, $headings, array_map( static fn ( array $cells ) =>
                array_map( static fn ( $cell ) => htmlspecialchars( (string)$cell ), $cells ), $rows ) );
        }
        $potions = $detail['potions'] ?? [];
        if ( $potions ) {
            $alchemy = (int)$skill->skill_id === 0;
            $rows = [];
            foreach ( $potions as [ $name, $skill, $amount, $reagents ] ) {
                $row = [ htmlspecialchars( $name ), (string)$skill, (string)$amount ];
                if ( $alchemy ) {
                    $row[] = htmlspecialchars( $reagents ?: '—' );
                }
                $rows[] = $row;
            }
            $body .= self::table( $alchemy ? 'Potion recipes' : 'Toxin Flask recipes',
                $alchemy ? [ 'Potion', 'Roll difficulty', 'Base quantity', 'Reagent' ] :
                    [ 'Potion', 'Configured skill', 'Base reagent quantity' ], $rows );
        }
        return $body;
    }

    private static function recipeTable( string $shard, string $profession ): string {
        $cooking = $profession === 'cooking';
        $matches = Catalog::search( 'recipe', '', $shard, [ 'entity_key', 'label', 'skill_min', 'detail' ] )
            ->andWhere( [ 'profession' => $profession ] )->caller( __METHOD__ )->fetchResultSet();
        $recipes = iterator_to_array( $matches, false );
        if ( !$recipes ) {
            return '';
        }
        $ingredients = [];
        $materialKeys = [];
        $keys = array_column( $recipes, 'entity_key' );
        foreach ( array_chunk( $keys, 250 ) as $chunk ) {
            $matches = Catalog::query( 'ingredient', [ 'parent_key' => $chunk, 'is_active' => 1 ],
                [ 'parent_key', 'label', 'amount', 'detail' ] )->orderBy( 'ordinal' )
                ->caller( __METHOD__ )->fetchResultSet();
            foreach ( $matches as $ingredient ) {
                $itemKey = json_decode( $ingredient->detail ?? '', true )['item_key'] ?? '';
                $ingredients[$ingredient->parent_key][] = [ $itemKey, $ingredient->amount, $ingredient->label ];
                $materialKeys[] = $itemKey;
            }
        }
        $links = PlayerItemCatalog::linkedItems( $materialKeys, $shard );
        usort( $recipes, static fn ( object $a, object $b ) =>
            ( ( $a->skill_min ?? PHP_INT_MAX ) <=> ( $b->skill_min ?? PHP_INT_MAX ) ) ?:
            strnatcasecmp( $a->label, $b->label )
        );
        $rows = [];
        foreach ( $recipes as $recipe ) {
            $props = $cooking ? array_change_key_case( array_column( self::properties( $recipe ), 1, 0 ) ) : [];
            $materials = isset( $props['ingredient_list'] ) ? htmlspecialchars( $props['ingredient_list'] ) :
                implode( ', ', array_map( static fn ( array $ingredient ) =>
                    ( $ingredient[1] === null ? '' : (int)$ingredient[1] . ' × ' ) .
                    ( $links[$ingredient[0]] ?? PlayerItemCatalog::materialLink( $ingredient[2], $shard ) ),
                    $ingredients[$recipe->entity_key] ?? []
                ) );
            $row = [ self::link( 'recipe', $recipe->entity_key, $recipe->label ),
                (string)( $recipe->skill_min ?? '—' ), $materials ?: '—' ];
            if ( $cooking ) {
                $methods = [ '0' => 'Mix', '1' => 'Open fire', '2' => 'Oven', '3' => 'Fire or oven' ];
                $row[] = $methods[$props['cooking_method'] ?? ''] ?? '—';
                $row[] = htmlspecialchars( $props['foodvalue'] ?? '—' );
            }
            $rows[] = $row;
        }
        $headings = [ 'Recipe', 'Configured skill', 'Ingredients' ];
        if ( $cooking ) {
            $headings = [ ...$headings, 'Preparation', 'Food value' ];
        }
        return self::table( 'Crafting recipes', $headings, $rows );
    }

    public static function render( string $kind, object $row ): string {
        if ( !(int)$row->is_active ) {
            $body = Html::element( 'p', [ 'class' => 'zho-pol-retired' ], 'Retired from the current source.' );
        } elseif ( $kind === 'class' ) {
            $body = self::classGuide( $row ) . Html::element( 'h2', [], 'Class skills' ) . self::classSkillList( $row );
        } else {
            $id = (int)$row->skill_id;
            $skillData = json_decode( $row->detail ?? '', true ) ?? [];
            if ( $skillData['client_placeholder'] ?? in_array( $id, self::CLIENT_PLACEHOLDERS, true ) ) {
                return Html::element( 'p', [], 'This skill is reserved by the game client and has no gameplay requirements.' );
            }
            $shard = CatalogShard::forKey( $row->entity_key );
            $body = match ( true ) {
                $id === 35 => self::tamingTable( $shard ),
                in_array( $id, [ 7, 11, 34 ], true ) => Html::rawElement( 'p', [],
                    CraftingPlanner::link( $shard, $id === 7 ? 'smithing' : self::RECIPE_SKILLS[$id] ) ) .
                    self::recipeTable( $shard, self::RECIPE_SKILLS[$id] ),
                in_array( $id, [ 20, 28, 33 ], true ) || isset( self::BARD_FIELDS[$id] ) =>
                    self::creatureDifficultyTable( $shard, $id ),
                $id === 5 || isset( self::WEAPON_ATTRIBUTES[$id] ) => self::equipmentTable( $shard, $id ),
                $id === 44 || $id === 45 => self::harvestTable( $shard, $id, $skillData['craft_materials'] ?? [] ),
                $id === 18 || $id === 25 => self::sourceTable( $row, $id ),
                isset( self::RECIPE_SKILLS[$id] ) => self::recipeTable( $shard, self::RECIPE_SKILLS[$id] ),
                default => '',
            };
            if ( $id === 34 ) {
                $body .= self::hideTable( $skillData['craft_materials'] ?? [] );
            }
            $body .= self::additionalRequirements( $row );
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
