<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\Partner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PartnerController extends Controller
{
    public function index(Request $request): View
    {
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $user = $request->user();
        $partners = Partner::query()
            ->search($q)
            ->withCount(['contracts' => fn ($c) => $c->visibleTo($user)->current()])
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('partners.index', ['partners' => $partners, 'q' => $q]);
    }

    public function create(): View
    {
        Gate::authorize('create', Partner::class);

        return view('partners.form', ['partner' => new Partner]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Partner::class);
        $partner = Partner::query()->create($this->validated($request));

        return redirect()->route('partners.show', $partner)->with('status', __('partners.created'));
    }

    public function show(Request $request, Partner $partner): View
    {
        $contracts = $partner->contracts()
            ->visibleTo($request->user())
            ->with('category')
            ->orderByRaw('CASE WHEN archived_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('title')
            ->get();

        return view('partners.show', ['partner' => $partner, 'contracts' => $contracts]);
    }

    public function edit(Partner $partner): View
    {
        Gate::authorize('update', $partner);

        return view('partners.form', ['partner' => $partner]);
    }

    public function update(Request $request, Partner $partner): RedirectResponse
    {
        Gate::authorize('update', $partner);
        $partner->update($this->validated($request));

        return redirect()->route('partners.show', $partner)->with('status', __('partners.updated'));
    }

    public function destroy(Partner $partner): RedirectResponse
    {
        Gate::authorize('delete', $partner);
        if (Contract::query()->where('partner_id', $partner->id)->exists()) {
            return back()->with('error', __('partners.in_use'));
        }
        $partner->delete();

        return redirect()->route('partners.index')->with('status', __('partners.deleted'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'business_id' => ['nullable', 'string', 'max:50'],
            'contact_person' => ['nullable', 'string', 'max:150'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50', 'regex:/^[0-9 +()\-.\/]*$/'],
            'address' => ['nullable', 'string', 'max:500'],
            'website' => ['nullable', 'string', 'max:255', 'url:http,https'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }
}
