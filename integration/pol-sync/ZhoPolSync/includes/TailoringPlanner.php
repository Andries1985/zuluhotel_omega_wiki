<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Html\Html;
use MediaWiki\Request\WebRequest;

final class TailoringPlanner {
    private const CLOTH = '0x1765';
    private const LEATHER = '0x1078';
    private const BOLT = '0x0f95';

    public static function render( string $shard, WebRequest $request ): string {
        $prefix = $shard === CatalogShard::OMEGA25 ? 'omega25/' : '';
        $materials = self::materials( $prefix );
        $materialKey = $request->getVal( 'material', self::CLOTH );
        if ( !isset( $materials[$materialKey] ) ) {
            $materialKey = self::CLOTH;
        }
        [ $material, $difficulty ] = $materials[$materialKey];
        $skill = max( 0, min( 1000, (int)$request->getVal( 'skill', '0' ) ) );
        $quantity = max( 1, min( 1000, (int)$request->getVal( 'qty', '1' ) ) );
        $recipeKey = $request->getVal( 'recipe', '' );
        $cloth = $materialKey === self::CLOTH;
        $recipes = self::recipes( $shard, $cloth, $difficulty );

        $materialsList = '';
        foreach ( $materials as $key => [ $name ] ) {
            $materialsList .= CraftingPlanner::option( $key, $name, $materialKey );
        }
        $groups = [ 'Within your skill level' => '', 'Need more skill' => '' ];
        foreach ( $recipes as $key => $recipe ) {
            $group = $skill >= $recipe['minimum'] ? 'Within your skill level' : 'Need more skill';
            $groups[$group] .= CraftingPlanner::option(
                $key, $recipe['label'] . ' · Tailoring ' . $recipe['minimum'], $recipeKey
            );
        }
        $recipeOptions = CraftingPlanner::option( '', 'Choose a recipe', $recipeKey );
        foreach ( $groups as $label => $options ) {
            if ( $options !== '' ) {
                $recipeOptions .= Html::rawElement( 'optgroup', [ 'label' => $label ], $options );
            }
        }
        $form = CraftingPlanner::form( $shard, 'tailoring',
            CraftingPlanner::numberInput( 'skill', 'Effective Tailoring', $skill ) .
            CraftingPlanner::select( 'material', 'Cloth or hide grade', $materialsList ) .
            CraftingPlanner::select( 'recipe', 'Recipe', $recipeOptions ) .
            CraftingPlanner::numberInput( 'qty', 'Quantity', $quantity, 1 ) );
        $output = Html::element( 'p', [],
            'Enter your current Tailoring skill and choose a material. Select Update plan to see the recipes for that material.' ) . $form;
        if ( !isset( $recipes[$recipeKey] ) ) {
            return CraftingPlanner::workspace( $shard, $output . ( $recipeKey === '' ? '' :
                Html::element( 'p', [], 'Choose a recipe that uses the selected material.' ) ) );
        }

        $recipe = $recipes[$recipeKey];
        $total = $quantity * $recipe['amount'];
        $ingredients = [ [ 'key' => $prefix . $materialKey, 'name' => $material, 'amount' => $total ] ];
        $gradeNote = $difficulty > $skill ?
            "$material requires Tailoring $difficulty before you can attempt a recipe with it." : '';
        $clothSource = '';
        if ( $cloth ) {
            $bolts = intdiv( $total + 49, 50 );
            $clothSource = Html::rawElement( 'p', [], 'Starting from bolts? Use scissors to cut ' . number_format( $bolts ) .
                ' × ' . CraftingPlanner::itemLink( $prefix . self::BOLT, 'bolt of cloth' ) . ' into enough cloth for this plan.' );
        }
        return CraftingPlanner::workspace( $shard, $output, CraftingPlanner::result(
            $recipe['label'], $quantity, $recipeKey, $ingredients,
            CraftingPlanner::status( [ [ 'Tailoring', $skill, $recipe['minimum'] ] ], $gradeNote ), $clothSource,
            'The Tailoring roll uses difficulty ' . $recipe['roll'] . ' once you meet the skill requirements.'
        ) );
    }

    private static function materials( string $prefix ): array {
        $skill = Catalog::row( 'skill', $prefix . '34' );
        $grades = json_decode( $skill->detail ?? '', true )['craft_materials'] ?? [];
        $materials = [ self::CLOTH => [ 'Cloth', 0 ], self::LEATHER => [ 'Leather', 0 ] ];
        foreach ( $grades as [ $key, $name, $difficulty ] ) {
            $key = CatalogShard::rawKey( $key );
            // Both plain leather shapes share the same requirements and yield.
            if ( $key !== '0x1079' && !isset( $materials[$key] ) && $name !== '' ) {
                $materials[$key] = [ $name . ' hide', (int)$difficulty ];
            }
        }
        uasort( $materials, static fn ( array $a, array $b ) =>
            ( $a[1] <=> $b[1] ) ?: strnatcasecmp( $a[0], $b[0] )
        );
        return $materials;
    }

    private static function recipes( string $shard, bool $cloth, int $resourceDifficulty ): array {
        $rows = Catalog::search( 'recipe', '', $shard, [ 'entity_key', 'label', 'skill_min', 'detail' ] )
            ->andWhere( [ 'profession' => 'tailoring' ] )->caller( __METHOD__ )->fetchResultSet();
        $recipes = [];
        foreach ( $rows as $row ) {
            $recipe = self::recipe( $row, $resourceDifficulty );
            if ( $recipe !== null && ( $recipe['material'] === self::CLOTH ) === $cloth ) {
                $recipes[$row->entity_key] = $recipe;
            }
        }
        uasort( $recipes, static fn ( array $a, array $b ) =>
            ( $a['minimum'] <=> $b['minimum'] ) ?: strnatcasecmp( $a['label'], $b['label'] )
        );
        return $recipes;
    }

    public static function recipe( object $row, int $resourceDifficulty = 0 ): ?array {
        $legacy = CatalogShard::forKey( $row->entity_key ) === CatalogShard::OMEGA25;
        $props = CraftingPlanner::recipeProperties( $row );
        $type = (int)( $props['type'] ?? 0 );
        $family = $legacy ? match ( true ) {
            $type >= 21 && $type <= 25 => 'cloth',
            $type >= 11 && $type <= 16 => 'hide',
            default => '',
        } : strtolower( $props['materialtype'] ?? '' );
        $amount = (int)( $props['material'] ?? 0 );
        if ( !in_array( $family, [ 'cloth', 'hide' ], true ) || $amount <= 0 || $row->skill_min === null ||
            isset( $props['material2type'] ) || isset( $props['coskillid'] ) || isset( $props['requirescprop'] )
        ) {
            return null;
        }
        if ( $legacy && CatalogShard::rawKey( $row->entity_key ) === 'tailoring/0x0e21' ) {
            // Live-Shard's bandage action consumes four cloth per bandage regardless of the menu's Material field.
            $amount = 4;
        }
        $roll = min( 150, max( 1, (int)$row->skill_min + intdiv( $resourceDifficulty, 3 ) ) );
        // Omega 3 lists recipes based on their unmodified skill, then checks the chosen hide at craft time.
        $menuDifficulty = $legacy ? $roll : min( 150, max( 1, (int)$row->skill_min ) );
        return [
            'label' => Catalog::displayName( $row->label ), 'amount' => $amount,
            'minimum' => max( $resourceDifficulty, $menuDifficulty - 10 ), 'roll' => $roll,
            'material' => $family === 'cloth' ? self::CLOTH : self::LEATHER,
        ];
    }
}
