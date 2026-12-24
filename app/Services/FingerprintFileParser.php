<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class FingerprintFileParser
{
    /** @return array<int, array{fingerprint_id: string, date: string, time: string, employee_name?: string}> */
    public function parse(UploadedFile $file, ?int $periodMonth = null, ?int $periodYear = null): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $rows = match ($extension) {
            'csv' => $this->parseCsv($file->getRealPath()),
            'txt' => $this->parseTextLog($file->getRealPath()),
            'xls', 'xlsx' => $this->parseSpreadsheet($file->getRealPath(), $periodMonth, $periodYear),
            default => throw ValidationException::withMessages([
                'file' => 'Format yang didukung adalah TXT, CSV, XLS, dan XLSX.',
            ]),
        };

        if (isset($rows[0]['fingerprint_id'], $rows[0]['date'], $rows[0]['time'])) {
            return $rows;
        }

        if (count($rows) < 2) {
            throw ValidationException::withMessages(['file' => 'File tidak berisi baris presensi.']);
        }

        $headers = array_map(fn ($value) => $this->normalizeHeader((string) $value), array_shift($rows));
        $idIndex = $this->findHeader($headers, ['id karyawan', 'employee id', 'employee_id', 'fingerprint id', 'id']);
        $dateIndex = $this->findHeader($headers, ['tanggal', 'date', 'work date']);
        $timeIndex = $this->findHeader($headers, ['waktu', 'time', 'jam', 'timestamp']);
        $nameIndex = $this->findHeader($headers, ['nama', 'name', 'employee name', 'employee_name']);

        if ($idIndex === null || $dateIndex === null || $timeIndex === null) {
            throw ValidationException::withMessages([
                'file' => 'Header harus memuat ID Karyawan, Tanggal, dan Waktu. Sesuaikan/export file mesin ke format punch log.',
            ]);
        }

        $punches = [];
        foreach ($rows as $line => $row) {
            $fingerprintId = trim((string) ($row[$idIndex] ?? ''));
            $dateValue = trim((string) ($row[$dateIndex] ?? ''));
            $timeValue = trim((string) ($row[$timeIndex] ?? ''));
            if ($fingerprintId === '' && $dateValue === '' && $timeValue === '') {
                continue;
            }
            $date = $this->parseDate($dateValue);
            $time = $this->parseTime($timeValue);
            if ($fingerprintId === '' || $date === null || $time === null) {
                throw ValidationException::withMessages([
                    'file' => 'Data presensi tidak valid pada baris '.($line + 2).'. Pastikan ID, tanggal, dan waktu terisi dengan benar.',
                ]);
            }
            $punches[] = [
                'fingerprint_id' => $fingerprintId,
                'date' => $date,
                'time' => $time,
                ...($nameIndex === null ? [] : ['employee_name' => trim((string) ($row[$nameIndex] ?? ''))]),
            ];
        }

        if ($punches === []) {
            throw ValidationException::withMessages(['file' => 'Tidak ditemukan baris punch log yang valid.']);
        }

        return $punches;
    }

    private function parseTextLog(string $path): array
    {
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw ValidationException::withMessages(['file' => 'File tidak dapat dibaca.']);
        }

        $plainHeader = preg_match('/^(?:\xEF\xBB\xBF)?No\t(?:Mchn|TMNo)\b/', $contents) === 1;
        if (! $plainHeader && isset($contents[0]) && ord($contents[0]) === 0x99) {
            $contents ^= str_repeat("\xD7", strlen($contents));
        }

        $lines = preg_split('/\r\n|\n|\r/', $contents) ?: [];
        $headerIndex = null;
        $headerColumns = [];
        foreach ($lines as $index => $line) {
            $line = preg_replace('/^\xEF\xBB\xBF/', '', $line);
            if (preg_match('/^No\t(?:Mchn|TMNo)\b/', $line) === 1) {
                $headerIndex = $index;
                $headerColumns = array_map('trim', explode("\t", $line));
                break;
            }
        }
        if ($headerIndex === null) {
            throw ValidationException::withMessages([
                'file' => 'Header TXT mesin tidak dikenali. Pastikan file memiliki kolom No, Mchn/TMNo, EnNo, Name, Mode, IOMd, dan DateTime.',
            ]);
        }

        $normalizedHeaders = array_map(fn ($value) => $this->normalizeHeader($value), $headerColumns);
        $columnIndexes = [
            'number' => $this->findHeader($normalizedHeaders, ['no']),
            'machine' => $this->findHeader($normalizedHeaders, ['mchn', 'tmno']),
            'employee_number' => $this->findHeader($normalizedHeaders, ['enno']),
            'employee_name' => $this->findHeader($normalizedHeaders, ['name']),
            'mode' => $this->findHeader($normalizedHeaders, ['mode']),
            'io_mode' => $this->findHeader($normalizedHeaders, ['iomd']),
            'date_time' => $this->findHeader($normalizedHeaders, ['datetime']),
        ];
        foreach (['number', 'machine', 'employee_number', 'mode', 'io_mode', 'date_time'] as $requiredColumn) {
            if ($columnIndexes[$requiredColumn] === null) {
                throw ValidationException::withMessages([
                    'file' => 'Header TXT mesin tidak lengkap. Kolom No, Mchn/TMNo, EnNo, Mode, IOMd, dan DateTime wajib tersedia.',
                ]);
            }
        }

        $punches = [];
        foreach (array_slice($lines, $headerIndex + 1) as $lineIndex => $line) {
            if (trim($line) === '') {
                continue;
            }
            $columns = explode("\t", $line);
            $values = [];
            foreach ($columnIndexes as $key => $columnIndex) {
                $values[$key] = $columnIndex === null ? '' : trim((string) ($columns[$columnIndex] ?? ''));
            }
            if (! $this->isFingerprintDateTime($values['date_time'])) {
                $compactColumns = array_values(array_filter(
                    array_map('trim', $columns),
                    fn ($value) => $value !== '',
                ));
                $dateTime = array_pop($compactColumns) ?? '';
                if (
                    count($compactColumns) >= 5
                    && preg_match('/^\d{4}\/\d{1,2}\/\d{1,2}$/', $dateTime) === 1
                ) {
                    $time = array_pop($compactColumns) ?? '';
                    $dateTime .= '  '.$time;
                }

                if (count($compactColumns) < 5 || ! $this->isFingerprintDateTime($dateTime)) {
                    throw ValidationException::withMessages([
                        'file' => 'Data TXT tidak lengkap pada baris '.($headerIndex + $lineIndex + 2).'. Pastikan data berisi nomor, ID karyawan, mode, dan tanggal/waktu.',
                    ]);
                }

                $values['number'] = array_shift($compactColumns) ?? '';
                $values['machine'] = array_shift($compactColumns) ?? '';
                $values['employee_number'] = array_shift($compactColumns) ?? '';
                $values['io_mode'] = array_pop($compactColumns) ?? '';
                $values['mode'] = array_pop($compactColumns) ?? '';
                $values['employee_name'] = implode(' ', $compactColumns);
                $values['date_time'] = $dateTime;
            }

            $number = $values['number'];
            $machine = $values['machine'];
            $employeeNumber = $values['employee_number'];
            $employeeName = $values['employee_name'];
            $mode = $values['mode'];
            $ioMode = $values['io_mode'];
            $dateTime = $values['date_time'];
            if (
                ! ctype_digit($number)
                || ! ctype_digit($machine)
                || ! ctype_digit($employeeNumber)
                || ! ctype_digit($mode)
                || ! ctype_digit($ioMode)
            ) {
                throw ValidationException::withMessages([
                    'file' => 'Nomor urut, mesin, ID karyawan, atau mode log tidak valid pada baris '.($headerIndex + $lineIndex + 2).'.',
                ]);
            }

            if (! preg_match('/^(\d{4})\/(\d{1,2})\/(\d{1,2})\s+(\d{1,2}:\d{2}:\d{2})$/', $dateTime, $match)) {
                throw ValidationException::withMessages([
                    'file' => 'Tanggal/waktu log tidak valid pada baris '.($headerIndex + $lineIndex + 2).'.',
                ]);
            }
            $dateValue = sprintf('%04d-%02d-%02d', (int) $match[1], (int) $match[2], (int) $match[3]);
            $date = $this->parseDate($dateValue);
            $time = $this->parseTime($match[4]);
            if ($date === null || $time === null) {
                throw ValidationException::withMessages([
                    'file' => 'Data presensi tidak valid pada baris '.($headerIndex + $lineIndex + 2).'.',
                ]);
            }

            $punches[] = [
                'fingerprint_id' => (string) (int) $employeeNumber,
                'employee_name' => $employeeName,
                'date' => $date,
                'time' => $time,
            ];
        }

        if ($punches === []) {
            throw ValidationException::withMessages(['file' => 'Tidak ditemukan baris punch log yang valid.']);
        }

        return $punches;
    }

    private function isFingerprintDateTime(string $value): bool
    {
        return preg_match('/^\d{4}\/\d{1,2}\/\d{1,2}\s+\d{1,2}:\d{2}:\d{2}$/', $value) === 1;
    }

    /**
     * @return array<int, array{fingerprint_id: string, employee_name: string, date: string, shift_code: string, cashier_count: ?int, warehouse_duty: bool}>
     */
    public function parseShiftSchedules(UploadedFile $file): array
    {
        if (! in_array(strtolower($file->getClientOriginalExtension()), ['xls', 'xlsx'], true)) {
            return [];
        }

        $spreadsheet = $this->loadSpreadsheet($file->getRealPath());
        try {
            foreach ($spreadsheet->getAllSheets() as $sheet) {
                if (strtolower($sheet->getTitle()) === 'shift') {
                    return $this->parseMonthlyShiftSheet($sheet);
                }
            }

            return [];
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    private function parseCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw ValidationException::withMessages(['file' => 'File tidak dapat dibaca.']);
        }
        try {
            $sample = fgets($handle);
            if ($sample === false) {
                return [];
            }
            $delimiter = substr_count($sample, ';') > substr_count($sample, ',') ? ';' : ',';
            rewind($handle);
            $rows = [];
            while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                $rows[] = $row;
            }

            return $rows;
        } finally {
            fclose($handle);
        }
    }

    private function parseSpreadsheet(string $path, ?int $periodMonth, ?int $periodYear): array
    {
        $spreadsheet = $this->loadSpreadsheet($path);
        try {
            foreach ($spreadsheet->getAllSheets() as $sheet) {
                if (strtolower($sheet->getTitle()) === 'log') {
                    $matrixPunches = $this->parseCutoffMatrixSheet($sheet, $periodMonth, $periodYear);
                    if ($matrixPunches !== null) {
                        return $matrixPunches;
                    }
                    $logPunches = $this->parseMonthlyLogSheet($sheet);
                    if ($logPunches !== null) {
                        return $logPunches;
                    }
                }
            }

            foreach ($spreadsheet->getAllSheets() as $sheet) {
                $matrixPunches = $this->parseCutoffMatrixSheet($sheet, $periodMonth, $periodYear);
                if ($matrixPunches !== null) {
                    return $matrixPunches;
                }
            }

            $fallback = [];
            foreach ($spreadsheet->getAllSheets() as $sheet) {
                $rows = $sheet->toArray(null, false, true, false);
                $fallback = $fallback ?: $rows;
                foreach ($rows as $index => $row) {
                    if ($index > 30) {
                        break;
                    }
                    $headers = array_map(fn ($value) => $this->normalizeHeader((string) $value), $row);
                    if (
                        $this->findHeader($headers, ['id karyawan', 'employee id', 'employee_id', 'fingerprint id', 'id']) !== null
                        && $this->findHeader($headers, ['tanggal', 'date', 'work date']) !== null
                        && $this->findHeader($headers, ['waktu', 'time', 'jam', 'timestamp']) !== null
                    ) {
                        return array_slice($rows, $index);
                    }
                }
            }

            return $fallback;
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    /**
     * Parse cutoff workbooks with a day header spanning the previous month's
     * 26th through the selected month's dates, and one or two rows per employee.
     *
     * @return array<int, array{fingerprint_id: string, date: string, time: string, employee_name: string}>|null
     */
    private function parseCutoffMatrixSheet(Worksheet $sheet, ?int $periodMonth, ?int $periodYear): ?array
    {
        $rows = $sheet->toArray(null, false, true, false);
        $headerIndex = null;
        $dayColumns = [];

        foreach (array_slice($rows, 0, 12) as $rowIndex => $row) {
            $days = [];
            foreach ($row as $columnIndex => $value) {
                if (is_numeric($value) && (int) $value >= 1 && (int) $value <= 31) {
                    $days[$columnIndex] = (int) $value;
                }
            }
            $previousMonthStart = array_search(26, $days, true);
            $selectedMonthStart = array_search(1, $days, true);
            if (
                $previousMonthStart !== false
                && $selectedMonthStart !== false
                && $previousMonthStart < $selectedMonthStart
                && count($days) >= 4
            ) {
                $headerIndex = $rowIndex;
                $dayColumns = $days;
                break;
            }
        }

        if ($headerIndex === null) {
            return null;
        }
        if ($periodMonth === null || $periodYear === null) {
            throw ValidationException::withMessages([
                'file' => 'Pilih periode bulan dan tahun agar tanggal pada matriks cutoff dapat dibaca.',
            ]);
        }

        $previousMonth = $periodMonth === 1 ? 12 : $periodMonth - 1;
        $previousYear = $periodMonth === 1 ? $periodYear - 1 : $periodYear;
        $dateByColumn = [];
        foreach ($dayColumns as $columnIndex => $day) {
            $month = $day >= 26 ? $previousMonth : $periodMonth;
            $year = $day >= 26 ? $previousYear : $periodYear;
            if (checkdate($month, $day, $year)) {
                $dateByColumn[$columnIndex] = sprintf('%04d-%02d-%02d', $year, $month, $day);
            }
        }

        $punches = [];
        $currentEmployee = null;
        foreach (array_slice($rows, $headerIndex + 1, null, true) as $row) {
            $identifier = trim((string) ($row[0] ?? ''));
            $employeeName = trim((string) ($row[1] ?? ''));
            if ($identifier !== '' && ctype_digit($identifier) && $employeeName !== '') {
                $currentEmployee = [
                    'fingerprint_id' => (string) (int) $identifier,
                    'employee_name' => $employeeName,
                ];
            } elseif ($identifier !== '' || $employeeName !== '') {
                $currentEmployee = null;
                continue;
            }

            if ($currentEmployee === null) {
                continue;
            }

            foreach ($dateByColumn as $columnIndex => $date) {
                $cellValue = trim((string) ($row[$columnIndex] ?? ''));
                if ($cellValue === '') {
                    continue;
                }
                foreach (preg_split('/[\s,;]+/', $cellValue) ?: [] as $timeValue) {
                    $time = $this->parseMatrixTime(trim($timeValue));
                    if ($time === null) {
                        continue;
                    }
                    $punches[] = [
                        ...$currentEmployee,
                        'date' => $date,
                        'time' => $time,
                    ];
                }
            }
        }

        if ($punches === []) {
            throw ValidationException::withMessages([
                'file' => 'Matriks tanggal cutoff ditemukan, tetapi tidak ada jam presensi yang terbaca pada periode terpilih.',
            ]);
        }

        return $punches;
    }

    private function parseMatrixTime(string $value): ?string
    {
        if (is_numeric($value)) {
            $numeric = (float) $value;
            if ($numeric >= 1 && $numeric < 24) {
                $hours = (int) floor($numeric);
                $minutes = (int) round(($numeric - $hours) * 100);
                if ($minutes < 60) {
                    return sprintf('%02d:%02d:00', $hours, $minutes);
                }
            }

            return $this->parseTime($value);
        }

        return $this->parseTime(str_replace('.', ':', $value));
    }

    private function loadSpreadsheet(string $path): Spreadsheet
    {
        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $previousHandler = null;
            set_error_handler(static function (int $severity, string $message, string $file, int $line) use (&$previousHandler): bool {
                $source = str_replace('\\', '/', $file);
                $isKnownXlsReaderNotice = str_contains($source, '/PhpSpreadsheet/Reader/Xls.php')
                    && (
                        ($severity === E_WARNING && str_contains($message, 'Uninitialized string offset'))
                        || ($severity === E_DEPRECATED && str_starts_with($message, 'ord(): Providing an empty string is deprecated'))
                    );
                if ($isKnownXlsReaderNotice) {
                    return true;
                }

                if (is_callable($previousHandler)) {
                    return $previousHandler($severity, $message, $file, $line);
                }

                return false;
            });
            try {
                return $reader->load($path);
            } finally {
                restore_error_handler();
            }
        } catch (\PhpOffice\PhpSpreadsheet\Exception) {
            throw ValidationException::withMessages([
                'file' => 'File Excel tidak dapat dibaca. Pastikan workbook tidak rusak dan gunakan file XLS/XLSX yang valid.',
            ]);
        } catch (\ErrorException $exception) {
            $source = str_replace('\\', '/', $exception->getFile());
            if (
                ! str_contains($source, '/PhpSpreadsheet/Reader/Xls.php')
                || ! str_contains($exception->getMessage(), 'Uninitialized string offset')
            ) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'file' => 'File XLS lama tidak dapat dibaca karena struktur workbook tidak valid atau tidak kompatibel. Ekspor ulang sebagai XLSX atau CSV dari mesin absensi.',
            ]);
        }
    }

    /**
     * Parse the monthly attendance workbook where each employee occupies two rows
     * and each day column contains one or more newline-separated punch times.
     *
     * @return array<int, array{fingerprint_id: string, date: string, time: string, employee_name: string}>|null
     */
    private function parseMonthlyLogSheet(Worksheet $sheet): ?array
    {
        $rows = $sheet->toArray(null, false, true, false);
        $periodValue = null;
        foreach (array_slice($rows, 0, 6) as $row) {
            foreach ($row as $value) {
                if (is_string($value) && preg_match('/\d{4}[\/-]\d{1,2}[\/-]\d{1,2}/', $value, $match)) {
                    $periodValue = $match[0];
                    break 2;
                }
            }
        }

        $normalizedPeriod = $periodValue === null ? null : str_replace('-', '/', $periodValue);
        $periodStart = $normalizedPeriod === null ? false : \DateTimeImmutable::createFromFormat('!Y/m/d', $normalizedPeriod);
        if ($periodStart === false || $periodStart->format('Y/m/d') !== $normalizedPeriod) {
            throw ValidationException::withMessages([
                'file' => 'Sheet Log ditemukan, tetapi tanggal periode tidak terbaca. Ekspor ulang laporan absensi dari mesin.',
            ]);
        }

        $dayHeaderRow = null;
        foreach (array_slice($rows, 0, 12) as $index => $row) {
            if (
                (string) ($row[0] ?? '') === '1'
                && (string) ($row[1] ?? '') === '2'
                && (string) ($row[2] ?? '') === '3'
            ) {
                $dayHeaderRow = $index;
                break;
            }
        }
        if ($dayHeaderRow === null) {
            return null;
        }

        $punches = [];
        for ($rowIndex = $dayHeaderRow + 1; $rowIndex < count($rows); $rowIndex++) {
            $header = $rows[$rowIndex];
            if (strtolower(trim((string) ($header[0] ?? ''))) !== 'no:') {
                continue;
            }

            $identifier = trim((string) ($header[2] ?? ''));
            $employeeName = trim((string) ($header[10] ?? ''));
            $punchRow = $rows[$rowIndex + 1] ?? [];
            if ($identifier === '' || $employeeName === '') {
                throw ValidationException::withMessages([
                    'file' => 'Sheet Log memiliki baris staf tanpa nomor atau nama yang dapat dibaca.',
                ]);
            }

            foreach ($rows[$dayHeaderRow] as $columnIndex => $dayValue) {
                if (! is_numeric($dayValue)) {
                    continue;
                }
                $day = (int) $dayValue;
                if (! checkdate((int) $periodStart->format('m'), $day, (int) $periodStart->format('Y'))) {
                    continue;
                }
                $cellValue = trim((string) ($punchRow[$columnIndex] ?? ''));
                if ($cellValue === '') {
                    continue;
                }
                foreach (preg_split('/[\r\n]+/', $cellValue) ?: [] as $timeValue) {
                    $time = $this->parseTime(trim($timeValue));
                    if ($time === null) {
                        continue;
                    }
                    $punches[] = [
                        'fingerprint_id' => $identifier,
                        'employee_name' => $employeeName,
                        'date' => $periodStart->setDate(
                            (int) $periodStart->format('Y'),
                            (int) $periodStart->format('m'),
                            $day,
                        )->format('Y-m-d'),
                        'time' => $time,
                    ];
                }
            }
        }

        if ($punches === []) {
            throw ValidationException::withMessages([
                'file' => 'Sheet Log ditemukan, tetapi tidak ada jam presensi yang dapat diimpor.',
            ]);
        }

        return $punches;
    }

    /**
     * @return array<int, array{fingerprint_id: string, employee_name: string, date: string, shift_code: string}>
     */
    private function parseMonthlyShiftSheet(Worksheet $sheet): array
    {
        $rows = $sheet->toArray(null, false, true, false);
        $periodValue = null;
        foreach (array_slice($rows, 0, 6) as $row) {
            foreach ($row as $value) {
                if (is_string($value) && preg_match('/\d{4}[\/-]\d{1,2}[\/-]\d{1,2}/', $value, $match)) {
                    $periodValue = $match[0];
                    break 2;
                }
            }
        }

        $normalizedPeriod = $periodValue === null ? null : str_replace('-', '/', $periodValue);
        $periodStart = $normalizedPeriod === null ? false : \DateTimeImmutable::createFromFormat('!Y/m/d', $normalizedPeriod);
        if ($periodStart === false || $periodStart->format('Y/m/d') !== $normalizedPeriod) {
            throw ValidationException::withMessages([
                'file' => 'Sheet Shift ditemukan, tetapi tanggal periode tidak terbaca. Ekspor ulang jadwal dari mesin absensi.',
            ]);
        }

        $headerRow = null;
        foreach (array_slice($rows, 0, 12) as $index => $row) {
            if (
                strtolower(trim((string) ($row[0] ?? ''))) === 'no'
                && strtolower(trim((string) ($row[1] ?? ''))) === 'nama'
                && strtolower(trim((string) ($row[2] ?? ''))) === 'departemen'
                && is_numeric($row[3] ?? null)
            ) {
                $headerRow = $index;
                break;
            }
        }
        if ($headerRow === null) {
            throw ValidationException::withMessages([
                'file' => 'Sheet Shift ditemukan, tetapi kolom No, Nama, Departemen, dan tanggal tidak terbaca.',
            ]);
        }

        $schedules = [];
        foreach (array_slice($rows, $headerRow + 1, null, true) as $rowIndex => $row) {
            $identifier = trim((string) ($row[0] ?? ''));
            $employeeName = trim((string) ($row[1] ?? ''));
            if ($identifier === '' && $employeeName === '') {
                continue;
            }
            if ($identifier === '' || $employeeName === '') {
                throw ValidationException::withMessages([
                    'file' => 'Sheet Shift memiliki staf tanpa nomor atau nama pada baris '.($rowIndex + 1).'.',
                ]);
            }

            foreach ($rows[$headerRow] as $columnIndex => $dayValue) {
                if ($columnIndex < 3 || ! is_numeric($dayValue)) {
                    continue;
                }
                $day = (int) $dayValue;
                if (! checkdate((int) $periodStart->format('m'), $day, (int) $periodStart->format('Y'))) {
                    continue;
                }
                $rawShiftCode = trim((string) ($row[$columnIndex] ?? ''));
                if ($rawShiftCode === '') {
                    continue;
                }
                $shift = $this->normalizeShiftCode($rawShiftCode);
                if ($shift === null) {
                    throw ValidationException::withMessages([
                        'file' => 'Kode shift "'.$rawShiftCode.'" tidak dikenali pada baris '.($rowIndex + 1).', tanggal '.$day.'.',
                    ]);
                }

                $schedules[] = [
                    'fingerprint_id' => $identifier,
                    'employee_name' => $employeeName,
                    'date' => $periodStart->setDate(
                        (int) $periodStart->format('Y'),
                        (int) $periodStart->format('m'),
                        $day,
                    )->format('Y-m-d'),
                    ...$shift,
                ];
            }
        }

        return $schedules;
    }

    /**
     * @return array{shift_code: string, cashier_count: ?int, warehouse_duty: bool}|null
     */
    private function normalizeShiftCode(string $shiftCode): ?array
    {
        return match (strtoupper(trim($shiftCode))) {
            '1', '1.0' => ['shift_code' => '1', 'cashier_count' => null, 'warehouse_duty' => false],
            '1K' => ['shift_code' => '1', 'cashier_count' => 1, 'warehouse_duty' => false],
            '1K_PIKET' => ['shift_code' => '1', 'cashier_count' => 1, 'warehouse_duty' => true],
            '2', '2.0' => ['shift_code' => '2', 'cashier_count' => null, 'warehouse_duty' => false],
            '2K' => ['shift_code' => '2', 'cashier_count' => 2, 'warehouse_duty' => false],
            'MIDDLE' => ['shift_code' => 'MIDDLE', 'cashier_count' => null, 'warehouse_duty' => false],
            'OFF' => ['shift_code' => 'OFF', 'cashier_count' => null, 'warehouse_duty' => false],
            'IZIN', 'IJIN' => ['shift_code' => 'IZIN', 'cashier_count' => null, 'warehouse_duty' => false],
            'CUTI' => ['shift_code' => 'CUTI', 'cashier_count' => null, 'warehouse_duty' => false],
            default => null,
        };
    }

    private function normalizeHeader(string $header): string
    {
        return strtolower(trim(preg_replace('/\s+/', ' ', preg_replace('/^\xEF\xBB\xBF/', '', $header))));
    }

    private function findHeader(array $headers, array $aliases): ?int
    {
        foreach ($headers as $index => $header) {
            if (in_array($header, $aliases, true)) {
                return $index;
            }
        }

        return null;
    }

    private function parseDate(string $value): ?string
    {
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'm/d/Y', 'n/j/y', 'm/d/y', 'd/m/y', 'd-m-y', 'Y-m-d H:i:s', 'd/m/Y H:i:s', 'm/d/Y H:i:s'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($date !== false && $date->format($format) === $value) {
                return $date->format('Y-m-d');
            }
        }
        if (is_numeric($value)) {
            return (new \DateTimeImmutable('1899-12-30'))
                ->modify('+'.(int) floor((float) $value).' days')
                ->format('Y-m-d');
        }

        return null;
    }

    private function parseTime(string $value): ?string
    {
        $value = trim($value);
        foreach (['H:i:s', 'H:i', 'G:i:s', 'G:i', 'g:i A', 'g:i:s A', 'h:i A', 'h:i:s A'] as $format) {
            $time = \DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($time !== false) {
                return $time->format('H:i:s');
            }
        }

        if (is_numeric($value)) {
            $seconds = (int) round(((float) $value - floor((float) $value)) * 86400);

            return gmdate('H:i:s', $seconds);
        }

        return null;
    }
}
