<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\BrandService;
use Illuminate\Http\JsonResponse;

/**
 * Name, colours and logo set by Super Admin → Branding, so the app's login
 * screen and theme match the website. Public (needed before sign-in);
 * contains nothing that isn't already on the public login page.
 */
class BrandController extends Controller
{
    public function show(): JsonResponse
    {
        $brand = BrandService::current();

        return response()->json([
            'app_name' => $brand['app_name'],
            'short_name' => $brand['short_name'],
            'primary_color' => $brand['primary_color'],
            'sidebar_color' => $brand['sidebar_color'],
            'accent_color' => $brand['accent_color'],
            'logo_url' => BrandService::logoUrl(),
        ]);
    }
}
