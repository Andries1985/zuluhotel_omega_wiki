<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Html\Html;
use MediaWiki\Title\Title;

final class NpcCard {
    private const SKILLS = [
        'Anatomy' => 'Anatomy', 'AnimalLore' => 'Animal Lore', 'AnimalTaming' => 'Animal Taming',
        'Archery' => 'Archery', 'ArmsLore' => 'Arms Lore', 'DetectingHidden' => 'Detecting Hidden',
        'EvaluatingIntelligence' => 'Evaluating Intelligence', 'Fencing' => 'Fencing', 'Healing' => 'Healing',
        'Hiding' => 'Hiding', 'MaceFighting' => 'Mace Fighting', 'Magery' => 'Magery',
        'MagicResistance' => 'Magic Resistance', 'Meditation' => 'Meditation', 'Musicianship' => 'Musicianship',
        'Parry' => 'Parrying', 'Peacemaking' => 'Peacemaking', 'Poisoning' => 'Poisoning',
        'Provocation' => 'Provocation', 'Stealth' => 'Stealth', 'Swordsmanship' => 'Swordsmanship',
        'Tactics' => 'Tactics', 'Veterinary' => 'Veterinary', 'Wrestling' => 'Wrestling'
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
        'Blacksmithing' => 'Blacksmithy',
        'Bowcraft' => 'Bowcraft and Fletching',
        'Provocation required' => 'Provocation',
        'Peacemaking required' => 'Peacemaking',
        'Enticement required' => 'Enticement'
    ];

    private static function values( array $detail, string $key ): array {
        $values = [];
        foreach ( $detail[$key] ?? [] as [ $name, $value ] ) {
            $values[$name] = trim( (string)$value );
        }
        return $values;
    }

    private static function select( array $values, array $labels, bool $isCprop = false ): array {
        $rows = [];
        foreach ( $labels as $key => $label ) {
            $value = $values[$key] ?? '';
            if ( $isCprop && preg_match( '/^(?:i(?=-?\d+$)|s)(.+)$/D', $value, $match ) ) {
                $value = trim( $match[1] );
            }
            if ( $value !== '' && !( is_numeric( $value ) && (float)$value === 0.0 ) ) {
                $rows[$label] = $value;
            }
        }
        return $rows;
    }

