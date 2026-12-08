<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description"
        content="Satellite solar roof layout, capacity estimation, and solar engineering planner by Elite Vision.">
    <meta name="theme-color" content="#09090c">
    <meta name="color-scheme" content="dark">
    <meta property="og:type" content="website">
    <meta property="og:title" content="Elite Vision — Rooftop Solar Planner">
    <meta property="og:description"
        content="Satellite solar roof layout, capacity estimation, and solar engineering planner by Elite Vision.">
    <link rel="icon" type="image/webp" href="{{ asset('images/elite-vision.webp') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/elite-vision.webp') }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Elite Vision — Roof Solar Capacity & Microgrid Planner</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body
    class="bg-(--surface-canvas) text-(--text-primary) antialiased selection:bg-(--accent-bg) selection:text-(--accent-text)"
    x-data="eliteVisionApp" @keydown.escape.window="handleEscapeKey()" @keydown.enter.window="handleEnterKey($event)"
    @keydown.ctrl.z.window.prevent="undoLastAction()" @keydown.meta.z.window.prevent="undoLastAction()"
    @keydown.ctrl.k.window.prevent="focusSearch()" @keydown.meta.k.window.prevent="focusSearch()"
    @keydown.window="
        if (['INPUT', 'TEXTAREA', 'SELECT'].includes($event.target.tagName) || $event.ctrlKey || $event.metaKey || $event.altKey || modalOpen || projectsOpen) return;
        const k = $event.key.toLowerCase();
        if (k === 'v') setTool('select');
        else if (k === 'h') setTool('pan');
        else if (k === 'd') setTool('draw');
        else if (k === 'e') setTool('edit');
        else if (k === 'x') setTool('erase');
        else if (k === 'm') setTool('measure');
    ">

    <!-- Full-Bleed Map Mount Layer -->
    <div id="map" class="fixed inset-0 z-0" aria-label="Satellite roof map canvas"></div>

    <!-- Floating Workspace HUD -->
    <div
        class="relative z-10 h-dvh w-full sm:p-5 p-3 flex gap-5 justify-between items-start overflow-x-clip pointer-events-none">
        <div class="h-full flex flex-col justify-between w-full">
            <header class="relative flex flex-col gap-3 justify-between sm:w-fit w-full sm:h-fit h-full"
                x-data="profileDropdown" @click.outside="closeDropdown()" @keydown.escape.window="closeDropdown()">

                <!-- Search Bar & Suggestions Wrapper -->
                <div class="relative pointer-events-auto" @click.outside="searchOpen = false">
                    <!-- Top Search & Brand Bar -->
                    <div
                        class="flex items-center gap-3 h-14 px-3 py-2 rounded-xl border border-(--border-subtle) bg-(--surface-glass) backdrop-blur-lg">
                        <div class="flex items-center gap-2">
                            <img class="sm:w-8 w-7 shrink-0" src="{{ asset('images/elite-vision.webp') }}"
                                alt="Elite Vision">
                            <div class="leading-none sm:inline hidden">
                                <h1 class="text-sm font-bold text-(--text-primary)">Elite Vision</h1>
                                <p class="text-[11px] text-(--text-secondary)">Rooftop Solar Planner</p>
                            </div>
                        </div>

                        <div class="h-6 w-px bg-(--border-subtle)" aria-hidden="true"></div>

                        <label for="search-input" class="sm:w-80 w-full relative">
                            <svg x-show="!searchLoading"
                                class="absolute left-2 top-1/2 -translate-y-1/2 text-(--text-secondary)"
                                aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="15" height="15"
                                viewBox="1 1 30 30">
                                <path d="M1 1h30v30H1z" fill="none" />
                                <g fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"
                                    stroke-width="2">
                                    <circle cx="14" cy="14" r="12" />
                                    <path d="m23 23l7 7" />
                                </g>
                            </svg>
                            <svg x-show="searchLoading" style="display: none;"
                                class="animate-spin absolute left-2 top-1/2 -translate-y-1/2 text-(--accent-text)"
                                aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                    stroke-width="3"></circle>
                                <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z">
                                </path>
                            </svg>

                            <input id="search-input" x-ref="searchInput" x-model="searchQuery"
                                @focus="searchOpen = true" @input="onSearchInput()"
                                @keydown.enter.stop.prevent="submitSearch()"
                                @keydown.arrow-down.prevent="moveHighlight(1)"
                                @keydown.arrow-up.prevent="moveHighlight(-1)"
                                @keydown.escape.stop="searchOpen = false; $el.blur()"
                                class="text-[13px] text-(--text-primary) placeholder:text-xs placeholder:text-(--text-secondary) px-2 py-1.5 w-full ps-7 sm:pe-12 pe-7 outline-none rounded-lg bg-(--surface-secondary) border border-(--border-subtle) transition-colors duration-200 focus:border-(--accent-border) focus:bg-(--accent-bg)"
                                type="text" autocomplete="off" role="combobox" aria-autocomplete="list"
                                aria-label="Search any place, business, address, coordinates or Google Maps link"
                                :aria-expanded="searchOpen" aria-controls="search-suggestions"
                                :aria-activedescendant="highlightedIndex >= 0 ? `search-opt-${highlightedIndex}` : null"
                                placeholder="Search place, city, address or coords..." />

                            <button x-show="searchQuery.length > 0" type="button" @click="clearSearchInput()"
                                aria-label="Clear search" style="display: none;"
                                class="absolute right-2 top-1/2 -translate-y-1/2 p-1 rounded-md text-(--text-secondary) hover:text-(--text-primary) hover:bg-(--surface-hover) cursor-pointer transition-colors">
                                <svg aria-hidden="true" width="12" height="12" viewBox="0 0 24 24"
                                    fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"
                                    stroke-linejoin="round">
                                    <line x1="18" x2="6" y1="6" y2="18"></line>
                                    <line x1="6" x2="18" y1="6" y2="18"></line>
                                </svg>
                            </button>
                            <kbd x-show="searchQuery.length === 0"
                                class="sm:inline hidden absolute right-2 top-1/2 -translate-y-1/2 shrink-0 px-2 py-0.5 text-(--text-secondary) bg-(--surface-hover) border border-(--border-subtle) text-[11px] rounded-md">
                                ⌘K
                            </kbd>
                        </label>

                        <!-- Command bar: Peshawar badge • PostGIS pill • Live co-design pill • AI audit -->
                        <div class="hidden lg:flex items-center gap-1.5">
                            <span
                                class="px-2 py-1 rounded-md border border-(--sand)/40 bg-(--sand-bg) text-[10px] font-medium text-(--sand) flex items-center gap-1">
                                <span class="h-1.5 w-1.5 rounded-full bg-(--sand)" aria-hidden="true"></span>
                                Peshawar
                            </span>
                            <span
                                class="px-2 py-1 rounded-md border border-(--cyan)/40 bg-(--cyan-bg) text-[10px] font-medium text-(--cyan)">PostGIS
                                500 m</span>
                            <button type="button" x-show="liveRoomCode" style="display: none;"
                                @click="shareOpen = true"
                                :aria-label="`Open live co-design room with ${peersCount} peers`"
                                class="px-2 py-1 rounded-md border border-(--cyan)/50 bg-(--cyan-bg) text-[10px] font-medium text-(--cyan) flex items-center gap-1.5 cursor-pointer hover:border-(--cyan) transition-colors">
                                <span class="h-1.5 w-1.5 rounded-full bg-(--cyan) animate-pulse"
                                    aria-hidden="true"></span>
                                Live <span x-text="peersCount"></span>
                            </button>
                        </div>

                        <button type="button" @click="runAiAudit()"
                            :disabled="aiAuditLoading || !hasRoof || activePanelCount === 0"
                            class="hidden md:inline-flex items-center gap-1.5 shrink-0 px-2.5 py-1.5 rounded-lg border border-(--accent-border) bg-(--accent-bg) text-(--accent-text) hover:bg-(--accent) hover:text-(--text-primary) disabled:opacity-40 disabled:cursor-not-allowed text-[11px] font-semibold transition-colors cursor-pointer">
                            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="12" height="12"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round">
                                <path
                                    d="M12 3v4m0 10v4M3 12h4m10 0h4M5.6 5.6l2.8 2.8m7.2 7.2 2.8 2.8m0-12.8-2.8 2.8m-7.2 7.2-2.8 2.8" />
                            </svg>
                            <span x-text="aiAuditLoading ? 'Auditing…' : 'Run AI Audit'"></span>
                        </button>

                        <button type="button" @click="menuOpen = true" aria-label="Open menu"
                            :aria-expanded="menuOpen"
                            class="md:hidden bg-(--surface-secondary) border border-(--border-subtle) shrink-0 text-(--text-secondary) hover:text-(--text-primary) p-2 rounded-lg cursor-pointer transition-colors">
                            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="1em" height="1em"
                                viewBox="4 4 16 16">
                                <path fill="none" stroke="currentColor" stroke-linecap="round"
                                    stroke-linejoin="round" stroke-width="2" d="M5 17h8m-8-5h14m-8-5h8" />
                            </svg>
                        </button>
                    </div>

                    <!-- Search Suggestions Dropdown -->
                    <div id="search-suggestions" x-show="searchOpen"
                        x-transition:enter="transition ease-out duration-150"
                        x-transition:enter-start="opacity-0 -translate-y-1 scale-98"
                        x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                        x-transition:leave="transition ease-in duration-100"
                        x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                        x-transition:leave-end="opacity-0 -translate-y-1 scale-98" style="display: none;"
                        role="listbox" aria-label="Location suggestions"
                        class="p-3 z-40 absolute left-0 space-y-2 top-14 w-full rounded-xl border border-(--border-subtle) bg-(--surface-glass) backdrop-blur-lg max-h-96 overflow-y-auto">

                        <!-- Empty Query: Saved Recent Searches + Quick Survey Sites -->
                        <template x-if="!isSearching">
                            <div class="space-y-2">
                                <template x-if="recentSearches.length > 0">
                                    <div class="space-y-1">
                                        <div class="flex justify-between items-center px-1">
                                            <span class="text-[10px] font-medium text-(--text-secondary)">Recent
                                                Searches</span>
                                            <button type="button" @click.stop="clearRecentSearches()"
                                                class="text-[10px] text-(--text-muted) hover:text-(--error) transition-colors cursor-pointer">
                                                Clear
                                            </button>
                                        </div>

                                        <template x-for="(site, idx) in recentSearches"
                                            :key="`recent-${site.title}-${site.lat}-${site.lng}-${idx}`">
                                            <div :id="`search-opt-${idx}`" role="option"
                                                :aria-selected="highlightedIndex === idx" tabindex="0"
                                                @click="selectSite(site)"
                                                @keydown.enter.stop.prevent="selectSite(site)"
                                                :class="highlightedIndex === idx ? 'bg-(--surface-hover)' : ''"
                                                class="group flex justify-between items-center gap-2 cursor-pointer p-2 rounded-lg transition-colors duration-200 hover:bg-(--surface-hover)">
                                                <div class="leading-tight min-w-0">
                                                    <p class="text-xs font-medium text-(--text-primary) truncate"
                                                        x-text="site.title"></p>
                                                    <span class="text-[10px] text-(--text-secondary) block truncate"
                                                        x-text="site.subtitle"></span>
                                                </div>
                                                <div class="flex items-center gap-1.5 shrink-0">
                                                    <span
                                                        class="border border-(--border-subtle) bg-(--surface-secondary) text-[9px] font-medium text-(--text-secondary) py-0.5 px-1.5 rounded-md"
                                                        x-text="site.tag || 'Recent'"></span>
                                                    <button type="button" @click.stop="removeRecentSearch(idx)"
                                                        aria-label="Remove recent search"
                                                        class="p-0.5 rounded text-(--text-muted) hover:text-(--error) cursor-pointer transition-colors">
                                                        <svg aria-hidden="true" width="11" height="11"
                                                            viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                                            stroke-width="2.4" stroke-linecap="round"
                                                            stroke-linejoin="round">
                                                            <line x1="18" x2="6" y1="6"
                                                                y2="18"></line>
                                                            <line x1="6" x2="18" y1="6"
                                                                y2="18"></line>
                                                        </svg>
                                                    </button>
                                                </div>
                                            </div>
                                        </template>

                                        <div class="h-px w-full bg-(--border-subtle) my-1.5" aria-hidden="true"></div>
                                    </div>
                                </template>

                                <div class="flex justify-between px-1">
                                    <span class="text-[10px] font-medium text-(--text-secondary)">Quick Survey
                                        Sites</span>
                                    <span class="text-[10px] text-(--text-muted)">Jump to Coordinates</span>
                                </div>

                                <template x-for="(site, idx) in quickSites" :key="`quick-${site.title}`">
                                    <div :id="`search-opt-${recentSearches.length + idx}`" role="option"
                                        :aria-selected="highlightedIndex === (recentSearches.length + idx)"
                                        tabindex="0" @click="selectSite(site)"
                                        @keydown.enter.stop.prevent="selectSite(site)"
                                        :class="highlightedIndex === (recentSearches.length + idx) ? 'bg-(--surface-hover)' : ''"
                                        class="flex justify-between items-center gap-2 cursor-pointer p-2 rounded-lg transition-colors duration-200 hover:bg-(--surface-hover)">
                                        <div class="leading-tight min-w-0">
                                            <p class="text-xs font-medium text-(--text-primary) truncate"
                                                x-text="site.title"></p>
                                            <span class="text-[10px] text-(--text-secondary) block truncate"
                                                x-text="site.subtitle"></span>
                                        </div>
                                        <span
                                            class="shrink-0 border border-(--accent-border) bg-(--accent-bg) text-[9px] font-medium text-(--accent-text) py-0.5 px-1.5 rounded-md"
                                            x-text="site.tag"></span>
                                    </div>
                                </template>
                            </div>
                        </template>

                        <!-- Active Query: Multi-Source Suggestions -->
                        <template x-if="isSearching">
                            <div class="space-y-1">
                                <div class="flex justify-between px-1 pb-0.5">
                                    <span class="text-[10px] font-medium text-(--text-secondary)"
                                        x-text="activeSuggestions.length ? `${activeSuggestions.length} Matches Found` : 'Searching Places'"></span>
                                    <span class="text-[10px] text-(--text-muted)"
                                        x-text="searchLoading ? 'Updating...' : 'Enter to Jump'"></span>
                                </div>

                                <template x-for="(site, idx) in activeSuggestions"
                                    :key="`result-${site.title}-${site.lat}-${site.lng}-${idx}`">
                                    <div :id="`search-opt-${idx}`" role="option"
                                        :aria-selected="highlightedIndex === idx" tabindex="0"
                                        @click="selectSite(site)" @keydown.enter.stop.prevent="selectSite(site)"
                                        :class="highlightedIndex === idx ? 'bg-(--surface-hover)' : ''"
                                        class="flex justify-between items-center gap-2.5 cursor-pointer p-2 rounded-lg transition-colors duration-200 hover:bg-(--surface-hover)">
                                        <div class="leading-tight min-w-0 flex-1">
                                            <p class="text-xs font-medium text-(--text-primary) truncate"
                                                x-text="site.title"></p>
                                            <span class="text-[10px] text-(--text-secondary) block truncate mt-0.5"
                                                x-text="site.subtitle"></span>
                                        </div>
                                        <div class="flex flex-col items-end gap-0.5 shrink-0">
                                            <span
                                                class="border border-(--accent-border) bg-(--accent-bg) text-[9px] font-medium text-(--accent-text) py-0.5 px-1.5 rounded-md"
                                                x-text="site.tag"></span>
                                            <span x-show="site.distanceLabel" class="text-[9px] text-(--text-muted)"
                                                x-text="site.distanceLabel"></span>
                                        </div>
                                    </div>
                                </template>

                                <p x-show="searchLoading && activeSuggestions.length === 0"
                                    class="text-xs text-(--text-secondary) text-center py-4">
                                    Searching places, landmarks &amp; addresses...
                                </p>

                                <p x-show="!searchLoading && activeSuggestions.length === 0"
                                    class="text-xs text-(--text-secondary) text-center py-4">
                                    No matching places found. Try a broader name or coordinates.
                                </p>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Floating Toolbar, Active CAD Hint Pill & Profile Menu -->
                <div class="relative pointer-events-auto space-y-2">
                    <nav aria-label="Map tools"
                        class="flex flex-wrap sm:gap-2.5 sm:w-fit w-full justify-between items-center p-1.5 rounded-xl border border-(--border-subtle) bg-(--surface-glass) backdrop-blur-lg">

                        <!-- Account / Profile Trigger -->
                        <button type="button"
                            @click="if (!authReady) return; isAuthenticated ? toggleDropdown() : openModal()"
                            :disabled="!authReady"
                            :title="!authReady ? 'Checking session...' : (isAuthenticated ? (currentUser?.name ||
                                'Account menu') : 'Sign in to sync projects')"
                            :aria-label="isAuthenticated ? 'Account menu' : 'Sign in'"
                            :aria-expanded="isAuthenticated ? show : modalOpen"
                            :aria-haspopup="isAuthenticated ? 'menu' : 'dialog'"
                            :class="!authReady ? 'cursor-wait' : 'cursor-pointer'" class="shrink-0 relative group">

                            <!-- Session Checking Spinner -->
                            <template x-if="!authReady">
                                <div
                                    class="w-9 h-9 rounded-lg ms-0.5 bg-(--surface-secondary) border border-(--border-subtle) flex items-center justify-center">
                                    <span
                                        class="w-4 h-4 rounded-full border-2 border-(--border-subtle) border-t-(--accent-text) animate-spin"></span>
                                </div>
                            </template>

                            <!-- Authenticated OAuth Avatar -->
                            <template x-if="authReady && isAuthenticated && currentUser?.avatar">
                                <img class="w-9 h-9 rounded-lg ms-0.5 object-cover border border-(--border-subtle) transition-transform duration-200 group-hover:scale-105"
                                    :src="currentUser.avatar" :alt="currentUser.name || 'User Profile'"
                                    referrerpolicy="no-referrer"
                                    x-on:error="if (currentUser) currentUser.avatar = null">
                            </template>

                            <!-- Authenticated Initials Fallback -->
                            <template x-if="authReady && isAuthenticated && !currentUser?.avatar">
                                <div class="w-9 h-9 rounded-lg ms-0.5 bg-(--accent-bg) border border-(--accent-border) text-(--accent-text) flex items-center justify-center text-xs font-bold transition-transform duration-200 group-hover:scale-105"
                                    x-text="(currentUser?.name || 'U').slice(0, 2).toUpperCase()">
                                </div>
                            </template>

                            <!-- Guest Sign-In Avatar Trigger -->
                            <template x-if="authReady && !isAuthenticated">
                                <div
                                    class="w-9 h-9 rounded-lg ms-0.5 bg-(--surface-secondary) border border-(--border-subtle) text-(--text-secondary) group-hover:text-(--text-primary) group-hover:border-(--accent-border) group-hover:bg-(--accent-bg) flex items-center justify-center transition-all duration-200">
                                    <svg aria-hidden="true" class="w-4 h-4" viewBox="0 0 24 24" fill="none"
                                        stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                                        stroke-linejoin="round">
                                        <circle cx="12" cy="8" r="4"></circle>
                                        <path d="M20 21a8 8 0 0 0-16 0"></path>
                                    </svg>
                                </div>
                            </template>

                            <!-- Status Dot -->
                            <span x-show="authReady" :class="isAuthenticated ? 'bg-(--success)' : 'bg-(--accent)'"
                                class="h-2 w-2 rounded-full ring-2 ring-(--surface-canvas) absolute -bottom-0.5 -right-0.5"
                                aria-hidden="true"></span>
                        </button>

                        <div class="h-6 w-px bg-(--border-subtle)" aria-hidden="true"></div>

                        <!-- Select Tool -->
                        <button type="button" @click="setTool('select')" :aria-pressed="activeTool === 'select'"
                            title="Select Roof & Toggle Panels (V)" aria-label="Select tool"
                            :class="toolBtnClass('select')"
                            class="p-2 rounded-lg border transition-colors duration-200 cursor-pointer">
                            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="1em" height="1em"
                                viewBox="1 1 22 22">
                                <g fill="none">
                                    <path fill="currentColor"
                                        d="M9.1 21.14L3.36 5.92c-.67-1.77-1-2.66-.55-3.12c.46-.45 1.34-.12 3.12.54l15.03 5.59c.3.11.45.17.56.25a1 1 0 0 1 .4.72c.01.14-.02.3-.08.6c-.03.2-.05.29-.09.37a1 1 0 0 1-.33.44q-.09.07-.33.18l-5.74 2.85c-.32.16-.48.24-.6.36c-.12.13-.2.3-.34.62l-2.61 5.9q-.1.26-.18.36a1 1 0 0 1-.34.3q-.1.06-.37.14c-.4.12-.58.18-.76.17a1 1 0 0 1-.72-.34a3 3 0 0 1-.33-.7"
                                        opacity="0.2" />
                                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"
                                        stroke-width="1.5"
                                        d="m7.43 17.47l-3.6-9.79c-.96-2.62-1.44-3.93-.76-4.61s1.99-.2 4.61.76l9.83 3.6c3 1.09 4.5 1.64 4.53 2.66c.03 1.01-1.44 1.64-4.37 2.9l-1.1.48c-1.09.47-1.63.7-2.04 1.11c-.4.41-.64.96-1.1 2.05l-.43.99c-1.26 2.94-1.88 4.42-2.9 4.39s-1.57-1.53-2.67-4.54" />
                                </g>
                            </svg>
                        </button>

                        <!-- Pan Map -->
                        <button type="button" @click="setTool('pan')" :aria-pressed="activeTool === 'pan'"
                            title="Pan Map (H)" aria-label="Pan map" :class="toolBtnClass('pan')"
                            class="p-2 rounded-lg border transition-colors duration-200 cursor-pointer">
                            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="1em" height="1em"
                                viewBox="1 1 22 22">
                                <g fill="none">
                                    <path fill="currentColor"
                                        d="m8.13 2.58l2.15-.73l1.65.73l.87 6.37l3.33-.68l1.63 2.27h3.42l.5 9.98l-1.51 2.09H8.36l-3.8-4.86l-2.46-5.7L4.71 10l3.03 1.7z"
                                        opacity="0.2" />
                                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"
                                        stroke-width="1.5" d="M17.15 14.01v-3.58a2.33 2.33 0 1 0-4.66 0v3.58" />
                                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"
                                        stroke-width="1.5"
                                        d="M17.15 13.6v-1.2a2.33 2.33 0 0 1 4.65 0v4.69c0 2.8-1.64 5.24-1.64 5.24m-7.66-9.91V4.07a2.33 2.33 0 0 0-4.66 0v9.06m-.01.13L6.7 11.3a2.5 2.5 0 0 0-3.43-.92a2.4 2.4 0 0 0-1.04 3.06a36 36 0 0 0 2.43 4.77a46 46 0 0 0 3.17 4.07" />
                                </g>
                            </svg>
                        </button>

                        <!-- Draw Roof Boundary -->
                        <button type="button" @click="setTool('draw')" :aria-pressed="activeTool === 'draw'"
                            title="Draw Roof Polygon (D)" aria-label="Draw roof boundary"
                            :class="toolBtnClass('draw')"
                            class="p-2 rounded-lg border transition-colors duration-200 cursor-pointer">
                            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="1em" height="1em"
                                viewBox="0 0 24 24">
                                <g fill="none">
                                    <path fill="currentColor"
                                        d="m5.88 15.99l3.86 1.5c.52.21.79.31 1.06.34c.28.03.56-.02 1.12-.13l6.07-1.12c1.35-.24 2.02-.37 2.47-.82c.44-.46.55-1.14.76-2.5l.49-3.1c.41-2.65.62-3.98-.16-4.7s-2.08-.42-4.69.17l-1.1.26c-.58.13-.86.2-1.15.18a4 4 0 0 1-1.1-.32L9.4 4.28c-1.11-.4-1.67-.6-2.21-.49c-.55.11-.99.5-1.85 1.3L3.96 6.37c-.83.76-1.25 1.15-1.4 1.66c-.17.51-.04 1.06.2 2.16l.67 2.96c.23 1.02.35 1.53.67 1.9c.33.38.81.57 1.78.95"
                                        opacity=".2" />
                                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"
                                        stroke-width="1.5"
                                        d="m16.77 16.79l1.21-.23c1.33-.24 1.99-.37 2.43-.82s.55-1.1.78-2.43l.54-3.15c.45-2.62.67-3.93-.08-4.66c-.76-.73-2.06-.47-4.66.06l-1.7.34c-.57.12-.86.18-1.15.15a4 4 0 0 1-1.1-.34L9.29 4.24c-1.15-.45-1.73-.68-2.3-.57s-1.02.55-1.92 1.4L3.55 6.52c-.81.78-1.22 1.17-1.37 1.69c-.15.51-.02 1.06.25 2.16l.77 3.15c.21.85.31 1.28.6 1.64c.3.35.67.52 1.41.86c1.17.54 2.85 1.25 4.58 1.74" />
                                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"
                                        stroke-width="1.5"
                                        d="M8.32 21.28c-2.69-.34-4.39-3.64-2.13-6.46c2.44-3.04 5.95-1.8 6.81.25c.82 1.95-.9 3.38-3.17 2.7" />
                                </g>
                            </svg>
                        </button>

                        <!-- Edit Polygon -->
                        <button type="button" @click="setTool('edit')" :aria-pressed="activeTool === 'edit'"
                            title="Edit Roof Corners (E)" aria-label="Edit polygon" :class="toolBtnClass('edit')"
                            class="p-2 rounded-lg border transition-colors duration-200 cursor-pointer">
                            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="1em" height="1em"
                                viewBox="1 1 22 22">
                                <g fill="none">
                                    <path fill="currentColor"
                                        d="M18.15 6.8c.48.49.72.73 1.01.8a1 1 0 0 0 .42 0c.3-.07.53-.31 1.02-.8c.48-.48.72-.72.78-1a1 1 0 0 0 0-.43c-.06-.29-.3-.53-.78-1.01l-.3-.3c-.48-.48-.72-.72-1.01-.78a1 1 0 0 0-.42 0c-.29.06-.53.3-1.01.79c-.49.48-.73.72-.8 1a1 1 0 0 0 0 .43c.07.29.31.53.8 1.01z"
                                        opacity="0.2" />
                                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"
                                        stroke-width="1.5"
                                        d="m19.54 8.03l-2.61-2.6m-7.38 8.54l.25-1.14c.13-.57.19-.86.33-1.11s.34-.46.76-.87l6.98-6.95c.43-.43.64-.65.88-.76c.4-.2.87-.2 1.28 0c.23.11.45.33.88.76s.65.65.76.89c.2.4.2.88 0 1.29c-.12.23-.34.45-.77.88l-7.03 6.9c-.4.4-.61.6-.86.74c-.26.13-.54.2-1.1.31l-1.17.25c-.69.15-1.03.22-1.22.03c-.2-.2-.12-.53.03-1.22" />
                                    <path fill="currentColor" fill-rule="evenodd"
                                        d="M19.67 8.03a2.5 2.5 0 0 1 2.5 2.49v3.24c0 3 0 4.5-.87 5.49q-.16.18-.34.34c-.99.86-2.49.86-5.49.86h-7.7c-2.55 0-3.82 0-4.72-.62a4 4 0 0 1-.87-.88c-.63-.9-.63-2.17-.63-4.7c0-2.55 0-3.82.63-4.72q.36-.51.87-.87c.9-.63 2.17-.63 4.71-.63h5.56l-3.38 3.5l-.56 3.8l3.94-.57z"
                                        clip-rule="evenodd" opacity="0.2" />
                                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"
                                        stroke-width="1.5"
                                        d="M9.23 8.03H7.76c-2.54 0-3.8 0-4.7.63a4 4 0 0 0-.88.87c-.63.9-.63 2.17-.63 4.71s0 3.81.63 4.71q.36.52.87.88c.9.62 2.17.62 4.71.62h7.4c3.3 0 4.95 0 5.98-1.02c1.02-1.03 1.02-2.68 1.02-5.98v-1.58" />
                                </g>
                            </svg>
                        </button>

                        <!-- Obstacle / Panel Eraser -->
                        <button type="button" @click="setTool('erase')" :aria-pressed="activeTool === 'erase'"
                            title="Erase Panel or Draw Obstacle (X)" aria-label="Erase panel or draw obstacle"
                            :class="toolBtnClass('erase')"
                            class="p-2 rounded-lg border transition-colors duration-200 cursor-pointer">
                            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="1em" height="1em"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"
                                stroke-linecap="round" stroke-linejoin="round">
                                <path
                                    d="m7 21-4.3-4.3c-1-1-1-2.5 0-3.4l9.6-9.6c1-1 2.5-1 3.4 0l5.6 5.6c1 1 1 2.5 0 3.4L13 21" />
                                <path d="M22 21H7" />
                                <path d="m5 11 9 9" />
                            </svg>
                        </button>

                        <div class="h-6 w-px bg-(--border-subtle)" aria-hidden="true"></div>

                        <!-- Undo -->
                        <button type="button" @click="undoLastAction()" :disabled="!canUndo"
                            :class="canUndo ?
                                'text-(--text-secondary) hover:bg-(--accent-bg) hover:border-(--accent-border) hover:text-(--text-primary) cursor-pointer' :
                                'text-(--text-muted) opacity-45 cursor-not-allowed'"
                            title="Undo Last Action (Ctrl+Z)" aria-label="Undo last action"
                            class="p-2 rounded-lg border border-transparent transition-colors duration-200">
                            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="1em" height="1em"
                                viewBox="0 0 24 24">
                                <path fill="none" stroke="currentColor" stroke-linecap="round"
                                    stroke-linejoin="round" stroke-width="1.6"
                                    d="M9 14L4 9l5-5m-5 5h11a5 5 0 0 1 0 10h-3"></path>
                            </svg>
                        </button>

                        <!-- Delete Selection -->
                        <button type="button" @click="confirmClearLayout()" title="Clear Roof Selection"
                            aria-label="Delete selection"
                            class="p-2 rounded-lg text-(--text-secondary) border border-transparent transition-colors duration-200 hover:bg-(--error-bg) hover:border-(--error) hover:text-(--error) cursor-pointer">
                            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="1em" height="1em"
                                viewBox="1 1 22 22">
                                <g fill="none">
                                    <path fill="currentColor"
                                        d="M13.54 22.02c1.58 0 2.37 0 2.93-.46c.55-.46.7-1.24 1-2.8l1.61-8.49c.42-2.2.63-3.3.03-4.02c-.6-.73-1.72-.73-3.96-.73H9.2c-2.14 0-3.22 0-3.81.7c-.6.68-.45 1.74-.15 3.87l1.21 8.5c.23 1.63.35 2.45.91 2.94c.57.5 1.4.5 3.05.5z"
                                        opacity="0.2" />
                                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"
                                        stroke-width="1.5"
                                        d="M19.47 6.14L17.8 17.27c-.34 2.29-.5 3.43-1.27 4.14q-.09.1-.2.17c-.81.65-1.97.65-4.28.65c-2.3 0-3.46 0-4.27-.64l-.2-.17c-.76-.71-.93-1.85-1.28-4.12L4.59 6.14m5.47 9.59v-5.3m3.88 5.3v-5.3M3.53 5.7h16.94M17 5.52l-.27-.63c-.53-1.23-.8-1.85-1.25-2.28a3 3 0 0 0-.86-.57c-.57-.24-1.24-.24-2.59-.24c-1.32 0-1.98 0-2.55.24a3 3 0 0 0-.86.56c-.45.42-.72 1.02-1.25 2.23l-.31.7" />
                                </g>
                            </svg>
                        </button>

                        <!-- Measure Distance -->
                        <button type="button" @click="setTool('measure')" :aria-pressed="activeTool === 'measure'"
                            title="Measure Roof Span (M)" aria-label="Measure distance"
                            :class="toolBtnClass('measure')"
                            class="p-2 rounded-lg border transition-colors duration-200 cursor-pointer">
                            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="1em" height="1em"
                                viewBox="1 1 22 22">
                                <g fill="none">
                                    <path fill="currentColor"
                                        d="M5.27 20.17c1.33 1.33 2 2 2.83 2s1.5-.67 2.83-2l9.24-9.24c1.33-1.34 2-2 2-2.83s-.67-1.5-2-2.83l-1.44-1.44c-1.33-1.33-2-2-2.83-2s-1.5.67-2.83 2l-9.24 9.24c-1.33 1.34-2 2-2 2.83s.67 1.5 2 2.83z"
                                        opacity="0.2" />
                                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"
                                        stroke-width="1.5"
                                        d="m4.55 12.35l7.8-7.8c1.34-1.34 2-2 2.79-2.2a3 3 0 0 1 1.52 0c.79.2 1.46.86 2.8 2.2c1.33 1.33 2 2 2.2 2.79a3 3 0 0 1 0 1.52c-.2.79-.87 1.45-2.2 2.79l-7.81 7.8c-1.34 1.34-2 2-2.79 2.2a3 3 0 0 1-1.52 0c-.79-.2-1.46-.86-2.8-2.2c-1.33-1.33-2-2-2.2-2.79a3 3 0 0 1 0-1.52c.2-.79.87-1.45 2.2-2.79m4.19-4.08l2.83 2.82m-6.34.59l2.87 2.88m4.06-9.81l2.88 2.87" />
                                </g>
                            </svg>
                        </button>
                    </nav>

                    <!-- Active CAD Tool Hint & Action Pill -->
                    <div x-show="toolBanner" x-transition.opacity.duration.150ms style="display: none;"
                        class="flex items-center justify-between gap-2.5 px-3 py-1.5 rounded-xl border border-(--border-subtle) bg-(--surface-glass) backdrop-blur-lg text-[11px] sm:w-fit w-full">
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="h-1.5 w-1.5 rounded-full bg-(--accent-text) shrink-0 animate-pulse"></span>
                            <span class="text-(--text-primary) font-medium truncate"
                                x-text="toolBanner?.label"></span>
                            <span x-show="toolBanner?.metric"
                                class="px-1.5 py-0.5 rounded bg-(--accent-bg) border border-(--accent-border) text-(--accent-text) font-semibold shrink-0"
                                x-text="toolBanner?.metric"></span>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <button x-show="toolBanner?.canFinish" type="button" @click="finishActiveTool()"
                                class="px-2 py-0.5 rounded-md bg-(--accent) text-(--text-primary) font-semibold cursor-pointer hover:opacity-90 transition-opacity">
                                Finish
                            </button>
                            <button type="button" @click="cancelActiveTool()"
                                class="px-2 py-0.5 rounded-md bg-(--surface-secondary) border border-(--border-subtle) text-(--text-secondary) hover:text-(--text-primary) cursor-pointer transition-colors">
                                Done
                            </button>
                        </div>
                    </div>

                    <!-- Authenticated Profile Dropdown -->
                    <div x-show="show && isAuthenticated"
                        :class="closing ? 'animate-dropdown-leave' : 'animate-dropdown-enter'" style="display: none;"
                        role="menu"
                        class="p-3 z-30 absolute sm:bottom-auto bottom-13 sm:top-13 left-0 rounded-xl border border-(--border-subtle) bg-(--surface-glass) backdrop-blur-lg w-60 space-y-3">
                        <div class="flex items-start gap-3">
                            <template x-if="currentUser?.avatar">
                                <img class="w-10 h-10 rounded-lg ms-1 object-cover border border-(--border-subtle) shrink-0"
                                    :src="currentUser.avatar" :alt="currentUser.name || 'User Profile'"
                                    referrerpolicy="no-referrer"
                                    x-on:error="if (currentUser) currentUser.avatar = null">
                            </template>
                            <template x-if="!currentUser?.avatar">
                                <div class="w-10 h-10 rounded-lg ms-1 bg-(--accent-bg) border border-(--accent-border) text-(--accent-text) flex items-center justify-center text-xs font-bold shrink-0"
                                    x-text="(currentUser?.name || 'U').slice(0, 2).toUpperCase()">
                                </div>
                            </template>

                            <div class="min-w-0">
                                <h2 class="text-[13px] text-(--text-primary) font-bold truncate"
                                    x-text="currentUser?.name || 'Surveyor'"></h2>
                                <p class="text-[11px] text-(--text-secondary) truncate"
                                    x-text="currentUser?.email || ''"></p>
                                <span class="text-(--accent-text) text-[10px]">Cloud Sync Active</span>
                            </div>
                        </div>

                        <div class="h-px w-full bg-(--border-subtle)" aria-hidden="true"></div>

                        <div class="text-(--text-secondary) text-[12px] space-y-0.5">
                            <button type="button" role="menuitem" @click="closeDropdown(); openProjectsModal()"
                                class="w-full text-left cursor-pointer flex justify-between items-center p-2 rounded-lg transition-colors duration-200 hover:bg-(--accent-bg) hover:text-(--text-primary)">
                                <span class="flex items-center gap-2">
                                    <svg class="h-4 w-4 text-(--accent-text)" aria-hidden="true" viewBox="0 0 24 24"
                                        fill="none" stroke="currentColor" stroke-width="1.8"
                                        stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M12 2 2 7l10 5 10-5-10-5Z"></path>
                                        <path d="m2 17 10 5 10-5"></path>
                                        <path d="m2 12 10 5 10-5"></path>
                                    </svg>
                                    <span>My Roof Projects</span>
                                </span>
                                <span
                                    class="rounded-md px-1.5 py-0.5 text-[10px] font-semibold bg-(--accent-bg) border border-(--accent-border) text-(--accent-text)"
                                    x-text="String(savedProjects.length).padStart(2, '0')"></span>
                            </button>

                            <button type="button" role="menuitem" :disabled="savingProject"
                                @click="closeDropdown(); saveCurrentProject()"
                                class="w-full text-left cursor-pointer flex items-center gap-2 p-2 rounded-lg transition-colors duration-200 hover:bg-(--accent-bg) hover:text-(--text-primary) disabled:opacity-50 disabled:cursor-wait">
                                <svg class="h-4 w-4" aria-hidden="true" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                                    stroke-linejoin="round">
                                    <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path>
                                    <polyline points="17 21 17 13 7 13 7 21"></polyline>
                                    <polyline points="7 3 7 8 15 8"></polyline>
                                </svg>
                                <span x-text="savingProject ? 'Saving Survey...' : 'Save Current Survey'"></span>
                            </button>

                            <div class="w-full flex justify-between items-center p-2 rounded-lg">
                                <span class="flex items-center gap-2">
                                    <svg class="w-4 h-4" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"
                                        viewBox="0 0 128 128">
                                        <defs>
                                            <linearGradient id="SVG7pxEXcwp" x1="53.974" x2="94.163"
                                                y1="54.974" y2="71.829"
                                                gradientTransform="translate(29.387 60.096)scale(1.1436)"
                                                gradientUnits="userSpaceOnUse">
                                                <stop offset="0" stop-color="#249361" />
                                                <stop offset="1" stop-color="#3ecf8e" />
                                            </linearGradient>
                                            <linearGradient id="SVGwe4qUjnW" x1="36.156" x2="54.484"
                                                y1="30.578" y2="65.081"
                                                gradientTransform="translate(29.387 60.096)scale(1.1436)"
                                                gradientUnits="userSpaceOnUse">
                                                <stop offset="0" />
                                                <stop offset="1" stop-opacity="0" />
                                            </linearGradient>
                                        </defs>
                                        <path fill="url(#SVG7pxEXcwp)"
                                            d="M102.24 186.21c-3.267 4.117-9.904 1.862-9.977-3.397l-1.156-76.906h51.715c9.365 0 14.587 10.817 8.763 18.149z"
                                            transform="translate(-27.722 -60.338)" />
                                        <path fill="url(#SVGwe4qUjnW)" fill-opacity=".2"
                                            d="M102.24 186.21c-3.267 4.117-9.904 1.862-9.977-3.397l-1.156-76.906h51.715c9.365 0 14.587 10.817 8.763 18.149z"
                                            transform="translate(-27.722 -60.338)" />
                                        <path fill="#3ecf8e"
                                            d="M53.484 2.128c3.267-4.117 9.905-1.862 9.977 3.396l.508 76.907H12.902c-9.365 0-14.587-10.817-8.764-18.149z" />
                                    </svg>
                                    <span>Supabase Auth</span>
                                </span>
                                <span class="text-(--success) text-[11px] font-medium">Verified</span>
                            </div>

                            <div class="h-px w-full bg-(--border-subtle) my-2" aria-hidden="true"></div>

                            <button type="button" role="menuitem" @click="closeDropdown(); logoutUser()"
                                class="w-full text-left cursor-pointer flex items-center gap-2 p-2 rounded-lg transition-colors duration-200 hover:bg-(--error-bg) hover:text-(--error)">
                                <svg class="h-4 w-4" aria-hidden="true" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                                    stroke-linejoin="round">
                                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                                    <polyline points="16 17 21 12 16 7"></polyline>
                                    <line x1="21" x2="9" y1="12" y2="12"></line>
                                </svg>
                                <span>Sign Out</span>
                            </button>
                        </div>
                    </div>
                </div>
            </header>

            <!-- Bottom Map Layer Controls & Telemetry -->
            <div class="sm:w-fit pointer-events-auto space-y-1.5">
                <!-- Irradiance Layer Legend Pill -->
                <div x-show="activeLayer === 'irradiance'" x-transition.opacity.duration.150ms style="display: none;"
                    class="px-2.5 py-1.5 rounded-xl border border-(--border-subtle) bg-(--surface-glass) backdrop-blur-lg flex items-center justify-between gap-3 text-[10px]">
                    <span class="text-(--text-secondary) font-medium">Solar Irradiance (GHI)</span>
                    <div class="flex items-center gap-1.5">
                        <span class="text-(--text-muted)">3.8</span>
                        <span
                            class="h-1.5 w-20 rounded-full bg-gradient-to-r from-sky-400 via-emerald-400 to-amber-300"></span>
                        <span class="text-(--text-primary) font-semibold">6.4 kWh/m²</span>
                    </div>
                </div>

                <div
                    class="p-1 rounded-xl border border-(--border-subtle) bg-(--surface-glass) backdrop-blur-lg flex justify-between items-center gap-1.5">
                    <template x-for="layer in mapLayers" :key="layer.id">
                        <button type="button" @click="activeLayer = layer.id"
                            :aria-pressed="activeLayer === layer.id"
                            :class="activeLayer === layer.id ?
                                'text-(--text-primary) bg-(--accent-bg) border-(--accent-border)' :
                                'text-(--text-secondary) border-transparent hover:text-(--text-primary)'"
                            class="px-2.5 py-1 text-[11px] font-medium rounded-lg border cursor-pointer transition-colors duration-200"
                            x-text="layer.label">
                        </button>
                    </template>
                    <div class="h-4 w-px bg-(--border-subtle) mx-1" aria-hidden="true"></div>
                    <button type="button" @click="zoomIn()" aria-label="Zoom in"
                        class="text-(--text-secondary) px-2 py-1 text-xs font-semibold rounded-lg cursor-pointer transition-colors duration-200 hover:bg-(--surface-hover) hover:text-(--text-primary)">
                        +
                    </button>
                    <button type="button" @click="zoomOut()" aria-label="Zoom out"
                        class="text-(--text-secondary) px-2 py-1 text-xs font-semibold rounded-lg cursor-pointer transition-colors duration-200 hover:bg-(--surface-hover) hover:text-(--text-primary)">
                        −
                    </button>
                </div>

                <div
                    class="sm:flex hidden px-2.5 py-1.5 text-[10px] text-(--text-secondary) rounded-xl border border-(--border-subtle) bg-(--surface-glass) backdrop-blur-lg justify-between items-center gap-3">
                    <span class="flex items-center gap-1.5">
                        <span class="h-1.5 w-1.5 rounded-full bg-(--success)" aria-hidden="true"></span>
                        <span x-text="activeCoords"></span>
                    </span>
                    <span class="text-(--border-subtle)">|</span>
                    <span class="flex items-center gap-1.5">
                        <span>GHI: <strong class="text-(--text-primary)"
                                x-text="`${estimatedGhi.toFixed(2)} kWh/m²/d`"></strong></span>
                        <span class="px-1.5 py-0.2 rounded text-[9px] font-medium border"
                            :class="irradianceSource === 'NASA POWER'
                                ?
                                'border-(--success)/40 bg-(--success)/10 text-(--success)' :
                                'border-(--border-subtle) text-(--text-muted)'"
                            x-text="irradianceLoading ? 'Syncing...' : irradianceSource">
                        </span>
                    </span>
                </div>
            </div>
        </div>

        <!-- Right Side Panel (Always Open on md+) -->
        <aside aria-label="Workspace panel" :class="menuOpen ? 'right-0' : '-right-full'"
            class="pointer-events-auto md:relative md:right-0 fixed top-0 w-full md:w-[400px] md:shrink-0 inset-y-0 h-full p-3 md:rounded-xl border border-(--border-subtle) bg-(--surface-glass) backdrop-blur-lg transition-[right] duration-200 ease-out flex flex-col justify-between gap-3 overflow-y-auto z-20">

            <div class="space-y-3">
                <!-- Panel Header -->
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <span class="h-2 w-2 rounded-full bg-(--success)" aria-hidden="true"></span>
                        <h2 class="text-xs font-bold text-(--text-primary) tracking-wide">Roof Solar Capacity</h2>
                    </div>

                    <div class="flex items-center gap-1.5">
                        <button x-show="hasRoof" style="display: none;" type="button" :disabled="savingProject"
                            @click="saveCurrentProject()"
                            class="border border-(--border-subtle) bg-(--surface-secondary) hover:border-(--accent-border) hover:text-(--accent-text) disabled:opacity-50 disabled:cursor-wait text-[10px] text-(--text-primary) font-medium py-0.5 px-2 rounded-md cursor-pointer transition-colors"
                            x-text="savingProject ? 'Saving...' : (activeProjectId ? 'Update' : 'Save')">
                        </button>

                        <span
                            :class="activeProjectId
                                ?
                                'border-(--success)/50 bg-(--success)/10 text-(--success)' :
                                'border-(--accent-border) bg-(--accent-bg) text-(--accent-text)'"
                            class="border text-[10px] font-medium py-0.5 px-2 rounded-md"
                            x-text="activeProjectId ? 'Cloud Synced' : (hasRoof ? 'Unsaved Draft' : 'Draw Roof')">
                        </span>

                        <button type="button" @click="menuOpen = false" aria-label="Close menu"
                            class="md:hidden border border-(--border-subtle) bg-(--surface-secondary) rounded-lg p-2 text-(--text-secondary) hover:text-(--text-primary) cursor-pointer">
                            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="12px" height="12px"
                                viewBox="2 2 20 20">
                                <path fill="none" stroke="currentColor" stroke-linecap="round"
                                    stroke-linejoin="round" stroke-width="2"
                                    d="m21 21l-9-9m0 0L3 3m9 9l9-9m-9 9l-9 9" />
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Drawer tabs: Overview / Engineering / Grid -->
                <div
                    class="grid grid-cols-3 gap-1 p-1 rounded-xl border border-(--border-subtle) bg-(--surface-secondary)">
                    <template
                        x-for="tab in [{ id: 'overview', label: 'Overview' }, { id: 'engineering', label: 'Engineering' }, { id: 'grid', label: 'Grid' }]"
                        :key="tab.id">
                        <button type="button" @click="drawerTab = tab.id" :aria-pressed="drawerTab === tab.id"
                            :class="drawerTab === tab.id ?
                                'border-(--accent-border) bg-(--accent-bg) text-(--accent-text)' :
                                'border-transparent text-(--text-secondary) hover:text-(--text-primary)'"
                            class="py-1.5 rounded-lg border text-[11px] font-semibold transition-colors cursor-pointer"
                            x-text="tab.label"></button>
                    </template>
                </div>

                <div x-show="drawerTab === 'overview'" class="space-y-3">

                    <!-- Selected Roof Info -->
                    <div
                        class="p-3 rounded-xl border border-(--border-subtle) bg-(--surface-secondary) flex items-center justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <input type="text" x-model="roofName" aria-label="Building or roof name"
                                class="w-full bg-transparent text-xs font-semibold text-(--text-primary) truncate outline-none border-b border-transparent focus:border-(--accent-border) transition-colors" />
                            <p class="text-[11px] text-(--text-secondary) mt-0.5"
                                x-text="hasRoof
                                ? `Azimuth ${roofAzimuth}° ${roofCardinal} • ${obstacles.length} Obstacle${obstacles.length === 1 ? '' : 's'}`
                                : 'Click Draw tool (or press D) to outline any roof'">
                            </p>
                        </div>
                        <span class="text-xs font-bold text-(--text-primary) shrink-0"
                            x-text="`${Math.round(grossRoofArea)} m²`"></span>
                    </div>

                    <!-- 2x2 Bento KPI Grid -->
                    <div class="grid grid-cols-2 gap-2.5">
                        <div class="p-3 rounded-xl border border-(--border-subtle) bg-(--surface-secondary)">
                            <span class="text-[11px] text-(--text-secondary)">Usable Area</span>
                            <p class="text-lg font-bold text-(--text-primary) mt-1 leading-none">
                                <span x-text="Math.round(usableRoofArea)"></span>
                                <span class="text-xs font-normal text-(--text-secondary)">m²</span>
                            </p>
                            <span class="block text-[10px] text-(--text-muted) mt-1.5"
                                x-text="`${setbackPct}% setback${obstacleArea > 0 ? ` • -${Math.round(obstacleArea)}m²` : ''}`"></span>
                        </div>

                        <div class="p-3 rounded-xl border border-(--border-subtle) bg-(--surface-secondary)">
                            <span class="text-[11px] text-(--text-secondary)">Panel Count</span>
                            <p class="text-lg font-bold text-(--text-primary) mt-1 leading-none">
                                <span x-text="activePanelCount"></span>
                                <span class="text-xs font-normal text-(--text-secondary)">units</span>
                            </p>
                            <span class="block text-[10px] text-(--accent-text) mt-1.5"
                                x-text="disabledPanels.length > 0
                                ? `${selectedWattage}W (${disabledPanels.length} muted)`
                                : `${selectedWattage}W Mono N-Type`"></span>
                        </div>

                        <div class="p-3 rounded-xl border border-(--border-subtle) bg-(--surface-secondary)">
                            <span class="text-[11px] text-(--text-secondary)">System Capacity</span>
                            <p class="text-lg font-bold text-(--accent-text) mt-1 leading-none">
                                <span x-text="systemKw.toFixed(1)"></span>
                                <span class="text-xs font-normal text-(--text-secondary)">kWp</span>
                            </p>
                            <span class="block text-[10px] text-(--success) mt-1.5"
                                x-text="`${(tiltEfficiency * 100).toFixed(1)}% tilt efficiency`"></span>
                        </div>

                        <div class="p-3 rounded-xl border border-(--border-subtle) bg-(--surface-secondary)">
                            <span class="text-[11px] text-(--text-secondary)">Annual Yield</span>
                            <p class="text-lg font-bold text-(--text-primary) mt-1 leading-none">
                                <span x-text="annualYieldMwh.toFixed(1)"></span>
                                <span class="text-xs font-normal text-(--text-secondary)">MWh</span>
                            </p>
                            <span class="block text-[10px] text-(--text-muted) mt-1.5"
                                x-text="`${co2OffsetTons.toFixed(1)} t CO₂ offset/yr`"></span>
                        </div>
                    </div>

                    <!-- Financial Estimate -->
                    <div
                        class="p-3 rounded-xl border border-(--border-subtle) bg-(--surface-secondary) space-y-2 text-xs">
                        <div class="flex items-center justify-between">
                            <div>
                                <span class="block text-[10px] text-(--text-secondary)">Est. Monthly Savings</span>
                                <strong class="text-sm font-bold text-(--text-primary)"
                                    x-text="`Rs ${formatPKR(monthlySavingsPkr)} / mo`"></strong>
                            </div>
                            <div class="h-7 w-px bg-(--border-subtle)" aria-hidden="true"></div>
                            <div class="text-right">
                                <span class="block text-[10px] text-(--text-secondary)">Payback Period</span>
                                <strong class="text-sm font-bold text-(--success)"
                                    x-text="paybackYears > 0 ? `${paybackYears.toFixed(1)} Years` : '—'"></strong>
                            </div>
                        </div>
                        <div
                            class="pt-1.5 border-t border-(--border-subtle) flex items-center justify-between text-[10px] text-(--text-secondary)">
                            <span x-text="`Turnkey CAPEX: Rs ${formatPKR(totalCostPkr)}`"></span>
                            <label class="flex items-center gap-1">
                                <span>Tariff:</span>
                                <input type="number" min="15" max="150" step="1"
                                    x-model.number="tariffPkrPerKwh" aria-label="Electricity tariff in PKR per kWh"
                                    class="w-11 px-1 py-0.5 rounded bg-(--surface-glass) border border-(--border-subtle) text-(--text-primary) text-right font-medium outline-none focus:border-(--accent-border)" />
                                <span>Rs/kWh</span>
                            </label>
                        </div>
                    </div>
                    <!-- NEPRA Split-Tariff & Self-Consumption Controls -->
                    <div class="p-3 rounded-xl border border-(--border-subtle) bg-(--surface-secondary) space-y-2.5">
                        <div class="flex items-center justify-between text-[11px]">
                            <label for="self-consumption-slider" class="font-medium text-(--text-secondary)">
                                Daytime Self-Consumption
                            </label>
                            <span class="font-bold text-(--accent-text)" x-text="`${selfConsumptionPct}%`"></span>
                        </div>

                        <input id="self-consumption-slider" type="range" min="20" max="100"
                            step="5" x-model.number="selfConsumptionPct"
                            class="w-full h-1.5 rounded-full bg-(--surface-hover) accent-(--accent-text) cursor-pointer">

                        <div class="flex items-center justify-between gap-2 text-[10px] text-(--text-secondary)">
                            <div class="flex items-center gap-1">
                                <button type="button" @click="selfConsumptionPct = 55; exportTariffPkrPerKwh = 11"
                                    class="px-1.5 py-0.5 rounded border border-(--border-subtle) hover:border-(--accent-border) hover:text-(--text-primary) transition cursor-pointer">
                                    Home 55%
                                </button>
                                <button type="button" @click="selfConsumptionPct = 80; exportTariffPkrPerKwh = 11"
                                    class="px-1.5 py-0.5 rounded border border-(--border-subtle) hover:border-(--accent-border) hover:text-(--text-primary) transition cursor-pointer">
                                    Commercial 80%
                                </button>
                            </div>

                            <label class="flex items-center gap-1">
                                <span>Export:</span>
                                <input type="number" min="0" max="100" step="1"
                                    x-model.number="exportTariffPkrPerKwh"
                                    aria-label="Export Buyback Tariff in PKR per kWh"
                                    class="w-11 px-1.5 py-0.5 text-right font-semibold text-(--text-primary) bg-(--surface-glass) border border-(--border-subtle) rounded focus:outline-none focus:border-(--accent-border)">
                                <span>Rs</span>
                            </label>
                        </div>

                        <div x-show="hasRoof && activePanelCount > 0" style="display: none;"
                            class="pt-1.5 border-t border-(--border-subtle) flex items-center justify-between text-[10px]">
                            <span class="text-(--text-secondary)">
                                25-Yr Net: <strong class="text-(--success)"
                                    x-text="`Rs ${formatPKR(financial25Year.netSavingsPkr)}`"></strong>
                            </span>
                            <span class="text-(--text-secondary)">
                                LCOE: <strong class="text-(--text-primary)"
                                    x-text="`Rs ${financial25Year.lcoePkr}/kWh`"></strong>
                            </span>
                        </div>
                    </div>
                </div>

                <div x-show="drawerTab === 'engineering'" class="space-y-3">

                    <!-- Array Parameters -->
                    <div class="p-3 rounded-xl border border-(--border-subtle) bg-(--surface-secondary) space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold text-(--text-primary)">Array Parameters</span>
                            <div class="flex items-center gap-1 text-[10px]">
                                <button type="button" @click="orientation = 'portrait'"
                                    :class="orientation === 'portrait' ?
                                        'text-(--accent-text) bg-(--accent-bg) border-(--accent-border)' :
                                        'text-(--text-secondary) border-transparent'"
                                    class="px-1.5 py-0.5 rounded border cursor-pointer transition-colors">
                                    Portrait
                                </button>
                                <button type="button" @click="orientation = 'landscape'"
                                    :class="orientation === 'landscape' ?
                                        'text-(--accent-text) bg-(--accent-bg) border-(--accent-border)' :
                                        'text-(--text-secondary) border-transparent'"
                                    class="px-1.5 py-0.5 rounded border cursor-pointer transition-colors">
                                    Landscape
                                </button>
                            </div>
                        </div>

                        <div class="space-y-1.5">
                            <div class="flex justify-between text-[11px]">
                                <span class="text-(--text-secondary)">Module Rating</span>
                                <span class="text-(--text-primary) font-medium"
                                    x-text="`${selectedWattage} W`"></span>
                            </div>
                            <div class="grid grid-cols-3 gap-1.5 text-[11px]">
                                <template x-for="watt in [450, 550, 585]" :key="watt">
                                    <button type="button" @click="selectedWattage = watt"
                                        :aria-pressed="selectedWattage === watt"
                                        :class="selectedWattage === watt ?
                                            'border-(--accent-border) bg-(--accent-bg) text-(--accent-text) font-medium' :
                                            'border-(--border-subtle) bg-(--surface-glass) text-(--text-secondary) hover:text-(--text-primary)'"
                                        class="py-1 rounded-lg border transition-colors cursor-pointer"
                                        x-text="`${watt}W`">
                                    </button>
                                </template>
                            </div>
                        </div>

                        <div class="space-y-1.5">
                            <div class="flex justify-between text-[11px]">
                                <label for="tilt-slider" class="text-(--text-secondary)">Panel Tilt Angle</label>
                                <span class="text-(--text-primary) font-medium" x-text="`${tiltAngle}°`"></span>
                            </div>
                            <input id="tilt-slider" type="range" min="5" max="40"
                                x-model.number.debounce.60ms="tiltAngle"
                                class="w-full h-1.5 rounded-full bg-(--surface-hover) accent-(--accent-text) cursor-pointer">
                        </div>

                        <div class="space-y-1.5">
                            <div class="flex justify-between text-[11px]">
                                <label for="setback-slider" class="text-(--text-secondary)">Obstruction &amp;
                                    Setback</label>
                                <span class="text-(--text-primary) font-medium" x-text="`${setbackPct}%`"></span>
                            </div>
                            <input id="setback-slider" type="range" min="5" max="35"
                                x-model.number.debounce.80ms="setbackPct"
                                class="w-full h-1.5 rounded-full bg-(--surface-hover) accent-(--accent-text) cursor-pointer">
                        </div>
                    </div>

                    <!-- 12-Month Solar Yield Profile -->
                    <div class="p-3 rounded-xl border border-(--border-subtle) bg-(--surface-secondary)">
                        <div class="flex items-center justify-between mb-2.5">
                            <span class="text-xs font-semibold text-(--text-primary)">Monthly Generation</span>
                            <span class="text-[10px] text-(--text-secondary)"
                                x-text="`Avg ${formatPKR(monthlyKwh)} kWh / mo`"></span>
                        </div>
                        <div class="grid grid-cols-12 gap-1.5 items-end h-16">
                            <template x-for="(bar, idx) in monthlyYieldBars" :key="idx">
                                <div class="flex flex-col items-center gap-1 h-full justify-end"
                                    :title="`${bar.fullMonth}: ${formatPKR(bar.kwh)} kWh`">
                                    <div class="w-full rounded-t bg-(--accent) transition-all duration-200"
                                        :style="`height: ${bar.heightPct}%`"
                                        :class="bar.peak ? 'opacity-100' : 'opacity-75'"></div>
                                    <span class="text-[9px]"
                                        :class="bar.peak ? 'text-(--text-primary) font-semibold' : 'text-(--text-muted)'"
                                        x-text="bar.label"></span>
                                </div>
                            </template>
                        </div>
                    </div>

                    <!-- Dynamic Engineering Audit Status -->
                    <div class="p-3 rounded-xl border border-(--border-subtle) bg-(--surface-secondary) space-y-2">
                        <div class="flex items-center justify-between text-[11px]">
                            <span class="font-semibold text-(--text-primary) flex items-center gap-1.5">
                                <span class="h-1.5 w-1.5 rounded-full bg-(--success)" aria-hidden="true"></span>
                                Engineering Audit Ready
                            </span>
                            <span class="text-(--success) text-[10px] font-medium"
                                x-text="systemKw >= 25 ? '3-Phase PESCO' : 'Net Metering'"></span>
                        </div>

                        <div x-show="hasRoof && activePanelCount > 0" style="display: none;"
                            class="grid grid-cols-3 gap-1.5 text-center pt-0.5">
                            <div class="p-1.5 rounded-lg bg-(--surface-glass) border border-(--border-subtle)">
                                <span class="block text-[9px] text-(--text-secondary)">Row Pitch</span>
                                <strong class="text-[11px] font-bold text-(--text-primary)"
                                    x-text="`${rowPitchM.toFixed(2)} m`"></strong>
                            </div>
                            <div class="p-1.5 rounded-lg bg-(--surface-glass) border border-(--border-subtle)">
                                <span class="block text-[9px] text-(--text-secondary)">MPPT Strings</span>
                                <strong class="text-[11px] font-bold text-(--accent-text)"
                                    x-text="electricalDesign.summary"></strong>
                            </div>
                            <div class="p-1.5 rounded-lg bg-(--surface-glass) border border-(--border-subtle)">
                                <span class="block text-[9px] text-(--text-secondary)">Max String Voc</span>
                                <strong class="text-[11px] font-bold text-(--text-primary)"
                                    x-text="`${electricalDesign.vocColdV} V`"></strong>
                            </div>
                        </div>

                        <p class="text-[11px] text-(--text-secondary) leading-relaxed" x-text="auditRecommendation">
                        </p>
                    </div>

                    <!-- Supabase Edge Function AI Structural & Yield Audit -->
                    <div class="p-3 rounded-xl border border-(--border-subtle) bg-(--surface-secondary) space-y-2">
                        <div class="flex items-center justify-between text-[11px]">
                            <span class="font-semibold text-(--text-primary) flex items-center gap-1.5">
                                <span class="h-1.5 w-1.5 rounded-full bg-(--cyan)" aria-hidden="true"></span>
                                AI Solar Audit
                            </span>
                            <span class="text-[10px] font-medium"
                                :class="aiAuditSource === 'supabase-edge' ? 'text-(--success)' : (aiAudit ? 'text-(--sand)' :
                                    'text-(--text-muted)')"
                                x-text="aiAuditSource === 'supabase-edge'
                                ? 'Edge Function'
                                : (aiAudit ? 'Local model' : 'Not run')"></span>
                        </div>

                        <button type="button" @click="runAiAudit()"
                            :disabled="aiAuditLoading || !hasRoof || activePanelCount === 0"
                            class="w-full py-1.5 rounded-lg border border-(--cyan)/40 bg-(--cyan-bg) text-(--cyan) hover:bg-(--cyan) hover:text-(--surface-primary) disabled:opacity-40 disabled:cursor-not-allowed text-[11px] font-semibold transition-colors cursor-pointer"
                            x-text="aiAuditLoading ? 'Running Supabase Edge Function…' : 'Run AI Audit'"></button>

                        <template x-if="aiAudit">
                            <div class="space-y-1.5 text-[11px] leading-relaxed">
                                <div class="flex items-center justify-between">
                                    <span class="font-semibold text-(--success)"
                                        x-text="aiAudit.status || 'Pending'"></span>
                                    <span class="text-(--text-muted)"
                                        x-text="`${Math.round((aiAudit.confidence || 0) * 100)}% confidence`"></span>
                                </div>
                                <p class="text-(--text-primary)" x-text="aiAudit.inverter_spec"></p>
                                <p class="text-(--text-secondary)" x-text="aiAudit.net_metering"></p>
                                <p class="text-(--text-secondary)" x-text="aiAudit.structural_note"></p>
                                <template x-if="Array.isArray(aiAudit.warnings) && aiAudit.warnings.length">
                                    <ul class="space-y-0.5 pt-0.5">
                                        <template x-for="warning in aiAudit.warnings" :key="warning">
                                            <li class="text-(--sand) flex gap-1.5">
                                                <span aria-hidden="true">•</span>
                                                <span x-text="warning"></span>
                                            </li>
                                        </template>
                                    </ul>
                                </template>
                            </div>
                        </template>

                        <p x-show="aiAuditError" style="display: none;" class="text-[10px] text-(--text-muted)"
                            x-text="`Edge fallback: ${aiAuditError}`"></p>
                    </div>

                </div>

                <div x-show="drawerTab === 'grid'" class="space-y-3">

                    <!-- Nearby Microgrid (500m Neighborhood Aggregation) -->
                    <div class="p-3 rounded-xl border border-(--border-subtle) bg-(--surface-secondary) space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-1.5">
                                <span class="h-1.5 w-1.5 rounded-full"
                                    :class="nearbySummary.count > 0 ? 'bg-(--success) animate-pulse' : 'bg-(--text-muted)'"
                                    aria-hidden="true"></span>
                                <span class="text-xs font-semibold text-(--text-primary)">Nearby Microgrid</span>
                                <span
                                    class="px-1.5 py-0.5 rounded text-[9px] font-medium border border-(--border-subtle) bg-(--surface-glass) text-(--text-secondary)">
                                    500m
                                </span>
                            </div>

                            <button type="button" @click="nearbyEnabled = !nearbyEnabled"
                                :aria-pressed="nearbyEnabled"
                                :class="nearbyEnabled ? 'border-(--accent-border) bg-(--accent-bg) text-(--accent-text)' :
                                    'border-(--border-subtle) bg-(--surface-glass) text-(--text-secondary)'"
                                class="px-2 py-0.5 rounded-md border text-[10px] font-medium cursor-pointer transition-colors"
                                x-text="nearbyEnabled ? 'Layer On' : 'Layer Off'">
                            </button>
                        </div>

                        <!-- Aggregated 500m Community Metrics -->
                        <div class="grid grid-cols-3 gap-1.5 text-center">
                            <div class="p-2 rounded-lg bg-(--surface-glass) border border-(--border-subtle)">
                                <span class="block text-[9px] text-(--text-secondary)">Neighbors</span>
                                <strong class="text-xs font-bold text-(--text-primary)"
                                    x-text="nearbySummary.count"></strong>
                            </div>
                            <div class="p-2 rounded-lg bg-(--surface-glass) border border-(--border-subtle)">
                                <span class="block text-[9px] text-(--text-secondary)">Grid Pool</span>
                                <strong class="text-xs font-bold text-(--accent-text)"
                                    x-text="`${nearbySummary.communityKw.toFixed(1)} kWp`"></strong>
                            </div>
                            <div class="p-2 rounded-lg bg-(--surface-glass) border border-(--border-subtle)">
                                <span class="block text-[9px] text-(--text-secondary)">Annual Pool</span>
                                <strong class="text-xs font-bold text-(--success)"
                                    x-text="`${nearbySummary.communityAnnualMwh.toFixed(1)} MWh`"></strong>
                            </div>
                        </div>

                        <!-- Neighboring Installations List -->
                        <template x-if="nearbyNeighbors.length > 0">
                            <div class="space-y-1 max-h-28 overflow-y-auto pr-0.5">
                                <template x-for="neighbor in nearbyNeighbors" :key="neighbor.id">
                                    <button type="button" @click="focusNeighborSite(neighbor)"
                                        class="w-full text-left flex items-center justify-between gap-2 px-2 py-1.5 rounded-lg bg-(--surface-glass) border border-transparent hover:border-(--accent-border) hover:bg-(--accent-bg) transition-colors cursor-pointer">
                                        <div class="min-w-0">
                                            <p class="text-[11px] font-medium text-(--text-primary) truncate"
                                                x-text="neighbor.building_name"></p>
                                            <span class="text-[9px] text-(--text-secondary)"
                                                x-text="`${neighbor.panel_count} panels • ${neighbor.distance_m}m away`"></span>
                                        </div>
                                        <span class="shrink-0 text-[10px] font-semibold text-(--success)"
                                            x-text="`${Number(neighbor.system_kw).toFixed(1)} kWp`"></span>
                                    </button>
                                </template>
                            </div>
                        </template>

                        <p x-show="nearbyNeighbors.length === 0"
                            class="text-[10px] text-(--text-muted) leading-relaxed">
                            No other surveyed roofs detected within 500m of this building.
                        </p>
                    </div>
                </div>
            </div>

            <!-- Primary actions: Supabase Storage PDF + Realtime co-design share -->
            <div class="grid grid-cols-2 gap-2 shrink-0">
                <button type="button" @click="exportEngineeringPdf()"
                    :disabled="pdfLoading || !hasRoof || activePanelCount === 0"
                    class="py-2.5 px-3 rounded-xl bg-(--accent) text-(--text-primary) hover:bg-(--accent-primary-hover) disabled:opacity-40 disabled:cursor-not-allowed text-[11px] font-bold transition-colors duration-200 cursor-pointer flex items-center justify-center gap-1.5">
                    <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="13" height="13"
                        viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                        <polyline points="14 2 14 8 20 8" />
                        <line x1="9" x2="15" y1="15" y2="15" />
                    </svg>
                    <span x-text="pdfLoading ? 'Building…' : 'Export Engineering PDF'"></span>
                </button>

                <button type="button" @click="shareLiveSession()" :disabled="shareLoading || !hasRoof"
                    class="py-2.5 px-3 rounded-xl border border-(--cyan)/50 bg-(--cyan-bg) text-(--cyan) hover:bg-(--cyan) hover:text-(--surface-primary) disabled:opacity-40 disabled:cursor-not-allowed text-[11px] font-bold transition-colors duration-200 cursor-pointer flex items-center justify-center gap-1.5">
                    <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="13" height="13"
                        viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="18" cy="5" r="3" />
                        <circle cx="6" cy="12" r="3" />
                        <circle cx="18" cy="19" r="3" />
                        <line x1="8.6" x2="15.4" y1="10.5" y2="6.5" />
                        <line x1="8.6" x2="15.4" y1="13.5" y2="17.5" />
                    </svg>
                    <span
                        x-text="shareLoading ? 'Starting…' : (liveRoomCode ? 'Live Session' : 'Share Live Session')"></span>
                </button>
            </div>

            <button type="button" @click="exportLayout()"
                class="w-full py-1.5 text-[10px] font-medium text-(--text-secondary) hover:text-(--text-primary) transition-colors cursor-pointer shrink-0">
                Download layout JSON + GeoJSON
            </button>
        </aside>
    </div>

    <!-- Live Co-Design Share Modal (Supabase Realtime Presence + Broadcast) -->
    <div x-show="shareOpen" style="display: none;" role="dialog" aria-modal="true"
        aria-labelledby="share-modal-title" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div @click="closeShareModal()" class="fixed inset-0 bg-(--surface-canvas)/70 backdrop-blur-sm"></div>

        <div
            class="modal-enter relative w-full max-w-[420px] p-6 rounded-2xl border border-(--border-subtle) bg-(--surface-glass) backdrop-blur-xl shadow-2xl space-y-4">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 id="share-modal-title" class="text-sm font-bold text-(--text-primary)">Live Co-Design Session
                    </h2>
                    <p class="text-[11px] text-(--text-secondary) mt-0.5">
                        Supabase Realtime Presence + Broadcast — every roof edit syncs instantly.
                    </p>
                </div>
                <button type="button" @click="closeShareModal()" aria-label="Close share dialog"
                    class="p-1 rounded-lg text-(--text-secondary) hover:text-(--text-primary) hover:bg-(--surface-hover) transition-colors cursor-pointer">
                    <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="14" height="14"
                        viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
                        stroke-linecap="round">
                        <path d="M18 6 6 18M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div class="flex items-center gap-4">
                <div
                    class="shrink-0 p-1.5 rounded-xl bg-(--text-primary) border border-(--border-subtle) overflow-hidden">
                    <template x-if="shareQr">
                        <img :src="shareQr" alt="QR code for the live co-design session"
                            class="w-28 h-28 rounded-md block" />
                    </template>
                    <div x-show="!shareQr" style="display: none;"
                        class="w-28 h-28 rounded-md bg-(--surface-secondary)">
                    </div>
                </div>

                <div class="min-w-0 space-y-2 text-[11px]">
                    <div>
                        <span class="block text-[10px] uppercase tracking-wide text-(--text-muted)">Room code</span>
                        <strong class="font-mono text-base text-(--success)" x-text="liveRoomCode || '—'"></strong>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span class="h-1.5 w-1.5 rounded-full bg-(--success) animate-pulse"
                            :class="liveStatus === 'live' ? '' : 'bg-(--warning)'" aria-hidden="true"></span>
                        <span class="text-(--text-secondary)"
                            x-text="`${liveStatus === 'live' ? 'Connected' : (liveStatus === 'connecting' ? 'Connecting…' : liveStatus)} • ${peersCount} peer${peersCount === 1 ? '' : 's'} online`"></span>
                    </div>
                    <template x-if="activePeers.length">
                        <div class="flex flex-wrap gap-1">
                            <template x-for="peer in activePeers" :key="peer.key">
                                <span
                                    class="px-1.5 py-0.5 rounded-md border border-(--border-subtle) bg-(--surface-secondary) text-(--text-primary)"
                                    x-text="peer.name || 'Guest Engineer'"></span>
                            </template>
                        </div>
                    </template>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <input readonly :value="shareUrl" aria-label="Shareable live session link"
                    class="flex-1 min-w-0 px-2.5 py-2 rounded-lg bg-(--surface-secondary) border border-(--border-subtle) text-[11px] text-(--text-secondary) outline-none focus:border-(--cyan)"
                    @focus="$el.select()" />
                <button type="button" @click="copyShareLink()"
                    class="shrink-0 px-3 py-2 rounded-lg bg-(--cyan) text-(--surface-primary) text-[11px] font-bold hover:opacity-90 transition-opacity cursor-pointer"
                    x-text="shareCopied ? 'Copied!' : 'Copy'"></button>
            </div>

            <p class="text-[10px] text-(--text-muted) leading-relaxed">
                Share the QR or link with a teammate. Their cursor and panel toggles stream over the
                <span class="text-(--cyan)">design-room</span> channel; rooms are created via
                <span class="text-(--cyan)">POST /api/sessions</span>.
            </p>
        </div>
    </div>

    <!-- Auth Modal -->
    <div x-show="modalOpen" style="display: none;" role="dialog" aria-modal="true"
        aria-labelledby="auth-modal-title" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div @click="closeModal()" :class="modalClosing ? 'modal-backdrop-leave' : 'modal-backdrop-enter'"
            class="fixed inset-0 bg-(--surface-glass) backdrop-blur-sm"></div>

        <div :class="modalClosing ? 'modal-leave' : 'modal-enter'"
            class="relative flex flex-col justify-between w-full max-w-[380px] min-h-[400px] p-7 rounded-2xl border border-(--border-subtle) bg-(--surface-glass) backdrop-blur-xl shadow-2xl">
            <button type="button" @click="closeModal()" :disabled="authLoading" aria-label="Close modal"
                class="absolute right-4 top-4 p-1 rounded-lg text-(--text-secondary) transition-colors duration-200 hover:text-(--text-primary) hover:bg-(--surface-hover) disabled:opacity-40 cursor-pointer">
                <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="15" height="15"
                    viewBox="5 5 14 14">
                    <path fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"
                        stroke-width="1.4" d="m18 18l-6-6m0 0L6 6m6 6l6-6m-6 6l-6 6" />
                </svg>
            </button>

            {{-- Brand & Purpose Header --}}
            <div class="flex flex-col items-center text-center pt-2">
                <div class="p-2.5 rounded-2xl bg-(--surface-secondary)/80 border border-(--border-subtle) mb-4">
                    <img class="w-12 h-12 object-contain" src="{{ asset('images/elite-vision.webp') }}"
                        alt="Elite Vision">
                </div>
                <h2 id="auth-modal-title" class="text-base font-semibold tracking-tight text-(--text-primary)">
                    Save &amp; Sync Your Surveys
                </h2>
                <p class="mt-1.5 text-xs leading-relaxed text-(--text-secondary) max-w-[270px]">
                    Sign in to store roof polygons, panel layouts, and PKR payback audits in your cloud workspace.
                </p>
            </div>

            {{-- OAuth Providers (Google & GitHub) --}}
            <div class="space-y-3 my-6">
                <button type="button" @click="selectProvider('google')" :disabled="authLoading"
                    class="w-full flex items-center gap-3 border border-(--border-subtle) px-4 py-3 rounded-xl bg-(--surface-secondary) text-(--text-primary) transition-all duration-200 hover:bg-(--surface-hover) hover:border-(--accent-border)/50 disabled:opacity-60 cursor-pointer">
                    <svg class="h-4 w-4 shrink-0" aria-hidden="true" viewBox="0 0 24 24">
                        <path fill="#4285F4"
                            d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.54-1.14 2.85-2.4 3.72v3.05h3.88c2.27-2.09 3.665-5.17 3.665-8.26Z" />
                        <path fill="#34A853"
                            d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24Z" />
                        <path fill="#FBBC05"
                            d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14Z" />
                        <path fill="#EA4335"
                            d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96Z" />
                    </svg>
                    <span class="flex-1 text-center text-sm font-medium"
                        x-text="authLoading && authProvider === 'google' ? 'Redirecting to Google...' : 'Continue with Google'">
                        Continue with Google
                    </span>
                </button>

                <button type="button" @click="selectProvider('github')" :disabled="authLoading"
                    class="w-full flex items-center gap-3 border border-(--border-subtle) px-4 py-3 rounded-xl bg-(--surface-secondary) text-(--text-primary) transition-all duration-200 hover:bg-(--surface-hover) hover:border-(--accent-border)/50 disabled:opacity-60 cursor-pointer">
                    <svg class="h-4 w-4 shrink-0 fill-current" aria-hidden="true" viewBox="0 0 24 24">
                        <path
                            d="M12 .297c-6.63 0-12 5.373-12 12 0 5.303 3.438 9.8 8.205 11.385.6.113.82-.258.82-.577 0-.285-.01-1.04-.015-2.04-3.338.724-4.042-1.61-4.042-1.61C4.422 18.07 3.633 17.7 3.633 17.7c-1.087-.744.084-.729.084-.729 1.205.084 1.838 1.236 1.838 1.236 1.07 1.835 2.809 1.305 3.495.998.108-.776.417-1.305.76-1.605-2.665-.3-5.466-1.332-5.466-5.93 0-1.31.465-2.38 1.235-3.22-.135-.303-.54-1.523.105-3.176 0 0 1.005-.322 3.3 1.23.96-.267 1.98-.399 3-.405 1.02.006 2.04.138 3 .405 2.28-1.552 3.285-1.23 3.285-1.23.645 1.653.24 2.873.12 3.176.765.84 1.23 1.91 1.23 3.22 0 4.61-2.805 5.625-5.475 5.92.42.36.81 1.096.81 2.22 0 1.606-.015 2.896-.015 3.286 0 .315.21.69.825.57C20.565 22.092 24 17.592 24 12.297c0-6.627-5.373-12-12-12" />
                    </svg>
                    <span class="flex-1 text-center text-sm font-medium"
                        x-text="authLoading && authProvider === 'github' ? 'Redirecting to GitHub...' : 'Continue with GitHub'">
                        Continue with GitHub
                    </span>
                </button>
            </div>

            {{-- Footer --}}
            <div
                class="flex items-center justify-between border-t border-(--border-subtle) pt-3.5 text-[11px] text-(--text-muted)">
                <span class="flex items-center gap-1.5">
                    <span class="h-1.5 w-1.5 rounded-full bg-(--success)" aria-hidden="true"></span>
                    Secured by Supabase Auth
                </span>
                <span class="font-medium text-(--text-secondary)">Elite Vision</span>
            </div>
        </div>
    </div>

    <!-- Saved Roof Projects Modal -->
    <div x-show="projectsOpen" style="display: none;" role="dialog" aria-modal="true"
        aria-labelledby="projects-modal-title" class="fixed inset-0 z-50 flex items-center justify-center">
        <div @click="closeProjectsModal()" :class="projectsClosing ? 'modal-backdrop-leave' : 'modal-backdrop-enter'"
            class="fixed inset-0 bg-(--surface-glass) backdrop-blur-sm"></div>

        <div :class="projectsClosing ? 'modal-leave' : 'modal-enter'"
            class="relative p-5 m-3 rounded-xl border border-(--border-subtle) bg-(--surface-glass) backdrop-blur-lg w-full max-w-md space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h2 id="projects-modal-title" class="text-sm font-bold text-(--text-primary)">My Roof Projects
                    </h2>
                    <p class="text-[11px] text-(--text-secondary)">Saved CAD roof surveys &amp; capacity estimates</p>
                </div>
                <button type="button" @click="closeProjectsModal()" aria-label="Close projects modal"
                    class="text-(--text-secondary) hover:text-(--text-primary) cursor-pointer p-1">
                    <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="14" height="14"
                        viewBox="5 5 14 14">
                        <path fill="none" stroke="currentColor" stroke-linecap="round"
                            stroke-linejoin="round" stroke-width="1.5" d="m18 18l-6-6m0 0L6 6m6 6l6-6m-6 6l-6 6" />
                    </svg>
                </button>
            </div>

            <button type="button" @click="saveCurrentProject()" :disabled="savingProject"
                class="w-full py-2 px-3 rounded-xl border border-(--accent-border) bg-(--accent-bg) text-(--accent-text) hover:bg-(--accent) hover:text-(--text-primary) disabled:opacity-50 disabled:cursor-wait text-xs font-semibold transition-colors cursor-pointer"
                x-text="savingProject ? 'Saving Active Roof Survey...' : '+ Save Active Roof Survey'">
            </button>

            <div class="space-y-2 max-h-72 overflow-y-auto pr-1">
                <p x-show="savedProjects.length === 0"
                    class="text-xs text-(--text-secondary) text-center py-6 border border-dashed border-(--border-subtle) rounded-xl">
                    No saved roof surveys yet. Outline a roof on the map and save it to your cloud workspace.
                </p>

                <template x-for="proj in savedProjects" :key="proj.id">
                    <div
                        class="p-3 rounded-xl border border-(--border-subtle) bg-(--surface-secondary) flex items-center justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-semibold text-(--text-primary) truncate"
                                x-text="proj.building_name"></p>
                            <p class="text-[10px] text-(--text-secondary) mt-0.5"
                                x-text="`${proj.panel_count} panels • ${Number(proj.system_kw).toFixed(1)} kWp • ${Number(proj.annual_mwh).toFixed(1)} MWh/yr`">
                            </p>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <button type="button" @click="openSavedProject(proj)"
                                class="px-2.5 py-1 rounded-lg bg-(--accent-bg) border border-(--accent-border) text-(--accent-text) text-[11px] font-medium hover:bg-(--accent) hover:text-(--text-primary) cursor-pointer transition-colors">
                                Load
                            </button>
                            <button type="button" @click="deleteSavedProject(proj.id)"
                                aria-label="Delete saved project"
                                class="p-1.5 rounded-lg border border-(--border-subtle) text-(--text-secondary) hover:text-(--error) hover:border-(--error) cursor-pointer transition-colors">
                                <svg aria-hidden="true" width="12" height="12" viewBox="0 0 24 24"
                                    fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                    stroke-linejoin="round">
                                    <line x1="18" x2="6" y1="6" y2="18"></line>
                                    <line x1="6" x2="18" y1="6" y2="18"></line>
                                </svg>
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>

    <!-- Alert Toast Stack -->
    <div x-data="alertCenter" @elite-vision:alert.window="add($event.detail)"
        class="fixed top-3 inset-x-0 z-50 flex flex-col items-center gap-2 px-3 pointer-events-none">
        <template x-for="alert in alerts" :key="alert.id">
            <div x-show="alert.visible" x-transition:enter="transition ease-out duration-250"
                x-transition:enter-start="opacity-0 -translate-y-3 scale-95"
                x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                x-transition:leave="transition ease-in duration-200"
                x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                x-transition:leave-end="opacity-0 -translate-y-2 scale-95" @mouseenter="pause(alert)"
                @mouseleave="resume(alert)" :role="alert.type === 'error' ? 'alert' : 'status'"
                class="pointer-events-auto px-2.5 py-1.5 flex items-center gap-2 border border-(--border-subtle) bg-(--surface-glass) backdrop-blur-lg rounded-full w-full max-w-80">

                <!-- Success Icon -->
                <svg x-show="alert.type === 'success'" class="text-(--success) shrink-0" aria-hidden="true"
                    width="18" height="18" viewBox="2 2 20 20">
                    <g fill="currentColor">
                        <path fill-opacity="0.4"
                            d="M2 12C2 6.477 6.477 2 12 2s10 4.477 10 10s-4.477 10-10 10S2 17.523 2 12" />
                        <path
                            d="m10.933 13.519l4.299-5.159a1 1 0 1 1 1.536 1.28l-5 6a1 1 0 0 1-1.475.067l-3-3a.999.999 0 1 1 1.414-1.414Z" />
                    </g>
                </svg>

                <!-- Error Icon -->
                <svg x-show="alert.type === 'error'" class="text-(--error) shrink-0" aria-hidden="true"
                    width="18" height="18" viewBox="2 2 20 20">
                    <g fill="currentColor">
                        <path d="M22 12c0 5.523-4.477 10-10 10S2 17.523 2 12S6.477 2 12 2s10 4.477 10 10"
                            opacity="0.4" />
                        <path
                            d="M8.97 8.97a.75.75 0 0 1 1.06 0L12 10.94l1.97-1.97a.75.75 0 1 1 1.06 1.06L13.06 12l1.97 1.97a.75.75 0 0 1-1.06 1.06L12 13.06l-1.97 1.97a.75.75 0 0 1-1.06-1.06L10.94 12l-1.97-1.97a.75.75 0 0 1 0-1.06" />
                    </g>
                </svg>

                <!-- Info / Confirm Icon -->
                <svg x-show="alert.type === 'info' || alert.type === 'confirm'"
                    class="text-(--accent-text) shrink-0" aria-hidden="true" width="18" height="18"
                    viewBox="2 2 20 20">
                    <g fill="currentColor">
                        <path fill-opacity="0.4"
                            d="M2 12C2 6.477 6.477 2 12 2s10 4.477 10 10s-4.477 10-10 10S2 17.523 2 12" />
                        <path
                            d="M12 8a.9.9 0 1 0 0 1.8A.9.9 0 0 0 12 8m0 3.25a.75.75 0 0 0-.75.75v4.5a.75.75 0 0 0 1.5 0V12a.75.75 0 0 0-.75-.75" />
                    </g>
                </svg>

                <p x-text="alert.message" class="flex-1 text-xs font-medium text-(--text-primary) leading-snug"></p>

                <!-- Standard Dismiss Button (Hidden on confirm alerts) -->
                <button x-show="alert.type !== 'confirm'" type="button" @click="dismiss(alert.id)"
                    aria-label="Close notification"
                    class="p-1 rounded-full text-(--text-secondary) hover:text-(--text-primary) hover:bg-(--surface-hover) cursor-pointer transition-colors shrink-0">
                    <svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="18" x2="6" y1="6" y2="18"></line>
                        <line x1="6" x2="18" y1="6" y2="18"></line>
                    </svg>
                </button>

                <!-- Confirm / Decline Actions (Shown only on confirm alerts) -->
                <div x-show="alert.type === 'confirm'" class="flex items-center gap-1.5 shrink-0">
                    <button type="button" @click="decline(alert)" aria-label="Decline"
                        class="rounded-full p-0.5 hover:bg-(--error-bg) transition-all hover:scale-105 cursor-pointer">
                        <svg aria-hidden="true" class="text-(--error)" width="18" height="18"
                            viewBox="2 2 20 20">
                            <g fill="currentColor">
                                <path d="M22 12c0 5.523-4.477 10-10 10S2 17.523 2 12S6.477 2 12 2s10 4.477 10 10"
                                    opacity="0.4" />
                                <path
                                    d="M8.97 8.97a.75.75 0 0 1 1.06 0L12 10.94l1.97-1.97a.75.75 0 1 1 1.06 1.06L13.06 12l1.97 1.97a.75.75 0 0 1-1.06 1.06L12 13.06l-1.97 1.97a.75.75 0 0 1-1.06-1.06L10.94 12l-1.97-1.97a.75.75 0 0 1 0-1.06" />
                            </g>
                        </svg>
                    </button>
                    <button type="button" @click="confirm(alert)" aria-label="Confirm"
                        class="rounded-full p-0.5 hover:bg-(--success-bg) transition-all hover:scale-105 cursor-pointer">
                        <svg aria-hidden="true" class="text-(--success)" width="18" height="18"
                            viewBox="2 2 20 20">
                            <g fill="currentColor">
                                <path fill-opacity="0.4"
                                    d="M2 12C2 6.477 6.477 2 12 2s10 4.477 10 10s-4.477 10-10 10S2 17.523 2 12" />
                                <path
                                    d="m10.933 13.519l4.299-5.159a1 1 0 1 1 1.536 1.28l-5 6a1 1 0 0 1-1.475.067l-3-3a.999.999 0 1 1 1.414-1.414Z" />
                            </g>
                        </svg>
                    </button>
                </div>
            </div>
        </template>
    </div>
</body>

</html>
