<?php

namespace Tests\Feature;

use App\Mail\SendOtpMail;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AuthOtpDeliveryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('users');
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('user');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function test_registration_does_not_expose_otp_when_email_delivery_fails(): void
    {
        Mail::shouldReceive('to')->once()->with('new-customer@example.test')->andThrow(new \RuntimeException('SMTP unavailable'));

        $response = $this->from(route('register'))->post(route('register.post'), [
            'name' => 'New Customer',
            'email' => 'new-customer@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertRedirect(route('register'))
            ->assertSessionHasErrors('email')
            ->assertSessionMissing('register_data')
            ->assertSessionMissing('fallback_otp');
        $this->assertDatabaseMissing('users', ['email' => 'new-customer@example.test']);
    }

    public function test_password_reset_does_not_expose_otp_when_email_delivery_fails(): void
    {
        User::create([
            'name' => 'Existing Customer',
            'email' => 'existing-customer@example.test',
            'password' => 'password123',
        ]);
        Mail::shouldReceive('to')->once()->with('existing-customer@example.test')->andThrow(new \RuntimeException('SMTP unavailable'));

        $response = $this->from(route('password.request'))->post(route('password.email'), [
            'email' => 'existing-customer@example.test',
        ]);

        $response->assertRedirect(route('password.request'))
            ->assertSessionHasErrors('email')
            ->assertSessionMissing('reset_password_data')
            ->assertSessionMissing('fallback_otp')
            ->assertSessionMissing('otp_verified');
    }

    public function test_registration_and_password_reset_send_their_otp_mails(): void
    {
        Mail::fake();

        $this->post(route('register.post'), [
            'name' => 'New Customer',
            'email' => 'new-customer@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('register.verify.show'));

        Mail::assertSent(SendOtpMail::class, fn (SendOtpMail $mail): bool =>
            $mail->purpose === 'registration'
            && $mail->hasTo('new-customer@example.test')
            && str_contains($mail->render(), 'Verifikasi akun Anda')
        );

        User::create([
            'name' => 'Existing Customer',
            'email' => 'existing-customer@example.test',
            'password' => 'password123',
        ]);

        $this->post(route('password.email'), [
            'email' => 'existing-customer@example.test',
        ])->assertRedirect(route('password.verify.show'));

        Mail::assertSent(SendOtpMail::class, fn (SendOtpMail $mail): bool =>
            $mail->purpose === 'password_reset' && $mail->hasTo('existing-customer@example.test')
        );
    }
}
