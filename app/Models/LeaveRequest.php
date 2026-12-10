<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveRequest extends Model
{
    protected $fillable = [
        'employee_id', 'leave_type_id', 'starts_on', 'ends_on', 'days', 'status',
        'reason', 'decision_reason', 'decided_by', 'decided_at',
    ];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'decided_at' => 'datetime'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }
}
