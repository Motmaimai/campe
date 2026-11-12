<?php

declare(strict_types=1);

namespace Tests\Feature\Notification;

use App\Enums\Email\EmailStatus;
use App\Enums\Notification\ActivityEvent;
use App\Enums\Payment\PaymentMethod;
use App\Events\ActivityOccurred;
use App\Exceptions\Domain\InvalidConfiguration;
use App\Jobs\SendTemplatedEmail;
use App\Mail\TemplatedMail;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Services\Notification\EmailRenderer;
use App\Services\Notification\EmailService;
use App\Services\Notification\EmailTemplateService;
use App\Services\Payment\PaymentService;
use App\Services\Reservation\ReservationService;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class EmailSystemTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    public function test_default_vietnamese_templates_exist_for_customer_events(): void
    {
        foreach (['reservation.confirmed', 'order.ready', 'payment.partial', 'account.password_reset', 'reservation.checked_out'] as $key) {
            $this->assertTrue(EmailTemplate::query()->where('key', $key)->where('is_enabled', true)->exists(), $key);
        }
    }

    public function test_confirmed_booking_sends_one_vietnamese_email_with_real_data(): void
    {
        Mail::fake();
        $reservation = $this->book($this->accommodationType(price: '750000.00'), $this->stay(10, 2));

        $log = EmailLog::query()->where('template_key', 'reservation.confirmed')->sole();
        $this->assertSame(EmailStatus::Sent, $log->status);
        $this->assertSame($reservation->guest_email, $log->recipient);
        // Pay-at-branch bookings are confirmed at once: no separate "received" email.
        $this->assertFalse(EmailLog::query()->where('template_key', 'reservation.created')->exists());

        Mail::assertSent(TemplatedMail::class, function (TemplatedMail $mail) use ($reservation) {
            return str_contains($mail->subjectLine, $reservation->code)
                && str_contains($mail->htmlBody, '1.500.000 ₫')
                && str_contains($mail->htmlBody, e($reservation->branch->name))
                && str_contains($mail->textBody, $reservation->code);
        });
    }

    public function test_the_same_event_is_never_emailed_twice(): void
    {
        Mail::fake();
        $reservation = $this->book($this->accommodationType(), $this->stay(10, 1));

        ActivityOccurred::dispatch(ActivityEvent::ReservationConfirmed, $reservation);
        ActivityOccurred::dispatch(ActivityEvent::ReservationConfirmed, $reservation);

        $this->assertSame(1, EmailLog::query()->where('template_key', 'reservation.confirmed')->count());
        Mail::assertSentCount(1);
    }

    public function test_disabled_template_is_logged_as_skipped(): void
    {
        Mail::fake();
        EmailTemplate::query()->where('key', 'reservation.confirmed')->update(['is_enabled' => false]);

        $this->book($this->accommodationType(), $this->stay(10, 1));

        $this->assertSame(EmailStatus::Skipped, EmailLog::query()->where('template_key', 'reservation.confirmed')->sole()->status);
        Mail::assertNothingSent();
    }

    public function test_variables_are_escaped_and_templates_cannot_run_code(): void
    {
        Mail::fake();
        $super = User::factory()->superAdmin()->create();
        $template = EmailTemplate::query()->where('key', 'reservation.confirmed')->firstOrFail();

        app(EmailTemplateService::class)->save($super, $template, [
            'name' => $template->name,
            'subject' => 'Xin chào {{customer_name}}',
            'html' => '<p onclick="steal()">Chào {{customer_name}} @php echo 1; @endphp {{ $secret }}</p><script>alert(1)</script><a class="button" href="javascript:alert(1)">x</a>',
            'is_enabled' => true,
        ]);

        $rendered = app(EmailRenderer::class)->render($template->fresh(), ['customer_name' => '<img src=x onerror=alert(1)>']);

        $this->assertStringNotContainsString('<script>', $rendered['html']);
        $this->assertStringNotContainsString('onclick', $rendered['html']);
        $this->assertStringNotContainsString('javascript:', $rendered['html']);
        $this->assertStringNotContainsString('<img src=x', $rendered['html']);
        $this->assertStringContainsString('&lt;img src=x', $rendered['html']);
        $this->assertStringContainsString('&#64;php echo 1; &#64;endphp', $rendered['html']); // shown as text, never executed
        $this->assertStringNotContainsString('<img', $rendered['subject']); // tags stripped from the subject line
    }

    public function test_unknown_variables_are_rejected_when_saving(): void
    {
        $this->expectException(InvalidConfiguration::class);
        app(EmailTemplateService::class)->save(User::factory()->superAdmin()->create(), EmailTemplate::query()->firstOrFail(), [
            'name' => 'x', 'subject' => '{{password}}', 'html' => '<p>x</p>', 'is_enabled' => true,
        ]);
    }

    public function test_failed_delivery_is_recorded_and_can_be_retried(): void
    {
        Queue::fake();
        $reservation = $this->book($this->accommodationType(), $this->stay(10, 1));
        $log = EmailLog::query()->where('template_key', 'reservation.confirmed')->sole();
        $this->assertSame(EmailStatus::Queued, $log->status);

        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));
        try {
            (new SendTemplatedEmail($log->id))->handle(app(EmailService::class));
            $this->fail('Transport errors must reach the queue so it retries.');
        } catch (\RuntimeException) {
        }
        (new SendTemplatedEmail($log->id))->failed(new \RuntimeException('SMTP down')); // after the last try
        $this->assertSame(EmailStatus::Failed, $log->fresh()->status);
        $this->assertSame(1, $log->fresh()->attempts);
        $this->assertStringContainsString('SMTP down', (string) $log->fresh()->error);

        try {
            app(EmailService::class)->retry(User::factory()->staff($reservation->branch)->create(), $log->fresh());
            $this->fail('Staff cannot retry emails.');
        } catch (AuthorizationException) {
        }

        app(EmailService::class)->retry(User::factory()->branchAdmin($reservation->branch)->create(), $log->fresh());
        $this->assertSame(EmailStatus::Queued, $log->fresh()->status);
        Queue::assertPushed(SendTemplatedEmail::class, fn ($job) => $job->logId === $log->id);
    }

    public function test_partial_payment_and_checkout_emails_attach_the_invoice(): void
    {
        Mail::fake();
        $branch = $this->branch();
        $reservation = $this->book($this->accommodationType($branch), $this->stay(0, 1));
        app(ReservationService::class)->checkIn(User::factory()->staff($branch)->create(), $reservation);
        $admin = User::factory()->branchAdmin($branch)->create();

        app(PaymentService::class)->recordDeskPayment($admin, $reservation->fresh(), Money::of('400000'), PaymentMethod::PayAtBranch);
        $this->assertTrue(EmailLog::query()->where('template_key', 'payment.partial')->exists());

        app(PaymentService::class)->recordDeskPayment($admin, $reservation->fresh(), Money::of('600000'), PaymentMethod::PayAtBranch);
        app(ReservationService::class)->checkOut($admin, $reservation->fresh());

        Mail::assertSent(TemplatedMail::class, fn (TemplatedMail $mail) => str_contains($mail->subjectLine, 'Hoàn tất trả phòng')
            && count($mail->pdfs) === 1 && str_starts_with($mail->pdfs[0]['data'], '%PDF'));
    }

    public function test_password_reset_uses_the_template_and_never_stores_the_link(): void
    {
        Mail::fake();
        $user = User::factory()->create();

        Password::sendResetLink(['email' => $user->email]);

        Mail::assertSent(TemplatedMail::class, fn (TemplatedMail $mail) => str_contains($mail->htmlBody, '/reset-password/') && $mail->subjectLine === 'Đặt lại mật khẩu tài khoản Campe');
        $log = EmailLog::query()->where('template_key', 'account.password_reset')->sole();
        $this->assertSame(EmailStatus::Sent, $log->status);
        $this->assertStringNotContainsString('reset-password', (string) json_encode($log->toArray()));
    }

    public function test_registration_sends_the_welcome_email(): void
    {
        Mail::fake();
        $this->post(route('register'), [
            'name' => 'Trần Minh', 'email' => 'minh@example.com', 'phone' => '0912345678',
            'password' => 'a-strong-passw0rd!', 'password_confirmation' => 'a-strong-passw0rd!',
        ])->assertRedirect();

        $this->assertTrue(EmailLog::query()->where('template_key', 'account.welcome')->where('recipient', 'minh@example.com')->exists());
    }

    public function test_reminders_run_once_per_stay(): void
    {
        Mail::fake();
        $reservation = $this->book($this->accommodationType(), $this->stay(1, 2));

        $this->artisan('campe:stay-reminders')->assertSuccessful();
        $this->artisan('campe:stay-reminders')->assertSuccessful();

        $this->assertSame(1, EmailLog::query()->where('template_key', 'reservation.checkin_reminder')->where('subject_id', $reservation->id)->count());
    }

    public function test_admin_pages_render_for_super_admin_only(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create())->get('/admin/email-templates')->assertOk()->assertSee('Mẫu email');
        $this->actingAs(User::factory()->branchAdmin($this->branch())->create())->get('/admin/email-templates')->assertForbidden();
    }
}
