<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Api\ApiBase;
use Wikimedia\ParamValidator\ParamValidator;

final class ApiStatus extends ApiBase {
    public function execute() {
        $this->checkUserRightsAny( 'pol-sync' );
        $ids = explode( '|', $this->extractRequestParams()['ids'] );
        if ( count( $ids ) > 50 ) {
            $this->dieWithError( [ 'zhopolsync-invalid', 'expected at most 50 IDs' ], 'invalidbatch' );
        }
        $response = [];
        foreach ( $ids as $id ) {
            [ $kind, $key ] = array_pad( explode( '/', $id, 2 ), 2, '' );
            if ( !isset( Catalog::TYPES[$kind] ) || !Catalog::validKey( $key ) ) {
                $this->dieWithError( [ 'zhopolsync-invalid', 'invalid ID' ], 'invalidid' );
            }
            $row = Catalog::row( $kind, $key );
            $public = Catalog::publicTitle( $kind, $key );
            $response[] = [
                'id' => $id, 'hash' => $row->record_hash ?? null,
                'protected_exists' => (bool)Catalog::recordTitle( $kind, $key )->getArticleID(),
                'stub_exists' => $public === null || (bool)$public->getArticleID()
            ];
        }
        $this->getResult()->addValue( null, $this->getModuleName(), $response );
    }

    public function getAllowedParams(): array {
        return [ 'ids' => [ ParamValidator::PARAM_TYPE => 'string', ParamValidator::PARAM_REQUIRED => true ] ];
    }
}
