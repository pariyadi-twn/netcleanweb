@extends('layouts.app')

@section('title', 'Promo dan diskon - NetClean')

@section('content')
    <div>
        <p class="text-sm font-semibold uppercase tracking-[0.16em] text-brand-700">Pengaturan</p>
        <h1 class="mt-2 text-3xl font-bold tracking-tight text-ink">Promo/Diskon</h1>
        <p class="mt-2 text-muted">Kode promo aktif dapat dipakai kasir saat memberikan potongan harga.</p>
    </div>

    @if ($errors->any())
        <x-ui.alert tone="danger" class="mt-6">
            <ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </x-ui.alert>
    @endif

    <div class="mt-8 grid gap-6 xl:grid-cols-[minmax(0,1.2fr)_minmax(0,0.8fr)]">
        <x-ui.panel title="Daftar promo" description="Promo nonaktif tidak muncul di alur kasir.">
            @if ($promotions->isEmpty())
                <p class="text-sm text-muted">Belum ada promo.</p>
            @else
                <div class="space-y-3">
                    @foreach ($promotions as $promotion)
                        <div class="rounded-control border border-divider p-4">
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="font-bold text-ink">{{ $promotion->name }}</p>
                                        <span class="rounded-full bg-brand-50 px-2.5 py-1 text-[10px] font-bold text-brand-700">{{ $promotion->code }}</span>
                                        <x-ui.status-chip :tone="$promotion->is_active ? 'success' : 'warning'">{{ $promotion->is_active ? 'Aktif' : 'Nonaktif' }}</x-ui.status-chip>
                                    </div>
                                    <p class="mt-1 text-sm text-muted">
                                        {{ $promotion->kind === 'percent' ? 'Diskon '.$promotion->value.'%' : 'Potongan Rp'.number_format($promotion->value, 0, ',', '.') }}
                                        @if ($promotion->ends_at) • berakhir {{ $promotion->ends_at?->format('d M Y') }} @endif
                                    </p>
                                </div>
                                <form method="POST" action="{{ route('promos.toggle', $promotion) }}" class="shrink-0">
                                    @csrf
                                    <button type="submit" class="min-h-12 rounded-control border border-input px-4 text-sm font-semibold text-ink hover:bg-slate-50">{{ $promotion->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-ui.panel>

        <x-ui.panel title="Promo baru" description="Kode promo harus unik per tenant.">
            <form method="POST" action="{{ route('promos.store') }}" class="mt-1 grid gap-3">
                @csrf
                <label class="grid gap-1 text-sm font-semibold text-ink">Kode<input name="code" value="{{ old('code') }}" required placeholder="HEMAT10" class="min-h-12 rounded-control border border-input px-4 font-normal uppercase"></label>
                <label class="grid gap-1 text-sm font-semibold text-ink">Nama<input name="name" value="{{ old('name') }}" required class="min-h-12 rounded-control border border-input px-4 font-normal"></label>
                <label class="grid gap-1 text-sm font-semibold text-ink">Jenis
                    <select name="kind" required class="min-h-12 rounded-control border border-input px-4 font-normal">
                        <option value="percent" @selected(old('kind', 'percent') === 'percent')">Persen (%)</option>
                        <option value="fixed" @selected(old('kind') === 'fixed')">Potongan tetap (Rp)</option>
                    </select>
                </label>
                <label class="grid gap-1 text-sm font-semibold text-ink">Nilai<input name="value" type="number" min="1" value="{{ old('value') }}" required class="min-h-12 rounded-control border border-input px-4 font-normal"></label>
                <label class="grid gap-1 text-sm font-semibold text-ink">Berakhir pada (opsional)<input name="ends_at" type="date" value="{{ old('ends_at') }}" class="min-h-12 rounded-control border border-input px-4 font-normal"></label>
                <button type="submit" class="min-h-12 rounded-control bg-brand-600 px-4 font-semibold text-white hover:bg-brand-700">Buat promo</button>
            </form>
        </x-ui.panel>
    </div>
@endsection
