<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AssessmentScore;
use App\Models\AssessmentStage;
use App\Models\Team;
use App\Models\User;
use App\Services\GradeCalculationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ScoreController extends Controller
{
    /**
     * Input nilai rubrik kelompok per stage (nilai sama utk seluruh anggota tim).
     */
    public function index(Request $request)
    {
        $ay = AcademicYear::active();
        abort_unless($ay, 404, 'Aktifkan tahun ajaran terlebih dahulu.');

        $stages = $ay->stages()->with('criteria')->get();
        $stage = $request->filled('stage')
            ? $stages->firstWhere('id', (int) $request->stage)
            : $stages->first();

        $teams = Team::with('members.student', 'leader')
            ->where('academic_year_id', $ay->id)
            ->when($request->filled('class'), fn ($q) => $q->whereHas('leader', fn ($l) => $l->where('class_name', $request->class)))
            ->when($request->filled('team'), fn ($q) => $q->where('id', (int) $request->team))
            ->orderBy('team_name')->get();

        $classes = User::where('role', 'mahasiswa')->whereNotNull('class_name')->distinct()->orderBy('class_name')->pluck('class_name');
        $allTeams = Team::where('academic_year_id', $ay->id)->orderBy('team_name')->get(['id', 'team_name']);

        // Nilai eksisting: [team_id][criterion_id] = score
        $existing = [];
        if ($stage) {
            $rows = AssessmentScore::whereIn('criterion_id', $stage->criteria->pluck('id'))
                ->whereIn('team_id', $teams->pluck('id'))->get();
            foreach ($rows as $r) {
                $existing[$r->team_id][$r->criterion_id] = $r->score;
            }
        }

        return view('admin.scores.index', compact('stages', 'stage', 'teams', 'existing', 'ay', 'classes', 'allTeams'));
    }

    /**
     * Simpan nilai semua tim yang tampil sekaligus: scores[team_id][criterion_id].
     * Hanya isian yang BERUBAH dari saat halaman dibuka (`asal`) yang ditulis, dan nilai yang
     * sementara itu sudah diubah penilai lain tidak ditimpa — dilaporkan ke pengguna.
     */
    public function store(Request $request, GradeCalculationService $grades)
    {
        $ay = AcademicYear::active();
        abort_unless($ay, 404);
        $stage = AssessmentStage::with('criteria')->where('academic_year_id', $ay->id)->findOrFail($request->input('stage_id'));
        $criteria = $stage->criteria->keyBy('id');
        $teamIds = array_keys((array) $request->input('scores', []));
        $teams = Team::where('academic_year_id', $ay->id)->whereIn('id', $teamIds)->get()->keyBy('id');

        $labels = [];
        foreach ($teams as $team) {
            foreach ($criteria as $c) {
                $labels["scores.{$team->id}.{$c->id}"] = "{$c->name} (tim {$team->team_name})";
            }
        }
        $request->validate([
            'scores' => ['required', 'array'],
            'scores.*' => ['array'],
            'scores.*.*' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'asal' => ['required', 'json'],
        ], [
            'scores.*.*.numeric' => 'Nilai :attribute harus berupa angka.',
            'scores.*.*.min' => 'Nilai :attribute harus 0–100.',
            'scores.*.*.max' => 'Nilai :attribute harus 0–100.',
        ], $labels);

        $normal = fn ($v) => $v === null || $v === '' ? null : round((float) $v, 2);
        $asal = (array) json_decode($request->input('asal'), true);

        [$saved, $conflicts] = DB::transaction(function () use ($request, $teams, $criteria, $asal, $normal) {
            $current = AssessmentScore::whereIn('criterion_id', $criteria->keys())->whereIn('team_id', $teams->keys())
                ->lockForUpdate()->get()->keyBy(fn ($s) => "{$s->team_id}-{$s->criterion_id}");
            $saved = [];
            $conflicts = [];

            foreach ($request->input('scores') as $teamId => $scores) {
                foreach ($scores as $criterionId => $value) {
                    $team = $teams->get($teamId);
                    $criterion = $criteria->get($criterionId);
                    if (! $team || ! $criterion) {
                        continue;
                    }
                    $new = $normal($value);
                    $now = $normal($current->get("{$teamId}-{$criterionId}")?->score);
                    $old = $normal($asal[$teamId][$criterionId] ?? null);
                    if ($new === $old || $new === $now) {
                        continue; // tidak diubah / sudah sama
                    }
                    if ($now !== $old) {
                        $conflicts[] = "{$criterion->name} (tim {$team->team_name}): sekarang " . ($now ?? 'kosong') . ', isian Anda ' . ($new ?? 'kosong');

                        continue;
                    }

                    $key = ['criterion_id' => $criterion->id, 'team_id' => $team->id];
                    // Dikosongkan = hapus nilai (koreksi/edit ke kosong).
                    $new === null
                        ? AssessmentScore::where($key)->delete()
                        : AssessmentScore::updateOrCreate($key, ['score' => $new, 'evaluator_id' => Auth::id()]);
                    $saved[$team->id] = $team;
                }
            }

            return [$saved, $conflicts];
        });

        foreach ($saved as $team) {
            $grades->recalculateTeam($team);
        }

        $response = back();
        if ($saved) {
            $names = collect($saved)->pluck('team_name')->join(', ');
            $response->with('success', "Nilai {$stage->code} tersimpan untuk " . count($saved) . " tim ({$names}) & nilai akhir anggota diperbarui.");
        } elseif (! $conflicts) {
            $response->with('success', 'Tidak ada perubahan nilai untuk disimpan.');
        }
        if ($conflicts) {
            $response->with('error', 'Tidak disimpan karena sudah diubah penilai lain sejak halaman ini dibuka: ' . implode('; ', $conflicts) . '. Periksa lalu isi ulang bila perlu.');
        }

        return $response;
    }
}
