@extends('layouts.app')
@section('title', 'Input Penilaian')

@section('content')
<div class="mb-6">
    <h1 class="text-2xl font-bold text-brand-dark">Input Penilaian Assessment</h1>
    <p class="text-slate-500">Nilai rubrik kelompok (0–100). Nilai sama untuk seluruh anggota tim.</p>
</div>

<form method="GET" class="mb-5 flex flex-wrap gap-2 text-sm">
    <select name="stage" onchange="this.form.submit()" aria-label="Tahap penilaian" class="max-w-full rounded-lg border-rose-200 border px-3 py-2 bg-white">
        @foreach($stages as $s)<option value="{{ $s->id }}" @selected($stage && $stage->id===$s->id)>{{ $s->code }} — {{ $s->name }}</option>@endforeach
    </select>
    <select name="class" onchange="this.form.submit()" class="rounded-lg border-rose-200 border px-3 py-2 bg-white">
        <option value="">Semua Kelas</option>
        @foreach($classes as $c)<option value="{{ $c }}" @selected(request('class')==$c)>{{ $c }}</option>@endforeach
    </select>
    <select name="team" onchange="this.form.submit()" class="rounded-lg border-rose-200 border px-3 py-2 bg-white">
        <option value="">Semua Kelompok</option>
        @foreach($allTeams as $t)<option value="{{ $t->id }}" @selected(request('team')==$t->id)>{{ $t->team_name }}</option>@endforeach
    </select>
    @if(request('class') || request('team'))<a href="{{ route('admin.scores.index', ['stage' => $stage?->id]) }}" class="px-2 py-2 text-brand hover:underline">Reset</a>@endif
</form>

@if(! $stage)
    <p class="text-slate-400">Belum ada stage penilaian.</p>
@else
    <div class="space-y-6">
        @forelse($teams as $team)
            <div class="bg-white rounded-2xl shadow-sm border border-rose-100">
                @php $sudahDinilai = ! empty($existing[$team->id]); @endphp
                <div class="px-5 py-4 border-b border-slate-100 flex items-start justify-between gap-3">
                    <div>
                        <h2 class="font-semibold text-slate-800">{{ $team->team_name }}</h2>
                        <p class="text-sm text-slate-500">{{ $team->members->pluck('student.name')->implode(', ') }}</p>
                    </div>
                    @if($sudahDinilai)
                        <span class="shrink-0 rounded-full bg-emerald-100 text-emerald-700 px-2.5 py-0.5 text-xs font-medium"><x-icon name="check-mark" class="ico" /> Sudah dinilai · dapat diedit</span>
                    @endif
                </div>
                <form method="POST" action="{{ route('admin.scores.store') }}" class="p-5"
                      x-data="{ total: {{ $stage->criteria->count() }}, terisi: 0, rata: 0, salah: false,
                          hitung() {
                              const isi = [...this.$root.querySelectorAll('[data-komponen]')].filter(i => i.value !== '' || i.validity.badInput);
                              const angka = isi.map(i => i.valueAsNumber);
                              this.terisi = isi.length;
                              this.salah = angka.some(n => Number.isNaN(n) || n < 0 || n > 100);
                              this.rata = this.total ? angka.reduce((a, n) => a + (n || 0), 0) / this.total : 0;
                          } }" x-init="hitung()" @input="hitung()">
                    @csrf
                    <input type="hidden" name="stage_id" value="{{ $stage->id }}">
                    <input type="hidden" name="team_id" value="{{ $team->id }}">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        @foreach($stage->criteria as $c)
                            <div class="flex items-center gap-3">
                                <label for="nilai-{{ $team->id }}-{{ $c->id }}" class="flex-1 text-sm text-slate-600">{{ $c->name }}</label>
                                <input id="nilai-{{ $team->id }}-{{ $c->id }}" data-komponen type="number" min="0" max="100" step="0.01" name="scores[{{ $c->id }}]"
                                       value="{{ $existing[$team->id][$c->id] ?? '' }}"
                                       class="w-24 rounded-lg border-slate-300 border px-3 py-1.5 text-sm">
                            </div>
                        @endforeach
                    </div>
                    {{-- Hasil hitung langsung saat mengetik (sama dengan rumus nilai: komponen kosong = 0) --}}
                    <div class="mt-4 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm flex flex-wrap items-center gap-x-6 gap-y-1">
                        <span class="text-slate-600">Rata-rata komponen: <strong class="text-base text-slate-800" x-text="salah ? '—' : rata.toFixed(2)">—</strong></span>
                        <span class="text-slate-600">Terisi: <strong x-text="terisi + '/' + total" :class="terisi < total ? 'text-amber-700' : 'text-slate-800'"></strong></span>
                        <span class="text-slate-600">Sumbangan ke nilai {{ $stage->code }} (porsi {{ number_format((1 - $stage->peerShare()) * 100, 2) }}%): <strong class="text-slate-800" x-text="salah ? '—' : (rata * {{ round(1 - $stage->peerShare(), 6) }}).toFixed(2)">—</strong></span>
                        <span x-show="salah" x-cloak role="alert" class="text-red-600">Nilai harus 0–100.</span>
                        <span x-show="! salah && terisi > 0 && terisi < total" x-cloak class="text-amber-700">Komponen kosong dihitung 0.</span>
                    </div>
                    <div class="mt-4 flex items-center gap-3">
                        <button class="rounded-lg bg-brand text-white px-4 py-1.5 text-sm hover:bg-brand-dark">{{ $sudahDinilai ? 'Perbarui' : 'Simpan' }} Nilai {{ $stage->code }}</button>
                        @if($sudahDinilai)<span class="text-xs text-slate-400">Kosongkan kolom lalu simpan untuk menghapus nilai.</span>@endif
                    </div>
                </form>
            </div>
        @empty
            <p class="text-slate-400">Belum ada tim.</p>
        @endforelse
    </div>
@endif
@endsection
