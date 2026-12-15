<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\SRO\Shard\RefObjCommon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class SettingController extends Controller
{
    /**
     * Fields the General tab submits as plain scalar rows.
     *
     * Kept next to the JSON map below so it is obvious which POST names are
     * accepted — anything not listed here or in jsonSettingDefaults() is
     * ignored instead of blindly written to the settings table.
     */
    private const SCALAR_KEYS = [
        'site_name', 'site_desc', 'site_url', 'site_favicon', 'site_logo',
        'site_background', 'max_player', 'fake_player', 'max_level',
        'dark_mode', 'default_locale', 'theme', 'timezone',
        'account_verify', 'disable_register', 'register_confirm',
        'duplicate_email', 'agree_terms',
    ];

    /**
     * Fields that make up the two aggregated JSON blobs. The widgets form posts
     * its custom list as "widgets_custom" so it does not collide with the
     * donate "custom" gateway.
     */
    private const WIDGET_FIELDS = [
        'discord', 'global_history', 'unique_history', 'top_player', 'top_guild',
        'item_plus', 'item_drop', 'pvp_kill', 'job_kill', 'server_info',
        'event_schedule', 'fortress_war', 'widgets_custom',
    ];

    // ---------------------------------------------------------------------
    // Pages
    // ---------------------------------------------------------------------

    public function index(): View
    {
        return view('admin.settings.index', $this->viewContext());
    }

    public function general(): View
    {
        return view('admin.settings.general', $this->viewContext());
    }

    public function widgets(): View
    {
        $context = $this->viewContext();
        $widgets = $context['widgets'];

        // The event schedule is a full snapshot once saved from the panel, so it
        // must not inherit config-file events the admin removed. Config defaults
        // are only used until the schedule has actually been saved (see helper).
        $widgets['event_schedule'] = $this->effectiveEventSchedule($widgets);

        $context['limitWidgets'] = [
            ['id' => 'global_history', 'label' => 'Global History'],
            ['id' => 'unique_history', 'label' => 'Unique History'],
            ['id' => 'top_player', 'label' => 'Top Player'],
            ['id' => 'top_guild', 'label' => 'Top Guild'],
            ['id' => 'item_plus', 'label' => 'Item Plus'],
            ['id' => 'item_drop', 'label' => 'Item Drop'],
            ['id' => 'pvp_kill', 'label' => 'PvP Kill'],
            ['id' => 'job_kill', 'label' => 'Job Kill'],
        ];

        $context['discord'] = $widgets['discord'] ?? ['enabled' => false, 'server_id' => '', 'channel_id' => '', 'theme' => 'dark'];
        $context['eventSchedule'] = $widgets['event_schedule'] ?? ['enabled' => false, 'names' => [], 'custom' => []];
        $context['fortressWar'] = $widgets['fortress_war'] ?? ['enabled' => false, 'names' => []];
        $context['serverInfo'] = $widgets['server_info'] ?? ['enabled' => false, 'data' => []];
        $context['customWidgets'] = $widgets['custom'] ?? [];

        return view('admin.settings.widgets', $context);
    }

    public function donate(): View
    {
        $context = $this->viewContext();
        $context['gateways'] = config('donate', []);

        $custom = config('donate.custom', []);
        $context['donateCustomDefaults'] = [
            'name' => $custom['name'] ?? 'Custom Donate',
            'currency' => $custom['currency'] ?? 'USD',
            'image' => $custom['image'] ?? 'images/custom.png',
        ];

        return view('admin.settings.donate', $context);
    }

    public function ranking(): View
    {
        $context = $this->viewContext();

        // Show config defaults (including sort) merged with saved values so the
        // form displays the effective order that the ranking page will use.
        $context['ranking']['menu'] = array_replace_recursive(
            config('ranking.menu', []),
            $context['ranking']['menu'] ?? []
        );
        $context['ranking']['job_menu'] = array_replace_recursive(
            config('ranking.job_menu', []),
            $context['ranking']['job_menu'] ?? []
        );

        return view('admin.settings.ranking', $context);
    }

    public function webApps(): View
    {
        return view('admin.settings.webapps', [
            'battlepass' => $this->jsonSetting('battlepass'),
            'ranking' => $this->jsonSetting('ingame_ranking'),
        ]);
    }

    /**
     * Lookup items by code name in _RefObjCommon (admin panel item search).
     * Accepts ?q= (partial code-name search) or ?id= (exact RefObjCommon ID).
     */
    public function itemLookup(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->role?->is_admin, 403);

        $inventoryService = app(\App\Services\InventoryService::class);

        $rows = [];
        $id = (int) $request->query('id');
        if ($id > 0) {
            $row = RefObjCommon::where('ID', $id)->first();
            if ($row) {
                $rows[] = $row;
            }
        } else {
            $q = trim((string) $request->query('q', ''));
            if ($q === '') {
                return response()->json([]);
            }

            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);

            $rows = RefObjCommon::whereRaw("CodeName128 LIKE ? ESCAPE '\\'", ["%{$escaped}%"])
                ->whereExists(function ($query) {
                    $query->selectRaw('1')
                        ->from('dbo._RefObjItem')
                        ->whereColumn('dbo._RefObjCommon.Link', 'ID');
                })
                ->orderByRaw('CASE WHEN CodeName128 = ? THEN 0 ELSE 1 END', [$q])
                ->orderBy('CodeName128')
                ->limit(20)
                ->get()
                ->all();
        }

        $ids = array_map(fn ($row) => (int) $row->ID, $rows);
        $itemsInfo = $inventoryService->getItemInfoByRefItem($ids);

        $items = [];
        foreach ($rows as $row) {
            $infoItem = $itemsInfo[(int) $row->ID] ?? null;

            $items[] = [
                'id' => (int) $row->ID,
                'codeName' => (string) $row->CodeName128,
                'name' => $infoItem?->ItemInfo->ItemName ?? 'Unknown Item',
                'icon' => $infoItem ? (string) $infoItem->ImgPath : '',
            ];
        }

        return response()->json($items);
    }

    // ---------------------------------------------------------------------
    // Update
    // ---------------------------------------------------------------------

    public function update(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()?->role?->is_admin, 403);

        $input = $request->except(['_token', '_method']);
        $toSave = [];

        // Donate gateways are one JSON row spread over several POST fields.
        $donateFields = array_keys(config('donate', []));
        if ($this->hasAnyKey($input, $donateFields)) {
            $donate = $this->jsonSetting('donate');

            foreach ($donateFields as $gateway) {
                $decoded = $this->decodeJson($input[$gateway] ?? null);
                if ($decoded !== null) {
                    $donate[$gateway] = $this->mergeAssoc($donate[$gateway] ?? [], $decoded);
                }
                unset($input[$gateway]);
            }

            $toSave['donate'] = json_encode($donate);
        }

        // Widgets are one JSON row spread over several POST fields too.
        if ($this->hasAnyKey($input, self::WIDGET_FIELDS)) {
            $widgets = $this->jsonSetting('widgets');

            foreach (self::WIDGET_FIELDS as $field) {
                $decoded = $this->decodeJson($input[$field] ?? null);
                if ($decoded !== null) {
                    $widgets[$field === 'widgets_custom' ? 'custom' : $field] = $decoded;
                }
                unset($input[$field]);
            }

            $toSave['widgets'] = json_encode($widgets);
        }

        // Remaining fields are either scalars or a single JSON blob.
        $jsonKeys = $this->jsonSettingDefaults();

        foreach ($input as $key => $value) {
            if (in_array($key, self::SCALAR_KEYS, true)) {
                $toSave[$key] = is_array($value) ? json_encode($value) : $value;

                continue;
            }

            if (! array_key_exists($key, $jsonKeys)) {
                continue; // unknown field — drop it
            }

            $decoded = $this->decodeJson($value);
            if ($decoded === null) {
                continue; // empty / malformed payload — keep the stored value
            }

            $toSave[$key] = json_encode($this->mergeJsonSetting($key, $decoded));
        }

        Setting::saveMany($toSave);
        Setting::flushCache();
        Cache::forget('battle_pass_tiers');

        // Drop previously cached in-game ranking results so edits apply immediately.
        foreach (array_keys($this->jsonSetting('ingame_ranking')['custom'] ?? []) as $rankingKey) {
            Cache::forget("ingame_ranking_{$rankingKey}");
        }

        return back()->with('success', __('Settings updated successfully.'));
    }

    // ---------------------------------------------------------------------
    // View context
    // ---------------------------------------------------------------------

    private function viewContext(): array
    {
        $data = Setting::cached()->toArray();

        $context = [
            'settings' => $this->mergeScalarSettings($data, config('global', [])),
            'themes' => $this->loadThemes(),
            'languages' => config('global.languages', []),
            'timezones' => \DateTimeZone::listIdentifiers(),
            'appUrl' => config('app.url'),
            'appName' => config('app.name'),
        ];

        // Every JSON setting is exposed under its own key, e.g. $server, $mail,
        // $widgets, $referral … so the views never have to know the defaults.
        foreach (array_keys($this->jsonSettingDefaults()) as $key) {
            $context[$key] = $this->jsonSetting($key);
        }

        return $context;
    }

    // ---------------------------------------------------------------------
    // Merge helpers
    // ---------------------------------------------------------------------

    /**
     * Default value for every JSON setting row, taken from config files.
     *
     * @return array<string, array>
     */
    private function jsonSettingDefaults(): array
    {
        return [
            'server' => config('global.server', []),
            'referral' => config('global.referral', []),
            'tickets' => config('global.tickets', []),
            'sliders' => config('global.slider', []),
            'footer' => config('global.footer', []),
            'mail' => [],
            'captcha' => config('captcha', []),
            'whatsapp' => config('services.whatsapp', []),
            'vote' => config('vote', []),
            'widgets' => config('widgets', []),
            'ranking' => config('ranking', []),
            'history' => config('global.logs', []),
            'cache' => config('global.cache', []),
            'donate' => config('donate', []),
            'battlepass' => config('ingame.battlepass', []),
            'ingame_ranking' => config('ingame.ranking', []),
        ];
    }

    /**
     * Combine a submitted JSON blob with what is already stored.
     *
     * Most blobs are full snapshots and replace the stored value outright.
     * A few keep sub-keys that the current tab does not render, so they merge
     * instead of wiping data the admin did not see.
     */
    private function mergeJsonSetting(string $key, array $incoming): array
    {
        $existing = $this->jsonSetting($key);

        return match ($key) {
            'server', 'cache' => array_merge($existing, $incoming),
            'battlepass' => array_merge($existing, $this->normalizeBattlePass($incoming)),
            'ingame_ranking' => array_merge($existing, array_intersect_key($incoming, ['custom' => true])),
            default => $incoming,
        };
    }

    /**
     * Merge scalar settings stored as individual DB rows.
     */
    private function mergeScalarSettings(array $data, array $defaults): array
    {
        foreach (self::SCALAR_KEYS as $key) {
            if (array_key_exists($key, $data)) {
                $defaults[$key] = $data[$key];
            }
        }

        return $defaults;
    }

    private function normalizeBattlePass(array $incoming): array
    {
        if (isset($incoming['tiers']) && is_array($incoming['tiers'])) {
            $incoming['tiers'] = $this->normalizeTiers($incoming['tiers']);
        }

        return $incoming;
    }

    /**
     * Sanitize submitted battle pass tiers into a clean indexed list:
     * positional order defines level, ids are re-numbered 1..N.
     */
    private function normalizeTiers(array $tiers): array
    {
        $clean = [];
        $position = 0;

        foreach ($tiers as $tier) {
            if (! is_array($tier)) {
                continue;
            }

            $position++;

            $clean[] = [
                'id' => $position,
                'points' => max(0, (int) ($tier['points'] ?? 0)),
                'free_item' => [
                    'id' => max(0, (int) ($tier['free_item']['id'] ?? 0)),
                    'qty' => max(1, (int) ($tier['free_item']['qty'] ?? 1)),
                ],
                'vip_item' => [
                    'id' => max(0, (int) ($tier['vip_item']['id'] ?? 0)),
                    'qty' => max(1, (int) ($tier['vip_item']['qty'] ?? 1)),
                ],
            ];
        }

        return $clean;
    }

    // ---------------------------------------------------------------------
    // Generic helpers
    // ---------------------------------------------------------------------

    /**
     * Read and decode one JSON setting row.
     */
    private function jsonSetting(string $key, ?array $default = null): array
    {
        $default ??= $this->jsonSettingDefaults()[$key] ?? [];
        $value = Setting::get($key, json_encode($default));
        $decoded = is_string($value) ? json_decode($value, true) : $value;

        return is_array($decoded) ? $decoded : $default;
    }

    /**
     * Merge two associative arrays, replacing any list values (package rows,
     * authorized IPs, …) outright so they never accumulate duplicates.
     */
    private function mergeAssoc(array $existing, array $incoming): array
    {
        foreach ($incoming as $key => $value) {
            if (is_array($value) && array_is_list($value)) {
                $existing[$key] = $value;
            } elseif (is_array($value) && isset($existing[$key]) && is_array($existing[$key])) {
                $existing[$key] = $this->mergeAssoc($existing[$key], $value);
            } else {
                $existing[$key] = $value;
            }
        }

        return $existing;
    }

    /**
     * Decode a submitted value that may already be an array (e.g. name="cache[x]").
     * Returns null when the value is empty or invalid so the caller can keep the
     * stored setting instead of overwriting it with nothing.
     */
    private function decodeJson(mixed $value): ?array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || $value === '') {
            return null;
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : null;
    }

    private function hasAnyKey(array $input, array $keys): bool
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $input)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The DB-saved event schedule is authoritative once it has been populated,
     * so events the admin removes are not re-injected from the config file.
     * Only while it has never been saved (both names and custom are empty) do
     * we fall back to the built-in config-file events.
     */
    private function effectiveEventSchedule(array $widgets): array
    {
        $saved = $widgets['event_schedule'] ?? null;

        if (! is_array($saved)) {
            return config('widgets.event_schedule', ['enabled' => false, 'names' => [], 'custom' => []]);
        }

        $names = $saved['names'] ?? [];
        $custom = $saved['custom'] ?? [];

        if (empty($names) && empty($custom)) {
            return array_replace_recursive(config('widgets.event_schedule', []), $saved);
        }

        return $saved;
    }

    private function loadThemes(): array
    {
        $path = resource_path('themes');

        if (! is_dir($path)) {
            return [];
        }

        return collect(scandir($path))
            ->reject(fn ($item) => in_array($item, ['.', '..']) || ! is_dir($path.'/'.$item))
            ->values()
            ->all();
    }
}
