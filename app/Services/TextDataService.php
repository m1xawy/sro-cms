<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Reader for the Silkroad client textdata files.
 *
 * Files are tab-separated and come in two layouts:
 *
 *   iSRO:  service, id, StrID, KOR, ..., ENG (column 9), ...
 *   vSRO:  service, StrID, KOR, ..., ENG (column 8), ...
 *
 * Short custom vSRO records can also be service, StrID, value. Descriptions
 * can contain real newlines, so records are split on the next record header
 * instead of on every line break.
 */
class TextDataService
{
    private const CACHE_KEY = 'sro_textdata_index';

    private const CACHE_VERSION = 'v2';

    protected string $textDataPath;

    /** @var array<string, string>|null */
    protected ?array $texts = null;

    /** @var array{ID: array<int, object>, MOptName128: array<string, array<int, object>>}|null */
    protected ?array $magicOptions = null;

    /** @var array<int, array<int, int>>|null */
    protected ?array $itemAbilities = null;

    /** @var array<int, array<int, object>>|null */
    protected ?array $optionsByLink = null;

    public function __construct(?string $textDataPath = null)
    {
        $this->textDataPath = $textDataPath
            ?? self::resolveDirectory(public_path('SRO/Media/server_dep/silkroad/textdata'))
            ?? public_path('SRO/Media/server_dep/silkroad/textdata');
    }

    /**
     * Resolve a directory path case-insensitively (public/SRO vs public/sro).
     */
    private static function resolveDirectory(string $path): ?string
    {
        if (is_dir($path)) {
            return $path;
        }

        $normalized = str_replace('\\', '/', rtrim($path, '/\\'));
        $prefix = '';

        if (str_starts_with($normalized, '/')) {
            $prefix = '/';
            $normalized = ltrim($normalized, '/');
        } elseif (preg_match('/^[A-Za-z]:/', $normalized, $match)) {
            $prefix = $match[0].'/';
            $normalized = ltrim(substr($normalized, 2), '/');
        }

        $current = str_starts_with($path, '/') || $prefix !== '' ? rtrim($prefix, '/') : '.';

        foreach (explode('/', $normalized) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                $current = dirname($current);
                continue;
            }

            $candidate = rtrim($current, '/').'/'.$segment;

            if (file_exists($candidate)) {
                $current = $candidate;
                continue;
            }

            $found = null;
            $parent = is_dir($current) ? $current : dirname($current);

            foreach (@scandir($parent) ?: [] as $entry) {
                if ($entry !== '.' && $entry !== '..' && strcasecmp($entry, $segment) === 0) {
                    $found = rtrim($parent, '/').'/'.$entry;
                    break;
                }
            }

            if ($found === null) {
                return null;
            }

            $current = $found;
        }

