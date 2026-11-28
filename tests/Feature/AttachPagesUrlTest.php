<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * Page pictures of an attached file must point at this site. With APP_URL
 * ending in "/", Storage::url() gave "https://site//storage/…" and the strip
 * got "//storage/…", which the browser reads as a host named "storage" — the
 * employee preview then showed no pages and the viewer failed (2026-11-28).
 */
class AttachPagesUrlTest extends TestCase
{
    public function test_double_slash_is_kept_on_this_site(): void
    {
        $html = Blade::render('<x-att-pages :url="$u" name="Visa" />', ['u' => 'https://proworkerlabour-office.com//storage/employee_files/7402/visa.pdf']);

        $this->assertStringContainsString('data-att-pages="/storage/employee_files/7402/visa.pdf"', $html);
        $this->assertStringContainsString('data-att-kind="pdf"', $html);
    }

    public function test_query_string_is_kept(): void
    {
        $html = Blade::render('<x-att-pages :url="$u" />', ['u' => 'http://localhost/files/12?v=3']);

        $this->assertStringContainsString('data-att-pages="/files/12?v=3"', $html);
    }

    public function test_public_disk_url_has_no_double_slash_when_app_url_ends_with_slash(): void
    {
        putenv('APP_URL=https://example.test/');
        $_ENV['APP_URL'] = $_SERVER['APP_URL'] = 'https://example.test/';
        try {
            $config = require base_path('config/filesystems.php');
            $this->assertSame('https://example.test/storage', $config['disks']['public']['url']);
        } finally {
            putenv('APP_URL=' . config('app.url'));
            $_ENV['APP_URL'] = $_SERVER['APP_URL'] = config('app.url');
        }
    }
}
