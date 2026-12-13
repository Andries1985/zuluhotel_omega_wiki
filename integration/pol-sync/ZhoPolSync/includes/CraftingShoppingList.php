<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Html\Html;

final class CraftingShoppingList {
    public static function actions( string $name, int $quantity, array $materials ): string {
        $plan = json_encode( [
            'label' => number_format( $quantity ) . ' × ' . $name,
            'materials' => $materials,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE );
        return Html::rawElement( 'div', [ 'id' => 'zho-shopping-actions', 'class' => 'zho-crafting-actions', 'hidden' => true ],
            Html::element( 'button', [
                'id' => 'zho-shopping-add', 'class' => 'zho-crafting-entry', 'type' => 'button', 'data-plan' => $plan,
            ], 'Add to shopping list' ) .
            Html::element( 'a', [ 'href' => '#zho-shopping-list' ], 'View shopping list' ) .
            Html::element( 'span', [ 'id' => 'zho-shopping-add-status', 'role' => 'status' ] ) );
    }

    public static function panel( string $shard ): string {
        return Html::rawElement( 'section', [
            'id' => 'zho-shopping-list', 'class' => 'zho-pol-record zho-crafting-card zho-shopping-list', 'hidden' => true,
            'data-shard' => $shard, 'data-shard-label' => CatalogShard::LABELS[$shard],
            'data-material-sources' => json_encode( CraftingMaterialSources::forShard( $shard ), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE ),
        ], Html::rawElement( 'header', [ 'class' => 'zho-shopping-header' ],
            Html::rawElement( 'div', [], Html::element( 'h2', [], 'Shopping list' ) .
                Html::element( 'p', [ 'id' => 'zho-shopping-storage' ], 'Saved in this browser for ' . CatalogShard::LABELS[$shard] . '.' ) ) .
            Html::element( 'button', [
                'id' => 'zho-shopping-copy', 'type' => 'button', 'class' => 'zho-crafting-entry', 'hidden' => true,
            ], 'Copy remaining' ) ) .
            Html::element( 'p', [ 'id' => 'zho-shopping-status', 'role' => 'status' ] ) .
            Html::element( 'p', [ 'id' => 'zho-shopping-empty' ], 'Add a recipe plan to start your list.' ) .
            Html::rawElement( 'div', [ 'id' => 'zho-shopping-contents', 'hidden' => true ],
                Html::element( 'textarea', [
                    'id' => 'zho-shopping-copy-text', 'hidden' => true, 'readonly' => true, 'rows' => 6,
                    'aria-label' => 'Shopping list text',
                ] ) .
                Html::element( 'h3', [ 'id' => 'zho-shopping-materials-heading' ], 'Materials' ) .
                Html::rawElement( 'table', [
                    'class' => 'zho-shopping-inventory', 'aria-labelledby' => 'zho-shopping-materials-heading',
                ], Html::rawElement( 'thead', [], Html::rawElement( 'tr', [],
                    Html::element( 'th', [ 'scope' => 'col' ], 'Material' ) .
                    Html::element( 'th', [ 'scope' => 'col' ], 'Required' ) .
                    Html::element( 'th', [ 'scope' => 'col' ], 'On hand' ) .
                    Html::element( 'th', [ 'scope' => 'col' ], 'Still needed' )
                ) ) . Html::element( 'tbody', [ 'id' => 'zho-shopping-totals' ] ) ) .
                Html::element( 'p', [ 'id' => 'zho-shopping-covered', 'hidden' => true, 'role' => 'status' ],
                    'You have all the materials for these plans.' ) .
                Html::rawElement( 'div', [ 'class' => 'zho-shopping-plans-header' ],
                    Html::element( 'h3', [], 'Saved plans' ) .
                    Html::element( 'button', [ 'id' => 'zho-shopping-clear', 'type' => 'button', 'class' => 'zho-crafting-secondary' ],
                        'Clear shopping list' ) ) .
                Html::element( 'ul', [ 'id' => 'zho-shopping-plans', 'role' => 'list' ] )
            )
        );
    }
}
