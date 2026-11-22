<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Enums\Email\EmailStatus;
use App\Enums\Notification\ActivityEvent;
use App\Enums\User\Permission;
use App\Events\ActivityOccurred;
use App\Jobs\SendTemplatedEmail;
use App\Mail\TemplatedMail;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Invoice\InvoicePdf;
use App\Services\Invoice\InvoiceService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Mail;

/**
 * Customer emails driven by editable templates. Every delivery is an
 * email_logs row created before queuing (unique dedupe key → never sent
 * twice for the same event), rendered when the job runs, retried with
 * back-off and retryable from the admin.
 */
final class EmailService
{
    /** Events that attach the current invoice PDF. */
    private const WITH_INVOICE = [ActivityEvent::CheckedOut, ActivityEvent::OrderCompleted, ActivityEvent::InvoiceIssued];

    public function __construct(
        private readonly ActivityContext $context,
        private readonly EmailRenderer $renderer,
        private readonly StayCloseoutEmail $stayCloseout,
    ) {}

    public function queueFor(ActivityOccurred $activity): ?EmailLog
    {
        // A booking confirmed at once (pay at the branch) gets the confirmation only.
        if ($activity->event === ActivityEvent::ReservationCreated && ($activity->context['status'] ?? null) !== 'pending_payment') {
            return null;
        }

        return $this->queue($activity->event->value, $activity->subject, $activity->dedupeKey(), $activity->context);
    }

    /** @param array<string, mixed> $context */
    public function queue(string $templateKey, Model $subject, ?string $dedupeKey, array $context = []): ?EmailLog
    {
        $template = EmailTemplate::query()->where('key', $templateKey)->first();
        $recipient = $this->context->recipient($subject);

        if ($template === null || blank($recipient['email'])) {
            return null;
        }

        try {
            $log = new EmailLog;
            $log->forceFill([
                'template_key' => $templateKey,
                'dedupe_key' => $dedupeKey,
                'recipient' => $recipient['email'],
                'user_id' => $recipient['user_id'],
                'branch_id' => $recipient['branch_id'],
                'subject_type' => $subject->getMorphClass(),
                'subject_id' => $subject->getKey(),
                'status' => $template->is_enabled ? EmailStatus::Queued : EmailStatus::Skipped,
                'error' => $template->is_enabled ? null : 'Mẫu email đang tắt.',
                'context' => array_intersect_key($context, array_flip(['amount', 'remaining'])),
            ])->save();
        } catch (UniqueConstraintViolationException) {
            return null; // already queued/sent for this occurrence
        }

        if ($log->status === EmailStatus::Queued) {
            SendTemplatedEmail::dispatch($log->id)->afterCommit();
        }

        return $log;
    }

    /**
     * Send immediately without storing the variables — for secrets such as a
     * password-reset link, which must never sit in email_logs or the queue.
     *
     * @param  array<string, string>  $secretVariables
     */
    public function sendNow(string $templateKey, User $user, array $secretVariables): ?EmailLog
    {
        $template = EmailTemplate::query()->where('key', $templateKey)->first();

        if ($template === null || ! $template->is_enabled) {
            return null;
        }

        $rendered = $this->renderer->render($template, [...$this->context->variables($user), ...$secretVariables]);
        $log = new EmailLog;
        $log->forceFill([
            'template_key' => $templateKey,
            'recipient' => $user->email,
            'user_id' => $user->id,
            'subject_type' => $user->getMorphClass(),
            'subject_id' => $user->id,
            'subject_line' => mb_substr($rendered['subject'], 0, 200),
            'status' => EmailStatus::Queued,
            'attempts' => 1,
        ])->save();

        try {
            Mail::to($user->email)->send(new TemplatedMail($rendered['subject'], $rendered['html'], $rendered['text']));
            $log->forceFill(['status' => EmailStatus::Sent, 'sent_at' => now()])->save();
        } catch (\Throwable $e) {
            $this->markFailed($log, $e->getMessage());
        }

        return $log;
    }

    /** Called by the job. Throws on transport failure so the queue retries. */
    public function deliver(EmailLog $log): void
    {
        $template = EmailTemplate::query()->where('key', $log->template_key)->firstOrFail();
        $subject = $log->subject;
        $blocks = $subject === null ? $this->sampleBlocks($template) : $this->context->blocks($subject);
        if ($subject instanceof Reservation && $log->template_key === ActivityEvent::StayThankYou->value) {
            $blocks['stay_closeout_summary'] = $this->stayCloseout->render($subject);
        }

        $rendered = $subject !== null
            ? $this->renderer->render($template, $this->context->variables($subject, (array) $log->context), $blocks)
            : $this->renderer->render($template, $this->sampleVariables(), $blocks);

        $pdfs = [];
        if ($subject !== null && in_array(ActivityEvent::tryFrom($log->template_key), self::WITH_INVOICE, true)) {
            $payable = $subject instanceof Payment ? $subject->payable : $subject;
            if ($payable instanceof Reservation || $payable instanceof Order) {
                $invoice = app(InvoiceService::class)->current($payable);
                $pdfs[] = ['data' => app(InvoicePdf::class)->render($invoice), 'name' => InvoicePdf::filename($invoice)];
            }
        }

        $log->forceFill(['attempts' => $log->attempts + 1, 'subject_line' => mb_substr($rendered['subject'], 0, 200)])->save();

        Mail::to($log->recipient)->send(new TemplatedMail($rendered['subject'], $rendered['html'], $rendered['text'], $pdfs));

        $log->forceFill(['status' => EmailStatus::Sent, 'sent_at' => now(), 'error' => null])->save();
    }

