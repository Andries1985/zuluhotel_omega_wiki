<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Html\Html;

final class NpcCard {
    private const DEFAULT_REGEN_PER_MINUTE = 12;
    private const MAX_REGEN_PER_MINUTE = 300;
    private const SKILLS = [
        'Anatomy' => 'Anatomy', 'AnimalLore' => 'Animal Lore', 'AnimalTaming' => 'Animal Taming',
        'Archery' => 'Archery', 'ArmsLore' => 'Arms Lore', 'DetectingHidden' => 'Detecting Hidden',
        'EvaluatingIntelligence' => 'Evaluating Intelligence', 'Fencing' => 'Fencing', 'Healing' => 'Healing',
        'Hiding' => 'Hiding', 'MaceFighting' => 'Mace Fighting', 'Magery' => 'Magery',
        'MagicResistance' => 'Magic Resistance', 'Meditation' => 'Meditation', 'Musicianship' => 'Musicianship',
        'Parry' => 'Parrying', 'Peacemaking' => 'Peacemaking', 'Poisoning' => 'Poisoning',
        'Provocation' => 'Provocation', 'Stealth' => 'Stealth', 'Swordsmanship' => 'Swordsmanship',
        'Tactics' => 'Tactics', 'Veterinary' => 'Veterinary', 'Wrestling' => 'Wrestling',
        'Begging' => 'Begging', 'Camping' => 'Camping', 'Enticement' => 'Enticement',
        'ForensicEvaluation' => 'Forensic Evaluation', 'Herding' => 'Herding', 'ItemId' => 'Item Identification',
        'Lockpicking' => 'Lockpicking', 'RemoveTrap' => 'Remove Trap', 'Snooping' => 'Snooping',
        'SpiritSpeak' => 'Spirit Speak', 'Stealing' => 'Stealing', 'TasteIdentification' => 'Taste Identification',
        'Throwing' => 'Throwing', 'Tracking' => 'Tracking',
    ];
    private const PROTECTIONS = [
        'AirProtection' => 'Air protection', 'EarthProtection' => 'Earth protection',
        'FireProtection' => 'Fire protection', 'WaterProtection' => 'Water protection',
        'HolyProtection' => 'Holy protection', 'NecroProtection' => 'Necro protection',
        'PhysicalProtection' => 'Physical protection', 'PermMagicImmunity' => 'Magic immunity',
        'PermPoisonImmunity' => 'Poison immunity', 'Permmr' => 'Magic reflect'
    ];
    private const SKILL_PAGES = [
        'Animal Taming required' => 'Animal Taming',
        'Provocation required' => 'Provocation',
        'Peacemaking required' => 'Peacemaking',
        'Enticement required' => 'Enticement',
        'Snooping required' => 'Snooping',
        'Stealing required' => 'Stealing',
    ];

    private static function values( array $detail, string $key ): array {
        $values = [];
        foreach ( $detail[$key] ?? [] as [ $name, $value ] ) {
            $values[strtolower( $name )] = trim( (string)$value );
        }
        return $values;
    }

    private static function select( array $values, array $labels, bool $isCprop = false ): array {
        $rows = [];
        foreach ( $labels as $key => $label ) {
            $value = $values[strtolower( $key )] ?? '';
            if ( $isCprop && preg_match( '/^(?:i(?=-?\d+$)|s)(.+)$/D', $value, $match ) ) {
                $value = trim( $match[1] );
            }
            if ( $value !== '' && !( is_numeric( $value ) && (float)$value === 0.0 ) ) {
                $rows[$label] = $value;
            }
        }
        return $rows;
    }

    private static function section(
        string $name, array $rows, string $shard = '', bool $linkSkills = false, bool $restricted = false
    ): string {
        $list = self::statList( $rows, $shard, $linkSkills );
        return $list === '' ? '' : Html::rawElement( 'section', [
            'class' => 'zho-npc-section' . ( $restricted ? ' zho-npc-restricted' : '' ),
        ], Html::rawElement( 'h3', [], htmlspecialchars( $name ) . ( $restricted ? CatalogAccess::badge() : '' ) ) . $list );
    }

