<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class ValidationLocalizationTest extends TestCase
{
    public function test_manual_overtime_validation_errors_are_in_indonesian(): void
    {
        $validator = Validator::make(
            ['overtime_manual' => 1],
            ['overtime_hours' => 'required_if:overtime_manual,1|nullable|numeric|min:0'],
        );

        $this->assertSame(
            ['Kolom jam lembur wajib diisi jika mode perhitungan lembur bernilai 1.'],
            $validator->errors()->all(),
        );
    }
}
