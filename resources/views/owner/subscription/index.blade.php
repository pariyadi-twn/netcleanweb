@extends('layouts.app')

@section('title', 'Paket langganan - NetClean')

@section('content')
    <div>
        <p class="text-sm font-semibold uppercase tracking-[0.16em] text-brand-700">Pengaturan</p>
        <h1 class="mt-2 text-3xl font-bold tracking-tight text-ink">Paket Langganan</h1>
        <p class="mt-2 text-muted">Paket aktif menentukan batas outlet, staf, dan modul yang tersedia.</p>
    </div>

    @if (isset($subscription) && $subscription)
        <div class="mt-6 rounded-container border border-brand-100 bg-brand-50 p-5">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-base font-extrabold text-ink">{{ $subscription->plan?->name ?? 'Paket' }}</h2>
                        <x-ui.status-chip :tone="$subscription->status === \App\Modules\Saas\Enums\SubscriptionStatus::Grace ? 'warning' : 'success'">
                            {{ $subscription->status->value }}
                        </x-ui.status-chip>
                    </div>
                    <p class="mt-1 text-sm text-muted">
                        Periode {{ $subscription->current_period_start?->format('d M Y') }} - {{ $subscription->current_period_end?->format('d M Y') }}
                    </p>
                </div>
                <p class="text-sm font-semibold text-brand-700">Rp{{ number_format($subscription->plan?->base_price_rupiah ?? 0, 0, ',', '.') }}/bulan</p>
            </div>

            @php
                $limits = $subscription->entitlements_snapshot['limits'] ?? [];
                $features = $subscription->entitlements_snapshot['features'] ?? [];
            @endphp

            @if ($limits !== [])
                <dl class="mt-4 flex flex-wrap gap-x-8 gap-y-2 text-sm text-muted">
                    @foreach ($limits as $metric => $limit)
                        <div class="flex items-center gap-2">
                            <dt class="font-semibold capitalize text-ink">{{ str($metric)->replace('_', ' ') }}</dt>
                            <dd>{{ $limit === 0 ? 'Tak terbatas' : $limit }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endif

            @if ($features !== [])
                <ul class="mt-3 flex flex-wrap gap-2">
                    @foreach (array_keys(array_filter($features)) as $feature)
                        <li class="rounded-full bg-white px-3 py-1 text-xs font-semibold text-brand-700 ring-1 ring-inset ring-brand-100">{{ str($feature)->replace('_', ' ')->title() }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @else
        <x-ui.alert tone="warning" class="mt-6">Belum ada langganan aktif. Hubungi tim platform untuk mengaktifkan paket.</x-ui.alert>
    @endif

    <div class="mt-8 grid gap-4 md:grid-cols-3">
        @foreach ($plans as $plan)
            @php
                $isCurrent = $subscription?->plan_id === $plan->id;
                $planLimits = $plan->features['limits'] ?? [];
                $planFeatures = array_keys(array_filter($plan->features['features'] ?? []));
            @endphp
            <article @class([
                'rounded-container border p-5 shadow-sm',
                'border-brand-500 bg-brand-50' => $isCurrent,
                'border-divider bg-white' => ! $isCurrent,
            ])>
                <div class="flex items-center justify-between">
                    <h3 class="text-lg font-extrabold tracking-tight text-ink">{{ $plan->name }}</h3>
                    @if ($isCurrent)
                        <span class="rounded-full bg-brand-600 px-2.5 py-1 text-[10px] font-bold text-white">Paket aktif</span>
                    @endif
                </div>
                <p class="mt-1 text-sm font-semibold text-brand-700">Rp{{ number_format($plan->base_price_rupiah, 0, ',', '.') }}/bulan</p>

                @if ($planLimits !== [])
                    <dl class="mt-4 space-y-1.5 text-sm text-muted">
                        @foreach ($planLimits as $metric => $limit)
                            <div class="flex items-center gap-2">
                                <svg class="size-4 shrink-0 text-brand-500" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m4.5 10.5 3.2 3.2 7.8-8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                <dt>{{ str($metric)->replace('_', ' ')->title() }}: <span class="font-semibold text-ink">{{ $limit === 0 ? 'tak terbatas' : $limit }}</span></dt>
                            </div>
                        @endforeach
                    </dl>
                @endif

                @if ($planFeatures !== [])
                    <ul class="mt-3 space-y-1.5 text-sm text-muted">
                        @foreach ($planFeatures as $feature)
                            <li class="flex items-center gap-2">
                                <svg class="size-4 shrink-0 text-brand-500" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m4.5 10.5 3.2 3.2 7.8-8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                {{ str($feature)->replace('_', ' ')->title() }}
                            </li>
                        @endforeach
                    </ul>
                @endif
            </article>
        @endforeach
    </div>
@endsection
