<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Employee extends Model
{
    use HasUuids;

    public const STATUS_TRAINING = 'training';

    public const STATUS_CONTRACT = 'contract';

    public const STATUS_RESIGNED = 'resigned';

    public const STATUS_PENDING_ASSIGNMENT = 'pending_assignment';

    public const POSITION_OPTIONS = [
        'leader',
        'spv',
        'manager',
        'purchasing',
        'crew',
        'roastery',
    ];

    public const STATUSES = [
        self::STATUS_TRAINING,
        self::STATUS_CONTRACT,
        self::STATUS_RESIGNED,
        self::STATUS_PENDING_ASSIGNMENT,
    ];

    protected $fillable = [
        'user_id',
        'outlet_id',
        'division_id',
        'employee_number',
        'fingerprint_id',
        'full_name',
        'position',
        'employment_status',
        'hired_at',
        'training_ends_at',
        'contract_starts_at',
        'contract_ends_at',
        'resigned_at',
        'bank_name',
        'bank_account_number',
        'bank_account_holder',
        'daily_base_salary',
        'default_bonus',
    ];

    protected function casts(): array
    {
        return [
            'hired_at' => 'date',
            'training_ends_at' => 'date',
            'contract_starts_at' => 'date',
            'contract_ends_at' => 'date',
            'resigned_at' => 'date',
            'daily_base_salary' => 'integer',
            'default_bonus' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'outlet_id', 'id');
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }
}