    private static function statList(
        array $rows, string $shard = '', bool $linkSkills = false, bool $requirements = false
    ): string {
        $list = '';
        $prefix = $shard === CatalogShard::OMEGA25 ? 'omega25/' : '';
        foreach ( $rows as $label => $value ) {
            if ( $value !== null && $value !== '' ) {
                $skill = self::SKILL_PAGES[$label] ?? ( $linkSkills ? $label : '' );
                $id = $shard !== '' && $skill !== '' ? ClassSkillProfiles::searchSkillId( $skill ) : null;
                $termLabel = $requirements ? $skill : $label;
                $term = $id !== null ? Html::element( 'a', [
                    'href' => Catalog::publicTitle( 'skill', $prefix . $id )->getLocalURL(),
                ], $termLabel ) : htmlspecialchars( $termLabel );
                if ( in_array( $label, [ 'Magic item chance', 'Graphic ID' ], true ) ) {
                    $term .= CatalogAccess::badge();
                }
                $value = (string)$value;
                $display = self::diceRange( $value );
                $list .= Html::rawElement( 'div', [
                    'class' => 'zho-profile-stat',
                ], Html::rawElement( 'dt', [], $term ) .
                    Html::element( 'dd', [ 'title' => $display === $value ? null : $value ], $display ) );
            }
        }
        return $list === '' ? '' : Html::rawElement( 'dl', [], $list );
    }

    private static function additionalStats( array $rows, string $shard ): string {
        $stats = self::statList( array_diff_key( $rows, self::SKILL_PAGES ) );
        $requirements = self::statList( array_intersect_key( $rows, self::SKILL_PAGES ), $shard, requirements: true );
        if ( $stats === '' && $requirements === '' ) {
            return '';
        }
        return Html::rawElement( 'section', [ 'class' => 'zho-npc-section' ],
            Html::element( 'h3', [], 'Additional stats' ) .
            Html::rawElement( 'div', [ 'class' => 'zho-npc-stats-groups' ],
                ( $stats === '' ? '' : Html::rawElement( 'div', [],
                    Html::element( 'h4', [], 'Stats and reputation' ) . $stats ) ) .
                ( $requirements === '' ? '' : Html::rawElement( 'div', [],
                    Html::element( 'h4', [], 'Skill requirements' ) . $requirements ) ) ) );
    }

    public static function diceRange( string $value ): string {
        if ( !preg_match( '/^(\d{0,9})\s*d\s*([1-9]\d{0,8})(?:\s*([+-])\s*(\d{1,9}))?$/iD', $value, $roll ) ) {
            return $value;
        }
        $dice = $roll[1] === '' ? 1 : (int)$roll[1];
        if ( $dice < 1 ) {
            return $value;
        }
        $offset = (int)( $roll[4] ?? 0 ) * ( ( $roll[3] ?? '+' ) === '-' ? -1 : 1 );
        $min = $dice + $offset;
        $max = $dice * (int)$roll[2] + $offset;
        return $min === $max ? (string)$min : "{$min}–{$max}";
    }

    private static function regeneration( array $properties, array $cprops, bool $legacy ): array {
        $rows = [];
        foreach ( [
            [ 'hitsregen', 'basehpregen', 'Hit point regeneration' ],
            [ 'manaregen', 'basemanaregen', 'Mana regeneration' ],
            [ 'stamregen', 'basestaminaregen', 'Stamina regeneration' ],
        ] as [ $field, $cprop, $label ] ) {
            if ( $legacy ) {
                // One Omega 2.5 CProp unit equals 12 hundredths of a point per minute.
                $base = (int)preg_replace( '/^[is]/', '', $cprops[$cprop] ?? '' );
                $rate = $base > 0 ? $base * 12 / 100 : self::DEFAULT_REGEN_PER_MINUTE;
                $display = (string)min( $rate, self::MAX_REGEN_PER_MINUTE );
            } else {
                $range = explode( '–', self::diceRange( $properties[$field] ?? '' ), 2 );
                $low = is_numeric( $range[0] ) ? (float)$range[0] : self::DEFAULT_REGEN_PER_MINUTE;
                $high = isset( $range[1] ) ? (float)$range[1] : $low;
                // A missing or negative template rate uses the engine default. Zero is a valid override.
                if ( $high < 0 ) {
                    $low = $high = self::DEFAULT_REGEN_PER_MINUTE;
                } elseif ( $low < 0 ) {
                    $low = 0;
                    $high = max( $high, self::DEFAULT_REGEN_PER_MINUTE );
                }
                $low = min( $low, self::MAX_REGEN_PER_MINUTE );
                $high = min( $high, self::MAX_REGEN_PER_MINUTE );
                $display = $low == $high ? (string)$low : "{$low}–{$high}";
            }
            $rows[$label] = "$display / min";
        }
        return $rows;
    }

    private static function spellName( string $value ): string {
        // Both shards use the same configured spell names. NPC-only specials have descriptive labels.
        static $names = null;
        $names ??= json_decode( file_get_contents( __DIR__ . '/../npc-spell-names.json' ), true, flags: JSON_THROW_ON_ERROR );
        $alias = strtolower( preg_replace( '/[^a-zA-Z0-9]/', '', $value ) );
        return $names[strtolower( $value )] ?? $names[$alias] ??
            mb_convert_case( preg_replace( '/(?<=[a-z])(?=[A-Z])|[_-]+/', ' ', $value ), MB_CASE_TITLE );
    }

