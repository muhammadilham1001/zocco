<?php

namespace App\Services;

use App\Models\Division;
use App\Models\Employee;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as SpreadsheetDate;

class KpiImportService
{
    private const MAX_SCORES = [
        'crew' => 30,
        'leader' => 35,
        'spv' => 25,
    ];

    /**
     * @return array{rows: list<array<string, mixed>>, periods: list<array{month: int, year: int}>, missing_employees: array<string, array{name: string, division_id: string}>}
     */
    public function parse(
        UploadedFile $file,
        string $type,
        string $outletId,
        User $uploader,
        bool $createMissingCrewProfiles = false,
    ): array {
        if (! isset(self::MAX_SCORES[$type])) {
            throw ValidationException::withMessages(['evaluation_type' => 'Jenis penilaian KPI tidak dikenali.']);
        }

        $reader = IOFactory::createReaderForFile($file->getRealPath());
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($file->getRealPath());
        try {
            $sheet = $spreadsheet->getSheet(0);
            $headerRow = null;
            $headerIndex = null;
            foreach ($sheet->getRowIterator(1, min(10, $sheet->getHighestRow())) as $row) {
                $values = $sheet->rangeToArray(
                    'A'.$row->getRowIndex().':'.$sheet->getHighestColumn($row->getRowIndex()).$row->getRowIndex(),
                    null,
                    true,
                    true,
                    false,
                )[0] ?? [];
                if (in_array('timestamp', array_map(fn ($value) => $this->normalizeHeader((string) $value), $values), true)) {
                    $headerRow = $values;
                    $headerIndex = $row->getRowIndex();
                    break;
                }
            }
            if ($headerRow === null || $headerIndex === null) {
                throw ValidationException::withMessages(['kpi_file' => 'Header spreadsheet tidak memuat kolom Timestamp.']);
            }

            $headers = array_map(fn ($value) => trim((string) $value), $headerRow);
            $timestampColumn = $this->findColumn($headers, ['timestamp']);
            $targetColumn = match ($type) {
                'crew' => $this->findColumn($headers, ['nama team', 'nama tim']),
                'leader' => $this->findColumn($headers, ['nama leader']),
                'spv' => null,
            };
            $divisionColumn = in_array($type, ['crew', 'leader'], true)
                ? $this->findColumn($headers, ['divisi'])
                : null;
            $scoreColumns = [];
            foreach ($headers as $index => $header) {
                if (preg_match('/^\s*\d+\.\s+\S/u', $header) === 1) {
                    $scoreColumns[] = $index;
                }
            }
            if ($timestampColumn === null
                || ($type !== 'spv' && $targetColumn === null)
                || ($type !== 'spv' && $divisionColumn === null)
                || count($scoreColumns) !== match ($type) {
                    'crew' => 6,
                    'leader' => 7,
                    'spv' => 5,
                }) {
                throw ValidationException::withMessages([
                    'kpi_file' => 'Kolom file tidak sesuai format KPI '.strtoupper($type).'. Pastikan menggunakan sheet respons lengkap dari Google Forms.',
                ]);
            }

            $targetEmployee = $type === 'spv'
                ? $this->resolveSupervisorTarget($outletId, $uploader)
                : null;
            $divisions = $type === 'spv' ? collect() : Division::query()->get();
            $employees = $type === 'spv'
                ? collect()
                : Employee::query()
                    ->with('division')
                    ->where('outlet_id', $outletId)
                    ->get();
            $rows = [];
            $periods = [];
            $mappingErrors = [];
            $missingEmployees = [];
            foreach ($sheet->getRowIterator($headerIndex + 1, $sheet->getHighestRow()) as $row) {
                $rowIndex = $row->getRowIndex();
                $values = $sheet->rangeToArray(
                    'A'.$rowIndex.':'.$sheet->getHighestColumn($rowIndex).$rowIndex,
                    null,
                    true,
                    true,
                    false,
                )[0] ?? [];
                if (collect($values)->every(fn ($value) => trim((string) $value) === '')) {
                    continue;
                }

                $submittedAt = $this->parseTimestamp($values[$timestampColumn] ?? null);
                $employee = $targetEmployee;
                $candidates = collect();
                $targetName = $targetColumn === null ? null : trim((string) ($values[$targetColumn] ?? ''));
                $divisionName = '';
                if ($submittedAt === null && $targetName === '' && collect($headers)->every(
                    fn ($header, $index) => str_starts_with($this->normalizeHeader($header), 'column')
                        || trim((string) ($values[$index] ?? '')) === '',
                )) {
                    continue;
                }
                if ($type !== 'spv') {
                    $divisionName = trim((string) ($values[$divisionColumn] ?? ''));
                    $candidates = $this->employeeCandidates($employees, (string) $targetName, $divisionName, $type);
                    $employee = $candidates->count() === 1 ? $candidates->first() : null;
                }
                if ($submittedAt === null) {
                    $mappingErrors['timestamp-'.$rowIndex] = [
                        'label' => 'Timestamp tidak dapat dibaca',
                        'rows' => [$rowIndex],
                    ];

                    continue;
                }
                if (! $employee) {
                    $displayName = $this->displayPersonName((string) $targetName);
                    $divisionLabel = $divisionName !== '' ? " (divisi {$divisionName})" : '';
                    $roleLabel = $type === 'leader' ? 'Leader' : 'Crew';
                    $division = $this->resolveDivision($divisions, $divisionName);
                    if ($type === 'crew'
                        && $createMissingCrewProfiles
                        && $candidates->isEmpty()
                        && $displayName !== ''
                        && $division) {
                        $employeeKey = hash('sha256', $this->normalizePersonName($displayName).'|'.$this->normalizeDivision($divisionName));
                        $missingEmployees[$employeeKey] ??= [
                            'name' => $displayName,
                            'division_id' => $division->id,
                        ];
                        $employee = null;
                    } else {
                        $reason = $candidates->isNotEmpty()
                            ? 'nama dan divisi cocok dengan lebih dari satu profil'
                            : 'tidak ditemukan profil yang cocok';
                        $mappingKey = implode('|', [
                            $this->normalizePersonName((string) $targetName),
                            $this->normalizeDivision($divisionName),
                            $type,
                        ]);
                        $mappingErrors[$mappingKey] ??= [
                            'label' => "{$displayName}{$divisionLabel} ({$roleLabel}): {$reason} di outlet pilihan",
                            'rows' => [],
                        ];
                        $mappingErrors[$mappingKey]['rows'][] = $rowIndex;

                        continue;
                    }
                }

                $score = 0;
                foreach ($scoreColumns as $column) {
                    $rawScore = trim((string) ($values[$column] ?? ''));
                    if ($rawScore === '' || ! is_numeric($rawScore) || (float) $rawScore !== (float) (int) $rawScore || (int) $rawScore < 1 || (int) $rawScore > 5) {
                        throw ValidationException::withMessages([
                            'kpi_file' => "Nilai KPI baris {$rowIndex} harus berisi angka 1 sampai 5 pada setiap kriteria.",
                        ]);
                    }
                    $score += (int) $rawScore;
                }
                $period = $submittedAt->day >= 26 ? $submittedAt->copy()->addMonthNoOverflow() : $submittedAt->copy();
                $periodKey = $period->year.'-'.$period->month;
                $periods[$periodKey] = ['month' => $period->month, 'year' => $period->year];
                $answers = [];
                foreach ($headers as $index => $header) {
                    if ($index === $timestampColumn
                        || $index === $targetColumn
                        || $index === $divisionColumn
                        || in_array($this->normalizeHeader($header), ['namapenilai', 'namaevaluator'], true)) {
                        continue;
                    }
                    $value = trim((string) ($values[$index] ?? ''));
                    if ($value !== '') {
                        $answers[$header] = $value;
                    }
                }
                $rows[] = [
                    'employee_id' => $employee?->id,
                    ...($employee ? [] : ['employee_key' => $employeeKey]),
                    'period_month' => $period->month,
                    'period_year' => $period->year,
                    'score' => $score,
                    'max_score' => self::MAX_SCORES[$type],
                    'submitted_at' => $submittedAt->toDateTimeString(),
                    'answers' => json_encode($answers, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'source_row' => $rowIndex,
                ];
            }

            if ($mappingErrors !== []) {
                $mappingErrorMessages = array_map(
                    fn (array $error) => $error['label'].' pada baris '.implode(', ', $error['rows']),
                    array_values($mappingErrors),
                );
                $shownErrors = array_slice($mappingErrorMessages, 0, 15);
                $remaining = count($mappingErrors) - count($shownErrors);
                $details = implode('; ', $shownErrors);
                if ($remaining > 0) {
                    $details .= "; dan {$remaining} nama karyawan lain";
                }
                throw ValidationException::withMessages([
                    'kpi_file' => "Impor dibatalkan karena ada data yang tidak cocok. Buat atau lengkapi profil karyawan dengan nama, outlet, divisi, dan posisi yang sesuai, lalu unggah kembali. {$details}.",
                ]);
            }

            if ($rows === []) {
                throw ValidationException::withMessages(['kpi_file' => 'File KPI tidak memiliki respons yang dapat diimpor.']);
            }

            return [
                'rows' => $rows,
                'periods' => array_values($periods),
                'missing_employees' => $missingEmployees,
            ];
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    private function resolveSupervisorTarget(string $outletId, User $uploader): Employee
    {
        if ($uploader->role === User::ROLE_SUPERVISOR) {
            $assigned = \Illuminate\Support\Facades\DB::table('spv_outlet_assignments')
                ->where('user_id', $uploader->id)
                ->where('outlet_id', $outletId)
                ->exists();
            $employee = $uploader->employee;
            if (! $assigned || ! $employee || $employee->position !== 'spv') {
                throw ValidationException::withMessages([
                    'kpi_file' => 'Penilaian SPV hanya dapat diimpor oleh SPV yang ditugaskan ke outlet dan memiliki profil karyawan SPV.',
                ]);
            }

            return $employee;
        }

        $supervisors = User::query()
            ->where('role', User::ROLE_SUPERVISOR)
            ->whereHas('employee', fn ($query) => $query->where('position', 'spv'))
            ->whereIn('id', \Illuminate\Support\Facades\DB::table('spv_outlet_assignments')
                ->select('user_id')->where('outlet_id', $outletId))
            ->with('employee')
            ->get();
        if ($supervisors->count() !== 1) {
            throw ValidationException::withMessages([
                'kpi_file' => 'SPV sasaran tidak dapat ditentukan otomatis. Minta SPV outlet tersebut mengimpor file penilaiannya.',
            ]);
        }

        return $supervisors->first()->employee;
    }

    private function employeeCandidates(Collection $employees, string $name, string $divisionName, string $type): Collection
    {
        $normalizedName = $this->normalizePersonName($name);
        if ($normalizedName === '') {
            return collect();
        }
        $candidates = $employees->filter(function (Employee $employee) use ($normalizedName, $type) {
            if ($this->normalizePersonName($employee->full_name) !== $normalizedName) {
                return false;
            }
            $position = mb_strtolower(trim((string) $employee->position));
            if ($type === 'leader') {
                return $position === 'leader' || str_starts_with($position, 'leader ');
            }

            return ! in_array($position, ['spv', 'manager', 'purchasing', 'roastery', 'leader'], true)
                && ! str_starts_with($position, 'leader ');
        })->values();

        if ($divisionName !== '') {
            $divisionKey = $this->normalizeDivision($divisionName);
            $candidates = $candidates->filter(fn (Employee $employee) => $employee->division
                && in_array($divisionKey, [
                    $this->normalizeDivision($employee->division->code),
                    $this->normalizeDivision($employee->division->name),
                ], true))->values();
        }

        return $candidates;
    }

    private function resolveDivision(Collection $divisions, string $divisionName): ?Division
    {
        $divisionKey = $this->normalizeDivision($divisionName);
        $matches = $divisions->filter(fn (Division $division) => in_array($divisionKey, [
            $this->normalizeDivision($division->code),
            $this->normalizeDivision($division->name),
        ], true))->values();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    private function parseTimestamp(mixed $value): ?Carbon
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        if (is_numeric($value) && (float) $value > 10_000) {
            return Carbon::instance(SpreadsheetDate::excelToDateTimeObject((float) $value));
        }
        $value = trim((string) $value);
        foreach (['d/m/Y H:i:s', 'd/m/Y H:i', 'Y-m-d H:i:s', 'Y-m-d H:i', 'm/d/Y H:i:s', 'm/d/Y H:i'] as $format) {
            try {
                $parsed = Carbon::createFromFormat('!'.$format, $value);
                if ($parsed !== false) {
                    return $parsed;
                }
            } catch (\InvalidArgumentException) {
            }
        }

        try {
            return Carbon::parse($value);
        } catch (\Exception) {
            return null;
        }
    }

    private function findColumn(array $headers, array $aliases): ?int
    {
        $normalizedAliases = array_map(fn ($alias) => $this->normalizeHeader($alias), $aliases);
        foreach ($headers as $index => $header) {
            if (in_array($this->normalizeHeader($header), $normalizedAliases, true)) {
                return $index;
            }
        }

        return null;
    }

    private function normalizeHeader(string $header): string
    {
        $header = str_replace("\xEF\xBB\xBF", '', $header);

        return mb_strtolower(trim(preg_replace('/[^\p{L}\p{N}]+/u', '', $header)));
    }

    private function normalizePersonName(string $name): string
    {
        $name = preg_replace('/\s*\([^)]*\)\s*$/u', '', trim($name));

        return mb_strtolower(trim(preg_replace('/[^\p{L}\p{N}]+/u', '', $name)));
    }

    private function displayPersonName(string $name): string
    {
        return trim(preg_replace('/\s*\([^)]*\)\s*$/u', '', trim($name)));
    }

    private function normalizeDivision(string $division): string
    {
        $normalized = $this->normalizePersonName($division);

        return match ($normalized) {
            'kasirserver', 'cashierserver', 'teamcashierserver', 'serverskasir' => 'cs',
            'bar', 'teambar', 'teambarista' => 'barista',
            'teamkitchen' => 'kitchen',
            default => $normalized,
        };
    }
}
