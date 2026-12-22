<?php

namespace App\Traits;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

trait LogActivity
{
    /**
     * Get the most recent activity log entry (create/update) for this model.
     */
    public function lastEditedActivity()
    {
        return $this->morphOne(\App\Models\ActivityLog::class, 'subject')
            ->whereIn('action', ['create', 'update'])
            ->latest('created_at');
    }

    /**
     * Fill `lastEditedActivity` (+ user) for a whole page of models in three
     * queries, so <x-last-edited-badge> doesn't run one query per row.
     * Accepts a paginator or any collection of models of this class.
     */
    public static function preloadLastEdited($models): void
    {
        $models = $models instanceof \Illuminate\Pagination\AbstractPaginator
            ? $models->getCollection()
            : collect($models);
        $missing = $models->reject(fn ($m) => $m->relationLoaded('lastEditedActivity'));
        if ($missing->isEmpty()) {
            return;
        }
        $latestIds = ActivityLog::query()
            ->where('subject_type', (new static)->getMorphClass())
            ->whereIn('subject_id', $missing->map->getKey()->all())
            ->whereIn('action', ['create', 'update'])
            ->selectRaw('max(id) as id')
            ->groupBy('subject_id')
            ->pluck('id');
        $logs = ActivityLog::with('user')->whereIn('id', $latestIds)->get()->keyBy('subject_id');
        foreach ($missing as $model) {
            $model->setRelation('lastEditedActivity', $logs->get($model->getKey()));
        }
    }

    protected static function bootLogActivity()
    {
        static::created(function (Model $model) {
            static::logChange($model, 'create');
        });

        static::updated(function (Model $model) {
            static::logChange($model, 'update');
        });

        static::deleted(function (Model $model) {
            static::logChange($model, 'delete');
        });

        if (method_exists(static::class, 'restored')) {
            static::restored(function (Model $model) {
                static::logChange($model, 'restore');
            });
        }

        if (method_exists(static::class, 'forceDeleted')) {
            static::forceDeleted(function (Model $model) {
                static::logChange($model, 'force_delete');
            });
        }
    }

    /**
     * คืนชื่อสำหรับแสดงของ model ตาม class — ใช้สำหรับ snapshot ตอน delete
     */
    protected static function resolveSubjectName(Model $model): ?string
    {
        return match (class_basename($model)) {
            'Employee'  => $model->employeeNameEn ?: $model->employeeNameTh,
            'Employer'  => $model->display_name,
            'Agent'     => $model->agentNameEn ?? null,
            'Importer'  => $model->importerNameTh ?? $model->importerNameEn ?? null,
            'Delegate'  => $model->delegateNameTh ?? $model->delegateNameEn ?? null,
            'User'      => $model->name ?? null,
            'JobTicket' => $model->title ?? $model->subject ?? null,
            default     => null,
        };
    }

    protected static function logChange(Model $model, string $action)
    {
        $user = Auth::user();

        // Skip logging if no user (e.g. seeder or system job) unless strictly required.
        // However, the user requested "black box of each ID", so we should record everything.
        // If no auth user, we might record as null or system.

        $properties = [];

        if ($action === 'update') {
            // Only log changed attributes
            $original = $model->getOriginal();
            $attributes = $model->getAttributes();
            $changes = $model->getChanges(); // Keys of changed attributes

            $old = [];
            $new = [];

            foreach ($changes as $key => $value) {
                // Skip timestamps or hidden fields if needed
                if (in_array($key, ['updated_at', 'remember_token'])) {
                    continue;
                }

                // A password / code is recorded as "set / changed / cleared" only —
                // never its value (two different markers, so the change shows).
                if ($key === 'password') {
                    $old[$key] = filled($original[$key] ?? null) ? '•••• (เดิม)' : null;
                    $new[$key] = filled($attributes[$key] ?? null) ? '•••• (ใหม่)' : null;
                    continue;
                }

                $old[$key] = $original[$key] ?? null;
                $new[$key] = $attributes[$key] ?? null;
            }

            if (empty($new)) {
                return; // No meaningful changes
            }

            $properties = [
                'old' => $old,
                'attributes' => $new,
            ];

            // Replaced / removed attachments kept in the archive (App\Support\AttachmentArchive)
            // — the history can then say the old file was kept, not lost.
            $archived = \App\Support\AttachmentArchive::pending(\App\Support\AttachmentArchive::ownerFor($model), (int) $model->getKey());
            if ($archived) {
                $properties['archived_files'] = $archived;
            }
        } elseif ($action === 'create') {
            $attributes = $model->getAttributes();
            // Mask password
            if (isset($attributes['password'])) {
                $attributes['password'] = '********';
            }
            $properties = ['attributes' => $attributes];
            // จากหน้าไหน / เมนูไหน (2026-12-22 — ไว้ตามหาที่มาของข้อมูลซ้ำ) · ไม่อยู่ใน attributes จึงไม่ขึ้นเป็นรายการแก้ไข
            if (! app()->runningInConsole() && request()->route()) {
                $properties['source'] = ['route' => request()->route()->getName(), 'path' => '/'.ltrim(request()->path(), '/'), 'ajax' => request()->ajax()];
            }
        }

        // บันทึกที่มาจากงาน AI ที่คนอนุมัติ — ให้ AI แยกค่าที่ตัวเองเติมออกจากที่คนแก้เอง (AiObserver)
        if (\App\Services\AiAssistant\AiApply::$active && in_array($action, ['create', 'update'], true)) {
            $properties['via'] = 'ai';
        }

        // Snapshot ชื่อ subject สำหรับ delete/force_delete เพื่อให้ activity log
        // ยังแสดงชื่อได้แม้ record ถูกลบถาวรไปแล้ว
        if (in_array($action, ['delete', 'force_delete', 'restore'], true)) {
            $snapshot = static::resolveSubjectName($model);
            if ($snapshot !== null) {
                $properties['subject_name'] = $snapshot;
            }
        }

        ActivityLog::create([
            'user_id' => $user ? $user->id : null,
            'action' => $action,
            'subject_type' => get_class($model),
            'subject_id' => $model->id,
            'description' => ucfirst($action) . ' ' . class_basename($model),
            'properties' => $properties,
            'ip_address' => Request::ip(),
            'user_agent' => Request::userAgent(),
        ]);
    }
}
