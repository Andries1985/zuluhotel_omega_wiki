<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Html\Html;
use MediaWiki\Request\WebRequest;

final class CarpentryPlanner {
    private const WOOD = '0x1bdd';
    private const IRON = '0x6011';
    private const CO_SKILLS = [ 7 => 'Blacksmithy', 25 => 'Magery', 34 => 'Tailoring', 37 => 'Tinkering' ];
    private const LEGACY_CATEGORIES = [
        11 => 'Chairs', 12 => 'Container', 13 => 'Tables', 21 => 'Smith Furniture', 22 => 'Cook Furniture',
        23 => 'Mage Furniture', 24 => 'Home Decoration', 25 => 'Large Statues', 31 => 'House Furniture',
    ];
    private const CATEGORIES = [
        'Chairs', 'Container', 'Tables', 'Tokuno Furniture', 'Smith Furniture', 'Tinker Furniture', 'Cook Furniture',
        'Mage Furniture', 'Home Decoration', 'House Furniture', 'Large Statues', 'Bone Furniture',
    ];

    public static function render( string $shard, WebRequest $request ): string {
        $prefix = $shard === CatalogShard::OMEGA25 ? 'omega25/' : '';
        $logs = self::logs( $prefix );
        $woodKey = $request->getVal( 'wood', self::WOOD );
        if ( !isset( $logs[$woodKey] ) ) {
            $woodKey = self::WOOD;
        }
        [ $wood, $woodDifficulty ] = $logs[$woodKey];
        $carpentry = max( 0, min( 1000, (int)$request->getVal( 'skill', '0' ) ) );
        $quantity = max( 1, min( 1000, (int)$request->getVal( 'qty', '1' ) ) );
        $recipeKey = $request->getVal( 'recipe', '' );
        $recipes = self::recipes( $shard, $woodDifficulty );
        $selected = $recipes[$recipeKey] ?? null;

        $woodOptions = '';
        foreach ( $logs as $key => [ $name ] ) {
            $woodOptions .= CraftingPlanner::option( $key, $name, $woodKey );
        }
        $groups = [];
        foreach ( $recipes as $key => $recipe ) {
            $group = $recipe['category'] === 'Container' ? 'Containers' : $recipe['category'];
            $label = $recipe['label'] . ' · ' . $recipe['logs'] . ' logs · Carpentry ' . $recipe['minimum'];
            $groups[$group] = ( $groups[$group] ?? '' ) . CraftingPlanner::option( $key, $label, $recipeKey );
        }
        uksort( $groups, 'strnatcasecmp' );
        $recipeOptions = CraftingPlanner::option( '', 'Choose a recipe', $recipeKey );
        foreach ( $groups as $label => $options ) {
            $recipeOptions .= Html::rawElement( 'optgroup', [ 'label' => $label ], $options );
        }

        $metalFields = '';
        $metalKey = self::IRON;
        $metal = 'Iron';
        $metalDifficulty = 0;
        if ( ( $selected['material'] ?? '' ) === 'ingot' ) {
            $metals = BlacksmithyPlanner::metals( $shard, $prefix );
            $metalKey = $request->getVal( 'metal', self::IRON );
            if ( !isset( $metals[$metalKey] ) ) {
                $metalKey = self::IRON;
            }
            [ $metal, $metalDifficulty ] = $metals[$metalKey] ?? [ 'Iron', 0 ];
            $options = '';
            foreach ( $metals as $key => [ $name ] ) {
                $options .= CraftingPlanner::option( $key, $name, $metalKey );
            }
            $metalFields = CraftingPlanner::select( 'metal', 'Ingot grade', $options );
        }
        $secondarySkill = self::CO_SKILLS[$selected['coSkillId'] ?? 0] ?? null;
        $secondaryLevel = max( 0, min( 1000, (int)$request->getVal( 'co-skill', '0' ) ) );
        $coSkillField = $secondarySkill === null ? '' :
            CraftingPlanner::numberInput( 'co-skill', "Effective $secondarySkill", $secondaryLevel );

        $form = CraftingPlanner::form( $shard, 'carpentry',
            CraftingPlanner::numberInput( 'skill', 'Effective Carpentry', $carpentry ) .
            CraftingPlanner::select( 'wood', 'Wood grade', $woodOptions ) .
            CraftingPlanner::select( 'recipe', 'Recipe', $recipeOptions ) .
            $metalFields . $coSkillField . CraftingPlanner::numberInput( 'qty', 'Quantity', $quantity, 1 ) );
        $output = Html::element( 'p', [],
            'Plan furniture and containers. Enter your Carpentry skill and choose a wood grade. Select a recipe to check any additional skills and materials.' ) . $form;
        if ( $selected === null ) {
            return CraftingPlanner::workspace( $shard, $output . ( $recipeKey === '' ? '' :
                Html::element( 'p', [], 'That recipe is unavailable on the selected shard.' ) ) );
        }

        $minimum = max( $selected['minimum'], $metalDifficulty );
        $levels = [ [ 'Carpentry', $carpentry, $minimum ] ];
        $note = '';
        if ( max( $woodDifficulty, $metalDifficulty ) > $carpentry ) {
            $grade = $metalDifficulty > $woodDifficulty ? "$metal ingots" : $wood;
            $note = "$grade require Carpentry " . max( $woodDifficulty, $metalDifficulty ) . ' before you can use them.';
        }
        $rolls = 'The Carpentry roll uses difficulty ' . $selected['roll'] . '.';
        if ( $secondarySkill !== null ) {
            $legacy = $shard === CatalogShard::OMEGA25;
            $coRoll = min( $legacy ? 130 : 150, max( 1, $selected['coSkill'] + ( $legacy ? intdiv( $metalDifficulty, 4 ) : 0 ) ) );
            $levels[] = [ $secondarySkill, $secondaryLevel, max( 0, $coRoll - 10 ) ];
            $rolls .= " The $secondarySkill roll uses difficulty $coRoll.";
        }
        $ingredients = [ [ 'key' => $prefix . $woodKey, 'name' => $wood, 'amount' => $quantity * $selected['logs'] ] ];
        [ $secondKey, $secondName ] = match ( $selected['material'] ) {
            'ingot' => [ $metalKey, "$metal ingots" ], 'cloth' => [ '0x1765', 'Cloth' ], 'bone' => [ '0x0f7e', 'Bones' ],
            default => [ '', '' ],
        };
        if ( $secondKey !== '' ) {
            $ingredients[] = [ 'key' => $prefix . $secondKey, 'name' => $secondName, 'amount' => $quantity * $selected['secondary'] ];
        }
        $sources = Html::element( 'a', [
            'href' => Catalog::publicTitle( 'skill', $prefix . '44' )->getLocalURL() . '#logs',
        ], 'Lumberjacking and wood grades' );
        $clothSource = '';
        if ( $selected['material'] === 'cloth' ) {
            $bolts = intdiv( $quantity * $selected['secondary'] + 49, 50 );
            $clothSource = Html::rawElement( 'p', [], 'Starting from bolts? Use scissors to cut ' . number_format( $bolts ) .
                ' × ' . CraftingPlanner::itemLink( $prefix . '0x0f95', 'bolt of cloth' ) . ' into enough cloth for this plan.' );
        }
        return CraftingPlanner::workspace( $shard, $output, CraftingPlanner::result(
            $selected['label'], $quantity, $recipeKey, $ingredients, CraftingPlanner::status( $levels, $note ),
            Html::rawElement( 'p', [], $sources ) . $clothSource, $rolls
        ) );
    }

