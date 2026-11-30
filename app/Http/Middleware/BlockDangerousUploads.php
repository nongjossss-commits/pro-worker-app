<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * One guard for every upload of the app (security audit 2026-12-01). Many places save
 * files to the PUBLIC disk (/storage/...) under the name / extension the uploader sent
 * — a ".php" file there can be run by the web server (taking the whole server), and an
 * ".html" / ".svg" file runs scripts in the app's own address (stealing a signed-in
 * user's rights). Any file whose name OR real content is one of those kinds is refused
 * before any controller sees it — whatever the page, old or new.
 *
 * SVG stays allowed only where a Super Admin uploads the brand logo.
 */
class BlockDangerousUploads
{
    /** never: server-side scripts, executables, server config */
    private const ALWAYS = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phar', 'phps', 'pgif', 'inc',
        'cgi', 'pl', 'py', 'rb', 'sh', 'bash', 'asp', 'aspx', 'jsp', 'jspx', 'cfm',
        'exe', 'dll', 'bat', 'cmd', 'com', 'msi', 'scr', 'vbs', 'ps1', 'jar',
        'htaccess', 'htpasswd', 'user.ini', 'ini', 'config',
    ];

    /** run scripts in a browser when opened from /storage */
    private const BROWSER = ['html', 'htm', 'xhtml', 'shtml', 'xht', 'mht', 'mhtml', 'js', 'mjs', 'svg', 'svgz', 'xml', 'xsl', 'swf', 'hta'];

    public function handle(Request $request, Closure $next): Response
    {
        $files = $request->allFiles();
        if (! $files) {
            return $next($request);
        }
        $svgOk = $request->routeIs('super-admin.*');
        foreach ($this->flatten($files) as $file) {
            if ($why = $this->refuse($file, $svgOk)) {
                $message = __('This file type is not allowed: :name', ['name' => $file->getClientOriginalName()]);
                logger()->warning('Blocked upload', ['user' => optional($request->user())->id, 'ip' => $request->ip(), 'path' => $request->path(), 'name' => $file->getClientOriginalName(), 'why' => $why]);
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json(['success' => false, 'message' => $message, 'errors' => ['file' => [$message]]], 422);
                }

                return back()->withErrors(['file' => $message])->withInput($request->except(array_keys($files)));
            }
        }

        return $next($request);
    }

    private function refuse(UploadedFile $file, bool $svgOk): ?string
    {
        $name = strtolower($file->getClientOriginalName());
        $deny = array_merge(self::ALWAYS, array_diff(self::BROWSER, $svgOk ? ['svg', 'svgz', 'xml'] : []));
        $parts = array_slice(explode('.', $name), 1);
        $last = end($parts) ?: '';
        if ($last !== '' && in_array($last, $deny, true)) {
            return 'name .' . $last;
        }
        // PHP anywhere in the name: "x.php.jpg" may still run as PHP on some servers
        foreach ($parts as $p) {
            if (preg_match('/^(php\d?|phtml|pht|phar|phps)$/', $p)) {
                return 'name .' . $p;
            }
        }
        if (str_starts_with($name, '.')) {
            return 'hidden file';
        }
        // the content itself, read directly (does not depend on the server's file-type
        // library): PHP code anywhere near the start — e.g. hidden in a ".jpg"
        $head = '';
        try {
            $fh = @fopen($file->getRealPath() ?: $file->getPathname(), 'rb');
            if ($fh) {
                $head = (string) fread($fh, 65536);
                fclose($fh);
            }
        } catch (\Throwable $e) {
            $head = '';
        }
        if ($head !== '' && preg_match('/<\?(php|=)/i', $head)) {
            return 'content php code';
        }
        if (! $svgOk && $head !== '' && preg_match('/^\s*(<!doctype html|<html|<svg|<\?xml[^>]*>\s*<svg|<script)/i', ltrim($head, "\xEF\xBB\xBF"))) {
            return 'content web page';
        }
        // what the content really is (does not trust the name)
        try {
            $guess = strtolower((string) ($file->isValid() ? $file->guessExtension() : ''));
        } catch (\Throwable $e) {
            $guess = '';
        }
        if ($guess !== '' && in_array($guess, $deny, true)) {
            return 'content ' . $guess;
        }
        try {
            $mime = strtolower((string) ($file->isValid() ? $file->getMimeType() : ''));
        } catch (\Throwable $e) {
            $mime = '';
        }
        if (preg_match('#(php|x-httpd|javascript|ecmascript|text/html|application/xhtml|x-sh|x-msdownload|x-executable)#', $mime)
            || (! $svgOk && str_contains($mime, 'svg'))) {
            return 'mime ' . $mime;
        }

        return null;
    }

    /** @return UploadedFile[] */
    private function flatten(array $files): array
    {
        $out = [];
        array_walk_recursive($files, function ($f) use (&$out) {
            if ($f instanceof UploadedFile) {
                $out[] = $f;
            }
        });

        return $out;
    }
}
