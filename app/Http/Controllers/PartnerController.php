<?php

namespace App\Http\Controllers;

use App\Directory\Directory;
use App\Models\Contract;
use App\Models\Partner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PartnerController extends Controller
{
    private const PHONE = '/^[0-9 +()\-.\/]*$/';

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

    /**
     * The form of a new partner. With SUITE_DIRECTORY_URL, `lookup` searches the other app's directory (normally
     * Quotation Calculator's customers) and `pick` fills in the form with one of the found entries: the search is made
     * again and the entry is taken by its id, so no personal details travel in the address.
     */
    public function create(Request $request, Directory $directory): View
    {
        Gate::authorize('create', Partner::class);

        $partner = new Partner;
        $lookup = mb_substr(trim((string) (is_string($request->query('lookup')) ? $request->query('lookup') : '')), 0, Directory::MAX_QUERY);
        $result = null;
        $picked = null;
        if (Directory::enabled() && $request->has('lookup')) {
            $result = $directory->search($request, $lookup, app()->getLocale());
            $pick = $request->query('pick');
            if ($result->ok() && is_string($pick)) {
                $picked = $result->find($pick);
                if ($picked !== null) {
                    $partner->fill([
                        'name' => $picked->name,
                        'business_id' => $picked->businessId,
                        'contact_person' => $picked->contactPerson,
                        // Details that the form would not accept are left out rather than refused.
                        'email' => filter_var($picked->email, FILTER_VALIDATE_EMAIL) !== false ? $picked->email : null,
                        'phone' => preg_match(self::PHONE, $picked->phone) === 1 ? $picked->phone : null,
                        'address' => $picked->address,
                    ]);
                    $partner->forceFill(['source_app' => $result->app, 'source_title' => $picked->name, 'source_url' => $picked->url]);
                }
            }
        }

        return view('partners.form', [
            'partner' => $partner,
            'directory' => Directory::enabled(),
            'lookup' => $lookup,
            'result' => $result,
            'picked' => $picked,
            'pickMissing' => $result !== null && $result->ok() && is_string($request->query('pick')) && $picked === null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Partner::class);
        $source = $request->validate([
            'source_app' => ['nullable', 'string', 'regex:/^[a-z0-9-]{1,40}$/', 'required_with:source_title,source_url'],
            'source_title' => ['nullable', 'string', 'max:200', 'required_with:source_app'],
            'source_url' => ['nullable', 'string', 'max:500', 'url:http,https', 'required_with:source_app'],
        ]);
        $partner = new Partner($this->validated($request));
        if (($source['source_app'] ?? null) !== null) {
            $partner->forceFill([
                'source_app' => $source['source_app'],
                'source_title' => $source['source_title'],
                'source_url' => $source['source_url'],
            ]);
        }
        $partner->save();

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
            'phone' => ['nullable', 'string', 'max:50', 'regex:'.self::PHONE],
            'address' => ['nullable', 'string', 'max:500'],
            'website' => ['nullable', 'string', 'max:255', 'url:http,https'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }
}
