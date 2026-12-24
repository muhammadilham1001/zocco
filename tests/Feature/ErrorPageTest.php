<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ErrorPageTest extends TestCase
{
    public function test_unhandled_server_errors_use_a_safe_page_even_when_debug_is_enabled(): void
    {
        config(['app.debug' => true]);
        Route::get('/__test/server-error', function () {
            throw new RuntimeException('sensitive internal details');
        });

        $this->get('/__test/server-error')
            ->assertStatus(500)
            ->assertSee('Mesin Sedang Bermasalah')
            ->assertDontSee('sensitive internal details')
            ->assertDontSee('Exception trace');
    }

    public function test_missing_pages_use_the_custom_not_found_page(): void
    {
        $this->get('/__test/missing-page')
            ->assertNotFound()
            ->assertSee('Cangkir Kosong!');
    }

    public function test_unhandled_json_errors_do_not_expose_exception_details(): void
    {
        Route::get('/__test/api-error', function () {
            throw new RuntimeException('sensitive internal details');
        });

        $this->getJson('/__test/api-error')
            ->assertStatus(500)
            ->assertJsonPath('message', 'Permintaan tidak dapat diproses. Silakan coba kembali.')
            ->assertDontSee('sensitive internal details');
    }
}
