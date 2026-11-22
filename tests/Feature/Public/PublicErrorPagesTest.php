<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class PublicErrorPagesTest extends TestCase
{
    public function test_missing_html_page_has_vietnamese_navigation_and_preserves_404(): void
    {
        $this->get('/che-do-thu-trang-khong-ton-tai')->assertNotFound()
            ->assertSeeText('Không tìm thấy trang')
            ->assertSee('href="'.url('/').'"', false)
            ->assertSee('href="'.url('/diem-den').'"', false)
            ->assertSee('name="robots" content="noindex, nofollow"', false);

        $this->getJson('/che-do-thu-trang-khong-ton-tai')->assertNotFound()->assertJsonStructure(['message']);
    }

    public function test_error_pages_keep_status_and_headers_without_exposing_exception_messages(): void
    {
        config(['app.debug' => false]);

        foreach ([419 => 'Phiên làm việc đã hết hạn', 429 => 'Bạn đã gửi quá nhiều yêu cầu', 500 => 'Campe đang gặp sự cố', 503 => 'Campe đang tạm bảo trì'] as $code => $title) {
            $path = '/kiem-thu-loi-'.$code;
            Route::get($path, static fn () => abort($code, 'private exception detail', ['Retry-After' => '60']));

            $this->get($path)->assertStatus($code)->assertHeader('Retry-After', '60')
                ->assertSeeText($title)->assertDontSee('private exception detail');
        }
    }
}
