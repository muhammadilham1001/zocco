<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileOrderHistoryNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_in_mobile_navigation_includes_order_history(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_USER]);
        $response = $this->actingAs($user)->get(route('home'))->assertOk();
        $html = $response->getContent();
        $mobileMenuStart = strpos($html, 'id="mobile-navigation"');
        $mobileMenuEnd = $mobileMenuStart === false
            ? false
            : strpos($html, '</header>', $mobileMenuStart);

        $this->assertNotFalse($mobileMenuStart);
        $this->assertNotFalse($mobileMenuEnd);

        $mobileMenu = substr($html, $mobileMenuStart, $mobileMenuEnd - $mobileMenuStart);
        $this->assertStringContainsString('href="'.route('orders.index').'"', $mobileMenu);
        $this->assertStringContainsString('Riwayat Pesanan', $mobileMenu);
    }
}
