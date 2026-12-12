<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * Reader for Silkroad .ddj textures, used for item icons.
 *
 * A .ddj file ("JMXVDDJ 1000") is a small container around a DDS image:
 *
 *   0x00  char[12]  "JMXVDDJ 1000"
 *   0x0C  u32       payload size in bytes
 *   0x10  u32       texture type (3 = 2D texture)
 *   0x14  byte[]    DDS file (header + mip 0)
 *
 * The icons under public/SRO/Media/icon are a mix of uncompressed 32-bit
 * (A8R8G8B8 / X8R8G8B8), uncompressed 16-bit (A1R5G5B5 / R5G6B5) and DXT1/3/5.
 * Browsers cannot display DDS, so getItemIconPath() decodes the .ddj and caches
 * a PNG next to it, returning the relative .png path the views already expect.
 */
class DDJService
{
    /** Root of the extracted Media folder, served from public/. */
    protected string $mediaPath;

    /** Root of the icon folder (public/SRO/Media/icon). */
    protected string $iconPath;

    /** Resolved icon paths for the current request (assoc file => png path). */
    protected array $resolvedIcons = [];

    /**
     * Create a new DDJ service instance.
     */
    public function __construct()
    {
        $this->mediaPath = public_path('SRO/Media');
        $this->iconPath = $this->mediaPath.'/icon';
    }

    /**
     * Resolve the icon of an item and return a browser-readable relative path.
     *
     * AssocFileIcon128 holds paths like "item\etc\hp_potion_01.ddj" (relative to
     * SRO/Media/icon) or "xxx" when the item has no icon. The .ddj is converted to
     * a PNG on first use and the PNG is reused afterwards.
     *
     * The returned path is relative to SRO/Media/icon, e.g. "item/etc/hp_potion_01.png",
     * or a data URI when the icon folder is not writable.
     */
    public function getItemIconPath(string $assocFile): string
    {
        $assocFile = trim($assocFile);

        if (isset($this->resolvedIcons[$assocFile])) {
            return $this->resolvedIcons[$assocFile];
        }

        $relative = $this->normalizeIconPath($assocFile);

        if ($relative !== null) {
            $ddj = $this->iconPath.'/'.$relative.'.ddj';

            if (is_file($ddj)) {
                $pngRelative = $relative.'.png';
                $png = $this->iconPath.'/'.$pngRelative;

                if ($this->ensurePng($ddj, $png)) {
                    return $this->resolvedIcons[$assocFile] = $pngRelative;
                }

                // The icon folder may be read-only: return the PNG inline instead.
                $inline = $this->pngData($ddj);
                if ($inline !== null) {
                    return $this->resolvedIcons[$assocFile] = 'data:image/png;base64,'.base64_encode($inline);
                }
            }
        }

        return $this->resolvedIcons[$assocFile] = $this->defaultIcon();
    }

    /**
     * Fallback icon ("icon_default.ddj"), cached like a normal icon.
     */
    protected function defaultIcon(): string
    {
        $ddj = $this->iconPath.'/icon_default.ddj';
        $png = $this->iconPath.'/icon_default.png';

        if ($this->ensurePng($ddj, $png)) {
            return 'icon_default.png';
        }

        $inline = $this->pngData($ddj);

        return $inline !== null
            ? 'data:image/png;base64,'.base64_encode($inline)
            : 'icon_default.png';
    }

    /**
     * Turn an AssocFileIcon128 value into a path relative to SRO/Media/icon,
     * without extension. Returns null when the value is empty, "xxx" or unsafe.
     */
    protected function normalizeIconPath(string $assocFile): ?string
    {
        $path = str_replace('\\', '/', $assocFile);
        $path = trim($path);

        if ($path === '' || strcasecmp($path, 'xxx') === 0) {
            return null;
        }

        $path = preg_replace('/\.(ddj|dds|png)$/i', '', $path);
        $path = strtolower($path);
        $path = preg_replace('#^(?:sro/)?media/icon/#', '', $path);
        $path = preg_replace('#^icon/#', '', $path);
        $path = ltrim($path, '/');

        if ($path === '' || str_contains($path, '..') || str_contains($path, "\0")) {
            return null;
        }

        return $path;
    }

