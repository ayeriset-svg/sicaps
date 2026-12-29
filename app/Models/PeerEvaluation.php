<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PeerEvaluation extends Model
{
    /** Hanya penilaian antar anggota tim SAAT INI (penilai/dinilai yang sudah keluar tidak dihitung). */
    public function scopeBetweenCurrentMembers($query)
    {
        foreach (['evaluator_id', 'evaluatee_id'] as $column) {
            $query->whereExists(fn ($q) => $q->selectRaw('1')->from('team_members')
                ->whereColumn('team_members.team_id', 'peer_evaluations.team_id')
                ->whereColumn('team_members.student_id', "peer_evaluations.{$column}"));
        }

        return $query;
    }

    protected $fillable = [
        'stage_id', 'evaluator_id', 'evaluatee_id', 'team_id',
        'score_communication', 'score_contribution', 'score_responsibility',
        'score_attendance', 'final_peer_score', 'feedback',
    ];

    public function stage(): BelongsTo
    {
        return $this->belongsTo(AssessmentStage::class, 'stage_id');
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluator_id');
    }

    public function evaluatee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluatee_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
