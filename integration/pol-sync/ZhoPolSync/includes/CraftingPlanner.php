<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Html\Html;
use MediaWiki\SpecialPage\SpecialPage;

final class CraftingPlanner {
    public const PROFESSIONS = [ 'smithing' => 'Blacksmithy', 'tailoring' => 'Tailoring', 'carpentry' => 'Carpentry' ];

    public static function navigation( string $shard, string $current = '' ): string {
        $links = '';
        foreach ( self::PROFESSIONS as $kind => $name ) {
            $links .= Html::element( 'a', [
                'href' => CatalogShard::catalogUrl( $shard, $kind ),
                'aria-current' => $current === $kind ? 'page' : null,
            ], $current === '' ? "$name planner" : $name );
        }
        $links .= CraftOfOmega::link( $shard );
        return Html::rawElement( 'nav', [ 'class' => 'zho-pol-nav zho-pol-shards', 'aria-label' => 'Crafting profession' ], $links );
    }

    public static function link( string $shard, string $kind ): string {
        return Html::element( 'a', [
            'class' => 'zho-crafting-entry', 'href' => CatalogShard::catalogUrl( $shard, $kind ),
        ], 'Open ' . self::PROFESSIONS[$kind] . ' planner' );
    }

    public static function recipeProperties( object $row ): array {
        return array_change_key_case( array_column( json_decode( $row->detail ?? '', true )['properties'] ?? [], 1, 0 ) );
    }

    public static function recipeAction( object $row ): string {
        $plan = self::plan( $row );
        return $plan === null ? '' : Html::rawElement( 'div', [ 'class' => 'zho-crafting-actions' ],
            self::planButton( $plan, 'Plan this recipe' ) );
    }

    public static function itemActions( object $item ): string {
        if ( !(int)$item->objtype ) {
            return '';
        }
        $rows = Catalog::search( 'recipe', '', CatalogShard::forKey( $item->entity_key ),
            [ 'entity_key', 'label', 'profession', 'skill_min', 'detail', 'is_active' ] )
            ->andWhere( [ 'item_id' => (int)$item->objtype, 'profession' => [ 'blacksmithy', 'tailoring', 'carpentry' ] ] )
            ->caller( __METHOD__ )->fetchResultSet();
        $plans = [];
        foreach ( $rows as $row ) {
            $plan = self::plan( $row );
            if ( $plan !== null ) {
                $plans[$row->entity_key] = $plan;
            }
        }
        return count( $plans ) === 1 ? self::planButton( reset( $plans ), 'Plan this recipe' ) : '';
    }

    private static function plan( object $row ): ?array {
        if ( !(int)$row->is_active ) {
            return null;
        }
        [ $kind, $recipe ] = match ( $row->profession ) {
            'blacksmithy' => [ 'smithing', BlacksmithyPlanner::recipe( $row ) ],
            'tailoring' => [ 'tailoring', TailoringPlanner::recipe( $row ) ],
            'carpentry' => [ 'carpentry', CarpentryPlanner::recipe( $row ) ],
            default => [ '', null ],
        };
        if ( $recipe === null ) {
            return null;
        }
        $params = [ 'shard' => CatalogShard::forKey( $row->entity_key ), 'type' => $kind, 'recipe' => $row->entity_key ];
        if ( $kind === 'tailoring' ) {
            $params['material'] = $recipe['material'];
        }
        return $params;
    }

    private static function planButton( array $plan, string $label ): string {
        return Html::element( 'a', [
            'class' => 'zho-crafting-entry',
            'href' => SpecialPage::getTitleFor( 'PolCatalog' )->getLocalURL( $plan ),
        ], $label );
    }

    public static function form( string $shard, string $kind, string $fields ): string {
        $title = SpecialPage::getTitleFor( 'PolCatalog' );
        return Html::rawElement( 'form', [
            'method' => 'get', 'action' => $title->getLocalURL(),
            'class' => "zho-catalog-search zho-crafting-form zho-crafting-form-$kind",
        ], Html::hidden( 'title', $title->getPrefixedText() ) . Html::hidden( 'type', $kind ) .
            Html::hidden( 'shard', $shard ) . $fields .
            Html::rawElement( 'div', [ 'class' => 'zho-crafting-submit' ],
                Html::element( 'button', [ 'type' => 'submit', 'class' => 'zho-crafting-secondary' ], 'Update plan' ) ) );
    }

