@php($navigation = isset($tenantContext) ? \App\Support\WebNavigation::groups($tenantContext) : [])

<nav aria-label="Navigasi utama" class="flex flex-col gap-6">
    @foreach ($navigation as $group => $items)
        <div>
            <p class="px-3 text-[10px] font-bold uppercase tracking-[0.2em] text-white/35">{{ $group }}</p>
            <div class="mt-2 space-y-1">
                @foreach ($items as $item)
                    <x-ui.sidebar-link :href="route($item['route'])" :active="request()->routeIs($item['active'])" :icon="$item['icon']">
                        {{ $item['label'] }}
                    </x-ui.sidebar-link>
                    @if (! empty($item['children']))
                        <div class="mt-1 ml-7 space-y-0.5 border-l border-white/10 pl-3">
                            @foreach ($item['children'] as $child)
                                <a href="{{ route($child['route']) }}" @class([
                                    'flex min-h-9 items-center rounded-lg px-3 text-[13px] font-medium transition',
                                    'bg-white/10 text-white' => request()->routeIs($child['active']),
                                    'text-white/45 hover:bg-white/5 hover:text-white' => ! request()->routeIs($child['active']),
                                ]) @if (request()->routeIs($child['active'])) aria-current="page" @endif>
                                    {{ $child['label'] }}
                                </a>
                            @endforeach
                        </div>
                    @endif
                @endforeach
            </div>
        </div>
    @endforeach
</nav>
