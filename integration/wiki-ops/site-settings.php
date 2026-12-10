<?php

// Include after the installer's site settings so these production values take precedence.
$wgMainCacheType = CACHE_ACCEL;
$wgParserCacheType = CACHE_DB;
$wgMessageCacheType = CACHE_NONE;
$wgLocalisationCacheConf['store'] = 'files';
$wgLocalisationCacheConf['storeDirectory'] = '/var/www/html/cache';
$wgDefaultSkin = 'vector-2022';
