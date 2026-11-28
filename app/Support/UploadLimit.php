<?php

namespace App\Support;

/**
 * Size limit for attached files in the expense / claim screens (2026-11-28).
 * Like the employee and employer document slots, the program itself does not
 * hold files back: the limit is the SERVER's (upload_max_filesize /
 * post_max_size — public/.htaccess on the web server, php.ini on a computer
 * running `php artisan serve`). 1 GB here only stops absurd files.
 * The browser checks the server limit before sending (upload-size-guard.js),
 * and the attach boxes send one file per request.
 */
class UploadLimit
{
    public const KB = 1048576; // 1 GB — the server's own limit applies first

    public static function rule(string $mimes = 'jpg,jpeg,png,webp,gif,pdf'): string
    {
        return 'file|mimes:' . $mimes . '|max:' . self::KB;
    }
}
