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
            ( PHP_SAPI === 'cli' && $user->getName() === User::MAINTENANCE_SCRIPT_USER ) ||
            ( ( $user->getName() === 'ZhoPolSync' ||
                ( PHP_SAPI === 'cli' && $user->getName() === 'Zho catalog installer' ) ) &&
                $user->isAllowed( 'pol-sync' ) && $user->isAllowed( 'skip-moderation' ) ) ||
            $this->canSkipInAllNamespaces( $affectedNamespaces );
    }
}
