<?php

namespace App\Http\Middleware;

use App\Services\AiAssistant\AiApply;
use Closure;
use Illuminate\Http\Request;

/** หน้าบันทึกงาน AI (คนอนุมัติ) → ประวัติลูกจ้างติดป้าย via=ai (ดู AiApply) */
class MarkAiApply
{
    public function handle(Request $request, Closure $next)
    {
        return AiApply::run(fn () => $next($request));
    }
}
