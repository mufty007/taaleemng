<?php

namespace App\Http\Controllers\Platform;

use App\Enums\SchoolStatus;
use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\SchoolAddon;
use App\Support\Billing\AddonCatalog;
use App\Support\Platform\Modules;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Every module across all schools: how many schools have each one, switching a module on
 * or off everywhere at once, and which modules are paid add-ons at what monthly price.
 * One school's own switches live on its page (Modules tab).
 */
class ModuleController extends Controller
{
    public function index(): View
    {
        $schools = School::query()->with('addons')->orderBy('name')->get();
        $addons = AddonCatalog::all();

        $usage = collect(Modules::ALL)->map(fn (array $module, string $key): array => [
            'on' => $schools->filter(fn (School $school) => $school->hasModule($key))->count(),
            'switchedOff' => $schools->filter(fn (School $school) => in_array($key, $school->disabled_modules ?? [], true))->count(),
            'paying' => $schools->filter(fn (School $school) => ($addon = $school->addonFor($key)) && $addon->isActive() && ! $addon->complimentary)->count(),
            'free' => $schools->filter(fn (School $school) => $school->addonFor($key)?->complimentary)->count(),
        ])->all();

        $monthly = $schools->sum(fn (School $school): int => (int) $school->addons
            ->filter(fn (SchoolAddon $addon) => isset($addons[$addon->module]) && $addon->isActive() && ! $addon->complimentary)
            ->sum(fn (SchoolAddon $addon) => $addon->monthlyPrice() ?? 0));

        return view('platform.modules.index', [
            'groups' => Modules::grouped(),
            'groupLabels' => Modules::GROUPS,
            'addons' => $addons,
            'usage' => $usage,
            'schoolCount' => $schools->count(),
            'monthly' => $monthly,
            'trialSchools' => $schools->where('status', SchoolStatus::Trial)->count(),
        ]);
    }

    /**
     * Choose which modules are paid add-ons and set their monthly prices.
     */
    public function updateAddons(Request $request): RedirectResponse
    {
        $request->validateWithBag('addons', [
            'addons' => ['array'],
            'addons.*.paid' => ['boolean'],
            'addons.*.monthly' => ['nullable', 'required_if_accepted:addons.*.paid', 'string', 'max:20', 'regex:/^[₦\s\d,]*(\.\d{1,2})?$/u'],
            'addons.*.pitch' => ['nullable', 'string', 'max:160'],
        ], [
            'addons.*.monthly.required_if_accepted' => 'Give each add-on a monthly price.',
            'addons.*.monthly.regex' => 'Enter an amount like 5,000.',
        ]);

        $before = AddonCatalog::keys();
        AddonCatalog::save(array_intersect_key((array) $request->input('addons', []), Modules::ALL));
        $after = AddonCatalog::keys();

        $added = array_diff($after, $before);
        $removed = array_diff($before, $after);
        activity('platform')->log('updated the add-on prices'.collect([
            $added ? 'now add-ons: '.implode(', ', $added) : null,
            $removed ? 'now in every plan: '.implode(', ', $removed) : null,
        ])->filter()->map(fn (string $part) => " ({$part})")->join(''));

        return redirect()->to(route('platform.modules.index').'#addons')->with('status', 'Add-ons saved. New prices apply to the next invoice; open invoices keep their amounts.');
    }

    /**
     * Switch a module on or off for every school at once. On clears Ta'aleem's switch; a paid
     * add-on still needs paying for (or giving free) per school.
     */
    public function switchEverywhere(Request $request, string $module): RedirectResponse
    {
        abort_unless(isset(Modules::ALL[$module]), 404);
        $on = $request->boolean('on');
        $label = Modules::ALL[$module]['label'];

        DB::transaction(function () use ($module, $on): void {
            School::query()->lockForUpdate()->get()->each(function (School $school) use ($module, $on): void {
                $disabled = array_values(array_diff($school->disabled_modules ?? [], [$module]));

                $school->update(['disabled_modules' => $on ? $disabled : [...$disabled, $module]]);
            });
        });

        activity('platform')->log(($on ? 'switched on ' : 'switched off ')."{$label} for every school");

        return redirect()->route('platform.modules.index')->with('status', $on
            ? "{$label} is switched on for every school".(AddonCatalog::isAddon($module) ? '. As a paid add-on, schools still need to pay for it, or you give it free on their page.' : '.')
            : "{$label} is switched off for every school. Nothing is deleted.");
    }
}
