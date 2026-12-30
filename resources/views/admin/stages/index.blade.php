@extends('layouts.app')
@section('title', 'Bobot & Stage Penilaian')

@section('content')
<div class="mb-6">
    <h1 class="text-2xl font-bold text-brand-dark">Bobot & Stage Penilaian</h1>
    <p class="text-slate-500">{{ $ay->label }} · atur bobot tiap assessment, porsi peer 180, buka/tutup peer, dan kriteria rubrik.</p>
</div>

@php
    $awal = $stages->map(fn ($s) => [
        'id' => $s->id, 'code' => $s->code,
        'bobot' => (string) old("stages.{$s->id}.weight_percentage", $s->weight_percentage),
        'peer' => (string) old("stages.{$s->id}.peer_weight_percentage", $s->peer_weight_percentage),
    ])->values();
@endphp
<form method="POST" action="{{ route('admin.stages.update-all') }}" class="mb-6 bg-white rounded-2xl shadow-sm border border-rose-100 p-5"
      x-data="{ tahap: {{ Js::from($awal) }},
          get total() { return Math.round(this.tahap.reduce((a, t) => a + (Number(t.bobot) || 0), 0) * 100) / 100 },
          get pas() { return Math.abs(this.total - 100) < 0.01 },
          lebih(t) { return (Number(t.peer) || 0) > (Number(t.bobot) || 0) } }"
      onsubmit="return confirm('Simpan bobot? Nilai akhir seluruh mahasiswa akan dihitung ulang.')">
    @csrf @method('PUT')
    <h2 class="font-semibold text-slate-800">Bobot semua assessment</h2>
    <p class="mb-3 text-sm text-slate-500">Bobot dan porsi peer sama-sama dihitung dari total nilai akhir (100). Contoh: bobot 30 dan porsi peer 10 berarti komponen 20 poin + peer 10 poin.</p>
    <div class="space-y-4">
        @foreach($stages as $i => $s)
            <div class="grid grid-cols-2 sm:grid-cols-[3rem_1fr_8rem_8rem_11rem] gap-3 sm:items-end">
                <span class="col-span-2 sm:col-span-1 font-semibold text-brand-dark sm:pb-2">{{ $s->code }}</span>
                <div class="col-span-2 sm:col-span-1"><label for="nama-{{ $s->id }}" class="block text-sm font-medium mb-1">Nama</label><input id="nama-{{ $s->id }}" name="stages[{{ $s->id }}][name]" value="{{ old("stages.{$s->id}.name", $s->name) }}" required maxlength="100" class="w-full rounded-lg border-slate-300 border px-3 py-2 text-sm"></div>
                <div><label for="bobot-{{ $s->id }}" class="block text-sm font-medium mb-1">Bobot (%)</label><input id="bobot-{{ $s->id }}" type="number" min="0" max="100" step="0.01" required name="stages[{{ $s->id }}][weight_percentage]" x-model="tahap[{{ $i }}].bobot" class="w-full rounded-lg border-slate-300 border px-3 py-2 text-sm"></div>
                <div><label for="peer-{{ $s->id }}" class="block text-sm font-medium mb-1">Porsi peer (%)</label><input id="peer-{{ $s->id }}" type="number" min="0" max="100" :max="tahap[{{ $i }}].bobot" step="0.01" required name="stages[{{ $s->id }}][peer_weight_percentage]" x-model="tahap[{{ $i }}].peer" class="w-full rounded-lg border-slate-300 border px-3 py-2 text-sm"></div>
                <span class="col-span-2 sm:col-span-1 text-sm sm:pb-2" :class="lebih(tahap[{{ $i }}]) ? 'text-red-600 font-medium' : 'text-slate-500'" x-text="lebih(tahap[{{ $i }}]) ? 'Peer melebihi bobot' : 'Peer ' + (Number(tahap[{{ $i }}].peer) || 0) + ' dari ' + (Number(tahap[{{ $i }}].bobot) || 0) + ' poin'"></span>
            </div>
        @endforeach
    </div>
    <div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2">
        <button class="rounded-lg bg-brand text-white px-4 py-2 text-sm font-medium hover:bg-brand-dark">Simpan Bobot</button>
        <span role="status" class="text-sm font-medium" :class="pas ? 'text-emerald-700' : 'text-red-600'" x-text="'Total ' + total + '%' + (pas ? '' : ' — harus 100% agar bisa disimpan')"></span>
    </div>
</form>

<div class="space-y-6">
    @foreach($stages as $stage)
        <div class="bg-white rounded-2xl shadow-sm border border-rose-100">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between flex-wrap gap-3">
                <div>
                    <h2 class="font-semibold text-slate-800">{{ $stage->code }} — {{ $stage->name }}</h2>
                    <p class="text-xs text-slate-400">Bobot {{ (float) $stage->weight_percentage }}% · Komponen {{ $stage->componentPoints() }} poin · Peer {{ $stage->peerPoints() }} poin</p>
                </div>
                <form method="POST" action="{{ route('admin.stages.toggle-peer', $stage) }}">
                    @csrf
                    <button class="rounded-lg px-3 py-1.5 text-sm {{ $stage->peer_open ? 'bg-green-100 text-green-700' : 'bg-slate-100 text-slate-600' }}">
                        Peer 180°: @if($stage->peer_open)DIBUKA <x-icon name="check-mark" class="ico" />@else Tertutup @endif — klik untuk {{ $stage->peer_open ? 'tutup' : 'buka' }}
                    </button>
                </form>
            </div>
            <div class="p-5">
                @php $adaNilai = $stage->criteria->sum('scores_count') > 0; @endphp
                <div class="max-w-2xl">
                    <p class="text-sm font-medium text-slate-700 mb-2">Kriteria Rubrik</p>
                    <div class="space-y-1 mb-3">
                        @foreach($stage->criteria as $c)
                            <div class="flex items-center justify-between rounded border border-slate-200 px-3 py-1.5 text-sm">
                                <span>{{ $c->name }}</span>
                                @if($c->scores_count)<span class="text-xs text-slate-500" title="Kosongkan nilainya dulu di Input Penilaian untuk menghapus kriteria ini"><x-icon name="lock" class="ico" /> sudah dinilai ({{ $c->scores_count }} tim)</span>@else<form method="POST" action="{{ route('admin.criteria.destroy', $c) }}" onsubmit="return confirm('Hapus kriteria?')">@csrf @method('DELETE')<button title="Hapus kriteria" class="p-1 rounded text-red-500 hover:bg-red-50"><x-icon name="x" class="w-3.5 h-3.5" /></button></form>@endif
                            </div>
                        @endforeach
                    </div>
                    @if($adaNilai)<p class="mb-2 text-xs text-amber-700">{{ $stage->code }} sudah mulai dinilai. Kriteria baru dihitung 0 sampai diisi, sehingga nilai semua tim langsung turun.</p>@endif
                    <form method="POST" action="{{ route('admin.stages.criteria.add', $stage) }}" class="flex gap-2" @if($adaNilai) onsubmit="return confirm('{{ $stage->code }} sudah mulai dinilai. Menambah kriteria akan langsung menurunkan nilai semua tim sampai kriteria ini diisi. Lanjutkan?')" @endif>
                        @csrf
                        <input name="name" required placeholder="Kriteria baru..." class="flex-1 rounded-lg border-slate-300 border px-3 py-2 text-sm">
                        <button class="rounded-lg bg-brand text-white px-3 py-2 text-sm hover:bg-brand-dark">+ Tambah</button>
                    </form>
                </div>
            </div>
        </div>
    @endforeach
</div>
@endsection
