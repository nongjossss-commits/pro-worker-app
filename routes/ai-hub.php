<?php

use App\Http\Controllers\AiHubController;
use Illuminate\Support\Facades\Route;

/*
| ประตูสำหรับเครื่อง AI ในออฟฟิศ (AI Team Hub) — ไม่ใช้ session/คุกกี้
| ลงทะเบียนใน bootstrap/app.php (then:) พร้อม middleware ai.hub (กุญแจ AI_HUB_KEY)
| เครื่องมือข้อมูลทุกตัวทำงานด้วย "สิทธิ์ของพนักงานที่ถาม" (AiHubController::asAsker)
*/
Route::post('/claim', [AiHubController::class, 'claim'])->name('claim');
Route::post('/requests/{aiRequest}/reply', [AiHubController::class, 'reply'])->whereNumber('aiRequest')->name('reply');
Route::post('/requests/{aiRequest}/fail', [AiHubController::class, 'fail'])->whereNumber('aiRequest')->name('fail');
Route::get('/requests/{aiRequest}/employees', [AiHubController::class, 'employees'])->whereNumber('aiRequest')->name('employees');
Route::get('/requests/{aiRequest}/find', [AiHubController::class, 'find'])->whereNumber('aiRequest')->name('find');
Route::get('/requests/{aiRequest}/employers', [AiHubController::class, 'employers'])->whereNumber('aiRequest')->name('employers');
Route::get('/requests/{aiRequest}/resolutions', [AiHubController::class, 'resolutions'])->whereNumber('aiRequest')->name('resolutions');
Route::get('/requests/{aiRequest}/workflow', [AiHubController::class, 'workflow'])->whereNumber('aiRequest')->name('workflow');
Route::get('/requests/{aiRequest}/appointments', [AiHubController::class, 'appointments'])->whereNumber('aiRequest')->name('appointments');   // ปฏิทินนัดหมายรวม (2026-12-21)
// ลิงก์พาไปเมนู / ลูกจ้างอยู่ในงานไหน (2026-12-17)
Route::get('/requests/{aiRequest}/menus', [AiHubController::class, 'menus'])->whereNumber('aiRequest')->name('menus');
Route::get('/requests/{aiRequest}/whereis', [AiHubController::class, 'whereis'])->whereNumber('aiRequest')->name('whereis');
// สอน AI จากแชท → สมุดความรู้กลาง (2026-12-17)
Route::post('/requests/{aiRequest}/learn', [AiHubController::class, 'learn'])->whereNumber('aiRequest')->name('learn');
// ไฟล์ที่ผู้ใช้ส่งมาในแชทให้ AI ดู / ถาม (2026-12-17)
Route::get('/requests/{aiRequest}/look/{n}', [AiHubController::class, 'lookFile'])->whereNumber('aiRequest')->whereNumber('n')->name('look');
Route::post('/requests/{aiRequest}/alias', [AiHubController::class, 'alias'])->whereNumber('aiRequest')->name('alias');

// สร้างลูกจ้างจากเอกสาร (เครื่อง AI อ่าน PDF/รูป แล้วส่งผลกลับเป็นการ์ดร่าง)
Route::post('/doc-jobs/claim', [\App\Http\Controllers\AiHubDocController::class, 'claim'])->name('doc-jobs.claim');
Route::get('/doc-jobs/{job}/input/{n}', [\App\Http\Controllers\AiHubDocController::class, 'input'])->whereNumber('job')->whereNumber('n')->name('doc-jobs.input');
Route::post('/doc-jobs/{job}/output', [\App\Http\Controllers\AiHubDocController::class, 'output'])->whereNumber('job')->name('doc-jobs.output');
Route::post('/doc-jobs/{job}/result', [\App\Http\Controllers\AiHubDocController::class, 'result'])->whereNumber('job')->name('doc-jobs.result');
Route::post('/doc-jobs/{job}/fail', [\App\Http\Controllers\AiHubDocController::class, 'fail'])->whereNumber('job')->name('doc-jobs.fail');
// ปุ่ม AI Enhance รูปพนักงาน (2026-12-10) — ทำรูปให้ชัดด้วยการ์ดจอของเครื่อง AI ในออฟฟิศ
Route::post('/image-jobs/claim', [\App\Http\Controllers\AiHubImageController::class, 'claim'])->name('image-jobs.claim');
Route::get('/image-jobs/{job}/input', [\App\Http\Controllers\AiHubImageController::class, 'input'])->whereNumber('job')->name('image-jobs.input');
Route::post('/image-jobs/{job}/result', [\App\Http\Controllers\AiHubImageController::class, 'result'])->whereNumber('job')->name('image-jobs.result');
Route::post('/image-jobs/{job}/fail', [\App\Http\Controllers\AiHubImageController::class, 'fail'])->whereNumber('job')->name('image-jobs.fail');