    public static function workspace( string $shard, string $editor, string $result = '' ): string {
        return Html::rawElement( 'div', [ 'class' => 'zho-crafting-workspace' ],
            Html::rawElement( 'div', [ 'class' => 'zho-crafting-card zho-crafting-editor' ], $editor ) .
            Html::rawElement( 'div', [ 'class' => 'zho-crafting-results' ], $result . CraftingShoppingList::panel( $shard ) )
        );
    }

    public static function result(
        string $name, int $quantity, string $recipeKey, array $materials, string $requirements, string $sources, string $roll,
        string $previewLink = ''
    ): string {
        return Html::rawElement( 'section', [ 'class' => 'zho-pol-record zho-crafting-card zho-crafting-plan' ],
            Html::element( 'h2', [], 'Materials for ' . number_format( $quantity ) . ' × ' . $name ) .
            $requirements . self::materials( $materials ) . $sources .
            Html::rawElement( 'details', [ 'class' => 'zho-crafting-details' ],
                Html::element( 'summary', [], 'Crafting details' ) . Html::element( 'p', [], $roll .
                    ' Material totals use standard costs for successful crafts before Power Hour discounts.' ) ) .
            Html::rawElement( 'footer', [ 'class' => 'zho-crafting-plan-footer' ],
                CraftingShoppingList::actions( $name, $quantity, $materials ) .
                Html::element( 'a', [ 'href' => Catalog::publicTitle( 'recipe', $recipeKey )->getLocalURL() ], 'View recipe' ) .
                $previewLink
            ) );
    }

    public static function option( string $value, string $label, string $selected ): string {
        return Html::element( 'option', [ 'value' => $value, 'selected' => $selected === $value ], $label );
    }

    public static function select( string $name, string $label, string $options ): string {
        $id = "zho-crafting-$name";
        return Html::rawElement( 'div', [ 'class' => "zho-crafting-choice zho-crafting-field-$name" ],
            Html::element( 'label', [ 'for' => $id ], $label ) .
            Html::rawElement( 'select', [ 'name' => $name, 'id' => $id ], $options ) );
    }

    public static function numberInput( string $name, string $label, int $value, int $min = 0, string $hint = '' ): string {
        $id = "zho-crafting-$name";
        return Html::rawElement( 'div', [ 'class' => "zho-crafting-field-$name" ], Html::element( 'label', [ 'for' => $id ], $label ) .
            Html::input( $name, (string)$value, 'number', [
                'id' => $id, 'min' => $min, 'max' => 1000, 'aria-describedby' => $hint === '' ? null : "$id-help",
            ] ) . ( $hint === '' ? '' : Html::element( 'small', [ 'id' => "$id-help" ], $hint ) ) );
    }

    public static function status( array $levels, string $note = '' ): string {
        $ready = true;
        $items = '';
        foreach ( $levels as [ $name, $current, $minimum ] ) {
            $shortfall = $minimum - $current;
            $ready = $ready && $shortfall <= 0;
            $items .= Html::rawElement( 'li', [],
                Html::element( 'span', [], "$name $current / $minimum required" ) .
                ( $shortfall > 0 ?
                    Html::element( 'strong', [ 'class' => 'zho-crafting-shortfall' ], "$shortfall more needed" ) : '' ) );
        }
        return Html::rawElement( 'div', [ 'class' => 'zho-crafting-status' . ( $ready ? '' : ' is-locked' ) ],
            Html::element( 'h3', [], $ready ? 'Skill requirements met' : 'More skill required to attempt this recipe' ) .
            Html::rawElement( 'ul', [], $items ) . ( $note === '' ? '' : Html::element( 'p', [], $note ) ) );
    }

    public static function itemLink( string $key, string $label ): string {
        $item = Catalog::row( 'item', $key );
        return $item && (int)$item->is_active ? Html::element( 'a', [
            'href' => Catalog::publicTitle( 'item', $key )->getLocalURL(),
        ], $label ) : htmlspecialchars( $label );
    }

    public static function materials( array $materials ): string {
        $items = '';
        foreach ( $materials as $material ) {
            $items .= Html::rawElement( 'li', [],
                Html::rawElement( 'span', [], self::itemLink( $material['key'], $material['name'] ) ) .
                Html::element( 'strong', [ 'class' => 'zho-crafting-amount' ], '× ' . number_format( $material['amount'] ) ) );
        }
        return Html::rawElement( 'ul', [ 'class' => 'zho-crafting-materials', 'role' => 'list' ], $items );
    }
}
