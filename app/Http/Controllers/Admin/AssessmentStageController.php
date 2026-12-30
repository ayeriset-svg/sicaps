<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AssessmentCriterion;
use App\Models\AssessmentStage;
use App\Services\GradeCalculationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AssessmentStageController extends Controller
{
    public function index()
    {
        $ay = AcademicYear::active();
        abort_unless($ay, 404, 'Aktifkan tahun ajaran terlebih dahulu.');

        $stages = $ay->stages()->with(['criteria' => fn ($q) => $q->withCount('scores')])->get();
        $total = $stages->sum('weight_percentage');

        return view('admin.stages.index', compact('stages', 'ay', 'total'));
    }

    /** Simpan bobot semua tahap sekaligus: total wajib 100%, nilai akhir dihitung ulang satu kali. */
    public function updateAll(Request $request)
    {
        $ay = AcademicYear::active();
        abort_unless($ay, 404);
        $stages = $ay->stages()->get();

        $rules = [];
        $labels = [];
        foreach ($stages as $s) {
            $rules["stages.{$s->id}.name"] = ['required', 'string', 'max:100'];
            $rules["stages.{$s->id}.weight_percentage"] = ['required', 'numeric', 'min:0', 'max:100'];
            $rules["stages.{$s->id}.peer_weight_percentage"] = ['required', 'numeric', 'min:0', "lte:stages.{$s->id}.weight_percentage"];
            $labels["stages.{$s->id}.name"] = "Nama {$s->code}";
            $labels["stages.{$s->id}.weight_percentage"] = "Bobot {$s->code}";
            $labels["stages.{$s->id}.peer_weight_percentage"] = "Porsi peer {$s->code}";
        }
        $data = $request->validate($rules, [
            'required' => ':attribute wajib diisi.',
            'numeric' => ':attribute harus berupa angka.',
            'min' => ':attribute harus 0–100.',
            'stages.*.weight_percentage.max' => ':attribute harus 0–100.',
            'stages.*.peer_weight_percentage.lte' => ':attribute tidak boleh lebih besar dari bobotnya.',
        ], $labels)['stages'] ?? [];

        $total = round(array_sum(array_column($data, 'weight_percentage')), 2);
        if (abs($total - 100) >= 0.01) {
            return back()->withInput()->withErrors(['total' => "Total bobot harus 100%, sekarang {$total}%. Belum ada yang disimpan."]);
        }

        DB::transaction(function () use ($stages, $data) {
            foreach ($stages as $s) {
                $s->update($data[$s->id]);
            }
        });
        $this->recalculate($ay);

        return back()->with('success', 'Bobot semua assessment disimpan & nilai akhir dihitung ulang.');
    }
    /**
     * Buka/tutup peer 180 untuk stage ini.
     */
    public function togglePeer(AssessmentStage $stage)
    {
        $stage->update(['peer_open' => ! $stage->peer_open]);

        return back()->with('success', 'Peer 180° stage ' . $stage->code . ' ' . ($stage->peer_open ? 'DIBUKA' : 'DITUTUP') . '.');
    }

    public function addCriterion(Request $request, AssessmentStage $stage)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:150']]);
        $stage->criteria()->create([
            'name' => $data['name'],
            'order_index' => ($stage->criteria()->max('order_index') ?? 0) + 1,
        ]);
        $this->recalculate($stage->academicYear);

        return back()->with('success', 'Kriteria ditambahkan.');
    }

    public function destroyCriterion(AssessmentCriterion $criterion)
    {
        // Nilai tim ikut terhapus (cascade) bila kriterianya dihapus, jadi dicegah.
        if ($scored = $criterion->scores()->count()) {
            return back()->with('error', "Kriteria \"{$criterion->name}\" tidak dapat dihapus karena sudah dinilai untuk {$scored} tim. Kosongkan nilainya dulu di Input Penilaian.");
        }

        $ay = $criterion->stage?->academicYear;
        $criterion->delete();
        $this->recalculate($ay);

        return back()->with('success', 'Kriteria dihapus.');
    }

    /** Bobot/kriteria berubah → nilai akhir seluruh mahasiswa dihitung ulang. */
    private function recalculate(?AcademicYear $ay): void
    {
        if ($ay) {
            app(GradeCalculationService::class)->recalculateAll($ay);
        }
    }
}
