<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Delegate;
use App\Models\Importer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Agents, importers and delegates (ผู้รับมอบอำนาจ) — read-only lists for the
 * mobile app, behind the same view-* permissions as the website menus.
 * Stored passwords are never sent.
 */
class DirectoryController extends Controller
{
    public function agents(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('view-agents'), 403);
        $q = Agent::query()->orderBy('agentNameEn');
        $this->search($q, $request, ['agentNameEn', 'agentLicense', 'agentPhone', 'agentEmail']);

        return $this->paged($q, $request, fn (Agent $a) => [
            'id' => $a->id,
            'title' => $a->agentNameEn,
            'lines' => array_values(array_filter([$a->agentLicense ? 'License '.$a->agentLicense : null, $a->agentPhone, $a->agentEmail, $a->agentAddress])),
        ]);
    }

    public function importers(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('view-importers'), 403);
        $q = Importer::query()->orderBy('importerNameTh');
        $this->search($q, $request, ['importerNameTh', 'importerNameEn', 'importerId', 'importerLicenseNo']);

        return $this->paged($q, $request, fn (Importer $i) => [
            'id' => $i->id,
            'title' => $i->importerNameTh ?: $i->importerNameEn,
            'lines' => array_values(array_filter([
                $i->importerNameEn,
                $i->importerLicenseNo ? __('License').' '.$i->importerLicenseNo : null,
                $i->importerLicenseExpiryDate ? __('Expiry').' '.Carbon::parse($i->importerLicenseExpiryDate)->format('d/m/Y') : null,
            ])),
            'expiry' => $i->importerLicenseExpiryDate ? Carbon::parse($i->importerLicenseExpiryDate)->toDateString() : null,
        ]);
    }

    public function delegates(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('view-delegates'), 403);
        $q = Delegate::query()->orderBy('delegateNameTh');
        $this->search($q, $request, ['delegateNameTh', 'delegateNameEn', 'delegateId', 'delegatePhone']);

        return $this->paged($q, $request, fn (Delegate $d) => [
            'id' => $d->id,
            'title' => $d->delegateNameTh ?: $d->delegateNameEn,
            'lines' => array_values(array_filter([
                $d->delegateNameEn,
                $d->delegatePhone,
                $d->delegateExpiryDate ? __('Expiry').' '.Carbon::parse($d->delegateExpiryDate)->format('d/m/Y') : null,
            ])),
            'expiry' => $d->delegateExpiryDate ? Carbon::parse($d->delegateExpiryDate)->toDateString() : null,
        ]);
    }

    private function search($query, Request $request, array $columns): void
    {
        if ($term = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($columns, $term) {
                foreach ($columns as $c) {
                    $q->orWhere($c, 'like', "%{$term}%");
                }
            });
        }
    }

    private function paged($query, Request $request, callable $map): JsonResponse
    {
        $page = $query->paginate(min(max((int) $request->input('per_page', 25), 1), 50));

        return response()->json([
            'data' => collect($page->items())->map($map)->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }
}
