<?php

namespace App\Support;

use App\Models\Delegate;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * Who signs a document, and with which signature (2026-11-28): a user account
 * linked by a Super Admin to a record in "ข้อมูลพนักงาน" (users.delegate_id)
 * signs with that record's name and saved signature; otherwise the account
 * name is printed and there is no signature image.
 */
class Signatory
{
    public function __construct(public string $name, public ?string $signaturePath, public bool $linked)
    {
    }

    public static function forUser(?User $user): ?self
    {
        if (! $user) {
            return null;
        }
        $d = $user->delegate_id ? Delegate::find($user->delegate_id) : null;
        $path = null;
        if ($d && $d->signature_path && Storage::disk('public')->exists($d->signature_path)) {
            $path = Storage::disk('public')->path($d->signature_path);
        }
        $name = $d ? trim((string) ($d->delegateNameTh ?: $d->delegateNameEn)) : '';

        return new self($name !== '' ? $name : $user->name, $path, (bool) $d);
    }

    /** URL of the signature for a page (public storage), or null. */
    public static function urlForUser(?User $user): ?string
    {
        $d = $user && $user->delegate_id ? Delegate::find($user->delegate_id) : null;

        return $d && $d->signature_path ? asset('storage/' . $d->signature_path) : null;
    }
}
