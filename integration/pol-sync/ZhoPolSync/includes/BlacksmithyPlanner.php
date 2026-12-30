<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Html\Html;
use MediaWiki\Request\WebRequest;

final class BlacksmithyPlanner {
    public static function render( string $shard, WebRequest $request ): string {
        $prefix = $shard === CatalogShard::OMEGA25 ? 'omega25/' : '';
        $mining = Catalog::publicTitle( 'skill', $prefix . '45' )->getLocalURL();
        $metals = self::metals( $shard, $prefix );
        if ( !$metals ) {
            return CraftingPlanner::workspace( $shard, Html::element( 'p', [], 'Blacksmithy material data is unavailable.' ) );
        }
        $metalKey = $request->getVal( 'metal', '0x6011' );
        if ( !isset( $metals[$metalKey] ) ) {
            $metalKey = array_key_first( $metals );
        }
        $metalDifficulty = $metals[$metalKey][1];
        $smithing = max( 0, min( 1000, (int)$request->getVal( 'smithing', '0' ) ) );
        $tinkering = max( 0, min( 1000, (int)$request->getVal( 'tinkering', '0' ) ) );
        $quantity = max( 1, min( 1000, (int)$request->getVal( 'qty', '1' ) ) );
        $recipeKey = $request->getVal( 'recipe', '' );
        $recipes = self::recipes( $shard, $metalDifficulty );
        $groups = [ 'Within your skill levels' => '', 'Need more skill' => '' ];
        foreach ( $recipes as $key => $recipe ) {
            $group = self::meetsRequirements( $recipe, $smithing, $tinkering ) ? 'Within your skill levels' : 'Need more skill';
            $groups[$group] .= CraftingPlanner::option( $key, $recipe['label'] . ' · ' . self::requirements( $recipe ), $recipeKey );
        }
        $recipeOptions = CraftingPlanner::option( '', 'Choose a recipe', $recipeKey );
        foreach ( $groups as $label => $options ) {
            if ( $options !== '' ) {
                $recipeOptions .= Html::rawElement( 'optgroup', [ 'label' => $label ], $options );
            }
        }
        $metalOptions = '';
        foreach ( $metals as $key => [ $name ] ) {
            $metalOptions .= CraftingPlanner::option( $key, $name, $metalKey );
        }
        $form = CraftingPlanner::form( $shard, 'smithing',
            CraftingPlanner::numberInput( 'smithing', 'Effective Blacksmithy', $smithing ) .
            CraftingPlanner::numberInput( 'tinkering', 'Effective Tinkering', $tinkering, 0, 'Only used for bone armor recipes.' ) .
            CraftingPlanner::select( 'metal', 'Ingot grade', $metalOptions ) .
            CraftingPlanner::select( 'recipe', 'Recipe', $recipeOptions ) .
            CraftingPlanner::numberInput( 'qty', 'Quantity', $quantity, 1 ) );
        $station = $shard === CatalogShard::OMEGA25 ?
            'Smith near an anvil. To make bone armor, target bones with the smithing tool first, then choose your ingots.' :
            'Use a smithing tool near a forge and anvil.';
        $output = Html::element( 'p', [], 'Enter your current in-game skill values, then choose an ingot grade and recipe. ' .
            $station ) . $form;
        if ( !isset( $recipes[$recipeKey] ) ) {
            return CraftingPlanner::workspace( $shard, $output . ( $recipeKey === '' ? '' :
                Html::element( 'p', [], 'That recipe is unavailable on the selected shard.' ) ) );
        }
        return CraftingPlanner::workspace( $shard, $output, self::checklist(
            $recipes[$recipeKey], $recipeKey, $prefix, $metalKey, $metals[$metalKey], $mining, $quantity, $smithing, $tinkering
        ) );
    }

    public static function metals( string $shard, string $prefix ): array {
        $skill = Catalog::row( 'skill', $prefix . '7' );
        $metals = json_decode( $skill->detail ?? '', true )['smithing_metals'] ?? [];
        if ( !$metals ) {
            $fallback = json_decode( file_get_contents( dirname( __DIR__ ) . '/smithing-metals.json' ) ?: '', true );
            $metals = $fallback[$shard] ?? [];
        }
        uasort( $metals, static fn ( array $a, array $b ) => ( $a[1] <=> $b[1] ) ?: strnatcasecmp( $a[0], $b[0] ) );
        return $metals;
    }

    public static function recipes( string $shard, int $metalDifficulty ): array {
        $rows = Catalog::search( 'recipe', '', $shard, [ 'entity_key', 'label', 'skill_min', 'detail' ] )
            ->andWhere( [ 'profession' => 'blacksmithy' ] )->caller( __METHOD__ )->fetchResultSet();
        $recipes = [];
        foreach ( $rows as $row ) {
            $recipe = self::recipe( $row, $metalDifficulty );
            if ( $recipe !== null ) {
                $recipes[$row->entity_key] = $recipe;
            }
        }
        uasort( $recipes, static fn ( array $a, array $b ) =>
            ( $a['minSmithing'] <=> $b['minSmithing'] ) ?: ( $a['minTinkering'] <=> $b['minTinkering'] ) ?:
            strnatcasecmp( $a['label'], $b['label'] )
        );
        return $recipes;
    }

