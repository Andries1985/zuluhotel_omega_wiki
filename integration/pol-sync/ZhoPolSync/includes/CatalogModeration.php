<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\Moderation\ModerationCanSkip;
use MediaWiki\User\User;

final class CatalogModeration extends ModerationCanSkip {
    protected function canSkip( User $user, $permission, array $affectedNamespaces ) {
        if ( $permission !== 'skip-moderation' ) {
            return parent::canSkip( $user, $permission, $affectedNamespaces );
        }
        return !$this->options->get( 'ModerationEnable' ) ||
            $this->approveHook->isApprovingNow() ||
            ( in_array( $user->getName(), [ 'ZhoPolSync', 'Zho catalog installer' ], true ) &&
                $user->isAllowed( 'pol-sync' ) && $user->isAllowed( 'skip-moderation' ) ) ||
            $this->canSkipInAllNamespaces( $affectedNamespaces );
    }
}
