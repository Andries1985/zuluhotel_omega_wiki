<?php

namespace MediaWiki\Extension\ZhoPolSync;

use MediaWiki\FileRepo\File\File;

final class NpcSearchPreview {
    private const DIRECTORY = 'zho-npc-search-previews';
    public const SIZE = 60;

    public static function directory(): string {
        global $wgUploadDirectory;
        return rtrim( $wgUploadDirectory, '/' ) . '/' . self::DIRECTORY;
    }

    public static function url( string $name ): string {
        global $wgUploadPath;
        return rtrim( $wgUploadPath, '/' ) . '/' . self::DIRECTORY . '/' . $name;
    }

    public static function fileName( File $file ): ?string {
        $sha1 = $file->getSha1();
        return is_string( $sha1 ) && preg_match( '/\A[a-z0-9]{31}\z/', $sha1 ) ? $sha1 . '.webp' : null;
    }
}
