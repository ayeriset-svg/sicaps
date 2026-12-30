<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\AssessmentScore;
use App\Models\AssessmentStage;
use App\Models\Attendance;
use App\Models\FinalGrade;
use App\Models\PeerEvaluation;
use App\Models\Team;
use App\Models\User;

/**
 * Grading engine (revisi RPS):
 *  - Nilai stage = rata-rata komponen*(1 - porsi peer) + rerata peer 180*porsi peer.
 *    A1 = 20/30 + 10/30 ; A2 = 15/30 + 15/30 ; A3 = 25/40 + 15/40.
 *  - Rerata peer dibagi SELURUH anggota tim; anggota yang tidak menilai dihitung 0.
 *  - NA = Σ (nilai stage × bobot stage).
 *  - Penalti individu berbasis jumlah HARI tidak hadir (pengurangan poin / fail E).
 *  - Grade letter mengikuti skala: NA>85 A; 75<NA<=85 AB; 65<NA<=75 B;
 *    60<NA<=65 BC; 50<NA<=60 C; 40<NA<=50 D; NA<=40 E.
 * Raw score (NA) tetap disimpan; override tidak menghapus data mentah.
 */
class GradeCalculationService
{
    public function recalculateAll(AcademicYear $ay): int
    {
        $stages = $ay->stages()->with('criteria')->get();
        $rules = $ay->penaltyRules()->get();

        $students = User::where('role', 'mahasiswa')
            ->whereHas('memberships.team', fn ($q) => $q->where('academic_year_id', $ay->id))
            ->get();

        foreach ($students as $student) {
            $this->recalculateStudent($student, $ay, $stages, $rules);
        }

        // Nilai hasil hitung milik mahasiswa yang sudah tidak bertim (tim dihapus /
        // dikeluarkan) dibersihkan. Nilai histori hasil import (tanpa breakdown) tetap aman.
        FinalGrade::where('academic_year_id', $ay->id)
            ->whereNotNull('breakdown_json')
            ->whereNotIn('student_id', $students->pluck('id'))
            ->delete();

        return $students->count();
    }

    /** Rekalkulasi sebagian mahasiswa (mis. anggota satu tim) setelah data nilai/presensi berubah. */
    public function recalculateStudentIds(iterable $studentIds, AcademicYear $ay): void
    {
        $stages = $ay->stages()->with('criteria')->get();
        $rules = $ay->penaltyRules()->get();

        foreach (User::whereIn('id', collect($studentIds)->all())->get() as $student) {
            if ($student->activeTeam($ay->id)) {
                $this->recalculateStudent($student, $ay, $stages, $rules);
            }
        }
    }

    /** Rekalkulasi seluruh anggota sebuah tim. */
    public function recalculateTeam(Team $team): void
    {
        $ay = $team->academicYear;
        if ($ay) {
            $this->recalculateStudentIds($team->members()->pluck('student_id'), $ay);
        }
    }

    /**
     * Hapus nilai hasil hitung mahasiswa pada tahun ajaran tsb (dipakai saat
     * mahasiswa dikeluarkan dari tim / tim dihapus).
     */
    public function forgetStudents(iterable $studentIds, int $academicYearId): void
    {
        FinalGrade::where('academic_year_id', $academicYearId)
            ->whereIn('student_id', collect($studentIds)->all())
            ->whereNotNull('breakdown_json')
            ->delete();
    }


