<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Models\EmailTemplate;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Renders an admin-edited template. Templates are data, never code:
 * `{{name}}` placeholders are replaced by plain string substitution (no Blade,
 * no PHP), template HTML is sanitized (no scripts, event handlers or
 * javascript: links), variable values are HTML-escaped, and only the
 * system-built summary blocks are inserted as HTML.
 */
final class EmailRenderer
{
    public const BLOCKS = ['reservation_summary', 'order_summary', 'payment_summary', 'stay_closeout_summary'];

    /** Documented variables for the admin help text. */
    public const VARIABLES = [
        'customer_name', 'customer_email', 'customer_phone', 'reservation_code', 'reservation_date',
        'checkin_date', 'checkout_date', 'checkin_time', 'checkout_time', 'nights', 'guests',
        'branch_name', 'branch_phone', 'room_name', 'order_code', 'total_amount', 'paid_amount',
        'remaining_amount', 'payment_amount', 'payment_reference', 'payment_method', 'refund_amount',
        'payable_label', 'cancellation_reason', 'order_pickup_note', 'invoice_url', 'payment_qr_url',
        'reservation_url', 'checkin_url', 'order_url', 'review_url', 'reset_url', 'reset_expires_minutes',
        'app_url', 'hotline',
    ];

    /**
     * @param  array<string, string>  $variables
     * @param  array<string, string>  $blocks  trusted HTML built by ActivityContext
     * @return array{subject: string, html: string, text: string}
     */
    public function render(EmailTemplate $template, array $variables, array $blocks = []): array
    {
        $subject = $this->replace($template->subject, $variables, [], escape: false);
        $subject = trim(preg_replace('/\s+/', ' ', strip_tags($subject)) ?? '');

        $body = $this->replace($this->sanitize($template->html), $variables, $blocks, escape: true);
        $body = $this->styleButtons($body);

        $html = view('emails.layout', [
            'subject' => $subject,
            'body' => $body,
            'hotline' => $variables['hotline'] ?? '',
            'appUrl' => $variables['app_url'] ?? url('/'),
        ])->render();

        $text = filled($template->text)
            ? $this->replace((string) $template->text, $variables, [], escape: false)
            : $this->toText($body);

        return ['subject' => $subject, 'html' => $html, 'text' => $text];
    }

    public function sanitize(string $html): string
    {
        $config = (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->allowAttribute('class', '*')
            ->allowAttribute('style', ['p', 'span', 'div', 'td', 'th', 'table', 'h1', 'h2', 'h3', 'a', 'strong'])
            ->allowLinkSchemes(['https', 'http', 'mailto', 'tel'])
            ->allowRelativeLinks()
            ->withMaxInputLength(100_000);

        // Placeholders inside href survive sanitizing; they are filled in afterwards.
        return (new HtmlSanitizer($config))->sanitize($html);
    }

    /**
     * @param  array<string, string>  $variables
     * @param  array<string, string>  $blocks
     */
    private function replace(string $content, array $variables, array $blocks, bool $escape): string
    {
        return (string) preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', function (array $m) use ($variables, $blocks, $escape): string {
            $name = $m[1];

            if (in_array($name, self::BLOCKS, true)) {
                return $escape ? ($blocks[$name] ?? '') : '';
            }

            $value = $variables[$name] ?? '';

            return $escape ? e($value) : $value;
        }, $content);
    }

    private function styleButtons(string $html): string
    {
        $style = 'display:inline-block;background:#c8793f;color:#ffffff;text-decoration:none;font-weight:600;padding:12px 22px;border-radius:999px;font-size:15px';

        return (string) preg_replace('/<a([^>]*?)class="button"([^>]*)>/i', '<a$1class="button" style="'.$style.'"$2>', $html);
    }

    private function toText(string $html): string
    {
        $html = (string) preg_replace('/<a [^>]*href="([^"]+)"[^>]*>(.*?)<\/a>/i', '$2: $1', $html);
        $html = (string) preg_replace('/<\/(p|tr|h\d|div)>/i', "\n", $html);
        $html = (string) preg_replace('/<\/td>/i', '  ', $html);

        return trim((string) preg_replace("/\n{3,}/", "\n\n", html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