    private static function section( string $name, array $rows, bool $linkSkills = false, bool $localSkillPages = true ): string {
        if ( !$rows ) {
            return '';
        }
        $list = '';
        foreach ( $rows as $label => $value ) {
            if ( $value !== null && $value !== '' ) {
                $skill = $localSkillPages ? ( self::SKILL_PAGES[$label] ?? ( $linkSkills ? $label : null ) ) : null;
                $term = $skill ? Html::element( 'a', [
                    'href' => Title::makeTitle( NS_MAIN, $skill )->getLocalURL()
                ], $label ) : htmlspecialchars( $label );
                $value = (string)$value;
                $display = self::diceRange( $value );
                $list .= Html::rawElement( 'dt', [], $term ) .
                    Html::element( 'dd', $display === $value ? [] : [ 'title' => $value ], $display );
            }
        }
        return $list === '' ? '' : Html::rawElement( 'section', [ 'class' => 'zho-npc-section' ],
            Html::element( 'h3', [], $name ) . Html::rawElement( 'dl', [], $list ) );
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

    public static function render( object $row, ?array $portrait ): string {
        $detail = json_decode( $row->detail ?? '', true ) ?: [];
        $properties = self::values( $detail, 'properties' );
        $cprops = self::values( $detail, 'cprops' );
        $summary = [ 'Alignment' => ucfirst( $row->alignment ?? '' ), 'Slayer type' => $row->slayer ];
        foreach ( [ 'Champion' => 'Champion boss', 'SuperBoss' => 'Super boss', 'Boss' => 'Boss',
            'LesserBoss' => 'Lesser boss' ] as $flag => $tier ) {
            if ( ( $cprops[$flag] ?? '' ) === 'i1' ) {
                $summary['Tier'] = $tier;
                break;
            }
        }
        if ( isset( $cprops['MerchantType'] ) ) {
            $summary['Merchant'] = preg_replace( '/^s/', '', $cprops['MerchantType'] );
        }
        $resistances = self::select( $cprops, self::PROTECTIONS, true );
        if ( ( $cprops['FreeAction'] ?? '' ) === 'i1' ) {
            $resistances['Free action'] = 'Yes';
        }
        $skills = self::select( $properties, self::SKILLS + [
            'Alchemy' => 'Alchemy', 'Blacksmithy' => 'Blacksmithing', 'Bowcraft' => 'Bowcraft',
            'Carpentry' => 'Carpentry', 'Cartography' => 'Cartography', 'Cooking' => 'Cooking',
            'Fishing' => 'Fishing', 'Inscription' => 'Inscription', 'Lumberjacking' => 'Lumberjacking',
            'Mining' => 'Mining', 'Tailoring' => 'Tailoring', 'Tinkering' => 'Tinkering'
        ] );
        $taming = [];
        if ( ( $cprops['untamable'] ?? '' ) === 'i1' ) {
            $taming['Taming'] = 'Untameable';
        } elseif ( self::select( $properties, [ 'tameskill' => 'Animal Taming' ] ) ) {
            $taming = self::select( $properties, [ 'tameskill' => 'Animal Taming required', 'food' => 'Food' ] );
        }
        $loot = self::select( $properties, [
            'MagicItemChance' => 'Magic item chance', 'MagicItemLevel' => 'Magic item level'
        ] );
        $attributes = self::select( $properties, [
            'HITS' => 'Hit points', 'STR' => 'Strength', 'DEX' => 'Dexterity', 'INT' => 'Intelligence'
        ] );
        $extra = self::select( $properties, [
            'MANA' => 'Mana', 'STAM' => 'Stamina', 'HITSREGEN' => 'Hit point regeneration',
            'MANAREGEN' => 'Mana regeneration', 'STAMREGEN' => 'Stamina regeneration',
            'AR' => 'Armor rating', 'AttackDamage' => 'Attack damage', 'AttackSpeed' => 'Attack speed',
            'AttackAttribute' => 'Attack skill', 'Fame' => 'Fame', 'Karma' => 'Karma',
            'provoke' => 'Provocation required', 'peacemake' => 'Peacemaking required',
            'entice' => 'Enticement required'
        ] );
        if ( $row->body_id !== null ) {
            $extra['Graphic ID'] = $row->body_id;
        }
        foreach ( [ 'spell' => 'Spells', 'song' => 'Songs' ] as $field => $label ) {
            $values = [];
            foreach ( $detail['properties'] ?? [] as [ $name, $value ] ) {
                if ( $name === $field && $value !== '' ) {
                    $values[] = $value;
                }
            }
            if ( $values ) {
                $extra[$label] = implode( ', ', array_unique( $values ) );
            }
        }
        $label = NpcVariants::listingLabel( $row->entity_key, $row->label );
        $html = Html::element( 'h2', [], $label ) . self::image( $portrait, $label );
        if ( !(int)$row->is_active ) {
            $html .= Html::element( 'p', [ 'class' => 'zho-pol-retired' ], 'Retired from the current source.' );
        }
        $localSkillPages = CatalogShard::forKey( $row->entity_key ) === CatalogShard::PRIMARY;
        $primary = self::section( 'Summary', $summary ) . self::section( 'Attributes', $attributes ) .
            self::section( 'Taming', $taming, false, $localSkillPages );
        $shard = CatalogShard::forKey( $row->entity_key );
        $drops = (int)$row->is_active ? PlayerItemCatalog::npcDrops( $detail['player_drops'] ?? [], $shard ) .
            PlayerItemCatalog::championRewards( $detail['champion_rewards'] ?? [], $shard ) : '';
        $secondary = self::section( 'Loot', $loot ) . $drops . self::section( 'Skills', $skills, true, $localSkillPages ) .
            self::section( 'Resistances', $resistances );
        $html .= Html::rawElement( 'div', [ 'class' => 'zho-npc-sections' ],
            Html::rawElement( 'div', [ 'class' => 'zho-npc-column' ], $primary ) .
            ( $secondary === '' ? '' : Html::rawElement( 'div', [ 'class' => 'zho-npc-column' ], $secondary ) ) );
        if ( $extra ) {
            $html .= Html::rawElement( 'details', [],
                Html::element( 'summary', [], 'More gameplay details' ) .
                self::section( 'Additional stats', $extra, false, $localSkillPages ) );
        }
        return $html;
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
