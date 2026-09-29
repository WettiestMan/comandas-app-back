<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\QueuedResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Queue;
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
}
