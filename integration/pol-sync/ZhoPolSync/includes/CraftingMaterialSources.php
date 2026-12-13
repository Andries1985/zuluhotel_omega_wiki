<?php

namespace MediaWiki\Extension\ZhoPolSync;

final class CraftingMaterialSources {
    public static function forShard( string $shard ): array {
        $prefix = $shard === CatalogShard::OMEGA25 ? 'omega25/' : '';
        $keys = array_map( static fn ( string $key ) => $prefix . $key,
            [ '0x1765', '0x1078', '0x1bdd', '0x0f7e', '0x0f95', ...array_keys( BlacksmithyPlanner::metals( $shard, $prefix ) ) ]
        );
        foreach ( [ '34', '44' ] as $id ) {
            $skill = Catalog::row( 'skill', $prefix . $id );
            $keys = array_merge( $keys, array_column( json_decode( $skill->detail ?? '', true )['craft_materials'] ?? [], 0 ) );
        }
        $rows = Catalog::query( 'item', [ 'entity_key' => array_unique( $keys ), 'is_active' => 1 ],
            [ 'entity_key', 'label', 'detail' ] )->caller( __METHOD__ )->fetchResultSet();
        $sources = [];
        $lumber = Catalog::publicTitle( 'skill', $prefix . '44' )->getLocalURL() . '#logs';
        foreach ( $rows as $item ) {
            $key = $item->entity_key;
            $url = Catalog::publicTitle( 'item', $key )->getLocalURL();
            $paths = PlayerItemCatalog::data( $item )['sources'] ?? [];
            $sources[$key] = [ 'url' => $url ];
            if ( in_array( '44', $paths['gather'] ?? [], true ) || $key === $prefix . '0x1bdd' ) {
                $sources[$key]['guide'] = [ 'url' => $lumber, 'name' => 'Lumberjacking' ];
            } elseif ( !empty( $paths['vendor'] ) ) {
                $sources[$key]['guide'] = [ 'url' => $url . '#zho-acquire-vendor', 'name' => 'Vendors' ];
            }
        }
        $bolt = $sources[$prefix . '0x0f95']['url'] ?? null;
        unset( $sources[$prefix . '0x0f95'] );
        if ( $bolt ) {
            $sources[$prefix . '0x1765']['alternative'] = [
                'url' => $bolt, 'name' => 'bolts of cloth', 'yield' => 50, 'verb' => 'Cut',
            ];
        }
        $ores = Catalog::search( 'item', '', $shard, [ 'entity_key', 'label', 'detail' ] )
            ->andWhere( [ 'source_path' => 'pkg/std/mining/itemdesc.cfg' ] )->caller( __METHOD__ )->fetchResultSet();
        $mining = Catalog::publicTitle( 'skill', $prefix . '45' )->getLocalURL() . '#ores';
        foreach ( $ores as $ore ) {
            $props = CraftingPlanner::recipeProperties( $ore );
            if ( !preg_match( '/^0x[0-9a-f]+$/iD', $props['smeltto'] ?? '' ) || (int)( $props['smeltdiff'] ?? 0 ) <= 0 ) {
                continue;
            }
            $key = $prefix . sprintf( '0x%04x', hexdec( substr( $props['smeltto'], 2 ) ) );
            if ( in_array( $key, $keys, true ) && !isset( $sources[$key]['alternative'] ) ) {
                $sources[$key]['guide'] = [ 'url' => $mining, 'name' => 'Mining and smelting' ];
                $sources[$key]['alternative'] = [
                    'url' => Catalog::publicTitle( 'item', $ore->entity_key )->getLocalURL(),
                    'name' => PlayerItemCatalog::label( $ore ), 'yield' => 1, 'verb' => 'Smelt',
                ];
            }
        }
        return $sources;
    }
}
