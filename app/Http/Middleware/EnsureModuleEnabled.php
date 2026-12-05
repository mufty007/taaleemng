<?php

namespace App\Http\Middleware;

use App\Support\Billing\AddonCatalog;
use App\Support\Platform\Modules;
use App\Support\Tenancy\CurrentSchool;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pages of a module the school doesn't have (a paid add-on it hasn't added, or one a super
 * admin switched off) explain that instead of opening.
 */
class EnsureModuleEnabled
{
    public function __construct(private CurrentSchool $currentSchool) {}

    public function handle(Request $request, Closure $next): Response
    {
        $school = $this->currentSchool->get();
        $module = $school ? Modules::blocking($school, $request) : null;

        if ($module === null) {
            return $next($request);
        }

        $label = Modules::ALL[$module]['label'];

        if ($request->expectsJson()) {
            return response()->json(['message' => "{$label} isn’t switched on for {$school->name}."], 403);
        }

        return response()->view('school.module-off', [
            'label' => $label,
            'school' => $school,
            'module' => $module,
            // A paid add-on the school hasn't got (rather than one Ta'aleem switched off).
            'addonPrice' => AddonCatalog::isAddon($module) && ! in_array($module, $school->disabled_modules ?? [], true)
                ? ($school->addonFor($module)?->monthlyPrice() ?? AddonCatalog::monthlyPrice($module) ?? 0)
                : null,
        ], 403);
    }
}
