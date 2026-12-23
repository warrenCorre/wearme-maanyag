<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class BackLinkService
{
    /** Pages a Back button can return to, with the name read out for it. */
    private const LABELS = [
        'dashboard' => 'Back to dashboard',
        'products.index' => 'Back to products',
        'products.create' => 'Back to add product',
        'products.edit' => 'Back to edit product',
        'cashiers.index' => 'Back to cashiers',
        'cashiers.show' => 'Back to cashier',
        'sales' => 'Back to sales',
        'sales.create' => 'Back to sales',
    ];

    /**
     * Where Back goes on a page that several pages lead to: the one the person came from.
     * It is remembered while they save, filter or reload on the page itself, and any page
     * that is not one of the parents leads back to the first parent.
     *
     * @param  non-empty-list<string>  $parents  Route names, the usual one first.
     * @return array{url: string, label: string}
     */
    public function for(Request $request, array $parents): array
    {
        $page = $request->route()->getName();
        $key = 'back_link.'.$page;
        $previous = url()->previous();
        $previousPage = $this->routeName($request, $previous);

        if (in_array($previousPage, $parents, true)) {
            $request->session()->put($key, ['url' => $previous, 'label' => self::LABELS[$previousPage]]);
        } elseif ($previousPage !== $page) {
            $request->session()->forget($key);
        }

        return $request->session()->get($key, ['url' => route($parents[0]), 'label' => self::LABELS[$parents[0]]]);
    }

    /** The name of the app page at this address, or null for other sites and unknown pages. */
    private function routeName(Request $request, string $url): ?string
    {
        if (! str_starts_with($url, $request->getSchemeAndHttpHost().'/')) {
            return null;
        }

        try {
            return Route::getRoutes()->match(Request::create($url))->getName();
        } catch (HttpExceptionInterface) {
            return null;
        }
    }
}