    public function markFailed(EmailLog $log, string $error): void
    {
        $log->forceFill(['status' => EmailStatus::Failed, 'error' => mb_substr($error, 0, 2000)])->save();
    }

    /** Re-queue a failed or skipped delivery (admin). */
    public function retry(User $actor, EmailLog $log): EmailLog
    {
        $this->authorizeLog($actor, $log);

        if ($log->status === EmailStatus::Sent || $log->template_key === ActivityEvent::AccountPasswordReset->value) {
            return $log; // reset links are never re-sent from the log; the user requests a new one
        }

        $log->forceFill(['status' => EmailStatus::Queued, 'error' => null])->save();
        SendTemplatedEmail::dispatch($log->id);

        return $log;
    }

    /** Send a template with sample data to an address (admin "Gửi thử"). */
    public function sendTest(User $actor, EmailTemplate $template, string $to): EmailLog
    {
        if (! $actor->hasPermission(Permission::SettingsManage)) {
            throw new AuthorizationException('Chỉ Quản trị hệ thống mới gửi thử email.');
        }

        $log = new EmailLog;
        $log->forceFill([
            'template_key' => $template->key,
            'recipient' => $to,
            'user_id' => $actor->id,
            'status' => EmailStatus::Queued,
            'is_test' => true,
        ])->save();

        SendTemplatedEmail::dispatch($log->id);

        return $log;
    }

    /** @return array{subject: string, html: string, text: string} */
    public function preview(EmailTemplate $template): array
    {
        return $this->renderer->render($template, $this->sampleVariables(), $this->sampleBlocks($template));
    }

    /** @return array<string, string> */
    public function sampleVariables(): array
    {
        return [
            'customer_name' => 'Nguyễn Văn An', 'customer_email' => 'khach@example.com', 'customer_phone' => '0912 345 678',
            'reservation_code' => 'R7AQU7KM', 'reservation_date' => '12/11/2026', 'checkin_date' => '15/11/2026', 'checkout_date' => '17/11/2026',
            'checkin_time' => '14:00', 'checkout_time' => '12:00', 'nights' => '2', 'guests' => '2',
            'branch_name' => 'Campe Đà Lạt Pine Hill', 'branch_phone' => '1900 0000', 'room_name' => 'Lều chuông glamping (Lều A3)',
            'order_code' => 'D76E76G8', 'total_amount' => '2.700.000 ₫', 'paid_amount' => '1.000.000 ₫', 'remaining_amount' => '1.700.000 ₫',
            'payment_amount' => '1.000.000 ₫', 'payment_reference' => 'CPAYXXXXXXXXXX', 'payment_method' => 'Quét mã VietQR', 'refund_amount' => '500.000 ₫',
            'payable_label' => 'đặt chỗ R7AQU7KM', 'cancellation_reason' => 'Lý do: khách đổi lịch.', 'order_pickup_note' => 'mời bạn ghé quầy nhận món',
            'invoice_url' => url('/invoices/stay/R7AQU7KM'), 'payment_qr_url' => url('/reservations/R7AQU7KM'), 'reservation_url' => url('/reservations/R7AQU7KM'),
            'checkin_url' => url('/reservations/R7AQU7KM/check-in'), 'order_url' => url('/orders/D76E76G8'), 'review_url' => url('/reservations/R7AQU7KM'),
            'reset_url' => url('/reset-password/example'), 'reset_expires_minutes' => '60', 'app_url' => url('/'), 'hotline' => (string) config('campe.brand.hotline'),
        ];
    }

    /** @return array<string, string> */
    private function sampleBlocks(EmailTemplate $template): array
    {
        $row = fn (string $l, string $v) => '<tr><td style="padding:10px 14px;color:#5b6b62;font-size:14px;border-bottom:1px solid #eef2ef">'.$l.'</td><td align="right" style="padding:10px 14px;font-weight:600;font-size:14px;border-bottom:1px solid #eef2ef">'.$v.'</td></tr>';
        $table = fn (string $rows) => '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:16px 0;border:1px solid #e1e8e3;border-radius:10px">'.$rows.'</table>';

        return [
            'stay_closeout_summary' => $template->key === ActivityEvent::StayThankYou->value ? $this->stayCloseout->preview() : '',
            'reservation_summary' => $table($row('Mã đặt chỗ', 'R7AQU7KM').$row('Nhận phòng', '15/11/2026 từ 14:00').$row('Trả phòng', '17/11/2026 trước 12:00').$row('Tổng tiền', '2.700.000 ₫')),
            'order_summary' => $table($row('2× Cà phê sữa đá (Vừa)', '70.000 ₫').$row('Tổng cộng', '70.000 ₫')),
            'payment_summary' => $table($row('Tổng tiền', '2.700.000 ₫').$row('Đã thanh toán', '1.000.000 ₫').$row('Còn phải thanh toán', '1.700.000 ₫')),
        ];
    }

    private function authorizeLog(User $actor, EmailLog $log): void
    {
        $allowed = $actor->hasPermission(Permission::SettingsManage)
            || ($log->branch_id !== null && $actor->hasPermission(Permission::ReservationsManage) && $actor->canAccessBranch($log->branch_id));

        if (! $allowed) {
            throw new AuthorizationException('Bạn không có quyền gửi lại email này.');
        }
    }
}
