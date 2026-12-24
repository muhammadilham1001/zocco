<?php

namespace Tests\Unit;

use App\Services\FingerprintFileParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class FingerprintFileParserTest extends TestCase
{
    public function test_it_parses_csv_punch_rows(): void
    {
        $file = UploadedFile::fake()->createWithContent(
            'finger.csv',
            "Employee ID,Date,Time\nEMP-1,2026-11-03,06:42\nEMP-1,2026-11-03,14:32\n",
        );

        self::assertSame([
            ['fingerprint_id' => 'EMP-1', 'date' => '2026-11-03', 'time' => '06:42:00'],
            ['fingerprint_id' => 'EMP-1', 'date' => '2026-11-03', 'time' => '14:32:00'],
        ], (new FingerprintFileParser)->parse($file));
    }

    public function test_it_parses_plain_fingerprint_text_logs(): void
    {
        $file = UploadedFile::fake()->createWithContent(
            'GLogData_1.txt',
            "No\tTMNo\tEnNo\t\tName\t\tMode\tIOMd\tDateTime\t\r\n1\t1\t0000000011\t\tZILONG\t\t1\t1\t2026/11/03  06:42:15\t\r\n",
        );

        self::assertSame([
            [
                'fingerprint_id' => '11',
                'employee_name' => 'ZILONG',
                'date' => '2026-11-03',
                'time' => '06:42:15',
            ],
        ], (new FingerprintFileParser)->parse($file));
    }

    public function test_it_preserves_tsv_column_positions_when_employee_name_is_blank(): void
    {
        $file = UploadedFile::fake()->createWithContent(
            'GLogData_1.txt',
            "No\tMchn\tEnNo\t\tName\t\tMode\tIOMd\tDateTime\t\r\n1\t1\t0000000011\t\t\t\t1\t1\t2026/11/03  06:42:15\t\r\n",
        );

        self::assertSame([
            [
                'fingerprint_id' => '11',
                'employee_name' => '',
                'date' => '2026-11-03',
                'time' => '06:42:15',
            ],
        ], (new FingerprintFileParser)->parse($file));
    }

    public function test_it_parses_compact_data_rows_when_the_machine_omits_blank_tsv_columns(): void
    {
        $file = UploadedFile::fake()->createWithContent(
            'GLogData_1.txt',
            "No\tMchn\tEnNo\t\tName\t\tMode\tIOMd\tDateTime\t\r\n1\t1\t0000000011\tZILONG\t1\t1\t2026/11/03  06:42:15\r\n",
        );

        self::assertSame([
            [
                'fingerprint_id' => '11',
                'employee_name' => 'ZILONG',
                'date' => '2026-11-03',
                'time' => '06:42:15',
            ],
        ], (new FingerprintFileParser)->parse($file));
    }

    public function test_it_accepts_numeric_machine_modes_other_than_one_or_two(): void
    {
        $file = UploadedFile::fake()->createWithContent(
            'GLogData_1.txt',
            "No\tMchn\tEnNo\t\tName\t\tMode\tIOMd\tDateTime\t\r\n667\t1\t0000000011\t\tZILONG\t\t0\t0\t2026/11/03  06:42:15\t\r\n",
        );

        self::assertSame([
            [
                'fingerprint_id' => '11',
                'employee_name' => 'ZILONG',
                'date' => '2026-11-03',
                'time' => '06:42:15',
            ],
        ], (new FingerprintFileParser)->parse($file));
    }

    public function test_it_decodes_xor_obfuscated_fingerprint_text_logs(): void
    {
        $text = "No\tMchn\tEnNo\t\tName\t\tMode\tIOMd\tDateTime\t\r\n1\t1\t0000000011\t\tZILONG\t\t1\t2\t2026/11/03  16:42:15\t\r\n";
        $binary = $text ^ str_repeat("\xD7", strlen($text));
        $file = UploadedFile::fake()->createWithContent('GLogData_1.txt', $binary);

        self::assertSame([
            [
                'fingerprint_id' => '11',
                'employee_name' => 'ZILONG',
                'date' => '2026-11-03',
                'time' => '16:42:15',
            ],
        ], (new FingerprintFileParser)->parse($file));
    }

    public function test_it_finds_a_log_table_in_an_xlsx_workbook(): void
    {
        $path = $this->createSpreadsheetFile(Xlsx::class, 'xlsx');

        try {
            $file = new UploadedFile($path, 'attendance.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
            $rows = (new FingerprintFileParser)->parse($file);
            self::assertSame('FP-9', $rows[0]['fingerprint_id']);
            self::assertSame('2026-11-03', $rows[0]['date']);
            self::assertSame('06:42:00', $rows[0]['time']);
        } finally {
            unlink($path);
        }
    }

    public function test_it_reads_legacy_xls_workbooks(): void
    {
        $path = $this->createSpreadsheetFile(Xls::class, 'xls');

        try {
            $file = new UploadedFile($path, 'attendance.xls', 'application/vnd.ms-excel', null, true);
            $rows = (new FingerprintFileParser)->parse($file);
            self::assertSame('FP-9', $rows[0]['fingerprint_id']);
            self::assertSame('2026-11-03', $rows[0]['date']);
        } finally {
            unlink($path);
        }
    }

    public function test_it_parses_cutoff_monthly_matrix_with_previous_month_days_and_two_employee_rows(): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Log');
        $sheet->setCellValue('A1', 'NOVEMBER');
        $sheet->fromArray(['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu', 'Senin', 'Selasa'], null, 'A2');
        $sheet->fromArray([26, 27, 28, 29, 30, 31, 1, 2, 3], null, 'C3');
        $sheet->fromArray([30, 'RIZAL', 'OFF', '12.54', '12.55', '06.31', '06.33', '12.51', null, null, null], null, 'A4');
        $sheet->fromArray([null, null, null, '21.36', '21.01', '16.14', '16.00', '21.00'], null, 'A5');
        $temporaryName = tempnam(sys_get_temp_dir(), 'zocco-cutoff-matrix-');
        unlink($temporaryName);
        $path = $temporaryName.'.xlsx';

        try {
            (new Xlsx($spreadsheet))->save($path);
            $spreadsheet->disconnectWorksheets();
            $file = new UploadedFile($path, 'november.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

            self::assertSame([
                ['fingerprint_id' => '30', 'employee_name' => 'RIZAL', 'date' => '2026-10-27', 'time' => '12:54:00'],
                ['fingerprint_id' => '30', 'employee_name' => 'RIZAL', 'date' => '2026-10-28', 'time' => '12:55:00'],
                ['fingerprint_id' => '30', 'employee_name' => 'RIZAL', 'date' => '2026-10-29', 'time' => '06:31:00'],
                ['fingerprint_id' => '30', 'employee_name' => 'RIZAL', 'date' => '2026-10-30', 'time' => '06:33:00'],
                ['fingerprint_id' => '30', 'employee_name' => 'RIZAL', 'date' => '2026-10-31', 'time' => '12:51:00'],
                ['fingerprint_id' => '30', 'employee_name' => 'RIZAL', 'date' => '2026-10-27', 'time' => '21:36:00'],
                ['fingerprint_id' => '30', 'employee_name' => 'RIZAL', 'date' => '2026-10-28', 'time' => '21:01:00'],
                ['fingerprint_id' => '30', 'employee_name' => 'RIZAL', 'date' => '2026-10-29', 'time' => '16:14:00'],
                ['fingerprint_id' => '30', 'employee_name' => 'RIZAL', 'date' => '2026-10-30', 'time' => '16:00:00'],
                ['fingerprint_id' => '30', 'employee_name' => 'RIZAL', 'date' => '2026-10-31', 'time' => '21:00:00'],
            ], (new FingerprintFileParser)->parse($file, 11, 2026));
        } finally {
            if (file_exists($path)) {
                unlink($path);
            }
        }
    }

    public function test_it_parses_machine_attendance_export_with_space_separated_punches(): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Sheet1');
        $sheet->setCellValue('A1', 'Daftar Catatan');
        $sheet->setCellValue('A2', 'Periode: 26/09/2026 ~ 25/10/2026');
        $sheet->fromArray(['No', 'Nama', 'Dept.', 26, 27, 28, 29, 30, 1, 2], null, 'A3');
        $sheet->fromArray(['', '', '', 'Sab', 'Mgg', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum'], null, 'A4');
        $sheet->fromArray([10, 'Reynat', null, '13:40 13:43 22:01 22:02', null, null, null, null, '06:22 06:29 14:35', 0.25625], null, 'A5');
        $temporaryName = tempnam(sys_get_temp_dir(), 'zocco-machine-attendance-');
        unlink($temporaryName);
        $path = $temporaryName.'.xlsx';

        try {
            (new Xlsx($spreadsheet))->save($path);
            $spreadsheet->disconnectWorksheets();
            $file = new UploadedFile($path, 'ELPICO.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

            self::assertSame([
                ['fingerprint_id' => '10', 'employee_name' => 'Reynat', 'date' => '2026-09-26', 'time' => '13:40:00'],
                ['fingerprint_id' => '10', 'employee_name' => 'Reynat', 'date' => '2026-09-26', 'time' => '13:43:00'],
                ['fingerprint_id' => '10', 'employee_name' => 'Reynat', 'date' => '2026-09-26', 'time' => '22:01:00'],
                ['fingerprint_id' => '10', 'employee_name' => 'Reynat', 'date' => '2026-09-26', 'time' => '22:02:00'],
                ['fingerprint_id' => '10', 'employee_name' => 'Reynat', 'date' => '2026-10-01', 'time' => '06:22:00'],
                ['fingerprint_id' => '10', 'employee_name' => 'Reynat', 'date' => '2026-10-01', 'time' => '06:29:00'],
                ['fingerprint_id' => '10', 'employee_name' => 'Reynat', 'date' => '2026-10-01', 'time' => '14:35:00'],
                ['fingerprint_id' => '10', 'employee_name' => 'Reynat', 'date' => '2026-10-02', 'time' => '06:09:00'],
            ], (new FingerprintFileParser)->parse($file, 10, 2026));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_it_rejects_a_malformed_xls_with_a_validation_error(): void
    {
        $file = UploadedFile::fake()->createWithContent('attendance.xls', 'This is not a valid Excel workbook.');

        try {
            (new FingerprintFileParser)->parse($file);
            self::fail('Expected malformed Excel workbook to be rejected.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('file', $exception->errors());
        }
    }

    public function test_it_parses_cashier_and_piket_markers_as_schedule_metadata(): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Shift');
        $sheet->setCellValue('A1', 'Tabel Shift');
        $sheet->setCellValue('A2', 'Tgl:');
        $sheet->setCellValue('B2', '2026/09/01 ~ 09/30');
        $sheet->fromArray(['No', 'Nama', 'Departemen', 1, 2, 3, 4], null, 'A3');
        $sheet->fromArray([22, 'Test Staff', 'Barista', '1K', '2K', '1K_PIKET', 'CUTI'], null, 'A4');
        $temporaryName = tempnam(sys_get_temp_dir(), 'zocco-cashier-shifts-');
        unlink($temporaryName);
        $path = $temporaryName.'.xls';

        try {
            (new Xls($spreadsheet))->save($path);
            $spreadsheet->disconnectWorksheets();
            $file = new UploadedFile($path, 'monthly-shift.xls', 'application/vnd.ms-excel', null, true);

            self::assertSame([
                [
                    'fingerprint_id' => '22',
                    'employee_name' => 'Test Staff',
                    'date' => '2026-09-01',
                    'shift_code' => '1',
                    'cashier_count' => 1,
                    'warehouse_duty' => false,
                ],
                [
                    'fingerprint_id' => '22',
                    'employee_name' => 'Test Staff',
                    'date' => '2026-09-02',
                    'shift_code' => '2',
                    'cashier_count' => 2,
                    'warehouse_duty' => false,
                ],
                [
                    'fingerprint_id' => '22',
                    'employee_name' => 'Test Staff',
                    'date' => '2026-09-03',
                    'shift_code' => '1',
                    'cashier_count' => 1,
                    'warehouse_duty' => true,
                ],
                [
                    'fingerprint_id' => '22',
                    'employee_name' => 'Test Staff',
                    'date' => '2026-09-04',
                    'shift_code' => 'CUTI',
                    'cashier_count' => null,
                    'warehouse_duty' => false,
                ],
            ], (new FingerprintFileParser)->parseShiftSchedules($file));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    private function createSpreadsheetFile(string $writerClass, string $extension): string
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->setTitle('Rekap');
        $spreadsheet->getActiveSheet()->fromArray([
            ['Laporan mesin absensi Zocco'],
            ['Employee ID', 'Date', 'Time'],
            ['FP-9', '2026-11-03', '06:42'],
            ['FP-9', '2026-11-03', '14:32'],
        ]);
        $temporaryName = tempnam(sys_get_temp_dir(), 'zocco-fingerprint-');
        unlink($temporaryName);
        $path = $temporaryName.'.'.$extension;
        (new $writerClass($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return $path;
    }
}
