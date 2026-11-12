<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\EmailTemplate;
use App\Support\Email\DefaultEmailTemplates;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

/** Adds missing default templates; never overwrites templates edited in the admin. */
#[AsCommand(name: 'campe:email-templates:sync', description: 'Create default email templates that do not exist yet')]
final class SyncEmailTemplates extends Command
{
    public function handle(): int
    {
        $created = 0;

        foreach (DefaultEmailTemplates::all() as $default) {
            if (EmailTemplate::query()->where('key', $default['key'])->exists()) {
                continue;
            }

            $template = new EmailTemplate;
            $template->forceFill([...$default, 'is_enabled' => true])->save();
            $created++;
        }

        $this->info("{$created} template(s) created.");

        return self::SUCCESS;
    }
}