        return is_dir($current) ? $current : null;
    }

    /**
     * Resolve one client string by its StrID.
     */
    public function get(string $key): ?string
    {
        return $this->getMany([$key])[$key] ?? null;
    }

    /**
     * Resolve many client strings in one lookup, keyed by StrID.
     *
     * @param  array<int, string>  $keys
     * @return array<string, string> Only keys that exist in the textdata files.
     */
    public function getMany(array $keys): array
    {
        $texts = $this->load();
        $result = [];

        foreach ($keys as $key) {
            if (isset($texts[$key])) {
                $result[$key] = $texts[$key];
            }
        }

        return $result;
    }

    /**
     * Magic option definitions indexed by ID and by name + level.
     *
     * @return array{ID: array<int, object>, MOptName128: array<string, array<int, object>>}
     */
    public function getMagicOptions(): array
    {
        if ($this->magicOptions !== null) {
            return $this->magicOptions;
        }

        $files = $this->magicOptionFiles();

        return $this->magicOptions = $this->rememberTable('sro_magic_options', $files, function () use ($files) {
            $options = [];

            foreach ($files as $file) {
                foreach ($this->readTableFile($file) as $row) {
                    if (count($row) < 11) {
                        continue;
                    }

                    $option = (object) [
                        'Service' => (int) $row[0],
                        'ID' => (int) $row[1],
                        'MOptName128' => $row[2],
                        'AttrType' => $row[3],
                        'MLevel' => (int) $row[4],
                        'Prob' => (float) $row[5],
                        'Weight' => (int) $row[6],
                        'Param1' => (int) $row[7],
                        'Param2' => (int) $row[8],
                        'Param3' => (int) $row[9],
                        'Param4' => (int) $row[10],
                    ];

                    $options[$option->ID] = $option;
                }
            }

            ksort($options);

            $indexed = ['ID' => $options, 'MOptName128' => []];

            foreach ($options as $option) {
                $indexed['MOptName128'][$option->MOptName128][$option->MLevel] ??= $option;
            }

            return $indexed;
        });
    }

    /**
     * Ability link IDs keyed by RefItemID and ItemOptLevel.
     *
     * @return array<int, array<int, int>>
     */
    public function getItemAbilities(): array
    {
        if ($this->itemAbilities !== null) {
            return $this->itemAbilities;
        }

        $file = $this->findFile('refabilitybyitemoptleveldata.txt');
        $files = $file ? [$file] : [];

        return $this->itemAbilities = $this->rememberTable('sro_item_abilities', $files, function () use ($files) {
            $abilities = [];

            foreach ($files as $file) {
                foreach ($this->readTableFile($file) as $row) {
                    if (count($row) < 4) {
                        continue;
                    }

                    $abilities[(int) $row[2]][(int) $row[3]] = (int) $row[1];
                }
            }

            ksort($abilities);

            foreach ($abilities as &$levels) {
                ksort($levels);
            }
            unset($levels);

            return $abilities;
        });
    }

    /**
     * Magic option rows grouped by ability link ID.
     *
     * @return array<int, array<int, object>>
     */
    public function getOptionsByLink(): array
    {
        if ($this->optionsByLink !== null) {
            return $this->optionsByLink;
        }

        $file = $this->findFile('refmagicoptbyitemoptleveldata.txt');
        $files = $file ? [$file] : [];

        return $this->optionsByLink = $this->rememberTable('sro_magic_options_by_link', $files, function () use ($files) {
            $options = [];

            foreach ($files as $file) {
                foreach ($this->readTableFile($file) as $row) {
                    if (count($row) < 5) {
                        continue;
                    }

                    $link = (int) $row[0];
                    $options[$link][] = (object) [
                        'Link' => $link,
                        'RefMagicOptID' => (int) $row[1],
                        'MagicOptValue' => (int) $row[2],
                        'TooltipType' => (int) $row[3],
                        'TooltipCodename' => $row[4],
                    ];
                }
            }

            ksort($options);

            foreach ($options as &$rows) {
                usort($rows, static fn (object $a, object $b) => $a->RefMagicOptID <=> $b->RefMagicOptID);
            }
            unset($rows);

            return $options;
        });
    }

    /**
     * Load the cached text index, rebuilding it when the files change.
     *
     * @return array<string, string>
     */
    private function load(): array
    {
        if ($this->texts !== null) {
            return $this->texts;
        }

        $files = $this->files();

        if (empty($files)) {
            return $this->texts = [];
        }

        $fingerprint = $this->fingerprint($files);

        $cached = Cache::get(self::CACHE_KEY);

        if (is_array($cached) && ($cached['fingerprint'] ?? null) === $fingerprint) {
            return $this->texts = $cached['texts'];
        }

        $texts = $this->parse($files);
        Cache::forever(self::CACHE_KEY, ['fingerprint' => $fingerprint, 'texts' => $texts]);

        return $this->texts = $texts;
    }

    /**
     * @return array<int, string>
     */
    private function files(): array
    {
        if (! is_dir($this->textDataPath)) {
            return [];
        }

        $files = [];

        foreach (scandir($this->textDataPath) ?: [] as $name) {
            if (preg_match('/^textdata_.+\.txt$/i', $name)) {
                $files[] = $this->textDataPath.'/'.$name;
            }
        }

        sort($files);

        return $files;
    }

    /**
     * @param  array<int, string>  $files
     */
    private function rememberTable(string $cacheKey, array $files, callable $parser): array
    {
        $fingerprint = $this->fingerprint($files);
        $cached = Cache::get($cacheKey);

        if (is_array($cached) && ($cached['fingerprint'] ?? null) === $fingerprint) {
            return $cached['data'];
        }

        $data = $parser();
        Cache::forever($cacheKey, ['fingerprint' => $fingerprint, 'data' => $data]);

        return $data;
    }

    /**
     * @param  array<int, string>  $files
     */
    private function fingerprint(array $files): string
    {
        return self::CACHE_VERSION.':'.md5(implode('|', array_map(
            static fn (string $file) => basename($file).':'.@filemtime($file).':'.@filesize($file),
            $files,
        )));
    }

    /**
     * @return array<int, string>
     */
    private function magicOptionFiles(): array
    {
        if (! is_dir($this->textDataPath)) {
            return [];
        }

        $files = [];

        foreach (scandir($this->textDataPath) ?: [] as $name) {
            if (preg_match('/^magicoption(?:_\d+)?\.txt$/i', $name)) {
                $files[] = $this->textDataPath.'/'.$name;
            }
        }

        sort($files);

        return $files;
    }

    private function findFile(string $name): ?string
    {
        $path = $this->textDataPath.'/'.$name;

        if (is_file($path)) {
            return $path;
        }

        if (! is_dir($this->textDataPath)) {
            return null;
        }

        foreach (scandir($this->textDataPath) ?: [] as $file) {
            if (strcasecmp($file, $name) === 0) {
                return $this->textDataPath.'/'.$file;
            }
        }

        return null;
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function readTableFile(string $file): array
    {
        $raw = @file_get_contents($file);

        if ($raw === false || $raw === '') {
            return [];
        }

        $content = $this->decodeContent($raw);
        $rows = [];

        foreach (explode("\n", $content) as $line) {
            if ($line === '') {
                continue;
            }

            $rows[] = explode("\t", $line);
        }

        return $rows;
    }

    /**
     * Decode UTF-16LE/BE or UTF-8/ANSI textdata content to UTF-8.
     */
    private function decodeContent(string $raw): string
    {
        if (str_starts_with($raw, "\xFF\xFE")) {
            $content = @mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE');
        } elseif (str_starts_with($raw, "\xFE\xFF")) {
            $content = @mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
        } elseif (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $content = substr($raw, 3);
        } elseif (($encoding = $this->detectUtf16($raw)) !== null) {
            $content = @mb_convert_encoding($raw, 'UTF-8', $encoding);
        } elseif (mb_check_encoding($raw, 'UTF-8')) {
            $content = $raw;
        } else {
            $content = @mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }

        return str_replace(["\r\n", "\r"], "\n", (string) $content);
    }

    private function detectUtf16(string $raw): ?string
    {
        $sample = substr($raw, 0, 4096);
        $length = strlen($sample);

        if ($length < 2) {
            return null;
        }

        $evenNulls = 0;
        $oddNulls = 0;

        for ($i = 0; $i < $length; $i++) {
            if ($sample[$i] === "\0") {
                $i % 2 === 0 ? $evenNulls++ : $oddNulls++;
            }
        }

        $threshold = $length * 0.1;

        if ($oddNulls > $threshold && $oddNulls > $evenNulls) {
            return 'UTF-16LE';
        }

        if ($evenNulls > $threshold && $evenNulls > $oddNulls) {
            return 'UTF-16BE';
        }

        return null;
    }

    /**
     * @param  array<int, string>  $files
     * @return array<string, string>
     */
    private function parse(array $files): array
    {
        $texts = [];

        foreach ($files as $file) {
            $raw = @file_get_contents($file);

            if ($raw === false || $raw === '') {
                continue;
            }

            $content = ltrim($this->decodeContent($raw), "\n");
            $records = preg_split('/\n(?=\d+\t(?:\d+\t)?[^\t\n ]+\t)/', $content) ?: [];

            foreach ($records as $record) {
                if (! preg_match('/^(\d+)\t(?:\d+\t)?[^\t\n ]+\t/', $record)) {
                    continue;
                }

                $columns = explode("\t", $record);
                $second = trim($columns[1] ?? '');
                $third = trim($columns[2] ?? '');

                if ($second === '' || $third === '') {
                    continue;
                }

                // iSRO has an extra numeric ID column: service, id, StrID, ... ENG(9).
                if (ctype_digit($second) && ! ctype_digit($third)) {
                    $key = $third;
                    $value = trim($columns[9] ?? '');
                } else {
                    // vSRO classic: service, StrID, ... ENG(8); short custom records use service, StrID, value.
                    $key = $second;
                    $value = count($columns) >= 9
                        ? trim($columns[8] ?? '')
                        : trim($columns[2] ?? '');
                }

                if ($key !== '' && $value !== '' && $value !== '0') {
                    $texts[$key] = $value;
                }
            }
        }

        return $texts;
    }
}
