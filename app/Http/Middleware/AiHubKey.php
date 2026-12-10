<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ประตูของเครื่อง AI ในออฟฟิศ: ต้องส่งกุญแจตรงกับ AI_HUB_KEY ใน .env
 * ยังไม่ตั้งกุญแจ = ปิดประตู (ตอบ 404 เหมือนไม่มีหน้านี้)
 */
class AiHubKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) config('services.ai_hub.key');
        $given = (string) $request->header('X-AI-Hub-Key');
        if (strlen($key) < 32 || ! hash_equals($key, $given)) {
            abort(404);
        }

        return $next($request);
    }
}