    private static function logs( string $prefix ): array {
        $skill = Catalog::row( 'skill', $prefix . '44' );
        $grades = json_decode( $skill->detail ?? '', true )['craft_materials'] ?? [];
        $logs = [ self::WOOD => [ 'Plain logs', 0 ] ];
        foreach ( $grades as [ $key, $name, $difficulty ] ) {
            $key = CatalogShard::rawKey( $key );
            if ( $key !== self::WOOD && $name !== '' ) {
                $logs[$key] = [ $name . ' logs', (int)$difficulty ];
            }
        }
        uasort( $logs, static fn ( array $a, array $b ) => ( $a[1] <=> $b[1] ) ?: strnatcasecmp( $a[0], $b[0] ) );
        return $logs;
    }

    private static function recipes( string $shard, int $woodDifficulty ): array {
        $rows = Catalog::search( 'recipe', '', $shard, [ 'entity_key', 'label', 'skill_min', 'detail' ] )
            ->andWhere( [ 'profession' => 'carpentry' ] )->caller( __METHOD__ )->fetchResultSet();
        $recipes = [];
        foreach ( $rows as $row ) {
            $recipe = self::recipe( $row, $woodDifficulty );
            if ( $recipe !== null ) {
                $recipes[$row->entity_key] = $recipe;
            }
        }
        uasort( $recipes, static fn ( array $a, array $b ) =>
            ( $a['minimum'] <=> $b['minimum'] ) ?: strnatcasecmp( $a['label'], $b['label'] )
        );
        return $recipes;
    }

    public static function recipe( object $row, int $woodDifficulty = 0 ): ?array {
        $legacy = CatalogShard::forKey( $row->entity_key ) === CatalogShard::OMEGA25;
        $props = CraftingPlanner::recipeProperties( $row );
        $type = (int)( $props['type'] ?? 0 );
        $category = $legacy ? ( self::LEGACY_CATEGORIES[$type] ?? '' ) :
            ( explode( ': ', $props['category'] ?? '', 2 )[1] ?? '' );
        $amount = (int)( $props['material'] ?? 0 );
        $coSkillId = (int)( $props['coskillid'] ?? 0 );
        $second = (int)( $props[$legacy ? 'comaterial' : 'material2'] ?? 0 );
        $material = $legacy ? ( $type >= 30 ? 'cloth' : ( $type >= 20 ? 'ingot' : '' ) ) :
            strtolower( $props['material2type'] ?? '' );
        if ( !in_array( $category, self::CATEGORIES, true ) || $amount <= 0 || $row->skill_min === null ||
            ( !$legacy && strcasecmp( $props['materialtype'] ?? '', 'Log' ) !== 0 ) ||
            ( $material !== '' && ( $second <= 0 || !in_array( $material, [ 'ingot', 'cloth', 'bone' ], true ) ) ) ||
            ( $coSkillId !== 0 && !isset( self::CO_SKILLS[$coSkillId] ) ) ||
            isset( $props['requirescprop'] ) || isset( $props['material3type'] ) || isset( $props['material4type'] )
        ) {
            return null;
        }
        $roll = min( $legacy ? 130 : 150, max( 1, (int)$row->skill_min + intdiv( $woodDifficulty, 4 ) ) );
        return [
            'label' => Catalog::displayName( $row->label ), 'category' => $category, 'logs' => $amount,
            'secondary' => $second, 'material' => $material, 'coSkillId' => $coSkillId,
            'coSkill' => (int)( $props['coskill'] ?? 0 ), 'roll' => $roll, 'minimum' => max( $woodDifficulty, $roll - 10 ),
        ];
    }
}
