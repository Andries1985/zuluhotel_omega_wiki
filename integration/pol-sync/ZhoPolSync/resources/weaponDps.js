'use strict';

module.exports = function estimateDps( damage, weaponSpeed, dexterity, parameters ) {
	const range = /^(-?\d+(?:\.\d+)?)(?:–(-?\d+(?:\.\d+)?))?$/.exec( damage );
	const speed = Number( weaponSpeed );
	if ( !range || !Number.isFinite( speed ) || speed <= 0 ) {
		return '—';
	}
	// Match WeaponDps::estimate and WeaponDps::display in the server-rendered Finder.
	const secondsPerSwing = parameters.swingFactor / ( ( dexterity + parameters.dexterityOffset ) * speed );
	const estimate = ( Number( range[ 1 ] ) + Number( range[ 2 ] ?? range[ 1 ] ) ) / 2 / secondsPerSwing;
	const rounded = Math.floor( Math.abs( estimate ) * 10 + 0.5 ) / 10;
	return ( estimate < 0 ? -rounded : rounded ).toFixed( 1 );
};
