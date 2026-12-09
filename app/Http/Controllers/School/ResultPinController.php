<?php

namespace App\Http\Controllers\School;

use App\Http\Controllers\Controller;
use App\Models\ResultPin;
use App\Models\Term;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Result-checker PINs: make a batch, print the cards, find a card by its serial and void it.
 * Families type the admission number and PIN on the school's public result checker.
 */
class ResultPinController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('serial'));

        return view('school.result-pins.index', [
            'batches' => ResultPin::query()
                ->selectRaw('batch, term_id, max_uses, count(*) as cards, sum(case when uses > 0 then 1 else 0 end) as used, sum(case when voided_at is not null then 1 else 0 end) as voided, min(created_at) as made_at')
                ->groupBy('batch', 'term_id', 'max_uses')
                ->orderByDesc('made_at')
                ->get(),
            'terms' => $this->termOptions(),
            'currentTerm' => Term::current(),
            'search' => $search,
            'found' => $search === '' ? null : ResultPin::query()->with(['student', 'term.academicSession'])->where('serial', strtoupper($search))->first(),
            'checkerUrl' => route('results.check'),
        ]);
    }

    public function store(Request $request, CurrentSchool $currentSchool): RedirectResponse
    {
        $data = $request->validateWithBag('pins', [
            'count' => ['required', 'integer', 'min:1', 'max:500'],
            'term_id' => ['nullable', Rule::exists('terms', 'id')->where('school_id', $currentSchool->getOrFail()->id)],
            'max_uses' => ['required', 'integer', 'min:1', 'max:10'],
        ]);

        $school = $currentSchool->getOrFail();
        $batch = now()->format('Y-m-d').' · '.(ResultPin::query()->whereDate('created_at', today())->distinct()->count('batch') + 1);

        DB::transaction(function () use ($data, $school, $batch, $request): void {
            $next = (int) ResultPin::query()->lockForUpdate()->count() + 1;

            for ($i = 0; $i < (int) $data['count']; $i++) {
                do {
                    $pin = str_pad((string) random_int(0, 999_999_999_999), 12, '0', STR_PAD_LEFT);
                    $hash = ResultPin::hashOf($pin);
                } while (ResultPin::query()->withoutGlobalScopes()->where('pin_hash', $hash)->exists());

                ResultPin::query()->create([
                    'batch' => $batch,
                    'term_id' => $data['term_id'] ?? null,
                    'serial' => strtoupper($school->short_code ?: 'SCH').'-'.str_pad((string) ($next + $i), 6, '0', STR_PAD_LEFT),
                    'pin_hash' => $hash,
                    'pin' => $pin,
                    'max_uses' => (int) $data['max_uses'],
                    'created_by' => $request->user()->id,
                ]);
            }
        });

        activity('results')->withProperties(['batch' => $batch, 'count' => (int) $data['count']])->log('made '.$data['count'].' result-checker PINs');

        return redirect()->route('school.result-pins.index')
            ->with('status', $data['count'].' PINs are ready. Print the cards from batch '.$batch.'.');
    }

    public function print(Request $request, CurrentSchool $currentSchool): View
    {
        $batch = (string) $request->query('batch');
        $pins = ResultPin::query()->with('term.academicSession')->where('batch', $batch)->whereNull('voided_at')->orderBy('serial')->get();
        abort_if($pins->isEmpty(), 404);

        activity('results')->withProperties(['batch' => $batch])->log('printed result-checker PIN cards');

        return view('school.result-pins.print', [
            'school' => $currentSchool->getOrFail(),
            'pins' => $pins,
            'batch' => $batch,
            'checkerUrl' => route('results.check'),
        ]);
    }

    public function void(ResultPin $resultPin): RedirectResponse
    {
        abort_if($resultPin->isVoid(), 409);

        $resultPin->update(['voided_at' => now()]);
        activity('results')->performedOn($resultPin)->log('voided result-checker PIN '.$resultPin->serial);

        return back()->with('status', 'PIN '.$resultPin->serial.' no longer works.');
    }

    /**
     * @return array<int, string>
     */
    private function termOptions(): array
    {
        return Term::query()->with('academicSession')->orderByDesc('id')->limit(9)->get()
            ->mapWithKeys(fn (Term $term) => [$term->id => $term->name.' · '.$term->academicSession?->name])
            ->all();
    }
}
