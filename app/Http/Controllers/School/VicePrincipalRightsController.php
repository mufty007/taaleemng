<?php

namespace App\Http\Controllers\School;

use App\Actions\People\SetVicePrincipalRole;
use App\Http\Controllers\Controller;
use App\Support\Permissions\VicePrincipalRights;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * School admin sets the shared vice principal rights for this school.
 */
class VicePrincipalRightsController extends Controller
{
    public function edit(Request $request, CurrentSchool $currentSchool): View
    {
        $this->authorizePage($request);

        return view('school.members.vice-principal', [
            'catalogue' => VicePrincipalRights::catalogue(),
            'rights' => VicePrincipalRights::forSchool(),
            'enabled' => VicePrincipalRights::enabled(),
            'school' => $currentSchool->getOrFail(),
        ]);
    }

    public function update(Request $request, CurrentSchool $currentSchool, SetVicePrincipalRole $setVicePrincipalRole): RedirectResponse
    {
        $this->authorizePage($request);
        abort_unless(VicePrincipalRights::enabled(), 403);

        $rights = [];

        foreach (array_keys(VicePrincipalRights::catalogue()) as $key) {
            $rights[$key] = $request->boolean($key);
        }

        $setVicePrincipalRole->saveRights($currentSchool->getOrFail(), $rights, $request->user());

        return back()->with('status', 'Vice principal rights saved.');
    }

    public function reset(Request $request, CurrentSchool $currentSchool, SetVicePrincipalRole $setVicePrincipalRole): RedirectResponse
    {
        $this->authorizePage($request);
        abort_unless(VicePrincipalRights::enabled(), 403);

        $setVicePrincipalRole->saveRights($currentSchool->getOrFail(), VicePrincipalRights::defaults(), $request->user());

        return back()->with('status', 'Vice principal rights are back to the defaults.');
    }

    private function authorizePage(Request $request): void
    {
        abort_if(VicePrincipalRights::isVicePrincipal($request->user()), 403);
    }
}
