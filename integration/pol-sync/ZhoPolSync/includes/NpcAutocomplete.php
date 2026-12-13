<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\MediaWikiServices;
use MediaWiki\Rest\SimpleHandler;
use Wikimedia\ParamValidator\ParamValidator;

final class NpcAutocomplete extends SimpleHandler {
    public function needsWriteAccess(): bool {
        return false;
    }

    public function getParamSettings(): array {
        return [
            'q' => [ self::PARAM_SOURCE => 'query', ParamValidator::PARAM_TYPE => 'string',
                ParamValidator::PARAM_REQUIRED => true ],
            'shard' => [ self::PARAM_SOURCE => 'query',
                ParamValidator::PARAM_TYPE => [ ...array_keys( CatalogShard::LABELS ), CatalogShard::ALL_SEARCH ],
                ParamValidator::PARAM_DEFAULT => CatalogShard::ALL_SEARCH ],
            'limit' => [ self::PARAM_SOURCE => 'query', ParamValidator::PARAM_TYPE => 'integer',
                ParamValidator::PARAM_DEFAULT => 10 ],
        ];
    }

    public function run() {
        $params = $this->getValidatedParams();
        $term = trim( preg_replace( '/^npc:\s*/i', '', ltrim( $params['q'] ) ) );
        $shard = $params['shard'];
        $pages = [];
        if ( preg_match( "/^[\pL\pN][\pL\pN ._\/'-]{1,79}$/uD", $term ) ) {
            $limit = max( 1, min( 10, $params['limit'] ) );
            $rows = NpcVariants::search( $term, $shard, 0, $limit );
            $titles = [];
            $services = MediaWikiServices::getInstance();
            $batch = $services->getLinkBatchFactory()->newLinkBatch();
            foreach ( $rows as $row ) {
                $title = Catalog::publicTitle( 'npc', $row->entity_key );
                $titles[$row->entity_key] = $title;
                $batch->addObj( $title );
            }
            $batch->execute();

            $identities = [];
            foreach ( $rows as $row ) {
                $title = $titles[$row->entity_key];
                $id = $title->getId();
                if ( $id && $this->getAuthority()->probablyCan( 'read', $title ) ) {
                    $identities[$id] = $title;
                    $pages[$id] = [
                        'id' => $id,
                        'key' => $title->getPrefixedDBkey(),
                        'title' => NpcVariants::listingLabel( $row->entity_key, $row->label ),
                        'description' => CatalogShard::LABELS[CatalogShard::forKey( $row->entity_key )],
                        'url' => $title->getLocalURL(),
                        'thumbnail' => null,
                    ];
                }
            }
            $thumbnails = [];
            NpcSearchThumbnails::provide( $identities, $thumbnails );
            foreach ( $thumbnails as $id => $thumbnail ) {
                $pages[$id]['thumbnail'] = [
                    'url' => $thumbnail->getUrl(),
                    'width' => $thumbnail->getWidth(),
                    'height' => $thumbnail->getHeight(),
                ];
            }
        }
        $response = $this->getResponseFactory()->createJson( [ 'pages' => array_values( $pages ) ] );
        $response->setHeader( 'Cache-Control', 'private, max-age=60' );
        return $response;
    }
}
