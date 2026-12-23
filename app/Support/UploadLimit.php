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

    /**
     * A picture must really be one (2026-12-23): an empty picture (a screen clip pasted
     * with Ctrl+V before Windows had it ready) or a broken / half one is refused with
     * a clear message — never saved as a slip or receipt nobody can open.
     * Use next to rule(): ['file', ..., UploadLimit::readable()].
     */
    public static function readable(): \Closure
    {
        return function (string $attribute, $file, \Closure $fail) {
            if (! $file instanceof \Illuminate\Http\UploadedFile || ! $file->isValid()) {
                return;
            }
            $name = $file->getClientOriginalName();
            $looksImage = str_starts_with((string) $file->getClientMimeType(), 'image/')
                || preg_match('/\.(png|jpe?g|webp|gif)$/i', $name);
            if (! $looksImage) {
                return;
            }
            $path = $file->getRealPath();
            $ok = $file->getSize() > 0 && $path && @getimagesize($path) !== false;
            // decode it whole (not only its header) when GD can and it is not huge
            if ($ok && function_exists('imagecreatefromstring') && $file->getSize() <= 30 * 1048576) {
                $im = @imagecreatefromstring((string) file_get_contents($path));
                $ok = $im !== false;
                if ($im !== false) {
                    imagedestroy($im);
                }
            }
            if (! $ok) {
                \Illuminate\Support\Facades\Log::info('Upload refused: unreadable picture', ['name' => $name, 'size' => $file->getSize(),
                    'client_mime' => $file->getClientMimeType(), 'mime' => $file->getMimeType(), 'user' => auth()->id()]);
                $fail(__('":name" is empty or not a readable picture — paste it again (wait a moment after cropping) or attach the file.', ['name' => $name]));
            }
        };
    }

    /** The same message for a file that is not a picture / PDF, readable for the staff. */
    public static function messages(string $attribute): array
    {
        return [
            $attribute.'.mimes' => __('This file is not a picture (JPG / PNG / WEBP / GIF) or a PDF — or it is empty. Paste it again or attach the file.'),
        ];
    }
}
