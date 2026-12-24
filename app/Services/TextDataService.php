<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Reader for the Silkroad client textdata files.
 *
 * Each TextData_*.txt file is UTF-16LE, tab-separated and contains records like:
 *
 *   service, id, StrID, KOR, ..., ENG (column 9), ...
 *
 * Descriptions can contain real newlines, so records are split on the next
 * "service\tid\tStrID\t" header instead of on every line break.
 */
class TextDataService
{
    private const CACHE_KEY = 'sro_textdata_index';

    protected string $textDataPath;

    /** @var array<string, string>|null */
    protected ?array $texts = null;

    public function __construct(?string $textDataPath = null)
    {
        $this->textDataPath = $textDataPath ?? public_path('SRO/Media/server_dep/silkroad/textdata');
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

        $fingerprint = md5(implode('|', array_map(
            static fn (string $file) => basename($file).':'.@filemtime($file).':'.@filesize($file),
            $files,
        )));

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
            if (preg_match('/^textdata_(?:object|equip&skill)_\d+\.txt$/i', $name)) {
                $files[] = $this->textDataPath.'/'.$name;
            }
        }

        sort($files);

        return $files;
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

            if (str_starts_with($raw, "\xFF\xFE")) {
                $raw = substr($raw, 2);
            }

            $content = str_replace(["\r\n", "\r"], "\n", mb_convert_encoding($raw, 'UTF-8', 'UTF-16LE'));
            $records = preg_split('/\n(?=\d+\t\d+\t[^\t\n]+\t)/', $content) ?: [];

            foreach ($records as $record) {
                if (! preg_match('/^\d+\t\d+\t([^\t\n]+)\t/', $record)) {
                    continue;
                }

                $columns = explode("\t", $record);
                $value = trim($columns[9] ?? '');

                if ($value !== '' && $value !== '0') {
                    $texts[$columns[2]] = $value;
                }
            }
        }

        return $texts;
    }
}
