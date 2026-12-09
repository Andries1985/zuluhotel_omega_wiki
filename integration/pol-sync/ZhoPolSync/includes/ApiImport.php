<?php

namespace MediaWiki\Extension\ZhoPolSync;

use CargoPopulateTableJob;
use MediaWiki\Api\ApiBase;
use Wikimedia\ParamValidator\ParamValidator;

final class ApiImport extends ApiBase {
    public function execute() {
        $this->checkUserRightsAny( 'pol-sync' );
        $raw = $this->extractRequestParams()['records'];
        $records = strlen( $raw ) <= 1000000 ? json_decode( $raw, true ) : null;
        if ( !is_array( $records ) || !array_is_list( $records ) || count( $records ) < 1 || count( $records ) > 50 ) {
            $this->dieWithError( [ 'zhopolsync-invalid', 'expected 1–50 records' ], 'invalidbatch' );
        }
        $seen = [];
        foreach ( $records as $record ) {
            $error = is_array( $record ) ? Catalog::validate( $record ) : 'expected an object';
            if ( $error !== '' ) {
                $this->dieWithError( [ 'zhopolsync-invalid', $error ], 'invalidrecord' );
            }
            $identity = $record['kind'] . '/' . $record['key'];
            if ( isset( $seen[$identity] ) ) {
                $this->dieWithError( [ 'zhopolsync-invalid', 'duplicate record in batch' ], 'duplicate' );
            }
            $seen[$identity] = true;
        }
        $response = [];
        foreach ( $records as $record ) {
            $kind = $record['kind'];
            $key = $record['key'];
            $type = Catalog::TYPES[$kind];
            $authority = $this->getAuthority();
            $recordTitle = Catalog::recordTitle( $kind, $key );
            $saved = PageWriter::save( $recordTitle,
                '{{' . $type[2] . 'Record|payload=' . Catalog::encode( $record ) . '}}',
                $authority, false );
            if ( $saved === 'unchanged' && ( Catalog::row( $kind, $key )->record_hash ?? null ) !== $record['hash'] ) {
                $job = new CargoPopulateTableJob( $recordTitle, [
                    'dbTableName' => $type[2], 'replaceOldRows' => true
                ] );
                if ( !$job->run() ) {
                    $saved = 'failed';
                }
            }
            $stub = 'skipped';
            $title = Catalog::publicTitle( $kind, $key );
            if ( $title && $record['active'] && $saved !== 'failed' ) {
                // EDIT_NEW plus the parent revision guard keeps this create-only during races.
                $stub = PageWriter::save( $title, '', $authority, true );
            }
            $response[] = [ 'id' => $kind . '/' . $key, 'record' => $saved, 'stub' => $stub ];
        }
        $this->getResult()->addValue( null, $this->getModuleName(), $response );
    }

    public function getAllowedParams(): array {
        return [ 'records' => [ ParamValidator::PARAM_TYPE => 'string', ParamValidator::PARAM_REQUIRED => true ] ];
    }

    public function mustBePosted(): bool {
        return true;
    }

    public function needsToken(): string {
        return 'csrf';
    }

    public function isWriteMode(): bool {
        return true;
    }
}
