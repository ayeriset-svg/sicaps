@extends('layouts.app')
@section('title', 'Rekap Nilai Akhir')

@section('content')
<div class="mb-6 flex items-start justify-between flex-wrap gap-3">
    <div>
        <h1 class="text-2xl font-bold text-brand-dark">Rekap Nilai Akhir</h1>
        <p class="text-slate-500">{{ $ay->label }} · tiap assessment: rata-rata komponen, rata-rata peer, lalu nilai akhirnya. Angka kuning = peer belum diisi semua anggota.</p>
    </div>
    <div class="flex items-center gap-2">
        <form method="GET">
            <select name="class" onchange="this.form.submit()" class="rounded-lg border-slate-300 border px-3 py-2 text-sm">
                <option value="">Semua Kelas</option>
                @foreach($classes as $c)<option value="{{ $c }}" @selected(request('class')==$c)>{{ $c }}</option>@endforeach
            </select>
        </form>
        <a href="{{ route('admin.grades.export', ['class' => request('class')]) }}" class="rounded-lg border border-emerald-200 text-emerald-700 px-4 py-2 text-sm font-medium hover:bg-emerald-50"><x-icon name="download" class="ico" /> Export Excel</a>
        <form method="POST" action="{{ route('admin.grades.recalculate') }}">@csrf<button class="rounded-lg bg-brand text-white px-4 py-2 text-sm font-medium hover:bg-brand-dark"><x-icon name="refresh" class="ico" /> Rekalkulasi</button></form>
    </div>
</div>

@if($grades->isEmpty())
    <div class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-amber-800">Belum ada nilai. Klik <strong>Rekalkulasi</strong>.</div>
@else
<div class="bg-white rounded-2xl shadow-sm border border-rose-100 overflow-x-auto">
    @foreach($grades as $g)<form id="ovr-{{ $g->id }}" method="POST" action="{{ route('admin.grades.override', $g) }}">@csrf @method('PUT')</form>@endforeach
    <table class="min-w-full text-sm">
        <thead class="bg-slate-50 text-slate-500 text-left">
            <tr><th rowspan="2" class="px-2 py-3 font-medium">#</th><th rowspan="2" class="px-2 py-3 font-medium sticky left-0 z-10 bg-slate-50">Mahasiswa</th>@foreach($stages as $s)<th colspan="3" scope="colgroup" class="px-2 pt-3 pb-1 font-semibold text-center border-l border-slate-200" title="{{ $s->name }}">{{ $s->code }}</th>@endforeach<th rowspan="2" class="px-2 py-3 font-medium text-right border-l border-slate-200">NA</th><th rowspan="2" class="px-2 py-3 font-medium text-right">Alpa</th><th rowspan="2" class="px-2 py-3 font-medium text-right">Penalti</th><th rowspan="2" class="px-2 py-3 font-medium text-right">Akhir</th><th rowspan="2" class="px-2 py-3 font-medium text-center">Indeks</th><th rowspan="2" class="px-2 py-3 font-medium">Override</th></tr>
            <tr class="text-xs">@foreach($stages as $s)<th class="px-2 pb-2 font-medium text-right border-l border-slate-200">Komponen</th><th class="px-2 pb-2 font-medium text-right">Peer</th><th class="px-2 pb-2 font-semibold text-right">Akhir</th>@endforeach</tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @foreach($grades as $i => $g)
                @php $bd = collect($g->breakdown_json ?? [])->keyBy('code'); @endphp
                <tr>
                    <td class="px-2 py-3 text-slate-400">{{ $i+1 }}</td>
                    <td class="px-2 py-3 font-medium text-slate-800 sticky left-0 z-10 bg-white">{{ $g->student->name }}<span class="block text-xs text-slate-400">{{ $g->student->identity_number }} · {{ $g->student->class_name }}</span></td>
                    @foreach($stages as $s)
                        @php $b = $bd[$s->code] ?? null; $peerKurang = $b && ($b['peer_raters'] ?? 0) < ($b['peer_expected'] ?? 0); @endphp
                        <td class="px-2 py-3 text-right text-slate-600 border-l border-slate-100">{{ $b && ($b['scored_criteria'] ?? 1) > 0 ? number_format((float) $b['group_score'],2) : '—' }}</td>
                        <td class="px-2 py-3 text-right {{ $peerKurang ? 'text-amber-700' : 'text-slate-600' }}">{{ $b && $b['peer_score'] !== null ? number_format((float) $b['peer_score'],2) : '—' }}@if($peerKurang)<span class="block text-[11px] whitespace-nowrap">{{ $b['peer_raters'] }}/{{ $b['peer_expected'] }} menilai</span>@endif</td>
                        <td class="px-2 py-3 text-right font-medium text-slate-800">{{ $b ? number_format((float) $b['stage_score'],2) : '—' }}</td>
                    @endforeach
                    <td class="px-2 py-3 text-right border-l border-slate-100">{{ number_format($g->raw_score,2) }}</td>
                    <td class="px-2 py-3 text-right {{ $g->absent_days > 10 ? 'text-red-700 font-semibold' : '' }}">{{ $g->absent_days }}</td>
                    <td class="px-2 py-3 text-right">{{ $g->penalty_points > 0 ? '−'.number_format($g->penalty_points,0) : ($g->penalty_level && str_contains($g->penalty_level,'Berat') ? 'FAIL' : '0') }}</td>
                    <td class="px-2 py-3 text-right font-semibold">{{ number_format($g->effective_score,2) }}@if($g->override_score !== null)<span class="block text-[11px] font-normal text-slate-500 whitespace-nowrap">hitungan {{ number_format($g->final_score,2) }}</span>@endif</td>
                    <td class="px-2 py-3 text-center"><span class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-slate-100 font-bold text-slate-700">{{ $g->grade_letter }}</span></td>
                    <td class="px-2 py-3">
                        <div class="flex items-center gap-1">
                            <input form="ovr-{{ $g->id }}" type="number" min="0" max="100" step="0.01" name="override_score" value="{{ $g->override_score }}" placeholder="—" aria-label="Override nilai {{ $g->student->name }}" class="w-16 rounded border-slate-300 border px-2 py-1">
                            <button form="ovr-{{ $g->id }}" title="Simpan override" class="p-1.5 rounded-lg text-emerald-600 hover:bg-emerald-50"><x-icon name="save" /></button>
                        </div>
                        <input form="ovr-{{ $g->id }}" name="override_note" maxlength="500" value="{{ $g->override_note }}" title="{{ $g->override_note }}" placeholder="Alasan" aria-label="Alasan override {{ $g->student->name }}" class="mt-1 w-24 rounded border-slate-300 border px-2 py-1 text-xs">
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
<p class="mt-3 text-xs text-slate-400">Override mengganti nilai akhir tanpa mengubah data mentah. Alasan override terlihat oleh mahasiswa di Nilai Saya. Kosongkan nilainya lalu simpan untuk menghapus override beserta alasannya.</p>
@endif
@endsection
