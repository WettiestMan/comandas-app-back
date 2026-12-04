<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\QueuedResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoApiTransport;
use Tests\TestCase;

class ForgotPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_queues_the_reset_notification(): void
    {
        $user = User::factory()->create();
        Queue::fake();

        $response = $this->postJson('/api/auth/forgot-password', [
            'email' => $user->email,
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('status', 'success');

        Queue::assertPushed(SendQueuedNotifications::class, function ($job): bool {
            return $job->notification instanceof QueuedResetPassword;
        });
    }

    public function test_password_reset_notification_uses_the_brevo_mailer(): void
    {
        $notification = new QueuedResetPassword('reset-token');
        $message = $notification->toMail(User::factory()->make());

        $this->assertSame('brevo', $message->mailer);
    }

    public function test_brevo_mailer_creates_a_brevo_api_transport(): void
    {
        config(['services.brevo.key' => 'test-api-key']);

        $transport = app('mail.manager')->mailer('brevo')->getSymfonyTransport();

        $this->assertInstanceOf(BrevoApiTransport::class, $transport);
    }
}
