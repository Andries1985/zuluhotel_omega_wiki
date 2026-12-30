<?php

namespace MediaWiki\Extension\ZhoPolSync;

final class WeaponDps {
    public const DEFAULT_DEXTERITY = 100;
    public const MAX_DEXTERITY = 6000;
    public const DEXTERITY_OFFSET = 100;
    public const SWING_FACTOR = 15000;

    public static function parameters(): array {
        return [
            'swingFactor' => self::SWING_FACTOR, 'dexterityOffset' => self::DEXTERITY_OFFSET,
            'defaultDexterity' => self::DEFAULT_DEXTERITY, 'maxDexterity' => self::MAX_DEXTERITY,
        ];
    }

    public static function estimate( string $damage, ?int $speed, int $dexterity ): ?float {
        if ( $speed === null || $speed <= 0 ||
            !preg_match( '/^(-?\d+(?:\.\d+)?)(?:–(-?\d+(?:\.\d+)?))?$/D', $damage, $range )
        ) {
            return null;
        }
        // Keep the estimate and display in sync with resources/weaponDps.js.
        $secondsPerSwing = self::SWING_FACTOR / ( ( $dexterity + self::DEXTERITY_OFFSET ) * $speed );
        $averageDamage = ( (float)$range[1] + (float)( $range[2] ?? $range[1] ) ) / 2;
        return $averageDamage / $secondsPerSwing;
    }

    public static function rounded( float $estimate ): float {
        $rounded = floor( abs( $estimate ) * 10 + 0.5 ) / 10;
        return $estimate < 0 ? -$rounded : $rounded;
    }

    public static function display( ?float $estimate ): string {
        return $estimate === null ? '—' : number_format( self::rounded( $estimate ), 1, '.', '' );
    }
}
