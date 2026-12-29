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
     * Porsi peer di dalam nilai tahap (0–1). Dihitung dari POIN (mis. 10 dari 30)
     * agar 33,33% yang tersimpan 2 desimal tetap berarti tepat 10/30.
     */
    public function peerShare(): float
    {
        $weight = (float) $this->weight_percentage;
        $percent = (float) $this->peer_weight_percentage;

        return $weight > 0 ? $this->peerPoints() / $weight : $percent / 100;
    }

    /** Poin peer di dalam bobot tahap, mis. 10 dari 30. */
    public function peerPoints(): float
    {
        return round((float) $this->weight_percentage * (float) $this->peer_weight_percentage / 100, 2);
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
