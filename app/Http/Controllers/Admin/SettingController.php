<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\SRO\Shard\RefObjCommon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class SettingController extends Controller
{
    /**
     * Fields the General tab submits as plain scalar rows.
     */
    private const SCALAR_KEYS = [
        'site_name', 'site_desc', 'site_url', 'site_favicon', 'site_logo',
        'site_background', 'max_player', 'fake_player', 'max_level',
        'flood_limit', 'dark_mode', 'default_locale', 'theme', 'timezone',
        'account_verify', 'disable_register', 'register_confirm',
        'duplicate_email', 'agree_terms', 'app_debug',
    ];

    /**
     * Fields that make up the two aggregated JSON blobs.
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
        return view('admin.settings.index');
    }

    public function clearCache(): RedirectResponse
    {
        abort_unless(auth()->user()?->role?->is_admin, 403);

        Artisan::call('optimize:clear');
        Setting::flushCache();

        return back()->with('success', __('All caches have been cleared!'));
    }

    public function general(): View
    {
        $data = Setting::cached()->toArray();

        $settings = config('global', []);
        foreach (self::SCALAR_KEYS as $key) {
            if (array_key_exists($key, $data)) {
                $settings[$key] = $data[$key];
            }
        }

        $settings['app_debug'] ??= config('app.debug') ? 1 : 0;

        $path = resource_path('themes');
        $themes = [];
        if (is_dir($path)) {
            $themes = collect(scandir($path))
                ->reject(fn ($item) => in_array($item, ['.', '..']) || ! is_dir($path.'/'.$item))
                ->values()
                ->all();
        }

        $context = [
            'settings' => $settings,
            'themes' => $themes,
            'languages' => config('global.languages', []),
            'timezones' => \DateTimeZone::listIdentifiers(),
            'appUrl' => config('app.url'),
            'appName' => config('app.name'),
        ];

        $jsonDefaults = [
            'server' => config('global.server', []),
            'referral' => config('global.referral', []),
            'tickets' => config('global.tickets', []),
            'sliders' => config('global.slider', []),
            'footer' => config('global.footer', []),
            'mail' => [],
            'captcha' => config('captcha', []),
            'whatsapp' => config('services.whatsapp', []),
            'vote' => config('vote', []),
            'history' => config('global.history', []),
            'cache' => config('global.cache', []),
        ];

        foreach ($jsonDefaults as $key => $default) {
            $value = Setting::get($key, json_encode($default));
            $decoded = is_string($value) ? json_decode($value, true) : $value;
            $context[$key] = is_array($decoded) ? $decoded : $default;
        }

        $context['vote'] = array_replace_recursive($jsonDefaults['vote'], $context['vote']);

        return view('admin.settings.general', $context);
    }

    public function widgets(): View
    {
        $defaultWidgets = config('widgets', []);
        $value = Setting::get('widgets', json_encode($defaultWidgets));
        $decoded = is_string($value) ? json_decode($value, true) : $value;
        $widgets = is_array($decoded) ? $decoded : $defaultWidgets;

        // The event schedule is a full snapshot once saved from the panel, so it
        // must not inherit config-file events the admin removed. Config defaults
        // are only used until the schedule has actually been saved.
        $saved = $widgets['event_schedule'] ?? null;
        if (! is_array($saved)) {
            $widgets['event_schedule'] = config('widgets.event_schedule', ['enabled' => false, 'names' => [], 'custom' => []]);
        } else {
            $names = $saved['names'] ?? [];
            $custom = $saved['custom'] ?? [];
            $widgets['event_schedule'] = (empty($names) && empty($custom))
                ? array_replace_recursive(config('widgets.event_schedule', []), $saved)
                : $saved;
        }

        $context = [
            'widgets' => $widgets,
            'limitWidgets' => [
                ['id' => 'global_history', 'label' => 'Global History'],
                ['id' => 'unique_history', 'label' => 'Unique History'],
                ['id' => 'top_player', 'label' => 'Top Player'],
                ['id' => 'top_guild', 'label' => 'Top Guild'],
                ['id' => 'item_plus', 'label' => 'Item Plus'],
                ['id' => 'item_drop', 'label' => 'Item Drop'],
                ['id' => 'pvp_kill', 'label' => 'PvP Kill'],
                ['id' => 'job_kill', 'label' => 'Job Kill'],
            ],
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
        $custom = config('donate.custom', []);

        return view('admin.settings.donate', [
            'gateways' => config('donate', []),
            'donateCustomDefaults' => [
                'name' => $custom['name'] ?? 'Custom Donate',
                'currency' => $custom['currency'] ?? 'USD',
                'image' => $custom['image'] ?? 'images/custom.png',
            ],
        ]);
    }

    public function ranking(): View
    {
        $default = config('ranking', []);
        $value = Setting::get('ranking', json_encode($default));
        $decoded = is_string($value) ? json_decode($value, true) : $value;
        $ranking = is_array($decoded) ? $decoded : $default;

        // Show config defaults (including sort) merged with saved values so the
        // form displays the effective order that the ranking page will use.
        $ranking['menu'] = array_replace_recursive(
            config('ranking.menu', []),
            $ranking['menu'] ?? []
        );
        $ranking['job_menu'] = array_replace_recursive(
            config('ranking.job_menu', []),
            $ranking['job_menu'] ?? []
        );
        $ranking['extra'] = array_replace_recursive(
            config('ranking.extra', []),
            $ranking['extra'] ?? []
        );

        return view('admin.settings.ranking', ['ranking' => $ranking]);
    }

    public function webApps(): View
    {
        $battlepassDefault = config('ingame.battlepass', []);
        $battlepassValue = Setting::get('battlepass', json_encode($battlepassDefault));
        $battlepassDecoded = is_string($battlepassValue) ? json_decode($battlepassValue, true) : $battlepassValue;
        $battlepass = is_array($battlepassDecoded) ? $battlepassDecoded : $battlepassDefault;

        $rankingDefault = config('ingame.ranking', []);
        $rankingValue = Setting::get('ingame_ranking', json_encode($rankingDefault));
        $rankingDecoded = is_string($rankingValue) ? json_decode($rankingValue, true) : $rankingValue;
        $ranking = is_array($rankingDecoded) ? $rankingDecoded : $rankingDefault;

        $fortressRankingDefault = config('ingame.fortress_ranking', []);
        $fortressRankingValue = Setting::get('ingame_fortress_ranking', json_encode($fortressRankingDefault));
        $fortressRankingDecoded = is_string($fortressRankingValue) ? json_decode($fortressRankingValue, true) : $fortressRankingValue;
        $fortressRanking = is_array($fortressRankingDecoded) ? $fortressRankingDecoded : $fortressRankingDefault;

        $bannerDefault = config('ingame.banner', []);
        $bannerValue = Setting::get('ingame_banner', json_encode($bannerDefault));
        $bannerDecoded = is_string($bannerValue) ? json_decode($bannerValue, true) : $bannerValue;
        $banner = is_array($bannerDecoded) ? $bannerDecoded : $bannerDefault;

        return view('admin.settings.webapps', [
            'battlepass' => $battlepass,
            'ranking' => $ranking,
            'fortressRanking' => $fortressRanking,
            'banner' => $banner,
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
        $itemsInfo = $inventoryService->convertItemList(
            RefObjCommon::joinItemData($ids)->get()->keyBy('ID')
        );

        $items = [];
        foreach ($rows as $row) {
            $infoItem = $itemsInfo->{(int) $row->ID} ?? null;

            $items[] = [
                'id' => (int) $row->ID,
                'codeName' => (string) $row->CodeName128,
                'name' => $infoItem?->Name ?? 'Unknown Item',
                'icon' => $infoItem ? (string) $infoItem->AssocFileIcon128 : '',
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

        $jsonDefaults = [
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
            'history' => config('global.history', []),
            'cache' => config('global.cache', []),
            'donate' => config('donate', []),
            'battlepass' => config('ingame.battlepass', []),
            'ingame_ranking' => config('ingame.ranking', []),
            'ingame_fortress_ranking' => config('ingame.fortress_ranking', []),
            'ingame_banner' => config('ingame.banner', []),
        ];

        $decode = function (mixed $value): ?array {
            if (is_array($value)) {
                return $value;
            }

            if (! is_string($value) || $value === '') {
                return null;
            }

            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : null;
        };

        $mergeAssoc = function (array $existing, array $incoming) use (&$mergeAssoc): array {
            foreach ($incoming as $key => $value) {
                if (is_array($value) && array_is_list($value)) {
                    $existing[$key] = $value;
                } elseif (is_array($value) && isset($existing[$key]) && is_array($existing[$key])) {
                    $existing[$key] = $mergeAssoc($existing[$key], $value);
                } else {
                    $existing[$key] = $value;
                }
            }

            return $existing;
        };

        $jsonSetting = function (string $key) use ($jsonDefaults): array {
            $default = $jsonDefaults[$key] ?? [];
            $value = Setting::get($key, json_encode($default));
            $decoded = is_string($value) ? json_decode($value, true) : $value;

            return is_array($decoded) ? $decoded : $default;
        };

        // Donate gateways are one JSON row spread over several POST fields.
        $donateFields = array_keys(config('donate', []));
        $hasDonateField = false;
        foreach ($donateFields as $field) {
            if (array_key_exists($field, $input)) {
                $hasDonateField = true;
                break;
            }
        }

        if ($hasDonateField) {
            $donate = $jsonSetting('donate');

            foreach ($donateFields as $gateway) {
                $decoded = $decode($input[$gateway] ?? null);
                if ($decoded !== null) {
                    $donate[$gateway] = $mergeAssoc($donate[$gateway] ?? [], $decoded);
                }
                unset($input[$gateway]);
            }

            $donate = array_intersect_key($donate, array_flip($donateFields));
            $toSave['donate'] = json_encode($donate);
        }

        // Widgets are one JSON row spread over several POST fields too.
        $hasWidgetField = false;
        foreach (self::WIDGET_FIELDS as $field) {
            if (array_key_exists($field, $input)) {
                $hasWidgetField = true;
                break;
            }
        }

        if ($hasWidgetField) {
            $widgets = $jsonSetting('widgets');

            foreach (self::WIDGET_FIELDS as $field) {
                $decoded = $decode($input[$field] ?? null);
                if ($decoded !== null) {
                    $widgets[$field === 'widgets_custom' ? 'custom' : $field] = $decoded;
                }
                unset($input[$field]);
            }

            $toSave['widgets'] = json_encode($widgets);
        }

        // Remaining fields are either scalars or a single JSON blob.
        foreach ($input as $key => $value) {
            if (in_array($key, self::SCALAR_KEYS, true)) {
                if ($key === 'flood_limit') {
                    $limit = is_numeric($value) ? (int) $value : 0;
                    $toSave[$key] = $limit > 0 ? (string) min($limit, 300) : 0;

                    continue;
                }

                if ($key === 'app_debug') {
                    $toSave[$key] = filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;

                    continue;
                }

                $toSave[$key] = is_array($value) ? json_encode($value) : $value;

                continue;
            }

            if (! array_key_exists($key, $jsonDefaults)) {
                continue; // unknown field — drop it
            }

            $decoded = $decode($value);
            if ($decoded === null) {
                continue; // empty / malformed payload — keep the stored value
            }

            if ($key === 'battlepass' && isset($decoded['tiers']) && is_array($decoded['tiers'])) {
                $clean = [];
                $position = 0;

                foreach ($decoded['tiers'] as $tier) {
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

                $decoded['tiers'] = $clean;
            }

            $existing = $jsonSetting($key);

            if (in_array($key, ['server', 'cache', 'battlepass'], true)) {
                $merged = array_merge($existing, $decoded);
            } elseif ($key === 'ingame_ranking') {
                $merged = array_merge($existing, array_intersect_key($decoded, ['custom' => true]));
            } elseif ($key === 'ingame_fortress_ranking') {
                $merged = array_merge($existing, array_intersect_key($decoded, array_flip(['player_kills', 'guild_kills'])));
            } elseif ($key === 'ingame_banner') {
                $merged = array_merge($existing, array_intersect_key($decoded, ['items' => true]));
            } else {
                $merged = $decoded;
            }

            $toSave[$key] = json_encode($merged);
        }

        Setting::saveMany($toSave);
        Setting::flushCache();
        Cache::forget('battle_pass_tiers');

        // Drop previously cached in-game ranking results so edits apply immediately.
        $rankingSetting = $jsonSetting('ingame_ranking');
        foreach (array_keys($rankingSetting['custom'] ?? []) as $rankingKey) {
            Cache::forget("ingame_ranking_{$rankingKey}");
        }

        $fortressRankingSetting = $jsonSetting('ingame_fortress_ranking');
        foreach (array_keys($fortressRankingSetting) as $rankingKey) {
            Cache::forget("ingame_fortress_ranking_{$rankingKey}");
        }

        return back()->with('success', __('Settings updated successfully.'));
    }
}
