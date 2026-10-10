<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Public;

use App\Domain\Services\ServiceCatalogue;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\ServiceCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET service-categories — the customer app's "Xizmatlar" tab. No login.
 * Names follow Accept-Language (uz or ru; anything else → uz).
 */
class ServiceCategoryController extends Controller
{
    public function __invoke(Request $request, ServiceCatalogue $catalogue): JsonResponse
    {
        $locale = $request->getPreferredLanguage(ServiceCategory::LOCALES) ?? ServiceCategory::DEFAULT_LOCALE;

        return ApiResponse::success(
            ['categories' => $catalogue->publicList($locale), 'locale' => $locale],
            headers: ['Content-Language' => $locale, 'Vary' => 'Accept-Language'],
        );
    }
}
