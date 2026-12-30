<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssessmentStage extends Model
{
    protected $fillable = [
        'academic_year_id', 'code', 'name', 'weight_percentage',
        'peer_weight_percentage', 'peer_open', 'order_index',
    ];

    protected $casts = [
        'weight_percentage' => 'decimal:2',
        'peer_weight_percentage' => 'decimal:2',
        'peer_open' => 'boolean',
    ];

    /**
     * Bagian peer di dalam nilai tahap (0–1), mis. 10 dari 30 poin = 10/30.
     */
    public function peerShare(): float
    {
        $weight = (float) $this->weight_percentage;

        return $weight > 0 ? $this->peerPoints() / $weight : 0.0;
    }

    /**
     * Poin peer terhadap TOTAL nilai akhir (100), bukan persen dari bobot tahap:
     * bobot 30 & porsi peer 10 = komponen 20 poin + peer 10 poin.
     */
    public function peerPoints(): float
    {
        return min((float) $this->peer_weight_percentage, (float) $this->weight_percentage);
    }

    /** Poin komponen (rubrik) = bobot tahap − porsi peer. */
    public function componentPoints(): float
    {
        return (float) $this->weight_percentage - $this->peerPoints();
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function criteria(): HasMany
    {
        return $this->hasMany(AssessmentCriterion::class, 'stage_id')->orderBy('order_index');
    }

    public function peerEvaluations(): HasMany
    {
        return $this->hasMany(PeerEvaluation::class, 'stage_id');
    }
}