    public static function recipe( object $row, int $metalDifficulty = 0 ): ?array {
        $legacy = CatalogShard::forKey( $row->entity_key ) === CatalogShard::OMEGA25;
        $props = CraftingPlanner::recipeProperties( $row );
        $amount = (int)( $props['material'] ?? 0 );
        $bone = $legacy ? (int)( $props['type'] ?? 0 ) === 99 : strcasecmp( $props['material2type'] ?? '', 'Bone' ) === 0;
        $bones = $bone ? ( $legacy ? $amount : (int)( $props['material2'] ?? 0 ) ) : 0;
        if ( $amount <= 0 || $row->skill_min === null || ( $bone && $bones <= 0 ) ||
            ( $legacy ? (int)( $props['type'] ?? 0 ) <= 0 : strcasecmp( $props['materialtype'] ?? '', 'Ingot' ) !== 0 ) ||
            ( !$legacy && ( isset( $props['requirescprop'] ) || isset( $props['material3'] ) || isset( $props['material4'] ) ||
                ( isset( $props['material2type'] ) && !$bone ) ||
                ( $bone && (int)( $props['coskillid'] ?? 0 ) !== 37 ) ||
                ( !$bone && isset( $props['coskillid'] ) ) ) )
        ) {
            return null;
        }
        $difficulty = (int)$row->skill_min + intdiv( $metalDifficulty, 3 );
        $menuDifficulty = min( $legacy ? 140 : 150, max( 1, $difficulty ) );
        $secondary = $legacy ? $menuDifficulty : min( 150, max( 1, (int)( $props['coskill'] ?? 0 ) ) );
        return [
            'label' => Catalog::displayName( $row->label ), 'ingots' => $amount, 'bones' => $bones,
            'minSmithing' => max( $metalDifficulty, $menuDifficulty - 10 ),
            'minTinkering' => $bone ? max( 0, $secondary - 10 ) : 0,
            'roll' => min( 150, max( 1, $difficulty ) ),
        ];
    }

    private static function meetsRequirements( array $recipe, int $smithing, int $tinkering ): bool {
        return $smithing >= $recipe['minSmithing'] && $tinkering >= $recipe['minTinkering'];
    }

    private static function requirements( array $recipe ): string {
        return 'Blacksmithy ' . $recipe['minSmithing'] .
            ( $recipe['minTinkering'] > 0 ? ', Tinkering ' . $recipe['minTinkering'] : '' );
    }

    private static function checklist(
        array $recipe, string $recipeKey, string $prefix, string $metalKey, array $grade, string $mining,
        int $quantity, int $smithing, int $tinkering
    ): string {
        [ $metal, $metalDifficulty ] = $grade;
        $ingots = $recipe['ingots'] * $quantity;
        $ingredients = [ [ 'key' => $prefix . $metalKey, 'name' => "$metal ingots", 'amount' => $ingots ] ];
        if ( $recipe['bones'] > 0 ) {
            $ingredients[] = [ 'key' => $prefix . '0x0f7e', 'name' => 'Bones', 'amount' => $recipe['bones'] * $quantity ];
        }
        $ore = self::oreSource( $prefix, $metalKey );
        $miningLink = Html::element( 'a', [ 'href' => $mining ], 'Mining and smelting' );
        $oreNote = $ore === null ? '' : Html::rawElement( 'p', [],
            'Starting from ore? Smelt ' . number_format( $ingots ) . ' × ' .
            CraftingPlanner::itemLink( $ore->entity_key, Catalog::displayName( $ore->label ) ) .
            " to get the ingots above (1:1 on success). $miningLink." );
        $skillLevels = [ [ 'Blacksmithy', $smithing, $recipe['minSmithing'] ] ];
        if ( $recipe['minTinkering'] > 0 ) {
            $skillLevels[] = [ 'Tinkering', $tinkering, $recipe['minTinkering'] ];
        }
        $gradeNote = $smithing < $metalDifficulty ?
            "$metal ingots require Blacksmithy $metalDifficulty before you can attempt any recipe with them." : '';
        $shard = CatalogShard::forKey( $recipeKey );
        $weapon = CraftOfOmega::recipeWeaponKeys( $shard )[$recipeKey] ?? null;
        return CraftingPlanner::result(
            $recipe['label'], $quantity, $recipeKey, $ingredients,
            CraftingPlanner::status( $skillLevels, $gradeNote ), $oreNote,
            'The Blacksmithy roll uses difficulty ' . $recipe['roll'] . ' once you meet the skill requirements.',
            $weapon === null ? '' : CraftOfOmega::craftedLink( $shard, $weapon, $metalKey )
        );
    }

    private static function oreSource( string $prefix, string $metalKey ): ?object {
        $rows = Catalog::search( 'item', '', CatalogShard::forKey( $prefix ), [ 'entity_key', 'label', 'detail' ] )
            ->andWhere( [ 'source_path' => 'pkg/std/mining/itemdesc.cfg' ] )->caller( __METHOD__ )->fetchResultSet();
        foreach ( $rows as $row ) {
            $props = array_change_key_case( array_column( json_decode( $row->detail ?? '', true )['properties'] ?? [], 1, 0 ) );
            if ( preg_match( '/^0x[0-9a-f]+$/iD', $props['smeltto'] ?? '' ) &&
                hexdec( substr( $props['smeltto'], 2 ) ) === hexdec( substr( $metalKey, 2 ) ) &&
                (int)( $props['smeltdiff'] ?? 0 ) > 0
            ) {
                return $row;
            }
        }
        return null;
    }

}
