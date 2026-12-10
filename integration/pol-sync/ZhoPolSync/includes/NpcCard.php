<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Html\Html;
use MediaWiki\MediaWikiServices;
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
            if ( $isCprop && preg_match( '/^i(-?\d+)$/D', $value, $match ) ) {
                $value = $match[1];
            }
            if ( $value !== '' && !( is_numeric( $value ) && (float)$value === 0.0 ) ) {
                $rows[$label] = $value;
            }
        }
        return $rows;
    }

    private static function section( string $name, array $rows, bool $linkSkills = false ): string {
        if ( !$rows ) {
            return '';
        }
        $list = '';
        foreach ( $rows as $label => $value ) {
            if ( $value !== null && $value !== '' ) {
                $skill = self::SKILL_PAGES[$label] ?? ( $linkSkills ? $label : null );
                $term = $skill ? Html::element( 'a', [
                    'href' => Title::makeTitle( NS_MAIN, $skill )->getLocalURL()
                ], $label ) : htmlspecialchars( $label );
                $list .= Html::rawElement( 'dt', [], $term ) . Html::element( 'dd', [], (string)$value );
            }
        }
        return $list === '' ? '' : Html::rawElement( 'section', [ 'class' => 'zho-npc-section' ],
            Html::element( 'h3', [], $name ) . Html::rawElement( 'dl', [], $list ) );
    }

    public static function render( object $row ): string {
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
            'lootgroup' => 'Loot group', 'MagicItemChance' => 'Magic item chance', 'MagicItemLevel' => 'Magic item level'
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
        $html = Html::element( 'h2', [], Catalog::npcLabel( $row->label ) ) . self::image( $row->entity_key );
        if ( !(int)$row->is_active ) {
            $html .= Html::element( 'p', [ 'class' => 'zho-pol-retired' ], 'Retired from the current source.' );
        }
        $primary = self::section( 'Summary', $summary ) . self::section( 'Attributes', $attributes ) .
            self::section( 'Taming', $taming );
        $secondary = self::section( 'Loot', $loot ) . self::section( 'Skills', $skills, true ) .
            self::section( 'Resistances', $resistances );
        $html .= Html::rawElement( 'div', [ 'class' => 'zho-npc-sections' ],
            Html::rawElement( 'div', [ 'class' => 'zho-npc-column' ], $primary ) .
            ( $secondary === '' ? '' : Html::rawElement( 'div', [ 'class' => 'zho-npc-column' ], $secondary ) ) );
        if ( $extra ) {
            $html .= Html::rawElement( 'details', [],
                Html::element( 'summary', [], 'More gameplay details' ) . self::section( 'Additional stats', $extra ) );
        }
        return $html;
    }

    private static function image( string $entityKey ): string {
        $title = Title::makeTitleSafe( NS_FILE, ucfirst( basename( $entityKey ) ) . '.png' );
        $file = $title ? MediaWikiServices::getInstance()->getRepoGroup()->findFile( $title ) : false;
        $image = $file ? $file->transform( [ 'width' => 180 ] ) : false;
        return $image && !$image->isError() ? Html::rawElement( 'div', [ 'class' => 'zho-npc-image' ],
            $image->toHtml( [ 'alt' => '' ] ) ) : Html::element( 'p', [
                'class' => 'zho-npc-image zho-npc-image-missing'
            ], 'No NPC image available' );
    }
}
