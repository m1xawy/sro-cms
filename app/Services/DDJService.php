<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * Service for handling .ddj (Dungeon Doodle Journal) texture/icon files.
 *
 * .ddj files are used for item icons, effects, and other 2D assets in SRO.
 * This service provides methods to resolve, validate, and retrieve ddj file paths.
 */
class DDJService
{
    /** @var string */
    protected $mediaPath;

    /** @var string */
    protected $iconPath;

    /**
     * Create a new DDJ service instance.
     */
    public function __construct()
    {
        $this->mediaPath = base_path('SRO/Media');
        $this->iconPath = public_path('SRO/Media/icon');
    }

    /**
     * Get the full path to a .ddj file.
     *
     * @param  string  $relativePath  Relative path within SRO/Media (e.g., 'icons/item1')
     * @return string|null  Full path to the .ddj file, or null if not found
     */
    public function getDDJPath(string $relativePath): ?string
    {
        $fullPath = $this->mediaPath . '/' . ltrim($relativePath, '/');

        if (File::exists($fullPath)) {
            return $fullPath;
        }

        Log::debug("DDJ file not found: {$fullPath}");

        return null;
    }

    /**
     * Get the icon path for an item based on its associated file.
     *
     * This handles the logic previously in InventoryService::getItemIcon():
     * - Strips extension, lowercases, appends .ddj
     * - Checks SRO/Media/icon/ directory
     *
     * @param  string  $assocFile  Associated file path (e.g., 'prim\\mtrl\\itemoption\\icon13.ddj')
     * @return string  Icon path (e.g., 'icon/icon13.ddj' or 'icon_default.png')
     */
    public function getItemIconPath(string $assocFile): string
    {
        $iconPath = str_replace('\\', '/', trim($assocFile));
        $iconPath = preg_replace('/\.ddj$/i', '', $iconPath);
        $iconPath = strtolower($iconPath);

        // Remove existing SRO/Media/icon/ prefix if present to avoid double-prefixing
        if (str_starts_with($iconPath, 'sro/media/icon/')) {
            $iconPath = substr($iconPath, strlen('sro/media/icon/'));
        } elseif (str_starts_with($iconPath, 'media/icon/')) {
            $iconPath = substr($iconPath, strlen('media/icon/'));
        }

        // Return just the relative path within SRO/Media/icon/
        // The frontend constructs the URL as: asset('sro/Media/icon/'.$item->ImgPath)
        if ($iconPath !== '') {
            return $iconPath . '.ddj';
        }

        return 'icon_default.png';
    }

    /**
     * Check if a .ddj file exists.
     *
     * @param  string  $relativePath  Relative path within SRO/Media
     * @return bool
     */
    public function hasDDJ(string $relativePath): bool
    {
        $fullPath = $this->mediaPath . '/' . ltrim($relativePath, '/');

        return File::exists($fullPath);
    }

    /**
     * Get all .ddj files in a directory.
     *
     * @param  string  $directory  Directory within SRO/Media (default: 'icon')
     * @return array  List of .ddj filenames without extension
     */
    public function getAllDDJ(string $directory = 'icon'): array
    {
        $dirPath = $this->mediaPath . '/' . ltrim($directory, '/');

        if (!is_dir($dirPath)) {
            return [];
        }

        $ddjFiles = [];

        foreach (File::files($dirPath) as $file) {
            $filename = File::basename($file, '.ddj');
            $ddjFiles[] = strtolower($filename);
        }

        return $ddjFiles;
    }

    /**
     * Resolve an icon path from an assocFile128 field.
     *
     * Common patterns handled:
     * - prim\mtrl\itemoption\icon13.ddj
     * - icons\item1.ddj
     * - textures\icon1.ddj
     * - prim\mtrl\itemoption\option_texture13.ddj
     *
     * @param  string  $assocFile  Associated file path from database
     * @return string  Resolved icon path suitable for asset loading
     */
    public function resolveIconFromAssocFile(string $assocFile): string
    {
        $path = str_replace('\\', '/', trim($assocFile));

        // Strip .ddj extension if present
        $path = preg_replace('/\.ddj$/i', '', $path);

        // Lowercase the path
        $path = strtolower($path);

        // Try SRO/Media/icon/ first
        $iconPath = "SRO/Media/icon/{$path}.ddj";

        if ($this->fileExistsRelativeTo($iconPath)) {
            return $iconPath;
        }

        // Try stripping various prefixes to find the file
        $patterns = [
            // Remove 'res/' prefix if present
            '/^res\//' => '',
            // Remove 'prim/' prefix if present
            '/^prim\//' => '',
            // Remove 'textures/' prefix if present
            '/^textures\//' => '',
            // Remove 'res/effects/' prefix if present
            '/^res\/effects\//' => '',
            // Remove 'effects/' prefix if present
            '/^effects\//' => '',
        ];

        foreach ($patterns as $pattern => $replace) {
            $testPath = preg_replace($pattern, $replace, $iconPath);
            if ($this->fileExistsRelativeTo($testPath)) {
                return $testPath;
            }
        }

        // Default fallback
        return 'SRO/Media/icon/icon_default.png';
    }

    /**
     * Check if a file exists relative to the media path.
     *
     * @param  string  $relativePath  Path relative to SRO/Media root
     * @return bool
     */
    private function fileExistsRelativeTo(string $relativePath): bool
    {
        $fullPath = $this->mediaPath . '/' . ltrim($relativePath, '/');

        return File::exists($fullPath);
    }
}