    public function recalculateStudent(User $student, AcademicYear $ay, $stages = null, $rules = null): FinalGrade
    {
        $stages ??= $ay->stages()->with('criteria')->get();
        $rules ??= $ay->penaltyRules()->get();

        $team = $student->activeTeam($ay->id);

        $breakdown = [];
        $na = 0.0;

        foreach ($stages as $stage) {
            $groupScore = $this->groupRubricScore($stage, $team);
            $scoredCriteria = $this->scoredCriteriaCount($stage, $team);
            $peerShare = $stage->peerShare();
            $peer = $this->peerSummary($stage, $student, $team);

            // Pembulatan hanya di akhir (NA) & untuk tampilan, agar tidak menumpuk.
            $stageScore = $groupScore * (1 - $peerShare) + $peer['score'] * $peerShare;
            $weighted = $stageScore * (float) $stage->weight_percentage / 100;
            $na += $weighted;

            $breakdown[] = [
                'code' => $stage->code,
                'name' => $stage->name,
                'weight' => (float) $stage->weight_percentage,
                'group_score' => round($groupScore, 2),
                'peer_weight' => $stage->peerPoints(), // poin, mis. 10 dari 30
                'peer_score' => round($peer['score'], 2),
                // Jumlah anggota yang sudah menilai vs seharusnya (penanda "peer belum lengkap").
                'peer_raters' => $peer['raters'],
                'peer_expected' => $peer['expected'],
                'stage_score' => round($stageScore, 2),
                'weighted' => round($weighted, 2),
                // Penanda "belum dinilai" untuk tampilan (kriteria kosong dihitung 0).
                'scored_criteria' => $scoredCriteria,
                'total_criteria' => $stage->criteria->count(),
            ];
        }
        $na = round($na, 2);

        // Penalti kehadiran (berbasis hari tidak hadir).
        $absentDays = $this->absentDays($student, $ay);
        $penaltyPoints = 0.0;
        $penaltyLevel = null;
        $forceFail = false;

        foreach ($rules as $rule) {
            if ($rule->matches($absentDays)) {
                // Kolom penalty_level hanya 30 karakter; label panjang dipotong agar simpan nilai tidak gagal.
                $penaltyLevel = $rule->label === null ? null : mb_substr($rule->label, 0, 30);
                if ($rule->penalty_type === 'fail') {
                    $forceFail = true;
                } elseif ($rule->penalty_type === 'points_deduction') {
                    $penaltyPoints = (float) $rule->deduction_points;
                }
                break;
            }
        }

        $finalScore = $forceFail ? 0.0 : max(0, min(100, $na - $penaltyPoints));

        // Override koordinator (bila ada) menentukan huruf indeks.
        $override = FinalGrade::where('student_id', $student->id)
            ->where('academic_year_id', $ay->id)->value('override_score');
        $letter = $override !== null
            ? $this->gradeLetter((float) $override)
            : ($forceFail ? 'E' : $this->gradeLetter($finalScore));

        return FinalGrade::updateOrCreate(
            ['student_id' => $student->id, 'academic_year_id' => $ay->id],
            [
                'breakdown_json' => $breakdown,
                'raw_score' => $na,
                'absent_days' => $absentDays,
                'penalty_points' => $penaltyPoints,
                'penalty_level' => $penaltyLevel,
                'final_score' => $finalScore,
                'grade_letter' => $letter,
                'calculated_at' => now(),
            ]
        );
    }

    /** Jumlah kriteria stage yang sudah diberi nilai untuk tim. */
    public function scoredCriteriaCount(AssessmentStage $stage, ?Team $team): int
    {
        if (! $team || $stage->criteria->isEmpty()) {
            return 0;
        }

        return AssessmentScore::whereIn('criterion_id', $stage->criteria->pluck('id'))
            ->where('team_id', $team->id)->count();
    }

    /**
     * Rerata nilai rubrik kelompok (0-100) untuk seluruh kriteria pada stage.
     */
    public function groupRubricScore(AssessmentStage $stage, ?Team $team): float
    {
        if (! $team) {
            return 0.0;
        }

        $criterionIds = $stage->criteria->pluck('id');
        if ($criterionIds->isEmpty()) {
            return 0.0;
        }

        $scores = AssessmentScore::whereIn('criterion_id', $criterionIds)
            ->where('team_id', $team->id)
            ->pluck('score');

        if ($scores->isEmpty()) {
            return 0.0;
        }

        // Rata-rata terhadap seluruh kriteria (kriteria tanpa nilai dihitung 0).
        return $scores->sum() / $criterionIds->count();
    }

    /**
     * Rerata peer yang diterima mahasiswa pada stage tsb: jumlah nilai dibagi SELURUH
     * anggota tim saat ini (termasuk diri sendiri & yang tidak menilai = 0).
     *
     * @return array{score: float, raters: int, expected: int}
     */
    public function peerSummary(AssessmentStage $stage, User $student, ?Team $team): array
    {
        $expected = $team ? $team->members()->count() : 0;
        if ($expected === 0) {
            return ['score' => 0.0, 'raters' => 0, 'expected' => 0];
        }

        $scores = PeerEvaluation::where('stage_id', $stage->id)
            ->where('team_id', $team->id)
            ->where('evaluatee_id', $student->id)
            ->betweenCurrentMembers()
            ->pluck('final_peer_score');

        return ['score' => $scores->sum() / $expected, 'raters' => $scores->count(), 'expected' => $expected];
    }

    /**
     * Jumlah hari (sesi) tidak hadir (status 'absent').
     */
    public function absentDays(User $student, AcademicYear $ay): int
    {
        return Attendance::where('student_id', $student->id)
            ->where('academic_year_id', $ay->id)
            ->where('status', 'absent')
            ->count();
    }

    public function gradeLetter(float $score): string
    {
        foreach (config('capstone.grade_scale') as $tier) {
            if ($score > $tier['gt']) {
                return $tier['letter'];
            }
        }

        return 'E';
    }
}
