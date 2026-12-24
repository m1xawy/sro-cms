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

    /** @var array{ID: array<int, object>, MOptName128: array<string, array<int, object>>}|null */
    protected ?array $magicOptions = null;

    /** @var array<int, array<int, int>>|null */
    protected ?array $itemAbilities = null;

    /** @var array<int, array<int, object>>|null */
    protected ?array $optionsByLink = null;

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
            if (preg_match('/^textdata_(?:object|equip&skill)_\d+\.txt$/i', $name)) {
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
        return md5(implode('|', array_map(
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
            if (preg_match('/^magicoption_\d+\.txt$/i', $name)) {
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

        if (str_starts_with($raw, "\xFF\xFE")) {
            $raw = substr($raw, 2);
        }

        $content = str_replace(["\r\n", "\r"], "\n", mb_convert_encoding($raw, 'UTF-8', 'UTF-16LE'));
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
