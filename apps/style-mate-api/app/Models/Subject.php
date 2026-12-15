<?php

namespace App\Models;

use Database\Factories\SubjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'customer_id',
    'created_by_employee_id',
    'store_id',
    'image_ref',
    'status',
    'pose',
    'framing',
    'background',
    'current_clothing',
    'appearance_gender',
    'subject_analysis_task_id',
])]
class Subject extends Model
{
    /** @use HasFactory<SubjectFactory> */
    use HasFactory;

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function createdByEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by_employee_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function subjectAnalysisTask(): BelongsTo
    {
        return $this->belongsTo(AiTask::class, 'subject_analysis_task_id');
    }

    protected function casts(): array
    {
        return [
            'current_clothing' => 'array',
        ];
    }
}
