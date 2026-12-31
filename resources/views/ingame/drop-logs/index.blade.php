<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }} - Server Drop Logs</title>
    <link rel="stylesheet" href="{{ asset('ingame/drop-logs/css/sro-ui.css') }}">
    <link rel="stylesheet" href="{{ asset('ingame/drop-logs/css/drop-logs.css') }}">
</head>
<body class="sro-page sro-theme sro-client">

<main class="sro-container" style="max-width:900px;">
    <section class="sro-frame sro-window sro-skin-window-main sro-log-window" id="dropLogsWindow" data-sro-draggable>
        <div class="sro-window__titlebar">
            <h1 class="sro-window__title">Server Drop Logs</h1>
        </div>
        <button type="button" class="sro-icon-button sro-window__close sro-skin-icon-close" aria-label="Close" title="Close"></button>

        <div class="sro-window__body">
            <div class="sro-frame sro-panel sro-skin-panel-inner sro-log-filter">
                <div aria-labelledby="drop-filter-heading" class="sro-frame sro-skin-panel-option sro-panel sro-panel--band sro-log-filter-section" data-sro-skin="panel-option">
                    <div class="sro-panel__band">
                        <h2 id="drop-filter-heading" class="sro-panel__band-text" data-tone="accent">Configure Drop Filter</h2>
                    </div>

                    <div class="sro-log-filter__row">
                        <div class="sro-log-filter__group">
                            <span class="sro-log-filter__label">Class</span>
                            <select id="filterClass" data-sro-select>
                                <option value="">Choose</option>
                                <option value="CH_WEAPON">Chinese Weapons</option>
                                <option value="EU_WEAPON">European Weapons</option>
                                <option value="CH_ARMOR">Chinese Armor</option>
                                <option value="EU_ARMOR">European Armor</option>
                                <option value="CH_ACCESSORY">Chinese Accessory</option>
                                <option value="EU_ACCESSORY">European Accessory</option>
                                <option value="CH_SHIELD">Chinese Shield</option>
                                <option value="EU_SHIELD">European Shield</option>
                            </select>
                        </div>

                        <div class="sro-log-filter__group">
                            <span class="sro-log-filter__label">Type</span>
                            <select id="filterType" data-sro-select>
                                <option value="">Choose</option>
                            </select>
                        </div>

                        <div class="sro-log-filter__group">
                            <span class="sro-log-filter__label">Degree</span>
                            <select id="filterDegree" data-sro-select>
                                <option value="">Choose</option>
                                <option value="1">Degree 1</option>
                                <option value="2">Degree 2</option>
                                <option value="3">Degree 3</option>
                                <option value="4">Degree 4</option>
                                <option value="5">Degree 5</option>
                                <option value="6">Degree 6</option>
                                <option value="7">Degree 7</option>
                                <option value="8">Degree 8</option>
                                <option value="9">Degree 9</option>
                                <option value="10">Degree 10</option>
                                <option value="11">Degree 11</option>
                                <option value="12">Degree 12</option>
                            </select>
                        </div>
                    </div>

                    <div class="sro-log-filter__row--bottom">
                        <div class="sro-log-filter__checks">
                            <label class="sro-check">
                                <input type="checkbox" class="sro-check__input" id="onlySos">
                                <span class="sro-check__box sro-skin-check"></span>
                                <span class="sro-check__text">Show Only SOS</span>
                            </label>
                            <label class="sro-check">
                                <input type="checkbox" class="sro-check__input" id="onlySom">
                                <span class="sro-check__box sro-skin-check"></span>
                                <span class="sro-check__text">Show Only SOM</span>
                            </label>
                            <label class="sro-check">
                                <input type="checkbox" class="sro-check__input" id="onlySun">
                                <span class="sro-check__box sro-skin-check"></span>
                                <span class="sro-check__text">Show Only SUN</span>
                            </label>
                        </div>

                        <form class="sro-log-search" id="searchForm">
                            <label class="sro-log-filter__label" for="searchInput">Search</label>
                            <span class="sro-frame sro-field__control sro-skin-field sro-log-search__control">
                            <input class="sro-field__input" id="searchInput" type="text" placeholder="" autocomplete="off">
                        </span>
                            <button type="submit" class="sro-search-btn" aria-label="Search" title="Search">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <circle cx="11" cy="11" r="7"></circle>
                                    <line x1="20" y1="20" x2="16.2" y2="16.2"></line>
                                </svg>
                            </button>
                        </form>
                    </div>
                </div>

                <div aria-labelledby="drop-table-heading" class="sro-frame sro-skin-panel-option sro-panel sro-panel--band sro-log-table-section" data-sro-skin="panel-option">
                    <div class="sro-panel__band">
                        <h2 id="drop-table-heading" class="sr-only">Drop Logs</h2>
                        <div class="sro-log-table-head" id="dropTableHead">
                            <button type="button" data-key="item">Item</button>
                            <button type="button" data-key="lv">Lv.</button>
                            <button type="button" data-key="character">Character</button>
                            <button type="button" data-key="area">Area</button>
                            <button type="button" data-key="monster">Monster</button>
                            <button type="button" data-key="date">Date</button>
                        </div>
                    </div>
                    <div class="sro-frame sro-skin-inset-black sro-log-table-box">
                        <div class="sro-scroll sro-scroll--always" id="dropScroll">
                            <div class="sro-log-rows" id="dropRows"></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div class="sro-log-footer" id="logFooter">
                *Server Logs are updated every 60 seconds.
            </div>
        </div>
    </section>
</main>

<script>window.DROP_LOGS_API_URL = @json(url('/api/drop-logs'));</script>
<script src="{{ asset('ingame/drop-logs/js/sro-ui.js') }}" defer></script>
<script src="{{ asset('ingame/drop-logs/js/drop-logs.js') }}" defer></script>
</body>
</html>