    /**
     * Make sure a PNG cache exists for the .ddj and is newer than it.
     */
    protected function ensurePng(string $ddj, string $png): bool
    {
        if (! is_file($ddj)) {
            return false;
        }

        if (is_file($png)) {
            $pngTime = @filemtime($png);
            $ddjTime = @filemtime($ddj);
            if ($pngTime !== false && $ddjTime !== false && $pngTime >= $ddjTime) {
                return true;
            }
        }

        $data = $this->pngData($ddj);
        if ($data === null) {
            return false;
        }

        File::ensureDirectoryExists(dirname($png));

        $tmp = $png.'.'.getmypid().'.tmp';
        if (@file_put_contents($tmp, $data) === false) {
            return false;
        }

        if (! @rename($tmp, $png)) {
            @unlink($tmp);

            return false;
        }

        return true;
    }

    /**
     * Decode a .ddj file into a GD PNG (binary).
     */
    public function pngData(string $ddjPath): ?string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }

        $icon = $this->readIcon($ddjPath);
        if ($icon === null) {
            return null;
        }

        $width = $icon['width'];
        $height = $icon['height'];
        $rgba = $icon['rgba'];

        $image = imagecreatetruecolor($width, $height);
        if ($image === false) {
            return null;
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);

        $colors = [];

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $offset = ($y * $width + $x) * 4;
                $r = ord($rgba[$offset]);
                $g = ord($rgba[$offset + 1]);
                $b = ord($rgba[$offset + 2]);
                $a = ord($rgba[$offset + 3]);

                $key = ($a << 24) | ($r << 16) | ($g << 8) | $b;
                if (! isset($colors[$key])) {
                    // GD alpha: 0 = opaque, 127 = fully transparent.
                    $colors[$key] = imagecolorallocatealpha($image, $r, $g, $b, 127 - (int) round($a * 127 / 255));
                }

                imagesetpixel($image, $x, $y, $colors[$key]);
            }
        }

        ob_start();
        imagepng($image, null, 6);
        $png = ob_get_clean();
        imagedestroy($image);

        return $png !== false ? $png : null;
    }

    /**
     * Decode a .ddj file into ['width' => int, 'height' => int, 'rgba' => binary RGBA].
     */
    public function readIcon(string $ddjPath): ?array
    {
        if (! is_file($ddjPath)) {
            return null;
        }

        $data = @file_get_contents($ddjPath);
        if ($data === false || strlen($data) < 148) {
            return null;
        }

        if (substr($data, 0, 12) !== 'JMXVDDJ 1000') {
            Log::debug("DDJ signature mismatch: {$ddjPath}");

            return null;
        }

        $payloadSize = self::u32($data, 12);
        $textureType = self::u32($data, 16);

        if ($textureType !== 3) {
            return null; // only 2D textures can be icons
        }

        $dds = $payloadSize > 0 ? substr($data, 20, $payloadSize) : substr($data, 20);

        if (strlen($dds) < 128 || substr($dds, 0, 4) !== 'DDS ') {
            Log::debug("DDJ payload is not a DDS file: {$ddjPath}");

            return null;
        }

        return $this->decodeDds($dds);
    }

    /**
     * Decode a DDS file (mip 0) into raw RGBA pixels.
     */
    protected function decodeDds(string $dds): ?array
    {
        $height = self::u32($dds, 12);
        $width = self::u32($dds, 16);

        if ($width < 1 || $height < 1 || $width > 4096 || $height > 4096) {
            return null;
        }

        $pixelFlags = self::u32($dds, 80);
        $fourCc = substr($dds, 84, 4);
        $data = substr($dds, 128);

        if (($pixelFlags & 0x4) !== 0) { // DDPF_FOURCC
            return match ($fourCc) {
                'DXT1' => $this->decodeDxt1($data, $width, $height),
                'DXT3' => $this->decodeDxt3($data, $width, $height),
                'DXT5' => $this->decodeDxt5($data, $width, $height),
                default => null,
            };
        }

        if (($pixelFlags & 0x40) !== 0) { // DDPF_RGB
            return $this->decodeRaw(
                $data,
                $width,
                $height,
                self::u32($dds, 88),
                self::u32($dds, 92),
                self::u32($dds, 96),
                self::u32($dds, 100),
                self::u32($dds, 104),
            );
        }

        return null;
    }

    /**
     * Uncompressed 32-bit (A8R8G8B8 / X8R8G8B8) or 16-bit (A1R5G5B5 / R5G6B5).
     */
    protected function decodeRaw(
        string $data,
        int $width,
        int $height,
        int $bitCount,
        int $rMask,
        int $gMask,
        int $bMask,
        int $aMask,
    ): ?array {
        $bytesPerPixel = $bitCount >> 3;

        if ($bytesPerPixel !== 2 && $bytesPerPixel !== 4) {
            return null;
        }

        $out = str_repeat("\0", $width * $height * 4);
        $length = strlen($data);
        $index = 0;

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++, $index++) {
                $offset = $index * $bytesPerPixel;
                if ($offset + $bytesPerPixel > $length) {
                    break 2;
                }

                $value = $bytesPerPixel === 4
                    ? self::u32($data, $offset)
                    : self::u16($data, $offset);

                self::setPixel(
                    $out,
                    $width,
                    $x,
                    $y,
                    self::channel($value, $rMask),
                    self::channel($value, $gMask),
                    self::channel($value, $bMask),
                    $aMask === 0 ? 255 : self::channel($value, $aMask),
                );
            }
        }

        return ['width' => $width, 'height' => $height, 'rgba' => $out];
    }

    /**
     * DXT1: 8-byte blocks, 1-bit alpha in the 3-colour mode.
     */
    protected function decodeDxt1(string $data, int $width, int $height): array
    {
        $out = str_repeat("\0", $width * $height * 4);
        $blocksX = intdiv($width + 3, 4);
        $blocksY = intdiv($height + 3, 4);
        $length = strlen($data);
        $offset = 0;

        for ($by = 0; $by < $blocksY; $by++) {
            for ($bx = 0; $bx < $blocksX; $bx++) {
                if ($offset + 8 > $length) {
                    break 2;
                }

                $colors = $this->dxtColors(
                    self::u16($data, $offset),
                    self::u16($data, $offset + 2),
                    false,
                );
                $bits = self::u32($data, $offset + 4);
                $offset += 8;

                for ($py = 0; $py < 4; $py++) {
                    for ($px = 0; $px < 4; $px++) {
                        $x = $bx * 4 + $px;
                        $y = $by * 4 + $py;
                        if ($x >= $width || $y >= $height) {
                            continue;
                        }

                        $color = $colors[($bits >> (2 * ($py * 4 + $px))) & 0x3];
                        self::setPixel($out, $width, $x, $y, $color[0], $color[1], $color[2], $color[3]);
                    }
                }
            }
        }

        return ['width' => $width, 'height' => $height, 'rgba' => $out];
    }

    /**
     * DXT3: 8-byte explicit alpha + 8-byte colour block (always 4 colours).
     */
    protected function decodeDxt3(string $data, int $width, int $height): array
    {
        $out = str_repeat("\0", $width * $height * 4);
        $blocksX = intdiv($width + 3, 4);
        $blocksY = intdiv($height + 3, 4);
        $length = strlen($data);
        $offset = 0;

        for ($by = 0; $by < $blocksY; $by++) {
            for ($bx = 0; $bx < $blocksX; $bx++) {
                if ($offset + 16 > $length) {
                    break 2;
                }

                $colors = $this->dxtColors(
                    self::u16($data, $offset + 8),
                    self::u16($data, $offset + 10),
                    true,
                );
                $bits = self::u32($data, $offset + 12);

                for ($py = 0; $py < 4; $py++) {
                    for ($px = 0; $px < 4; $px++) {
                        $x = $bx * 4 + $px;
                        $y = $by * 4 + $py;
                        if ($x >= $width || $y >= $height) {
                            continue;
                        }

                        $pixel = $py * 4 + $px;
                        $alpha = (ord($data[$offset + ($pixel >> 1)]) >> (($pixel & 1) * 4)) & 0xF;
                        $color = $colors[($bits >> (2 * $pixel)) & 0x3];
                        self::setPixel($out, $width, $x, $y, $color[0], $color[1], $color[2], $alpha * 17);
                    }
                }

                $offset += 16;
            }
        }

        return ['width' => $width, 'height' => $height, 'rgba' => $out];
    }

    /**
     * DXT5: 8-byte interpolated alpha + 8-byte colour block (always 4 colours).
     */
    protected function decodeDxt5(string $data, int $width, int $height): array
    {
        $out = str_repeat("\0", $width * $height * 4);
        $blocksX = intdiv($width + 3, 4);
        $blocksY = intdiv($height + 3, 4);
        $length = strlen($data);
        $offset = 0;

        for ($by = 0; $by < $blocksY; $by++) {
            for ($bx = 0; $bx < $blocksX; $bx++) {
                if ($offset + 16 > $length) {
                    break 2;
                }

                $alpha0 = ord($data[$offset]);
                $alpha1 = ord($data[$offset + 1]);
                $alphaBits = self::u48($data, $offset + 2);
                $alphas = $this->dxt5Alphas($alpha0, $alpha1);

                $colors = $this->dxtColors(
                    self::u16($data, $offset + 8),
                    self::u16($data, $offset + 10),
                    true,
                );
                $bits = self::u32($data, $offset + 12);

                for ($py = 0; $py < 4; $py++) {
                    for ($px = 0; $px < 4; $px++) {
                        $x = $bx * 4 + $px;
                        $y = $by * 4 + $py;
                        if ($x >= $width || $y >= $height) {
                            continue;
                        }

                        $pixel = $py * 4 + $px;
                        $alpha = $alphas[($alphaBits >> (3 * $pixel)) & 0x7];
                        $color = $colors[($bits >> (2 * $pixel)) & 0x3];
                        self::setPixel($out, $width, $x, $y, $color[0], $color[1], $color[2], $alpha);
                    }
                }

                $offset += 16;
            }
        }

        return ['width' => $width, 'height' => $height, 'rgba' => $out];
    }

    /**
     * Four RGBA colours of a DXT colour block.
     *
     * @return array<int, array{0:int,1:int,2:int,3:int}>
     */
    protected function dxtColors(int $c0, int $c1, bool $forceFour): array
    {
        $p0 = self::rgb565($c0);
        $p1 = self::rgb565($c1);

        if ($forceFour || $c0 > $c1) {
            return [
                $p0,
                $p1,
                [
                    (int) round((2 * $p0[0] + $p1[0]) / 3),
                    (int) round((2 * $p0[1] + $p1[1]) / 3),
                    (int) round((2 * $p0[2] + $p1[2]) / 3),
                    255,
                ],
                [
                    (int) round(($p0[0] + 2 * $p1[0]) / 3),
                    (int) round(($p0[1] + 2 * $p1[1]) / 3),
                    (int) round(($p0[2] + 2 * $p1[2]) / 3),
                    255,
                ],
            ];
        }

        return [
            $p0,
            $p1,
            [
                (int) round(($p0[0] + $p1[0]) / 2),
                (int) round(($p0[1] + $p1[1]) / 2),
                (int) round(($p0[2] + $p1[2]) / 2),
                255,
            ],
            [0, 0, 0, 0],
        ];
    }

    /**
     * Eight alpha values of a DXT5 alpha block.
     *
     * @return array<int, int>
     */
    protected function dxt5Alphas(int $a0, int $a1): array
    {
        if ($a0 > $a1) {
            return [
                $a0,
                $a1,
                (int) round((6 * $a0 + $a1) / 7),
                (int) round((5 * $a0 + 2 * $a1) / 7),
                (int) round((4 * $a0 + 3 * $a1) / 7),
                (int) round((3 * $a0 + 4 * $a1) / 7),
                (int) round((2 * $a0 + 5 * $a1) / 7),
                (int) round(($a0 + 6 * $a1) / 7),
            ];
        }

        return [
            $a0,
            $a1,
            (int) round((4 * $a0 + $a1) / 5),
            (int) round((3 * $a0 + 2 * $a1) / 5),
            (int) round((2 * $a0 + 3 * $a1) / 5),
            (int) round(($a0 + 4 * $a1) / 5),
            0,
            255,
        ];
    }

    /**
     * Scale a masked colour channel to 0..255.
     */
    protected static function channel(int $value, int $mask): int
    {
        if ($mask === 0) {
            return 255;
        }

        $shift = 0;
        while ($shift < 32 && (($mask >> $shift) & 1) === 0) {
            $shift++;
        }

        $max = $mask >> $shift;
        if ($max === 0) {
            return 0;
        }

        $channel = ($value & $mask) >> $shift;

        return intdiv($channel * 255 + intdiv($max, 2), $max);
    }

    /**
     * R5G6B5 -> RGBA.
     *
     * @return array{0:int,1:int,2:int,3:int}
     */
    protected static function rgb565(int $value): array
    {
        return [
            intdiv((($value >> 11) & 0x1F) * 255 + 15, 31),
            intdiv((($value >> 5) & 0x3F) * 255 + 31, 63),
            intdiv(($value & 0x1F) * 255 + 15, 31),
            255,
        ];
    }

    protected static function setPixel(
        string &$out,
        int $width,
        int $x,
        int $y,
        int $r,
        int $g,
        int $b,
        int $a,
    ): void {
        $offset = ($y * $width + $x) * 4;
        $out[$offset] = chr($r);
        $out[$offset + 1] = chr($g);
        $out[$offset + 2] = chr($b);
        $out[$offset + 3] = chr($a);
    }

    protected static function u16(string $data, int $offset): int
    {
        return ord($data[$offset]) | (ord($data[$offset + 1]) << 8);
    }

    protected static function u32(string $data, int $offset): int
    {
        return ord($data[$offset])
            | (ord($data[$offset + 1]) << 8)
            | (ord($data[$offset + 2]) << 16)
            | (ord($data[$offset + 3]) << 24);
    }

    protected static function u48(string $data, int $offset): int
    {
        return ord($data[$offset])
            | (ord($data[$offset + 1]) << 8)
            | (ord($data[$offset + 2]) << 16)
            | (ord($data[$offset + 3]) << 24)
            | (ord($data[$offset + 4]) << 32)
            | (ord($data[$offset + 5]) << 40);
    }

    /**
     * Get the full path to a .ddj file.
     */
    public function getDDJPath(string $relativePath): ?string
    {
        $fullPath = $this->mediaPath.'/'.ltrim(str_replace('\\', '/', $relativePath), '/');

        if (File::exists($fullPath)) {
            return $fullPath;
        }

        Log::debug("DDJ file not found: {$fullPath}");

        return null;
    }

    /**
     * Check if a .ddj file exists.
     */
    public function hasDDJ(string $relativePath): bool
    {
        $fullPath = $this->mediaPath.'/'.ltrim(str_replace('\\', '/', $relativePath), '/');

        return File::exists($fullPath);
    }

    /**
     * Get all .ddj files in a directory, without extension.
     *
     * @return array<int, string>
     */
    public function getAllDDJ(string $directory = 'icon'): array
    {
        $dirPath = $this->mediaPath.'/'.ltrim(str_replace('\\', '/', $directory), '/');

        if (! is_dir($dirPath)) {
            return [];
        }

        $ddjFiles = [];

        foreach (File::files($dirPath) as $file) {
            if (strtolower($file->getExtension()) !== 'ddj') {
                continue;
            }

            $ddjFiles[] = strtolower($file->getBasename('.ddj'));
        }

        return $ddjFiles;
    }

    /**
     * Resolve an AssocFileIcon128 value to its .ddj file (relative to SRO/Media).
     */
    public function resolveIconFromAssocFile(string $assocFile): string
    {
        $relative = $this->normalizeIconPath($assocFile);

        if ($relative !== null && is_file($this->iconPath.'/'.$relative.'.ddj')) {
            return 'icon/'.$relative.'.ddj';
        }

        return 'icon/icon_default.ddj';
    }
}