    public static function render( object $row, ?array $portrait, bool $staff ): string {
        $detail = json_decode( $row->detail ?? '', true ) ?: [];
        $properties = self::values( $detail, 'properties' );
        $cprops = self::values( $detail, 'cprops' );
        $shard = CatalogShard::forKey( $row->entity_key );
        $legacy = $shard === CatalogShard::OMEGA25;
        $summary = [ 'Alignment' => ucfirst( $row->alignment ?? '' ), 'Slayer type' => $row->slayer ];
        foreach ( [ 'Champion' => 'Champion boss', 'SuperBoss' => 'Super boss', 'Boss' => 'Boss',
            'LesserBoss' => 'Lesser boss' ] as $flag => $tier ) {
            if ( ( $cprops[strtolower( $flag )] ?? '' ) === 'i1' ) {
                $summary['Tier'] = $tier;
                break;
            }
        }
        if ( isset( $cprops['merchanttype'] ) ) {
            $summary['Merchant'] = preg_replace( '/^s/', '', $cprops['merchanttype'] );
        }
        $resistances = self::select( $cprops, self::PROTECTIONS, true );
        if ( ( $cprops['freeaction'] ?? '' ) === 'i1' ) {
            $resistances['Free action'] = 'Yes';
        }
        $skills = self::select( $properties, self::SKILLS + [
            'Alchemy' => 'Alchemy', 'Blacksmithy' => 'Blacksmithy', 'Bowcraft' => 'Bowcraft and Fletching',
            'Carpentry' => 'Carpentry', 'Cartography' => 'Cartography', 'Cooking' => 'Cooking',
            'Fishing' => 'Fishing', 'Inscription' => 'Inscription', 'Lumberjacking' => 'Lumberjacking',
            'Mining' => 'Mining', 'Tailoring' => 'Tailoring', 'Tinkering' => 'Tinkering'
        ] );
        $tame = (int)preg_replace( '/^[is]/', '', $cprops['tamableat'] ?? '' ) ?: (int)( $properties['tameskill'] ?? 0 );
        $isTameable = $tame > 0 && strtolower( $properties['script'] ?? '' ) !== 'tamed';
        foreach ( [ 'superboss', 'diseased', 'untamable', 'notame' ] as $flag ) {
            if ( !in_array( $cprops[$flag] ?? '', [ '', 'i0', '0', 's' ], true ) ) {
                $isTameable = false;
                break;
            }
        }
        $loot = self::select( $properties, [ 'MagicItemLevel' => 'Magic item level' ] +
            ( $staff ? [ 'MagicItemChance' => 'Magic item chance' ] : [] ) );
        $attributes = self::select( $properties, [
            'HITS' => 'Hit points', 'STR' => 'Strength', 'DEX' => 'Dexterity', 'INT' => 'Intelligence',
            'MANA' => 'Mana', 'STAM' => 'Stamina',
        ] );
        $extra = self::select( $properties, [
            'AR' => 'Armor rating', 'AttackDamage' => 'Attack damage', 'AttackSpeed' => 'Attack speed',
            'AttackAttribute' => 'Attack skill', 'Fame' => 'Fame', 'Karma' => 'Karma',
            'provoke' => 'Provocation required', 'peacemake' => 'Peacemaking required',
            'entice' => 'Enticement required', 'KarmaLoss' => 'Karma loss', 'FameLoss' => 'Fame loss',
        ] );
        if ( $legacy && isset( $extra['Provocation required'] ) ) {
            $extra['Peacemaking required'] ??= $extra['Provocation required'];
            $extra['Enticement required'] ??= $extra['Provocation required'];
        }
        $extra['Animal Taming required'] = $isTameable ? (string)$tame : 'Untamable';
        if ( $isTameable ) {
            $extra += self::select( $properties, [ 'food' => 'Food' ] );
        }
        foreach ( [
            'snoopme' => [ 'Snooping required', 'Cannot be snooped' ],
            'stealme' => [ 'Stealing required', 'Cannot be stolen from' ],
        ] as $key => [ $skill, $unavailable ] ) {
            $value = isset( $cprops[$key] ) ? preg_replace( '/^[is]/', '', $cprops[$key] ) : ( $properties[$key] ?? '' );
            $extra[$skill] = is_numeric( $value ) && (float)$value > 0 ? $value : $unavailable;
        }
        if ( $legacy ) {
            foreach ( [ 'customhitslevel' => 'Hit points', 'custommanalevel' => 'Mana', 'customstaminalevel' => 'Stamina' ]
                as $key => $label
            ) {
                $value = self::select( $cprops, [ $key => $label ], true )[$label] ?? '';
                if ( is_numeric( $value ) && (float)$value > 0 ) {
                    $attributes[$label] = (float)$value / 100;
                }
            }
            $extra += self::select( $cprops, [
                'BaseStrmod' => 'Strength bonus', 'BaseIntmod' => 'Intelligence bonus', 'BaseDexmod' => 'Dexterity bonus',
            ], true );
        }
        if ( $staff && $row->body_id !== null ) {
            $extra['Graphic ID'] = $row->body_id;
        }
        $attributes += self::regeneration( $properties, $cprops, $legacy );
        $abilities = '';
        foreach ( [ 'spell' => 'Spells', 'song' => 'Songs' ] as $field => $label ) {
            $values = [];
            foreach ( $detail['properties'] ?? [] as [ $name, $value ] ) {
                if ( strcasecmp( $name, $field ) === 0 && trim( $value ) !== '' ) {
                    $values[] = self::spellName( trim( $value ) );
                }
            }
            if ( $values ) {
                natcasesort( $values );
                $abilities .= Html::rawElement( 'section', [ 'class' => 'zho-npc-section' ],
                    Html::element( 'h3', [], $label ) . Html::rawElement( 'ul', [
                        'class' => 'zho-npc-ability-list', 'role' => 'list',
                    ], implode( '', array_map( static fn ( string $name ) => Html::element( 'li', [], $name ),
                        array_unique( $values ) ) ) ) );
            }
        }
        $label = NpcVariants::listingLabel( $row->entity_key, $row->label );
        $html = Html::element( 'h2', [], $label ) . self::image( $portrait, $label );
        if ( !(int)$row->is_active ) {
            $html .= Html::element( 'p', [ 'class' => 'zho-pol-retired' ], 'Retired from the current source.' );
        }
        $primary = self::section( 'Summary', $summary ) . self::section( 'Attributes', $attributes ) .
            ( $staff ? self::section( 'Resistances', $resistances, restricted: true ) : '' );
        $drops = $staff && (int)$row->is_active ? PlayerItemCatalog::npcDrops( $detail['player_drops'] ?? [], $shard ) .
            PlayerItemCatalog::championRewards( $detail['champion_rewards'] ?? [], $shard ) : '';
        $secondary = self::section( 'Skills', $skills, $shard, true ) . self::section( 'Loot', $loot );
        $html .= Html::rawElement( 'div', [ 'class' => 'zho-npc-sections' ],
            Html::rawElement( 'div', [ 'class' => 'zho-npc-column' ], $primary ) .
            ( $secondary === '' ? '' : Html::rawElement( 'div', [ 'class' => 'zho-npc-column' ], $secondary ) ) );
        $more = self::additionalStats( $extra, $shard ) . $abilities . $drops;
        return $html . ( $more === '' ? '' :
            Html::rawElement( 'div', [ 'class' => 'zho-npc-sections zho-npc-sections-wide' ], $more ) );
    }

