<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Enums\Email\EmailGroup;
use App\Enums\Notification\ActivityEvent;
use App\Enums\User\Permission;
use App\Exceptions\Domain\InvalidConfiguration;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;

/** Admin edits of email templates (validated and audit-logged). */
final class EmailTemplateService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly EmailRenderer $renderer,
    ) {}

    /** @param array{key?: string, name: string, group?: string, subject: string, html: string, text?: ?string, is_enabled: bool} $data */
    public function save(User $actor, ?EmailTemplate $template, array $data): EmailTemplate
    {
        if (! $actor->hasPermission(Permission::SettingsManage)) {
            throw new AuthorizationException('Chỉ Quản trị hệ thống mới chỉnh sửa mẫu email.');
        }

        $unknown = $this->unknownVariables($data['subject'].' '.$data['html'].' '.($data['text'] ?? ''));
        if ($unknown !== []) {
            throw new InvalidConfiguration('Biến không hỗ trợ: {{'.implode('}}, {{', $unknown).'}}');
        }

        if ($template === null) {
            $event = ActivityEvent::tryFrom((string) ($data['key'] ?? ''));
            if ($event === null || EmailTemplate::query()->where('key', $event->value)->exists()) {
                throw new InvalidConfiguration('Hãy chọn một sự kiện chưa có mẫu email.');
            }
            $template = new EmailTemplate;
            $template->forceFill(['key' => $event->value, 'group' => EmailGroup::tryFrom((string) ($data['group'] ?? '')) ?? EmailGroup::Care]);
        }

        $template->forceFill([
            'name' => trim($data['name']),
            'subject' => trim($data['subject']),
            'html' => $this->renderer->sanitize($data['html']),
            'text' => filled($data['text'] ?? null) ? (string) $data['text'] : null,
            'is_enabled' => (bool) $data['is_enabled'],
            'updated_by' => $actor->id,
        ])->save();

        $this->audit->log('email_template.saved', null, ['key' => $template->key, 'enabled' => $template->is_enabled], $actor);

        return $template;
    }

    /** @return list<string> */
    public function unknownVariables(string $content): array
    {
        preg_match_all('/\{\{\s*([a-z_]+)\s*\}\}/', $content, $m);
        $known = [...EmailRenderer::VARIABLES, ...EmailRenderer::BLOCKS, 'brand_name'];

        return array_values(array_unique(array_diff($m[1], $known)));
    }
}
