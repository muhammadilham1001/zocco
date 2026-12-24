<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('staff_schedule_submissions')) {
            return;
        }

        $submissions = DB::table('staff_schedule_submissions')->orderBy('created_at')->get()->keyBy('id');
        if ($submissions->isEmpty()) {
            return;
        }

        $itemsBySubmission = DB::table('staff_schedule_submission_items')
            ->orderBy('created_at')
            ->get()
            ->groupBy('submission_id');
        $schedulesBySubmission = DB::table('staff_schedules')
            ->whereNotNull('submission_id')
            ->get(['id', 'submission_id', 'work_date'])
            ->groupBy('submission_id');
        $groups = [];

        $addToGroup = function ($submission, int $year, int $month) use (&$groups): string {
            $key = implode('|', [$submission->outlet_id, $submission->division_id, $year, $month]);
            $groups[$key] ??= [
                'outlet_id' => $submission->outlet_id,
                'division_id' => $submission->division_id,
                'year' => $year,
                'month' => $month,
                'sources' => [],
                'items' => [],
                'schedule_ids' => [],
            ];
            $groups[$key]['sources'][$submission->id] = $submission;

            return $key;
        };

        foreach ($submissions as $submission) {
            $hasPeriodData = false;
            foreach ($itemsBySubmission->get($submission->id, collect()) as $item) {
                $date = Carbon::parse($item->work_date);
                $key = $addToGroup($submission, $date->year, $date->month);
                $groups[$key]['items'][$item->id] = $item;
                $hasPeriodData = true;
            }
            foreach ($schedulesBySubmission->get($submission->id, collect()) as $schedule) {
                $date = Carbon::parse($schedule->work_date);
                $key = $addToGroup($submission, $date->year, $date->month);
                $groups[$key]['schedule_ids'][$schedule->id] = $schedule->id;
                $hasPeriodData = true;
            }
            if (! $hasPeriodData) {
                $date = Carbon::parse($submission->period_start ?? sprintf('%04d-%02d-01', $submission->period_year, $submission->period_month));
                $addToGroup($submission, $date->year, $date->month);
            }
        }

        DB::transaction(function () use ($groups, $submissions) {
            $canonicalIds = [];
            $claimedIds = [];
            $groupCanonicalIds = [];

            foreach ($groups as $key => $group) {
                $sources = collect($group['sources'])->sortByDesc('created_at');
                $canonical = $sources
                    ->filter(fn ($source) => $source->period_type === 'monthly'
                        && (int) $source->period_year === $group['year']
                        && (int) $source->period_month === $group['month'])
                    ->first(fn ($source) => ! isset($claimedIds[$source->id]))
                    ?? $sources->first(fn ($source) => ! isset($claimedIds[$source->id]));
                $latest = $sources->first();
                $monthStart = Carbon::create($group['year'], $group['month'], 1);
                $values = [
                    'outlet_id' => $group['outlet_id'],
                    'division_id' => $group['division_id'],
                    'period_type' => 'monthly',
                    'period_start' => $monthStart->toDateString(),
                    'period_end' => $monthStart->copy()->endOfMonth()->toDateString(),
                    'period_month' => $group['month'],
                    'period_year' => $group['year'],
                    'status' => $latest->status,
                    'submitted_by' => $latest->submitted_by,
                    'decided_by' => $latest->status === 'pending' ? null : $latest->decided_by,
                    'decided_at' => $latest->status === 'pending' ? null : $latest->decided_at,
                    'decision_note' => $latest->status === 'rejected' ? $latest->decision_note : null,
                    'updated_at' => now(),
                ];

                if ($canonical && ! isset($claimedIds[$canonical->id])) {
                    $canonicalId = $canonical->id;
                    DB::table('staff_schedule_submissions')->where('id', $canonicalId)->update($values);
                } else {
                    $canonicalId = (string) Str::uuid();
                    DB::table('staff_schedule_submissions')->insert($values + [
                        'id' => $canonicalId,
                        'created_at' => $latest->created_at ?? now(),
                    ]);
                }

                $claimedIds[$canonicalId] = true;
                $canonicalIds[$canonicalId] = true;
                $groupCanonicalIds[$key] = $canonicalId;
            }

            DB::table('staff_schedule_submission_items')->whereIn('submission_id', $submissions->keys())->delete();
            foreach ($groups as $key => $group) {
                $canonicalId = $groupCanonicalIds[$key];
                $items = collect($group['items'])
                    ->sortByDesc('created_at')
                    ->unique(fn ($item) => $item->schedule_id
                        ? 'schedule:'.$item->schedule_id
                        : 'date:'.$item->employee_id.'|'.$item->work_date)
                    ->map(fn ($item) => [
                        'id' => $item->id,
                        'submission_id' => $canonicalId,
                        'schedule_id' => $item->schedule_id,
                        'employee_id' => $item->employee_id,
                        'work_date' => $item->work_date,
                        'shift_code' => $item->shift_code,
                        'cashier_count' => $item->cashier_count,
                        'warehouse_duty' => $item->warehouse_duty,
                        'notes' => $item->notes,
                        'created_at' => $item->created_at,
                        'updated_at' => $item->updated_at,
                    ])->values()->all();

                if ($items !== []) {
                    DB::table('staff_schedule_submission_items')->insert($items);
                }
                if ($group['schedule_ids'] !== []) {
                    DB::table('staff_schedules')
                        ->whereIn('id', $group['schedule_ids'])
                        ->update(['submission_id' => $canonicalId]);
                }
            }

            DB::table('staff_schedule_submissions')
                ->whereIn('id', $submissions->keys())
                ->whereNotIn('id', array_keys($canonicalIds))
                ->delete();
        });
    }

    public function down(): void
    {
    }
};
