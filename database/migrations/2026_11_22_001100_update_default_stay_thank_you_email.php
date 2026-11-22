<?php

declare(strict_types=1);

use App\Support\Email\DefaultEmailTemplates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const OLD_HTML = '<p>Xin chào {{customer_name}},</p><p>Cảm ơn bạn đã lưu trú tại {{branch_name}}. Chúng tôi rất mong nghe cảm nhận của bạn để phục vụ tốt hơn.</p><p><a class="button" href="{{review_url}}">Viết đánh giá</a></p>';

    public function up(): void
    {
        $this->replace(self::OLD_HTML, DefaultEmailTemplates::STAY_THANK_YOU_HTML);
    }

    public function down(): void
    {
        $this->replace(DefaultEmailTemplates::STAY_THANK_YOU_HTML, self::OLD_HTML);
    }

    private function replace(string $from, string $to): void
    {
        DB::table('email_templates')
            ->where('key', 'reservation.thank_you')
            ->where('html', $from)
            ->update(['html' => $to, 'updated_at' => now()]);
    }
};