    private static function image( ?array $portrait, string $label ): string {
        if ( $portrait ) {
            [ $file, $reference ] = $portrait;
            $width = (int)$file->getWidth();
            $height = (int)$file->getHeight();
            $imageHtml = '';
            if ( $width > 0 && $height > 0 ) {
                $scale = min( 1, 180 / $width, 150 / $height );
                $displayWidth = max( 1, (int)floor( $width * $scale ) );
                if ( $scale === 1 || NpcPortrait::isAnimated( $file ) ) {
                    // Serve the original animation and size it in the browser so all frames survive.
                    $imageHtml = Html::element( 'img', [
                        'src' => $file->getUrl(), 'alt' => $label, 'width' => $displayWidth,
                        'height' => max( 1, (int)round( $height * $displayWidth / $width ) ),
                        'loading' => 'lazy', 'decoding' => 'async',
                    ] );
                } else {
                    $image = $file->transform( [ 'width' => $displayWidth ] );
                    if ( $image && !$image->isError() ) {
                        $imageHtml = $image->toHtml( [ 'alt' => $label ] );
                    }
                }
            }
            if ( $imageHtml !== '' ) {
                $caption = $reference ? Html::element( 'figcaption', [], 'Representative creature image' ) : '';
                return Html::rawElement( 'figure', [ 'class' => 'zho-npc-image' ], $imageHtml . $caption );
            }
        }
        return Html::element( 'p', [
                'class' => 'zho-npc-image zho-npc-image-missing'
            ], 'No NPC image available' );
    }
}
